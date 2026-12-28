<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/permissions.php';
require_once __DIR__ . '/../app/integrity.php';
require_once __DIR__ . '/../app/ui.php';

[$user, $scope] = require_module('dashboard');
$pdo   = db();
$today = date('Y-m-d');
$role  = $user['role'];
$uid   = (int) $user['id'];
$isTeamView = in_array($role, ['admin', 'manager', 'stakeholder'], true);

ui_shell_start([
    'title'  => $role === 'rep' ? 'My Overview' : ($role === 'stakeholder' ? 'Executive Overview' : 'Team Overview'),
    'active' => 'dashboard',
    'user'   => $user,
]);

if ($isTeamView):
    $activeAccounts = (int) $pdo->query("SELECT COUNT(*) FROM accounts WHERE status = 'active'")->fetchColumn();
    $mrrCents       = (int) $pdo->query("SELECT COALESCE(SUM(monthly_fee_cents), 0) FROM accounts WHERE status = 'active'")->fetchColumn();
    $pipelineVal    = (int) $pdo->query("SELECT COALESCE(SUM(estimated_value_cents), 0) FROM leads WHERE status NOT IN ('won','lost')")->fetchColumn();
    $clockedIn      = (int) $pdo->query("SELECT COUNT(*) FROM attendance WHERE work_date = '{$today}' AND clock_in_time IS NOT NULL AND clock_out_time IS NULL")->fetchColumn();
    $visitsToday    = (int) $pdo->query("SELECT COUNT(*) FROM visits WHERE DATE(check_in_time) = '{$today}'")->fetchColumn();
    $callsToday     = (int) $pdo->query("SELECT COUNT(*) FROM calls WHERE DATE(call_time) = '{$today}'")->fetchColumn();
    $openFlags      = (int) $pdo->query("SELECT COUNT(*) FROM integrity_flags WHERE status = 'open'")->fetchColumn();
    $pendingLeaves  = (int) $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE status = 'pending'")->fetchColumn();
    $activeReps     = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'rep' AND status = 'active'")->fetchColumn();

    $stageMap = [];
    foreach ($pdo->query("SELECT status, COUNT(*) AS cnt FROM leads GROUP BY status")->fetchAll() as $row) {
        $stageMap[$row['status']] = (int) $row['cnt'];
    }
    $pipelineStages = [
        ['label' => 'New',           'count' => $stageMap['new'] ?? 0],
        ['label' => 'Contacted',     'count' => $stageMap['contacted'] ?? 0],
        ['label' => 'Demo booked',   'count' => $stageMap['demo_booked'] ?? 0],
        ['label' => 'Demo done',     'count' => $stageMap['demo_done'] ?? 0],
        ['label' => 'Proposal sent', 'count' => $stageMap['proposal_sent'] ?? 0],
        ['label' => 'Negotiation',   'count' => $stageMap['negotiation'] ?? 0],
        ['label' => 'Won',           'count' => $stageMap['won'] ?? 0],
    ];

    $renewalsDue = $pdo->query(
        "SELECT a.business_name, a.plan, a.renewal_date, u.name AS owner_name
         FROM accounts a JOIN users u ON u.id = a.assigned_to
         WHERE a.status = 'active' AND a.renewal_date BETWEEN CURDATE() AND (CURDATE() + INTERVAL 14 DAY)
         ORDER BY a.renewal_date ASC LIMIT 6"
    )->fetchAll();

    $heading = match ($role) {
        'manager'     => 'Manager Overview',
        'stakeholder' => 'Stakeholder Overview',
        default       => 'Admin Overview',
    };
    $acts = '';
    if (user_can($user, 'settings')) $acts .= ui_button_link('Roles & Settings', '/settings/index.php', 'secondary', 'md', 'settings');
    if (user_can($user, 'leads'))    $acts .= ui_button_link('New Lead', '/leads/create.php', 'primary', 'md', 'plus');

    ui_page_header($heading, date('l, j F Y') . ' · One dashboard, modules tailored to your role.', 'BridgApp CRM / Overview', $acts);
    ?>
    <div class="ba-duty-banner rise rise-1">
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
        <?= ui_status_pill($clockedIn > 0 ? 'ok' : 'warn', "{$clockedIn} of {$activeReps} reps clocked in") ?>
        <span style="font-size:13px;color:var(--text-muted);"><?= $pendingLeaves ?> pending leave · <?= $openFlags ?> open integrity flag<?= $openFlags === 1 ? '' : 's' ?></span>
      </div>
      <?php if (user_can($user, 'reports')): ?>
        <?= ui_button_link('Open Reports', '/reports/index.php', 'secondary', 'sm', 'chart') ?>
      <?php endif; ?>
    </div>

    <div class="ba-kpi-grid rise rise-1" style="margin-bottom:16px;">
      <?= ui_kpi_card(['label' => 'Active MRR', 'value' => format_kes_cents($mrrCents), 'note' => "{$activeAccounts} paying account" . ($activeAccounts === 1 ? '' : 's'), 'icon' => 'accounts', 'mode' => 'ink']) ?>
      <?= ui_kpi_card(['label' => 'Pipeline Value', 'value' => format_kes_cents($pipelineVal), 'note' => 'Open opportunities', 'icon' => 'chart']) ?>
      <?= ui_kpi_card(['label' => 'Visits Today', 'value' => (string) $visitsToday, 'note' => "{$callsToday} calls logged today", 'icon' => 'visit']) ?>
      <?= ui_kpi_card(['label' => 'Integrity Flags', 'value' => (string) $openFlags, 'note' => $openFlags === 0 ? 'All records look clean' : 'Needs manager review', 'icon' => 'shield', 'tone' => $openFlags > 0 ? 'warn' : 'ok']) ?>
    </div>

    <div class="ba-grid-main rise rise-2">
      <?php ui_card_open(); ?>
        <?php ui_card_head('Pipeline by stage', 'All leads across territories'); ?>
        <?= ui_funnel_bars($pipelineStages) ?>
      <?php ui_card_close(); ?>

      <?php ui_card_open(); ?>
        <?php ui_card_head('Renewals due (14 days)', 'Active accounts nearing renewal'); ?>
        <?php if (empty($renewalsDue)): ?>
          <?= ui_empty_state('No renewals due soon', 'Accounts renewing within 14 days appear here.') ?>
        <?php else: ?>
          <div class="ba-table-wrap">
            <table class="ba-table">
              <thead><tr><th>Account</th><th>Plan</th><th>Renewal</th></tr></thead>
              <tbody>
                <?php foreach ($renewalsDue as $r): ?>
                  <tr>
                    <td><strong><?= e($r['business_name']) ?></strong><div style="font-size:12px;color:var(--text-muted);"><?= e($r['owner_name']) ?></div></td>
                    <td><?= e(ucfirst($r['plan'])) ?></td>
                    <td class="ba-tabular"><?= e($r['renewal_date']) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      <?php ui_card_close(); ?>
    </div>
