<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/ui.php';

start_secure_session();

if (current_user()) {
    header('Location: /dashboard.php');
    exit;
}

$error = '';
$emailValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Security check expired. Please refresh and try again.';
    } else {
        $emailValue = trim((string) ($_POST['email'] ?? ''));
        $password   = (string) ($_POST['password'] ?? '');
        $res = attempt_login($emailValue, $password);
        if ($res['ok']) {
            header('Location: /dashboard.php');
            exit;
        }
        $error = $res['error'] ?? 'Unable to sign in.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign in · BridgApp CRM</title>
  <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Geist+Mono:wght@400;500;600;700&family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/bridgapp-ui.css">
  <script>
    (function(){try{if(localStorage.getItem('bridgapp_theme')==='dark'){document.documentElement.classList.add('dark');}}catch(e){}})();
  </script>
</head>
<body>
<div class="ba-shell-outer" style="display:grid;place-items:center;">
  <main style="width:100%;max-width:420px;" class="rise">
    <section class="ba-card" style="padding:28px;">
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:22px;">
        <img src="/assets/img/bridgapp-logo.png" alt="BridgApp" style="height:30px;width:auto;">
        <button type="button" class="ba-btn ba-btn--ghost ba-btn--sm" data-theme-toggle aria-label="Toggle dark mode">
          <?= ui_icon('moon', 16) ?>
        </button>
      </div>
      <h1 class="ba-title" style="font-size:24px;">Sales &amp; Team Ledger</h1>
      <p style="margin:6px 0 22px;font-size:13.5px;color:var(--text-muted);">Sign in with your BridgApp company email to access crm.bridgapp.africa.</p>

      <?php if ($error !== ''): ?>
        <div role="alert" style="margin-bottom:14px;padding:10px 12px;border-radius:12px;background:var(--danger-bg);color:var(--danger);font-size:13px;font-weight:500;">
          <?= e($error) ?>
        </div>
      <?php endif; ?>

      <form method="post" action="/index.php" style="display:grid;gap:14px;">
        <?= csrf_field() ?>
        <div>
          <label class="ba-label" for="email">Work email</label>
          <input id="email" name="email" type="email" class="ba-input" style="width:100%;" placeholder="you@bridgapp.africa" value="<?= e($emailValue) ?>" required autocomplete="username">
        </div>
        <div>
          <label class="ba-label" for="password">Password</label>
          <input id="password" name="password" type="password" class="ba-input" style="width:100%;" placeholder="••••••••" required autocomplete="current-password">
        </div>
        <button type="submit" class="ba-btn ba-btn--primary ba-btn--md" style="width:100%;margin-top:4px;">Sign in</button>
      </form>

      <div style="margin-top:20px;padding-top:14px;border-top:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;">
        <span class="ba-microlabel">UI preview</span>
        <a href="/ui-kit.php" style="font-size:13px;font-weight:500;">Open Active UI Kit →</a>
      </div>
    </section>
  </main>
</div>
<script src="/assets/js/bridgapp-ui.js"></script>
</body>
</html>
