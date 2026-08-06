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
$notice = null;
$debugCode = null;
$email = trim((string)($_GET['email'] ?? $_POST['email'] ?? ''));

if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $error = 'Email inválido. Volvé a Recuperar contraseña.';
}

$pdo = getPdo();

// Reenviar código
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'resend' && $email !== '') {
    $r = generatePasswordResetCode($pdo, $email);
    if (!empty($r['success'])) {
        $notice = 'Código reenviado. Si tu email está registrado, va a llegar en breve. Revisá SPAM / Promociones.';
        if (isDevEnvironment() && !empty($r['debug_code'])) {
            $debugCode = (string)$r['debug_code'];
        }
    } else {
        $error = $r['message'] ?? 'Error al reenviar código.';
    }
}

// Actualizar contraseña
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reset' && $email !== '') {
    $password = (string)($_POST['password'] ?? '');
    $confirm  = (string)($_POST['confirm_password'] ?? '');

    $code = implode('', array_map(function ($i) {
        return trim((string)($_POST['code' . $i] ?? ''));
    }, range(1, 6)));

    if (strlen($code) !== 6 || !ctype_digit($code)) {
        $error = 'Ingresá los 6 dígitos del código de recuperación.';
    } elseif (strlen($password) < 6) {
        $error = 'La contraseña nueva debe tener al menos 6 caracteres.';
    } elseif ($password !== $confirm) {
        $error = 'Las contraseñas no coinciden.';
    } else {
        $verify = verifyPasswordResetCode($pdo, $email, $code);
        if (empty($verify['success'])) {
            $error = $verify['message'] ?? 'Código inválido.';
        } else {
            $upd = updateUserPassword($pdo, (int)($verify['user_id'] ?? 0), $password);
            if (!empty($upd['success'])) {
                $success = $upd['message'] ?? 'Contraseña actualizada.';
            } else {
                $error = $upd['message'] ?? 'No se pudo actualizar la contraseña.';
            }
        }
    }
}

