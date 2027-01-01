<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('leads');
$pdo = db();
$uid = (int) $user['id'];
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$sql = 'SELECT * FROM leads WHERE id = ?';
$params = [$id];
if ($scope !== 'all') {
    $sql .= ' AND assigned_to = ?';
    $params[] = $uid;
}
$stmt = $pdo->prepare($sql . ' LIMIT 1');
$stmt->execute($params);
$lead = $stmt->fetch();
if (!$lead) {
    http_response_code(404);
    exit('Lead not found.');
}

$territories = $pdo->query('SELECT id, name FROM territories ORDER BY name ASC')->fetchAll();
$reps = $scope === 'all' ? $pdo->query("SELECT id, name FROM users WHERE status = 'active' ORDER BY name ASC")->fetchAll() : [];
$error = '';

$validStatuses = ['new','contacted','demo_booked','demo_done','proposal_sent','negotiation','won','lost'];
$validCategories = ['duka','minimart','pharmacy','hardware','liquor','restaurant','other'];
$validSources = ['field','referral','inbound','campaign'];
$validLostReasons = ['price','competitor','no_need','unreachable','timing','other'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security check expired.';
    } else {
        $biz = trim((string) ($_POST['business_name'] ?? ''));
        $contact = trim((string) ($_POST['contact_person'] ?? '')) ?: null;
        $phone = trim((string) ($_POST['phone'] ?? '')) ?: null;
        $category = in_array($_POST['category'] ?? 'other', $validCategories, true) ? (string) $_POST['category'] : 'other';
        $loc = trim((string) ($_POST['location_text'] ?? ''));
        $source = in_array($_POST['source'] ?? 'field', $validSources, true) ? (string) $_POST['source'] : 'field';
        $status = in_array($_POST['status'] ?? $lead['status'], $validStatuses, true) ? (string) $_POST['status'] : (string) $lead['status'];
        $lostReason = ($status === 'lost' && in_array($_POST['lost_reason'] ?? '', $validLostReasons, true)) ? (string) $_POST['lost_reason'] : null;
        $estKes = trim((string) ($_POST['estimated_value_kes'] ?? ''));
        $estCents = $estKes !== '' ? max(0, (int) round(((float) $estKes) * 100)) : null;
        $lat = trim((string) ($_POST['latitude'] ?? '')) !== '' ? (float) $_POST['latitude'] : null;
        $lng = trim((string) ($_POST['longitude'] ?? '')) !== '' ? (float) $_POST['longitude'] : null;
        $followUp = trim((string) ($_POST['next_follow_up'] ?? '')) ?: null;
        $notes = trim((string) ($_POST['notes'] ?? '')) ?: null;
        $flyerLeft = !empty($_POST['flyer_left']) ? 1 : 0;
        $etimsInterest = !empty($_POST['etims_interest']) ? 1 : 0;
        $activated = !empty($_POST['dukapos_activated']) ? 1 : 0;
        $tid = trim((string) ($_POST['territory_id'] ?? '')) !== '' ? (int) $_POST['territory_id'] : null;
        $assignedTo = ($scope === 'all' && !empty($_POST['assigned_to'])) ? (int) $_POST['assigned_to'] : (int) $lead['assigned_to'];

        if ($biz === '' || $loc === '') {
            $error = 'Business name and location are required.';
        } else {
            $pdo->prepare(
                'UPDATE leads
                 SET business_name = ?, contact_person = ?, phone = ?, category = ?, location_text = ?,
                     latitude = ?, longitude = ?, territory_id = ?, status = ?, lost_reason = ?,
                     estimated_value_cents = ?, source = ?, dukapos_activated = ?, flyer_left = ?, etims_interest = ?,
                     assigned_to = ?, next_follow_up = ?, notes = ?
                 WHERE id = ?'
            )->execute([
                $biz, $contact, $phone, $category, $loc,
                $lat, $lng, $tid, $status, $lostReason,
                $estCents, $source, $activated, $flyerLeft, $etimsInterest,
                $assignedTo, $followUp, $notes, $id,
            ]);
            audit_log($uid, 'lead.update', 'leads', $id,
                ['status' => $lead['status'], 'assigned_to' => $lead['assigned_to']],
                ['status' => $status, 'lost_reason' => $lostReason, 'assigned_to' => $assignedTo]
            );
            header('Location: /leads/view.php?id=' . $id);
            exit;
        }
    }
}

