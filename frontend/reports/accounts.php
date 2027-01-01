<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('reports');
$pdo = db();

$sql = "SELECT a.*, u.name AS owner_name FROM accounts a JOIN users u ON u.id = a.assigned_to";
$params = [];
if ($scope !== 'all') { $sql .= ' WHERE a.assigned_to = ?'; $params[] = (int) $user['id']; }
$sql .= ' ORDER BY a.renewal_date ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$accounts = $stmt->fetchAll();

ui_shell_start(['title' => 'Accounts Report', 'active' => 'reports', 'user' => $user]);
ui_page_header('Active Accounts & Renewals', 'All paying accounts sorted by renewal date.', 'BridgApp CRM / Reports / Accounts', ui_button_link('Back', '/reports/index.php', 'ghost', 'sm'));
ui_card_open('rise');
if (empty($accounts)):
    echo ui_empty_state('No accounts yet', 'Won leads converted to Active Accounts appear here.');
else: ?>
  <div class="ba-table-wrap">
    <table class="ba-table">
      <thead><tr><th>Account</th><th>Plan</th><th>Owner</th><th>MRR</th><th>Renewal</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($accounts as $a): ?>
          <tr>
            <td><strong><?= e($a['business_name']) ?></strong></td>
            <td><?= e(ucfirst($a['plan'])) ?></td>
            <td><?= e($a['owner_name']) ?></td>
            <td class="ba-tabular"><?= e(format_kes_cents((int) $a['monthly_fee_cents'])) ?></td>
            <td class="ba-tabular"><?= e($a['renewal_date'] ?? '—') ?></td>
            <td><?= ui_status_pill($a['status'] === 'active' ? 'ok' : ($a['status'] === 'past_due' ? 'danger' : 'neutral'), ucwords(str_replace('_', ' ', $a['status']))) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif;
ui_card_close(); ui_shell_end();
