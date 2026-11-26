<?php
use App\Core\Auth;
use App\Core\View;
?>
<div class="card-box">
    <div class="clearfix" style="margin-bottom:15px;">
        <h3 class="pull-left" style="margin:0;"><i class="fa fa-users"></i> Gestión de Usuarios</h3>
        <?php if (Auth::can('users.manage')): ?>
            <a href="<?php echo View::url('/usuarios/nuevo'); ?>" class="btn btn-primary pull-right">
                <i class="fa fa-plus"></i> Nuevo Usuario
            </a>
        <?php endif; ?>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered table-hover table-striped">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Nombre completo</th>
                    <th>Usuario</th>
                    <th>Email</th>
                    <th>Roles (RBAC)</th>
                    <th>Estado</th>
                    <th>Último acceso</th>
                    <?php if (Auth::can('users.manage')): ?><th>Acciones</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <tr>
                    <td><?php echo (int)$u['id']; ?></td>
                    <td><?php echo View::e($u['lastname'] . ' ' . $u['name']); ?></td>
                    <td><code><?php echo View::e($u['username']); ?></code></td>
                    <td><?php echo View::e($u['email']); ?></td>
                    <td>
                        <?php if (!empty($u['roles'])): ?>
                            <?php foreach ($u['roles'] as $r): ?>
                                <span class="badge-role"><?php echo View::e($r['nombre']); ?></span>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <span class="text-muted">Sin rol RBAC</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ((int)$u['is_active'] === 1): ?>
                            <span class="label label-success">Activo</span>
                        <?php else: ?>
                            <span class="label label-default">Inactivo</span>
                        <?php endif; ?>
                    </td>
                    <td><?php echo !empty($u['last_login_at']) ? View::e($u['last_login_at']) : '<span class="text-muted">-</span>'; ?></td>
                    <?php if (Auth::can('users.manage')): ?>
                    <td>
                        <a href="<?php echo View::url('/usuarios/editar?id=' . (int)$u['id']); ?>" class="btn btn-warning btn-xs">
                            <i class="fa fa-pencil"></i> Editar
                        </a>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
