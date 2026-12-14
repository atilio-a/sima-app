<?php
namespace App\Services\Arca;

use App\Core\Crypto;
use App\Core\Database;

class ConfigService
{
    private static $encryptedKeys = array('email_smtp_pass');

    /**
     * Monto a partir del cual se debe identificar al consumidor final (RG 5700/2025, vigente desde
     * el 29/05/2025: $ 10.000.000, monto fijo sin actualización semestral).
     */
    const UMBRAL_CF_DEFAULT = 10000000;

    private static $defaults = array(
        'ambiente'                 => 'homologacion',
        'servicio_activo'          => '1',
        'concepto_default'         => '2',
        'descripcion_item_default' => 'Honorarios por consulta / prestación médica',
        'moneda_default'           => 'PES',
        'vencimiento_pago_dias'    => '0',
        'medio_pago_default'       => 'EFECTIVO',
        'umbral_consumidor_final'  => '10000000',
        'alicuota_iva_default'     => '3',
        'canal_envio_default'      => 'ambos',
        'email_smtp_host'          => 'smtp.gmail.com',
        'email_smtp_port'          => '587',
        'email_smtp_secure'        => 'tls',
        'email_smtp_user'          => '',
        'email_smtp_pass'          => '',
        'email_remitente'          => '',
        'email_remitente_nombre'   => 'SIMA Centro Médico',
        'email_asunto_tpl'         => 'Comprobante {tipo} {numero} - {centro}',
        'email_cuerpo_tpl'         => "Hola {paciente},\n\nAdjuntamos tu comprobante fiscal {tipo} {numero} emitido por {centro}.\n\nGracias por confiar en nosotros.",
        'wa_plantilla_comprobante' => 'comprobante_atencion',
        'wa_plantilla_idioma'      => 'es_AR',
        'pdf_leyenda_pie'          => 'Comprobante autorizado por ARCA. Documento digital válido.',
        'pdf_nombre_formato'       => 'Comprobante_{pv}-{numero}.pdf',
        'alerta_vencimiento_dias'  => '30',
        'alertas_email'            => '',
        'filtro_solo_particular'   => '1',
        'ultimo_envio_exitoso'     => '',
        'ultima_autorizacion'      => '',
        'ultima_sincronizacion'    => '',
    );

    public static function get($key, $default = null)
    {
        $row = Database::fetchOne('SELECT valor, cifrado FROM arca_config WHERE clave = ? LIMIT 1', array($key));
        if ($row) {
            if ((int)$row['cifrado'] === 1 && !empty($row['valor'])) {
                return Crypto::decrypt('arca', $row['valor']);
            }
            return $row['valor'];
        }
        if ($default !== null) {
            return $default;
        }
        return isset(self::$defaults[$key]) ? self::$defaults[$key] : null;
    }

    /**
     * Umbral de identificación de consumidor final: el configurado si es un número positivo,
     * si no el de la normativa vigente (antes un valor vacío daba 0 y exigía DNI siempre).
     */
    public static function getUmbralConsumidorFinal()
    {
        $v = self::get('umbral_consumidor_final', null);
        $n = is_numeric($v) ? (float)$v : 0.0;
        return $n > 0 ? $n : (float)self::UMBRAL_CF_DEFAULT;
    }

    /**
     * ¿Debe identificarse al receptor? (montos iguales o superiores al umbral)
     */
    public static function requiereIdentificacion($importe)
    {
        return (float)$importe >= self::getUmbralConsumidorFinal();
    }

    public static function set($key, $value, $userId = null)
    {
        $isEncrypted = in_array($key, self::$encryptedKeys, true) ? 1 : 0;
        $storeVal = ($isEncrypted === 1 && $value !== '') ? Crypto::encrypt('arca', $value) : (string)$value;
        Database::execute(
            'INSERT INTO arca_config (clave, valor, cifrado, updated_at, updated_by) VALUES (?, ?, ?, NOW(), ?) ' .
            'ON DUPLICATE KEY UPDATE valor = VALUES(valor), cifrado = VALUES(cifrado), updated_at = NOW(), updated_by = VALUES(updated_by)',
            array($key, $storeVal, $isEncrypted, $userId ? (int)$userId : null)
        );
    }

