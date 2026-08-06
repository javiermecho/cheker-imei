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
$userId = (int)getCurrentUserId();
$subscribed = isSubscribed($pdo, $userId);

$userEmail = '';
try {
    $stmtE = $pdo->prepare("SELECT email FROM users WHERE id = :uid LIMIT 1");
    $stmtE->execute(['uid' => $userId]);
    $rowE = $stmtE->fetch(PDO::FETCH_ASSOC);
    if ($rowE && !empty($rowE['email'])) {
        $userEmail = trim((string)$rowE['email']);
    }
} catch (Throwable $e) {
    $userEmail = '';
}

$waNumber = '54223544491';
$waTextBase = 'Hola FULLCELUS 👋%0A%0AQuiero contratar el PLAN PRO de consultas ILIMITADAS.'
    . '%0A%0APromoción vigente:%0A• USD 13 (transferencia / Wise)%0A• $ 20.000 ARS (Mercado Pago / transferencia)';
if ($userEmail !== '') {
    $waTextBase .= '%0A%0AMi email registrado: ' . rawurlencode($userEmail)
        . '%0AMi ID de usuario: #' . $userId;
}
$waTextBase .= '%0A%0AGracias!';
$whatsappLink = 'https://wa.me/' . $waNumber . '?text=' . $waTextBase;

