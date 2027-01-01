<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/maps.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('attendance');
$pdo = db();
$uid = (int) $user['id'];
$today = date('Y-m-d');
$cutoffTime = get_setting('clock_in_cutoff_time', '17:00');
$autoOutTime = get_setting('auto_clockout_time', '17:00');
$minDailyHours = max(1, (float) get_setting('min_daily_hours', '5'));
$nowHm = date('H:i');
$pastCutoff = ($nowHm >= $cutoffTime);

$stmt = $pdo->prepare('SELECT * FROM attendance WHERE user_id = ? AND work_date = ? LIMIT 1');
$stmt->execute([$uid, $today]);
$duty = $stmt->fetch();

// Safety net: if today's shift is still open past auto_clockout_time, auto-close it honestly (no fake GPS).
if ($duty && empty($duty['clock_out_time']) && $nowHm >= $autoOutTime) {
    $closeDt = "{$today} {$autoOutTime}:00";
    $pdo->prepare('UPDATE attendance SET clock_out_time = ?, clock_out_note = ?, is_locked = 1 WHERE id = ?')
        ->execute([$closeDt, "Auto clocked out by system at {$autoOutTime} EAT.", (int) $duty['id']]);
    $pdo->prepare("INSERT INTO integrity_flags (user_id, entity_type, entity_id, flag_type, severity, details) VALUES (?, 'attendance', ?, 'auto_clocked_out', 'amber', ?)")
        ->execute([$uid, (int) $duty['id'], "System auto clocked out shift at {$autoOutTime} EAT (no manual clock-out)."]);
    $stmt->execute([$uid, $today]);
    $duty = $stmt->fetch();
}

$tStmt = $pdo->prepare("SELECT COUNT(*) FROM tasks WHERE user_id = ? AND status = 'open'");
$tStmt->execute([$uid]);
$openTasks = (int) $tStmt->fetchColumn();

$defaultTarget = 15;
if (!empty($user['territory_id'])) {
    $tq = $pdo->prepare('SELECT daily_visit_target FROM territories WHERE id = ? LIMIT 1');
    $tq->execute([(int) $user['territory_id']]);
    $defaultTarget = (int) ($tq->fetchColumn() ?: 15);
}

