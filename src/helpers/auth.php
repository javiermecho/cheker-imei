<?php

declare(strict_types=1);

/**
 * Helper para el sistema de autenticación y gestión de usuarios
 */

if (!function_exists('isLoggedIn')) {
    function isLoggedIn(): bool
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        return isset($_SESSION['user_id']);
    }
}

if (!function_exists('getCurrentUserId')) {
    function getCurrentUserId(): ?int
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        return $_SESSION['user_id'] ?? null;
    }
}

if (!function_exists('getCurrentUserEmail')) {
    function getCurrentUserEmail(): ?string
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        return $_SESSION['user_email'] ?? null;
    }
}

if (!function_exists('isSubscribed')) {
    function isSubscribed(PDO $pdo, int $userId): bool
    {
        $sql = 'SELECT is_subscribed, subscription_expires_at FROM users WHERE id = :id';
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['id' => $userId]);
        $user = $stmt->fetch();

        if (!$user) return false;

        if ($user['is_subscribed'] == 1) {
            if ($user['subscription_expires_at'] === null) return true;
            return strtotime($user['subscription_expires_at']) > time();
        }

        return false;
    }
}

if (!function_exists('isAdmin')) {
    function isAdmin(PDO $pdo, ?int $userId = null): bool
    {
        if ($userId === null) {
            $userId = getCurrentUserId();
        }
        if ($userId === null) return false;

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (isset($_SESSION['user_role'])) {
            return $_SESSION['user_role'] === 'admin';
        }

        try {
            $sql = 'SELECT role FROM users WHERE id = :id LIMIT 1';
            $stmt = $pdo->prepare($sql);
            $stmt->execute(['id' => $userId]);
            $user = $stmt->fetch();

            if (!$user) return false;
            $_SESSION['user_role'] = $user['role'] ?? 'user';
            return ($user['role'] ?? 'user') === 'admin';
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'Unknown column') !== false) {
                return false;
            }
            throw $e;
        }
    }
}

if (!function_exists('promoteToAdmin')) {
    function promoteToAdmin(PDO $pdo, string $email, bool $permanentSubscription = true): array
    {
        $sql = 'SELECT id, email, role, is_subscribed FROM users WHERE email = :email LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        if (!$user) {
            return ['success' => false, 'message' => 'Usuario no encontrado. Registrate primero.'];
        }

        $sets = ['role = :role'];
        $params = ['role' => 'admin', 'id' => $user['id']];

        if ($permanentSubscription) {
            $sets[] = 'is_subscribed = :is_subscribed';
            $sets[] = 'subscription_expires_at = :expires_at';
            $params['is_subscribed'] = 1;
            $params['expires_at'] = null;
        }

        $sqlUpdate = 'UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = :id';
        $stmtUpdate = $pdo->prepare($sqlUpdate);
        $result = $stmtUpdate->execute($params);

        if (!$result) {
            return ['success' => false, 'message' => 'Error al actualizar el usuario.'];
        }

        return [
            'success' => true,
            'message' => 'Usuario promovido a ADMIN con suscripción permanente.'
        ];
    }
}

