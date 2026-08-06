<?php

declare(strict_types=1);

session_start();

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/src/helpers/imei.php';
require_once __DIR__ . '/src/helpers/session_history.php';
require_once __DIR__ . '/src/helpers/phone_specs.php';
require_once __DIR__ . '/src/repositories/tac_repository.php';
require_once __DIR__ . '/src/helpers/auth.php';
require_once __DIR__ . '/src/helpers/query_limiter.php';

$config = appConfig();
$pdo = getPdo();
$historyLimit = (int) ($config['app']['history_limit'] ?? 50);

/* =========================================================
   MIGRACIÓN AUTOMÁTICA (solo corre una vez)
   • Agrega columna `role` a users si no existe
   • Promueve javier.mecho@gmail.com a ADMIN + PRO PERMANENTE
   • Datos extra usuario + OTP email verification
   • Password reset (código 6 dígitos + vencimiento)
   ========================================================= */
try {
    $schemaMigrated = false;

    $colCheck = $pdo->query("SHOW COLUMNS FROM users LIKE 'role'")->fetchAll();
    if (count($colCheck) === 0) {
        $pdo->exec(
            "ALTER TABLE users 
             ADD COLUMN role ENUM('user', 'admin') NOT NULL DEFAULT 'user' 
             AFTER password"
        );
        $schemaMigrated = true;
    }

    // === BLOQUE NUEVO: columnas datos extra usuario + OTP + PASSWORD RESET ===
    $extendedCols = [
        'nombre'                       => "ADD COLUMN nombre VARCHAR(80) DEFAULT NULL AFTER password",
        'apellido'                     => "ADD COLUMN apellido VARCHAR(80) DEFAULT NULL AFTER nombre",
        'celular'                      => "ADD COLUMN celular VARCHAR(40) DEFAULT NULL AFTER apellido",
        'pais'                         => "ADD COLUMN pais VARCHAR(60) DEFAULT NULL AFTER celular",
        'ciudad'                       => "ADD COLUMN ciudad VARCHAR(80) DEFAULT NULL AFTER pais",
        'telefono'                     => "ADD COLUMN telefono VARCHAR(40) DEFAULT NULL AFTER ciudad",
        'email_verified'               => "ADD COLUMN email_verified TINYINT(1) DEFAULT 0 AFTER subscription_expires_at",
        'verification_code'            => "ADD COLUMN verification_code VARCHAR(6) DEFAULT NULL AFTER email_verified",
        'verification_code_expires_at' => "ADD COLUMN verification_code_expires_at DATETIME DEFAULT NULL AFTER verification_code",
        'password_reset_code'          => "ADD COLUMN password_reset_code VARCHAR(6) DEFAULT NULL AFTER verification_code_expires_at",
        'password_reset_expires_at'    => "ADD COLUMN password_reset_expires_at DATETIME DEFAULT NULL AFTER password_reset_code",
    ];
    foreach ($extendedCols as $colName => $alterSql) {
        $colCheck = $pdo->query("SHOW COLUMNS FROM users LIKE '$colName'")->fetchAll();
        if (count($colCheck) === 0) {
            $pdo->exec("ALTER TABLE users $alterSql");
            $schemaMigrated = true;
        }
    }

    // NO BLOQUEAR USUARIOS ANTERIORES: los marcamos verificados por defecto
    $pdo->exec("UPDATE IGNORE users SET email_verified = 1 WHERE email_verified = 0");
    // === FIN BLOQUE NUEVO ===

    $promoteEmails = ['javier.mecho@gmail.com'];
    foreach ($promoteEmails as $email) {
        $stmtU = $pdo->prepare('SELECT id, role, is_subscribed FROM users WHERE email = :email LIMIT 1');
        $stmtU->execute(['email' => $email]);
        $u = $stmtU->fetch();
        if ($u && (($u['role'] ?? 'user') !== 'admin' || !$u['is_subscribed'])) {
            $stmtUp = $pdo->prepare(
                'UPDATE users 
                 SET role = :role, is_subscribed = :is_sub, subscription_expires_at = :exp 
                 WHERE id = :id LIMIT 1'
            );
            $stmtUp->execute([
                'role' => 'admin',
                'is_sub' => 1,
                'exp' => null,
                'id' => $u['id']
            ]);
            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
            if (isset($_SESSION['user_id']) && (int)$_SESSION['user_id'] === (int)$u['id']) {
                $_SESSION['user_role'] = 'admin';
            }
        }
    }
} catch (Throwable $e) {
}
// Fin migración automática

