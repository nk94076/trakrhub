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
auth_open('Log in'); ?>
    <div class="a2-mark"></div>
    <h1>Welcome back</h1><p class="a2-lead">Log in to see your clicks, conversions and partners.</p>
    <?php if ($error): ?><div class="flash err"><?= h($error) ?></div><?php endif; ?>
    <?php if (isset($_GET['disabled'])): ?><div class="flash err">Your account is disabled. Contact your admin.</div><?php endif; ?>
    <?php if (isset($_GET['pending'])): ?><div class="flash err">Your account is awaiting approval. You'll get access once the owner or a super admin approves it.</div><?php endif; ?>
    <?php show_flash(); ?>
    <form method="post"><?= csrf_field() ?>
      <div class="field"><label for="em">Email</label><input id="em" type="email" name="email" value="<?= h($email) ?>" required autofocus autocomplete="email" placeholder="you@company.com"></div>
      <div class="field"><label for="pw">Password <a class="a2-link" href="https://adzvio.com/contact/">Forgot?</a></label><input id="pw" type="password" name="password" required autocomplete="current-password"></div>
      <label class="a2-check"><input type="checkbox" name="remember" value="1"><span>Remember my email on this device</span></label>
      <button class="btn block a2-btn">Log in</button>
    </form>
    <p class="a2-alt">New to <?= h(app_brand()) ?>? <a href="<?= url('a/register.php') ?>">Create a free account</a></p>
<?php auth_close();