if (!function_exists('generateSixDigitCode')) {
    function generateSixDigitCode(): string
    {
        return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('sendVerificationEmail')) {
    function sendVerificationEmail(string $toEmail, string $toName, string $code): bool
    {
        $siteName = 'FULLCELUS';
        $siteUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://')
            . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $verifyUrl = $siteUrl . '/verify_email.php?email=' . urlencode($toEmail);

        $subject = "=?UTF-8?B?" . base64_encode("$siteName · Verificá tu email (código: $code)") . "?=";

        $html = <<<EOF
<html lang="es">
<head><meta charset="UTF-8"><title>Verificá tu email - $siteName</title></head>
<body style="font-family:Arial,'Helvetica Neue',sans-serif;background:#f6f7fb;margin:0;padding:30px;">
<div style="max-width:560px;margin:0 auto;background:#fff;border-radius:16px;box-shadow:0 6px 24px rgba(15,23,42,.08);overflow:hidden;">
<div style="background:linear-gradient(135deg,#0f5f8c,#0ea5e9);padding:28px 32px;text-align:center;">
<h1 style="color:#fff;margin:0;font-size:1.9rem;letter-spacing:.5px;">FULLCELUS</h1>
<p style="color:#e0f2fe;margin:8px 0 0;">Verificación de Identidad</p>
</div>
<div style="padding:32px 36px;">
<p style="font-size:1.05rem;color:#0f172a;margin:0 0 18px;">Hola <strong>{$toName}</strong>,</p>
<p style="margin:0 0 22px;color:#334155;">Gracias por registrarte en <strong>{$siteName}</strong>. Para validar tu identidad y activar tu cuenta, usá este código de 6 dígitos:</p>
<div style="text-align:center;background:linear-gradient(135deg,#eff6ff,#e0f2fe);border:2px dashed #93c5fd;border-radius:14px;padding:22px;margin-bottom:22px;">
<div style="font-size:2.6rem;font-weight:900;letter-spacing:10px;color:#1d4ed8;">{$code}</div>
<div style="color:#475569;font-size:.85rem;margin-top:8px;">Válido por 60 minutos</div>
</div>
<p style="margin:0 0 12px;color:#334155;">O podés ingresar directamente a la página de verificación:</p>
<p style="margin:0 0 24px;"><a href="{$verifyUrl}" style="background:#0f5f8c;color:#fff;padding:12px 20px;border-radius:10px;text-decoration:none;font-weight:bold;display:inline-block;">✅ Verificar mi email</a></p>
<div style="background:#f8fafc;border-radius:10px;padding:14px 16px;color:#475569;font-size:.85rem;line-height:1.55;">
Si no creaste una cuenta en {$siteName}, ignorá este mensaje. Cualquier duda escribinos a soporte.
</div>
<p style="color:#94a3b8;font-size:.8rem;margin:26px 0 0;text-align:center;">{$siteName} · Consulta de IMEI y Fichas Técnicas</p>
</div></div></body></html>
EOF;

        $plainBody = "Hola $toName.\r\nTu codigo de verificacion FULLCELUS es: $code (valido 60 minutos).\r\nVerificar en: $verifyUrl";

        $boundary = md5((string)mt_rand());
        $headers  = "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: multipart/alternative; boundary=\"$boundary\"\r\n";
        $headers .= "From: $siteName <no-responder@" . ($_SERVER['HTTP_HOST'] ? filter_var($_SERVER['HTTP_HOST'], FILTER_SANITIZE_URL) : 'localhost') . ">\r\n";
        $headers .= "Reply-To: no-responder@" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . "\r\n";
        $headers .= "X-Mailer: PHP/" . phpversion() . "\r\n";

        $body  = "--$boundary\r\n";
        $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
        $body .= $plainBody . "\r\n\r\n";
        $body .= "--$boundary\r\n";
        $body .= "Content-Type: text/html; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
        $body .= $html . "\r\n\r\n";
        $body .= "--$boundary--";

        return mail($toEmail, $subject, $body, $headers);
    }
}

if (!function_exists('getUserByEmail')) {
    function getUserByEmail(PDO $pdo, string $email): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => trim($email)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}

if (!function_exists('registerUserExtended')) {
    /**
     * Crea usuario con data extra (nombre/apellido/etc), genera OTP 6 dígitos y envía email.
     * Retorna [success, user_id?, message, need_verify?]
     */
    function registerUserExtended(PDO $pdo, array $data): array
    {
        $email = trim($data['email'] ?? '');
        $password = $data['password'] ?? '';
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            return ['success' => false, 'message' => 'Email inválido o contraseña menor a 6 caracteres.'];
        }
        $existing = getUserByEmail($pdo, $email);
        if ($existing) {
            return ['success' => false, 'message' => 'Este email ya se encuentra registrado.'];
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $code = generateSixDigitCode();
        $expires = date('Y-m-d H:i:s', time() + 60 * 60);
        $nombre = trim($data['nombre'] ?? '') ?: null;
        $apellido = trim($data['apellido'] ?? '') ?: null;
        $celular = trim($data['celular'] ?? '') ?: null;
        $pais = trim($data['pais'] ?? '') ?: null;
        $ciudad = trim($data['ciudad'] ?? '') ?: null;
        $telefono = trim($data['telefono'] ?? '') ?: null;

        try {
            $sql = 'INSERT INTO users 
                (email, password, nombre, apellido, celular, pais, ciudad, telefono, role, email_verified, verification_code, verification_code_expires_at)
                VALUES
                (:email, :password, :nombre, :apellido, :celular, :pais, :ciudad, :telefono, :role, 0, :vcode, :vexp)';
            $stmt = $pdo->prepare($sql);
            $ok = $stmt->execute([
                'email'    => $email,
                'password' => $hash,
                'nombre'   => $nombre,
                'apellido' => $apellido,
                'celular'  => $celular,
                'pais'     => $pais,
                'ciudad'   => $ciudad,
                'telefono' => $telefono,
                'role'     => 'user',
                'vcode'    => $code,
                'vexp'     => $expires,
            ]);
            if (!$ok) {
                return ['success' => false, 'message' => 'Error al crear la cuenta. Intenta nuevamente.'];
            }
            $userId = (int)$pdo->lastInsertId();
            $displayName = trim(($nombre ?? '') . ' ' . ($apellido ?? '')) ?: explode('@', $email)[0];
            $sent = sendVerificationEmail($email, $displayName, $code);
            return [
                'success' => true,
                'user_id' => $userId,
                'message' => $sent
                    ? 'Cuenta creada. Te enviamos un código de 6 dígitos a tu email para verificar tu identidad.'
                    : 'Cuenta creada. No pudimos enviar el email automáticamente; por favor pedile al administrador que active tu cuenta.',
                'email' => $email,
                'code_sent' => $sent,
                'need_verify' => true,
            ];
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'Unknown column') !== false) {
                return registerUserLegacyFallback($pdo, $email, $password);
            }
            return ['success' => false, 'message' => 'Error interno: ' . $e->getMessage()];
        }
    }
}

