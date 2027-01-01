<?php
declare(strict_types=1);

require_once __DIR__ . '/../backend/app/auth.php';
require_once __DIR__ . '/../backend/app/permissions.php';
require_once __DIR__ . '/../backend/app/ui.php';

$user = require_login();
$pdo = db();
$uid = (int) $user['id'];
$q = trim((string) ($_GET['q'] ?? ''));
$results = ['leads' => [], 'accounts' => [], 'visits' => [], 'calls' => [], 'tasks' => []];

if (strlen($q) >= 2) {
    $like = '%' . $q . '%';

    if (user_can($user, 'leads')) {
        $sc = user_scope($user, 'leads');
        $st = $pdo->prepare('SELECT id, business_name, phone, status FROM leads WHERE (business_name LIKE ? OR contact_person LIKE ? OR phone LIKE ? OR location_text LIKE ?)' . ($sc === 'all' ? '' : ' AND assigned_to = ?') . ' LIMIT 15');
        $st->execute($sc === 'all' ? [$like, $like, $like, $like] : [$like, $like, $like, $like, $uid]);
        $results['leads'] = $st->fetchAll();
    }
    if (user_can($user, 'accounts')) {
        $sc = user_scope($user, 'accounts');
        $st = $pdo->prepare('SELECT id, business_name, plan, status FROM accounts WHERE (business_name LIKE ? OR contact_person LIKE ? OR phone LIKE ?)' . ($sc === 'all' ? '' : ' AND assigned_to = ?') . ' LIMIT 15');
        $st->execute($sc === 'all' ? [$like, $like, $like] : [$like, $like, $like, $uid]);
        $results['accounts'] = $st->fetchAll();
    }
    if (user_can($user, 'visits')) {
        $sc = user_scope($user, 'visits');
        $st = $pdo->prepare('SELECT id, business_name, check_in_time, geofence_status FROM visits WHERE (business_name LIKE ? OR notes LIKE ?)' . ($sc === 'all' ? '' : ' AND user_id = ?') . ' ORDER BY check_in_time DESC LIMIT 10');
        $st->execute($sc === 'all' ? [$like, $like] : [$like, $like, $uid]);
        $results['visits'] = $st->fetchAll();
    }
    if (user_can($user, 'calls')) {
        $sc = user_scope($user, 'calls');
        $st = $pdo->prepare('SELECT id, phone_number, outcome, call_time FROM calls WHERE (phone_number LIKE ? OR notes LIKE ?)' . ($sc === 'all' ? '' : ' AND user_id = ?') . ' ORDER BY call_time DESC LIMIT 10');
        $st->execute($sc === 'all' ? [$like, $like] : [$like, $like, $uid]);
        $results['calls'] = $st->fetchAll();
    }
    if (user_can($user, 'tasks')) {
        $sc = user_scope($user, 'tasks');
        $st = $pdo->prepare('SELECT id, title, due_date, status FROM tasks WHERE (title LIKE ? OR description LIKE ?)' . ($sc === 'all' ? '' : ' AND user_id = ?') . ' LIMIT 10');
        $st->execute($sc === 'all' ? [$like, $like] : [$like, $like, $uid]);
        $results['tasks'] = $st->fetchAll();
    }
}

$total = array_sum(array_map('count', $results));

ui_shell_start(['title' => 'Global Search', 'active' => 'dashboard', 'user' => $user]);
ui_page_header('Global Search', $q !== '' ? "{$total} result(s) for \"{$q}\"" : 'Search across leads, accounts, visits, calls, and tasks.', 'BridgApp CRM / Search');
?>
<section class="ba-card rise" style="margin-bottom:16px;">
  <form method="get" style="display:flex;gap:8px;flex-wrap:wrap;">
    <input type="search" name="q" class="ba-input" style="flex:1;min-width:220px;" placeholder="Type shop name, phone, landmark, or task…" value="<?= e($q) ?>" autofocus required minlength="2">
    <?= ui_button('Search', 'primary', 'md', 'submit') ?>
  </form>
</section>

<?php if ($q !== '' && $total === 0): ?>
  <?php ui_card_open('rise'); echo ui_empty_state('No matching records', 'Try a shorter name or phone number.'); ui_card_close(); ?>
<?php elseif ($total > 0): ?>
  <div style="display:grid;gap:14px;" class="rise">
    <?php if (!empty($results['leads'])): ui_card_open(); ui_card_head('Leads', count($results['leads']) . ' match(es)'); ?>
      <div class="ba-table-wrap"><table class="ba-table"><tbody>
        <?php foreach ($results['leads'] as $l): ?>
          <tr><td><a href="/leads/view.php?id=<?= (int) $l['id'] ?>"><strong><?= e($l['business_name']) ?></strong></a><div style="font-size:12px;color:var(--text-muted);"><?= e($l['phone'] ?? '') ?></div></td><td><?= e(ucwords(str_replace('_', ' ', $l['status']))) ?></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
    <?php ui_card_close(); endif; ?>

    <?php if (!empty($results['accounts'])): ui_card_open(); ui_card_head('Active Accounts', count($results['accounts']) . ' match(es)'); ?>
      <div class="ba-table-wrap"><table class="ba-table"><tbody>
        <?php foreach ($results['accounts'] as $a): ?>
          <tr><td><a href="/accounts/view.php?id=<?= (int) $a['id'] ?>"><strong><?= e($a['business_name']) ?></strong></a></td><td><?= e(ucfirst($a['plan'])) ?> · <?= e(ucwords(str_replace('_', ' ', $a['status']))) ?></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
    <?php ui_card_close(); endif; ?>

    <?php if (!empty($results['visits'])): ui_card_open(); ui_card_head('Visits', count($results['visits']) . ' match(es)'); ?>
      <div class="ba-table-wrap"><table class="ba-table"><tbody>
        <?php foreach ($results['visits'] as $v): ?>
          <tr><td><a href="/visits/view.php?id=<?= (int) $v['id'] ?>"><strong><?= e($v['business_name']) ?></strong></a></td><td class="ba-tabular"><?= e(date('j M H:i', strtotime($v['check_in_time']))) ?></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
    <?php ui_card_close(); endif; ?>

    <?php if (!empty($results['calls'])): ui_card_open(); ui_card_head('Calls', count($results['calls']) . ' match(es)'); ?>
      <div class="ba-table-wrap"><table class="ba-table"><tbody>
        <?php foreach ($results['calls'] as $c): ?>
          <tr><td><strong><?= e($c['phone_number']) ?></strong> · <?= e(ucwords(str_replace('_', ' ', $c['outcome']))) ?></td><td class="ba-tabular"><?= e(date('j M H:i', strtotime($c['call_time']))) ?></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
    <?php ui_card_close(); endif; ?>

    <?php if (!empty($results['tasks'])): ui_card_open(); ui_card_head('Tasks', count($results['tasks']) . ' match(es)'); ?>
      <div class="ba-table-wrap"><table class="ba-table"><tbody>
        <?php foreach ($results['tasks'] as $t): ?>
          <tr><td><a href="/tasks/index.php"><strong><?= e($t['title']) ?></strong></a></td><td class="ba-tabular"><?= e($t['due_date']) ?> · <?= e(ucfirst($t['status'])) ?></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
    <?php ui_card_close(); endif; ?>
  </div>
<?php endif;
ui_shell_end(); ?>
