<?php
declare(strict_types=1);

function debugLuhn(string $imei): void
{
    echo "<h2>🔢 Cálculo de Luhn detallado para: $imei</h2>";
    
    $digits = str_split($imei);
    $sum = 0;
    $length = count($digits);
    
    echo "<table border='1' cellpadding='8'>";
    echo "<tr><th>Posición</th><th>Dígito</th><th>Multiplicador</th><th>Resultado</th><th>Acumulado</th></tr>";
    
    for ($index = 0; $index < $length; $index++) {
        $digit = (int)$digits[$index];
        $multiplicador = ($index % 2 === 1) ? 2 : 1; // Posiciones impares (0-indexed) se multiplican por 2
        $resultado = $digit * $multiplicador;
        
        if ($resultado > 9) {
            $resultado -= 9;
        }
        
        $sum += $resultado;
        
        echo "<tr>";
        echo "<td>" . ($index + 1) . "</td>";
        echo "<td>$digit</td>";
        echo "<td>" . ($index % 2 === 1 ? '×2' : '×1') . "</td>";
        echo "<td>$resultado</td>";
        echo "<td>$sum</td>";
        echo "</tr>";
    }
    
    echo "</table>";
    
    $esValido = $sum % 10 === 0;
    echo "<p><strong>Suma total:</strong> $sum</p>";
    echo "<p><strong>Módulo 10:</strong> " . ($sum % 10) . "</p>";
    echo "<p style='font-size: 24px;'><strong>Resultado:</strong> " . ($esValido ? '✅ VÁLIDO' : '❌ INVÁLIDO') . "</p>";
}

// Pruebas
echo "<h1>🔍 Prueba de algoritmo de Luhn</h1>";

$testImei = $_GET['imei'] ?? '358742091234567';
$imei = preg_replace('/[^0-9]/', '', $testImei);

if (strlen($imei) === 15) {
    debugLuhn($imei);
} else {
    echo "<p style='color: red;'>El IMEI debe tener 15 dígitos (tiene " . strlen($imei) . ")</p>";
}

// IMEIs de prueba conocidos
echo "<h2>🧪 Pruebas rápidas con IMEIs válidos:</h2>";
echo "<ul>";
echo "<li><a href='luhn_debug.php?imei=352099109876543'>352099109876543</a> (iPhone 13 - debería ser válido)</li>";
echo "<li><a href='luhn_debug.php?imei=353918051234567'>353918051234567</a> (Samsung S22 - debería ser válido)</li>";
echo "<li><a href='luhn_debug.php?imei=867698051234567'>867698051234567</a> (Xiaomi - debería ser válido)</li>";
echo "</ul>";

echo "<p><a href='index.php'>← Volver a la aplicación principal</a></p>";
?>