if (!function_exists('registerUserLegacyFallback')) {
    function registerUserLegacyFallback(PDO $pdo, string $email, string $password): array
    {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        try {
            $stmt = $pdo->prepare('INSERT INTO users (email, password) VALUES (:email, :password)');
            $stmt->execute(['email' => $email, 'password' => $hash]);
            return [
                'success' => true,
                'user_id' => (int)$pdo->lastInsertId(),
                'message' => 'Cuenta creada. Tu plan requiere actualización del schema de base.',
            ];
        } catch (Throwable) {
            return ['success' => false, 'message' => 'No se pudo crear la cuenta.'];
        }
    }
}

if (!function_exists('registerUser')) {
    function registerUser(PDO $pdo, string $email, string $password, string $role = 'user'): bool
    {
        $result = registerUserExtended($pdo, ['email' => $email, 'password' => $password]);
        if ($result['success'] && $role === 'admin') {
            promoteToAdmin($pdo, $email);
        }
        return (bool)($result['success'] ?? false);
    }
}

if (!function_exists('resendVerificationCode')) {
    function resendVerificationCode(PDO $pdo, string $email): array
    {
        $user = getUserByEmail($pdo, $email);
        if (!$user) {
            return ['success' => false, 'message' => 'Email no encontrado.'];
        }
        if (($user['email_verified'] ?? 0) == 1) {
            return ['success' => false, 'message' => 'Esta cuenta ya se encuentra verificada.'];
        }
        $code = generateSixDigitCode();
        $expires = date('Y-m-d H:i:s', time() + 60 * 60);
        $stmt = $pdo->prepare('UPDATE users SET verification_code = :c, verification_code_expires_at = :e WHERE id = :id LIMIT 1');
        $stmt->execute(['c' => $code, 'e' => $expires, 'id' => (int)$user['id']]);
        $displayName = trim(($user['nombre'] ?? '') . ' ' . ($user['apellido'] ?? '')) ?: explode('@', (string)$user['email'])[0];
        $sent = sendVerificationEmail((string)$user['email'], $displayName, $code);
        return [
            'success' => true,
            'sent' => $sent,
            'message' => $sent ? 'Código reenviado. Revisá tu correo (incluido spam).' : 'Código regenerado pero falló el envío de email.',
        ];
    }
}

