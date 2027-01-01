<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only.\n"); }
require_once __DIR__ . '/../app/mailer.php';
$missing = db()->query("SELECT u.id, u.name, u.email FROM users u LEFT JOIN attendance a ON a.user_id = u.id AND a.work_date = CURDATE() WHERE u.role = 'rep' AND u.status = 'active' AND a.id IS NULL")->fetchAll();
$queued = 0;
foreach ($missing as $r) {
    $queued += queue_email($r['email'], (int) $r['id'], 'Reminder: You have not clocked in yet', "Hi {$r['name']}, please clock in on BridgApp CRM before starting visits.", 'rep_no_clockin') ? 1 : 0;
}
record_cron_run('clockin_reminder', 'ok', "Queued {$queued}");
echo "clockin_reminder: queued {$queued}\n";
