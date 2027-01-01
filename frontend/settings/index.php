<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/app/permissions.php';
require_once __DIR__ . '/../../backend/app/ui.php';

[$admin, $scope] = require_module('settings');
$pdo = db();
$notice = '';
$error = '';

$settingKeys = [
    'minutes_per_visit'          => 'Minutes per visit',
    'travel_minutes_per_visit'   => 'Travel minutes per visit',
    'break_minutes'              => 'Daily break minutes',
    'geofence_radius_metres'     => 'Geofence radius (metres)',
    'min_visit_duration_minutes' => 'Min visit duration (minutes)',
    'annual_leave_days'          => 'Annual leave days',
    'sick_leave_days'            => 'Sick leave days',
    'stale_lead_days'            => 'Stale lead threshold (days)',
    'email_daily_cap'            => 'Email daily cap',
    'email_from_address'         => 'From email address',
    'email_from_name'            => 'From display name',
    'email_reply_to'             => 'Reply-to email',
    'daily_digest_time'          => 'Daily rep digest time (EAT, HH:MM)',
    'manager_summary_time'       => 'Manager daily summary time (EAT, HH:MM)',
    'followup_reminder_time'     => 'Follow-up reminder time (EAT, HH:MM)',
    'clockin_reminder_time'      => 'Clock-in reminder time (EAT, HH:MM)',
    'weekly_report_time'         => 'Weekly report time (EAT, HH:MM)',
    'clock_in_cutoff_time'       => 'Clock-in cutoff time (EAT, HH:MM)',
    'auto_clockout_time'         => 'Auto clock-out time (EAT, HH:MM)',
    'min_daily_hours'            => 'Minimum daily working hours',
    'inbound_webhook_secret'     => 'Inbound web-to-lead HMAC secret (optional)',
    'google_maps_api_key'        => 'Google Maps API Key (HTTP-referrer restricted)',
];

$allModules = all_modules();
$editableRoles = ['manager' => 'Manager', 'rep' => 'Sales Rep', 'stakeholder' => 'Stakeholder'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security check expired. Refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'save_settings') {
            foreach ($settingKeys as $key => $label) {
                if (isset($_POST[$key])) set_setting($key, trim((string) $_POST[$key]));
            }
            audit_log((int) $admin['id'], 'settings.update', 'settings', null, null, ['keys' => array_keys($settingKeys)]);
            $notice = 'Settings saved.';
        } elseif ($action === 'save_permissions') {
            $up = $pdo->prepare(
                'INSERT INTO role_module_permissions (role, module_key, can_access, scope)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE can_access = VALUES(can_access), scope = VALUES(scope)'
            );
            foreach (array_keys($editableRoles) as $rKey) {
                foreach (array_keys($allModules) as $mKey) {
                    if ($mKey === 'dashboard') { $up->execute([$rKey, $mKey, 1, $rKey === 'rep' ? 'own' : 'all']); continue; }
                    $granted = !empty($_POST['perm'][$rKey][$mKey]) ? 1 : 0;
                    $mScope  = (($_POST['scope'][$rKey][$mKey] ?? 'own') === 'all') ? 'all' : 'own';
                    $up->execute([$rKey, $mKey, $granted, $mScope]);
                }
            }
            audit_log((int) $admin['id'], 'permissions.update', 'role_module_permissions', null, null, ['roles' => array_keys($editableRoles)]);
            $notice = 'Role module permissions updated.';
        } elseif ($action === 'add_territory') {
            $name = trim((string) ($_POST['t_name'] ?? ''));
            $target = max(1, (int) ($_POST['t_target'] ?? 15));
            $areas = trim((string) ($_POST['t_areas'] ?? ''));
            $lat = trim((string) ($_POST['t_lat'] ?? '')) !== '' ? (float) $_POST['t_lat'] : null;
            $lng = trim((string) ($_POST['t_lng'] ?? '')) !== '' ? (float) $_POST['t_lng'] : null;
            $radius = max(100, (int) ($_POST['t_radius'] ?? 2500));
            if ($name === '') {
                $error = 'Territory name is required.';
            } else {
                try {
                    $pdo->prepare('INSERT INTO territories (name, daily_visit_target, areas, center_lat, center_lng, radius_metres) VALUES (?, ?, ?, ?, ?, ?)')
                        ->execute([$name, $target, $areas !== '' ? $areas : null, $lat, $lng, $radius]);
                    $notice = 'Territory added.';
                } catch (PDOException) {
                    $error = 'A territory with that name already exists.';
                }
            }
        }
    }
}

