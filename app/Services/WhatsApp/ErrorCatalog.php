<?php
namespace App\Services\WhatsApp;

class ErrorCatalog
{
    private static $catalog = array(
        'SIN_CONSENTIMIENTO'    => array('texto' => 'El paciente no aceptó recibir mensajes por WhatsApp', 'transitorio' => false),
        'CONSENTIMIENTO_REVOCADO' => array('texto' => 'El paciente revocó el consentimiento', 'transitorio' => false),
        'TELEFONO_INVALIDO'     => array('texto' => 'El paciente no tiene un teléfono válido cargado', 'transitorio' => false),
        'TURNO_CANCELADO'       => array('texto' => 'El turno fue cancelado', 'transitorio' => false),
        'TURNO_REPROGRAMADO'    => array('texto' => 'El turno fue reprogramado; se generó un nuevo recordatorio', 'transitorio' => false),
        'TURNO_VENCIDO'         => array('texto' => 'El turno ya pasó', 'transitorio' => false),
        'TURNO_TARDIO'          => array('texto' => 'El turno se otorgó con menos de 24 hs de anticipación', 'transitorio' => false),
        'SERVICIO_INACTIVO'     => array('texto' => 'El servicio de WhatsApp está desactivado en la configuración', 'transitorio' => false),
        'CONFIG_INCOMPLETA'     => array('texto' => 'Falta configurar token, Phone Number ID o plantillas', 'transitorio' => false),
        'ERROR_RED'             => array('texto' => 'No hubo conexión con WhatsApp (se reintentará)', 'transitorio' => true),
        'MAX_REINTENTOS'        => array('texto' => 'Se alcanzó el máximo de reintentos', 'transitorio' => false),
        '131026'                => array('texto' => 'El mensaje no pudo entregarse: el número probablemente no tiene WhatsApp o no es válido', 'transitorio' => false),
        '131047'                => array('texto' => 'WhatsApp no permitió el envío (limitación de la plataforma por interacción o calidad)', 'transitorio' => false),
        '131049'                => array('texto' => 'WhatsApp no permitió el envío (limitación de la plataforma por interacción o calidad)', 'transitorio' => false),
        '131048'                => array('texto' => 'Se superó el límite de envíos; se reintentará más tarde', 'transitorio' => true),
        '130429'                => array('texto' => 'Se superó el límite de envíos; se reintentará más tarde', 'transitorio' => true),
        '131056'                => array('texto' => 'Se superó el límite de envíos; se reintentará más tarde', 'transitorio' => true),
        '132000'                => array('texto' => 'Los datos enviados no coinciden con la plantilla (variables incorrectas)', 'transitorio' => false),
        '132012'                => array('texto' => 'Los datos enviados no coinciden con la plantilla (variables incorrectas)', 'transitorio' => false),
        '132001'                => array('texto' => 'La plantilla no existe o no está aprobada con ese nombre e idioma', 'transitorio' => false),
        '132015'                => array('texto' => 'La plantilla está pausada o deshabilitada por Meta', 'transitorio' => false),
        '132016'                => array('texto' => 'La plantilla está pausada o deshabilitada por Meta', 'transitorio' => false),
        '190'                   => array('texto' => 'El token de acceso venció o no es válido: revisar la configuración', 'transitorio' => false),
        '133010'                => array('texto' => 'El número de salida no está registrado en la API', 'transitorio' => false),
        '131030'                => array('texto' => 'El destinatario no está en la lista de números permitidos (modo de pruebas)', 'transitorio' => false),
        '131000'                => array('texto' => 'Error genérico de WhatsApp Cloud API', 'transitorio' => true),
        '131005'                => array('texto' => 'Acceso denegado a la API de WhatsApp', 'transitorio' => false),
        'HTTP_500'              => array('texto' => 'Error de servidor de Meta (500), se reintentará', 'transitorio' => true),
        'HTTP_503'              => array('texto' => 'Servicio de Meta no disponible (503), se reintentará', 'transitorio' => true),
        'CURL_TIMEOUT'          => array('texto' => 'Tiempo de espera agotado al conectar con Meta', 'transitorio' => true),
    );

    public static function getText($code, $rawMessage = '')
    {
        $strCode = (string)$code;
        if (isset(self::$catalog[$strCode])) {
            return self::$catalog[$strCode]['texto'];
        }
        if (!empty($rawMessage)) {
            return 'Error de WhatsApp: ' . $rawMessage;
        }
        return "Error de WhatsApp ($strCode). Ver detalle técnico";
    }

    public static function isTransient($code, $httpStatus = 0)
    {
        $strCode = (string)$code;
        if (isset(self::$catalog[$strCode])) {
            return (bool)self::$catalog[$strCode]['transitorio'];
        }
        if ($httpStatus === 429 || ($httpStatus >= 500 && $httpStatus < 600)) {
            return true;
        }
        return false;
    }
}
