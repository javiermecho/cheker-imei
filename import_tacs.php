<?php
declare(strict_types=1);

require __DIR__ . '/config/config.php';

echo "=== Iniciando importación de TACs ===\n";

try {
    $pdo = getPdo();
    
    // Ruta al archivo CSV
    $csvFile = __DIR__ . '/database/tac-database.csv';
    
    if (!file_exists($csvFile)) {
        die("ERROR: No se encontró el archivo CSV\n");
    }
    
    $file = fopen($csvFile, 'r');
    if ($file === false) {
        die("ERROR: No se pudo abrir el archivo CSV\n");
    }
    
    // Preparar la consulta SQL
    $stmt = $pdo->prepare("
        INSERT INTO device_tac_catalog (tac, brand, model, variant)
        VALUES (:tac, :brand, :model, :variant)
        ON DUPLICATE KEY UPDATE
            brand = VALUES(brand),
            model = VALUES(model),
            variant = VALUES(variant)
    ");
    
    $count = 0;
    $skipped = 0;
    
    // Saltarse la primera línea (encabezados)
    fgetcsv($file);
    
    while (($data = fgetcsv($file)) !== false) {
        $tac = $data[0] ?? '';
        $brand = $data[1] ?? '';
        $model = $data[2] ?? '';
        $variant = $data[3] ?? '';
        
        // Validar que el TAC tenga 8 dígitos
        if (strlen($tac) !== 8 || !ctype_digit($tac)) {
            $skipped++;
            continue;
        }
        
        $stmt->execute([
            ':tac' => $tac,
            ':brand' => $brand,
            ':model' => $model,
            ':variant' => $variant
        ]);
        
        $count++;
        
        // Mostrar progreso cada 1000 registros
        if ($count % 1000 === 0) {
            echo "Importados: $count registros...\n";
        }
    }
    
    fclose($file);
    
    echo "\n=== Importación completada ===\n";
    echo "Total importados: $count\n";
    echo "Total saltados: $skipped\n";
    
} catch (PDOException $e) {
    die("ERROR de base de datos: " . $e->getMessage() . "\n");
}
