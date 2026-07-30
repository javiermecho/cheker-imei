<?php
declare(strict_types=1);

/**
 * Integración simple con la API de IMEI.info
 * Usa el sandbox gratuito para pruebas
 */
function consultarImeiApi(string $imei, string $apiKey = ''): ?array
{
    // Si no hay clave API, usar el sandbox público (solo para pruebas)
    $url = 'https://api.imei.info/v5/check';
    
    // Datos del sandbox para pruebas gratuitas
    $sandboxImeis = [
        '358742091234567' => [
            'brand' => 'Apple',
            'model' => 'iPhone 15 Pro Max',
            'variant' => '256GB',
            'blacklist_status' => 'CLEAN'
        ],
        '358742091234568' => [
            'brand' => 'Apple',
            'model' => 'iPhone 15 Pro Max',
            'variant' => '512GB',
            'blacklist_status' => 'BLACKLISTED'
        ]
    ];
    
    // Si es un IMEI del sandbox, devolver datos de prueba
    if (isset($sandboxImeis[$imei])) {
        return $sandboxImeis[$imei];
    }
    
    // Si hay clave API, hacer consulta real
    if (!empty($apiKey)) {
        return consultarApiReal($imei, $apiKey, $url);
    }
    
    return null;
}

/**
 * Consulta real a la API
 */
function consultarApiReal(string $imei, string $apiKey, string $url): ?array
{
    $ch = curl_init();
    
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['imei' => $imei]));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $apiKey
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode === 200 && $response) {
        $data = json_decode($response, true);
        return [
            'brand' => $data['brand'] ?? null,
            'model' => $data['model'] ?? null,
            'variant' => $data['model_name'] ?? null,
            'blacklist_status' => $data['blacklist_status'] ?? null
        ];
    }
    
    return null;
}
