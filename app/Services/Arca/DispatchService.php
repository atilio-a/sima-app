<?php
namespace App\Services\Arca;

use App\Core\Database;
use App\Services\WhatsApp\CloudApiClient;

class DispatchService
{
    public static function enviar(array $cbte, $canal = 'ambos', array $destinos = array(), $origen = 'automatico', $usuarioId = null)
    {
        $resultado = array('email' => null, 'whatsapp' => null);
        if ($canal === 'ninguno') {
            return $resultado;
        }

        $cbteId = (int)$cbte['id'];
        $pdfPath = PdfService::ensurePdf($cbteId);

        if ($canal === 'email' || $canal === 'ambos') {
            $email = isset($destinos['email']) ? trim((string)$destinos['email']) : trim((string)$cbte['receptor_email']);
            if ($email === '' && !empty($cbte['paciente_id'])) {
                $pac = Database::fetchOne('SELECT email FROM pacient WHERE id = ? LIMIT 1', array((int)$cbte['paciente_id']));
                if ($pac && !empty($pac['email'])) {
                    $email = trim((string)$pac['email']);
                }
            }

            $envioId = Database::insert(
                "INSERT INTO arca_envios (comprobante_id, canal, destino, estado, origen, enviado_por, created_at, updated_at) VALUES (?, 'email', ?, 'pendiente', ?, ?, NOW(), NOW())",
                array($cbteId, $email ?: 'SIN_EMAIL', $origen, $usuarioId ? (int)$usuarioId : null)
            );

            if ($email === '') {
                $err = ErrorCatalog::getText('EMAIL_SIN_DESTINO');
                Database::execute(
                    "UPDATE arca_envios SET estado = 'fallido', error_codigo = 'EMAIL_SIN_DESTINO', error_motivo = ?, updated_at = NOW() WHERE id = ?",
                    array($err, $envioId)
                );
                ArcaService::logEvento($cbteId, 'fallido', 'Envío email fallido: sin correo.', $envioId, $usuarioId);
                $resultado['email'] = array('ok' => false, 'error' => $err);
            } else {
                $mailRes = MailerService::enviarComprobante($cbte, $email, $cbte['receptor_nombre']);
                if ($mailRes['ok']) {
                    Database::execute("UPDATE arca_envios SET estado = 'enviado', fecha_envio = NOW(), updated_at = NOW() WHERE id = ?", array($envioId));
                    ArcaService::logEvento($cbteId, 'enviado', "Comprobante enviado por email a $email", $envioId, $usuarioId);
                    $resultado['email'] = array('ok' => true, 'envio_id' => $envioId);
                } else {
                    Database::execute(
                        "UPDATE arca_envios SET estado = 'fallido', error_codigo = 'EMAIL_SMTP_CONN', error_motivo = ?, error_detalle = ?, updated_at = NOW() WHERE id = ?",
                        array($mailRes['error'], $mailRes['error'], $envioId)
                    );
                    ArcaService::logEvento($cbteId, 'fallido', 'Error email: ' . $mailRes['error'], $envioId, $usuarioId);
                    $resultado['email'] = array('ok' => false, 'error' => $mailRes['error']);
                }
            }
        }

        if ($canal === 'whatsapp' || $canal === 'ambos') {
            $pac = !empty($cbte['paciente_id'])
                ? Database::fetchOne('SELECT id, name, acepta_whatsapp, telefono_whatsapp FROM pacient WHERE id = ? LIMIT 1', array((int)$cbte['paciente_id']))
                : null;
            $telDestino = isset($destinos['whatsapp']) && trim((string)$destinos['whatsapp']) !== ''
                ? trim((string)$destinos['whatsapp'])
                : ($pac ? (string)$pac['telefono_whatsapp'] : '');

            $envioWaId = Database::insert(
                "INSERT INTO arca_envios (comprobante_id, canal, destino, estado, origen, enviado_por, created_at, updated_at) VALUES (?, 'whatsapp', ?, 'pendiente', ?, ?, NOW(), NOW())",
                array($cbteId, $telDestino ?: 'SIN_TELEFONO', $origen, $usuarioId ? (int)$usuarioId : null)
            );

            if (!$pac || empty($pac['acepta_whatsapp'])) {
                $err = ErrorCatalog::getText('WA_SIN_CONSENTIMIENTO');
                Database::execute(
                    "UPDATE arca_envios SET estado = 'fallido', error_codigo = 'WA_SIN_CONSENTIMIENTO', error_motivo = ?, updated_at = NOW() WHERE id = ?",
                    array($err, $envioWaId)
                );
                ArcaService::logEvento($cbteId, 'fallido', 'WhatsApp omitido: paciente sin consentimiento.', $envioWaId, $usuarioId);
                $resultado['whatsapp'] = array('ok' => false, 'error' => $err);
            } elseif ($telDestino === '') {
                $err = ErrorCatalog::getText('WA_TELEFONO_INVALIDO');
                Database::execute(
                    "UPDATE arca_envios SET estado = 'fallido', error_codigo = 'WA_TELEFONO_INVALIDO', error_motivo = ?, updated_at = NOW() WHERE id = ?",
                    array($err, $envioWaId)
                );
                ArcaService::logEvento($cbteId, 'fallido', 'WhatsApp fallido: teléfono inválido.', $envioWaId, $usuarioId);
                $resultado['whatsapp'] = array('ok' => false, 'error' => $err);
            } else {
                $waClient = new CloudApiClient();
                $uploadRes = $waClient->uploadMedia($pdfPath, 'application/pdf');
                if (!$uploadRes['ok'] || empty($uploadRes['media_id'])) {
                    $err = 'Error al subir PDF a WhatsApp: ' . $uploadRes['error'];
                    Database::execute(
                        "UPDATE arca_envios SET estado = 'fallido', error_codigo = 'ERROR_RED', error_motivo = ?, updated_at = NOW() WHERE id = ?",
                        array($err, $envioWaId)
                    );
                    ArcaService::logEvento($cbteId, 'fallido', $err, $envioWaId, $usuarioId);
                    $resultado['whatsapp'] = array('ok' => false, 'error' => $uploadRes['error']);
                } else {
                    $tpl = ConfigService::get('wa_plantilla_comprobante', 'comprobante_atencion');
                    $lang = ConfigService::get('wa_plantilla_idioma', 'es_AR');
                    $centro = ConfigService::get('email_remitente_nombre', 'SIMA');
                    $bodyParams = array(
                        $pac['name'] ?: $cbte['receptor_nombre'],
                        ArcaService::nombreComprobante((int)$cbte['tipo_cbte']) . ' ' . ArcaService::numeroCompleto($cbte),
                        $centro,
                    );
                    $sendRes = $waClient->sendDocumentTemplateMessage($telDestino, $tpl, $lang, $uploadRes['media_id'], basename($pdfPath), $bodyParams);
                    if ($sendRes['ok']) {
                        Database::execute(
                            "UPDATE arca_envios SET estado = 'enviado', wa_message_id = ?, fecha_envio = NOW(), updated_at = NOW() WHERE id = ?",
                            array($sendRes['wa_message_id'], $envioWaId)
                        );
                        ArcaService::logEvento($cbteId, 'enviado', 'Comprobante enviado por WhatsApp (ID: ' . $sendRes['wa_message_id'] . ')', $envioWaId, $usuarioId);
                        $resultado['whatsapp'] = array('ok' => true, 'envio_id' => $envioWaId, 'wa_message_id' => $sendRes['wa_message_id']);
                    } else {
                        Database::execute(
                            "UPDATE arca_envios SET estado = 'fallido', error_codigo = ?, error_motivo = ?, error_detalle = ?, updated_at = NOW() WHERE id = ?",
                            array($sendRes['error_code'], $sendRes['error_reason'], $sendRes['error_detail'], $envioWaId)
                        );
                        ArcaService::logEvento($cbteId, 'fallido', 'Error WhatsApp: ' . $sendRes['error_reason'], $envioWaId, $usuarioId);
                        $resultado['whatsapp'] = array('ok' => false, 'error' => $sendRes['error_reason']);
                    }
                }
            }
        }

        return $resultado;
    }
}
