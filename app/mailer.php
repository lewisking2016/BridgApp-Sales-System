<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/** Render {placeholder} tokens inside email subject/body safely. */
function render_email_placeholders(string $text, array $vars): string
{
    foreach ($vars as $k => $v) {
        $text = str_replace('{' . $k . '}', (string) $v, $text);
    }
    return $text;
}

/** Check whether today's outbound email count is still below email_daily_cap. */
function can_send_more_email_today(): bool
{
    $cap = max(1, (int) get_setting('email_daily_cap', '100'));
    $sent = (int) db()->query("SELECT COUNT(*) FROM email_log WHERE DATE(created_at) = CURDATE() AND status IN ('sent','queued')")->fetchColumn();
    return $sent < $cap;
}

/**
 * Queue (and optionally send via PHPMailer when installed on cPanel) a templated or raw email.
 * Every outbound communication is logged in email_log.
 */
function queue_email(
    string $toEmail,
    ?int $toUserId,
    string $subject,
    string $bodyText,
    ?string $templateKey = null,
    ?string $entityType = null,
    ?int $entityId = null
): bool {
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    if (!can_send_more_email_today()) {
        return false;
    }

    $stmt = db()->prepare(
        "INSERT INTO email_log (recipient_email, recipient_user_id, subject, body_preview, template_key, entity_type, entity_id, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, 'queued')"
    );
    $stmt->execute([
        $toEmail,
        $toUserId,
        substr($subject, 0, 255),
        substr($bodyText, 0, 1000),
        $templateKey,
        $entityType,
        $entityId,
    ]);
    return true;
}

/** Record cron heartbeat in cron_runs. */
function record_cron_run(string $jobName, string $status = 'ok', string $summary = ''): void
{
    $stmt = db()->prepare(
        'INSERT INTO cron_runs (job_name, last_run_at, last_status, last_summary)
         VALUES (?, NOW(), ?, ?)
         ON DUPLICATE KEY UPDATE last_run_at = NOW(), last_status = VALUES(last_status), last_summary = VALUES(last_summary)'
    );
    $stmt->execute([$jobName, $status === 'error' ? 'error' : 'ok', substr($summary, 0, 255)]);
}
