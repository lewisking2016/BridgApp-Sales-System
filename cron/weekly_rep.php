<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only.\n"); }
require_once __DIR__ . '/../app/mailer.php';
require_once __DIR__ . '/../app/integrity.php';
$queued = 0;
foreach (db()->query("SELECT id, name, email FROM users WHERE role = 'rep' AND status = 'active'")->fetchAll() as $r) {
    $score = calculate_diligence_score((int) $r['id']);
    $queued += queue_email($r['email'], (int) $r['id'], "Your week — diligence score {$score}/100", "Hi {$r['name']}, your weekly diligence score is {$score}/100.", 'rep_weekly_summary') ? 1 : 0;
}
record_cron_run('weekly_rep', 'ok', "Queued {$queued}");
echo "weekly_rep: queued {$queued}\n";
