<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('emails');
$pdo = db();
$notice = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security check expired.';
    } else {
        $tid = (int) ($_POST['id'] ?? 0);
        $subject = trim((string) ($_POST['subject'] ?? ''));
        $bodyText = trim((string) ($_POST['body_text'] ?? ''));
        $bodyHtml = trim((string) ($_POST['body_html'] ?? ''));
        $isActive = !empty($_POST['is_active']) ? 1 : 0;
        if ($subject === '') {
            $error = 'Subject is required.';
        } else {
            $pdo->prepare('UPDATE email_templates SET subject = ?, body_text = ?, body_html = ?, is_active = ? WHERE id = ?')
                ->execute([$subject, $bodyText, $bodyHtml !== '' ? $bodyHtml : nl2br(e($bodyText)), $isActive, $tid]);
            audit_log((int) $user['id'], 'email_template.update', 'email_templates', $tid, null, ['subject' => $subject, 'is_active' => $isActive]);
            $notice = 'Template updated.';
        }
    }
}

$templates = $pdo->query('SELECT * FROM email_templates ORDER BY `key` ASC')->fetchAll();

ui_shell_start(['title' => 'Email Templates', 'active' => 'emails', 'user' => $user]);
ui_page_header('Email Templates', 'Edit automated rep and manager notification templates. Placeholders: {first_name}, {business_name}, {visits_today}, {open_tasks}, {rep_name}, {account_name}, {plan}, {renewal_date}, {score}.', 'BridgApp CRM / Emails / Templates', ui_button_link('Back', '/emails/index.php', 'secondary', 'sm'));
if ($notice !== ''): ?><div style="margin-bottom:14px;padding:10px 14px;border-radius:12px;background:var(--ok-bg);color:var(--ok);"><?= e($notice) ?></div><?php endif;
if ($error !== ''): ?><div role="alert" style="margin-bottom:14px;padding:10px 14px;border-radius:12px;background:var(--danger-bg);color:var(--danger);"><?= e($error) ?></div><?php endif;

if (empty($templates)):
    ui_card_open('rise');
    echo ui_empty_state('No templates seeded yet', 'Run php database/seed_templates.php to load the 20 standard templates.');
    ui_card_close();
else: ?>
  <div style="display:grid;gap:12px;" class="rise">
    <?php foreach ($templates as $t): ?>
      <details class="ba-card">
        <summary style="cursor:pointer;display:flex;align-items:center;justify-content:space-between;gap:12px;list-style:none;">
          <div>
            <strong><?= e($t['name']) ?></strong>
            <span class="ba-tabular" style="font-size:12px;color:var(--text-muted);margin-left:8px;"><?= e($t['key']) ?></span>
          </div>
          <?= ui_status_pill($t['is_active'] ? 'ok' : 'neutral', $t['is_active'] ? 'Active' : 'Paused') ?>
        </summary>
        <form method="post" style="display:grid;gap:12px;margin-top:14px;padding-top:14px;border-top:1px solid var(--border);max-width:680px;">
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
          <div>
            <label class="ba-label" for="subj_<?= (int) $t['id'] ?>">Subject *</label>
            <input id="subj_<?= (int) $t['id'] ?>" name="subject" class="ba-input" style="width:100%;" value="<?= e($t['subject']) ?>" required>
          </div>
          <div>
            <label class="ba-label" for="txt_<?= (int) $t['id'] ?>">Plain text body</label>
            <textarea id="txt_<?= (int) $t['id'] ?>" name="body_text" rows="4" class="ba-input" style="width:100%;"><?= e($t['body_text'] ?? '') ?></textarea>
          </div>
          <div>
            <label class="ba-label" for="html_<?= (int) $t['id'] ?>">HTML body</label>
            <textarea id="html_<?= (int) $t['id'] ?>" name="body_html" rows="3" class="ba-input" style="width:100%;font-family:var(--font-mono);font-size:12.5px;"><?= e($t['body_html'] ?? '') ?></textarea>
          </div>
          <label style="display:inline-flex;align-items:center;gap:8px;font-size:13.5px;cursor:pointer;">
            <input type="checkbox" name="is_active" value="1"<?= $t['is_active'] ? ' checked' : '' ?>>
            <span>Active (enabled for automated triggers)</span>
          </label>
          <div><?= ui_button('Save Template', 'primary', 'sm', 'submit', 'check') ?></div>
        </form>
      </details>
    <?php endforeach; ?>
  </div>
<?php endif;
ui_shell_end();
