<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/permissions.php';
require_once __DIR__ . '/../../app/ui.php';

[$user, $scope] = require_module('attendance');
$pdo = db();
$uid = (int) $user['id'];
$today = date('Y-m-d');

$stmt = $pdo->prepare('SELECT * FROM attendance WHERE user_id = ? AND work_date = ? LIMIT 1');
$stmt->execute([$uid, $today]);
$duty = $stmt->fetch();

$tStmt = $pdo->prepare("SELECT COUNT(*) FROM tasks WHERE user_id = ? AND status = 'open'");
$tStmt->execute([$uid]);
$openTasks = (int) $tStmt->fetchColumn();

$defaultTarget = 15;
if (!empty($user['territory_id'])) {
    $tq = $pdo->prepare('SELECT daily_visit_target FROM territories WHERE id = ? LIMIT 1');
    $tq->execute([(int) $user['territory_id']]);
    $defaultTarget = (int) ($tq->fetchColumn() ?: 15);
}

$error = '';
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security check expired.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $lat = trim((string) ($_POST['latitude'] ?? '')) !== '' ? (float) $_POST['latitude'] : null;
        $lng = trim((string) ($_POST['longitude'] ?? '')) !== '' ? (float) $_POST['longitude'] : null;
        $acc = trim((string) ($_POST['gps_accuracy_m'] ?? '')) !== '' ? (int) $_POST['gps_accuracy_m'] : null;

        if ($action === 'clock_in' && !$duty) {
            $task = trim((string) ($_POST['planned_task'] ?? ''));
            $target = max(1, (int) ($_POST['target_visits'] ?? $defaultTarget));
            if ($task === '') {
                $error = 'Blocked — planned task is required to clock in.';
            } else {
                $minPer = (int) get_setting('minutes_per_visit', '15');
                $travel = (int) get_setting('travel_minutes_per_visit', '10');
                $brk    = (int) get_setting('break_minutes', '30');
                $totalMins = ($target * ($minPer + $travel)) + $brk;
                $now = date('Y-m-d H:i:s');
                $expectedEnd = date('Y-m-d H:i:s', time() + ($totalMins * 60));
                $pdo->prepare(
                    "INSERT INTO attendance (user_id, work_date, clock_in_time, clock_in_lat, clock_in_lng, clock_in_accuracy_m, planned_task, target_visits, expected_end_time, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'present')"
                )->execute([$uid, $today, $now, $lat, $lng, $acc, $task, $target, $expectedEnd]);
                $notice = 'Clocked in successfully.';
            }
        } elseif ($action === 'clock_out' && $duty && empty($duty['clock_out_time'])) {
            $note = trim((string) ($_POST['clock_out_note'] ?? ''));
            if ($openTasks > 0 && $note === '') {
                $error = "You have {$openTasks} open task(s). Add a note explaining them before clocking out.";
            } else {
                $pdo->prepare('UPDATE attendance SET clock_out_time = NOW(), clock_out_lat = ?, clock_out_lng = ?, clock_out_note = ?, is_locked = 1 WHERE id = ?')
                    ->execute([$lat, $lng, $note ?: null, (int) $duty['id']]);
                $notice = 'Clocked out. Shift record locked.';
            }
        }
        $stmt->execute([$uid, $today]);
        $duty = $stmt->fetch();
    }
}

ui_shell_start(['title' => 'Clock In / Out', 'active' => 'attendance', 'user' => $user]);
$headerActs = $scope === 'all' ? ui_button_link('Team Attendance', '/attendance/index.php', 'secondary', 'md') : '';
ui_page_header('Duty & Attendance', date('l, j F Y') . ' · Timestamp and GPS proof.', 'BridgApp CRM / Attendance', $headerActs);

