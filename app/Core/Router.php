<?php
namespace App\Core;

/**
 * Router HTTP liviano con soporte de middleware de autenticación, permisos y CSRF.
 */
class Router
{
    private $routes = array();

    public function get($path, $handler, array $options = array())
    {
        $this->add('GET', $path, $handler, $options);
    }

    public function post($path, $handler, array $options = array())
    {
        $this->add('POST', $path, $handler, $options);
    }

    public function any($path, $handler, array $options = array())
    {
        $this->add('GET', $path, $handler, $options);
        $this->add('POST', $path, $handler, $options);
    }

    private function add($method, $path, $handler, array $options)
    {
        $this->routes[] = array(
            'method'  => $method,
            'path'    => '/' . trim($path, '/'),
            'handler' => $handler,
            'options' => $options,
        );
    }

    public function dispatch()
    {
        $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
        $uriPath = isset($_SERVER['REQUEST_URI']) ? parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) : '/';

        $basePath = rtrim((string)Env::get('APP_BASE_PATH', ''), '/');
        if ($basePath !== '' && strpos($uriPath, $basePath) === 0) {
            $uriPath = substr($uriPath, strlen($basePath));
        } else {
            $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
            if ($scriptDir !== '' && $scriptDir !== '/' && strpos($uriPath, $scriptDir) === 0) {
                $uriPath = substr($uriPath, strlen($scriptDir));
            }
        }

        $routePath = '/' . trim((string)$uriPath, '/');
        // Soporte alternativo por query ?r=/ruta por si mod_rewrite está desactivado
        if (isset($_GET['r']) && $_GET['r'] !== '') {
            $routePath = '/' . trim((string)$_GET['r'], '/');
        }

        foreach ($this->routes as $route) {
            if ($route['method'] === $method && $route['path'] === $routePath) {
                $opts = $route['options'];
                $isJson = !empty($opts['json']);

                if (!empty($opts['auth']) && !Auth::check()) {
                    if ($isJson) {
                        View::json(array('ok' => false, 'error' => 'Sesión expirada. Inicie sesión nuevamente.'), 401);
                    }
                    View::redirect('/login');
                }

                if (!empty($opts['permission']) && !Auth::can($opts['permission'])) {
                    if ($isJson) {
                        View::json(array('ok' => false, 'error' => 'No tiene permisos para realizar esta acción.'), 403);
                    }
                    http_response_code(403);
                    View::render('errors/403', array('title' => 'Acceso Denegado'));
                    return;
                }

                if ($method === 'POST' && !isset($opts['csrf'])) {
                    $opts['csrf'] = true;
                }
                if ($method === 'POST' && !empty($opts['csrf']) && !Csrf::verify()) {
                    if ($isJson) {
                        View::json(array('ok' => false, 'error' => 'Token de seguridad CSRF inválido. Recargue la página.'), 419);
                    }
                    Session::flash('danger', 'Token de seguridad inválido o sesión expirada. Intente nuevamente.');
                    View::redirect($routePath);
                }

                $handler = $route['handler'];
                $class = $handler[0];
                $action = $handler[1];
                $controller = new $class();
                $controller->$action();
                return;
            }
        }

        http_response_code(404);
        View::render('errors/404', array('title' => 'Página no encontrada'));
    }
}
