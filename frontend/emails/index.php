<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('emails');
$logs = db()->query('SELECT * FROM email_log ORDER BY created_at DESC LIMIT 150')->fetchAll();

ui_shell_start(['title' => 'Email Log', 'active' => 'emails', 'user' => $user]);
ui_page_header(
    'Email Automation & Log',
    'Official company email records sent from crm@bridgapp.africa.',
    'BridgApp CRM / Emails',
    ui_button_link('Templates', '/emails/templates.php', 'secondary', 'md') . ui_button_link('Compose', '/emails/compose.php', 'primary', 'md', 'mail')
);
ui_card_open('rise');
if (empty($logs)):
    echo ui_empty_state('No emails logged yet', 'Configure SMTP and compose or trigger automated digests.');
else: ?>
  <div class="ba-table-wrap">
    <table class="ba-table">
      <thead><tr><th>Recipient</th><th>Subject</th><th>Status</th><th>Time</th></tr></thead>
      <tbody>
        <?php foreach ($logs as $l):
            $tone = $l['status'] === 'sent' ? 'ok' : ($l['status'] === 'failed' ? 'danger' : 'warn');
        ?>
          <tr>
            <td><?= e($l['recipient_email']) ?></td>
            <td><strong><?= e($l['subject']) ?></strong></td>
            <td><?= ui_status_pill($tone, ucfirst($l['status'])) ?></td>
            <td class="ba-tabular"><?= e(date('j M H:i', strtotime($l['created_at']))) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif;
ui_card_close(); ui_shell_end();
