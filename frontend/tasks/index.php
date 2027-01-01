<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('tasks');
$pdo = db();
$uid = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? null)) {
    $tid = (int) ($_POST['task_id'] ?? 0);
    $sql = $scope === 'all' ? "UPDATE tasks SET status = 'done' WHERE id = ?" : "UPDATE tasks SET status = 'done' WHERE id = ? AND user_id = ?";
    $params = $scope === 'all' ? [$tid] : [$tid, $uid];
    $pdo->prepare($sql)->execute($params);
}

$sql = "SELECT t.*, u.name AS owner_name FROM tasks t JOIN users u ON u.id = t.user_id";
$params = [];
if ($scope !== 'all') { $sql .= ' WHERE t.user_id = ?'; $params[] = $uid; }
$sql .= " ORDER BY t.status ASC, t.due_date ASC LIMIT 150";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$tasks = $stmt->fetchAll();

ui_shell_start(['title' => 'Tasks', 'active' => 'tasks', 'user' => $user]);
$btn = $scope === 'all' ? ui_button_link('Assign Task', '/tasks/create.php', 'primary', 'md', 'plus') : '';
ui_page_header('Tasks', 'Daily and assigned work items.', 'BridgApp CRM / Tasks', $btn);
ui_card_open('rise');
if (empty($tasks)):
    echo ui_empty_state('No tasks yet', 'Assigned tasks will appear here.');
else: ?>
  <div class="ba-table-wrap">
    <table class="ba-table">
      <thead><tr><th>Task</th><?php if ($scope === 'all'): ?><th>Assigned To</th><?php endif; ?><th>Due</th><th>Status</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($tasks as $t): ?>
          <tr>
            <td><strong><?= e($t['title']) ?></strong><?= $t['description'] ? '<div style="font-size:12px;color:var(--text-muted);">' . e($t['description']) . '</div>' : '' ?></td>
            <?php if ($scope === 'all'): ?><td><?= e($t['owner_name']) ?></td><?php endif; ?>
            <td class="ba-tabular"><?= e($t['due_date']) ?></td>
            <td><?= ui_status_pill($t['status'] === 'done' ? 'ok' : 'warn', ucfirst($t['status'])) ?></td>
            <td style="text-align:right;">
              <?php if ($t['status'] === 'open'): ?>
                <form method="post" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="task_id" value="<?= (int) $t['id'] ?>"><button class="ba-btn ba-btn--secondary ba-btn--sm" type="submit">Mark done</button></form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif;
ui_card_close(); ui_shell_end();