// Cargar DEV debug code de GET o DB si es modo dev
if ($email !== '' && isDevEnvironment() && $success === null && $error === null) {
    $getDebug = trim((string)($_GET['debug_code'] ?? ''));
    if (strlen($getDebug) === 6 && ctype_digit($getDebug)) {
        $debugCode = $getDebug;
    } else {
        $u = getUserByEmail($pdo, $email);
        if ($u && !empty($u['password_reset_code']) && ctype_digit((string)$u['password_reset_code']) && strlen((string)$u['password_reset_code']) === 6) {
            if ($u['password_reset_expires_at'] === null || strtotime((string)$u['password_reset_expires_at']) >= time()) {
                $debugCode = (string)$u['password_reset_code'];
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FULLCELUS · Restablecer contraseña</title>
    <link rel="stylesheet" href="assets/css/styles.css?v=26">
    <script>
        (function () {
            try { var t = localStorage.getItem('theme') || 'light'; document.documentElement.setAttribute('data-theme', t); }
            catch (e) { document.documentElement.setAttribute('data-theme', 'light'); }
        })();
    </script>
    <style>
        .auth-container { max-width: 620px; margin: 40px auto 60px; }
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
        .otp-wrapper {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 12px;
            margin: 8px 0 10px;
            flex-wrap: wrap;
        }
        .otp-box {
            width: 54px !important;
            height: 66px !important;
            font-size: 1.85rem !important;
            font-weight: 900 !important;
            text-align: center !important;
            padding: 0 !important;
            border-radius: 14px !important;
            border: 2px solid var(--border-soft) !important;
            background: var(--bg-soft) !important;
            color: var(--text-strong) !important;
        }
        .otp-box:focus {
            outline: none !important;
            border-color: var(--primary) !important;
            box-shadow: 0 0 0 4px rgba(15, 95, 140, 0.12) !important;
            background: var(--card-bg) !important;
        }
        .email-box-display {
            text-align: center;
            padding: 14px 18px;
            background: var(--bg-soft);
            border-radius: 14px;
            margin: 14px 0 22px;
            border: 1px dashed var(--border-soft);
        }
        .email-box-display strong {
            color: var(--primary-strong);
            font-size: 1.05rem;
            letter-spacing: 0.3px;
        }
        .section-title-inline {
            font-weight: 800;
            color: var(--text-strong);
            margin: 22px 0 10px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 1rem;
        }
        .section-title-inline .num {
            display: inline-flex; align-items:center; justify-content:center;
            width: 30px; height: 30px; border-radius: 999px;
            background: linear-gradient(135deg, #0f5f8c, #0ea5e9);
            color: white; font-size: 0.9rem; font-weight: 900;
        }
        .form-grid-2 {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px 20px;
        }
        @media (max-width: 720px) {
            .form-grid-2 { grid-template-columns: 1fr; }
        }
        .hint-otp {
            text-align: center;
            color: var(--muted);
            font-size: 0.9rem;
            margin-top: 4px;
            margin-bottom: 18px;
            line-height: 1.6;
        }
        .button-row {
            display: flex;
            justify-content: center;
            gap: 14px;
            flex-wrap: wrap;
            margin-top: 10px;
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
                <h2 class="card-title" style="text-align:center;">
                    <span style="font-size: 2.2rem;">🔑</span><br>
                    Restablecer contraseña
                </h2>
                <p style="text-align:center; color:var(--muted); margin-top:-8px; margin-bottom:14px; line-height:1.6;">
                    Ingresá el código de 6 dígitos que te enviamos, luego definí tu nueva contraseña.
                </p>

                <?php if ($email !== ''): ?>
                    <div class="email-box-display">
                        Cuenta: <strong><?= htmlspecialchars($email) ?></strong>
                    </div>
                <?php endif; ?>

                <?php if ($notice): ?>
                    <div class="notice" style="background: rgba(15, 95, 140, 0.14); color: var(--primary-strong); border: 1px solid var(--primary); margin-bottom: 18px; text-align: left;">
                        <?= htmlspecialchars($notice) ?>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="notice" style="background: var(--danger); color: white; border: none; margin-bottom: 18px; text-align: left;">
                        <?= htmlspecialchars($error) ?>
                    </div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="notice" style="background: var(--success); color: white; border: none; margin-bottom: 18px; text-align: left;">
                        <?= htmlspecialchars($success) ?>
                        <div style="margin-top: 14px;">
                            <a href="login.php"
                               style="display:inline-block; background: white; color: var(--success); padding: 10px 24px; border-radius: 999px; text-decoration: none; font-weight: 800;">
                                ➡️ Ir a Iniciar Sesión
                            </a>
                            <a href="index.php"
                               style="display:inline-block; background: rgba(255,255,255,.15); color: white; margin-left: 10px; padding: 10px 20px; border-radius: 999px; text-decoration: none; font-weight: 700;">
                                Volver al inicio
                            </a>
                        </div>
                    </div>
                <?php elseif ($email !== ''): ?>

                    <?php
                        $isDev = isDevEnvironment();
                        if ($isDev && $debugCode):
                    ?>
                    <div style="margin-bottom: 18px; padding: 14px 18px; background: rgba(253,224,71,0.18); border: 2px dashed #facc15; border-radius: 14px; color: #854d0e; text-align:left;">
                        <div style="font-weight: 900; font-size: 0.98rem; margin-bottom: 6px;">⚙️ MODO TESTING LOCAL (DEV)</div>
                        <p style="margin: 4px 0 10px; font-size: 0.92rem;">
                            Tu código OTP de recuperación directo de la DB:
                        </p>
                        <div style="display: flex; align-items: center; gap: 14px; flex-wrap: wrap;">
                            <div id="debug-otp-code-display" style="background: white; padding: 8px 18px; border-radius: 12px; font-size: 1.8rem; font-weight: 900; letter-spacing: 8px; color: #15803d;">
                                <?= htmlspecialchars($debugCode) ?>
                            </div>
                            <button type="button" id="debug-autofill-btn"
                                    style="padding: 10px 20px; border-radius: 999px; background: linear-gradient(135deg,#0f5f8c,#0ea5e9); color: white; font-weight: 800; border: none; cursor: pointer;">
                                ✨ Auto-llenar código
                            </button>
                        </div>
                    </div>
                    <?php endif; ?>

                    <form method="post" novalidate id="reset-pwd-form">
                        <input type="hidden" name="action" value="reset">
                        <input type="hidden" name="email" value="<?= htmlspecialchars($email) ?>">

                        <div class="section-title-inline">
                            <span class="num">1</span>
                            <span>Código de 6 dígitos</span>
                        </div>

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
                            🔐 Revisá tu correo (incluido spam). El código es válido por 60 minutos.
                        </p>

                        <div class="section-title-inline">
                            <span class="num">2</span>
                            <span>Nueva contraseña</span>
                        </div>

                        <div class="form-grid-2" style="margin-bottom: 18px;">
                            <div>
                                <label class="field-label" for="password">Contraseña nueva *</label>
                                <div class="password-wrap" style="position:relative; display:block; width:100%;">
                                    <input class="input input-pill" type="password" id="password" name="password" required
                                        placeholder="Mínimo 6 caracteres" minlength="6" style="width:100%; padding-right:56px !important;">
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
                                                if (isHidden) { svgShow.style.display = 'none'; svgHide.style.display = 'inline-block'; }
                                                else { svgShow.style.display = 'inline-block'; svgHide.style.display = 'none'; }
                                            }
                                            btn.setAttribute('aria-label', isHidden ? 'Ocultar contraseña' : 'Mostrar contraseña');
                                            btn.setAttribute('title', isHidden ? 'Ocultar contraseña' : 'Mostrar contraseña');
                                            try { input.focus(); var pos = (input.value || '').length; if (typeof input.setSelectionRange === 'function') input.setSelectionRange(pos, pos); } catch(e){}
                                        })(this);"
                                        style="position:absolute; right:6px; top:50%; transform:translateY(-50%); width:38px; height:38px; border:none; border-radius:999px; background:transparent; color:#94a3b8; display:inline-flex; align-items:center; justify-content:center; cursor:pointer; padding:0; z-index:10; -webkit-appearance:none; appearance:none; line-height:1; opacity:0.85;">
                                        <svg class="eye-svg-show" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:inline-block;">
                                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                            <circle cx="12" cy="12" r="3"/>
                                        </svg>
                                        <svg class="eye-svg-hide" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:none;">
                                            <path d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a20.36 20.36 0 0 1 5.06-5.94"/>
                                            <path d="M9.9 4.24A10.94 10.94 0 0 1 12 4c7 0 11 8 11 8a20.3 20.3 0 0 1-3.16 4.19"/>
                                            <path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/>
                                            <line x1="1" y1="1" x2="23" y2="23"/>
                                        </svg>
                                    </button>
                                </div>
                            </div>
                            <div>
                                <label class="field-label" for="confirm_password">Confirmar nueva contraseña *</label>
                                <div class="password-wrap" style="position:relative; display:block; width:100%;">
                                    <input class="input input-pill" type="password" id="confirm_password" name="confirm_password" required
                                        placeholder="Repite la contraseña nueva" minlength="6" style="width:100%; padding-right:56px !important;">
                                    <button type="button" class="password-eye-btn" aria-label="Mostrar contraseña"
                                        data-eye-target="confirm_password"
                                        onclick="(function(btn) {
                                            var input = document.getElementById(btn.getAttribute('data-eye-target'));
                                            if (!input) return;
                                            var isHidden = input.type === 'password';
                                            input.type = isHidden ? 'text' : 'password';
                                            var svgShow = btn.querySelector('.eye-svg-show');
                                            var svgHide = btn.querySelector('.eye-svg-hide');
                                            if (svgShow && svgHide) {
                                                if (isHidden) { svgShow.style.display = 'none'; svgHide.style.display = 'inline-block'; }
                                                else { svgShow.style.display = 'inline-block'; svgHide.style.display = 'none'; }
                                            }
                                            btn.setAttribute('aria-label', isHidden ? 'Ocultar contraseña' : 'Mostrar contraseña');
                                            btn.setAttribute('title', isHidden ? 'Ocultar contraseña' : 'Mostrar contraseña');
                                            try { input.focus(); var pos = (input.value || '').length; if (typeof input.setSelectionRange === 'function') input.setSelectionRange(pos, pos); } catch(e){}
                                        })(this);"
                                        style="position:absolute; right:6px; top:50%; transform:translateY(-50%); width:38px; height:38px; border:none; border-radius:999px; background:transparent; color:#94a3b8; display:inline-flex; align-items:center; justify-content:center; cursor:pointer; padding:0; z-index:10; -webkit-appearance:none; appearance:none; line-height:1; opacity:0.85;">
                                        <svg class="eye-svg-show" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:inline-block;">
                                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                            <circle cx="12" cy="12" r="3"/>
                                        </svg>
                                        <svg class="eye-svg-hide" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:none;">
                                            <path d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a20.36 20.36 0 0 1 5.06-5.94"/>
                                            <path d="M9.9 4.24A10.94 10.94 0 0 1 12 4c7 0 11 8 11 8a20.3 20.3 0 0 1-3.16 4.19"/>
                                            <path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/>
                                            <line x1="1" y1="1" x2="23" y2="23"/>
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="button-row">
                            <button type="submit" class="button button-pill"
                                    style="padding: 14px 32px; font-weight: 800; font-size: 1rem; letter-spacing: 0.3px;">
                                🔐 Actualizar contraseña
                            </button>
                        </div>
                    </form>

                    <form method="post" style="margin-top: 26px;">
                        <input type="hidden" name="action" value="resend">
                        <input type="hidden" name="email" value="<?= htmlspecialchars($email) ?>">
                        <div style="text-align:center;">
                            <p style="color: var(--muted); font-size: 0.92rem; margin: 0 0 10px;">
                                ¿No llegó el código? Revisá SPAM / Promociones o generá uno nuevo.
                            </p>
                            <button type="submit" class="btn-secondary-link">
                                🔁 Generar un código nuevo para <?= htmlspecialchars($email) ?>
                            </button>
                        </div>
                    </form>
                <?php endif; ?>

                <div class="auth-footer">
                    <a href="login.php">← Volver al inicio de sesión</a> ·
                    <a href="register.php">Registrarme</a> ·
                    <a href="forgot_password.php">Volver a Recuperar</a>
                </div>
                <div style="text-align:center; margin-top: 12px;">
                    <a href="index.php" style="color: var(--muted); text-decoration: none; font-size: 0.9rem;">← Volver al inicio</a>
                </div>
            </section>
        </div>
    </main>

    <script>
    (function () {
        // Auto avance OTP 6 digitos + paste
        const inputs = Array.from(document.querySelectorAll('[data-otp-digit]'));
        if (inputs.length) {
            inputs.forEach((inp, idx) => {
                inp.addEventListener('input', (e) => {
                    const v = e.target.value.replace(/\D/g, '');
                    if (v.length > 1) {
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
            setTimeout(() => inputs[0].focus(), 120);
        }

        // DEV: prellenar con debug code
        window.__DEBUG_OTP_CODE__ = <?= json_encode($debugCode ?? null) ?>;
        const fillOtp = function (code) {
            const arr = String(code || '').replace(/\D/g, '').slice(0, 6).split('');
            if (!arr.length || !inputs.length) return;
            arr.forEach((d, i) => inputs[i] && (inputs[i].value = d));
            const lastIdx = Math.min(arr.length - 1, inputs.length - 1);
            inputs[lastIdx].focus();
        };
        if (window.__DEBUG_OTP_CODE__) fillOtp(window.__DEBUG_OTP_CODE__);
        const btn = document.getElementById('debug-autofill-btn');
        if (btn) {
            btn.addEventListener('click', function () {
                if (window.__DEBUG_OTP_CODE__) {
                    fillOtp(window.__DEBUG_OTP_CODE__);
                    const p = document.getElementById('password');
                    if (p) setTimeout(() => p.focus(), 180);
                }
            });
        }
    })();
    </script>
    <script src="assets/js/app.js?v=26"></script>
</body>
</html>