    public static function getAllDecrypted()
    {
        $cfg = self::$defaults;
        $rows = Database::fetchAll('SELECT clave, valor, cifrado FROM arca_config');
        foreach ($rows as $row) {
            $k = $row['clave'];
            $v = $row['valor'];
            $cfg[$k] = ((int)$row['cifrado'] === 1 && !empty($v)) ? Crypto::decrypt('arca', $v) : $v;
        }
        return $cfg;
    }

    public static function getAllForUI()
    {
        $cfg = self::getAllDecrypted();
        $cfg['email_smtp_pass'] = Crypto::maskSecret($cfg['email_smtp_pass']);
        return $cfg;
    }

    public static function getEmisorById($id)
    {
        return Database::fetchOne('SELECT * FROM arca_emisores WHERE id = ? LIMIT 1', array((int)$id));
    }

    public static function getDefaultEmisor($ambiente = null)
    {
        if ($ambiente === null) {
            $ambiente = self::get('ambiente', 'homologacion');
        }
        $emisor = Database::fetchOne(
            'SELECT * FROM arca_emisores WHERE ambiente = ? AND activo = 1 ORDER BY es_default DESC, id ASC LIMIT 1',
            array($ambiente)
        );
        if (!$emisor) {
            // uq_emisor_cuit permite un único registro por CUIT: si existe un emisor activo en otro ambiente, reutilizarlo como respaldo
            $emisor = Database::fetchOne(
                'SELECT * FROM arca_emisores WHERE activo = 1 ORDER BY es_default DESC, id ASC LIMIT 1'
            );
        }
        return $emisor;
    }

    public static function getEmisorByCuit($cuit)
    {
        $clean = preg_replace('/[^0-9]/', '', (string)$cuit);
        if ($clean === '') {
            return null;
        }
        return Database::fetchOne('SELECT * FROM arca_emisores WHERE cuit = ? LIMIT 1', array($clean));
    }

    public static function getAllEmisores($ambiente = null)
    {
        if ($ambiente !== null) {
            return Database::fetchAll('SELECT * FROM arca_emisores WHERE ambiente = ? ORDER BY es_default DESC, razon_social ASC', array($ambiente));
        }
        return Database::fetchAll('SELECT * FROM arca_emisores ORDER BY es_default DESC, razon_social ASC');
    }

    public static function saveEmisor(array $data)
    {
        $id = !empty($data['id']) ? (int)$data['id'] : 0;
        if ($id === 0 && !empty($data['cuit'])) {
            $existing = self::getEmisorByCuit($data['cuit']);
            if ($existing) {
                $id = (int)$existing['id'];
            }
        }

        $esDefault = !empty($data['es_default']) ? 1 : 0;
        if ($esDefault === 1) {
            Database::execute('UPDATE arca_emisores SET es_default = 0 WHERE ambiente = ? AND id != ?', array($data['ambiente'], $id));
        }

        if ($id > 0) {
            Database::execute(
                'UPDATE arca_emisores SET cuit = ?, razon_social = ?, nombre_fantasia = ?, domicilio = ?, condicion_iva = ?, ' .
                'ingresos_brutos = ?, inicio_actividades = ?, ambiente = ?, es_default = ?, activo = ?, updated_at = NOW() WHERE id = ?',
                array(
                    $data['cuit'], $data['razon_social'], $data['nombre_fantasia'], $data['domicilio'],
                    $data['condicion_iva'], $data['ingresos_brutos'], $data['inicio_actividades'] ?: null,
                    $data['ambiente'], $esDefault, (int)$data['activo'], $id,
                )
            );
            return $id;
        }

        return Database::insert(
            'INSERT INTO arca_emisores (cuit, razon_social, nombre_fantasia, domicilio, condicion_iva, ingresos_brutos, inicio_actividades, logo_path, ambiente, es_default, activo, created_at, updated_at) ' .
            'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
            array(
                $data['cuit'], $data['razon_social'], $data['nombre_fantasia'], $data['domicilio'],
                $data['condicion_iva'], $data['ingresos_brutos'], $data['inicio_actividades'] ?: null,
                '', $data['ambiente'], $esDefault, (int)$data['activo'],
            )
        );
    }

