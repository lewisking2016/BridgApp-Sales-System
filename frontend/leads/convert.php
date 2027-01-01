<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/mailer.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('leads');
$pdo = db();
$uid = (int) $user['id'];
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$sql = "SELECT * FROM leads WHERE id = ? AND status = 'won'";
$params = [$id];
if ($scope !== 'all') {
    $sql .= ' AND assigned_to = ?';
    $params[] = $uid;
}
$stmt = $pdo->prepare($sql . ' LIMIT 1');
$stmt->execute($params);
$lead = $stmt->fetch();
if (!$lead) {
    http_response_code(400);
    exit('Only won leads assigned to you can be converted to an Active Account.');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security check expired.';
    } else {
        $product = trim((string) ($_POST['product'] ?? 'DukaPOS'));
        $plan = (string) ($_POST['plan'] ?? 'basic');
        $feeCents = (int) round(((float) ($_POST['monthly_fee_kes'] ?? 0)) * 100);
        $startDate = trim((string) ($_POST['start_date'] ?? date('Y-m-d')));
        $renewalDate = trim((string) ($_POST['renewal_date'] ?? '')) ?: null;

        $ins = $pdo->prepare(
            "INSERT INTO accounts (lead_id, business_name, contact_person, phone, product, plan, monthly_fee_cents, start_date, renewal_date, status, assigned_to, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?)"
        );
        $ins->execute([
            $id, $lead['business_name'], $lead['contact_person'], $lead['phone'],
            $product, $plan, $feeCents, $startDate, $renewalDate, (int) $lead['assigned_to'], $lead['notes'],
        ]);
        $accId = (int) $pdo->lastInsertId();

        // SaS automation: spawn DukaPOS activation tasks automatically
        $ownerId = (int) $lead['assigned_to'];
        $taskIns = $pdo->prepare("INSERT INTO tasks (user_id, title, description, due_date, status, created_by) VALUES (?, ?, ?, DATE_ADD(CURDATE(), INTERVAL ? DAY), 'open', ?)");
        $bizName = (string) $lead['business_name'];
        $taskIns->execute([$ownerId, "Activate {$bizName}: list 3 products", 'Ensure at least 3 shop items are listed in DukaPOS.', 2, $uid]);
        $taskIns->execute([$ownerId, "Activate {$bizName}: connect M-Pesa", 'Verify M-Pesa Till/Paybill setup inside DukaPOS.', 3, $uid]);
        $taskIns->execute([$ownerId, "Activate {$bizName}: confirm eTIMS", 'Confirm KRA eTIMS readiness/onboarding status.', 7, $uid]);

        // Notify admins/managers via official email queue
        $feeFmt = format_kes_cents($feeCents);
        foreach ($pdo->query("SELECT id, email FROM users WHERE role IN ('admin','manager') AND status = 'active'")->fetchAll() as $mgr) {
            queue_email(
                (string) $mgr['email'],
                (int) $mgr['id'],
                "New account: {$bizName} on " . ucfirst($plan),
                "{$user['name']} converted {$bizName} to {$product} (" . ucfirst($plan) . " — {$feeFmt}/mo). 3 activation tasks were auto-assigned.",
                'manager_new_account',
                'accounts',
                $accId
            );
        }

        audit_log($uid, 'lead.convert', 'accounts', $accId, ['lead_id' => $id], ['plan' => $plan, 'monthly_fee_cents' => $feeCents]);
        header('Location: /accounts/view.php?id=' . $accId);
        exit;
    }
}

ui_shell_start(['title' => 'Convert to Account', 'active' => 'leads', 'user' => $user]);
ui_page_header('Convert Won Lead', $lead['business_name'], 'BridgApp CRM / Leads / Convert');
ui_card_open('rise');
if ($error !== ''): ?><div role="alert" style="margin-bottom:12px;padding:10px;border-radius:12px;background:var(--danger-bg);color:var(--danger);"><?= e($error) ?></div><?php endif; ?>
<form method="post" style="display:grid;gap:14px;max-width:540px;">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= $id ?>">
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="product">Product</label>
      <input id="product" name="product" class="ba-input" style="width:100%;" value="DukaPOS" required>
    </div>
    <div>
      <label class="ba-label" for="plan">DukaPOS Plan</label>
      <select id="plan" name="plan" class="ba-select" style="width:100%;">
        <option value="basic" data-fee="500">Basic — KES 500/mo</option>
        <option value="pro" data-fee="2000" selected>Pro — KES 2,000/mo (Most popular)</option>
        <option value="ultimate" data-fee="7000">Ultimate — KES 7,000/mo</option>
        <option value="custom" data-fee="0">Free / Custom</option>
      </select>
    </div>
  </div>
  <div>
    <label class="ba-label" for="monthly_fee_kes">Monthly fee (KES)</label>
    <input id="monthly_fee_kes" name="monthly_fee_kes" type="number" min="0" step="100" class="ba-input" style="width:100%;" required value="<?= $lead['estimated_value_cents'] !== null ? e((string) ($lead['estimated_value_cents'] / 100)) : '2000' ?>">
  </div>
  <script>
    document.getElementById('plan')?.addEventListener('change', function () {
      const fee = this.options[this.selectedIndex]?.dataset?.fee;
      const input = document.getElementById('monthly_fee_kes');
      if (input && fee !== undefined) input.value = fee;
    });
  </script>
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="start_date">Start date</label>
      <input id="start_date" name="start_date" type="date" class="ba-input" style="width:100%;" value="<?= e(date('Y-m-d')) ?>" required>
    </div>
    <div>
      <label class="ba-label" for="renewal_date">Renewal date</label>
      <input id="renewal_date" name="renewal_date" type="date" class="ba-input" style="width:100%;" value="<?= e(date('Y-m-d', strtotime('+30 days'))) ?>">
    </div>
  </div>
  <div><?= ui_button('Create Active Account', 'vivid', 'md', 'submit', 'accounts') ?></div>
</form>
<?php ui_card_close(); ui_shell_end(); ?>
