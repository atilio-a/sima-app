<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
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
// Evitar corridas superpuestas (Programador de tareas): lock de MySQL por conexión
$lockRow = \App\Core\Database::fetchOne("SELECT GET_LOCK('sima_wa_cron', 0) AS l");
if (!$lockRow || (int)$lockRow['l'] !== 1) {
    echo '[' . date('Y-m-d H:i:s') . "] Otra ejecución está en curso. Saliendo.\n";
    exit(0);
}
$result = ReminderService::processCron(30);

// Retención del log de webhooks (datos personales): por defecto 30 días
try {
    $purgados = ConfigService::purgeWebhookLog((int)Env::get('WHATSAPP_WEBHOOK_LOG_DIAS', 30));
    if ($purgados > 0) {
        echo '[' . date('Y-m-d H:i:s') . "] Log de webhooks: $purgados registros antiguos eliminados.\n";
    }
} catch (\Throwable $e) {
    echo '[' . date('Y-m-d H:i:s') . '] No se pudo purgar el log de webhooks: ' . $e->getMessage() . "\n";
}
$elapsed = round(microtime(true) - $t0, 2);

echo '[' . date('Y-m-d H:i:s') . "] Finalizado en {$elapsed}s. Procesados: {$result['procesados']}, Enviados: {$result['enviados']}, Fallidos: {$result['fallidos']}" .
     (!empty($result['motivo']) ? " ({$result['motivo']})" : '') . "\n";
