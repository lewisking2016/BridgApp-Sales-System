<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

/** Load app configuration once (falls back to config.example.php if missing). */
function app_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $path = __DIR__ . '/config.php';
        if (!is_file($path)) {
            $path = __DIR__ . '/config.example.php';
        }
        $cfg = require $path;
    }
    return $cfg;
}

/** Shared PDO connection configured for MySQL 8, utf8mb4, and EAT (+03:00). */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = app_config()['db'];
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $cfg['host'],
        (int) $cfg['port'],
        $cfg['name'],
        $cfg['charset'] ?? 'utf8mb4'
    );

    try {
        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET time_zone = '+03:00'");
        return $pdo;
    } catch (PDOException $ex) {
        $isLocal = (app_config()['app_env'] ?? 'production') === 'local';
        http_response_code(503);
        error_log('[BridgApp DB] ' . $ex->getMessage());
        $msg = $isLocal
            ? 'Database connection failed: ' . $ex->getMessage()
            : 'Service temporarily unavailable. Please try again shortly.';
        exit('<!DOCTYPE html><html><head><meta charset="utf-8"><title>Database unavailable</title></head><body style="font-family:system-ui,sans-serif;padding:40px;max-width:560px;margin:0 auto;"><h2>Database connection unavailable</h2><p>' . e($msg) . '</p></body></html>');
    }
}

/** Read a setting value from the settings table with a safe default. */
function get_setting(string $key, string $default = ''): string
{
    try {
        $stmt = db()->prepare('SELECT `value` FROM settings WHERE `key` = ? LIMIT 1');
        $stmt->execute([$key]);
        $val = $stmt->fetchColumn();
        return $val === false ? $default : (string) $val;
    } catch (Throwable) {
        return $default;
    }
}

/** Upsert a setting value. */
function set_setting(string $key, string $value): void
{
    $stmt = db()->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
    $stmt->execute([$key, $value]);
}

/** Return the active Google Maps API key (prefers settings table, then config file). */
function google_maps_api_key(): string
{
    $fromSetting = trim(get_setting('google_maps_api_key', ''));
    if ($fromSetting !== '') {
        return $fromSetting;
    }
    return trim((string) (app_config()['google_maps']['api_key'] ?? ''));
}
