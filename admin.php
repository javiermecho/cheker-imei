<?php

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/src/helpers/auth.php';
require_once __DIR__ . '/src/helpers/query_limiter.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pdo = getPdo();

/* =========================================================
   🔒 PROTECCIÓN: Solo ADMIN logueado
   ========================================================= */
if (!isLoggedIn()) {
    header("Location: login.php");
    exit;
}

if (!isAdmin($pdo, (int)getCurrentUserId())) {
    http_response_code(403);
    die("⛔ Acceso denegado: No tienes permisos de administrador.");
}

/* =========================================================
   PROCESAR ACCIONES (POST) de gestión de usuarios
   ========================================================= */
$flash = null;
$currentUserEmail = getCurrentUserEmail();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $targetId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;

    if ($targetId > 0) {
        switch ($action) {
            case 'give_pro':
            case 'make_premium':
                $stmt = $pdo->prepare('UPDATE users SET is_subscribed = 1, subscription_expires_at = NULL WHERE id = :id LIMIT 1');
                $stmt->execute(['id' => $targetId]);
                $flash = ['type' => 'ok', 'msg' => 'Suscripción PREMIUM permanente otorgada correctamente. El usuario ahora tiene consultas ILIMITADAS.'];
                break;
            case 'remove_pro':
            case 'make_basic':
                $stmt = $pdo->prepare('UPDATE users SET is_subscribed = 0, subscription_expires_at = NULL WHERE id = :id LIMIT 1');
                $stmt->execute(['id' => $targetId]);
                $flash = ['type' => 'ok', 'msg' => 'Suscripción PREMIUM revocada correctamente. El usuario vuelve al plan BASIC (5 consultas/día).'];
                break;
            case 'make_admin':
                $stmt = $pdo->prepare('UPDATE users SET role = :role WHERE id = :id LIMIT 1');
                $stmt->execute(['role' => 'admin', 'id' => $targetId]);
                $flash = ['type' => 'ok', 'msg' => 'Usuario promovido a ADMINISTRADOR con acceso ilimitado y panel de gestión.'];
                break;
            case 'remove_admin':
                if ($targetId === (int)getCurrentUserId()) {
                    $flash = ['type' => 'err', 'msg' => 'No podes quitarte el rol ADMIN a vos mismo desde este panel (seguridad). Usá phpMyAdmin.'];
                } else {
                    $stmt = $pdo->prepare('UPDATE users SET role = :role WHERE id = :id LIMIT 1');
                    $stmt->execute(['role' => 'user', 'id' => $targetId]);
                    $flash = ['type' => 'ok', 'msg' => 'Rol de ADMINISTRADOR revocado correctamente.'];
                }
                break;
            case 'delete_user':
                if ($targetId === (int)getCurrentUserId()) {
                    $flash = ['type' => 'err', 'msg' => 'No podes eliminarte a vos mismo.'];
                } else {
                    $pdo->prepare('DELETE FROM query_logs WHERE user_id = :id')->execute(['id' => $targetId]);
                    $pdo->prepare('DELETE FROM users WHERE id = :id LIMIT 1')->execute(['id' => $targetId]);
                    $flash = ['type' => 'ok', 'msg' => 'Usuario y sus logs de consultas eliminados correctamente.'];
                }
                break;
            default:
                if ($action !== '') {
                    $flash = ['type' => 'err', 'msg' => 'Acción desconocida: ' . escape($action)];
                }
        }
    }
}

/* =========================================================
   📊 DASHBOARD STATS
   ========================================================= */
$statUsers = (int)($pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());
$statTacs  = (int)($pdo->query('SELECT COUNT(*) FROM device_tac_catalog')->fetchColumn());
$statQueries = (int)($pdo->query('SELECT COALESCE(SUM(query_count), 0) FROM query_logs')->fetchColumn());
$statFull  = (int)($pdo->query("SELECT COUNT(*) FROM users WHERE is_subscribed = 1 OR role = 'admin'")->fetchColumn());
$statAdmins = (int)($pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn());
$statSubs  = (int)($pdo->query("SELECT COUNT(*) FROM users WHERE is_subscribed = 1")->fetchColumn());
$statPremium = $statSubs;
$statBasic   = max(0, $statUsers - $statAdmins - $statSubs);

/* =========================================================
   👥 LISTADO DE USUARIOS (con última actividad)
   ========================================================= */
