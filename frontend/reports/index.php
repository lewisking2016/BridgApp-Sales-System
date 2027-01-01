<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('reports');
$pdo = db();
$uid = (int) $user['id'];

$accWhere = $scope === 'all' ? '' : 'AND assigned_to = ' . $uid;
$leadWhere = $scope === 'all' ? '' : 'AND assigned_to = ' . $uid;
$visWhere = $scope === 'all' ? '' : 'AND user_id = ' . $uid;
$callWhere = $scope === 'all' ? '' : 'AND user_id = ' . $uid;

$paying = (int) $pdo->query("SELECT COUNT(*) FROM accounts WHERE status = 'active' {$accWhere}")->fetchColumn();
$mrr = (int) $pdo->query("SELECT COALESCE(SUM(monthly_fee_cents), 0) FROM accounts WHERE status = 'active' {$accWhere}")->fetchColumn();
$pipelineVal = (int) $pdo->query("SELECT COALESCE(SUM(estimated_value_cents), 0) FROM leads WHERE status NOT IN ('won','lost') {$leadWhere}")->fetchColumn();
$weekVisits = (int) $pdo->query("SELECT COUNT(*) FROM visits WHERE check_in_time >= (CURDATE() - INTERVAL 7 DAY) {$visWhere}")->fetchColumn();
$weekCalls = (int) $pdo->query("SELECT COUNT(*) FROM calls WHERE call_time >= (CURDATE() - INTERVAL 7 DAY) {$callWhere}")->fetchColumn();
$staleDays = max(1, (int) get_setting('stale_lead_days', '14'));
$staleLeads = (int) $pdo->query("SELECT COUNT(*) FROM leads WHERE status NOT IN ('won','lost') AND updated_at < (NOW() - INTERVAL {$staleDays} DAY) {$leadWhere}")->fetchColumn();

$repPerf = [];
if ($scope === 'all') {
    $repPerf = $pdo->query(
        "SELECT u.name,
           (SELECT COUNT(*) FROM visits v WHERE v.user_id = u.id AND v.check_in_time >= (CURDATE() - INTERVAL 7 DAY)) AS visits_7d,
           (SELECT COUNT(*) FROM calls c WHERE c.user_id = u.id AND c.call_time >= (CURDATE() - INTERVAL 7 DAY)) AS calls_7d,
           (SELECT COUNT(*) FROM accounts a WHERE a.assigned_to = u.id AND a.status = 'active') AS accounts_active
         FROM users u WHERE u.role = 'rep' AND u.status = 'active' ORDER BY visits_7d DESC"
    )->fetchAll();
}

ui_shell_start(['title' => 'Reports', 'active' => 'reports', 'user' => $user]);
$acts = ui_button_link('Forecast', '/reports/forecast.php', 'primary', 'md', 'chart')
      . ui_button_link('Stalled', '/reports/stalled.php', 'secondary', 'md')
      . ui_button_link('Weekly', '/reports/team_weekly.php', 'secondary', 'md');
if (user_can($user, 'integrity')) $acts .= ui_button_link('Integrity', '/reports/integrity.php', 'secondary', 'md', 'shield');
ui_page_header('Reports', 'Management answers computed directly from live records.', 'BridgApp CRM / Reports', $acts);
?>
<div class="ba-kpi-grid rise" style="margin-bottom:16px;">
  <?= ui_kpi_card(['label' => 'Paying Customers', 'value' => (string) $paying, 'note' => 'MRR ' . format_kes_cents($mrr), 'icon' => 'accounts', 'mode' => 'ink']) ?>
  <?= ui_kpi_card(['label' => 'Pipeline Value', 'value' => format_kes_cents($pipelineVal), 'note' => 'Open opportunities', 'icon' => 'chart']) ?>
  <?= ui_kpi_card(['label' => 'Visits (7 days)', 'value' => (string) $weekVisits, 'note' => $weekCalls . ' calls logged', 'icon' => 'visit']) ?>
  <?= ui_kpi_card(['label' => 'Stale Leads', 'value' => (string) $staleLeads, 'note' => "No activity in {$staleDays}d", 'icon' => 'alert', 'tone' => $staleLeads > 0 ? 'warn' : 'ok']) ?>
</div>

<?php if ($scope === 'all'):
  ui_card_open('rise');
  ui_card_head('Team weekly performance', 'Last 7 days per active sales rep');
  if (empty($repPerf)):
      echo ui_empty_state('No active reps yet', 'Create sales rep accounts in Users to track team performance.');
  else: ?>
    <div class="ba-table-wrap">
      <table class="ba-table">
        <thead><tr><th>Rep</th><th>Visits (7d)</th><th>Calls (7d)</th><th>Active Accounts</th></tr></thead>
        <tbody>
          <?php foreach ($repPerf as $r): ?>
            <tr>
              <td><strong><?= e($r['name']) ?></strong></td>
              <td class="ba-tabular"><?= (int) $r['visits_7d'] ?></td>
              <td class="ba-tabular"><?= (int) $r['calls_7d'] ?></td>
              <td class="ba-tabular"><?= (int) $r['accounts_active'] ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif;
  ui_card_close();
endif;
ui_shell_end();