$permMatrix = [];
foreach ($pdo->query('SELECT role, module_key, can_access, scope FROM role_module_permissions')->fetchAll() as $row) {
    $permMatrix[$row['role']][$row['module_key']] = ['can_access' => (bool) $row['can_access'], 'scope' => $row['scope']];
}
$mapsKey = google_maps_api_key();
$territories = $pdo->query('SELECT * FROM territories ORDER BY name ASC')->fetchAll();

ui_shell_start(['title' => 'Settings & Permissions', 'active' => 'settings', 'user' => $admin]);
ui_page_header(
    'Settings, Territories & Permissions',
    'Control which modules each role sees in the unified dashboard, plus Google Maps territories.',
    'BridgApp CRM / Admin / Settings',
    ui_button_link('Manage Users', '/users/index.php', 'secondary', 'md', 'leads')
);

if ($notice !== ''): ?><div style="margin-bottom:14px;padding:10px 14px;border-radius:12px;background:var(--ok-bg);color:var(--ok);font-size:13.5px;"><?= e($notice) ?></div><?php endif;
if ($error !== ''): ?><div role="alert" style="margin-bottom:14px;padding:10px 14px;border-radius:12px;background:var(--danger-bg);color:var(--danger);font-size:13.5px;"><?= e($error) ?></div><?php endif; ?>

<div class="rise" style="margin-bottom:16px;">
  <?php ui_card_open(); ?>
    <?php ui_card_head('Roles & Module Permissions', 'Admin always sees all modules. Choose visibility & data scope (Own vs All) for Manager, Sales Rep, and Stakeholder.'); ?>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_permissions">
      <div class="ba-table-wrap">
        <table class="ba-table">
          <thead>
            <tr>
              <th>Module</th>
              <th>Admin</th>
              <?php foreach ($editableRoles as $rLabel): ?><th><?= e($rLabel) ?></th><?php endforeach; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($allModules as $mKey => $mMeta): ?>
              <tr>
                <td><strong><?= e($mMeta['label']) ?></strong><div style="font-size:11px;color:var(--text-muted);"><?= e($mMeta['group']) ?></div></td>
                <td><?= ui_status_pill('ok', 'All') ?></td>
                <?php foreach (array_keys($editableRoles) as $rKey):
                    $cur = $permMatrix[$rKey][$mKey] ?? ['can_access' => false, 'scope' => 'own'];
                    $locked = $mKey === 'dashboard';
                ?>
                  <td>
                    <div style="display:flex;align-items:center;gap:8px;">
                      <label style="display:inline-flex;align-items:center;gap:5px;font-size:12.5px;cursor:pointer;">
                        <input type="checkbox" name="perm[<?= e($rKey) ?>][<?= e($mKey) ?>]" value="1"<?= ($cur['can_access'] || $locked) ? ' checked' : '' ?><?= $locked ? ' disabled' : '' ?>>
                        <span>Show</span>
                      </label>
                      <?php if (!$locked): ?>
                        <select name="scope[<?= e($rKey) ?>][<?= e($mKey) ?>]" class="ba-select" style="min-height:30px;padding:2px 6px;font-size:12px;">
                          <option value="own"<?= $cur['scope'] === 'own' ? ' selected' : '' ?>>Own</option>
                          <option value="all"<?= $cur['scope'] === 'all' ? ' selected' : '' ?>>All</option>
                        </select>
                      <?php endif; ?>
                    </div>
                  </td>
                <?php endforeach; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div style="margin-top:14px;"><?= ui_button('Save Module Permissions', 'primary', 'md', 'submit', 'check') ?></div>
    </form>
  <?php ui_card_close(); ?>
</div>

