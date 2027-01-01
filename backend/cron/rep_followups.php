<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only.\n"); }
require_once __DIR__ . '/../app/mailer.php';
$reps = db()->query("SELECT id, name, email FROM users WHERE role = 'rep' AND status = 'active'")->fetchAll();
$queued = 0;
foreach ($reps as $r) {
    $due = (int) db()->query("SELECT COUNT(*) FROM leads WHERE assigned_to = " . (int) $r['id'] . " AND status NOT IN ('won','lost') AND next_follow_up = CURDATE()")->fetchColumn();
    if ($due > 0) {
        $queued += queue_email($r['email'], (int) $r['id'], "{$due} leads need follow-up today", "You have {$due} lead follow-ups scheduled for today.", 'rep_followup_due') ? 1 : 0;
    }
}
record_cron_run('rep_followups', 'ok', "Queued {$queued}");
echo "rep_followups: queued {$queued}\n";
