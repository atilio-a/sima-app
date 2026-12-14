<?php
use App\Core\Auth;
use App\Core\View;
use App\Services\WhatsApp\ErrorCatalog;
use App\Services\WhatsApp\PhoneNormalizer;

$prevDate = date('Y-m-d', strtotime("$fecha -1 day"));
$nextDate = date('Y-m-d', strtotime("$fecha +1 day"));
$todayDate = date('Y-m-d');
$canSend = Auth::can('whatsapp.send');

$buildUrl = function (array $overrides = array()) use ($fecha, $criterioFecha, $estado, $tipo, $q, $shortcut) {
    $params = array(
        'fecha'          => $fecha,
        'criterio_fecha' => $criterioFecha,
        'estado'         => $estado,
        'tipo'           => $tipo,
        'q'              => $q,
        'shortcut'       => $shortcut,
    );
    foreach ($overrides as $k => $v) {
        if ($v === null || $v === '') {
            unset($params[$k]);
        } else {
            $params[$k] = $v;
        }
    }
    return View::url('/whatsapp/recordatorios') . '?' . http_build_query($params);
};
?>
<style>
.status-pill { font-size: 11px; padding: 3px 8px; border-radius: 12px; display: inline-block; font-weight: bold; color: #fff; }
.pill-pendiente { background: #f0ad4e; }
.pill-en_proceso { background: #5bc0de; }
.pill-enviado { background: #337ab7; }
.pill-entregado { background: #5cb85c; }
.pill-leido { background: #2e6da4; }
.pill-fallido { background: #d9534f; }
.pill-cancelado { background: #777; }
.pill-omitido { background: #999; }
</style>

<h2 class="page-title"><i class="fa fa-whatsapp text-success"></i> Recordatorios de WhatsApp</h2>

<div class="btn-group btn-group-justified" style="margin-bottom:15px;">
    <a href="<?php echo $buildUrl(array('estado' => null, 'shortcut' => 'pendientes')); ?>" class="btn btn-warning <?php echo $shortcut === 'pendientes' ? 'active' : ''; ?>">
        Pendientes: <b><?php echo $shortcut === 'pendientes' ? $totalRecords : $summary['total_pendientes_historico']; ?></b>
    </a>
    <a href="<?php echo $buildUrl(array('estado' => 'enviado', 'shortcut' => null)); ?>" class="btn btn-primary <?php echo $estado === 'enviado' ? 'active' : ''; ?>">
        Enviados: <b><?php echo $summary['enviados']; ?></b>
    </a>
    <a href="<?php echo $buildUrl(array('estado' => 'entregado', 'shortcut' => null)); ?>" class="btn btn-success <?php echo $estado === 'entregado' ? 'active' : ''; ?>">
        Entregados: <b><?php echo $summary['entregados']; ?></b>
    </a>
    <a href="<?php echo $buildUrl(array('estado' => 'leido', 'shortcut' => null)); ?>" class="btn btn-info <?php echo $estado === 'leido' ? 'active' : ''; ?>">
        Leídos: <b><?php echo $summary['leidos']; ?></b>
    </a>
    <a href="<?php echo $buildUrl(array('estado' => null, 'shortcut' => 'errores')); ?>" class="btn btn-danger <?php echo $shortcut === 'errores' ? 'active' : ''; ?>">
        Fallidos: <b><?php echo $shortcut === 'errores' ? $totalRecords : $summary['total_fallidos_historico']; ?></b>
    </a>
    <a href="<?php echo $buildUrl(array('estado' => 'omitido', 'shortcut' => null)); ?>" class="btn btn-default <?php echo ($estado === 'omitido' || $estado === 'cancelado') ? 'active' : ''; ?>">
        Cancelados/Omitidos: <b><?php echo $summary['cancelados_omitidos']; ?></b>
    </a>
</div>

<div class="card-box" style="padding:12px;">
    <form method="get" action="<?php echo View::url('/whatsapp/recordatorios'); ?>" class="form-inline" id="filterForm">
        <?php if ($shortcut): ?><input type="hidden" name="shortcut" value="<?php echo View::e($shortcut); ?>"><?php endif; ?>
        <div class="btn-group">
            <a href="<?php echo $buildUrl(array('fecha' => $prevDate, 'shortcut' => null)); ?>" class="btn btn-default btn-sm"><i class="fa fa-chevron-left"></i></a>
            <input type="date" name="fecha" class="form-control input-sm" value="<?php echo View::e($fecha); ?>" onchange="$('#filterForm').submit();">
            <a href="<?php echo $buildUrl(array('fecha' => $nextDate, 'shortcut' => null)); ?>" class="btn btn-default btn-sm"><i class="fa fa-chevron-right"></i></a>
            <a href="<?php echo $buildUrl(array('fecha' => $todayDate, 'shortcut' => null)); ?>" class="btn btn-info btn-sm">Hoy</a>
        </div>
        <select name="criterio_fecha" class="form-control input-sm" onchange="$('#filterForm').submit();">
            <option value="programada" <?php echo $criterioFecha === 'programada' ? 'selected' : ''; ?>>Fecha Programada</option>
            <option value="turno" <?php echo $criterioFecha === 'turno' ? 'selected' : ''; ?>>Fecha del Turno</option>
        </select>
        <select name="estado" class="form-control input-sm" onchange="$('#filterForm').submit();">
            <option value="">-- Estado --</option>
            <?php foreach (array('pendiente','en_proceso','enviado','entregado','leido','fallido','cancelado','omitido') as $st): ?>
                <option value="<?php echo $st; ?>" <?php echo $estado === $st ? 'selected' : ''; ?>><?php echo ucfirst($st); ?></option>
            <?php endforeach; ?>
        </select>
        <select name="tipo" class="form-control input-sm" onchange="$('#filterForm').submit();">
            <option value="">-- Tipo --</option>
            <option value="24h" <?php echo $tipo === '24h' ? 'selected' : ''; ?>>24 hs antes</option>
            <option value="manana" <?php echo $tipo === 'manana' ? 'selected' : ''; ?>>Mañana</option>
        </select>
        <input type="text" name="q" class="form-control input-sm" placeholder="Paciente, DNI o tel" value="<?php echo View::e($q); ?>">
        <button type="submit" class="btn btn-primary btn-sm"><i class="fa fa-search"></i></button>
        <a href="<?php echo View::url('/whatsapp/recordatorios'); ?>" class="btn btn-default btn-sm">Limpiar</a>

        <?php if ($canSend): ?>
            <button type="button" class="btn btn-default btn-sm pull-right" id="btnSyncReminders"><i class="fa fa-refresh"></i> Sincronizar Turnos</button>
        <?php endif; ?>
    </form>
</div>

<?php if ($canSend): ?>
<div style="margin-bottom:10px;">
    <button type="button" class="btn btn-success btn-sm" id="btnSendSelected" disabled><i class="fa fa-paper-plane"></i> Enviar seleccionados (<span id="selectedCount">0</span>)</button>
    <span class="pull-right text-muted">Total: <b><?php echo (int)$totalRecords; ?></b></span>
</div>
<?php endif; ?>

<div class="panel panel-default">
    <div class="table-responsive">
        <table class="table table-bordered table-hover table-striped" style="margin-bottom:0;font-size:13px;">
            <thead>
                <tr>
                    <th width="30" class="text-center"><input type="checkbox" id="checkAll"></th>
                    <th>Programado</th>
                    <th>Turno</th>
                    <th>Paciente</th>
                    <th>Teléfono</th>
                    <th>Tipo</th>
                    <th>Estado</th>
                    <th>Enviado</th>
                    <th>Motivo / Error</th>
                    <th class="text-center">Int.</th>
                    <th class="text-center">Acciones</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($reminders)): ?>
                <tr><td colspan="11" class="text-center text-muted" style="padding:25px;">No se encontraron recordatorios.</td></tr>
            <?php else: ?>
                <?php foreach ($reminders as $r):
                    $enviable = !in_array($r['estado'], array('enviado','entregado','leido','cancelado','omitido'), true)
                        && !($r['estado'] === 'fallido' && !ErrorCatalog::isTransient($r['error_codigo']));
                ?>
                <tr>
                    <td class="text-center">
                        <?php if ($canSend && $enviable): ?>
                            <input type="checkbox" class="rem-checkbox" value="<?php echo (int)$r['id']; ?>">
                        <?php else: ?>
                            <input type="checkbox" disabled>
                        <?php endif; ?>
                    </td>
                    <td><b><?php echo date('d/m/Y H:i', strtotime($r['fecha_programada'])); ?></b></td>
                    <td>
                        <b><?php echo $r['turno_fecha'] ? date('d/m/Y', strtotime($r['turno_fecha'])) . ' ' . View::e($r['turno_hora']) : '-'; ?></b><br>
                        <small class="text-muted"><?php echo View::e($r['estudio_nombre'] ?: ($r['medic_lastname'] . ' ' . $r['medic_name'])); ?></small>
                    </td>
                    <td><b><?php echo View::e($r['pacient_lastname'] . ', ' . $r['pacient_name']); ?></b><br><small class="text-muted">DNI: <?php echo View::e($r['pacient_dni']); ?></small></td>
                    <td><?php echo $r['telefono_destino'] ? View::e(PhoneNormalizer::formatE164($r['telefono_destino'])) : '<span class="text-danger">Sin celular</span>'; ?></td>
                    <td><?php echo $r['tipo'] === '24h' ? '<span class="label label-default">24 hs</span>' : '<span class="label label-info">Mañana</span>'; ?></td>
                    <td><span class="status-pill pill-<?php echo View::e($r['estado']); ?>"><?php echo View::e($r['estado']); ?></span></td>
                    <td><?php echo !empty($r['fecha_envio']) ? date('d/m/Y H:i', strtotime($r['fecha_envio'])) : '-'; ?></td>
                    <td><?php echo !empty($r['error_motivo']) ? '<span class="text-danger">' . View::e($r['error_motivo']) . '</span>' : '-'; ?></td>
                    <td class="text-center"><span class="badge"><?php echo (int)$r['intentos']; ?></span></td>
                    <td class="text-center">
                        <?php if ($canSend && $enviable): ?>
                            <button type="button" class="btn btn-primary btn-xs btn-send-single" data-id="<?php echo (int)$r['id']; ?>"><i class="fa fa-paper-plane"></i></button>
                        <?php endif; ?>
                        <button type="button" class="btn btn-info btn-xs btn-detail" data-id="<?php echo (int)$r['id']; ?>"><i class="fa fa-eye"></i></button>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totalPages > 1): ?>
    <div class="panel-footer text-center">
        <ul class="pagination pagination-sm" style="margin:0;">
            <?php for ($i = max(1, $page - 3); $i <= min($totalPages, $page + 3); $i++): ?>
                <li class="<?php echo $i === $page ? 'active' : ''; ?>"><a href="<?php echo $buildUrl(array('p' => $i)); ?>"><?php echo $i; ?></a></li>
            <?php endfor; ?>
        </ul>
    </div>
    <?php endif; ?>
</div>

<div class="modal fade" id="modalDetail" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title">Detalle Recordatorio #<span id="dtl_id"></span></h4></div>
            <div class="modal-body">
                <p><b>Paciente:</b> <span id="dtl_paciente"></span> | <b>Tel:</b> <span id="dtl_telefono"></span> | <b>Turno:</b> <span id="dtl_turno"></span></p>
                <p><b>Plantilla:</b> <code id="dtl_plantilla"></code> | <b>WA ID:</b> <code id="dtl_wa_id"></code></p>
                <div id="dtl_error_panel" class="alert alert-danger" style="display:none;"><span id="dtl_error_motivo"></span></div>
                <table class="table table-condensed table-bordered">
                    <thead><tr><th>Fecha</th><th>Evento</th><th>Detalle</th><th>Usuario</th></tr></thead>
                    <tbody id="dtl_events"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
$(function(){
    $('#checkAll').change(function(){ $('.rem-checkbox').prop('checked', $(this).is(':checked')); updCount(); });
    $(document).on('change', '.rem-checkbox', updCount);
    function updCount(){
        var c = $('.rem-checkbox:checked').length;
        $('#selectedCount').text(c);
        $('#btnSendSelected').prop('disabled', c === 0);
    }
    $('#btnSyncReminders').on('click', function(){
        var $b = $(this).prop('disabled', true);
        $.post('<?php echo View::url('/whatsapp/generar'); ?>', {days: 5}, function(r){ alert(r.mensaje); location.reload(); }, 'json');
    });
    $(document).on('click', '.btn-send-single', function(){
        if (!confirm('¿Enviar este recordatorio ahora?')) return;
        var $b = $(this).prop('disabled', true);
        $.post('<?php echo View::url('/whatsapp/enviar'); ?>', {id: $b.data('id')}, function(r){
            alert(r.ok ? r.mensaje : r.error);
            location.reload();
        }, 'json');
    });
    $('#btnSendSelected').on('click', function(){
        var ids = $('.rem-checkbox:checked').map(function(){ return $(this).val(); }).get();
        if (!ids.length || !confirm('¿Enviar ' + ids.length + ' recordatorios?')) return;
        $(this).prop('disabled', true);
        $.post('<?php echo View::url('/whatsapp/enviar-lote'); ?>', {ids: ids}, function(r){
            alert('Procesados: ' + r.procesados + ', Enviados: ' + r.enviados + ', Fallidos: ' + r.fallidos);
            location.reload();
        }, 'json');
    });
    $(document).on('click', '.btn-detail', function(){
        $.get('<?php echo View::url('/whatsapp/detalle'); ?>', {id: $(this).data('id')}, function(r){
            if (!r.ok) return alert(r.error);
            var d = r.reminder;
            $('#dtl_id').text(d.id); $('#dtl_paciente').text(d.paciente_nombre); $('#dtl_telefono').text(d.telefono || '-');
            $('#dtl_turno').text(d.turno_fecha + ' ' + d.turno_hora); $('#dtl_plantilla').text(d.plantilla); $('#dtl_wa_id').text(d.wa_message_id || '-');
            if (d.error_motivo) { $('#dtl_error_motivo').text(d.error_motivo); $('#dtl_error_panel').show(); } else { $('#dtl_error_panel').hide(); }
            var rows = '';
            $.each(r.events, function(_, e){ rows += '<tr><td>'+escHtml(e.fecha)+'</td><td>'+escHtml(e.evento)+'</td><td>'+escHtml(e.detalle)+'</td><td>'+escHtml(e.usuario)+'</td></tr>'; });
            $('#dtl_events').html(rows || '<tr><td colspan="4">Sin eventos</td></tr>');
            $('#modalDetail').modal('show');
        }, 'json');
    });
});
</script>
