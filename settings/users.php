<?php
require __DIR__ . '/../required/ui.php';
$me = require_login();
require_admin();
$cols = table_columns('users');
$hasStatus = in_array('status', $cols, true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $do = $_POST['do'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    if ($do === 'add') {
        $name = trim($_POST['name'] ?? ''); $email = trim($_POST['email'] ?? ''); $pass = (string) ($_POST['password'] ?? '');
        $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'client';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 8) {
            flash('Enter a valid email and a password of at least 8 characters.', 'err');
        } elseif (db_one("SELECT id FROM users WHERE email = ?", 's', [$email])) {
            flash('A user with this email already exists.', 'err');
        } else {
            $data = ['name' => $name, 'username' => $name ?: strstr($email, '@', true), 'email' => $email,
                     'password' => password_hash($pass, PASSWORD_DEFAULT), 'role' => $role, 'status' => 1,
                     'phone' => '', 'address' => '', 'city' => '', 'postal_code' => '', 'company_name' => '', 'position' => ucfirst($role), 'about_me' => ''];
            $data = array_intersect_key($data, array_flip($cols));
            $types = implode('', array_map(fn($v) => is_int($v) ? 'i' : 's', $data));
            $ok = db_exec("INSERT INTO users (`" . implode('`,`', array_keys($data)) . "`) VALUES (" . rtrim(str_repeat('?,', count($data)), ',') . ")", $types, array_values($data));
            flash($ok ? "User $email added. Share the email and password with them." : 'Could not add the user.', $ok ? 'ok' : 'err');
        }
    } elseif ($id && $id !== (int) $me['id'] && in_array($do, ['role', 'toggle', 'password', 'delete'], true) && is_super_admin(db_one("SELECT email FROM users WHERE id = ? LIMIT 1", 'i', [$id]) ?: [])) {
        flash('This is the super admin account and cannot be changed here.', 'err');
    } elseif ($id && $id !== (int) $me['id']) {
        if ($do === 'role')    { db_exec("UPDATE users SET role = ? WHERE id = ?", 'si', [($_POST['role'] ?? '') === 'admin' ? 'admin' : 'client', $id]); flash('Role updated.'); }
        if ($do === 'toggle' && $hasStatus) { db_exec("UPDATE users SET status = IF(status = 1, 0, 1) WHERE id = ?", 'i', [$id]); flash('User updated.'); }
        if ($do === 'password') {
            $pass = (string) ($_POST['password'] ?? '');
            if (strlen($pass) < 8) flash('Password must be at least 8 characters.', 'err');
            else { db_exec("UPDATE users SET password = ? WHERE id = ?", 'si', [password_hash($pass, PASSWORD_DEFAULT), $id]); flash('Password reset.'); }
        }
        if ($do === 'delete') { db_exec("DELETE FROM users WHERE id = ?", 'i', [$id]); flash('User deleted. Their links stay in the system.'); }
    } elseif ($id === (int) $me['id']) {
        flash('You cannot change your own account here. Use My profile.', 'err');
    }
    // After adding, stay on Create if it failed (flash err), else go to All users.
    $backTab = ($do === 'add' && ($_SESSION['flash'][0] ?? '') === 'err') ? 'create' : 'all';
    redirect('settings/users.php?tab=' . $backTab);
}

$super = is_super_admin();
$users = db_all("SELECT u.*, (SELECT COUNT(*) FROM campaigns c WHERE c.user_id = u.id) links FROM users u " . ($super ? "" : "WHERE COALESCE(u.role, '') <> 'publisher' ") . "ORDER BY u.id DESC");
ui_header('Team members', 'settings-users');
page_head('Team members', $super ? 'Admins see every link and report. Members see only their own. As super admin you can also log in as any user to view their account.' : 'Admins see every link and report. Members see only their own.');
$tab = ($_GET['tab'] ?? 'all') === 'create' ? 'create' : 'all';
?>
<nav class="tabs">
  <a href="<?= url('settings/users.php?tab=all') ?>" class="<?= $tab === 'all' ? 'on' : '' ?>">All users</a>
  <a href="<?= url('settings/users.php?tab=create') ?>" class="<?= $tab === 'create' ? 'on' : '' ?>">Create user</a>
