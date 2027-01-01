<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only.\n"); }
require_once __DIR__ . '/../app/mailer.php';
$open = (int) db()->query("SELECT COUNT(*) FROM integrity_flags WHERE status = 'open'")->fetchColumn();
$queued = 0;
if ($open > 0) {
    foreach (db()->query("SELECT id, email FROM users WHERE role IN ('admin','manager') AND status = 'active'")->fetchAll() as $a) {
        $queued += queue_email($a['email'], (int) $a['id'], "{$open} open integrity flags", "Review {$open} open integrity flag(s) in BridgApp CRM.", 'manager_integrity_flags') ? 1 : 0;
    }
}
record_cron_run('integrity_flags', 'ok', "Open={$open}, Queued={$queued}");
echo "integrity_flags: queued {$queued}\n";
