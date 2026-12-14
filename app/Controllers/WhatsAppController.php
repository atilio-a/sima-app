<?php
namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\View;
use App\Services\Arca\ArcaService;
use App\Services\WhatsApp\CloudApiClient;
use App\Services\WhatsApp\ConfigService;
use App\Services\WhatsApp\ErrorCatalog;
use App\Services\WhatsApp\PhoneNormalizer;
use App\Services\WhatsApp\ReminderService;

class WhatsAppController
{
    public function config()
    {
        ConfigService::applyTimezone();
        $cfg = ConfigService::getAllForUI();
        $lastWebhook = ConfigService::getLastWebhookLog();

        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
        $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
        $webhookUrl = $protocol . '://' . $host . View::url('/webhook/whatsapp');

        View::render('whatsapp/config', array(
            'title'       => 'Configuración de WhatsApp',
            'cfg'         => $cfg,
            'lastWebhook' => $lastWebhook,
            'webhookUrl'  => $webhookUrl,
        ));
    }

    public function saveConfig()
    {
        $userId = Auth::id();
        $servicioActivo = !empty($_POST['servicio_activo']) ? '1' : '0';
        $phoneNumberId  = isset($_POST['phone_number_id']) ? trim((string)$_POST['phone_number_id']) : '';

        if ($servicioActivo === '1') {
            if ($phoneNumberId === '') {
                View::json(array('ok' => false, 'error' => 'El Phone Number ID es obligatorio para activar el servicio.'));
            }
            $currToken = ConfigService::get('access_token');
            $newToken = isset($_POST['access_token']) ? trim((string)$_POST['access_token']) : '';
            if (empty($currToken) && $newToken === '') {
                View::json(array('ok' => false, 'error' => 'El Token de acceso es obligatorio para activar el servicio.'));
            }
        }

        $fields = array(
            'servicio_activo'          => $servicioActivo,
            'telefono_salida'          => isset($_POST['telefono_salida']) ? trim((string)$_POST['telefono_salida']) : '',
            'phone_number_id'          => $phoneNumberId,
            'waba_id'                  => isset($_POST['waba_id']) ? trim((string)$_POST['waba_id']) : '',
            'webhook_verify_token'     => isset($_POST['webhook_verify_token']) ? trim((string)$_POST['webhook_verify_token']) : '',
            'api_version'              => isset($_POST['api_version']) ? trim((string)$_POST['api_version']) : 'v21.0',
            'plantilla_24h'            => isset($_POST['plantilla_24h']) ? trim((string)$_POST['plantilla_24h']) : 'recordatorio_turno_24h',
            'plantilla_manana'         => isset($_POST['plantilla_manana']) ? trim((string)$_POST['plantilla_manana']) : 'recordatorio_turno_manana',
            'plantilla_idioma'         => isset($_POST['plantilla_idioma']) ? trim((string)$_POST['plantilla_idioma']) : 'es_AR',
            'nombre_centro'            => isset($_POST['nombre_centro']) ? trim((string)$_POST['nombre_centro']) : 'SIMA',
            'hora_recordatorio_manana' => isset($_POST['hora_recordatorio_manana']) ? trim((string)$_POST['hora_recordatorio_manana']) : '07:30',
            'franja_envio_desde'       => isset($_POST['franja_envio_desde']) ? trim((string)$_POST['franja_envio_desde']) : '09:00',
            'franja_envio_hasta'       => isset($_POST['franja_envio_hasta']) ? trim((string)$_POST['franja_envio_hasta']) : '20:00',
            'zona_horaria'             => isset($_POST['zona_horaria']) ? trim((string)$_POST['zona_horaria']) : 'America/Argentina/Jujuy',
            'max_reintentos'           => (string)(isset($_POST['max_reintentos']) ? (int)$_POST['max_reintentos'] : 3),
        );

        foreach ($fields as $k => $v) {
            ConfigService::set($k, $v, $userId);
        }

        if (!empty($_POST['access_token'])) {
            $rawToken = trim((string)$_POST['access_token']);
            if (strpos($rawToken, '*') === false) {
                ConfigService::set('access_token', $rawToken, $userId);
            }
        }
        if (!empty($_POST['app_secret'])) {
            $rawSecret = trim((string)$_POST['app_secret']);
            if (strpos($rawSecret, '*') === false) {
                ConfigService::set('app_secret', $rawSecret, $userId);
            }
        }

        Audit::log('whatsapp.config.save', 'whatsapp_config', null, 'Configuración de WhatsApp actualizada');
        View::json(array('ok' => true, 'mensaje' => 'Configuración guardada correctamente.'));
    }

