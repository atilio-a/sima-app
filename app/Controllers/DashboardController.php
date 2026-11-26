<?php
namespace App\Controllers;

use App\Core\Database;
use App\Core\View;

class DashboardController
{
    public function index()
    {
        $stats = array(
            'usuarios_activos'  => 0,
            'roles_activos'     => 0,
            'wa_pendientes'     => 0,
            'wa_enviados_hoy'   => 0,
            'arca_emitidas_hoy' => 0,
            'arca_ambiente'     => 'homologacion',
        );

        try {
            $r = Database::fetchOne('SELECT COUNT(*) as c FROM user WHERE is_active = 1');
            $stats['usuarios_activos'] = $r ? (int)$r['c'] : 0;

            $r = Database::fetchOne('SELECT COUNT(*) as c FROM sys_roles WHERE activo = 1');
            $stats['roles_activos'] = $r ? (int)$r['c'] : 0;

            $r = Database::fetchOne("SELECT COUNT(*) as c FROM whatsapp_recordatorios WHERE estado IN ('pendiente','fallido')");
            $stats['wa_pendientes'] = $r ? (int)$r['c'] : 0;

            $r = Database::fetchOne("SELECT COUNT(*) as c FROM whatsapp_recordatorios WHERE estado IN ('enviado','entregado','leido') AND DATE(fecha_envio) = CURDATE()");
            $stats['wa_enviados_hoy'] = $r ? (int)$r['c'] : 0;

            $r = Database::fetchOne("SELECT COUNT(*) as c FROM arca_comprobantes WHERE estado = 'autorizada' AND fecha_cbte = CURDATE()");
            $stats['arca_emitidas_hoy'] = $r ? (int)$r['c'] : 0;

            $r = Database::fetchOne("SELECT valor FROM arca_config WHERE clave = 'ambiente' LIMIT 1");
            if ($r && !empty($r['valor'])) {
                $stats['arca_ambiente'] = $r['valor'];
            }
        } catch (\Throwable $e) {
            // Si alguna tabla aún no existe, el panel sigue cargando sin romperse
        }

        View::render('dashboard/index', array(
            'title' => 'Panel Principal',
            'stats' => $stats,
        ));
    }
}
