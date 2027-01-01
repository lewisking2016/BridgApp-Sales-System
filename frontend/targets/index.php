<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('targets');
$pdo = db();
$month = date('Y-m-01');
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $scope === 'all' && verify_csrf($_POST['csrf_token'] ?? null)) {
    $pdo->prepare(
        'INSERT INTO targets (user_id, month, target_visits, target_new_leads, target_calls, target_won)
         VALUES (?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE target_visits = VALUES(target_visits), target_new_leads = VALUES(target_new_leads), target_calls = VALUES(target_calls), target_won = VALUES(target_won)'
    )->execute([
        (int) $_POST['user_id'],
        $month,
        max(0, (int) $_POST['target_visits']),
        max(0, (int) $_POST['target_new_leads']),
        max(0, (int) $_POST['target_calls']),
        max(0, (int) $_POST['target_won']),
    ]);
    $notice = 'Monthly target saved.';
}

$sql = "SELECT t.*, u.name AS rep_name FROM targets t JOIN users u ON u.id = t.user_id WHERE t.month = ?";
$params = [$month];
if ($scope !== 'all') { $sql .= ' AND t.user_id = ?'; $params[] = (int) $user['id']; }
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$targets = $stmt->fetchAll();

$reps = $scope === 'all' ? $pdo->query("SELECT id, name FROM users WHERE role = 'rep' AND status = 'active' ORDER BY name ASC")->fetchAll() : [];

ui_shell_start(['title' => 'Targets', 'active' => 'targets', 'user' => $user]);
ui_page_header('Targets & Performance', 'Monthly goals for ' . date('F Y') . '.', 'BridgApp CRM / Targets');
if ($notice !== ''): ?><div style="margin-bottom:14px;padding:10px 14px;border-radius:12px;background:var(--ok-bg);color:var(--ok);"><?= e($notice) ?></div><?php endif;

if ($scope === 'all' && !empty($reps)):
  ui_card_open('rise');
  ui_card_head('Set monthly target'); ?>
  <form method="post" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:10px;align-items:end;">
    <?= csrf_field() ?>
    <div><label class="ba-label">Rep</label><select name="user_id" class="ba-select" style="width:100%;"><?php foreach ($reps as $r): ?><option value="<?= (int) $r['id'] ?>"><?= e($r['name']) ?></option><?php endforeach; ?></select></div>
    <div><label class="ba-label">Visits</label><input name="target_visits" type="number" class="ba-input" style="width:100%;" value="300"></div>
    <div><label class="ba-label">Leads</label><input name="target_new_leads" type="number" class="ba-input" style="width:100%;" value="80"></div>
    <div><label class="ba-label">Calls</label><input name="target_calls" type="number" class="ba-input" style="width:100%;" value="400"></div>
    <div><label class="ba-label">Won</label><input name="target_won" type="number" class="ba-input" style="width:100%;" value="10"></div>
    <div><?= ui_button('Save', 'primary', 'md', 'submit') ?></div>
  </form>
  <?php ui_card_close();
endif;

echo '<div style="height:14px;"></div>';
ui_card_open('rise');
if (empty($targets)):
    echo ui_empty_state('No targets set for this month', 'Managers and admins can configure rep targets above.');
else: ?>
  <div class="ba-table-wrap">
    <table class="ba-table">
      <thead><tr><th>Rep</th><th>Visits</th><th>New Leads</th><th>Calls</th><th>Accounts Won</th></tr></thead>
      <tbody>
        <?php foreach ($targets as $t): ?>
          <tr>
            <td><strong><?= e($t['rep_name']) ?></strong></td>
            <td class="ba-tabular"><?= (int) $t['target_visits'] ?></td>
            <td class="ba-tabular"><?= (int) $t['target_new_leads'] ?></td>
            <td class="ba-tabular"><?= (int) $t['target_calls'] ?></td>
            <td class="ba-tabular"><?= (int) $t['target_won'] ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif;
ui_card_close(); ui_shell_end();
