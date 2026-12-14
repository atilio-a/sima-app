<?php
namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Session;
use App\Core\View;
use App\Models\RoleModel;
use App\Models\UserModel;

class UserController
{
    public function index()
    {
        View::render('users/index', array(
            'title' => 'Gestión de Usuarios',
            'users' => UserModel::all(),
        ));
    }

    public function createForm()
    {
        View::render('users/form', array(
            'title'       => 'Nuevo Usuario',
            'userItem'    => null,
            'roles'       => RoleModel::all(true),
            'userRoleIds' => array(),
        ));
    }

    public function store()
    {
        $data = $this->extractFormData();
        $roleIds = isset($_POST['roles']) && is_array($_POST['roles']) ? $_POST['roles'] : array();

        if ($data['name'] === '' || $data['lastname'] === '' || $data['username'] === '' || $data['password'] === '') {
            Session::flash('danger', 'Nombre, apellido, usuario y contraseña son obligatorios.');
            View::redirect('/usuarios/nuevo');
        }
        if (UserModel::usernameExists($data['username'])) {
            Session::flash('danger', 'El nombre de usuario ya existe.');
            View::redirect('/usuarios/nuevo');
        }
        $error = $this->validate($data, true) ?: $this->authorizeAssignment($roleIds, $data['is_admin']);
        if ($error !== null) {
            Session::flash('danger', $error);
            View::redirect('/usuarios/nuevo');
        }

        $newId = UserModel::create($data, $roleIds, Auth::id());
        Audit::log('user.create', 'user', $newId, 'Usuario creado: ' . $data['username']);

        Session::flash('success', 'Usuario creado correctamente.');
        View::redirect('/usuarios');
    }

    public function editForm()
    {
        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        $userItem = UserModel::findById($id);
        if (!$userItem) {
            Session::flash('danger', 'Usuario no encontrado.');
            View::redirect('/usuarios');
        }

        View::render('users/form', array(
            'title'       => 'Editar Usuario',
            'userItem'    => $userItem,
            'roles'       => RoleModel::all(true),
            'userRoleIds' => UserModel::getRoleIds($id),
        ));
    }

    public function update()
    {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $userItem = UserModel::findById($id);
        if (!$userItem) {
            Session::flash('danger', 'Usuario no encontrado.');
            View::redirect('/usuarios');
        }

        $data = $this->extractFormData();
        $roleIds = isset($_POST['roles']) && is_array($_POST['roles']) ? $_POST['roles'] : array();

        if ($data['name'] === '' || $data['lastname'] === '' || $data['username'] === '') {
            Session::flash('danger', 'Nombre, apellido y usuario son obligatorios.');
            View::redirect('/usuarios/editar?id=' . $id);
        }
        if (UserModel::usernameExists($data['username'], $id)) {
            Session::flash('danger', 'El nombre de usuario ya está en uso.');
            View::redirect('/usuarios/editar?id=' . $id);
        }
        $error = $this->validate($data, false)
            ?: $this->authorizeTarget($id)
            ?: $this->authorizeAssignment($roleIds, $data['is_admin'], (int)$userItem['is_admin'])
            ?: $this->protectAdmins($id, $userItem, $data, $roleIds);
        if ($error !== null) {
            Session::flash('danger', $error);
            View::redirect('/usuarios/editar?id=' . $id);
        }

        UserModel::update($id, $data, $roleIds, Auth::id());
        Audit::log('user.update', 'user', $id, 'Usuario actualizado: ' . $data['username']);

        Session::flash('success', 'Usuario actualizado correctamente.');
        View::redirect('/usuarios');
    }

    /**
     * Validación de formato de los datos del formulario.
     */
    private function validate(array $data, $isNew)
    {
        if (($isNew || $data['password'] !== '') && strlen($data['password']) < 6) {
            return 'La contraseña debe tener al menos 6 caracteres.';
        }
        if ($data['email'] !== '' && filter_var($data['email'], FILTER_VALIDATE_EMAIL) === false) {
            return 'El email no tiene un formato válido.';
        }
        if (!in_array($data['is_admin'], array(0, 1, 2, 3, 4, 10), true)) {
            return 'Rol legado inválido.';
        }
        if (!in_array($data['modulo'], array(1, 7, 8), true)) {
            return 'Área inválida.';
        }
        return null;
    }

