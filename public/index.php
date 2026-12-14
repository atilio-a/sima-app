<?php
/**
 * Front Controller - SIMA Gestión (PHP 7.4+ / 8.x Compatible)
 */

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Core\Env;
use App\Core\Router;
use App\Core\Session;
use App\Controllers\ArcaController;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\RoleController;
use App\Controllers\UserController;
use App\Controllers\WhatsAppController;

Env::load(dirname(__DIR__) . '/.env');
date_default_timezone_set(Env::get('APP_TIMEZONE', 'America/Argentina/Buenos_Aires'));

if (Env::get('APP_DEBUG', 'false') === 'true') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_DEPRECATED);
    ini_set('display_errors', '0');
}

// Manejador global: registra la excepción y muestra un error genérico (sin filtrar detalles en producción)
set_exception_handler(function ($e) {
    $logDir = dirname(__DIR__) . '/storage/logs';
    if (is_dir($logDir) || @mkdir($logDir, 0750, true)) {
        @error_log('[' . date('Y-m-d H:i:s') . '] ' . get_class($e) . ': ' . $e->getMessage() . ' en ' .
            $e->getFile() . ':' . $e->getLine() . "\n" . $e->getTraceAsString() . "\n", 3, $logDir . '/app.log');
    }
    if (!headers_sent()) {
        http_response_code(500);
    }
    $debug = Env::get('APP_DEBUG', 'false') === 'true';
    $accept = isset($_SERVER['HTTP_ACCEPT']) ? (string)$_SERVER['HTTP_ACCEPT'] : '';
    $isAjax = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || strpos($accept, 'application/json') !== false;
    $msg = $debug ? $e->getMessage() : 'Ocurrió un error interno. Intente nuevamente o contacte al administrador.';
    if ($isAjax) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(array('ok' => false, 'error' => $msg));
    } else {
        echo '<!DOCTYPE html><meta charset="utf-8"><title>Error</title><div style="font-family:sans-serif;padding:2em">' .
            '<h3>Error interno</h3><p>' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</p>' .
            ($debug ? '<pre>' . htmlspecialchars($e->getTraceAsString(), ENT_QUOTES, 'UTF-8') . '</pre>' : '') . '</div>';
    }
});

Session::start();

$router = new Router();

// Autenticación
$router->get('/login', array(AuthController::class, 'showLogin'));
$router->post('/login', array(AuthController::class, 'login'));
$router->post('/logout', array(AuthController::class, 'logout'), array('auth' => true));
$router->get('/perfil/password', array(AuthController::class, 'showChangePassword'), array('auth' => true));
$router->post('/perfil/password', array(AuthController::class, 'changePassword'), array('auth' => true));

// Panel principal
$router->get('/', array(DashboardController::class, 'index'), array('auth' => true, 'permission' => 'dashboard.view'));

// Gestión de Usuarios y Roles (RBAC)
$router->get('/usuarios', array(UserController::class, 'index'), array('auth' => true, 'permission' => 'users.view'));
$router->get('/usuarios/nuevo', array(UserController::class, 'createForm'), array('auth' => true, 'permission' => 'users.manage'));
$router->post('/usuarios/nuevo', array(UserController::class, 'store'), array('auth' => true, 'permission' => 'users.manage'));
$router->get('/usuarios/editar', array(UserController::class, 'editForm'), array('auth' => true, 'permission' => 'users.manage'));
$router->post('/usuarios/editar', array(UserController::class, 'update'), array('auth' => true, 'permission' => 'users.manage'));

$router->get('/roles', array(RoleController::class, 'index'), array('auth' => true, 'permission' => 'roles.view'));
$router->get('/roles/nuevo', array(RoleController::class, 'createForm'), array('auth' => true, 'permission' => 'roles.manage'));
$router->post('/roles/nuevo', array(RoleController::class, 'store'), array('auth' => true, 'permission' => 'roles.manage'));
$router->get('/roles/editar', array(RoleController::class, 'editForm'), array('auth' => true, 'permission' => 'roles.manage'));
$router->post('/roles/editar', array(RoleController::class, 'update'), array('auth' => true, 'permission' => 'roles.manage'));

// Módulo WhatsApp
$router->get('/whatsapp/config', array(WhatsAppController::class, 'config'), array('auth' => true, 'permission' => 'whatsapp.config'));
$router->post('/whatsapp/config', array(WhatsAppController::class, 'saveConfig'), array('auth' => true, 'permission' => 'whatsapp.config', 'json' => true));
$router->post('/whatsapp/test-connection', array(WhatsAppController::class, 'testConnection'), array('auth' => true, 'permission' => 'whatsapp.config', 'json' => true));
$router->post('/whatsapp/test-send', array(WhatsAppController::class, 'testSend'), array('auth' => true, 'permission' => 'whatsapp.config', 'json' => true));

