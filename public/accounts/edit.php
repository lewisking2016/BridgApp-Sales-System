<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/permissions.php';
require_once __DIR__ . '/../../app/ui.php';

[$user, $scope] = require_module('accounts');
$pdo = db();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$sql = 'SELECT * FROM accounts WHERE id = ?';
$params = [$id];
if ($scope !== 'all') { $sql .= ' AND assigned_to = ?'; $params[] = (int) $user['id']; }
$stmt = $pdo->prepare($sql . ' LIMIT 1');
$stmt->execute($params);
$acc = $stmt->fetch();
if (!$acc) { http_response_code(404); exit('Account not found.'); }

$users = $scope === 'all' ? $pdo->query("SELECT id, name FROM users WHERE status = 'active' ORDER BY name ASC")->fetchAll() : [];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security check expired.';
    } else {
        $plan = in_array($_POST['plan'] ?? 'basic', ['basic','pro','ultimate','custom'], true) ? (string) $_POST['plan'] : 'basic';
        $status = in_array($_POST['status'] ?? 'active', ['active','past_due','churned'], true) ? (string) $_POST['status'] : 'active';
        $feeCents = max(0, (int) round(((float) ($_POST['monthly_fee_kes'] ?? 0)) * 100));
        $renewal = trim((string) ($_POST['renewal_date'] ?? '')) ?: null;
        $notes = trim((string) ($_POST['notes'] ?? '')) ?: null;
        $owner = ($scope === 'all' && !empty($_POST['assigned_to'])) ? (int) $_POST['assigned_to'] : (int) $acc['assigned_to'];

        $pdo->prepare('UPDATE accounts SET plan = ?, status = ?, monthly_fee_cents = ?, renewal_date = ?, assigned_to = ?, notes = ? WHERE id = ?')
            ->execute([$plan, $status, $feeCents, $renewal, $owner, $notes, $id]);
        audit_log((int) $user['id'], 'account.update', 'accounts', $id, [
            'plan' => $acc['plan'], 'status' => $acc['status'], 'monthly_fee_cents' => $acc['monthly_fee_cents'],
        ], [
            'plan' => $plan, 'status' => $status, 'monthly_fee_cents' => $feeCents, 'owner' => $owner,
        ]);
        header('Location: /accounts/view.php?id=' . $id);
        exit;
    }
}

ui_shell_start(['title' => 'Edit Account', 'active' => 'accounts', 'user' => $user]);
ui_page_header('Edit Account', $acc['business_name'], 'BridgApp CRM / Accounts / Edit', ui_button_link('Back', '/accounts/view.php?id=' . $id, 'secondary', 'sm'));
ui_card_open('rise');
if ($error !== ''): ?><div role="alert" style="margin-bottom:12px;padding:10px;border-radius:12px;background:var(--danger-bg);color:var(--danger);"><?= e($error) ?></div><?php endif; ?>
<form method="post" style="display:grid;gap:14px;max-width:540px;">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="plan">Plan</label>
      <select id="plan" name="plan" class="ba-select" style="width:100%;">
        <?php foreach (['basic','pro','ultimate','custom'] as $p): ?>
          <option value="<?= e($p) ?>"<?= $acc['plan'] === $p ? ' selected' : '' ?>><?= e(ucfirst($p)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="ba-label" for="status">Status</label>
      <select id="status" name="status" class="ba-select" style="width:100%;">
        <?php foreach (['active','past_due','churned'] as $s): ?>
          <option value="<?= e($s) ?>"<?= $acc['status'] === $s ? ' selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $s))) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="monthly_fee_kes">Monthly fee (KES)</label>
      <input id="monthly_fee_kes" name="monthly_fee_kes" type="number" min="0" step="100" class="ba-input" style="width:100%;" value="<?= e((string) ($acc['monthly_fee_cents'] / 100)) ?>" required>
    </div>
    <div>
      <label class="ba-label" for="renewal_date">Renewal date</label>
      <input id="renewal_date" name="renewal_date" type="date" class="ba-input" style="width:100%;" value="<?= e($acc['renewal_date'] ?? '') ?>">
    </div>
  </div>
  <?php if ($scope === 'all'): ?>
    <div>
      <label class="ba-label" for="assigned_to">Account owner</label>
      <select id="assigned_to" name="assigned_to" class="ba-select" style="width:100%;">
        <?php foreach ($users as $u): ?>
          <option value="<?= (int) $u['id'] ?>"<?= (int) $acc['assigned_to'] === (int) $u['id'] ? ' selected' : '' ?>><?= e($u['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  <?php endif; ?>
  <div>
    <label class="ba-label" for="notes">Notes</label>
    <textarea id="notes" name="notes" rows="3" class="ba-input" style="width:100%;"><?= e($acc['notes'] ?? '') ?></textarea>
  </div>
  <div style="display:flex;gap:8px;"><?= ui_button('Save Changes', 'primary', 'md', 'submit', 'check') ?><?= ui_button_link('Cancel', '/accounts/view.php?id=' . $id, 'ghost', 'md') ?></div>
</form>
<?php ui_card_close(); ui_shell_end(); ?>
