<?php
require __DIR__ . '/../required/ui.php';
$me = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    if ($id && !db_one("SELECT id FROM advertisers WHERE id = ? AND " . advertisers_sql(), 'i', [$id])) { flash('Advertiser not found.', 'err'); redirect('partners/advertisers.php'); }
    if (($_POST['do'] ?? '') === 'delete' && $id) {
        db_exec("UPDATE campaigns SET advertiser_id = NULL WHERE advertiser_id = ?", 'i', [$id]);
        db_exec("DELETE FROM advertisers WHERE id = ?", 'i', [$id]);
        flash('Advertiser deleted. Their campaigns were kept.');
        redirect('partners/advertisers.php');
    }
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $site = trim($_POST['website'] ?? '');
    if ($name === '') { flash('Enter the advertiser name.', 'err'); redirect('partners/advertisers.php' . ($id ? '?edit=' . $id : '')); }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { flash('Enter a valid email or leave it empty.', 'err'); redirect('partners/advertisers.php' . ($id ? '?edit=' . $id : '')); }
    $vals = [$name, trim($_POST['company'] ?? ''), $email, $site, ($_POST['status'] ?? '') === 'inactive' ? 'inactive' : 'active', trim($_POST['notes'] ?? '')];
    if ($id) {
        db_exec("UPDATE advertisers SET name = ?, company = ?, email = ?, website = ?, status = ?, notes = ? WHERE id = ?", 'ssssssi', array_merge($vals, [$id]));
        flash('Advertiser saved.');
    } else {
        db_exec("INSERT INTO advertisers (name, company, email, website, status, notes, manager_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)", 'ssssssis', array_merge($vals, [(int) $me['id'], date('Y-m-d H:i:s')]));
        flash('Advertiser added. Pick it when you create a campaign.');
    }
    redirect('partners/advertisers.php');
}

$edit = isset($_GET['edit']) ? db_one("SELECT * FROM advertisers WHERE id = ? AND " . advertisers_sql(), 'i', [(int) $_GET['edit']]) : null;
$rows = db_all("SELECT a.*,
    (SELECT COUNT(*) FROM campaigns c WHERE c.advertiser_id = a.id) camps,
    (SELECT COUNT(*) FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id WHERE c.advertiser_id = a.id AND cl.is_real = 1 AND cl.timestamp >= DATE_FORMAT(CURDATE(), '%Y-%m-01')) clicks,
    (SELECT COUNT(*) FROM conversions cv JOIN campaigns c ON c.id = cv.campaign_id WHERE c.advertiser_id = a.id AND cv.status = 'approved' AND cv.created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')) conv,
    (SELECT COALESCE(SUM(cv.revenue),0) FROM conversions cv JOIN campaigns c ON c.id = cv.campaign_id WHERE c.advertiser_id = a.id AND cv.status = 'approved' AND cv.created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')) rev
  FROM advertisers a WHERE " . advertisers_sql('a.') . " ORDER BY a.id DESC");

ui_header('Advertisers', 'partners-advs');
page_head('Advertisers', 'Brands and networks that give you offers. Each campaign can belong to one advertiser.');
$v = fn($k) => h($edit[$k] ?? '');
?>
<section class="panel">
  <div class="panel-head"><div class="ph"><?= icon('plus') ?><div><h2><?= $edit ? 'Edit advertiser' : 'Add advertiser' ?></h2></div></div><?php if ($edit): ?><a class="btn ghost sm" href="<?= url('partners/advertisers.php') ?>">Cancel edit</a><?php endif; ?></div>
  <form method="post" class="panel-body"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
    <div class="mini-form">
      <div class="f">Name *<input type="text" name="name" value="<?= $v('name') ?>" required placeholder="Flipkart Affiliate"></div>
      <div class="f">Company<input type="text" name="company" value="<?= $v('company') ?>"></div>
      <div class="f">Email<input type="email" name="email" value="<?= $v('email') ?>"></div>
      <div class="f">Website<input type="text" name="website" value="<?= $v('website') ?>" placeholder="https://"></div>
      <div class="f">Status<select name="status"><option value="active">Active</option><option value="inactive" <?= ($edit['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inactive</option></select></div>
      <div class="f">Notes<input type="text" name="notes" value="<?= $v('notes') ?>" placeholder="Payment terms, contact"></div>
    </div>
    <div class="actions" style="margin-top:14px"><button class="btn"><?= $edit ? 'Save advertiser' : 'Add advertiser' ?></button></div>
  </form>
</section>
<section class="panel">
  <div class="panel-head"><div><h2>All advertisers</h2><p>Numbers are for this month</p></div></div>
  <?php if (!$rows): ?><div class="empty"><?= empty_art() ?><h3>No advertisers yet</h3><p>Add the brands or networks you get offers from, then link campaigns to them.</p></div>
  <?php else: ?><div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>ID</th><th>Advertiser</th><th>Status</th><th class="num">Campaigns</th><th class="num">Clicks</th><th class="num">Conversions</th><th class="num">Revenue</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?><tr>
      <td class="mono small"><?= (int) $r['id'] ?></td>
      <td><span class="cell-title"><?= h($r['name']) ?></span><span class="small"><?= h(trim(($r['company'] ?? '') . ' ' . ($r['email'] ?? ''))) ?: '-' ?></span></td>
      <td><?= $r['status'] === 'active' ? '<span class="pill live"><span class="dot"></span>Active</span>' : '<span class="pill off"><span class="dot"></span>Inactive</span>' ?></td>
      <td class="num"><a href="<?= url('links/?adv=' . (int) $r['id']) ?>"><?= fmt_n($r['camps']) ?></a></td><td class="num"><?= fmt_n($r['clicks']) ?></td><td class="num"><?= fmt_n($r['conv']) ?></td><td class="num"><?= money($r['rev']) ?></td>
      <td><div class="actions" style="flex-wrap:nowrap"><a class="btn ghost sm" href="<?= url('partners/advertisers.php?edit=' . (int) $r['id']) ?>">Edit</a>
        <form method="post" style="margin:0" data-confirm="Delete <?= h($r['name']) ?>? Campaigns stay, without an advertiser."><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="do" value="delete"><button class="btn danger sm">Delete</button></form></div></td>
    </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php ui_footer();
