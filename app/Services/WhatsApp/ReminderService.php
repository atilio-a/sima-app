<?php
namespace App\Services\WhatsApp;

use App\Core\Database;

class ReminderService
{
    const ESTADO_PENDIENTE  = 'pendiente';
    const ESTADO_EN_PROCESO = 'en_proceso';
    const ESTADO_ENVIADO    = 'enviado';
    const ESTADO_ENTREGADO  = 'entregado';
    const ESTADO_LEIDO      = 'leido';
    const ESTADO_FALLIDO    = 'fallido';
    const ESTADO_CANCELADO  = 'cancelado';
    const ESTADO_OMITIDO    = 'omitido';

    const TIPO_24H    = '24h';
    const TIPO_MANANA = 'manana';

    private static $statusPriority = array(
        'pendiente'  => 1,
        'en_proceso' => 2,
        'enviado'    => 3,
        'entregado'  => 4,
        'leido'      => 5,
    );

    public static function extractFirstName($fullName)
    {
        $clean = trim((string)$fullName);
        if ($clean === '') {
            return 'Paciente';
        }
        $parts = preg_split('/\s+/', $clean);
        return mb_convert_case($parts[0], MB_CASE_TITLE, 'UTF-8');
    }

    /**
     * Criterio único de turno cancelado (usado al generar y al enviar).
     */
    public static function isTurnoCancelado(array $r)
    {
        $sick = strtoupper((string)(isset($r['sick']) ? $r['sick'] : ''));
        return (int)$r['status_id'] === 4 || (int)$r['payment_id'] === 3 || $sick === 'ANULADO' || $sick === 'DEVOLVER';
    }

    private static function truncate($text, $max)
    {
        $text = (string)$text;
        return mb_strlen($text, 'UTF-8') > $max ? mb_substr($text, 0, $max - 1, 'UTF-8') . '…' : $text;
    }

    public static function adjustToDaytimeWindow($datetimeStr, $desdeTime = '09:00', $hastaTime = '20:00')
    {
        $dt = new \DateTime($datetimeStr);
        $datePart = $dt->format('Y-m-d');
        $timePart = $dt->format('H:i');

        if ($timePart < $desdeTime) {
            return new \DateTime("$datePart $desdeTime:00");
        }
        if ($timePart > $hastaTime) {
            return new \DateTime("$datePart $hastaTime:00");
        }
        return $dt;
    }

    public static function findById($id)
    {
        return Database::fetchOne(
            'SELECT r.*, p.name as pacient_name, p.lastname as pacient_lastname, p.no as pacient_dni, ' .
            'res.date_at as turno_fecha, res.time_at as turno_hora, res.medic_id, res.estudio_id, ' .
            'm.name as medic_name, m.lastname as medic_lastname, e.descripcion as estudio_nombre ' .
            'FROM whatsapp_recordatorios r ' .
            'LEFT JOIN pacient p ON r.paciente_id = p.id ' .
            'LEFT JOIN reservation res ON r.turno_id = res.id ' .
            'LEFT JOIN medic m ON res.medic_id = m.id ' .
            'LEFT JOIN estudio e ON res.estudio_id = e.id ' .
            'WHERE r.id = ? LIMIT 1',
            array((int)$id)
        );
    }

    public static function getEvents($reminderId)
    {
        return Database::fetchAll(
            'SELECT e.*, u.name as user_name, u.lastname as user_lastname ' .
            'FROM whatsapp_eventos e LEFT JOIN user u ON e.usuario_id = u.id ' .
            'WHERE e.recordatorio_id = ? ORDER BY e.id ASC',
            array((int)$reminderId)
        );
    }

    public static function logEvent($reminderId, $evento, $detalle = '', $usuarioId = null)
    {
        Database::execute(
            'INSERT INTO whatsapp_eventos (recordatorio_id, evento, detalle, usuario_id, created_at) VALUES (?, ?, ?, ?, NOW())',
            array((int)$reminderId, (string)$evento, (string)$detalle, $usuarioId ? (int)$usuarioId : null)
        );
    }

    public static function logConsent($pacienteId, $accion, $telefono, $origen, $usuarioId = null)
    {
        Database::execute(
            'INSERT INTO whatsapp_consentimientos_log (paciente_id, accion, telefono, origen, usuario_id, created_at) VALUES (?, ?, ?, ?, ?, NOW())',
            array((int)$pacienteId, (string)$accion, (string)$telefono, (string)$origen, $usuarioId ? (int)$usuarioId : null)
        );
    }

