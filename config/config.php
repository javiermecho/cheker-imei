<?php

declare(strict_types=1);

/**
 * Edita estos valores antes de subir el proyecto a producción.
 * También puedes definir variables de entorno si tu hosting lo permite.
 *
 *   ┌─────────────────────────────────────────────────────────────┐
 *   │  TIP HOSTINGER: También podés editar las credenciales        │
 *   │  desde el navegador SIN tocar este archivo. Subí el archivo │
 *   │  setup_db_configurator.php a tu hosting y entrá:            │
 *   │     https://tudominio/setup_db_configurator.php             │
 *   │  Te permite pegar los 4 datos y escribe config.php por vos. │
 *   └─────────────────────────────────────────────────────────────┘
 */
if (!function_exists('appConfig')) {
    function appConfig(): array
    {
        return [
            'app' => [
                'name' => 'FULLCELUS',
                'debug' => filter_var(getenv('APP_DEBUG') ?: 'true', FILTER_VALIDATE_BOOL),
                'history_limit' => 5,
                'imei_api_key' => getenv('IMEI_API_KEY') ?: '',
            ],
            'db' => [
                'host'    => getenv('DB_HOST')    ?: 'localhost',
                'port'    => getenv('DB_PORT')    ?: '3306',
                'name'    => getenv('DB_NAME')    ?: 'imei_catalog',
                'user'    => getenv('DB_USER')    ?: 'root',
                'pass'    => getenv('DB_PASS')    ?: '',
                'charset' => 'utf8mb4',
            ],
        ];
    }
}

if (!function_exists('isDevEnvironment')) {
    function isDevEnvironment(): bool
    {
        $cfg = appConfig();
        $env = $cfg['app']['environment'] ?? 'dev';
        return strtolower(trim((string)$env)) !== 'prod' && strtolower(trim((string)$env)) !== 'production';
    }
}

