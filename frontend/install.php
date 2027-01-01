<?php
declare(strict_types=1);

/**
 * BridgApp CRM — One-Shot Web Installer
 * Upload & open: https://crm.bridgapp.considone.co.ke/install.php
 * Automatically locks itself once installed and includes a one-click self-delete button.
 * NEVER leave this file on a production server after setup completes.
 */

date_default_timezone_set('Africa/Nairobi');
session_start();

$configPath = __DIR__ . '/../backend/app/config.php';
$schemaPath = __DIR__ . '/../backend/database/schema.sql';

if (empty($_SESSION['install_csrf'])) {
    $_SESSION['install_csrf'] = bin2hex(random_bytes(24));
}

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// One-click self-delete handler after install
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'self_delete') {
    if (hash_equals($_SESSION['install_csrf'], (string) ($_POST['csrf'] ?? ''))) {
        @unlink(__FILE__);
        header('Location: /index.php');
        exit;
    }
}

$errors = [];
$log = [];
$done = false;

// Check if already installed (config exists + DB connects + admin user exists)
$alreadyInstalled = false;
if (is_file($configPath)) {
    try {
        $existingCfg = require $configPath;
        if (is_array($existingCfg) && !empty($existingCfg['db']['name'])) {
            $d = $existingCfg['db'];
            $testPdo = new PDO(
                sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $d['host'], (int) ($d['port'] ?? 3306), $d['name']),
                (string) $d['user'],
                (string) $d['pass'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
            $cnt = (int) $testPdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
            if ($cnt > 0) {
                $alreadyInstalled = true;
            }
        }
    } catch (Throwable) {
        // DB not reachable or schema missing — allow installer to run and fix it
        $alreadyInstalled = false;
    }
}

// Handle installation POST
if (!$alreadyInstalled && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'install') {
    if (!hash_equals($_SESSION['install_csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $errors[] = 'Security token expired. Refresh the page and try again.';
    } else {
        $appUrl     = rtrim(trim((string) ($_POST['app_url'] ?? 'https://crm.bridgapp.considone.co.ke')), '/');
        $dbHost     = trim((string) ($_POST['db_host'] ?? 'localhost'));
        $dbPort     = max(1, (int) ($_POST['db_port'] ?? 3306));
        $dbName     = trim((string) ($_POST['db_name'] ?? ''));
        $dbUser     = trim((string) ($_POST['db_user'] ?? ''));
        $dbPass     = (string) ($_POST['db_pass'] ?? '');
        $adminEmail = strtolower(trim((string) ($_POST['admin_email'] ?? 'admin@bridgapp.africa')));
        $adminPass  = (string) ($_POST['admin_pass'] ?? '');

        if ($dbName === '' || $dbUser === '') {
            $errors[] = 'Database name and database user are required.';
        }
        if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Provide a valid admin email address.';
        }
        if (strlen($adminPass) < 8) {
            $errors[] = 'Admin password must be at least 8 characters.';
        }

        if (!$errors) {
            // 1. Test MySQL connection
            $pdo = null;
            try {
                $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $dbHost, $dbPort, $dbName);
                $pdo = new PDO($dsn, $dbUser, $dbPass, [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]);
                $pdo->exec("SET time_zone = '+03:00'");
                $log[] = "Connected to MySQL database `{$dbName}` as `{$dbUser}`.";
            } catch (PDOException $ex) {
                $errors[] = 'Database connection failed: ' . $ex->getMessage();
            }

            // 2. Write backend/app/config.php
            if (!$errors && $pdo) {
                $cfgArray = [
                    'app_env'  => 'production',
                    'app_url'  => $appUrl,
                    'timezone' => 'Africa/Nairobi',
                    'db' => [
                        'host'    => $dbHost,
                        'port'    => $dbPort,
                        'name'    => $dbName,
                        'user'    => $dbUser,
                        'pass'    => $dbPass,
                        'charset' => 'utf8mb4',
                    ],
                    'smtp' => [
                        'host'       => 'mail.bridgapp.africa',
                        'port'       => 465,
                        'encryption' => 'smtps',
                        'user'       => 'crm@bridgapp.africa',
                        'pass'       => '',
                        'from_email' => 'crm@bridgapp.africa',
                        'from_name'  => 'BridgApp CRM',
                        'reply_to'   => 'admin@bridgapp.africa',
                    ],
                    'google_maps' => [
                        'api_key' => '',
                    ],
                ];
                $php = "<?php\ndeclare(strict_types=1);\n\nreturn " . var_export($cfgArray, true) . ";\n";
                if (@file_put_contents($configPath, $php, LOCK_EX) === false) {
                    $errors[] = 'Could not write backend/app/config.php. Check folder permissions (755/644).';
                } else {
                    @chmod($configPath, 0640);
                    $log[] = 'Wrote backend/app/config.php.';
                }
            }

            // 3. Import schema.sql idempotently
            if (!$errors && $pdo) {
                if (!is_file($schemaPath)) {
                    $errors[] = 'Missing backend/database/schema.sql.';
                } else {
                    $sql = (string) file_get_contents($schemaPath);
                    // Remove -- line comments
                    $lines = array_filter(preg_split('/\R/', $sql), fn($l) => !preg_match('/^\s*--/', $l));
                    $clean = implode("\n", $lines);
                    $statements = array_filter(array_map('trim', explode(';', $clean)));
                    $ran = 0;
                    foreach ($statements as $stmtSql) {
                        if ($stmtSql === '') continue;
                        try {
                            $pdo->exec($stmtSql);
                            $ran++;
                        } catch (PDOException $ex) {
                            // Ignore "table already exists" / "duplicate" so re-runs are safe
                            $code = (string) ($ex->errorInfo[1] ?? '');
                            if (!in_array($code, ['1050', '1060', '1061', '1062'], true)) {
                                $errors[] = "SQL error: " . $ex->getMessage();
                                break;
                            }
                        }
                    }
                    if (!$errors) {
                        $log[] = "Imported schema.sql ({$ran} statements executed).";
                    }
                }
            }

            // 4. Seed territories, holidays, email templates, and admin user
            if (!$errors && $pdo) {
                $tStmt = $pdo->prepare(
                    'INSERT INTO territories (name, daily_visit_target, areas, center_lat, center_lng, radius_metres)
                     VALUES (?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE daily_visit_target = VALUES(daily_visit_target)'
                );
                $tStmt->execute(['Nairobi Core', 15, 'CBD, Westlands, Parklands, Highridge', -1.2812000, 36.8165000, 3000]);
                $tStmt->execute(['Kiambu Corridor', 10, 'Thika, Ruiru, Ruaka, Kiambu Town', -1.1714000, 36.8356000, 6000]);
                $log[] = 'Seeded territories (Nairobi Core = 15/day, Kiambu Corridor = 10/day).';

                $yr = date('Y');
                $hStmt = $pdo->prepare('INSERT IGNORE INTO holidays (holiday_date, name) VALUES (?, ?)');
                foreach ([
                    ["{$yr}-01-01", "New Year's Day"], ["{$yr}-05-01", "Labour Day"],
                    ["{$yr}-06-01", "Madaraka Day"], ["{$yr}-10-20", "Mashujaa Day"],
                    ["{$yr}-12-12", "Jamhuri Day"], ["{$yr}-12-25", "Christmas Day"],
                    ["{$yr}-12-26", "Boxing Day"],
                ] as $hd) {
                    $hStmt->execute($hd);
                }
                $log[] = "Seeded {$yr} Kenya public holidays.";

                $templates = [
                    ['rep_daily_digest', 'Rep Daily Digest', 'Your day — {visits_today} visits, {open_tasks} tasks'],
                    ['rep_no_clockin', 'Rep No Clock-in Reminder', 'Reminder: You have not clocked in yet'],
                    ['rep_followup_due', 'Rep Follow-up Due Today', '{open_tasks} leads need follow-up today'],
                    ['rep_stale_leads', 'Rep Stale Leads Alert', 'Stale leads need attention'],
                    ['rep_callback_today', 'Rep Callback Today', 'Callback today: {business_name}'],
                    ['rep_task_assigned', 'Rep Task Assigned', 'New task assigned'],
                    ['rep_leave_decision', 'Rep Leave Decision', 'Your leave request was updated'],
                    ['rep_weekly_summary', 'Rep Weekly Performance', 'Your week — visits, calls, leads, score {score}'],
                    ['rep_diligence_score', 'Rep Diligence Score', 'Your diligence score this week: {score}'],
                    ['rep_under_target', 'Rep Under Target Flag', 'Weekly target update for {first_name}'],
                    ['rep_visit_flag', 'Rep Visit Verification', 'Your visit at {business_name} needs attention'],
                    ['manager_daily_summary', 'Manager Daily Summary', 'Team snapshot — visits today: {visits_today}'],
                    ['manager_no_clockin', 'Manager No Clock-in Alert', '{rep_name} has not clocked in today'],
                    ['manager_new_account', 'Manager New Account Won', 'New account: {account_name} on {plan}'],
                    ['manager_leave_pending', 'Manager Leave Pending', 'Leave request from {rep_name} needs approval'],
                    ['manager_integrity_flags', 'Manager Integrity Flags', 'Daily integrity summary'],
                    ['manager_renewal_due', 'Manager Renewal Due', 'Account renewal due: {account_name} ({renewal_date})'],
                    ['manager_weekly_report', 'Manager Weekly Report', 'Team weekly performance summary'],
                    ['manager_under_target', 'Manager Under Target Alert', 'Performance concern: {rep_name}'],
                    ['manager_pipeline_summary', 'Manager Pipeline Summary', 'Weekly pipeline movement summary'],
                ];
                $tplStmt = $pdo->prepare(
                    'INSERT INTO email_templates (`key`, name, subject, body_html, body_text, is_active)
                     VALUES (?, ?, ?, ?, ?, 1)
                     ON DUPLICATE KEY UPDATE name = VALUES(name), subject = VALUES(subject)'
                );
                foreach ($templates as [$k, $n, $s]) {
                    $txt = "Hello {first_name},\n\n{$s}.\n\nOpen {$appUrl} to view details.\n\n— BridgApp CRM";
                    $htm = '<p>Hello {first_name},</p><p>' . h($s) . '.</p><p><a href="' . h($appUrl) . '">Open BridgApp CRM</a></p>';
                    $tplStmt->execute([$k, $n, $s, $htm, $txt]);
                }
                $log[] = 'Seeded 20 email templates.';

                $hash = password_hash($adminPass, PASSWORD_DEFAULT);
                $pdo->prepare(
                    "INSERT INTO users (name, email, phone, password_hash, role, territory_id, status)
                     VALUES ('admin', ?, NULL, ?, 'admin', NULL, 'active')
                     ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), role = 'admin', status = 'active'"
                )->execute([$adminEmail, $hash]);
                $pdo->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$adminEmail]);
                $log[] = "Admin user ready: {$adminEmail} (lockout cleared).";

                $done = true;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>BridgApp CRM — Setup Installer</title>
  <link rel="stylesheet" href="/assets/css/bridgapp-ui.css">
</head>
<body style="background:var(--bg);padding:24px 12px;">
  <main style="max-width:540px;margin:0 auto;">
    <section class="ba-card" style="padding:26px;">
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
        <img src="/assets/img/bridgapp-logo.png" alt="BridgApp" style="height:28px;width:auto;">
        <span class="ba-microlabel">Installer</span>
      </div>

      <?php if ($alreadyInstalled): ?>
        <h1 class="ba-title" style="font-size:22px;">Already Installed</h1>
        <p style="color:var(--text-muted);font-size:14px;margin:8px 0 18px;">
          <code>backend/app/config.php</code> is connected and an admin account already exists.
          For security, delete <strong><code>frontend/install.php</code></strong> now.
        </p>
        <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;">
          <input type="hidden" name="csrf" value="<?= h($_SESSION['install_csrf']) ?>">
          <input type="hidden" name="action" value="self_delete">
          <button type="submit" class="ba-btn ba-btn--danger ba-btn--md">Delete install.php &amp; Open Login</button>
          <a href="/index.php" class="ba-btn ba-btn--secondary ba-btn--md">Go to Login</a>
        </form>

      <?php elseif ($done): ?>
        <h1 class="ba-title" style="font-size:22px;color:var(--ok);">Setup Complete!</h1>
        <ul style="margin:12px 0 18px;padding-left:18px;font-size:13.5px;color:var(--ink-900);display:grid;gap:6px;">
          <?php foreach ($log as $line): ?><li><?= h($line) ?></li><?php endforeach; ?>
        </ul>
        <p style="font-size:13px;color:var(--danger);font-weight:600;margin:0 0 14px;">
          Important: Click below to delete <code>install.php</code> immediately so nobody else can access it.
        </p>
        <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;">
          <input type="hidden" name="csrf" value="<?= h($_SESSION['install_csrf']) ?>">
          <input type="hidden" name="action" value="self_delete">
          <button type="submit" class="ba-btn ba-btn--primary ba-btn--md">Delete install.php &amp; Sign In →</button>
        </form>

      <?php else: ?>
        <h1 class="ba-title" style="font-size:22px;">Setup BridgApp CRM</h1>
        <p style="color:var(--text-muted);font-size:13.5px;margin:6px 0 18px;">
          Writes <code>backend/app/config.php</code>, imports all tables, seeds territories &amp; templates, and creates your admin login.
        </p>

        <?php if ($errors): ?>
          <div role="alert" style="margin-bottom:14px;padding:12px;border-radius:12px;background:var(--danger-bg);color:var(--danger);font-size:13px;">
            <?php foreach ($errors as $err): ?><div><?= h($err) ?></div><?php endforeach; ?>
          </div>
        <?php endif; ?>

        <form method="post" style="display:grid;gap:12px;">
          <input type="hidden" name="csrf" value="<?= h($_SESSION['install_csrf']) ?>">
          <input type="hidden" name="action" value="install">
          <div>
            <label class="ba-label" for="app_url">Site URL</label>
            <input id="app_url" name="app_url" class="ba-input" style="width:100%;" value="<?= h((string) ($_POST['app_url'] ?? 'https://crm.bridgapp.considone.co.ke')) ?>" required>
          </div>
          <div class="ba-grid-2">
            <div>
              <label class="ba-label" for="db_host">DB Host</label>
              <input id="db_host" name="db_host" class="ba-input" style="width:100%;" value="<?= h((string) ($_POST['db_host'] ?? 'localhost')) ?>" required>
            </div>
            <div>
              <label class="ba-label" for="db_port">DB Port</label>
              <input id="db_port" name="db_port" type="number" class="ba-input" style="width:100%;" value="<?= h((string) ($_POST['db_port'] ?? '3306')) ?>" required>
            </div>
          </div>
          <div>
            <label class="ba-label" for="db_name">Database Name</label>
            <input id="db_name" name="db_name" class="ba-input" style="width:100%;" placeholder="e.g. dqzdepcp_crm.bridgapp" value="<?= h((string) ($_POST['db_name'] ?? '')) ?>" required>
          </div>
          <div class="ba-grid-2">
            <div>
              <label class="ba-label" for="db_user">Database User</label>
              <input id="db_user" name="db_user" class="ba-input" style="width:100%;" placeholder="e.g. dqzdepcp_crm" value="<?= h((string) ($_POST['db_user'] ?? '')) ?>" required>
            </div>
            <div>
              <label class="ba-label" for="db_pass">Database Password</label>
              <input id="db_pass" name="db_pass" type="password" class="ba-input" style="width:100%;" autocomplete="off">
            </div>
          </div>
          <div style="border-top:1px solid var(--border);padding-top:12px;margin-top:4px;" class="ba-grid-2">
            <div>
              <label class="ba-label" for="admin_email">Admin Email</label>
              <input id="admin_email" name="admin_email" type="email" class="ba-input" style="width:100%;" value="<?= h((string) ($_POST['admin_email'] ?? 'admin@bridgapp.africa')) ?>" required>
            </div>
            <div>
              <label class="ba-label" for="admin_pass">Admin Password (8+ chars)</label>
              <input id="admin_pass" name="admin_pass" type="password" class="ba-input" style="width:100%;" minlength="8" required autocomplete="new-password">
            </div>
          </div>
          <button type="submit" class="ba-btn ba-btn--primary ba-btn--lg" style="width:100%;margin-top:6px;">Install &amp; Fix Everything</button>
        </form>
      <?php endif; ?>
    </section>
  </main>
</body>
</html>
