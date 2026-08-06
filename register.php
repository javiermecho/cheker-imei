<?php

declare(strict_types=1);

// 🩺 GLOBAL TRY/CATCH: en vez de pantalla blanca HTTP ERROR 500,
// mostramos el error REAL para debuggear rápido en producción.
// Sacar esto cuando todo sea 100% estable.
set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) return;
    throw new ErrorException($message, 0, $severity, $file, $line);
});

register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        if (headers_sent()) {
            echo '<div style="margin:24px; padding:18px 20px; border-radius:14px; background:#fef2f2; border:2px solid #ef4444; color:#7f1d1d; font-family:Arial,system-ui,sans-serif;">
                <div style="font-weight:900; font-size:1rem; margin-bottom:8px;">❌ Error fatal (PHP shutdown)</div>
                <div style="font-family:Consolas,monospace; background:white; padding:10px 12px; border-radius:8px; white-space:pre-wrap; word-break:break-word;">'
                . htmlspecialchars($err['message']) . "\n\nFile: " . htmlspecialchars($err['file']) . " · Linea: " . (int)$err['line'] .
                '</div></div>';
        } else {
            header($_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1', true, 200);
            header('Content-Type: text/html; charset=UTF-8');
            echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Error</title></head>
            <body style="background:#f8fafc; margin:0; padding:24px;">
            <div style="max-width:760px; margin:0 auto; padding:18px 20px; border-radius:14px; background:#fef2f2; border:2px solid #ef4444; color:#7f1d1d; font-family:Arial,system-ui,sans-serif;">
                <div style="font-weight:900; font-size:1.1rem; margin-bottom:8px;">❌ Error fatal en registro</div>
                <div style="font-family:Consolas,monospace; background:white; padding:10px 12px; border-radius:8px; white-space:pre-wrap; word-break:break-word;">'
                . htmlspecialchars($err['message']) . "\n\nFile: " . htmlspecialchars($err['file']) . " · Linea: " . (int)$err['line'] .
                '</div>
                <div style="margin-top:14px;"><a href="register.php" style="display:inline-block; background:#0f5f8c; color:white; padding:8px 16px; border-radius:999px; text-decoration:none; font-weight:700;">← Volver a registro</a></div>
            </div></body></html>';
        }
    }
});

session_start();

// ============================================================
//  DOUBLE REQUIRE SAFE: asegura que cargue config aunque esté
//  desincronizado el cache de PHP OPCache en Hostinger.
// ============================================================
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/src/helpers/auth.php';
require_once __DIR__ . '/src/helpers/auth.php';

// ============================================================
//  FALLBACK INLINE: isDevEnvironment() por si el config.php en
//  Hostinger es VIEJO y no tiene la funcion definida.
//  (Asi no dependemos de que hayan subido config.php actualizado).
// ============================================================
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

// Helper mb_strlen SAFE (Hostinger a veces no tiene mbstring)
if (!function_exists('safe_mb_strlen')) {
    function safe_mb_strlen(?string $s): int
    {
        $s = (string)$s;
        if (function_exists('mb_strlen')) {
            return mb_strlen($s, 'UTF-8');
        }
        return strlen($s);
    }
}
if (!function_exists('safe_mb_trim')) {
    function safe_mb_trim(?string $s): string
    {
        return trim((string)$s);
    }
}

