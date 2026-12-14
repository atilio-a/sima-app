<?php
namespace App\Services\Arca;

use App\Core\Database;

class WsfeClient
{
    const URL_HOMO = 'https://wswhomo.afip.gov.ar/wsfev1/service.asmx';
    const URL_PROD = 'https://servicios1.afip.gov.ar/wsfev1/service.asmx';
    const NS       = 'http://ar.gov.afip.dif.FEV1/';

    private $emisor;
    private $ambiente;
    private $timeout;
    private $wsaa;

    public function __construct(array $emisor, $ambiente = null, $timeout = 30)
    {
        $this->emisor   = $emisor;
        $this->ambiente = $ambiente ?: ($emisor['ambiente'] ?: ConfigService::get('ambiente', 'homologacion'));
        $this->timeout  = (int)$timeout;
        $this->wsaa     = new WsaaClient($emisor, $this->ambiente, 'wsfe', $timeout);
    }

    public function dummy()
    {
        $res = $this->callSoap('FEDummy', '<FEDummy xmlns="' . self::NS . '" />');
        $x = new SoapXml($res);
        $app = $x->text('AppServer', null, 'DOWN');
        $db = $x->text('DbServer', null, 'DOWN');
        $auth = $x->text('AuthServer', null, 'DOWN');
        return array(
            'ok'          => ($app === 'OK' && $db === 'OK' && $auth === 'OK'),
            'app_server'  => $app,
            'db_server'   => $db,
            'auth_server' => $auth,
        );
    }

    public function compUltimoAutorizado($ptoVenta, $cbteTipo)
    {
        $body = '<FECompUltimoAutorizado xmlns="' . self::NS . '">' .
                $this->buildAuthXml() .
                '<PtoVta>' . (int)$ptoVenta . '</PtoVta>' .
                '<CbteTipo>' . (int)$cbteTipo . '</CbteTipo>' .
                '</FECompUltimoAutorizado>';
        $res = $this->callSoap('FECompUltimoAutorizado', $body);
        $nro = (new SoapXml($res))->text('CbteNro');
        if ($nro !== '' && ctype_digit($nro)) {
            return (int)$nro;
        }
        $this->checkErrorsInResponse($res);
        return 0;
    }

    public function getPuntosVenta()
    {
        $res = $this->callSoap('FEParamGetPtosVenta', '<FEParamGetPtosVenta xmlns="' . self::NS . '">' . $this->buildAuthXml() . '</FEParamGetPtosVenta>');
        $puntos = array();
        $x = new SoapXml($res);
        foreach ($x->nodes('PtoVenta') as $node) {
            $nro = (int)$x->text('Nro', $node, '0');
            $fchBaja = strtoupper($x->text('FchBaja', $node));
            if ($nro <= 0 || ($fchBaja !== '' && $fchBaja !== 'NULL')) {
                continue; // puntos de venta dados de baja no se ofrecen para emitir
            }
            $puntos[] = array(
                'numero'       => $nro,
                'tipo_emision' => $x->text('EmisionTipo', $node),
                'bloqueado'    => ($x->text('Bloqueado', $node) === 'S') ? 1 : 0,
            );
        }
        if (empty($puntos)) {
            $this->checkErrorsInResponse($res);
        }
        return $puntos;
    }

    public function getTiposCbte()
    {
        return $this->parseParamRecords($this->callSoap('FEParamGetTiposCbte', '<FEParamGetTiposCbte xmlns="' . self::NS . '">' . $this->buildAuthXml() . '</FEParamGetTiposCbte>'), 'CbteTipo');
    }

    public function getTiposDoc()
    {
        return $this->parseParamRecords($this->callSoap('FEParamGetTiposDoc', '<FEParamGetTiposDoc xmlns="' . self::NS . '">' . $this->buildAuthXml() . '</FEParamGetTiposDoc>'), 'DocTipo');
    }

    public function getTiposIva()
    {
        return $this->parseParamRecords($this->callSoap('FEParamGetTiposIva', '<FEParamGetTiposIva xmlns="' . self::NS . '">' . $this->buildAuthXml() . '</FEParamGetTiposIva>'), 'IvaTipo');
    }

    public function getTiposConcepto()
    {
        return $this->parseParamRecords($this->callSoap('FEParamGetTiposConcepto', '<FEParamGetTiposConcepto xmlns="' . self::NS . '">' . $this->buildAuthXml() . '</FEParamGetTiposConcepto>'), 'ConceptoTipo');
    }

