<?php
/**
 * Cron CLI: Enviar recordatorios de WhatsApp pendientes
 * Uso: php cron/whatsapp_enviar_pendientes.php
 */

if (php_sapi_name() === 'cli') {
    @set_time_limit(0);
}

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Core\Env;
use App\Services\WhatsApp\ConfigService;
use App\Services\WhatsApp\ReminderService;

Env::load(dirname(__DIR__) . '/.env');
ConfigService::applyTimezone();

$t0 = microtime(true);
echo '[' . date('Y-m-d H:i:s') . "] Iniciando cron WhatsApp...\n";
$result = ReminderService::processCron(30);
$elapsed = round(microtime(true) - $t0, 2);

echo '[' . date('Y-m-d H:i:s') . "] Finalizado en {$elapsed}s. Procesados: {$result['procesados']}, Enviados: {$result['enviados']}, Fallidos: {$result['fallidos']}" .
     (!empty($result['motivo']) ? " ({$result['motivo']})" : '') . "\n";
