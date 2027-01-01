<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('calls');
$pdo = db();
$uid = (int) $user['id'];
$territories = $pdo->query('SELECT id, name FROM territories ORDER BY name ASC')->fetchAll();
$ls = $pdo->prepare($scope === 'all' ? 'SELECT id, business_name, phone, territory_id, status FROM leads ORDER BY business_name ASC' : 'SELECT id, business_name, phone, territory_id, status FROM leads WHERE assigned_to = ? ORDER BY business_name ASC');
$ls->execute($scope === 'all' ? [] : [$uid]);
$leads = $ls->fetchAll();
$preLeadId = (string) ($_GET['lead_id'] ?? '');
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security check expired.';
    } else {
        $leadId = !empty($_POST['lead_id']) ? (int) $_POST['lead_id'] : null;
        $phone = trim((string) ($_POST['phone_number'] ?? ''));
        $dir = ($_POST['direction'] ?? 'outbound') === 'inbound' ? 'inbound' : 'outbound';
        $dur = trim((string) ($_POST['duration_seconds'] ?? '')) !== '' ? max(0, (int) $_POST['duration_seconds']) : null;
        $outcome = (string) ($_POST['outcome'] ?? 'other');
        $notes = trim((string) ($_POST['notes'] ?? '')) ?: null;
        $nextCall = trim((string) ($_POST['next_call_date'] ?? '')) ?: null;

        if ($phone === '') {
            $error = 'Phone number is required.';
        } else {
            $pdo->prepare('INSERT INTO calls (user_id, lead_id, phone_number, direction, call_time, duration_seconds, outcome, notes, next_call_date) VALUES (?, ?, ?, ?, NOW(), ?, ?, ?, ?)')
                ->execute([$uid, $leadId, $phone, $dir, $dur, $outcome, $notes, $nextCall]);
            if ($leadId) {
                $actOutcome = match ($outcome) {
                    'demo_booked' => 'demo_booked',
                    'closed' => 'closed',
                    'not_interested' => 'no_interest',
                    'callback_requested' => 'callback',
                    'spoke_decision_maker' => 'interested',
                    default => 'other',
                };
                $pdo->prepare("INSERT INTO lead_activities (lead_id, user_id, type, outcome, notes) VALUES (?, ?, 'call', ?, ?)")
                    ->execute([$leadId, $uid, $actOutcome, $notes]);
                if ($outcome === 'demo_booked') {
                    $pdo->prepare("UPDATE leads SET status = 'demo_booked', next_follow_up = ? WHERE id = ?")->execute([$nextCall, $leadId]);
                } elseif ($outcome === 'closed') {
                    $pdo->prepare("UPDATE leads SET status = 'won' WHERE id = ?")->execute([$leadId]);
                } elseif ($nextCall) {
                    $pdo->prepare('UPDATE leads SET next_follow_up = ? WHERE id = ?')->execute([$nextCall, $leadId]);
                }
            }
            header('Location: /calls/index.php');
            exit;
        }
    }
}

ui_shell_start(['title' => 'Log Call', 'active' => 'calls', 'user' => $user]);
ui_page_header('Log Call', 'Record call outcome and next step.', 'BridgApp CRM / Calls / New', ui_button_link('Back', '/calls/index.php', 'secondary', 'sm'));
ui_card_open('rise');
if ($error !== ''): ?><div role="alert" style="margin-bottom:12px;padding:10px;border-radius:12px;background:var(--danger-bg);color:var(--danger);"><?= e($error) ?></div><?php endif; ?>
<form method="post" style="display:grid;gap:14px;max-width:580px;">
  <?= csrf_field() ?>
  <div>
    <label class="ba-label">Link to lead (optional)</label>
    <?= ui_filtered_lead_select('lead_id', $leads, $territories, $preLeadId) ?>
  </div>
  <div class="ba-grid-2">
    <div><label class="ba-label" for="phone_number">Phone number *</label><input id="phone_number" name="phone_number" class="ba-input" style="width:100%;" required placeholder="07XX XXX XXX"></div>
    <div><label class="ba-label" for="direction">Direction</label><select id="direction" name="direction" class="ba-select" style="width:100%;"><option value="outbound">Outbound</option><option value="inbound">Inbound</option></select></div>
  </div>
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="outcome">Outcome</label>
      <select id="outcome" name="outcome" class="ba-select" style="width:100%;">
        <?php foreach (['no_answer','wrong_number','gatekeeper','spoke_decision_maker','callback_requested','demo_booked','closed','not_interested','other'] as $o): ?>
          <option value="<?= e($o) ?>"><?= e(ucwords(str_replace('_', ' ', $o))) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div><label class="ba-label" for="duration_seconds">Duration (seconds)</label><input id="duration_seconds" name="duration_seconds" type="number" min="0" class="ba-input" style="width:100%;"></div>
  </div>
  <div><label class="ba-label" for="next_call_date">Next call date</label><input id="next_call_date" name="next_call_date" type="date" class="ba-input" style="width:100%;"></div>
  <div><label class="ba-label" for="notes">Notes</label><textarea id="notes" name="notes" rows="3" class="ba-input" style="width:100%;"></textarea></div>
  <div><?= ui_button('Save Call', 'primary', 'md', 'submit', 'call') ?></div>
</form>
<?php ui_card_close(); ui_shell_end(); ?>
