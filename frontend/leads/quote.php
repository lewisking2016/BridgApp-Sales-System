<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('leads');
$pdo = db();
$id = (int) ($_GET['id'] ?? 0);

$sql = 'SELECT l.*, u.name AS owner_name, u.email AS owner_email, u.phone AS owner_phone FROM leads l JOIN users u ON u.id = l.assigned_to WHERE l.id = ?';
$stmt = $pdo->prepare($sql . ($scope === 'all' ? '' : ' AND l.assigned_to = ?') . ' LIMIT 1');
$stmt->execute($scope === 'all' ? [$id] : [$id, (int) $user['id']]);
$lead = $stmt->fetch();
if (!$lead) { http_response_code(404); exit('Lead not found.'); }

$planKey = in_array($_GET['plan'] ?? 'pro', ['basic','pro','ultimate'], true) ? (string) $_GET['plan'] : 'pro';
$plans = [
    'basic'    => ['name' => 'DukaPOS Basic',    'price' => 500,  'desc' => 'Single-shop cloud POS, sales, stock tracking & daily reports.'],
    'pro'      => ['name' => 'DukaPOS Pro',      'price' => 2000, 'desc' => 'Most popular: cloud POS, M-Pesa tracking, expenses, profit/loss & eTIMS-ready workflows.'],
    'ultimate' => ['name' => 'DukaPOS Ultimate', 'price' => 7000, 'desc' => 'Multi-branch management, stock transfers, staff roles, full analytics & priority support.'],
];
$selected = $plans[$planKey];
$quoteNo = 'QT-' . date('Ym') . '-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT);
$validUntil = date('j F Y', strtotime('+14 days'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Quote <?= e($quoteNo) ?> · <?= e($lead['business_name']) ?></title>
  <link rel="stylesheet" href="/assets/css/bridgapp-ui.css">
  <style>
    @media print { .no-print { display: none !important; } body { background: #ffffff !important; } .quote-sheet { border: 0 !important; box-shadow: none !important; margin: 0 !important; padding: 0 !important; } }
  </style>
</head>
<body style="background:var(--bg);padding:20px;">
  <div class="no-print" style="max-width:760px;margin:0 auto 14px;display:flex;flex-wrap:wrap;justify-content:space-between;gap:8px;align-items:center;">
    <a href="/leads/view.php?id=<?= $id ?>" class="ba-btn ba-btn--secondary ba-btn--sm">← Back to Lead</a>
    <div style="display:flex;gap:6px;flex-wrap:wrap;">
      <?php foreach ($plans as $k => $p): ?>
        <a href="?id=<?= $id ?>&plan=<?= e($k) ?>" class="ba-btn ba-btn--<?= $k === $planKey ? 'primary' : 'secondary' ?> ba-btn--sm"><?= e(ucfirst($k)) ?></a>
      <?php endforeach; ?>
      <button type="button" onclick="window.print()" class="ba-btn ba-btn--vivid ba-btn--sm">Print / Save PDF</button>
    </div>
  </div>

  <article class="ba-card quote-sheet" style="max-width:760px;margin:0 auto;padding:32px;background:#ffffff;">
    <header style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px;padding-bottom:20px;border-bottom:1px solid var(--border);margin-bottom:20px;">
      <div>
        <img src="/assets/img/bridgapp-logo.png" alt="BridgApp" style="height:34px;width:auto;">
        <p style="margin:6px 0 0;font-size:12.5px;color:var(--text-muted);">BridgApp Limited · Nairobi, Kenya · dukapos.africa</p>
      </div>
      <div style="text-align:right;">
        <p class="ba-microlabel">Proposal / Quotation</p>
        <p class="ba-numeral" style="margin:4px 0 0;font-size:18px;font-weight:700;"><?= e($quoteNo) ?></p>
        <p style="margin:2px 0 0;font-size:12px;color:var(--text-muted);">Valid until <?= e($validUntil) ?></p>
      </div>
    </header>

    <section style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:24px;font-size:13.5px;">
      <div>
        <p class="ba-microlabel">Prepared For</p>
        <strong style="display:block;margin-top:4px;font-size:15px;"><?= e($lead['business_name']) ?></strong>
        <?= $lead['contact_person'] ? '<div>' . e($lead['contact_person']) . '</div>' : '' ?>
        <?= $lead['phone'] ? '<div>' . e($lead['phone']) . '</div>' : '' ?>
        <div style="color:var(--text-muted);"><?= e($lead['location_text']) ?></div>
      </div>
      <div style="text-align:right;">
        <p class="ba-microlabel">Prepared By</p>
        <strong style="display:block;margin-top:4px;"><?= e($lead['owner_name']) ?></strong>
        <div style="color:var(--text-muted);"><?= e($lead['owner_email']) ?></div>
        <?= $lead['owner_phone'] ? '<div style="color:var(--text-muted);">' . e($lead['owner_phone']) . '</div>' : '' ?>
      </div>
    </section>

    <div class="ba-table-wrap" style="margin-bottom:20px;">
      <table class="ba-table">
        <thead><tr><th>Solution</th><th>Billing</th><th style="text-align:right;">Amount (KES)</th></tr></thead>
        <tbody>
          <tr>
            <td><strong><?= e($selected['name']) ?></strong><div style="font-size:12.5px;color:var(--text-muted);margin-top:3px;"><?= e($selected['desc']) ?></div></td>
            <td>Monthly subscription</td>
            <td class="ba-tabular" style="text-align:right;font-weight:700;">KES <?= number_format($selected['price']) ?></td>
          </tr>
        </tbody>
      </table>
    </div>

    <div style="display:flex;justify-content:flex-end;margin-bottom:24px;">
      <div style="min-width:240px;padding:14px 16px;border-radius:12px;background:var(--paper-50);border:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;">
        <span style="font-weight:600;">Total Monthly</span>
        <strong class="ba-numeral" style="font-size:20px;">KES <?= number_format($selected['price']) ?></strong>
      </div>
    </div>

    <footer style="padding-top:16px;border-top:1px solid var(--border);font-size:12.5px;color:var(--text-muted);display:grid;gap:4px;">
      <strong>Included with every DukaPOS plan:</strong>
      <span>• Cloud-based access from any phone or computer (runs in Chrome, no special hardware required).</span>
      <span>• Guided onboarding: product listing + M-Pesa setup + KRA eTIMS readiness check.</span>
      <span>• Official communication &amp; support via admin@bridgapp.africa.</span>
    </footer>
  </article>
</body>
</html>
