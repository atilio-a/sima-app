<?php
use App\Core\View;
?>
<h2 class="page-title"><i class="fa fa-cogs text-primary"></i> Configuración de Facturación Electrónica ARCA</h2>

<div class="alert alert-<?php echo $ambiente === 'produccion' ? 'success' : 'warning'; ?>">
    <strong>Ambiente activo: <?php echo strtoupper(View::e($ambiente)); ?></strong> —
    <?php echo $ambiente === 'produccion' ? 'Los comprobantes emitidos tienen validez fiscal legal.' : 'Modo pruebas sin validez fiscal.'; ?>
</div>

<div class="card-box">
    <ul class="nav nav-tabs">
        <li class="active"><a href="#tab-emisor" data-toggle="tab">Emisor y Certificado</a></li>
        <li><a href="#tab-ptos" data-toggle="tab">Puntos de Venta</a></li>
        <li><a href="#tab-cats" data-toggle="tab">Categorías Facturables</a></li>
        <li><a href="#tab-params" data-toggle="tab">Parámetros y SMTP</a></li>
        <li><a href="#tab-diag" data-toggle="tab">Diagnóstico</a></li>
    </ul>

    <div class="tab-content" style="padding-top:20px;">
        <!-- TAB EMISOR Y CERTIFICADO -->
        <div class="tab-pane active" id="tab-emisor">
            <div class="row">
                <div class="col-md-6">
                    <h4>Datos del Emisor Fiscal</h4>
                    <?php if (!empty($emisores)): ?>
                        <div class="form-group" style="margin-bottom:12px;">
                            <label class="control-label">Emisor guardado</label>
                            <select id="selectEmisorExistente" class="form-control input-sm">
                                <?php foreach ($emisores as $emItem): ?>
                                    <option value="<?php echo (int)$emItem['id']; ?>" <?php echo ($emisor && (int)$emisor['id'] === (int)$emItem['id']) ? 'selected' : ''; ?>>
                                        <?php echo View::e($emItem['razon_social'] . ' - CUIT ' . $emItem['cuit'] . ' (' . strtoupper($emItem['ambiente']) . ((int)$emItem['activo'] !== 1 ? ', inactivo' : '') . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                                <option value="0" <?php echo !$emisor ? 'selected' : ''; ?>>+ Cargar nuevo emisor</option>
                            </select>
                        </div>
                    <?php endif; ?>
                    <?php if ($emisor && $emisor['ambiente'] !== $ambiente): ?>
                        <div class="alert alert-info" style="padding:8px 12px;margin-bottom:12px;">
                            Este emisor figuraba en <b><?php echo strtoupper(View::e($emisor['ambiente'])); ?></b>. Podés editar sus datos y generar/cargar el certificado para <b><?php echo strtoupper(View::e($ambiente)); ?></b> normalmente.
                        </div>
                    <?php endif; ?>
                    <form id="formEmisor" class="form-horizontal">
                        <input type="hidden" name="emisor_id" id="emisor_id" value="<?php echo $emisor ? (int)$emisor['id'] : 0; ?>">
                        <div class="form-group">
                            <label class="col-sm-4 control-label">Ambiente</label>
                            <div class="col-sm-8">
                                <select name="ambiente" id="emisor_ambiente" class="form-control input-sm">
                                    <option value="homologacion" <?php echo $ambiente === 'homologacion' ? 'selected' : ''; ?>>Homologación</option>
                                    <option value="produccion" <?php echo $ambiente === 'produccion' ? 'selected' : ''; ?>>Producción</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-group"><label class="col-sm-4 control-label">CUIT *</label><div class="col-sm-8"><input type="text" name="cuit" maxlength="11" class="form-control input-sm" value="<?php echo $emisor ? View::e($emisor['cuit']) : ''; ?>" required></div></div>
                        <div class="form-group"><label class="col-sm-4 control-label">Razón Social *</label><div class="col-sm-8"><input type="text" name="razon_social" class="form-control input-sm" value="<?php echo $emisor ? View::e($emisor['razon_social']) : ''; ?>" required></div></div>
                        <div class="form-group"><label class="col-sm-4 control-label">Domicilio</label><div class="col-sm-8"><input type="text" name="domicilio" class="form-control input-sm" value="<?php echo $emisor ? View::e($emisor['domicilio']) : ''; ?>"></div></div>
                        <div class="form-group">
                            <label class="col-sm-4 control-label">Condición IVA</label>
                            <div class="col-sm-8">
                                <select name="condicion_iva" class="form-control input-sm">
                                    <option value="responsable_inscripto" <?php echo ($emisor && $emisor['condicion_iva'] === 'responsable_inscripto') ? 'selected' : ''; ?>>Responsable Inscripto</option>
                                    <option value="monotributo" <?php echo ($emisor && $emisor['condicion_iva'] === 'monotributo') ? 'selected' : ''; ?>>Monotributo</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-group"><label class="col-sm-4 control-label">IIBB / Inicio Act.</label>
                            <div class="col-sm-4"><input type="text" name="ingresos_brutos" class="form-control input-sm" value="<?php echo $emisor ? View::e($emisor['ingresos_brutos']) : ''; ?>"></div>
                            <div class="col-sm-4"><input type="date" name="inicio_actividades" class="form-control input-sm" value="<?php echo $emisor ? View::e($emisor['inicio_actividades']) : ''; ?>"></div>
                        </div>
                        <input type="hidden" name="es_default" value="1">
                        <input type="hidden" name="activo" value="1">
                        <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Guardar Emisor</button>
                    </form>
                </div>

                <div class="col-md-6">
                    <h4>Certificado Digital X.509 <small class="text-muted">(<?php echo View::e(ucfirst($ambiente)); ?>)</small></h4>
                    <?php if ($certificado && !empty($certificado['certificado_pem'])): ?>
                        <div class="alert alert-success">
                            <b>Certificado activo</b><br>
                            Titular: <?php echo View::e($certificado['titular']); ?><br>
                            Vence el: <b><?php echo View::e($certificado['vence_el']); ?></b>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-warning">Sin certificado cargado para este ambiente.</div>
                    <?php endif; ?>

                    <button type="button" id="btnGenCsr" class="btn btn-info btn-sm"><i class="fa fa-key"></i> 1. Generar CSR y Clave Privada</button>
                    <textarea id="csr_output" class="form-control input-sm" rows="4" style="margin-top:8px;" readonly placeholder="El CSR generado aparecerá aquí para subirlo al portal de ARCA..."><?php echo $certificado ? View::e($certificado['csr_pem']) : ''; ?></textarea>
                    <hr>
                    <form id="formUploadCert" enctype="multipart/form-data">
                        <input type="hidden" name="emisor_id" id="cert_emisor_id" value="<?php echo $emisor ? (int)$emisor['id'] : 0; ?>">
                        <input type="hidden" name="ambiente" id="cert_ambiente" value="<?php echo View::e($ambiente); ?>">
                        <div class="form-group"><label>2. Subir Certificado (.crt / PEM)</label><input type="file" name="cert_file" class="form-control input-sm"></div>
                        <button type="submit" class="btn btn-success btn-sm"><i class="fa fa-upload"></i> Validar y Guardar Certificado</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- TAB PUNTOS DE VENTA -->
        <div class="tab-pane" id="tab-ptos">
            <button type="button" id="btnSyncPv" class="btn btn-primary btn-sm" style="margin-bottom:12px;"><i class="fa fa-refresh"></i> Sincronizar Puntos de Venta desde ARCA</button>
            <table class="table table-bordered table-condensed">
                <thead><tr><th>Número</th><th>Descripción</th><th>Tipo Emisión</th><th>Estado</th></tr></thead>
                <tbody>
                <?php foreach ($puntosVenta as $pv): ?>
                    <tr>
                        <td><b><?php echo sprintf('%04d', (int)$pv['numero']); ?></b></td>
                        <td><?php echo View::e($pv['descripcion']); ?></td>
                        <td><?php echo View::e($pv['tipo_emision']); ?></td>
                        <td><?php echo (int)$pv['bloqueado'] === 1 ? '<span class="label label-danger">Bloqueado</span>' : '<span class="label label-success">Habilitado</span>'; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- TAB CATEGORÍAS FACTURABLES -->
        <div class="tab-pane" id="tab-cats">
            <form id="formCategorias">
                <table class="table table-bordered table-condensed">
                    <thead><tr><th>Facturable</th><th>Categoría</th><th>Emisor Asignado</th><th>Descripción genérica en factura</th><th>Alícuota IVA</th></tr></thead>
                    <tbody>
                    <?php foreach ($categorias as $c): $cid = (int)$c['categoria_estudio_id']; ?>
                        <tr>
                            <td class="text-center"><input type="checkbox" name="cat[<?php echo $cid; ?>][facturable]" value="1" <?php echo (int)$c['facturable'] === 1 ? 'checked' : ''; ?>></td>
                            <td><b><?php echo View::e($c['categoria_nombre']); ?></b></td>
                            <td>
                                <select name="cat[<?php echo $cid; ?>][emisor_id]" class="form-control input-sm">
                                    <option value="">-- Por defecto --</option>
                                    <?php foreach ($emisores as $em): ?>
                                        <option value="<?php echo (int)$em['id']; ?>" <?php echo ((int)$c['emisor_id'] === (int)$em['id']) ? 'selected' : ''; ?>><?php echo View::e($em['razon_social']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td><input type="text" name="cat[<?php echo $cid; ?>][descripcion_item]" class="form-control input-sm" value="<?php echo View::e($c['descripcion_item']); ?>"></td>
                            <td>
                                <select name="cat[<?php echo $cid; ?>][alicuota_iva_id]" class="form-control input-sm">
                                    <?php foreach ($alicuotas as $al): ?>
                                        <option value="<?php echo View::e($al['codigo']); ?>" <?php echo ((string)$c['alicuota_iva_id'] === (string)$al['codigo']) ? 'selected' : ''; ?>><?php echo View::e($al['descripcion']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Guardar Categorías</button>
            </form>
        </div>

        <!-- TAB PARAMETROS Y SMTP -->
        <div class="tab-pane" id="tab-params">
            <form id="formParams" class="form-horizontal">
                <div class="form-group">
                    <label class="col-sm-3 control-label">Ambiente Activo</label>
                    <div class="col-sm-4">
                        <select name="ambiente" class="form-control input-sm">
                            <option value="homologacion" <?php echo $config['ambiente'] === 'homologacion' ? 'selected' : ''; ?>>Homologación</option>
                            <option value="produccion" <?php echo $config['ambiente'] === 'produccion' ? 'selected' : ''; ?>>Producción</option>
                        </select>
                    </div>
                </div>
                <div class="form-group"><label class="col-sm-3 control-label">Umbral Consumidor Final ($)</label><div class="col-sm-4"><input type="number" name="umbral_consumidor_final" class="form-control input-sm" min="1" value="<?php echo View::e($config['umbral_consumidor_final']); ?>"><span class="help-block small">Valor vigente según RG 5700/2025 (desde 29/05/2025): $ 10.000.000. Se exige DNI para importes iguales o superiores.</span></div></div>
                <div class="form-group"><label class="col-sm-3 control-label">SMTP Host / Puerto / Secure</label>
                    <div class="col-sm-3"><input type="text" name="email_smtp_host" class="form-control input-sm" value="<?php echo View::e($config['email_smtp_host']); ?>"></div>
                    <div class="col-sm-2"><input type="text" name="email_smtp_port" class="form-control input-sm" value="<?php echo View::e($config['email_smtp_port']); ?>"></div>
                    <div class="col-sm-2"><input type="text" name="email_smtp_secure" class="form-control input-sm" value="<?php echo View::e($config['email_smtp_secure']); ?>"></div>
                </div>
                <div class="form-group"><label class="col-sm-3 control-label">SMTP Usuario / Pass</label>
                    <div class="col-sm-3"><input type="text" name="email_smtp_user" class="form-control input-sm" value="<?php echo View::e($config['email_smtp_user']); ?>"></div>
                    <div class="col-sm-3"><input type="password" name="email_smtp_pass" class="form-control input-sm" placeholder="Nueva contraseña SMTP"></div>
                </div>
                <div class="form-group"><label class="col-sm-3 control-label">Remitente Email / Nombre</label>
                    <div class="col-sm-3"><input type="text" name="email_remitente" class="form-control input-sm" value="<?php echo View::e($config['email_remitente']); ?>"></div>
                    <div class="col-sm-4"><input type="text" name="email_remitente_nombre" class="form-control input-sm" value="<?php echo View::e($config['email_remitente_nombre']); ?>"></div>
                </div>
                <div class="form-group"><label class="col-sm-3 control-label">Plantilla WA Comprobante / Idioma</label>
                    <div class="col-sm-3"><input type="text" name="wa_plantilla_comprobante" class="form-control input-sm" value="<?php echo View::e($config['wa_plantilla_comprobante']); ?>"></div>
                    <div class="col-sm-2"><input type="text" name="wa_plantilla_idioma" class="form-control input-sm" value="<?php echo View::e($config['wa_plantilla_idioma']); ?>"></div>
                </div>
                <div class="form-group"><div class="col-sm-offset-3 col-sm-6">
                    <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Guardar Parámetros</button>
                    <button type="button" id="btnSyncParams" class="btn btn-default"><i class="fa fa-refresh"></i> Sincronizar Parámetros ARCA</button>
                </div></div>
            </form>
        </div>

        <!-- TAB DIAGNOSTICO -->
        <div class="tab-pane" id="tab-diag">
            <button type="button" id="btnTestArca" class="btn btn-info"><i class="fa fa-heartbeat"></i> Probar Conexión WSAA / WSFE</button>
            <div id="diagArcaRes" style="margin-top:12px;"></div>
            <hr>
            <div class="form-inline">
                <input type="email" id="test_email_addr" class="form-control input-sm" placeholder="Email de prueba">
                <button type="button" id="btnTestEmail" class="btn btn-default btn-sm">Probar SMTP</button>
            </div>
        </div>
    </div>
</div>

<script>
$(function(){
    function showAjaxError(xhr){
        var msg = 'Error de comunicación con el servidor (' + xhr.status + ').';
        if (xhr.responseJSON && xhr.responseJSON.error) {
            msg = xhr.responseJSON.error;
        } else if (xhr.responseText) {
            try {
                var parsed = JSON.parse(xhr.responseText);
                if (parsed && parsed.error) msg = parsed.error;
            } catch (e) {}
        }
        alert(msg);
    }

    $('#selectEmisorExistente').on('change', function(){
        location.href = '<?php echo View::url('/arca/config'); ?>?emisor_id=' + encodeURIComponent($(this).val());
    });

    $('#emisor_ambiente').on('change', function(){
        $('#cert_ambiente').val($(this).val());
    });

    $('#formEmisor').on('submit', function(e){
        e.preventDefault();
        $.post('<?php echo View::url('/arca/config/emisor'); ?>', $(this).serialize(), function(r){
            if (r.ok && r.emisor_id) {
                $('#emisor_id').val(r.emisor_id);
                $('#cert_emisor_id').val(r.emisor_id);
                alert(r.message);
                location.href = '<?php echo View::url('/arca/config'); ?>?emisor_id=' + encodeURIComponent(r.emisor_id);
            } else {
                alert(r.error || 'No se pudo guardar el emisor.');
            }
        }, 'json').fail(showAjaxError);
    });
    $('#btnGenCsr').on('click', function(){
        <?php if ($certificado && !empty($certificado['certificado_pem'])): ?>
        if (!confirm('Ya existe un certificado activo. Generar un nuevo CSR reemplaza la clave privada y el certificado actual dejará de funcionar hasta subir el nuevo .crt desde ARCA. ¿Continuar?')) { return; }
        <?php endif; ?>
        $.post('<?php echo View::url('/arca/config/csr'); ?>', {emisor_id: $('#emisor_id').val(), ambiente: $('#emisor_ambiente').val()}, function(r){
            if (r.ok) { $('#csr_output').val(r.csr_pem); alert(r.message); } else { alert(r.error); }
        }, 'json').fail(showAjaxError);
    });
    $('#formUploadCert').on('submit', function(e){
        e.preventDefault();
        var fd = new FormData(this);
        $.ajax({url: '<?php echo View::url('/arca/config/certificado'); ?>', type: 'POST', data: fd, processData: false, contentType: false, dataType: 'json',
            success: function(r){ alert(r.ok ? r.message : r.error); if (r.ok) location.reload(); },
            error: showAjaxError
        });
    });
    $('#btnSyncPv').on('click', function(){
        $.post('<?php echo View::url('/arca/config/puntos-venta'); ?>', {emisor_id: $('#emisor_id').val(), ambiente: $('#emisor_ambiente').val()}, function(r){
            alert(r.ok ? r.message : r.error); if (r.ok) location.reload();
        }, 'json').fail(showAjaxError);
    });
    $('#formCategorias').on('submit', function(e){
        e.preventDefault();
        $.post('<?php echo View::url('/arca/config/categorias'); ?>', $(this).serialize(), function(r){ alert(r.ok ? r.message : r.error); }, 'json').fail(showAjaxError);
    });
    $('#formParams').on('submit', function(e){
        e.preventDefault();
        $.post('<?php echo View::url('/arca/config/guardar'); ?>', $(this).serialize(), function(r){ alert(r.ok ? r.message : r.error); if (r.ok) location.reload(); }, 'json').fail(showAjaxError);
    });
    $('#btnSyncParams').on('click', function(){
        $.post('<?php echo View::url('/arca/config/sync-params'); ?>', {}, function(r){ alert(r.ok ? r.message : r.error); }, 'json').fail(showAjaxError);
    });
    $('#btnTestArca').on('click', function(){
        $.post('<?php echo View::url('/arca/config/test'); ?>', {}, function(r){
            $('#diagArcaRes').html(r.ok
                ? '<div class="alert alert-success"><b>OK:</b> ' + escHtml(r.message) + ' (App: ' + escHtml(r.app_server) + ', DB: ' + escHtml(r.db_server) + ', Auth: ' + escHtml(r.auth_server) + ', TA vto: ' + escHtml(r.ta_vence) + ')</div>'
                : '<div class="alert alert-danger">' + escHtml(r.error || 'Error de conexión') + '</div>');
        }, 'json').fail(showAjaxError);
    });
    $('#btnTestEmail').on('click', function(){
        $.post('<?php echo View::url('/arca/config/test-email'); ?>', {email: $('#test_email_addr').val()}, function(r){ alert(r.ok ? r.message : r.error); }, 'json').fail(showAjaxError);
    });
});
</script>
