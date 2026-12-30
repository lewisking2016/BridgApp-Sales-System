<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/permissions.php';

/**
 * BridgApp Active PHP UI Components
 * Faithful PHP port of @mandela/ui ("the Green Ledger") using BridgApp colors.
 * Flat design, 1px hairline borders, zero gradients, WCAG AA+ contrast.
 */

function ui_icon(string $name, int $size = 18): string
{
    $paths = [
        'home'      => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20h14V9.5"/>',
        'leads'     => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'visit'     => '<path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
        'call'      => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.12.9.33 1.77.63 2.61a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.47-1.2a2 2 0 0 1 2.11-.45c.84.3 1.71.51 2.61.63A2 2 0 0 1 22 16.92Z"/>',
        'accounts'  => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 9h10M7 13h6"/>',
        'clock'     => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'leave'     => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
        'tasks'     => '<path d="m9 11 3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>',
        'shield'    => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/>',
        'chart'     => '<path d="M5 19V11M12 19V5M19 19v-7"/>',
        'mail'      => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
        'settings'  => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33h0a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51h0a1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82v0a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/>',
        'moon'      => '<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79Z"/>',
        'plus'      => '<path d="M12 5v14M5 12h14"/>',
        'check'     => '<path d="M20 6 9 17l-5-5"/>',
        'alert'     => '<path d="M12 9v4M12 17h.01"/><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/>',
        'ellipsis'  => '<circle cx="12" cy="12" r="1.4"/><circle cx="19" cy="12" r="1.4"/><circle cx="5" cy="12" r="1.4"/>',
        'x'         => '<path d="M18 6 6 18M6 6l12 12"/>',
        'chevron-r' => '<path d="m9 18 6-6-6-6"/>',
        'arrow-l'   => '<path d="M19 12H5m6 6-6-6 6-6"/>',
    ];
    $d = $paths[$name] ?? $paths['chart'];
    return '<svg viewBox="0 0 24 24" width="' . $size . '" height="' . $size . '" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
}

/** Role navigation definition (max 5 primary mobile tabs per role). */
function ui_role_nav(string $role): array
{
    if ($role === 'rep') {
        return [
            ['key' => 'dashboard',  'label' => 'Today',      'href' => '/dashboard.php',        'icon' => 'home',     'mobile' => true],
            ['key' => 'leads',      'label' => 'My Leads',   'href' => '/leads/index.php',      'icon' => 'leads',    'mobile' => true],
            ['key' => 'visits',     'label' => 'Visits',     'href' => '/visits/index.php',     'icon' => 'visit',    'mobile' => true],
            ['key' => 'calls',      'label' => 'Calls',      'href' => '/calls/index.php',      'icon' => 'call',     'mobile' => true],
            ['key' => 'attendance', 'label' => 'Duty',       'href' => '/attendance/clock.php', 'icon' => 'clock',    'mobile' => true],
            ['key' => 'tasks',      'label' => 'Tasks',      'href' => '/tasks/index.php',      'icon' => 'tasks',    'mobile' => false],
            ['key' => 'leave',      'label' => 'Leave',      'href' => '/leave/index.php',      'icon' => 'leave',    'mobile' => false],
            ['key' => 'accounts',   'label' => 'Accounts',   'href' => '/accounts/index.php',   'icon' => 'accounts', 'mobile' => false],
        ];
    }
    return [
        ['key' => 'dashboard',  'label' => 'Overview',   'href' => '/dashboard.php',        'icon' => 'home',     'mobile' => true],
        ['key' => 'leads',      'label' => 'Pipeline',   'href' => '/leads/index.php',      'icon' => 'leads',    'mobile' => true],
        ['key' => 'visits',     'label' => 'Visits',     'href' => '/visits/index.php',     'icon' => 'visit',    'mobile' => true],
        ['key' => 'accounts',   'label' => 'Accounts',   'href' => '/accounts/index.php',   'icon' => 'accounts', 'mobile' => true],
        ['key' => 'integrity',  'label' => 'Integrity',  'href' => '/reports/integrity.php','icon' => 'shield',   'mobile' => true],
        ['key' => 'calls',      'label' => 'Calls',      'href' => '/calls/index.php',      'icon' => 'call',     'mobile' => false],
        ['key' => 'attendance', 'label' => 'Attendance', 'href' => '/attendance/index.php', 'icon' => 'clock',    'mobile' => false],
        ['key' => 'leave',      'label' => 'Leave',      'href' => '/leave/approvals.php',  'icon' => 'leave',    'mobile' => false],
        ['key' => 'tasks',      'label' => 'Tasks',      'href' => '/tasks/index.php',      'icon' => 'tasks',    'mobile' => false],
        ['key' => 'reports',    'label' => 'Reports',    'href' => '/reports/index.php',    'icon' => 'chart',    'mobile' => false],
        ['key' => 'emails',     'label' => 'Emails',     'href' => '/emails/index.php',     'icon' => 'mail',     'mobile' => false],
        ['key' => 'settings',   'label' => 'Settings',   'href' => '/settings/index.php',   'icon' => 'settings', 'mobile' => false],
    ];
}

