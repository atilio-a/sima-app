<?php
namespace App\Services\Arca;

use App\Core\Crypto;
use App\Core\Database;

class WsaaClient
{
    const URL_HOMO = 'https://wsaahomo.afip.gov.ar/ws/services/LoginCms';
    const URL_PROD = 'https://wsaa.afip.gov.ar/ws/services/LoginCms';

    private $emisor;
    private $ambiente;
    private $servicio;
    private $timeout;

    public function __construct(array $emisor, $ambiente = null, $servicio = 'wsfe', $timeout = 25)
    {
        $this->emisor   = $emisor;
        $this->ambiente = $ambiente ?: ($emisor['ambiente'] ?: ConfigService::get('ambiente', 'homologacion'));
        $this->servicio = $servicio;
        $this->timeout  = (int)$timeout;
    }

    public function getTicketAcceso($forceRenew = false)
    {
        $emisorId = (int)$this->emisor['id'];
        if (!$forceRenew) {
            $cached = Database::fetchOne(
                'SELECT token_enc, sign_enc, vence_el FROM arca_ta WHERE emisor_id = ? AND ambiente = ? AND servicio = ? AND vence_el > DATE_ADD(NOW(), INTERVAL 5 MINUTE) LIMIT 1',
                array($emisorId, $this->ambiente, $this->servicio)
            );
            if ($cached) {
                $token = Crypto::decrypt('arca', $cached['token_enc']);
                $sign  = Crypto::decrypt('arca', $cached['sign_enc']);
                if ($token !== '' && $sign !== '') {
                    return array('token' => $token, 'sign' => $sign, 'vence_el' => $cached['vence_el']);
                }
            }
        }

        $cert = ConfigService::getCertificado($emisorId, $this->ambiente);
        if (!$cert || empty($cert['certificado_pem'])) {
            throw new \Exception('El emisor no tiene cargado un certificado digital para el ambiente ' . $this->ambiente);
        }
        if (!empty($cert['vence_el']) && strtotime($cert['vence_el']) < strtotime(date('Y-m-d'))) {
            throw new \Exception('El certificado digital del emisor está vencido desde ' . $cert['vence_el']);
        }
        $privKeyPem = Crypto::decrypt('arca', $cert['clave_privada_enc']);
        if ($privKeyPem === '') {
            throw new \Exception('No se encontró la clave privada para firmar el TRA.');
        }

        $cmsBase64 = $this->generarTraFirmado($cert['certificado_pem'], $privKeyPem);
        $t0 = microtime(true);
        $resXml = $this->enviarLoginCms($cmsBase64);
        $duracion = (int)round((microtime(true) - $t0) * 1000);

        $parsed = $this->parseLoginResponse($resXml);
        Database::execute(
            'INSERT INTO arca_ta (emisor_id, ambiente, servicio, token_enc, sign_enc, generado_el, vence_el) VALUES (?, ?, ?, ?, ?, ?, ?) ' .
            'ON DUPLICATE KEY UPDATE token_enc = VALUES(token_enc), sign_enc = VALUES(sign_enc), generado_el = VALUES(generado_el), vence_el = VALUES(vence_el)',
            array(
                $emisorId,
                $this->ambiente,
                $this->servicio,
                Crypto::encrypt('arca', $parsed['token']),
                Crypto::encrypt('arca', $parsed['sign']),
                $parsed['generation_time'],
                $parsed['expiration_time'],
            )
        );
        ConfigService::logWs($emisorId, 'wsaa', 'loginCms', true, $duracion, 'TA obtenido. Vence: ' . $parsed['expiration_time']);

        return array(
            'token'    => $parsed['token'],
            'sign'     => $parsed['sign'],
            'vence_el' => $parsed['expiration_time'],
        );
    }