    public static function validarCuit($cuit)
    {
        $cuit = preg_replace('/[^0-9]/', '', (string)$cuit);
        if (strlen($cuit) !== 11) {
            return false;
        }
        $mult = array(5, 4, 3, 2, 7, 6, 5, 4, 3, 2);
        $total = 0;
        for ($i = 0; $i < 10; $i++) {
            $total += (int)$cuit[$i] * $mult[$i];
        }
        $verif = 11 - ($total % 11);
        if ($verif === 11) {
            $verif = 0;
        }
        if ($verif === 10) {
            $verif = 9;
        }
        return (int)$cuit[10] === $verif;
    }

    public static function getCertificado($emisorId, $ambiente)
    {
        return Database::fetchOne(
            'SELECT * FROM arca_certificados WHERE emisor_id = ? AND ambiente = ? LIMIT 1',
            array((int)$emisorId, $ambiente)
        );
    }

    private static function resolveOpenSslConfig()
    {
        $envConf = getenv('OPENSSL_CONF');
        if ($envConf && file_exists($envConf)) {
            return $envConf;
        }
        $phpDir = str_replace('\\', '/', dirname(PHP_BINARY));
        $candidates = array(
            $phpDir . '/extras/ssl/openssl.cnf',
            dirname($phpDir) . '/apache/conf/openssl.cnf',
            'C:/xampp/php/extras/ssl/openssl.cnf',
            'C:/xampp/apache/conf/openssl.cnf',
        );
        foreach ($candidates as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }
        return null;
    }

    public static function generateCsr(array $emisor, $ambiente)
    {
        $dn = array(
            'countryName'         => 'AR',
            'stateOrProvinceName' => 'Jujuy',
            'localityName'        => 'San Salvador de Jujuy',
            'organizationName'    => !empty($emisor['razon_social']) ? $emisor['razon_social'] : 'SIMA',
            'commonName'          => !empty($emisor['razon_social']) ? $emisor['razon_social'] : 'SIMA',
            'serialNumber'        => 'CUIT ' . preg_replace('/[^0-9]/', '', $emisor['cuit']),
        );
        $sslConfig = self::resolveOpenSslConfig();
        $pkeyOpts = array(
            'digest_alg'       => 'sha256',
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        );
        $csrOpts = array('digest_alg' => 'sha256');
        if ($sslConfig !== null) {
            $pkeyOpts['config'] = $sslConfig;
            $csrOpts['config'] = $sslConfig;
        }

        $resKey = openssl_pkey_new($pkeyOpts);
        if (!$resKey) {
            throw new \Exception('Error OpenSSL al generar clave privada: ' . openssl_error_string());
        }
        $privKeyPem = '';
        if (!openssl_pkey_export($resKey, $privKeyPem, null, $pkeyOpts)) {
            throw new \Exception('Error al exportar clave privada: ' . openssl_error_string());
        }
        $resCsr = openssl_csr_new($dn, $resKey, $csrOpts);
        if (!$resCsr) {
            throw new \Exception('Error al generar CSR: ' . openssl_error_string());
        }
        $csrPem = '';
        if (!openssl_csr_export($resCsr, $csrPem)) {
            throw new \Exception('Error al exportar CSR: ' . openssl_error_string());
        }

        $claveEnc = Crypto::encrypt('arca', $privKeyPem);
        Database::execute(
            'INSERT INTO arca_certificados (emisor_id, ambiente, csr_pem, clave_privada_enc, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW()) ' .
            'ON DUPLICATE KEY UPDATE csr_pem = VALUES(csr_pem), clave_privada_enc = VALUES(clave_privada_enc), updated_at = NOW()',
            array((int)$emisor['id'], $ambiente, $csrPem, $claveEnc)
        );
        return self::getCertificado((int)$emisor['id'], $ambiente);
    }

