<?php
use App\Core\Csrf;
use App\Core\Env;
use App\Core\Session;
use App\Core\View;

$flash = Session::consumeFlash();
$appName = Env::get('APP_NAME', 'SIMA Gestión');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ingresar - <?php echo View::e($appName); ?></title>
    <link rel="icon" type="image/png" href="<?php echo View::asset('logo.png'); ?>">
    <link rel="stylesheet" href="<?php echo View::asset('bootstrap3/css/bootstrap.min.css'); ?>">
    <link rel="stylesheet" href="<?php echo View::asset('font-awesome/css/font-awesome.min.css'); ?>">
    <style>
        body { background: #1e293b; min-height: 100vh; display: flex; align-items: center; justify-content: center; }
        .login-card { width: 100%; max-width: 400px; background: #fff; border-radius: 8px; padding: 30px; box-shadow: 0 10px 30px rgba(0,0,0,.3); }
        .login-logo { text-align: center; margin-bottom: 20px; }
        .login-logo img { height: 64px; margin-bottom: 10px; }
    </style>
</head>
<body>
<div class="login-card">
    <div class="login-logo">
        <img src="<?php echo View::asset('logo.png'); ?>" alt="SIMA">
        <h3 style="margin:0;color:#1e293b;font-weight:700;"><?php echo View::e($appName); ?></h3>
        <p class="text-muted" style="margin-top:5px;">Acceso al sistema</p>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-<?php echo View::e($flash['type']); ?>"><?php echo View::e($flash['message']); ?></div>
    <?php endif; ?>

    <form method="post" action="<?php echo View::url('/login'); ?>">
        <?php echo Csrf::input(); ?>
        <div class="form-group">
            <label>Usuario o Email</label>
            <div class="input-group">
                <span class="input-group-addon"><i class="fa fa-user"></i></span>
                <input type="text" name="login" class="form-control" required autofocus placeholder="Nombre de usuario o email">
            </div>
        </div>
        <div class="form-group">
            <label>Contraseña</label>
            <div class="input-group">
                <span class="input-group-addon"><i class="fa fa-lock"></i></span>
                <input type="password" name="password" class="form-control" required placeholder="Contraseña">
            </div>
        </div>
        <button type="submit" class="btn btn-primary btn-block btn-lg" style="margin-top:20px;">
            <i class="fa fa-sign-in"></i> Ingresar
        </button>
    </form>
</div>
</body>
</html>
