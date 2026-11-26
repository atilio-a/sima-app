<?php
namespace App\Services\Arca;

class MailerService
{
    public static function enviarComprobante(array $cbte, $emailDestino, $nombreDestino = '')
    {
        if (empty($emailDestino) || !filter_var($emailDestino, FILTER_VALIDATE_EMAIL)) {
            return array('ok' => false, 'error' => ErrorCatalog::getText('EMAIL_DESTINO_INVALIDO'));
        }

        $pdfPath = PdfService::ensurePdf((int)$cbte['id']);
        if (empty($pdfPath) || !file_exists($pdfPath)) {
            return array('ok' => false, 'error' => ErrorCatalog::getText('PDF_ERROR'));
        }

        $host    = ConfigService::get('email_smtp_host', 'smtp.gmail.com');
        $port    = (int)ConfigService::get('email_smtp_port', 587);
        $secure  = ConfigService::get('email_smtp_secure', 'tls');
        $user    = ConfigService::get('email_smtp_user');
        $pass    = ConfigService::get('email_smtp_pass');
        $from    = ConfigService::get('email_remitente', $user);
        $fromNom = ConfigService::get('email_remitente_nombre', 'SIMA Centro Médico');

        if (empty($host) || empty($user) || empty($pass)) {
            return array('ok' => false, 'error' => 'Configuración SMTP incompleta (host, usuario o contraseña).');
        }

        require_once dirname(dirname(dirname(__DIR__))) . '/lib/PHPMailer/PHPMailerAutoload.php';

        $mail = new \PHPMailer();
        $mail->CharSet = 'UTF-8';
        $mail->IsSMTP();
        $mail->SMTPAuth = true;
        $mail->Host = $host;
        $mail->Port = $port;
        if (!empty($secure)) {
            $mail->SMTPSecure = $secure;
        }
        $mail->Username = $user;
        $mail->Password = $pass;

        $mail->SetFrom($from, $fromNom);
        $mail->AddReplyTo($from, $fromNom);
        $mail->AddAddress($emailDestino, $nombreDestino ?: $cbte['receptor_nombre']);

        $vars = array(
            '{paciente}' => $nombreDestino ?: $cbte['receptor_nombre'],
            '{tipo}'     => ArcaService::nombreComprobante((int)$cbte['tipo_cbte']),
            '{numero}'   => ArcaService::numeroCompleto($cbte),
            '{centro}'   => $fromNom,
            '{total}'    => '$ ' . number_format((float)$cbte['imp_total'], 2, ',', '.'),
        );

        $asuntoTpl = ConfigService::get('email_asunto_tpl', 'Comprobante {tipo} {numero} - {centro}');
        $cuerpoTpl = ConfigService::get('email_cuerpo_tpl', "Hola {paciente},\n\nAdjuntamos tu comprobante fiscal {tipo} {numero} emitido por {centro}.");

        $asunto = str_replace(array_keys($vars), array_values($vars), $asuntoTpl);
        $cuerpo = str_replace(array_keys($vars), array_values($vars), $cuerpoTpl);

        $mail->Subject = $asunto;
        $mail->MsgHTML(nl2br(htmlspecialchars($cuerpo, ENT_QUOTES, 'UTF-8')));
        $mail->AltBody = $cuerpo;
        $mail->AddAttachment($pdfPath, basename($pdfPath));

        if (!$mail->Send()) {
            return array('ok' => false, 'error' => $mail->ErrorInfo);
        }

        return array('ok' => true, 'error' => null);
    }
}
