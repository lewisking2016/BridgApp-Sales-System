<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('leave');
$pdo = db();
$uid = (int) $user['id'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security check expired.';
    } else {
        $type = (string) ($_POST['type'] ?? 'annual');
        $start = trim((string) ($_POST['start_date'] ?? ''));
        $end = trim((string) ($_POST['end_date'] ?? ''));
        $reason = trim((string) ($_POST['reason'] ?? ''));
        $holidays = $pdo->query('SELECT holiday_date FROM holidays')->fetchAll(PDO::FETCH_COLUMN);
        $days = ($start && $end) ? count_working_days($start, $end, $holidays) : 0;

        if ($days <= 0 || $reason === '') {
            $error = 'Pick valid dates with at least 1 working day and include a reason.';
        } else {
            $yr = (int) date('Y', strtotime($start));
            $bStmt = $pdo->prepare('SELECT * FROM leave_balances WHERE user_id = ? AND year = ? LIMIT 1');
            $bStmt->execute([$uid, $yr]);
            $bal = $bStmt->fetch();
            if ($type === 'annual' && $bal) {
                $rem = (int) $bal['annual_entitlement'] - (int) $bal['annual_used'];
                if ($days > $rem) {
                    $error = "Insufficient leave balance. You have {$rem} day(s) remaining.";
                }
            }
            if ($error === '') {
                $pdo->prepare("INSERT INTO leave_requests (user_id, type, start_date, end_date, days_requested, reason, status) VALUES (?, ?, ?, ?, ?, ?, 'pending')")
                    ->execute([$uid, $type, $start, $end, $days, $reason]);
                header('Location: /leave/index.php');
                exit;
            }
        }
    }
}

ui_shell_start(['title' => 'Request Leave', 'active' => 'leave', 'user' => $user]);
ui_page_header('Request Leave', 'Weekends and Kenyan public holidays are excluded automatically.', 'BridgApp CRM / Leave / Request', ui_button_link('Back', '/leave/index.php', 'secondary', 'sm'));
ui_card_open('rise');
if ($error !== ''): ?><div role="alert" style="margin-bottom:12px;padding:10px;border-radius:12px;background:var(--danger-bg);color:var(--danger);"><?= e($error) ?></div><?php endif; ?>
<form method="post" style="display:grid;gap:14px;max-width:520px;">
  <?= csrf_field() ?>
  <div><label class="ba-label" for="type">Leave type</label><select id="type" name="type" class="ba-select" style="width:100%;"><option value="annual">Annual</option><option value="sick">Sick</option><option value="compassionate">Compassionate</option><option value="maternity">Maternity</option><option value="paternity">Paternity</option><option value="unpaid">Unpaid</option></select></div>
  <div class="ba-grid-2">
    <div><label class="ba-label" for="start_date">Start date</label><input id="start_date" name="start_date" type="date" class="ba-input" style="width:100%;" required></div>
    <div><label class="ba-label" for="end_date">End date</label><input id="end_date" name="end_date" type="date" class="ba-input" style="width:100%;" required></div>
  </div>
  <div><label class="ba-label" for="reason">Reason *</label><textarea id="reason" name="reason" rows="3" class="ba-input" style="width:100%;" required></textarea></div>
  <div><?= ui_button('Submit Request', 'primary', 'md', 'submit', 'check') ?></div>
</form>
<?php ui_card_close(); ui_shell_end(); ?>
