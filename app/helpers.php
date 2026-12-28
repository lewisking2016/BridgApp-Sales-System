<?php
declare(strict_types=1);

date_default_timezone_set('Africa/Nairobi');

/** Escape HTML output safely everywhere. */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Format integer cents into KES display string (matches @mandela/ui Money). */
function format_kes_cents(int $cents): string
{
    $value = $cents / 100;
    $decimals = ($cents % 100 === 0) ? 0 : 2;
    return 'KES ' . number_format($value, $decimals);
}

/** Generate or return the session CSRF token. */
function csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return '';
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Render a hidden CSRF input field. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Constant-time CSRF check for POST forms. */
function verify_csrf(?string $token): bool
{
    $session = $_SESSION['csrf_token'] ?? '';
    return $session !== '' && is_string($token) && hash_equals($session, $token);
}

/** Haversine distance in metres between two GPS coordinates. */
function haversine_metres(float $lat1, float $lng1, float $lat2, float $lng2): int
{
    $earthRadius = 6371000.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) * sin($dLat / 2)
       + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
       * sin($dLng / 2) * sin($dLng / 2);
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    return (int) round($earthRadius * $c);
}

/** Count working days inclusive between two YYYY-MM-DD dates, excluding weekends & optional holiday list. */
function count_working_days(string $startDate, string $endDate, array $holidays = []): int
{
    $start = new DateTimeImmutable($startDate);
    $end = new DateTimeImmutable($endDate);
    if ($end < $start) {
        return 0;
    }
    $holidaySet = array_flip($holidays);
    $days = 0;
    for ($d = $start; $d <= $end; $d = $d->modify('+1 day')) {
        $dow = (int) $d->format('N'); // 1=Mon .. 7=Sun
        $iso = $d->format('Y-m-d');
        if ($dow < 6 && !isset($holidaySet[$iso])) {
            $days++;
        }
    }
    return $days;
}
