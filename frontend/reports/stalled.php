<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/mailer.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('reports');
$pdo = db();
$uid = (int) $user['id'];
$days = max(1, (int) get_setting('stale_lead_days', '14'));
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $scope === 'all' && verify_csrf($_POST['csrf_token'] ?? null)) {
    $leadId = (int) ($_POST['lead_id'] ?? 0);
    $st = $pdo->prepare("SELECT l.business_name, l.status, u.id AS rep_id, u.name AS rep_name, u.email AS rep_email FROM leads l JOIN users u ON u.id = l.assigned_to WHERE l.id = ? LIMIT 1");
    $st->execute([$leadId]);
    $row = $st->fetch();
    if ($row && queue_email($row['rep_email'], (int) $row['rep_id'], "Follow up needed: {$row['business_name']}", "Hi {$row['rep_name']}, {$row['business_name']} has had no activity for over {$days} days (stage: {$row['status']}). Please log a call or visit today.", 'rep_stale_leads', 'leads', $leadId)) {
        $notice = "Queued follow-up nudge email to {$row['rep_name']}.";
    }
}

$sql = "SELECT l.id, l.business_name, l.status, l.estimated_value_cents, l.updated_at, u.name AS owner_name,
               DATEDIFF(NOW(), l.updated_at) AS days_idle
        FROM leads l JOIN users u ON u.id = l.assigned_to
        WHERE l.status NOT IN ('won','lost') AND l.updated_at < (NOW() - INTERVAL {$days} DAY)"
     . ($scope === 'all' ? '' : ' AND l.assigned_to = ?')
     . ' ORDER BY l.updated_at ASC LIMIT 150';
$stmt = $pdo->prepare($sql);
$stmt->execute($scope === 'all' ? [] : [$uid]);
$stalled = $stmt->fetchAll();

ui_shell_start(['title' => 'Stalled Deals', 'active' => 'reports', 'user' => $user]);
ui_page_header('Stalled Deals', "Open opportunities with no activity for {$days}+ days.", 'BridgApp CRM / Reports / Stalled', ui_button_link('Back', '/reports/index.php', 'secondary', 'sm'));
if ($notice !== ''): ?><div style="margin-bottom:14px;padding:10px 14px;border-radius:12px;background:var(--ok-bg);color:var(--ok);"><?= e($notice) ?></div><?php endif;
ui_card_open('rise');
if (empty($stalled)):
    echo ui_empty_state('No stalled deals', "Every open opportunity has been touched within the last {$days} days.");
else: ?>
  <div class="ba-table-wrap">
    <table class="ba-table">
      <thead><tr><th>Business</th><th>Stage</th><th>Idle</th><th>Value</th><?php if ($scope === 'all'): ?><th>Owner</th><?php endif; ?><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($stalled as $s): ?>
          <tr>
            <td><strong><a href="/leads/view.php?id=<?= (int) $s['id'] ?>" style="color:var(--ink-950);"><?= e($s['business_name']) ?></a></strong></td>
            <td><?= e(ucwords(str_replace('_', ' ', $s['status']))) ?></td>
            <td><?= ui_status_pill('danger', (int) $s['days_idle'] . 'd idle') ?></td>
            <td class="ba-tabular"><?= $s['estimated_value_cents'] !== null ? e(format_kes_cents((int) $s['estimated_value_cents'])) : '—' ?></td>
            <?php if ($scope === 'all'): ?><td><?= e($s['owner_name']) ?></td><?php endif; ?>
            <td style="text-align:right;white-space:nowrap;">
              <?= ui_button_link('Open', '/leads/view.php?id=' . (int) $s['id'], 'secondary', 'sm') ?>
              <?php if ($scope === 'all'): ?>
                <form method="post" style="display:inline;">
                  <?= csrf_field() ?><input type="hidden" name="lead_id" value="<?= (int) $s['id'] ?>">
                  <button type="submit" class="ba-btn ba-btn--primary ba-btn--sm">Nudge Rep</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif;
ui_card_close(); ui_shell_end(); ?>
