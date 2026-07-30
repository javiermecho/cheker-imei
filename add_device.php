<?php
declare(strict_types=1);

require_once __DIR__ . '/config/config.php';

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tac = trim($_POST['tac'] ?? '');
    $brand = trim($_POST['brand'] ?? '');
    $model = trim($_POST['model'] ?? '');
    $variant = trim($_POST['variant'] ?? '');
    
    // Validar
    if (strlen($tac) !== 8 || !ctype_digit($tac)) {
        $message = 'El TAC debe tener 8 dígitos numéricos';
        $messageType = 'error';
    } elseif (empty($brand) || empty($model)) {
        $message = 'Marca y Modelo son obligatorios';
        $messageType = 'error';
    } else {
        try {
            $pdo = getPdo();
            
            // Insertar o actualizar
            $sql = 'INSERT INTO device_tac_catalog (tac, brand, model, variant)
                    VALUES (:tac, :brand, :model, :variant)
                    ON DUPLICATE KEY UPDATE
                        brand = VALUES(brand),
                        model = VALUES(model),
                        variant = VALUES(variant)';
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':tac' => $tac,
                ':brand' => $brand,
                ':model' => $model,
                ':variant' => $variant
            ]);
            
            $message = 'Dispositivo agregado/actualizado exitosamente!';
            $messageType = 'success';
        } catch (PDOException $e) {
            $message = 'Error al guardar: ' . $e->getMessage();
            $messageType = 'error';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agregar Dispositivo</title>
    <link rel="stylesheet" href="assets/css/styles.css">
    <style>
        .success { color: green; font-weight: bold; }
        .error { color: red; font-weight: bold; }
    </style>
</head>
<body>
    <main class="page">
        <div class="container">
            <section class="hero">
                <span class="eyebrow">Admin</span>
                <h1>Agregar Dispositivo a la BD</h1>
                <p class="lead">Agrega un nuevo TAC, marca y modelo a la base de datos.</p>
            </section>

            <section class="card">
                <?php if ($message): ?>
                    <p class="<?= $messageType ?>"><?= htmlspecialchars($message) ?></p>
                <?php endif; ?>

                <form method="post">
                    <label class="field-label" for="tac">TAC (8 dígitos)</label>
                    <input class="input" type="text" name="tac" id="tac" maxlength="8" required placeholder="Ej: 86730207">

                    <label class="field-label" for="brand">Marca</label>
                    <input class="input" type="text" name="brand" id="brand" required placeholder="Ej: Xiaomi">

                    <label class="field-label" for="model">Modelo</label>
                    <input class="input" type="text" name="model" id="model" required placeholder="Ej: Redmi Note 13 Pro Plus">

                    <label class="field-label" for="variant">Variante (opcional)</label>
                    <input class="input" type="text" name="variant" id="variant" placeholder="Ej: 5G, 256GB">

                    <button class="button" type="submit">Guardar Dispositivo</button>
                </form>

                <p style="margin-top: 30px;">
                    <a href="index.php">← Volver a la consulta</a>
                </p>
            </section>
        </div>
    </main>
</body>
</html>
