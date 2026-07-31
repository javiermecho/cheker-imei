<?php

declare(strict_types=1);

session_start();

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/src/helpers/session_history.php';

if (!function_exists('escape')) {
    function escape(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? trim((string) $_POST['action']) : '';
    if ($action === 'clear') {
        $_SESSION['search_history'] = [];
        $message = 'Historial limpiado correctamente.';
        $messageType = 'success';
    }
}

$historyItems = getSearchHistory();
$totalItems = count($historyItems);
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Historial de consultas IMEI</title>
    <link rel="stylesheet" href="assets/css/styles.css">
</head>

<body>
    <main class="page">
        <div class="container">
            <section class="card hero">
                <div class="hero-top">
                    <div>
                        <h1 class="hero-title">📋 Historial de consultas IMEI</h1>
                        <p class="hero-subtitle">
                            Registro de las últimas <strong><?= escape((string) $totalItems); ?></strong>
                            búsquedas realizadas en esta sesión del navegador.
                            Se almacenan localmente y no requieren base de datos.
                        </p>
                    </div>
                    <div class="hero-actions">
                        <a class="button button-pill button-ghost" href="index.php">← Volver al buscador</a>
                        <?php if ($totalItems > 0): ?>
                            <form method="post" action="history.php" style="display:inline-block; margin:0;" onsubmit="return confirm('¿Estás seguro/a que querés borrar TODO el historial? Esta acción no se puede deshacer.');">
                                <input type="hidden" name="action" value="clear">
                                <button class="button button-pill button-danger-outline" type="submit">🗑️ Limpiar historial</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <?php if ($message !== ''): ?>
                <section class="card status-card <?= escape($messageType); ?>">
                    <p class="status-message"><?= escape($message); ?></p>
                </section>
            <?php endif; ?>

            <section class="card">
                <?php if ($totalItems === 0): ?>
                    <div class="empty-state">
                        <div class="empty-icon">🔍</div>
                        <h3 class="empty-title">Todavía no hay búsquedas</h3>
                        <p class="empty-subtitle">Realizá tu primera consulta en el buscador y aparecerá aquí.</p>
                        <a class="button button-pill" href="index.php">Ir a consultar IMEI</a>
                    </div>
                <?php else: ?>
                    <div class="history-list history-list-full">
                        <?php foreach ($historyItems as $index => $item): ?>
                            <article class="history-item history-item-full">
                                <div class="history-top">
                                    <span class="history-index">#<?= escape((string) ($totalItems - $index)); ?></span>
                                    <span class="history-title"><?= escape($item['imei_masked']); ?></span>
                                    <span class="history-time"><?= escape($item['searched_at']); ?></span>
                                </div>
                                <div class="history-meta">
                                    <span class="history-badge"><?= escape($item['status']); ?></span>
                                    <span><strong>TAC:</strong> <?= escape($item['tac']); ?></span>
                                    <span><strong>Marca:</strong> <?= escape($item['brand']); ?></span>
                                    <span><strong>Modelo:</strong> <?= escape($item['model']); ?></span>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </main>
</body>

</html>
