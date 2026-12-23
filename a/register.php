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
auth_open('Create account'); ?>
    <div class="a2-mark"></div>
    <h1>Create your account</h1><p class="a2-lead">Free to start. No card needed.</p>
    <?php if ($error): ?><div class="flash err"><?= h($error) ?></div><?php endif; ?>
    <form method="post"><?= csrf_field() ?>
      <div class="a2-two">
        <div class="field"><label for="nm">Your name</label><input id="nm" type="text" name="name" value="<?= h($name) ?>" required autofocus></div>
        <div class="field"><label for="co">Company <span class="small">(optional)</span></label><input id="co" type="text" name="company" value="<?= h($_POST['company'] ?? '') ?>"></div>
      </div>
      <div class="field"><label for="em">Work email</label><input id="em" type="email" name="email" value="<?= h($email) ?>" required autocomplete="email" placeholder="you@company.com"></div>
      <div class="field"><label for="pw">Password</label><input id="pw" type="password" name="password" required minlength="8" autocomplete="new-password"><div class="help">At least 8 characters.</div></div>
      <label class="a2-check"><input type="checkbox" name="terms" value="1"><span>I agree to the <a href="https://adzvio.com/terms/" target="_blank">Terms</a> and <a href="https://adzvio.com/privacy-policy/" target="_blank">Privacy Policy</a></span></label>
      <button class="btn block a2-btn">Create account</button>
    </form>
    <p class="a2-alt">Already have an account? <a href="<?= url('a/login.php') ?>">Log in</a></p>
<?php auth_close();
