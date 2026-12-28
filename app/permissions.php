<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

/**
 * Canonical module registry for the single unified BridgApp dashboard.
 * Admin automatically sees ALL modules with 'all' scope.
 * Other roles/users see only what is granted in role_module_permissions
 * and user_module_overrides (managed in Settings -> Roles & Permissions).
 */
function all_modules(): array
{
    return [
        'dashboard'  => ['label' => 'Overview',   'href' => '/dashboard.php',         'icon' => 'home',     'mobile' => true,  'group' => 'Core'],
        'leads'      => ['label' => 'Leads',      'href' => '/leads/index.php',       'icon' => 'leads',    'mobile' => true,  'group' => 'Sales'],
        'visits'     => ['label' => 'Visits',     'href' => '/visits/index.php',      'icon' => 'visit',    'mobile' => true,  'group' => 'Sales'],
        'calls'      => ['label' => 'Calls',      'href' => '/calls/index.php',       'icon' => 'call',     'mobile' => true,  'group' => 'Sales'],
        'accounts'   => ['label' => 'Accounts',   'href' => '/accounts/index.php',    'icon' => 'accounts', 'mobile' => false, 'group' => 'Sales'],
        'targets'    => ['label' => 'Targets',    'href' => '/targets/index.php',     'icon' => 'chart',    'mobile' => false, 'group' => 'Performance'],
        'integrity'  => ['label' => 'Integrity',  'href' => '/reports/integrity.php', 'icon' => 'shield',   'mobile' => false, 'group' => 'Performance'],
        'attendance' => ['label' => 'Attendance', 'href' => '/attendance/clock.php',  'icon' => 'clock',    'mobile' => true,  'group' => 'HR & Tasks'],
        'leave'      => ['label' => 'Leave',      'href' => '/leave/index.php',       'icon' => 'leave',    'mobile' => false, 'group' => 'HR & Tasks'],
        'tasks'      => ['label' => 'Tasks',      'href' => '/tasks/index.php',       'icon' => 'tasks',    'mobile' => false, 'group' => 'HR & Tasks'],
        'reports'    => ['label' => 'Reports',    'href' => '/reports/index.php',     'icon' => 'chart',    'mobile' => false, 'group' => 'Admin'],
        'emails'     => ['label' => 'Emails',     'href' => '/emails/index.php',      'icon' => 'mail',     'mobile' => false, 'group' => 'Admin'],
        'users'      => ['label' => 'Users',      'href' => '/users/index.php',       'icon' => 'leads',    'mobile' => false, 'group' => 'Admin'],
        'settings'   => ['label' => 'Settings',   'href' => '/settings/index.php',    'icon' => 'settings', 'mobile' => false, 'group' => 'Admin'],
    ];
}

function all_roles(): array
{
    return ['admin' => 'Admin', 'manager' => 'Manager', 'rep' => 'Sales Rep', 'stakeholder' => 'Stakeholder'];
}

/** Return [can_access => bool, scope => 'own'|'all'] for a user + module. */
function get_module_permission(array $user, string $moduleKey): array
{
    if (($user['role'] ?? '') === 'admin') {
        return ['can_access' => true, 'scope' => 'all'];
    }
    if ($moduleKey === 'dashboard') {
        return ['can_access' => true, 'scope' => in_array($user['role'] ?? '', ['manager', 'stakeholder'], true) ? 'all' : 'own'];
    }

    static $cache = [];
    $uid = (int) ($user['id'] ?? 0);
    $role = (string) ($user['role'] ?? 'rep');
    $ck = "{$uid}:{$role}";

    if (!isset($cache[$ck])) {
        $cache[$ck] = ['role' => [], 'user' => []];
        try {
            $rs = db()->prepare('SELECT module_key, can_access, scope FROM role_module_permissions WHERE role = ?');
            $rs->execute([$role]);
            foreach ($rs->fetchAll() as $r) {
                $cache[$ck]['role'][$r['module_key']] = ['can_access' => (bool) $r['can_access'], 'scope' => $r['scope']];
            }
            $us = db()->prepare('SELECT module_key, can_access, scope FROM user_module_overrides WHERE user_id = ?');
            $us->execute([$uid]);
            foreach ($us->fetchAll() as $u) {
                $cache[$ck]['user'][$u['module_key']] = ['can_access' => (bool) $u['can_access'], 'scope' => $u['scope']];
            }
        } catch (Throwable) {
            // Safe fallback if migration hasn't run yet
        }
    }

    if (isset($cache[$ck]['user'][$moduleKey])) {
        return $cache[$ck]['user'][$moduleKey];
    }
    if (isset($cache[$ck]['role'][$moduleKey])) {
        return $cache[$ck]['role'][$moduleKey];
    }
    return ['can_access' => false, 'scope' => 'own'];
}

function user_can(array $user, string $moduleKey): bool
{
    return get_module_permission($user, $moduleKey)['can_access'];
}

function user_scope(array $user, string $moduleKey): string
{
    return get_module_permission($user, $moduleKey)['scope'];
}

/** Guard a module page: requires login + access to that module. Returns [$user, $scope]. */
function require_module(string $moduleKey): array
{
    $user = require_login();
    $perm = get_module_permission($user, $moduleKey);
    if (!$perm['can_access']) {
        http_response_code(403);
        exit('<!DOCTYPE html><html><head><meta charset="utf-8"><title>Access denied</title><link rel="stylesheet" href="/assets/css/bridgapp-ui.css"></head><body style="padding:48px;"><section class="ba-card" style="max-width:480px;margin:0 auto;"><h1 class="ba-title" style="font-size:22px;">Module not assigned</h1><p style="color:var(--text-muted);margin:8px 0 18px;">Your role does not currently have access to the <strong>' . e($moduleKey) . '</strong> module. Ask an admin to enable it in Settings.</p><a class="ba-btn ba-btn--primary ba-btn--sm" href="/dashboard.php">Back to Overview</a></section></body></html>');
    }
    return [$user, $perm['scope']];
}

/** Build the sidebar nav strictly from the logged-in user's granted modules. */
function user_visible_nav(array $user): array
{
    $modules = all_modules();
    $items = [];
    foreach ($modules as $key => $meta) {
        if (user_can($user, $key)) {
            $items[] = [
                'key'    => $key,
                'label'  => $meta['label'],
                'href'   => $meta['href'],
                'icon'   => $meta['icon'],
                'mobile' => $meta['mobile'],
                'group'  => $meta['group'],
            ];
        }
    }
    return $items;
}