if (!function_exists('verifyEmailCode')) {
    function verifyEmailCode(PDO $pdo, string $email, string $codeInput): array
    {
        $user = getUserByEmail($pdo, $email);
        if (!$user) {
            return ['success' => false, 'message' => 'Email no registrado.'];
        }
        $stored = (string)($user['verification_code'] ?? '');
        $expAt = $user['verification_code_expires_at'] ?? null;
        if ($stored === '' || $expAt === null) {
            return ['success' => false, 'message' => 'No hay código pendiente de verificación. Pedí un reenvío.'];
        }
        if (strtotime((string)$expAt) < time()) {
            return ['success' => false, 'message' => 'El código venció. Solicitá un nuevo código.'];
        }
        if (trim($codeInput) !== $stored) {
            return ['success' => false, 'message' => 'Código incorrecto, volvé a intentar.'];
        }
        $stmt = $pdo->prepare('UPDATE users SET email_verified = 1, verification_code = NULL, verification_code_expires_at = NULL WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => (int)$user['id']]);
        return ['success' => true, 'user_id' => (int)$user['id'], 'message' => '✅ Email verificado con éxito! Tu cuenta ya está activa.'];
    }
}

if (!function_exists('loginUser')) {
    /**
     * Retorna array [ok, code, message]
     *   ok=true           => ingresa
     *   ok=false, code='EMAIL_UNVERIFIED' => bloqueado por email no verificado + user_id con datos
     *   ok=false, code='BAD_CREDENTIALS'
     */
    function loginUser(PDO $pdo, string $email, string $password)
    {
        try {
            $sql = 'SELECT id, email, password, role, email_verified, verification_code FROM users WHERE email = :email';
            $stmt = $pdo->prepare($sql);
            $stmt->execute(['email' => $email]);
            $user = $stmt->fetch();
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'Unknown column') !== false) {
                $sql = 'SELECT id, email, password FROM users WHERE email = :email';
                $stmt = $pdo->prepare($sql);
                $stmt->execute(['email' => $email]);
                $user = $stmt->fetch();
                if ($user) {
                    $user['role'] = 'user';
                    $user['email_verified'] = 1;
                    $user['verification_code'] = null;
                }
            } else {
                throw $e;
            }
        }

        if (!$user || !password_verify($password, $user['password'])) {
            return ['ok' => false, 'code' => 'BAD_CREDENTIALS', 'message' => 'Email o contraseña incorrectos.'];
        }

        if ((int)($user['email_verified'] ?? 1) !== 1) {
            return [
                'ok' => false,
                'code' => 'EMAIL_UNVERIFIED',
                'message' => 'Tu cuenta no está verificada. Te enviamos un código de 6 dígitos por email cuando te registraste.',
                'email' => (string)$user['email'],
                'user_id' => (int)$user['id'],
                'debug_code' => isDevEnvironment() ? ($user['verification_code'] ?? null) : null,
            ];
        }

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['user_email'] = (string)$user['email'];
        $_SESSION['user_role'] = (string)($user['role'] ?? 'user');
        $_SESSION['user_email_verified'] = 1;
        return ['ok' => true, 'code' => 'OK', 'message' => 'Login OK'];
    }
}

if (!function_exists('logoutUser')) {
    function logoutUser(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        session_destroy();
    }
}

// ================== RECUPERAR CONTRASEÑA ==================

