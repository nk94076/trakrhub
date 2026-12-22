<?php
require __DIR__ . '/../required/ui.php';
$me = require_login();
require_admin();
global $conn;
$cols = table_columns('users');
$hasStatus = in_array('status', $cols, true);
$canCreate = creatable_roles($me);           // roles this user may assign
$linksSub = "(SELECT COUNT(*) FROM campaigns c WHERE c.user_id = u.id)";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $do = $_POST['do'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($do === 'add') {
        $name = trim($_POST['name'] ?? ''); $email = trim($_POST['email'] ?? ''); $pass = (string) ($_POST['password'] ?? '');
        $want = (string) ($_POST['role'] ?? 'client');
        $role = in_array($want, $canCreate, true) ? $want : 'client';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 8) {
            flash('Enter a valid email and a password of at least 8 characters.', 'err');
        } elseif (is_owner(['email' => $email])) {
            flash('This email is reserved for the owner.', 'err');
        } elseif (db_one("SELECT id FROM users WHERE email = ?", 's', [$email])) {
            flash('A user with this email already exists.', 'err');
        } else {
            $isSuper = $role === 'super_admin';
            $data = ['name' => $name, 'username' => $name ?: strstr($email, '@', true), 'email' => $email,
                     'password' => password_hash($pass, PASSWORD_DEFAULT), 'role' => $role, 'status' => 1, 'approved' => 1,
                     'created_by' => (int) $me['id'], 'tenant_id' => $isSuper ? 0 : my_tenant_id($me),
                     'phone' => '', 'address' => '', 'city' => '', 'postal_code' => '', 'company_name' => '', 'position' => role_label($role), 'about_me' => ''];
            $data = array_intersect_key($data, array_flip($cols));
            $types = implode('', array_map(fn($v) => is_int($v) ? 'i' : 's', $data));
            $ok = db_exec("INSERT INTO users (`" . implode('`,`', array_keys($data)) . "`) VALUES (" . rtrim(str_repeat('?,', count($data)), ',') . ")", $types, array_values($data));
            if ($ok && $isSuper) { $nid = (int) $conn->insert_id; db_exec("UPDATE users SET tenant_id = ? WHERE id = ?", 'ii', [$nid, $nid]); }
            flash($ok ? role_label($role) . " $email added. Share the email and password with them." : 'Could not add the user.', $ok ? 'ok' : 'err');
        }
    }
    elseif ($do === 'approve' || $do === 'reject') {
        if (!is_super_admin()) { flash('Only the owner or a super admin can handle registrations.', 'err'); }
        else {
            $t = db_one("SELECT * FROM users WHERE id = ? LIMIT 1", 'i', [$id]);
            if (!$t || (string) ($t['approved'] ?? '1') !== '0') flash('That registration has already been handled.', 'err');
            elseif ($do === 'reject') { db_exec("DELETE FROM users WHERE id = ? AND approved = 0", 'i', [$id]); flash('Registration rejected and removed.'); }
            else {
                $want = (string) ($_POST['role'] ?? 'client');
                $role = in_array($want, $canCreate, true) ? $want : 'client';
                $tenant = ($role === 'super_admin') ? $id : my_tenant_id($me);
                db_exec("UPDATE users SET role = ?, approved = 1, status = 1, created_by = ?, tenant_id = ? WHERE id = ?", 'siii', [$role, (int) $me['id'], $tenant, $id]);
                flash('User approved as ' . role_label($role) . '.');
            }
        }
    }
    elseif ($id && $id !== (int) $me['id'] && in_array($do, ['role', 'toggle', 'password', 'delete'], true)) {
        $t = db_one("SELECT id, email, role, tenant_id FROM users WHERE id = ? LIMIT 1", 'i', [$id]);
        if (!$t || !can_manage_user($t)) {
            flash('You can\'t manage this account.', 'err');
        } else {
            if ($do === 'role') {
                $want = (string) ($_POST['role'] ?? '');
                if (in_array($want, $canCreate, true)) {
                    db_exec("UPDATE users SET role = ? WHERE id = ?", 'si', [$want, $id]);
                    if ($want === 'super_admin') db_exec("UPDATE users SET tenant_id = id WHERE id = ?", 'i', [$id]);
                    flash('Role updated.');
                } else flash('That role is above what you can assign.', 'err');
            }
            if ($do === 'toggle' && $hasStatus) { db_exec("UPDATE users SET status = IF(status = 1, 0, 1) WHERE id = ?", 'i', [$id]); flash('User updated.'); }
            if ($do === 'password') {
                $pass = (string) ($_POST['password'] ?? '');
                if (strlen($pass) < 8) flash('Password must be at least 8 characters.', 'err');
                else { db_exec("UPDATE users SET password = ? WHERE id = ?", 'si', [password_hash($pass, PASSWORD_DEFAULT), $id]); flash('Password reset.'); }
            }
            if ($do === 'delete') { db_exec("DELETE FROM users WHERE id = ?", 'i', [$id]); flash('User deleted. Their links stay in the system.'); }
        }
    }
    elseif ($id === (int) $me['id']) {
        flash('You cannot change your own account here. Use My profile.', 'err');
    }
    $backTab = in_array($do, ['approve', 'reject'], true) ? 'pending'
             : (($do === 'add' && ($_SESSION['flash'][0] ?? '') === 'err') ? 'create' : 'all');
    redirect('settings/users.php?tab=' . $backTab);
}

