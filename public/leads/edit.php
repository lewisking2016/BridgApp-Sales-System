<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/permissions.php';
require_once __DIR__ . '/../../app/ui.php';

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
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security check expired.';
    } else {
        $status = (string) ($_POST['status'] ?? $lead['status']);
        $estKes = trim((string) ($_POST['estimated_value_kes'] ?? ''));
        $estCents = $estKes !== '' ? (int) round(((float) $estKes) * 100) : null;
        $followUp = trim((string) ($_POST['next_follow_up'] ?? '')) ?: null;
        $notes = trim((string) ($_POST['notes'] ?? '')) ?: null;
        $tid = trim((string) ($_POST['territory_id'] ?? '')) !== '' ? (int) $_POST['territory_id'] : null;

        $pdo->prepare('UPDATE leads SET status = ?, estimated_value_cents = ?, next_follow_up = ?, territory_id = ?, notes = ? WHERE id = ?')
            ->execute([$status, $estCents, $followUp, $tid, $notes, $id]);
        audit_log($uid, 'lead.update', 'leads', $id, ['status' => $lead['status']], ['status' => $status]);
        header('Location: /leads/view.php?id=' . $id);
        exit;
    }
}

ui_shell_start(['title' => 'Edit Lead', 'active' => 'leads', 'user' => $user]);
ui_page_header('Edit Lead', $lead['business_name'], 'BridgApp CRM / Leads / Edit', ui_button_link('Back', '/leads/view.php?id=' . $id, 'secondary', 'sm'));
ui_card_open('rise');
if ($error !== ''): ?><div role="alert" style="margin-bottom:12px;padding:10px;border-radius:12px;background:var(--danger-bg);color:var(--danger);"><?= e($error) ?></div><?php endif; ?>
<form method="post" style="display:grid;gap:14px;max-width:560px;">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= $id ?>">
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="status">Stage</label>
      <select id="status" name="status" class="ba-select" style="width:100%;">
        <?php foreach (['new','contacted','demo_booked','demo_done','proposal_sent','negotiation','won','lost'] as $st): ?>
          <option value="<?= e($st) ?>"<?= $lead['status'] === $st ? ' selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $st))) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="ba-label" for="estimated_value_kes">Est. Value (KES)</label>
      <input id="estimated_value_kes" name="estimated_value_kes" type="number" step="100" class="ba-input" style="width:100%;" value="<?= $lead['estimated_value_cents'] !== null ? e((string) ($lead['estimated_value_cents'] / 100)) : '' ?>">
    </div>
  </div>
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="territory_id">Territory</label>
      <select id="territory_id" name="territory_id" class="ba-select" style="width:100%;">
        <option value="">Unassigned</option>
        <?php foreach ($territories as $t): ?>
          <option value="<?= (int) $t['id'] ?>"<?= (int) ($lead['territory_id'] ?? 0) === (int) $t['id'] ? ' selected' : '' ?>><?= e($t['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="ba-label" for="next_follow_up">Next follow-up</label>
      <input id="next_follow_up" name="next_follow_up" type="date" class="ba-input" style="width:100%;" value="<?= e($lead['next_follow_up'] ?? '') ?>">
    </div>
  </div>
  <div>
    <label class="ba-label" for="notes">Notes</label>
    <textarea id="notes" name="notes" rows="4" class="ba-input" style="width:100%;"><?= e($lead['notes'] ?? '') ?></textarea>
  </div>
  <div style="display:flex;gap:8px;"><?= ui_button('Save Changes', 'primary', 'md', 'submit', 'check') ?><?= ui_button_link('Cancel', '/leads/view.php?id=' . $id, 'ghost', 'md') ?></div>
</form>
<?php ui_card_close(); ui_shell_end(); ?>
