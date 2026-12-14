<?php
namespace App\Services\Arca;

use App\Core\Database;

class ArcaService
{
    public static function nombreComprobante($tipoCbte)
    {
        $map = array(
            1  => 'Factura A',
            2  => 'Nota de Débito A',
            3  => 'Nota de Crédito A',
            6  => 'Factura B',
            7  => 'Nota de Débito B',
            8  => 'Nota de Crédito B',
            11 => 'Factura C',
            12 => 'Nota de Débito C',
            13 => 'Nota de Crédito C',
        );
        return isset($map[(int)$tipoCbte]) ? $map[(int)$tipoCbte] : 'Comprobante (' . (int)$tipoCbte . ')';
    }

    public static function numeroCompleto(array $cbte)
    {
        if (empty($cbte['numero'])) {
            return 'S/N';
        }
        return sprintf('%04d-%08d', (int)$cbte['punto_venta'], (int)$cbte['numero']);
    }

    public static function qrUrl(array $cbte, $cuitEmisor)
    {
        if (empty($cbte['cae'])) {
            return '';
        }
        $cleanCuit = preg_replace('/[^0-9]/', '', (string)$cuitEmisor);
        $docNro = preg_replace('/[^0-9]/', '', (string)$cbte['receptor_doc_nro']);
        if ($docNro === '') {
            $docNro = '0';
        }
        $qrData = array(
            'ver'        => 1,
            'fecha'      => $cbte['fecha_cbte'],
            'cuit'       => (float)$cleanCuit,
            'ptoVta'     => (int)$cbte['punto_venta'],
            'tipoCmp'    => (int)$cbte['tipo_cbte'],
            'nroCmp'     => (int)$cbte['numero'],
            'importe'    => (float)$cbte['imp_total'],
            'moneda'     => $cbte['moneda'],
            'ctz'        => (float)$cbte['cotizacion'],
            'tipoDocRec' => (int)$cbte['receptor_doc_tipo'],
            'nroDocRec'  => (float)$docNro,
            'tipoCodAut' => 'E',
            'codAut'     => (float)$cbte['cae'],
        );
        return 'https://www.afip.gob.ar/fe/qr/?p=' . base64_encode(json_encode($qrData));
    }