if (!function_exists('sendPasswordResetEmail')) {
    function sendPasswordResetEmail(string $toEmail, string $toName, string $code, string $resetUrl): bool
    {
        $siteName = 'FULLCELUS';
        $subject = "=?UTF-8?B?" . base64_encode("$siteName · Código para recuperar tu contraseña: $code") . "?=";

        $html = <<<EOF
<html lang="es">
<head><meta charset="UTF-8"><title>Recuperar contraseña - $siteName</title></head>
<body style="font-family:Arial,'Helvetica Neue',sans-serif;background:#f6f7fb;margin:0;padding:30px;">
<div style="max-width:560px;margin:0 auto;background:#fff;border-radius:16px;box-shadow:0 6px 24px rgba(15,23,42,.08);overflow:hidden;">
<div style="background:linear-gradient(135deg,#0f5f8c,#0ea5e9);padding:28px 32px;text-align:center;">
<h1 style="color:#fff;margin:0;font-size:1.9rem;letter-spacing:.5px;">FULLCELUS</h1>
<p style="color:#e0f2fe;margin:8px 0 0;">Recuperación de Contraseña</p>
</div>
<div style="padding:32px 36px;">
<p style="font-size:1.05rem;color:#0f172a;margin:0 0 18px;">Hola <strong>{$toName}</strong>,</p>
<p style="margin:0 0 22px;color:#334155;">Solicitaste recuperar tu contraseña de <strong>{$siteName}</strong>. Usá este código de 6 dígitos para establecer una contraseña nueva:</p>
<div style="text-align:center;background:linear-gradient(135deg,#fef2f2,#fee2e2);border:2px dashed #fca5a5;border-radius:14px;padding:22px;margin-bottom:22px;">
<div style="font-size:2.6rem;font-weight:900;letter-spacing:10px;color:#b91c1c;">{$code}</div>
<div style="color:#475569;font-size:.85rem;margin-top:8px;">Válido por 60 minutos</div>
</div>
<p style="margin:0 0 12px;color:#334155;">O podés ingresar directamente:</p>
<p style="margin:0 0 24px;"><a href="{$resetUrl}" style="background:#0f5f8c;color:#fff;padding:12px 20px;border-radius:10px;text-decoration:none;font-weight:bold;display:inline-block;">🔐 Establecer contraseña nueva</a></p>
<div style="background:#f8fafc;border-radius:10px;padding:14px 16px;color:#475569;font-size:.85rem;line-height:1.55;">
Si no pediste este cambio, ignorá este mensaje. Tu contraseña actual seguirá siendo válida. No compartas este código con nadie.
</div>
<p style="color:#94a3b8;font-size:.8rem;margin:26px 0 0;text-align:center;">{$siteName} · Consulta de IMEI y Fichas Técnicas</p>
</div></div></body></html>
EOF;

        $plainBody = "Hola $toName.\r\nTu CODIGO de recuperacion FULLCELUS es: $code (valido 60 minutos).\r\nRestablecer: $resetUrl";

        $boundary = md5((string)mt_rand());
        $headers  = "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: multipart/alternative; boundary=\"$boundary\"\r\n";
        $headers .= "From: $siteName <no-responder@" . ($_SERVER['HTTP_HOST'] ? filter_var($_SERVER['HTTP_HOST'], FILTER_SANITIZE_URL) : 'localhost') . ">\r\n";
        $headers .= "Reply-To: no-responder@" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . "\r\n";
        $headers .= "X-Mailer: PHP/" . phpversion() . "\r\n";

        $body  = "--$boundary\r\n";
        $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
        $body .= $plainBody . "\r\n\r\n";
        $body .= "--$boundary\r\n";
        $body .= "Content-Type: text/html; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
        $body .= $html . "\r\n\r\n";
        $body .= "--$boundary--";

        return mail($toEmail, $subject, $body, $headers);
    }
}

