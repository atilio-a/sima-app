<?php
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
$res = ArcaService::processCron();
$elapsed = round(microtime(true) - $t0, 2);

echo '[' . date('Y-m-d H:i:s') . "] Cron ARCA finalizado en {$elapsed}s. Verificados: {$res['verificados']}, Reintentos exitosos: {$res['reintentos']}.\n";
