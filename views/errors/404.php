<?php
use App\Core\View;
?>
<div class="card-box text-center" style="padding:40px;">
    <h1 class="text-warning"><i class="fa fa-exclamation-triangle"></i> 404 - Página no encontrada</h1>
    <p class="lead">La ruta solicitada no existe en el sistema.</p>
    <a href="<?php echo View::url('/'); ?>" class="btn btn-primary">Volver al inicio</a>
</div>
