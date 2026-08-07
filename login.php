<?php

declare(strict_types=1);
session_start();

// DOUBLE REQUIRE SAFE + FALLBACK INLINE isDevEnvironment (Hostinger versiones viejas helpers cache OPcache)
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/src/helpers/auth.php';
require_once __DIR__ . '/src/helpers/auth.php';

if (!function_exists('isDevEnvironment')) {
    function isDevEnvironment(): bool
    {
        $localhost = in_array(strtolower($_SERVER['HTTP_HOST'] ?? ''), ['localhost', '127.0.0.1', 'localhost:8080', 'localhost:8000'], true);
        if ($localhost) return true;
        if (function_exists('appConfig')) {
            try {
                $cfg = appConfig();
                $env = $cfg['app']['environment'] ?? 'prod';
                return strtolower(trim((string)$env)) !== 'prod' && strtolower(trim((string)$env)) !== 'production';
            } catch (Throwable $e) {
                unset($e);
            }
        }
        return false;
    }
}
if (!function_exists('appConfig')) {
    function appConfig(): array
    {
        static $cfg = null;
        if ($cfg !== null) return $cfg;
        $cfg = require __DIR__ . '/config/config.php';
        return is_array($cfg) ? $cfg : [];
    }
}

if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$error = null;
$warning = null;
$notice = null;
$unverifiedEmail = null;
$debugCode = null;

$pdo = getPdo();

