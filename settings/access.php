<?php
require __DIR__ . '/../required/ui.php';
$me = require_login();
if (!is_super_admin()) { http_response_code(403); exit('Only the owner or a super admin can set access.'); }
$tenant = my_tenant_id($me);
$roles = configurable_roles();   // ['admin','client']
$allCaps = CAPS;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $do = $_POST['do'] ?? '';
    $now = date('Y-m-d H:i:s');
    if ($do === 'roles') {
        foreach ($roles as $r) {
            $sel = array_values(array_intersect($allCaps, (array) ($_POST['role_caps'][$r] ?? [])));
            $caps = implode(',', $sel);
            db_exec("INSERT INTO access_rules (tenant_id, kind, subject, caps, updated_at) VALUES (?, 'role', ?, ?, ?)
                     ON DUPLICATE KEY UPDATE caps = VALUES(caps), updated_at = VALUES(updated_at)", 'isss', [$tenant, $r, $caps, $now]);
        }
        flash('Role access saved.');
        redirect('settings/access.php');
    }
    if ($do === 'user' || $do === 'user_reset') {
        $uid = (int) ($_POST['uid'] ?? 0);
        $t = db_one("SELECT id, email, role, tenant_id FROM users WHERE id = ? LIMIT 1", 'i', [$uid]);
        if (!$t || !can_manage_user($t)) flash('You can\'t set access for that user.', 'err');
        elseif ($do === 'user_reset') { db_exec("DELETE FROM access_rules WHERE tenant_id = ? AND kind = 'user' AND subject = ?", 'is', [my_tenant_id($t), (string) $uid]); flash('Reset to role default.'); }
        else {
            $sel = array_values(array_intersect($allCaps, (array) ($_POST['caps'] ?? [])));
            $caps = implode(',', $sel);
            db_exec("INSERT INTO access_rules (tenant_id, kind, subject, caps, updated_at) VALUES (?, 'user', ?, ?, ?)
                     ON DUPLICATE KEY UPDATE caps = VALUES(caps), updated_at = VALUES(updated_at)", 'isss', [my_tenant_id($t), (string) $uid, $caps, $now]);
            flash('Access saved for ' . $t['email'] . '.');
        }
        redirect('settings/access.php?user=' . $uid);
    }
}

$tabUsers = db_all("SELECT id, name, email, role FROM users WHERE " . tenant_users_sql('', $me) . " AND approved = 1 AND role IN ('admin','client') ORDER BY id DESC");
$pick = (int) ($_GET['user'] ?? 0);
$pickU = $pick ? db_one("SELECT id, name, email, role, tenant_id FROM users WHERE id = ? LIMIT 1", 'i', [$pick]) : null;
if ($pickU && !can_manage_user($pickU)) $pickU = null;

ui_header('Role & user access', 'settings-access');
page_head('Role & user access', 'Decide what each role can open. Owner and super admins always have everything; set the rest here, and override any single user below.');

function cap_grid(string $field, array $on): void {
    foreach (CAPS as $c) {
        $id = $field . '_' . $c;
        echo '<label class="a2-check" style="margin:0"><input type="checkbox" name="' . h($field) . '[]" value="' . h($c) . '"' . (in_array($c, $on, true) ? ' checked' : '') . '><span>' . h(CAP_LABELS[$c] ?? $c) . '</span></label>';
    }
}
?>
<section class="panel">
  <div class="panel-head"><div><h2>Access by role</h2><p>Default access for everyone with that role in your tenant. A per-user override below wins over these.</p></div></div>
  <form method="post" class="panel-body"><?= csrf_field() ?><input type="hidden" name="do" value="roles">
    <?php foreach ($roles as $r): ?>
    <div style="padding:12px 0;border-bottom:1px solid var(--line)">
      <div class="cell-title" style="margin-bottom:8px"><?= h(role_label($r)) ?></div>
      <div style="display:flex;flex-wrap:wrap;gap:14px"><?php cap_grid('role_caps[' . $r . ']', role_caps($r, $tenant)); ?></div>
    </div>
    <?php endforeach; ?>
    <div style="padding-top:14px"><button class="btn"><?= icon('shield') ?>Save role access</button></div>
  </form>
</section>

<section class="panel">
  <div class="panel-head"><div><h2>Per-user access</h2><p>Give one person extra access or take some away, regardless of their role.</p></div></div>
  <form method="get" class="toolbar" style="border:0">
    <div class="f">User<select name="user" onchange="this.form.submit()" style="width:auto">
      <option value="0">— pick a user —</option>
      <?php foreach ($tabUsers as $tu): ?><option value="<?= (int) $tu['id'] ?>" <?= $pick === (int) $tu['id'] ? 'selected' : '' ?>><?= h(($tu['name'] ?: $tu['email']) . ' · ' . role_label($tu['role'])) ?></option><?php endforeach; ?>
    </select></div>
  </form>
  <?php if ($pickU):
      $custom = has_user_access_rule((int) $pickU['id'], my_tenant_id($pickU)); ?>
  <form method="post" class="panel-body" style="border-top:1px solid var(--line)"><?= csrf_field() ?><input type="hidden" name="do" value="user"><input type="hidden" name="uid" value="<?= (int) $pickU['id'] ?>">
    <p class="small" style="margin:0 0 10px"><?= $custom ? 'This user has a custom access set (overriding their role).' : 'Currently using the ' . h(role_label($pickU['role'])) . ' role default. Saving here creates a custom set for this user.' ?></p>
    <div style="display:flex;flex-wrap:wrap;gap:14px"><?php cap_grid('caps', user_caps($pickU)); ?></div>
    <div style="padding-top:14px;display:flex;gap:8px">
      <button class="btn"><?= icon('shield') ?>Save for this user</button>
      <?php if ($custom): ?><button class="btn ghost" name="do" value="user_reset">Reset to role default</button><?php endif; ?>
    </div>
  </form>
  <?php endif; ?>
</section>
<?php ui_footer();
