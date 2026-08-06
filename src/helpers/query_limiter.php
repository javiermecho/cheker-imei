<?php

declare(strict_types=1);

/**
 * Helper para limitar consultas por IP o usuario
 */

if (!function_exists('getIpAddress')) {
    function getIpAddress(): string
    {
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            return $_SERVER['HTTP_CLIENT_IP'];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            return $_SERVER['HTTP_X_FORWARDED_FOR'];
        } else {
            return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        }
    }
}

if (!function_exists('checkQueryLimit')) {
    /**
     * Verifica si el usuario o IP tiene consultas disponibles.
     * Retorna un array con ['can_query' => bool, 'remaining' => int, 'plan' => string, 'limit' => int]
     *
     * Niveles de permiso:
     *   anonimo   = sin registro               : 2 consultas / dia
     *   basic     = registrado NO premium      : 5 consultas / dia
     *   premium   = registrado is_subscribed=1 : ILIMITADAS
     *   admin     = role='admin'               : ILIMITADAS
     */
    function checkQueryLimit(PDO $pdo): array
    {
        $ip = getIpAddress();
        $userId = getCurrentUserId();
        $today = date('Y-m-d');

        $plan = 'anonimo';
        $limit = 2;

        if ($userId !== null) {
            try {
                $userIsAdmin = isAdmin($pdo, $userId);
            } catch (Throwable $e) {
                $userIsAdmin = false;
            }
            try {
                $userIsSubscribed = isSubscribed($pdo, $userId);
            } catch (Throwable $e) {
                $userIsSubscribed = false;
            }

            if ($userIsAdmin) {
                $plan = 'admin';
                return ['can_query' => true, 'remaining' => 99999, 'unlimited' => true, 'plan' => $plan, 'limit' => 0];
            }
            if ($userIsSubscribed) {
                $plan = 'premium';
                return ['can_query' => true, 'remaining' => 99999, 'unlimited' => true, 'plan' => $plan, 'limit' => 0];
            }
            $plan = 'basic';
            $limit = 5;
        }

        $sql = 'SELECT SUM(query_count) AS total FROM query_logs 
                WHERE ip_address = :ip AND query_date = :date 
                AND (user_id = :user_id_exact OR user_id IS NULL)';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            'ip' => $ip,
            'date' => $today,
            'user_id_exact' => $userId ?? 0
        ]);
        $log = $stmt->fetch();

        $count = $log ? (int)$log['total'] : 0;
        $remaining = max(0, $limit - $count);

        return [
            'can_query' => $count < $limit,
            'remaining' => $remaining,
            'used' => $count,
            'plan' => $plan,
            'limit' => $limit,
        ];
    }
}

if (!function_exists('incrementQueryCount')) {
    function incrementQueryCount(PDO $pdo): void
    {
        $ip = getIpAddress();
        $userId = getCurrentUserId();
        $today = date('Y-m-d');

        if ($userId !== null) {
            try {
                $userIsAdmin2 = isAdmin($pdo, $userId);
            } catch (Throwable $e) {
                $userIsAdmin2 = false;
            }
            try {
                $userIsSubscribed2 = isSubscribed($pdo, $userId);
            } catch (Throwable $e) {
                $userIsSubscribed2 = false;
            }
            if ($userIsAdmin2 || $userIsSubscribed2) {
                return;
            }
        }

        $sql = 'INSERT INTO query_logs (ip_address, user_id, query_date, query_count) 
                VALUES (:ip, :user_id, :date, 1) 
                ON DUPLICATE KEY UPDATE query_count = query_count + 1';

        $stmt = $pdo->prepare($sql);
        $stmt->execute(['ip' => $ip, 'user_id' => $userId, 'date' => $today]);
    }
}
