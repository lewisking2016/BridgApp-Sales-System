<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only.\n"); }
require_once __DIR__ . '/../app/mailer.php';
$missing = db()->query("SELECT u.name FROM users u LEFT JOIN attendance a ON a.user_id = u.id AND a.work_date = CURDATE() WHERE u.role = 'rep' AND u.status = 'active' AND a.id IS NULL")->fetchAll(PDO::FETCH_COLUMN);
$queued = 0;
if ($missing) {
    $names = implode(', ', $missing);
    foreach (db()->query("SELECT id, email FROM users WHERE role IN ('admin','manager') AND status = 'active'")->fetchAll() as $a) {
        $queued += queue_email($a['email'], (int) $a['id'], 'Reps not clocked in by 10:00', "Not clocked in today: {$names}.", 'manager_no_clockin') ? 1 : 0;
    }
}
record_cron_run('manager_no_clockin', 'ok', "Queued {$queued}");
echo "manager_no_clockin: queued {$queued}\n";