    public static function generateForTurno($turnoId)
    {
        ConfigService::applyTimezone();
        $r = Database::fetchOne('SELECT * FROM reservation WHERE id = ? LIMIT 1', array((int)$turnoId));
        if (!$r) {
            return array('ok' => false, 'error' => 'Turno no encontrado');
        }

        $pacient = Database::fetchOne('SELECT * FROM pacient WHERE id = ? LIMIT 1', array((int)$r['pacient_id']));
        if (!$pacient) {
            return array('ok' => false, 'error' => 'Paciente no encontrado');
        }

        $config = ConfigService::getAllDecrypted();
        $dateAt = trim((string)$r['date_at']);
        $timeAt = trim((string)$r['time_at']);
        if (strlen($timeAt) === 4 && substr($timeAt, 1, 1) === ':') {
            $timeAt = '0' . $timeAt;
        }

        $turnoDateTimeStr = "$dateAt $timeAt:00";
        $turnoTimestamp   = strtotime($turnoDateTimeStr);
        // Si no se conoce la fecha de creación del turno, no se aplica la regla de turno tardío
        $createdTimestamp = !empty($r['created_at']) ? strtotime($r['created_at']) : false;
        $nowTimestamp     = time();

        $variablesJson = json_encode(array(
            self::extractFirstName($pacient['name']),
            date('d/m/Y', $turnoTimestamp),
            date('H:i', $turnoTimestamp),
            !empty($config['nombre_centro']) ? $config['nombre_centro'] : 'SIMA',
        ));

        $telDestino = !empty($pacient['telefono_whatsapp']) ? $pacient['telefono_whatsapp'] : null;
        $esCancelado = self::isTurnoCancelado($r);
        $esVencido = ($turnoTimestamp <= $nowTimestamp);
        $tieneConsent = ((int)$pacient['acepta_whatsapp'] === 1);
        $tieneTelValido = (!empty($telDestino) && preg_match('/^549\d{10}$/', $telDestino));

        // 1. Tipo 24h
        $raw24h = new \DateTime($turnoDateTimeStr);
        $raw24h->modify('-24 hours');
        $franjaDesde = !empty($config['franja_envio_desde']) ? $config['franja_envio_desde'] : '09:00';
        $franjaHasta = !empty($config['franja_envio_hasta']) ? $config['franja_envio_hasta'] : '20:00';
        $prog24h = self::adjustToDaytimeWindow($raw24h->format('Y-m-d H:i:s'), $franjaDesde, $franjaHasta)->format('Y-m-d H:i:s');

        $estado24 = self::ESTADO_PENDIENTE;
        $cod24 = null;
        $mot24 = null;

        if ($esCancelado) {
            $estado24 = self::ESTADO_CANCELADO;
            $cod24 = 'TURNO_CANCELADO';
        } elseif ($esVencido) {
            $estado24 = self::ESTADO_OMITIDO;
            $cod24 = 'TURNO_VENCIDO';
        } elseif (!$tieneConsent) {
            $estado24 = self::ESTADO_OMITIDO;
            $cod24 = 'SIN_CONSENTIMIENTO';
        } elseif (!$tieneTelValido) {
            $estado24 = self::ESTADO_OMITIDO;
            $cod24 = 'TELEFONO_INVALIDO';
        } elseif ($createdTimestamp !== false && ($turnoTimestamp - $createdTimestamp) < 86400) {
            $estado24 = self::ESTADO_OMITIDO;
            $cod24 = 'TURNO_TARDIO';
        }
        if ($cod24 !== null) {
            $mot24 = ErrorCatalog::getText($cod24);
        }

        self::upsertReminder((int)$r['id'], (int)$pacient['id'], self::TIPO_24H, $estado24, $telDestino, $config['plantilla_24h'], $variablesJson, $prog24h, $cod24, $mot24);

        // 2. Tipo Mañana
        $horaManana = !empty($config['hora_recordatorio_manana']) ? $config['hora_recordatorio_manana'] : '07:30';
        $progManana = "$dateAt $horaManana:00";
        $progMananaTs = strtotime($progManana);

        $estadoMan = self::ESTADO_PENDIENTE;
        $codMan = null;
        $motMan = null;

        if ($esCancelado) {
            $estadoMan = self::ESTADO_CANCELADO;
            $codMan = 'TURNO_CANCELADO';
        } elseif ($esVencido) {
            $estadoMan = self::ESTADO_OMITIDO;
            $codMan = 'TURNO_VENCIDO';
        } elseif (!$tieneConsent) {
            $estadoMan = self::ESTADO_OMITIDO;
            $codMan = 'SIN_CONSENTIMIENTO';
        } elseif (!$tieneTelValido) {
            $estadoMan = self::ESTADO_OMITIDO;
            $codMan = 'TELEFONO_INVALIDO';
        } elseif ($turnoTimestamp <= ($progMananaTs + 1800)) {
            $estadoMan = self::ESTADO_OMITIDO;
            $codMan = 'TURNO_TEMPRANO';
            $motMan = 'Turno temprano (anterior al horario matutino de recordatorio)';
        }
        if ($codMan !== null && $motMan === null) {
            $motMan = ErrorCatalog::getText($codMan);
        }

        self::upsertReminder((int)$r['id'], (int)$pacient['id'], self::TIPO_MANANA, $estadoMan, $telDestino, $config['plantilla_manana'], $variablesJson, $progManana, $codMan, $motMan);

        return array('24h' => $estado24, 'manana' => $estadoMan);
    }

