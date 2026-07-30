<?php
declare(strict_types=1);

echo "<h1>✅ PHP está funcionando!</h1>";
echo "<p>Versión de PHP: " . phpversion() . "</p>";

// Verificar extensiones necesarias
echo "<h2>📦 Extensiones PHP:</h2>";
echo "<ul>";
echo "<li>PDO: " . (extension_loaded('pdo') ? '✅' : '❌') . "</li>";
echo "<li>PDO MySQL: " . (extension_loaded('pdo_mysql') ? '✅' : '❌') . "</li>";
echo "<li>cURL: " . (extension_loaded('curl') ? '✅' : '❌') . "</li>";
echo "<li>JSON: " . (extension_loaded('json') ? '✅' : '❌') . "</li>";
echo "</ul>";

// Intentar conectar a la BD
echo "<h2>🗄️ Conexión a la Base de Datos:</h2>";
try {
    require __DIR__ . '/config/config.php';
    $pdo = getPdo();
    echo "<p>✅ Conexión a BD exitosa!</p>";
    
    // Verificar tabla
    $stmt = $pdo->query("SHOW TABLES LIKE 'device_tac_catalog'");
    if ($stmt->rowCount() > 0) {
        echo "<p>✅ Tabla device_tac_catalog existe!</p>";
        
        // Contar registros
        $count = $pdo->query("SELECT COUNT(*) FROM device_tac_catalog")->fetchColumn();
        echo "<p>📊 Hay $count registros en la tabla</p>";
    } else {
        echo "<p>❌ La tabla device_tac_catalog NO existe</p>";
    }
} catch (Exception $e) {
    echo "<p>❌ Error: " . $e->getMessage() . "</p>";
}

echo "<h2>🔗 Enlaces:</h2>";
echo "<p><a href='index.php'>Ir a la aplicación principal</a></p>";
echo "<p><a href='import_tacs.php'>Importar TACs (si es necesario)</a></p>";
?>
