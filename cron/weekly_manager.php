<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only.\n"); }
require_once __DIR__ . '/../app/mailer.php';
$visits = (int) db()->query("SELECT COUNT(*) FROM visits WHERE check_in_time >= (CURDATE() - INTERVAL 7 DAY)")->fetchColumn();
$calls  = (int) db()->query("SELECT COUNT(*) FROM calls WHERE call_time >= (CURDATE() - INTERVAL 7 DAY)")->fetchColumn();
$queued = 0;
foreach (db()->query("SELECT id, email FROM users WHERE role IN ('admin','manager') AND status = 'active'")->fetchAll() as $a) {
    $queued += queue_email($a['email'], (int) $a['id'], "Team week: {$visits} visits, {$calls} calls", "Weekly summary: {$visits} visits and {$calls} calls in the last 7 days.", 'manager_weekly_report') ? 1 : 0;
}
record_cron_run('weekly_manager', 'ok', "Queued {$queued}");
echo "weekly_manager: queued {$queued}\n";