    private static function upsertReminder($turnoId, $pacienteId, $tipo, $estado, $telefono, $plantilla, $variablesJson, $progStr, $cod, $mot)
    {
        $existing = Database::fetchOne(
            'SELECT id, estado, variables_json FROM whatsapp_recordatorios WHERE turno_id = ? AND tipo = ? LIMIT 1',
            array($turnoId, $tipo)
        );

        if ($existing) {
            $cur = $existing['estado'];
            $yaEnviado = in_array($cur, array(self::ESTADO_ENVIADO, self::ESTADO_ENTREGADO, self::ESTADO_LEIDO), true);

            // Turno reprogramado después de notificar: se reabre el recordatorio para avisar la nueva fecha/hora
            if ($yaEnviado && $estado === self::ESTADO_PENDIENTE && self::fechaTurnoCambio($existing['variables_json'], $variablesJson)) {
                Database::execute(
                    "UPDATE whatsapp_recordatorios SET estado = 'pendiente', paciente_id = ?, telefono_destino = ?, plantilla = ?, " .
                    'variables_json = ?, fecha_programada = ?, wa_message_id = NULL, fecha_envio = NULL, intentos = 0, ' .
                    'proximo_reintento = NULL, error_codigo = NULL, error_motivo = NULL, error_detalle = NULL, locked_at = NULL, ' .
                    'updated_at = NOW() WHERE id = ?',
                    array($pacienteId, $telefono, $plantilla, $variablesJson, $progStr, (int)$existing['id'])
                );
                self::logEvent($existing['id'], 'reprogramado', ErrorCatalog::getText('TURNO_REPROGRAMADO') .
                    ' (antes: ' . self::fechaTurnoTexto($existing['variables_json']) . ', ahora: ' . self::fechaTurnoTexto($variablesJson) . ')');
                return;
            }

            // Nunca tocar recordatorios ya enviados o con un envío en curso (evita duplicados)
            if ($yaEnviado || $cur === 'en_proceso') {
                return;
            }
            // Un fallido conserva su estado/reintentos; solo se cancela u omite si cambió el turno o el consentimiento
            if ($cur === self::ESTADO_FALLIDO && $estado === self::ESTADO_PENDIENTE) {
                Database::execute(
                    'UPDATE whatsapp_recordatorios SET telefono_destino = ?, plantilla = ?, variables_json = ?, updated_at = NOW() WHERE id = ?',
                    array($telefono, $plantilla, $variablesJson, (int)$existing['id'])
                );
                return;
            }
            $resetRetries = ($estado === self::ESTADO_PENDIENTE && $cur !== self::ESTADO_PENDIENTE);
            Database::execute(
                'UPDATE whatsapp_recordatorios SET paciente_id = ?, estado = ?, telefono_destino = ?, plantilla = ?, ' .
                'variables_json = ?, fecha_programada = ?, error_codigo = ?, error_motivo = ?, locked_at = NULL, ' .
                ($resetRetries ? 'intentos = 0, proximo_reintento = NULL, ' : '') .
                'updated_at = NOW() WHERE id = ?',
                array($pacienteId, $estado, $telefono, $plantilla, $variablesJson, $progStr, $cod, self::truncate($mot, 255), (int)$existing['id'])
            );
            if ($cur !== $estado) {
                self::logEvent($existing['id'], $estado, "Estado recalculado: $cur -> $estado" . ($cod ? " ($cod)" : ''));
            }
            return;
        }

        $newId = Database::insert(
            'INSERT INTO whatsapp_recordatorios (turno_id, paciente_id, tipo, estado, telefono_destino, plantilla, variables_json, fecha_programada, error_codigo, error_motivo, created_at, updated_at) ' .
            'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
            array($turnoId, $pacienteId, $tipo, $estado, $telefono, $plantilla, $variablesJson, $progStr, $cod, self::truncate($mot, 255))
        );
        self::logEvent($newId, 'creado', "Recordatorio creado con estado inicial: $estado");
    }

