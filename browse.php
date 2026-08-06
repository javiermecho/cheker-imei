<?php

declare(strict_types=1);

session_start();

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/src/helpers/auth.php';

if (!isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$pdo = getPdo();
if (!isAdmin($pdo, (int)getCurrentUserId())) {
    http_response_code(403);
    die('<h1 style="font-family:Arial,sans-serif;margin:40px;">403 - Acceso denegado</h1><p style="font-family:Arial,sans-serif;margin:0 40px;">Necesitas permisos de administrador para acceder a esta sección. Volvé al <a href="index.php">Inicio</a>.</p>');
}

require_once __DIR__ . '/src/repositories/tac_repository.php';

$busqueda = trim((string)($_GET['q'] ?? ''));
$filterBrand = trim((string)($_GET['brand'] ?? ''));
$filterModel = trim((string)($_GET['model'] ?? ''));
$pagina = max(1, (int)($_GET['page'] ?? 1));
$porPagina = 50;
$offset = ($pagina - 1) * $porPagina;

$pdo = getPdo();

// Construir WHERE con tres filtros posibles
$whereParts = [];
$params = [];

if ($busqueda !== '') {
    $whereParts[] = '(tac LIKE :busq1 OR brand LIKE :busq2 OR model LIKE :busq3 OR variant LIKE :busq4)';
    $params[':busq1'] = "%$busqueda%";
    $params[':busq2'] = "%$busqueda%";
    $params[':busq3'] = "%$busqueda%";
    $params[':busq4'] = "%$busqueda%";
}
if ($filterBrand !== '') {
    $whereParts[] = 'brand = :fbrand';
    $params[':fbrand'] = $filterBrand;
}
if ($filterModel !== '') {
    $whereParts[] = 'model = :fmodel';
    $params[':fmodel'] = $filterModel;
}

$sqlWhere = $whereParts !== [] ? (' WHERE ' . implode(' AND ', $whereParts)) : '';

// Obtener resultados paginados
$sql = "SELECT tac, brand, model, variant FROM device_tac_catalog$sqlWhere ORDER BY brand, model, variant LIMIT $porPagina OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$dispositivos = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Total
$sqlCount = "SELECT COUNT(*) FROM device_tac_catalog$sqlWhere";
$stmtCount = $pdo->prepare($sqlCount);
$stmtCount->execute($params);
$total = $stmtCount->fetchColumn();
$totalPaginas = ceil($total / $porPagina);

// Total general (sin filtros)
$totalGeneral = (int)$pdo->query('SELECT COUNT(*) FROM device_tac_catalog')->fetchColumn();

// Base URL para paginación (mantiene todos los filtros)
$baseUrl = 'browse.php';
$queryParams = [];
if ($busqueda !== '') $queryParams['q'] = $busqueda;
if ($filterBrand !== '') $queryParams['brand'] = $filterBrand;
if ($filterModel !== '') $queryParams['model'] = $filterModel;
$queryStr = http_build_query($queryParams);
$pagBase = $baseUrl . ($queryStr !== '' ? '?' . $queryStr . '&' : '?');

$hayFiltro = $busqueda !== '' || $filterBrand !== '' || $filterModel !== '';
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Explorar Base de Datos - Catálogo TAC</title>
    <link rel="stylesheet" href="assets/css/styles.css">
    <style>
        table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
            font-size: 14px;
        }

        th,
        td {
            padding: 10px 12px;
            text-align: left;
            border-bottom: 1px solid #e5e7eb;
        }

        th {
            background: #f0f9ff;
            color: #004c99;
            font-weight: 700;
            position: sticky;
            top: 0;
        }

        tbody tr:hover td {
            background: #fafafa;
        }

        .pagination {
            display: flex;
            gap: 8px;
            margin: 20px 0;
            flex-wrap: wrap;
            align-items: center;
        }

        .pagination a,
        .pagination span {
            padding: 8px 14px;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            text-decoration: none;
            background: white;
            color: #0066cc;
            font-weight: 600;
        }

        .pagination a:hover {
            background: #f0f9ff;
            border-color: #0066cc;
        }

        .pagination .active {
            background: #0066cc;
            color: white;
            border-color: #0066cc;
        }

        .pagination .info {
            margin-left: auto;
            color: #666;
            font-weight: 500;
            border: none;
            padding: 8px 0;
            background: transparent;
        }

        .filters {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr auto;
            gap: 12px;
            margin-bottom: 15px;
            align-items: end;
        }

        @media (max-width: 900px) {
            .filters {
                grid-template-columns: 1fr 1fr;
            }
        }

        @media (max-width: 600px) {
            .filters {
                grid-template-columns: 1fr;
            }
        }

        select.input {
            appearance: none;
            background-image: url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%23666' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'><polyline points='6 9 12 15 18 9'></polyline></svg>");
            background-repeat: no-repeat;
            background-position: right 12px center;
            background-size: 18px;
            padding-right: 42px;
        }

        .btn-secondary {
            display: inline-block;
            padding: 11px 20px;
            background: #6b7280;
            color: white;
            border-radius: 6px;
            text-decoration: none;
            font-weight: 600;
            border: none;
            cursor: pointer;
            text-align: center;
        }

        .btn-secondary:hover {
            background: #4b5563;
        }

        .filters-actions {
            display: flex;
            gap: 8px;
        }

        .chip {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 999px;
            background: #ecfdf5;
            color: #065f46;
            font-family: monospace;
            font-weight: 600;
            font-size: 13px;
        }

        .summary-bar {
            background: #f8fafc;
            padding: 12px 16px;
            border-radius: 8px;
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
            margin-bottom: 15px;
            font-size: 14px;
            color: #475569;
        }

        .summary-bar strong {
            color: #0f172a;
        }

        .empty-state {
            text-align: center;
            padding: 50px 20px;
            color: #6b7280;
        }

        .empty-state h3 {
            color: #1f2937;
            margin-bottom: 8px;
        }
    </style>
