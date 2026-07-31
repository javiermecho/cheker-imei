<?php

declare(strict_types=1);

session_start();

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/src/helpers/imei.php';
require_once __DIR__ . '/src/helpers/session_history.php';
require_once __DIR__ . '/src/repositories/tac_repository.php';

$config = appConfig();
$historyLimit = (int) ($config['app']['history_limit'] ?? 50);

$rawImei = '';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $genParam = isset($_GET['gen']) ? trim((string) $_GET['gen']) : '';
    $baseParam = isset($_GET['base']) ? trim((string) $_GET['base']) : '';
    $modeParam = isset($_GET['mode']) ? trim((string) $_GET['mode']) : 'random';
    if ($genParam !== '' && $baseParam !== '') {
        $baseClean = sanitizeImeiInput($baseParam);
        if (strlen($baseClean) >= 8) {
            $variant = generateVariantImei($baseClean, $modeParam);
            if ($variant !== null) {
                $rawImei = $variant;
            }
        }
    }
}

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
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawImei = $_POST['imei'] ?? '';
    $imei = sanitizeImeiInput((string) $rawImei);

    $result['submitted'] = true;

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
            $result['status'] = 'valid';
            $result['status_label'] = 'IMEI válido';
            $result['message'] = 'El IMEI es estructuralmente válido. Ahora se consulta la marca y modelo.';

            try {
                $device = findDeviceByTac(getPdo(), $result['tac']);

                if ($device !== null) {
                    $result['brand'] = $device['brand'];
                    $result['model'] = $device['model'];
                    $result['variant'] = $device['variant'];
                    $result['message'] = 'Encontramos una coincidencia para este TAC.';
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
    <title>Consulta IMEI</title>
    <meta name="description" content="Valida IMEI y consulta marca/modelo desde tu base de datos de TACs.">
    <link rel="stylesheet" href="assets/css/styles.css">
</head>

<body>
    <main class="page">
        <div class="container">
            <section class="card master-card">
                <div class="section-block">
                    <h2 class="card-title">Ingresar IMEI</h2>
                    <p class="form-lead">Usa un IMEI de 15 dígitos. El sistema filtra caracteres no numéricos y valida la longitud.</p>

                    <form method="post" action="" novalidate>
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
                        <a href="add_device.php">Agregar dispositivo</a>
                        <span class="dot-sep"></span>
                        <a href="import.php">Importar CSV</a>
                        <span class="dot-sep"></span>
                        <a href="browse.php">Explorar catálogo completo</a>
                        <span class="dot-sep"></span>
                        <a href="history.php">📋 Ver historial</a>
                    </p>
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

    <script src="assets/js/app.js"></script>
</body>

</html>