<?php
require __DIR__ . '/../required/ui.php';
$me = require_login();
if (!is_owner()) { http_response_code(403); exit('Only the owner can share account data.'); }

$supers = db_all("SELECT id, name, username, email, role FROM users WHERE role = 'super_admin' AND approved = 1 ORDER BY COALESCE(NULLIF(name,''), email)");
$supers = array_values(array_filter($supers, fn($u) => !is_owner($u)));
$viewers = array_column($supers, null, 'id');
$accounts = [(int) $me['id'] => $me] + $viewers;      // what can be shared: the owner's own account or a super admin's

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $viewer = (int) ($_POST['viewer_id'] ?? 0); $tenant = (int) ($_POST['tenant_id'] ?? 0);
    if (($_POST['do'] ?? '') === 'remove') {
        db_exec("DELETE FROM data_shares WHERE viewer_id = ? AND tenant_id = ?", 'ii', [$viewer, $tenant]);
        flash('Sharing stopped. They can no longer see that account.');
    } elseif (!isset($viewers[$viewer], $accounts[$tenant])) {
        flash('Pick an account and a super admin.', 'err');
    } elseif ($viewer === $tenant) {
        flash('They can already see their own account. Pick a different super admin.', 'err');
    } else {
        db_exec("INSERT IGNORE INTO data_shares (viewer_id, tenant_id, created_at) VALUES (?, ?, ?)", 'iis', [$viewer, $tenant, date('Y-m-d H:i:s')]);
        flash(display_name($viewers[$viewer]) . ' can now view ' . ($tenant === (int) $me['id'] ? 'your account' : 'the account of ' . display_name($accounts[$tenant])) . '.');
    }
    redirect('settings/shares.php');
}

$rows = db_all("SELECT s.*, v.name v_name, v.email v_email, t.name t_name, t.email t_email FROM data_shares s
                JOIN users v ON v.id = s.viewer_id AND v.role = 'super_admin' JOIN users t ON t.id = s.tenant_id ORDER BY s.created_at DESC");

ui_header('Data sharing', 'settings-shares');
page_head('Data sharing', 'Super admins never see your data or each other\'s. Share an account here when you want one of them to see it.');
?>
<section class="panel">
  <div class="panel-head"><div><h2>Share an account</h2><p>View only: they see its campaigns, reports, partners and invoices, but can't change anything. Their own team does not get access.</p></div></div>
  <?php if (!$supers): ?><div class="empty" style="padding:26px">There are no super admins yet. <a href="<?= url('settings/users.php?tab=create') ?>">Create one</a> first.</div>
  <?php else: ?>
  <form method="post" class="toolbar" style="border:0"><?= csrf_field() ?><input type="hidden" name="do" value="add">
    <div class="f">Account to share<select name="tenant_id" required><option value="">Pick an account</option>
      <?php foreach ($accounts as $id => $u): ?><option value="<?= (int) $id ?>"><?= h(display_name($u)) ?><?= $id === (int) $me['id'] ? ' (your account)' : ' (' . h($u['email']) . ')' ?></option><?php endforeach; ?></select></div>
    <div class="f">Who can see it<select name="viewer_id" required><option value="">Pick a super admin</option>
      <?php foreach ($supers as $u): ?><option value="<?= (int) $u['id'] ?>"><?= h(display_name($u)) ?> (<?= h($u['email']) ?>)</option><?php endforeach; ?></select></div>
    <button class="btn"><?= icon('plus') ?>Share</button>
  </form>
  <?php endif; ?>
</section>
<section class="panel">
  <div class="panel-head"><div><h2>Shared now</h2></div></div>
  <?php if (!$rows): ?><div class="empty" style="padding:26px">Nothing is shared. Every super admin sees only their own account.</div>
  <?php else: ?><div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>Account</th><th>Visible to</th><th>Since</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?><tr>
      <td><span class="cell-title"><?= h($r['t_name'] ?: $r['t_email']) ?></span><span class="small"><?= h($r['t_email']) ?></span></td>
      <td><span class="cell-title"><?= h($r['v_name'] ?: $r['v_email']) ?></span><span class="small"><?= h($r['v_email']) ?></span></td>
      <td class="small"><?= h(date('d M Y, H:i', strtotime($r['created_at']))) ?></td>
      <td><form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="do" value="remove"><input type="hidden" name="viewer_id" value="<?= (int) $r['viewer_id'] ?>"><input type="hidden" name="tenant_id" value="<?= (int) $r['tenant_id'] ?>"><button class="btn danger sm">Stop sharing</button></form></td>
    </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php ui_footer();
