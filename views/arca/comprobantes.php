<?php
use App\Core\Auth;
use App\Core\View;
use App\Services\Arca\ArcaService;

$canVoid = Auth::can('arca.void');
$canSend = Auth::can('arca.send');
$exportParams = http_build_query(array(
    'desde'        => $filters['desde'],
    'hasta'        => $filters['hasta'],
    'emisor_id'    => $filters['emisorId'],
    'categoria_id' => $filters['categoriaId'],
    'tipo_cbte'    => $filters['tipoCbte'],
    'estado'       => $filters['estado'],
));
?>
<h2 class="page-title">
    <i class="fa fa-list-alt text-primary"></i> Comprobantes Electrónicos ARCA
    <?php if ($canSend): ?>
        <a href="<?php echo View::url('/arca/exportar-csv?' . $exportParams); ?>" class="btn btn-success btn-sm pull-right"><i class="fa fa-file-excel-o"></i> Exportar CSV</a>
    <?php endif; ?>
</h2>

<div class="card-box" style="padding:14px;">
    <form method="get" action="<?php echo View::url('/arca/comprobantes'); ?>" class="row">
        <div class="col-md-2"><label>Desde</label><input type="date" name="desde" class="form-control input-sm" value="<?php echo View::e($filters['desde']); ?>"></div>
        <div class="col-md-2"><label>Hasta</label><input type="date" name="hasta" class="form-control input-sm" value="<?php echo View::e($filters['hasta']); ?>"></div>
        <div class="col-md-2">
            <label>Emisor</label>
            <select name="emisor_id" class="form-control input-sm">
                <option value="">-- Todos --</option>
                <?php foreach ($emisores as $e): ?>
                    <option value="<?php echo (int)$e['id']; ?>" <?php echo ($filters['emisorId'] === (int)$e['id']) ? 'selected' : ''; ?>><?php echo View::e($e['razon_social']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label>Estado</label>
            <select name="estado" class="form-control input-sm">
                <option value="">-- Todos --</option>
                <option value="autorizada" <?php echo $filters['estado'] === 'autorizada' ? 'selected' : ''; ?>>Autorizada</option>
                <option value="anulada" <?php echo $filters['estado'] === 'anulada' ? 'selected' : ''; ?>>Anulada</option>
                <option value="rechazada" <?php echo $filters['estado'] === 'rechazada' ? 'selected' : ''; ?>>Rechazada</option>
                <option value="error" <?php echo $filters['estado'] === 'error' ? 'selected' : ''; ?>>Error</option>
            </select>
        </div>
        <div class="col-md-4">
            <label>Buscar (Receptor, DNI, CAE o Número)</label>
            <div class="input-group input-group-sm">
                <input type="text" name="q" class="form-control" value="<?php echo View::e($filters['q']); ?>">
                <span class="input-group-btn"><button type="submit" class="btn btn-primary"><i class="fa fa-search"></i> Filtrar</button></span>
            </div>
        </div>
    </form>
</div>

<ul class="nav nav-tabs" style="margin-bottom:15px;">
    <li class="<?php echo $tab === 'listado' ? 'active' : ''; ?>"><a href="#tabListado" data-toggle="tab">Listado (<?php echo count($comprobantes); ?>)</a></li>
    <li class="<?php echo $tab === 'resumen' ? 'active' : ''; ?>"><a href="#tabResumen" data-toggle="tab">Resumen Fiscal</a></li>
</ul>

<div class="tab-content">
    <div class="tab-pane <?php echo $tab === 'listado' ? 'active' : ''; ?>" id="tabListado">
        <div class="panel panel-default">
            <div class="table-responsive">
                <table class="table table-bordered table-hover table-striped" style="margin-bottom:0;font-size:13px;">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Comprobante</th>
                            <th>Receptor</th>
                            <th>Categoría</th>
                            <th class="text-right">Total</th>
                            <th>CAE</th>
                            <th>Envíos</th>
                            <th>Estado</th>
                            <th class="text-center">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($comprobantes)): ?>
                        <tr><td colspan="9" class="text-center text-muted" style="padding:25px;">No hay comprobantes para mostrar.</td></tr>
                    <?php else: ?>
                        <?php foreach ($comprobantes as $c):
                            $cid = (int)$c['id'];
                            $envs = isset($enviosMap[$cid]) ? $enviosMap[$cid] : array();
                            $isNc = in_array((int)$c['tipo_cbte'], array(3, 8, 13), true);
                        ?>
                        <tr>
                            <td><?php echo date('d/m/Y', strtotime($c['fecha_cbte'])); ?></td>
                            <td>
                                <b><?php echo View::e(ArcaService::nombreComprobante((int)$c['tipo_cbte'])); ?></b><br>
                                <code><?php echo View::e(ArcaService::numeroCompleto($c)); ?></code>
                            </td>
                            <td><?php echo View::e($c['receptor_nombre']); ?><br><small class="text-muted"><?php echo View::e($c['receptor_doc_nro']); ?></small></td>
                            <td><?php echo View::e($c['categoria_nombre'] ?: '-'); ?></td>
                            <td class="text-right"><b>$ <?php echo number_format((float)$c['imp_total'], 2, ',', '.'); ?></b></td>
                            <td><code><?php echo View::e($c['cae'] ?: '-'); ?></code></td>
                            <td>
                                <?php if (isset($envs['email'])): ?><span class="label label-<?php echo $envs['email']['estado'] === 'enviado' ? 'success' : 'danger'; ?>">Email: <?php echo View::e($envs['email']['estado']); ?></span><br><?php endif; ?>
                                <?php if (isset($envs['whatsapp'])): ?><span class="label label-<?php echo in_array($envs['whatsapp']['estado'], array('enviado','entregado','leido'), true) ? 'success' : 'danger'; ?>">WA: <?php echo View::e($envs['whatsapp']['estado']); ?></span><?php endif; ?>
                            </td>
                            <td>
                                <?php if ((int)$c['anulado'] === 1): ?>
                                    <span class="label label-default">Anulada</span>
                                <?php elseif ($c['estado'] === 'autorizada'): ?>
                                    <span class="label label-success">Autorizada</span>
                                <?php else: ?>
                                    <span class="label label-danger"><?php echo View::e($c['estado']); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <button type="button" class="btn btn-info btn-xs btn-cbte-det" data-id="<?php echo $cid; ?>" title="Detalle"><i class="fa fa-eye"></i></button>
                                <?php if ($c['estado'] === 'autorizada' && $canSend): ?>
                                    <a href="<?php echo View::url('/arca/pdf?id=' . $cid); ?>" target="_blank" class="btn btn-default btn-xs" title="PDF"><i class="fa fa-file-pdf-o text-danger"></i></a>
                                    <button type="button" class="btn btn-success btn-xs btn-cbte-send" data-id="<?php echo $cid; ?>" data-email="<?php echo View::e($c['receptor_email']); ?>" title="Reenviar"><i class="fa fa-paper-plane"></i></button>
                                <?php endif; ?>
                                <?php if ($c['estado'] === 'autorizada' && (int)$c['anulado'] === 0 && !$isNc && $canVoid): ?>
                                    <button type="button" class="btn btn-danger btn-xs btn-cbte-void" data-id="<?php echo $cid; ?>" data-num="<?php echo View::e(ArcaService::numeroCompleto($c)); ?>" title="Anular (NC)"><i class="fa fa-ban"></i></button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="tab-pane <?php echo $tab === 'resumen' ? 'active' : ''; ?>" id="tabResumen">
        <div class="row">
            <div class="col-md-4"><div class="card-box"><h4>Facturas Emitidas: <?php echo (int)$totales['facturas']; ?></h4><h3>$ <?php echo number_format($totales['bruto'], 2, ',', '.'); ?></h3></div></div>
            <div class="col-md-4"><div class="card-box"><h4>Notas de Crédito: <?php echo (int)$totales['nc']; ?></h4><h3 class="text-danger">- $ <?php echo number_format($totales['nc_monto'], 2, ',', '.'); ?></h3></div></div>
            <div class="col-md-4"><div class="card-box"><h4>Neto Facturado</h4><h3 class="text-success">$ <?php echo number_format($totales['bruto'] - $totales['nc_monto'], 2, ',', '.'); ?></h3></div></div>
        </div>
        <div class="card-box">
            <h4>Desglose por Categoría</h4>
            <table class="table table-bordered table-condensed">
                <thead><tr><th>Categoría</th><th class="text-center">Comprobantes</th><th class="text-right">Total Neto</th></tr></thead>
                <tbody>
                <?php foreach ($porCategoria as $nom => $d): ?>
                    <tr><td><?php echo View::e($nom); ?></td><td class="text-center"><?php echo (int)$d['cant']; ?></td><td class="text-right"><b>$ <?php echo number_format($d['total'], 2, ',', '.'); ?></b></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- MODAL DETALLE -->
