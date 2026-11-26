<?php
namespace App\Services\Arca;

class ErrorCatalog
{
    private static $catalog = array(
        'CERT_VENCIDO'           => 'El certificado digital ha vencido. Debe cargar uno nuevo en la configuración.',
        'CERT_NO_ASOCIADO'       => 'El certificado digital no está autorizado para el servicio wsfe en ARCA.',
        'TA_ERROR'               => 'No se pudo autenticar ante ARCA (WSAA). Se reintentará automáticamente.',
        'ARCA_NO_DISPONIBLE'     => 'Los servidores de ARCA no responden en este momento. Se reintentará.',
        'TIMEOUT_VERIFICAR'      => 'No se recibió respuesta de ARCA a tiempo. Se está verificando si el comprobante fue emitido.',
        'NUMERACION_DESFASADA'   => 'La numeración local no coincide con la de ARCA. Se resincronizó con el último autorizado.',
        'DATOS_RECHAZADOS'       => 'ARCA rechazó la solicitud del comprobante. Revise las observaciones.',
        'IMPORTES_INCONSISTENTES'=> 'Los importes no cierran matemáticamente (Total = Neto + IVA + Exento + No Gravado).',
        'RECEPTOR_INVALIDO'      => 'El número de documento o la condición frente al IVA del receptor no es válido.',
        'CONFIG_INCOMPLETA'      => 'Falta configurar el emisor, punto de venta o certificado digital activo.',
        'SERVICIO_INACTIVO'      => 'El módulo de facturación electrónica se encuentra desactivado en la configuración.',
        'PDF_ERROR'              => 'No se pudo generar el archivo PDF del comprobante. La factura es válida y puede reintentar.',
        'EMAIL_SIN_DESTINO'      => 'El paciente no tiene una dirección de correo electrónico cargada en su ficha.',
        'EMAIL_SMTP_AUTH'        => 'Error de autenticación con el servidor de correo SMTP. Revise usuario y clave.',
        'EMAIL_SMTP_CONN'        => 'No se pudo conectar con el servidor de correo SMTP. Revise host y puerto.',
        'EMAIL_DESTINO_INVALIDO' => 'La dirección de correo electrónico del destinatario tiene un formato inválido.',
        'WA_SIN_CONSENTIMIENTO'  => 'El paciente no tiene registrado el consentimiento para envíos por WhatsApp.',
        'WA_TELEFONO_INVALIDO'   => 'El paciente no posee un número de teléfono celular válido para WhatsApp.',
        'ERROR_RED'              => 'Error de comunicación de red al conectar con los servidores externos.',
        'DUPLICADO_BLOQUEO'      => 'Existe una solicitud de emisión en curso para este comprobante o consulta.',
    );

    public static function getText($code, $rawMessage = '')
    {
        if (isset(self::$catalog[$code])) {
            return self::$catalog[$code];
        }
        return !empty($rawMessage) ? $rawMessage : "Error no catalogado ($code).";
    }
}