$error = '';
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security check expired.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $latRaw = trim((string) ($_POST['latitude'] ?? ''));
        $lngRaw = trim((string) ($_POST['longitude'] ?? ''));
        $lat = $latRaw !== '' ? (float) $latRaw : null;
        $lng = $lngRaw !== '' ? (float) $lngRaw : null;
        $acc = trim((string) ($_POST['gps_accuracy_m'] ?? '')) !== '' ? (int) $_POST['gps_accuracy_m'] : null;
        $addr = trim((string) ($_POST['address'] ?? '')) ?: null;

        if ($lat === null || $lng === null) {
            $error = 'Live GPS location is mandatory. Enable location on your phone and tap "Fetch Location" before proceeding.';
        } elseif ($action === 'clock_in' && !$duty) {
            $task = trim((string) ($_POST['planned_task'] ?? ''));
            $target = max(1, (int) ($_POST['target_visits'] ?? $defaultTarget));
            if ($user['role'] === 'rep' && $pastCutoff) {
                $error = "Clock-in closed — you cannot clock in past {$cutoffTime} EAT.";
            } elseif ($task === '') {
                $error = 'Blocked — planned task is required to clock in.';
            } else {
                $minPer = (int) get_setting('minutes_per_visit', '15');
                $travel = (int) get_setting('travel_minutes_per_visit', '10');
                $brk    = (int) get_setting('break_minutes', '30');
                $totalMins = ($target * ($minPer + $travel)) + $brk;
                $now = date('Y-m-d H:i:s');
                $expectedEnd = date('Y-m-d H:i:s', time() + ($totalMins * 60));
                $pdo->prepare(
                    "INSERT INTO attendance (user_id, work_date, clock_in_time, clock_in_lat, clock_in_lng, clock_in_accuracy_m, clock_in_address, planned_task, target_visits, expected_end_time, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'present')"
                )->execute([$uid, $today, $now, $lat, $lng, $acc, $addr, $task, $target, $expectedEnd]);
                audit_log($uid, 'attendance.clock_in', 'attendance', (int) $pdo->lastInsertId(), null, ['lat' => $lat, 'lng' => $lng, 'address' => $addr]);
                $notice = 'Clocked in with verified GPS location.';
            }
        } elseif ($action === 'clock_out' && $duty && empty($duty['clock_out_time'])) {
            $note = trim((string) ($_POST['clock_out_note'] ?? ''));
            if ($openTasks > 0 && $note === '') {
                $error = "You have {$openTasks} open task(s). Add a note explaining them before clocking out.";
            } else {
                $minsWorked = max(0, (int) round((time() - strtotime((string) $duty['clock_in_time'])) / 60));
                $underHours = ($minsWorked < (int) round($minDailyHours * 60));
                $newStatus = $underHours ? 'half_day' : 'present';

                $pdo->prepare('UPDATE attendance SET clock_out_time = NOW(), clock_out_lat = ?, clock_out_lng = ?, clock_out_address = ?, clock_out_accuracy_m = ?, clock_out_note = ?, status = ?, is_locked = 1 WHERE id = ?')
                    ->execute([$lat, $lng, $addr, $acc, $note ?: null, $newStatus, (int) $duty['id']]);

                if ($underHours) {
                    $hrsFmt = sprintf('%dh %02dm', intdiv($minsWorked, 60), $minsWorked % 60);
                    $pdo->prepare("INSERT INTO integrity_flags (user_id, entity_type, entity_id, flag_type, severity, details) VALUES (?, 'attendance', ?, 'under_hours_shift', 'amber', ?)")
                        ->execute([$uid, (int) $duty['id'], "Worked {$hrsFmt}, below minimum {$minDailyHours}h daily requirement."]);
                }

                // Integrity check: did the rep clock in and clock out from the exact same spot?
                if ($duty['clock_in_lat'] !== null && $duty['clock_in_lng'] !== null) {
                    $dist = haversine_metres((float) $duty['clock_in_lat'], (float) $duty['clock_in_lng'], $lat, $lng);
                    if ($dist < 150 && (int) $duty['visits_logged'] === 0) {
                        $pdo->prepare("INSERT INTO integrity_flags (user_id, entity_type, entity_id, flag_type, severity, details) VALUES (?, 'attendance', ?, 'same_spot_shift', 'amber', ?)")
                            ->execute([$uid, (int) $duty['id'], "Clocked in & out within {$dist}m of the same spot with 0 field visits logged."]);
                    }
                }
                audit_log($uid, 'attendance.clock_out', 'attendance', (int) $duty['id'], null, ['lat' => $lat, 'lng' => $lng, 'address' => $addr]);
                $notice = 'Clocked out with GPS proof. Shift record locked.';
            }
        }
        $stmt->execute([$uid, $today]);
        $duty = $stmt->fetch();
    }
}

ui_shell_start(['title' => 'Clock In / Out', 'active' => 'attendance', 'user' => $user]);
$headerActs = ui_button_link('Shift History', '/attendance/history.php', 'secondary', 'sm');
if ($scope === 'all') {
    $headerActs = ui_button_link('Live Trail Map', '/attendance/map.php', 'secondary', 'sm', 'visit')
                . ui_button_link('Team Attendance', '/attendance/index.php', 'secondary', 'sm');
}
ui_page_header('Duty & Attendance', date('l, j F Y') . ' · Mandatory GPS location pinned on map.', 'BridgApp CRM / Attendance', $headerActs);

if ($notice !== ''): ?><div style="margin-bottom:14px;padding:10px 14px;border-radius:12px;background:var(--ok-bg);color:var(--ok);"><?= e($notice) ?></div><?php endif;
if ($error !== ''): ?><div role="alert" style="margin-bottom:14px;padding:10px 14px;border-radius:12px;background:var(--danger-bg);color:var(--danger);"><?= e($error) ?></div><?php endif;

