<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('attendance');
if ($scope !== 'all') { header('Location: /attendance/clock.php'); exit; }

$rows = db()->query(
    "SELECT a.*, u.name AS rep_name
     FROM attendance a
     JOIN users u ON u.id = a.user_id
     ORDER BY a.work_date DESC, a.clock_in_time DESC
     LIMIT 150"
)->fetchAll();

ui_shell_start(['title' => 'Team Attendance', 'active' => 'attendance', 'user' => $user]);
ui_page_header('Team Attendance', 'Clock-ins, targets, and end-of-day completion.', 'BridgApp CRM / Attendance / Team', ui_button_link('Trail & Integrity Map', '/attendance/map.php', 'primary', 'md', 'visit') . ui_button_link('My Clock In', '/attendance/clock.php', 'secondary', 'md', 'clock'));
ui_card_open('rise');
if (empty($rows)):
    echo ui_empty_state('No attendance records yet', 'Records appear once team members clock in.');
else: ?>
  <div class="ba-table-wrap">
    <table class="ba-table">
      <thead><tr><th>Date</th><th>Team member</th><th>Clock in</th><th>Clock out</th><th>Visits</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r):
            $under = $r['clock_out_time'] && (int) $r['visits_logged'] < (int) $r['target_visits'];
            $tone = $r['status'] === 'leave' ? 'warn' : ($under ? 'danger' : 'ok');
            $lbl = $r['status'] === 'leave' ? 'On leave' : ($under ? 'Under target' : ucfirst($r['status']));
        ?>
          <tr>
            <td class="ba-tabular"><?= e($r['work_date']) ?></td>
            <td><strong><?= e($r['rep_name']) ?></strong></td>
            <td class="ba-tabular"><?= $r['clock_in_time'] ? e(date('H:i', strtotime($r['clock_in_time']))) : '—' ?></td>
            <td class="ba-tabular"><?= $r['clock_out_time'] ? e(date('H:i', strtotime($r['clock_out_time']))) : 'On duty' ?></td>
            <td class="ba-tabular"><?= (int) $r['visits_logged'] ?> / <?= (int) $r['target_visits'] ?></td>
            <td><?= ui_status_pill($tone, $lbl) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif;
ui_card_close(); ui_shell_end();
