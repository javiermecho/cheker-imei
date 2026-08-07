<?php

declare(strict_types=1);

// 🩺 GLOBAL TRY/CATCH FATAL ERROR HANDLER: no mas pantalla blanca 500
set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) return;
    throw new ErrorException($message, 0, $severity, $file, $line);
});
register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        if (headers_sent()) {
            echo '<div style="margin:24px; padding:18px 20px; border-radius:14px; background:#fef2f2; border:2px solid #ef4444; color:#7f1d1d; font-family:Arial,system-ui,sans-serif;">
                <div style="font-weight:900; font-size:1rem; margin-bottom:8px;">❌ Error fatal (verify_email)</div>
                <div style="font-family:Consolas,monospace; background:white; padding:10px 12px; border-radius:8px; white-space:pre-wrap; word-break:break-word;">'
                . htmlspecialchars($err['message']) . "\n\nFile: " . htmlspecialchars($err['file']) . " · Linea: " . (int)$err['line'] .
                '</div></div>';
        } else {
            header($_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1', true, 200);
            header('Content-Type: text/html; charset=UTF-8');
            echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Error verify_email</title></head>
            <body style="background:#f8fafc; margin:0; padding:24px;">
            <div style="max-width:760px; margin:0 auto; padding:18px 20px; border-radius:14px; background:#fef2f2; border:2px solid #ef4444; color:#7f1d1d; font-family:Arial,system-ui,sans-serif;">
                <div style="font-weight:900; font-size:1.1rem; margin-bottom:8px;">❌ Error fatal en verificación de email</div>
                <div style="font-family:Consolas,monospace; background:white; padding:10px 12px; border-radius:8px; white-space:pre-wrap; word-break:break-word;">'
                . htmlspecialchars($err['message']) . "\n\nFile: " . htmlspecialchars($err['file']) . " · Linea: " . (int)$err['line'] .
                '</div>
                <div style="margin-top:14px;"><a href="index.php" style="display:inline-block; background:#0f5f8c; color:white; padding:8px 16px; border-radius:999px; text-decoration:none; font-weight:700;">← Volver al inicio</a></div>
            </div></body></html>';
        }
    }
});

session_start();

// DOUBLE REQUIRE SAFE + FALLBACK INLINE helpers (desincronizacion cache OPcache Hostinger)
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/src/helpers/auth.php';
require_once __DIR__ . '/src/helpers/auth.php';

if (!function_exists('appConfig')) {
    function appConfig(): array
    {
        static $cfg = null;
        if ($cfg !== null) return $cfg;
        $cfg = require __DIR__ . '/config/config.php';
        return is_array($cfg) ? $cfg : [];
    }
}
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
if (!function_exists('safe_mb_strlen')) {
    function safe_mb_strlen(?string $s): int
    {
        $s = (string)$s;
        if (function_exists('mb_strlen')) return mb_strlen($s, 'UTF-8');
        return strlen($s);
    }
}

