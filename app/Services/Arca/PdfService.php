<?php
namespace App\Services\Arca;

use App\Core\Database;
use App\Core\Env;

class PdfService
{
    public static function resolveStorageDir()
    {
        $dir = Env::get('STORAGE_COMPROBANTES');
        if (empty($dir)) {
            $dir = dirname(dirname(dirname(__DIR__))) . '/storage/comprobantes';
        }
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        return rtrim($dir, '/\\');
    }

    public static function resolveExistingPath($comprobante)
    {
        if (!empty($comprobante['pdf_path']) && file_exists($comprobante['pdf_path'])) {
            return $comprobante['pdf_path'];
        }
        $fileName = !empty($comprobante['pdf_path']) ? basename($comprobante['pdf_path']) : '';
        if ($fileName !== '') {
            $local = self::resolveStorageDir() . '/' . $fileName;
            if (file_exists($local)) {
                return $local;
            }
            $legacyDir = Env::get('LEGACY_STORAGE_COMPROBANTES');
            if (!empty($legacyDir) && file_exists(rtrim($legacyDir, '/\\') . '/' . $fileName)) {
                return rtrim($legacyDir, '/\\') . '/' . $fileName;
            }
        }
        return null;
    }

    public static function generar($comprobanteId)
    {
        $cbte = ArcaService::getComprobanteById($comprobanteId);
        if (!$cbte) {
            throw new \Exception('Comprobante no encontrado para generar PDF.');
        }

        $items = ArcaService::getComprobanteItems($comprobanteId);
        $emisor = ConfigService::getEmisorById((int)$cbte['emisor_id']);
        if (!$emisor) {
            $emisor = ConfigService::getDefaultEmisor($cbte['ambiente']);
        }

        $tcpdfFile = dirname(dirname(dirname(__DIR__))) . '/lib/TCPDF/tcpdf.php';
        require_once $tcpdfFile;

        $storageDir = self::resolveStorageDir();
        $formatoNombre = ConfigService::get('pdf_nombre_formato', 'Comprobante_{pv}-{numero}.pdf');
        $pvFmt = sprintf('%04d', (int)$cbte['punto_venta']);
        $numFmt = sprintf('%08d', (int)$cbte['numero']);
        $fileName = str_replace(array('{pv}', '{numero}'), array($pvFmt, $numFmt), $formatoNombre);
        // Sanear (evita path traversal) y anteponer tipo, CUIT y ambiente para que la Factura y la NC
        // con el mismo número, u otro emisor/ambiente, no se pisen entre sí.
        $fileName = preg_replace('/[^A-Za-z0-9_.\-]/', '_', basename(str_replace('\\', '/', $fileName)));
        $fileName = preg_replace('/\.pdf$/i', '', trim($fileName, '.')) . '.pdf';
        $cuitEm = $emisor ? preg_replace('/[^0-9]/', '', (string)$emisor['cuit']) : '0';
        $prefijo = sprintf('%03d_%s_%s_', (int)$cbte['tipo_cbte'], $cuitEm, $cbte['ambiente'] === 'produccion' ? 'P' : 'H');
        $filePath = $storageDir . '/' . $prefijo . $fileName;

        $pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('SIMA Gestión');
        $pdf->SetAuthor($emisor ? $emisor['razon_social'] : 'SIMA');
        $pdf->SetTitle(ArcaService::nombreComprobante((int)$cbte['tipo_cbte']) . ' ' . $pvFmt . '-' . $numFmt);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(10, 10, 10);
        $pdf->SetAutoPageBreak(true, 15);
        $pdf->AddPage();

        $isHomo = ($cbte['ambiente'] === 'homologacion');
        $letra = !empty($cbte['letra']) ? $cbte['letra'] : 'B';
        $codTipo = sprintf('%03d', (int)$cbte['tipo_cbte']);
        $nombreCbte = mb_strtoupper(ArcaService::nombreComprobante((int)$cbte['tipo_cbte']), 'UTF-8');

        $pdf->SetFont('helvetica', 'B', 24);
        $pdf->SetXY(98, 10);
        $pdf->Cell(14, 12, $letra, 1, 0, 'C');
        $pdf->SetFont('helvetica', 'B', 7);
        $pdf->SetXY(98, 22);
        $pdf->Cell(14, 4, 'COD. ' . $codTipo, 1, 0, 'C');
        $pdf->Line(105, 26, 105, 60);

        $pdf->SetXY(10, 10);
        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->Cell(85, 6, $emisor ? $emisor['razon_social'] : 'SIMA', 0, 1, 'L');
        if ($emisor && !empty($emisor['nombre_fantasia'])) {
            $pdf->SetFont('helvetica', 'I', 10);
            $pdf->Cell(85, 5, $emisor['nombre_fantasia'], 0, 1, 'L');
        }
        $pdf->SetFont('helvetica', '', 8);
        $pdf->MultiCell(85, 4, 'Domicilio Comercial: ' . ($emisor ? $emisor['domicilio'] : ''), 0, 'L');
        $condIvaEm = ($emisor && $emisor['condicion_iva'] === 'monotributo') ? 'Monotributo' : 'IVA Responsable Inscripto';
        $pdf->Cell(85, 4, 'Condición frente al IVA: ' . $condIvaEm, 0, 1, 'L');

        $pdf->SetXY(115, 10);
        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->Cell(85, 6, $nombreCbte, 0, 1, 'R');
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->SetX(115);
        $pdf->Cell(85, 5, "Punto de Venta: $pvFmt   Comp. Nro: $numFmt", 0, 1, 'R');
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetX(115);
        $fchCbteFmt = date('d/m/Y', strtotime($cbte['fecha_cbte']));
        $pdf->Cell(85, 4, 'Fecha de Emisión: ' . $fchCbteFmt, 0, 1, 'R');
        $cuitEmisor = $emisor ? $emisor['cuit'] : '';
        $pdf->SetX(115);
        $pdf->Cell(85, 4, 'CUIT: ' . $cuitEmisor, 0, 1, 'R');
        $pdf->SetX(115);
        $iibb = ($emisor && !empty($emisor['ingresos_brutos'])) ? $emisor['ingresos_brutos'] : $cuitEmisor;
        $pdf->Cell(85, 4, 'Ingresos Brutos: ' . $iibb, 0, 1, 'R');
        if ($emisor && !empty($emisor['inicio_actividades'])) {
            $pdf->SetX(115);
            $pdf->Cell(85, 4, 'Inicio de Actividades: ' . date('d/m/Y', strtotime($emisor['inicio_actividades'])), 0, 1, 'R');
        }

        $pdf->Rect(10, 10, 190, 52);
        $pdf->SetXY(10, 63);
        $pdf->SetFont('helvetica', 'B', 8);
        $fsd = !empty($cbte['fch_serv_desde']) ? date('d/m/Y', strtotime($cbte['fch_serv_desde'])) : $fchCbteFmt;
        $fsh = !empty($cbte['fch_serv_hasta']) ? date('d/m/Y', strtotime($cbte['fch_serv_hasta'])) : $fchCbteFmt;
        $fvp = !empty($cbte['fch_vto_pago']) ? date('d/m/Y', strtotime($cbte['fch_vto_pago'])) : $fchCbteFmt;
        $pdf->Cell(63, 6, 'Período Facturado Desde: ' . $fsd, 1, 0, 'L');
        $pdf->Cell(63, 6, 'Hasta: ' . $fsh, 1, 0, 'L');
        $pdf->Cell(64, 6, 'Vto. para el Pago: ' . $fvp, 1, 1, 'L');

        $pdf->SetY(70);
        $pdf->SetFont('helvetica', '', 8);
        $docDesc = ((int)$cbte['receptor_doc_tipo'] === 80) ? 'CUIT' : 'DNI';
        $docVal  = !empty($cbte['receptor_doc_nro']) ? $cbte['receptor_doc_nro'] : '0';
        $recNom  = !empty($cbte['receptor_nombre']) ? $cbte['receptor_nombre'] : 'Consumidor Final';
        $condRec = 'Consumidor Final';
        if ((int)$cbte['receptor_cond_iva'] === 1) {
            $condRec = 'IVA Responsable Inscripto';
        } elseif ((int)$cbte['receptor_cond_iva'] === 4) {
            $condRec = 'IVA Sujeto Exento';
        } elseif ((int)$cbte['receptor_cond_iva'] === 6) {
            $condRec = 'Responsable Monotributo';
        }

        $asocHtml = '';
        if (!empty($cbte['cbte_asociado_id'])) {
            $orig = ArcaService::getComprobanteById((int)$cbte['cbte_asociado_id']);
            if ($orig) {
                $asocHtml = '<tr><td colspan="2" style="background-color:#fcfcfc;"><strong>Comprobante Asociado:</strong> ' .
                    htmlspecialchars(ArcaService::nombreComprobante((int)$orig['tipo_cbte']) . ' ' . sprintf('%04d-%08d', $orig['punto_venta'], $orig['numero'])) .
                    ' | Fecha: ' . date('d/m/Y', strtotime($orig['fecha_cbte'])) . '</td></tr>';
            }
        }

        $htmlRec = '<table cellpadding="3" cellspacing="0" border="1" style="width:100%;">' .
            '<tr><td style="width:60%;"><strong>' . $docDesc . ':</strong> ' . htmlspecialchars($docVal) . ' &nbsp; <strong>Nombre:</strong> ' . htmlspecialchars($recNom) . '</td>' .
            '<td style="width:40%;"><strong>Condición IVA:</strong> ' . $condRec . '</td></tr>' .
            '<tr><td style="width:60%;"><strong>Domicilio:</strong> ' . htmlspecialchars($cbte['receptor_domicilio'] ?: '-') . '</td>' .
            '<td style="width:40%;"><strong>Condición Venta:</strong> ' . htmlspecialchars($cbte['medio_pago'] ?: 'Contado') . '</td></tr>' .
            $asocHtml . '</table>';
        $pdf->writeHTML($htmlRec, true, false, false, false, '');

        if ($isHomo) {
            $pdf->SetFont('helvetica', 'B', 26);
            $pdf->SetTextColor(220, 50, 50);
            $pdf->SetXY(10, 88);
            $pdf->Cell(190, 8, 'SIN VALIDEZ FISCAL - AMBIENTE DE PRUEBAS', 0, 1, 'C');
            $pdf->SetTextColor(0, 0, 0);
        }

        $pdf->SetY(98);
        $discIva = ($letra === 'A');
        $htmlItems = '<table cellpadding="4" cellspacing="0" border="1" style="width:100%;font-size:8pt;">' .
            '<tr style="background-color:#f0f0f0;font-weight:bold;text-align:center;">' .
            '<th style="width:12%;">Código</th><th style="width:44%;">Descripción</th><th style="width:10%;">Cant.</th><th style="width:14%;">P. Unit.</th>' .
            ($discIva ? '<th style="width:8%;">IVA</th>' : '') .
            '<th style="width:' . ($discIva ? '12%' : '20%') . ';">Subtotal</th></tr>';

        foreach ($items as $it) {
            $ali = '0%';
            if ((int)$it['alicuota_iva_id'] === 5) {
                $ali = '21%';
            } elseif ((int)$it['alicuota_iva_id'] === 4) {
                $ali = '10.5%';
            }
            $htmlItems .= '<tr><td style="text-align:center;">-</td><td>' . htmlspecialchars($it['descripcion']) . '</td>' .
                '<td style="text-align:right;">' . number_format((float)$it['cantidad'], 2, ',', '.') . '</td>' .
                '<td style="text-align:right;">$ ' . number_format((float)$it['precio_unitario'], 2, ',', '.') . '</td>' .
                ($discIva ? '<td style="text-align:center;">' . $ali . '</td>' : '') .
                '<td style="text-align:right;font-weight:bold;">$ ' . number_format((float)$it['importe_total'], 2, ',', '.') . '</td></tr>';
        }
        $htmlItems .= '</table>';
        $pdf->writeHTML($htmlItems, true, false, false, false, '');

        $pdf->SetY(225);
        $htmlTot = '<table cellpadding="3" cellspacing="0" border="1" style="width:100%;font-size:8.5pt;">';
        if ($discIva) {
            $htmlTot .= '<tr><td style="width:70%;text-align:right;"><strong>Importe Neto Gravado:</strong></td><td style="width:30%;text-align:right;">$ ' . number_format((float)$cbte['imp_neto'], 2, ',', '.') . '</td></tr>';
            $htmlTot .= '<tr><td style="width:70%;text-align:right;"><strong>IVA:</strong></td><td style="width:30%;text-align:right;">$ ' . number_format((float)$cbte['imp_iva'], 2, ',', '.') . '</td></tr>';
        } elseif ((float)$cbte['imp_exento'] > 0) {
            $htmlTot .= '<tr><td style="width:70%;text-align:right;"><strong>Importe Exento:</strong></td><td style="width:30%;text-align:right;">$ ' . number_format((float)$cbte['imp_exento'], 2, ',', '.') . '</td></tr>';
        }
        $htmlTot .= '<tr style="background-color:#f7f7f7;font-size:11pt;font-weight:bold;"><td style="width:70%;text-align:right;">Importe Total:</td><td style="width:30%;text-align:right;">$ ' . number_format((float)$cbte['imp_total'], 2, ',', '.') . '</td></tr></table>';
        $pdf->writeHTML($htmlTot, true, false, false, false, '');

        $pdf->SetY(248);
        $qrUrl = ArcaService::qrUrl($cbte, $cuitEmisor);
        if ($qrUrl !== '') {
            $pdf->write2DBarcode($qrUrl, 'QRCODE,H', 10, 248, 38, 38, array('border' => false, 'padding' => 0, 'fgcolor' => array(0, 0, 0), 'bgcolor' => false), 'N');
        }

        $caeVal = !empty($cbte['cae']) ? $cbte['cae'] : 'SIN CAE';
        $caeVto = !empty($cbte['cae_vto']) ? date('d/m/Y', strtotime($cbte['cae_vto'])) : '-';
        $pdf->SetXY(55, 252);
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(80, 5, 'CAE N°: ' . $caeVal, 0, 1, 'L');
        $pdf->SetX(55);
        $pdf->Cell(80, 5, 'Fecha de Vto. de CAE: ' . $caeVto, 0, 1, 'L');
        $pdf->SetXY(55, 264);
        $pdf->SetFont('helvetica', 'I', 7.5);
        $pdf->MultiCell(140, 4, ConfigService::get('pdf_leyenda_pie', 'Comprobante autorizado por ARCA.'), 0, 'L');

        $pdf->Output($filePath, 'F');
        Database::execute('UPDATE arca_comprobantes SET pdf_path = ?, updated_at = NOW() WHERE id = ?', array($filePath, (int)$comprobanteId));
        return $filePath;
    }

    public static function ensurePdf($comprobanteId)
    {
        $cbte = ArcaService::getComprobanteById($comprobanteId);
        if (!$cbte) {
            return null;
        }
        $existing = self::resolveExistingPath($cbte);
        if ($existing !== null) {
            return $existing;
        }
        return self::generar($comprobanteId);
    }
}
