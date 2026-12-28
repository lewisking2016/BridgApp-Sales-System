<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only.\n"); }
require_once __DIR__ . '/../app/mailer.php';
$reps = db()->query("SELECT id, name, email FROM users WHERE role = 'rep' AND status = 'active'")->fetchAll();
$queued = 0;
foreach ($reps as $r) {
    $tasks = (int) db()->query("SELECT COUNT(*) FROM tasks WHERE user_id = " . (int) $r['id'] . " AND status = 'open'")->fetchColumn();
    $queued += queue_email($r['email'], (int) $r['id'], "Your day — {$tasks} open tasks", "Good morning {$r['name']}, you have {$tasks} open task(s) today.", 'rep_daily_digest') ? 1 : 0;
}
record_cron_run('rep_digest', 'ok', "Queued {$queued}");
echo "rep_digest: queued {$queued}\n";
