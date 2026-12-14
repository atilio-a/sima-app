<?php
use App\Core\Auth;
use App\Core\View;
use App\Services\Arca\ArcaService;

$canEmit = Auth::can('arca.emit');
$canSend = Auth::can('arca.send');
?>
<h2 class="page-title">
    <i class="fa fa-stethoscope text-primary"></i> Facturación de Atenciones (ARCA)
    <span class="label label-<?php echo $ambiente === 'produccion' ? 'success' : 'warning'; ?> pull-right" style="font-size:13px;">
        <?php echo $ambiente === 'produccion' ? 'PRODUCCIÓN' : 'HOMOLOGACIÓN (PRUEBAS)'; ?>
    </span>
</h2>

<div class="card-box" style="padding:14px;">
    <form method="get" action="<?php echo View::url('/arca/atenciones'); ?>" class="row">
        <div class="col-md-2">
            <label>Desde</label>
            <input type="date" name="desde" class="form-control input-sm" value="<?php echo View::e($desde); ?>">
        </div>
        <div class="col-md-2">
            <label>Hasta</label>
            <input type="date" name="hasta" class="form-control input-sm" value="<?php echo View::e($hasta); ?>">
        </div>
        <div class="col-md-2">
            <label>Obra Social</label>
            <select name="osocial_id" class="form-control input-sm">
                <option value="">-- Todas --</option>
                <?php foreach ($obras as $o): ?>
                    <option value="<?php echo (int)$o['id']; ?>" <?php echo ((int)$osocialId === (int)$o['id']) ? 'selected' : ''; ?>><?php echo View::e($o['nombre']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label>Categoría</label>
            <select name="category_id" class="form-control input-sm">
                <option value="">-- Todas --</option>
                <?php foreach ($categorias as $c): ?>
                    <option value="<?php echo (int)$c['id']; ?>" <?php echo ((int)$categoryId === (int)$c['id']) ? 'selected' : ''; ?>><?php echo View::e($c['name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label>Estado Factura</label>
            <select name="estado_factura" class="form-control input-sm">
                <option value="">-- Todos --</option>
                <option value="sin_facturar" <?php echo $estadoFactura === 'sin_facturar' ? 'selected' : ''; ?>>Sin facturar (Aplica)</option>
                <option value="facturada" <?php echo $estadoFactura === 'facturada' ? 'selected' : ''; ?>>Facturada</option>
                <option value="anulada" <?php echo $estadoFactura === 'anulada' ? 'selected' : ''; ?>>Anulada (NC)</option>
                <option value="error" <?php echo $estadoFactura === 'error' ? 'selected' : ''; ?>>Con error / rechazada</option>
                <option value="no_aplica" <?php echo $estadoFactura === 'no_aplica' ? 'selected' : ''; ?>>No aplica</option>
            </select>
        </div>
        <div class="col-md-2">
            <label>Paciente / DNI / Estudio</label>
            <div class="input-group input-group-sm">
                <input type="text" name="q" class="form-control" value="<?php echo View::e($q); ?>" placeholder="Buscar...">
                <span class="input-group-btn">
                    <button type="submit" class="btn btn-primary"><i class="fa fa-search"></i></button>
                </span>
            </div>
        </div>
    </form>
</div>

<div class="panel panel-default">
    <div class="table-responsive">
        <table class="table table-bordered table-hover table-striped" style="margin-bottom:0;font-size:13px;">
            <thead>
                <tr>
                    <th>Fecha / Hora</th>
                    <th>Paciente</th>
                    <th>DNI</th>
                    <th>Categoría / Estudio</th>
                    <th>Obra Social</th>
                    <th class="text-right">Importe</th>
                    <th>Estado ARCA</th>
                    <th class="text-center">Acciones</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($atenciones)): ?>
                <tr><td colspan="8" class="text-center text-muted" style="padding:25px;">No se encontraron atenciones para los filtros seleccionados.</td></tr>
            <?php else: ?>
                <?php foreach ($atenciones as $a):
                    $st = $a['_estado_factura'];
                    $cbte = $a['_comprobante'];
                    $imp = (float)$a['price'] > 0 ? (float)$a['price'] : (float)$a['precio_obra'];
                ?>
                <tr>
                    <td><b><?php echo date('d/m/Y', strtotime($a['date_at'])); ?></b> <?php echo View::e($a['time_at']); ?></td>
                    <td><?php echo View::e(trim($a['pacient_lastname'] . ' ' . $a['pacient_name'])); ?></td>
                    <td><?php echo View::e($a['pacient_dni']); ?></td>
                    <td>
                        <small class="text-muted"><?php echo View::e($a['categoria_nombre']); ?></small><br>
                        <?php echo View::e($a['estudio_descripcion']); ?>
                    </td>
                    <td><?php echo View::e($a['osocial_nombre'] ?: 'Particular'); ?></td>
                    <td class="text-right"><b>$ <?php echo number_format($imp, 2, ',', '.'); ?></b></td>
                    <td>
                        <?php if ($st === 'facturada' && $cbte): ?>
                            <span class="label label-success"><?php echo View::e(ArcaService::nombreComprobante((int)$cbte['tipo_cbte']) . ' ' . ArcaService::numeroCompleto($cbte)); ?></span><br>
                            <small class="text-muted">CAE: <?php echo View::e($cbte['cae']); ?></small>
                        <?php elseif ($st === 'anulada'): ?>
                            <span class="label label-default">Anulada</span>
                        <?php elseif ($st === 'error'): ?>
                            <span class="label label-danger">Error / Rechazada</span>
                        <?php elseif ($st === 'sin_facturar'): ?>
                            <span class="label label-warning">Sin facturar</span>
                        <?php else: ?>
                            <span class="text-muted">No aplica</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center">
                        <?php if (($st === 'sin_facturar' || $st === 'error') && $canEmit): ?>
                            <button type="button" class="btn btn-primary btn-xs btn-facturar" data-id="<?php echo (int)$a['id']; ?>">
                                <i class="fa fa-file-text-o"></i> Facturar
                            </button>
                        <?php elseif ($st === 'facturada' && $cbte && $canSend): ?>
                            <a href="<?php echo View::url('/arca/pdf?id=' . (int)$cbte['id']); ?>" target="_blank" class="btn btn-default btn-xs" title="Ver PDF">
                                <i class="fa fa-file-pdf-o text-danger"></i> PDF
                            </a>
                        <?php else: ?>
                            <span class="text-muted">-</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL FACTURAR -->
<div class="modal fade" id="modalFacturar" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="formFacturar">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <h4 class="modal-title"><i class="fa fa-file-text-o text-primary"></i> Emitir Factura Electrónica ARCA</h4>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="consulta_id" id="fac_consulta_id">
                    <div id="fac_alerta_dni" class="alert alert-warning" style="display:none;"></div>
                    <table class="table table-condensed table-bordered" style="font-size:13px;">
                        <tr><th width="35%">Paciente</th><td id="fac_paciente"></td></tr>
                        <tr><th>DNI</th><td id="fac_dni"></td></tr>
                        <tr><th>Categoría</th><td id="fac_categoria"></td></tr>
                        <tr><th>Emisor / Pto Vta</th><td id="fac_emisor"></td></tr>
                    </table>
                    <div class="row">
                        <div class="col-sm-6">
                            <div class="form-group">
                                <label>Importe Total ($) *</label>
                                <input type="number" step="0.01" min="0.01" name="importe_total" id="fac_importe" class="form-control" required>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="form-group">
                                <label>Medio de Pago</label>
                                <select name="medio_pago" class="form-control">
                                    <option value="EFECTIVO">Efectivo</option>
                                    <option value="TRANSFERENCIA">Transferencia</option>
                                    <option value="DEBITO">Tarjeta Débito</option>
                                    <option value="CREDITO">Tarjeta Crédito</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-sm-6">
                            <div class="form-group">
                                <label>Canal de envío al paciente</label>
                                <select name="canal_envio" class="form-control">
                                    <option value="ambos">Email y WhatsApp</option>
                                    <option value="email">Solo Email</option>
                                    <option value="whatsapp">Solo WhatsApp</option>
                                    <option value="ninguno">No enviar automáticamente</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="form-group">
                                <label>Email receptor</label>
                                <input type="email" name="receptor_email" id="fac_email" class="form-control">
                            </div>
                        </div>
                    </div>
                    <input type="hidden" name="punto_venta" id="fac_pv">
                    <input type="hidden" name="alicuota_iva_id" id="fac_iva">
                    <div id="fac_result" style="display:none;"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Cerrar</button>
                    <button type="submit" id="btnConfirmarFactura" class="btn btn-primary"><i class="fa fa-check"></i> Autorizar en ARCA</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
$(function(){
    $(document).on('click', '.btn-facturar', function(){
        var id = $(this).data('id');
        $('#fac_result').hide().empty();
        $('#btnConfirmarFactura').prop('disabled', false);
        $.get('<?php echo View::url('/arca/atenciones/datos'); ?>', {id: id}, function(r){
            if (!r.ok) return alert(r.error);
            $('#fac_consulta_id').val(r.consulta_id);
            $('#fac_paciente').text(r.paciente_nombre);
            $('#fac_dni').text(r.paciente_dni || 'Sin DNI');
            $('#fac_categoria').text(r.categoria_nombre + ' (' + r.descripcion_item + ')');
            $('#fac_emisor').text(r.emisor_nombre + ' - PV ' + r.punto_venta);
            $('#fac_importe').val(r.importe_sugerido);
            $('#fac_email').val(r.paciente_email);
            $('#fac_pv').val(r.punto_venta);
            $('#fac_iva').val(r.alicuota_iva_id);
            if (r.alerta_dni) { $('#fac_alerta_dni').text(r.alerta_dni).show(); } else { $('#fac_alerta_dni').hide(); }
            $('#modalFacturar').modal('show');
        }, 'json');
    });

    $('#formFacturar').on('submit', function(e){
        e.preventDefault();
        var $b = $('#btnConfirmarFactura').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Autorizando...');
        $.post('<?php echo View::url('/arca/emitir'); ?>', $(this).serialize(), function(r){
            $b.html('<i class="fa fa-check"></i> Autorizar en ARCA');
            if (r.ok) {
                var adv = '';
                $.each(r.advertencias || [], function(_, a){ adv += '<div class="alert alert-warning">' + escHtml(a) + '</div>'; });
                $('#fac_result').html('<div class="alert alert-success"><b>' + escHtml(r.tipo) + ' ' + escHtml(r.numero) + '</b><br>CAE: ' + escHtml(r.cae) + ' (Vto: ' + escHtml(r.cae_vto) + ')<br><a href="' + escHtml(r.pdf_url) + '" target="_blank" class="btn btn-xs btn-default" style="margin-top:6px;">Descargar PDF</a></div>' + adv).show();
                setTimeout(function(){ location.reload(); }, adv ? 6000 : 1800);
            } else {
                $b.prop('disabled', false);
                $('#fac_result').html('<div class="alert alert-danger">' + escHtml(r.error) + '</div>').show();
            }
        }, 'json').fail(function(){
            $b.prop('disabled', false).html('<i class="fa fa-check"></i> Autorizar en ARCA');
            alert('Error de comunicación al emitir comprobante.');
        });
    });
});
</script>
