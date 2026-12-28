<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/permissions.php';
require_once __DIR__ . '/../../app/ui.php';

[$user, $scope] = require_module('emails');
$templates = db()->query('SELECT * FROM email_templates ORDER BY `key` ASC')->fetchAll();

ui_shell_start(['title' => 'Email Templates', 'active' => 'emails', 'user' => $user]);
ui_page_header('Email Templates', 'Automated rep and manager notification templates.', 'BridgApp CRM / Emails / Templates', ui_button_link('Back', '/emails/index.php', 'secondary', 'sm'));
ui_card_open('rise');
if (empty($templates)):
    echo ui_empty_state('No templates seeded yet', 'Automated triggers support placeholders like {first_name}, {business_name}, {visits_today}, and {score}.');
else: ?>
  <div class="ba-table-wrap">
    <table class="ba-table">
      <thead><tr><th>Key</th><th>Name</th><th>Subject</th><th>Active</th></tr></thead>
      <tbody>
        <?php foreach ($templates as $t): ?>
          <tr>
            <td class="ba-tabular" style="font-size:12px;"><?= e($t['key']) ?></td>
            <td><strong><?= e($t['name']) ?></strong></td>
            <td><?= e($t['subject']) ?></td>
            <td><?= ui_status_pill($t['is_active'] ? 'ok' : 'neutral', $t['is_active'] ? 'Active' : 'Paused') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif;
ui_card_close(); ui_shell_end();
