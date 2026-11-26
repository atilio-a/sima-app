<?php
namespace App\Controllers;

use App\Core\Audit;
use App\Core\Session;
use App\Core\View;
use App\Models\PermissionModel;
use App\Models\RoleModel;

class RoleController
{
    public function index()
    {
        View::render('roles/index', array(
            'title' => 'Roles y Permisos',
            'roles' => RoleModel::all(false),
        ));
    }

    public function createForm()
    {
        View::render('roles/form', array(
            'title'             => 'Nuevo Rol',
            'role'              => null,
            'groupedPermissions'=> PermissionModel::allGrouped(),
            'rolePermissionIds' => array(),
        ));
    }

    public function store()
    {
        $nombre = isset($_POST['nombre']) ? trim((string)$_POST['nombre']) : '';
        $slug   = isset($_POST['slug']) ? trim((string)$_POST['slug']) : $nombre;
        $desc   = isset($_POST['descripcion']) ? trim((string)$_POST['descripcion']) : '';
        $activo = !empty($_POST['activo']) ? 1 : 0;
        $perms  = isset($_POST['permissions']) && is_array($_POST['permissions']) ? $_POST['permissions'] : array();

        if ($nombre === '') {
            Session::flash('danger', 'El nombre del rol es obligatorio.');
            View::redirect('/roles/nuevo');
        }
        if (RoleModel::slugExists($slug)) {
            Session::flash('danger', 'Ya existe un rol con ese identificador (slug).');
            View::redirect('/roles/nuevo');
        }

        $newId = RoleModel::create(array(
            'nombre'      => $nombre,
            'slug'        => $slug,
            'descripcion' => $desc,
            'activo'      => $activo,
        ), $perms);

        Audit::log('role.create', 'sys_roles', $newId, 'Rol creado: ' . $nombre);
        Session::flash('success', 'Rol creado correctamente.');
        View::redirect('/roles');
    }

    public function editForm()
    {
        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        $role = RoleModel::findById($id);
        if (!$role) {
            Session::flash('danger', 'Rol no encontrado.');
            View::redirect('/roles');
        }

        View::render('roles/form', array(
            'title'              => 'Editar Rol',
            'role'               => $role,
            'groupedPermissions' => PermissionModel::allGrouped(),
            'rolePermissionIds'  => RoleModel::getPermissionIds($id),
        ));
    }

    public function update()
    {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $role = RoleModel::findById($id);
        if (!$role) {
            Session::flash('danger', 'Rol no encontrado.');
            View::redirect('/roles');
        }

        $nombre = isset($_POST['nombre']) ? trim((string)$_POST['nombre']) : '';
        $desc   = isset($_POST['descripcion']) ? trim((string)$_POST['descripcion']) : '';
        $activo = !empty($_POST['activo']) ? 1 : 0;
        $perms  = isset($_POST['permissions']) && is_array($_POST['permissions']) ? $_POST['permissions'] : array();

        if ($nombre === '') {
            Session::flash('danger', 'El nombre del rol es obligatorio.');
            View::redirect('/roles/editar?id=' . $id);
        }

        RoleModel::update($id, array(
            'nombre'      => $nombre,
            'descripcion' => $desc,
            'activo'      => $activo,
        ), $perms);

        Audit::log('role.update', 'sys_roles', $id, 'Rol actualizado: ' . $nombre);
        Session::flash('success', 'Rol y permisos actualizados correctamente.');
        View::redirect('/roles');
    }
}