/** Open the full HTML document and unified edge-to-edge Green Ledger shell. */
function ui_shell_start(array $opts): void
{
    $title      = $opts['title'] ?? 'BridgApp CRM';
    $active     = $opts['active'] ?? 'dashboard';
    $user       = $opts['user'] ?? (function_exists('current_user') ? current_user() : null);
    $role       = $user['role'] ?? ($opts['role'] ?? 'admin');
    $userName   = $user['name'] ?? ($opts['user_name'] ?? 'admin');
    $roleLabels = all_roles();
    $roleLabel  = $roleLabels[$role] ?? ucfirst($role);
    $initials   = strtoupper(substr(trim($userName), 0, 2));
    $navItems   = $user ? user_visible_nav($user) : ui_role_nav($role);
    $mobileTabs = array_slice(array_values(array_filter($navItems, fn($i) => !empty($i['mobile']))), 0, 5);
    $assetBase  = $opts['asset_base'] ?? '/assets';
    $grouped    = [];
    foreach ($navItems as $item) {
        $g = $item['group'] ?? 'Menu';
        $grouped[$g][] = $item;
    }
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#1d70b8">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-title" content="BridgApp CRM">
  <title><?= e($title) ?> · BridgApp CRM</title>
  <link rel="icon" type="image/svg+xml" href="<?= e($assetBase) ?>/img/favicon.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Geist+Mono:wght@400;500;600;700&family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e($assetBase) ?>/css/bridgapp-ui.css">
  <script>
    (function(){try{if(localStorage.getItem('bridgapp_theme')==='dark'){document.documentElement.classList.add('dark');}}catch(e){}})();
  </script>
</head>
<body>
<div class="ba-shell-outer">
  <div class="ba-shell">
    <aside class="ba-sidebar" aria-label="Primary navigation">
      <a href="/dashboard.php" class="ba-brand" style="color:inherit;">
        <img class="ba-logo" src="<?= e($assetBase) ?>/img/bridgapp-logo.png" alt="BridgApp">
        <span class="ba-brand-badge">CRM</span>
      </a>
      <nav class="ba-nav">
        <?php foreach ($grouped as $groupName => $items): ?>
          <p class="ba-microlabel ba-nav-group-label"><?= e($groupName) ?></p>
          <?php foreach ($items as $item): ?>
            <a href="<?= e($item['href']) ?>" class="ba-nav-link<?= $active === $item['key'] ? ' is-active' : '' ?>"<?= $active === $item['key'] ? ' aria-current="page"' : '' ?>>
              <?= ui_icon($item['icon']) ?>
              <span><?= e($item['label']) ?></span>
            </a>
          <?php endforeach; ?>
        <?php endforeach; ?>
      </nav>
      <div class="ba-sidebar-foot">
        <div class="ba-user-chip">
          <span class="ba-avatar" aria-hidden="true"><?= e($initials) ?></span>
          <div style="min-width:0;flex:1;">
            <div style="font-size:13px;font-weight:600;color:var(--ink-950);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= e($userName) ?></div>
            <div style="font-size:11.5px;color:var(--text-muted);"><?= e($roleLabel) ?></div>
          </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;">
          <button type="button" class="ba-btn ba-btn--secondary ba-btn--sm" data-theme-toggle aria-pressed="false">
            <?= ui_icon('moon', 15) ?>
            <span data-theme-label>Dark</span>
          </button>
          <a href="/logout.php" class="ba-btn ba-btn--ghost ba-btn--sm" style="border:1px solid var(--border);">Sign out</a>
        </div>
      </div>
    </aside>

    <div class="ba-main-wrap">
      <header class="ba-topbar">
        <div class="ba-topbar-mobile-brand">
          <img src="<?= e($assetBase) ?>/img/bridgapp-logo.png" alt="BridgApp">
        </div>
        <form method="get" action="/search.php" style="flex:1;max-width:340px;margin:0 8px;">
          <input type="search" name="q" class="ba-input" style="width:100%;min-height:36px;padding:4px 12px;font-size:13px;" placeholder="Search leads, accounts, phone…" aria-label="Global search" minlength="2">
        </form>
        <div style="display:flex;align-items:center;gap:8px;margin-left:auto;">
          <?= ui_view_toggle() ?>
          <button type="button" class="ba-btn ba-btn--ghost ba-btn--sm" data-theme-toggle aria-label="Toggle dark mode">
            <?= ui_icon('moon', 16) ?>
          </button>
        </div>
      </header>
      <main class="ba-main" data-view="cards">
    <?php
    $GLOBALS['__ba_nav_items']   = $navItems;
    $GLOBALS['__ba_mobile_tabs'] = $mobileTabs;
    $GLOBALS['__ba_active_nav']  = $active;
}