<?php else:
    $attStmt = $pdo->prepare('SELECT * FROM attendance WHERE user_id = ? AND work_date = ? LIMIT 1');
    $attStmt->execute([$uid, $today]);
    $duty = $attStmt->fetch();

    $vStmt = $pdo->prepare('SELECT COUNT(*) FROM visits WHERE user_id = ? AND DATE(check_in_time) = ?');
    $vStmt->execute([$uid, $today]);
    $myVisits = (int) $vStmt->fetchColumn();

    $cStmt = $pdo->prepare('SELECT COUNT(*) FROM calls WHERE user_id = ? AND DATE(call_time) = ?');
    $cStmt->execute([$uid, $today]);
    $myCalls = (int) $cStmt->fetchColumn();

    $lStmt = $pdo->prepare("SELECT COUNT(*) FROM leads WHERE assigned_to = ? AND status NOT IN ('won','lost')");
    $lStmt->execute([$uid]);
    $myOpenLeads = (int) $lStmt->fetchColumn();

    $tStmt = $pdo->prepare("SELECT id, title, due_date FROM tasks WHERE user_id = ? AND status = 'open' ORDER BY due_date ASC LIMIT 6");
    $tStmt->execute([$uid]);
    $myTasks = $tStmt->fetchAll();

    $yr = (int) date('Y');
    $bStmt = $pdo->prepare('SELECT annual_entitlement, annual_used FROM leave_balances WHERE user_id = ? AND year = ? LIMIT 1');
    $bStmt->execute([$uid, $yr]);
    $bal = $bStmt->fetch();
    $leaveRemaining = $bal ? max(0, (int) $bal['annual_entitlement'] - (int) $bal['annual_used']) : (int) get_setting('annual_leave_days', '21');

    ui_page_header('My Overview', 'Welcome back, ' . $user['name'] . ' · ' . date('l, j F Y'), 'BridgApp CRM / Overview', ui_button_link('Log Visit', '/visits/create.php', 'primary', 'md', 'visit'));
    ?>
    <div class="ba-duty-banner rise rise-1">
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
        <?php if ($duty && $duty['clock_in_time'] && !$duty['clock_out_time']): ?>
          <?= ui_status_pill('ok', 'On duty') ?>
          <span style="font-size:13.5px;">Since <strong class="ba-tabular"><?= e(date('H:i', strtotime($duty['clock_in_time']))) ?></strong> · Target <strong><?= (int) $duty['target_visits'] ?></strong> visits · Expected finish <strong class="ba-tabular"><?= e(date('H:i', strtotime($duty['expected_end_time']))) ?></strong></span>
        <?php elseif ($duty && $duty['clock_out_time']): ?>
          <?= ui_status_pill('neutral', 'Shift completed') ?>
          <span style="font-size:13.5px;">Clocked out at <strong class="ba-tabular"><?= e(date('H:i', strtotime($duty['clock_out_time']))) ?></strong></span>
        <?php else: ?>
          <?= ui_status_pill('warn', 'Not clocked in') ?>
          <span style="font-size:13.5px;">Clock in before logging visits or calls.</span>
        <?php endif; ?>
      </div>
      <?= ui_button_link($duty && !$duty['clock_out_time'] ? 'Duty Status' : 'Clock In', '/attendance/clock.php', 'vivid', 'sm', 'clock') ?>
    </div>

    <div class="ba-kpi-grid rise rise-1" style="margin-bottom:16px;">
      <?= ui_kpi_card(['label' => 'Visits Today', 'value' => (string) $myVisits, 'icon' => 'visit', 'mode' => 'ink']) ?>
      <?= ui_kpi_card(['label' => 'Calls Today', 'value' => (string) $myCalls, 'icon' => 'call']) ?>
      <?= ui_kpi_card(['label' => 'My Open Leads', 'value' => (string) $myOpenLeads, 'icon' => 'leads']) ?>
      <?= ui_kpi_card(['label' => 'Annual Leave Left', 'value' => $leaveRemaining . 'd', 'icon' => 'leave']) ?>
    </div>

    <div class="ba-grid-2 rise rise-2">
      <?php ui_card_open(); ?>
        <?php ui_card_head('My open tasks', 'Must be completed or noted before clock-out'); ?>
        <?php if (empty($myTasks)): ?>
          <?= ui_empty_state('No open tasks', 'You are all caught up for today.') ?>
        <?php else: ?>
          <div class="ba-table-wrap">
            <table class="ba-table">
              <thead><tr><th>Task</th><th>Due</th></tr></thead>
              <tbody><?php foreach ($myTasks as $task): ?><tr><td><?= e($task['title']) ?></td><td class="ba-tabular"><?= e($task['due_date']) ?></td></tr><?php endforeach; ?></tbody>
            </table>
          </div>
        <?php endif; ?>
      <?php ui_card_close(); ?>

      <?php ui_card_open(); ?>
        <?php ui_card_head('My diligence score', '40% visits · 25% calls · 20% follow-ups · 15% won'); ?>
        <?= ui_radial_gauge(calculate_diligence_score($uid), 'Weekly diligence') ?>
      <?php ui_card_close(); ?>
    </div>
<?php endif;

ui_shell_end();
