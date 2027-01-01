<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('reports');
if ($scope !== 'all') { header('Location: /reports/index.php'); exit; }
$pdo = db();

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $rows = $pdo->query(
        "SELECT u.name,
           (SELECT COUNT(*) FROM visits v WHERE v.user_id = u.id AND v.check_in_time >= (CURDATE() - INTERVAL 7 DAY)) AS visits_7d,
           (SELECT COUNT(*) FROM calls c WHERE c.user_id = u.id AND c.call_time >= (CURDATE() - INTERVAL 7 DAY)) AS calls_7d,
           (SELECT COUNT(*) FROM leads l WHERE l.created_by = u.id AND l.created_at >= (CURDATE() - INTERVAL 7 DAY)) AS leads_7d,
           (SELECT COUNT(*) FROM accounts a WHERE a.assigned_to = u.id AND a.status = 'active') AS active_accounts
         FROM users u WHERE u.role = 'rep' AND u.status = 'active' ORDER BY visits_7d DESC"
    )->fetchAll();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="bridgapp-team-weekly-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Rep', 'Visits (7d)', 'Calls (7d)', 'New Leads (7d)', 'Active Accounts']);
    foreach ($rows as $r) {
        $safeName = preg_match('/^[=+\-@]/', $r['name']) ? "'" . $r['name'] : $r['name'];
        fputcsv($out, [$safeName, $r['visits_7d'], $r['calls_7d'], $r['leads_7d'], $r['active_accounts']]);
    }
    fclose($out);
    exit;
}

$rows = $pdo->query(
    "SELECT u.name,
       (SELECT COUNT(*) FROM visits v WHERE v.user_id = u.id AND v.check_in_time >= (CURDATE() - INTERVAL 7 DAY)) AS visits_7d,
       (SELECT COUNT(*) FROM calls c WHERE c.user_id = u.id AND c.call_time >= (CURDATE() - INTERVAL 7 DAY)) AS calls_7d,
       (SELECT COUNT(*) FROM leads l WHERE l.created_by = u.id AND l.created_at >= (CURDATE() - INTERVAL 7 DAY)) AS leads_7d,
       (SELECT COUNT(*) FROM accounts a WHERE a.assigned_to = u.id AND a.status = 'active') AS active_accounts
     FROM users u WHERE u.role = 'rep' AND u.status = 'active' ORDER BY visits_7d DESC"
)->fetchAll();

ui_shell_start(['title' => 'Team Weekly Report', 'active' => 'reports', 'user' => $user]);
ui_page_header('Team Weekly Report', 'Rolling 7-day sales execution summary.', 'BridgApp CRM / Reports / Weekly', ui_button_link('Export CSV', '/reports/team_weekly.php?export=csv', 'secondary', 'sm') . ui_button_link('Back', '/reports/index.php', 'ghost', 'sm'));
ui_card_open('rise');
if (empty($rows)):
    echo ui_empty_state('No active reps', 'Add sales rep accounts to populate weekly comparisons.');
else: ?>
  <div class="ba-table-wrap">
    <table class="ba-table">
      <thead><tr><th>Rep</th><th>Visits (7d)</th><th>Calls (7d)</th><th>New Leads (7d)</th><th>Active Accounts</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr><td><strong><?= e($r['name']) ?></strong></td><td class="ba-tabular"><?= (int) $r['visits_7d'] ?></td><td class="ba-tabular"><?= (int) $r['calls_7d'] ?></td><td class="ba-tabular"><?= (int) $r['leads_7d'] ?></td><td class="ba-tabular"><?= (int) $r['active_accounts'] ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif;
ui_card_close(); ui_shell_end();