    public static function uploadCertificado($emisorId, $ambiente, $crtPem)
    {
        $crtPem = trim((string)$crtPem);
        $certRow = self::getCertificado($emisorId, $ambiente);
        if (!$certRow || empty($certRow['clave_privada_enc'])) {
            throw new \Exception('Primero debe generar el CSR para este emisor y ambiente.');
        }

        $cert = @openssl_x509_read($crtPem);
        if (!$cert) {
            throw new \Exception('El archivo no es un certificado X.509 PEM válido.');
        }

        $privKey = Crypto::decrypt('arca', $certRow['clave_privada_enc']);
        if (!openssl_x509_check_private_key($cert, $privKey)) {
            throw new \Exception('El certificado no corresponde a la clave privada almacenada.');
        }

        $parsed = openssl_x509_parse($cert);
        $venceEl = isset($parsed['validTo_time_t']) ? date('Y-m-d', $parsed['validTo_time_t']) : null;
        $titular = isset($parsed['subject']['CN']) ? $parsed['subject']['CN'] : '';
        if (isset($parsed['subject']['serialNumber'])) {
            $titular .= ' (' . $parsed['subject']['serialNumber'] . ')';
        }
        $emisorNombre = isset($parsed['issuer']['CN']) ? $parsed['issuer']['CN'] : (isset($parsed['issuer']['O']) ? $parsed['issuer']['O'] : '');

        Database::execute(
            'UPDATE arca_certificados SET certificado_pem = ?, titular = ?, emisor_nombre = ?, vence_el = ?, updated_at = NOW() WHERE id = ?',
            array($crtPem, $titular, $emisorNombre, $venceEl, (int)$certRow['id'])
        );
        return self::getCertificado($emisorId, $ambiente);
    }

    public static function getPuntosVenta($emisorId, $soloActivos = true)
    {
        $sql = 'SELECT * FROM arca_puntos_venta WHERE emisor_id = ?';
        if ($soloActivos) {
            $sql .= ' AND activo = 1 AND bloqueado = 0';
        }
        $sql .= ' ORDER BY es_default DESC, numero ASC';
        return Database::fetchAll($sql, array((int)$emisorId));
    }

    public static function getDefaultPuntoVenta($emisorId)
    {
        return Database::fetchOne(
            'SELECT * FROM arca_puntos_venta WHERE emisor_id = ? AND activo = 1 ORDER BY es_default DESC, numero ASC LIMIT 1',
            array((int)$emisorId)
        );
    }

    public static function syncPuntosVenta($emisorId, array $puntos)
    {
        $first = true;
        foreach ($puntos as $p) {
            $esDef = $first ? 1 : 0;
            $first = false;
            Database::execute(
                'INSERT INTO arca_puntos_venta (emisor_id, numero, descripcion, tipo_emision, bloqueado, es_default, activo) ' .
                'VALUES (?, ?, ?, ?, ?, ?, 1) ' .
                'ON DUPLICATE KEY UPDATE tipo_emision = VALUES(tipo_emision), bloqueado = VALUES(bloqueado), activo = 1',
                array((int)$emisorId, (int)$p['numero'], 'Punto de Venta ' . (int)$p['numero'], $p['tipo_emision'], (int)$p['bloqueado'], $esDef)
            );
        }
    }

