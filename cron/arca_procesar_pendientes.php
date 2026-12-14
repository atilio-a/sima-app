<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * Cron CLI: ARCA recuperación de timeouts y reintentos de envío
 * Uso: php cron/arca_procesar_pendientes.php
 */

if (php_sapi_name() === 'cli') {
    @set_time_limit(0);
}

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Core\Env;
use App\Services\Arca\ArcaService;

Env::load(dirname(__DIR__) . '/.env');
date_default_timezone_set(Env::get('APP_TIMEZONE', 'America/Argentina/Buenos_Aires'));

$t0 = microtime(true);
echo '[' . date('Y-m-d H:i:s') . "] Iniciando cron ARCA...\n";
// Evitar corridas superpuestas (Programador de tareas): lock de MySQL por conexión
$lockRow = \App\Core\Database::fetchOne("SELECT GET_LOCK('sima_arca_cron', 0) AS l");
if (!$lockRow || (int)$lockRow['l'] !== 1) {
    echo '[' . date('Y-m-d H:i:s') . "] Otra ejecución está en curso. Saliendo.\n";
    exit(0);
}
$res = ArcaService::processCron();
$elapsed = round(microtime(true) - $t0, 2);

echo '[' . date('Y-m-d H:i:s') . "] Cron ARCA finalizado en {$elapsed}s. Verificados: {$res['verificados']}, Reintentos exitosos: {$res['reintentos']}.\n";