    public function getCondicionIvaReceptor()
    {
        try {
            return $this->parseParamRecords($this->callSoap('FEParamGetCondicionIvaReceptor', '<FEParamGetCondicionIvaReceptor xmlns="' . self::NS . '">' . $this->buildAuthXml() . '</FEParamGetCondicionIvaReceptor>'), 'CondicionIvaReceptor');
        } catch (\Exception $e) {
            return array();
        }
    }

    public function compConsultar($ptoVenta, $cbteTipo, $cbteNro)
    {
        $body = '<FECompConsultar xmlns="' . self::NS . '">' .
                $this->buildAuthXml() .
                '<FeCompConsReq><PtoVta>' . (int)$ptoVenta . '</PtoVta><CbteTipo>' . (int)$cbteTipo . '</CbteTipo><CbteNro>' . (int)$cbteNro . '</CbteNro></FeCompConsReq>' .
                '</FECompConsultar>';
        $res = $this->callSoap('FECompConsultar', $body);

        $x = new SoapXml($res);
        $det = $x->nodes('ResultGet');
        $ctx = !empty($det) ? $det[0] : null;
        $cae = $x->text('CodAutorizacion', $ctx);
        $caeVto = (string)SoapXml::fecha($x->text('FchVto', $ctx));
        $resultado = $x->text('Resultado', $ctx);
        return array('ok' => (!empty($cae) && $resultado === 'A'), 'cae' => $cae, 'cae_vto' => $caeVto, 'resultado' => $resultado, 'raw' => $res);
    }

