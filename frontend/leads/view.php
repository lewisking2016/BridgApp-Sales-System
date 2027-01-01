<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/maps.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('leads');
$pdo = db();
$uid = (int) $user['id'];
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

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

// Inline Quick-Log Activity (SaS fast capture)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? null)) {
    $type = in_array($_POST['type'] ?? 'note', ['note','call','email','whatsapp','demo','visit'], true) ? (string) $_POST['type'] : 'note';
    $outcome = in_array($_POST['outcome'] ?? 'other', ['no_interest','interested','callback','demo_booked','closed','other'], true) ? (string) $_POST['outcome'] : 'other';
    $notes = trim((string) ($_POST['notes'] ?? '')) ?: null;
    $nextStep = trim((string) ($_POST['next_step'] ?? '')) ?: null;
    $nextDate = trim((string) ($_POST['next_follow_up'] ?? '')) ?: null;
    if ($notes !== null || $nextStep !== null) {
        $pdo->prepare('INSERT INTO lead_activities (lead_id, user_id, type, outcome, notes, next_step) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$id, $uid, $type, $outcome, $notes, $nextStep]);
        if ($nextDate !== null) {
            $pdo->prepare('UPDATE leads SET next_follow_up = ? WHERE id = ?')->execute([$nextDate, $id]);
        } else {
            $pdo->prepare('UPDATE leads SET updated_at = NOW() WHERE id = ?')->execute([$id]);
        }
        if ($outcome === 'closed') {
            $pdo->prepare("UPDATE leads SET status = 'won' WHERE id = ?")->execute([$id]);
        }
    }
    header('Location: /leads/view.php?id=' . $id);
    exit;
}

$actStmt = $pdo->prepare('SELECT a.*, u.name AS user_name FROM lead_activities a JOIN users u ON u.id = a.user_id WHERE a.lead_id = ? ORDER BY a.created_at DESC LIMIT 30');
$actStmt->execute([$id]);
$activities = $actStmt->fetchAll();

$actions = '';
$cleanPhone = preg_replace('/\D+/', '', (string) ($lead['phone'] ?? ''));
if ($cleanPhone !== '') {
    $waPhone = str_starts_with($cleanPhone, '0') ? ('254' . substr($cleanPhone, 1)) : $cleanPhone;
    $actions .= ui_button_link('Call', 'tel:' . $cleanPhone, 'secondary', 'md', 'call');
    $actions .= ui_button_link('WhatsApp', 'https://wa.me/' . $waPhone, 'secondary', 'md', 'mail');
}
$actions .= ui_button_link('Quote', '/leads/quote.php?id=' . $id, 'secondary', 'md');
$actions .= ui_button_link('Edit', '/leads/edit.php?id=' . $id, 'secondary', 'md');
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
    <form method="post" style="display:grid;gap:8px;margin-bottom:14px;padding:12px;border-radius:12px;border:1px solid var(--border);background:var(--paper-50);">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= $id ?>">
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:8px;">
        <select name="type" class="ba-select" style="min-height:38px;padding:4px 8px;font-size:13px;">
          <option value="note">Note</option><option value="call">Call</option><option value="whatsapp">WhatsApp</option><option value="email">Email</option><option value="demo">Demo</option>
        </select>
        <select name="outcome" class="ba-select" style="min-height:38px;padding:4px 8px;font-size:13px;">
          <option value="interested">Interested</option><option value="callback">Callback</option><option value="demo_booked">Demo booked</option><option value="closed">Closed (Won)</option><option value="no_interest">No interest</option><option value="other">Other</option>
        </select>
        <input type="date" name="next_follow_up" class="ba-input" style="min-height:38px;padding:4px 8px;font-size:13px;" title="Next follow-up date">
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <input type="text" name="notes" class="ba-input" style="flex:1;min-width:180px;min-height:38px;padding:4px 10px;font-size:13px;" placeholder="Quick note about this customer…" required>
        <?= ui_button('Log', 'primary', 'sm', 'submit') ?>
      </div>
    </form>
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
      <?php
        $ls = $lead['shift_state'] ?? 'on_duty';
        $lsTone = $ls === 'on_duty' ? 'ok' : ($ls === 'after_clock_out' ? 'warn' : 'danger');
        $lsLabel = match ($ls) { 'after_clock_out' => 'After clock-out', 'before_clock_in' => 'Before clock-in', default => 'On shift' };
      ?>
      <div><dt class="ba-microlabel">Shift Timing</dt><dd style="margin:3px 0 0;"><?= ui_status_pill($lsTone, $lsLabel) ?></dd></div>
      <div><dt class="ba-microlabel">Next Follow-up</dt><dd class="ba-tabular" style="margin:3px 0 0;"><?= e($lead['next_follow_up'] ?? '—') ?></dd></div>
      <div><dt class="ba-microlabel">GPS Coordinates</dt><dd class="ba-tabular" style="margin:3px 0 0;"><?= ($lead['latitude'] !== null && $lead['longitude'] !== null) ? e($lead['latitude'] . ', ' . $lead['longitude']) : 'Not pinned' ?></dd></div>
      <?php if ($lead['latitude'] !== null && $lead['longitude'] !== null): ?>
        <div>
          <?php ui_map_assets(); ?>
          <?= ui_map_canvas('map-lead-view', 190) ?>
          <div style="margin-top:8px;"><?= ui_gmaps_link($lead['latitude'], $lead['longitude']) ?></div>
          <script>
            document.addEventListener('DOMContentLoaded', () => {
              BridgAppMap.showPins('map-lead-view', [{
                lat: <?= json_encode((float) $lead['latitude']) ?>,
                lng: <?= json_encode((float) $lead['longitude']) ?>,
                label: <?= json_encode($lead['business_name']) ?>,
                sub: <?= json_encode($lead['location_text'] ?? '') ?>,
                kind: 'lead'
              }], false);
            });
          </script>
        </div>
      <?php endif; ?>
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
