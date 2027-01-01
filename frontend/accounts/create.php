<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('accounts');
$pdo = db();
$uid = (int) $user['id'];
$users = $scope === 'all' ? $pdo->query("SELECT id, name FROM users WHERE status = 'active' ORDER BY name ASC")->fetchAll() : [];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security check expired.';
    } else {
        $biz = trim((string) ($_POST['business_name'] ?? ''));
        $product = trim((string) ($_POST['product'] ?? 'DukaPOS'));
        $plan = (string) ($_POST['plan'] ?? 'basic');
        $feeCents = (int) round(((float) ($_POST['monthly_fee_kes'] ?? 0)) * 100);
        $start = trim((string) ($_POST['start_date'] ?? date('Y-m-d')));
        $renewal = trim((string) ($_POST['renewal_date'] ?? '')) ?: null;
        $owner = ($scope === 'all' && !empty($_POST['assigned_to'])) ? (int) $_POST['assigned_to'] : $uid;
        if ($biz === '') {
            $error = 'Business name is required.';
        } else {
            $pdo->prepare("INSERT INTO accounts (business_name, contact_person, phone, product, plan, monthly_fee_cents, start_date, renewal_date, status, assigned_to, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?)")
                ->execute([$biz, trim((string) ($_POST['contact_person'] ?? '')) ?: null, trim((string) ($_POST['phone'] ?? '')) ?: null, $product, $plan, $feeCents, $start, $renewal, $owner, trim((string) ($_POST['notes'] ?? '')) ?: null]);
            header('Location: /accounts/index.php');
            exit;
        }
    }
}

ui_shell_start(['title' => 'New Account', 'active' => 'accounts', 'user' => $user]);
ui_page_header('New Active Account', 'Add a paying BridgApp customer.', 'BridgApp CRM / Accounts / New', ui_button_link('Back', '/accounts/index.php', 'secondary', 'sm'));
ui_card_open('rise');
if ($error !== ''): ?><div role="alert" style="margin-bottom:12px;padding:10px;border-radius:12px;background:var(--danger-bg);color:var(--danger);"><?= e($error) ?></div><?php endif; ?>
<form method="post" style="display:grid;gap:14px;max-width:580px;">
  <?= csrf_field() ?>
  <div class="ba-grid-2">
    <div><label class="ba-label" for="business_name">Business name *</label><input id="business_name" name="business_name" class="ba-input" style="width:100%;" required></div>
    <div><label class="ba-label" for="contact_person">Contact person</label><input id="contact_person" name="contact_person" class="ba-input" style="width:100%;"></div>
  </div>
  <div class="ba-grid-2">
    <div><label class="ba-label" for="phone">Phone</label><input id="phone" name="phone" class="ba-input" style="width:100%;"></div>
    <div><label class="ba-label" for="product">Product</label><input id="product" name="product" class="ba-input" style="width:100%;" value="DukaPOS" required></div>
  </div>
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="plan">DukaPOS Plan</label>
      <select id="plan" name="plan" class="ba-select" style="width:100%;">
        <option value="basic" data-fee="500">Basic — KES 500/mo</option>
        <option value="pro" data-fee="2000" selected>Pro — KES 2,000/mo</option>
        <option value="ultimate" data-fee="7000">Ultimate — KES 7,000/mo</option>
        <option value="custom" data-fee="0">Free / Custom</option>
      </select>
    </div>
    <div>
      <label class="ba-label" for="monthly_fee_kes">Monthly fee (KES)</label>
      <input id="monthly_fee_kes" name="monthly_fee_kes" type="number" min="0" step="100" class="ba-input" style="width:100%;" value="2000" required>
    </div>
  </div>
  <script>
    document.getElementById('plan')?.addEventListener('change', function () {
      const fee = this.options[this.selectedIndex]?.dataset?.fee;
      const input = document.getElementById('monthly_fee_kes');
      if (input && fee !== undefined) input.value = fee;
    });
  </script>
  <div class="ba-grid-2">
    <div><label class="ba-label" for="start_date">Start date</label><input id="start_date" name="start_date" type="date" class="ba-input" style="width:100%;" value="<?= e(date('Y-m-d')) ?>"></div>
    <div><label class="ba-label" for="renewal_date">Renewal date</label><input id="renewal_date" name="renewal_date" type="date" class="ba-input" style="width:100%;" value="<?= e(date('Y-m-d', strtotime('+30 days'))) ?>"></div>
  </div>
  <?php if ($scope === 'all'): ?>
    <div><label class="ba-label" for="assigned_to">Account owner</label><select id="assigned_to" name="assigned_to" class="ba-select" style="width:100%;"><?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>"><?= e($u['name']) ?></option><?php endforeach; ?></select></div>
  <?php endif; ?>
  <div><label class="ba-label" for="notes">Notes</label><textarea id="notes" name="notes" rows="3" class="ba-input" style="width:100%;"></textarea></div>
  <div><?= ui_button('Save Account', 'primary', 'md', 'submit', 'check') ?></div>
</form>
<?php ui_card_close(); ui_shell_end(); ?>
