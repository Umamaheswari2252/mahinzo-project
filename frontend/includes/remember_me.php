<?php

function mhnz_ensure_remember_token_table(PDO $pdo): bool
{
    static $tableReady = null;

    if ($tableReady !== null) {
        return $tableReady;
    }

    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `user_remember_tokens` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `user_id` INT(11) NOT NULL,
            `token_hash` VARCHAR(255) NOT NULL,
            `expires_at` DATETIME NOT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `ip_address` VARCHAR(45) DEFAULT NULL,
            `user_agent` VARCHAR(255) DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_user_id` (`user_id`),
            KEY `idx_expires_at` (`expires_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;"
        );
        $tableReady = true;
    } catch (PDOException $e) {
        $tableReady = false;
        error_log('Remember me token table is unavailable: ' . $e->getMessage());
    }

    return $tableReady;
}

function mhnz_get_remember_me_cookie(): ?string
{
    return isset($_COOKIE['mahinzo_remember_me']) ? trim($_COOKIE['mahinzo_remember_me']) : null;
}

function mhnz_parse_remember_me_cookie(string $cookie): ?array
{
    $parts = explode(':', $cookie, 2);
    if (count($parts) !== 2) {
        return null;
    }

    $userId = (int) $parts[0];
    $token = trim($parts[1]);

    if ($userId <= 0 || $token === '') {
        return null;
    }

    return ['user_id' => $userId, 'token' => $token];
}

function mhnz_set_remember_me_cookie(PDO $pdo, int $userId): void
{
    if (!mhnz_ensure_remember_token_table($pdo)) {
        return;
    }

    $token = bin2hex(random_bytes(32));
    $tokenHash = password_hash($token, PASSWORD_DEFAULT);
    $expires = time() + 60 * 60 * 24 * 30;
    $expiresAt = date('Y-m-d H:i:s', $expires);
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
    $userAgent = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);

    $stmt = $pdo->prepare("INSERT INTO user_remember_tokens (user_id, token_hash, expires_at, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$userId, $tokenHash, $expiresAt, $ipAddress, $userAgent]);

    $cookieValue = $userId . ':' . $token;
    setcookie('mahinzo_remember_me', $cookieValue, $expires, '/', '', !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', true);
}

function mhnz_clear_remember_me_cookie(PDO $pdo): void
{
    $cookie = mhnz_get_remember_me_cookie();
    if ($cookie !== null && mhnz_ensure_remember_token_table($pdo)) {
        $parsed = mhnz_parse_remember_me_cookie($cookie);
        if (is_array($parsed) && $parsed['user_id'] > 0) {
            $stmt = $pdo->prepare("DELETE FROM user_remember_tokens WHERE user_id = ?");
            $stmt->execute([(int) $parsed['user_id']]);
        }
    }

    setcookie('mahinzo_remember_me', '', time() - 3600, '/', '', !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', true);
    unset($_COOKIE['mahinzo_remember_me']);
}

function mhnz_validate_remember_me_cookie(PDO $pdo): ?array
{
    $cookie = mhnz_get_remember_me_cookie();
    if ($cookie === null) {
        return null;
    }

    if (!mhnz_ensure_remember_token_table($pdo)) {
        return null;
    }

    $parsed = mhnz_parse_remember_me_cookie($cookie);
    if ($parsed === null) {
        return null;
    }

    $stmt = $pdo->prepare("SELECT id, token_hash FROM user_remember_tokens WHERE user_id = ? AND expires_at > NOW()");
    $stmt->execute([(int) $parsed['user_id']]);
    $tokens = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($tokens as $tokenRow) {
        if (!empty($tokenRow['token_hash']) && password_verify($parsed['token'], $tokenRow['token_hash'])) {
            return ['user_id' => (int) $parsed['user_id'], 'token_id' => (int) $tokenRow['id']];
        }
    }

    return null;
}

function mhnz_restore_user_from_remember_cookie(PDO $pdo): bool
{
    $tokenData = mhnz_validate_remember_me_cookie($pdo);
    if ($tokenData === null) {
        return false;
    }

    $stmt = $pdo->prepare("SELECT id, name, email, phone FROM users WHERE id = ? AND status = 'active' LIMIT 1");
    $stmt->execute([$tokenData['user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        mhnz_clear_remember_me_cookie($pdo);
        return false;
    }

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['user_name'] = $user['name'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_phone'] = $user['phone'];

    return true;
}