/** Sub-page drill-down links for the Mandela MobileNav Menu sheet. */
function ui_module_subpages(string $key): array
{
    return match ($key) {
        'leads'      => [['label' => 'All Leads', 'href' => '/leads/index.php'], ['label' => 'New Lead', 'href' => '/leads/create.php']],
        'visits'     => [['label' => 'Visit Log', 'href' => '/visits/index.php'], ['label' => 'Log Shop Visit', 'href' => '/visits/create.php']],
        'calls'      => [['label' => 'Call Log', 'href' => '/calls/index.php'], ['label' => 'Log Call', 'href' => '/calls/create.php']],
        'accounts'   => [['label' => 'Active Accounts', 'href' => '/accounts/index.php'], ['label' => 'New Account', 'href' => '/accounts/create.php']],
        'attendance' => [['label' => 'Clock In / Out', 'href' => '/attendance/clock.php'], ['label' => 'Team Attendance', 'href' => '/attendance/index.php'], ['label' => 'Shift History', 'href' => '/attendance/history.php']],
        'leave'      => [['label' => 'My Balances', 'href' => '/leave/index.php'], ['label' => 'Request Leave', 'href' => '/leave/request.php'], ['label' => 'Approvals', 'href' => '/leave/approvals.php']],
        'tasks'      => [['label' => 'Open Tasks', 'href' => '/tasks/index.php'], ['label' => 'Assign Task', 'href' => '/tasks/create.php']],
        'reports'    => [['label' => 'Summary', 'href' => '/reports/index.php'], ['label' => 'Team Weekly', 'href' => '/reports/team_weekly.php'], ['label' => 'Accounts & Renewals', 'href' => '/reports/accounts.php'], ['label' => 'Integrity Flags', 'href' => '/reports/integrity.php']],
        'emails'     => [['label' => 'Email Log', 'href' => '/emails/index.php'], ['label' => 'Compose', 'href' => '/emails/compose.php'], ['label' => 'Templates', 'href' => '/emails/templates.php']],
        'users'      => [['label' => 'Directory', 'href' => '/users/index.php'], ['label' => 'New User', 'href' => '/users/create.php']],
        default      => [],
    };
}

