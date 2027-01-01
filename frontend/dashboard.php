<?php
declare(strict_types=1);

require_once __DIR__ . '/../backend/app/permissions.php';
require_once __DIR__ . '/../backend/app/integrity.php';
require_once __DIR__ . '/../backend/app/ui.php';

[$user, $scope] = require_module('dashboard');
$pdo   = db();
$today = date('Y-m-d');
$role  = $user['role'];
$uid   = (int) $user['id'];
$isTeamView = in_array($role, ['admin', 'manager', 'stakeholder'], true);

/** Build last 5 weekdays (Mon–Fri) ISO dates and single-letter labels. */
function last_five_weekdays(): array
{
    $days = [];
    $d = new DateTimeImmutable('today');
    while (count($days) < 5) {
        if ((int) $d->format('N') <= 5) {
            $days[] = ['iso' => $d->format('Y-m-d'), 'lbl' => $d->format('D')];
        }
        $d = $d->modify('-1 day');
    }
    return array_reverse($days);
}

ui_shell_start([
    'title'  => $role === 'rep' ? 'My Overview' : ($role === 'stakeholder' ? 'Executive Overview' : 'Team Overview'),
    'active' => 'dashboard',
    'user'   => $user,
]);

if ($isTeamView):
    $activeAccounts = (int) $pdo->query("SELECT COUNT(*) FROM accounts WHERE status = 'active'")->fetchColumn();
    $mrrCents       = (int) $pdo->query("SELECT COALESCE(SUM(monthly_fee_cents), 0) FROM accounts WHERE status = 'active'")->fetchColumn();
    $pipelineVal    = (int) $pdo->query("SELECT COALESCE(SUM(estimated_value_cents), 0) FROM leads WHERE status NOT IN ('won','lost')")->fetchColumn();
    $openLeadsCount = (int) $pdo->query("SELECT COUNT(*) FROM leads WHERE status NOT IN ('won','lost')")->fetchColumn();
    $clockedIn      = (int) $pdo->query("SELECT COUNT(*) FROM attendance WHERE work_date = '{$today}' AND clock_in_time IS NOT NULL AND clock_out_time IS NULL")->fetchColumn();
    $visitsToday    = (int) $pdo->query("SELECT COUNT(*) FROM visits WHERE DATE(check_in_time) = '{$today}'")->fetchColumn();
    $callsToday     = (int) $pdo->query("SELECT COUNT(*) FROM calls WHERE DATE(call_time) = '{$today}'")->fetchColumn();
    $teamTarget     = (int) $pdo->query("SELECT COALESCE(SUM(t.daily_visit_target), 0) FROM users u LEFT JOIN territories t ON t.id = u.territory_id WHERE u.role = 'rep' AND u.status = 'active'")->fetchColumn();
    $teamTarget     = max(1, $teamTarget > 0 ? $teamTarget : 15);
    $visitPct       = (int) min(100, round(($visitsToday / $teamTarget) * 100));
    $openFlags      = (int) $pdo->query("SELECT COUNT(*) FROM integrity_flags WHERE status = 'open'")->fetchColumn();
    $pendingLeaves  = (int) $pdo->query("SELECT COUNT(*) FROM leave_requests WHERE status = 'pending'")->fetchColumn();
    $activeReps     = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'rep' AND status = 'active'")->fetchColumn();
    $queuedEmails   = (int) $pdo->query("SELECT COUNT(*) FROM email_log WHERE status = 'queued'")->fetchColumn();
    $staleDays      = max(1, (int) get_setting('stale_lead_days', '14'));
    $staleLeads     = (int) $pdo->query("SELECT COUNT(*) FROM leads WHERE status NOT IN ('won','lost') AND updated_at < (NOW() - INTERVAL {$staleDays} DAY)")->fetchColumn();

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

    // 7-day visits sparkline
    $sparkPoints = [];
    $vByDay = [];
    foreach ($pdo->query("SELECT DATE(check_in_time) AS d, COUNT(*) AS cnt FROM visits WHERE check_in_time >= (CURDATE() - INTERVAL 6 DAY) GROUP BY DATE(check_in_time)")->fetchAll() as $r) {
        $vByDay[$r['d']] = (int) $r['cnt'];
    }
    for ($i = 6; $i >= 0; $i--) {
        $iso = date('Y-m-d', strtotime("-{$i} days"));
        $sparkPoints[] = ['label' => date('D', strtotime($iso)), 'value' => $vByDay[$iso] ?? 0];
    }

    // Active reps leaderboard + average diligence score
    $repList = $pdo->query("SELECT id, name FROM users WHERE role = 'rep' AND status = 'active' ORDER BY name ASC LIMIT 8")->fetchAll();
    $leaderboard = [];
    $scoreSum = 0;
    foreach ($repList as $r) {
        $rid = (int) $r['id'];
        $s = calculate_diligence_score($rid);
        $scoreSum += $s;
        $v7 = (int) $pdo->query("SELECT COUNT(*) FROM visits WHERE user_id = {$rid} AND check_in_time >= (CURDATE() - INTERVAL 7 DAY)")->fetchColumn();
        $c7 = (int) $pdo->query("SELECT COUNT(*) FROM calls WHERE user_id = {$rid} AND call_time >= (CURDATE() - INTERVAL 7 DAY)")->fetchColumn();
        $leaderboard[] = ['label' => $r['name'], 'value' => ($v7 * 10) + ($c7 * 5) + $s];
    }
    usort($leaderboard, fn($a, $b) => $b['value'] <=> $a['value']);
    $avgDiligence = count($repList) > 0 ? (int) round($scoreSum / count($repList)) : 0;

    // 5-weekday attendance heatmap
    $weekdays = last_five_weekdays();
    $heatDays = array_map(fn($w) => substr($w['lbl'], 0, 1), $weekdays);
    $heatRows = [];
    foreach ($repList as $r) {
        $rid = (int) $r['id'];
        $attMap = [];
        $aq = $pdo->prepare('SELECT work_date, status FROM attendance WHERE user_id = ? AND work_date >= ?');
        $aq->execute([$rid, $weekdays[0]['iso']]);
        foreach ($aq->fetchAll() as $ar) {
            $attMap[$ar['work_date']] = $ar['status'];
        }
        $marks = [];
        foreach ($weekdays as $wd) {
            $marks[] = $attMap[$wd['iso']] ?? 'empty';
        }
        $heatRows[] = ['name' => $r['name'], 'marks' => $marks];
    }

    // Recent field route strip
    $recentVisits = $pdo->query(
        "SELECT v.business_name, v.check_in_time, v.geofence_status, v.distance_metres, u.name AS rep_name
         FROM visits v JOIN users u ON u.id = v.user_id
         ORDER BY v.check_in_time DESC LIMIT 5"
    )->fetchAll();
    $routeStops = array_map(function ($v) {
        $dist = $v['distance_metres'] !== null ? ' (' . (int) $v['distance_metres'] . 'm)' : '';
        return [
            'business' => $v['business_name'],
            'meta'     => $v['rep_name'] . ' · ' . ucfirst(str_replace('_', ' ', $v['geofence_status'])) . $dist,
            'time'     => date('H:i', strtotime($v['check_in_time'])),
            'status'   => $v['geofence_status'] === 'verified' ? 'verified' : ($v['geofence_status'] === 'unverified' ? 'unverified' : 'pending'),
        ];
    }, $recentVisits);

    $renewalsDue = $pdo->query(
        "SELECT a.business_name, a.plan, a.renewal_date, a.monthly_fee_cents, u.name AS owner_name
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

    ui_page_header($heading, date('l, j F Y') . ' · Live team execution, pipeline, and integrity across BridgApp.', 'BridgApp CRM / Overview', $acts);
    ?>
    <div class="ba-duty-banner rise rise-1">
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
        <?= ui_status_pill($clockedIn > 0 ? 'ok' : 'warn', "{$clockedIn} of {$activeReps} reps clocked in") ?>
        <span style="font-size:13px;color:var(--text-muted);"><?= $pendingLeaves ?> pending leave · <?= $staleLeads ?> stale leads · <?= $queuedEmails ?> queued email<?= $queuedEmails === 1 ? '' : 's' ?></span>
      </div>
      <?php if (user_can($user, 'reports')): ?>
        <?= ui_button_link('Open Reports', '/reports/index.php', 'secondary', 'sm', 'chart') ?>
      <?php endif; ?>
    </div>

    <!-- Fast Direct Shortcuts (RBAC-filtered) -->
    <?php
    $teamShortcuts = [
        ['mod' => 'leads',      'label' => 'New Lead',      'href' => '/leads/create.php',     'icon' => 'plus'],
        ['mod' => 'leads',      'label' => 'Pipeline Board','href' => '/leads/kanban.php',     'icon' => 'chart'],
        ['mod' => 'visits',     'label' => 'Log Visit',     'href' => '/visits/create.php',    'icon' => 'visit'],
        ['mod' => 'attendance', 'label' => 'Trail Map',     'href' => '/attendance/map.php',   'icon' => 'visit'],
        ['mod' => 'calls',      'label' => 'Log Call',      'href' => '/calls/create.php',     'icon' => 'call'],
        ['mod' => 'reports',    'label' => 'Forecast',      'href' => '/reports/forecast.php', 'icon' => 'accounts'],
        ['mod' => 'tasks',      'label' => 'Assign Task',   'href' => '/tasks/create.php',     'icon' => 'tasks'],
        ['mod' => 'leave',      'label' => 'Approvals',     'href' => '/leave/approvals.php',  'icon' => 'leave'],
        ['mod' => 'emails',     'label' => 'Compose Email', 'href' => '/emails/compose.php',   'icon' => 'mail'],
    ];
    $visibleShortcuts = array_filter($teamShortcuts, fn($s) => user_can($user, $s['mod']));
    if (!empty($visibleShortcuts)): ?>
      <nav aria-label="Quick shortcuts" class="ba-shortcuts rise rise-1">
        <?php foreach ($visibleShortcuts as $sc): ?>
          <a href="<?= e($sc['href']) ?>" class="ba-shortcut">
            <span class="ba-shortcut-icon" aria-hidden="true"><?= ui_icon($sc['icon'], 15) ?></span>
            <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= e($sc['label']) ?></span>
          </a>
        <?php endforeach; ?>
      </nav>
    <?php endif; ?>

    <!-- 2027 North Star Goal Card -->
    <?php
    $goalUsers = max(1, (int) get_setting('target_2027_active_users', '1500'));
    $goalMrrKes = max(1, (int) get_setting('target_2027_mrr_kes', '500000'));
    $userGoalPct = (int) min(100, round(($activeAccounts / $goalUsers) * 100));
    $mrrGoalPct = (int) min(100, round((($mrrCents / 100) / $goalMrrKes) * 100));
    $demoUrl = get_setting('dukapos_demo_url', 'https://dukapos.africa');
    ?>
    <section class="ba-card rise rise-1" style="margin-bottom:16px;">
      <header class="ba-card-head">
        <div>
          <h2 class="ba-card-title">2027 DukaPOS Target Progress</h2>
          <p class="ba-card-sub">North star: <?= number_format($goalUsers) ?> active users · Base MRR goal KES <?= number_format($goalMrrKes) ?>/mo</p>
        </div>
        <a href="<?= e($demoUrl) ?>" target="_blank" rel="noopener noreferrer" class="ba-btn ba-btn--secondary ba-btn--sm">Open DukaPOS ↗</a>
      </header>
      <div class="ba-grid-2">
        <div>
          <div style="display:flex;justify-content:space-between;font-size:13px;font-weight:600;margin-bottom:6px;">
            <span>Active DukaPOS Users</span>
            <span class="ba-tabular"><?= number_format($activeAccounts) ?> / <?= number_format($goalUsers) ?> (<?= $userGoalPct ?>%)</span>
          </div>
          <div class="ba-meter-track"><div class="ba-meter-fill" style="width:<?= max(2, $userGoalPct) ?>%;"></div></div>
        </div>
        <div>
          <div style="display:flex;justify-content:space-between;font-size:13px;font-weight:600;margin-bottom:6px;">
            <span>Monthly Recurring Revenue</span>
            <span class="ba-tabular"><?= e(format_kes_cents($mrrCents)) ?> / KES <?= number_format($goalMrrKes) ?> (<?= $mrrGoalPct ?>%)</span>
          </div>
          <div class="ba-meter-track"><div class="ba-meter-fill" style="width:<?= max(2, $mrrGoalPct) ?>%;"></div></div>
        </div>
      </div>
    </section>

    <!-- Row 1: KPI Cards -->
    <div class="ba-kpi-grid rise rise-1" style="margin-bottom:16px;">
      <?= ui_kpi_card([
          'label' => 'Active MRR',
          'value' => format_kes_cents($mrrCents),
          'note'  => "{$activeAccounts} paying account" . ($activeAccounts === 1 ? '' : 's'),
          'icon'  => 'accounts',
          'mode'  => 'ink',
          'delta' => ['text' => count($renewalsDue) . ' renewing in 14d', 'tone' => count($renewalsDue) > 0 ? 'warn' : 'ok'],
      ]) ?>
      <?= ui_kpi_card([
          'label' => 'Pipeline Value',
          'value' => format_kes_cents($pipelineVal),
          'note'  => "{$openLeadsCount} open opportunit" . ($openLeadsCount === 1 ? 'y' : 'ies'),
          'icon'  => 'chart',
          'delta' => ['text' => ($stageMap['won'] ?? 0) . ' won total', 'tone' => 'ok'],
      ]) ?>
      <?= ui_kpi_card([
          'label' => 'Visits Today',
          'value' => "{$visitsToday} / {$teamTarget}",
          'note'  => "{$callsToday} calls logged today",
          'icon'  => 'visit',
          'meter' => ['value' => $visitPct, 'ok' => $visitPct >= 40],
      ]) ?>
      <?= ui_kpi_card([
          'label' => 'Integrity Flags',
          'value' => (string) $openFlags,
          'note'  => $openFlags === 0 ? 'All records verified' : 'Unverified / short visits',
          'icon'  => 'shield',
          'tone'  => $openFlags > 0 ? 'warn' : 'ok',
          'delta' => ['text' => $openFlags > 0 ? 'Review needed' : 'Healthy', 'tone' => $openFlags > 0 ? 'warn' : 'ok'],
      ]) ?>
    </div>

    <!-- Row 2: Pipeline Funnel + Team Diligence & 7-day Visits -->
    <div class="ba-grid-main rise rise-2" style="margin-bottom:16px;">
      <?php ui_card_open(); ?>
        <?php ui_card_head('Pipeline by stage', 'All leads across territories', user_can($user, 'leads') ? ui_button_link('View Leads', '/leads/index.php', 'secondary', 'sm') : ''); ?>
        <?= ui_funnel_bars($pipelineStages) ?>
      <?php ui_card_close(); ?>

      <?php ui_card_open(); ?>
        <?php ui_card_head('Team diligence & 7-day visits', 'Average weekly score across active sales reps'); ?>
        <?= ui_radial_gauge($avgDiligence, 'Avg weekly diligence') ?>
        <div style="margin-top:16px;padding-top:14px;border-top:1px solid var(--border);">
          <p class="ba-microlabel" style="margin-bottom:8px;">Visits — last 7 days</p>
          <?= ui_sparkline_strip($sparkPoints) ?>
        </div>
      <?php ui_card_close(); ?>
    </div>

    <!-- Row 3: Leaderboard + Attendance Heatmap -->
    <div class="ba-grid-2 rise rise-3" style="margin-bottom:16px;">
      <?php ui_card_open(); ?>
        <?php ui_card_head('Rep leaderboard (7 days)', 'Ranked by verified visits, calls & diligence score'); ?>
        <?php if (empty($leaderboard)): ?>
          <?= ui_empty_state('No active sales reps', 'Add sales reps under Users to populate the leaderboard.', user_can($user, 'users') ? ui_button_link('Add Rep', '/users/create.php', 'primary', 'sm', 'plus') : '') ?>
        <?php else: ?>
          <?= ui_standings_bars($leaderboard) ?>
        <?php endif; ?>
      <?php ui_card_close(); ?>

      <?php ui_card_open(); ?>
        <?php ui_card_head('Attendance heatmap', 'Last 5 weekdays (✓ Present · L Leave · ✕ Absent)', user_can($user, 'attendance') ? ui_button_link('Attendance', '/attendance/index.php', 'secondary', 'sm') : ''); ?>
        <?php if (empty($heatRows)): ?>
          <?= ui_empty_state('No attendance data yet', 'Weekday marks appear once reps clock in.') ?>
        <?php else: ?>
          <?= ui_weekday_heatmap($heatDays, $heatRows) ?>
        <?php endif; ?>
      <?php ui_card_close(); ?>
    </div>

    <!-- Row 4: Recent Field Route + Renewals Due -->
    <div class="ba-grid-2 rise rise-4">
      <?php ui_card_open(); ?>
        <?php ui_card_head('Recent field visits', 'Latest GPS-verified shop check-ins', user_can($user, 'visits') ? ui_button_link('All Visits', '/visits/index.php', 'secondary', 'sm') : ''); ?>
        <?php if (empty($routeStops)): ?>
          <?= ui_empty_state('No visits recorded yet', 'Field visits logged by reps will stream here in order.') ?>
        <?php else: ?>
          <?= ui_route_strip($routeStops) ?>
        <?php endif; ?>
      <?php ui_card_close(); ?>

      <?php ui_card_open(); ?>
        <?php ui_card_head('Renewals due (14 days)', 'Active accounts nearing renewal', user_can($user, 'accounts') ? ui_button_link('Accounts', '/accounts/index.php', 'secondary', 'sm') : ''); ?>
        <?php if (empty($renewalsDue)): ?>
          <?= ui_empty_state('No renewals due soon', 'Active accounts renewing within 14 days appear here.') ?>
        <?php else: ?>
          <div class="ba-table-wrap">
            <table class="ba-table">
              <thead><tr><th>Account</th><th>Plan</th><th>Fee</th><th>Renewal</th></tr></thead>
              <tbody>
                <?php foreach ($renewalsDue as $r): ?>
                  <tr>
                    <td><strong><?= e($r['business_name']) ?></strong><div style="font-size:12px;color:var(--text-muted);"><?= e($r['owner_name']) ?></div></td>
                    <td><?= e(ucfirst($r['plan'])) ?></td>
                    <td class="ba-tabular"><?= e(format_kes_cents((int) $r['monthly_fee_cents'])) ?></td>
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
    // SALES REP OVERVIEW — strictly scoped to session user_id
    $attStmt = $pdo->prepare('SELECT * FROM attendance WHERE user_id = ? AND work_date = ? LIMIT 1');
    $attStmt->execute([$uid, $today]);
    $duty = $attStmt->fetch();

    $dailyTarget = $duty ? max(1, (int) $duty['target_visits']) : 15;
    if (!$duty && !empty($user['territory_id'])) {
        $tq = $pdo->prepare('SELECT daily_visit_target FROM territories WHERE id = ? LIMIT 1');
        $tq->execute([(int) $user['territory_id']]);
        $dailyTarget = max(1, (int) ($tq->fetchColumn() ?: 15));
    }

    $vStmt = $pdo->prepare('SELECT COUNT(*) FROM visits WHERE user_id = ? AND DATE(check_in_time) = ?');
    $vStmt->execute([$uid, $today]);
    $myVisits = (int) $vStmt->fetchColumn();
    $myVisitPct = (int) min(100, round(($myVisits / $dailyTarget) * 100));

    $cStmt = $pdo->prepare('SELECT COUNT(*) FROM calls WHERE user_id = ? AND DATE(call_time) = ?');
    $cStmt->execute([$uid, $today]);
    $myCalls = (int) $cStmt->fetchColumn();

    $lStmt = $pdo->prepare("SELECT COUNT(*) FROM leads WHERE assigned_to = ? AND status NOT IN ('won','lost')");
    $lStmt->execute([$uid]);
    $myOpenLeads = (int) $lStmt->fetchColumn();

    // Rep pipeline breakdown
    $myStageMap = [];
    $ms = $pdo->prepare('SELECT status, COUNT(*) AS cnt FROM leads WHERE assigned_to = ? GROUP BY status');
    $ms->execute([$uid]);
    foreach ($ms->fetchAll() as $row) {
        $myStageMap[$row['status']] = (int) $row['cnt'];
    }
    $myPipeline = [
        ['label' => 'New',           'count' => $myStageMap['new'] ?? 0],
        ['label' => 'Contacted',     'count' => $myStageMap['contacted'] ?? 0],
        ['label' => 'Demo booked',   'count' => $myStageMap['demo_booked'] ?? 0],
        ['label' => 'Proposal sent', 'count' => $myStageMap['proposal_sent'] ?? 0],
        ['label' => 'Won',           'count' => $myStageMap['won'] ?? 0],
    ];

    // Rep 7-day visits sparkline
    $myByDay = [];
    $sp = $pdo->prepare('SELECT DATE(check_in_time) AS d, COUNT(*) AS cnt FROM visits WHERE user_id = ? AND check_in_time >= (CURDATE() - INTERVAL 6 DAY) GROUP BY DATE(check_in_time)');
    $sp->execute([$uid]);
    foreach ($sp->fetchAll() as $r) {
        $myByDay[$r['d']] = (int) $r['cnt'];
    }
    $mySpark = [];
    for ($i = 6; $i >= 0; $i--) {
        $iso = date('Y-m-d', strtotime("-{$i} days"));
        $mySpark[] = ['label' => date('D', strtotime($iso)), 'value' => $myByDay[$iso] ?? 0];
    }

    // Rep recent visits route strip
    $rv = $pdo->prepare('SELECT business_name, check_in_time, geofence_status, distance_metres FROM visits WHERE user_id = ? ORDER BY check_in_time DESC LIMIT 5');
    $rv->execute([$uid]);
    $myRoute = array_map(function ($v) {
        $dist = $v['distance_metres'] !== null ? ' (' . (int) $v['distance_metres'] . 'm)' : '';
        return [
            'business' => $v['business_name'],
            'meta'     => ucfirst(str_replace('_', ' ', $v['geofence_status'])) . $dist,
            'time'     => date('H:i', strtotime($v['check_in_time'])),
            'status'   => $v['geofence_status'] === 'verified' ? 'verified' : ($v['geofence_status'] === 'unverified' ? 'unverified' : 'pending'),
        ];
    }, $rv->fetchAll());

    $tStmt = $pdo->prepare("SELECT id, title, due_date FROM tasks WHERE user_id = ? AND status = 'open' ORDER BY due_date ASC LIMIT 6");
    $tStmt->execute([$uid]);
    $myTasks = $tStmt->fetchAll();

    // SaS Execution Queue: prioritized next actions for this rep
    $fq = $pdo->prepare("SELECT id, business_name, status, next_follow_up FROM leads WHERE assigned_to = ? AND status NOT IN ('won','lost') AND next_follow_up IS NOT NULL AND next_follow_up <= CURDATE() ORDER BY next_follow_up ASC LIMIT 6");
    $fq->execute([$uid]);
    $dueFollowUps = $fq->fetchAll();

    $aq = $pdo->prepare("SELECT id, business_name, mpesa_connected, products_listed FROM accounts WHERE assigned_to = ? AND status = 'active' AND (mpesa_connected = 0 OR products_listed < 3) ORDER BY created_at DESC LIMIT 4");
    $aq->execute([$uid]);
    $needsActivation = $aq->fetchAll();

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

    <!-- Fast Direct Shortcuts for Reps -->
    <nav aria-label="Quick shortcuts" class="ba-shortcuts rise rise-1">
      <a href="/attendance/clock.php" class="ba-shortcut ba-shortcut--accent">
        <span class="ba-shortcut-icon" aria-hidden="true"><?= ui_icon('clock', 15) ?></span>
        <span>Clock In / Out</span>
      </a>
      <a href="/leads/create.php" class="ba-shortcut">
        <span class="ba-shortcut-icon" aria-hidden="true"><?= ui_icon('plus', 15) ?></span>
        <span>New Lead</span>
      </a>
      <a href="/visits/create.php" class="ba-shortcut">
        <span class="ba-shortcut-icon" aria-hidden="true"><?= ui_icon('visit', 15) ?></span>
        <span>Log Visit</span>
      </a>
      <a href="/calls/create.php" class="ba-shortcut">
        <span class="ba-shortcut-icon" aria-hidden="true"><?= ui_icon('call', 15) ?></span>
        <span>Log Call</span>
      </a>
      <a href="/leave/request.php" class="ba-shortcut">
        <span class="ba-shortcut-icon" aria-hidden="true"><?= ui_icon('leave', 15) ?></span>
        <span>Request Leave</span>
      </a>
      <a href="/tasks/index.php" class="ba-shortcut">
        <span class="ba-shortcut-icon" aria-hidden="true"><?= ui_icon('tasks', 15) ?></span>
        <span>My Tasks</span>
      </a>
    </nav>

    <div class="ba-kpi-grid rise rise-1" style="margin-bottom:16px;">
      <?= ui_kpi_card(['label' => 'Visits Today', 'value' => "{$myVisits} / {$dailyTarget}", 'icon' => 'visit', 'mode' => 'ink', 'meter' => ['value' => $myVisitPct, 'ok' => $myVisitPct >= 40]]) ?>
      <?= ui_kpi_card(['label' => 'Calls Today', 'value' => (string) $myCalls, 'note' => 'Logged today', 'icon' => 'call']) ?>
      <?= ui_kpi_card(['label' => 'My Open Leads', 'value' => (string) $myOpenLeads, 'note' => ($myStageMap['won'] ?? 0) . ' won', 'icon' => 'leads']) ?>
      <?= ui_kpi_card(['label' => 'Annual Leave Left', 'value' => $leaveRemaining . 'd', 'note' => 'Remaining this year', 'icon' => 'leave']) ?>
    </div>

    <?php if (!empty($dueFollowUps) || !empty($needsActivation)): ?>
      <section class="ba-card rise rise-2" style="margin-bottom:16px;">
        <?php ui_card_head('Do This Next', 'Auto-prioritized actions so zero leads or activations slip', ui_button_link('Board View', '/leads/kanban.php', 'secondary', 'sm')); ?>
        <div class="ba-table-wrap">
          <table class="ba-table">
            <thead><tr><th>Priority Item</th><th>Why</th><th>Action</th></tr></thead>
            <tbody>
              <?php foreach ($dueFollowUps as $df): ?>
                <tr>
                  <td><strong><?= e($df['business_name']) ?></strong></td>
                  <td><?= ui_status_pill($df['next_follow_up'] < $today ? 'danger' : 'warn', $df['next_follow_up'] < $today ? 'Overdue follow-up (' . $df['next_follow_up'] . ')' : 'Follow-up due today') ?></td>
                  <td style="text-align:right;"><?= ui_button_link('Open Lead', '/leads/view.php?id=' . (int) $df['id'], 'primary', 'sm') ?></td>
                </tr>
              <?php endforeach; ?>
              <?php foreach ($needsActivation as $na): ?>
                <tr>
                  <td><strong><?= e($na['business_name']) ?></strong></td>
                  <td><?= ui_status_pill('warn', 'DukaPOS setup: ' . (int) $na['products_listed'] . '/3 products' . (!$na['mpesa_connected'] ? ' · M-Pesa pending' : '')) ?></td>
                  <td style="text-align:right;"><?= ui_button_link('Complete Setup', '/accounts/edit.php?id=' . (int) $na['id'], 'secondary', 'sm') ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>
    <?php endif; ?>

    <div class="ba-grid-2 rise rise-2" style="margin-bottom:16px;">
      <?php ui_card_open(); ?>
        <?php ui_card_head('My diligence & 7-day visits', 'Weekly performance score'); ?>
        <?= ui_radial_gauge(calculate_diligence_score($uid), 'Weekly diligence') ?>
        <div style="margin-top:16px;padding-top:14px;border-top:1px solid var(--border);">
          <p class="ba-microlabel" style="margin-bottom:8px;">My visits — last 7 days</p>
          <?= ui_sparkline_strip($mySpark) ?>
        </div>
      <?php ui_card_close(); ?>

      <?php ui_card_open(); ?>
        <?php ui_card_head('My pipeline', 'Your opportunities by stage', ui_button_link('View Leads', '/leads/index.php', 'secondary', 'sm')); ?>
        <?= ui_funnel_bars($myPipeline) ?>
      <?php ui_card_close(); ?>
    </div>

    <div class="ba-grid-2 rise rise-3">
      <?php ui_card_open(); ?>
        <?php ui_card_head('My recent visits', 'Latest GPS check-ins'); ?>
        <?php if (empty($myRoute)): ?>
          <?= ui_empty_state('No visits logged yet', 'Log your first shop visit to build your route.') ?>
        <?php else: ?>
          <?= ui_route_strip($myRoute) ?>
        <?php endif; ?>
      <?php ui_card_close(); ?>

      <?php ui_card_open(); ?>
        <?php ui_card_head('My open tasks', 'Must be completed or noted before clock-out', ui_button_link('Tasks', '/tasks/index.php', 'secondary', 'sm')); ?>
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
    </div>

    <details class="ba-card rise rise-4" style="margin-top:16px;">
      <summary style="cursor:pointer;display:flex;align-items:center;justify-content:space-between;gap:12px;font-weight:600;color:var(--ink-950);">
        <span>DukaPOS Field Pitch &amp; Objection Handlers</span>
        <a href="https://dukapos.africa" target="_blank" rel="noopener noreferrer" class="ba-btn ba-btn--secondary ba-btn--sm" onclick="event.stopPropagation();">Demo Site ↗</a>
      </summary>
      <div class="ba-grid-2" style="margin-top:14px;padding-top:14px;border-top:1px solid var(--border);font-size:13.5px;">
        <div><strong>"Why not use a desktop system?"</strong><p style="margin:4px 0 0;color:var(--text-muted);">Cloud-based is low-cost, secure, and mobile. Access from anywhere — a shop in Nakuru gets the same system as Nairobi.</p></div>
        <div><strong>"Is my data safe?"</strong><p style="margin:4px 0 0;color:var(--text-muted);">Centralized database, multi-layer privileges, and regular automated backups.</p></div>
        <div><strong>"Do I need new hardware?"</strong><p style="margin:4px 0 0;color:var(--text-muted);">No. Runs in Chrome on any phone or PC. Hardware only for barcode scanners or printers if needed.</p></div>
        <div><strong>Pricing quick check</strong><p style="margin:4px 0 0;color:var(--text-muted);">Free tier · Basic KES 500/mo · <strong>Pro KES 2,000/mo</strong> · Ultimate KES 7,000/mo (eTIMS-ready).</p></div>
      </div>
    </details>
<?php endif;

ui_shell_end();