?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FULLCELUS · Plan PRO · Consultas Ilimitadas</title>
    <link rel="stylesheet" href="assets/css/styles.css?v=28">
    <script>
        (function () {
            try { var t = localStorage.getItem('theme') || 'light'; document.documentElement.setAttribute('data-theme', t); }
            catch (e) { document.documentElement.setAttribute('data-theme', 'light'); }
        })();
    </script>
    <style>
        .promo-wrap {
            max-width: 1120px;
            margin: 0 auto;
            padding: 24px 0 40px;
        }
        .promo-hero {
            text-align: center;
            padding: 28px 24px 6px;
        }
        .promo-eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 7px 14px;
            border-radius: 999px;
            background: rgba(15, 95, 140, 0.08);
            border: 1px solid rgba(15, 95, 140, 0.18);
            color: #0f5f8c;
            font-size: 0.88rem;
            font-weight: 600;
            letter-spacing: 0.01em;
            margin-bottom: 20px;
        }
        [data-theme="dark"] .promo-eyebrow {
            background: rgba(56, 189, 248, 0.10);
            border-color: rgba(56, 189, 248, 0.22);
            color: #7dd3fc;
        }
        .promo-title {
            font-size: clamp(2rem, 4vw, 2.8rem);
            font-weight: 800;
            line-height: 1.15;
            letter-spacing: -0.02em;
            color: var(--text-strong);
            margin: 0 0 14px;
        }
        .promo-subtitle {
            font-size: 1.08rem;
            color: var(--text);
            max-width: 640px;
            margin: 0 auto 40px;
            line-height: 1.6;
        }
        .promo-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 24px;
            padding: 0 20px 30px;
        }
        .promo-card {
            border-radius: 20px;
            border: 1px solid var(--border-soft);
            background: var(--surface);
            padding: 34px 30px 30px;
            display: flex;
            flex-direction: column;
            gap: 22px;
            transition: all 0.2s ease;
            position: relative;
        }
        .promo-card:hover {
            border-color: var(--border);
            transform: translateY(-1px);
        }
        .promo-card.pro-card {
            border: 1.5px solid rgba(15, 95, 140, 0.35);
            background: linear-gradient(180deg, rgba(15,95,140,0.04) 0%, var(--surface) 55%);
            box-shadow: 0 8px 32px rgba(15, 95, 140, 0.10);
            transform: translateY(-3px);
        }
        [data-theme="dark"] .promo-card.pro-card {
            border-color: rgba(56, 189, 248, 0.30);
            background: linear-gradient(180deg, rgba(56,189,248,0.08) 0%, var(--surface) 55%);
            box-shadow: 0 8px 40px rgba(56, 189, 248, 0.14);
        }
        .promo-badge {
            position: absolute;
            top: 16px;
            right: 22px;
            padding: 6px 12px;
            border-radius: 10px;
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.03em;
            background: rgba(220, 38, 38, 0.09);
            color: #b91c1c;
            border: 1px solid rgba(220, 38, 38, 0.22);
        }
        [data-theme="dark"] .promo-badge {
            background: rgba(248, 113, 113, 0.10);
            color: #fca5a5;
            border-color: rgba(248, 113, 113, 0.25);
        }
        .promo-plan-row {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
        }
        .promo-plan-name {
            font-size: 1.45rem;
            font-weight: 700;
            letter-spacing: -0.01em;
            color: var(--text-strong);
            margin: 0;
        }
        .promo-plan-tag {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 0.8rem;
            padding: 4px 10px;
            border-radius: 8px;
            background: rgba(71, 85, 105, 0.08);
            color: #475569;
            border: 1px solid rgba(71, 85, 105, 0.18);
            font-weight: 600;
            margin-top: 4px;
        }
        [data-theme="dark"] .promo-plan-tag {
            background: rgba(148, 163, 184, 0.10);
            color: #cbd5e1;
            border-color: rgba(148, 163, 184, 0.20);
        }
        .promo-plan-desc {
            font-size: 0.96rem;
            color: var(--text);
            opacity: 0.90;
            line-height: 1.55;
            margin: 0;
        }
        .promo-price-wrap {
            padding: 18px 0 4px;
            border-top: 1px solid var(--border-soft);
            border-bottom: 1px solid var(--border-soft);
        }
        .promo-price-free {
            font-size: 2.6rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: var(--text-strong);
            line-height: 1;
        }
        .promo-price-free span {
            font-size: 0.95rem;
            font-weight: 500;
            color: var(--muted);
            margin-left: 4px;
            letter-spacing: 0;
        }
        .promo-prices {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .promo-price-line {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 14px;
        }
        .promo-amount {
            font-size: 2.3rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: var(--primary-strong);
            line-height: 1;
        }
        .promo-amount small {
            font-size: 0.95rem;
            font-weight: 500;
            color: var(--muted);
            margin-left: 2px;
        }
        .promo-currency-tag {
            font-size: 0.82rem;
            font-weight: 600;
            padding: 4px 10px;
            border-radius: 8px;
            color: var(--muted);
            background: rgba(71, 85, 105, 0.07);
            border: 1px solid rgba(71, 85, 105, 0.14);
        }
        [data-theme="dark"] .promo-currency-tag {
            background: rgba(148, 163, 184, 0.08);
            border-color: rgba(148, 163, 184, 0.18);
            color: #cbd5e1;
        }
        .promo-per {
            font-size: 0.88rem;
            color: var(--muted);
            margin-top: 8px;
        }
        .promo-features {
            list-style: none;
            padding: 0;
            margin: 0;
            display: flex;
            flex-direction: column;
            gap: 13px;
        }
        .promo-features li {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            font-size: 0.96rem;
            color: var(--text);
            line-height: 1.5;
        }
        .promo-check {
            flex: 0 0 auto;
            margin-top: 2px;
            color: #0f766e;
        }
        [data-theme="dark"] .promo-check {
            color: #5eead4;
        }
        .promo-check.no {
            color: #94a3b8;
            opacity: 0.7;
        }
        .promo-features strong {
            color: var(--text-strong);
            font-weight: 700;
        }
        .promo-cta-wrap {
            margin-top: auto;
            padding-top: 4px;
        }
        .promo-btn-whatsapp {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            width: 100%;
            padding: 16px 20px;
            border-radius: 14px;
            background: rgba(37, 211, 102, 0.12);
            border: 1.5px solid rgba(37, 211, 102, 0.32);
            color: #166534;
            text-decoration: none;
            font-size: 1.05rem;
            font-weight: 700;
            line-height: 1.2;
            transition: all 0.18s ease;
            text-align: center;
        }
        .promo-btn-whatsapp:hover {
            background: rgba(37, 211, 102, 0.18);
            border-color: rgba(22, 101, 52, 0.45);
            transform: translateY(-1px);
            color: #14532d;
        }
        [data-theme="dark"] .promo-btn-whatsapp {
            background: rgba(34, 197, 94, 0.14);
            border-color: rgba(34, 197, 94, 0.34);
            color: #86efac;
        }
        [data-theme="dark"] .promo-btn-whatsapp:hover {
            background: rgba(34, 197, 94, 0.20);
            border-color: rgba(134, 239, 172, 0.45);
            color: #bbf7d0;
        }
        .promo-btn-ghost {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            width: 100%;
            padding: 15px 18px;
            border-radius: 14px;
            background: rgba(71, 85, 105, 0.06);
            border: 1px solid rgba(71, 85, 105, 0.18);
            color: #475569;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.98rem;
            transition: all 0.18s ease;
        }
        .promo-btn-ghost:hover {
            background: rgba(71, 85, 105, 0.10);
            color: var(--primary-strong);
            border-color: rgba(15, 95, 140, 0.28);
        }
        [data-theme="dark"] .promo-btn-ghost {
            background: rgba(148, 163, 184, 0.08);
            color: #cbd5e1;
            border-color: rgba(148, 163, 184, 0.22);
        }
        [data-theme="dark"] .promo-btn-ghost:hover {
            background: rgba(56, 189, 248, 0.10);
            color: #7dd3fc;
            border-color: rgba(56, 189, 248, 0.30);
        }
        .promo-alert-pro {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 14px 18px;
            border-radius: 14px;
            background: rgba(5, 150, 105, 0.08);
            border: 1px solid rgba(5, 150, 105, 0.24);
            color: #047857;
            font-weight: 700;
            text-align: center;
            justify-content: center;
        }
        [data-theme="dark"] .promo-alert-pro {
            background: rgba(16, 185, 129, 0.10);
            border-color: rgba(16, 185, 129, 0.28);
            color: #6ee7b7;
        }
        .promo-note {
            margin-top: 26px;
            padding: 16px 20px;
            border-radius: 14px;
            background: rgba(15, 23, 42, 0.03);
            border: 1px solid rgba(148, 163, 184, 0.20);
            font-size: 0.92rem;
            color: var(--text);
            line-height: 1.6;
            max-width: 1080px;
            margin-left: 20px;
            margin-right: 20px;
        }
        [data-theme="dark"] .promo-note {
            background: rgba(15, 23, 42, 0.35);
            border-color: rgba(51, 65, 85, 0.6);
            color: #cbd5e1;
        }
        .promo-note strong {
            color: var(--text-strong);
        }
    </style>
</head>

<body>
    <header class="main-header">
        <div class="container header-content">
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
                <a href="index.php" class="nav-link">Volver al inicio</a>
                <a href="logout.php" class="nav-link">Cerrar sesión</a>
            </nav>
        </div>
    </header>

    <main class="page" style="padding-top: 12px;">
        <div class="container" style="padding: 0;">
            <section class="card promo-wrap" style="padding: 20px 0 10px; overflow: visible;">
                <div class="promo-hero">
                    <span class="promo-eyebrow">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                        Promoción LIMITADA · Plan PRO
                    </span>
                    <h1 class="promo-title">Actualizá a PLAN PRO · Consultas ILIMITADAS</h1>
                    <p class="promo-subtitle">
                        Dejá de contar cuántas consultas te quedan. Accedé a la base completa
                        de IMEIs y modelos, sin límites diarios y con soporte directo por WhatsApp.
                    </p>
                </div>

                <div class="promo-grid">
                    <!-- ================ PLAN GRATUITO ================ -->
                    <div class="promo-card">
                        <div class="promo-plan-row">
                            <div>
                                <h2 class="promo-plan-name">Plan Gratuito</h2>
                                <div style="margin-top: 8px;">
                                    <span class="promo-plan-tag">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                                        Cuenta Básica
                                    </span>
                                </div>
                            </div>
                        </div>
                        <p class="promo-plan-desc">Para probar FULLCELUS o usarlo de forma ocasional.</p>

                        <div class="promo-price-wrap">
                            <div class="promo-price-free">$0 <span>/ siempre</span></div>
                            <div class="promo-per">Sin tarjeta · Sin cobros</div>
                        </div>

                        <ul class="promo-features">
                            <li>
                                <svg class="promo-check" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                                <span><strong>5 consultas</strong> por día (límite diario)</span>
                            </li>
                            <li>
                                <svg class="promo-check" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                                <span>Búsqueda por <strong>IMEI</strong> y <strong>Modelo</strong></span>
                            </li>
                            <li>
                                <svg class="promo-check" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                                <span>Historial de tus búsquedas</span>
                            </li>
                            <li>
                                <svg class="promo-check no" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                                <span>Sin ficha técnica completa</span>
                            </li>
                            <li>
                                <svg class="promo-check no" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                                <span>Sin soporte prioritario</span>
                            </li>
                        </ul>

                        <div class="promo-cta-wrap">
                            <?php if (!$subscribed): ?>
                                <a href="index.php" class="promo-btn-ghost" style="margin-top: auto;">
                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 9-9"/><path d="M3 4v5h5"/></svg>
                                    Volver al inicio (ya estás en este plan)
                                </a>
                            <?php else: ?>
                                <div class="promo-alert-pro">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                                    Ya tenés el plan PRO
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- ================ PLAN PRO PROMOCIONAL ================ -->
                    <div class="promo-card pro-card">
                        <span class="promo-badge">⚡ PROMO</span>
                        <div class="promo-plan-row">
                            <div>
                                <h2 class="promo-plan-name" style="color: var(--primary-strong);">Plan PRO</h2>
                                <div style="margin-top: 8px;">
                                    <span class="promo-plan-tag" style="background: rgba(15,95,140,0.08); color: var(--primary-strong); border-color: rgba(15,95,140,0.22);">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                                        Consultas ILIMITADAS
                                    </span>
                                </div>
                            </div>
                        </div>
                        <p class="promo-plan-desc">Para locales, técnicos y revendedores que necesitan usar FULLCELUS todos los días.</p>

                        <div class="promo-price-wrap">
                            <div class="promo-prices">
                                <div class="promo-price-line">
                                    <div class="promo-amount">$ 20.000 <small>ARS</small></div>
                                    <span class="promo-currency-tag">Mercado Pago · Transferencia</span>
                                </div>
                                <div class="promo-price-line">
                                    <div class="promo-amount">u$s 13 <small>USD</small></div>
                                    <span class="promo-currency-tag">Wise · Cripto · Internacional</span>
                                </div>
                            </div>
                            <div class="promo-per">Pago único · Acceso inmediato · Sin renovación automática</div>
                        </div>

                        <ul class="promo-features">
                            <li>
                                <svg class="promo-check" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                                <span><strong>Consultas ILIMITADAS</strong> · Sin tope diario, nunca más "límite alcanzado".</span>
                            </li>
                            <li>
                                <svg class="promo-check" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                                <span>Ficha técnica COMPLETA · pantalla, chipset, cámaras y batería.</span>
                            </li>
                            <li>
                                <svg class="promo-check" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                                <span>Base TAC actualizada constantemente con nuevos modelos.</span>
                            </li>
                            <li>
                                <svg class="promo-check" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                                <span>Historial completo y permanente de todas tus consultas.</span>
                            </li>
                            <li>
                                <svg class="promo-check" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                                <span><strong>Soporte directo por WhatsApp</strong> · respuesta rápida el mismo día.</span>
                            </li>
                            <li>
                                <svg class="promo-check" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                                <span>Acceso a novedades y funciones PRO exclusivas antes que nadie.</span>
                            </li>
                        </ul>

                        <div class="promo-cta-wrap">
                            <?php if ($subscribed): ?>
                                <div class="promo-alert-pro">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                                    PLAN PRO ACTIVO · ¡Gracias por confiar!
                                </div>
                            <?php else: ?>
                                <a href="<?= htmlspecialchars($whatsappLink, ENT_QUOTES, 'UTF-8') ?>"
                                   target="_blank"
                                   rel="noopener noreferrer"
                                   class="promo-btn-whatsapp">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                                    <div style="display:flex; flex-direction:column; align-items:flex-start; gap:2px; line-height:1.1;">
                                        <span style="font-size: 1.02rem;">Contratar Plan PRO · WhatsApp</span>
                                        <span style="font-size: 0.82rem; font-weight: 500; opacity:0.9;">$ 20.000 ARS · u$s 13 · Respuesta inmediata</span>
                                    </div>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="promo-note" role="note" style="margin-top: 4px;">
                    <strong>¿Cómo funciona?</strong> Clickeás el botón verde y se abre WhatsApp con el mensaje pre-cargado
                    (incluye tu email y ID automáticamente). Te pasamos los datos de pago y <strong>en menos de 10 minutos</strong>
                    activamos tu PLAN PRO desde el panel de administración.
                    Sin cuotas, sin suscripción mensual. <strong>Pago único.</strong>
                </div>
            </section>
        </div>
    </main>
    <script src="assets/js/app.js?v=28"></script>
</body>

</html>