/** Close main shell and render Mandela MobileNav clone (floating pill dock + slide-up sheet). */
function ui_shell_end(string $assetBase = '/assets'): void
{
    $navItems  = $GLOBALS['__ba_nav_items'] ?? [];
    $active    = $GLOBALS['__ba_active_nav'] ?? '';
    $quickTabs = array_slice($navItems, 0, 4);
    $moreCurrent = false;
    foreach (array_slice($navItems, 4) as $extra) {
        if (($extra['key'] ?? '') === $active) {
            $moreCurrent = true;
            break;
        }
    }
    ?>
      </main>
    </div>
  </div>
</div>

<!-- Backdrop -->
<div class="ba-mobile-backdrop" data-mobile-backdrop="" hidden></div>

<!-- Slide-up Menu Sheet (Mandela MobileNav clone) -->
<section
  id="ba-mobile-menu"
  class="ba-mobile-sheet"
  role="dialog"
  aria-modal="true"
  aria-label="All modules"
  data-mobile-sheet=""
  hidden
>
  <div class="ba-sheet-head">
    <span class="ba-sheet-handle" aria-hidden="true"></span>
    <div class="ba-sheet-head-row">
      <div data-sheet-title-wrap="">
        <h2 class="ba-sheet-title">Menu</h2>
        <p class="ba-sheet-sub">Tap a module to open</p>
      </div>
      <button type="button" class="ba-sheet-back" data-sheet-back="" hidden>
        <?= ui_icon('arrow-l', 15) ?>
        <span data-sheet-back-label="">Back</span>
      </button>
      <button type="button" class="ba-sheet-close" data-sheet-close="" aria-label="Close menu">
        <?= ui_icon('x', 16) ?>
      </button>
    </div>
  </div>

  <div class="ba-sheet-body">
    <ul class="ba-sheet-grid" data-sheet-grid="">
      <?php foreach ($navItems as $item):
          $key = $item['key'];
          $children = ui_module_subpages($key);
          $isAct = $key === $active;
      ?>
        <li>
          <?php if (empty($children)): ?>
            <a href="<?= e($item['href']) ?>" class="ba-sheet-tile<?= $isAct ? ' is-active' : '' ?>">
              <span class="ba-sheet-icon" aria-hidden="true"><?= ui_icon($item['icon'], 18) ?></span>
              <span class="ba-sheet-tile-name"><?= e($item['label']) ?></span>
            </a>
          <?php else: ?>
            <button type="button" class="ba-sheet-tile<?= $isAct ? ' is-active' : '' ?>" data-open-sub="<?= e($key) ?>" data-sub-label="<?= e($item['label']) ?>">
              <div class="ba-sheet-tile-top">
                <span class="ba-sheet-icon" aria-hidden="true"><?= ui_icon($item['icon'], 18) ?></span>
                <?= ui_icon('chevron-r', 15) ?>
              </div>
              <div>
                <span class="ba-sheet-tile-name"><?= e($item['label']) ?></span>
                <span class="ba-sheet-tile-meta"><?= count($children) ?> pages</span>
              </div>
            </button>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
      <li>
        <a href="/logout.php" class="ba-sheet-tile">
          <span class="ba-sheet-icon" aria-hidden="true"><?= ui_icon('x', 16) ?></span>
          <span class="ba-sheet-tile-name">Sign out</span>
        </a>
      </li>
    </ul>

    <?php foreach ($navItems as $item):
        $children = ui_module_subpages($item['key']);
        if (empty($children)) continue;
    ?>
      <div data-sheet-sub="<?= e($item['key']) ?>" hidden>
        <a href="<?= e($item['href']) ?>" class="ba-sheet-sublink ba-sheet-sublink--primary">
          <span>Open <?= e($item['label']) ?></span>
          <?= ui_icon('chevron-r', 16) ?>
        </a>
        <ul class="ba-sheet-sublist">
          <?php foreach ($children as $child): ?>
            <li>
              <a href="<?= e($child['href']) ?>" class="ba-sheet-sublink">
                <span><?= e($child['label']) ?></span>
                <?= ui_icon('chevron-r', 15) ?>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- Floating Dark Pill Bottom Dock (4 quick tabs + More menu button, labeled for clarity on phones) -->
<nav class="ba-mobile-dock" aria-label="Mobile navigation">
  <ul class="ba-mobile-dock-list">
    <?php foreach ($quickTabs as $tab):
        $isAct = ($tab['key'] ?? '') === $active;
    ?>
      <li>
        <a href="<?= e($tab['href']) ?>" class="ba-dock-btn<?= $isAct ? ' is-active' : '' ?>" aria-label="<?= e($tab['label']) ?>" title="<?= e($tab['label']) ?>"<?= $isAct ? ' aria-current="page"' : '' ?>>
          <?= ui_icon($tab['icon'], 20) ?>
        </a>
      </li>
    <?php endforeach; ?>
    <li>
      <button
        type="button"
        class="ba-dock-btn<?= $moreCurrent ? ' is-active' : '' ?>"
        aria-label="More sections"
        title="More sections"
        aria-expanded="false"
        aria-controls="ba-mobile-menu"
        data-sheet-toggle=""
        <?= $moreCurrent ? 'data-more-current="1"' : '' ?>
      >
        <?= ui_icon('ellipsis', 20) ?>
      </button>
    </li>
  </ul>
</nav>

<script src="<?= e($assetBase) ?>/js/bridgapp-ui.js"></script>
</body>
</html>
    <?php
}