    /**
     * Compara fecha y hora del turno (posiciones 1 y 2 de las variables de plantilla).
     */
    private static function fechaTurnoCambio($oldJson, $newJson)
    {
        $old = json_decode((string)$oldJson, true);
        $new = json_decode((string)$newJson, true);
        if (!is_array($old) || !is_array($new) || !isset($old[1], $old[2], $new[1], $new[2])) {
            return false;
        }
        return $old[1] !== $new[1] || $old[2] !== $new[2];
    }

    private static function fechaTurnoTexto($json)
    {
        $v = json_decode((string)$json, true);
        return (is_array($v) && isset($v[1], $v[2])) ? $v[1] . ' ' . $v[2] : '?';
    }

    public static function sendReminder($reminderId, $enviadoPor = null, $origen = 'automatico', $bypassTimeCheck = false)
    {
        ConfigService::applyTimezone();
        $config = ConfigService::getAllDecrypted();

        if ((int)$config['servicio_activo'] !== 1) {
            return array('ok' => false, 'codigo' => 'SERVICIO_INACTIVO', 'motivo' => ErrorCatalog::getText('SERVICIO_INACTIVO'));
        }

        $rem = self::findById($reminderId);
        if (!$rem) {
            return array('ok' => false, 'codigo' => 'NOT_FOUND', 'motivo' => 'Recordatorio no encontrado');
        }

        if (in_array($rem['estado'], array(self::ESTADO_ENVIADO, self::ESTADO_ENTREGADO, self::ESTADO_LEIDO), true)) {
            return array('ok' => false, 'codigo' => 'YA_ENVIADO', 'motivo' => 'El recordatorio ya fue enviado a este paciente');
        }

        // El envío manual permite reintentar un fallido sin esperar el backoff; el automático lo respeta.
        $fallidoCond = ($origen === 'automatico')
            ? "(estado = 'fallido' AND proximo_reintento <= NOW())"
            : "estado = 'fallido'";
        $locked = Database::execute(
            "UPDATE whatsapp_recordatorios SET estado = 'en_proceso', locked_at = NOW(), updated_at = NOW() " .
            "WHERE id = ? AND (estado = 'pendiente' OR $fallidoCond)",
            array((int)$rem['id'])
        );
        if ($locked <= 0) {
            if ($rem['estado'] === 'en_proceso') {
                return array('ok' => false, 'codigo' => 'EN_PROCESO', 'motivo' => 'El recordatorio ya se encuentra en proceso de envío');
            }
            return array('ok' => false, 'codigo' => 'NO_ENVIABLE', 'motivo' => 'El recordatorio no está en un estado enviable (' . $rem['estado'] . ')');
        }

        $turno = Database::fetchOne('SELECT * FROM reservation WHERE id = ? LIMIT 1', array((int)$rem['turno_id']));
        if (!$turno || self::isTurnoCancelado($turno)) {
            self::markFailed($rem['id'], 'TURNO_CANCELADO', ErrorCatalog::getText('TURNO_CANCELADO'), '', false);
            return array('ok' => false, 'codigo' => 'TURNO_CANCELADO', 'motivo' => ErrorCatalog::getText('TURNO_CANCELADO'));
        }

        $turnoTs = strtotime($turno['date_at'] . ' ' . $turno['time_at']);
        if ($turnoTs <= time()) {
            self::markFailed($rem['id'], 'TURNO_VENCIDO', ErrorCatalog::getText('TURNO_VENCIDO'), '', false);
            return array('ok' => false, 'codigo' => 'TURNO_VENCIDO', 'motivo' => ErrorCatalog::getText('TURNO_VENCIDO'));
        }

        $pacient = Database::fetchOne('SELECT * FROM pacient WHERE id = ? LIMIT 1', array((int)$rem['paciente_id']));
        if (!$pacient || (int)$pacient['acepta_whatsapp'] !== 1) {
            self::markFailed($rem['id'], 'SIN_CONSENTIMIENTO', ErrorCatalog::getText('SIN_CONSENTIMIENTO'), '', false);
            return array('ok' => false, 'codigo' => 'SIN_CONSENTIMIENTO', 'motivo' => ErrorCatalog::getText('SIN_CONSENTIMIENTO'));
        }

        $telefono = $pacient['telefono_whatsapp'];
        if (empty($telefono) || !preg_match('/^549\d{10}$/', $telefono)) {
            self::markFailed($rem['id'], 'TELEFONO_INVALIDO', ErrorCatalog::getText('TELEFONO_INVALIDO'), '', false);
            return array('ok' => false, 'codigo' => 'TELEFONO_INVALIDO', 'motivo' => ErrorCatalog::getText('TELEFONO_INVALIDO'));
        }

        if ($origen === 'automatico' && !$bypassTimeCheck && strtotime($rem['fecha_programada']) > time()) {
            Database::execute("UPDATE whatsapp_recordatorios SET estado = 'pendiente', locked_at = NULL WHERE id = ?", array((int)$rem['id']));
            return array('ok' => false, 'codigo' => 'AUN_NO_PROGRAMADO', 'motivo' => 'Aún no es la hora programada para el envío');
        }

        // Variables recalculadas siempre desde el turno actual: si fue reprogramado, el paciente
        // recibe la fecha/hora vigente y no la guardada al generar el recordatorio.
        $variables = array(
            self::extractFirstName($pacient['name']),
            date('d/m/Y', $turnoTs),
            date('H:i', $turnoTs),
            !empty($config['nombre_centro']) ? $config['nombre_centro'] : 'SIMA',
        );

        $idioma = !empty($config['plantilla_idioma']) ? $config['plantilla_idioma'] : 'es_AR';
        $client = new CloudApiClient($config['phone_number_id'], $config['access_token'], $config['api_version']);
        $res = $client->sendTemplateMessage($telefono, $rem['plantilla'], $idioma, $variables);

        if ($res['ok']) {
            Database::execute(
                "UPDATE whatsapp_recordatorios SET estado = 'enviado', wa_message_id = ?, fecha_envio = NOW(), intentos = LEAST(intentos + 1, 127), " .
                "origen_envio = ?, enviado_por = ?, variables_json = ?, error_codigo = NULL, error_motivo = NULL, error_detalle = NULL, " .
                "proximo_reintento = NULL, locked_at = NULL, updated_at = NOW() WHERE id = ?",
                array($res['wa_message_id'], $origen, $enviadoPor ? (int)$enviadoPor : null, json_encode($variables), (int)$rem['id'])
            );
            self::logEvent($rem['id'], 'enviado', 'Mensaje enviado a WhatsApp. ID: ' . $res['wa_message_id'] . " (Origen: $origen)", $enviadoPor);
            return array('ok' => true, 'wa_message_id' => $res['wa_message_id']);
        }

        $maxRetries = !empty($config['max_reintentos']) ? (int)$config['max_reintentos'] : 3;
        self::markFailed($rem['id'], $res['error_code'], $res['error_reason'], $res['error_detail'], $res['is_transient'], 300, $maxRetries);

        return array(
            'ok'      => false,
            'codigo'  => $res['error_code'],
            'motivo'  => $res['error_reason'],
            'detalle' => $res['error_detail'],
        );
    }