if ($notice !== ''): ?><div style="margin-bottom:14px;padding:10px 14px;border-radius:12px;background:var(--ok-bg);color:var(--ok);"><?= e($notice) ?></div><?php endif;
if ($error !== ''): ?><div role="alert" style="margin-bottom:14px;padding:10px 14px;border-radius:12px;background:var(--danger-bg);color:var(--danger);"><?= e($error) ?></div><?php endif;

ui_card_open('rise');
if (!$duty): ?>
  <?php ui_card_head('Start your shift', 'Enter your main planned task and daily visit target.'); ?>
  <form method="post" style="display:grid;gap:14px;max-width:520px;">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="clock_in">
    <input type="hidden" id="latitude" name="latitude">
    <input type="hidden" id="longitude" name="longitude">
    <input type="hidden" id="gps_accuracy_m" name="gps_accuracy_m">
    <div>
      <label class="ba-label" for="planned_task">Planned task for today *</label>
      <textarea id="planned_task" name="planned_task" rows="2" class="ba-input" style="width:100%;" placeholder="e.g. Follow up Luthuli dukas and close 2 demos" required></textarea>
    </div>
    <div>
      <label class="ba-label" for="target_visits">Target visits today</label>
      <input id="target_visits" name="target_visits" type="number" min="1" class="ba-input" style="width:100%;" value="<?= $defaultTarget ?>" required>
    </div>
    <p id="clk-gps" style="margin:0;font-size:12.5px;color:var(--text-muted);">Capturing GPS…</p>
    <div><?= ui_button('Clock In', 'vivid', 'lg', 'submit', 'clock') ?></div>
  </form>
  <script>document.addEventListener('DOMContentLoaded', () => BridgAppGPS({latEl:'#latitude',lngEl:'#longitude',accEl:'#gps_accuracy_m',statusEl:'#clk-gps'}));</script>
<?php elseif (empty($duty['clock_out_time'])): ?>
  <?php ui_card_head('You are on duty', 'Since ' . date('H:i', strtotime($duty['clock_in_time'])) . ' · Expected finish ' . date('H:i', strtotime($duty['expected_end_time']))); ?>
  <div class="ba-kpi-grid" style="margin-bottom:18px;">
    <?= ui_kpi_card(['label' => 'Visits Logged', 'value' => $duty['visits_logged'] . ' / ' . $duty['target_visits'], 'icon' => 'visit', 'mode' => 'ink']) ?>
    <?= ui_kpi_card(['label' => 'Open Tasks', 'value' => (string) $openTasks, 'icon' => 'tasks', 'tone' => $openTasks > 0 ? 'warn' : 'ok']) ?>
  </div>
  <form method="post" style="display:grid;gap:14px;max-width:520px;">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="clock_out">
    <input type="hidden" id="latitude" name="latitude">
    <input type="hidden" id="longitude" name="longitude">
    <input type="hidden" id="gps_accuracy_m" name="gps_accuracy_m">
    <div>
      <label class="ba-label" for="clock_out_note">End-of-day note <?= $openTasks > 0 ? '(required — open tasks remaining)' : '(optional)' ?></label>
      <textarea id="clock_out_note" name="clock_out_note" rows="2" class="ba-input" style="width:100%;"<?= $openTasks > 0 ? ' required' : '' ?>></textarea>
    </div>
    <div><?= ui_button('Clock Out & Lock Shift', 'primary', 'md', 'submit', 'check') ?></div>
  </form>
<?php else: ?>
  <?php ui_card_head('Shift completed', 'Attendance record locked for today.'); ?>
  <p style="font-size:14px;margin:0;">Clocked in at <strong class="ba-tabular"><?= e(date('H:i', strtotime($duty['clock_in_time']))) ?></strong> · Clocked out at <strong class="ba-tabular"><?= e(date('H:i', strtotime($duty['clock_out_time']))) ?></strong> · Visits: <strong><?= (int) $duty['visits_logged'] ?> / <?= (int) $duty['target_visits'] ?></strong></p>
<?php endif;
ui_card_close(); ui_shell_end();
