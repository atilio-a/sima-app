<?php
namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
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

        UserModel::update($id, $data, $roleIds, Auth::id());
        Audit::log('user.update', 'user', $id, 'Usuario actualizado: ' . $data['username']);

        Session::flash('success', 'Usuario actualizado correctamente.');
        View::redirect('/usuarios');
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