    public static function markFailed($id, $errorCode, $errorReason, $errorDetail = '', $isTransient = false, $delaySeconds = 300, $maxRetries = 3)
    {
        $row = Database::fetchOne('SELECT intentos FROM whatsapp_recordatorios WHERE id = ? LIMIT 1', array((int)$id));
        $attempts = min(127, $row ? ((int)$row['intentos'] + 1) : 1);
        $errorCode = self::truncate($errorCode, 30);
        $errorReason = self::truncate($errorReason, 255);

        if ($isTransient && $attempts < $maxRetries) {
            $delay = (int)($delaySeconds * pow(2, max(0, $attempts - 1)));
            Database::execute(
                "UPDATE whatsapp_recordatorios SET estado = 'fallido', intentos = ?, proximo_reintento = DATE_ADD(NOW(), INTERVAL ? SECOND), " .
                "error_codigo = ?, error_motivo = ?, error_detalle = ?, locked_at = NULL, updated_at = NOW() WHERE id = ?",
                array($attempts, $delay, (string)$errorCode, (string)$errorReason, (string)$errorDetail, (int)$id)
            );
            self::logEvent($id, 'reintento', "Error transitorio ($errorCode: $errorReason). Reintento en $delay seg.");
            return;
        }

        $finalCode = (string)$errorCode;
        $finalReason = (string)$errorReason;
        if ($attempts >= $maxRetries && $isTransient) {
            $finalCode = 'MAX_REINTENTOS';
            $finalReason = ErrorCatalog::getText('MAX_REINTENTOS');
        }

        Database::execute(
            "UPDATE whatsapp_recordatorios SET estado = 'fallido', intentos = ?, proximo_reintento = NULL, " .
            "error_codigo = ?, error_motivo = ?, error_detalle = ?, locked_at = NULL, updated_at = NOW() WHERE id = ?",
            array($attempts, $finalCode, $finalReason, (string)$errorDetail, (int)$id)
        );
        self::logEvent($id, 'fallido', "Fallo permanente. Motivo: $finalCode - $finalReason");
    }

