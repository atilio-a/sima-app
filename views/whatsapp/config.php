<?php
use App\Core\Csrf;
use App\Core\View;
?>
<h2 class="page-title"><i class="fa fa-whatsapp text-success"></i> Configuración de WhatsApp <small>Cloud API Directa de Meta</small></h2>

<div class="row">
    <div class="col-md-8">
        <div class="panel panel-primary">
            <div class="panel-heading"><h3 class="panel-title"><i class="fa fa-cogs"></i> Parámetros de la Cuenta y Servicio</h3></div>
            <div class="panel-body">
                <form id="formWhatsAppConfig" class="form-horizontal">
                    <?php echo Csrf::input(); ?>

                    <div class="form-group" style="background:#f8fafc;padding:10px 0;border-radius:4px;border:1px solid #e2e8f0;">
                        <label class="col-sm-4 control-label" style="font-size:15px;">Estado del Servicio</label>
                        <div class="col-sm-8">
                            <div class="checkbox">
                                <label style="font-size:15px;font-weight:bold;">
                                    <input type="checkbox" name="servicio_activo" id="servicio_activo" value="1" <?php echo $cfg['servicio_activo'] === '1' ? 'checked' : ''; ?>>
                                    <span id="servicio_activo_label" class="<?php echo $cfg['servicio_activo'] === '1' ? 'text-success' : 'text-danger'; ?>">
                                        <?php echo $cfg['servicio_activo'] === '1' ? 'ACTIVO (Envíos habilitados)' : 'INACTIVO (Envíos pausados)'; ?>
                                    </span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <h4><i class="fa fa-id-card-o text-primary"></i> Identificación en Meta</h4>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Número de Salida (Visible)</label>
                        <div class="col-sm-8">
                            <input type="text" name="telefono_salida" id="telefono_salida" class="form-control" value="<?php echo View::e($cfg['telefono_salida']); ?>" placeholder="+54 9 388 412-3456">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Phone Number ID (Meta)*</label>
                        <div class="col-sm-8">
                            <input type="text" name="phone_number_id" id="phone_number_id" class="form-control" value="<?php echo View::e($cfg['phone_number_id']); ?>" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">WABA ID</label>
                        <div class="col-sm-8">
                            <input type="text" name="waba_id" class="form-control" value="<?php echo View::e($cfg['waba_id']); ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Versión Graph API</label>
                        <div class="col-sm-4">
                            <input type="text" name="api_version" id="api_version" class="form-control" value="<?php echo View::e($cfg['api_version']); ?>">
                        </div>
                    </div>

                    <hr>
                    <h4><i class="fa fa-lock text-warning"></i> Credenciales (Cifradas AES-256-GCM)</h4>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Token de Acceso Permanente*</label>
                        <div class="col-sm-8">
                            <div class="input-group">
                                <input type="password" name="access_token" id="access_token" class="form-control" value="<?php echo View::e($cfg['access_token']); ?>" placeholder="Ingresar nuevo token solo para reemplazar">
                                <span class="input-group-btn">
                                    <button class="btn btn-default" type="button" onclick="togglePass('access_token')"><i class="fa fa-eye"></i></button>
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">App Secret de Meta</label>
                        <div class="col-sm-8">
                            <div class="input-group">
                                <input type="password" name="app_secret" id="app_secret" class="form-control" value="<?php echo View::e($cfg['app_secret']); ?>" placeholder="Ingresar nuevo secret solo para reemplazar">
                                <span class="input-group-btn">
                                    <button class="btn btn-default" type="button" onclick="togglePass('app_secret')"><i class="fa fa-eye"></i></button>
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Webhook Verify Token</label>
                        <div class="col-sm-8">
                            <div class="input-group">
                                <input type="text" name="webhook_verify_token" id="webhook_verify_token" class="form-control" value="<?php echo View::e($cfg['webhook_verify_token']); ?>">
                                <span class="input-group-btn">
                                    <button class="btn btn-default" type="button" onclick="genToken('webhook_verify_token')"><i class="fa fa-magic"></i> Generar</button>
                                </span>
                            </div>
                        </div>
                    </div>

                    <hr>
                    <h4><i class="fa fa-file-text-o text-success"></i> Plantillas y Horarios</h4>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Plantilla "24 hs antes"</label>
                        <div class="col-sm-8"><input type="text" name="plantilla_24h" class="form-control" value="<?php echo View::e($cfg['plantilla_24h']); ?>"></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Plantilla "Mañana del turno"</label>
                        <div class="col-sm-8"><input type="text" name="plantilla_manana" class="form-control" value="<?php echo View::e($cfg['plantilla_manana']); ?>"></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Idioma / Nombre Centro</label>
                        <div class="col-sm-3"><input type="text" name="plantilla_idioma" class="form-control" value="<?php echo View::e($cfg['plantilla_idioma']); ?>"></div>
                        <div class="col-sm-5"><input type="text" name="nombre_centro" class="form-control" value="<?php echo View::e($cfg['nombre_centro']); ?>"></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Hora Mañana / Franja</label>
                        <div class="col-sm-2"><input type="time" name="hora_recordatorio_manana" class="form-control" value="<?php echo View::e($cfg['hora_recordatorio_manana']); ?>"></div>
                        <div class="col-sm-3"><input type="time" name="franja_envio_desde" class="form-control" value="<?php echo View::e($cfg['franja_envio_desde']); ?>"></div>
                        <div class="col-sm-3"><input type="time" name="franja_envio_hasta" class="form-control" value="<?php echo View::e($cfg['franja_envio_hasta']); ?>"></div>
                    </div>
                    <div class="form-group">
                        <label class="col-sm-4 control-label">Zona Horaria / Reintentos</label>
                        <div class="col-sm-5">
                            <select name="zona_horaria" class="form-control">
                                <?php foreach (array('America/Argentina/Jujuy', 'America/Argentina/Buenos_Aires', 'America/Argentina/Cordoba', 'America/Argentina/Salta') as $z): ?>
                                    <option value="<?php echo $z; ?>" <?php echo $cfg['zona_horaria'] === $z ? 'selected' : ''; ?>><?php echo $z; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-sm-3"><input type="number" min="1" max="10" name="max_reintentos" class="form-control" value="<?php echo (int)$cfg['max_reintentos']; ?>"></div>
                    </div>

                    <div id="save_msg" style="display:none;"></div>
                    <div class="form-group">
                        <div class="col-sm-offset-4 col-sm-8">
                            <button type="submit" id="btnSaveConfig" class="btn btn-primary btn-lg"><i class="fa fa-save"></i> Guardar Configuración</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="panel panel-info">
            <div class="panel-heading"><h3 class="panel-title"><i class="fa fa-plug"></i> Diagnóstico de Conexión</h3></div>
            <div class="panel-body">
                <button type="button" id="btnTestConn" class="btn btn-info btn-block"><i class="fa fa-refresh"></i> Probar Conexión</button>
                <div id="testConnResult" style="margin-top:12px;display:none;"></div>
            </div>
        </div>

        <div class="panel panel-success">
            <div class="panel-heading"><h3 class="panel-title"><i class="fa fa-paper-plane"></i> Enviar Mensaje de Prueba</h3></div>
            <div class="panel-body">
                <form id="formTestSend">
                    <div class="form-group">
                        <label>Teléfono Destino (AR)</label>
                        <input type="text" id="test_telefono" class="form-control" placeholder="ej: 388 4123456" required>
                    </div>
                    <div class="form-group">
                        <label>Plantilla</label>
                        <select id="test_plantilla" class="form-control">
                            <option value="<?php echo View::e($cfg['plantilla_24h']); ?>">24 hs: <?php echo View::e($cfg['plantilla_24h']); ?></option>
                            <option value="<?php echo View::e($cfg['plantilla_manana']); ?>">Mañana: <?php echo View::e($cfg['plantilla_manana']); ?></option>
                        </select>
                    </div>
                    <button type="submit" id="btnTestSend" class="btn btn-success btn-block"><i class="fa fa-send"></i> Enviar Prueba</button>
                </form>
                <div id="testSendResult" style="margin-top:12px;display:none;"></div>
            </div>
        </div>

        <div class="panel panel-default">
            <div class="panel-heading"><h3 class="panel-title"><i class="fa fa-link"></i> Webhook de Meta</h3></div>
            <div class="panel-body" style="font-size:12px;">
                <label>Callback URL</label>
                <input type="text" class="form-control input-sm" value="<?php echo View::e($webhookUrl); ?>" readonly onclick="this.select()">
                <br>
                <p><b>Último envío:</b> <?php echo !empty($cfg['ultimo_envio_exitoso']) ? View::e($cfg['ultimo_envio_exitoso']) : '-'; ?></p>
                <p><b>Último webhook:</b> <?php echo !empty($cfg['ultimo_webhook_recibido']) ? View::e($cfg['ultimo_webhook_recibido']) : '-'; ?></p>
                <?php if ($lastWebhook): ?>
                    <p><b>Última firma:</b> <?php echo (int)$lastWebhook['firma_ok'] === 1 ? '<span class="label label-success">Válida</span>' : '<span class="label label-danger">Inválida</span>'; ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
