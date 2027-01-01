<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/maps.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('attendance');
if ($scope !== 'all') {
    header('Location: /attendance/clock.php');
    exit;
}

$pdo = db();
$users = $pdo->query("SELECT id, name, role FROM users WHERE status = 'active' ORDER BY role = 'rep' DESC, name ASC")->fetchAll();
$selectedUser = (int) ($_GET['user_id'] ?? ($users[0]['id'] ?? 0));
$selectedDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['date'] ?? '')) ? (string) $_GET['date'] : date('Y-m-d');

$attStmt = $pdo->prepare('SELECT * FROM attendance WHERE user_id = ? AND work_date = ? LIMIT 1');
$attStmt->execute([$selectedUser, $selectedDate]);
$att = $attStmt->fetch();

$lStmt = $pdo->prepare('SELECT id, business_name, location_text, latitude, longitude, created_at FROM leads WHERE created_by = ? AND DATE(created_at) = ? AND latitude IS NOT NULL AND longitude IS NOT NULL ORDER BY created_at ASC');
$lStmt->execute([$selectedUser, $selectedDate]);
$leads = $lStmt->fetchAll();

$vStmt = $pdo->prepare('SELECT id, business_name, geofence_status, distance_metres, latitude, longitude, check_in_time FROM visits WHERE user_id = ? AND DATE(check_in_time) = ? AND latitude IS NOT NULL AND longitude IS NOT NULL ORDER BY check_in_time ASC');
$vStmt->execute([$selectedUser, $selectedDate]);
$visits = $vStmt->fetchAll();

// Build chronological route pins: Clock In -> Leads/Visits -> Clock Out
$pins = [];
if ($att && $att['clock_in_lat'] !== null && $att['clock_in_lng'] !== null) {
    $pins[] = [
        'ts'    => strtotime((string) $att['clock_in_time']),
        'lat'   => (float) $att['clock_in_lat'],
        'lng'   => (float) $att['clock_in_lng'],
        'label' => 'Clock In (' . date('H:i', strtotime((string) $att['clock_in_time'])) . ')',
        'sub'   => (string) ($att['clock_in_address'] ?? ''),
        'kind'  => 'clock_in',
        'badge' => 'IN',
    ];
}
foreach ($leads as $l) {
    $pins[] = [
        'ts'    => strtotime((string) $l['created_at']),
        'lat'   => (float) $l['latitude'],
        'lng'   => (float) $l['longitude'],
        'label' => 'Lead: ' . $l['business_name'] . ' (' . date('H:i', strtotime((string) $l['created_at'])) . ')',
        'sub'   => (string) ($l['location_text'] ?? ''),
        'kind'  => 'lead',
        'badge' => 'L',
    ];
}
foreach ($visits as $v) {
    $pins[] = [
        'ts'    => strtotime((string) $v['check_in_time']),
        'lat'   => (float) $v['latitude'],
        'lng'   => (float) $v['longitude'],
        'label' => 'Visit: ' . $v['business_name'] . ' (' . date('H:i', strtotime((string) $v['check_in_time'])) . ')',
        'sub'   => ucfirst(str_replace('_', ' ', (string) $v['geofence_status'])),
        'kind'  => $v['geofence_status'] === 'verified' ? 'visit' : 'warn',
        'badge' => 'V',
    ];
}
usort($pins, fn($a, $b) => $a['ts'] <=> $b['ts']);
if ($att && $att['clock_out_lat'] !== null && $att['clock_out_lng'] !== null) {
    $pins[] = [
        'ts'    => strtotime((string) $att['clock_out_time']),
        'lat'   => (float) $att['clock_out_lat'],
        'lng'   => (float) $att['clock_out_lng'],
        'label' => 'Clock Out (' . date('H:i', strtotime((string) $att['clock_out_time'])) . ')',
        'sub'   => (string) ($att['clock_out_address'] ?? ''),
        'kind'  => 'clock_out',
        'badge' => 'OUT',
    ];
}

// Compute total route distance and clock-in -> clock-out separation
$totalDistM = 0;
for ($i = 1; $i < count($pins); $i++) {
    $totalDistM += haversine_metres($pins[$i - 1]['lat'], $pins[$i - 1]['lng'], $pins[$i]['lat'], $pins[$i]['lng']);
}
$inOutDistM = null;
if ($att && $att['clock_in_lat'] !== null && $att['clock_out_lat'] !== null) {
    $inOutDistM = haversine_metres((float) $att['clock_in_lat'], (float) $att['clock_in_lng'], (float) $att['clock_out_lat'], (float) $att['clock_out_lng']);
}

