<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('attendance');
$pdo = db();
$uid = (int) $user['id'];

$sql = 'SELECT a.*, u.name AS rep_name FROM attendance a JOIN users u ON u.id = a.user_id';
$params = [];
if ($scope !== 'all') { $sql .= ' WHERE a.user_id = ?'; $params[] = $uid; }
$sql .= ' ORDER BY a.work_date DESC LIMIT 180';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

ui_shell_start(['title' => 'Attendance History', 'active' => 'attendance', 'user' => $user]);
ui_page_header('Attendance History', 'Past shifts, hours worked, and visits vs target.', 'BridgApp CRM / Attendance / History', ui_button_link('Today', '/attendance/clock.php', 'secondary', 'sm'));
ui_card_open('rise');
if (empty($rows)):
    echo ui_empty_state('No shift history yet', 'Completed and active shifts will appear here.');
else: ?>
  <div class="ba-table-wrap">
    <table class="ba-table">
      <thead><tr><th>Date</th><?php if ($scope === 'all'): ?><th>Member</th><?php endif; ?><th>In</th><th>Out</th><th>Hours</th><th>Visits</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r):
            $hours = '—';
            if ($r['clock_in_time'] && $r['clock_out_time']) {
                $mins = max(0, (int) round((strtotime($r['clock_out_time']) - strtotime($r['clock_in_time'])) / 60));
                $hours = sprintf('%dh %02dm', intdiv($mins, 60), $mins % 60);
            }
            $tone = $r['status'] === 'leave' ? 'warn' : ($r['status'] === 'absent' ? 'danger' : 'ok');
        ?>
          <tr>
            <td class="ba-tabular"><?= e($r['work_date']) ?></td>
            <?php if ($scope === 'all'): ?><td><strong><?= e($r['rep_name']) ?></strong></td><?php endif; ?>
            <td class="ba-tabular"><?= $r['clock_in_time'] ? e(date('H:i', strtotime($r['clock_in_time']))) : '—' ?></td>
            <td class="ba-tabular"><?= $r['clock_out_time'] ? e(date('H:i', strtotime($r['clock_out_time']))) : '—' ?></td>
            <td class="ba-tabular"><?= e($hours) ?></td>
            <td class="ba-tabular"><?= (int) $r['visits_logged'] ?> / <?= (int) $r['target_visits'] ?></td>
            <td><?= ui_status_pill($tone, ucfirst($r['status'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif;
ui_card_close(); ui_shell_end();
