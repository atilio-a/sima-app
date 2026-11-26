<?php
namespace App\Core;

/**
 * Protección CSRF para formularios HTML y peticiones AJAX.
 */
class Csrf
{
    const SESSION_KEY = '_csrf_token';

    public static function token()
    {
        $token = Session::get(self::SESSION_KEY);
        if (empty($token)) {
            $token = bin2hex(random_bytes(32));
            Session::set(self::SESSION_KEY, $token);
        }
        return $token;
    }

    public static function input()
    {
        $token = htmlspecialchars(self::token(), ENT_QUOTES, 'UTF-8');
        return '<input type="hidden" name="_csrf" value="' . $token . '">';
    }

    public static function verify($provided = null)
    {
        $expected = Session::get(self::SESSION_KEY, '');
        if ($expected === '') {
            return false;
        }

        if ($provided === null) {
            if (isset($_POST['_csrf'])) {
                $provided = $_POST['_csrf'];
            } elseif (isset($_SERVER['HTTP_X_CSRF_TOKEN'])) {
                $provided = $_SERVER['HTTP_X_CSRF_TOKEN'];
            } else {
                $provided = '';
            }
        }

        return is_string($provided) && hash_equals($expected, $provided);
    }
}