$router->get('/whatsapp/recordatorios', array(WhatsAppController::class, 'reminders'), array('auth' => true, 'permission' => 'whatsapp.view'));
$router->get('/whatsapp/detalle', array(WhatsAppController::class, 'detail'), array('auth' => true, 'permission' => 'whatsapp.view', 'json' => true));
$router->post('/whatsapp/enviar', array(WhatsAppController::class, 'sendSingle'), array('auth' => true, 'permission' => 'whatsapp.send', 'json' => true));
$router->post('/whatsapp/enviar-lote', array(WhatsAppController::class, 'sendBatch'), array('auth' => true, 'permission' => 'whatsapp.send', 'json' => true));
$router->post('/whatsapp/generar', array(WhatsAppController::class, 'generateReminders'), array('auth' => true, 'permission' => 'whatsapp.send', 'json' => true));

// Webhook público de Meta (sin sesión ni CSRF)
$router->get('/webhook/whatsapp', array(WhatsAppController::class, 'webhookVerify'), array('auth' => false, 'csrf' => false));
$router->post('/webhook/whatsapp', array(WhatsAppController::class, 'webhookReceive'), array('auth' => false, 'csrf' => false));

// Módulo ARCA (Atenciones, Comprobantes y Configuración)
$router->get('/arca/atenciones', array(ArcaController::class, 'atenciones'), array('auth' => true, 'permission' => 'arca.view'));
$router->get('/arca/atenciones/datos', array(ArcaController::class, 'getConsultaFactura'), array('auth' => true, 'permission' => 'arca.view', 'json' => true));
$router->post('/arca/emitir', array(ArcaController::class, 'generarFactura'), array('auth' => true, 'permission' => 'arca.emit', 'json' => true));

$router->get('/arca/comprobantes', array(ArcaController::class, 'comprobantes'), array('auth' => true, 'permission' => 'arca.view'));
$router->get('/arca/comprobantes/detalle', array(ArcaController::class, 'detalleComprobante'), array('auth' => true, 'permission' => 'arca.view', 'json' => true));
$router->get('/arca/pdf', array(ArcaController::class, 'descargarPdf'), array('auth' => true, 'permission' => 'arca.send'));
$router->get('/arca/exportar-csv', array(ArcaController::class, 'exportarCsv'), array('auth' => true, 'permission' => 'arca.send'));
$router->post('/arca/reenviar', array(ArcaController::class, 'reenviar'), array('auth' => true, 'permission' => 'arca.send', 'json' => true));
$router->post('/arca/anular', array(ArcaController::class, 'anular'), array('auth' => true, 'permission' => 'arca.void', 'json' => true));

$router->get('/arca/config', array(ArcaController::class, 'config'), array('auth' => true, 'permission' => 'arca.config'));
$router->post('/arca/config/guardar', array(ArcaController::class, 'saveConfig'), array('auth' => true, 'permission' => 'arca.config', 'json' => true));
$router->post('/arca/config/emisor', array(ArcaController::class, 'saveEmisor'), array('auth' => true, 'permission' => 'arca.config', 'json' => true));
$router->post('/arca/config/csr', array(ArcaController::class, 'generateCsr'), array('auth' => true, 'permission' => 'arca.config', 'json' => true));
$router->post('/arca/config/certificado', array(ArcaController::class, 'uploadCert'), array('auth' => true, 'permission' => 'arca.config', 'json' => true));
$router->post('/arca/config/puntos-venta', array(ArcaController::class, 'syncPuntosVenta'), array('auth' => true, 'permission' => 'arca.config', 'json' => true));
$router->post('/arca/config/sync-params', array(ArcaController::class, 'syncParams'), array('auth' => true, 'permission' => 'arca.config', 'json' => true));
$router->post('/arca/config/categorias', array(ArcaController::class, 'saveCategoriasEstudio'), array('auth' => true, 'permission' => 'arca.config', 'json' => true));
$router->post('/arca/config/test', array(ArcaController::class, 'testConnection'), array('auth' => true, 'permission' => 'arca.config', 'json' => true));
$router->post('/arca/config/test-email', array(ArcaController::class, 'testEmail'), array('auth' => true, 'permission' => 'arca.config', 'json' => true));

$router->dispatch();
