<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('accounts');
$pdo = db();
$id = (int) ($_GET['id'] ?? 0);
$sql = 'SELECT a.*, u.name AS owner_name FROM accounts a JOIN users u ON u.id = a.assigned_to WHERE a.id = ?';
$params = [$id];
if ($scope !== 'all') { $sql .= ' AND a.assigned_to = ?'; $params[] = (int) $user['id']; }
$stmt = $pdo->prepare($sql . ' LIMIT 1');
$stmt->execute($params);
$acc = $stmt->fetch();
if (!$acc) { http_response_code(404); exit('Account not found.'); }

ui_shell_start(['title' => $acc['business_name'], 'active' => 'accounts', 'user' => $user]);
ui_page_header($acc['business_name'], $acc['product'] . ' · ' . ucfirst($acc['plan']), 'BridgApp CRM / Accounts / Detail', ui_button_link('Edit', '/accounts/edit.php?id=' . $id, 'primary', 'sm') . ui_button_link('Back', '/accounts/index.php', 'secondary', 'sm'));
ui_card_open('rise');
?>
<dl style="display:grid;gap:12px;margin:0;font-size:14px;">
  <div><dt class="ba-microlabel">Status</dt><dd style="margin:4px 0 0;"><?= ui_status_pill($acc['status'] === 'active' ? 'ok' : ($acc['status'] === 'past_due' ? 'danger' : 'neutral'), ucwords(str_replace('_', ' ', $acc['status']))) ?></dd></div>
  <div><dt class="ba-microlabel">Monthly Fee</dt><dd class="ba-tabular" style="margin:4px 0 0;font-weight:700;"><?= e(format_kes_cents((int) $acc['monthly_fee_cents'])) ?></dd></div>
  <div><dt class="ba-microlabel">Owner</dt><dd style="margin:4px 0 0;"><?= e($acc['owner_name']) ?></dd></div>
  <div><dt class="ba-microlabel">Start / Renewal</dt><dd class="ba-tabular" style="margin:4px 0 0;"><?= e($acc['start_date']) ?> → <?= e($acc['renewal_date'] ?? '—') ?></dd></div>
  <div><dt class="ba-microlabel">DukaPOS Onboarding</dt><dd style="margin:4px 0 0;display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
    <?= ui_status_pill(!empty($acc['mpesa_connected']) ? 'ok' : 'warn', !empty($acc['mpesa_connected']) ? 'M-Pesa connected' : 'M-Pesa pending') ?>
    <?= ui_status_pill(!empty($acc['etims_enabled']) ? 'ok' : 'neutral', !empty($acc['etims_enabled']) ? 'eTIMS enabled' : 'eTIMS not set') ?>
    <span style="font-size:13px;color:var(--text-muted);" class="ba-tabular"><?= (int) ($acc['products_listed'] ?? 0) ?> products · <?= max(1, (int) ($acc['branches_count'] ?? 1)) ?> branch(es)</span>
  </dd></div>
  <div><dt class="ba-microlabel">Notes</dt><dd style="margin:4px 0 0;color:var(--text-muted);"><?= nl2br(e($acc['notes'] ?? '—')) ?></dd></div>
</dl>
<?php ui_card_close(); ui_shell_end(); ?>
