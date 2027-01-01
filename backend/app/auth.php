<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/** Start a hardened PHP session once per request. */
function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('bridgapp_crm_sid');
    session_start();

    // Idle timeout: 2 hours
    $now = time();
    if (isset($_SESSION['last_activity']) && ($now - (int) $_SESSION['last_activity']) > 7200) {
        session_unset();
        session_destroy();
        session_start();
    }
    $_SESSION['last_activity'] = $now;
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

/** Check if an email/IP is currently rate-limited (5 failures in 15 min). */
function is_login_locked(string $email, string $ip): bool
{
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE succeeded = 0
           AND (email = ? OR ip_address = ?)
           AND attempted_at >= (NOW() - INTERVAL 15 MINUTE)'
    );
    $stmt->execute([strtolower(trim($email)), $ip]);
    return (int) $stmt->fetchColumn() >= 5;
}

function record_login_attempt(string $email, string $ip, bool $succeeded): void
{
    $stmt = db()->prepare(
        'INSERT INTO login_attempts (email, ip_address, succeeded) VALUES (?, ?, ?)'
    );
    $stmt->execute([strtolower(trim($email)), $ip, $succeeded ? 1 : 0]);
}

/** Attempt login with password_verify, status check, rate limiting, and session regeneration. */
function attempt_login(string $email, string $password): array
{
    start_secure_session();
    $cleanEmail = strtolower(trim($email));
    $ip = client_ip();

    if ($cleanEmail === '' || $password === '') {
        return ['ok' => false, 'error' => 'Please enter both email and password.'];
    }

    if (is_login_locked($cleanEmail, $ip)) {
        return ['ok' => false, 'error' => 'Too many failed attempts. Wait 15 minutes and try again.'];
    }

    $stmt = db()->prepare(
        'SELECT id, name, email, role, territory_id, status, password_hash
         FROM users WHERE email = ? LIMIT 1'
    );
    $stmt->execute([$cleanEmail]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, (string) $user['password_hash'])) {
        record_login_attempt($cleanEmail, $ip, false);
        return ['ok' => false, 'error' => 'Invalid email or password.'];
    }

    if ($user['status'] !== 'active') {
        record_login_attempt($cleanEmail, $ip, false);
        return ['ok' => false, 'error' => 'This account is suspended. Contact admin.'];
    }

    record_login_attempt($cleanEmail, $ip, true);
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id'           => (int) $user['id'],
        'name'         => (string) $user['name'],
        'email'        => (string) $user['email'],
        'role'         => (string) $user['role'],
        'territory_id' => $user['territory_id'] !== null ? (int) $user['territory_id'] : null,
    ];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    audit_log((int) $user['id'], 'auth.login', 'users', (int) $user['id'], null, ['ip' => $ip]);
    return ['ok' => true, 'user' => $_SESSION['user']];
}

function current_user(): ?array
{
    start_secure_session();
    return $_SESSION['user'] ?? null;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        header('Location: /index.php');
        exit;
    }
    return $user;
}

function require_role(string $role): array
{
    $user = require_login();
    if (($user['role'] ?? '') !== $role) {
        http_response_code(403);
        exit('<!DOCTYPE html><html><head><meta charset="utf-8"><title>Forbidden</title></head><body style="font-family:system-ui,sans-serif;padding:40px;"><h2>Access denied</h2><p>You do not have permission to view this page.</p><a href="/dashboard.php">Back to dashboard</a></body></html>');
    }
    return $user;
}

function logout_user(): void
{
    start_secure_session();
    $user = $_SESSION['user'] ?? null;
    if ($user) {
        audit_log((int) $user['id'], 'auth.logout', 'users', (int) $user['id'], null, null);
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/** Return today's shift state for a user: on_duty | before_clock_in | after_clock_out. */
function shift_status_for_user(int $userId): array
{
    $stmt = db()->prepare('SELECT * FROM attendance WHERE user_id = ? AND work_date = CURDATE() LIMIT 1');
    $stmt->execute([$userId]);
    $duty = $stmt->fetch() ?: null;

    if (!$duty || empty($duty['clock_in_time'])) {
        return ['state' => 'before_clock_in', 'duty' => $duty];
    }
    if (!empty($duty['clock_out_time'])) {
        return ['state' => 'after_clock_out', 'duty' => $duty];
    }
    return ['state' => 'on_duty', 'duty' => $duty];
}

/** Write an immutable audit trail entry. */
function audit_log(
    ?int $actorUserId,
    string $action,
    string $entityType,
    ?int $entityId,
    ?array $before,
    ?array $after
): void {
    try {
        $stmt = db()->prepare(
            'INSERT INTO audit_log (actor_user_id, action, entity_type, entity_id, before_json, after_json, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $actorUserId,
            $action,
            $entityType,
            $entityId,
            $before !== null ? json_encode($before, JSON_UNESCAPED_SLASHES) : null,
            $after !== null ? json_encode($after, JSON_UNESCAPED_SLASHES) : null,
            client_ip(),
        ]);
    } catch (Throwable $ex) {
        error_log('[BridgApp Audit] ' . $ex->getMessage());
    }
}
