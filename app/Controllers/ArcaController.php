<?php
namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\View;
use App\Services\Arca\ArcaService;
use App\Services\Arca\ConfigService;
use App\Services\Arca\DispatchService;
use App\Services\Arca\MailerService;
use App\Services\Arca\PdfService;
use App\Services\Arca\WsaaClient;
use App\Services\Arca\WsfeClient;
use App\Services\WhatsApp\CloudApiClient;
use App\Services\WhatsApp\PhoneNormalizer;

class ArcaController
{
    public function atenciones()
    {
        $desde = !empty($_GET['desde']) ? preg_replace('/[^0-9\-]/', '', $_GET['desde']) : date('Y-m-01');
        $hasta = !empty($_GET['hasta']) ? preg_replace('/[^0-9\-]/', '', $_GET['hasta']) : date('Y-m-d');
        $osocialId = !empty($_GET['osocial_id']) ? (int)$_GET['osocial_id'] : null;
        $medicId = !empty($_GET['medic_id']) ? (int)$_GET['medic_id'] : null;
        $categoryId = !empty($_GET['category_id']) ? (int)$_GET['category_id'] : null;
        $estadoFactura = isset($_GET['estado_factura']) ? trim((string)$_GET['estado_factura']) : '';
        $q = isset($_GET['q']) ? trim((string)$_GET['q']) : '';

        $obras = Database::fetchAll('SELECT * FROM osocial ORDER BY nombre ASC');
        $medics = Database::fetchAll('SELECT * FROM medic WHERE is_profesional = 1 ORDER BY lastname ASC, name ASC');
        $categorias = Database::fetchAll('SELECT * FROM category ORDER BY name ASC');

        $facturables = ConfigService::getCategoriasEstudio(true);
        $catsFactMap = array();
        foreach ($facturables as $fc) {
            $catsFactMap[(int)$fc['categoria_estudio_id']] = $fc;
        }

        $atenciones = ArcaService::getAtencionesConsulta($desde, $hasta, $osocialId, $medicId, $categoryId, $q);
        $cIds = array_map(function ($a) {
            return (int)$a['id'];
        }, $atenciones);
        $cbtesMap = ArcaService::getComprobantesMapByConsultas($cIds);

        $rows = array();
        foreach ($atenciones as $a) {
            $cid = (int)$a['id'];
            $catK = (int)$a['category_id'];
            $esCatFact = isset($catsFactMap[$catK]);
            $osNom = !empty($a['osocial_nombre']) ? $a['osocial_nombre'] : '';
            $esPart = (empty($a['osocial_id']) || (int)$a['osocial_id'] === 2 || stripos($osNom, 'particular') !== false);
            $cbte = isset($cbtesMap[$cid]) ? $cbtesMap[$cid] : null;

            $st = 'sin_facturar';
            if (!$esCatFact || !$esPart) {
                $st = 'no_aplica';
            } elseif ($cbte && $cbte['estado'] === 'autorizada' && (int)$cbte['anulado'] !== 1) {
                $st = 'facturada';
            } elseif ($cbte && (int)$cbte['anulado'] === 1) {
                $st = 'anulada';
            } elseif ($cbte && ($cbte['estado'] === 'rechazada' || $cbte['estado'] === 'error')) {
                $st = 'error';
            }

            if ($estadoFactura !== '' && $st !== $estadoFactura) {
                continue;
            }
            $a['_estado_factura'] = $st;
            $a['_comprobante'] = $cbte;
            $rows[] = $a;
        }

        View::render('arca/atenciones', array(
            'title'         => 'Facturación de Atenciones ARCA',
            'desde'         => $desde,
            'hasta'         => $hasta,
            'osocialId'     => $osocialId,
            'medicId'       => $medicId,
            'categoryId'    => $categoryId,
            'estadoFactura' => $estadoFactura,
            'q'             => $q,
            'obras'         => $obras,
            'medics'        => $medics,
            'categorias'    => $categorias,
            'atenciones'    => $rows,
            'ambiente'      => ConfigService::get('ambiente', 'homologacion'),
        ));
    }

