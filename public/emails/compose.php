<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/permissions.php';
require_once __DIR__ . '/../../app/ui.php';

[$user, $scope] = require_module('emails');
$pdo = db();
$reps = $pdo->query("SELECT id, name, email FROM users WHERE status = 'active' ORDER BY name ASC")->fetchAll();
$notice = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security check expired.';
    } else {
        $to = (string) ($_POST['recipient'] ?? '');
        $subject = trim((string) ($_POST['subject'] ?? ''));
        $body = trim((string) ($_POST['body'] ?? ''));
        if ($subject === '' || $body === '') {
            $error = 'Subject and message body are required.';
        } else {
            $targets = $to === 'all' ? $reps : array_filter($reps, fn($r) => (string) $r['id'] === $to);
            $ins = $pdo->prepare("INSERT INTO email_log (recipient_email, recipient_user_id, subject, body_preview, status) VALUES (?, ?, ?, ?, 'queued')");
            foreach ($targets as $t) {
                $ins->execute([$t['email'], (int) $t['id'], $subject, substr($body, 0, 500)]);
            }
            $notice = 'Queued ' . count($targets) . ' email(s) in email_log (SMTP delivery activates once PHPMailer credentials are set).';
        }
    }
}

ui_shell_start(['title' => 'Compose Email', 'active' => 'emails', 'user' => $user]);
ui_page_header('Compose Email', 'Send official instructions or notices to your team.', 'BridgApp CRM / Emails / Compose', ui_button_link('Back', '/emails/index.php', 'secondary', 'sm'));
if ($notice !== ''): ?><div style="margin-bottom:14px;padding:10px 14px;border-radius:12px;background:var(--ok-bg);color:var(--ok);"><?= e($notice) ?></div><?php endif;
if ($error !== ''): ?><div role="alert" style="margin-bottom:14px;padding:10px 14px;border-radius:12px;background:var(--danger-bg);color:var(--danger);"><?= e($error) ?></div><?php endif;
ui_card_open('rise'); ?>
<form method="post" style="display:grid;gap:14px;max-width:640px;">
  <?= csrf_field() ?>
  <div><label class="ba-label" for="recipient">To</label><select id="recipient" name="recipient" class="ba-select" style="width:100%;"><option value="all">All active team members</option><?php foreach ($reps as $r): ?><option value="<?= (int) $r['id'] ?>"><?= e($r['name'] . ' (' . $r['email'] . ')') ?></option><?php endforeach; ?></select></div>
  <div><label class="ba-label" for="subject">Subject *</label><input id="subject" name="subject" class="ba-input" style="width:100%;" required></div>
  <div><label class="ba-label" for="body">Message *</label><textarea id="body" name="body" rows="6" class="ba-input" style="width:100%;" required></textarea></div>
  <div><?= ui_button('Queue Email', 'primary', 'md', 'submit', 'mail') ?></div>
</form>
<?php ui_card_close(); ui_shell_end(); ?>
