<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';

/**
 * Divide una columna SPECS (ej: "XIAOMI REDMI NOTE 14S, Xiaomi 2502FRA65G, Global Model, 2025")
 * en modelo (primer elemento) y variante (el resto concatenado)
 */
function dividirSpecs(string $specs): array
{
    $partes = array_map('trim', explode(',', $specs));
    $model = $partes[0] ?? '';
    unset($partes[0]);
    $variant = implode(' | ', array_filter($partes));
    return ['model' => $model, 'variant' => $variant];
}

/**
 * Detecta automáticamente las columnas de un CSV a partir de la fila de encabezados
 */
function detectarColumnas(array $encabezados): ?array
{
    $columnas = array_map(function ($v) {
        return strtolower(trim((string)$v));
    }, $encabezados);

    $mapa = [
        'tac' => null,
        'brand' => null,
        'model' => null,
        'variant' => null,
        'specs' => null
    ];

    foreach ($columnas as $idx => $nombre) {
        if (str_contains($nombre, 'tac')) $mapa['tac'] = $idx;
        if (str_contains($nombre, 'brand') || str_contains($nombre, 'manufacturer') || str_contains($nombre, 'marca')) $mapa['brand'] = $idx;
        if (str_contains($nombre, 'model') && !str_contains($nombre, 'modelo') || $nombre === 'model') $mapa['model'] = $idx;
        if (str_contains($nombre, 'variant') || str_contains($nombre, 'hw-type') || str_contains($nombre, 'variante')) $mapa['variant'] = $idx;
        if (str_contains($nombre, 'specs') || str_contains($nombre, 'description')) $mapa['specs'] = $idx;
    }

    // Si encontramos al menos TAC y una forma de nombre, usamos el mapeo
    if ($mapa['tac'] !== null && $mapa['brand'] !== null && ($mapa['model'] !== null || $mapa['specs'] !== null)) {
        return $mapa;
    }

    return null;
}

/**
 * Importa TACs desde un archivo CSV
 */
function importarCSV(string $rutaArchivo, array $mapeoColumnas, int $saltarFilas = 1, string $modo = 'normal'): array
{
    $resultado = [
        'exitosos' => 0,
        'fallidos' => 0,
        'saltados' => 0,
        'errores' => [],
        'preview' => []
    ];

    if (!file_exists($rutaArchivo)) {
        $resultado['errores'][] = "Archivo no encontrado: $rutaArchivo";
        return $resultado;
    }

    $archivo = fopen($rutaArchivo, 'r');
    if ($archivo === false) {
        $resultado['errores'][] = "No se pudo abrir el archivo: $rutaArchivo";
        return $resultado;
    }

    $pdo = getPdo();
    $sql = 'INSERT INTO device_tac_catalog (tac, brand, model, variant)
            VALUES (:tac, :brand, :model, :variant)
            ON DUPLICATE KEY UPDATE
                brand = VALUES(brand),
                model = VALUES(model),
                variant = VALUES(variant)';
    $stmt = $pdo->prepare($sql);

    $filaNumero = 0;

    while (($datos = fgetcsv($archivo, 0, ',', '"', '"')) !== false) {
        $filaNumero++;

        // Guardar preview de las primeras filas
        if ($filaNumero <= 6) {
            $resultado['preview'][] = $datos;
        }

        // Saltar filas iniciales (ej: encabezados)
        if ($filaNumero <= $saltarFilas) {
            $resultado['saltados']++;
            continue;
        }

        // Si estamos en modo specs: Brand, TAC, SPECS -> SPECS = "MODELO, variante, mas cosas"
        if ($modo === 'specs' && isset($mapeoColumnas['specs']) && $mapeoColumnas['specs'] !== null) {
            $tac = trim((string)($datos[$mapeoColumnas['tac']] ?? ''));
            $brand = trim((string)($datos[$mapeoColumnas['brand']] ?? ''));
            $specs = trim((string)($datos[$mapeoColumnas['specs']] ?? ''));
            $dividido = dividirSpecs($specs);
            $model = $dividido['model'];
            $variant = $dividido['variant'];
        } else {
            // Modo normal: columnas separadas
            $tac = trim((string)($datos[$mapeoColumnas['tac']] ?? ''));
            $brand = trim((string)($datos[$mapeoColumnas['brand']] ?? ''));
            $model = trim((string)($datos[$mapeoColumnas['model']] ?? ''));
            $variant = trim((string)($datos[$mapeoColumnas['variant']] ?? ''));
        }

        // Validar TAC
        if (strlen($tac) !== 8 || !ctype_digit($tac)) {
            $resultado['fallidos']++;
            if (count($resultado['errores']) < 50) {
                $tacDbg = substr($tac, 0, 15);
                $resultado['errores'][] = "Fila $filaNumero: TAC inválido ($tacDbg)";
            }
            continue;
        }

        if (empty($brand) || empty($model)) {
            $resultado['fallidos']++;
            if (count($resultado['errores']) < 50) {
                $resultado['errores'][] = "Fila $filaNumero: Marca/Modelo vacío";
            }
            continue;
        }

        // Limpiar datos
        $brand = mb_convert_case($brand, MB_CASE_TITLE, 'UTF-8');
        $model = trim($model);

        try {
            $stmt->execute([
                ':tac' => $tac,
                ':brand' => $brand,
                ':model' => $model,
                ':variant' => $variant
            ]);
            $resultado['exitosos']++;
        } catch (PDOException $e) {
            $resultado['fallidos']++;
            if (count($resultado['errores']) < 50) {
                $resultado['errores'][] = "Fila $filaNumero: Error BD - " . $e->getMessage();
            }
        }
    }

    fclose($archivo);
    return $resultado;
}