    public function getConsultaFactura()
    {
        $id = !empty($_GET['id']) ? (int)$_GET['id'] : 0;
        $consulta = Database::fetchOne('SELECT * FROM reservation WHERE id = ? LIMIT 1', array($id));
        if (!$consulta) {
            View::json(array('ok' => false, 'error' => 'Registro de atención no encontrado.'));
        }

        $catId = (int)$consulta['category_id'];
        $cfgCat = ConfigService::getCategoriaEstudio($catId);
        if (!$cfgCat || (int)$cfgCat['facturable'] !== 1) {
            View::json(array('ok' => false, 'error' => 'La categoría de este registro no está habilitada para facturación (RN-15).'));
        }

        $osocial = !empty($consulta['osocial_id'])
            ? Database::fetchOne('SELECT * FROM osocial WHERE id = ? LIMIT 1', array((int)$consulta['osocial_id']))
            : null;
        $osId = (int)$consulta['osocial_id'];
        $osNom = $osocial ? $osocial['nombre'] : '';
        if (!empty($osId) && $osId !== 2 && stripos($osNom, 'particular') === false) {
            View::json(array('ok' => false, 'error' => 'Solo se pueden facturar estudios particulares sin obra social (RN-17).'));
        }

        $pac = Database::fetchOne('SELECT * FROM pacient WHERE id = ? LIMIT 1', array((int)$consulta['pacient_id']));
        if (!$pac) {
            View::json(array('ok' => false, 'error' => 'El estudio no tiene paciente asociado (RN-16).'));
        }

        $ambiente = ConfigService::get('ambiente', 'homologacion');
        $emisor = !empty($cfgCat['emisor_id']) ? ConfigService::getEmisorById((int)$cfgCat['emisor_id']) : ConfigService::getDefaultEmisor($ambiente);
        if (!$emisor) {
            $emisor = ConfigService::getDefaultEmisor($ambiente);
        }
        $pvDef = $emisor ? ConfigService::getDefaultPuntoVenta((int)$emisor['id']) : null;
        $factExist = ArcaService::getUltimoByConsultaId($id);

        $importe = (float)$consulta['price'];
        if ($importe <= 0) {
            $importe = (float)$consulta['precio_obra'];
        }
        $umbralCf = ConfigService::getUmbralConsumidorFinal();
        $cleanDni = preg_replace('/[^0-9]/', '', (string)$pac['no']);
        $alertaDni = ($cleanDni === '' && ConfigService::requiereIdentificacion($importe))
            ? 'Para importes de $ ' . number_format($umbralCf, 2, ',', '.') . ' o superiores el DNI es obligatorio (RN-08).'
            : '';

        View::json(array(
            'ok'                => true,
            'consulta_id'       => (int)$consulta['id'],
            'categoria_nombre'  => $cfgCat['categoria_nombre'],
            'fecha_atencion'    => $consulta['date_at'],
            'hora_atencion'     => $consulta['time_at'],
            'paciente_nombre'   => trim($pac['lastname'] . ' ' . $pac['name']),
            'paciente_dni'      => $cleanDni,
            'paciente_email'    => $pac['email'] ?: '',
            'paciente_telefono' => $pac['telefono_whatsapp'] ?: ($pac['phone'] ?: ''),
            'acepta_whatsapp'   => (int)$pac['acepta_whatsapp'],
            'emisor_nombre'     => $emisor ? $emisor['razon_social'] : '',
            'punto_venta'       => $pvDef ? (int)$pvDef['numero'] : 1,
            'importe_sugerido'  => number_format($importe, 2, '.', ''),
            'descripcion_item'  => $cfgCat['descripcion_item'],
            'alicuota_iva_id'   => (int)$cfgCat['alicuota_iva_id'],
            'alerta_dni'        => $alertaDni,
            'factura_existente' => $factExist ? array(
                'id'           => (int)$factExist['id'],
                'estado'       => $factExist['estado'],
                'tipo'         => ArcaService::nombreComprobante((int)$factExist['tipo_cbte']),
                'numero'       => ArcaService::numeroCompleto($factExist),
                'cae'          => $factExist['cae'],
                'anulado'      => (int)$factExist['anulado'],
                'error_motivo' => $factExist['error_motivo'],
            ) : null,
        ));
    }

    public function generarFactura()
    {
        $consultaId = !empty($_POST['consulta_id']) ? (int)$_POST['consulta_id'] : 0;
        $importe = !empty($_POST['importe_total']) ? (float)$_POST['importe_total'] : 0.0;

        try {
            $res = ArcaService::emitirFacturaEstudio($consultaId, $importe, $_POST, Auth::id());
            $cbte = $res['comprobante'];
            Audit::log('arca.emit', 'arca_comprobantes', $cbte['id'], 'Factura autorizada CAE ' . $cbte['cae']);

            View::json(array(
                'ok'             => true,
                'message'        => 'Factura autorizada con éxito por ARCA.',
                'comprobante_id' => (int)$cbte['id'],
                'tipo'           => ArcaService::nombreComprobante((int)$cbte['tipo_cbte']),
                'numero'         => ArcaService::numeroCompleto($cbte),
                'cae'            => $cbte['cae'],
                'cae_vto'        => date('d/m/Y', strtotime($cbte['cae_vto'])),
                'total'          => number_format((float)$cbte['imp_total'], 2, ',', '.'),
                'pdf_url'        => View::url('/arca/pdf?id=' . (int)$cbte['id']),
                'envios'         => $res['envios'],
                'advertencias'   => isset($res['advertencias']) ? $res['advertencias'] : array(),
            ));
        } catch (\Throwable $e) {
            View::json(array('ok' => false, 'error' => $e->getMessage()));
        }
    }

