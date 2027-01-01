<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('reports');
$pdo = db();
$uid = (int) $user['id'];

$weights = [
    'new'           => 0.10,
    'contacted'     => 0.20,
    'demo_booked'   => 0.35,
    'demo_done'     => 0.50,
    'proposal_sent' => 0.65,
    'negotiation'   => 0.80,
    'won'           => 1.00,
];

$sql = "SELECT status, COUNT(*) AS cnt, COALESCE(SUM(estimated_value_cents), 0) AS raw_cents
        FROM leads WHERE status != 'lost'" . ($scope === 'all' ? '' : ' AND assigned_to = ?') . ' GROUP BY status';
$stmt = $pdo->prepare($sql);
$stmt->execute($scope === 'all' ? [] : [$uid]);

$rows = [];
$rawTotal = 0;
$weightedTotal = 0;
$bestCase = 0;
$commit = 0;
foreach ($stmt->fetchAll() as $r) {
    $rows[$r['status']] = ['cnt' => (int) $r['cnt'], 'raw' => (int) $r['raw_cents']];
}
foreach ($weights as $st => $w) {
    $raw = $rows[$st]['raw'] ?? 0;
    $rawTotal += $raw;
    $weightedTotal += (int) round($raw * $w);
    if ($w >= 0.50) $bestCase += $raw;
    if ($w >= 0.80) $commit += $raw;
}

ui_shell_start(['title' => 'Sales Forecast', 'active' => 'reports', 'user' => $user]);
ui_page_header('Weighted Sales Forecast', 'Stage-probability revenue projection (Pipeline / Best Case / Commit).', 'BridgApp CRM / Reports / Forecast', ui_button_link('Back', '/reports/index.php', 'secondary', 'sm'));
?>
<div class="ba-kpi-grid rise" style="margin-bottom:16px;">
  <?= ui_kpi_card(['label' => 'Weighted Forecast', 'value' => format_kes_cents($weightedTotal), 'note' => 'Probability-adjusted MRR', 'icon' => 'chart', 'mode' => 'ink']) ?>
  <?= ui_kpi_card(['label' => 'Commit (80%+)', 'value' => format_kes_cents($commit), 'note' => 'Negotiation + Won', 'icon' => 'check', 'tone' => 'ok']) ?>
  <?= ui_kpi_card(['label' => 'Best Case (50%+)', 'value' => format_kes_cents($bestCase), 'note' => 'Demo done and above', 'icon' => 'accounts']) ?>
  <?= ui_kpi_card(['label' => 'Total Open + Won', 'value' => format_kes_cents($rawTotal), 'note' => 'Unweighted pipeline', 'icon' => 'leads']) ?>
</div>

<?php ui_card_open('rise'); ?>
<?php ui_card_head('Stage breakdown', 'Weights reflect likelihood to close as a paying DukaPOS account'); ?>
<div class="ba-table-wrap">
  <table class="ba-table">
    <thead><tr><th>Stage</th><th>Deals</th><th>Probability</th><th>Raw Value</th><th>Weighted Value</th></tr></thead>
    <tbody>
      <?php foreach ($weights as $st => $w):
          $cnt = $rows[$st]['cnt'] ?? 0;
          $raw = $rows[$st]['raw'] ?? 0;
      ?>
        <tr>
          <td><strong><?= e(ucwords(str_replace('_', ' ', $st))) ?></strong></td>
          <td class="ba-tabular"><?= $cnt ?></td>
          <td class="ba-tabular"><?= (int) round($w * 100) ?>%</td>
          <td class="ba-tabular"><?= e(format_kes_cents($raw)) ?></td>
          <td class="ba-tabular"><strong><?= e(format_kes_cents((int) round($raw * $w))) ?></strong></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php ui_card_close(); ui_shell_end(); ?>