    public function testConnection()
    {
        $phoneId = isset($_POST['phone_number_id']) ? trim((string)$_POST['phone_number_id']) : null;
        $token   = isset($_POST['access_token']) ? trim((string)$_POST['access_token']) : null;
        $version = isset($_POST['api_version']) ? trim((string)$_POST['api_version']) : null;

        if (empty($token) || strpos($token, '*') !== false) {
            $token = ConfigService::get('access_token');
        }
        if (empty($phoneId)) {
            $phoneId = ConfigService::get('phone_number_id');
        }

        $client = new CloudApiClient($phoneId, $token, $version);
        $res = $client->testConnection();

        if ($res['ok']) {
            $warning = null;
            $salida = ConfigService::get('telefono_salida');
            if (!empty($salida)) {
                $cSal = preg_replace('/\D/', '', $salida);
                $cDis = preg_replace('/\D/', '', (string)$res['display_phone_number']);
                if ($cSal !== '' && $cDis !== '' && strpos($cDis, $cSal) === false && strpos($cSal, $cDis) === false) {
                    $warning = "Atención: el número configurado ($salida) no coincide con el número real de Meta ({$res['display_phone_number']}).";
                }
            }
            $res['warning'] = $warning;
        }
        View::json($res);
    }

    public function testSend()
    {
        $phone = isset($_POST['telefono']) ? trim((string)$_POST['telefono']) : '';
        $tpl   = isset($_POST['plantilla']) ? trim((string)$_POST['plantilla']) : 'recordatorio_turno_24h';

        if ($phone === '') {
            View::json(array('ok' => false, 'error' => 'Debe ingresar un número de teléfono para la prueba.'));
        }
        $norm = PhoneNormalizer::normalize($phone);
        if (!$norm['valido']) {
            View::json(array('ok' => false, 'error' => 'Teléfono inválido: ' . $norm['error']));
        }

        $cfg = ConfigService::getAllDecrypted();
        $client = new CloudApiClient($cfg['phone_number_id'], $cfg['access_token'], $cfg['api_version']);
        $idioma = !empty($cfg['plantilla_idioma']) ? $cfg['plantilla_idioma'] : 'es_AR';
        $centro = !empty($cfg['nombre_centro']) ? $cfg['nombre_centro'] : 'SIMA';
        $res = $client->sendTemplateMessage($norm['e164'], $tpl, $idioma, array('Prueba', date('d/m/Y'), date('H:i'), $centro));

        if ($res['ok']) {
            View::json(array(
                'ok'            => true,
                'wa_message_id' => $res['wa_message_id'],
                'telefono'      => $norm['legible'],
                'mensaje'       => 'Mensaje de prueba enviado exitosamente a ' . $norm['legible'],
            ));
        }
        View::json(array(
            'ok'      => false,
            'error'   => "Error al enviar: [{$res['error_code']}] {$res['error_reason']}",
            'detalle' => $res['error_detail'],
        ));
    }

    public function reminders()
    {
        ConfigService::applyTimezone();

        $fecha         = !empty($_GET['fecha']) ? $_GET['fecha'] : date('Y-m-d');
        $criterioFecha = (isset($_GET['criterio_fecha']) && $_GET['criterio_fecha'] === 'turno') ? 'turno' : 'programada';
        $estado        = isset($_GET['estado']) ? trim((string)$_GET['estado']) : '';
        $tipo          = isset($_GET['tipo']) ? trim((string)$_GET['tipo']) : '';
        $q             = isset($_GET['q']) ? trim((string)$_GET['q']) : '';
        $shortcut      = isset($_GET['shortcut']) ? trim((string)$_GET['shortcut']) : '';
        $page          = isset($_GET['p']) ? max(1, (int)$_GET['p']) : 1;
        $limit         = 25;

        $filters = array(
            'fecha'          => $fecha,
            'criterio_fecha' => $criterioFecha,
            'estado'         => $estado,
            'tipo'           => $tipo,
            'q'              => $q,
        );
        if ($shortcut === 'pendientes') {
            $filters['shortcut_pendientes'] = true;
        } elseif ($shortcut === 'errores') {
            $filters['shortcut_errores'] = true;
        }

        $summary = ReminderService::getSummaryCounts($fecha, $criterioFecha);
        $totalRecords = ReminderService::countFiltered($filters);
        $reminders = ReminderService::getFiltered($filters, $page, $limit);
        $totalPages = (int)ceil($totalRecords / $limit);

        View::render('whatsapp/reminders', array(
            'title'         => 'Recordatorios de WhatsApp',
            'fecha'         => $fecha,
            'criterioFecha' => $criterioFecha,
            'estado'        => $estado,
            'tipo'          => $tipo,
            'q'             => $q,
            'shortcut'      => $shortcut,
            'page'          => $page,
            'totalPages'    => $totalPages,
            'totalRecords'  => $totalRecords,
            'summary'       => $summary,
            'reminders'     => $reminders,
        ));
    }

