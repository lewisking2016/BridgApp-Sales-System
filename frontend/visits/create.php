<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/maps.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('visits');
$pdo = db();
$uid = (int) $user['id'];
$today = date('Y-m-d');

$shift = shift_status_for_user($uid);
$shiftState = $shift['state'];
$onDuty = ($shiftState === 'on_duty');
$blockedBeforeClockIn = ($user['role'] === 'rep' && $shiftState === 'before_clock_in');

$territories = $pdo->query('SELECT id, name FROM territories ORDER BY name ASC')->fetchAll();
$leadSql = $scope === 'all' ? 'SELECT id, business_name, phone, territory_id, status, latitude, longitude FROM leads ORDER BY business_name ASC' : 'SELECT id, business_name, phone, territory_id, status, latitude, longitude FROM leads WHERE assigned_to = ? ORDER BY business_name ASC';
$ls = $pdo->prepare($leadSql);
$ls->execute($scope === 'all' ? [] : [$uid]);
$leads = $ls->fetchAll();

$preLeadId = (string) ($_GET['lead_id'] ?? '');
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security check expired.';
    } elseif ($blockedBeforeClockIn) {
        $error = 'You must clock in before logging a visit.';
    } else {
        $leadId   = !empty($_POST['lead_id']) ? (int) $_POST['lead_id'] : null;
        $biz      = trim((string) ($_POST['business_name'] ?? ''));
        $outcome  = (string) ($_POST['outcome'] ?? 'other');
        $notes    = trim((string) ($_POST['notes'] ?? '')) ?: null;
        $nextStep = trim((string) ($_POST['next_follow_up'] ?? '')) ?: null;
        $lat      = trim((string) ($_POST['latitude'] ?? '')) !== '' ? (float) $_POST['latitude'] : null;
        $lng      = trim((string) ($_POST['longitude'] ?? '')) !== '' ? (float) $_POST['longitude'] : null;
        $acc      = trim((string) ($_POST['gps_accuracy_m'] ?? '')) !== '' ? (int) $_POST['gps_accuracy_m'] : null;
        $dur      = trim((string) ($_POST['duration_minutes'] ?? '')) !== '' ? max(0, (int) $_POST['duration_minutes']) : null;

        $leadRow = null;
        if ($leadId) {
            $q = $pdo->prepare('SELECT * FROM leads WHERE id = ? LIMIT 1');
            $q->execute([$leadId]);
            $leadRow = $q->fetch();
            if ($leadRow && $biz === '') {
                $biz = (string) $leadRow['business_name'];
            }
        }

        if ($biz === '') {
            $error = 'Select a lead or enter a business name.';
        } elseif ($lat === null || $lng === null) {
            $error = 'Live GPS location is mandatory for every shop visit. Tap "Fetch Location" before saving.';
        } else {
            $geofenceStatus = 'no_location';
            $distanceMetres = null;
            $radius = (int) get_setting('geofence_radius_metres', '250');

            if ($lat !== null && $lng !== null && $leadRow && $leadRow['latitude'] !== null && $leadRow['longitude'] !== null) {
                $distanceMetres = haversine_metres($lat, $lng, (float) $leadRow['latitude'], (float) $leadRow['longitude']);
                $geofenceStatus = $distanceMetres <= $radius ? 'verified' : 'unverified';
            } elseif ($lat !== null && $lng !== null) {
                $geofenceStatus = 'verified';
            }

            $nowTs = time();
            $now = date('Y-m-d H:i:s', $nowTs);
            $checkOut = $dur !== null ? date('Y-m-d H:i:s', $nowTs + ($dur * 60)) : null;
            $nextStepText = trim((string) ($_POST['next_step'] ?? '')) ?: null;

            // Duplicate visit detection (same lead within 2 hours)
            $isDuplicate = false;
            if ($leadId) {
                $dupQ = $pdo->prepare('SELECT COUNT(*) FROM visits WHERE user_id = ? AND lead_id = ? AND check_in_time >= (NOW() - INTERVAL 2 HOUR)');
                $dupQ->execute([$uid, $leadId]);
                $isDuplicate = (int) $dupQ->fetchColumn() > 0;
            }

            $ins = $pdo->prepare(
                'INSERT INTO visits (user_id, lead_id, business_name, latitude, longitude, gps_accuracy_m, check_in_time, check_out_time, duration_minutes, geofence_status, distance_metres, shift_state, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([$uid, $leadId, $biz, $lat, $lng, $acc, $now, $checkOut, $dur, $geofenceStatus, $distanceMetres, $shiftState, $notes]);
            $visitId = (int) $pdo->lastInsertId();

            // Update attendance visit counter
            $pdo->prepare('UPDATE attendance SET visits_logged = visits_logged + 1 WHERE user_id = ? AND work_date = ?')->execute([$uid, $today]);

            // Integrity checks
            if ($shiftState === 'after_clock_out') {
                $pdo->prepare("INSERT INTO integrity_flags (user_id, entity_type, entity_id, flag_type, severity, details) VALUES (?, 'visit', ?, 'after_hours_visit', 'amber', ?)")
                    ->execute([$uid, $visitId, "Visit to \"{$biz}\" logged after clock-out — manager review recommended."]);
            }
            $minDur = (int) get_setting('min_visit_duration_minutes', '3');
            if ($geofenceStatus === 'unverified') {
                $pdo->prepare("INSERT INTO integrity_flags (user_id, entity_type, entity_id, flag_type, severity, details) VALUES (?, 'visit', ?, 'outside_geofence', 'amber', ?)")
                    ->execute([$uid, $visitId, "Distance {$distanceMetres}m exceeds {$radius}m radius."]);
            }
            if ($dur !== null && $dur < $minDur) {
                $pdo->prepare("INSERT INTO integrity_flags (user_id, entity_type, entity_id, flag_type, severity, details) VALUES (?, 'visit', ?, 'visit_too_short', 'red', ?)")
                    ->execute([$uid, $visitId, "Duration {$dur} min is under minimum {$minDur} min."]);
            }
            if ($isDuplicate) {
                $pdo->prepare("INSERT INTO integrity_flags (user_id, entity_type, entity_id, flag_type, severity, details) VALUES (?, 'visit', ?, 'duplicate_visit', 'amber', ?)")
                    ->execute([$uid, $visitId, 'Same lead visited twice within 2 hours.']);
            }

            if ($leadId) {
                $pdo->prepare("INSERT INTO lead_activities (lead_id, user_id, type, outcome, notes, next_step) VALUES (?, ?, 'visit', ?, ?, ?)")
                    ->execute([$leadId, $uid, $outcome, $notes, $nextStepText ?? $nextStep]);
                if ($outcome === 'closed') {
                    $pdo->prepare("UPDATE leads SET status = 'won', next_follow_up = ? WHERE id = ?")->execute([$nextStep, $leadId]);
                } elseif ($nextStep) {
                    $pdo->prepare('UPDATE leads SET next_follow_up = ? WHERE id = ?')->execute([$nextStep, $leadId]);
                }
            }

            audit_log($uid, 'visit.create', 'visits', $visitId, null, ['business_name' => $biz, 'geofence' => $geofenceStatus]);
            header('Location: /visits/view.php?id=' . $visitId);
            exit;
        }
    }
}