</head>

<body>
    <main class="page">
        <div class="container">
            <section class="hero">
                <span class="eyebrow">Catálogo</span>
                <h1>Explorar Base de Datos</h1>
                <p class="lead">Navega por tu catálogo de TACs con filtros por Marca, Modelo o búsqueda de texto.</p>
            </section>

            <section class="card">
                <form class="filters" method="get" action="browse.php">
                    <div>
                        <label class="field-label" for="q">🔎 Búsqueda de texto</label>
                        <input class="input" type="text" id="q" name="q"
                            value="<?= htmlspecialchars($busqueda) ?>"
                            placeholder="Buscar por TAC, marca, modelo o variante...">
                    </div>
                    <div>
                        <label class="field-label" for="brand">🏷️ Marca</label>
                        <select class="input" id="brand" name="brand">
                            <option value="">Todas las marcas</option>
                        </select>
                    </div>
                    <div>
                        <label class="field-label" for="model">📱 Modelo</label>
                        <select class="input" id="model" name="model" disabled>
                            <option value="">Todos los modelos</option>
                        </select>
                    </div>
                    <div class="filters-actions">
                        <button class="button" type="submit" style="white-space: nowrap;">Aplicar filtros</button>
                        <?php if ($hayFiltro): ?>
                            <a href="browse.php" class="btn-secondary" type="button" style="white-space: nowrap;">Limpiar</a>
                        <?php endif; ?>
                    </div>
                </form>

                <div class="summary-bar">
                    <span>📊 <strong><?= number_format((int)$total, 0, ',', '.') ?></strong> resultados mostrados</span>
                    <span>🗂️ Base total: <strong><?= number_format($totalGeneral, 0, ',', '.') ?></strong> dispositivos</span>
                    <?php if ($filterBrand !== ''): ?>
                        <span>✅ Marca: <strong><?= htmlspecialchars($filterBrand) ?></strong></span>
                    <?php endif; ?>
                    <?php if ($filterModel !== ''): ?>
                        <span>✅ Modelo: <strong><?= htmlspecialchars($filterModel) ?></strong></span>
                    <?php endif; ?>
                    <?php if ($busqueda !== ''): ?>
                        <span>🔎 Texto: <strong><?= htmlspecialchars($busqueda) ?></strong></span>
                    <?php endif; ?>
                </div>

                <?php if (empty($dispositivos)): ?>
                    <div class="empty-state">
                        <h3>😕 No se encontraron dispositivos</h3>
                        <p>Prueba a cambiar los filtros o limpiar la búsqueda.</p>
                        <?php if ($hayFiltro): ?>
                            <p style="margin-top: 15px;"><a class="button" href="browse.php">Mostrar todo el catálogo</a></p>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th style="width: 120px;">TAC</th>
                                <th style="width: 160px;">Marca</th>
                                <th>Modelo</th>
                                <th>Variante</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($dispositivos as $d): ?>
                                <tr>
                                    <td><span class="chip"><?= htmlspecialchars($d['tac']) ?></span></td>
                                    <td><?= htmlspecialchars($d['brand']) ?></td>
                                    <td><?= htmlspecialchars($d['model']) ?></td>
                                    <td style="color: #666;"><?= htmlspecialchars((string)$d['variant']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <?php if ($totalPaginas > 1): ?>
                        <div class="pagination">
                            <?php if ($pagina > 1): ?>
                                <a href="<?= $pagBase ?>page=1">⤴ Primera</a>
                                <a href="<?= $pagBase ?>page=<?= $pagina - 1 ?>">← Anterior</a>
                            <?php endif; ?>

                            <?php for ($i = max(1, $pagina - 4); $i <= min($totalPaginas, $pagina + 4); $i++): ?>
                                <?php if ($i === $pagina): ?>
                                    <span class="active"><?= $i ?></span>
                                <?php else: ?>
                                    <a href="<?= $pagBase ?>page=<?= $i ?>"><?= $i ?></a>
                                <?php endif; ?>
                            <?php endfor; ?>

                            <?php if ($pagina < $totalPaginas): ?>
                                <a href="<?= $pagBase ?>page=<?= $pagina + 1 ?>">Siguiente →</a>
                                <a href="<?= $pagBase ?>page=<?= $totalPaginas ?>">Última ⤵</a>
                            <?php endif; ?>

                            <span class="info">Página <?= $pagina ?> de <?= $totalPaginas ?></span>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <p style="margin-top: 30px;">
                    <a href="index.php">← Volver a la consulta de IMEI</a>
                </p>
            </section>
        </div>
    </main>

    <script>
        // === Carga dinámica de marcas y modelos usando api.php ===
        (async function() {
            const brandSelect = document.getElementById('brand');
            const modelSelect = document.getElementById('model');
            const selectedBrand = <?= json_encode($filterBrand, JSON_UNESCAPED_UNICODE) ?>;
            const selectedModel = <?= json_encode($filterModel, JSON_UNESCAPED_UNICODE) ?>;

            async function loadBrands() {
                try {
                    const res = await fetch('api.php?action=brands');
                    const data = await res.json();
                    if (data.ok && Array.isArray(data.brands)) {
                        brandSelect.innerHTML = '<option value="">Todas las marcas</option>' +
                            data.brands.map(b =>
                                `<option value="${b.replace(/"/g, '&quot;')}">${b}</option>`
                            ).join('');
                        if (selectedBrand) {
                            brandSelect.value = selectedBrand;
                            await loadModels(selectedBrand);
                        }
                    }
                } catch (e) {
                    brandSelect.innerHTML = '<option value="">⚠️ Error cargando marcas</option>';
                    console.error(e);
                }
            }

            async function loadModels(brand) {
                modelSelect.disabled = true;
                modelSelect.innerHTML = '<option value="">⏳ Cargando modelos...</option>';
                try {
                    const res = await fetch('api.php?action=models&brand=' + encodeURIComponent(brand));
                    const data = await res.json();
                    if (data.ok && Array.isArray(data.models)) {
                        if (data.models.length === 0) {
                            modelSelect.innerHTML = '<option value="">— Sin modelos —</option>';
                        } else {
                            modelSelect.innerHTML = '<option value="">Todos los modelos</option>' +
                                data.models.map(m =>
                                    `<option value="${m.replace(/"/g, '&quot;')}">${m}</option>`
                                ).join('');
                            if (selectedModel) modelSelect.value = selectedModel;
                            modelSelect.disabled = false;
                        }
                    } else {
                        modelSelect.innerHTML = '<option value="">⚠️ Error cargando</option>';
                    }
                } catch (e) {
                    modelSelect.innerHTML = '<option value="">⚠️ Error cargando</option>';
                    console.error(e);
                }
            }

            brandSelect.addEventListener('change', async (e) => {
                const brand = e.target.value;
                if (brand) {
                    await loadModels(brand);
                } else {
                    modelSelect.disabled = true;
                    modelSelect.innerHTML = '<option value="">Todos los modelos</option>';
                }
            });

            await loadBrands();
        })();
    </script>
</body>

</html>