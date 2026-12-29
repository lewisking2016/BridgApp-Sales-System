<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/permissions.php';
require_once __DIR__ . '/../../app/ui.php';

[$user, $scope] = require_module('leads');
$pdo = db();
$uid = (int) $user['id'];
$id = (int) ($_GET['id'] ?? 0);

$sql = 'SELECT l.*, t.name AS territory_name, u.name AS owner_name FROM leads l LEFT JOIN territories t ON t.id = l.territory_id LEFT JOIN users u ON u.id = l.assigned_to WHERE l.id = ?';
$params = [$id];
if ($scope !== 'all') {
    $sql .= ' AND l.assigned_to = ?';
    $params[] = $uid;
}
$stmt = $pdo->prepare($sql . ' LIMIT 1');
$stmt->execute($params);
$lead = $stmt->fetch();
if (!$lead) {
    http_response_code(404);
    exit('Lead not found or not assigned to you.');
}

$actStmt = $pdo->prepare('SELECT a.*, u.name AS user_name FROM lead_activities a JOIN users u ON u.id = a.user_id WHERE a.lead_id = ? ORDER BY a.created_at DESC LIMIT 30');
$actStmt->execute([$id]);
$activities = $actStmt->fetchAll();

$actions = ui_button_link('Edit', '/leads/edit.php?id=' . $id, 'secondary', 'md');
if ($lead['status'] === 'won') {
    $actions .= ui_button_link('Convert to Account', '/leads/convert.php?id=' . $id, 'vivid', 'md', 'accounts');
}

ui_shell_start(['title' => $lead['business_name'], 'active' => 'leads', 'user' => $user]);
ui_page_header(
    $lead['business_name'],
    trim(($lead['contact_person'] ?? '') . ' · ' . ($lead['phone'] ?? '') . ' · ' . ($lead['location_text'] ?? ''), ' ·'),
    'BridgApp CRM / Leads / Detail',
    $actions
);
?>
<div class="ba-grid-main rise">
  <?php ui_card_open(); ?>
    <?php ui_card_head('Activity timeline', count($activities) . ' recorded events', ui_button_link('Log Visit', '/visits/create.php?lead_id=' . $id, 'secondary', 'sm', 'visit') . ui_button_link('Log Call', '/calls/create.php?lead_id=' . $id, 'secondary', 'sm', 'call')); ?>
    <?php if (empty($activities)): ?>
      <?= ui_empty_state('No activity yet', 'Log a visit or call to track progress on this lead.') ?>
    <?php else: ?>
      <div class="ba-table-wrap">
        <table class="ba-table">
          <thead><tr><th>Type</th><th>Outcome</th><th>Notes</th><th>When</th></tr></thead>
          <tbody>
            <?php foreach ($activities as $a): ?>
              <tr>
                <td><strong><?= e(ucfirst($a['type'])) ?></strong><div style="font-size:11.5px;color:var(--text-muted);"><?= e($a['user_name']) ?></div></td>
                <td><?= e(ucwords(str_replace('_', ' ', $a['outcome']))) ?></td>
                <td><?= e($a['notes'] ?? '—') ?><?= $a['next_step'] ? '<div style="font-size:11.5px;color:var(--text-muted);">Next: ' . e($a['next_step']) . '</div>' : '' ?></td>
                <td class="ba-tabular" style="font-size:12px;"><?= e(date('j M H:i', strtotime($a['created_at']))) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  <?php ui_card_close(); ?>

  <?php ui_card_open(); ?>
    <?php ui_card_head('Lead details'); ?>
    <dl style="display:grid;gap:10px;margin:0;font-size:13.5px;">
      <div><dt class="ba-microlabel">Stage</dt><dd style="margin:3px 0 0;"><?= ui_status_pill($lead['status'] === 'won' ? 'ok' : ($lead['status'] === 'lost' ? 'danger' : 'warn'), ucwords(str_replace('_', ' ', $lead['status']))) ?></dd></div>
      <div><dt class="ba-microlabel">Estimated Value</dt><dd class="ba-tabular" style="margin:3px 0 0;font-weight:600;"><?= $lead['estimated_value_cents'] !== null ? e(format_kes_cents((int) $lead['estimated_value_cents'])) : '—' ?></dd></div>
      <div><dt class="ba-microlabel">Territory</dt><dd style="margin:3px 0 0;"><?= e($lead['territory_name'] ?? '—') ?></dd></div>
      <div><dt class="ba-microlabel">Owner</dt><dd style="margin:3px 0 0;"><?= e($lead['owner_name'] ?? '—') ?></dd></div>
      <div><dt class="ba-microlabel">Source</dt><dd style="margin:3px 0 0;"><?= e(ucfirst($lead['source'])) ?></dd></div>
      <div><dt class="ba-microlabel">Next Follow-up</dt><dd class="ba-tabular" style="margin:3px 0 0;"><?= e($lead['next_follow_up'] ?? '—') ?></dd></div>
      <div><dt class="ba-microlabel">GPS Coordinates</dt><dd class="ba-tabular" style="margin:3px 0 0;"><?= ($lead['latitude'] !== null && $lead['longitude'] !== null) ? e($lead['latitude'] . ', ' . $lead['longitude']) : 'Not pinned' ?></dd></div>
      <div><dt class="ba-microlabel">DukaPOS Checklist</dt><dd style="margin:4px 0 0;display:flex;flex-wrap:wrap;gap:10px;">
        <?= ui_status_pill(!empty($lead['flyer_left']) ? 'ok' : 'neutral', !empty($lead['flyer_left']) ? 'Flyer left' : 'No flyer') ?>
        <?= ui_status_pill(!empty($lead['etims_interest']) ? 'ok' : 'neutral', !empty($lead['etims_interest']) ? 'eTIMS interest' : 'No eTIMS') ?>
        <?= ui_status_pill(!empty($lead['dukapos_activated']) ? 'ok' : 'warn', !empty($lead['dukapos_activated']) ? 'Activated' : 'Not activated') ?>
      </dd></div>
      <?php if (!empty($lead['notes'])): ?>
        <div><dt class="ba-microlabel">Notes</dt><dd style="margin:3px 0 0;color:var(--text-muted);"><?= nl2br(e($lead['notes'])) ?></dd></div>
      <?php endif; ?>
    </dl>
  <?php ui_card_close(); ?>
</div>
<?php ui_shell_end(); ?>