    public static function getCategoriasEstudio($soloFacturables = false)
    {
        if ($soloFacturables) {
            return Database::fetchAll(
                'SELECT ace.*, c.name as categoria_nombre, e.razon_social as emisor_nombre ' .
                'FROM arca_categorias_estudio ace ' .
                'JOIN category c ON ace.categoria_estudio_id = c.id ' .
                'LEFT JOIN arca_emisores e ON ace.emisor_id = e.id ' .
                'WHERE ace.facturable = 1 ORDER BY c.name ASC'
            );
        }
        return Database::fetchAll(
            'SELECT c.id as categoria_estudio_id, c.name as categoria_nombre, ' .
            'COALESCE(ace.facturable, 0) as facturable, ace.emisor_id, ' .
            "COALESCE(ace.descripcion_item, CONCAT('Servicio de ', LOWER(c.name))) as descripcion_item, " .
            'COALESCE(ace.alicuota_iva_id, 3) as alicuota_iva_id, ' .
            'e.razon_social as emisor_nombre, e.cuit as emisor_cuit ' .
            'FROM category c ' .
            'LEFT JOIN arca_categorias_estudio ace ON c.id = ace.categoria_estudio_id ' .
            'LEFT JOIN arca_emisores e ON ace.emisor_id = e.id ' .
            'ORDER BY c.name ASC'
        );
    }

    public static function getCategoriaEstudio($categoriaId)
    {
        return Database::fetchOne(
            'SELECT ace.*, c.name as categoria_nombre, e.razon_social as emisor_nombre ' .
            'FROM arca_categorias_estudio ace JOIN category c ON ace.categoria_estudio_id = c.id ' .
            'LEFT JOIN arca_emisores e ON ace.emisor_id = e.id WHERE ace.categoria_estudio_id = ? LIMIT 1',
            array((int)$categoriaId)
        );
    }

    public static function saveCategoriaEstudio($catId, $facturable, $emisorId, $descItem, $aliIva)
    {
        Database::execute(
            'INSERT INTO arca_categorias_estudio (categoria_estudio_id, facturable, emisor_id, descripcion_item, alicuota_iva_id) ' .
            'VALUES (?, ?, ?, ?, ?) ' .
            'ON DUPLICATE KEY UPDATE facturable = VALUES(facturable), emisor_id = VALUES(emisor_id), descripcion_item = VALUES(descripcion_item), alicuota_iva_id = VALUES(alicuota_iva_id)',
            array((int)$catId, $facturable ? 1 : 0, $emisorId ? (int)$emisorId : null, trim((string)$descItem), (int)$aliIva)
        );
    }

    public static function getParametrosByTipo($tipo)
    {
        return Database::fetchAll('SELECT * FROM arca_parametros WHERE tipo = ? ORDER BY codigo ASC', array($tipo));
    }

    public static function upsertParametros($tipo, array $records)
    {
        foreach ($records as $r) {
            Database::execute(
                'INSERT INTO arca_parametros (tipo, codigo, descripcion, vigente_desde, vigente_hasta, sincronizado_at) ' .
                'VALUES (?, ?, ?, ?, ?, NOW()) ' .
                'ON DUPLICATE KEY UPDATE descripcion = VALUES(descripcion), vigente_desde = VALUES(vigente_desde), vigente_hasta = VALUES(vigente_hasta), sincronizado_at = NOW()',
                array($tipo, (string)$r['codigo'], (string)$r['descripcion'], $r['vigente_desde'], $r['vigente_hasta'])
            );
        }
    }

    public static function logWs($emisorId, $servicio, $metodo, $ok, $duracionMs, $detalle)
    {
        Database::execute(
            'INSERT INTO arca_log_ws (emisor_id, servicio, metodo, ok, duracion_ms, detalle, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())',
            array($emisorId ? (int)$emisorId : null, $servicio, $metodo, $ok ? 1 : 0, (int)$duracionMs, (string)$detalle)
        );
    }
}
