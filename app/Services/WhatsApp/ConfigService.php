<?php
namespace App\Services\WhatsApp;

use App\Core\Crypto;
use App\Core\Database;

class ConfigService
{
    private static $encryptedKeys = array('access_token', 'app_secret');

    private static $defaults = array(
        'servicio_activo'          => '0',
        'telefono_salida'          => '',
        'phone_number_id'          => '',
        'waba_id'                  => '',
        'access_token'             => '',
        'app_secret'               => '',
        'webhook_verify_token'     => '',
        'api_version'              => 'v21.0',
        'plantilla_24h'            => 'recordatorio_turno_24h',
        'plantilla_manana'         => 'recordatorio_turno_manana',
        'plantilla_idioma'         => 'es_AR',
        'nombre_centro'            => 'SIMA',
        'hora_recordatorio_manana' => '07:30',
        'franja_envio_desde'       => '09:00',
        'franja_envio_hasta'       => '20:00',
        'zona_horaria'             => 'America/Argentina/Jujuy',
        'max_reintentos'           => '3',
        'ultimo_envio_exitoso'     => '',
        'ultimo_webhook_recibido'  => '',
    );

    public static function get($key, $default = null)
    {
        $row = Database::fetchOne('SELECT valor, cifrado FROM whatsapp_config WHERE clave = ? LIMIT 1', array($key));
        if ($row) {
            if ((int)$row['cifrado'] === 1 && !empty($row['valor'])) {
                return Crypto::decrypt('whatsapp', $row['valor']);
            }
            return $row['valor'];
        }
        if ($default !== null) {
            return $default;
        }
        return isset(self::$defaults[$key]) ? self::$defaults[$key] : null;
    }

    public static function set($key, $value, $userId = null)
    {
        $isEncrypted = in_array($key, self::$encryptedKeys, true) ? 1 : 0;
        $storeVal = ($isEncrypted === 1 && $value !== '') ? Crypto::encrypt('whatsapp', $value) : (string)$value;

        Database::execute(
            'INSERT INTO whatsapp_config (clave, valor, cifrado, updated_at, updated_by) VALUES (?, ?, ?, NOW(), ?) ' .
            'ON DUPLICATE KEY UPDATE valor = VALUES(valor), cifrado = VALUES(cifrado), updated_at = NOW(), updated_by = VALUES(updated_by)',
            array($key, $storeVal, $isEncrypted, $userId ? (int)$userId : null)
        );
    }

    public static function getAllDecrypted()
    {
        $cfg = self::$defaults;
        $rows = Database::fetchAll('SELECT clave, valor, cifrado FROM whatsapp_config');
        foreach ($rows as $row) {
            $k = $row['clave'];
            $v = $row['valor'];
            $cfg[$k] = ((int)$row['cifrado'] === 1 && !empty($v))
                ? Crypto::decrypt('whatsapp', $v)
                : $v;
        }
        return $cfg;
    }

    public static function getAllForUI()
    {
        $cfg = self::getAllDecrypted();
        $ui = $cfg;
        $ui['access_token'] = Crypto::maskSecret($cfg['access_token']);
        $ui['app_secret'] = Crypto::maskSecret($cfg['app_secret']);
        $ui['has_access_token'] = !empty($cfg['access_token']);
        $ui['has_app_secret'] = !empty($cfg['app_secret']);
        return $ui;
    }

    public static function applyTimezone()
    {
        $tz = self::get('zona_horaria', 'America/Argentina/Jujuy');
        if (!empty($tz)) {
            @date_default_timezone_set($tz);
            try {
                $offset = (new \DateTime('now', new \DateTimeZone($tz)))->format('P');
                Database::execute('SET time_zone = ?', array($offset));
            } catch (\Throwable $e) {
                // Ignorar si falla ajuste de timezone en MySQL
            }
        }
    }

    public static function getLastWebhookLog()
    {
        return Database::fetchOne('SELECT * FROM whatsapp_webhook_log ORDER BY id DESC LIMIT 1');
    }

    /**
     * Elimina registros del log de webhooks más antiguos que $dias (contienen teléfonos y textos
     * de pacientes). Borra en lotes para no bloquear la tabla. Devuelve la cantidad eliminada.
     */
    public static function purgeWebhookLog($dias = 30)
    {
        $dias = max(1, (int)$dias);
        $limite = date('Y-m-d H:i:s', time() - $dias * 86400);
        $total = 0;
        do {
            $n = Database::execute('DELETE FROM whatsapp_webhook_log WHERE created_at < ? LIMIT 5000', array($limite));
            $total += $n;
        } while ($n === 5000);
        return $total;
    }

    public static function logWebhook($payload, $firmaOk)
    {
        Database::execute(
            'INSERT INTO whatsapp_webhook_log (payload, firma_ok, created_at) VALUES (?, ?, NOW())',
            array((string)$payload, $firmaOk ? 1 : 0)
        );
    }
}
