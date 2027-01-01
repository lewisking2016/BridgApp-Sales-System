<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$admin, $scope] = require_module('users');
$users = db()->query(
    "SELECT u.id, u.name, u.email, u.phone, u.role, u.status, u.created_at, t.name AS territory_name
     FROM users u
     LEFT JOIN territories t ON t.id = u.territory_id
     ORDER BY u.role ASC, u.name ASC"
)->fetchAll();

ui_shell_start([
    'title'  => 'Users & Roles',
    'active' => 'users',
    'user'   => $admin,
]);

ui_page_header(
    'Users & Roles',
    'Manage Admin and Sales Representative accounts and territory assignments.',
    'BridgApp CRM / Admin / Users',
    ui_button_link('New User', '/users/create.php', 'primary', 'md', 'plus')
);

ui_card_open('rise');
ui_card_head('Team directory', count($users) . ' account' . (count($users) === 1 ? '' : 's'));
if (empty($users)):
    echo ui_empty_state('No users yet', 'Create your first sales representative account.', ui_button_link('Create User', '/users/create.php', 'primary', 'sm', 'plus'));
else: ?>
  <div class="ba-table-wrap">
    <table class="ba-table">
      <thead>
        <tr>
          <th>Name</th>
          <th>Email</th>
          <th>Role</th>
          <th>Territory</th>
          <th>Status</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($users as $u): ?>
          <tr>
            <td><strong><?= e($u['name']) ?></strong><?= $u['phone'] ? '<div style="font-size:12px;color:var(--text-muted);">' . e($u['phone']) . '</div>' : '' ?></td>
            <td><?= e($u['email']) ?></td>
            <td><?= e($u['role'] === 'admin' ? 'Admin' : 'Sales Rep') ?></td>
            <td><?= e($u['territory_name'] ?? '—') ?></td>
            <td><?= ui_status_pill($u['status'] === 'active' ? 'ok' : 'danger', ucfirst($u['status'])) ?></td>
            <td><?= ui_button_link('Edit', '/users/edit.php?id=' . (int) $u['id'], 'secondary', 'sm') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif;
ui_card_close();
ui_shell_end();