if (!function_exists('renderFriendlyDbError')) {
    function renderFriendlyDbError(array $config, Throwable $ex): never
    {
        $host = htmlspecialchars($config['host']);
        $port = htmlspecialchars($config['port']);
        $name = htmlspecialchars($config['name']);
        $user = htmlspecialchars($config['user']);
        $passSet = !empty($config['pass']);
        $message = htmlspecialchars($ex->getMessage());
        $trace = htmlspecialchars((string)$ex);

        $suggestions = [];

        if (stripos($message, 'Access denied') !== false || stripos($message, 'using password:') !== false) {
            $suggestions[] = [
                'title' => '🔐 Credenciales incorrectas (usuario / contraseña)',
                'steps' => [
                    'Abrí hPanel Hostinger → <strong>Databases → MySQL Databases</strong>',
                    'Verificá el <strong>Username</strong> (normalmente u123456_cheker) y no el nombre de tu cuenta Hostinger.',
                    'Verificá la contraseña: click en "Show / Change password".',
                    'Pegalo en <code>config/config.php</code> o usá el <strong>Configurador DB</strong> (ver abajo).'
                ]
            ];
        }

        if (stripos($message, 'Unknown database') !== false) {
            $suggestions[] = [
                'title' => '❌ La base de datos no existe o el nombre está MAL ESCRITO',
                'steps' => [
                    'hPanel → MySQL Databases: copiá el nombre exacto que aparece en "Database Name".',
                    'Si no existe la creás ahí mismo (Create database).'
                ]
            ];
        }

        if (stripos($message, 'Connection refused') !== false || stripos($message, 'timed out') !== false || stripos($message, 'No such host') !== false || (stripos($message, "can't connect to MySQL") !== false)) {
            $suggestions[] = [
                'title' => '🌐 HOST / PUERTO incorrecto (NO es "localhost" en Hostinger!)',
                'steps' => [
                    'hPanel → MySQL Databases: copiá el valor exacto de <strong>MySQL Host Name</strong> (es algo como <code>mysqlXXXX.db.jetblack.XXXX.hostinger-hp-infra.cloud</code> o una IP numérica).',
                    'NUNCA uses "localhost" en Hostinger a menos que Hostinger lo especifique así ahí mismo.',
                ]
            ];
        }

        if (stripos($message, "Base table or view not found") !== false || stripos($message, "doesn't exist") !== false) {
            $suggestions[] = [
                'title' => '📋 Falta importar tablas en la BD',
                'steps' => [
                    'Abrí phpMyAdmin desde hPanel (dentro de MySQL Databases).',
                    'Selecciona tu BD → pestaña IMPORT.',
                    'Importá primero <code>database/users_and_logs.sql</code> (crea users y query_logs).',
                    'Luego importá el SQL con la tabla <code>device_tac_catalog</code>.',
                    'Finalmente corré en la pestaña SQL: <code>ALTER TABLE users ADD COLUMN IF NOT EXISTS role ENUM(\'user\',\'admin\') NOT NULL DEFAULT \'user\';</code>'
                ]
            ];
        }

        if (empty($config['pass'])) {
            $suggestions[] = [
                'title' => '⚠️ Contraseña VACÍA detectada',
                'steps' => [
                    'Tu config tiene <code>pass = \'\'</code> (vacia). Hostinger NUNCA permite contraseña vacía en MySQL, ni tampoco usuario "root".',
                    'Copialas desde hPanel. Hostinger te da usuario tipo <code>u12345_cheker</code> y contraseña generada por ellos.'
                ]
            ];
        }

        if (strtolower($config['user']) === 'root') {
            $suggestions[] = [
                'title' => '⚠️ Usuario "root" detectado',
                'steps' => [
                    'Hostinger NO te da usuario "root" para tus webs. El usuario siempre empieza por <code>uNOMBRE_xxxx</code> (ej: u12345_cheker).',
                    'Copialo desde hPanel MySQL Databases y pegalo en la config.'
                ]
            ];
        }

        if (strtolower($config['host']) === 'localhost') {
            $suggestions[] = [
                'title' => '⚠️ Host = "localhost" (probablemente INCORRECTO)',
                'steps' => [
                    'En XAMPP local sí es localhost, pero en Hostinger es casi siempre un HOST remoto tipo <code>mysqlXXXX.db.xxxxx.infra.cloud</code> o una IP.',
                    'Verificalo en hPanel MySQL Databases → "MySQL Host Name" y pegalo EXACTO (sin agregar http, nada).'
                ]
            ];
        }

        if (count($suggestions) === 0) {
            $suggestions[] = [
                'title' => '💡 Revisión general',
                'steps' => [
                    'Asegurate de tener PHP >= 8.1 en hPanel → Websites → Advanced → PHP Configuration.',
                    'Subí <code>diagnostico_hostinger.php</code> y abrilo: te dirá TODO chequeado en verde/rojo.',
                    'O usá el Configurador DB (link abajo) para generar config.php sin tocar el editor.'
                ]
            ];
        }

        $html = <<<HTML
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex,nofollow">
<title>FULLCELUS · Error de Base de Datos</title>
<style>
    * { box-sizing: border-box; }
    body { margin:0; font-family: system-ui, -apple-system, Arial, sans-serif; background:#0f172a; color:#e2e8f0; padding:24px; line-height:1.6; }
    .wrap { max-width:980px; margin:0 auto; }
    .hero { background:linear-gradient(180deg,#1e293b,#0f172a); border:1px solid #334155; border-radius:22px; padding:28px 30px; box-shadow:0 20px 50px rgba(0,0,0,.35);}
    h1 { color:#fecaca; margin:0 0 6px; font-size:1.8rem; display:flex; align-items:center; gap:10px; }
    .sub { color:#cbd5e1; margin-bottom:18px; }
    .db-card { background:#0f172a; border:1px dashed #475569; border-radius:16px; padding:18px 20px; margin:18px 0; display:grid; grid-template-columns: 1fr 1fr; gap:10px 18px;}
    .kv { font-size:.92rem; }
    .kv .k { color:#94a3b8; text-transform:uppercase; letter-spacing:.6px; font-size:.7rem;}
    .kv .v { color:#f8fafc; font-weight:700; word-break:break-all;}
    .kv .ok { color:#6ee7b7; font-weight:800;}
    .kv .bad { color:#f87171; font-weight:800;}
    .pill { display:inline-block; padding:3px 10px; border-radius:999px; font-size:.72rem; letter-spacing:.3px;}
    .pill-err { background:rgba(248,113,113,.12); border:1px solid #f87171; color:#fecaca; font-weight:800; margin-left:8px;}
    .sql-error { background:#020617; color:#fecaca; border:1px solid #334155; padding:14px 16px; border-radius:14px; font-family:"Consolas","Courier New",monospace; font-size:.84rem; white-space:pre-wrap; word-break:break-word; margin:12px 0 24px;}
    h2 { color:#7dd3fc; margin:30px 0 12px; font-size:1.15rem; }
    .card-sug { background:#1e293b; border:1px solid #334155; border-left:5px solid #f59e0b; border-radius:14px; padding:16px 20px; margin:12px 0;}
    .card-sug h3 { margin:0 0 8px; color:#fde68a; font-size:1rem;}
    .card-sug ol { margin:0 0 0 18px; padding:0;}
    .card-sug li { margin:6px 0; color:#e2e8f0;}
    code { background:#0f172a; color:#7dd3fc; padding:2px 7px; border-radius:6px; border:1px solid #334155; font-size:.82rem;}
    .cta-row { display:flex; flex-wrap:wrap; gap:10px; margin-top:22px;}
    .btn { display:inline-flex; align-items:center; gap:8px; padding:11px 16px; border-radius:14px; font-weight:800; text-decoration:none; color:#082f49; background:#7dd3fc; border:2px solid #0ea5e9; cursor:pointer; transition:.2s; font-size:.95rem;}
    .btn:hover { background:#38bdf8; transform:translateY(-1px);}
    .btn.alt { background:linear-gradient(135deg,#fbbf24,#f97316); color:#431407; border-color:#ea580c;}
    .btn.ghost { background:transparent; color:#e0f2fe; border:2px dashed #64748b;}
    strong { color:#fff; }
    details { background:#0f172a; padding:12px 16px; border-radius:12px; border:1px solid #334155; margin-top:14px;}
    summary { cursor:pointer; font-weight:800; color:#94a3b8;}
    hr { border: 0; border-top:1px dashed #334155; margin:24px 0;}
</style>
</head>
<body>
<div class="wrap">
    <div class="hero">
        <h1>🔒 No se pudo conectar a la Base de Datos <span class="pill pill-err">ERROR 500</span></h1>
        <p class="sub">No te preocupes: el error 500 se debe a un problema en las credenciales o en las tablas. Tenés toda la info para arreglarlo rápido 👇</p>

        <div class="db-card">
            <div class="kv"><div class="k">DB Host</div><div class="v">$host:$port</div></div>
            <div class="kv"><div class="k">DB Nombre</div><div class="v">$name</div></div>
            <div class="kv"><div class="k">DB Usuario</div><div class="v">$user</div></div>
            <div class="kv"><div class="k">Password set</div><div class="v">$passStatus</div></div>
        </div>

        <h2>❌ Error reportado por MySQL</h2>
        <div class="sql-error">$message</div>

        <h2>🩺 Soluciones sugeridas según tu error actual</h2>
HTML;

        foreach ($suggestions as $i => $s) {
            $steps = '';
            foreach ($s['steps'] as $st) {
                $steps .= '<li>' . $st . '</li>';
            }
            $html .= '<div class="card-sug"><h3>' . ($i + 1) . '. ' . htmlspecialchars($s['title']) . '</h3><ol>' . $steps . '</ol></div>';
        }

        $passBadge = $passSet
            ? '<span class="ok">✓ Establecida</span>'
            : '<span class="bad">⚠️ VACÍA (Hostinger NUNCA usa pass vacía!)</span>';

        $html .= <<<HTML
        <div class="cta-row">
            <a class="btn" href="diagnostico_hostinger.php">🩺 Abrir Diagnóstico Completo</a>
            <a class="btn alt" href="setup_db_configurator.php">⚙️ Configurar credenciales DB</a>
            <button class="btn ghost" onclick="location.reload()">🔄 Volver a probar</button>
        </div>

        <hr>
        <details>
            <summary>👤 Mostrar Stack Trace (para desarrollador / soporte Hostinger)</summary>
            <div class="sql-error">$trace</div>
        </details>

        <p style="margin-top:26px; color:#64748b; font-size:.8rem;">
            🔐 Seguridad: por tu seguridad la <strong>contraseña real NUNCA se muestra</strong> en esta pantalla.
            Tu config actual está en <code>config/config.php</code>.
        </p>
    </div>
</div>
</body>
</html>
HTML;
        $html = strtr($html, [
            '$host' => $host,
            '$port' => $port,
            '$name' => $name,
            '$user' => $user,
            '$passStatus' => $passBadge,
            '$message'  => $message,
            '$trace'    => $trace,
        ]);
        http_response_code(500);
        echo $html;
        exit(1);
    }
}

if (!function_exists('getPdo')) {
    function getPdo(): PDO
    {
        static $pdo = null;

        if ($pdo instanceof PDO) {
            return $pdo;
        }

        $config = appConfig()['db'];
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $config['host'],
            $config['port'],
            $config['name'],
            $config['charset']
        );

        try {
            $pdo = new PDO(
                $dsn,
                $config['user'],
                $config['pass'],
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                    PDO::ATTR_TIMEOUT            => 8,
                ]
            );
        } catch (Throwable $e) {
            renderFriendlyDbError($config, $e);
        }

        return $pdo;
    }
}