    public static function updateFromWebhook($waMessageId, $metaStatus, $errorCode = null, $errorReason = null, $errorDetail = null)
    {
        $rem = Database::fetchOne('SELECT id, estado FROM whatsapp_recordatorios WHERE wa_message_id = ? LIMIT 1', array($waMessageId));
        if (!$rem) {
            return false;
        }

        $map = array(
            'sent'      => self::ESTADO_ENVIADO,
            'delivered' => self::ESTADO_ENTREGADO,
            'read'      => self::ESTADO_LEIDO,
            'failed'    => self::ESTADO_FALLIDO,
        );
        if (!isset($map[$metaStatus])) {
            return false;
        }

        $newEstado = $map[$metaStatus];
        if ($newEstado === self::ESTADO_FALLIDO) {
            $code = $errorCode ?: 'ERROR_WHATSAPP';
            $reason = $errorReason ?: ErrorCatalog::getText($code);
            Database::execute(
                "UPDATE whatsapp_recordatorios SET estado = 'fallido', error_codigo = ?, error_motivo = ?, error_detalle = ?, proximo_reintento = NULL, updated_at = NOW() WHERE id = ?",
                array(self::truncate($code, 30), self::truncate($reason, 255), (string)$errorDetail, (int)$rem['id'])
            );
            self::logEvent($rem['id'], 'fallido', "Rechazado por WhatsApp tras envío: $code - $reason");
            return true;
        }

        $curPrio = isset(self::$statusPriority[$rem['estado']]) ? self::$statusPriority[$rem['estado']] : 0;
        $newPrio = isset(self::$statusPriority[$newEstado]) ? self::$statusPriority[$newEstado] : 0;
        if ($newPrio <= $curPrio && $rem['estado'] !== self::ESTADO_PENDIENTE) {
            return true;
        }

        Database::execute(
            'UPDATE whatsapp_recordatorios SET estado = ?, updated_at = NOW() WHERE id = ?',
            array($newEstado, (int)$rem['id'])
        );
        self::logEvent($rem['id'], $newEstado, "Estado actualizado por webhook a: $newEstado");
        return true;
    }

    public static function handleIncomingOptOut($fromPhone, $cleanText)
    {
        // Un mismo celular puede estar asociado a varios pacientes (p. ej. familiares): revocar a todos
        $pacients = Database::fetchAll('SELECT id FROM pacient WHERE telefono_whatsapp = ?', array($fromPhone));
        if (empty($pacients)) {
            return false;
        }
        foreach ($pacients as $p) {
            self::revokeConsent((int)$p['id'], $fromPhone, $cleanText);
        }
        return true;
    }