if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$error = null;
$success = null;
$redirectUrl = null;
$defaults = [
    'email' => $_POST['email'] ?? '',
    'nombre' => $_POST['nombre'] ?? '',
    'apellido' => $_POST['apellido'] ?? '',
    'celular' => $_POST['celular'] ?? '',
    'pais' => $_POST['pais'] ?? '',
    'ciudad' => $_POST['ciudad'] ?? '',
    'telefono' => $_POST['telefono'] ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        $email = trim($defaults['email']);

        $nombreOk = safe_mb_strlen(safe_mb_trim($defaults['nombre'])) >= 2;
        $apellidoOk = safe_mb_strlen(safe_mb_trim($defaults['apellido'])) >= 2;
        $paisOk = safe_mb_strlen(safe_mb_trim($defaults['pais'])) >= 2;
        $ciudadOk = safe_mb_strlen(safe_mb_trim($defaults['ciudad'])) >= 2;
        $celClean = function_exists('preg_replace')
            ? preg_replace('/[^\d]/', '', (string)$defaults['celular'] ?? '')
            : str_replace(['+', '-', ' ', '(', ')', '.', ','], '', (string)$defaults['celular'] ?? '');
        $celOk = safe_mb_strlen((string)$celClean) >= 7;

        if ($password !== $confirm) {
            $error = 'Las contraseñas no coinciden.';
        } elseif (strlen($password) < 6) {
            $error = 'La contraseña debe tener al menos 6 caracteres.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Por favor, ingresá un email válido.';
        } elseif (!$nombreOk) {
            $error = 'Ingresá tu Nombre (mínimo 2 letras).';
        } elseif (!$apellidoOk) {
            $error = 'Ingresá tu Apellido (mínimo 2 letras).';
        } elseif (!$paisOk) {
            $error = 'Ingresá tu País.';
        } elseif (!$ciudadOk) {
            $error = 'Ingresá tu Ciudad.';
        } elseif (!$celOk) {
            $error = 'Ingresá un número de Celular válido (mínimo 7 dígitos).';
        } else {
            $result = registerUserExtended(getPdo(), $_POST + ['email' => $email, 'password' => $password]);
            if (!empty($result['success'])) {
                $success = $result['message'] ?? 'Registro exitoso.';
                $redirectUrl = 'verify_email.php?email=' . urlencode($email);
                // MODO DEV: inyectamos el debug_code en la URL si existe
                $debugCodeForUrl = null;
                if (isDevEnvironment() && !empty($result['debug_code'])) {
                    $debugCodeForUrl = (string)$result['debug_code'];
                }
                if ($debugCodeForUrl && !str_contains($redirectUrl, 'debug_code=')) {
                    $redirectUrl .= '&debug_code=' . urlencode($debugCodeForUrl);
                }
                // Guardamos un flash para que verify_email lo muestre arriba
                if (!empty($success)) {
                    if (session_status() === PHP_SESSION_NONE) session_start();
                    $_SESSION['flash_register_success'] = $success;
                }
                // ============================================================
                //  🚩 REDIRECCIÓN IRROMPIBLE TRIPLE (no depende de headers)
                //  Capa 1: PHP header('Location') con ob_flush/exit
                //  Capa 2: META HTTP-EQUIV refresh 0 seg
                //  Capa 3: window.location.replace() JS + fallback location.href
                //  Capa 4: Botón VISIBLE grande para click manual
                // ============================================================
                if (!headers_sent()) {
                    if (ob_get_length()) @ob_clean();
                    header('Location: ' . $redirectUrl, true, 302);
                    // Enviamos payload de contingencia por si el proxy se come el 302
                    echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8">'
                        .'<meta http-equiv="refresh" content="0; url='.htmlspecialchars($redirectUrl).'">'
                        .'<title>Redirigiendo...</title></head>'
                        .'<body style="margin:0; padding:40px; background:#f0f9ff; font-family:Arial,sans-serif;">'
                        .'<div style="max-width:520px; margin:0 auto; padding:26px 28px; border-radius:18px; background:white; border:2px solid #0ea5e9; box-shadow:0 10px 30px rgba(14,165,233,.15);">'
                        .'<h2 style="margin:0 0 10px; color:#075985;">✅ Cuenta creada · Redirigiendo...</h2>'
                        .'<p style="margin:0 0 18px; color:#0f172a;">Si no te redirige automáticamente en 3 segundos, clickea el botón:</p>'
                        .'<p style="text-align:center;"><a href="'.htmlspecialchars($redirectUrl).'" style="display:inline-block; background:linear-gradient(135deg,#0f5f8c,#0ea5e9); color:white; padding:12px 26px; border-radius:999px; text-decoration:none; font-weight:800;">➡️ Ingresar código de verificación</a></p>'
                        .'</div></body>'
                        .'<script>try{window.location.replace('.json_encode($redirectUrl).');}catch(e){location.href='.json_encode($redirectUrl).';}</script>'
                        .'</html>';
                    exit;
                }
                // HEADERS YA ENVIADOS (BOM / cache / output previo):
                // Interrumpimos el render del formulario y mostramos solo el redirect
                $GLOBALS['REGISTER_REDIRECT_URL'] = $redirectUrl;
                $GLOBALS['REGISTER_REDIRECT_SUCCESS'] = $success;
            } else {
                $error = $result['message'] ?? 'El email ya está registrado o hubo un error.';
            }
        }
    } catch (Throwable $e) {
        $error = 'Error interno al crear la cuenta: ' . $e->getMessage()
            . ' (File: ' . basename($e->getFile()) . ' · Linea: ' . $e->getLine() . ')';
    }
}
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FULLCELUS · Crear Cuenta</title>
    <?php
    // ===== FALLBACK HEAD: si register.php YA envió headers y no pudo salir antes,
    // inyectamos META refresh INMEDIATO + redirect JS EN EL HEAD.
    if (!empty($GLOBALS['REGISTER_REDIRECT_URL'])):
        $r = (string)$GLOBALS['REGISTER_REDIRECT_URL'];
    ?>
    <meta http-equiv="refresh" content="0; url=<?= htmlspecialchars($r) ?>">
    <script>
        (function () {
            try { window.location.replace(<?= json_encode($r) ?>); }
            catch (e) { location.href = <?= json_encode($r) ?>; }
        })();
    </script>
    <?php endif; ?>
    <link rel="stylesheet" href="assets/css/styles.css?v=28">
    <script>
        (function () {
            try { var t = localStorage.getItem('theme') || 'light'; document.documentElement.setAttribute('data-theme', t); }
            catch (e) { document.documentElement.setAttribute('data-theme', 'light'); }
        })();
    </script>
    <style>
        .auth-container {
            max-width: 760px;
            margin: 40px auto 60px;
        }
        .auth-footer {
            text-align: center;
            margin-top: 20px;
            color: var(--muted);
        }
        .auth-footer a {
            color: var(--primary);
            text-decoration: none;
            font-weight: bold;
        }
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
        .form-grid-2 {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px 20px;
            margin-bottom: 18px;
        }
        .form-grid-3 {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 18px 20px;
            margin-bottom: 18px;
        }
        .form-grid-1 {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px 20px;
            margin-bottom: 10px;
        }
        .section-step-title {
            font-size: 0.9rem;
            font-weight: 800;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            color: var(--primary-strong);
            padding: 0 2px 8px;
            margin: 22px 0 12px;
            border-bottom: 2px solid var(--border-soft);
        }
        .notice-soft {
            background: rgba(15, 95, 140, 0.08);
            border: 1px solid rgba(15, 95, 140, 0.25);
            color: var(--primary-strong);
            padding: 14px 18px;
            border-radius: 12px;
            font-size: 0.92rem;
            line-height: 1.55;
            margin-bottom: 22px;
        }
        .badge-lock {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 0.75rem;
            font-weight: 800;
            color: #0f766e;
            background: #ccfbf1;
            border-radius: 999px;
            padding: 5px 12px;
            margin-left: 10px;
            vertical-align: middle;
        }
        [data-theme="dark"] .notice-soft {
            background: rgba(14, 165, 233, 0.12);
            border-color: rgba(14, 165, 233, 0.3);
            color: #e0f2fe;
        }
        [data-theme="dark"] .badge-lock {
            background: #083344;
            color: #a5f3fc;
        }
        @media (max-width: 720px) {
            .form-grid-2, .form-grid-3, .form-grid-1 {
                grid-template-columns: 1fr;
            }
            .auth-container { margin-top: 20px; }
        }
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
                <h2 class="card-title">Crear Cuenta <span class="badge-lock">🔒 VERIFICACIÓN OBLIGATORIA</span></h2>
                <p class="form-lead">Completá todos tus datos para poder activar tu cuenta (plan BASIC gratuito · 5 consultas/día).</p>

                <div class="notice-soft">
                    ✅ <strong>Pasos para activar tu cuenta:</strong> 1) Completá el formulario. ·
                    2) Te enviamos un <strong>código numérico de 6 dígitos</strong> a tu email (valida tu identidad). ·
                    3) Lo ingresás y listo: ya podés iniciar sesión y usar FULLCELUS.
                </div>

                <?php if ($error): ?>
                    <div class="notice" style="background: var(--danger); color: white; border: none; margin-bottom: 20px;">
                        <?= htmlspecialchars($error) ?>
                    </div>
                <?php endif; ?>

                <?php if ($success):
                    $debugCode = !empty($result['debug_code']) ? (string)$result['debug_code'] : null;
                    $isDev = isDevEnvironment();
                    if ($isDev && $debugCode && !str_contains($redirectUrl, 'debug_code=')) {
                        $redirectUrl .= '&debug_code=' . urlencode($debugCode);
                    }
                ?>
                    <div class="notice" style="background: var(--success); color: white; border: none; margin-bottom: 20px;">
                        <?= htmlspecialchars($success) ?>
                        <div style="margin-top: 12px;">
                            <a href="<?= $redirectUrl ?>"
                               style="display:inline-block; background: white; color: var(--success); padding: 10px 20px; border-radius: 999px; text-decoration: none; font-weight: 800;">
                                ➡️ Ingresar código de verificación
                            </a>
                        </div>
                        <?php if ($isDev && $debugCode): ?>
                        <div style="margin-top: 18px; padding: 16px 18px; background: rgba(253,224,71,0.18); border: 2px dashed #facc15; border-radius: 14px; color: #854d0e;">
                            <div style="font-weight: 900; font-size: 1rem; margin-bottom: 8px;">⚙️ MODO TESTING LOCAL (Entorno: DEV)</div>
                            <p style="margin: 4px 0 10px;">
                                En tu PC local <strong>no hay servidor SMTP de email</strong>, así que acá tenés el código OTP:
                            </p>
                            <div style="display: inline-block; background: white; padding: 10px 22px; border-radius: 12px; font-size: 2rem; font-weight: 900; letter-spacing: 10px; color: #15803d;">
                                <?= htmlspecialchars($debugCode) ?>
                            </div>
                            <p style="margin: 12px 0 0; font-size: 0.9rem;">
                                ➡️ Clickeá el botón de arriba <strong>"Ingresar código"</strong> → se rellena automáticamente.
                            </p>
                        </div>
                        <script>
                            setTimeout(() => {
                                window.location.href = '<?= $redirectUrl ?>';
                            }, 7000);
                        </script>
                        <?php else: ?>
                        <script>
                            setTimeout(() => {
                                window.location.href = '<?= $redirectUrl ?>';
                            }, 1500);
                        </script>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <form method="post" novalidate>

                        <div class="section-step-title">Paso 1 · Datos Personales</div>
                        <div class="form-grid-2">
                            <div>
                                <label class="field-label" for="nombre">Nombre *</label>
                                <input class="input input-pill" type="text" id="nombre" name="nombre" required
                                    value="<?= htmlspecialchars($defaults['nombre']) ?>"
                                    placeholder="Ej: Javier" maxlength="80" style="width:100%">
                            </div>
                            <div>
                                <label class="field-label" for="apellido">Apellido *</label>
                                <input class="input input-pill" type="text" id="apellido" name="apellido" required
                                    value="<?= htmlspecialchars($defaults['apellido']) ?>"
                                    placeholder="Ej: Mecho" maxlength="80" style="width:100%">
                            </div>
                        </div>

                        <div class="form-grid-2">
                            <div>
                                <label class="field-label" for="pais">País *</label>
                                <input class="input input-pill" type="text" id="pais" name="pais" required
                                    value="<?= htmlspecialchars($defaults['pais']) ?>"
                                    placeholder="Ej: Argentina" maxlength="60" style="width:100%">
                            </div>
                            <div>
                                <label class="field-label" for="ciudad">Ciudad *</label>
                                <input class="input input-pill" type="text" id="ciudad" name="ciudad" required
                                    value="<?= htmlspecialchars($defaults['ciudad']) ?>"
                                    placeholder="Ej: Buenos Aires" maxlength="80" style="width:100%">
                            </div>
                        </div>

                        <div class="section-step-title">Paso 2 · Contacto</div>
                        <div class="form-grid-2">
                            <div>
                                <label class="field-label" for="celular">Celular (WhatsApp) *</label>
                                <input class="input input-pill" type="tel" id="celular" name="celular" required
                                    value="<?= htmlspecialchars($defaults['celular']) ?>"
                                    placeholder="+54 9 11 1234 5678" maxlength="40" inputmode="tel" style="width:100%">
                            </div>
                            <div>
                                <label class="field-label" for="telefono">Teléfono Alternativo</label>
                                <input class="input input-pill" type="tel" id="telefono" name="telefono"
                                    value="<?= htmlspecialchars($defaults['telefono']) ?>"
                                    placeholder="Fijo o segundo número (opcional)" maxlength="40" inputmode="tel" style="width:100%">
                            </div>
                        </div>

                        <div>
                            <label class="field-label" for="email">Email *</label>
                            <input class="input input-pill" type="email" id="email" name="email" required
                                value="<?= htmlspecialchars($defaults['email']) ?>"
                                placeholder="tu@email.com · Recibirá tu código de verificación" maxlength="191" style="width:100%">
                        </div>

                        <div class="section-step-title">Paso 3 · Acceso</div>
                        <div class="form-grid-2" style="margin-bottom: 22px;">
                            <div>
                                <label class="field-label" for="password">Contraseña *</label>
                                <div class="password-wrap" style="position:relative; display:block; width:100%;">
                                    <input class="input input-pill" type="password" id="password" name="password" required
                                        placeholder="Mínimo 6 caracteres" minlength="6"
                                        style="width:100%; padding-right: 56px !important;">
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
                                <label class="field-label" for="confirm_password">Confirmar Contraseña *</label>
                                <div class="password-wrap" style="position:relative; display:block; width:100%;">
                                    <input class="input input-pill" type="password" id="confirm_password" name="confirm_password" required
                                        placeholder="Repite tu contraseña" minlength="6"
                                        style="width:100%; padding-right: 56px !important;">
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

                        <button class="button button-pill" type="submit"
                                style="width: 100%; font-size: 1.05rem; padding: 16px 24px; letter-spacing: 0.5px; font-weight: 800;">
                            📨 Crear Cuenta y Enviar Código de Verificación
                        </button>
                    </form>
                <?php endif; ?>

                <div class="auth-footer">
                    ¿Ya tienes cuenta? <a href="login.php">Inicia sesión</a>
                </div>
                <div style="text-align: center; margin-top: 15px;">
                    <a href="index.php" style="color: var(--muted); text-decoration: none; font-size: 0.9rem;">← Volver al inicio</a>
                </div>
            </section>
        </div>
    </main>
    <script src="assets/js/app.js?v=28"></script>
</body>

</html>
