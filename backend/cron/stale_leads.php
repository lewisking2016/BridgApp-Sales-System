<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only.\n"); }
require_once __DIR__ . '/../app/mailer.php';
$days = max(1, (int) get_setting('stale_lead_days', '14'));
$queued = 0;
foreach (db()->query("SELECT id, name, email FROM users WHERE role = 'rep' AND status = 'active'")->fetchAll() as $r) {
    $cnt = (int) db()->query("SELECT COUNT(*) FROM leads WHERE assigned_to = " . (int) $r['id'] . " AND status NOT IN ('won','lost') AND updated_at < (NOW() - INTERVAL {$days} DAY)")->fetchColumn();
    if ($cnt > 0) {
        $queued += queue_email($r['email'], (int) $r['id'], "{$cnt} stale leads (>{$days} days)", "You have {$cnt} lead(s) with no activity in {$days} days.", 'rep_stale_leads') ? 1 : 0;
    }
}
record_cron_run('stale_leads', 'ok', "Queued {$queued}");
echo "stale_leads: queued {$queued}\n";
