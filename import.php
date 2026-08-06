<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/src/helpers/auth.php';

if (!isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$pdo = getPdo();
if (!isAdmin($pdo, (int)getCurrentUserId())) {
    http_response_code(403);
    die('<h1 style="font-family:Arial,sans-serif;margin:40px;">403 - Acceso denegado</h1><p style="font-family:Arial,sans-serif;margin:0 40px;">Necesitas permisos de administrador para acceder a esta sección. Volvé al <a href="index.php">Inicio</a>.</p>');
}

require_once __DIR__ . '/import_tacs_improved.php';

global $PRESETS;
$resultado = null;
$preview = null;
$rutaTemporal = null;
$presetSeleccionado = $_POST['preset'] ?? 'brand_tac_specs';
$error = null;

// Si hay archivo para previsualizar
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['csv_file']) && ($_FILES['csv_file']['error'] === UPLOAD_ERR_OK)) {
    $archivo = $_FILES['csv_file'];

    if (pathinfo($archivo['name'], PATHINFO_EXTENSION) !== 'csv') {
        $error = 'El archivo debe ser un CSV (.csv)';
    } else {
        $rutaTemporal = __DIR__ . '/database/_temp_preview_' . uniqid() . '.csv';
        move_uploaded_file($archivo['tmp_name'], $rutaTemporal);
        $preview = previewCSV($rutaTemporal, 8);

        // Detectar columnas automáticamente
        if (!empty($preview) && isset($preview[0])) {
            $detectado = detectarColumnas($preview[0]);
        }
    }
}

// Si el usuario confirmó la importación
if (isset($_POST['confirmar_importacion']) && isset($_POST['archivo_temp'])) {
    $rutaTemporal = $_POST['archivo_temp'];

    if (!file_exists($rutaTemporal)) {
        $error = 'Archivo temporal no encontrado. Vuelve a subirlo.';
    } else {
        $presetKey = $_POST['preset'] ?? 'brand_tac_specs';
        $preset = $PRESETS[$presetKey] ?? $PRESETS['brand_tac_specs'];

        $saltarFilas = (int)($_POST['saltar_filas'] ?? 1);

        // Si el usuario personalizó columnas, usarlas
        if (isset($_POST['col_tac'])) {
            $mapeoCustom = [
                'tac' => (int)($_POST['col_tac'] ?? 0),
                'brand' => (int)($_POST['col_brand'] ?? 1),
                'model' => (int)($_POST['col_model'] ?? 2),
                'variant' => (int)($_POST['col_variant'] ?? 3),
                'specs' => isset($_POST['col_specs']) ? (int)$_POST['col_specs'] : null
            ];
            $modoCustom = (isset($_POST['usar_specs']) && $_POST['usar_specs'] === '1') ? 'specs' : 'normal';
            $resultado = importarCSV($rutaTemporal, $mapeoCustom, $saltarFilas, $modoCustom);
        } else {
            $resultado = importarCSV($rutaTemporal, $preset['mapeo'], $saltarFilas, $preset['modo']);
        }

        // Limpiar archivo temporal
        @unlink($rutaTemporal);
        $rutaTemporal = null;
    }
}

