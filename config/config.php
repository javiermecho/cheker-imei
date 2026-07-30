<?php

declare(strict_types=1);

/**
 * Edita estos valores antes de subir el proyecto a producción.
 * También puedes definir variables de entorno si tu hosting lo permite.
 */
if (!function_exists('appConfig')) {
    function appConfig(): array
    {
        return [
            'app' => [
                'name' => 'Consulta IMEI',
                'debug' => filter_var(getenv('APP_DEBUG') ?: 'true', FILTER_VALIDATE_BOOL),
                'history_limit' => 5,
                'imei_api_key' => getenv('IMEI_API_KEY') ?: '', // Clave API de IMEI.info
            ],
            'db' => [
                'host' => getenv('DB_HOST') ?: 'localhost',
                'port' => getenv('DB_PORT') ?: '3306',
                'name' => getenv('DB_NAME') ?: 'imei_catalog',
                'user' => getenv('DB_USER') ?: 'root',
                'pass' => getenv('DB_PASS') ?: '',
                'charset' => 'utf8mb4',
            ],
        ];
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

        $pdo = new PDO(
            $dsn,
            $config['user'],
            $config['pass'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );

        return $pdo;
    }
}
