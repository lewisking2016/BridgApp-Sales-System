<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('emails');
$pdo = db();
$reps = $pdo->query("SELECT id, name, email FROM users WHERE status = 'active' ORDER BY name ASC")->fetchAll();
$templates = $pdo->query('SELECT `key`, name, subject, body_text FROM email_templates WHERE is_active = 1 ORDER BY name ASC')->fetchAll();
$notice = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security check expired.';
    } else {
        $to = (string) ($_POST['recipient'] ?? '');
        $cc = trim((string) ($_POST['cc_email'] ?? '')) ?: null;
        $subject = trim((string) ($_POST['subject'] ?? ''));
        $body = trim((string) ($_POST['body'] ?? ''));
        $templateKey = trim((string) ($_POST['template_key'] ?? '')) ?: null;
        $sendAt = trim((string) ($_POST['send_at'] ?? '')) ?: null;

        if ($cc !== null && !filter_var($cc, FILTER_VALIDATE_EMAIL)) {
            $error = 'Invalid CC email address.';
        } elseif ($subject === '' || $body === '') {
            $error = 'Subject and message body are required.';
        } else {
            $targets = $to === 'all' ? $reps : array_filter($reps, fn($r) => (string) $r['id'] === $to);
            if ($sendAt !== null) {
                $dt = date('Y-m-d H:i:s', strtotime($sendAt));
                $sched = $pdo->prepare('INSERT INTO email_schedule (user_id, template_key, payload_json, send_at, sent) VALUES (?, ?, ?, ?, 0)');
                foreach ($targets as $t) {
                    $sched->execute([
                        (int) $t['id'],
                        $templateKey ?? 'custom',
                        json_encode(['subject' => $subject, 'body' => $body, 'cc_email' => $cc]),
                        $dt,
                    ]);
                }
                $notice = 'Scheduled ' . count($targets) . " email(s) for {$dt}.";
            } else {
                $ins = $pdo->prepare("INSERT INTO email_log (recipient_email, recipient_user_id, cc_email, subject, body_preview, template_key, status) VALUES (?, ?, ?, ?, ?, ?, 'queued')");
                foreach ($targets as $t) {
                    $ins->execute([$t['email'], (int) $t['id'], $cc, $subject, substr($body, 0, 500), $templateKey]);
                }
                $notice = 'Queued ' . count($targets) . ' email(s) in email_log (SMTP delivery activates once PHPMailer credentials are set).';
            }
        }
    }
}

ui_shell_start(['title' => 'Compose Email', 'active' => 'emails', 'user' => $user]);
ui_page_header('Compose Email', 'Send official instructions or schedule reminders to your team.', 'BridgApp CRM / Emails / Compose', ui_button_link('Back', '/emails/index.php', 'secondary', 'sm'));
if ($notice !== ''): ?><div style="margin-bottom:14px;padding:10px 14px;border-radius:12px;background:var(--ok-bg);color:var(--ok);"><?= e($notice) ?></div><?php endif;
if ($error !== ''): ?><div role="alert" style="margin-bottom:14px;padding:10px 14px;border-radius:12px;background:var(--danger-bg);color:var(--danger);"><?= e($error) ?></div><?php endif;
ui_card_open('rise'); ?>
<form method="post" style="display:grid;gap:14px;max-width:680px;">
  <?= csrf_field() ?>
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="recipient">To *</label>
      <select id="recipient" name="recipient" class="ba-select" style="width:100%;">
        <option value="all">All active team members</option>
        <?php foreach ($reps as $r): ?>
          <option value="<?= (int) $r['id'] ?>"><?= e($r['name'] . ' (' . $r['email'] . ')') ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="ba-label" for="cc_email">CC email (optional)</label>
      <input id="cc_email" name="cc_email" type="email" class="ba-input" style="width:100%;" placeholder="admin@bridgapp.africa">
    </div>
  </div>
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="template_key">Insert template (optional)</label>
      <select id="template_key" name="template_key" class="ba-select" style="width:100%;">
        <option value="">— No template —</option>
        <?php foreach ($templates as $tpl): ?>
          <option value="<?= e($tpl['key']) ?>" data-subject="<?= e($tpl['subject']) ?>" data-body="<?= e($tpl['body_text'] ?? '') ?>"><?= e($tpl['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="ba-label" for="send_at">Schedule send (optional)</label>
      <input id="send_at" name="send_at" type="datetime-local" class="ba-input" style="width:100%;">
    </div>
  </div>
  <div>
    <label class="ba-label" for="subject">Subject *</label>
    <input id="subject" name="subject" class="ba-input" style="width:100%;" required>
  </div>
  <div>
    <label class="ba-label" for="body">Message *</label>
    <textarea id="body" name="body" rows="6" class="ba-input" style="width:100%;" required></textarea>
  </div>
  <div><?= ui_button('Send / Schedule Email', 'primary', 'md', 'submit', 'mail') ?></div>
</form>
<script>
  document.getElementById('template_key')?.addEventListener('change', function () {
    const opt = this.options[this.selectedIndex];
    if (!opt || !opt.value) return;
    const subj = document.getElementById('subject');
    const body = document.getElementById('body');
    if (subj && opt.dataset.subject) subj.value = opt.dataset.subject;
    if (body && opt.dataset.body) body.value = opt.dataset.body;
  });
</script>
<?php ui_card_close(); ui_shell_end(); ?>
