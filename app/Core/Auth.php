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

    /** @var bool|null true si no existe ningún administrador RBAC activo (cache por request) */
    private static $noRbacAdmins = null;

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
        // Fallback de arranque: un superadmin legado conserva acceso total solo mientras
        // no exista ningún administrador RBAC activo (evita quedar sin acceso tras migrar).
        if ((int)$user['is_admin'] === 10) {
            if (self::$noRbacAdmins === null) {
                self::$noRbacAdmins = (UserModel::countActiveAdmins() === 0);
            }
            if (self::$noRbacAdmins) {
                return true;
            }
        }
        return in_array($permission, self::permissions(), true);
    }

    /** Máximo de intentos fallidos por IP en la ventana de bloqueo. */
    const MAX_FAILED_ATTEMPTS = 10;
    const LOCKOUT_MINUTES = 15;

    public static function isLockedOut()
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? substr((string)$_SERVER['REMOTE_ADDR'], 0, 45) : null;
        if ($ip === null) {
            return false;
        }
        try {
            $row = Database::fetchOne(
                "SELECT COUNT(*) c FROM sys_audit_log WHERE accion = 'auth.fail' AND ip = ? " .
                'AND created_at >= (NOW() - INTERVAL ' . (int)self::LOCKOUT_MINUTES . ' MINUTE)',
                array($ip)
            );
            return $row && (int)$row['c'] >= self::MAX_FAILED_ATTEMPTS;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Verifica la contraseña de un usuario (fila de `user`) sin efectos sobre la sesión.
     * Fuente de verdad: `user.password` (legado) si existe, porque el SIMA viejo puede cambiarla;
     * si no, el hash moderno de `sys_user_auth`. Sincroniza el hash moderno cuando corresponde.
     */
    private static function verifyUserPassword(array $user, $password)
    {
        $uid = (int)$user['id'];
        $authRow = Database::fetchOne('SELECT password_hash FROM sys_user_auth WHERE user_id = ?', array($uid));
        $modernHash = ($authRow && !empty($authRow['password_hash'])) ? $authRow['password_hash'] : null;

        if (!empty($user['password'])) {
            $valid = hash_equals((string)$user['password'], sha1(md5($password)));
            $modernOk = $modernHash !== null && password_verify($password, $modernHash);
            if ($valid && (!$modernOk || password_needs_rehash($modernHash, PASSWORD_DEFAULT))) {
                UserModel::saveModernPasswordHash($uid, $password);
            }
            return $valid;
        }

        if ($modernHash === null) {
            return false;
        }
        $valid = password_verify($password, $modernHash);
        if ($valid && password_needs_rehash($modernHash, PASSWORD_DEFAULT)) {
            UserModel::saveModernPasswordHash($uid, $password);
        }
        return $valid;
    }

    /**
     * Verifica la contraseña del usuario autenticado (para cambio de contraseña).
     */
    public static function verifyPassword($userId, $password)
    {
        $user = Database::fetchOne('SELECT * FROM user WHERE id = ? LIMIT 1', array((int)$userId));
        if (!$user || (string)$password === '') {
            return false;
        }
        return self::verifyUserPassword($user, (string)$password);
    }

    public static function attempt($login, $password)
    {
        $login = trim((string)$login);
        $password = (string)$password;
        if ($login === '' || $password === '') {
            return false;
        }

        if (self::isLockedOut()) {
            Audit::log('auth.locked', 'user', null, 'Login bloqueado por exceso de intentos: ' . substr($login, 0, 60));
            return false;
        }

        $user = UserModel::findByLogin($login);
        if (!$user || (int)$user['is_active'] !== 1) {
            // Igualar tiempo de respuesta para no revelar si el usuario existe
            password_verify($password, '$2y$10$Cjj1VJQZsyUjt5AcctjwwO9ty1FO5C5Dyk7iJ3ZLw2.YCTKFxdGSu');
            Audit::log('auth.fail', 'user', $user ? (int)$user['id'] : null, 'Login fallido: ' . substr($login, 0, 60));
            return false;
        }

        $uid = (int)$user['id'];
        $hadModernHash = Database::fetchOne('SELECT user_id FROM sys_user_auth WHERE user_id = ?', array($uid)) !== null;

        if (!self::verifyUserPassword($user, $password)) {
            Audit::log('auth.fail', 'user', $uid, 'Login fallido: ' . substr($login, 0, 60));
            return false;
        }

        // Mapeo inicial de rol solo en el primer ingreso desde el SIMA legado,
        // para no reasignar roles que un administrador quitó a propósito.
        if (!$hadModernHash) {
            UserModel::ensureInitialRole($uid, (int)$user['is_admin']);
        }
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
