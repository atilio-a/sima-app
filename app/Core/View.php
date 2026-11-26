<?php
namespace App\Core;

/**
 * Renderizador de vistas y helpers de URL / escape HTML.
 */
class View
{
    public static function render($viewName, array $data = array(), $layout = 'layouts/app')
    {
        $viewsDir = dirname(dirname(__DIR__)) . '/views/';
        $viewFile = $viewsDir . $viewName . '.php';
        if (!file_exists($viewFile)) {
            throw new \RuntimeException('Vista no encontrada: ' . $viewName);
        }

        extract($data, EXTR_SKIP);
        ob_start();
        include $viewFile;
        $content = ob_get_clean();

        if ($layout === null) {
            echo $content;
            return;
        }

        $layoutFile = $viewsDir . $layout . '.php';
        if (!file_exists($layoutFile)) {
            throw new \RuntimeException('Layout no encontrado: ' . $layout);
        }
        include $layoutFile;
    }

    public static function e($value)
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }

    public static function url($path = '')
    {
        $base = rtrim((string)Env::get('APP_BASE_PATH', ''), '/');
        $clean = '/' . ltrim((string)$path, '/');
        if ($clean === '/') {
            return $base !== '' ? $base . '/' : '/';
        }
        return $base . $clean;
    }

    public static function asset($path)
    {
        return self::url('assets/' . ltrim((string)$path, '/'));
    }

    public static function redirect($path)
    {
        header('Location: ' . self::url($path));
        exit;
    }

    public static function json(array $payload, $statusCode = 200)
    {
        http_response_code((int)$statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload);
        exit;
    }
}
