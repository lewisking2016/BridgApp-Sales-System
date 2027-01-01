<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('visits');
$pdo = db();
$uid = (int) $user['id'];

$where = $scope === 'all' ? '' : 'WHERE v.user_id = ?';
$params = $scope === 'all' ? [] : [$uid];
$stmt = $pdo->prepare(
    "SELECT v.*, u.name AS rep_name
     FROM visits v
     JOIN users u ON u.id = v.user_id
     {$where}
     ORDER BY v.check_in_time DESC
     LIMIT 150"
);
$stmt->execute($params);
$visits = $stmt->fetchAll();

ui_shell_start(['title' => 'Field Visits', 'active' => 'visits', 'user' => $user]);
ui_page_header(
    'Field Visits',
    $scope === 'all' ? 'All shop visits with GPS verification and duration.' : 'Your recorded shop visits.',
    'BridgApp CRM / Visits',
    ui_button_link('Log Visit', '/visits/create.php', 'primary', 'md', 'plus')
);

ui_card_open('rise');
if (empty($visits)):
    echo ui_empty_state('No visits recorded yet', 'Clock in first, then log your shop visits with GPS proof.', ui_button_link('Log Visit', '/visits/create.php', 'primary', 'sm', 'visit'));
else: ?>
  <div class="ba-table-wrap">
    <table class="ba-table">
      <thead>
        <tr>
          <th>Business</th>
          <?php if ($scope === 'all'): ?><th>Rep</th><?php endif; ?>
          <th>Check-in</th>
          <th>Shift</th>
          <th>Duration</th>
          <th>GPS Proof</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($visits as $v):
            $tone = $v['geofence_status'] === 'verified' ? 'ok' : ($v['geofence_status'] === 'unverified' ? 'warn' : 'neutral');
            $lbl  = $v['geofence_status'] === 'verified' ? 'Verified' : ($v['geofence_status'] === 'unverified' ? 'Unverified (' . (int) $v['distance_metres'] . 'm)' : 'No location');
            $vs = $v['shift_state'] ?? 'on_duty';
            $vsTone = $vs === 'on_duty' ? 'ok' : ($vs === 'after_clock_out' ? 'warn' : 'danger');
            $vsLabel = match ($vs) { 'after_clock_out' => 'After clock-out', 'before_clock_in' => 'Before clock-in', default => 'On shift' };
        ?>
          <tr>
            <td><strong><?= e($v['business_name']) ?></strong></td>
            <?php if ($scope === 'all'): ?><td><?= e($v['rep_name']) ?></td><?php endif; ?>
            <td class="ba-tabular"><?= e(date('j M H:i', strtotime($v['check_in_time']))) ?></td>
            <td><?= ui_status_pill($vsTone, $vsLabel) ?></td>
            <td class="ba-tabular"><?= $v['duration_minutes'] !== null ? (int) $v['duration_minutes'] . ' min' : 'Open' ?></td>
            <td><?= ui_status_pill($tone, $lbl) ?></td>
            <td style="text-align:right;"><?= ui_button_link('View', '/visits/view.php?id=' . (int) $v['id'], 'secondary', 'sm') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif;
ui_card_close();
ui_shell_end();
