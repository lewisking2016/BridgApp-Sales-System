<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once __DIR__ . '/../app/mailer.php';
$pdo = db();

$cutoff = get_setting('auto_clockout_time', '17:00');
if (!preg_match('/^\d{2}:\d{2}$/', $cutoff)) {
    $cutoff = '17:00';
}
$today = date('Y-m-d');
$cutoffDt = "{$today} {$cutoff}:00";

// Close any open shift from today (once past cutoff) or any previous day.
// Leaves clock_out_lat / clock_out_lng NULL so audit trail stays honest (never fakes GPS).
$openShifts = $pdo->prepare(
    "SELECT id, user_id, work_date, clock_in_time, visits_logged
     FROM attendance
     WHERE clock_in_time IS NOT NULL AND clock_out_time IS NULL
       AND (work_date < ? OR (work_date = ? AND NOW() >= ?))"
);
$openShifts->execute([$today, $today, $cutoffDt]);

$closed = 0;
foreach ($openShifts->fetchAll() as $s) {
    $closeTime = $s['work_date'] . ' ' . $cutoff . ':00';
    $pdo->prepare("UPDATE attendance SET clock_out_time = ?, clock_out_note = ?, is_locked = 1 WHERE id = ?")
        ->execute([$closeTime, "Auto clocked out by system at {$cutoff} EAT (no manual clock-out).", (int) $s['id']]);
    $pdo->prepare("INSERT INTO integrity_flags (user_id, entity_type, entity_id, flag_type, severity, details) VALUES (?, 'attendance', ?, 'auto_clocked_out', 'amber', ?)")
        ->execute([(int) $s['user_id'], (int) $s['id'], "System auto clocked out shift on {$s['work_date']} at {$cutoff} EAT (missing manual clock-out)."]);
    $closed++;
}

record_cron_run('auto_clockout', 'ok', "Closed {$closed} shift(s)");
echo "auto_clockout: closed {$closed} shift(s)\n";
