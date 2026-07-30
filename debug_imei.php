<?php

declare(strict_types=1);

require __DIR__ . '/src/helpers/imei.php';

$testImei = $_GET['imei'] ?? '358742091234567';
$imei = sanitizeImeiInput($testImei);

echo "<h1>🔍 Diagnóstico de IMEI</h1>";
echo "<p><strong>IMEI ingresado:</strong> [" . htmlspecialchars($testImei) . "] (longitud: " . strlen($testImei) . ")</p>";
echo "<p><strong>IMEI limpio:</strong> [" . htmlspecialchars($imei) . "] (longitud: " . strlen($imei) . ")</p>";
if ($testImei !== $imei) {
    echo "<p style='color: orange;'>⚠️ Se eliminaron caracteres no numéricos!</p>";
}

echo "<h2>✅ Pasos de validación:</h2>";
echo "<ul>";

// Paso 1: No está vacío?
$paso1 = $imei !== '';
echo "<li>" . ($paso1 ? '✅' : '❌') . " No está vacío</li>";

// Paso 2: Solo dígitos?
$paso2 = imeiContainsOnlyDigits($imei);
echo "<li>" . ($paso2 ? '✅' : '❌') . " Solo contiene números</li>";

// Paso 3: Tiene 15 dígitos?
$paso3 = imeiHasValidLength($imei);
echo "<li>" . ($paso3 ? '✅' : '❌') . " Tiene 15 dígitos (tiene " . strlen($imei) . ")</li>";

// Paso 4: Pasa Luhn?
$paso4 = isValidImei($imei);
echo "<li>" . ($paso4 ? '✅' : '❌') . " Pasa la validación de Luhn</li>";

echo "</ul>";

// Pruebas rápidas con IMEIs válidos conocidos
echo "<h2>🧪 Pruebas con IMEIs válidos:</h2>";
echo "<ul>";
$pruebas = [
    '358742091234567' => 'Apple iPhone 15 Pro Max',
    '352099109876543' => 'Apple iPhone 13',
    '353918051234567' => 'Samsung Galaxy S22'
];

foreach ($pruebas as $prueba => $nombre) {
    $valido = isValidImei((string)$prueba) ? '✅ VÁLIDO' : '❌ INVÁLIDO';
    echo "<li><a href='debug_imei.php?imei=$prueba'>$prueba</a> → $nombre → $valido</li>";
}
echo "</ul>";

echo "<h2>📝 Prueba tu IMEI:</h2>";
echo "<form method='get'>
        <input type='text' name='imei' placeholder='Ingresa tu IMEI' maxlength='15' style='padding: 10px; font-size: 18px; width: 300px;'>
        <button type='submit' style='padding: 10px 20px; font-size: 18px;'>Diagnosticar</button>
      </form>";

echo "<p><a href='index.php'>← Volver a la aplicación principal</a></p>";