function ui_page_header(string $title, string $sub = '', string $crumb = '', string $actionsHtml = ''): void
{
    if ($crumb !== '') {
        echo '<p class="ba-crumb">' . e($crumb) . '</p>';
    }
    echo '<div class="ba-page-head rise">';
    echo '<div><h1 class="ba-page-title">' . e($title) . '</h1>';
    if ($sub !== '') {
        echo '<p class="ba-page-sub">' . e($sub) . '</p>';
    }
    echo '</div>';
    if ($actionsHtml !== '') {
        echo '<div class="ba-page-actions">' . $actionsHtml . '</div>';
    }
    echo '</div>';
}

function ui_button(string $label, string $variant = 'primary', string $size = 'md', string $type = 'button', string $icon = '', string $attrs = ''): string
{
    $iconHtml = $icon !== '' ? ui_icon($icon, 16) : '';
    return '<button type="' . e($type) . '" class="ba-btn ba-btn--' . e($variant) . ' ba-btn--' . e($size) . '" ' . $attrs . '>'
         . $iconHtml . '<span>' . e($label) . '</span></button>';
}

function ui_button_link(string $label, string $href, string $variant = 'secondary', string $size = 'md', string $icon = ''): string
{
    $iconHtml = $icon !== '' ? ui_icon($icon, 16) : '';
    return '<a href="' . e($href) . '" class="ba-btn ba-btn--' . e($variant) . ' ba-btn--' . e($size) . '">'
         . $iconHtml . '<span>' . e($label) . '</span></a>';
}

function ui_status_pill(string $tone, string $label): string
{
    $allowed = ['ok', 'warn', 'danger', 'neutral'];
    $t = in_array($tone, $allowed, true) ? $tone : 'neutral';
    return '<span class="ba-status"><span class="ba-status-dot ba-status-dot--' . $t . '" aria-hidden="true"></span><span>' . e($label) . '</span></span>';
}

function ui_view_toggle(): string
{
    return '<div class="ba-view-toggle" role="group" aria-label="View density">'
         . '<button type="button" data-view-btn="cards" class="is-active" aria-pressed="true">Cards</button>'
         . '<button type="button" data-view-btn="list" aria-pressed="false">List</button>'
         . '</div>';
}

function ui_card_open(string $extraClass = ''): void
{
    echo '<section data-card="" class="ba-card ' . e($extraClass) . '">';
}

function ui_card_close(): void
{
    echo '</section>';
}

function ui_card_head(string $title, string $sub = '', string $actionHtml = ''): void
{
    echo '<header class="ba-card-head"><div><h2 class="ba-card-title">' . e($title) . '</h2>';
    if ($sub !== '') {
        echo '<p class="ba-card-sub">' . e($sub) . '</p>';
    }
    echo '</div>';
    if ($actionHtml !== '') {
        echo '<div style="display:flex;gap:8px;flex-wrap:wrap;">' . $actionHtml . '</div>';
    }
    echo '</header>';
}

