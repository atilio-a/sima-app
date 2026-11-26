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
        $app = 'DOWN';
        $db = 'DOWN';
        $auth = 'DOWN';
        if (preg_match('/<AppServer[^>]*>(.*?)<\/AppServer>/i', $res, $m)) {
            $app = trim($m[1]);
        }
        if (preg_match('/<DbServer[^>]*>(.*?)<\/DbServer>/i', $res, $m)) {
            $db = trim($m[1]);
        }
        if (preg_match('/<AuthServer[^>]*>(.*?)<\/AuthServer>/i', $res, $m)) {
            $auth = trim($m[1]);
        }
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
        if (preg_match('/<CbteNro[^>]*>(\d+)<\/CbteNro>/i', $res, $m)) {
            return (int)$m[1];
        }
        $this->checkErrorsInResponse($res);
        return 0;
    }

    public function getPuntosVenta()
    {
        $res = $this->callSoap('FEParamGetPtosVenta', '<FEParamGetPtosVenta xmlns="' . self::NS . '">' . $this->buildAuthXml() . '</FEParamGetPtosVenta>');
        $puntos = array();
        if (preg_match_all('/<PtoVenta>(.*?)<\/PtoVenta>/is', $res, $matches)) {
            foreach ($matches[1] as $itemXml) {
                $nro = 0;
                $emision = '';
                $bloq = 0;
                if (preg_match('/<Nro[^>]*>(\d+)<\/Nro>/i', $itemXml, $m)) {
                    $nro = (int)$m[1];
                }
                if (preg_match('/<EmisionTipo[^>]*>(.*?)<\/EmisionTipo>/i', $itemXml, $m)) {
                    $emision = trim($m[1]);
                }
                if (preg_match('/<Bloqueado[^>]*>(.*?)<\/Bloqueado>/i', $itemXml, $m)) {
                    $bloq = (trim($m[1]) === 'S') ? 1 : 0;
                }
                if ($nro > 0) {
                    $puntos[] = array('numero' => $nro, 'tipo_emision' => $emision, 'bloqueado' => $bloq);
                }
            }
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

        $cae = '';
        $caeVto = '';
        $resultado = '';
        if (preg_match('/<CodAutorizacion[^>]*>(.*?)<\/CodAutorizacion>/i', $res, $m)) {
            $cae = trim($m[1]);
        }
        if (preg_match('/<FchVto[^>]*>(.*?)<\/FchVto>/i', $res, $m)) {
            $rawV = trim($m[1]);
            if (strlen($rawV) === 8) {
                $caeVto = substr($rawV, 0, 4) . '-' . substr($rawV, 4, 2) . '-' . substr($rawV, 6, 2);
            }
        }
        if (preg_match('/<Resultado[^>]*>(.*?)<\/Resultado>/i', $res, $m)) {
            $resultado = trim($m[1]);
        }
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
            $ultimo = $this->compUltimoAutorizado($cbteData['punto_venta'], $cbteData['tipo_cbte']);
            $proximo = $ultimo + 1;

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

            $resultado = '';
            $cae = '';
            $caeVto = '';
            if (preg_match('/<Resultado[^>]*>(.*?)<\/Resultado>/i', $res, $m)) {
                $resultado = trim($m[1]);
            }
            if (preg_match('/<CAE[^>]*>(.*?)<\/CAE>/i', $res, $m)) {
                $cae = trim($m[1]);
            }
            if (preg_match('/<CAEFchVto[^>]*>(.*?)<\/CAEFchVto>/i', $res, $m)) {
                $rawV = trim($m[1]);
                if (strlen($rawV) === 8) {
                    $caeVto = substr($rawV, 0, 4) . '-' . substr($rawV, 4, 2) . '-' . substr($rawV, 6, 2);
                }
            }

            $obsText = $this->extractMessages($res, 'Obs');
            $errText = $this->extractMessages($res, 'Err');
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
            ArcaService::logEvento($cbteId, 'rechazado', 'Rechazado por ARCA: ' . $errMotivo);
            ConfigService::logWs($this->emisor['id'], 'wsfe', 'FECAESolicitar', false, $duracion, 'Rechazado: ' . $errMotivo);
            throw new \Exception('ARCA rechazó el comprobante: ' . $errMotivo);
        } finally {
            Database::fetchOne('SELECT RELEASE_LOCK(?)', array($lockKey));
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
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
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
            throw new \Exception("El servidor de ARCA respondió con error HTTP $code");
        }
        return (string)$res;
    }

    private function extractMessages($xml, $tag)
    {
        $list = array();
        if (preg_match_all('/<' . $tag . '>(.*?)<\/' . $tag . '>/is', $xml, $matches)) {
            foreach ($matches[1] as $node) {
                $c = '';
                $msg = '';
                if (preg_match('/<Code[^>]*>(.*?)<\/Code>/i', $node, $cm)) {
                    $c = trim($cm[1]);
                }
                if (preg_match('/<Msg[^>]*>(.*?)<\/Msg>/i', $node, $mm)) {
                    $msg = trim($mm[1]);
                }
                $list[] = "[$c] $msg";
            }
        }
        return $list;
    }

    private function parseParamRecords($soapXml, $tagItem)
    {
        $records = array();
        if (preg_match_all('/<' . $tagItem . '>(.*?)<\/' . $tagItem . '>/is', $soapXml, $matches)) {
            foreach ($matches[1] as $itemXml) {
                $id = '';
                $desc = '';
                $desde = null;
                $hasta = null;
                if (preg_match('/<Id[^>]*>(.*?)<\/Id>/i', $itemXml, $m)) {
                    $id = trim($m[1]);
                }
                if (preg_match('/<Desc[^>]*>(.*?)<\/Desc>/i', $itemXml, $m)) {
                    $desc = trim($m[1]);
                }
                if (preg_match('/<FchDesde[^>]*>(.*?)<\/FchDesde>/i', $itemXml, $m)) {
                    $d = trim($m[1]);
                    if (strlen($d) === 8) {
                        $desde = substr($d, 0, 4) . '-' . substr($d, 4, 2) . '-' . substr($d, 6, 2);
                    }
                }
                if (preg_match('/<FchHasta[^>]*>(.*?)<\/FchHasta>/i', $itemXml, $m)) {
                    $h = trim($m[1]);
                    if (strlen($h) === 8) {
                        $hasta = substr($h, 0, 4) . '-' . substr($h, 4, 2) . '-' . substr($h, 6, 2);
                    }
                }
                if ($id !== '') {
                    $records[] = array('codigo' => $id, 'descripcion' => $desc, 'vigente_desde' => $desde, 'vigente_hasta' => $hasta);
                }
            }
        }
        return $records;
    }

    private function checkErrorsInResponse($soapXml)
    {
        $errs = $this->extractMessages($soapXml, 'Err');
        if (!empty($errs)) {
            throw new \Exception('ARCA: ' . implode('; ', $errs));
        }
    }
}
