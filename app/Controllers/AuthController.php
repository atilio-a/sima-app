<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Session;
use App\Core\View;
use App\Models\UserModel;

class AuthController
{
    public function showLogin()
    {
        if (Auth::check()) {
            View::redirect('/');
        }
        View::render('auth/login', array('title' => 'Iniciar Sesión'), null);
    }

    public function login()
    {
        $login = isset($_POST['login']) ? trim((string)$_POST['login']) : '';
        $pass  = isset($_POST['password']) ? (string)$_POST['password'] : '';

        if (Auth::attempt($login, $pass)) {
            View::redirect('/');
        }

        Session::flash('danger', 'Usuario/email o contraseña incorrectos, o cuenta inactiva.');
        View::redirect('/login');
    }

    public function logout()
    {
        Auth::logout();
        View::redirect('/login');
    }

    public function showChangePassword()
    {
        View::render('auth/password', array('title' => 'Cambiar Contraseña'));
    }

    public function changePassword()
    {
        $current = isset($_POST['current_password']) ? (string)$_POST['current_password'] : '';
        $newPass = isset($_POST['new_password']) ? (string)$_POST['new_password'] : '';
        $confirm = isset($_POST['confirm_password']) ? (string)$_POST['confirm_password'] : '';

        if (strlen($newPass) < 6) {
            Session::flash('danger', 'La nueva contraseña debe tener al menos 6 caracteres.');
            View::redirect('/perfil/password');
        }
        if ($newPass !== $confirm) {
            Session::flash('danger', 'Las contraseñas no coinciden.');
            View::redirect('/perfil/password');
        }

        $user = Auth::user();
        if (!Auth::attempt($user['username'] ?: $user['email'], $current)) {
            Session::flash('danger', 'La contraseña actual es incorrecta.');
            View::redirect('/perfil/password');
        }

        UserModel::update((int)$user['id'], array(
            'name'      => $user['name'],
            'lastname'  => $user['lastname'],
            'username'  => $user['username'],
            'email'     => $user['email'],
            'is_active' => $user['is_active'],
            'is_admin'  => $user['is_admin'],
            'modulo'    => $user['modulo'],
            'password'  => $newPass,
        ), UserModel::getRoleIds((int)$user['id']), Auth::id());

        Session::flash('success', 'Contraseña actualizada correctamente.');
        View::redirect('/');
    }
}
