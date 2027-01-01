<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$admin, $scope] = require_module('users');
$pdo = db();
$territories = $pdo->query('SELECT id, name FROM territories ORDER BY name ASC')->fetchAll();

$error = '';
$form = ['name' => '', 'email' => '', 'phone' => '', 'role' => 'rep', 'territory_id' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security check expired. Refresh and try again.';
    } else {
        $form['name']         = trim((string) ($_POST['name'] ?? ''));
        $form['email']        = strtolower(trim((string) ($_POST['email'] ?? '')));
        $form['phone']        = trim((string) ($_POST['phone'] ?? ''));
        $form['role']         = in_array($_POST['role'] ?? 'rep', ['admin','manager','rep','stakeholder'], true) ? (string) $_POST['role'] : 'rep';
        $form['territory_id'] = trim((string) ($_POST['territory_id'] ?? ''));
        $password             = (string) ($_POST['password'] ?? '');

        if ($form['name'] === '' || !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
            $error = 'Provide a valid name and company email.';
        } elseif (strlen($password) < 8) {
            $error = 'Password must be at least 8 characters.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO users (name, email, phone, password_hash, role, territory_id, status)
                     VALUES (?, ?, ?, ?, ?, ?, \'active\')'
                );
                $tid = $form['territory_id'] !== '' ? (int) $form['territory_id'] : null;
                $stmt->execute([
                    $form['name'],
                    $form['email'],
                    $form['phone'] !== '' ? $form['phone'] : null,
                    password_hash($password, PASSWORD_DEFAULT),
                    $form['role'],
                    $tid,
                ]);
                $newId = (int) $pdo->lastInsertId();
                // Initialize leave balance for current year
                $bal = $pdo->prepare(
                    'INSERT IGNORE INTO leave_balances (user_id, year, annual_entitlement, sick_entitlement)
                     VALUES (?, ?, ?, ?)'
                );
                $bal->execute([
                    $newId,
                    (int) date('Y'),
                    (int) get_setting('annual_leave_days', '21'),
                    (int) get_setting('sick_leave_days', '14'),
                ]);
                audit_log((int) $admin['id'], 'user.create', 'users', $newId, null, [
                    'name' => $form['name'], 'email' => $form['email'], 'role' => $form['role'],
                ]);
                header('Location: /users/index.php');
                exit;
            } catch (PDOException $ex) {
                $error = str_contains($ex->getMessage(), 'Duplicate') ? 'A user with that email already exists.' : 'Could not create user.';
            }
        }
    }
}

ui_shell_start(['title' => 'New User', 'active' => 'users', 'user' => $admin]);
ui_page_header('New User', 'Create an Admin or Sales Representative account.', 'BridgApp CRM / Admin / Users / New', ui_button_link('Back', '/users/index.php', 'secondary', 'sm'));

ui_card_open('rise');
if ($error !== ''): ?>
  <div role="alert" style="margin-bottom:14px;padding:10px 12px;border-radius:12px;background:var(--danger-bg);color:var(--danger);font-size:13px;font-weight:500;"><?= e($error) ?></div>
<?php endif; ?>
<form method="post" style="display:grid;gap:14px;max-width:540px;">
  <?= csrf_field() ?>
  <div>
    <label class="ba-label" for="name">Full name</label>
    <input id="name" name="name" class="ba-input" style="width:100%;" value="<?= e($form['name']) ?>" required>
  </div>
  <div>
    <label class="ba-label" for="email">Work email</label>
    <input id="email" name="email" type="email" class="ba-input" style="width:100%;" value="<?= e($form['email']) ?>" required>
  </div>
  <div class="ba-grid-2">
    <div>
      <label class="ba-label" for="phone">Phone</label>
      <input id="phone" name="phone" class="ba-input" style="width:100%;" value="<?= e($form['phone']) ?>" placeholder="07XX XXX XXX">
    </div>
    <div>
      <label class="ba-label" for="role">Role</label>
      <select id="role" name="role" class="ba-select" style="width:100%;">
        <option value="rep"<?= $form['role'] === 'rep' ? ' selected' : '' ?>>Sales Rep</option>
        <option value="manager"<?= $form['role'] === 'manager' ? ' selected' : '' ?>>Manager</option>
        <option value="stakeholder"<?= $form['role'] === 'stakeholder' ? ' selected' : '' ?>>Stakeholder</option>
        <option value="admin"<?= $form['role'] === 'admin' ? ' selected' : '' ?>>Admin</option>
      </select>
    </div>
  </div>
  <div>
    <label class="ba-label" for="territory_id">Territory</label>
    <select id="territory_id" name="territory_id" class="ba-select" style="width:100%;">
      <option value="">Unassigned</option>
      <?php foreach ($territories as $t): ?>
        <option value="<?= (int) $t['id'] ?>"<?= $form['territory_id'] === (string) $t['id'] ? ' selected' : '' ?>><?= e($t['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div>
    <label class="ba-label" for="password">Initial password (min 8 chars)</label>
    <input id="password" name="password" type="password" class="ba-input" style="width:100%;" required minlength="8" autocomplete="new-password">
  </div>
  <div style="display:flex;gap:8px;margin-top:4px;">
    <?= ui_button('Create User', 'primary', 'md', 'submit', 'plus') ?>
    <?= ui_button_link('Cancel', '/users/index.php', 'ghost', 'md') ?>
  </div>
</form>
<?php
ui_card_close();
ui_shell_end();