ui_map_assets();
ui_card_open('rise');
if (!$duty):
  if ($user['role'] === 'rep' && $pastCutoff): ?>
    <div style="padding:18px;border-radius:14px;background:var(--danger-bg);color:var(--danger);">
      <strong>Shift window closed</strong>
      <p style="margin:6px 0 0;font-size:13.5px;">Clock-in closes at <strong><?= e($cutoffTime) ?> EAT</strong> daily (minimum <?= e((string) $minDailyHours) ?> working hours per day). Please clock in earlier tomorrow.</p>
    </div>
  <?php else: ?>
  <?php ui_card_head('Start your shift', "Clock-in closes at {$cutoffTime} EAT · Minimum {$minDailyHours}h/day · " . ui_map_provider_note()); ?>
  <form method="post" style="display:grid;gap:14px;max-width:680px;">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="clock_in">
    <input type="hidden" id="latitude" name="latitude" required>
    <input type="hidden" id="longitude" name="longitude" required>
    <input type="hidden" id="gps_accuracy_m" name="gps_accuracy_m">
    <input type="hidden" id="address" name="address">
    <div>
      <label class="ba-label" for="planned_task">Planned task for today *</label>
      <textarea id="planned_task" name="planned_task" rows="2" class="ba-input" style="width:100%;" placeholder="e.g. Visit 15 shops around Luthuli & pitch DukaPOS" required></textarea>
    </div>
    <div>
      <label class="ba-label" for="target_visits">Target visits today</label>
      <input id="target_visits" name="target_visits" type="number" min="1" class="ba-input" style="width:100%;" value="<?= $defaultTarget ?>" required>
    </div>
    <div style="display:grid;gap:8px;">
      <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
        <span class="ba-label" style="margin:0;">Live GPS Location (mandatory) *</span>
        <button type="button" class="ba-btn ba-btn--secondary ba-btn--sm" id="btn-fetch-gps">Fetch Location</button>
      </div>
      <p id="clk-gps" style="margin:0;font-size:12.5px;color:var(--text-muted);">Waiting for live GPS signal…</p>
      <?= ui_map_canvas('map-clockin', 240) ?>
    </div>
    <div><?= ui_button('Clock In', 'vivid', 'lg', 'submit', 'clock', 'id="btn-clock-submit" disabled') ?></div>
  </form>
  <script>
    document.addEventListener('DOMContentLoaded', () => {
      const picker = BridgAppMap.capturePicker({
        mapId: 'map-clockin', latEl: '#latitude', lngEl: '#longitude',
        accEl: '#gps_accuracy_m', addrEl: '#address', statusEl: '#clk-gps',
        submitBtn: '#btn-clock-submit', label: 'Clock-In Position', kind: 'clock_in',
      });
      document.getElementById('btn-fetch-gps')?.addEventListener('click', picker.fetchNow);
    });
  </script>
  <?php endif; ?>
