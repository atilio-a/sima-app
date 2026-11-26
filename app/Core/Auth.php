<?php
namespace App\Core;

use App\Models\UserModel;

/**
 * Autenticación y autorización RBAC sobre la tabla `user` + `sys_*`.
 * Soporta migración transparente desde `sha1(md5(...))` del SIMA legado.
 */
class Auth
{
    const SESSION_UID_KEY = 'sima_app_user_id';

    /** @var array|null */
    private static $cachedUser = null;

    /** @var array|null */
    private static $cachedPerms = null;

    public static function id()
    {
        $uid = Session::get(self::SESSION_UID_KEY);
        return $uid ? (int)$uid : null;
    }

    public static function check()
    {
        return self::user() !== null;
    }

    public static function user()
    {
        if (self::$cachedUser !== null) {
            return self::$cachedUser;
        }
        $uid = self::id();
        if (!$uid) {
            return null;
        }
        $user = UserModel::findActiveById($uid);
        if (!$user) {
            self::logout();
            return null;
        }
        self::$cachedUser = $user;
        return self::$cachedUser;
    }

    public static function permissions()
    {
        if (self::$cachedPerms !== null) {
            return self::$cachedPerms;
        }
        $uid = self::id();
        if (!$uid) {
            self::$cachedPerms = array();
            return self::$cachedPerms;
        }
        self::$cachedPerms = UserModel::getPermissionKeys($uid);
        return self::$cachedPerms;
    }

    public static function can($permission)
    {
        $user = self::user();
        if (!$user) {
            return false;
        }
        // Fallback seguro si un superadmin legado aún no tiene roles RBAC asignados
        if ((int)$user['is_admin'] === 10 && empty(UserModel::getRoleIds((int)$user['id']))) {
            return true;
        }
        return in_array($permission, self::permissions(), true);
    }

    public static function attempt($login, $password)
    {
        $login = trim((string)$login);
        $password = (string)$password;
        if ($login === '' || $password === '') {
            return false;
        }

        $user = UserModel::findByLogin($login);
        if (!$user || (int)$user['is_active'] !== 1) {
            return false;
        }

        $uid = (int)$user['id'];
        $authRow = Database::fetchOne(
            'SELECT password_hash FROM sys_user_auth WHERE user_id = ?',
            array($uid)
        );

        $valid = false;
        if ($authRow && !empty($authRow['password_hash'])) {
            $valid = password_verify($password, $authRow['password_hash']);
            if ($valid && password_needs_rehash($authRow['password_hash'], PASSWORD_DEFAULT)) {
                UserModel::saveModernPasswordHash($uid, $password);
            }
        } else {
            // Compatibilidad transitoria con hash legado del SIMA (`sha1(md5($pass))`)
            $legacyHash = sha1(md5($password));
            if (!empty($user['password']) && hash_equals((string)$user['password'], $legacyHash)) {
                $valid = true;
                UserModel::saveModernPasswordHash($uid, $password);
            }
        }

        if (!$valid) {
            return false;
        }

        // Asegurar que el usuario tenga al menos su rol equivalente si aún no fue mapeado
        UserModel::ensureInitialRole($uid, (int)$user['is_admin']);
        Database::execute(
            'UPDATE sys_user_auth SET last_login_at = NOW(), updated_at = NOW() WHERE user_id = ?',
            array($uid)
        );

        Session::regenerate();
        Session::set(self::SESSION_UID_KEY, $uid);
        self::$cachedUser = null;
        self::$cachedPerms = null;

        Audit::log('auth.login', 'user', $uid, 'Inicio de sesión exitoso');
        return true;
    }

    public static function logout()
    {
        $uid = self::id();
        if ($uid) {
            Audit::log('auth.logout', 'user', $uid, 'Cierre de sesión');
        }
        self::$cachedUser = null;
        self::$cachedPerms = null;
        Session::remove(self::SESSION_UID_KEY);
        Session::destroy();
    }
}