/** KpiCard clone: supports default, `ink` (deep anchor), and `hot` (ONE accent tile per screen). */
function ui_kpi_card(array $opts): string
{
    $label = $opts['label'] ?? '';
    $value = $opts['value'] ?? '0';
    $note  = $opts['note'] ?? '';
    $icon  = $opts['icon'] ?? '';
    $mode  = $opts['mode'] ?? 'default'; // default | ink | hot
    $tone  = $opts['tone'] ?? '';        // ok | warn | danger
    $meter = $opts['meter'] ?? null;     // ['value' => 0..100, 'ok' => true]
    $delta = $opts['delta'] ?? null;     // ['text' => '+12%', 'tone' => 'ok']

    $cls = 'ba-kpi';
    if ($mode === 'ink') $cls .= ' ba-kpi--ink';
    if ($mode === 'hot') $cls .= ' ba-kpi--hot';

    $valCls = 'ba-kpi-value';
    if ($mode === 'default' && in_array($tone, ['ok', 'warn', 'danger'], true)) {
        $valCls .= ' ba-kpi-value--' . $tone;
    }

    $html = '<section data-kpi="" class="' . $cls . '">';
    $html .= '<div class="ba-kpi-top"><div style="min-width:0;">';
    $html .= '<p class="ba-kpi-label">' . e($label) . '</p>';
    $html .= '<p class="' . $valCls . '">' . e((string) $value) . '</p>';
    $html .= '</div>';
    if ($icon !== '') {
        $html .= '<span class="ba-kpi-icon" aria-hidden="true">' . ui_icon($icon, 18) . '</span>';
    }
    $html .= '</div>';
    if ($note !== '') {
        $html .= '<p class="ba-kpi-note">' . e($note) . '</p>';
    }
    if (is_array($meter)) {
        $pct = max(0, min(100, (int) ($meter['value'] ?? 0)));
        $fillCls = 'ba-meter-fill' . ((isset($meter['ok']) && !$meter['ok']) ? ' ba-meter-fill--danger' : '');
        $html .= '<div class="ba-meter"><div class="ba-meter-track" role="progressbar" aria-valuenow="' . $pct . '" aria-valuemin="0" aria-valuemax="100">'
               . '<div class="' . $fillCls . '" style="width:' . $pct . '%;"></div></div></div>';
    }
    if (is_array($delta)) {
        $dt = in_array($delta['tone'] ?? '', ['ok', 'warn', 'danger', 'neutral'], true) ? $delta['tone'] : 'neutral';
        $html .= '<span class="ba-delta ba-delta--' . $dt . '">' . e($delta['text'] ?? '') . '</span>';
    }
    $html .= '</section>';
    return $html;
}

/** FunnelBars clone — Pipeline by stage. */
function ui_funnel_bars(array $stages): string
{
    $max = 1;
    foreach ($stages as $s) {
        $max = max($max, (int) ($s['count'] ?? 0));
    }
    $out = '<div class="ba-funnel ba-tabular">';
    foreach ($stages as $s) {
        $n = (int) ($s['count'] ?? 0);
        $w = max(6, (int) round(($n / $max) * 100));
        $out .= '<div class="ba-funnel-row">'
              . '<span class="ba-funnel-label">' . e($s['label'] ?? '') . '</span>'
              . '<div class="ba-funnel-track"><div class="ba-funnel-bar" style="width:' . $w . '%;"></div></div>'
              . '<span class="ba-funnel-count">' . $n . '</span>'
              . '</div>';
    }
    return $out . '</div>';
}

/** StandingsBars clone — Rep leaderboard. */
function ui_standings_bars(array $rows): string
{
    $max = 1;
    foreach ($rows as $r) {
        $max = max($max, (int) ($r['value'] ?? 0));
    }
    $out = '<div class="ba-standings">';
    foreach ($rows as $r) {
        $v = (int) ($r['value'] ?? 0);
        $w = max(4, (int) round(($v / $max) * 100));
        $out .= '<div class="ba-standings-row">'
              . '<span class="ba-standings-label">' . e($r['label'] ?? '') . '</span>'
              . '<div class="ba-standings-track"><div class="ba-standings-bar" style="width:' . $w . '%;"></div></div>'
              . '<span class="ba-standings-val">' . number_format($v) . '</span>'
              . '</div>';
    }
    return $out . '</div>';
}

