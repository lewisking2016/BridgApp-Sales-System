<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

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
        $biz = trim((string) ($_POST['business_name'] ?? ''));
        $contact = trim((string) ($_POST['contact_person'] ?? '')) ?: null;
        $phone = trim((string) ($_POST['phone'] ?? '')) ?: null;
        $product = trim((string) ($_POST['product'] ?? ''));
        $plan = in_array($_POST['plan'] ?? 'basic', ['basic','pro','ultimate','custom'], true) ? (string) $_POST['plan'] : 'basic';
        $status = in_array($_POST['status'] ?? 'active', ['active','past_due','churned'], true) ? (string) $_POST['status'] : 'active';
        $feeCents = max(0, (int) round(((float) ($_POST['monthly_fee_kes'] ?? 0)) * 100));
        $startDate = trim((string) ($_POST['start_date'] ?? $acc['start_date']));
        $renewal = trim((string) ($_POST['renewal_date'] ?? '')) ?: null;
        $notes = trim((string) ($_POST['notes'] ?? '')) ?: null;
        $mpesa = !empty($_POST['mpesa_connected']) ? 1 : 0;
        $etims = !empty($_POST['etims_enabled']) ? 1 : 0;
        $products = max(0, (int) ($_POST['products_listed'] ?? 0));
        $branches = max(1, (int) ($_POST['branches_count'] ?? 1));
        $owner = ($scope === 'all' && !empty($_POST['assigned_to'])) ? (int) $_POST['assigned_to'] : (int) $acc['assigned_to'];

        if ($biz === '' || $product === '') {
            $error = 'Business name and product are required.';
        } else {
            $pdo->prepare(
                'UPDATE accounts
                 SET business_name = ?, contact_person = ?, phone = ?, product = ?, plan = ?, status = ?,
                     mpesa_connected = ?, products_listed = ?, etims_enabled = ?, branches_count = ?,
                     monthly_fee_cents = ?, start_date = ?, renewal_date = ?, assigned_to = ?, notes = ?
                 WHERE id = ?'
            )->execute([$biz, $contact, $phone, $product, $plan, $status, $mpesa, $products, $etims, $branches, $feeCents, $startDate, $renewal, $owner, $notes, $id]);
            audit_log((int) $user['id'], 'account.update', 'accounts', $id, [
                'plan' => $acc['plan'], 'status' => $acc['status'], 'monthly_fee_cents' => $acc['monthly_fee_cents'],
            ], [
                'business_name' => $biz, 'plan' => $plan, 'status' => $status, 'monthly_fee_cents' => $feeCents, 'owner' => $owner,
            ]);
            header('Location: /accounts/view.php?id=' . $id);
            exit;
        }
    }
}

ui_shell_start(['title' => 'Edit Account', 'active' => 'accounts', 'user' => $user]);
ui_page_header('Edit Account', $acc['business_name'], 'BridgApp CRM / Accounts / Edit', ui_button_link('Back', '/accounts/view.php?id=' . $id, 'secondary', 'sm'));
ui_card_open('rise');
if ($error !== ''): ?><div role="alert" style="margin-bottom:12px;padding:10px;border-radius:12px;background:var(--danger-bg);color:var(--danger);"><?= e($error) ?></div><?php endif; ?>
<form method="post" style="display:grid;gap:14px;max-width:600px;">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="business_name">Business name *</label>
      <input id="business_name" name="business_name" class="ba-input" style="width:100%;" value="<?= e($acc['business_name']) ?>" required>
    </div>
    <div>
      <label class="ba-label" for="contact_person">Contact person</label>
      <input id="contact_person" name="contact_person" class="ba-input" style="width:100%;" value="<?= e($acc['contact_person'] ?? '') ?>">
    </div>
  </div>
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="phone">Phone</label>
      <input id="phone" name="phone" class="ba-input" style="width:100%;" value="<?= e($acc['phone'] ?? '') ?>">
    </div>
    <div>
      <label class="ba-label" for="product">Product *</label>
      <input id="product" name="product" class="ba-input" style="width:100%;" value="<?= e($acc['product']) ?>" required>
    </div>
  </div>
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
      <label class="ba-label" for="monthly_fee_kes">Monthly fee (KES) *</label>
      <input id="monthly_fee_kes" name="monthly_fee_kes" type="number" min="0" step="100" class="ba-input" style="width:100%;" value="<?= e((string) ($acc['monthly_fee_cents'] / 100)) ?>" required>
    </div>
    <div>
      <label class="ba-label" for="start_date">Start date</label>
      <input id="start_date" name="start_date" type="date" class="ba-input" style="width:100%;" value="<?= e($acc['start_date']) ?>" required>
    </div>
  </div>
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="renewal_date">Renewal date</label>
      <input id="renewal_date" name="renewal_date" type="date" class="ba-input" style="width:100%;" value="<?= e($acc['renewal_date'] ?? '') ?>">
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
  </div>
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="products_listed">Products listed in DukaPOS</label>
      <input id="products_listed" name="products_listed" type="number" min="0" class="ba-input" style="width:100%;" value="<?= (int) ($acc['products_listed'] ?? 0) ?>">
    </div>
    <div>
      <label class="ba-label" for="branches_count">Branches</label>
      <input id="branches_count" name="branches_count" type="number" min="1" class="ba-input" style="width:100%;" value="<?= max(1, (int) ($acc['branches_count'] ?? 1)) ?>">
    </div>
  </div>
  <div style="display:flex;flex-wrap:wrap;gap:14px;padding:12px;border-radius:12px;border:1px solid var(--border);background:var(--paper-50);">
    <label style="display:inline-flex;align-items:center;gap:7px;font-size:13.5px;cursor:pointer;"><input type="checkbox" name="mpesa_connected" value="1"<?= !empty($acc['mpesa_connected']) ? ' checked' : '' ?>> <span>M-Pesa connected</span></label>
    <label style="display:inline-flex;align-items:center;gap:7px;font-size:13.5px;cursor:pointer;"><input type="checkbox" name="etims_enabled" value="1"<?= !empty($acc['etims_enabled']) ? ' checked' : '' ?>> <span>eTIMS enabled</span></label>
  </div>
  <div>
    <label class="ba-label" for="notes">Notes</label>
    <textarea id="notes" name="notes" rows="3" class="ba-input" style="width:100%;"><?= e($acc['notes'] ?? '') ?></textarea>
  </div>
  <div style="display:flex;gap:8px;"><?= ui_button('Save Changes', 'primary', 'md', 'submit', 'check') ?><?= ui_button_link('Cancel', '/accounts/view.php?id=' . $id, 'ghost', 'md') ?></div>
</form>
<?php ui_card_close(); ui_shell_end(); ?>