$rawImei = '';
$activeTab = 'imei';
$brands = getAllBrands($pdo);

$result = [
    'submitted' => false,
    'status' => 'idle',
    'status_label' => 'Esperando consulta',
    'message' => 'Ingresa un IMEI de 15 dígitos para validar su estructura y consultar el TAC.',
    'error' => null,
    'is_valid_imei' => false,
    'tac' => null,
    'brand' => null,
    'model' => null,
    'variant' => null,
    'analyzer' => null,
    'phone_specs' => null,
];

$limitStatus = checkQueryLimit($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$limitStatus['can_query']) {
        $plan = $limitStatus['plan'] ?? 'anonimo';
        if ($plan === 'anonimo') {
            $msgLimit = '2 consultas por día (modo sin registro). <a href="register.php">Regístrate GRATIS</a> y desbloqueas 3 consultas más (total 5) o suscríbete a PREMIUM para ILIMITADAS.';
        } else {
            $msgLimit = '5 consultas por día (plan BASIC gratuito). <a href="subscribe.php">Pásate a PREMIUM</a> para consultas ILIMITADAS + beneficios.';
        }
        $result['submitted'] = true;
        $result['status'] = 'invalid';
        $result['status_label'] = 'Límite diario alcanzado';
        $result['message'] = 'Has alcanzado tu límite diario: ' . $msgLimit;
    } else {
        $result['submitted'] = true;

        if (isset($_POST['tab']) && $_POST['tab'] === 'model') {
            $activeTab = 'model';
            $brand = $_POST['brand'] ?? '';
            $model = $_POST['model'] ?? '';
            $variant = $_POST['variant'] ?? '';
            $tac = $_POST['tac'] ?? '';

            if ($brand !== '' && $model !== '' && $variant !== '') {
                $device = findDeviceByFullMatch($pdo, $brand, $model, $variant);
                if ($device !== null) {
                    $result['status'] = 'valid';
                    $result['status_label'] = 'Modelo encontrado';
                    $result['tac'] = $device['tac'];
                    $result['brand'] = $device['brand'];
                    $result['model'] = $device['model'];
                    $result['variant'] = $device['variant'];
                    $result['phone_specs'] = findPhoneSpecs($device['brand'], $device['model']);
                    $result['message'] = 'Información cargada correctamente para el modelo seleccionado.';

                    // For the model tab, we can't use analyzeImei without a full IMEI. 
                    // We'll simulate a dummy IMEI for the analyzer if needed, or just set components.
                    $result['analyzer'] = [
                        'tac8' => substr($device['tac'], 0, 8),
                        'fac2' => '00',
                        'snr6' => '000000',
                        'sp1' => '0'
                    ];
                }
            }
            // Contamos la consulta siempre que intenten buscar por modelo
            incrementQueryCount($pdo);
        } else {
            $rawImei = $_POST['imei'] ?? '';
            $imei = sanitizeImeiInput((string) $rawImei);

            if ($imei === '') {
                $result['status'] = 'invalid';
                $result['status_label'] = 'IMEI inválido';
                $result['message'] = 'Ingresa un IMEI para poder realizar la consulta.';
            } elseif (!imeiContainsOnlyDigits($imei)) {
                $result['status'] = 'invalid';
                $result['status_label'] = 'IMEI inválido';
                $result['message'] = 'El IMEI debe contener solo números, sin letras ni símbolos.';
            } elseif (!imeiHasValidLength($imei)) {
                $result['status'] = 'invalid';
                $result['status_label'] = 'IMEI inválido';
                $result['message'] = 'El IMEI debe tener exactamente 15 dígitos.';
            } else {
                $result['tac'] = extractTac($imei);
                $result['is_valid_imei'] = isValidImei($imei);

                if (!$result['is_valid_imei']) {
                    $result['status'] = 'invalid';
                    $result['status_label'] = 'IMEI inválido';
                    $result['message'] = 'El IMEI no supera la validación con el algoritmo de Luhn.';
                } else {
                    // Si el IMEI es válido, contamos la consulta
                    incrementQueryCount($pdo);

                    $result['status'] = 'valid';
                    $result['status_label'] = 'IMEI válido';
                    $result['message'] = 'El IMEI es estructuralmente válido. Ahora se consulta la marca y modelo.';

                    try {
                        $device = findDeviceByTac($pdo, $result['tac']);

                        if ($device !== null) {
                            $result['brand'] = $device['brand'];
                            $result['model'] = $device['model'];
                            $result['variant'] = $device['variant'];
                            $result['message'] = 'Encontramos una coincidencia para este TAC.';
                            $result['phone_specs'] = findPhoneSpecs($device['brand'], $device['model']);
                        } else {
                            $result['message'] = 'El IMEI es válido, pero no encontramos información de este dispositivo en la base de datos. ¡Puedes agregarlo manualmente!';
                        }
                    } catch (PDOException $exception) {
                        $result['status'] = 'error';
                        $result['status_label'] = 'Consulta incompleta';
                        $result['error'] = 'No fue posible consultar la base de datos en este momento.';
                        $result['message'] = 'El IMEI es válido, pero la búsqueda no pudo completarse.';

                        if (!empty($config['app']['debug'])) {
                            $result['error'] .= ' Detalle: ' . $exception->getMessage();
                        }
                    }
                }

                if ($result['tac'] !== null) {
                    $result['analyzer'] = analyzeImei($imei, $result['brand'], $result['model']);
                }
            }

            addSearchHistory(
                [
                    'imei_masked' => $imei !== '' ? maskImei($imei) : 'Sin dato',
                    'status' => $result['status_label'],
                    'tac' => $result['tac'] ?? '-',
                    'brand' => $result['brand'] ?? '-',
                    'model' => $result['model'] ?? '-',
                    'searched_at' => date('d/m/Y H:i'),
                ],
                $historyLimit
            );

            $rawImei = $imei;
        }

        // Actualizar límite después de la consulta
        $limitStatus = checkQueryLimit($pdo);
    }
}