    private static function revokeConsent($pid, $fromPhone, $cleanText)
    {
        Database::execute('UPDATE pacient SET acepta_whatsapp = 0, wa_fecha_revocacion = NOW() WHERE id = ?', array($pid));

        $pending = Database::fetchAll(
            "SELECT id FROM whatsapp_recordatorios WHERE paciente_id = ? AND estado IN ('pendiente','en_proceso','fallido')",
            array($pid)
        );
        $motivo = "El paciente revocó el consentimiento vía WhatsApp ($cleanText)";
        foreach ($pending as $row) {
            Database::execute(
                "UPDATE whatsapp_recordatorios SET estado = 'cancelado', error_codigo = 'CONSENTIMIENTO_REVOCADO', error_motivo = ?, locked_at = NULL, updated_at = NOW() WHERE id = ?",
                array($motivo, (int)$row['id'])
            );
            self::logEvent($row['id'], 'cancelado', $motivo);
        }
        self::logConsent($pid, 'revoco', $fromPhone, 'whatsapp_baja', null);
    }

    public static function generateUpcomingReminders($daysAhead = 4)
    {
        $rows = Database::fetchAll(
            'SELECT id FROM reservation WHERE status_id != 4 AND payment_id != 3 ' .
            'AND date_at >= CURDATE() AND date_at <= DATE_ADD(CURDATE(), INTERVAL ? DAY) ' .
            'AND LENGTH(date_at) = 10 ORDER BY date_at ASC, time_at ASC LIMIT 5000',
            array((int)$daysAhead)
        );
        foreach ($rows as $row) {
            self::generateForTurno((int)$row['id']);
        }
        return count($rows);
    }

    public static function processCron($batchLimit = 30)
    {
        ConfigService::applyTimezone();
        $config = ConfigService::getAllDecrypted();
        if ((int)$config['servicio_activo'] !== 1) {
            return array('procesados' => 0, 'enviados' => 0, 'fallidos' => 0, 'motivo' => 'Servicio inactivo');
        }

        // Liberar bloqueos huérfanos (> 10 min)
        Database::execute(
            "UPDATE whatsapp_recordatorios SET estado = 'pendiente', locked_at = NULL, updated_at = NOW() " .
            "WHERE estado = 'en_proceso' AND locked_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE)"
        );

        self::generateUpcomingReminders(4);

        $dueSql = "SELECT id, turno_id FROM whatsapp_recordatorios WHERE (estado = 'pendiente' AND fecha_programada <= NOW()) " .
            "OR (estado = 'fallido' AND proximo_reintento <= NOW()) ORDER BY fecha_programada ASC LIMIT " . (int)$batchLimit;

        // Re-sincronizar los turnos de los recordatorios a punto de enviarse (aunque estén fuera de la
        // ventana de 4 días): si el turno se reprogramó en el SIMA, se corrige la fecha programada antes de enviar.
        $turnosIds = array();
        foreach (Database::fetchAll($dueSql) as $due) {
            $turnosIds[(int)$due['turno_id']] = true;
        }
        foreach (array_keys($turnosIds) as $tid) {
            try {
                self::generateForTurno($tid);
            } catch (\Throwable $e) {
                // Continúa: el envío vuelve a validar el turno
            }
        }

        $rows = Database::fetchAll($dueSql);

        $enviados = 0;
        $fallidos = 0;
        foreach ($rows as $row) {
            try {
                $res = self::sendReminder((int)$row['id'], null, 'automatico');
            } catch (\Throwable $e) {
                // Una fila con error no debe bloquear al resto de la cola
                try {
                    self::markFailed((int)$row['id'], 'ERROR_INTERNO', 'Error interno al procesar el envío', $e->getMessage(), false);
                } catch (\Throwable $ignored) {
                }
                $res = array('ok' => false);
            }
            if ($res['ok']) {
                $enviados++;
            } else {
                $fallidos++;
            }
            usleep(150000);
        }

        return array(
            'procesados' => ($enviados + $fallidos),
            'enviados'   => $enviados,
            'fallidos'   => $fallidos,
        );
    }