ui_shell_start(['title' => 'Log Visit', 'active' => 'visits', 'user' => $user]);
ui_page_header('Log Shop Visit', 'GPS coordinates and timestamp are captured automatically.', 'BridgApp CRM / Visits / New', ui_button_link('Back', '/visits/index.php', 'secondary', 'sm'));

if ($blockedBeforeClockIn): ?>
  <div class="ba-duty-banner" style="background:var(--danger-bg);border-color:var(--danger);">
    <span><?= ui_status_pill('danger', 'Clock-in required') ?> — You must clock in before logging a shop visit.</span>
    <?= ui_button_link('Clock In Now', '/attendance/clock.php', 'vivid', 'sm', 'clock') ?>
  </div>
<?php elseif ($shiftState === 'after_clock_out'): ?>
  <div class="ba-duty-banner" style="background:var(--warn-bg);border-color:var(--warn);">
    <span><?= ui_status_pill('warn', 'After clock-out') ?> — This visit will be tagged <strong>After clock-out</strong> and flagged for manager review.</span>
  </div>
<?php endif;

ui_map_assets();
ui_card_open('rise');
if ($error !== ''): ?><div role="alert" style="margin-bottom:12px;padding:10px;border-radius:12px;background:var(--danger-bg);color:var(--danger);"><?= e($error) ?></div><?php endif; ?>
<form method="post" style="display:grid;gap:14px;max-width:620px;">
  <?= csrf_field() ?>
  <div>
    <label class="ba-label">Existing lead (optional — filter by territory/stage)</label>
    <?= ui_filtered_lead_select('lead_id', $leads, $territories, $preLeadId) ?>
  </div>
  <div>
    <label class="ba-label" for="business_name">Business name (required if not selecting a lead)</label>
    <input id="business_name" name="business_name" class="ba-input" style="width:100%;">
  </div>
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="outcome">Outcome</label>
      <select id="outcome" name="outcome" class="ba-select" style="width:100%;">
        <?php foreach (['interested','callback','demo_booked','closed','no_interest','other'] as $o): ?>
          <option value="<?= e($o) ?>"><?= e(ucwords(str_replace('_', ' ', $o))) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="ba-label" for="duration_minutes">Duration (minutes)</label>
      <input id="duration_minutes" name="duration_minutes" type="number" min="0" class="ba-input" style="width:100%;" placeholder="e.g. 15">
    </div>
  </div>
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="next_follow_up">Next follow-up date</label>
      <input id="next_follow_up" name="next_follow_up" type="date" class="ba-input" style="width:100%;">
    </div>
    <div>
      <label class="ba-label" for="next_step">Next step / action</label>
      <input id="next_step" name="next_step" class="ba-input" style="width:100%;" placeholder="e.g. Send quote & confirm demo">
    </div>
  </div>
  <div>
    <label class="ba-label" for="notes">Visit notes</label>
    <textarea id="notes" name="notes" rows="3" class="ba-input" style="width:100%;"></textarea>
  </div>
  <div style="display:grid;gap:8px;padding:12px;border-radius:12px;border:1px solid var(--border);background:var(--paper-50);">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
      <span class="ba-label" style="margin:0;">Live Visit GPS Proof (mandatory) *</span>
      <button type="button" class="ba-btn ba-btn--secondary ba-btn--sm" id="btn-fetch-visit-gps">Fetch Location</button>
    </div>
    <input type="hidden" id="latitude" name="latitude" required>
    <input type="hidden" id="longitude" name="longitude" required>
    <input type="hidden" id="gps_accuracy_m" name="gps_accuracy_m">
    <p id="visit-gps" style="margin:0;font-size:12.5px;color:var(--text-muted);">Waiting for GPS signal…</p>
    <?= ui_map_canvas('map-visit-create', 220) ?>
  </div>
  <div><?= ui_button('Save Visit', 'primary', 'md', 'submit', 'visit', 'id="btn-save-visit" disabled') ?></div>
</form>
<script>
  document.addEventListener('DOMContentLoaded', () => {
    const picker = BridgAppMap.capturePicker({
      mapId: 'map-visit-create', latEl: '#latitude', lngEl: '#longitude',
      accEl: '#gps_accuracy_m', statusEl: '#visit-gps',
      submitBtn: '#btn-save-visit', label: 'Shop Visit Pin', kind: 'visit',
    });
    document.getElementById('btn-fetch-visit-gps')?.addEventListener('click', picker.fetchNow);
  });
</script>
<?php ui_card_close(); ui_shell_end(); ?>
