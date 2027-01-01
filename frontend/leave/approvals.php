<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('leave');
if ($scope !== 'all') { http_response_code(403); exit('Only managers/admins can approve leave.'); }
$pdo = db();
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? null)) {
    $rid = (int) ($_POST['id'] ?? 0);
    $decision = ($_POST['decision'] ?? '') === 'approved' ? 'approved' : 'rejected';
    $comment = trim((string) ($_POST['review_comment'] ?? '')) ?: null;

    $stmt = $pdo->prepare("SELECT * FROM leave_requests WHERE id = ? AND status = 'pending' LIMIT 1");
    $stmt->execute([$rid]);
    $req = $stmt->fetch();
    if ($req) {
        $pdo->prepare('UPDATE leave_requests SET status = ?, reviewed_by = ?, reviewed_at = NOW(), review_comment = ? WHERE id = ?')
            ->execute([$decision, (int) $user['id'], $comment, $rid]);
        if ($decision === 'approved') {
            $yr = (int) date('Y', strtotime($req['start_date']));
            $col = match ($req['type']) {
                'annual' => 'annual_used',
                'sick' => 'sick_used',
                'compassionate' => 'compassionate_used',
                'maternity' => 'maternity_used',
                'paternity' => 'paternity_used',
                default => null,
            };
            if ($col) {
                $pdo->prepare("UPDATE leave_balances SET {$col} = {$col} + ? WHERE user_id = ? AND year = ?")
                    ->execute([(int) $req['days_requested'], (int) $req['user_id'], $yr]);
            }
            for ($d = new DateTimeImmutable($req['start_date']); $d <= new DateTimeImmutable($req['end_date']); $d = $d->modify('+1 day')) {
                if ((int) $d->format('N') < 6) {
                    $pdo->prepare("INSERT INTO attendance (user_id, work_date, status) VALUES (?, ?, 'leave') ON DUPLICATE KEY UPDATE status = 'leave'")
                        ->execute([(int) $req['user_id'], $d->format('Y-m-d')]);
                }
            }
        }
        $notice = "Request #{$rid} marked {$decision}.";
    }
}

$pending = $pdo->query("SELECT lr.*, u.name AS rep_name FROM leave_requests lr JOIN users u ON u.id = lr.user_id WHERE lr.status = 'pending' ORDER BY lr.created_at ASC")->fetchAll();

ui_shell_start(['title' => 'Leave Approvals', 'active' => 'leave', 'user' => $user]);
ui_page_header('Leave Approvals', 'Review pending employee leave requests.', 'BridgApp CRM / Leave / Approvals', ui_button_link('Back', '/leave/index.php', 'secondary', 'sm'));
if ($notice !== ''): ?><div style="margin-bottom:14px;padding:10px 14px;border-radius:12px;background:var(--ok-bg);color:var(--ok);"><?= e($notice) ?></div><?php endif;
ui_card_open('rise');
if (empty($pending)):
    echo ui_empty_state('No pending requests', 'All employee leave requests have been reviewed.');
else: ?>
  <div style="display:grid;gap:12px;">
    <?php foreach ($pending as $p): ?>
      <form method="post" class="ba-card" style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
        <div>
          <strong><?= e($p['rep_name']) ?></strong> · <?= e(ucfirst($p['type'])) ?> (<?= (int) $p['days_requested'] ?> working day<?= (int) $p['days_requested'] === 1 ? '' : 's' ?>)
          <div style="font-size:12.5px;color:var(--text-muted);"><?= e($p['start_date']) ?> → <?= e($p['end_date']) ?> · <?= e($p['reason']) ?></div>
        </div>
        <div style="display:flex;gap:8px;">
          <button name="decision" value="approved" class="ba-btn ba-btn--primary ba-btn--sm" type="submit">Approve</button>
          <button name="decision" value="rejected" class="ba-btn ba-btn--danger ba-btn--sm" type="submit">Reject</button>
        </div>
      </form>
    <?php endforeach; ?>
  </div>
<?php endif;
ui_card_close(); ui_shell_end();