/**
 * Lee las primeras N filas de un CSV para previsualizar
 */
function previewCSV(string $rutaArchivo, int $filas = 8): array
{
    $preview = [];
    if (!file_exists($rutaArchivo)) return $preview;

    $archivo = fopen($rutaArchivo, 'r');
    if ($archivo === false) return $preview;

    $n = 0;
    while (($datos = fgetcsv($archivo, 0, ',', '"', '"')) !== false && $n < $filas) {
        $preview[] = $datos;
        $n++;
    }
    fclose($archivo);
    return $preview;
}

// Presets comunes para mapeo de columnas
$PRESETS = [
    'default' => [
        'nombre' => 'Predeterminado (TAC, Marca, Modelo, Variante)',
        'mapeo' => ['tac' => 0, 'brand' => 1, 'model' => 2, 'variant' => 3, 'specs' => null],
        'modo' => 'normal'
    ],
    'brand_tac_specs' => [
        'nombre' => 'Brand, TAC, SPECS (tu formato Xiaomi)',
        'mapeo' => ['tac' => 1, 'brand' => 0, 'model' => null, 'variant' => null, 'specs' => 2],
        'modo' => 'specs'
    ],
    'jpanganiban' => [
        'nombre' => 'TAC,Manufacturer,Model,HW-Type (GitHub)',
        'mapeo' => ['tac' => 0, 'brand' => 1, 'model' => 2, 'variant' => 3, 'specs' => null],
        'modo' => 'normal'
    ]
];

// Ejecutar si se llama desde la línea de comandos
if (php_sapi_name() === 'cli') {
    echo "=== Importador de TACs (versión mejorada) ===\n\n";

    // Preset por defecto: brand_tac_specs para tu último CSV
    $preset = $PRESETS['brand_tac_specs'];
    $rutaCSV = __DIR__ . '/database/tac-database.csv';

    if (isset($argv[1])) {
        $rutaCSV = $argv[1];
    }

    if (isset($argv[2]) && isset($PRESETS[$argv[2]])) {
        $preset = $PRESETS[$argv[2]];
    }

    if (file_exists($rutaCSV)) {
        echo "Importando desde: $rutaCSV\n";
        echo "Preset: {$preset['nombre']}\n";
        echo "Modo: {$preset['modo']}\n\n";

        $resultado = importarCSV($rutaCSV, $preset['mapeo'], 1, $preset['modo']);

        echo "=== Resultado ===\n";
        echo "✅ Exitosos: {$resultado['exitosos']}\n";
        echo "⚠️ Saltados: {$resultado['saltados']}\n";
        echo "❌ Fallidos: {$resultado['fallidos']}\n";

        if (!empty($resultado['errores'])) {
            echo "\n=== Primeros errores ===\n";
            foreach (array_slice($resultado['errores'], 0, 20) as $error) {
                echo "- $error\n";
            }
            if (count($resultado['errores']) > 20) {
                echo "... y " . (count($resultado['errores']) - 20) . " más\n";
            }
        }
    } else {
        echo "ERROR: El archivo no existe: $rutaCSV\n";
        echo "\nUso: php import_tacs_improved.php [ruta-al-archivo.csv] [preset]\n";
        echo "Presets disponibles:\n";
        foreach ($PRESETS as $k => $v) {
            echo "  - $k -> {$v['nombre']}\n";
        }
    }
}
?>
