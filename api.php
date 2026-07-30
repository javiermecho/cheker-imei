<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/src/repositories/tac_repository.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $pdo = getPdo();
    $action = $_GET['action'] ?? 'brands';

    if ($action === 'brands') {
        $brands = getAllBrands($pdo);
        echo json_encode(['ok' => true, 'brands' => $brands], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'models') {
        $brand = trim((string)($_GET['brand'] ?? ''));
        if ($brand === '') {
            echo json_encode(['ok' => false, 'error' => 'Falta la marca'], JSON_UNESCAPED_UNICODE);
            http_response_code(400);
            exit;
        }
        $models = getModelsByBrand($pdo, $brand);
        echo json_encode(['ok' => true, 'models' => $models], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['ok' => false, 'error' => 'Acción inválida'], JSON_UNESCAPED_UNICODE);
    http_response_code(400);
} catch (Throwable $e) {
    echo json_encode([
        'ok' => false,
        'error' => 'Error del servidor: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
    http_response_code(500);
}