    public function detail()
    {
        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        $rem = ReminderService::findById($id);
        if (!$rem) {
            View::json(array('ok' => false, 'error' => 'Recordatorio no encontrado.'));
        }

        $events = ReminderService::getEvents($id);
        $vars = !empty($rem['variables_json']) ? json_decode($rem['variables_json'], true) : array();

        View::json(array(
            'ok'       => true,
            'reminder' => array(
                'id'                => (int)$rem['id'],
                'turno_id'          => (int)$rem['turno_id'],
                'paciente_id'       => (int)$rem['paciente_id'],
                'paciente_nombre'   => $rem['pacient_lastname'] . ', ' . $rem['pacient_name'],
                'paciente_dni'      => $rem['pacient_dni'],
                'turno_fecha'       => $rem['turno_fecha'] ? date('d/m/Y', strtotime($rem['turno_fecha'])) : '-',
                'turno_hora'        => $rem['turno_hora'],
                'medico'            => !empty($rem['medic_name']) ? ($rem['medic_name'] . ' ' . $rem['medic_lastname']) : 'No asignado',
                'estudio'           => !empty($rem['estudio_nombre']) ? $rem['estudio_nombre'] : 'Consulta / Turno general',
                'tipo'              => ($rem['tipo'] === '24h' ? '24 hs antes' : 'Mañana del turno'),
                'estado'            => $rem['estado'],
                'telefono'          => PhoneNormalizer::formatE164($rem['telefono_destino']),
                'plantilla'         => $rem['plantilla'],
                'variables'         => $vars,
                'fecha_programada'  => date('d/m/Y H:i', strtotime($rem['fecha_programada'])),
                'fecha_envio'       => !empty($rem['fecha_envio']) ? date('d/m/Y H:i:s', strtotime($rem['fecha_envio'])) : null,
                'intentos'          => (int)$rem['intentos'],
                'proximo_reintento' => !empty($rem['proximo_reintento']) ? date('d/m/Y H:i:s', strtotime($rem['proximo_reintento'])) : null,
                'wa_message_id'     => $rem['wa_message_id'],
                'error_codigo'      => $rem['error_codigo'],
                'error_motivo'      => $rem['error_motivo'],
                'error_detalle'     => $rem['error_detalle'],
                'origen_envio'      => $rem['origen_envio'],
            ),
            'events'   => array_map(function ($ev) {
                return array(
                    'evento'  => $ev['evento'],
                    'detalle' => $ev['detalle'],
                    'usuario' => !empty($ev['user_name']) ? ($ev['user_name'] . ' ' . $ev['user_lastname']) : 'Sistema',
                    'fecha'   => date('d/m/Y H:i:s', strtotime($ev['created_at'])),
                );
            }, $events),
        ));
    }

    public function sendSingle()
    {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        if ($id <= 0) {
            View::json(array('ok' => false, 'error' => 'ID inválido.'));
        }
        $res = ReminderService::sendReminder($id, Auth::id(), 'manual', true);
        if ($res['ok']) {
            View::json(array('ok' => true, 'mensaje' => 'Recordatorio enviado exitosamente.', 'wa_message_id' => $res['wa_message_id']));
        }
        View::json(array(
            'ok'     => false,
            'codigo' => $res['codigo'],
            'motivo' => $res['motivo'],
            'error'  => 'No se pudo enviar: ' . $res['motivo'],
        ));
    }

    public function sendBatch()
    {
        $ids = (isset($_POST['ids']) && is_array($_POST['ids'])) ? $_POST['ids'] : array();
        if (empty($ids)) {
            View::json(array('ok' => false, 'error' => 'No se enviaron identificadores.'));
        }

        $enviados = 0;
        $fallidos = 0;
        $errores = array();
        $uid = Auth::id();

        foreach ($ids as $rawId) {
            $id = (int)$rawId;
            if ($id <= 0) {
                continue;
            }
            $res = ReminderService::sendReminder($id, $uid, 'manual', true);
            if ($res['ok']) {
                $enviados++;
            } else {
                $fallidos++;
                $errores[] = array('id' => $id, 'codigo' => $res['codigo'], 'motivo' => $res['motivo']);
            }
            usleep(100000);
        }

        View::json(array(
            'ok'         => true,
            'procesados' => ($enviados + $fallidos),
            'enviados'   => $enviados,
            'fallidos'   => $fallidos,
            'errores'    => $errores,
        ));
    }

