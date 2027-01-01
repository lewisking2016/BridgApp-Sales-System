<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once __DIR__ . '/../app/mailer.php';
$pdo = db();
$queued = 0;

// Queue alerts for active accounts renewing in 30, 14, 7, or 1 day(s)
$windows = [30, 14, 7, 1];
$managers = $pdo->query("SELECT id, email FROM users WHERE role IN ('admin','manager') AND status = 'active'")->fetchAll();

foreach ($windows as $days) {
    $st = $pdo->prepare(
        "SELECT a.id, a.business_name, a.plan, a.renewal_date, u.id AS rep_id, u.email AS rep_email
         FROM accounts a JOIN users u ON u.id = a.assigned_to
         WHERE a.status = 'active' AND a.renewal_date = DATE_ADD(CURDATE(), INTERVAL ? DAY)"
    );
    $st->execute([$days]);
    foreach ($st->fetchAll() as $acc) {
        $subj = "Renewal in {$days} day(s): {$acc['business_name']}";
        $body = "{$acc['business_name']} ({$acc['plan']}) renews on {$acc['renewal_date']}. Follow up to confirm renewal payment.";
        $queued += queue_email((string) $acc['rep_email'], (int) $acc['rep_id'], $subj, $body, 'manager_renewal_due', 'accounts', (int) $acc['id']) ? 1 : 0;
        if ($days <= 7) {
            foreach ($managers as $m) {
                $queued += queue_email((string) $m['email'], (int) $m['id'], $subj, $body, 'manager_renewal_due', 'accounts', (int) $acc['id']) ? 1 : 0;
            }
        }
    }
}

record_cron_run('renewal_ladder', 'ok', "Queued {$queued}");
echo "renewal_ladder: queued {$queued}\n";