try {
    $error = null;
    $success = null;
    $notice = null;
    $email = trim((string)($_GET['email'] ?? $_POST['email'] ?? ''));

    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Email inválido en la URL. Volvé a registrarte.';
    }

    $pdo = getPdo();

    // Leer flash de bienvenida si viene de register.php
    $flashRegisterOk = null;
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (!empty($_SESSION['flash_register_success'])) {
        $flashRegisterOk = (string)$_SESSION['flash_register_success'];
        unset($_SESSION['flash_register_success']);
    }

    // 1) Reenviar código? POST accion=resend
    $debugCode = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'resend' && $email !== '') {
        $r = resendVerificationCode($pdo, $email);
        if (!empty($r['success'])) {
            $notice = $r['message'];
            if (isDevEnvironment() && !empty($r['debug_code'])) {
                $debugCode = (string)$r['debug_code'];
            }
        } else {
            $error = $r['message'] ?? 'Error al reenviar.';
        }
    }

    // 2) Verificar código? POST code1..6
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'verify' && $email !== '') {
        $code = implode('', array_map(function ($i) {
            return trim((string)($_POST['code' . $i] ?? ''));
        }, range(1, 6)));
        if (strlen($code) === 6 && ctype_digit($code)) {
            $res = verifyEmailCode($pdo, $email, $code);
            if (!empty($res['success'])) {
                $success = $res['message'] ?? 'Verificación OK.';
                // Auto login (opcional): si el usuario recien se registro, podemos iniciar sesion automaticamente.
                if (isset($res['user_id']) && $res['user_id'] > 0) {
                    $u = getUserByEmail($pdo, $email);
                    if ($u) {
                        $_SESSION['user_id'] = (int)$u['id'];
                        $_SESSION['user_email'] = (string)$u['email'];
                        $_SESSION['user_role'] = (string)($u['role'] ?? 'user');
                        $_SESSION['user_email_verified'] = 1;
                    }
                }
            } else {
                $error = $res['message'] ?? 'Código incorrecto.';
            }
        } else {
            $error = 'Ingresá los 6 dígitos completos del código numérico.';
        }
    }

    // Ver si el email ya está verificado
    if ($email !== '' && $error === null && $success === null) {
        $user = getUserByEmail($pdo, $email);
        if (!$user) {
            $error = 'Email no encontrado. Volvé a registrarte.';
        } elseif ((int)($user['email_verified'] ?? 0) === 1) {
            $success = '✅ Tu cuenta ya se encuentra verificada. Podés iniciar sesión.';
        } else {
            // En modo DEV, mostramos el código actual directamente de la tabla
            if (isDevEnvironment()) {
                $getDebug = trim((string)($_GET['debug_code'] ?? ''));
                if (strlen($getDebug) === 6 && ctype_digit($getDebug)) {
                    $debugCode = $getDebug;
                } elseif (!empty($user['verification_code']) && ctype_digit((string)$user['verification_code']) && strlen((string)$user['verification_code']) === 6) {
                    $debugCode = (string)$user['verification_code'];
                }
            }
        }
    }
} catch (Throwable $e) {
    $error = 'Error interno en verificación: ' . $e->getMessage()
        . ' (File: ' . basename($e->getFile()) . ' · Linea: ' . $e->getLine() . ')';
}
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FULLCELUS · Verificar Email</title>
    <link rel="stylesheet" href="assets/css/styles.css?v=29">
    <script>
        (function () {
            try { var t = localStorage.getItem('theme') || 'light'; document.documentElement.setAttribute('data-theme', t); }
            catch (e) { document.documentElement.setAttribute('data-theme', 'light'); }
        })();
    </script>
    <style>
        .auth-container { max-width: 580px; margin: 40px auto 60px; }
        .otp-wrapper {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 12px;
            margin: 18px 0 10px;
            flex-wrap: wrap;
        }
        .otp-box {
            width: 56px !important;
            height: 68px !important;
            font-size: 2rem !important;
            font-weight: 900 !important;
            text-align: center !important;
            padding: 0 !important;
            border-radius: 14px !important;
            border: 2px solid var(--border-soft) !important;
            background: var(--bg-soft) !important;
            color: var(--text-strong) !important;
            letter-spacing: 0;
        }
        .otp-box:focus {
            outline: none !important;
            border-color: var(--primary) !important;
            box-shadow: 0 0 0 4px rgba(15, 95, 140, 0.12) !important;
            background: var(--card-bg) !important;
        }
        .email-box-display {
            text-align: center;
            padding: 18px 24px;
            background: var(--bg-soft);
            border-radius: 14px;
            margin: 14px 0 22px;
            border: 1px dashed var(--border-soft);
        }
        .email-box-display strong {
            color: var(--primary-strong);
            font-size: 1.1rem;
            letter-spacing: 0.3px;
        }
        .hint-otp {
            text-align: center;
            color: var(--muted);
            font-size: 0.9rem;
            margin-top: 6px;
            line-height: 1.6;
        }
        .button-row {
            display: flex;
            justify-content: center;
            gap: 14px;
            flex-wrap: wrap;
            margin-top: 28px;
        }
        .btn-secondary-link {
            display: inline-block;
            padding: 12px 22px;
            border-radius: 999px;
            background: var(--bg-soft);
            color: var(--primary-strong);
            text-decoration: none;
            font-weight: 700;
            border: 2px solid var(--border-soft);
            transition: all 0.18s ease;
        }
        .btn-secondary-link:hover {
            background: rgba(15, 95, 140, 0.08);
            border-color: var(--primary);
            text-decoration: none;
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
            <section class="card" style="text-align: center;">
                <h2 class="card-title" style="text-align:center;">
                    <span style="font-size: 2.3rem;">📩</span><br>
                    Verificación de Identidad
                </h2>
                <p class="form-lead" style="text-align:center;">
                    Para activar tu cuenta FULLCELUS, revisá tu correo electrónico e ingresá el código de 6 dígitos que enviamos.
                </p>

                <?php if ($flashRegisterOk): ?>
                    <div class="notice" style="background: rgba(34,197,94,0.14); color: #14532d; border: 2px solid #22c55e; margin-bottom: 20px; text-align: left; border-radius: 14px; padding: 14px 18px;">
                        <div style="font-weight: 900; font-size: 1rem; margin-bottom: 4px;">✅ Cuenta creada correctamente</div>
                        <?= htmlspecialchars($flashRegisterOk) ?>
                    </div>
                <?php endif; ?>

                <?php if ($email !== ''): ?>
                    <div class="email-box-display">
                        Código enviado a: <strong><?= htmlspecialchars($email) ?></strong>
                    </div>
                <?php endif; ?>

                <?php if ($notice): ?>
                    <div class="notice" style="background: rgba(15, 95, 140, 0.14); color: var(--primary-strong); border: 1px solid var(--primary); margin-bottom: 20px; text-align: left;">
                        <?= htmlspecialchars($notice) ?>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="notice" style="background: var(--danger); color: white; border: none; margin-bottom: 20px; text-align: left;">
                        <?= htmlspecialchars($error) ?>
                    </div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="notice" style="background: var(--success); color: white; border: none; margin-bottom: 22px; text-align: left;">
                        <?= htmlspecialchars($success) ?>
                        <div style="margin-top: 14px;">
                            <a href="index.php"
                               style="display:inline-block; background: white; color: var(--success); padding: 10px 24px; border-radius: 999px; text-decoration: none; font-weight: 800;">
                                ➡️ Ir a FULLCELUS
                            </a>
                            <a href="login.php"
                               style="display:inline-block; background: rgba(255,255,255,.15); color: white; margin-left: 10px; padding: 10px 20px; border-radius: 999px; text-decoration: none; font-weight: 700;">
                                Iniciar sesión
                            </a>
                        </div>
                    </div>
                <?php elseif ($email !== '' && !$error): ?>

                    <form method="post" novalidate style="margin-top: 6px;">
                        <input type="hidden" name="action" value="verify">
                        <input type="hidden" name="email" value="<?= htmlspecialchars($email) ?>">

                        <div class="otp-wrapper" data-otp-wrapper>
                            <?php for ($i = 1; $i <= 6; $i++): ?>
                                <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1"
                                    id="code<?= $i ?>" name="code<?= $i ?>"
                                    class="input input-pill otp-box"
                                    data-otp-digit="<?= $i ?>" autocomplete="one-time-code"
                                    aria-label="Dígito <?= $i ?>">
                            <?php endfor; ?>
                        </div>
                        <p class="hint-otp">
                            🔐 El código llega a tu email (revisá la bandeja de entrada y el spam). Válido por 60 minutos.
                        </p>
                        <div class="button-row">
                            <button type="submit" class="button button-pill"
                                    style="padding: 14px 32px; font-weight: 800; font-size: 1rem; letter-spacing: 0.3px;">
                                ✅ Validar Código y Activar Cuenta
                            </button>
                        </div>
                    </form>

                    <form method="post" style="margin-top: 24px;">
                        <input type="hidden" name="action" value="resend">
                        <input type="hidden" name="email" value="<?= htmlspecialchars($email) ?>">
                        <div style="text-align: center;">
                            <p style="color: var(--muted); font-size: 0.92rem; margin: 0 0 10px;">
                                ¿No llegó el código? Revisá SPAM / Promociones o reenvíalo.
                            </p>
                            <button type="submit" class="btn-secondary-link">
                                🔁 Reenviar Código a <?= htmlspecialchars($email) ?>
                            </button>
                        </div>
                    </form>

                <?php endif; ?>

                <div class="auth-footer">
                    <a href="register.php">Volver al registro</a> · <a href="login.php">Ir al login</a>
                </div>
                <div style="text-align: center; margin-top: 15px;">
                    <a href="index.php" style="color: var(--muted); text-decoration: none; font-size: 0.9rem;">← Volver al inicio</a>
                </div>
            </section>
        </div>
    </main>

    <script>
    // Auto avance OTP 6 digitos + pegado completo desde el portapapeles
    (function () {
        const inputs = Array.from(document.querySelectorAll('[data-otp-digit]'));
        if (!inputs.length) return;
        inputs.forEach((inp, idx) => {
            inp.addEventListener('input', (e) => {
                const v = e.target.value.replace(/\D/g, '');
                if (v.length > 1) {
                    // Pegado multilinea? Distribuimos
                    const arr = v.split('');
                    for (let j = 0; j < arr.length && (idx + j) < inputs.length; j++) {
                        inputs[idx + j].value = arr[j];
                    }
                    const next = inputs[Math.min(idx + arr.length, inputs.length - 1)];
                    next && next.focus();
                } else {
                    e.target.value = v;
                    if (v && idx < inputs.length - 1) {
                        inputs[idx + 1].focus();
                    }
                }
            });
            inp.addEventListener('keydown', (e) => {
                if (e.key === 'Backspace' && !e.target.value && idx > 0) {
                    inputs[idx - 1].focus();
                } else if (e.key === 'ArrowLeft' && idx > 0) {
                    inputs[idx - 1].focus();
                } else if (e.key === 'ArrowRight' && idx < inputs.length - 1) {
                    inputs[idx + 1].focus();
                }
            });
            inp.addEventListener('paste', (e) => {
                e.preventDefault();
                const data = (e.clipboardData || window.clipboardData).getData('text');
                const digits = (data || '').replace(/\D/g, '').slice(0, 6).split('');
                digits.forEach((d, i) => inputs[i] && (inputs[i].value = d));
                const focusIdx = Math.min(digits.length, inputs.length - 1);
                inputs[focusIdx].focus();
            });
        });
        if (inputs[0]) setTimeout(() => inputs[0].focus(), 120);

        // MODO DEV: código pre-cargado y botón auto-validar
        window.__DEBUG_OTP_CODE__ = <?= json_encode($debugCode ?? null) ?>;
        const fillOtp = function (code) {
            const arr = String(code || '').replace(/\D/g, '').slice(0, 6).split('');
            if (!arr.length) return;
            arr.forEach((d, i) => inputs[i] && (inputs[i].value = d));
            const lastIdx = Math.min(arr.length - 1, inputs.length - 1);
            inputs[lastIdx].focus();
        };
        if (window.__DEBUG_OTP_CODE__) fillOtp(window.__DEBUG_OTP_CODE__);
        const btn = document.getElementById('debug-autofill-btn');
        const formV = document.getElementById('verify-otp-form');
        if (btn && formV) {
            btn.addEventListener('click', function () {
                if (window.__DEBUG_OTP_CODE__) {
                    fillOtp(window.__DEBUG_OTP_CODE__);
                    setTimeout(() => formV.submit(), 450);
                }
            });
        }
    })();
    </script>
    <script src="assets/js/app.js?v=29"></script>
</body>

</html>