<div class="ba-grid-main rise">
  <?php ui_card_open(); ?>
    <?php ui_card_head('Territories & Google Maps', $mapsKey !== '' ? 'Click the map to place a territory pin.' : 'Paste your Google Maps API key to enable interactive pinning.'); ?>
    <?php if ($mapsKey !== ''): ?>
      <div id="gmap-territory" style="width:100%;height:260px;border-radius:14px;border:1px solid var(--border);margin-bottom:14px;"></div>
    <?php endif; ?>
    <form method="post" style="display:grid;gap:12px;margin-bottom:16px;padding-bottom:16px;border-bottom:1px solid var(--border);">
      <?= csrf_field() ?><input type="hidden" name="action" value="add_territory">
      <div class="ba-grid-2">
        <div><label class="ba-label" for="t_name">Territory name</label><input id="t_name" name="t_name" class="ba-input" style="width:100%;" required></div>
        <div><label class="ba-label" for="t_target">Daily visit target</label><input id="t_target" name="t_target" type="number" min="1" class="ba-input" style="width:100%;" value="15" required></div>
      </div>
      <div><label class="ba-label" for="t_areas">Areas covered</label><input id="t_areas" name="t_areas" class="ba-input" style="width:100%;"></div>
      <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;">
        <div><label class="ba-label" for="t_lat">Lat</label><input id="t_lat" name="t_lat" type="number" step="0.0000001" class="ba-input" style="width:100%;"></div>
        <div><label class="ba-label" for="t_lng">Lng</label><input id="t_lng" name="t_lng" type="number" step="0.0000001" class="ba-input" style="width:100%;"></div>
        <div><label class="ba-label" for="t_radius">Radius (m)</label><input id="t_radius" name="t_radius" type="number" min="100" step="50" class="ba-input" style="width:100%;" value="2500"></div>
      </div>
      <div><?= ui_button('Add Territory', 'secondary', 'md', 'submit', 'plus') ?></div>
    </form>
    <div class="ba-table-wrap">
      <table class="ba-table">
        <thead><tr><th>Territory</th><th>Target</th><th>Coords</th></tr></thead>
        <tbody>
          <?php foreach ($territories as $t): ?>
            <tr>
              <td><strong><?= e($t['name']) ?></strong><div style="font-size:12px;color:var(--text-muted);"><?= e($t['areas'] ?? '') ?></div></td>
              <td class="ba-tabular"><?= (int) $t['daily_visit_target'] ?>/day</td>
              <td class="ba-tabular" style="font-size:12px;color:var(--text-muted);"><?= ($t['center_lat'] !== null && $t['center_lng'] !== null) ? e($t['center_lat'] . ', ' . $t['center_lng']) : 'Unpinned' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php ui_card_close(); ?>

  <?php ui_card_open(); ?>
    <?php ui_card_head('System settings', 'Operational rules & integrations'); ?>
    <form method="post" style="display:grid;gap:12px;">
      <?= csrf_field() ?><input type="hidden" name="action" value="save_settings">
      <?php foreach ($settingKeys as $key => $label): ?>
        <div><label class="ba-label" for="s_<?= e($key) ?>"><?= e($label) ?></label><input id="s_<?= e($key) ?>" name="<?= e($key) ?>" type="<?= $key === 'google_maps_api_key' ? 'password' : 'text' ?>" class="ba-input" style="width:100%;" value="<?= e(get_setting($key, '')) ?>"></div>
      <?php endforeach; ?>
      <div><?= ui_button('Save Settings', 'primary', 'md', 'submit', 'check') ?></div>
    </form>
  <?php ui_card_close(); ?>
</div>

<?php if ($mapsKey !== ''): ?>
<script>
  window.initBridgAppMap = function () {
    const map = new google.maps.Map(document.getElementById('gmap-territory'), { center: { lat: -1.286389, lng: 36.817223 }, zoom: 12, mapTypeControl: false, streetViewControl: false });
    const latInput = document.getElementById('t_lat'), lngInput = document.getElementById('t_lng'), radInput = document.getElementById('t_radius');
    let marker = null, circle = null;
    function place(pos) {
      if (!marker) { marker = new google.maps.Marker({ position: pos, map, draggable: true }); marker.addListener('dragend', () => place(marker.getPosition())); } else { marker.setPosition(pos); }
      const r = Math.max(100, parseInt(radInput.value || '2500', 10));
      if (!circle) { circle = new google.maps.Circle({ map, center: pos, radius: r, fillColor: '#0bd698', fillOpacity: 0.16, strokeColor: '#1d70b8', strokeWeight: 2 }); } else { circle.setCenter(pos); circle.setRadius(r); }
      latInput.value = pos.lat().toFixed(7); lngInput.value = pos.lng().toFixed(7);
    }
    map.addListener('click', (e) => place(e.latLng));
  };
</script>
<script async defer src="https://maps.googleapis.com/maps/api/js?key=<?= rawurlencode($mapsKey) ?>&callback=initBridgAppMap"></script>
<?php endif; ?>

<?php ui_shell_end(); ?>
