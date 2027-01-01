<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('accounts');
$pdo = db();
$uid = (int) $user['id'];

$where = $scope === 'all' ? '' : 'WHERE a.assigned_to = ?';
$params = $scope === 'all' ? [] : [$uid];
$stmt = $pdo->prepare("SELECT a.*, u.name AS owner_name FROM accounts a JOIN users u ON u.id = a.assigned_to {$where} ORDER BY a.created_at DESC");
$stmt->execute($params);
$accounts = $stmt->fetchAll();

ui_shell_start(['title' => 'Active Accounts', 'active' => 'accounts', 'user' => $user]);
ui_page_header('Active Accounts', 'Paying customers, plans, renewals, and ownership.', 'BridgApp CRM / Accounts', ui_button_link('New Account', '/accounts/create.php', 'primary', 'md', 'plus'));
ui_card_open('rise');
if (empty($accounts)):
    echo ui_empty_state('No active accounts yet', 'Convert a won lead or add an existing paying customer.', ui_button_link('Add Account', '/accounts/create.php', 'primary', 'sm', 'plus'));
else: ?>
  <div class="ba-table-wrap">
    <table class="ba-table">
      <thead><tr><th>Business</th><th>Product / Plan</th><?php if ($scope === 'all'): ?><th>Owner</th><?php endif; ?><th>Monthly Fee</th><th>Renewal</th><th>Status</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($accounts as $a):
            $tone = $a['status'] === 'active' ? 'ok' : ($a['status'] === 'past_due' ? 'danger' : 'neutral');
        ?>
          <tr>
            <td><strong><?= e($a['business_name']) ?></strong></td>
            <td><?= e($a['product'] . ' · ' . ucfirst($a['plan'])) ?></td>
            <?php if ($scope === 'all'): ?><td><?= e($a['owner_name']) ?></td><?php endif; ?>
            <td class="ba-tabular"><?= e(format_kes_cents((int) $a['monthly_fee_cents'])) ?></td>
            <td class="ba-tabular"><?= e($a['renewal_date'] ?? '—') ?></td>
            <td><?= ui_status_pill($tone, ucwords(str_replace('_', ' ', $a['status']))) ?></td>
            <td style="text-align:right;"><?= ui_button_link('View', '/accounts/view.php?id=' . (int) $a['id'], 'secondary', 'sm') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif;
ui_card_close(); ui_shell_end();