<?php elseif (empty($duty['clock_out_time'])): ?>
  <?php ui_card_head('You are on duty', 'Since ' . date('H:i', strtotime($duty['clock_in_time'])) . ' · Expected finish ' . date('H:i', strtotime($duty['expected_end_time']))); ?>
  <div class="ba-kpi-grid" style="margin-bottom:16px;">
    <?= ui_kpi_card(['label' => 'Visits Logged', 'value' => $duty['visits_logged'] . ' / ' . $duty['target_visits'], 'icon' => 'visit', 'mode' => 'ink']) ?>
    <?= ui_kpi_card(['label' => 'Open Tasks', 'value' => (string) $openTasks, 'icon' => 'tasks', 'tone' => $openTasks > 0 ? 'warn' : 'ok']) ?>
  </div>
  <?php if ($duty['clock_in_lat'] !== null && $duty['clock_in_lng'] !== null): ?>
    <div style="margin-bottom:18px;padding-bottom:18px;border-bottom:1px solid var(--border);">
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:8px;">
        <span class="ba-label" style="margin:0;">Where you clocked in: <?= e($duty['clock_in_address'] ?: ($duty['clock_in_lat'] . ', ' . $duty['clock_in_lng'])) ?></span>
        <?= ui_gmaps_link($duty['clock_in_lat'], $duty['clock_in_lng']) ?>
      </div>
      <?= ui_map_canvas('map-clocked-in', 200) ?>
      <script>
        document.addEventListener('DOMContentLoaded', () => {
          BridgAppMap.showPins('map-clocked-in', [{
            lat: <?= json_encode((float) $duty['clock_in_lat']) ?>,
            lng: <?= json_encode((float) $duty['clock_in_lng']) ?>,
            label: 'Clocked In (<?= e(date('H:i', strtotime($duty['clock_in_time']))) ?>)',
            sub: <?= json_encode($duty['clock_in_address'] ?? '') ?>,
            kind: 'clock_in'
          }], false);
        });
      </script>
    </div>
  <?php endif; ?>

  <form method="post" style="display:grid;gap:14px;max-width:680px;">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="clock_out">
    <input type="hidden" id="latitude" name="latitude" required>
    <input type="hidden" id="longitude" name="longitude" required>
    <input type="hidden" id="gps_accuracy_m" name="gps_accuracy_m">
    <input type="hidden" id="address" name="address">
    <div>
      <label class="ba-label" for="clock_out_note">End-of-day note <?= $openTasks > 0 ? '(required — open tasks remaining)' : '(optional)' ?></label>
      <textarea id="clock_out_note" name="clock_out_note" rows="2" class="ba-input" style="width:100%;"<?= $openTasks > 0 ? ' required' : '' ?>></textarea>
    </div>
    <div style="display:grid;gap:8px;">
      <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
        <span class="ba-label" style="margin:0;">Clock-Out GPS Location (mandatory) *</span>
        <button type="button" class="ba-btn ba-btn--secondary ba-btn--sm" id="btn-fetch-gps">Fetch Location</button>
      </div>
      <p id="clk-gps" style="margin:0;font-size:12.5px;color:var(--text-muted);">Waiting for live GPS signal…</p>
      <?= ui_map_canvas('map-clockout', 220) ?>
    </div>
    <div><?= ui_button('Clock Out & Lock Shift', 'primary', 'md', 'submit', 'check', 'id="btn-clock-submit" disabled') ?></div>
  </form>
  <script>
    document.addEventListener('DOMContentLoaded', () => {
      const picker = BridgAppMap.capturePicker({
        mapId: 'map-clockout', latEl: '#latitude', lngEl: '#longitude',
        accEl: '#gps_accuracy_m', addrEl: '#address', statusEl: '#clk-gps',
        submitBtn: '#btn-clock-submit', label: 'Clock-Out Position', kind: 'clock_out',
      });
      document.getElementById('btn-fetch-gps')?.addEventListener('click', picker.fetchNow);
    });
  </script>
<?php else: ?>
  <?php ui_card_head('Shift completed', 'Attendance record locked for today.'); ?>
  <p style="font-size:14px;margin:0 0 12px;">
    In: <strong class="ba-tabular"><?= e(date('H:i', strtotime($duty['clock_in_time']))) ?></strong> (<?= e($duty['clock_in_address'] ?: 'GPS logged') ?>) ·
    Out: <strong class="ba-tabular"><?= e(date('H:i', strtotime($duty['clock_out_time']))) ?></strong> (<?= e($duty['clock_out_address'] ?: 'GPS logged') ?>) ·
    Visits: <strong><?= (int) $duty['visits_logged'] ?> / <?= (int) $duty['target_visits'] ?></strong>
  </p>
  <?php if ($duty['clock_in_lat'] !== null && $duty['clock_out_lat'] !== null): ?>
    <?= ui_map_canvas('map-shift-done', 240) ?>
    <script>
      document.addEventListener('DOMContentLoaded', () => {
        BridgAppMap.showPins('map-shift-done', [
          { lat: <?= json_encode((float) $duty['clock_in_lat']) ?>, lng: <?= json_encode((float) $duty['clock_in_lng']) ?>, label: 'Clock In', sub: <?= json_encode($duty['clock_in_address'] ?? '') ?>, kind: 'clock_in' },
          { lat: <?= json_encode((float) $duty['clock_out_lat']) ?>, lng: <?= json_encode((float) $duty['clock_out_lng']) ?>, label: 'Clock Out', sub: <?= json_encode($duty['clock_out_address'] ?? '') ?>, kind: 'clock_out' }
        ], true);
      });
    </script>
  <?php endif; ?>
<?php endif;
ui_card_close(); ui_shell_end(); ?>