    public static function getSummaryCounts($fecha, $criterioFecha = 'programada')
    {
        $dateCondition = ($criterioFecha === 'turno') ? 'res.date_at = ?' : 'DATE(r.fecha_programada) = ?';
        $row = Database::fetchOne(
            'SELECT ' .
            "SUM(CASE WHEN r.estado = 'pendiente' THEN 1 ELSE 0 END) as pendientes, " .
            "SUM(CASE WHEN r.estado = 'enviado' THEN 1 ELSE 0 END) as enviados, " .
            "SUM(CASE WHEN r.estado = 'entregado' THEN 1 ELSE 0 END) as entregados, " .
            "SUM(CASE WHEN r.estado = 'leido' THEN 1 ELSE 0 END) as leidos, " .
            "SUM(CASE WHEN r.estado = 'fallido' THEN 1 ELSE 0 END) as fallidos, " .
            "SUM(CASE WHEN r.estado IN ('cancelado','omitido') THEN 1 ELSE 0 END) as cancelados_omitidos, " .
            "(SELECT COUNT(*) FROM whatsapp_recordatorios WHERE estado = 'pendiente') as total_pendientes_historico, " .
            "(SELECT COUNT(*) FROM whatsapp_recordatorios WHERE estado = 'fallido') as total_fallidos_historico " .
            'FROM whatsapp_recordatorios r LEFT JOIN reservation res ON r.turno_id = res.id WHERE ' . $dateCondition,
            array($fecha)
        );
        if (!$row) {
            return array(
                'pendientes' => 0, 'enviados' => 0, 'entregados' => 0, 'leidos' => 0,
                'fallidos' => 0, 'cancelados_omitidos' => 0,
                'total_pendientes_historico' => 0, 'total_fallidos_historico' => 0,
            );
        }
        return array_map('intval', $row);
    }

    public static function countFiltered(array $filters)
    {
        $built = self::buildWhere($filters);
        $row = Database::fetchOne(
            'SELECT COUNT(*) as total FROM whatsapp_recordatorios r ' .
            'LEFT JOIN pacient p ON r.paciente_id = p.id ' .
            'LEFT JOIN reservation res ON r.turno_id = res.id WHERE ' . $built['where'],
            $built['params']
        );
        return $row ? (int)$row['total'] : 0;
    }

    public static function getFiltered(array $filters, $page = 1, $limit = 25)
    {
        $built = self::buildWhere($filters);
        $offset = (max(1, (int)$page) - 1) * (int)$limit;
        $sql = 'SELECT r.*, p.name as pacient_name, p.lastname as pacient_lastname, p.no as pacient_dni, ' .
               'res.date_at as turno_fecha, res.time_at as turno_hora, m.name as medic_name, m.lastname as medic_lastname, e.descripcion as estudio_nombre ' .
               'FROM whatsapp_recordatorios r ' .
               'LEFT JOIN pacient p ON r.paciente_id = p.id ' .
               'LEFT JOIN reservation res ON r.turno_id = res.id ' .
               'LEFT JOIN medic m ON res.medic_id = m.id ' .
               'LEFT JOIN estudio e ON res.estudio_id = e.id ' .
               'WHERE ' . $built['where'] . ' ORDER BY r.fecha_programada DESC, r.id DESC LIMIT ' . (int)$offset . ', ' . (int)$limit;
        return Database::fetchAll($sql, $built['params']);
    }

    private static function buildWhere(array $filters)
    {
        $clauses = array('1=1');
        $params = array();

        if (!empty($filters['shortcut_pendientes'])) {
            $clauses[] = "r.estado = 'pendiente'";
        } elseif (!empty($filters['shortcut_errores'])) {
            $clauses[] = "r.estado = 'fallido'";
        } else {
            $criterio = (isset($filters['criterio_fecha']) && $filters['criterio_fecha'] === 'turno') ? 'turno' : 'programada';
            $fecha = !empty($filters['fecha']) ? $filters['fecha'] : date('Y-m-d');
            $clauses[] = ($criterio === 'turno') ? 'res.date_at = ?' : 'DATE(r.fecha_programada) = ?';
            $params[] = $fecha;

            if (!empty($filters['estado'])) {
                $clauses[] = 'r.estado = ?';
                $params[] = $filters['estado'];
            }
        }

        if (!empty($filters['tipo'])) {
            $clauses[] = 'r.tipo = ?';
            $params[] = $filters['tipo'];
        }

        if (!empty($filters['q'])) {
            $like = '%' . trim($filters['q']) . '%';
            $clauses[] = '(p.name LIKE ? OR p.lastname LIKE ? OR p.no LIKE ? OR r.telefono_destino LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        return array('where' => implode(' AND ', $clauses), 'params' => $params);
    }
}
