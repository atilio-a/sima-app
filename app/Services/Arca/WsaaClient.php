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
            $cached = $this->getCachedTicket(60);
            if ($cached) {
                return $cached;
            }
        }

        // Serializar la renovación: WSAA rechaza un TA nuevo mientras el anterior siga vigente
        $lockKey = 'arca_ta_' . $emisorId . '_' . $this->ambiente . '_' . $this->servicio;
        $lockRow = Database::fetchOne('SELECT GET_LOCK(?, 20) AS l', array($lockKey));
        $gotLock = $lockRow && (int)$lockRow['l'] === 1;
        try {
            if (!$forceRenew) {
                $cached = $this->getCachedTicket(60); // otro proceso pudo renovarlo mientras esperábamos
                if ($cached) {
                    return $cached;
                }
            }
            return $this->renovarTicket($emisorId);
        } finally {
            if ($gotLock) {
                Database::fetchOne('SELECT RELEASE_LOCK(?)', array($lockKey));
            }
        }
    }

    /**
     * TA cacheado vigente con al menos $margenSeg segundos de validez (hora calculada en PHP,
     * igual que al guardarlo, para no depender de la zona horaria de MySQL).
     */
    private function getCachedTicket($margenSeg)
    {
        $cached = Database::fetchOne(
            'SELECT token_enc, sign_enc, vence_el FROM arca_ta WHERE emisor_id = ? AND ambiente = ? AND servicio = ? AND vence_el > ? LIMIT 1',
            array((int)$this->emisor['id'], $this->ambiente, $this->servicio, date('Y-m-d H:i:s', time() + (int)$margenSeg))
        );
        if ($cached) {
            $token = Crypto::decrypt('arca', $cached['token_enc']);
            $sign  = Crypto::decrypt('arca', $cached['sign_enc']);
            if ($token !== '' && $sign !== '') {
                return array('token' => $token, 'sign' => $sign, 'vence_el' => $cached['vence_el']);
            }
        }
        return null;
    }

    private function renovarTicket($emisorId)
    {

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
        try {
            $resXml = $this->enviarLoginCms($cmsBase64);
        } catch (\Exception $e) {
            // Si WSAA indica que ya hay un TA vigente, reutilizar el cacheado mientras no venza
            if (stripos($e->getMessage(), 'alreadyAuthenticated') !== false || stripos($e->getMessage(), 'TA valido') !== false) {
                $cached = $this->getCachedTicket(0);
                if ($cached) {
                    return $cached;
                }
            }
            throw $e;
        }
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
        // uniqueId es xsd:unsignedInt (máx. 4294967295): un timestamp Unix entra en el rango
        $uniqueId = time();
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
        $fileSmime = tempnam($tempDir, 'smime_');
        try {
            file_put_contents($fileTra, $traXml);
            // Certificado y clave se pasan como PEM en memoria: la clave privada nunca se escribe a disco
            $signed = openssl_pkcs7_sign($fileTra, $fileSmime, $certPem, array($privKeyPem, ''), array(), 0);
            if (!$signed) {
                throw new \Exception('Error al firmar TRA PKCS#7: ' . openssl_error_string());
            }
            $smimeContent = (string)file_get_contents($fileSmime);
        } finally {
            @unlink($fileTra);
            @unlink($fileSmime);
        }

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
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        ArcaService::applySslOptions($ch);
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
            $fault = (new SoapXml((string)$response))->fault();
            $msg = "Respuesta HTTP $code de WSAA ARCA" . ($fault ? ": $fault" : '');
            ConfigService::logWs($this->emisor['id'], 'wsaa', 'loginCms', false, 0, $msg);
            throw new \Exception($msg);
        }
        return $response;
    }

    private function parseLoginResponse($soapXml)
    {
        // loginCmsReturn trae el ticket como XML escapado: textContent lo devuelve ya decodificado
        $inner = (new SoapXml($soapXml))->text('loginCmsReturn');
        if ($inner !== '') {
            $ta = new SoapXml($inner);
            $token = $ta->text('token');
            $sign  = $ta->text('sign');
            $exp   = $ta->text('expirationTime');
            $gen   = $ta->text('generationTime');
            if ($token !== '' && $sign !== '' && $exp !== '') {
                return array(
                    'token'           => $token,
                    'sign'            => $sign,
                    'generation_time' => date('Y-m-d H:i:s', strtotime($gen !== '' ? $gen : 'now')),
                    'expiration_time' => date('Y-m-d H:i:s', strtotime($exp)),
                );
            }
        }
        throw new \Exception('No se pudo interpretar el ticket de acceso en la respuesta de WSAA.');
    }
}