ui_shell_start(['title' => 'Edit Lead', 'active' => 'leads', 'user' => $user]);
ui_page_header('Edit Lead', $lead['business_name'], 'BridgApp CRM / Leads / Edit', ui_button_link('Back', '/leads/view.php?id=' . $id, 'secondary', 'sm'));
ui_card_open('rise');
if ($error !== ''): ?><div role="alert" style="margin-bottom:12px;padding:10px;border-radius:12px;background:var(--danger-bg);color:var(--danger);"><?= e($error) ?></div><?php endif; ?>
<form method="post" style="display:grid;gap:14px;max-width:680px;">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= $id ?>">
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="business_name">Business name *</label>
      <input id="business_name" name="business_name" class="ba-input" style="width:100%;" value="<?= e($lead['business_name']) ?>" required>
    </div>
    <div>
      <label class="ba-label" for="contact_person">Contact person</label>
      <input id="contact_person" name="contact_person" class="ba-input" style="width:100%;" value="<?= e($lead['contact_person'] ?? '') ?>">
    </div>
  </div>
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="phone">Phone</label>
      <input id="phone" name="phone" class="ba-input" style="width:100%;" value="<?= e($lead['phone'] ?? '') ?>" placeholder="07XX XXX XXX">
    </div>
    <div>
      <label class="ba-label" for="category">Category</label>
      <select id="category" name="category" class="ba-select" style="width:100%;">
        <?php foreach ($validCategories as $cat): ?>
          <option value="<?= e($cat) ?>"<?= $lead['category'] === $cat ? ' selected' : '' ?>><?= e(ucfirst($cat)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="location_text">Location / Landmark *</label>
      <input id="location_text" name="location_text" class="ba-input" style="width:100%;" value="<?= e($lead['location_text']) ?>" required>
    </div>
    <div>
      <label class="ba-label" for="territory_id">Territory</label>
      <select id="territory_id" name="territory_id" class="ba-select" style="width:100%;">
        <option value="">Unassigned</option>
        <?php foreach ($territories as $t): ?>
          <option value="<?= (int) $t['id'] ?>"<?= (int) ($lead['territory_id'] ?? 0) === (int) $t['id'] ? ' selected' : '' ?>><?= e($t['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>
  <div style="display:grid;grid-template-columns:1fr 1fr auto;gap:8px;align-items:end;">
    <div>
      <label class="ba-label" for="latitude">Latitude</label>
      <input id="latitude" name="latitude" type="number" step="0.0000001" class="ba-input" style="width:100%;" value="<?= e($lead['latitude'] !== null ? (string) $lead['latitude'] : '') ?>">
    </div>
    <div>
      <label class="ba-label" for="longitude">Longitude</label>
      <input id="longitude" name="longitude" type="number" step="0.0000001" class="ba-input" style="width:100%;" value="<?= e($lead['longitude'] !== null ? (string) $lead['longitude'] : '') ?>">
    </div>
    <button type="button" class="ba-btn ba-btn--secondary ba-btn--md" onclick="BridgAppGPS({latEl:'#latitude',lngEl:'#longitude',statusEl:'#lead-gps'})">Use GPS</button>
  </div>
  <p id="lead-gps" style="margin:-6px 0 0;font-size:12px;color:var(--text-muted);"></p>
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="status">Stage</label>
      <select id="status" name="status" class="ba-select" style="width:100%;">
        <?php foreach ($validStatuses as $st): ?>
          <option value="<?= e($st) ?>"<?= $lead['status'] === $st ? ' selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $st))) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="ba-label" for="lost_reason">Lost reason (if Lost)</label>
      <select id="lost_reason" name="lost_reason" class="ba-select" style="width:100%;">
        <option value="">—</option>
        <?php foreach ($validLostReasons as $lr): ?>
          <option value="<?= e($lr) ?>"<?= ($lead['lost_reason'] ?? '') === $lr ? ' selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $lr))) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="source">Source</label>
      <select id="source" name="source" class="ba-select" style="width:100%;">
        <?php foreach ($validSources as $src): ?>
          <option value="<?= e($src) ?>"<?= $lead['source'] === $src ? ' selected' : '' ?>><?= e(ucfirst($src)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="ba-label" for="estimated_value_kes">Est. monthly value (KES)</label>
      <input id="estimated_value_kes" name="estimated_value_kes" type="number" min="0" step="100" class="ba-input" style="width:100%;" value="<?= $lead['estimated_value_cents'] !== null ? e((string) ($lead['estimated_value_cents'] / 100)) : '' ?>">
    </div>
  </div>
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="next_follow_up">Next follow-up</label>
      <input id="next_follow_up" name="next_follow_up" type="date" class="ba-input" style="width:100%;" value="<?= e($lead['next_follow_up'] ?? '') ?>">
    </div>
    <?php if ($scope === 'all'): ?>
      <div>
        <label class="ba-label" for="assigned_to">Assigned rep</label>
        <select id="assigned_to" name="assigned_to" class="ba-select" style="width:100%;">
          <?php foreach ($reps as $r): ?>
            <option value="<?= (int) $r['id'] ?>"<?= (int) $lead['assigned_to'] === (int) $r['id'] ? ' selected' : '' ?>><?= e($r['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>
  </div>
  <div style="display:flex;flex-wrap:wrap;gap:14px;padding:12px;border-radius:12px;border:1px solid var(--border);background:var(--paper-50);">
    <label style="display:inline-flex;align-items:center;gap:7px;font-size:13.5px;cursor:pointer;"><input type="checkbox" name="flyer_left" value="1"<?= !empty($lead['flyer_left']) ? ' checked' : '' ?>> <span>Flyer left</span></label>
    <label style="display:inline-flex;align-items:center;gap:7px;font-size:13.5px;cursor:pointer;"><input type="checkbox" name="etims_interest" value="1"<?= !empty($lead['etims_interest']) ? ' checked' : '' ?>> <span>Interested in eTIMS</span></label>
    <label style="display:inline-flex;align-items:center;gap:7px;font-size:13.5px;cursor:pointer;"><input type="checkbox" name="dukapos_activated" value="1"<?= !empty($lead['dukapos_activated']) ? ' checked' : '' ?>> <span>DukaPOS activated (3+ products &amp; M-Pesa)</span></label>
  </div>
  <div>
    <label class="ba-label" for="notes">Notes</label>
    <textarea id="notes" name="notes" rows="4" class="ba-input" style="width:100%;"><?= e($lead['notes'] ?? '') ?></textarea>
  </div>
  <div style="display:flex;gap:8px;"><?= ui_button('Save Changes', 'primary', 'md', 'submit', 'check') ?><?= ui_button_link('Cancel', '/leads/view.php?id=' . $id, 'ghost', 'md') ?></div>
</form>
<?php ui_card_close(); ui_shell_end(); ?>