/** SparklineStrip clone — 7-day visits/calls mini bars. */
function ui_sparkline_strip(array $points): string
{
    $max = 1;
    foreach ($points as $p) {
        $max = max($max, (int) ($p['value'] ?? 0));
    }
    $out = '<div class="ba-spark">';
    foreach ($points as $p) {
        $v = (int) ($p['value'] ?? 0);
        $h = max(8, (int) round(($v / $max) * 100));
        $out .= '<div class="ba-spark-col">'
              . '<div class="ba-spark-bar-wrap"><div class="ba-spark-bar" style="height:' . $h . '%;" title="' . e(($p['label'] ?? '') . ': ' . $v) . '"></div></div>'
              . '<span class="ba-spark-lbl">' . e($p['label'] ?? '') . '</span>'
              . '</div>';
    }
    return $out . '</div>';
}

/** RouteStrip clone — Daily field visit sequence. */
function ui_route_strip(array $stops): string
{
    $out = '<ol class="ba-route">';
    foreach ($stops as $i => $s) {
        $status = $s['status'] ?? 'pending'; // verified | unverified | pending
        $nodeCls = 'ba-route-node';
        $glyph = (string) ($i + 1);
        if ($status === 'verified') { $nodeCls .= ' ba-route-node--ok'; $glyph = '✓'; }
        elseif ($status === 'unverified') { $nodeCls .= ' ba-route-node--warn'; $glyph = '!'; }
        $out .= '<li class="ba-route-item">'
              . '<span class="' . $nodeCls . '" aria-hidden="true">' . $glyph . '</span>'
              . '<div style="min-width:0;flex:1;">'
              . '<div style="font-size:13.5px;font-weight:500;color:var(--ink-950);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' . e($s['business'] ?? '') . '</div>'
              . '<div style="font-size:11.5px;color:var(--text-muted);">' . e($s['meta'] ?? '') . '</div>'
              . '</div>'
              . '<span class="ba-numeral" style="font-size:12px;color:var(--text-muted);">' . e($s['time'] ?? '') . '</span>'
              . '</li>';
    }
    return $out . '</ol>';
}

/** WeekdayHeatmap clone — Rep attendance grid. */
function ui_weekday_heatmap(array $days, array $rows): string
{
    $out = '<div style="overflow-x:auto;"><table class="ba-heat-table"><thead><tr><th></th>';
    foreach ($days as $d) {
        $out .= '<th style="font-size:10px;color:var(--text-muted);text-align:center;">' . e($d) . '</th>';
    }
    $out .= '</tr></thead><tbody>';
    foreach ($rows as $r) {
        $out .= '<tr><td style="padding-right:8px;font-family:var(--font-sans);font-size:12.5px;font-weight:500;color:var(--ink-900);white-space:nowrap;">' . e($r['name'] ?? '') . '</td>';
        foreach (($r['marks'] ?? []) as $m) {
            $cls = 'ba-heat-cell--empty';
            $sym = '·';
            if ($m === 'present') { $cls = 'ba-heat-cell--present'; $sym = '✓'; }
            elseif ($m === 'leave') { $cls = 'ba-heat-cell--leave'; $sym = 'L'; }
            elseif ($m === 'absent') { $cls = 'ba-heat-cell--absent'; $sym = '✕'; }
            $out .= '<td><span class="ba-heat-cell ' . $cls . '">' . $sym . '</span></td>';
        }
        $out .= '</tr>';
    }
    return $out . '</tbody></table></div>';
}

/** RadialGauge SVG — Diligence score (0–100), zero gradients. */
function ui_radial_gauge(int $score, string $label = 'Diligence score'): string
{
    $pct = max(0, min(100, $score));
    $r = 46;
    $c = 2 * M_PI * $r;
    $offset = $c * (1 - ($pct / 100));
    $strokeColor = $pct >= 75 ? 'var(--ok)' : ($pct >= 50 ? 'var(--warn)' : 'var(--danger)');
    return '<div style="display:flex;align-items:center;gap:16px;">'
         . '<svg width="112" height="112" viewBox="0 0 112 112" role="img" aria-label="' . e($label) . ': ' . $pct . ' out of 100">'
         . '<circle cx="56" cy="56" r="' . $r . '" fill="none" stroke="var(--paper-200)" stroke-width="10"/>'
         . '<circle cx="56" cy="56" r="' . $r . '" fill="none" stroke="' . $strokeColor . '" stroke-width="10" stroke-linecap="round"'
         . ' stroke-dasharray="' . round($c, 2) . '" stroke-dashoffset="' . round($offset, 2) . '" transform="rotate(-90 56 56)"/>'
         . '<text x="56" y="61" text-anchor="middle" style="font-family:var(--font-mono);font-size:22px;font-weight:700;fill:var(--ink-950);">' . $pct . '</text>'
         . '</svg>'
         . '<div><p class="ba-microlabel">' . e($label) . '</p>'
         . '<p style="margin:4px 0 0;font-size:13px;color:var(--text-muted);">40% visits · 25% calls · 20% follow-ups · 15% won</p></div>'
         . '</div>';
}