    public function comprobantes()
    {
        $desde = !empty($_GET['desde']) ? preg_replace('/[^0-9\-]/', '', $_GET['desde']) : date('Y-m-01');
        $hasta = !empty($_GET['hasta']) ? preg_replace('/[^0-9\-]/', '', $_GET['hasta']) : date('Y-m-d');
        $emisorId = !empty($_GET['emisor_id']) ? (int)$_GET['emisor_id'] : 0;
        $categoriaId = !empty($_GET['categoria_id']) ? (int)$_GET['categoria_id'] : 0;
        $tipoCbte = !empty($_GET['tipo_cbte']) ? (int)$_GET['tipo_cbte'] : 0;
        $estado = !empty($_GET['estado']) ? preg_replace('/[^a-z_]/', '', $_GET['estado']) : '';
        $q = isset($_GET['q']) ? trim((string)$_GET['q']) : '';
        $tab = (isset($_GET['tab']) && $_GET['tab'] === 'resumen') ? 'resumen' : 'listado';

        $filters = compact('desde', 'hasta', 'emisorId', 'categoriaId', 'tipoCbte', 'estado', 'q');
        $comprobantes = ArcaService::getComprobantesFiltered(array(
            'desde'        => $desde,
            'hasta'        => $hasta,
            'emisor_id'    => $emisorId,
            'categoria_id' => $categoriaId,
            'tipo_cbte'    => $tipoCbte,
            'estado'       => $estado,
            'q'            => $q,
        ));

        $ids = array_map(function ($c) {
            return (int)$c['id'];
        }, $comprobantes);
        $enviosMap = ArcaService::getEnviosMapByComprobantes($ids);

        $totales = array('facturas' => 0, 'nc' => 0, 'bruto' => 0.0, 'nc_monto' => 0.0, 'neto' => 0.0, 'exento' => 0.0, 'iva' => 0.0);
        $porCat = array();
        foreach ($comprobantes as $cb) {
            if ($cb['estado'] !== 'autorizada') {
                continue;
            }
            $isNc = in_array((int)$cb['tipo_cbte'], array(3, 8, 13), true);
            $monto = (float)$cb['imp_total'];
            $catNom = !empty($cb['categoria_nombre']) ? $cb['categoria_nombre'] : 'Sin Categoría';
            if (!isset($porCat[$catNom])) {
                $porCat[$catNom] = array('cant' => 0, 'total' => 0.0);
            }
            $porCat[$catNom]['cant']++;
            if ($isNc) {
                $totales['nc']++;
                $totales['nc_monto'] += $monto;
                $porCat[$catNom]['total'] -= $monto;
            } else {
                $totales['facturas']++;
                $totales['bruto'] += $monto;
                $totales['neto'] += (float)$cb['imp_neto'];
                $totales['exento'] += (float)$cb['imp_exento'];
                $totales['iva'] += (float)$cb['imp_iva'];
                $porCat[$catNom]['total'] += $monto;
            }
        }

        View::render('arca/comprobantes', array(
            'title'        => 'Comprobantes Electrónicos ARCA',
            'ambiente'     => ConfigService::get('ambiente', 'homologacion'),
            'filters'      => $filters,
            'tab'          => $tab,
            'emisores'     => ConfigService::getAllEmisores(),
            'categorias'   => Database::fetchAll('SELECT * FROM category ORDER BY name ASC'),
            'comprobantes' => $comprobantes,
            'enviosMap'    => $enviosMap,
            'totales'      => $totales,
            'porCategoria' => $porCat,
        ));
    }