ui_shell_start(['title' => 'Rep Trail & Integrity Map', 'active' => 'attendance', 'user' => $user]);
ui_page_header(
    'Rep Trail & Integrity Map',
    'Inspect exact Clock-In, Leads, Visits, and Clock-Out path for any team member.',
    'BridgApp CRM / Attendance / Trail Map',
    ui_button_link('Back to Attendance', '/attendance/index.php', 'secondary', 'sm')
);
ui_map_assets();
?>
<section class="ba-card rise" style="margin-bottom:16px;">
  <form method="get" style="display:flex;flex-wrap:wrap;gap:10px;align-items:end;">
    <div style="min-width:200px;flex:1;">
      <label class="ba-label" for="user_id">Team member</label>
      <select id="user_id" name="user_id" class="ba-select" style="width:100%;">
        <?php foreach ($users as $u): ?>
          <option value="<?= (int) $u['id'] ?>"<?= (int) $u['id'] === $selectedUser ? ' selected' : '' ?>><?= e($u['name'] . ' (' . ucfirst($u['role']) . ')') ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="ba-label" for="date">Date</label>
      <input id="date" name="date" type="date" class="ba-input" value="<?= e($selectedDate) ?>">
    </div>
    <?= ui_button('Show Trail', 'primary', 'md', 'submit') ?>
  </form>
</section>

<div class="ba-kpi-grid rise" style="margin-bottom:16px;">
  <?= ui_kpi_card(['label' => 'Pinned Stops', 'value' => (string) count($pins), 'note' => count($leads) . ' leads · ' . count($visits) . ' visits', 'icon' => 'visit', 'mode' => 'ink']) ?>
  <?= ui_kpi_card(['label' => 'Route Distance', 'value' => number_format($totalDistM / 1000, 2) . ' km', 'note' => 'Chronological movement', 'icon' => 'chart']) ?>
  <?= ui_kpi_card([
      'label' => 'In ↔ Out Spread',
      'value' => $inOutDistM !== null ? number_format($inOutDistM) . ' m' : '—',
      'note'  => $inOutDistM !== null && $inOutDistM < 150 ? 'Same area clock in/out' : 'Clock-in to clock-out',
      'icon'  => 'shield',
      'tone'  => ($inOutDistM !== null && $inOutDistM < 150 && count($visits) === 0) ? 'warn' : 'ok',
  ]) ?>
  <?= ui_kpi_card(['label' => 'Shift Status', 'value' => $att ? ($att['clock_out_time'] ? 'Closed' : 'On Duty') : 'No Shift', 'note' => $att ? date('H:i', strtotime((string) $att['clock_in_time'])) . ($att['clock_out_time'] ? '–' . date('H:i', strtotime((string) $att['clock_out_time'])) : '–now') : 'No clock-in record', 'icon' => 'clock']) ?>
</div>

<?php ui_card_open('rise'); ?>
  <?php ui_card_head('Daily GPS trail', ui_map_provider_note()); ?>
  <?php if (empty($pins)): ?>
    <?= ui_empty_state('No GPS pins for this date', 'Once this rep clocks in, adds leads, or logs visits with GPS, their exact path appears here.') ?>
  <?php else: ?>
    <?= ui_map_canvas('map-rep-trail', 380) ?>
    <script>
      document.addEventListener('DOMContentLoaded', () => {
        BridgAppMap.showPins('map-rep-trail', <?= json_encode($pins, JSON_UNESCAPED_SLASHES) ?>, true);
      });
    </script>
    <div class="ba-table-wrap" style="margin-top:14px;">
      <table class="ba-table">
        <thead><tr><th>#</th><th>Event</th><th>Location / Note</th><th>Coords</th><th>Map</th></tr></thead>
        <tbody>
          <?php foreach ($pins as $i => $p): ?>
            <tr>
              <td class="ba-tabular"><strong><?= $i + 1 ?></strong></td>
              <td><strong><?= e($p['label']) ?></strong></td>
              <td style="font-size:12.5px;color:var(--text-muted);"><?= e($p['sub'] ?: '—') ?></td>
              <td class="ba-tabular" style="font-size:12px;"><?= e(number_format($p['lat'], 5) . ', ' . number_format($p['lng'], 5)) ?></td>
              <td><?= ui_gmaps_link($p['lat'], $p['lng'], 'Open ↗') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
<?php ui_card_close(); ui_shell_end(); ?>