/** EmptyState clone. */
function ui_empty_state(string $title, string $sub, string $actionHtml = ''): string
{
    return '<div class="ba-empty"><p class="ba-empty-title">' . e($title) . '</p>'
         . '<p class="ba-empty-sub">' . e($sub) . '</p>' . $actionHtml . '</div>';
}

/**
 * FilteredLeadSelect — CRM equivalent of FilteredLearnerSelect.
 * Filters by territory + status + instant search without page reload.
 */
function ui_filtered_lead_select(string $name, array $leads, array $territories, string $selected = ''): string
{
    $statuses = ['new', 'contacted', 'demo_booked', 'demo_done', 'proposal_sent', 'negotiation', 'won', 'lost'];
    $out = '<div data-filtered-picker="">';
    $out .= '<div class="ba-picker-filters">';
    $out .= '<select class="ba-select" data-picker-filter="territory" aria-label="Filter leads by territory"><option value="">All territories</option>';
    foreach ($territories as $t) {
        $out .= '<option value="' . e((string) $t['id']) . '">' . e($t['name']) . '</option>';
    }
    $out .= '</select>';
    $out .= '<select class="ba-select" data-picker-filter="status" aria-label="Filter leads by status"><option value="">All stages</option>';
    foreach ($statuses as $st) {
        $out .= '<option value="' . e($st) . '">' . e(ucwords(str_replace('_', ' ', $st))) . '</option>';
    }
    $out .= '</select></div>';
    $out .= '<input type="search" class="ba-input" data-picker-search="" placeholder="Search business or phone…" style="width:100%;margin-bottom:8px;">';
    $out .= '<select name="' . e($name) . '" class="ba-select" data-picker-target="" style="width:100%;">';
    $out .= '<option value="">Select lead…</option>';
    foreach ($leads as $l) {
        $sel = ((string) $l['id'] === $selected) ? ' selected' : '';
        $label = $l['business_name'] . (!empty($l['phone']) ? ' · ' . $l['phone'] : '');
        $out .= '<option value="' . e((string) $l['id']) . '" data-territory="' . e((string) ($l['territory_id'] ?? '')) . '" data-status="' . e((string) ($l['status'] ?? '')) . '"' . $sel . '>' . e($label) . '</option>';
    }
    return $out . '</select></div>';
}

/**
 * FilteredRepSelect — CRM equivalent of the shared staff picker.
 * Filters by role + territory.
 */
function ui_filtered_rep_select(string $name, array $users, array $territories, string $selected = ''): string
{
    $out = '<div data-filtered-picker="">';
    $out .= '<div class="ba-picker-filters">';
    $out .= '<select class="ba-select" data-picker-filter="role" aria-label="Filter staff by role"><option value="">All roles</option><option value="rep">Sales Rep</option><option value="admin">Admin</option></select>';
    $out .= '<select class="ba-select" data-picker-filter="territory" aria-label="Filter staff by territory"><option value="">All territories</option>';
    foreach ($territories as $t) {
        $out .= '<option value="' . e((string) $t['id']) . '">' . e($t['name']) . '</option>';
    }
    $out .= '</select></div>';
    $out .= '<select name="' . e($name) . '" class="ba-select" data-picker-target="" style="width:100%;">';
    $out .= '<option value="">Select team member…</option>';
    foreach ($users as $u) {
        $sel = ((string) $u['id'] === $selected) ? ' selected' : '';
        $out .= '<option value="' . e((string) $u['id']) . '" data-role="' . e((string) ($u['role'] ?? 'rep')) . '" data-territory="' . e((string) ($u['territory_id'] ?? '')) . '"' . $sel . '>' . e($u['name']) . '</option>';
    }
    return $out . '</select></div>';
}