</nav>
<?php if ($tab === 'create'): ?>
<section class="panel">
  <div class="panel-head"><div><h2>Add a user</h2><p>Share the email and password with them after you add them.</p></div></div>
  <form method="post" class="toolbar" style="border:0"><?= csrf_field() ?><input type="hidden" name="do" value="add">
    <div class="f">Name<input type="text" name="name" placeholder="Full name"></div>
    <div class="f">Email<input type="email" name="email" required placeholder="name@company.com"></div>
    <div class="f">Password<input type="text" name="password" required minlength="8" placeholder="At least 8 characters"></div>
    <div class="f">Role<select name="role"><option value="client">Member</option><option value="admin">Admin</option></select></div>
    <button class="btn"><?= icon('plus') ?>Add user</button>
  </form>
</section>
<?php endif; ?>
<?php if ($tab === 'all'): ?>
<section class="panel">
  <div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>User</th><th>Role</th><?php if ($hasStatus): ?><th>Status</th><?php endif; ?><th class="num">Links</th><th>Actions</th></tr></thead>
    <tbody><?php foreach ($users as $u): $self = (int) $u['id'] === (int) $me['id']; ?><tr>
      <td><div style="display:flex;gap:10px;align-items:center"><div class="avatar" style="width:30px;height:30px;flex-basis:30px;font-size:12px"><?= h(strtoupper(mb_substr(display_name($u), 0, 1))) ?></div><div><span class="cell-title"><?= h(display_name($u)) ?><?= $self ? ' (you)' : '' ?></span><span class="small"><?= h($u['email']) ?>, ID <?= (int) $u['id'] ?></span></div></div></td>
      <?php $usuper = is_super_admin($u); $rlabel = $usuper ? 'Super admin' : (($u['role'] ?? '') === 'admin' ? 'Admin' : (($u['role'] ?? '') === 'publisher' ? 'Publisher' : 'Member')); ?>
      <td><?php if ($self || $usuper || ($u['role'] ?? '') === 'publisher'): ?><?= $rlabel ?><?php else: ?>
        <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="do" value="role"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
          <select name="role" onchange="this.form.submit()" style="width:auto;padding:6px 8px" aria-label="Role"><option value="client">Member</option><option value="admin" <?= ($u['role'] ?? '') === 'admin' ? 'selected' : '' ?>>Admin</option></select></form><?php endif; ?></td>
      <?php if ($hasStatus): ?><td><?= (string) $u['status'] === '0' ? '<span class="pill off"><span class="dot"></span>Disabled</span>' : '<span class="pill live"><span class="dot"></span>Active</span>' ?></td><?php endif; ?>
      <td class="num"><?= (int) $u['links'] ?></td>
      <td><?php if (!$self && $usuper): ?><span class="small">Protected account</span>
      <?php elseif (!$self): ?><div class="actions" style="flex-wrap:nowrap">
        <?php if ($super): ?><form method="post" action="<?= url('impersonate.php') ?>" style="margin:0"><?= csrf_field() ?><input type="hidden" name="do" value="start"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><button class="btn sm" title="Log in as this user to view their account"><?= icon('out') ?>Log in as</button></form><?php endif; ?>
        <?php if ($hasStatus): ?><form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="do" value="toggle"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><button class="btn ghost sm"><?= (string) $u['status'] === '0' ? 'Enable' : 'Disable' ?></button></form><?php endif; ?>
        <form method="post" style="margin:0;display:flex;gap:6px"><?= csrf_field() ?><input type="hidden" name="do" value="password"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><input type="text" name="password" placeholder="New password" minlength="8" required style="width:150px;padding:6px 8px" aria-label="New password"><button class="btn ghost sm">Reset</button></form>
        <form method="post" style="margin:0" data-confirm="Delete <?= h($u['email']) ?>? Their links stay."><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><button class="btn danger sm">Delete</button></form>
      </div><?php endif; ?></td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
</section>
<?php endif; ?>
<?php ui_footer();
