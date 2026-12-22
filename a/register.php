<?php
require __DIR__ . '/../required/ui.php';
if (current_user()) redirect('dashboard.php');

$error = ''; $name = ''; $email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $name = trim($_POST['name'] ?? ''); $email = trim($_POST['email'] ?? ''); $pass = (string) ($_POST['password'] ?? '');
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Enter your name and a valid email.';
    elseif (strlen($pass) < 8) $error = 'Password must be at least 8 characters.';
    elseif (empty($_POST['terms'])) $error = 'Please accept the Terms of Service.';
    elseif (db_one("SELECT id FROM users WHERE email = ?", 's', [$email])) $error = 'This email is already registered. Log in instead.';
    elseif (is_owner(['email' => $email])) $error = 'This email cannot be registered here.'; // owner address: never claimable by sign-up
    else {
        ensure_tables();
        // self-registered accounts stay pending (approved = 0, no tenant) until the owner / a super admin approves them
        $data = ['name' => $name, 'username' => $name, 'email' => $email, 'password' => password_hash($pass, PASSWORD_DEFAULT),
                 'role' => 'client', 'status' => 1, 'approved' => 0, 'phone' => '', 'address' => '', 'city' => '', 'postal_code' => '',
                 'company_name' => trim($_POST['company'] ?? ''), 'position' => 'Client', 'about_me' => ''];
        $data = array_intersect_key($data, array_flip(table_columns('users')));
        $types = implode('', array_map(fn($v) => is_int($v) ? 'i' : 's', $data));
        if (db_exec("INSERT INTO users (`" . implode('`,`', array_keys($data)) . "`) VALUES (" . rtrim(str_repeat('?,', count($data)), ',') . ")", $types, array_values($data))) {
            redirect('a/login.php?pending=1');
        }
        $error = 'Something went wrong. Please try again.';
    }
}
?><!DOCTYPE html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Create account | AdsTrackio</title>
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
    <h1>Create your account</h1><p class="lead">Free to start. No card needed.</p>
    <?php if ($error): ?><div class="flash err"><?= h($error) ?></div><?php endif; ?>
    <form method="post"><?= csrf_field() ?>
      <div class="field"><label>Your name</label><input type="text" name="name" value="<?= h($name) ?>" required autofocus></div>
      <div class="field"><label>Company <span class="small">(optional)</span></label><input type="text" name="company" value="<?= h($_POST['company'] ?? '') ?>"></div>
      <div class="field"><label>Work email</label><input type="email" name="email" value="<?= h($email) ?>" required autocomplete="email"></div>
      <div class="field"><label>Password</label><input type="password" name="password" required minlength="8" autocomplete="new-password"><div class="help">At least 8 characters.</div></div>
      <div class="field"><label style="display:flex;gap:8px;align-items:flex-start;font-weight:500"><input type="checkbox" name="terms" value="1" style="margin-top:4px"> I agree to the <a href="https://adstrackio.com/terms/" target="_blank">Terms of Service</a> and <a href="https://adstrackio.com/privacy-policy/" target="_blank">Privacy Policy</a>.</label></div>
      <button class="btn block">Create account</button>
    </form>
    <p class="small" style="text-align:center;margin-top:22px">Already have an account? <a href="<?= url('a/login.php') ?>">Log in</a></p>
  </div></div>
</div>
</body></html>