function togglePass(id){ var el = document.getElementById(id); el.type = (el.type === 'password') ? 'text' : 'password'; }
function genToken(id){
    var chars='0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ', t='';
    for(var i=0;i<32;i++) t+=chars.charAt(Math.floor(Math.random()*chars.length));
    document.getElementById(id).value = t;
}
$(function(){
    $('#servicio_activo').change(function(){
        var on = $(this).is(':checked');
        $('#servicio_activo_label').text(on ? 'ACTIVO (Envíos habilitados)' : 'INACTIVO (Envíos pausados)')
            .toggleClass('text-success', on).toggleClass('text-danger', !on);
    });

    $('#formWhatsAppConfig').on('submit', function(e){
        e.preventDefault();
        var $b = $('#btnSaveConfig').prop('disabled', true);
        $.post('<?php echo View::url('/whatsapp/config'); ?>', $(this).serialize(), function(r){
            $b.prop('disabled', false);
            $('#save_msg').attr('class', 'alert alert-' + (r.ok ? 'success' : 'danger')).text(r.ok ? r.mensaje : r.error).show();
        }, 'json').fail(function(){ $b.prop('disabled', false); });
    });

    $('#btnTestConn').on('click', function(){
        var $b = $(this).prop('disabled', true);
        $.post('<?php echo View::url('/whatsapp/test-connection'); ?>', {
            phone_number_id: $('#phone_number_id').val(),
            access_token: $('#access_token').val(),
            api_version: $('#api_version').val()
        }, function(r){
            $b.prop('disabled', false);
            var html = r.ok
                ? '<div class="alert alert-success"><b>Conectado:</b> ' + escHtml(r.display_phone_number) + ' (' + escHtml(r.verified_name) + ')</div>'
                : '<div class="alert alert-danger">' + escHtml(r.error) + '</div>';
            if (r.warning) html += '<div class="alert alert-warning">' + escHtml(r.warning) + '</div>';
            $('#testConnResult').html(html).show();
        }, 'json').fail(function(){ $b.prop('disabled', false); });
    });

    $('#formTestSend').on('submit', function(e){
        e.preventDefault();
        var $b = $('#btnTestSend').prop('disabled', true);
        $.post('<?php echo View::url('/whatsapp/test-send'); ?>', {
            telefono: $('#test_telefono').val(),
            plantilla: $('#test_plantilla').val()
        }, function(r){
            $b.prop('disabled', false);
            $('#testSendResult').html(r.ok
                ? '<div class="alert alert-success">' + escHtml(r.mensaje) + '</div>'
                : '<div class="alert alert-danger">' + escHtml(r.error) + '</div>').show();
        }, 'json').fail(function(){ $b.prop('disabled', false); });
    });
});
</script>
