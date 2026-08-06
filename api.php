<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/src/repositories/tac_repository.php';

header('Content-Type: application/json');

// Silenciar warnings/notices del hosting para NO romper el JSON del typeahead.
// (Los catch de Throwable igual los contemplan, pero por doble seguridad.)
error_reporting(0);
@ini_set('display_errors', '0');

$action = $_GET['action'] ?? '';

try {
    $pdo = getPdo();

    switch ($action) {
        case 'getModels':
            $brand = $_GET['brand'] ?? '';
            echo json_encode(getModelsByBrand($pdo, $brand));
            break;

        case 'getVariants':
            $brand = $_GET['brand'] ?? '';
            $model = $_GET['model'] ?? '';
            echo json_encode(getVariantsByModel($pdo, $brand, $model));
            break;

        case 'searchDevices':
            $q = $_GET['q'] ?? '';
            $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
            if ($limit < 1) $limit = 10;
            if ($limit > 300) $limit = 300;
            $rows = searchDevices($pdo, (string)$q, $limit);
            echo json_encode($rows);
            break;

        default:
            echo json_encode([]);
            break;
    }
} catch (Throwable $e) {
    // Cualquier error fatal / TypeError / Exception del hosting → devolvemos []
    // (así el typeahead sigue funcionando y muestra "sin resultados" en vez de romperse).
    http_response_code(200);
    echo json_encode([]);
}