    public function detalleComprobante()
    {
        $id = !empty($_GET['id']) ? (int)$_GET['id'] : 0;
        $cbte = ArcaService::getComprobanteById($id);
        if (!$cbte) {
            View::json(array('ok' => false, 'error' => 'Comprobante no encontrado.'));
        }
        $emisor = ConfigService::getEmisorById((int)$cbte['emisor_id']);
        $items = ArcaService::getComprobanteItems($id);
        $envios = ArcaService::getEnvios($id);
        $eventos = ArcaService::getEventos($id);

        View::json(array(
            'ok'              => true,
            'id'              => (int)$cbte['id'],
            'tipo_nombre'     => ArcaService::nombreComprobante((int)$cbte['tipo_cbte']),
            'numero_completo' => ArcaService::numeroCompleto($cbte),
            'fecha_cbte'      => date('d/m/Y', strtotime($cbte['fecha_cbte'])),
            'cae'             => $cbte['cae'] ?: '-',
            'cae_vto'         => !empty($cbte['cae_vto']) ? date('d/m/Y', strtotime($cbte['cae_vto'])) : '-',
            'ambiente'        => $cbte['ambiente'],
            'estado'          => $cbte['estado'],
            'anulado'         => (int)$cbte['anulado'],
            'receptor_nombre' => $cbte['receptor_nombre'],
            'receptor_doc'    => $cbte['receptor_doc_nro'],
            'receptor_email'  => $cbte['receptor_email'],
            'imp_total'       => number_format((float)$cbte['imp_total'], 2, ',', '.'),
            'emisor_nombre'   => $emisor ? $emisor['razon_social'] : '-',
            'observaciones'   => $cbte['observaciones'] ?: '-',
            'error_motivo'    => $cbte['error_motivo'] ?: '-',
            'items'           => $items,
            'envios'          => $envios,
            'eventos'         => array_map(function ($ev) {
                return array(
                    'evento'     => $ev['evento'],
                    'detalle'    => $ev['detalle'],
                    'created_at' => date('d/m/Y H:i:s', strtotime($ev['created_at'])),
                    'usuario'    => !empty($ev['user_name']) ? ($ev['user_name'] . ' ' . $ev['user_lastname']) : 'Sistema',
                );
            }, $eventos),
        ));
    }

