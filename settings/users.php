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
    redirect('settings/users.php');
}

$users = db_all("SELECT u.*, (SELECT COUNT(*) FROM campaigns c WHERE c.user_id = u.id) links FROM users u ORDER BY u.id DESC");
ui_header('Users', 'settings-users', 'Admins see every link. Clients see only their own links and reports.');
?>
<div class="card form">
  <h2>Add a user</h2>
  <form method="post" class="filters" style="margin:12px 0 0"><?= csrf_field() ?><input type="hidden" name="do" value="add">
    <div class="f">Name<input type="text" name="name" placeholder="Full name"></div>
    <div class="f">Email<input type="email" name="email" required placeholder="name@company.com"></div>
    <div class="f">Password<input type="text" name="password" required minlength="8" placeholder="Min 8 characters"></div>
    <div class="f">Role<select name="role"><option value="client">Client</option><option value="admin">Admin</option></select></div>
    <button class="btn"><?= icon('plus') ?>Add user</button>
  </form>
</div>
<div class="tbl-wrap"><table>
  <thead><tr><th>User</th><th>Role</th><?php if ($hasStatus): ?><th>Status</th><?php endif; ?><th class="num">Links</th><th>Actions</th></tr></thead>
  <tbody><?php foreach ($users as $u): $self = (int) $u['id'] === (int) $me['id']; ?><tr>
    <td><b><?= h(display_name($u)) ?></b><div class="small"><?= h($u['email']) ?> &middot; ID <?= (int) $u['id'] ?></div></td>
    <td><?php if ($self): ?><?= h(ucfirst($u['role'] ?? 'client')) ?> (you)<?php else: ?>
      <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="do" value="role"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
        <select name="role" onchange="this.form.submit()" style="width:auto;padding:6px 8px"><option value="client">Client</option><option value="admin" <?= ($u['role'] ?? '') === 'admin' ? 'selected' : '' ?>>Admin</option></select></form><?php endif; ?></td>
    <?php if ($hasStatus): ?><td><?= (string) $u['status'] === '0' ? '<span class="badge b-paused">Disabled</span>' : '<span class="badge b-active">Active</span>' ?></td><?php endif; ?>
    <td class="num"><?= (int) $u['links'] ?></td>
    <td><?php if (!$self): ?><div class="actions">
      <?php if ($hasStatus): ?><form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="do" value="toggle"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><button class="btn ghost sm"><?= (string) $u['status'] === '0' ? 'Enable' : 'Disable' ?></button></form><?php endif; ?>
      <form method="post" style="margin:0;display:flex;gap:6px"><?= csrf_field() ?><input type="hidden" name="do" value="password"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><input type="text" name="password" placeholder="New password" minlength="8" required style="width:150px;padding:6px 8px"><button class="btn ghost sm">Reset</button></form>
      <form method="post" style="margin:0" data-confirm="Delete <?= h($u['email']) ?>?"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><button class="btn danger sm">Delete</button></form>
    </div><?php endif; ?></td>
  </tr><?php endforeach; ?></tbody>
</table></div>
<?php ui_footer();
