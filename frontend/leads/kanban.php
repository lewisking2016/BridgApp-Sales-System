<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('leads');
$pdo = db();
$uid = (int) $user['id'];

$stages = [
    'new'           => 'New',
    'contacted'     => 'Contacted',
    'demo_booked'   => 'Demo Booked',
    'demo_done'     => 'Demo Done',
    'proposal_sent' => 'Proposal Sent',
    'negotiation'   => 'Negotiation',
    'won'           => 'Won',
];
$stageKeys = array_keys($stages);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? null)) {
    $leadId = (int) ($_POST['lead_id'] ?? 0);
    $next   = (string) ($_POST['next_stage'] ?? '');
    if ($leadId > 0 && isset($stages[$next])) {
        $sql = 'UPDATE leads SET status = ? WHERE id = ?' . ($scope === 'all' ? '' : ' AND assigned_to = ?');
        $params = $scope === 'all' ? [$next, $leadId] : [$next, $leadId, $uid];
        $pdo->prepare($sql)->execute($params);
        audit_log($uid, 'lead.stage', 'leads', $leadId, null, ['status' => $next]);
    }
    header('Location: /leads/kanban.php');
    exit;
}

$sql = "SELECT l.id, l.business_name, l.phone, l.status, l.estimated_value_cents, l.next_follow_up, u.name AS owner_name
        FROM leads l JOIN users u ON u.id = l.assigned_to
        WHERE l.status != 'lost'" . ($scope === 'all' ? '' : ' AND l.assigned_to = ?') . ' ORDER BY l.updated_at DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($scope === 'all' ? [] : [$uid]);

$grouped = array_fill_keys($stageKeys, []);
foreach ($stmt->fetchAll() as $row) {
    if (isset($grouped[$row['status']])) $grouped[$row['status']][] = $row;
}

ui_shell_start(['title' => 'Pipeline Board', 'active' => 'leads', 'user' => $user]);
ui_page_header(
    'Pipeline Board',
    'Move DukaPOS opportunities across stages in one tap.',
    'BridgApp CRM / Leads / Board',
    ui_button_link('List View', '/leads/index.php', 'secondary', 'md') . ui_button_link('New Lead', '/leads/create.php', 'primary', 'md', 'plus')
);
?>
<div class="rise" style="display:grid;grid-auto-flow:column;grid-auto-columns:minmax(250px,1fr);gap:12px;overflow-x:auto;padding-bottom:8px;">
  <?php foreach ($stages as $key => $label):
      $items = $grouped[$key];
      $colSum = array_sum(array_map(fn($r) => (int) ($r['estimated_value_cents'] ?? 0), $items));
      $idx = array_search($key, $stageKeys, true);
      $nextKey = $stageKeys[$idx + 1] ?? null;
  ?>
    <section class="ba-card" style="padding:12px;background:var(--paper-50);">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;padding-bottom:8px;border-bottom:1px solid var(--border);">
        <strong style="font-size:13.5px;color:var(--ink-950);"><?= e($label) ?> <span style="color:var(--text-muted);font-weight:500;">(<?= count($items) ?>)</span></strong>
        <span class="ba-tabular" style="font-size:11.5px;color:var(--text-muted);"><?= $colSum > 0 ? e(format_kes_cents($colSum)) : '—' ?></span>
      </div>
      <div style="display:grid;gap:8px;">
        <?php if (empty($items)): ?>
          <p style="font-size:12px;color:var(--text-muted);margin:8px 0;text-align:center;">No deals</p>
        <?php else: foreach ($items as $l): ?>
          <article style="background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:10px;box-shadow:var(--shadow-1);">
            <a href="/leads/view.php?id=<?= (int) $l['id'] ?>" style="font-weight:600;font-size:13.5px;color:var(--ink-950);display:block;"><?= e($l['business_name']) ?></a>
            <div style="font-size:11.5px;color:var(--text-muted);margin-top:2px;">
              <?= $l['estimated_value_cents'] !== null ? e(format_kes_cents((int) $l['estimated_value_cents'])) : 'Value unset' ?>
              <?= $scope === 'all' ? ' · ' . e($l['owner_name']) : '' ?>
            </div>
            <?php if ($l['next_follow_up']): ?>
              <div class="ba-tabular" style="font-size:11px;color:<?= $l['next_follow_up'] < date('Y-m-d') ? 'var(--danger)' : 'var(--text-muted)' ?>;margin-top:4px;">Follow-up: <?= e($l['next_follow_up']) ?></div>
            <?php endif; ?>
            <?php if ($nextKey): ?>
              <form method="post" style="margin-top:8px;">
                <?= csrf_field() ?>
                <input type="hidden" name="lead_id" value="<?= (int) $l['id'] ?>">
                <input type="hidden" name="next_stage" value="<?= e($nextKey) ?>">
                <button type="submit" class="ba-btn ba-btn--secondary ba-btn--sm" style="width:100%;height:30px;font-size:11.5px;">Move → <?= e($stages[$nextKey]) ?></button>
              </form>
            <?php endif; ?>
          </article>
        <?php endforeach; endif; ?>
      </div>
    </section>
  <?php endforeach; ?>
</div>
<?php ui_shell_end(); ?>