// Obtener estadísticas de la BD
$pdo = getPdo();
$totalDispositivos = $pdo->query('SELECT COUNT(*) FROM device_tac_catalog')->fetchColumn();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Importar TACs</title>
    <link rel="stylesheet" href="assets/css/styles.css">
    <style>
        .stats { background: #f0f9ff; padding: 20px; border-radius: 8px; margin-bottom: 20px; }
        .stat-number { font-size: 32px; font-weight: bold; color: #0066cc; }
        .success { color: green; }
        .error { color: red; background: #ffe9e9; padding: 10px; border-radius: 4px; }
        .warning { color: #ff9500; }
        .info { background: #e9f4ff; padding: 10px; border-radius: 4px; margin: 10px 0; }
        .result-box { border: 1px solid #ddd; padding: 15px; border-radius: 8px; margin: 15px 0; }
        table.preview { width: 100%; border-collapse: collapse; margin: 15px 0; font-size: 13px; }
        table.preview th, table.preview td { padding: 8px; text-align: left; border: 1px solid #ddd; }
        table.preview th { background: #0066cc; color: white; }
        table.preview tr:nth-child(even) td { background: #f8f8f8; }
        .preset-card { border: 2px solid #ddd; padding: 12px; margin: 8px 0; border-radius: 8px; cursor: pointer; }
        .preset-card.active { border-color: #0066cc; background: #f0f9ff; }
        .col-config { display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; }
        .btn-2 { display: inline-block; padding: 10px 20px; background: #888; color: white; border-radius: 6px; text-decoration: none; margin-right: 10px; }
    </style>
</head>
<body>
    <main class="page">
        <div class="container">
            <section class="hero">
                <span class="eyebrow">Admin</span>
                <h1>Importar Base de Datos de TACs</h1>
                <p class="lead">Sube archivos CSV para ampliar tu base de datos de dispositivos.</p>
            </section>

            <div class="stats">
                <p class="stat-number"><?= number_format((int)$totalDispositivos, 0, ',', '.') ?></p>
                <p>Dispositivos en la base de datos</p>
            </div>

            <section class="card">
                <?php if (isset($error)): ?>
                    <p class="error"><?= htmlspecialchars($error) ?></p>
                <?php endif; ?>

                <?php if ($resultado): ?>
                    <div class="result-box">
                        <h3>✅ Importación completada</h3>
                        <ul>
                            <li class="success">✅ Exitosos: <?= $resultado['exitosos'] ?></li>
                            <li class="warning">⚠️ Saltados: <?= $resultado['saltados'] ?></li>
                            <li class="error">❌ Fallidos: <?= $resultado['fallidos'] ?></li>
                        </ul>
                        <?php if (!empty($resultado['errores'])): ?>
                            <details>
                                <summary>Ver errores (primeros 30)</summary>
                                <ul style="font-size: 14px;">
                                    <?php foreach (array_slice($resultado['errores'], 0, 30) as $err): ?>
                                        <li class="error"><?= htmlspecialchars($err) ?></li>
                                    <?php endforeach; ?>
                                    <?php if (count($resultado['errores']) > 30): ?>
                                        <li>... y <?= (count($resultado['errores']) - 30) ?> más</li>
                                    <?php endif; ?>
                                </ul>
                            </details>
                        <?php endif; ?>
                        <p><a class="btn-2" href="import.php">⬅️ Importar otro archivo</a>
                        <a class="button" style="text-decoration:none; display:inline-block;" href="index.php">Ir al buscador</a></p>
                    </div>
                <?php elseif ($preview && $rutaTemporal): ?>
                    <!-- MODO PREVIEW: ya subió el archivo, ahora configura columnas -->
                    <h2>Vista previa del CSV</h2>
                    <p class="info">Verifica cómo se leerán los datos y elige la configuración correcta.</p>

                    <table class="preview">
                        <thead>
                            <tr>
                                <th>Fila #</th>
                                <?php foreach (array_keys($preview[0]) as $i): ?>
                                    <th>Columna <?= $i ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($preview as $idx => $fila): ?>
                                <tr>
                                    <td><?= $idx === 0 ? 'Encabezado' : $idx ?></td>
                                    <?php foreach ($fila as $celda): ?>
                                        <td><?= htmlspecialchars((string)$celda) ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <form method="post">
                        <h3>Elige un preset</h3>
                        <?php foreach ($PRESETS as $key => $preset): ?>
                            <label class="preset-card">
                                <input type="radio" name="preset" value="<?= $key ?>" <?= $presetSeleccionado === $key ? 'checked' : '' ?>>
                                <strong><?= htmlspecialchars($preset['nombre']) ?></strong>
                                <div style="font-size: 13px; color: #666; margin-left: 20px;">
                                    Modo: <?= $preset['modo'] === 'specs' ? 'SPECS (divide automáticamente)' : 'Columnas separadas' ?>
                                </div>
                            </label>
                        <?php endforeach; ?>

                        <h3>Configuración de columnas (si necesitas personalizar)</h3>
                        <div class="col-config">
                            <div>
                                <label class="field-label" for="col_tac">Columna TAC</label>
                                <input class="input" type="number" name="col_tac" id="col_tac" value="<?= $PRESETS[$presetSeleccionado]['mapeo']['tac'] ?>" min="0">
                            </div>
                            <div>
                                <label class="field-label" for="col_brand">Columna Marca</label>
                                <input class="input" type="number" name="col_brand" id="col_brand" value="<?= $PRESETS[$presetSeleccionado]['mapeo']['brand'] ?>" min="0">
                            </div>
                            <div>
                                <label class="field-label" for="col_model">Columna Modelo</label>
                                <input class="input" type="number" name="col_model" id="col_model" value="<?= $PRESETS[$presetSeleccionado]['mapeo']['model'] ?? 2 ?>" min="0">
                            </div>
                            <div>
                                <label class="field-label" for="col_variant">Columna Variante</label>
                                <input class="input" type="number" name="col_variant" id="col_variant" value="<?= $PRESETS[$presetSeleccionado]['mapeo']['variant'] ?? 3 ?>" min="0">
                            </div>
                            <div>
                                <label class="field-label" for="col_specs">Columna SPECS (si hay una sola combinada)</label>
                                <input class="input" type="number" name="col_specs" id="col_specs" value="<?= $PRESETS[$presetSeleccionado]['mapeo']['specs'] ?? '' ?>">
                            </div>
                            <div style="display: flex; align-items: end; padding-bottom: 8px;">
                                <label><input type="checkbox" name="usar_specs" value="1" <?= $PRESETS[$presetSeleccionado]['modo'] === 'specs' ? 'checked' : '' ?>> Usar modo SPECS (divide en modelo + variante)</label>
                            </div>
                        </div>

                        <div style="margin-top: 20px;">
                            <label class="field-label" for="saltar_filas">Saltar filas iniciales</label>
                            <input class="input" type="number" name="saltar_filas" id="saltar_filas" value="1" min="0">
                            <p class="microcopy">Normalmente 1 para saltar los encabezados</p>
                        </div>

                        <input type="hidden" name="archivo_temp" value="<?= htmlspecialchars($rutaTemporal) ?>">
                        <p style="margin-top: 25px;">
                            <button class="button" type="submit" name="confirmar_importacion">✅ Confirmar y empezar importación</button>
                            <a class="btn-2" href="import.php">Cancelar</a>
                        </p>
                    </form>

                <?php else: ?>
                    <!-- MODO INICIAL: subir archivo -->
                    <h2>Paso 1: Subir archivo CSV</h2>
                    <p class="hint">El CSV debe tener TAC (8 dígitos), Marca y Modelo.</p>

                    <div class="info">
                        💡 <strong>Formatos soportados:</strong>
                        <ul style="margin: 5px 0 0 20px;">
                            <li><strong>Brand, TAC, SPECS:</strong> Tu formato Xiaomi (ej: "XIAOMI REDMI NOTE 14S, Xiaomi 2502FRA65G, Global Model, 2025")</li>
                            <li><strong>TAC, Manufacturer, Model, HW-Type:</strong> Formato GitHub</li>
                            <li><strong>Columnas personalizadas:</strong> Configúralas manualmente</li>
                        </ul>
                    </div>

                    <form method="post" enctype="multipart/form-data">
                        <label class="field-label" for="csv_file">Archivo CSV</label>
                        <input class="input" type="file" name="csv_file" id="csv_file" accept=".csv" required>
                        <button class="button" type="submit" style="margin-top: 15px;">Previsualizar →</button>
                    </form>
                <?php endif; ?>

                <p style="margin-top: 30px;">
                    <a href="index.php">← Volver a la consulta</a>
                </p>
            </section>
        </div>
    </main>
</body>
</html>