    /**
     * Devuelve true si el usuario autenticado posee todas las claves de permiso dadas.
     */
    private function actorHolds(array $permissionKeys)
    {
        foreach ($permissionKeys as $k) {
            if (!Auth::can($k)) {
                return false;
            }
        }
        return true;
    }

    /**
     * No se puede editar a un usuario con permisos que el actor no posee
     * (evita, por ejemplo, cambiar la contraseña de un administrador).
     */
    private function authorizeTarget($targetId)
    {
        $targetPerms = RoleModel::getPermissionKeysForRoles(UserModel::getRoleIds($targetId));
        if (!$this->actorHolds($targetPerms)) {
            return 'No puede modificar a un usuario con más privilegios que usted.';
        }
        return null;
    }

    /**
     * No se pueden asignar roles con permisos que el actor no posee,
     * ni otorgar el rol legado de superadministrador (10) sin tener todos los permisos.
     */
    private function authorizeAssignment(array $roleIds, $isAdmin, $previousIsAdmin = null)
    {
        if (!$this->actorHolds(RoleModel::getPermissionKeysForRoles($roleIds))) {
            return 'No puede asignar roles con permisos que usted no posee.';
        }
        if ((int)$isAdmin === 10 && (int)$previousIsAdmin !== 10) {
            $all = RoleModel::permissionKeysByIds(RoleModel::allPermissionIds());
            if (!$this->actorHolds($all)) {
                return 'Solo un administrador con todos los permisos puede otorgar el rol legado 10 - Administrador.';
            }
        }
        return null;
    }

    /**
     * Impide auto-desactivarse, auto-modificar roles y dejar el sistema sin administradores activos.
     */
    private function protectAdmins($id, array $userItem, array $data, array $roleIds)
    {
        $newRoleIds = array_values(array_unique(array_filter(array_map('intval', $roleIds))));
        $oldRoleIds = UserModel::getRoleIds($id);
        sort($newRoleIds);
        sort($oldRoleIds);

        if ($id === (int)Auth::id()) {
            if (empty($data['is_active'])) {
                return 'No puede desactivar su propio usuario.';
            }
            if ($newRoleIds !== $oldRoleIds) {
                return 'No puede modificar sus propios roles. Pídaselo a otro administrador.';
            }
            if ((int)$data['is_admin'] !== (int)$userItem['is_admin']) {
                return 'No puede modificar su propio rol legado.';
            }
        }

        $adminRole = Database::fetchOne("SELECT id FROM sys_roles WHERE slug = 'admin' LIMIT 1");
        if ($adminRole) {
            $wasAdmin = in_array((int)$adminRole['id'], $oldRoleIds, true) && (int)$userItem['is_active'] === 1;
            $staysAdmin = in_array((int)$adminRole['id'], $newRoleIds, true) && !empty($data['is_active']);
            if ($wasAdmin && !$staysAdmin && UserModel::countActiveAdmins($id) === 0) {
                return 'No se puede quitar el rol Administrador ni desactivar al último administrador activo.';
            }
        }
        return null;
    }

    private function extractFormData()
    {
        return array(
            'name'      => isset($_POST['name']) ? trim((string)$_POST['name']) : '',
            'lastname'  => isset($_POST['lastname']) ? trim((string)$_POST['lastname']) : '',
            'username'  => isset($_POST['username']) ? trim((string)$_POST['username']) : '',
            'email'     => isset($_POST['email']) ? trim((string)$_POST['email']) : '',
            'password'  => isset($_POST['password']) ? (string)$_POST['password'] : '',
            'is_active' => !empty($_POST['is_active']) ? 1 : 0,
            'is_admin'  => isset($_POST['is_admin']) ? (int)$_POST['is_admin'] : 0,
            'modulo'    => isset($_POST['modulo']) ? (int)$_POST['modulo'] : 1,
        );
    }
}