    /**
     * Opciones TLS para los web services de ARCA. Verificación activa por defecto
     * (usa curl.cainfo de php.ini); ARCA_SSL_VERIFY=false solo como último recurso temporal.
     */
    public static function applySslOptions($ch)
    {
        $verify = strtolower((string)\App\Core\Env::get('ARCA_SSL_VERIFY', 'true')) !== 'false';
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $verify);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $verify ? 2 : 0);
        $caFile = \App\Core\Env::get('ARCA_CA_FILE');
        if ($verify && !empty($caFile)) {
            curl_setopt($ch, CURLOPT_CAINFO, $caFile);
        }
    }

    public static function getComprobanteById($id)
    {
        return Database::fetchOne('SELECT * FROM arca_comprobantes WHERE id = ? LIMIT 1', array((int)$id));
    }

    public static function getVigenteByConsultaId($consultaId)
    {
        return Database::fetchOne(
            "SELECT * FROM arca_comprobantes WHERE consulta_id = ? AND tipo_cbte IN (1, 6, 11) AND estado = 'autorizada' AND anulado = 0 LIMIT 1",
            array((int)$consultaId)
        );
    }

    public static function getUltimoByConsultaId($consultaId)
    {
        return Database::fetchOne(
            'SELECT * FROM arca_comprobantes WHERE consulta_id = ? ORDER BY id DESC LIMIT 1',
            array((int)$consultaId)
        );
    }

    public static function getComprobanteItems($comprobanteId)
    {
        return Database::fetchAll('SELECT * FROM arca_comprobante_items WHERE comprobante_id = ? ORDER BY id ASC', array((int)$comprobanteId));
    }

    public static function getEnvios($comprobanteId)
    {
        return Database::fetchAll('SELECT * FROM arca_envios WHERE comprobante_id = ? ORDER BY id DESC', array((int)$comprobanteId));
    }

    public static function getEventos($comprobanteId)
    {
        return Database::fetchAll(
            'SELECT e.*, u.name as user_name, u.lastname as user_lastname FROM arca_eventos e ' .
            'LEFT JOIN user u ON e.usuario_id = u.id WHERE e.comprobante_id = ? ORDER BY e.id ASC',
            array((int)$comprobanteId)
        );
    }

    public static function logEvento($comprobanteId, $evento, $detalle = '', $envioId = null, $usuarioId = null)
    {
        Database::execute(
            'INSERT INTO arca_eventos (comprobante_id, envio_id, evento, detalle, usuario_id, created_at) VALUES (?, ?, ?, ?, ?, NOW())',
            array((int)$comprobanteId, $envioId ? (int)$envioId : null, (string)$evento, (string)$detalle, $usuarioId ? (int)$usuarioId : null)
        );
    }

    public static function insertComprobante(array $d, array $items)
    {
        $cbteId = Database::insert(
            'INSERT INTO arca_comprobantes (consulta_id, categoria_estudio_id, paciente_id, emisor_id, ambiente, punto_venta, tipo_cbte, letra, numero, concepto, ' .
            'fecha_cbte, fch_serv_desde, fch_serv_hasta, fch_vto_pago, receptor_doc_tipo, receptor_doc_nro, receptor_nombre, receptor_cond_iva, receptor_domicilio, receptor_email, ' .
            'moneda, cotizacion, imp_neto, imp_no_gravado, imp_exento, imp_iva, imp_tributos, imp_total, medio_pago, estado, observaciones, cbte_asociado_id, locked_at, creado_por, created_at, updated_at) ' .
            'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
            array(
                (int)$d['consulta_id'],
                !empty($d['categoria_estudio_id']) ? (int)$d['categoria_estudio_id'] : null,
                (int)$d['paciente_id'],
                (int)$d['emisor_id'],
                $d['ambiente'],
                (int)$d['punto_venta'],
                (int)$d['tipo_cbte'],
                $d['letra'],
                !empty($d['numero']) ? (int)$d['numero'] : null,
                (int)$d['concepto'],
                $d['fecha_cbte'],
                $d['fch_serv_desde'] ?: null,
                $d['fch_serv_hasta'] ?: null,
                $d['fch_vto_pago'] ?: null,
                (int)$d['receptor_doc_tipo'],
                (string)$d['receptor_doc_nro'],
                (string)$d['receptor_nombre'],
                !empty($d['receptor_cond_iva']) ? (int)$d['receptor_cond_iva'] : null,
                (string)$d['receptor_domicilio'],
                (string)$d['receptor_email'],
                $d['moneda'],
                (float)$d['cotizacion'],
                (float)$d['imp_neto'],
                (float)$d['imp_no_gravado'],
                (float)$d['imp_exento'],
                (float)$d['imp_iva'],
                (float)$d['imp_tributos'],
                (float)$d['imp_total'],
                (string)$d['medio_pago'],
                (string)$d['estado'],
                isset($d['observaciones']) ? (string)$d['observaciones'] : '',
                !empty($d['cbte_asociado_id']) ? (int)$d['cbte_asociado_id'] : null,
                isset($d['locked_at']) ? $d['locked_at'] : null,
                !empty($d['creado_por']) ? (int)$d['creado_por'] : null,
            )
        );

        foreach ($items as $it) {
            Database::execute(
                'INSERT INTO arca_comprobante_items (comprobante_id, descripcion, cantidad, precio_unitario, alicuota_iva_id, importe_neto, importe_iva, importe_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                array(
                    $cbteId,
                    (string)$it['descripcion'],
                    (float)$it['cantidad'],
                    (float)$it['precio_unitario'],
                    !empty($it['alicuota_iva_id']) ? (int)$it['alicuota_iva_id'] : 3,
                    (float)$it['importe_neto'],
                    (float)$it['importe_iva'],
                    (float)$it['importe_total'],
                )
            );
        }

        return $cbteId;
    }

    public static function updateComprobanteAuth($id, $cae, $caeVto, $obs = '', $responseXml = null)
    {
        Database::execute(
            "UPDATE arca_comprobantes SET estado = 'autorizada', cae = ?, cae_vto = ?, observaciones = ?, response_json = ?, error_codigo = NULL, error_motivo = NULL, locked_at = NULL, updated_at = NOW() WHERE id = ?",
            array($cae, $caeVto ?: null, (string)$obs, $responseXml, (int)$id)
        );
    }

    public static function updateComprobanteError($id, $estado, $errCode, $errMotivo, $obs = '', $responseXml = null)
    {
        Database::execute(
            'UPDATE arca_comprobantes SET estado = ?, error_codigo = ?, error_motivo = ?, observaciones = ?, response_json = ?, locked_at = NULL, updated_at = NOW() WHERE id = ?',
            array($estado, $errCode, $errMotivo, (string)$obs, $responseXml, (int)$id)
        );
    }

    public static function getAtencionesConsulta($desde, $hasta, $osocialId = null, $medicId = null, $categoryId = null, $q = '')
    {
        $sql = 'SELECT t.*, ' .
               'p.no as pacient_dni, p.name as pacient_name, p.lastname as pacient_lastname, p.phone as pacient_phone, p.telefono_whatsapp as pacient_wa, p.email as pacient_email, p.address as pacient_address, ' .
               'm.name as medic_name, m.lastname as medic_lastname, ' .
               'o.nombre as osocial_nombre, e.descripcion as estudio_descripcion, c.name as categoria_nombre, s.name as status_name ' .
               'FROM reservation t ' .
               'LEFT JOIN pacient p ON p.id = t.pacient_id ' .
               'LEFT JOIN medic m ON m.id = t.medic_id ' .
               'LEFT JOIN osocial o ON o.id = t.osocial_id ' .
               'LEFT JOIN estudio e ON e.id = t.estudio_id ' .
               'LEFT JOIN category c ON c.id = t.category_id ' .
               'LEFT JOIN status s ON s.id = t.status_id ' .
               'WHERE t.status_id != 4 AND LENGTH(t.date_at) = 10 AND t.date_at >= ? AND t.date_at <= ?';
        $params = array($desde, $hasta);

        if (!empty($osocialId)) {
            $sql .= ' AND t.osocial_id = ?';
            $params[] = (int)$osocialId;
        }
        if (!empty($medicId)) {
            $sql .= ' AND t.medic_id = ?';
            $params[] = (int)$medicId;
        }
        if (!empty($categoryId)) {
            $sql .= ' AND t.category_id = ?';
            $params[] = (int)$categoryId;
        }
        if ($q !== '') {
            $like = '%' . trim($q) . '%';
            $sql .= ' AND (p.name LIKE ? OR p.lastname LIKE ? OR p.no LIKE ? OR e.descripcion LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        $sql .= " ORDER BY t.date_at DESC, STR_TO_DATE(t.time_at, '%H:%i') DESC LIMIT 500";
        return Database::fetchAll($sql, $params);
    }

    public static function getComprobantesMapByConsultas(array $consultaIds)
    {
        $ids = array_values(array_filter(array_map('intval', $consultaIds)));
        if (empty($ids)) {
            return array();
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll(
            "SELECT * FROM arca_comprobantes WHERE consulta_id IN ($placeholders) AND tipo_cbte IN (1, 6, 11) ORDER BY id DESC",
            $ids
        );
        $map = array();
        foreach ($rows as $row) {
            $cid = (int)$row['consulta_id'];
            if (!isset($map[$cid])) {
                $map[$cid] = $row;
            }
        }
        return $map;
    }

    public static function getComprobantesFiltered(array $filters)
    {
        $where = array('c.fecha_cbte >= ?', 'c.fecha_cbte <= ?');
        $params = array($filters['desde'], $filters['hasta']);

        if (!empty($filters['emisor_id'])) {
            $where[] = 'c.emisor_id = ?';
            $params[] = (int)$filters['emisor_id'];
        }
        if (!empty($filters['categoria_id'])) {
            $where[] = 'c.categoria_estudio_id = ?';
            $params[] = (int)$filters['categoria_id'];
        }
        if (!empty($filters['tipo_cbte'])) {
            $where[] = 'c.tipo_cbte = ?';
            $params[] = (int)$filters['tipo_cbte'];
        }
        if (!empty($filters['estado'])) {
            if ($filters['estado'] === 'anulada') {
                $where[] = 'c.anulado = 1';
            } else {
                $where[] = 'c.estado = ?';
                $params[] = $filters['estado'];
            }
        }
        if (!empty($filters['q'])) {
            $like = '%' . trim($filters['q']) . '%';
            $where[] = '(c.receptor_nombre LIKE ? OR c.receptor_doc_nro LIKE ? OR c.cae LIKE ? OR CAST(c.numero AS CHAR) LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $sql = 'SELECT c.*, e.razon_social as emisor_nombre, e.cuit as emisor_cuit, cat.name as categoria_nombre ' .
               'FROM arca_comprobantes c ' .
               'LEFT JOIN arca_emisores e ON c.emisor_id = e.id ' .
               'LEFT JOIN category cat ON c.categoria_estudio_id = cat.id ' .
               'WHERE ' . implode(' AND ', $where) . ' ORDER BY c.fecha_cbte DESC, c.id DESC';
        return Database::fetchAll($sql, $params);
    }

    public static function getEnviosMapByComprobantes(array $cbteIds)
    {
        $ids = array_values(array_filter(array_map('intval', $cbteIds)));
        if (empty($ids)) {
            return array();
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll("SELECT * FROM arca_envios WHERE comprobante_id IN ($placeholders) ORDER BY id ASC", $ids);
        $map = array();
        foreach ($rows as $row) {
            $map[(int)$row['comprobante_id']][$row['canal']] = $row;
        }
        return $map;
    }

    public static function emitirFacturaEstudio($consultaId, $importeTotal, array $post, $userId)
    {
        $consulta = Database::fetchOne('SELECT * FROM reservation WHERE id = ? LIMIT 1', array((int)$consultaId));
        if (!$consulta) {
            throw new \Exception('No se encontró el registro del estudio indicado.');
        }
        if ((int)$consulta['status_id'] === 4) {
            throw new \Exception('El estudio se encuentra anulado/cancelado y no puede facturarse.');
        }

        $catId = (int)$consulta['category_id'];
        $cfgCat = ConfigService::getCategoriaEstudio($catId);
        if (!$cfgCat || (int)$cfgCat['facturable'] !== 1) {
            throw new \Exception('La categoría de este registro no está habilitada para facturación electrónica (RN-15).');
        }

        $osocial = !empty($consulta['osocial_id'])
            ? Database::fetchOne('SELECT * FROM osocial WHERE id = ? LIMIT 1', array((int)$consulta['osocial_id']))
            : null;
        $osId = (int)$consulta['osocial_id'];
        $osNom = $osocial ? $osocial['nombre'] : '';
        $esParticular = (empty($osId) || $osId === 2 || stripos($osNom, 'particular') !== false);
        if (!$esParticular) {
            throw new \Exception('Solo se pueden facturar estudios particulares sin obra social (RN-17).');
        }

        $vigente = self::getVigenteByConsultaId($consultaId);
        if ($vigente) {
            throw new \Exception('El estudio ya posee una factura vigente (' . self::nombreComprobante((int)$vigente['tipo_cbte']) . ' ' . self::numeroCompleto($vigente) . ').');
        }

        $paciente = Database::fetchOne('SELECT * FROM pacient WHERE id = ? LIMIT 1', array((int)$consulta['pacient_id']));
        if (!$paciente) {
            throw new \Exception('El estudio no posee un paciente asignado (RN-16).');
        }

        if ($importeTotal <= 0) {
            throw new \Exception('El importe total debe ser mayor a cero.');
        }

        $docNro = preg_replace('/[^0-9]/', '', (string)$paciente['no']);
        $umbralCf = ConfigService::getUmbralConsumidorFinal();
        if ($docNro === '' && ConfigService::requiereIdentificacion($importeTotal)) {
            throw new \Exception('Para importes de $ ' . number_format($umbralCf, 2, ',', '.') . ' o superiores, el DNI del paciente es obligatorio (RN-08).');
        }

        $ambiente = ConfigService::get('ambiente', 'homologacion');
        $emisor = !empty($cfgCat['emisor_id']) ? ConfigService::getEmisorById((int)$cfgCat['emisor_id']) : null;
        if (!$emisor) {
            $emisor = ConfigService::getDefaultEmisor($ambiente);
        }
        if (!$emisor) {
            throw new \Exception("No hay un emisor fiscal configurado para el ambiente $ambiente.");
        }

        $puntoVenta = !empty($post['punto_venta']) ? (int)$post['punto_venta'] : 0;
        if ($puntoVenta <= 0) {
            $pvDef = ConfigService::getDefaultPuntoVenta((int)$emisor['id']);
            $puntoVenta = $pvDef ? (int)$pvDef['numero'] : 1;
        }

        $esMonotributo = (isset($emisor['condicion_iva']) && $emisor['condicion_iva'] === 'monotributo');
        $alicuotaIvaId = isset($post['alicuota_iva_id']) ? (int)$post['alicuota_iva_id'] : (!empty($cfgCat['alicuota_iva_id']) ? (int)$cfgCat['alicuota_iva_id'] : 3);
        $impNeto = 0.0;
        $impIva = 0.0;
        $impExento = 0.0;
        if ($esMonotributo) {
            // Factura C: sin discriminación de IVA, el total va íntegro como neto
            $alicuotaIvaId = 3;
            $impNeto = $importeTotal;
        } elseif ($alicuotaIvaId === 5) {
            $impNeto = round($importeTotal / 1.21, 2);
            $impIva = round($importeTotal - $impNeto, 2);
        } elseif ($alicuotaIvaId === 4) {
            $impNeto = round($importeTotal / 1.105, 2);
            $impIva = round($importeTotal - $impNeto, 2);
        } else {
            $impExento = $importeTotal;
        }

        $fechaCbte = !empty($post['fecha_cbte']) ? trim((string)$post['fecha_cbte']) : date('Y-m-d');
        $fdt = \DateTime::createFromFormat('Y-m-d', $fechaCbte);
        if (!$fdt || $fdt->format('Y-m-d') !== $fechaCbte) {
            throw new \Exception('La fecha del comprobante no es válida (formato AAAA-MM-DD).');
        }
        // Prioridad al email cargado por el operador en el modal, si es válido
        $postEmail = isset($post['receptor_email']) ? trim((string)$post['receptor_email']) : '';
        $receptorEmail = ($postEmail !== '' && filter_var($postEmail, FILTER_VALIDATE_EMAIL))
            ? $postEmail
            : trim(!empty($paciente['email']) ? (string)$paciente['email'] : '');
        // DNI (96) o CUIT/CUIL (80) según cantidad de dígitos
        $docTipo = 99;
        if ($docNro !== '') {
            $docTipo = (strlen($docNro) === 11) ? 80 : 96;
        }

        $cbteData = array(
            'consulta_id'          => (int)$consultaId,
            'categoria_estudio_id' => $catId,
            'paciente_id'          => (int)$paciente['id'],
            'emisor_id'            => (int)$emisor['id'],
            'ambiente'             => $ambiente,
            'punto_venta'          => $puntoVenta,
            'tipo_cbte'            => $esMonotributo ? 11 : 6,
            'letra'                => $esMonotributo ? 'C' : 'B',
            'concepto'             => 2,
            'fecha_cbte'           => $fechaCbte,
            'fch_serv_desde'       => $consulta['date_at'],
            'fch_serv_hasta'       => $consulta['date_at'],
            'fch_vto_pago'         => $fechaCbte,
            'receptor_doc_tipo'    => $docTipo,
            'receptor_doc_nro'     => ($docNro !== '' ? $docNro : '0'),
            'receptor_nombre'      => trim($paciente['lastname'] . ' ' . $paciente['name']),
            'receptor_cond_iva'    => 5,
            'receptor_domicilio'   => trim(!empty($paciente['address']) ? $paciente['address'] : (isset($post['receptor_domicilio']) ? $post['receptor_domicilio'] : '')),
            'receptor_email'       => $receptorEmail,
            'moneda'               => 'PES',
            'cotizacion'           => 1.0,
            'imp_neto'             => $impNeto,
            'imp_no_gravado'       => 0.0,
            'imp_exento'           => $impExento,
            'imp_iva'              => $impIva,
            'imp_tributos'         => 0.0,
            'imp_total'            => $importeTotal,
            'medio_pago'           => trim(isset($post['medio_pago']) ? $post['medio_pago'] : 'EFECTIVO'),
            'creado_por'           => $userId,
        );

        $item = array(
            'descripcion'     => !empty($cfgCat['descripcion_item']) ? $cfgCat['descripcion_item'] : 'Servicio de diagnóstico por imágenes',
            'cantidad'        => 1.0,
            'precio_unitario' => $importeTotal,
            'alicuota_iva_id' => $alicuotaIvaId,
            'importe_neto'    => ($alicuotaIvaId === 3) ? $importeTotal : $impNeto,
            // (para Factura C, $alicuotaIvaId se fuerza a 3 y $impIva = 0)
            'importe_iva'     => $impIva,
            'importe_total'   => $importeTotal,
        );

        $wsfe = new WsfeClient($emisor, $ambiente);
        $autorizada = $wsfe->solicitarCae($cbteData, array($item));

        // A partir de acá el comprobante YA tiene CAE: los errores posteriores no deben informarse como fallo de emisión
        $advertencias = array();
        try {
            PdfService::generar((int)$autorizada['id']);
        } catch (\Throwable $e) {
            $advertencias[] = 'El comprobante fue autorizado pero no se pudo generar el PDF: ' . $e->getMessage();
            self::logEvento($autorizada['id'], 'pdf_error', 'Error al generar PDF: ' . $e->getMessage());
        }

        $canal = !empty($post['canal_envio']) ? trim((string)$post['canal_envio']) : 'ambos';
        $destinos = array(
            'email'    => $receptorEmail,
            'whatsapp' => !empty($post['receptor_telefono']) ? trim((string)$post['receptor_telefono']) : ($paciente['telefono_whatsapp'] ?: $paciente['phone']),
        );
        $envios = null;
        if ($canal !== 'ninguno') {
            try {
                $envios = DispatchService::enviar($autorizada, $canal, $destinos, 'automatico', $userId);
            } catch (\Throwable $e) {
                $advertencias[] = 'El comprobante fue autorizado pero falló el envío: ' . $e->getMessage();
                self::logEvento($autorizada['id'], 'fallido', 'Error en envío posterior a la autorización: ' . $e->getMessage());
            }
        }

        return array('comprobante' => self::getComprobanteById((int)$autorizada['id']), 'envios' => $envios, 'advertencias' => $advertencias);
    }

    public static function anularConNotaCredito($comprobanteId, $motivo, $notificar, $userId)
    {
        if (mb_strlen($motivo, 'UTF-8') < 10) {
            throw new \Exception('El motivo de anulación debe tener al menos 10 caracteres explicativos.');
        }

        // Lock por comprobante: evita emitir dos Notas de Crédito ante doble envío
        $lockKey = 'arca_anular_' . (int)$comprobanteId;
        $lockRow = Database::fetchOne('SELECT GET_LOCK(?, 0) AS l', array($lockKey));
        if (!$lockRow || (int)$lockRow['l'] !== 1) {
            throw new \Exception('Ya hay una anulación en curso para este comprobante.');
        }
        try {
            return self::anularConNotaCreditoLocked($comprobanteId, $motivo, $notificar, $userId);
        } finally {
            Database::fetchOne('SELECT RELEASE_LOCK(?)', array($lockKey));
        }
    }

    private static function anularConNotaCreditoLocked($comprobanteId, $motivo, $notificar, $userId)
    {
        $orig = self::getComprobanteById($comprobanteId);
        if (!$orig) {
            throw new \Exception('Comprobante no encontrado.');
        }
        if ($orig['estado'] !== 'autorizada') {
            throw new \Exception('Solo se pueden anular comprobantes autorizados con CAE.');
        }
        if ((int)$orig['anulado'] === 1) {
            throw new \Exception('El comprobante ya se encuentra anulado.');
        }

        $ncMap = array(1 => 3, 6 => 8, 11 => 13);
        if (!isset($ncMap[(int)$orig['tipo_cbte']])) {
            throw new \Exception('No se puede emitir Nota de Crédito para el tipo ' . $orig['tipo_cbte']);
        }
        $ncTipo = $ncMap[(int)$orig['tipo_cbte']];
        $emisor = ConfigService::getEmisorById((int)$orig['emisor_id']);
        if (!$emisor) {
            throw new \Exception('Emisor fiscal no encontrado.');
        }

        $origItems = self::getComprobanteItems($comprobanteId);
        $ncItems = array();
        if (!empty($origItems)) {
            foreach ($origItems as $it) {
                $it['descripcion'] = 'Anulación: ' . $it['descripcion'];
                $ncItems[] = $it;
            }
        } else {
            $ncItems[] = array(
                'descripcion'     => 'Anulación ' . self::nombreComprobante((int)$orig['tipo_cbte']) . ' ' . self::numeroCompleto($orig) . ': ' . $motivo,
                'cantidad'        => 1.0,
                'precio_unitario' => (float)$orig['imp_total'],
                'alicuota_iva_id' => 3,
                'importe_neto'    => (float)$orig['imp_neto'],
                'importe_iva'     => (float)$orig['imp_iva'],
                'importe_total'   => (float)$orig['imp_total'],
            );
        }

        $ncData = $orig;
        unset($ncData['id'], $ncData['numero'], $ncData['cae'], $ncData['cae_vto'], $ncData['pdf_path']);
        $ncData['tipo_cbte'] = $ncTipo;
        $ncData['fecha_cbte'] = date('Y-m-d');
        $ncData['fch_vto_pago'] = date('Y-m-d');
        $ncData['cbte_asociado_id'] = (int)$orig['id'];
        $ncData['observaciones'] = 'Nota de crédito por anulación: ' . $motivo;
        $ncData['creado_por'] = $userId;

        $wsfe = new WsfeClient($emisor, $orig['ambiente']);
        $ncAut = $wsfe->solicitarCae($ncData, $ncItems);

        Database::execute(
            'UPDATE arca_comprobantes SET anulado = 1, anulado_por_id = ?, motivo_anulacion = ?, cbte_asociado_id = ?, updated_at = NOW() WHERE id = ?',
            array($userId, $motivo, (int)$ncAut['id'], (int)$orig['id'])
        );

        self::logEvento($orig['id'], 'anulado', 'Anulado con NC ' . self::numeroCompleto($ncAut) . '. Motivo: ' . $motivo, null, $userId);
        self::logEvento($ncAut['id'], 'autorizado', 'NC emitida en anulación de ' . self::numeroCompleto($orig), null, $userId);
        try {
            PdfService::generar((int)$ncAut['id']);
            if ($notificar && !empty($orig['receptor_email'])) {
                DispatchService::enviar($ncAut, 'email', array('email' => $orig['receptor_email']), 'manual', $userId);
            }
        } catch (\Throwable $e) {
            self::logEvento($ncAut['id'], 'fallido', 'NC autorizada; error posterior en PDF/envío: ' . $e->getMessage(), null, $userId);
        }
        return $ncAut;
    }

    public static function updateEnvioFromWebhook($waMessageId, $metaStatus, $errorCode = null, $errorReason = null, $errorDetail = null)
    {
        $envio = Database::fetchOne("SELECT * FROM arca_envios WHERE wa_message_id = ? AND canal = 'whatsapp' LIMIT 1", array($waMessageId));
        if (!$envio) {
            return false;
        }
        $map = array('sent' => 'enviado', 'delivered' => 'entregado', 'read' => 'leido', 'failed' => 'fallido');
        if (!isset($map[$metaStatus])) {
            return false;
        }
        $newEst = $map[$metaStatus];
        if ($newEst === 'fallido') {
            Database::execute(
                "UPDATE arca_envios SET estado = 'fallido', error_codigo = ?, error_motivo = ?, error_detalle = ?, updated_at = NOW() WHERE id = ?",
                array($errorCode ?: 'WA_ERR', $errorReason ?: 'Rechazado por WhatsApp', (string)$errorDetail, (int)$envio['id'])
            );
            self::logEvento($envio['comprobante_id'], 'fallido', 'WhatsApp fallido por webhook: ' . $errorReason, $envio['id']);
            return true;
        }

        Database::execute('UPDATE arca_envios SET estado = ?, updated_at = NOW() WHERE id = ?', array($newEst, (int)$envio['id']));
        self::logEvento($envio['comprobante_id'], $newEst, "Estado envío WhatsApp actualizado a: $newEst", $envio['id']);
        return true;
    }

    public static function processCron()
    {
        $verificados = 0;
        $reintentos = 0;

        $timeouts = Database::fetchAll(
            "SELECT * FROM arca_comprobantes WHERE (estado = 'error' OR (estado = 'en_proceso' AND locked_at < ?)) " .
            'AND numero IS NOT NULL AND numero > 0 AND intentos < 20 AND (proximo_reintento IS NULL OR proximo_reintento <= ?) ' .
            'ORDER BY id ASC LIMIT 10',
            array(date('Y-m-d H:i:s', time() - 600), date('Y-m-d H:i:s'))
        );
        foreach ($timeouts as $cbte) {
            $emisor = ConfigService::getEmisorById((int)$cbte['emisor_id']);
            if (!$emisor) {
                continue;
            }
            try {
                $wsfe = new WsfeClient($emisor, $cbte['ambiente']);
                $cons = $wsfe->compConsultar($cbte['punto_venta'], $cbte['tipo_cbte'], $cbte['numero']);
                if ($cons['ok'] && !empty($cons['cae'])) {
                    self::updateComprobanteAuth($cbte['id'], $cons['cae'], $cons['cae_vto'], 'Comprobante confirmado por cron.');
                    self::logEvento($cbte['id'], 'autorizado', 'Autorizado verificado por cron. CAE: ' . $cons['cae']);
                    $verificados++;
                    continue;
                }
            } catch (\Throwable $e) {
                // Continuar con el resto
            }
            // Backoff para que registros sin resolver no acaparen el cron
            $n = (int)$cbte['intentos'] + 1;
            Database::execute(
                'UPDATE arca_comprobantes SET intentos = LEAST(?, 127), proximo_reintento = ? WHERE id = ?',
                array($n, date('Y-m-d H:i:s', time() + min(3600, 300 * $n)), (int)$cbte['id'])
            );
        }

        $envios = Database::fetchAll(
            "SELECT * FROM arca_envios WHERE estado = 'fallido' AND intentos < 3 AND (proximo_reintento IS NULL OR proximo_reintento <= NOW()) " .
            "AND destino NOT IN ('SIN_EMAIL', 'SIN_TELEFONO') " .
            "AND (error_codigo IS NULL OR error_codigo NOT IN ('EMAIL_SIN_DESTINO', 'WA_SIN_CONSENTIMIENTO', 'WA_TELEFONO_INVALIDO')) " .
            'ORDER BY id ASC LIMIT 10'
        );
        foreach ($envios as $env) {
            $cbte = self::getComprobanteById((int)$env['comprobante_id']);
            if (!$cbte || $cbte['estado'] !== 'autorizada') {
                continue;
            }
            $intentos = (int)$env['intentos'] + 1;
            Database::execute(
                'UPDATE arca_envios SET intentos = ?, proximo_reintento = DATE_ADD(NOW(), INTERVAL ? SECOND), updated_at = NOW() WHERE id = ?',
                array($intentos, $intentos * 300, (int)$env['id'])
            );
            try {
                $res = DispatchService::enviar($cbte, $env['canal'], array($env['canal'] => $env['destino']), 'automatico');
            } catch (\Throwable $e) {
                $res = array();
            }
            // El reintento genera una fila nueva: la original queda cerrada para no reintentarse otra vez,
            // y la nueva hereda el contador para respetar el máximo de intentos.
            Database::execute("UPDATE arca_envios SET estado = 'reintentado', updated_at = NOW() WHERE id = ?", array((int)$env['id']));
            $nuevoId = isset($res[$env['canal']]['envio_id']) ? (int)$res[$env['canal']]['envio_id'] : 0;
            if ($nuevoId === 0) {
                $last = Database::fetchOne('SELECT id FROM arca_envios WHERE comprobante_id = ? AND canal = ? AND id > ? ORDER BY id DESC LIMIT 1',
                    array((int)$env['comprobante_id'], $env['canal'], (int)$env['id']));
                $nuevoId = $last ? (int)$last['id'] : 0;
            }
            if ($nuevoId > 0) {
                Database::execute(
                    'UPDATE arca_envios SET intentos = ?, proximo_reintento = DATE_ADD(NOW(), INTERVAL ? SECOND) WHERE id = ?',
                    array($intentos, $intentos * 300, $nuevoId)
                );
            }
            if (!empty($res[$env['canal']]['ok'])) {
                $reintentos++;
            }
        }

        return array('verificados' => $verificados, 'reintentos' => $reintentos);
    }
}