// ----- data for the view -----
if (is_owner()) {
    $users = db_all("SELECT u.*, $linksSub links FROM users u WHERE u.approved = 1 ORDER BY u.id DESC");
} else {
    $users = db_all("SELECT u.*, $linksSub links FROM users u WHERE u.approved = 1 AND u.tenant_id = ? ORDER BY u.id DESC", 'i', [my_tenant_id($me)]);
}
$pending = is_super_admin() ? db_all("SELECT u.*, $linksSub links FROM users u WHERE u.approved = 0 ORDER BY u.id DESC") : [];
$pendN = count($pending);

$tab = $_GET['tab'] ?? 'all';
if ($tab === 'pending' && !is_super_admin()) $tab = 'all';
if ($tab === 'create' && !$canCreate) $tab = 'all';
if (!in_array($tab, ['all', 'create', 'pending'], true)) $tab = 'all';

ui_header('Team members', 'settings-users');
page_head('Team members', 'Owner → super admins → admins → team. Each super admin sees only their own account, unless the owner shares another one with them.');
?>
<nav class="tabs">
  <a href="<?= url('settings/users.php?tab=all') ?>" class="<?= $tab === 'all' ? 'on' : '' ?>">All users</a>
  <?php if ($canCreate): ?><a href="<?= url('settings/users.php?tab=create') ?>" class="<?= $tab === 'create' ? 'on' : '' ?>">Create user</a><?php endif; ?>
  <?php if (is_super_admin()): ?><a href="<?= url('settings/users.php?tab=pending') ?>" class="<?= $tab === 'pending' ? 'on' : '' ?>">Pending approvals<?php if ($pendN): ?> <span class="pill off" style="margin-left:4px"><?= $pendN ?></span><?php endif; ?></a><?php endif; ?>
</nav>

<?php if ($tab === 'create'): ?>
<section class="panel">
  <div class="panel-head"><div><h2>Add a user</h2><p>They get access right away. Share the email and password with them after you add them.</p></div></div>
  <form method="post" class="toolbar" style="border:0"><?= csrf_field() ?><input type="hidden" name="do" value="add">
    <div class="f">Name<input type="text" name="name" placeholder="Full name"></div>
    <div class="f">Email<input type="email" name="email" required placeholder="name@company.com"></div>
    <div class="f">Password<input type="text" name="password" required minlength="8" placeholder="At least 8 characters"></div>
    <div class="f">Role<select name="role"><?php foreach ($canCreate as $r): ?><option value="<?= $r ?>"><?= role_label($r) ?></option><?php endforeach; ?></select></div>
    <button class="btn"><?= icon('plus') ?>Add user</button>
  </form>
</section>
<?php endif; ?>