    public function generateReminders()
    {
        $days = isset($_POST['days']) ? max(1, min(14, (int)$_POST['days'])) : 5;
        $count = ReminderService::generateUpcomingReminders($days);
        View::json(array(
            'ok'      => true,
            'count'   => $count,
            'mensaje' => "Se procesaron $count turnos para recordatorios de los próximos $days días.",
        ));
    }

    public function webhookVerify()
    {
        ConfigService::applyTimezone();
        $verifyToken = ConfigService::get('webhook_verify_token');
        $mode      = isset($_GET['hub_mode']) ? $_GET['hub_mode'] : (isset($_GET['hub.mode']) ? $_GET['hub.mode'] : '');
        $token     = isset($_GET['hub_verify_token']) ? $_GET['hub_verify_token'] : (isset($_GET['hub.verify_token']) ? $_GET['hub.verify_token'] : '');
        $challenge = isset($_GET['hub_challenge']) ? $_GET['hub_challenge'] : (isset($_GET['hub.challenge']) ? $_GET['hub.challenge'] : '');

        if ($mode === 'subscribe' && !empty($token) && !empty($verifyToken) && hash_equals($verifyToken, $token)) {
            http_response_code(200);
            header('Content-Type: text/plain');
            echo $challenge;
            exit;
        }
        http_response_code(403);
        echo 'Verificación fallida';
        exit;
    }

    public function webhookReceive()
    {
        ConfigService::applyTimezone();
        $rawBody = (string)file_get_contents('php://input');
        $appSecret = ConfigService::get('app_secret');
        $firmaOk = false;

        if (!empty($appSecret)) {
            $sig = isset($_SERVER['HTTP_X_HUB_SIGNATURE_256']) ? $_SERVER['HTTP_X_HUB_SIGNATURE_256'] : '';
            if (!empty($sig) && substr($sig, 0, 7) === 'sha256=') {
                $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $appSecret);
                $firmaOk = hash_equals($expected, $sig);
            }
            if (!$firmaOk) {
                ConfigService::logWebhook($rawBody, false);
                http_response_code(403);
                echo 'Firma inválida';
                exit;
            }
        } else {
            // Sin app_secret no hay forma de autenticar a Meta: no procesar eventos anónimos
            ConfigService::logWebhook($rawBody, false);
            http_response_code(403);
            echo 'Webhook deshabilitado: configure el App Secret';
            exit;
        }

        ConfigService::logWebhook($rawBody, $firmaOk);
        ConfigService::set('ultimo_webhook_recibido', date('Y-m-d H:i:s'));

        $payload = json_decode($rawBody, true);
        if (!empty($payload['entry'])) {
            foreach ($payload['entry'] as $entry) {
                if (empty($entry['changes'])) {
                    continue;
                }
                foreach ($entry['changes'] as $change) {
                    $val = isset($change['value']) ? $change['value'] : array();
                    if (!empty($val['statuses'])) {
                        foreach ($val['statuses'] as $ev) {
                            $waId = isset($ev['id']) ? $ev['id'] : '';
                            $st   = isset($ev['status']) ? $ev['status'] : '';
                            $errCode = null;
                            $errReason = null;
                            $errDetail = null;
                            if (!empty($ev['errors'][0])) {
                                $err = $ev['errors'][0];
                                $errCode = isset($err['code']) ? (string)$err['code'] : 'ERROR_META';
                                $errDetail = isset($err['message']) ? $err['message'] : '';
                                if (isset($err['error_data']['details'])) {
                                    $errDetail .= ' - ' . $err['error_data']['details'];
                                }
                                $errReason = ErrorCatalog::getText($errCode, $errDetail);
                            }
                            if ($waId !== '' && $st !== '') {
                                ReminderService::updateFromWebhook($waId, $st, $errCode, $errReason, $errDetail);
                                ArcaService::updateEnvioFromWebhook($waId, $st, $errCode, $errReason, $errDetail);
                            }
                        }
                    }

                    if (!empty($val['messages'])) {
                        foreach ($val['messages'] as $msg) {
                            $from = isset($msg['from']) ? $msg['from'] : '';
                            if ((isset($msg['type']) ? $msg['type'] : '') === 'text' && isset($msg['text']['body'])) {
                                $clean = str_replace(array('Á', 'É', 'Í', 'Ó', 'Ú'), array('A', 'E', 'I', 'O', 'U'), mb_strtoupper(trim($msg['text']['body']), 'UTF-8'));
                                if ($clean === 'BAJA' || $clean === 'STOP') {
                                    ReminderService::handleIncomingOptOut($from, $clean);
                                }
                            }
                        }
                    }
                }
            }
        }

        http_response_code(200);
        echo 'EVENT_RECEIVED';
        exit;
    }
}
