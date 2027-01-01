<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('leave');
$pdo = db();
$uid = (int) $user['id'];
$yr = (int) date('Y');

$bStmt = $pdo->prepare('SELECT * FROM leave_balances WHERE user_id = ? AND year = ? LIMIT 1');
$bStmt->execute([$uid, $yr]);
$bal = $bStmt->fetch();

$sql = 'SELECT lr.*, u.name AS rep_name FROM leave_requests lr JOIN users u ON u.id = lr.user_id';
$params = [];
if ($scope !== 'all') { $sql .= ' WHERE lr.user_id = ?'; $params[] = $uid; }
$sql .= ' ORDER BY lr.created_at DESC LIMIT 100';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$requests = $stmt->fetchAll();

$actions = ui_button_link('Request Leave', '/leave/request.php', 'primary', 'md', 'plus');
if ($scope === 'all') $actions .= ui_button_link('Approvals', '/leave/approvals.php', 'secondary', 'md');

ui_shell_start(['title' => 'Leave', 'active' => 'leave', 'user' => $user]);
ui_page_header('Leave & Balances', 'Statutory leave tracking and approvals.', 'BridgApp CRM / Leave', $actions);

if ($bal): ?>
  <div class="ba-kpi-grid rise" style="margin-bottom:16px;">
    <?= ui_kpi_card(['label' => 'Annual Remaining', 'value' => max(0, (int) $bal['annual_entitlement'] - (int) $bal['annual_used']) . 'd', 'note' => (int) $bal['annual_used'] . ' used of ' . (int) $bal['annual_entitlement'], 'icon' => 'leave']) ?>
    <?= ui_kpi_card(['label' => 'Sick Remaining', 'value' => max(0, (int) $bal['sick_entitlement'] - (int) $bal['sick_used']) . 'd', 'note' => (int) $bal['sick_used'] . ' used of ' . (int) $bal['sick_entitlement'], 'icon' => 'shield']) ?>
  </div>
<?php endif;

ui_card_open('rise');
if (empty($requests)):
    echo ui_empty_state('No leave requests', 'Submit a request when you need time off.');
else: ?>
  <div class="ba-table-wrap">
    <table class="ba-table">
      <thead><tr><?php if ($scope === 'all'): ?><th>Employee</th><?php endif; ?><th>Type</th><th>Dates</th><th>Days</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($requests as $r):
            $tone = $r['status'] === 'approved' ? 'ok' : ($r['status'] === 'rejected' ? 'danger' : 'warn');
        ?>
          <tr>
            <?php if ($scope === 'all'): ?><td><strong><?= e($r['rep_name']) ?></strong></td><?php endif; ?>
            <td><?= e(ucfirst($r['type'])) ?></td>
            <td class="ba-tabular"><?= e($r['start_date']) ?> → <?= e($r['end_date']) ?></td>
            <td class="ba-tabular"><?= (int) $r['days_requested'] ?></td>
            <td><?= ui_status_pill($tone, ucfirst($r['status'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif;
ui_card_close(); ui_shell_end();
