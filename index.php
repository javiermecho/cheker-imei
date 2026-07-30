<?php

declare(strict_types=1);

session_start();

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/src/helpers/imei.php';
require_once __DIR__ . '/src/helpers/session_history.php';
require_once __DIR__ . '/src/repositories/tac_repository.php';

$config = appConfig();
$historyLimit = (int) ($config['app']['history_limit'] ?? 5);

$rawImei = '';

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
            <section class="hero">
                <span class="eyebrow">Consulta de TAC</span>
                <h1>Consulta Marca y Modelo por IMEI</h1>
                <p class="lead">
                    Valida el IMEI y consulta la marca y modelo usando tu base de datos de TACs.
                </p>
            </section>

            <section class="grid">
                <article class="card">
                    <h2>Ingresar IMEI</h2>
                    <p class="hint">Usa un IMEI de 15 dígitos. El sistema filtra caracteres no numéricos y valida la longitud.</p>

                    <form method="post" action="" novalidate>
                        <label class="field-label" for="imei">
                            <span>IMEI</span>
                            <span class="field-help" data-imei-counter>0/15</span>
                        </label>

                        <div class="input-row">
                            <input
                                class="input"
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
                            <button class="button" type="submit">Consultar</button>
                        </div>

                        <p class="microcopy">La consulta usa los primeros 8 dígitos del IMEI (TAC) para buscar la información.</p>
                    </form>
                    <p style="margin-top: 20px; display: flex; gap: 20px; flex-wrap: wrap;">
                        <a href="add_device.php">➕ Agregar dispositivo</a>
                        <a href="import.php">📥 Importar CSV</a>
                        <a href="browse.php">📂 Explorar catálogo completo</a>
                    </p>
                </article>

                <article class="card" aria-live="polite">
                    <div class="result-header">
                        <h2>Resultado</h2>
                        <span class="badge <?= escape($badgeClass); ?>"><?= escape($result['status_label']); ?></span>
                    </div>

                    <p class="status-message"><?= escape($result['message']); ?></p>

                    <?php if ($result['error'] !== null): ?>
                        <div class="notice"><?= escape($result['error']); ?></div>
                    <?php endif; ?>

                    <div class="result-grid">
                        <div class="data-item">
                            <span class="data-label">TAC</span>
                            <span class="data-value"><?= escape($tacValue); ?></span>
                        </div>

                        <div class="data-item">
                            <span class="data-label">Marca</span>
                            <span class="data-value"><?= escape($brandValue); ?></span>
                        </div>

                        <div class="data-item">
                            <span class="data-label">Modelo</span>
                            <span class="data-value"><?= escape($modelValue); ?></span>
                        </div>

                        <?php if ($variantValue && $variantValue !== 'No informada' && $variantValue !== 'Pendiente'): ?>
                            <div class="data-item">
                                <span class="data-label">Variante</span>
                                <span class="data-value"><?= escape($variantValue); ?></span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <p class="legend">
                        Consejo: si no hay coincidencias, puedes usar <a href="browse.php">Explorar catálogo</a> para buscar por marca/modelo o agregar el dispositivo manualmente.
                    </p>
                </article>
            </section>

            <section class="card">
                <h3>Historial reciente</h3>
                <p class="hint">Se guarda en la sesión del navegador y no requiere una tabla adicional.</p>

                <?php if ($historyItems === []): ?>
                    <p class="status-message">Todavía no hay búsquedas en esta sesión.</p>
                <?php else: ?>
                    <div class="history-list">
                        <?php foreach ($historyItems as $item): ?>
                            <article class="history-item">
                                <div class="history-top">
                                    <span class="history-title"><?= escape($item['imei_masked']); ?></span>
                                    <span class="history-time"><?= escape($item['searched_at']); ?></span>
                                </div>
                                <div class="history-meta">
                                    <span>Estado: <?= escape($item['status']); ?></span>
                                    <span>TAC: <?= escape($item['tac']); ?></span>
                                    <span><?= escape($item['brand']); ?> / <?= escape($item['model']); ?></span>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </main>

    <script src="assets/js/app.js"></script>
</body>

</html>