// Reenvío de código desde pantalla login?
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'resend') {
    $email = trim((string)($_POST['email'] ?? ''));
    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $r = resendVerificationCode($pdo, $email);
        if (!empty($r['success'])) {
            $unverifiedEmail = $email;
            $warning = null;
            if (isDevEnvironment() && !empty($r['debug_code'])) {
                $debugCode = (string)$r['debug_code'];
            }
            header('Location: verify_email.php?email=' . urlencode($email) . ($debugCode ? '&debug_code=' . urlencode($debugCode) : ''));
            exit;
        } else {
            $warning = $r['message'] ?? 'Error al reenviar código.';
        }
    } else {
        $warning = 'Email inválido para reenviar código.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    $email = trim((string)($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    $result = loginUser($pdo, $email, $password);
    if (!empty($result['ok'])) {
        header('Location: index.php');
        exit;
    }
    if (($result['code'] ?? '') === 'EMAIL_UNVERIFIED') {
        $unverifiedEmail = $result['email'] ?? $email;
        $warning = $result['message'] ?? 'Cuenta sin verificar.';
        if (isDevEnvironment()) {
            if (!empty($result['debug_code'])) {
                $debugCode = (string)$result['debug_code'];
            } elseif ($unverifiedEmail) {
                $u = getUserByEmail($pdo, $unverifiedEmail);
                if ($u && !empty($u['verification_code']) && ctype_digit((string)$u['verification_code']) && strlen((string)$u['verification_code']) === 6) {
                    $debugCode = (string)$u['verification_code'];
                }
            }
        }
        // 🚩 REDIRECCIÓN IRROMPIBLE TRIPLE
        $redirectVerify = 'verify_email.php?email=' . urlencode($unverifiedEmail);
        if ($debugCode && !str_contains($redirectVerify, 'debug_code=')) {
            $redirectVerify .= '&debug_code=' . urlencode($debugCode);
        }
        if (!headers_sent()) {
            if (ob_get_length()) @ob_clean();
            header('Location: ' . $redirectVerify, true, 302);
            // Payload contingencia por si proxy se come el 302
            echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8">'
                .'<meta http-equiv="refresh" content="0; url='.htmlspecialchars($redirectVerify).'">'
                .'<title>Redirigiendo a verificación...</title></head>'
                .'<body style="margin:0; padding:40px; background:#fff7ed; font-family:Arial,sans-serif;">'
                .'<div style="max-width:520px; margin:0 auto; padding:26px 28px; border-radius:18px; background:white; border:2px solid #f59e0b; box-shadow:0 10px 30px rgba(245,158,11,.15);">'
                .'<h2 style="margin:0 0 10px; color:#92400e;">⚠️ Cuenta sin verificar · Redirigiendo...</h2>'
                .'<p style="margin:0 0 18px; color:#0f172a;">Si no te redirige automáticamente en 3 segundos, clickea el botón:</p>'
                .'<p style="text-align:center;"><a href="'.htmlspecialchars($redirectVerify).'" style="display:inline-block; background:linear-gradient(135deg,#b45309,#f59e0b); color:white; padding:12px 26px; border-radius:999px; text-decoration:none; font-weight:800;">➡️ Ingresar código de verificación</a></p>'
                .'</div></body>'
                .'<script>try{window.location.replace('.json_encode($redirectVerify).');}catch(e){location.href='.json_encode($redirectVerify).';}</script>'
                .'</html>';
            exit;
        }
        // Headers enviados: fallback variables globales para head/body
        $GLOBALS['LOGIN_REDIRECT_URL'] = $redirectVerify;
    } else {
        $error = $result['message'] ?? 'Email o contraseña incorrectos.';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FULLCELUS · Iniciar Sesión</title>
    <?php
    // ===== FALLBACK HEAD: LOGIN_REDIRECT_URL (EMAIL_UNVERIFIED headers sent BOM case)
    if (!empty($GLOBALS['LOGIN_REDIRECT_URL'])):
        $r = (string)$GLOBALS['LOGIN_REDIRECT_URL'];
    ?>
    <meta http-equiv="refresh" content="0; url=<?= htmlspecialchars($r) ?>">
    <script>
        (function () {
            try { window.location.replace(<?= json_encode($r) ?>); }
            catch (e) { location.href = <?= json_encode($r) ?>; }
        })();
    </script>
    <?php endif; ?>
    <link rel="stylesheet" href="assets/css/styles.css?v=29">
    <script>
        (function () {
            try { var t = localStorage.getItem('theme') || 'light'; document.documentElement.setAttribute('data-theme', t); }
            catch (e) { document.documentElement.setAttribute('data-theme', 'light'); }
        })();
    </script>
    <style>
        .auth-container { max-width: 480px; margin: 60px auto; }
        .auth-footer { text-align: center; margin-top: 20px; color: var(--muted); }
        .auth-footer a { color: var(--primary); text-decoration: none; font-weight: bold; }
        /* ---------- FALLBACK OBLIGATORIO: botón ojito (ignora caché CSS global) ---------- */
        .password-wrap { position: relative !important; display: block !important; width: 100% !important; }
        .password-wrap input.input,
        .password-wrap input.input-pill { padding-right: 56px !important; width: 100% !important; }
        .password-eye-btn {
            position: absolute !important;
            right: 6px !important;
            top: 50% !important;
            transform: translateY(-50%) !important;
            width: 40px !important;
            height: 40px !important;
            border: none !important;
            border-radius: 999px !important;
            background: transparent !important;
            color: #64748b !important;
            font-size: 1.15rem !important;
            line-height: 1;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            cursor: pointer !important;
            padding: 0 !important;
            z-index: 10 !important;
            user-select: none !important;
            -webkit-appearance: none;
            appearance: none;
            box-shadow: none !important;
            outline: none !important;
        }
        .password-eye-btn:hover { background: var(--bg-soft, rgba(148,163,184,.1)) !important; color: var(--primary-strong, #0f5f8c) !important; }
        .password-eye-btn:active { transform: translateY(-50%) scale(0.94) !important; }
        [data-theme="dark"] .password-eye-btn { color: #cbd5e1 !important; }
        .warn-unverified {
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.12) 0%, rgba(234, 88, 12, 0.12) 100%);
            border: 2px solid rgba(245, 158, 11, 0.45);
            border-radius: 16px;
            padding: 18px 20px;
            margin-bottom: 22px;
        }
        .warn-unverified .warn-title {
            color: #c2410c;
            font-weight: 800;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 1rem;
        }
        [data-theme="dark"] .warn-unverified .warn-title { color: #fdba74; }
        .warn-unverified p { margin: 4px 0; font-size: 0.92rem; line-height: 1.55; }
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
            <section class="card">
                <h2 class="card-title">Iniciar Sesión</h2>
                <p class="form-lead">Ingresá con tu cuenta FULLCELUS.</p>

                <?php if ($notice): ?>
                    <div class="notice" style="background: rgba(15, 95, 140, 0.14); color: var(--primary-strong); border: 1px solid var(--primary); margin-bottom: 20px;">
                        <?= htmlspecialchars($notice) ?>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="notice" style="background: var(--danger); color: white; border: none; margin-bottom: 20px;">
                        <?= htmlspecialchars($error) ?>
                    </div>
                <?php endif; ?>

                <?php if ($warning && $unverifiedEmail): ?>
                    <div class="warn-unverified">
                        <div class="warn-title">
                            🚫 Cuenta SIN VERIFICAR
                        </div>
                        <p><strong>Email:</strong> <code><?= htmlspecialchars($unverifiedEmail) ?></code></p>
                        <p style="color: var(--text);">
                            <?= htmlspecialchars($warning) ?>
                        </p>
                        <?php
                            $isDev = isDevEnvironment();
                            if ($isDev && $debugCode):
                        ?>
                        <div style="margin-top: 16px; padding: 14px 16px; background: rgba(253,224,71,0.2); border: 2px dashed #facc15; border-radius: 14px; color: #854d0e;">
                            <div style="font-weight: 900; font-size: 0.95rem; margin-bottom: 6px;">⚙️ MODO TESTING LOCAL (DEV)</div>
                            <p style="margin: 2px 0 8px; font-size: 0.9rem;">
                                Tu código OTP directo de la DB:
                            </p>
                            <div style="display: inline-block; background: white; padding: 8px 18px; border-radius: 12px; font-size: 1.7rem; font-weight: 900; letter-spacing: 8px; color: #15803d;">
                                <?= htmlspecialchars($debugCode) ?>
                            </div>
                        </div>
                        <?php endif; ?>
                        <div style="display:flex; gap: 10px; flex-wrap: wrap; margin-top: 14px;">
                            <?php
                                $verifyLink = 'verify_email.php?email=' . urlencode($unverifiedEmail);
                                if ($isDev && $debugCode) $verifyLink .= '&debug_code=' . urlencode($debugCode);
                            ?>
                            <a href="<?= $verifyLink ?>"
                               class="button button-pill"
                               style="background: linear-gradient(135deg, #0f5f8c, #0ea5e9); color: white; text-decoration: none; padding: 10px 22px; font-weight: 800;">
                                ✅ Ingresar Código
                            </a>
                            <form method="post" style="display:inline-block; margin:0;">
                                <input type="hidden" name="action" value="resend">
                                <input type="hidden" name="email" value="<?= htmlspecialchars($unverifiedEmail) ?>">
                                <button type="submit" class="btn-secondary-link"
                                        style="padding: 10px 22px; border-radius: 999px; background: var(--bg-soft); color: var(--primary-strong); font-weight: 700; border: 2px solid var(--border-soft); cursor: pointer;">
                                    🔁 Reenviar código por email
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>

                <form method="post" novalidate>
                    <input type="hidden" name="action" value="login">
                    <div style="margin-bottom: 20px;">
                        <label class="field-label" for="email">Email</label>
                        <input class="input input-pill" type="email" id="email" name="email" required
                            placeholder="tu@email.com"
                            value="<?= htmlspecialchars($unverifiedEmail ?? ($_POST['email'] ?? '')) ?>"
                            style="width: 100%;">
                    </div>
                    <div style="margin-bottom: 0px;">
                        <label class="field-label" for="password">Contraseña</label>
                        <div class="password-wrap" style="position:relative; display:block; width:100%;">
                            <input class="input input-pill" type="password" id="password" name="password" required
                                placeholder="••••••••"
                                style="width: 100%; padding-right: 56px !important;">
                            <button type="button" class="password-eye-btn" aria-label="Mostrar contraseña"
                                data-eye-target="password"
                                onclick="(function(btn) {
                                    var input = document.getElementById(btn.getAttribute('data-eye-target'));
                                    if (!input) return;
                                    var isHidden = input.type === 'password';
                                    input.type = isHidden ? 'text' : 'password';
                                    var svgShow = btn.querySelector('.eye-svg-show');
                                    var svgHide = btn.querySelector('.eye-svg-hide');
                                    if (svgShow && svgHide) {
                                        if (isHidden) {
                                            svgShow.style.display = 'none';
                                            svgHide.style.display = 'inline-block';
                                        } else {
                                            svgShow.style.display = 'inline-block';
                                            svgHide.style.display = 'none';
                                        }
                                    }
                                    btn.setAttribute('aria-label', isHidden ? 'Ocultar contraseña' : 'Mostrar contraseña');
                                    btn.setAttribute('title', isHidden ? 'Ocultar contraseña' : 'Mostrar contraseña');
                                    try { input.focus(); var pos = (input.value || '').length; if (typeof input.setSelectionRange === 'function') input.setSelectionRange(pos, pos); } catch(e){}
                                })(this);"
                                style="position:absolute; right:6px; top:50%; transform:translateY(-50%); width:38px; height:38px; border:none; border-radius:999px; background:transparent; color:#94a3b8; display:inline-flex; align-items:center; justify-content:center; cursor:pointer; padding:0; z-index:10; -webkit-appearance:none; appearance:none; line-height:1; opacity:0.85;">
                                <!-- ICONO OJO MINIMAL (MOSTRAR) -->
                                <svg class="eye-svg-show" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:inline-block;">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                    <circle cx="12" cy="12" r="3"/>
                                </svg>
                                <!-- ICONO OJO TACHADO (OCULTAR) -->
                                <svg class="eye-svg-hide" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:none;">
                                    <path d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a20.36 20.36 0 0 1 5.06-5.94"/>
                                    <path d="M9.9 4.24A10.94 10.94 0 0 1 12 4c7 0 11 8 11 8a20.3 20.3 0 0 1-3.16 4.19"/>
                                    <path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/>
                                    <line x1="1" y1="1" x2="23" y2="23"/>
                                </svg>
                                <span class="sr-only" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);">Mostrar contraseña</span>
                            </button>
                        </div>
                    </div>
                    <div class="forgot-password-row" style="margin-top: 14px;">
                        <a href="forgot_password.php" style="font-size: 0.92rem;">🔑 Olvidé mi contraseña</a>
                    </div>
                    <button class="button button-pill" type="submit" style="width: 100%; font-weight: 800; padding: 14px 20px; letter-spacing: 0.3px;">
                        Entrar
                    </button>
                </form>

                <div class="auth-footer">
                    ¿No tienes cuenta? <a href="register.php">Regístrate gratis</a>
                </div>
                <div style="text-align: center; margin-top: 15px;">
                    <a href="index.php" style="color: var(--muted); text-decoration: none; font-size: 0.9rem;">← Volver al inicio</a>
                </div>
            </section>
        </div>
    </main>
    <script src="assets/js/app.js?v=29"></script>
</body>
</html>