<div class="modal fade" id="modalCbteDet" tabindex="-1"><div class="modal-dialog modal-lg"><div class="modal-content">
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title" id="det_titulo"></h4></div>
    <div class="modal-body" id="det_body"></div>
</div></div></div>

<!-- MODAL REENVIO -->
<div class="modal fade" id="modalReenvio" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
    <form id="formReenvio">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title">Reenviar Comprobante</h4></div>
        <div class="modal-body">
            <input type="hidden" name="comprobante_id" id="reenv_id">
            <div class="form-group"><label>Canal</label><select name="canal" class="form-control"><option value="ambos">Email y WhatsApp</option><option value="email">Solo Email</option><option value="whatsapp">Solo WhatsApp</option></select></div>
            <div class="form-group"><label>Email</label><input type="email" name="email" id="reenv_email" class="form-control"></div>
            <div class="form-group"><label>WhatsApp (opcional)</label><input type="text" name="whatsapp" class="form-control" placeholder="Dejar vacío para usar el de la ficha"></div>
        </div>
        <div class="modal-footer"><button type="submit" class="btn btn-success">Enviar</button></div>
    </form>
</div></div></div>

<!-- MODAL ANULAR -->
<div class="modal fade" id="modalAnular" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
    <form id="formAnular">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title text-danger">Anular Comprobante con Nota de Crédito</h4></div>
        <div class="modal-body">
            <input type="hidden" name="comprobante_id" id="anul_id">
            <p>Comprobante: <strong id="anul_num"></strong></p>
            <div class="form-group"><label>Motivo de anulación (mín. 10 caracteres) *</label><textarea name="motivo" class="form-control" minlength="10" required></textarea></div>
            <div class="checkbox"><label><input type="checkbox" name="notificar_paciente" value="1" checked> Notificar al paciente por email</label></div>
        </div>
        <div class="modal-footer"><button type="submit" class="btn btn-danger">Emitir Nota de Crédito</button></div>
    </form>