    public function solicitarCae(array $cbteData, array $items)
    {
        $lockKey = 'arca_lock_' . (int)$this->emisor['id'] . '_' . (int)$cbteData['punto_venta'] . '_' . (int)$cbteData['tipo_cbte'];
        $lockRow = Database::fetchOne('SELECT GET_LOCK(?, 15) as lck', array($lockKey));
        if (!$lockRow || (int)$lockRow['lck'] !== 1) {
            throw new \Exception('El punto de venta se encuentra ocupado por otra emisión simultánea. Intente nuevamente en unos segundos.');
        }

        try {
            // Validaciones previas a reservar número (un fallo acá no debe dejar filas numeradas)
            $fechaOk = \DateTime::createFromFormat('Y-m-d', (string)$cbteData['fecha_cbte']);
            if (!$fechaOk || $fechaOk->format('Y-m-d') !== (string)$cbteData['fecha_cbte']) {
                throw new \Exception('Fecha de comprobante inválida: ' . $cbteData['fecha_cbte']);
            }
            foreach (array('fch_serv_desde', 'fch_serv_hasta', 'fch_vto_pago') as $fk) {
                if (!empty($cbteData[$fk]) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$cbteData[$fk])) {
                    throw new \Exception("Fecha inválida en $fk: " . $cbteData[$fk]);
                }
            }
            $totalCalcPre = round((float)$cbteData['imp_neto'] + (float)$cbteData['imp_iva'] + (float)$cbteData['imp_exento'] +
                (float)$cbteData['imp_no_gravado'] + (float)$cbteData['imp_tributos'], 2);
            if (abs($totalCalcPre - round((float)$cbteData['imp_total'], 2)) > 0.01) {
                throw new \Exception("Inconsistencia en totales: Calculado ($totalCalcPre) != Total (" . round((float)$cbteData['imp_total'], 2) . ')');
            }
            if (!preg_match('/^[A-Z]{3}$/', (string)$cbteData['moneda'])) {
                throw new \Exception('Moneda inválida.');
            }

            $ultimo = $this->compUltimoAutorizado($cbteData['punto_venta'], $cbteData['tipo_cbte']);
            $proximo = $ultimo + 1;

            // Evitar doble facturación: revisar, dentro del lock, comprobantes previos de la misma atención
            if (!empty($cbteData['consulta_id']) && empty($cbteData['cbte_asociado_id'])) {
                $this->verificarPendientesDeConsulta((int)$cbteData['consulta_id'], $cbteData, $ultimo);
            }

            // ARCA autoriza en forma correlativa: cualquier número >= próximo que tengamos reservado
            // localmente sin autorizar NO existe en ARCA. Se libera para no bloquear la numeración.
            $this->liberarNumerosNoAutorizados($cbteData, $proximo);

            $cbteData['numero'] = $proximo;
            $cbteData['estado'] = 'en_proceso';
            $cbteData['locked_at'] = date('Y-m-d H:i:s');

            $cbteId = ArcaService::insertComprobante($cbteData, $items);
            ArcaService::logEvento($cbteId, 'en_proceso', "Número reservado: $proximo. Iniciando llamada a FECAESolicitar.");

            $fchCbte = str_replace('-', '', $cbteData['fecha_cbte']);
            $fsd = !empty($cbteData['fch_serv_desde']) ? str_replace('-', '', $cbteData['fch_serv_desde']) : $fchCbte;
            $fsh = !empty($cbteData['fch_serv_hasta']) ? str_replace('-', '', $cbteData['fch_serv_hasta']) : $fchCbte;
            $fvp = !empty($cbteData['fch_vto_pago']) ? str_replace('-', '', $cbteData['fch_vto_pago']) : $fchCbte;

            $totNeto = (float)$cbteData['imp_neto'];
            $totIva  = (float)$cbteData['imp_iva'];
            $totEx   = (float)$cbteData['imp_exento'];
            $totNoGr = (float)$cbteData['imp_no_gravado'];
            $totTrib = (float)$cbteData['imp_tributos'];
            $totalCalc = round($totNeto + $totIva + $totEx + $totNoGr + $totTrib, 2);
            $totalComp = round((float)$cbteData['imp_total'], 2);

            if (abs($totalCalc - $totalComp) > 0.01) {
                throw new \Exception("Inconsistencia en totales: Calculado ($totalCalc) != Total ($totalComp)");
            }

            $cleanDoc = preg_replace('/[^0-9]/', '', (string)$cbteData['receptor_doc_nro']);
            if ($cleanDoc === '' || (int)$cbteData['receptor_doc_tipo'] === 99) {
                $cleanDoc = '0';
            }

            $cbtesAsocXml = '';
            if (!empty($cbteData['cbte_asociado_id'])) {
                $orig = ArcaService::getComprobanteById((int)$cbteData['cbte_asociado_id']);
                if ($orig && !empty($orig['numero'])) {
                    $cbtesAsocXml = '<CbtesAsoc><CbteAsoc>' .
                        '<Tipo>' . (int)$orig['tipo_cbte'] . '</Tipo>' .
                        '<PtoVta>' . (int)$orig['punto_venta'] . '</PtoVta>' .
                        '<Nro>' . (int)$orig['numero'] . '</Nro>' .
                        '<Cuit>' . preg_replace('/[^0-9]/', '', $this->emisor['cuit']) . '</Cuit>' .
                        '</CbteAsoc></CbtesAsoc>';
                }
            }

            $ivaXml = '';
            if ($totIva > 0) {
                $ivaXml = '<Iva>';
                $subIva = array();
                foreach ($items as $it) {
                    $aliId = !empty($it['alicuota_iva_id']) ? (int)$it['alicuota_iva_id'] : 5;
                    if (!isset($subIva[$aliId])) {
                        $subIva[$aliId] = array('base' => 0.0, 'importe' => 0.0);
                    }
                    $subIva[$aliId]['base'] += (float)$it['importe_neto'];
                    $subIva[$aliId]['importe'] += (float)$it['importe_iva'];
                }
                foreach ($subIva as $aliId => $d) {
                    $ivaXml .= '<AlicIva><Id>' . $aliId . '</Id><BaseImp>' . number_format($d['base'], 2, '.', '') . '</BaseImp><Importe>' . number_format($d['importe'], 2, '.', '') . '</Importe></AlicIva>';
                }
                $ivaXml .= '</Iva>';
            }

            $soapBody = '<FECAESolicitar xmlns="' . self::NS . '">' .
                $this->buildAuthXml() .
                '<FeCAEReq><FeCabReq><CantReg>1</CantReg><PtoVta>' . (int)$cbteData['punto_venta'] . '</PtoVta><CbteTipo>' . (int)$cbteData['tipo_cbte'] . '</CbteTipo></FeCabReq>' .
                '<FeDetReq><FECAEDetRequest>' .
                '<Concepto>' . (int)$cbteData['concepto'] . '</Concepto>' .
                '<DocTipo>' . (int)$cbteData['receptor_doc_tipo'] . '</DocTipo>' .
                '<DocNro>' . $cleanDoc . '</DocNro>' .
                '<CbteDesde>' . $proximo . '</CbteDesde>' .
                '<CbteHasta>' . $proximo . '</CbteHasta>' .
                '<CbteFch>' . $fchCbte . '</CbteFch>' .
                '<ImpTotal>' . number_format($totalComp, 2, '.', '') . '</ImpTotal>' .
                '<ImpTotConc>' . number_format($totNoGr, 2, '.', '') . '</ImpTotConc>' .
                '<ImpNeto>' . number_format($totNeto, 2, '.', '') . '</ImpNeto>' .
                '<ImpOpEx>' . number_format($totEx, 2, '.', '') . '</ImpOpEx>' .
                '<ImpTrib>' . number_format($totTrib, 2, '.', '') . '</ImpTrib>' .
                '<ImpIVA>' . number_format($totIva, 2, '.', '') . '</ImpIVA>' .
                '<FchServDesde>' . $fsd . '</FchServDesde>' .
                '<FchServHasta>' . $fsh . '</FchServHasta>' .
                '<FchVtoPago>' . $fvp . '</FchVtoPago>' .
                '<MonId>' . $cbteData['moneda'] . '</MonId>' .
                '<MonCotiz>' . number_format((float)$cbteData['cotizacion'], 6, '.', '') . '</MonCotiz>' .
                (!empty($cbteData['receptor_cond_iva']) ? '<CondicionIVAReceptorId>' . (int)$cbteData['receptor_cond_iva'] . '</CondicionIVAReceptorId>' : '') .
                $cbtesAsocXml . $ivaXml .
                '</FECAEDetRequest></FeDetReq></FeCAEReq></FECAESolicitar>';

            $t0 = microtime(true);
            $res = null;
            $timeout = false;
            try {
                $res = $this->callSoap('FECAESolicitar', $soapBody);
            } catch (\RuntimeException $e) {
                // SOAP Fault / HTTP 5xx con respuesta: ARCA no procesó la solicitud. Se libera el número.
                $duracion = (int)round((microtime(true) - $t0) * 1000);
                ArcaService::updateComprobanteError($cbteId, 'rechazada', 'SOAP_FAULT', mb_substr($e->getMessage(), 0, 255, 'UTF-8'));
                $this->liberarNumero($cbteId);
                ArcaService::logEvento($cbteId, 'rechazado', 'Error SOAP de ARCA: ' . $e->getMessage());
                ConfigService::logWs($this->emisor['id'], 'wsfe', 'FECAESolicitar', false, $duracion, 'SOAP Fault: ' . $e->getMessage());
                throw new \Exception('ARCA devolvió un error al procesar la solicitud: ' . $e->getMessage());
            } catch (\Exception $e) {
                $timeout = true;
            }
            $duracion = (int)round((microtime(true) - $t0) * 1000);

            if ($timeout || empty($res)) {
                $cons = $this->compConsultar($cbteData['punto_venta'], $cbteData['tipo_cbte'], $proximo);
                if ($cons['ok'] && !empty($cons['cae'])) {
                    ArcaService::updateComprobanteAuth($cbteId, $cons['cae'], $cons['cae_vto'], 'Recuperado tras timeout mediante FECompConsultar.', null);
                    ConfigService::set('ultima_autorizacion', date('Y-m-d H:i:s'));
                    ArcaService::logEvento($cbteId, 'autorizado', 'Autorizado tras timeout. CAE: ' . $cons['cae']);
                    ConfigService::logWs($this->emisor['id'], 'wsfe', 'FECAESolicitar', true, $duracion, 'Autorizado tras timeout');
                    return ArcaService::getComprobanteById($cbteId);
                }

                ArcaService::updateComprobanteError($cbteId, 'error', 'TIMEOUT_VERIFICAR', ErrorCatalog::getText('TIMEOUT_VERIFICAR'));
                ArcaService::logEvento($cbteId, 'error', 'Timeout de respuesta. Pendiente de verificación.');
                ConfigService::logWs($this->emisor['id'], 'wsfe', 'FECAESolicitar', false, $duracion, 'Timeout sin confirmación');
                throw new \Exception('No se recibió respuesta de ARCA a tiempo. Se verificará en unos minutos.');
            }

            $x = new SoapXml($res);
            $detList = $x->nodes('FECAEDetResponse');
            $det = !empty($detList) ? $detList[0] : null;
            // Resultado del detalle (si no está, el de cabecera)
            $resultado = $det ? $x->text('Resultado', $det) : '';
            if ($resultado === '') {
                $resultado = $x->text('Resultado');
            }
            $cae = $det ? $x->text('CAE', $det) : '';
            $caeVto = $det ? (string)SoapXml::fecha($x->text('CAEFchVto', $det)) : '';

            $obsText = $x->messages('Obs');
            $errText = $x->messages('Err');
            $obsCompleta = implode("\n", array_merge($errText, $obsText));

            if ($resultado === 'A' && !empty($cae)) {
                ArcaService::updateComprobanteAuth($cbteId, $cae, $caeVto, $obsCompleta, $res);
                ConfigService::set('ultima_autorizacion', date('Y-m-d H:i:s'));
                ArcaService::logEvento($cbteId, 'autorizado', "Comprobante autorizado. CAE: $cae, Vto: $caeVto");
                ConfigService::logWs($this->emisor['id'], 'wsfe', 'FECAESolicitar', true, $duracion, "Aprobado: CAE $cae");
                return ArcaService::getComprobanteById($cbteId);
            }

            $errMotivo = !empty($errText) ? implode('; ', $errText) : (!empty($obsText) ? implode('; ', $obsText) : 'Rechazado por ARCA');
            ArcaService::updateComprobanteError($cbteId, 'rechazada', 'DATOS_RECHAZADOS', $errMotivo, $obsCompleta, $res);
            $this->liberarNumero($cbteId);
            ArcaService::logEvento($cbteId, 'rechazado', 'Rechazado por ARCA: ' . $errMotivo);
            ConfigService::logWs($this->emisor['id'], 'wsfe', 'FECAESolicitar', false, $duracion, 'Rechazado: ' . $errMotivo);
            throw new \Exception('ARCA rechazó el comprobante: ' . $errMotivo);
        } finally {
            Database::fetchOne('SELECT RELEASE_LOCK(?)', array($lockKey));
        }
    }

    /**
     * Libera el número de un comprobante no autorizado (numero = NULL; MySQL admite varios NULL en el índice único).
     */
    private function liberarNumero($cbteId)
    {
        Database::execute(
            "UPDATE arca_comprobantes SET numero = NULL, updated_at = NOW() WHERE id = ? AND estado <> 'autorizada'",
            array((int)$cbteId)
        );
    }

    private function liberarNumerosNoAutorizados(array $cbteData, $desdeNumero)
    {
        $rows = Database::fetchAll(
            "SELECT id, numero FROM arca_comprobantes WHERE emisor_id = ? AND ambiente = ? AND punto_venta = ? AND tipo_cbte = ? " .
            "AND numero >= ? AND estado <> 'autorizada'",
            array((int)$this->emisor['id'], $this->ambiente, (int)$cbteData['punto_venta'], (int)$cbteData['tipo_cbte'], (int)$desdeNumero)
        );
        foreach ($rows as $r) {
            Database::execute(
                "UPDATE arca_comprobantes SET numero = NULL, estado = 'rechazada', error_codigo = 'NO_AUTORIZADO', " .
                "error_motivo = ?, locked_at = NULL, updated_at = NOW() WHERE id = ?",
                array('Número ' . (int)$r['numero'] . ' no fue autorizado por ARCA (último autorizado: ' . ((int)$desdeNumero - 1) . '). Número liberado.', (int)$r['id'])
            );
            ArcaService::logEvento($r['id'], 'rechazado', 'Número ' . (int)$r['numero'] . ' liberado: ARCA no lo registra como autorizado.');
        }
    }

    /**
     * Antes de emitir una factura para una atención, resuelve comprobantes previos de esa atención
     * que hayan quedado en error/en_proceso con número (p. ej. timeout). Si alguno resultó autorizado,
     * se registra y se aborta para no emitir una segunda factura.
     */
    private function verificarPendientesDeConsulta($consultaId, array $cbteData, $ultimoMismaSerie)
    {
        $rows = Database::fetchAll(
            "SELECT * FROM arca_comprobantes WHERE consulta_id = ? AND tipo_cbte IN (1, 6, 11) AND anulado = 0 " .
            "AND (estado = 'autorizada' OR (estado IN ('error', 'en_proceso') AND numero IS NOT NULL))",
            array((int)$consultaId)
        );
        foreach ($rows as $r) {
            if ($r['estado'] === 'autorizada') {
                throw new \Exception('El estudio ya posee una factura vigente (' . ArcaService::nombreComprobante((int)$r['tipo_cbte']) . ' ' . ArcaService::numeroCompleto($r) . ').');
            }
            $mismaSerie = ((int)$r['emisor_id'] === (int)$this->emisor['id'] && $r['ambiente'] === $this->ambiente &&
                (int)$r['punto_venta'] === (int)$cbteData['punto_venta'] && (int)$r['tipo_cbte'] === (int)$cbteData['tipo_cbte']);
            if ($mismaSerie && (int)$r['numero'] > (int)$ultimoMismaSerie) {
                continue; // no autorizado con certeza; se libera en liberarNumerosNoAutorizados()
            }
            if (!$mismaSerie) {
                throw new \Exception('El estudio tiene un comprobante pendiente de verificación (' . ArcaService::numeroCompleto($r) . ') en otro punto de venta/emisor. Espere la verificación automática.');
            }
            $cons = $this->compConsultar($r['punto_venta'], $r['tipo_cbte'], $r['numero']);
            if ($cons['ok'] && !empty($cons['cae'])) {
                ArcaService::updateComprobanteAuth($r['id'], $cons['cae'], $cons['cae_vto'], 'Autorizado: verificado antes de una nueva emisión.', null);
                ArcaService::logEvento($r['id'], 'autorizado', 'Verificado como autorizado antes de reemitir. CAE: ' . $cons['cae']);
                throw new \Exception('El comprobante ' . ArcaService::numeroCompleto($r) . ' de este estudio resultó autorizado por ARCA (CAE ' . $cons['cae'] . '). No se emitió una nueva factura.');
            }
            ArcaService::updateComprobanteError($r['id'], 'rechazada', 'NO_AUTORIZADO', 'Verificado en ARCA: no autorizado.');
            $this->liberarNumero($r['id']);
        }
    }

    private function buildAuthXml()
    {
        $ta = $this->wsaa->getTicketAcceso();
        $cuit = preg_replace('/[^0-9]/', '', (string)$this->emisor['cuit']);
        return '<Auth><Token>' . $ta['token'] . '</Token><Sign>' . $ta['sign'] . '</Sign><Cuit>' . $cuit . '</Cuit></Auth>';
    }

    private function callSoap($method, $bodyXml)
    {
        $endpoint = ($this->ambiente === 'produccion') ? self::URL_PROD : self::URL_HOMO;
        $envelope = "<?xml version=\"1.0\" encoding=\"utf-8\"?>\n" .
            "<soap12:Envelope xmlns:xsi=\"http://www.w3.org/2001/XMLSchema-instance\" xmlns:xsd=\"http://www.w3.org/2001/XMLSchema\" xmlns:soap12=\"http://www.w3.org/2003/05/soap-envelope\">\n" .
            "  <soap12:Body>\n    {$bodyXml}\n  </soap12:Body>\n" .
            "</soap12:Envelope>";

        $ch = curl_init($endpoint);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $envelope);
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeout);
        curl_setopt($ch, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        ArcaService::applySslOptions($ch);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Content-Type: application/soap+xml; charset=utf-8',
            'SOAPAction: "' . self::NS . $method . '"',
        ));

        $res = curl_exec($ch);
        $err = curl_error($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($err) {
            throw new \Exception("Error de red cURL en $method: $err");
        }
        if ($code >= 500) {
            // Respuesta recibida con error (SOAP Fault): la solicitud no fue procesada
            $fault = (new SoapXml((string)$res))->fault();
            throw new \RuntimeException("HTTP $code en $method" . ($fault !== '' ? ": $fault" : ''));
        }
        return (string)$res;
    }

    private function parseParamRecords($soapXml, $tagItem)
    {
        $records = array();
        $x = new SoapXml($soapXml);
        foreach ($x->nodes($tagItem) as $node) {
            $id = $x->text('Id', $node);
            if ($id === '') {
                continue;
            }
            $records[] = array(
                'codigo'        => $id,
                'descripcion'   => $x->text('Desc', $node),
                'vigente_desde' => SoapXml::fecha($x->text('FchDesde', $node)),
                'vigente_hasta' => SoapXml::fecha($x->text('FchHasta', $node)),
            );
        }
        if (empty($records)) {
            $this->checkErrorsInResponse($soapXml);
        }
        return $records;
    }

    private function checkErrorsInResponse($soapXml)
    {
        $errs = (new SoapXml($soapXml))->messages('Err');
        if (!empty($errs)) {
            throw new \Exception('ARCA: ' . implode('; ', $errs));
        }
    }
}
