<?php
namespace App\Services\WhatsApp;

use CURLFile;

class CloudApiClient
{
    private $apiVersion;
    private $phoneNumberId;
    private $accessToken;
    private $timeout;

    public function __construct($phoneNumberId = null, $accessToken = null, $apiVersion = null, $timeout = 20)
    {
        $this->phoneNumberId = $phoneNumberId ?: ConfigService::get('phone_number_id');
        $this->accessToken   = $accessToken   ?: ConfigService::get('access_token');
        $this->apiVersion    = $apiVersion    ?: ConfigService::get('api_version', 'v21.0');
        $this->timeout       = (int)$timeout;
    }

    public function testConnection()
    {
        if (empty($this->phoneNumberId) || empty($this->accessToken)) {
            return array('ok' => false, 'error' => 'Falta configurar Phone Number ID o Token de acceso.');
        }

        $url = "https://graph.facebook.com/{$this->apiVersion}/{$this->phoneNumberId}";
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Authorization: Bearer ' . $this->accessToken,
            'Content-Type: application/json',
        ));

        $response = curl_exec($ch);
        $curlErr = curl_error($ch);
        $curlErrno = curl_errno($ch);
        $connectTime = (float)curl_getinfo($ch, CURLINFO_CONNECT_TIME);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($curlErr) {
            return array('ok' => false, 'error' => "Error de red cURL: $curlErr");
        }

        $data = json_decode((string)$response, true);
        if ($httpCode !== 200 || !empty($data['error'])) {
            $code = isset($data['error']['code']) ? $data['error']['code'] : $httpCode;
            $msg = isset($data['error']['message']) ? $data['error']['message'] : 'Error desconocido de la API';
            return array(
                'ok'    => false,
                'error' => "[$code] " . ErrorCatalog::getText($code, $msg),
            );
        }

        return array(
            'ok'                   => true,
            'display_phone_number' => isset($data['display_phone_number']) ? $data['display_phone_number'] : '',
            'verified_name'        => isset($data['verified_name']) ? $data['verified_name'] : '',
            'quality_rating'       => isset($data['quality_rating']) ? $data['quality_rating'] : 'UNKNOWN',
            'id'                   => isset($data['id']) ? $data['id'] : '',
        );
    }

    public function sendTemplateMessage($toTelefono, $templateName, $languageCode, array $parameters)
    {
        $formattedParams = array();
        foreach ($parameters as $p) {
            $formattedParams[] = array('type' => 'text', 'text' => (string)$p);
        }

        $payload = array(
            'messaging_product' => 'whatsapp',
            'recipient_type'    => 'individual',
            'to'                => (string)$toTelefono,
            'type'              => 'template',
            'template'          => array(
                'name'       => $templateName,
                'language'   => array('code' => $languageCode),
                'components' => array(
                    array('type' => 'body', 'parameters' => $formattedParams),
                ),
            ),
        );

        return $this->postMessagePayload($payload);
    }

    public function uploadMedia($filePath, $mimeType = 'application/pdf')
    {
        if (empty($this->phoneNumberId) || empty($this->accessToken)) {
            return array('ok' => false, 'media_id' => null, 'error' => 'Falta configurar Phone Number ID o Access Token de WhatsApp.');
        }
        if (!file_exists($filePath)) {
            return array('ok' => false, 'media_id' => null, 'error' => "Archivo no encontrado: $filePath");
        }

        $cfile = new CURLFile($filePath, $mimeType, basename($filePath));
        $url = "https://graph.facebook.com/{$this->apiVersion}/{$this->phoneNumberId}/media";
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, array(
            'messaging_product' => 'whatsapp',
            'file'              => $cfile,
            'type'              => $mimeType,
        ));
        curl_setopt($ch, CURLOPT_TIMEOUT, 40);
        curl_setopt($ch, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array('Authorization: Bearer ' . $this->accessToken));

        $response = curl_exec($ch);
        $err = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($err) {
            return array('ok' => false, 'media_id' => null, 'error' => "cURL Error: $err");
        }
        $data = json_decode((string)$response, true);
        if ($httpCode >= 400 || !empty($data['error'])) {
            $msg = isset($data['error']['message']) ? $data['error']['message'] : "HTTP $httpCode";
            return array('ok' => false, 'media_id' => null, 'error' => $msg);
        }

        $mediaId = isset($data['id']) ? $data['id'] : null;
        return array('ok' => !empty($mediaId), 'media_id' => $mediaId, 'error' => null);
    }

    public function sendDocumentTemplateMessage($toTelefono, $templateName, $languageCode, $mediaId, $fileName, array $bodyParameters)
    {
        $formattedBody = array();
        foreach ($bodyParameters as $p) {
            $formattedBody[] = array('type' => 'text', 'text' => (string)$p);
        }

        $payload = array(
            'messaging_product' => 'whatsapp',
            'recipient_type'    => 'individual',
            'to'                => (string)$toTelefono,
            'type'              => 'template',
            'template'          => array(
                'name'       => $templateName,
                'language'   => array('code' => $languageCode),
                'components' => array(
                    array(
                        'type'       => 'header',
                        'parameters' => array(
                            array(
                                'type'     => 'document',
                                'document' => array('id' => (string)$mediaId, 'filename' => (string)$fileName),
                            ),
                        ),
                    ),
                    array('type' => 'body', 'parameters' => $formattedBody),
                ),
            ),
        );

        return $this->postMessagePayload($payload);
    }

    private function postMessagePayload(array $payload)
    {
        if (empty($this->phoneNumberId) || empty($this->accessToken)) {
            return array(
                'ok'            => false,
                'wa_message_id' => null,
                'error_code'    => 'CONFIG_INCOMPLETA',
                'error_reason'  => ErrorCatalog::getText('CONFIG_INCOMPLETA'),
                'error_detail'  => 'Phone Number ID o Access Token no configurados',
                'is_transient'  => false,
            );
        }

        $url = "https://graph.facebook.com/{$this->apiVersion}/{$this->phoneNumberId}/messages";
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeout);
        curl_setopt($ch, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Authorization: Bearer ' . $this->accessToken,
            'Content-Type: application/json',
        ));

        $response = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($curlErr) {
            // Timeout de lectura con la conexión ya establecida: Meta pudo haber aceptado el mensaje
            // y no hay clave de idempotencia, así que NO se reintenta automáticamente (evita duplicados).
            // Errores SSL (35/51/60/77): configuración local (curl.cainfo), reintentar no sirve.
            $sslErrors = array(35, 51, 58, 60, 77);
            $timedOutAfterConnect = ($curlErrno === 28 && $connectTime > 0);
            $transient = !$timedOutAfterConnect && !in_array($curlErrno, $sslErrors, true);
            return array(
                'ok'            => false,
                'wa_message_id' => null,
                'error_code'    => 'ERROR_RED',
                'error_reason'  => $timedOutAfterConnect
                    ? 'Sin respuesta de WhatsApp a tiempo: el envío es incierto, verifique antes de reenviar'
                    : ErrorCatalog::getText('ERROR_RED'),
                'error_detail'  => "cURL #$curlErrno: $curlErr",
                'is_transient'  => $transient,
            );
        }

        $resData = json_decode((string)$response, true);
        if ($httpCode >= 400 || !empty($resData['error'])) {
            $code = isset($resData['error']['code']) ? (string)$resData['error']['code'] : "HTTP_$httpCode";
            $rawMsg = isset($resData['error']['message']) ? $resData['error']['message'] : '';
            if (isset($resData['error']['error_data']['details'])) {
                $rawMsg .= ' (' . $resData['error']['error_data']['details'] . ')';
            }
            return array(
                'ok'            => false,
                'wa_message_id' => null,
                'error_code'    => $code,
                'error_reason'  => ErrorCatalog::getText($code, $rawMsg),
                'error_detail'  => $rawMsg ?: "HTTP code $httpCode",
                'is_transient'  => ErrorCatalog::isTransient($code, $httpCode),
            );
        }

        $waMessageId = isset($resData['messages'][0]['id']) ? $resData['messages'][0]['id'] : null;
        ConfigService::set('ultimo_envio_exitoso', date('Y-m-d H:i:s'));

        return array(
            'ok'            => true,
            'wa_message_id' => $waMessageId,
            'error_code'    => null,
            'error_reason'  => null,
            'error_detail'  => null,
            'is_transient'  => false,
        );
    }
}