    public function descargarPdf()
    {
        $id = !empty($_GET['id']) ? (int)$_GET['id'] : 0;
        $cbte = ArcaService::getComprobanteById($id);
        if (!$cbte || $cbte['estado'] !== 'autorizada') {
            http_response_code(404);
            echo 'Solo se puede descargar el PDF de comprobantes autorizados.';
            exit;
        }
        try {
            $path = PdfService::ensurePdf($id);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo 'No se pudo generar el PDF del comprobante.';
            exit;
        }
        if (!$path || !file_exists($path)) {
            http_response_code(404);
            echo 'PDF no encontrado.';
            exit;
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . basename($path) . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    public function reenviar()
    {
        $id = !empty($_POST['comprobante_id']) ? (int)$_POST['comprobante_id'] : 0;
        $canal = !empty($_POST['canal']) ? trim((string)$_POST['canal']) : 'ambos';
        if (!in_array($canal, array('email', 'whatsapp', 'ambos'), true)) {
            View::json(array('ok' => false, 'error' => 'Canal de envío inválido.'));
        }
        $cbte = ArcaService::getComprobanteById($id);
        if (!$cbte || $cbte['estado'] !== 'autorizada') {
            View::json(array('ok' => false, 'error' => 'Solo se pueden reenviar comprobantes autorizados.'));
        }

        $email = trim(isset($_POST['email']) ? (string)$_POST['email'] : '');
        $whatsapp = trim(isset($_POST['whatsapp']) ? (string)$_POST['whatsapp'] : '');
        if ($email === '') {
            $email = (string)$cbte['receptor_email'];
        }
        if ($whatsapp === '' && !empty($cbte['paciente_id'])) {
            $pac = Database::fetchOne('SELECT telefono_whatsapp, phone FROM pacient WHERE id = ? LIMIT 1', array((int)$cbte['paciente_id']));
            if ($pac) {
                $whatsapp = $pac['telefono_whatsapp'] ?: $pac['phone'];
            }
        }

        try {
            $res = DispatchService::enviar($cbte, $canal, array('email' => $email, 'whatsapp' => $whatsapp), 'manual', Auth::id());
            View::json(array('ok' => true, 'message' => 'Reenvío ejecutado.', 'detalle' => $res));
        } catch (\Throwable $e) {
            View::json(array('ok' => false, 'error' => $e->getMessage()));
        }
    }

    public function anular()
    {
        $id = !empty($_POST['comprobante_id']) ? (int)$_POST['comprobante_id'] : 0;
        $motivo = trim(isset($_POST['motivo']) ? (string)$_POST['motivo'] : '');
        $notificar = !empty($_POST['notificar_paciente']);

        try {
            $nc = ArcaService::anularConNotaCredito($id, $motivo, $notificar, Auth::id());
            Audit::log('arca.void', 'arca_comprobantes', $id, 'Anulado con NC ' . ArcaService::numeroCompleto($nc));
            View::json(array(
                'ok'        => true,
                'message'   => 'Nota de Crédito autorizada correctamente. Comprobante original anulado.',
                'nc_id'     => (int)$nc['id'],
                'nc_tipo'   => ArcaService::nombreComprobante((int)$nc['tipo_cbte']),
                'nc_numero' => ArcaService::numeroCompleto($nc),
                'nc_cae'    => $nc['cae'],
                'pdf_url'   => View::url('/arca/pdf?id=' . (int)$nc['id']),
            ));
        } catch (\Throwable $e) {
            View::json(array('ok' => false, 'error' => $e->getMessage()));
        }
    }

    public function exportarCsv()
    {
        $desde = !empty($_GET['desde']) ? preg_replace('/[^0-9\-]/', '', $_GET['desde']) : date('Y-m-01');
        $hasta = !empty($_GET['hasta']) ? preg_replace('/[^0-9\-]/', '', $_GET['hasta']) : date('Y-m-d');
        $rows = ArcaService::getComprobantesFiltered(array(
            'desde'        => $desde,
            'hasta'        => $hasta,
            'emisor_id'    => !empty($_GET['emisor_id']) ? (int)$_GET['emisor_id'] : 0,
            'categoria_id' => !empty($_GET['categoria_id']) ? (int)$_GET['categoria_id'] : 0,
            'tipo_cbte'    => !empty($_GET['tipo_cbte']) ? (int)$_GET['tipo_cbte'] : 0,
            'estado'       => !empty($_GET['estado']) ? preg_replace('/[^a-z_]/', '', $_GET['estado']) : '',
            'q'            => '',
        ));

        $filename = 'Libro_Ventas_ARCA_' . str_replace('-', '', $desde) . '_' . str_replace('-', '', $hasta) . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo "\xEF\xBB\xBF";
        $fp = fopen('php://output', 'w');
        fputcsv($fp, array('ID', 'Fecha', 'Tipo', 'Numero', 'CAE', 'Vto CAE', 'Doc Nro', 'Receptor', 'Categoria', 'Neto', 'Exento', 'IVA', 'Total', 'Estado', 'Anulado', 'Ambiente', 'Emisor'), ';');
        // Neutraliza inyección de fórmulas en Excel (celdas que empiezan con = + - @)
        $csvSafe = function ($v) {
            $v = (string)$v;
            return ($v !== '' && strpos('=+-@', $v[0]) !== false && !is_numeric($v)) ? "'" . $v : $v;
        };
        foreach ($rows as $r) {
            fputcsv($fp, array_map($csvSafe, array(
                $r['id'], $r['fecha_cbte'], ArcaService::nombreComprobante((int)$r['tipo_cbte']),
                ArcaService::numeroCompleto($r), $r['cae'], $r['cae_vto'], $r['receptor_doc_nro'],
                $r['receptor_nombre'], $r['categoria_nombre'], $r['imp_neto'], $r['imp_exento'],
                $r['imp_iva'], $r['imp_total'], $r['estado'], $r['anulado'], $r['ambiente'], $r['emisor_nombre'],
            )), ';');
        }
        fclose($fp);
        exit;
    }

    public function config()
    {
        $ambiente = ConfigService::get('ambiente', 'homologacion');
        $emisores = ConfigService::getAllEmisores();
        $selectedEmisorId = isset($_GET['emisor_id']) ? (int)$_GET['emisor_id'] : null;

        if ($selectedEmisorId === 0) {
            $emisor = null;
        } elseif ($selectedEmisorId !== null && $selectedEmisorId > 0) {
            $emisor = ConfigService::getEmisorById($selectedEmisorId);
        } else {
            $emisor = ConfigService::getDefaultEmisor($ambiente);
            if (!$emisor && !empty($emisores)) {
                $emisor = $emisores[0];
            }
        }

        $puntosVenta = $emisor ? ConfigService::getPuntosVenta((int)$emisor['id'], false) : array();
        $certificado = $emisor ? ConfigService::getCertificado((int)$emisor['id'], $ambiente) : null;
        $alicuotas = ConfigService::getParametrosByTipo('alicuota_iva');
        if (empty($alicuotas)) {
            $alicuotas = array(
                array('codigo' => '3', 'descripcion' => '0% - Exento (Salud Humana)'),
                array('codigo' => '4', 'descripcion' => '10.5% - Alícuota Reducida'),
                array('codigo' => '5', 'descripcion' => '21% - Alícuota General'),
            );
        }

        View::render('arca/config', array(
            'title'       => 'Configuración ARCA',
            'config'      => ConfigService::getAllForUI(),
            'ambiente'    => $ambiente,
            'emisor'      => $emisor,
            'emisores'    => $emisores,
            'puntosVenta' => $puntosVenta,
            'certificado' => $certificado,
            'categorias'  => ConfigService::getCategoriasEstudio(false),
            'alicuotas'   => $alicuotas,
        ));
    }

    public function saveConfig()
    {
        $uid = Auth::id();
        $keys = array(
            'ambiente', 'servicio_activo', 'concepto_default', 'descripcion_item_default', 'moneda_default',
            'vencimiento_pago_dias', 'medio_pago_default', 'umbral_consumidor_final', 'alicuota_iva_default',
            'canal_envio_default', 'email_smtp_host', 'email_smtp_port', 'email_smtp_secure', 'email_smtp_user',
            'email_remitente', 'email_remitente_nombre', 'email_asunto_tpl', 'email_cuerpo_tpl',
            'wa_plantilla_comprobante', 'wa_plantilla_idioma', 'pdf_leyenda_pie', 'pdf_nombre_formato',
            'alerta_vencimiento_dias', 'alertas_email', 'filtro_solo_particular',
        );
        if (isset($_POST['ambiente']) && !in_array($_POST['ambiente'], array('homologacion', 'produccion'), true)) {
            View::json(array('ok' => false, 'error' => 'Ambiente inválido.'));
        }
        if (isset($_POST['pdf_nombre_formato'])) {
            $fmt = trim((string)$_POST['pdf_nombre_formato']);
            if ($fmt !== '' && !preg_match('/^[A-Za-z0-9_.{}\-]+\.pdf$/', $fmt)) {
                View::json(array('ok' => false, 'error' => 'Formato de nombre de PDF inválido: use letras, números, _ - . y {pv} {numero}, terminando en .pdf'));
            }
        }
        foreach ($keys as $k) {
            if (isset($_POST[$k])) {
                ConfigService::set($k, trim((string)$_POST[$k]), $uid);
            }
        }
        if (!empty($_POST['email_smtp_pass']) && strpos($_POST['email_smtp_pass'], '*') === false) {
            ConfigService::set('email_smtp_pass', trim((string)$_POST['email_smtp_pass']), $uid);
        }
        Audit::log('arca.config.save', 'arca_config', null, 'Configuración ARCA actualizada');
        View::json(array('ok' => true, 'message' => 'Configuración guardada correctamente.'));
    }

    public function saveEmisor()
    {
        $cuit = preg_replace('/[^0-9]/', '', isset($_POST['cuit']) ? (string)$_POST['cuit'] : '');
        if (!ConfigService::validarCuit($cuit)) {
            View::json(array('ok' => false, 'error' => 'CUIT inválido (verifique 11 dígitos y dígito verificador).'));
        }
        $razon = trim(isset($_POST['razon_social']) ? (string)$_POST['razon_social'] : '');
        if ($razon === '') {
            View::json(array('ok' => false, 'error' => 'La Razón Social es obligatoria.'));
        }
        try {
            $id = ConfigService::saveEmisor(array(
                'id'                 => !empty($_POST['emisor_id']) ? (int)$_POST['emisor_id'] : 0,
                'cuit'               => $cuit,
                'razon_social'       => $razon,
                'nombre_fantasia'    => isset($_POST['nombre_fantasia']) ? trim((string)$_POST['nombre_fantasia']) : '',
                'domicilio'          => isset($_POST['domicilio']) ? trim((string)$_POST['domicilio']) : '',
                'condicion_iva'      => isset($_POST['condicion_iva']) ? trim((string)$_POST['condicion_iva']) : 'responsable_inscripto',
                'ingresos_brutos'    => isset($_POST['ingresos_brutos']) ? trim((string)$_POST['ingresos_brutos']) : '',
                'inicio_actividades' => isset($_POST['inicio_actividades']) ? trim((string)$_POST['inicio_actividades']) : null,
                'ambiente'           => self::ambienteFromPost('homologacion'),
                'es_default'         => !empty($_POST['es_default']) ? 1 : 0,
                'activo'             => isset($_POST['activo']) ? (int)$_POST['activo'] : 1,
            ));
            Audit::log('arca.emisor.save', 'arca_emisores', $id, 'Emisor fiscal guardado: ' . $razon);
            View::json(array('ok' => true, 'message' => 'Emisor guardado correctamente.', 'emisor_id' => $id));
        } catch (\Throwable $e) {
            View::json(array('ok' => false, 'error' => 'No se pudo guardar el emisor: ' . $e->getMessage()));
        }
    }

    public function generateCsr()
    {
        $emisorId = !empty($_POST['emisor_id']) ? (int)$_POST['emisor_id'] : 0;
        $ambiente = self::ambienteFromPost();
        $emisor = ConfigService::getEmisorById($emisorId);
        if (!$emisor) {
            View::json(array('ok' => false, 'error' => 'Primero debe guardar los datos del emisor.'));
        }
        try {
            $cert = ConfigService::generateCsr($emisor, $ambiente);
            View::json(array('ok' => true, 'message' => 'CSR generado correctamente.', 'csr_pem' => $cert['csr_pem']));
        } catch (\Throwable $e) {
            View::json(array('ok' => false, 'error' => $e->getMessage()));
        }
    }

    public function uploadCert()
    {
        $emisorId = !empty($_POST['emisor_id']) ? (int)$_POST['emisor_id'] : 0;
        $ambiente = self::ambienteFromPost();
        $crtPem = '';
        if (!empty($_FILES['cert_file']['tmp_name'])) {
            $crtPem = (string)file_get_contents($_FILES['cert_file']['tmp_name']);
        } elseif (!empty($_POST['cert_pem'])) {
            $crtPem = (string)$_POST['cert_pem'];
        }
        if (trim($crtPem) === '') {
            View::json(array('ok' => false, 'error' => 'Debe adjuntar el archivo .crt o pegar su contenido PEM.'));
        }
        try {
            $cert = ConfigService::uploadCertificado($emisorId, $ambiente, $crtPem);
            // No devolver la fila completa: incluye la clave privada cifrada y el CSR
            View::json(array('ok' => true, 'message' => 'Certificado validado y guardado. Vence: ' . $cert['vence_el'],
                'cert' => array('vence_el' => $cert['vence_el'], 'titular' => isset($cert['titular']) ? $cert['titular'] : null)));
        } catch (\Throwable $e) {
            View::json(array('ok' => false, 'error' => $e->getMessage()));
        }
    }

    public function syncPuntosVenta()
    {
        $emisorId = !empty($_POST['emisor_id']) ? (int)$_POST['emisor_id'] : 0;
        $ambiente = self::ambienteFromPost();
        $emisor = $emisorId ? ConfigService::getEmisorById($emisorId) : ConfigService::getDefaultEmisor($ambiente);
        if (!$emisor) {
            View::json(array('ok' => false, 'error' => 'Emisor no encontrado.'));
        }
        try {
            $wsfe = new WsfeClient($emisor, $ambiente);
            $puntos = $wsfe->getPuntosVenta();
            ConfigService::syncPuntosVenta((int)$emisor['id'], $puntos);
            View::json(array('ok' => true, 'message' => 'Sincronizados ' . count($puntos) . ' puntos de venta.', 'puntos' => $puntos));
        } catch (\Throwable $e) {
            View::json(array('ok' => false, 'error' => $e->getMessage()));
        }
    }

    public function syncParams()
    {
        $ambiente = ConfigService::get('ambiente', 'homologacion');
        $emisor = ConfigService::getDefaultEmisor($ambiente);
        if (!$emisor) {
            View::json(array('ok' => false, 'error' => 'Debe configurar un emisor por defecto antes de sincronizar.'));
        }
        try {
            $wsfe = new WsfeClient($emisor, $ambiente);
            ConfigService::upsertParametros('cbte', $wsfe->getTiposCbte());
            ConfigService::upsertParametros('doc', $wsfe->getTiposDoc());
            ConfigService::upsertParametros('alicuota_iva', $wsfe->getTiposIva());
            ConfigService::upsertParametros('concepto', $wsfe->getTiposConcepto());
            ConfigService::upsertParametros('cond_iva_receptor', $wsfe->getCondicionIvaReceptor());
            ConfigService::set('ultima_sincronizacion', date('Y-m-d H:i:s'), Auth::id());
            View::json(array('ok' => true, 'message' => 'Parámetros de ARCA sincronizados correctamente.'));
        } catch (\Throwable $e) {
            View::json(array('ok' => false, 'error' => $e->getMessage()));
        }
    }

    public function saveCategoriasEstudio()
    {
        $cats = isset($_POST['cat']) && is_array($_POST['cat']) ? $_POST['cat'] : array();
        if (empty($cats)) {
            View::json(array('ok' => false, 'error' => 'No se enviaron categorías.'));
        }
        foreach ($cats as $catId => $d) {
            ConfigService::saveCategoriaEstudio(
                (int)$catId,
                !empty($d['facturable']),
                !empty($d['emisor_id']) ? (int)$d['emisor_id'] : null,
                isset($d['descripcion_item']) ? $d['descripcion_item'] : 'Servicio médico',
                isset($d['alicuota_iva_id']) ? (int)$d['alicuota_iva_id'] : 3
            );
        }
        Audit::log('arca.categorias.save', 'arca_categorias_estudio', null, 'Categorías facturables actualizadas');
        View::json(array('ok' => true, 'message' => 'Categorías de estudio actualizadas correctamente.'));
    }

    public function testConnection()
    {
        $ambiente = self::ambienteFromPost();
        $emisor = ConfigService::getDefaultEmisor($ambiente);
        if (!$emisor) {
            View::json(array('ok' => false, 'error' => 'No hay emisor configurado para ' . $ambiente));
        }
        try {
            $wsaa = new WsaaClient($emisor, $ambiente);
            $ta = $wsaa->getTicketAcceso();
            $wsfe = new WsfeClient($emisor, $ambiente);
            $dummy = $wsfe->dummy();
            View::json(array(
                'ok'          => $dummy['ok'],
                'ta_vence'    => $ta['vence_el'],
                'app_server'  => $dummy['app_server'],
                'db_server'   => $dummy['db_server'],
                'auth_server' => $dummy['auth_server'],
                'message'     => $dummy['ok'] ? 'Conexión exitosa con WSAA y WSFE.' : 'Servidores ARCA con degradación.',
            ));
        } catch (\Throwable $e) {
            View::json(array('ok' => false, 'error' => $e->getMessage()));
        }
    }

    public function testEmail()
    {
        $email = trim(isset($_POST['email']) ? (string)$_POST['email'] : '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            View::json(array('ok' => false, 'error' => 'Email inválido.'));
        }
        $fakeCbte = array(
            'id' => 0, 'tipo_cbte' => 6, 'punto_venta' => 1, 'numero' => 1, 'imp_total' => 0, 'receptor_nombre' => 'Prueba',
        );
        // Test simple de envío SMTP usando PHPMailer directamente
        require_once dirname(dirname(__DIR__)) . '/lib/PHPMailer/PHPMailerAutoload.php';
        $mail = new \PHPMailer();
        $mail->CharSet = 'UTF-8';
        $mail->IsSMTP();
        $mail->SMTPAuth = true;
        $mail->Host = ConfigService::get('email_smtp_host', 'smtp.gmail.com');
        $mail->Port = (int)ConfigService::get('email_smtp_port', 587);
        $mail->SMTPSecure = ConfigService::get('email_smtp_secure', 'tls');
        $mail->Username = ConfigService::get('email_smtp_user');
        $mail->Password = ConfigService::get('email_smtp_pass');
        $mail->SetFrom(ConfigService::get('email_remitente', $mail->Username), ConfigService::get('email_remitente_nombre', 'SIMA'));
        $mail->AddAddress($email);
        $mail->Subject = 'Prueba SMTP - SIMA ARCA';
        $mail->Body = 'Correo de prueba enviado desde SIMA Gestión.';
        if (!$mail->Send()) {
            View::json(array('ok' => false, 'error' => $mail->ErrorInfo));
        }
        View::json(array('ok' => true, 'message' => "Email de prueba enviado a $email."));
    }

    public function testWhatsapp()
    {
        $phone = trim(isset($_POST['telefono']) ? (string)$_POST['telefono'] : '');
        $norm = PhoneNormalizer::normalize($phone);
        if (!$norm['valido']) {
            View::json(array('ok' => false, 'error' => $norm['error']));
        }
        $client = new CloudApiClient();
        $res = $client->testConnection();
        if (!$res['ok']) {
            View::json(array('ok' => false, 'error' => $res['error']));
        }
        View::json(array('ok' => true, 'message' => 'API WhatsApp conectada (' . $res['display_phone_number'] . '). Teléfono destino normalizado: ' . $norm['legible']));
    }

    /**
     * Ambiente recibido por POST, restringido a valores válidos.
     */
    private static function ambienteFromPost($default = null)
    {
        $amb = isset($_POST['ambiente']) ? trim((string)$_POST['ambiente']) : '';
        if (in_array($amb, array('homologacion', 'produccion'), true)) {
            return $amb;
        }
        return $default !== null ? $default : ConfigService::get('ambiente', 'homologacion');
    }
}