if (!function_exists('generatePasswordResetCode')) {
    /**
     * Usuario se olvidó la contraseña → genera código 6 dígitos vence 1 hora + envía email.
     * Devuelve [success, message?, sent?, debug_code?]
     */
    function generatePasswordResetCode(PDO $pdo, string $email): array
    {
        $email = trim($email);
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Email inválido.'];
        }
        $user = getUserByEmail($pdo, $email);
        if (!$user) {
            // No revelamos si el email existe o no (privacidad), pero indicamos que fue enviado
            return ['success' => true, 'message' => 'Si el email está registrado, enviamos un código de 6 dígitos para recuperar tu contraseña. Revisá la bandeja de entrada y el spam.'];
        }
        try {
            $code = generateSixDigitCode();
            $expires = date('Y-m-d H:i:s', time() + 60 * 60);
            $stmt = $pdo->prepare('UPDATE users SET password_reset_code = :c, password_reset_expires_at = :e WHERE id = :id LIMIT 1');
            $stmt->execute(['c' => $code, 'e' => $expires, 'id' => (int)$user['id']]);
            $siteUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://')
                . ($_SERVER['HTTP_HOST'] ?? 'localhost');
            $resetUrl = $siteUrl . '/reset_password.php?email=' . urlencode($email);
            $displayName = trim(($user['nombre'] ?? '') . ' ' . ($user['apellido'] ?? '')) ?: explode('@', $email)[0];
            $sent = sendPasswordResetEmail($email, $displayName, $code, $resetUrl);
            return [
                'success' => true,
                'email' => $email,
                'sent' => $sent,
                'message' => 'Si el email está registrado, enviamos un código de 6 dígitos para recuperar tu contraseña. Revisá la bandeja de entrada y el spam.',
                'debug_code' => isDevEnvironment() ? $code : null,
            ];
        } catch (Throwable $e) {
            if (stripos($e->getMessage(), 'Unknown column') !== false) {
                // Schema viejo sin password_reset columns → informar admin
                return ['success' => false, 'message' => 'Esta base de datos no soporta recuperación de contraseña todavía. Abrí index.php para que se actualice el esquema.'];
            }
            return ['success' => false, 'message' => 'Error interno: ' . $e->getMessage()];
        }
    }
}

if (!function_exists('verifyPasswordResetCode')) {
    /**
     * Valida que el código de reset exista y NO esté vencido (NO actualiza la password todavía).
     * Devuelve [success, user_id?, message?]
     */
    function verifyPasswordResetCode(PDO $pdo, string $email, string $code): array
    {
        $user = getUserByEmail($pdo, $email);
        if (!$user) {
            return ['success' => false, 'message' => 'Email no registrado.'];
        }
        $stored = (string)($user['password_reset_code'] ?? '');
        $expAt = $user['password_reset_expires_at'] ?? null;
        if ($stored === '' || $expAt === null) {
            return ['success' => false, 'message' => 'No hay un código de recuperación pendiente. Volvé a "Recuperar contraseña".'];
        }
        if (strtotime((string)$expAt) < time()) {
            return ['success' => false, 'message' => 'El código venció. Solicitá uno nuevo.'];
        }
        if (trim($code) !== $stored) {
            return ['success' => false, 'message' => 'Código incorrecto, volvé a intentar.'];
        }
        return ['success' => true, 'user_id' => (int)$user['id'], 'message' => 'Código válido.'];
    }
}

if (!function_exists('updateUserPassword')) {
    /**
     * Actualiza la password del usuario y LIMPIA el reset_code (usado luego de validar el código).
     */
    function updateUserPassword(PDO $pdo, int $userId, string $newPassword): array
    {
        if (strlen($newPassword) < 6) {
            return ['success' => false, 'message' => 'La contraseña debe tener al menos 6 caracteres.'];
        }
        if ($userId <= 0) {
            return ['success' => false, 'message' => 'Usuario inválido.'];
        }
        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        try {
            $stmt = $pdo->prepare(
                'UPDATE users 
                 SET password = :pwd, password_reset_code = NULL, password_reset_expires_at = NULL 
                 WHERE id = :id LIMIT 1'
            );
            $stmt->execute(['pwd' => $hash, 'id' => $userId]);
            return ['success' => true, 'message' => '✅ Contraseña actualizada correctamente. Ya podés iniciar sesión.'];
        } catch (Throwable $e) {
            return ['success' => false, 'message' => 'Error al actualizar: ' . $e->getMessage()];
        }
    }
}

