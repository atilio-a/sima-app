<?php
use App\Core\View;
?>
<div class="card-box text-center" style="padding:40px;">
    <h1 class="text-danger"><i class="fa fa-ban"></i> 403 - Acceso Denegado</h1>
    <p class="lead">No tenés permisos asignados para acceder a esta sección.</p>
    <a href="<?php echo View::url('/'); ?>" class="btn btn-primary">Volver al inicio</a>
</div>
