<?php
use App\Core\Csrf;
use App\Core\View;
?>
<div class="row">
    <div class="col-md-6 col-md-offset-3">
        <div class="card-box">
            <h3 class="page-title"><i class="fa fa-lock"></i> Cambiar Contraseña</h3>
            <form method="post" action="<?php echo View::url('/perfil/password'); ?>">
                <?php echo Csrf::input(); ?>
                <div class="form-group">
                    <label>Contraseña actual</label>
                    <input type="password" name="current_password" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Nueva contraseña (mín. 6 caracteres)</label>
                    <input type="password" name="new_password" class="form-control" minlength="6" required>
                </div>
                <div class="form-group">
                    <label>Confirmar nueva contraseña</label>
                    <input type="password" name="confirm_password" class="form-control" minlength="6" required>
                </div>
                <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Actualizar</button>
                <a href="<?php echo View::url('/'); ?>" class="btn btn-default">Cancelar</a>
            </form>
        </div>
    </div>
</div>
