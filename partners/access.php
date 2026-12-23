<?php
require __DIR__ . '/../required/ui.php';
require_login();
[$w, $t, $p] = scope('c');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $cid = (int) ($_POST['campaign_id'] ?? 0); $pid = (int) ($_POST['pub_id'] ?? 0); $do = $_POST['do'] ?? '';
    $own = db_one("SELECT c.id FROM campaigns c WHERE c.id = ? AND $w", 'i' . $t, array_merge([$cid], $p));
    $isPub = db_one("SELECT id FROM users WHERE id = ? AND role = 'publisher' AND " . tenant_users_sql(), 'i', [$pid]);
    if (!$own || !$isPub) { flash('Pick a campaign and a publisher.', 'err'); redirect('partners/access.php'); }
    if ($do === 'remove') {
        db_exec("DELETE FROM campaign_access WHERE campaign_id = ? AND pub_id = ?", 'ii', [$cid, $pid]);
        flash('Access removed.');
    } else {
        $st = in_array($do, ['approved', 'rejected', 'pending'], true) ? $do : 'approved';
        db_exec("INSERT INTO campaign_access (campaign_id, pub_id, status, created_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status)", 'iiss', [$cid, $pid, $st, date('Y-m-d H:i:s')]);
        flash($st === 'approved' ? 'Publisher approved for this campaign.' : ($st === 'rejected' ? 'Request rejected.' : 'Set to pending.'));
    }
    redirect('partners/access.php' . (isset($_POST['tab']) ? '?tab=' . urlencode($_POST['tab']) : ''));
}

$tab = in_array($_GET['tab'] ?? '', ['pending', 'approved', 'rejected'], true) ? $_GET['tab'] : 'pending';
$rows = db_all("SELECT ca.*, c.campaign_name, c.visibility, COALESCE(NULLIF(u.name,''), u.email) pub, u.email
                FROM campaign_access ca JOIN campaigns c ON c.id = ca.campaign_id JOIN users u ON u.id = ca.pub_id
                WHERE $w AND ca.status = ? ORDER BY ca.created_at DESC", $t . 's', array_merge($p, [$tab]));
$counts = []; foreach (db_all("SELECT ca.status s, COUNT(*) n FROM campaign_access ca JOIN campaigns c ON c.id = ca.campaign_id WHERE $w GROUP BY ca.status", $t, $p) as $r) $counts[$r['s']] = (int) $r['n'];
$camps = db_all("SELECT c.id, c.campaign_name, c.visibility FROM campaigns c WHERE $w ORDER BY c.id DESC", $t, $p);
$pubs = db_all("SELECT id, COALESCE(NULLIF(name,''), email) n FROM users WHERE role = 'publisher' AND " . tenant_users_sql() . " ORDER BY n");

ui_header('Campaign access', 'camp-access');
page_head('Campaign access', 'Public campaigns are open to every publisher. Private and "ask for permission" campaigns need approval here.');
$btn = fn($r, $do, $label, $cls = 'ghost') => '<form method="post" style="margin:0">' . csrf_field() . '<input type="hidden" name="campaign_id" value="' . (int) $r['campaign_id'] . '"><input type="hidden" name="pub_id" value="' . (int) $r['pub_id'] . '"><input type="hidden" name="tab" value="' . h($GLOBALS['tab']) . '"><input type="hidden" name="do" value="' . $do . '"><button class="btn ' . $cls . ' sm">' . $label . '</button></form>';
?>
<section class="panel">
  <div class="panel-head"><div class="ph"><?= icon('plus') ?><div><h2>Give access</h2><p>Add a publisher to a campaign directly.</p></div></div></div>
  <form method="post" class="panel-body"><?= csrf_field() ?><input type="hidden" name="do" value="approved">
    <div class="mini-form">
      <div class="f">Campaign<select name="campaign_id"><?php foreach ($camps as $c): ?><option value="<?= (int) $c['id'] ?>"><?= h($c['campaign_name']) ?> (<?= h($c['visibility'] ?? 'public') ?>)</option><?php endforeach; ?></select></div>
      <div class="f">Publisher<select name="pub_id"><?php foreach ($pubs as $u): ?><option value="<?= (int) $u['id'] ?>"><?= h($u['n']) ?> (#<?= (int) $u['id'] ?>)</option><?php endforeach; ?></select></div>
      <button class="btn" <?= !$camps || !$pubs ? 'disabled' : '' ?>>Approve</button>
    </div>
    <?php if (!$pubs): ?><p class="small" style="margin:10px 0 0">No publishers yet. <a href="<?= url('partners/publishers.php') ?>">Add one</a>.</p><?php endif; ?>
  </form>
</section>
<section class="panel">
  <div class="toolbar" style="align-items:center"><div class="seg">
    <?php foreach (['pending' => 'Requests', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $k => $l): ?><a href="<?= url('partners/access.php?tab=' . $k) ?>" class="<?= $tab === $k ? 'on' : '' ?>"><?= $l ?> (<?= $counts[$k] ?? 0 ?>)</a><?php endforeach; ?></div></div>
  <?php if (!$rows): ?><div class="empty"><?= empty_art() ?><h3><?= $tab === 'pending' ? 'No requests waiting' : 'Nothing here yet' ?></h3><p><?= $tab === 'pending' ? 'When a publisher asks to run a permission-based campaign, the request shows up here.' : 'Approved and rejected publishers appear in these tabs.' ?></p></div>
  <?php else: ?><div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>Campaign</th><th>Visibility</th><th>Publisher</th><th>Requested</th><th>Message</th><th>Actions</th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?><tr>
      <td><a class="cell-title" href="<?= url('links/view.php?id=' . (int) $r['campaign_id']) ?>"><?= h($r['campaign_name']) ?></a></td>
      <td><span class="pill off"><?= h(ucfirst($r['visibility'] ?? 'public')) ?></span></td>
      <td><span class="cell-title"><?= h($r['pub']) ?></span><span class="small"><?= h($r['email']) ?>, ID <?= (int) $r['pub_id'] ?></span></td>
      <td class="small"><?= h(date('d M Y, H:i', strtotime($r['created_at']))) ?></td><td class="small" style="white-space:normal;max-width:260px"><?= h($r['message'] ?? '') ?: '-' ?></td>
      <td><div class="actions" style="flex-wrap:nowrap">
        <?= $tab !== 'approved' ? $btn($r, 'approved', 'Approve', '') : '' ?><?= $tab !== 'rejected' ? $btn($r, 'rejected', 'Reject') : '' ?><?= $btn($r, 'remove', 'Remove', 'danger') ?></div></td>
    </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php ui_footer();
