<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('calls');
$pdo = db();
$uid = (int) $user['id'];

$where = $scope === 'all' ? '' : 'WHERE c.user_id = ?';
$params = $scope === 'all' ? [] : [$uid];
$stmt = $pdo->prepare(
    "SELECT c.*, u.name AS rep_name, l.business_name
     FROM calls c
     JOIN users u ON u.id = c.user_id
     LEFT JOIN leads l ON l.id = c.lead_id
     {$where}
     ORDER BY c.call_time DESC
     LIMIT 150"
);
$stmt->execute($params);
$calls = $stmt->fetchAll();

ui_shell_start(['title' => 'Calls', 'active' => 'calls', 'user' => $user]);
ui_page_header('Calls', 'Phone outreach, outcomes, and scheduled callbacks.', 'BridgApp CRM / Calls', ui_button_link('Log Call', '/calls/create.php', 'primary', 'md', 'plus'));
ui_card_open('rise');
if (empty($calls)):
    echo ui_empty_state('No calls logged yet', 'Record every outbound or inbound sales call with its outcome.', ui_button_link('Log Call', '/calls/create.php', 'primary', 'sm', 'call'));
else: ?>
  <div class="ba-table-wrap">
    <table class="ba-table">
      <thead><tr><th>Contact / Phone</th><?php if ($scope === 'all'): ?><th>Rep</th><?php endif; ?><th>Direction</th><th>Outcome</th><th>Next Call</th><th>When</th></tr></thead>
      <tbody>
        <?php foreach ($calls as $c): ?>
          <tr>
            <td><strong><?= e($c['business_name'] ?: $c['phone_number']) ?></strong><div style="font-size:12px;color:var(--text-muted);"><?= e($c['phone_number']) ?></div></td>
            <?php if ($scope === 'all'): ?><td><?= e($c['rep_name']) ?></td><?php endif; ?>
            <td><?= e(ucfirst($c['direction'])) ?></td>
            <td><?= e(ucwords(str_replace('_', ' ', $c['outcome']))) ?></td>
            <td class="ba-tabular"><?= e($c['next_call_date'] ?? '—') ?></td>
            <td class="ba-tabular"><?= e(date('j M H:i', strtotime($c['call_time']))) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif;
ui_card_close(); ui_shell_end();
