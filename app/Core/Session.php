<?php
namespace App\Core;

/**
 * Manejo de sesión PHP completamente aislado del SIMA legado.
 * Usa cookie name y path propios para evitar colisiones en XAMPP.
 */
class Session
{
    public static function start()
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $name     = Env::get('SESSION_NAME', 'SIMA_APP_SESSID');
        $path     = Env::get('SESSION_COOKIE_PATH', '/');
        $lifetime = (int)Env::get('SESSION_LIFETIME', 17200);
        $secure   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

        @ini_set('session.gc_maxlifetime', (string)$lifetime);

        session_name($name);
        if (PHP_VERSION_ID >= 70300) {
            session_set_cookie_params(array(
                'lifetime' => $lifetime,
                'path'     => $path,
                'domain'   => '',
                'secure'   => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ));
        } else {
            session_set_cookie_params($lifetime, $path, '', $secure, true);
        }

        session_start();
    }

    public static function get($key, $default = null)
    {
        return isset($_SESSION[$key]) ? $_SESSION[$key] : $default;
    }

    public static function set($key, $value)
    {
        $_SESSION[$key] = $value;
    }

    public static function remove($key)
    {
        unset($_SESSION[$key]);
    }

    public static function regenerate()
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function destroy()
    {
        $_SESSION = array();
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public static function flash($type, $message)
    {
        $_SESSION['_flash'] = array(
            'type'    => $type,
            'message' => $message,
        );
    }

    public static function consumeFlash()
    {
        if (empty($_SESSION['_flash'])) {
            return null;
        }
        $flash = $_SESSION['_flash'];
        unset($_SESSION['_flash']);
        return $flash;
    }
}
