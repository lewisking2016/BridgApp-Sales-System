<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('integrity');
$pdo = db();
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? null)) {
    $fid = (int) ($_POST['flag_id'] ?? 0);
    $status = ($_POST['status'] ?? '') === 'dismissed' ? 'dismissed' : 'resolved';
    $note = trim((string) ($_POST['resolution_note'] ?? '')) ?: null;
    $pdo->prepare('UPDATE integrity_flags SET status = ?, reviewed_by = ?, reviewed_at = NOW(), resolution_note = ? WHERE id = ?')
        ->execute([$status, (int) $user['id'], $note, $fid]);
    $notice = "Flag #{$fid} marked {$status}.";
}

$flags = $pdo->query(
    "SELECT f.*, u.name AS rep_name
     FROM integrity_flags f
     JOIN users u ON u.id = f.user_id
     ORDER BY FIELD(f.status, 'open', 'resolved', 'dismissed'), f.created_at DESC
     LIMIT 150"
)->fetchAll();

ui_shell_start(['title' => 'Integrity & Diligence', 'active' => 'integrity', 'user' => $user]);
ui_page_header('Integrity & Diligence', 'Review unverified GPS visits, short durations, and anomalies.', 'BridgApp CRM / Integrity');
if ($notice !== ''): ?><div style="margin-bottom:14px;padding:10px 14px;border-radius:12px;background:var(--ok-bg);color:var(--ok);"><?= e($notice) ?></div><?php endif;
ui_card_open('rise');
if (empty($flags)):
    echo ui_empty_state('No integrity flags', 'All recorded field activity currently looks verified.');
else: ?>
  <div class="ba-table-wrap">
    <table class="ba-table">
      <thead><tr><th>Rep</th><th>Flag</th><th>Details</th><th>Severity</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($flags as $f): ?>
          <tr>
            <td><strong><?= e($f['rep_name']) ?></strong></td>
            <td><?= e(ucwords(str_replace('_', ' ', $f['flag_type']))) ?></td>
            <td style="font-size:12.5px;color:var(--text-muted);"><?= e($f['details'] ?? '') ?></td>
            <td><?= ui_status_pill($f['severity'] === 'red' ? 'danger' : 'warn', ucfirst($f['severity'])) ?></td>
            <td><?= e(ucfirst($f['status'])) ?></td>
            <td>
              <?php if ($f['status'] === 'open'): ?>
                <form method="post" style="display:grid;gap:6px;min-width:190px;">
                  <?= csrf_field() ?><input type="hidden" name="flag_id" value="<?= (int) $f['id'] ?>">
                  <input type="text" name="resolution_note" class="ba-input" style="min-height:32px;padding:4px 8px;font-size:12px;" placeholder="Resolution note…">
                  <div style="display:flex;gap:6px;">
                    <button name="status" value="resolved" class="ba-btn ba-btn--primary ba-btn--sm" type="submit">Resolve</button>
                    <button name="status" value="dismissed" class="ba-btn ba-btn--secondary ba-btn--sm" type="submit">Dismiss</button>
                  </div>
                </form>
              <?php else: ?><span style="font-size:12px;color:var(--text-muted);"><?= e($f['resolution_note'] ?? '—') ?></span><?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif;
ui_card_close(); ui_shell_end();