</div></div></div>

<script>
$(function(){
    $(document).on('click', '.btn-cbte-det', function(){
        $.get('<?php echo View::url('/arca/comprobantes/detalle'); ?>', {id: $(this).data('id')}, function(r){
            if (!r.ok) return alert(r.error);
            $('#det_titulo').text(r.tipo_nombre + ' ' + r.numero_completo);
            var h = '<p><b>Receptor:</b> '+escHtml(r.receptor_nombre)+' ('+escHtml(r.receptor_doc)+') | <b>CAE:</b> '+escHtml(r.cae)+' | <b>Total:</b> $ '+escHtml(r.imp_total)+'</p>';
            h += '<p><b>Observaciones:</b> '+escHtml(r.observaciones)+' | <b>Error:</b> '+escHtml(r.error_motivo)+'</p>';
            h += '<h5>Eventos</h5><table class="table table-condensed table-bordered"><tr><th>Fecha</th><th>Evento</th><th>Detalle</th><th>Usuario</th></tr>';
            $.each(r.eventos, function(_, e){ h += '<tr><td>'+escHtml(e.created_at)+'</td><td>'+escHtml(e.evento)+'</td><td>'+escHtml(e.detalle)+'</td><td>'+escHtml(e.usuario)+'</td></tr>'; });
            h += '</table>';
            $('#det_body').html(h);
            $('#modalCbteDet').modal('show');
        }, 'json');
    });
    $(document).on('click', '.btn-cbte-send', function(){
        $('#reenv_id').val($(this).data('id')); $('#reenv_email').val($(this).data('email')); $('#modalReenvio').modal('show');
    });
    $('#formReenvio').on('submit', function(e){
        e.preventDefault();
        $.post('<?php echo View::url('/arca/reenviar'); ?>', $(this).serialize(), function(r){ alert(r.ok ? r.message : r.error); location.reload(); }, 'json');
    });
    $(document).on('click', '.btn-cbte-void', function(){
        $('#anul_id').val($(this).data('id')); $('#anul_num').text($(this).data('num')); $('#modalAnular').modal('show');
    });
    $('#formAnular').on('submit', function(e){
        e.preventDefault();
        if (!confirm('¿Confirmar emisión de Nota de Crédito ante ARCA? Esta acción no es reversible.')) return;
        $.post('<?php echo View::url('/arca/anular'); ?>', $(this).serialize(), function(r){ alert(r.ok ? r.message : r.error); location.reload(); }, 'json');
    });
});
</script>