    private function generarTraFirmado($certPem, $privKeyPem)
    {
        $uniqueId = (int)date('YmdHis') + rand(100, 999);
        $generationTime = date('c', time() - 600);
        $expirationTime = date('c', time() + 43200);

        $traXml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n" .
                  "<loginTicketRequest version=\"1.0\">\n" .
                  "  <header>\n" .
                  "    <uniqueId>{$uniqueId}</uniqueId>\n" .
                  "    <generationTime>{$generationTime}</generationTime>\n" .
                  "    <expirationTime>{$expirationTime}</expirationTime>\n" .
                  "  </header>\n" .
                  "  <service>{$this->servicio}</service>\n" .
                  "</loginTicketRequest>";

        $tempDir = dirname(dirname(dirname(__DIR__))) . '/config/scratch';
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0750, true);
        }

        $fileTra   = tempnam($tempDir, 'tra_');
        $fileCert  = tempnam($tempDir, 'crt_');
        $fileKey   = tempnam($tempDir, 'key_');
        $fileSmime = tempnam($tempDir, 'smime_');

        file_put_contents($fileTra, $traXml);
        file_put_contents($fileCert, $certPem);
        file_put_contents($fileKey, $privKeyPem);

        $signed = openssl_pkcs7_sign(
            $fileTra,
            $fileSmime,
            'file://' . $fileCert,
            array('file://' . $fileKey, ''),
            array(),
            !PKCS7_DETACHED
        );

        @unlink($fileTra);
        @unlink($fileCert);
        @unlink($fileKey);

        if (!$signed) {
            @unlink($fileSmime);
            throw new \Exception('Error al firmar TRA PKCS#7: ' . openssl_error_string());
        }

        $smimeContent = (string)file_get_contents($fileSmime);
        @unlink($fileSmime);

        $parts = explode("\n\n", str_replace("\r", '', $smimeContent));
        $cmsBase64 = (count($parts) >= 2) ? trim($parts[1]) : trim($smimeContent);
        return str_replace(array("\r", "\n"), '', $cmsBase64);
    }

    private function enviarLoginCms($cmsBase64)
    {
        $endpoint = ($this->ambiente === 'produccion') ? self::URL_PROD : self::URL_HOMO;
        $envelope = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n" .
            "<SOAP-ENV:Envelope xmlns:SOAP-ENV=\"http://schemas.xmlsoap.org/soap/envelope/\" xmlns:ns1=\"http://wsaa.view.sua.dvadac.desein.afip.gov\">\n" .
            "  <SOAP-ENV:Body>\n" .
            "    <ns1:loginCms><ns1:in0>{$cmsBase64}</ns1:in0></ns1:loginCms>\n" .
            "  </SOAP-ENV:Body>\n" .
            "</SOAP-ENV:Envelope>";

        $ch = curl_init($endpoint);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $envelope);
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeout);
        curl_setopt($ch, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: text/xml; charset=utf-8', 'SOAPAction: ""'));

        $response = curl_exec($ch);
        $err = curl_error($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($err) {
            ConfigService::logWs($this->emisor['id'], 'wsaa', 'loginCms', false, 0, "cURL Error: $err");
            throw new \Exception("Error de conexión con WSAA ARCA ($err)");
        }
        if ($code !== 200 || empty($response)) {
            $fault = '';
            if (preg_match('/<faultstring[^>]*>(.*?)<\/faultstring>/is', (string)$response, $m)) {
                $fault = trim(strip_tags($m[1]));
            }
            $msg = "Respuesta HTTP $code de WSAA ARCA" . ($fault ? ": $fault" : '');
            ConfigService::logWs($this->emisor['id'], 'wsaa', 'loginCms', false, 0, $msg);
            throw new \Exception($msg);
        }
        return $response;
    }

    private function parseLoginResponse($soapXml)
    {
        if (preg_match('/<loginCmsReturn[^>]*>(.*?)<\/loginCmsReturn>/s', $soapXml, $m)) {
            $inner = html_entity_decode($m[1], ENT_QUOTES | ENT_XML1, 'UTF-8');
            $sxml = @simplexml_load_string($inner);
            if ($sxml) {
                $token = (string)$sxml->credentials->token;
                $sign  = (string)$sxml->credentials->sign;
                $expDt = date('Y-m-d H:i:s', strtotime((string)$sxml->header->expirationTime));
                $genDt = date('Y-m-d H:i:s', strtotime((string)$sxml->header->generationTime));
                if ($token !== '' && $sign !== '') {
                    return array(
                        'token'           => $token,
                        'sign'            => $sign,
                        'generation_time' => $genDt,
                        'expiration_time' => $expDt,
                    );
                }
            }
        }
        throw new \Exception('No se pudo interpretar el ticket de acceso en la respuesta de WSAA.');
    }
}