<?php if ($tab === 'pending'): ?>
<section class="panel">
  <div class="panel-head"><div><h2>Pending approvals</h2><p>People who registered themselves. They can't access anything until you approve them and pick what role (access) they get.</p></div></div>
  <?php if (!$pending): ?><div class="empty" style="padding:26px">No pending registrations right now.</div>
  <?php else: ?><div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>User</th><th>Registered</th><th>Approve as</th><th>Actions</th></tr></thead>
    <tbody><?php foreach ($pending as $u): ?><tr>
      <td><div style="display:flex;gap:10px;align-items:center"><div class="avatar" style="width:30px;height:30px;flex-basis:30px;font-size:12px"><?= h(strtoupper(mb_substr(display_name($u), 0, 1))) ?></div><div><span class="cell-title"><?= h(display_name($u)) ?></span><span class="small"><?= h($u['email']) ?><?= !empty($u['company_name']) ? ' · ' . h($u['company_name']) : '' ?></span></div></div></td>
      <td class="small"><?= h($u['created_at'] ?? $u['date_created'] ?? '') ?></td>
      <td><form method="post" style="margin:0;display:flex;gap:6px" id="apf<?= (int) $u['id'] ?>"><?= csrf_field() ?><input type="hidden" name="do" value="approve"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
        <select name="role" style="width:auto;padding:6px 8px" aria-label="Role"><?php foreach ($canCreate as $r): ?><option value="<?= $r ?>" <?= $r === 'client' ? 'selected' : '' ?>><?= role_label($r) ?></option><?php endforeach; ?></select>
        <button class="btn sm">Approve</button></form></td>
      <td><form method="post" style="margin:0" data-confirm="Reject and delete <?= h($u['email']) ?>?"><?= csrf_field() ?><input type="hidden" name="do" value="reject"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><button class="btn danger sm">Reject</button></form></td>
    </tr><?php endforeach; ?></tbody>
  </table></div><?php endif; ?>
</section>
<?php endif; ?>

<?php if ($tab === 'all'): ?>
<section class="panel">
  <div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>User</th><th>Role</th><?php if ($hasStatus): ?><th>Status</th><?php endif; ?><th class="num">Links</th><th>Actions</th></tr></thead>
    <tbody><?php foreach ($users as $u): $self = (int) $u['id'] === (int) $me['id']; $manage = !$self && can_manage_user($u); $rlabel = role_label(user_role($u)); ?><tr>
      <td><div style="display:flex;gap:10px;align-items:center"><div class="avatar" style="width:30px;height:30px;flex-basis:30px;font-size:12px"><?= h(strtoupper(mb_substr(display_name($u), 0, 1))) ?></div><div><span class="cell-title"><?= h(display_name($u)) ?><?= $self ? ' (you)' : '' ?></span><span class="small"><?= h($u['email']) ?>, ID <?= (int) $u['id'] ?></span></div></div></td>
      <td><?php if ($manage && user_role($u) !== 'owner'): ?>
        <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="do" value="role"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
          <select name="role" onchange="this.form.submit()" style="width:auto;padding:6px 8px" aria-label="Role"><?php foreach ($canCreate as $r): ?><option value="<?= $r ?>" <?= user_role($u) === $r ? 'selected' : '' ?>><?= role_label($r) ?></option><?php endforeach; ?></select></form>
        <?php else: ?><?= $rlabel ?><?php endif; ?></td>
      <?php if ($hasStatus): ?><td><?= (string) $u['status'] === '0' ? '<span class="pill off"><span class="dot"></span>Disabled</span>' : '<span class="pill live"><span class="dot"></span>Active</span>' ?></td><?php endif; ?>
      <td class="num"><?= (int) $u['links'] ?></td>
      <td><?php if ($self): ?><span class="small">This is you</span>
      <?php elseif (!$manage): ?><span class="small">Protected account</span>
      <?php else: ?><div class="actions" style="flex-wrap:nowrap">
        <?php if (is_super_admin()): ?><form method="post" action="<?= url('impersonate.php') ?>" style="margin:0"><?= csrf_field() ?><input type="hidden" name="do" value="start"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><button class="btn sm" title="Log in as this user to view their account"><?= icon('out') ?>Log in as</button></form><?php endif; ?>
        <?php if (is_super_admin() && in_array(user_role($u), ['admin', 'client'], true)): ?><a class="btn ghost sm" href="<?= url('settings/access.php?user=' . (int) $u['id']) ?>" title="Set what this user can access"><?= icon('shield') ?>Access</a><?php endif; ?>
        <?php if ($hasStatus): ?><form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="do" value="toggle"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><button class="btn ghost sm"><?= (string) $u['status'] === '0' ? 'Enable' : 'Disable' ?></button></form><?php endif; ?>
        <form method="post" style="margin:0;display:flex;gap:6px"><?= csrf_field() ?><input type="hidden" name="do" value="password"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><input type="text" name="password" placeholder="New password" minlength="8" required style="width:150px;padding:6px 8px" aria-label="New password"><button class="btn ghost sm">Reset</button></form>
        <form method="post" style="margin:0" data-confirm="Delete <?= h($u['email']) ?>? Their links stay."><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><button class="btn danger sm">Delete</button></form>
      </div><?php endif; ?></td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
</section>
<?php endif; ?>
<?php ui_footer();
