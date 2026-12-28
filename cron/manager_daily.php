<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only.\n"); }
require_once __DIR__ . '/../app/mailer.php';
$admins = db()->query("SELECT id, name, email FROM users WHERE role IN ('admin','manager') AND status = 'active'")->fetchAll();
$visits = (int) db()->query("SELECT COUNT(*) FROM visits WHERE DATE(check_in_time) = CURDATE() - INTERVAL 1 DAY")->fetchColumn();
$queued = 0;
foreach ($admins as $a) {
    $queued += queue_email($a['email'], (int) $a['id'], "Team snapshot — visits yesterday: {$visits}", "Daily team summary: {$visits} visits logged yesterday.", 'manager_daily_summary') ? 1 : 0;
}
record_cron_run('manager_daily', 'ok', "Queued {$queued}");
echo "manager_daily: queued {$queued}\n";
