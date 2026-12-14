<?php
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Env;
use App\Core\Session;
use App\Core\View;

$currentUser = Auth::user();
$flash = Session::consumeFlash();
$appName = Env::get('APP_NAME', 'SIMA Gestión');
$currentUri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?php echo View::e(Csrf::token()); ?>">
    <title><?php echo isset($title) ? View::e($title) . ' - ' : ''; ?><?php echo View::e($appName); ?></title>
    <link rel="icon" type="image/png" href="<?php echo View::asset('logo.png'); ?>">
    <link rel="stylesheet" href="<?php echo View::asset('bootstrap3/css/bootstrap.min.css'); ?>">
    <link rel="stylesheet" href="<?php echo View::asset('font-awesome/css/font-awesome.min.css'); ?>">
    <script src="<?php echo View::asset('jquery.min.js'); ?>"></script>
    <script src="<?php echo View::asset('bootstrap3/js/bootstrap.min.js'); ?>"></script>
    <style>
        body { background: #f4f6f9; padding-top: 65px; font-family: "Helvetica Neue", Helvetica, Arial, sans-serif; }
        .navbar-inverse { background: #1e293b; border-color: #0f172a; }
        .navbar-inverse .navbar-brand, .navbar-inverse .navbar-nav > li > a { color: #e2e8f0; }
        .navbar-inverse .navbar-nav > li > a:hover, .navbar-inverse .navbar-nav > .active > a { color: #ffffff; background: #334155; }
        .card-box { background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 18px; margin-bottom: 20px; box-shadow: 0 1px 2px rgba(0,0,0,.04); }
        .stat-card { border-left: 4px solid #337ab7; }
        .stat-card.success { border-left-color: #25D366; }
        .stat-card.warning { border-left-color: #f0ad4e; }
        .stat-card.info { border-left-color: #5bc0de; }
        .stat-value { font-size: 28px; font-weight: 700; color: #1e293b; }
        .stat-label { color: #64748b; font-size: 13px; text-transform: uppercase; letter-spacing: .4px; }
        .badge-role { display: inline-block; padding: 3px 8px; border-radius: 12px; font-size: 11px; background: #e0f2fe; color: #0369a1; margin-right: 4px; }
        .page-title { margin-top: 0; margin-bottom: 18px; padding-bottom: 10px; border-bottom: 1px solid #e2e8f0; }
    </style>
</head>
<body>

<nav class="navbar navbar-inverse navbar-fixed-top">
    <div class="container-fluid">
        <div class="navbar-header">
            <button type="button" class="navbar-toggle collapsed" data-toggle="collapse" data-target="#main-nav">
                <span class="sr-only">Menú</span>
                <span class="icon-bar"></span>
                <span class="icon-bar"></span>
                <span class="icon-bar"></span>
            </button>
            <a class="navbar-brand" href="<?php echo View::url('/'); ?>">
                <img src="<?php echo View::asset('logo.png'); ?>" alt="SIMA" style="display:inline-block;height:24px;margin-top:-3px;margin-right:6px;">
                <?php echo View::e($appName); ?>
            </a>
        </div>

        <div class="collapse navbar-collapse" id="main-nav">
            <ul class="nav navbar-nav">
                <li><a href="<?php echo View::url('/'); ?>"><i class="fa fa-dashboard"></i> Inicio</a></li>

                <?php if (Auth::can('arca.view') || Auth::can('arca.config')): ?>
                <li class="dropdown">
                    <a href="#" class="dropdown-toggle" data-toggle="dropdown"><i class="fa fa-file-text-o"></i> Facturación ARCA <span class="caret"></span></a>
                    <ul class="dropdown-menu">
                        <?php if (Auth::can('arca.view')): ?>
                            <li><a href="<?php echo View::url('/arca/atenciones'); ?>"><i class="fa fa-stethoscope"></i> Facturación de Atenciones</a></li>
                            <li><a href="<?php echo View::url('/arca/comprobantes'); ?>"><i class="fa fa-list-alt"></i> Comprobantes Emitidos</a></li>
                        <?php endif; ?>
                        <?php if (Auth::can('arca.config')): ?>
                            <li class="divider"></li>
                            <li><a href="<?php echo View::url('/arca/config'); ?>"><i class="fa fa-cogs"></i> Configuración ARCA</a></li>
                        <?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>

                <?php if (Auth::can('whatsapp.view') || Auth::can('whatsapp.config')): ?>
                <li class="dropdown">
                    <a href="#" class="dropdown-toggle" data-toggle="dropdown"><i class="fa fa-whatsapp" style="color:#25D366;"></i> WhatsApp <span class="caret"></span></a>
                    <ul class="dropdown-menu">
                        <?php if (Auth::can('whatsapp.view')): ?>
                            <li><a href="<?php echo View::url('/whatsapp/recordatorios'); ?>"><i class="fa fa-bell-o"></i> Recordatorios y Envíos</a></li>
                        <?php endif; ?>
                        <?php if (Auth::can('whatsapp.config')): ?>
                            <li class="divider"></li>
                            <li><a href="<?php echo View::url('/whatsapp/config'); ?>"><i class="fa fa-cogs"></i> Configuración WhatsApp</a></li>
                        <?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>

                <?php if (Auth::can('users.view') || Auth::can('roles.view')): ?>
                <li class="dropdown">
                    <a href="#" class="dropdown-toggle" data-toggle="dropdown"><i class="fa fa-shield"></i> Seguridad <span class="caret"></span></a>
                    <ul class="dropdown-menu">
                        <?php if (Auth::can('users.view')): ?>
                            <li><a href="<?php echo View::url('/usuarios'); ?>"><i class="fa fa-users"></i> Usuarios</a></li>
                        <?php endif; ?>
                        <?php if (Auth::can('roles.view')): ?>
                            <li><a href="<?php echo View::url('/roles'); ?>"><i class="fa fa-key"></i> Roles y Permisos</a></li>
                        <?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
            </ul>

            <?php if ($currentUser): ?>
            <ul class="nav navbar-nav navbar-right">
                <li class="dropdown">
                    <a href="#" class="dropdown-toggle" data-toggle="dropdown">
                        <i class="fa fa-user-circle"></i> <?php echo View::e($currentUser['name'] . ' ' . $currentUser['lastname']); ?> <span class="caret"></span>
                    </a>
                    <ul class="dropdown-menu">
                        <li><a href="<?php echo View::url('/perfil/password'); ?>"><i class="fa fa-lock"></i> Cambiar Contraseña</a></li>
                        <li class="divider"></li>
                        <li>
                            <form method="post" action="<?php echo View::url('/logout'); ?>" style="margin:0">
                                <?php echo \App\Core\Csrf::input(); ?>
                                <button type="submit" class="btn btn-link" style="display:block;width:100%;text-align:left;padding:3px 20px;color:#333;white-space:nowrap"><i class="fa fa-sign-out"></i> Cerrar Sesión</button>
                            </form>
                        </li>
                    </ul>
                </li>
            </ul>
            <?php endif; ?>
        </div>
    </div>
</nav>

<div class="container-fluid" style="max-width: 1400px;">
    <?php if ($flash): ?>
        <div class="alert alert-<?php echo View::e($flash['type']); ?> alert-dismissible">
            <button type="button" class="close" data-dismiss="alert">&times;</button>
            <?php echo View::e($flash['message']); ?>
        </div>
    <?php endif; ?>

    <?php echo $content; ?>
</div>

<script>
// Escapa texto antes de insertarlo con .html() (previene XSS con datos de pacientes o de APIs externas)
function escHtml(v) {
    return String(v === null || v === undefined ? '' : v)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}
</script>
<script>
// Enviar token CSRF automáticamente en peticiones jQuery AJAX
if (window.jQuery) {
    $.ajaxSetup({
        headers: {
            'X-CSRF-Token': $('meta[name="csrf-token"]').attr('content')
        }
    });
}
</script>
</body>
</html>
