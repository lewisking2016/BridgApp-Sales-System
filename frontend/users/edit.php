<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$admin, $scope] = require_module('users');
$pdo = db();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$stmt = $pdo->prepare('SELECT id, name, email, phone, role, territory_id, status FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$user = $stmt->fetch();
if (!$user) {
    http_response_code(404);
    exit('User not found.');
}

$territories = $pdo->query('SELECT id, name FROM territories ORDER BY name ASC')->fetchAll();
$allModules = all_modules();
$error = '';
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security check expired.';
    } else {
        $action = (string) ($_POST['action'] ?? 'save_profile');
        if ($action === 'save_overrides') {
            $del = $pdo->prepare('DELETE FROM user_module_overrides WHERE user_id = ?');
            $del->execute([$id]);
            $ins = $pdo->prepare('INSERT INTO user_module_overrides (user_id, module_key, can_access, scope) VALUES (?, ?, ?, ?)');
            $posted = $_POST['override'] ?? [];
            foreach (array_keys($allModules) as $mKey) {
                if ($mKey === 'dashboard') continue;
                $val = (string) ($posted[$mKey] ?? 'inherit');
                if ($val === 'deny') {
                    $ins->execute([$id, $mKey, 0, 'own']);
                } elseif ($val === 'own') {
                    $ins->execute([$id, $mKey, 1, 'own']);
                } elseif ($val === 'all') {
                    $ins->execute([$id, $mKey, 1, 'all']);
                }
            }
            audit_log((int) $admin['id'], 'user.overrides.update', 'user_module_overrides', $id, null, ['user_id' => $id]);
            $notice = 'Per-user module overrides saved.';
        } else {
            $name   = trim((string) ($_POST['name'] ?? ''));
            $phone  = trim((string) ($_POST['phone'] ?? ''));
            $role   = in_array($_POST['role'] ?? 'rep', ['admin','manager','rep','stakeholder'], true) ? (string) $_POST['role'] : 'rep';
            $status = ($_POST['status'] ?? 'active') === 'suspended' ? 'suspended' : 'active';
            $tid    = ($_POST['territory_id'] ?? '') !== '' ? (int) $_POST['territory_id'] : null;
            $newPwd = (string) ($_POST['new_password'] ?? '');

            if ($name === '') {
                $error = 'Name is required.';
            } elseif ($id === (int) $admin['id'] && $status === 'suspended') {
                $error = 'You cannot suspend your own account.';
            } elseif ($newPwd !== '' && strlen($newPwd) < 8) {
                $error = 'New password must be at least 8 characters.';
            } else {
                $upd = $pdo->prepare('UPDATE users SET name = ?, phone = ?, role = ?, territory_id = ?, status = ? WHERE id = ?');
                $upd->execute([$name, $phone !== '' ? $phone : null, $role, $tid, $status, $id]);
                if ($newPwd !== '') {
                    $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($newPwd, PASSWORD_DEFAULT), $id]);
                }
                audit_log((int) $admin['id'], 'user.update', 'users', $id, $user, [
                    'name' => $name, 'role' => $role, 'territory_id' => $tid, 'status' => $status, 'password_reset' => $newPwd !== '',
                ]);
                header('Location: /users/index.php');
                exit;
            }
        }
    }
}

$overrides = [];
$ovStmt = $pdo->prepare('SELECT module_key, can_access, scope FROM user_module_overrides WHERE user_id = ?');
$ovStmt->execute([$id]);
foreach ($ovStmt->fetchAll() as $ov) {
    $overrides[$ov['module_key']] = !$ov['can_access'] ? 'deny' : $ov['scope'];
}

ui_shell_start(['title' => 'Edit User', 'active' => 'users', 'user' => $admin]);
ui_page_header('Edit User', $user['email'], 'BridgApp CRM / Users / Edit', ui_button_link('Back', '/users/index.php', 'secondary', 'sm'));

if ($notice !== ''): ?><div style="margin-bottom:14px;padding:10px 14px;border-radius:12px;background:var(--ok-bg);color:var(--ok);font-size:13.5px;"><?= e($notice) ?></div><?php endif;
if ($error !== ''): ?><div role="alert" style="margin-bottom:14px;padding:10px 14px;border-radius:12px;background:var(--danger-bg);color:var(--danger);font-size:13.5px;"><?= e($error) ?></div><?php endif; ?>

