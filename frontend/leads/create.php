<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/maps.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('leads');
$pdo = db();
$uid = (int) $user['id'];
$shift = shift_status_for_user($uid);
$shiftState = $shift['state'];
$blockedBeforeClockIn = ($user['role'] === 'rep' && $shiftState === 'before_clock_in');
$territories = $pdo->query('SELECT id, name FROM territories ORDER BY name ASC')->fetchAll();
$reps = $scope === 'all' ? $pdo->query("SELECT id, name FROM users WHERE status = 'active' ORDER BY name ASC")->fetchAll() : [];

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security check expired.';
    } else {
        $biz = trim((string) ($_POST['business_name'] ?? ''));
        $contact = trim((string) ($_POST['contact_person'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $category = (string) ($_POST['category'] ?? 'other');
        $loc = trim((string) ($_POST['location_text'] ?? ''));
        $lat = trim((string) ($_POST['latitude'] ?? '')) !== '' ? (float) $_POST['latitude'] : null;
        $lng = trim((string) ($_POST['longitude'] ?? '')) !== '' ? (float) $_POST['longitude'] : null;
        $tid = trim((string) ($_POST['territory_id'] ?? '')) !== '' ? (int) $_POST['territory_id'] : null;
        $source = (string) ($_POST['source'] ?? 'field');
        $estKes = trim((string) ($_POST['estimated_value_kes'] ?? ''));
        $estCents = $estKes !== '' ? (int) round(((float) $estKes) * 100) : null;
        $followUp = trim((string) ($_POST['next_follow_up'] ?? '')) ?: null;
        $notes = trim((string) ($_POST['notes'] ?? '')) ?: null;
        $flyerLeft = !empty($_POST['flyer_left']) ? 1 : 0;
        $etimsInterest = !empty($_POST['etims_interest']) ? 1 : 0;
        $activated = !empty($_POST['dukapos_activated']) ? 1 : 0;
        $assignedTo = ($scope === 'all' && !empty($_POST['assigned_to'])) ? (int) $_POST['assigned_to'] : $uid;

        $allowDup = !empty($_POST['allow_duplicate']);
        $dupRow = null;
        if (!$allowDup && ($biz !== '' || $phone !== '')) {
            $dq = $pdo->prepare('SELECT id, business_name, phone, status FROM leads WHERE business_name = ? OR (phone IS NOT NULL AND phone != \'\' AND phone = ?) LIMIT 1');
            $dq->execute([$biz, $phone]);
            $dupRow = $dq->fetch() ?: null;
        }

        if ($blockedBeforeClockIn) {
            $error = 'You must clock in before creating a lead.';
        } elseif ($biz === '' || $loc === '') {
            $error = 'Business name and location are required.';
        } elseif ($lat === null || $lng === null) {
            $error = 'GPS location is mandatory when recording a lead. Tap "Fetch Location" so the exact shop position is pinned on the map.';
        } elseif ($dupRow) {
            $error = 'Possible duplicate: "' . $dupRow['business_name'] . '" (' . ($dupRow['phone'] ?: 'no phone') . ', stage: ' . $dupRow['status'] . ') already exists. Tick "Create anyway" below if this is a separate branch.';
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO leads (business_name, contact_person, phone, category, location_text, latitude, longitude, territory_id, status, estimated_value_cents, source, dukapos_activated, flyer_left, etims_interest, shift_state, assigned_to, created_by, next_follow_up, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, \'new\', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $biz, $contact ?: null, $phone ?: null, $category, $loc, $lat, $lng,
                $tid, $estCents, $source, $activated, $flyerLeft, $etimsInterest, $shiftState, $assignedTo, $uid, $followUp, $notes,
            ]);
            $newId = (int) $pdo->lastInsertId();
            if ($shiftState === 'after_clock_out') {
                $pdo->prepare("INSERT INTO integrity_flags (user_id, entity_type, entity_id, flag_type, severity, details) VALUES (?, 'lead', ?, 'after_hours_lead', 'amber', ?)")
                    ->execute([$uid, $newId, "Lead \"{$biz}\" created after clock-out — manager review recommended."]);
            }
            audit_log($uid, 'lead.create', 'leads', $newId, null, ['business_name' => $biz, 'assigned_to' => $assignedTo, 'shift_state' => $shiftState]);
            header('Location: /leads/view.php?id=' . $newId);
            exit;
        }
    }
}

ui_shell_start(['title' => 'New Lead', 'active' => 'leads', 'user' => $user]);
ui_page_header('New Lead', 'Record a new shop or business opportunity.', 'BridgApp CRM / Leads / New', ui_button_link('Back', '/leads/index.php', 'secondary', 'sm'));

ui_map_assets();
if ($blockedBeforeClockIn): ?>
  <div class="ba-duty-banner" style="background:var(--danger-bg);border-color:var(--danger);">
    <span><?= ui_status_pill('danger', 'Clock-in required') ?> — You must clock in before creating leads.</span>
    <?= ui_button_link('Clock In Now', '/attendance/clock.php', 'vivid', 'sm', 'clock') ?>
  </div>
<?php elseif ($shiftState === 'after_clock_out'): ?>
  <div class="ba-duty-banner" style="background:var(--warn-bg);border-color:var(--warn);">
    <span><?= ui_status_pill('warn', 'After clock-out') ?> — This lead will be tagged <strong>After clock-out</strong> and flagged for manager review.</span>
  </div>
<?php endif;
ui_card_open('rise');
if ($error !== ''): ?>
  <div role="alert" style="margin-bottom:14px;padding:10px 12px;border-radius:12px;background:var(--danger-bg);color:var(--danger);font-size:13px;"><?= e($error) ?></div>
<?php endif; ?>
<form method="post" style="display:grid;gap:14px;max-width:680px;">
  <?= csrf_field() ?>
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="business_name">Business name *</label>
      <input id="business_name" name="business_name" class="ba-input" style="width:100%;" required>
    </div>
    <div>
      <label class="ba-label" for="contact_person">Contact person</label>
      <input id="contact_person" name="contact_person" class="ba-input" style="width:100%;">
    </div>
  </div>
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="phone">Phone</label>
      <input id="phone" name="phone" class="ba-input" style="width:100%;" placeholder="07XX XXX XXX">
    </div>
    <div>
      <label class="ba-label" for="category">Category</label>
      <select id="category" name="category" class="ba-select" style="width:100%;">
        <?php foreach (['duka','minimart','pharmacy','hardware','liquor','restaurant','other'] as $cat): ?>
          <option value="<?= e($cat) ?>"><?= e(ucfirst($cat)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="location_text">Location / Landmark *</label>
      <input id="location_text" name="location_text" class="ba-input" style="width:100%;" placeholder="e.g. Luthuli Ave near Stage" required>
    </div>
    <div>
      <label class="ba-label" for="territory_id">Territory</label>
      <select id="territory_id" name="territory_id" class="ba-select" style="width:100%;">
        <option value="">Select territory…</option>
        <?php foreach ($territories as $t): ?>
          <option value="<?= (int) $t['id'] ?>"><?= e($t['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>
  <div style="display:grid;gap:8px;padding:12px;border-radius:12px;border:1px solid var(--border);background:var(--paper-50);">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
      <span class="ba-label" style="margin:0;">Shop GPS Pin (mandatory) *</span>
      <button type="button" class="ba-btn ba-btn--secondary ba-btn--sm" id="btn-fetch-lead-gps">Fetch Location</button>
    </div>
    <input type="hidden" id="latitude" name="latitude" required>
    <input type="hidden" id="longitude" name="longitude" required>
    <p id="gps-status" style="margin:0;font-size:12.5px;color:var(--text-muted);">Waiting for GPS signal — <?= e(ui_map_provider_note()) ?></p>
    <?= ui_map_canvas('map-lead-create', 220) ?>
  </div>
  <script>
    document.addEventListener('DOMContentLoaded', () => {
      const picker = BridgAppMap.capturePicker({
        mapId: 'map-lead-create', latEl: '#latitude', lngEl: '#longitude',
        addrEl: '#location_text', statusEl: '#gps-status',
        submitBtn: '#btn-save-lead', label: 'New Lead Pin', kind: 'lead',
      });
      document.getElementById('btn-fetch-lead-gps')?.addEventListener('click', picker.fetchNow);
    });
  </script>
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="source">Source</label>
      <select id="source" name="source" class="ba-select" style="width:100%;">
        <?php foreach (['field','referral','inbound','campaign'] as $src): ?>
          <option value="<?= e($src) ?>"><?= e(ucfirst($src)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="ba-label" for="estimated_value_kes">Est. monthly value (KES)</label>
      <input id="estimated_value_kes" name="estimated_value_kes" type="number" min="0" step="100" class="ba-input" style="width:100%;" placeholder="e.g. 5000">
    </div>
  </div>
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="next_follow_up">Next follow-up date</label>
      <input id="next_follow_up" name="next_follow_up" type="date" class="ba-input" style="width:100%;">
    </div>
    <?php if ($scope === 'all'): ?>
    <div>
      <label class="ba-label" for="assigned_to">Assign to</label>
      <select id="assigned_to" name="assigned_to" class="ba-select" style="width:100%;">
        <?php foreach ($reps as $r): ?>
          <option value="<?= (int) $r['id'] ?>"<?= (int) $r['id'] === $uid ? ' selected' : '' ?>><?= e($r['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php endif; ?>
  </div>
  <div style="display:flex;flex-wrap:wrap;gap:14px;padding:12px;border-radius:12px;border:1px solid var(--border);background:var(--paper-50);">
    <label style="display:inline-flex;align-items:center;gap:7px;font-size:13.5px;cursor:pointer;"><input type="checkbox" name="flyer_left" value="1"> <span>Flyer left</span></label>
    <label style="display:inline-flex;align-items:center;gap:7px;font-size:13.5px;cursor:pointer;"><input type="checkbox" name="etims_interest" value="1"> <span>Interested in eTIMS</span></label>
    <label style="display:inline-flex;align-items:center;gap:7px;font-size:13.5px;cursor:pointer;"><input type="checkbox" name="dukapos_activated" value="1"> <span>DukaPOS activated (3+ products &amp; M-Pesa)</span></label>
  </div>
  <div>
    <label class="ba-label" for="notes">Notes</label>
    <textarea id="notes" name="notes" rows="3" class="ba-input" style="width:100%;"></textarea>
  </div>
  <label style="display:inline-flex;align-items:center;gap:7px;font-size:13px;color:var(--text-muted);cursor:pointer;">
    <input type="checkbox" name="allow_duplicate" value="1">
    <span>Create anyway if a similar business name or phone already exists</span>
  </label>
  <div style="display:flex;gap:8px;">
    <?= ui_button('Save Lead', 'primary', 'md', 'submit', 'check', 'id="btn-save-lead" disabled') ?>
    <?= ui_button_link('Cancel', '/leads/index.php', 'ghost', 'md') ?>
  </div>
</form>
<?php
ui_card_close();
ui_shell_end();