$historyItems = getSearchHistory();
$badgeClass = $result['status'] === 'valid'
    ? 'valid'
    : ($result['status'] === 'error' ? 'error' : ($result['status'] === 'idle' ? 'neutral' : 'invalid'));
$tacValue = $result['tac'] ?? ($result['submitted'] ? 'No disponible' : 'Pendiente');
$brandValue = $result['brand'] ?? ($result['submitted'] ? 'Sin coincidencia' : 'Pendiente');
$modelValue = $result['model'] ?? ($result['submitted'] ? 'Sin coincidencia' : 'Pendiente');
$variantValue = $result['variant'] ?? ($result['submitted'] ? 'No informada' : 'Pendiente');
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FULLCELUS · Consulta IMEI y Modelos</title>
    <meta name="description" content="FULLCELUS - Valida IMEI, consulta marca, modelo y ficha técnica desde tu base de datos de TACs. Genera variantes de teléfonos y accede a la base PRO.">
    <link rel="stylesheet" href="assets/css/styles.css?v=26">
    <script>
        // Script preventivo para evitar el "flash" blanco en modo oscuro
        (function () {
            try {
                var t = localStorage.getItem('theme') || 'light';
                document.documentElement.setAttribute('data-theme', t);
            } catch (e) {
                document.documentElement.setAttribute('data-theme', 'light');
            }
        })();
    </script>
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
                <?php if (isLoggedIn()): ?>
                    <?php
                    $currentUid = (int)getCurrentUserId();
                    $isAdminUser = isAdmin($pdo, $currentUid);
                    $isSubscribedUser = isSubscribed($pdo, $currentUid);
                    ?>
                    <span class="user-info">Hola, <strong><?= escape($_SESSION['user_email']) ?></strong></span>
                    <?php if ($isAdminUser): ?>
                        <a href="admin.php" class="nav-link nav-link-admin" title="Panel de administración"
                            style="background: rgba(71,85,105,0.07); border: 1px solid rgba(71,85,105,0.2); color: #475569; font-weight: 600; padding: 7px 14px; border-radius: 10px; font-size: 0.86rem; letter-spacing: 0.2px; box-shadow:none !important; text-decoration:none; display:inline-flex; align-items:center; gap: 6px;">
                            <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 20h9"/>
                                <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/>
                            </svg>
                            Admin
                        </a>
                        <span class="limit-info limit-info-unlimited" style="background: rgba(15,95,140,0.05); border: 1px solid rgba(15,95,140,0.15); color: #475569; padding: 7px 14px; border-radius: 10px; font-size: 0.86rem;">Consultas <strong style="color: var(--primary-strong); font-weight: 700; letter-spacing: 0; margin-left: 2px;">ilimitadas</strong></span>
                    <?php elseif ($isSubscribedUser): ?>
                        <span class="badge badge-pill badge-basic"
                            style="background: rgba(99,102,241,0.08); border: 1px solid rgba(99,102,241,0.2); color: #4338ca; font-weight: 600; padding: 7px 14px; border-radius: 10px; font-size: 0.86rem;">
                            PRO
                        </span>
                        <span class="limit-info limit-info-unlimited" style="background: rgba(15,95,140,0.05); border: 1px solid rgba(15,95,140,0.15); color: #475569; padding: 7px 14px; border-radius: 10px; font-size: 0.86rem;">Consultas <strong style="color: var(--primary-strong); font-weight: 700; letter-spacing: 0; margin-left: 2px;">ilimitadas</strong></span>
                    <?php else: ?>
                        <span class="limit-info">Consultas hoy: <strong><?= 3 - $limitStatus['remaining'] ?>/3</strong></span>
                        <a href="subscribe.php" class="btn-subscribe"
                            style="background:rgba(15,95,140,0.10); color:var(--primary-strong); border:1px solid rgba(15,95,140,0.22); padding:7px 14px; border-radius:10px; font-weight:700; font-size:0.88rem; box-shadow:none !important;">
                            ⚡ Subir a PRO
                        </a>
                    <?php endif; ?>
                    <a href="logout.php" class="nav-link">Cerrar sesión</a>
                <?php else: ?>
                    <span class="limit-info">Consultas hoy: <strong><?= 3 - $limitStatus['remaining'] ?>/3</strong></span>
                    <a href="login.php" class="nav-link">Iniciar sesión</a>
                    <a href="register.php" class="nav-link btn-register">Registrarse</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main class="page">
        <div class="container">
            <div class="tabs-nav">
                <button type="button" class="tab-btn <?= $activeTab === 'imei' ? 'active' : '' ?>" data-tab="imei">
                    BUSCAR<br>POR IMEI
                </button>
                <button type="button" class="tab-btn <?= $activeTab === 'model' ? 'active' : '' ?>" data-tab="model">
                    BUSCAR<br>POR MODELO
                </button>
            </div>

            <section class="card master-card">
                <div class="tab-content <?= $activeTab === 'imei' ? 'active' : '' ?>" id="tab-imei">
                    <div class="section-block">
                        <p class="form-lead">Usa un IMEI de 15 dígitos. El sistema filtra caracteres no numéricos y valida la longitud.</p>

                        <form method="post" action="" data-main-form novalidate>
                            <input type="hidden" name="tab" value="imei">
                            <label class="field-label" for="imei">
                                <span class="field-label-text">IMEI</span>
                                <span class="field-help" data-imei-counter>0/15</span>
                            </label>

                            <div class="input-row">
                                <input
                                    class="input input-pill"
                                    id="imei"
                                    name="imei"
                                    type="text"
                                    inputmode="numeric"
                                    autocomplete="off"
                                    maxlength="15"
                                    placeholder="Ej: 352099109876543"
                                    value="<?= escape($rawImei); ?>"
                                    data-imei-input
                                    required>
                                <button class="button button-pill" type="submit">Consultar</button>
                            </div>

                            <p class="microcopy">La consulta usa los primeros 8 dígitos del IMEI (TAC) para buscar la información.</p>
                        </form>

                        <p class="quick-links">
                            <?php if (isLoggedIn()): ?>
                                <?php
                                $currentUid = (int)getCurrentUserId();
                                $isAdminUser = isAdmin($pdo, $currentUid);
                                ?>
                                <?php if ($isAdminUser): ?>
                                    <a href="add_device.php">Agregar dispositivo</a>
                                    <span class="dot-sep"></span>
                                    <a href="import.php">Importar CSV</a>
                                    <span class="dot-sep"></span>
                                    <a href="browse.php">Explorar catálogo completo</a>
                                    <span class="dot-sep"></span>
                                <?php endif; ?>
                            <?php endif; ?>
                            <a href="history.php">📋 Ver historial</a>
                        </p>
                    </div>
                </div>

                <div class="tab-content <?= $activeTab === 'model' ? 'active' : '' ?>" id="tab-model">
                    <div class="section-block">
                        <p class="form-lead">Escribe la marca, modelo o variante del teléfono para buscar y ver sus características y TAC.</p>

                        <form method="post" action="" id="form-model-search">
                            <input type="hidden" name="tab" value="model">
                            <input type="hidden" name="brand" data-hidden-brand value="<?= isset($_POST['brand']) ? escape($_POST['brand']) : '' ?>">
                            <input type="hidden" name="model" data-hidden-model value="<?= isset($_POST['model']) ? escape($_POST['model']) : '' ?>">
                            <input type="hidden" name="variant" data-hidden-variant value="<?= isset($_POST['variant']) ? escape($_POST['variant']) : '' ?>">
                            <input type="hidden" name="tac" data-hidden-tac value="<?= isset($_POST['tac']) ? escape($_POST['tac']) : '' ?>">

                            <div class="typeahead-wrapper" data-typeahead-wrapper>
                                <label class="field-label">
                                    <span class="field-label-text">Buscar dispositivo</span>
                                    <span class="field-help">🔍 Escribe para filtrar</span>
                                </label>
                                <div class="typeahead-input-wrap">
                                    <input
                                        type="text"
                                        id="modelSearchInput"
                                        class="input input-pill typeahead-input"
                                        autocomplete="off"
                                        placeholder="Ej: iPhone 15 Pro, Samsung Galaxy S24, Xiaomi Redmi..."
                                        value="<?php
                                                if (isset($_POST['brand']) && isset($_POST['model']) && isset($_POST['variant'])) {
                                                    echo escape(trim($_POST['brand'] . ' ' . $_POST['model'] . ' ' . $_POST['variant']));
                                                }
                                                ?>"
                                        data-typeahead-input>
                                    <span class="typeahead-spinner" data-typeahead-spinner></span>
                                </div>
                                <div class="typeahead-dropdown" data-typeahead-dropdown>
                                </div>
                            </div>

                            <div class="model-gen-row" data-model-gen-container style="<?= isset($_POST['variant']) ? 'display: flex;' : 'display: none;' ?>">
                                <div class="model-components">
                                    <div class="mini-box"><span class="box-label">TAC</span><span class="box-val" data-val-tac><?= $result['analyzer']['tac8'] ?? '—' ?></span></div>
                                    <div class="mini-box"><span class="box-label">FAC</span><span class="box-val" data-val-fac><?= $result['analyzer']['fac2'] ?? '—' ?></span></div>
                                    <div class="mini-box"><span class="box-label">SNR</span><span class="box-val" data-val-snr><?= $result['analyzer']['snr6'] ?? '—' ?></span></div>
                                    <div class="mini-box"><span class="box-label">SP</span><span class="box-val" data-val-sp><?= $result['analyzer']['sp1'] ?? '—' ?></span></div>
                                </div>

                                <div class="gen-action-group">
                                    <button type="button" class="chip chip-btn" data-btn-gen-model-imei>SN Aleatorio</button>
                                    <div class="gen-result-pill">
                                        <span class="gen-imei" data-model-gen-result>—</span>
                                        <button type="button" class="copy-btn" data-copy-btn title="Copiar IMEI">
                                            📋
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="section-divider"></div>

                <div class="section-block result-block" aria-live="polite">
                    <div class="result-top">
                        <div class="result-top-left">
                            <h2 class="card-title">Resultado</h2>
                            <span class="badge badge-pill <?= escape($badgeClass); ?>"><?= escape($result['status_label']); ?></span>
                        </div>
                        <div class="chips-row">
                            <?php if ($result['analyzer'] !== null): ?>
                                <div class="chip">
                                    <span class="chip-label">TAC</span>
                                    <span class="chip-value"><?= escape($result['analyzer']['tac8']); ?></span>
                                </div>
                                <div class="chip">
                                    <span class="chip-label">FAC</span>
                                    <span class="chip-value"><?= escape($result['analyzer']['fac2']); ?></span>
                                </div>
                                <div class="chip">
                                    <span class="chip-label">SNR</span>
                                    <span class="chip-value"><?= escape($result['analyzer']['snr6']); ?></span>
                                </div>
                                <div class="chip">
                                    <span class="chip-label">SP</span>
                                    <span class="chip-value"><?= escape($result['analyzer']['sp1']); ?></span>
                                </div>
                            <?php else: ?>
                                <div class="chip chip-muted"><span class="chip-label">TAC</span><span class="chip-value">—</span></div>
                                <div class="chip chip-muted"><span class="chip-label">FAC</span><span class="chip-value">—</span></div>
                                <div class="chip chip-muted"><span class="chip-label">SNR</span><span class="chip-value">—</span></div>
                                <div class="chip chip-muted"><span class="chip-label">SP</span><span class="chip-value">—</span></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <p class="status-message"><?= escape($result['message']); ?></p>

                    <?php if ($result['error'] !== null): ?>
                        <div class="notice"><?= escape($result['error']); ?></div>
                    <?php endif; ?>

                    <div class="specs-row">
                        <div class="spec-card">
                            <span class="spec-label">Marca</span>
                            <span class="spec-value"><?= escape($brandValue); ?></span>
                        </div>
                        <div class="spec-card">
                            <span class="spec-label">Modelo</span>
                            <span class="spec-value"><?= escape($modelValue); ?></span>
                        </div>
                        <div class="spec-card">
                            <span class="spec-label">Variante</span>
                            <span class="spec-value"><?= escape($variantValue); ?></span>
                        </div>
                    </div>

                    <?php if ($result['submitted']): ?>
                        <?php $specs = $result['phone_specs']; ?>
                        <?php if ($specs !== null): ?>
                            <section class="phone-specs-card" aria-label="Ficha técnica del teléfono">
                                <div class="phone-specs-header">
                                    <?php if (!empty($specs['image_url'])): ?>
                                        <div class="phone-specs-thumb">
                                            <img src="<?= escape($specs['image_url']); ?>" alt="<?= escape($specs['name']); ?>" loading="lazy" referrerpolicy="no-referrer" onerror="this.style.display='none'">
                                        </div>
                                    <?php endif; ?>
                                    <div class="phone-specs-head-main">
                                        <div class="phone-specs-title-row">
                                            <h3 class="phone-specs-title">📱 Ficha técnica</h3>
                                            <?php if (!empty($specs['expert_rating']) && $specs['expert_rating'] !== 'N/A'): ?>
                                                <span class="phone-specs-expert-badge">⭐ <?= escape($specs['expert_rating']); ?> Expertos</span>
                                            <?php endif; ?>
                                        </div>
                                        <p class="phone-specs-name"><?= escape($specs['name']); ?></p>

                                        <div class="phone-specs-meta">
                                            <?php if (!empty($specs['release_date'])): ?>
                                                <span class="phone-specs-meta-item">🗓️ <?= escape(str_replace('Release Date:', '', $specs['release_date'])); ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($specs['price']) && $specs['price'] !== 'N/A'): ?>
                                                <span class="phone-specs-meta-item">💸 <?= escape($specs['price']); ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($specs['antutu_score']) && $specs['antutu_score'] !== 'N/A'): ?>
                                                <span class="phone-specs-meta-item">⚡ <?= escape($specs['antutu_score']); ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($specs['awards']) && $specs['awards'] !== 'N/A'): ?>
                                                <span class="phone-specs-meta-item">🏆 <?= escape($specs['awards']); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>

                                <?php
                                $chipProc = !empty($specs['processor']) ? detectProcessorBrand($specs['processor']) : null;
                                $chipDisp = !empty($specs['display'])   ? detectDisplayType($specs['display'])   : null;
                                ?>

                                <div class="phone-specs-groups">
                                    <?php
                                    $groups = [
                                        [
                                            'icon' => '🖥️',
                                            'title' => 'Pantalla',
                                            'items' => [
                                                !empty($specs['display']) ? ['Display', $specs['display']] : null,
                                            ],
                                        ],
                                        [
                                            'icon' => '🛠️',
                                            'title' => 'Hardware',
                                            'items' => [
                                                !empty($specs['processor']) ? ['Procesador', $specs['processor']] : null,
                                                !empty($specs['ram_storage']) ? ['Memoria', $specs['ram_storage']] : null,
                                            ],
                                        ],
                                        [
                                            'icon' => '📷',
                                            'title' => 'Cámaras',
                                            'items' => [
                                                !empty($specs['rear_camera']) ? ['Trasera', $specs['rear_camera']] : null,
                                                !empty($specs['front_camera']) ? ['Frontal', $specs['front_camera']] : null,
                                            ],
                                        ],
                                        [
                                            'icon' => '🔋',
                                            'title' => 'Batería',
                                            'items' => [
                                                !empty($specs['battery']) ? ['Capacidad', $specs['battery']] : null,
                                            ],
                                        ],
                                        [
                                            'icon' => '🛒',
                                            'title' => 'Compra',
                                            'items' => [
                                                !empty($specs['store']) ? ['Tienda', $specs['store']] : null,
                                                !empty($specs['url']) ? ['Ficha 91mobiles', '<a href="' . escape($specs['url']) . '" target="_blank" rel="noopener">Abrir ficha ↗</a>'] : null,
                                            ],
                                        ],
                                    ];
                                    foreach ($groups as $g):
                                        $gItems = array_values(array_filter($g['items']));
                                        if (!$gItems) {
                                            continue;
                                        }
                                    ?>
                                        <div class="spec-group">
                                            <div class="spec-group-title"><span><?= $g['icon']; ?></span>
                                                <h4><?= $g['title']; ?></h4>
                                            </div>
                                            <div class="spec-group-list">
                                                <?php foreach ($gItems as $item): ?>
                                                    <div class="spec-row-item">
                                                        <span class="spec-row-label"><?= escape($item[0]); ?></span>
                                                        <span class="spec-row-value"><?= $item[1]; ?></span>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>

                                    <?php if ($chipProc !== null || $chipDisp !== null): ?>
                                        <div class="spec-group spec-group-empty">
                                            <?php if ($chipProc !== null): ?>
                                                <span class="spec-chip spec-chip-proc spec-chip-<?= $chipProc['color']; ?>">
                                                    <span class="spec-chip-icon"><?= $chipProc['icon']; ?></span>
                                                    <span class="spec-chip-text"><?= escape($chipProc['label']); ?></span>
                                                </span>
                                            <?php endif; ?>
                                            <?php if ($chipDisp !== null): ?>
                                                <span class="spec-chip spec-chip-disp spec-chip-<?= $chipDisp['color']; ?>">
                                                    <span class="spec-chip-icon"><?= $chipDisp['icon']; ?></span>
                                                    <span class="spec-chip-text"><?= escape($chipDisp['label']); ?></span>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </section>
                        <?php elseif ($result['brand'] !== null && $result['model'] !== null): ?>
                            <section class="phone-specs-card phone-specs-empty">
                                <div class="empty-icon">ℹ️</div>
                                <h3 class="empty-title">Ficha técnica no disponible</h3>
                                <p class="empty-subtitle">No contamos con las especificaciones técnicas de <strong><?= escape($brandValue . ' ' . $modelValue); ?></strong> en el dataset actual.</p>
                            </section>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php if ($result['submitted'] && $result['is_valid_imei']): ?>
                        <?php
                        $seedTac8  = $result['analyzer']['tac8'] ?? null;
                        $seedValue = '';
                        if ($seedTac8 !== null) {
                            $seedValue = $seedTac8 . ($result['analyzer']['fac2'] ?? '00') . ($result['analyzer']['snr6'] ?? '000000');
                        } elseif ($result['tac'] !== null) {
                            $seedValue = $result['tac'] . '00000000';
                        }
                        ?>
                        <div class="gen-row gen-row-dashed gen-row-alt gen-row-responsive" data-gen-row>
                            <span class="gen-label-inline">¿Otro IMEI válido con este mismo modelo?</span>
                            <button type="button"
                                class="chip chip-btn chip-btn-micro"
                                data-gen-mode="random"
                                data-base-source="seed"
                                data-base-seed="<?= escape($seedValue); ?>"
                                title="Mismo TAC, serial aleatorio. No modifica tu IMEI.">
                                🎲 <span>Aleatorio</span>
                            </button>
                            <span class="generated-imei-text" data-gen-result>—</span>
                            <button type="button"
                                class="btn-micro-azul"
                                data-consult-generated
                                title="Consultar este IMEI">
                                Consultar
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </main>

    <script src="assets/js/app.js?v=26"></script>
</body>

</html>