<div class="ba-grid-2 rise">
  <?php ui_card_open(); ?>
    <?php ui_card_head('Profile & Role', 'Update designation, territory, status, or reset password.'); ?>
    <form method="post" style="display:grid;gap:14px;">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int) $user['id'] ?>">
      <input type="hidden" name="action" value="save_profile">
      <div>
        <label class="ba-label" for="name">Name</label>
        <input id="name" name="name" class="ba-input" style="width:100%;" value="<?= e($user['name']) ?>" required>
      </div>
      <div class="ba-grid-2">
        <div>
          <label class="ba-label" for="phone">Phone</label>
          <input id="phone" name="phone" class="ba-input" style="width:100%;" value="<?= e($user['phone'] ?? '') ?>">
        </div>
        <div>
          <label class="ba-label" for="role">Role</label>
          <select id="role" name="role" class="ba-select" style="width:100%;">
            <option value="rep"<?= $user['role'] === 'rep' ? ' selected' : '' ?>>Sales Rep</option>
            <option value="manager"<?= $user['role'] === 'manager' ? ' selected' : '' ?>>Manager</option>
            <option value="stakeholder"<?= $user['role'] === 'stakeholder' ? ' selected' : '' ?>>Stakeholder</option>
            <option value="admin"<?= $user['role'] === 'admin' ? ' selected' : '' ?>>Admin</option>
          </select>
        </div>
      </div>
      <div class="ba-grid-2">
        <div>
          <label class="ba-label" for="territory_id">Territory</label>
          <select id="territory_id" name="territory_id" class="ba-select" style="width:100%;">
            <option value="">Unassigned</option>
            <?php foreach ($territories as $t): ?>
              <option value="<?= (int) $t['id'] ?>"<?= (int) ($user['territory_id'] ?? 0) === (int) $t['id'] ? ' selected' : '' ?>><?= e($t['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="ba-label" for="status">Status</label>
          <select id="status" name="status" class="ba-select" style="width:100%;">
            <option value="active"<?= $user['status'] === 'active' ? ' selected' : '' ?>>Active</option>
            <option value="suspended"<?= $user['status'] === 'suspended' ? ' selected' : '' ?>>Suspended</option>
          </select>
        </div>
      </div>
      <div>
        <label class="ba-label" for="new_password">Reset password (leave blank to keep current)</label>
        <input id="new_password" name="new_password" type="password" class="ba-input" style="width:100%;" minlength="8" autocomplete="new-password">
      </div>
      <div style="display:flex;gap:8px;margin-top:4px;">
        <?= ui_button('Save Changes', 'primary', 'md', 'submit', 'check') ?>
        <?= ui_button_link('Cancel', '/users/index.php', 'ghost', 'md') ?>
      </div>
    </form>
  <?php ui_card_close(); ?>

  <?php ui_card_open(); ?>
    <?php ui_card_head('Per-user module overrides', $user['role'] === 'admin' ? 'Admin automatically has full access to every module.' : 'Grant or restrict specific modules just for this user.'); ?>
    <?php if ($user['role'] === 'admin'): ?>
      <?= ui_empty_state('Full access enabled', 'Users with the Admin role automatically see all 14 modules with All scope.') ?>
    <?php else: ?>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $user['id'] ?>">
        <input type="hidden" name="action" value="save_overrides">
        <div class="ba-table-wrap">
          <table class="ba-table">
            <thead><tr><th>Module</th><th>Access override</th></tr></thead>
            <tbody>
              <?php foreach ($allModules as $mKey => $mMeta):
                  if ($mKey === 'dashboard') continue;
                  $cur = $overrides[$mKey] ?? 'inherit';
              ?>
                <tr>
                  <td><strong><?= e($mMeta['label']) ?></strong><div style="font-size:11px;color:var(--text-muted);"><?= e($mMeta['group']) ?></div></td>
                  <td>
                    <select name="override[<?= e($mKey) ?>]" class="ba-select" style="min-height:34px;padding:2px 8px;font-size:12.5px;width:100%;">
                      <option value="inherit"<?= $cur === 'inherit' ? ' selected' : '' ?>>Inherit from role</option>
                      <option value="own"<?= $cur === 'own' ? ' selected' : '' ?>>Allow (Own records)</option>
                      <option value="all"<?= $cur === 'all' ? ' selected' : '' ?>>Allow (All records)</option>
                      <option value="deny"<?= $cur === 'deny' ? ' selected' : '' ?>>Deny access</option>
                    </select>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div style="margin-top:12px;"><?= ui_button('Save Overrides', 'primary', 'md', 'submit', 'shield') ?></div>
      </form>
    <?php endif; ?>
  <?php ui_card_close(); ?>
</div>
<?php ui_shell_end(); ?>
