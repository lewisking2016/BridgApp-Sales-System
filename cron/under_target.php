<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only.\n"); }
require_once __DIR__ . '/../app/mailer.php';
require_once __DIR__ . '/../app/integrity.php';
$queued = 0;
foreach (db()->query("SELECT id, name, email FROM users WHERE role = 'rep' AND status = 'active'")->fetchAll() as $r) {
    $score = calculate_diligence_score((int) $r['id']);
    if ($score < 60) {
        $queued += queue_email($r['email'], (int) $r['id'], "Weekly target check-in ({$score}/100)", "Hi {$r['name']}, you finished below 60% target attainment this week.", 'rep_under_target') ? 1 : 0;
    }
}
record_cron_run('under_target', 'ok', "Queued {$queued}");
echo "under_target: queued {$queued}\n";
