<?php
require __DIR__ . '/../required/ui.php';
$me = require_login();
$cols = table_columns('users');
$uid = (int) $me['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if (($_POST['form'] ?? '') === 'profile') {
        $name  = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $company = trim($_POST['company_name'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { flash('Enter a valid email address.', 'err'); redirect('settings/profile.php'); }
        if (db_one("SELECT id FROM users WHERE email = ? AND id <> ?", 'si', [$email, $uid])) { flash('Another account already uses this email.', 'err'); redirect('settings/profile.php'); }
        $data = array_intersect_key(['name' => $name, 'email' => $email, 'company_name' => $company], array_flip($cols));
        $set = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($data)));
        db_exec("UPDATE users SET $set WHERE id = ?", str_repeat('s', count($data)) . 'i', array_merge(array_values($data), [$uid]));
        $_SESSION['user_email'] = $email;
        flash('Profile saved.');
    }
    if (($_POST['form'] ?? '') === 'password') {
        $cur = (string) ($_POST['current'] ?? ''); $new = (string) ($_POST['new'] ?? '');
        if (!password_verify($cur, $me['password'])) flash('Current password is wrong.', 'err');
        elseif (strlen($new) < 8) flash('New password must be at least 8 characters.', 'err');
        elseif ($new !== ($_POST['confirm'] ?? '')) flash('The two new passwords do not match.', 'err');
        else { db_exec("UPDATE users SET password = ? WHERE id = ?", 'si', [password_hash($new, PASSWORD_DEFAULT), $uid]); flash('Password changed.'); }
    }
    redirect('settings/profile.php');
}

ui_header('My profile', 'settings-profile');
?>
<div class="grid g2">
  <div class="card">
    <h2>Account details</h2><p class="sub">Your name and the email you log in with.</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="form" value="profile">
      <?php if (in_array('name', $cols, true)): ?><div class="field"><label>Name</label><input type="text" name="name" value="<?= h($me['name'] ?? '') ?>"></div><?php endif; ?>
      <div class="field"><label>Email</label><input type="email" name="email" value="<?= h($me['email']) ?>" required></div>
      <?php if (in_array('company_name', $cols, true)): ?><div class="field"><label>Company</label><input type="text" name="company_name" value="<?= h($me['company_name'] ?? '') ?>"></div><?php endif; ?>
      <button class="btn">Save</button>
    </form>
  </div>
  <div class="card">
    <h2>Change password</h2><p class="sub">Use at least 8 characters.</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="form" value="password">
      <div class="field"><label>Current password</label><input type="password" name="current" required autocomplete="current-password"></div>
      <div class="field"><label>New password</label><input type="password" name="new" required minlength="8" autocomplete="new-password"></div>
      <div class="field"><label>Repeat new password</label><input type="password" name="confirm" required minlength="8" autocomplete="new-password"></div>
      <button class="btn">Change password</button>
    </form>
  </div>
</div>
<div class="card">
  <h2>Your IDs</h2><p class="sub">Support may ask for these.</p>
  <dl class="kv"><dt>User ID (aff_id)</dt><dd><?= $uid ?></dd><dt>Role</dt><dd><?= h(ucfirst($me['role'] ?? 'client')) ?></dd><dt>Tracking domain</dt><dd><?= h(tracker_base_url()) ?></dd></dl>
</div>
<?php ui_footer();
