<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once __DIR__ . '/../app/db.php';

$templates = [
    ['rep_daily_digest',      'Rep Daily Digest',          'Your day — {visits_today} visits, {open_tasks} tasks'],
    ['rep_no_clockin',        'Rep No Clock-in Reminder',  'Reminder: You have not clocked in yet'],
    ['rep_followup_due',      'Rep Follow-up Due Today',   '{open_tasks} leads need follow-up today'],
    ['rep_stale_leads',       'Rep Stale Leads Alert',     'Stale leads need attention'],
    ['rep_callback_today',    'Rep Callback Today',        'Callback today: {business_name}'],
    ['rep_task_assigned',     'Rep Task Assigned',         'New task assigned'],
    ['rep_leave_decision',    'Rep Leave Decision',        'Your leave request was updated'],
    ['rep_weekly_summary',    'Rep Weekly Performance',    'Your week — visits, calls, leads, score {score}'],
    ['rep_diligence_score',   'Rep Diligence Score',       'Your diligence score this week: {score}'],
    ['rep_under_target',      'Rep Under Target Flag',     'Weekly target update for {first_name}'],
    ['rep_visit_flag',        'Rep Visit Verification',    'Your visit at {business_name} needs attention'],
    ['manager_daily_summary', 'Manager Daily Summary',     'Team snapshot — visits today: {visits_today}'],
    ['manager_no_clockin',    'Manager No Clock-in Alert', '{rep_name} has not clocked in today'],
    ['manager_new_account',   'Manager New Account Won',   'New account: {account_name} on {plan}'],
    ['manager_leave_pending', 'Manager Leave Pending',     'Leave request from {rep_name} needs approval'],
    ['manager_integrity_flags','Manager Integrity Flags',  'Daily integrity summary'],
    ['manager_renewal_due',   'Manager Renewal Due',       'Account renewal due: {account_name} ({renewal_date})'],
    ['manager_weekly_report', 'Manager Weekly Report',     'Team weekly performance summary'],
    ['manager_under_target',  'Manager Under Target Alert','Performance concern: {rep_name}'],
    ['manager_pipeline_summary','Manager Pipeline Summary','Weekly pipeline movement summary'],
];

$stmt = db()->prepare(
    'INSERT INTO email_templates (`key`, name, subject, body_html, body_text, is_active)
     VALUES (?, ?, ?, ?, ?, 1)
     ON DUPLICATE KEY UPDATE name = VALUES(name), subject = VALUES(subject)'
);

foreach ($templates as [$key, $name, $subject]) {
    $text = "Hello {first_name},\n\n{$subject}.\n\nOpen https://crm.bridgapp.considone.co.ke to view full details.\n\n— BridgApp CRM";
    $html = '<p>Hello {first_name},</p><p>' . htmlspecialchars($subject, ENT_QUOTES, 'UTF-8') . '.</p><p><a href="https://crm.bridgapp.considone.co.ke">Open BridgApp CRM</a></p>';
    $stmt->execute([$key, $name, $subject, $html, $text]);
}

echo "Seeded " . count($templates) . " email templates.\n";
