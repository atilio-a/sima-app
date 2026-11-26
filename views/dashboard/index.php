<?php
use App\Core\Auth;
use App\Core\View;
?>
<h2 class="page-title"><i class="fa fa-dashboard"></i> Panel Principal</h2>

<div class="row">
    <div class="col-md-3 col-sm-6">
        <div class="card-box stat-card success">
            <div class="stat-label">WhatsApp Enviados Hoy</div>
            <div class="stat-value"><?php echo (int)$stats['wa_enviados_hoy']; ?></div>
            <small class="text-muted">Pendientes/reintento: <?php echo (int)$stats['wa_pendientes']; ?></small>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="card-box stat-card info">
            <div class="stat-label">Facturas ARCA Hoy</div>
            <div class="stat-value"><?php echo (int)$stats['arca_emitidas_hoy']; ?></div>
            <small class="text-muted">Ambiente: <strong><?php echo View::e(strtoupper($stats['arca_ambiente'])); ?></strong></small>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="card-box stat-card">
            <div class="stat-label">Usuarios Activos</div>
            <div class="stat-value"><?php echo (int)$stats['usuarios_activos']; ?></div>
            <small class="text-muted">Base compartida SIMA</small>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="card-box stat-card warning">
            <div class="stat-label">Roles Configurados</div>
            <div class="stat-value"><?php echo (int)$stats['roles_activos']; ?></div>
            <small class="text-muted">Control RBAC activo</small>
        </div>
    </div>
</div>

<div class="row">
    <?php if (Auth::can('arca.view') || Auth::can('arca.config')): ?>
    <div class="col-md-6">
        <div class="card-box">
            <h4><i class="fa fa-file-text-o text-primary"></i> Facturación Electrónica ARCA</h4>
            <p class="text-muted">Facturación de atenciones particulares, consulta de comprobantes, descarga de PDFs, Notas de Crédito y configuración fiscal.</p>
            <?php if (Auth::can('arca.view')): ?>
                <a href="<?php echo View::url('/arca/atenciones'); ?>" class="btn btn-primary btn-sm"><i class="fa fa-stethoscope"></i> Facturar Atenciones</a>
                <a href="<?php echo View::url('/arca/comprobantes'); ?>" class="btn btn-default btn-sm"><i class="fa fa-list-alt"></i> Comprobantes</a>
            <?php endif; ?>
            <?php if (Auth::can('arca.config')): ?>
                <a href="<?php echo View::url('/arca/config'); ?>" class="btn btn-warning btn-sm"><i class="fa fa-cogs"></i> Configuración</a>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if (Auth::can('whatsapp.view') || Auth::can('whatsapp.config')): ?>
    <div class="col-md-6">
        <div class="card-box">
            <h4><i class="fa fa-whatsapp text-success"></i> Mensajería WhatsApp Cloud API</h4>
            <p class="text-muted">Configuración de credenciales Meta, seguimiento de cola de recordatorios 24h / mañana y envíos manuales o por lote.</p>
            <?php if (Auth::can('whatsapp.view')): ?>
                <a href="<?php echo View::url('/whatsapp/recordatorios'); ?>" class="btn btn-success btn-sm"><i class="fa fa-bell-o"></i> Recordatorios</a>
            <?php endif; ?>
            <?php if (Auth::can('whatsapp.config')): ?>
                <a href="<?php echo View::url('/whatsapp/config'); ?>" class="btn btn-default btn-sm"><i class="fa fa-cogs"></i> Configuración</a>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
