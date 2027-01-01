<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/maps.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('visits');
$pdo = db();
$uid = (int) $user['id'];
$id = (int) ($_GET['id'] ?? 0);

$sql = 'SELECT v.*, u.name AS rep_name FROM visits v JOIN users u ON u.id = v.user_id WHERE v.id = ?';
$params = [$id];
if ($scope !== 'all') {
    $sql .= ' AND v.user_id = ?';
    $params[] = $uid;
}
$stmt = $pdo->prepare($sql . ' LIMIT 1');
$stmt->execute($params);
$visit = $stmt->fetch();
if (!$visit) {
    http_response_code(404);
    exit('Visit not found.');
}

$tone = $visit['geofence_status'] === 'verified' ? 'ok' : ($visit['geofence_status'] === 'unverified' ? 'warn' : 'neutral');

ui_shell_start(['title' => 'Visit Details', 'active' => 'visits', 'user' => $user]);
ui_page_header($visit['business_name'], 'Visited by ' . $visit['rep_name'], 'BridgApp CRM / Visits / Detail', ui_button_link('Back', '/visits/index.php', 'secondary', 'sm'));
ui_card_open('rise');
?>
<dl style="display:grid;gap:12px;margin:0;font-size:14px;">
  <div><dt class="ba-microlabel">GPS Status</dt><dd style="margin:4px 0 0;"><?= ui_status_pill($tone, ucfirst(str_replace('_', ' ', $visit['geofence_status']))) ?><?= $visit['distance_metres'] !== null ? ' · ' . (int) $visit['distance_metres'] . 'm from lead pin' : '' ?></dd></div>
  <?php
    $vs = $visit['shift_state'] ?? 'on_duty';
    $vsTone = $vs === 'on_duty' ? 'ok' : ($vs === 'after_clock_out' ? 'warn' : 'danger');
    $vsLabel = match ($vs) { 'after_clock_out' => 'After clock-out', 'before_clock_in' => 'Before clock-in', default => 'On shift' };
  ?>
  <div><dt class="ba-microlabel">Shift Timing</dt><dd style="margin:4px 0 0;"><?= ui_status_pill($vsTone, $vsLabel) ?></dd></div>
  <div><dt class="ba-microlabel">Check-in Time</dt><dd class="ba-tabular" style="margin:4px 0 0;"><?= e($visit['check_in_time']) ?></dd></div>
  <div><dt class="ba-microlabel">Duration</dt><dd class="ba-tabular" style="margin:4px 0 0;"><?= $visit['duration_minutes'] !== null ? (int) $visit['duration_minutes'] . ' minutes' : 'Not recorded' ?></dd></div>
  <div><dt class="ba-microlabel">Coordinates / Accuracy</dt><dd class="ba-tabular" style="margin:4px 0 0;"><?= ($visit['latitude'] !== null && $visit['longitude'] !== null) ? e($visit['latitude'] . ', ' . $visit['longitude']) . ($visit['gps_accuracy_m'] !== null ? ' (±' . (int) $visit['gps_accuracy_m'] . 'm)' : '') : 'No GPS proof' ?></dd></div>
  <div><dt class="ba-microlabel">Notes</dt><dd style="margin:4px 0 0;color:var(--text-muted);"><?= nl2br(e($visit['notes'] ?? '—')) ?></dd></div>
  <?php if ($visit['latitude'] !== null && $visit['longitude'] !== null): ?>
    <div>
      <?php ui_map_assets(); ?>
      <dt class="ba-microlabel" style="margin-bottom:6px;">Visit Map Proof</dt>
      <?= ui_map_canvas('map-visit-view', 240) ?>
      <div style="margin-top:8px;"><?= ui_gmaps_link($visit['latitude'], $visit['longitude']) ?></div>
      <script>
        document.addEventListener('DOMContentLoaded', () => {
          BridgAppMap.showPins('map-visit-view', [{
            lat: <?= json_encode((float) $visit['latitude']) ?>,
            lng: <?= json_encode((float) $visit['longitude']) ?>,
            label: <?= json_encode($visit['business_name']) ?>,
            sub: <?= json_encode($visit['rep_name'] . ' · ' . $visit['geofence_status']) ?>,
            kind: <?= json_encode($visit['geofence_status'] === 'verified' ? 'visit' : 'warn') ?>
          }], false);
        });
      </script>
    </div>
  <?php endif; ?>
</dl>
<?php ui_card_close(); ui_shell_end(); ?>
