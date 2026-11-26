<?php
use App\Core\Auth;
use App\Core\View;
?>
<div class="card-box">
    <div class="clearfix" style="margin-bottom:15px;">
        <h3 class="pull-left" style="margin:0;"><i class="fa fa-key"></i> Roles y Permisos</h3>
        <?php if (Auth::can('roles.manage')): ?>
            <a href="<?php echo View::url('/roles/nuevo'); ?>" class="btn btn-primary pull-right">
                <i class="fa fa-plus"></i> Nuevo Rol
            </a>
        <?php endif; ?>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered table-hover">
            <thead>
                <tr>
                    <th>Rol</th>
                    <th>Identificador</th>
                    <th>Descripción</th>
                    <th>Permisos</th>
                    <th>Usuarios</th>
                    <th>Estado</th>
                    <?php if (Auth::can('roles.manage')): ?><th>Acciones</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($roles as $r): ?>
                <tr>
                    <td>
                        <strong><?php echo View::e($r['nombre']); ?></strong>
                        <?php if ((int)$r['es_sistema'] === 1): ?><span class="label label-info">Sistema</span><?php endif; ?>
                    </td>
                    <td><code><?php echo View::e($r['slug']); ?></code></td>
                    <td><?php echo View::e($r['descripcion']); ?></td>
                    <td><span class="badge"><?php echo (int)$r['perm_count']; ?></span></td>
                    <td><span class="badge"><?php echo (int)$r['user_count']; ?></span></td>
                    <td>
                        <?php echo ((int)$r['activo'] === 1) ? '<span class="label label-success">Activo</span>' : '<span class="label label-default">Inactivo</span>'; ?>
                    </td>
                    <?php if (Auth::can('roles.manage')): ?>
                    <td>
                        <a href="<?php echo View::url('/roles/editar?id=' . (int)$r['id']); ?>" class="btn btn-warning btn-xs">
                            <i class="fa fa-pencil"></i> Permisos
                        </a>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
