<?php
use App\Core\Csrf;
use App\Core\View;

$isEdit = ($role !== null);
$actionUrl = $isEdit ? View::url('/roles/editar') : View::url('/roles/nuevo');
?>
<div class="card-box">
    <h3 class="page-title"><i class="fa fa-key"></i> <?php echo $isEdit ? 'Editar Rol: ' . View::e($role['nombre']) : 'Nuevo Rol'; ?></h3>

    <form method="post" action="<?php echo $actionUrl; ?>">
        <?php echo Csrf::input(); ?>
        <?php if ($isEdit): ?>
            <input type="hidden" name="id" value="<?php echo (int)$role['id']; ?>">
        <?php endif; ?>

        <div class="row">
            <div class="col-md-4">
                <div class="form-group">
                    <label>Nombre *</label>
                    <input type="text" name="nombre" class="form-control" required value="<?php echo $isEdit ? View::e($role['nombre']) : ''; ?>">
                </div>
            </div>
            <?php if (!$isEdit): ?>
            <div class="col-md-4">
                <div class="form-group">
                    <label>Identificador (slug)</label>
                    <input type="text" name="slug" class="form-control" placeholder="ej. recepcion_caja">
                </div>
            </div>
            <?php endif; ?>
            <div class="col-md-4">
                <div class="form-group">
                    <label>Descripción</label>
                    <input type="text" name="descripcion" class="form-control" value="<?php echo $isEdit ? View::e($role['descripcion']) : ''; ?>">
                </div>
            </div>
        </div>

        <div class="checkbox" style="margin-bottom:20px;">
            <label>
                <input type="checkbox" name="activo" value="1" <?php echo (!$isEdit || (int)$role['activo'] === 1) ? 'checked' : ''; ?>>
                Rol activo
            </label>
        </div>

        <h4>Matriz de Permisos</h4>
        <div class="row">
            <?php foreach ($groupedPermissions as $modulo => $perms): ?>
            <div class="col-md-4">
                <div class="panel panel-default">
                    <div class="panel-heading"><strong>Módulo: <?php echo View::e(strtoupper($modulo)); ?></strong></div>
                    <div class="panel-body">
                        <?php foreach ($perms as $p): ?>
                        <div class="checkbox">
                            <label>
                                <input type="checkbox" name="permissions[]" value="<?php echo (int)$p['id']; ?>" <?php echo in_array((int)$p['id'], $rolePermissionIds, true) ? 'checked' : ''; ?>>
                                <code><?php echo View::e($p['clave']); ?></code><br>
                                <small class="text-muted"><?php echo View::e($p['descripcion']); ?></small>
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Guardar Rol</button>
        <a href="<?php echo View::url('/roles'); ?>" class="btn btn-default">Volver</a>
    </form>
</div>
