<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$user, $scope] = require_module('tasks');
if ($scope !== 'all') { http_response_code(403); exit('Only admins/managers can assign tasks.'); }
$pdo = db();
$reps = $pdo->query("SELECT id, name FROM users WHERE status = 'active' ORDER BY name ASC")->fetchAll();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security check expired.';
    } else {
        $title = trim((string) ($_POST['title'] ?? ''));
        $desc = trim((string) ($_POST['description'] ?? '')) ?: null;
        $due = trim((string) ($_POST['due_date'] ?? date('Y-m-d')));
        $targetUser = (string) ($_POST['user_id'] ?? '');
        if ($title === '') {
            $error = 'Task title is required.';
        } else {
            $ins = $pdo->prepare("INSERT INTO tasks (user_id, title, description, due_date, status, created_by) VALUES (?, ?, ?, ?, 'open', ?)");
            if ($targetUser === 'all') {
                foreach ($reps as $r) {
                    if ($r['id'] != $user['id']) $ins->execute([(int) $r['id'], $title, $desc, $due, (int) $user['id']]);
                }
            } else {
                $ins->execute([(int) $targetUser, $title, $desc, $due, (int) $user['id']]);
            }
            header('Location: /tasks/index.php');
            exit;
        }
    }
}

ui_shell_start(['title' => 'Assign Task', 'active' => 'tasks', 'user' => $user]);
ui_page_header('Assign Task', 'Assign to one team member or everyone.', 'BridgApp CRM / Tasks / New', ui_button_link('Back', '/tasks/index.php', 'secondary', 'sm'));
ui_card_open('rise');
if ($error !== ''): ?><div role="alert" style="margin-bottom:12px;padding:10px;border-radius:12px;background:var(--danger-bg);color:var(--danger);"><?= e($error) ?></div><?php endif; ?>
<form method="post" style="display:grid;gap:14px;max-width:520px;">
  <?= csrf_field() ?>
  <div><label class="ba-label" for="user_id">Assign to</label><select id="user_id" name="user_id" class="ba-select" style="width:100%;"><option value="all">All active team members</option><?php foreach ($reps as $r): ?><option value="<?= (int) $r['id'] ?>"><?= e($r['name']) ?></option><?php endforeach; ?></select></div>
  <div><label class="ba-label" for="title">Title *</label><input id="title" name="title" class="ba-input" style="width:100%;" required></div>
  <div><label class="ba-label" for="due_date">Due date</label><input id="due_date" name="due_date" type="date" class="ba-input" style="width:100%;" value="<?= e(date('Y-m-d')) ?>" required></div>
  <div><label class="ba-label" for="description">Description</label><textarea id="description" name="description" rows="3" class="ba-input" style="width:100%;"></textarea></div>
  <div><?= ui_button('Assign Task', 'primary', 'md', 'submit', 'plus') ?></div>
</form>
<?php ui_card_close(); ui_shell_end(); ?>
