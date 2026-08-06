<?php

declare(strict_types=1);
session_start();

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/src/helpers/auth.php';

if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$error = null;
$success = null;
$debugCode = null;

$pdo = getPdo();
$defaultEmail = trim((string)($_POST['email'] ?? $_GET['email'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'forgot') {
    $email = trim((string)($_POST['email'] ?? ''));
    $res = generatePasswordResetCode($pdo, $email);
    if (!empty($res['success'])) {
        $success = $res['message'] ?? 'Si el email está registrado, te enviamos instrucciones.';
        if (isDevEnvironment() && !empty($res['debug_code'])) {
            $debugCode = (string)$res['debug_code'];
        }
        if (!empty($res['email'])) {
            $q = 'email=' . urlencode((string)$res['email']);
            if ($debugCode) $q .= '&debug_code=' . urlencode($debugCode);
            header('Location: reset_password.php?' . $q);
            exit;
        }
    } else {
        $error = $res['message'] ?? 'Error al procesar la solicitud.';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FULLCELUS · Recuperar contraseña</title>
    <link rel="stylesheet" href="assets/css/styles.css?v=28">
    <script>
        (function () {
            try { var t = localStorage.getItem('theme') || 'light'; document.documentElement.setAttribute('data-theme', t); }
            catch (e) { document.documentElement.setAttribute('data-theme', 'light'); }
        })();
    </script>
    <style>
        .auth-container { max-width: 520px; margin: 60px auto; }
        .form-lead { text-align:center; color:var(--muted); margin-top:-6px; margin-bottom:26px; line-height:1.6; }
        .forgot-hero-icon {
            display: inline-flex; align-items:center; justify-content:center;
            width: 82px; height: 82px; border-radius: 999px;
            background: linear-gradient(135deg, rgba(14,165,233,0.12), rgba(59,130,246,0.18));
            font-size: 2.4rem;
            margin: 4px auto 12px;
            border: 2px solid rgba(14,165,233,0.25);
        }
        .auth-footer { text-align: center; margin-top: 24px; color: var(--muted); }
        .auth-footer a { color: var(--primary); text-decoration: none; font-weight: bold; }
    </style>
</head>
<body>
    <header class="main-header">
        <div class="container header-content">
            <a href="index.php" class="logo" aria-label="FULLCELUS">
                <img src="assets/img/fullcelus_logo.svg" alt="FULLCELUS Logo" class="logo-img">
            </a>
            <nav class="user-nav">
                <div class="theme-switch-wrapper">
                    <span class="theme-icon">☀️</span>
                    <label class="theme-switch" for="checkbox">
                        <input type="checkbox" id="checkbox" data-theme-toggle
                            onchange="(function(cb){ try { var t=cb.checked?'dark':'light'; document.documentElement.setAttribute('data-theme',t); localStorage.setItem('theme',t); } catch(e){} })(this);" />
                        <div class="slider round"></div>
                    </label>
                    <span class="theme-icon">🌙</span>
                </div>
                <a href="index.php" class="nav-link">Inicio</a>
            </nav>
        </div>
    </header>

    <main class="page">
        <div class="container auth-container">
            <section class="card" style="text-align:center;">
                <div class="forgot-hero-icon">🔐</div>
                <h2 class="card-title" style="text-align:center;">Recuperar mi contraseña</h2>
                <p class="form-lead">
                    Escribí el email asociado a tu cuenta FULLCELUS.<br>
                    Te enviaremos un <strong>código de 6 dígitos</strong> para que definas una contraseña nueva.
                </p>

                <?php if ($error): ?>
                    <div class="notice" style="background: var(--danger); color: white; border: none; margin-bottom: 20px; text-align: left;">
                        <?= htmlspecialchars($error) ?>
                    </div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="notice" style="background: var(--success); color: white; border: none; margin-bottom: 20px; text-align: left;">
                        <?= htmlspecialchars($success) ?>
                        <?php if (isDevEnvironment() && $debugCode): ?>
                        <div style="margin-top: 14px; padding: 12px 14px; background: rgba(253,224,71,0.2); border: 2px dashed #facc15; border-radius: 14px; color: #854d0e;">
                            <div style="font-weight: 900; margin-bottom: 6px;">⚙️ MODO TESTING LOCAL (DEV)</div>
                            Tu código OTP de recuperación:
                            <strong style="display:inline-block; background: white; color:#15803d; padding: 4px 14px; margin-left: 8px; border-radius: 10px; font-size: 1.4rem; font-weight: 900; letter-spacing: 6px;">
                                <?= htmlspecialchars($debugCode) ?>
                            </strong>
                        </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if (!$success): ?>
                <form method="post" novalidate style="text-align:left;">
                    <input type="hidden" name="action" value="forgot">
                    <div style="margin-bottom: 22px;">
                        <label class="field-label" for="email">Email de tu cuenta</label>
                        <input class="input input-pill" type="email" id="email" name="email" required
                            placeholder="tu@email.com" autofocus
                            value="<?= htmlspecialchars($defaultEmail) ?>"
                            style="width:100%;">
                    </div>
                    <button class="button button-pill" type="submit"
                            style="width:100%; padding: 14px 22px; font-weight: 800; letter-spacing: 0.3px;">
                        📨 Enviarme el código de recuperación
                    </button>
                </form>
                <?php endif; ?>

                <div class="auth-footer">
                    <a href="login.php">← Volver al inicio de sesión</a> ·
                    <a href="register.php">Registrarme</a>
                </div>
                <div style="text-align:center; margin-top: 12px;">
                    <a href="index.php" style="color: var(--muted); text-decoration: none; font-size: 0.9rem;">← Volver al inicio</a>
                </div>
            </section>
        </div>
    </main>
    <script src="assets/js/app.js?v=28"></script>
</body>
</html>