$usersRows = $pdo->query('
    SELECT u.id, u.email, u.role, u.is_subscribed, u.subscription_expires_at, u.created_at,
           (SELECT SUM(query_count) FROM query_logs q WHERE q.user_id = u.id) AS total_queries,
           (SELECT MAX(query_date) FROM query_logs q WHERE q.user_id = u.id) AS last_query_date
    FROM users u
    ORDER BY u.created_at DESC
')->fetchAll();

function escape($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FULLCELUS · Panel de Administración</title>
    <meta name="robots" content="noindex,nofollow">
    <link rel="stylesheet" href="assets/css/styles.css?v=24">
    <script>
        // Anti FOUC Dark Mode
        (function () {
            try { var t = localStorage.getItem('theme') || 'light'; document.documentElement.setAttribute('data-theme', t); }
            catch (e) { document.documentElement.setAttribute('data-theme', 'light'); }
        })();
    </script>
</head>

<body>
    <header class="main-header admin-header">
        <div class="header-content">
            <a href="index.php" class="logo" aria-label="FULLCELUS">
                <img src="assets/img/fullcelus_logo.svg" alt="FULLCELUS Logo" class="logo-img">
            </a>
            <nav class="user-nav">
                <div class="theme-switch-wrapper">
                    <span class="theme-icon">☀️</span>
                    <label class="theme-switch" for="checkbox">
                        <input type="checkbox" id="checkbox" data-theme-toggle
                            onchange="(function(cb){ try { var t=cb.checked?'dark':'light'; document.documentElement.setAttribute('data-theme',t); localStorage.setItem('theme',t); } catch(e){} })(this);" />
                        <div class="slider round"></div>
                    </label>
                    <span class="theme-icon">🌙</span>
                </div>
                <span class="user-info">
                    🛡️ Admin: <strong><?= escape($currentUserEmail) ?></strong>
                </span>
                <a href="index.php" class="nav-link">← Volver al Buscador</a>
                <a href="logout.php" class="nav-link">Cerrar sesión</a>
            </nav>
        </div>
    </header>

    <main class="container">
        <section class="card section-block">
            <h1 class="card-title" style="margin-bottom: 8px;">
                <span style="font-size: 1.9rem;">🛡️</span> Panel de Administración
            </h1>
            <p class="form-lead" style="margin-bottom: 24px;">
                Accede a las métricas clave del sitio y gestiona usuarios, roles y suscripciones.
            </p>

            <?php if ($flash): ?>
                <div class="admin-flash admin-flash-<?= $flash['type'] === 'ok' ? 'ok' : 'err' ?>">
                    <?= $flash['msg'] ?>
                </div>
            <?php endif; ?>

            <!-- ============ STATS GRID ============ -->
            <h2 class="section-title">📊 Dashboard · Métricas del Sitio</h2>
            <div class="admin-stats-grid">
                <div class="admin-stat-card stat-users">
                    <div class="stat-icon">👥</div>
                    <div class="stat-value"><?= number_format($statUsers, 0, ',', '.') ?></div>
                    <div class="stat-label">Usuarios Registrados</div>
                    <div class="stat-sub">
                        • Admin: <strong><?= $statAdmins ?></strong><br>
                        • Premium: <strong><?= $statPremium ?></strong> · Basic: <strong><?= $statBasic ?></strong>
                    </div>
                </div>

                <div class="admin-stat-card stat-tacs">
                    <div class="stat-icon">📱</div>
                    <div class="stat-value"><?= number_format($statTacs, 0, ',', '.') ?></div>
                    <div class="stat-label">Equipos en Base (TACs)</div>
                    <div class="stat-sub">Variantes cargadas en<br><code>device_tac_catalog</code></div>
                </div>

                <div class="admin-stat-card stat-queries">
                    <div class="stat-icon">🔍</div>
                    <div class="stat-value"><?= number_format($statQueries, 0, ',', '.') ?></div>
                    <div class="stat-label">Consultas Realizadas</div>
                    <div class="stat-sub">Histórico total desde<br>tabla <code>query_logs</code></div>
                </div>

                <div class="admin-stat-card stat-full">
                    <div class="stat-icon">⭐</div>
                    <div class="stat-value"><?= number_format($statFull, 0, ',', '.') ?></div>
                    <div class="stat-label">Usuarios Acceso ILIMITADO</div>
                    <div class="stat-sub">
                        Todos los ADMIN +<br>todos los PREMIUM pagos
                    </div>
                </div>
            </div>

            <div class="section-divider" style="margin: 36px 0 24px;"></div>

            <!-- ============ TABLA USUARIOS ============ -->
            <h2 class="section-title">👥 Gestión de Usuarios</h2>
            <p class="form-lead" style="margin-bottom: 16px;">
                Otorga acceso FULL ilimitado (PRO permanente), administra roles y gestiona cuentas.
            </p>

            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Email</th>
                            <th>Rol</th>
                            <th>Plan</th>
                            <th>Expira</th>
                            <th class="num-cell-h">Consultas</th>
                            <th>Última</th>
                            <th>Registro</th>
                            <th style="min-width:160px;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($usersRows as $u):
                            $uid = (int)$u['id'];
                            $isMe = $uid === (int)getCurrentUserId();
                            $role = strtolower($u['role'] ?? 'user');
                            $isSubscribed = (int)$u['is_subscribed'] === 1;
                            $isPremium = $isSubscribed && $role !== 'admin';
                            $planLabel = $role === 'admin' ? 'ADMIN' : ($isSubscribed ? 'PREMIUM' : 'BASIC');
                            $expires = $u['subscription_expires_at'] ?? null;
                            $totalQ = (int)($u['total_queries'] ?? 0);
                            $lastQ = $u['last_query_date'] ?? null;
                        ?>
                            <tr class="admin-row<?= $isMe ? ' admin-row-me' : '' ?>">
                                <td class="email-cell">
                                    <strong><?= escape($u['email']) ?></strong>
                                    <?= $isMe ? '<span class="me-tag">TÚ</span>' : '' ?>
                                </td>
                                <td>
                                    <?php if ($role === 'admin'): ?>
                                        <span class="badge badge-pill badge-admin badge-compact">🛡️ ADMIN</span>
                                    <?php else: ?>
                                        <span class="badge badge-pill badge-compact badge-basic">👤 USER</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($role === 'admin'): ?>
                                        <span class="badge badge-pill badge-admin badge-compact">INCLUIDO</span>
                                    <?php elseif ($isPremium): ?>
                                        <span class="badge badge-pill badge-premium badge-compact">⭐ PREMIUM</span>
                                    <?php else: ?>
                                        <span class="badge badge-pill badge-basic badge-compact">🆓 BASIC · 5/día</span>
                                    <?php endif; ?>
                                </td>
                                <td class="mono">
                                    <?php if ($role === 'admin' || $isPremium): ?>
                                        <?php if ($expires === null): ?>
                                            <span class="perm-badge perm-badge-compact">♾️ PERM</span>
                                        <?php else: ?>
                                            <?= escape($expires) ?>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </td>
                                <td class="num-cell"><?= $totalQ > 0 ? number_format($totalQ, 0, ',', '.') : '0' ?></td>
                                <td class="mono"><?= $lastQ ? escape($lastQ) : '—' ?></td>
                                <td class="mono"><?= escape($u['created_at']) ?></td>
                                <td>
                                    <div class="admin-btn-row">
                                        <?php if ($role !== 'admin'): ?>
                                            <?php if (!$isPremium): ?>
                                                <form method="post" onsubmit="return confirm('Subir este usuario a PLAN PREMIUM (acceso ILIMITADO permanente)?');">
                                                    <input type="hidden" name="action" value="make_premium">
                                                    <input type="hidden" name="user_id" value="<?= $uid ?>">
                                                    <button type="submit" class="chip chip-btn chip-btn-icon chip-btn-pro" title="Subir a PREMIUM (ILIMITADO)"
                                                        style="display:inline-flex;align-items:center;justify-content:center;">
                                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <form method="post" onsubmit="return confirm('Bajar este usuario a PLAN BASIC (5 consultas/día)?');">
                                                    <input type="hidden" name="action" value="make_basic">
                                                    <input type="hidden" name="user_id" value="<?= $uid ?>">
                                                    <button type="submit" class="chip chip-btn chip-btn-icon chip-btn-outline" title="Bajar a BASIC (5/día)"
                                                        style="display:inline-flex;align-items:center;justify-content:center;">
                                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12h18"/><path d="M12 3l9 9-9 9"/></svg>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        <?php endif; ?>

                                        <?php if ($role !== 'admin'): ?>
                                            <form method="post" onsubmit="return confirm('Promover este usuario a ADMINISTRADOR? (acceso TOTAL + herramientas admin)');">
                                                <input type="hidden" name="action" value="make_admin">
                                                <input type="hidden" name="user_id" value="<?= $uid ?>">
                                                <button type="submit" class="chip chip-btn chip-btn-icon chip-btn-admin" title="Hacer Administrador"
                                                    style="display:inline-flex;align-items:center;justify-content:center;">
                                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2l3 7h7l-5.5 4.5L18 21l-6-4-6 4 1.5-7.5L2 9h7z"/></svg>
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <form method="post" onsubmit="return <?= $isMe ? 'false;alert(\'No podes quitar ADMIN a tu propia cuenta.\');' : 'confirm(\'Quitar rol ADMINISTRADOR de este usuario?\');' ?>">
                                                <input type="hidden" name="action" value="remove_admin">
                                                <input type="hidden" name="user_id" value="<?= $uid ?>">
                                                <button type="submit" class="chip chip-btn chip-btn-icon chip-btn-outline" <?= $isMe ? 'disabled title="No podes quitar ADMIN a vos mismo"' : 'title="Quitar rol ADMIN"' ?>
                                                    style="display:inline-flex;align-items:center;justify-content:center;">
                                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                                                </button>
                                            </form>
                                        <?php endif; ?>

                                        <?php if (!$isMe): ?>
                                            <form method="post" onsubmit="return confirm('ELIMINAR usuario y TODOS sus logs de consultas? Esta acción NO se puede deshacer!');">
                                                <input type="hidden" name="action" value="delete_user">
                                                <input type="hidden" name="user_id" value="<?= $uid ?>">
                                                <button type="submit" class="chip chip-btn chip-btn-icon chip-btn-danger" title="Eliminar usuario (y logs)"
                                                    style="display:inline-flex;align-items:center;justify-content:center;">
                                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-2 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L4 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/></svg>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                        <?php if (count($usersRows) === 0): ?>
                            <tr>
                                <td colspan="8" style="padding:40px; text-align:center; color:var(--muted);">
                                    No hay usuarios registrados todavia.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <script src="assets/js/app.js?v=24"></script>
</body>

</html>