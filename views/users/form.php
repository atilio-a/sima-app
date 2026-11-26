<?php
use App\Core\Csrf;
use App\Core\View;

$isEdit = ($userItem !== null);
$actionUrl = $isEdit ? View::url('/usuarios/editar') : View::url('/usuarios/nuevo');
?>
<div class="card-box">
    <h3 class="page-title">
        <i class="fa fa-user"></i> <?php echo $isEdit ? 'Editar Usuario' : 'Nuevo Usuario'; ?>
    </h3>

    <form method="post" action="<?php echo $actionUrl; ?>" class="form-horizontal">
        <?php echo Csrf::input(); ?>
        <?php if ($isEdit): ?>
            <input type="hidden" name="id" value="<?php echo (int)$userItem['id']; ?>">
        <?php endif; ?>

        <div class="form-group">
            <label class="col-sm-3 control-label">Nombre *</label>
            <div class="col-sm-6">
                <input type="text" name="name" class="form-control" required value="<?php echo $isEdit ? View::e($userItem['name']) : ''; ?>">
            </div>
        </div>

        <div class="form-group">
            <label class="col-sm-3 control-label">Apellido *</label>
            <div class="col-sm-6">
                <input type="text" name="lastname" class="form-control" required value="<?php echo $isEdit ? View::e($userItem['lastname']) : ''; ?>">
            </div>
        </div>

        <div class="form-group">
            <label class="col-sm-3 control-label">Usuario *</label>
            <div class="col-sm-6">
                <input type="text" name="username" class="form-control" required value="<?php echo $isEdit ? View::e($userItem['username']) : ''; ?>">
            </div>
        </div>

        <div class="form-group">
            <label class="col-sm-3 control-label">Email</label>
            <div class="col-sm-6">
                <input type="email" name="email" class="form-control" value="<?php echo $isEdit ? View::e($userItem['email']) : ''; ?>">
            </div>
        </div>

        <div class="form-group">
            <label class="col-sm-3 control-label">Contraseña <?php echo $isEdit ? '' : '*'; ?></label>
            <div class="col-sm-6">
                <input type="password" name="password" class="form-control" <?php echo $isEdit ? '' : 'required'; ?> placeholder="<?php echo $isEdit ? 'Dejar vacío para mantener la actual' : 'Mínimo 6 caracteres'; ?>">
            </div>
        </div>

        <div class="form-group">
            <label class="col-sm-3 control-label">Roles asignados (RBAC)</label>
            <div class="col-sm-6">
                <?php foreach ($roles as $r): ?>
                    <div class="checkbox">
                        <label>
                            <input type="checkbox" name="roles[]" value="<?php echo (int)$r['id']; ?>" <?php echo in_array((int)$r['id'], $userRoleIds, true) ? 'checked' : ''; ?>>
                            <strong><?php echo View::e($r['nombre']); ?></strong>
                            <small class="text-muted"> — <?php echo View::e($r['descripcion']); ?></small>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="form-group">
            <label class="col-sm-3 control-label">Rol legado (SIMA viejo)</label>
            <div class="col-sm-3">
                <?php $curAdmin = $isEdit ? (int)$userItem['is_admin'] : 0; ?>
                <select name="is_admin" class="form-control">
                    <option value="0" <?php echo $curAdmin === 0 ? 'selected' : ''; ?>>0 - Consultas</option>
                    <option value="1" <?php echo $curAdmin === 1 ? 'selected' : ''; ?>>1 - Turnero</option>
                    <option value="2" <?php echo $curAdmin === 2 ? 'selected' : ''; ?>>2 - Turnero-Caja</option>
                    <option value="3" <?php echo $curAdmin === 3 ? 'selected' : ''; ?>>3 - Facturación</option>
                    <option value="4" <?php echo $curAdmin === 4 ? 'selected' : ''; ?>>4 - Informes</option>
                    <option value="10" <?php echo $curAdmin === 10 ? 'selected' : ''; ?>>10 - Administrador</option>
                </select>
            </div>
            <label class="col-sm-1 control-label">Área</label>
            <div class="col-sm-2">
                <?php $curMod = $isEdit ? (int)$userItem['modulo'] : 1; ?>
                <select name="modulo" class="form-control">
                    <option value="1" <?php echo $curMod === 1 ? 'selected' : ''; ?>>Imágenes</option>
                    <option value="7" <?php echo $curMod === 7 ? 'selected' : ''; ?>>Consultorio</option>
                    <option value="8" <?php echo $curMod === 8 ? 'selected' : ''; ?>>Laboratorio</option>
                </select>
            </div>
        </div>

        <div class="form-group">
            <div class="col-sm-offset-3 col-sm-6">
                <div class="checkbox">
                    <label>
                        <input type="checkbox" name="is_active" value="1" <?php echo (!$isEdit || (int)$userItem['is_active'] === 1) ? 'checked' : ''; ?>>
                        Usuario activo
                    </label>
                </div>
            </div>
        </div>

        <div class="form-group">
            <div class="col-sm-offset-3 col-sm-6">
                <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Guardar</button>
                <a href="<?php echo View::url('/usuarios'); ?>" class="btn btn-default">Volver</a>
            </div>
        </div>
    </form>
</div>
