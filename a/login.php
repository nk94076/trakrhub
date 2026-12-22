<?php
require __DIR__ . '/../required/ui.php';
if (current_user()) redirect('dashboard.php');

$error = '';
$email = $_COOKIE['user_email'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $email = trim($_POST['email'] ?? '');
    $user = db_one("SELECT * FROM users WHERE email = ? LIMIT 1", 's', [$email]);
    if ($user && password_verify((string) ($_POST['password'] ?? ''), $user['password'])) {
        if (!is_owner($user) && isset($user['approved']) && (string) $user['approved'] === '0') {
            $error = 'Your account is awaiting approval. You\'ll be able to log in once the owner or a super admin approves it.';
        } elseif (!is_owner($user) && isset($user['status']) && (string) $user['status'] === '0') {
            $error = 'Your account is disabled. Contact your admin.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['role'] = $user['role'] ?? 'client';
            ensure_tables();
            log_login((int) $user['id'], (string) $user['email']);
            if (!empty($_POST['remember'])) setcookie('user_email', $user['email'], ['expires' => time() + 2592000, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
            redirect('dashboard.php');
        }
    } else {
        $error = 'Wrong email or password.';
    }
}
?><!DOCTYPE html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Log in | AdsTrackio</title>
<link rel="icon" href="https://adstrackio.com/assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= url('ui/app.css') ?>?v=14"><meta name="robots" content="noindex">
</head><body>
<div class="auth">
  <div class="auth-art">
    <a class="brand" style="padding:0" href="https://adstrackio.com/"><?= logo_svg() ?>AdsTrackio</a>
    <div>
      <h2>Know where every ad click goes.</h2>
      <p>Each click is recorded with its GCLID, device and location, then sent on with one fast, transparent redirect.</p>
      <div class="route">
        <div class="node"><div class="t">Click</div><div class="v">Google Ads</div></div><div class="wire"></div>
        <div class="node core"><div class="t">Recorded</div><div class="v">AdsTrackio</div></div><div class="wire"></div>
        <div class="node"><div class="t">Lands on</div><div class="v">Your page</div></div>
      </div>
    </div>
    <div class="foot">&copy; <?= date('Y') ?> AdsTrackio. <a href="https://adstrackio.com/privacy-policy/">Privacy</a>, <a href="https://adstrackio.com/terms/">Terms</a></div>
  </div>
  <div class="auth-form"><div class="auth-box">
    <h1>Log in</h1><p class="lead">Welcome back. Enter your email and password.</p>
    <?php if ($error): ?><div class="flash err"><?= h($error) ?></div><?php endif; ?>
    <?php if (isset($_GET['disabled'])): ?><div class="flash err">Your account is disabled. Contact your admin.</div><?php endif; ?>
    <?php if (isset($_GET['pending'])): ?><div class="flash err">Your account is awaiting approval. You'll get access once the owner or a super admin approves it.</div><?php endif; ?>
    <?php show_flash(); ?>
    <form method="post"><?= csrf_field() ?>
      <div class="field"><label>Email</label><input type="email" name="email" value="<?= h($email) ?>" required autofocus autocomplete="email"></div>
      <div class="field"><label>Password</label><input type="password" name="password" required autocomplete="current-password"></div>
      <div class="field" style="display:flex;justify-content:space-between;align-items:center">
        <label style="display:flex;gap:8px;align-items:center;font-weight:500;margin:0"><input type="checkbox" name="remember" value="1"> Remember my email</label>
        <a class="small" href="https://adstrackio.com/contact/">Forgot password?</a></div>
      <button class="btn block">Log in</button>
    </form>
    <p class="small" style="text-align:center;margin-top:22px">New to AdsTrackio? <a href="<?= url('a/register.php') ?>">Create an account</a></p>
  </div></div>
</div>
</body></html>
