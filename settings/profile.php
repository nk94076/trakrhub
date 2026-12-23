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
        if (is_owner(['email' => $email]) && !is_owner($me)) { flash('This email is reserved for the owner.', 'err'); redirect('settings/profile.php'); }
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
page_head('My profile', 'Your login details and account IDs.');
?>
<div class="cols c-2">
  <section class="panel">
    <div class="panel-head"><div><h2>Account details</h2><p>Your name and the email you log in with.</p></div></div>
    <form method="post" class="panel-body"><?= csrf_field() ?><input type="hidden" name="form" value="profile">
      <?php if (in_array('name', $cols, true)): ?><div class="field"><label for="pn">Name</label><input id="pn" type="text" name="name" value="<?= h($me['name'] ?? '') ?>"></div><?php endif; ?>
      <div class="field"><label for="pe">Email</label><input id="pe" type="email" name="email" value="<?= h($me['email']) ?>" required></div>
      <?php if (in_array('company_name', $cols, true)): ?><div class="field"><label for="pc">Company</label><input id="pc" type="text" name="company_name" value="<?= h($me['company_name'] ?? '') ?>"></div><?php endif; ?>
      <button class="btn">Save details</button>
    </form>
  </section>
  <section class="panel">
    <div class="panel-head"><div><h2>Password</h2><p>Use at least 8 characters.</p></div></div>
    <form method="post" class="panel-body"><?= csrf_field() ?><input type="hidden" name="form" value="password">
      <div class="field"><label for="p1">Current password</label><input id="p1" type="password" name="current" required autocomplete="current-password"></div>
      <div class="field"><label for="p2">New password</label><input id="p2" type="password" name="new" required minlength="8" autocomplete="new-password"></div>
      <div class="field"><label for="p3">Repeat new password</label><input id="p3" type="password" name="confirm" required minlength="8" autocomplete="new-password"></div>
      <button class="btn">Change password</button>
    </form>
  </section>
</div>
<section class="panel">
  <div class="panel-head"><div><h2>Account IDs</h2><p>Support may ask for these.</p></div></div>
  <div class="panel-body"><dl class="kv"><dt>User ID (aff_id)</dt><dd class="mono"><?= $uid ?></dd><dt>Role</dt><dd><?= role_label(user_role()) ?></dd><dt>Tracking domain</dt><dd class="mono"><?= h(tracker_base_url()) ?></dd></dl></div>
</section>
<?php ui_footer();
