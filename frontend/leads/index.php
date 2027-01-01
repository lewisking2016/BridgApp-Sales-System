<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('leads');
$pdo = db();
$uid = (int) $user['id'];

$statusFilter = trim((string) ($_GET['status'] ?? ''));
$search = trim((string) ($_GET['q'] ?? ''));

$where = [];
$params = [];
if ($scope !== 'all') {
    $where[] = 'l.assigned_to = ?';
    $params[] = $uid;
}
if ($statusFilter !== '') {
    $where[] = 'l.status = ?';
    $params[] = $statusFilter;
}
if ($search !== '') {
    $where[] = '(l.business_name LIKE ? OR l.phone LIKE ? OR l.contact_person LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like; $params[] = $like; $params[] = $like;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare(
    "SELECT l.*, t.name AS territory_name, u.name AS owner_name
     FROM leads l
     LEFT JOIN territories t ON t.id = l.territory_id
     LEFT JOIN users u ON u.id = l.assigned_to
     {$whereSql}
     ORDER BY l.updated_at DESC
     LIMIT 200"
);
$stmt->execute($params);
$leads = $stmt->fetchAll();

$statusTone = fn(string $s): string => match ($s) {
    'won' => 'ok',
    'lost' => 'danger',
    'proposal_sent', 'negotiation', 'demo_booked', 'demo_done' => 'warn',
    default => 'neutral',
};

ui_shell_start(['title' => 'Leads & Pipeline', 'active' => 'leads', 'user' => $user]);
ui_page_header(
    'Leads & Pipeline',
    ($scope === 'all' ? 'All business opportunities across territories.' : 'Your assigned leads and active pipeline.'),
    'BridgApp CRM / Leads',
    ui_button_link('Board View', '/leads/kanban.php', 'secondary', 'md') . ui_button_link('New Lead', '/leads/create.php', 'primary', 'md', 'plus')
);

ui_card_open('rise');
?>
<form method="get" style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px;">
  <input type="search" name="q" class="ba-input" placeholder="Search business, contact, or phone…" value="<?= e($search) ?>" style="flex:1;min-width:200px;">
  <select name="status" class="ba-select" style="min-width:160px;">
    <option value="">All stages</option>
    <?php foreach (['new','contacted','demo_booked','demo_done','proposal_sent','negotiation','won','lost'] as $st): ?>
      <option value="<?= e($st) ?>"<?= $statusFilter === $st ? ' selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $st))) ?></option>
    <?php endforeach; ?>
  </select>
  <?= ui_button('Filter', 'secondary', 'md', 'submit') ?>
</form>

<?php if (empty($leads)): ?>
  <?= ui_empty_state('No leads found', 'Start building your pipeline by adding a business opportunity.', ui_button_link('Add First Lead', '/leads/create.php', 'primary', 'sm', 'plus')) ?>
<?php else: ?>
  <div class="ba-table-wrap">
    <table class="ba-table">
      <thead>
        <tr>
          <th>Business</th>
          <th>Stage</th>
          <th>Est. Value</th>
          <th>Territory</th>
          <?php if ($scope === 'all'): ?><th>Owner</th><?php endif; ?>
          <th>Follow-up</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($leads as $l): ?>
          <tr>
            <td>
              <strong><a href="/leads/view.php?id=<?= (int) $l['id'] ?>" style="color:var(--ink-950);"><?= e($l['business_name']) ?></a></strong>
              <div style="font-size:12px;color:var(--text-muted);"><?= e(trim(($l['contact_person'] ?? '') . ' · ' . ($l['phone'] ?? ''), ' ·')) ?></div>
            </td>
            <td><?= ui_status_pill($statusTone($l['status']), ucwords(str_replace('_', ' ', $l['status']))) ?></td>
            <td class="ba-tabular"><?= $l['estimated_value_cents'] !== null ? e(format_kes_cents((int) $l['estimated_value_cents'])) : '—' ?></td>
            <td><?= e($l['territory_name'] ?? '—') ?></td>
            <?php if ($scope === 'all'): ?><td><?= e($l['owner_name'] ?? '—') ?></td><?php endif; ?>
            <td class="ba-tabular"><?= e($l['next_follow_up'] ?? '—') ?></td>
            <td style="text-align:right;"><?= ui_button_link('Open', '/leads/view.php?id=' . (int) $l['id'], 'secondary', 'sm') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif;
ui_card_close();
ui_shell_end();
