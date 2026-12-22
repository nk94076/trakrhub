<?php
require __DIR__ . '/../required/ui.php';
$me = require_login();
[$w, $t, $p] = scope('c');
$camps = db_all("SELECT c.id, c.campaign_name FROM campaigns c WHERE $w ORDER BY c.id DESC", $t, $p);
$campIds = array_map(fn($c) => (int) $c['id'], $camps);
$pubs = db_all("SELECT id, COALESCE(NULLIF(name,''), email) n FROM users WHERE role = 'publisher' AND " . tenant_users_sql() . " ORDER BY n");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $do = $_POST['do'] ?? 'add';
    $back = 'links/coupons.php' . (!empty($_POST['back']) ? '?campaign=' . (int) $_POST['back'] : '');
    if (in_array($do, ['delete', 'toggle'], true)) {
        $cp = db_one("SELECT * FROM coupons WHERE id = ?", 'i', [(int) ($_POST['id'] ?? 0)]);
        if ($cp && in_array((int) $cp['campaign_id'], $campIds, true)) {
            if ($do === 'delete') { db_exec("DELETE FROM coupons WHERE id = ?", 'i', [(int) $cp['id']]); flash('Coupon deleted. Past conversions stay.'); }
            else { db_exec("UPDATE coupons SET status = ? WHERE id = ?", 'si', [$cp['status'] === 'active' ? 'paused' : 'active', (int) $cp['id']]); flash('Coupon updated.'); }
        }
        redirect($back);
    }
    $cid = (int) ($_POST['campaign_id'] ?? 0);
    if (!in_array($cid, $campIds, true)) { flash('Pick one of your campaigns.', 'err'); redirect($back); }
    $pub = (int) ($_POST['pub_id'] ?? 0) ?: null;
    $desc = substr(trim((string) ($_POST['description'] ?? '')), 0, 255);
    $sd = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['starts_at'] ?? '')) ? $_POST['starts_at'] : null;
    $ed = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['ends_at'] ?? '')) ? $_POST['ends_at'] : null;
    $codes = array_unique(array_filter(array_map(fn($x) => strtoupper(preg_replace('/[^A-Za-z0-9_\-]/', '', $x)), preg_split('/[\s,]+/', (string) ($_POST['codes'] ?? '')))));
    if (!$codes) { flash('Enter at least one code. Letters, numbers, - and _ only.', 'err'); redirect($back); }
    $added = 0; $skipped = [];
    foreach (array_slice($codes, 0, 500) as $code) {
        $code = substr($code, 0, 60);
        if (db_one("SELECT id FROM coupons WHERE campaign_id = ? AND code = ?", 'is', [$cid, $code])) { $skipped[] = $code; continue; }
        db_exec("INSERT INTO coupons (campaign_id, code, pub_id, description, status, starts_at, ends_at, created_at) VALUES (?, ?, ?, ?, 'active', ?, ?, ?)",
                'isissss', [$cid, $code, $pub, $desc, $sd, $ed, date('Y-m-d H:i:s')]);
        $added++;
    }
    flash($added . ' coupon' . ($added === 1 ? '' : 's') . ' added.' . ($skipped ? ' Already existed: ' . implode(', ', array_slice($skipped, 0, 10)) . '.' : ''));
    redirect('links/coupons.php?campaign=' . $cid);
}

$filter = (int) ($_GET['campaign'] ?? 0);
$in = $campIds ? implode(',', $campIds) : '0';
$rows = db_all("SELECT cp.*, c.campaign_name, COALESCE(NULLIF(u.name,''), u.email) pub_name,
                       (SELECT COUNT(*) FROM conversions cv JOIN click_logs cl ON cl.id = cv.click_log_id WHERE cv.campaign_id = cp.campaign_id AND cl.source = 'coupon' AND cl.p1 = cp.code AND cv.status = 'approved') conv,
                       (SELECT COALESCE(SUM(cv.revenue),0) FROM conversions cv JOIN click_logs cl ON cl.id = cv.click_log_id WHERE cv.campaign_id = cp.campaign_id AND cl.source = 'coupon' AND cl.p1 = cp.code AND cv.status = 'approved') rev
                FROM coupons cp JOIN campaigns c ON c.id = cp.campaign_id LEFT JOIN users u ON u.id = cp.pub_id
                WHERE cp.campaign_id IN ($in)" . ($filter ? ' AND cp.campaign_id = ' . $filter : '') . " ORDER BY cp.id DESC LIMIT 500");
$tok = postback_token((int) $me['id']);
$pbUrl = tracker_base_url() . '/postback.php?token=' . $tok . '&campaign_id=' . ($filter ?: '{campaign_id}') . '&coupon={coupon_code}&txn_id={order_id}&sale_amount={amount}';

ui_header('Coupon codes', 'camp-coupons');
page_head('Coupon codes', 'Credit conversions by coupon code, without a click. Give each publisher their own code, and the advertiser sends the code used in the order.');
?>
<section class="panel">
  <div class="panel-head"><div class="ph"><?= icon('plus') ?><div><h2>Add coupon codes</h2><p>Paste one code or many (one per line or comma separated).</p></div></div></div>
  <form method="post" class="panel-body"><?= csrf_field() ?><input type="hidden" name="back" value="<?= $filter ?>">
    <div class="mini-form">
      <div class="f">Campaign *<select name="campaign_id" required><?php foreach ($camps as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $filter === (int) $c['id'] ? 'selected' : '' ?>><?= h($c['campaign_name']) ?> (#<?= (int) $c['id'] ?>)</option><?php endforeach; ?></select></div>
      <div class="f">Belongs to<select name="pub_id"><option value="">No publisher (campaign-wide)</option><?php foreach ($pubs as $u): ?><option value="<?= (int) $u['id'] ?>"><?= h($u['n']) ?> (#<?= (int) $u['id'] ?>)</option><?php endforeach; ?></select></div>
      <div class="f">Valid from<input type="date" name="starts_at"></div>
      <div class="f">Valid until<input type="date" name="ends_at"></div>
    </div>
    <div class="mini-form" style="margin-top:12px;grid-template-columns:1fr 1fr">
      <div class="f">Codes *<textarea name="codes" rows="3" class="mono" placeholder="RAHUL10&#10;RAHUL20"></textarea></div>
      <div class="f">Description<textarea name="description" rows="3" placeholder="10% off on first order"></textarea></div>
    </div>
    <div class="actions" style="margin-top:12px"><button class="btn"><?= icon('plus') ?>Add codes</button></div>
  </form>
</section>
<section class="panel">
  <div class="panel-head"><div class="ph"><?= icon('bolt') ?><div><h2>Advertiser postback for coupons</h2><p>The advertiser calls this when an order uses a coupon. No click_id is needed. The conversion goes to the publisher who owns the code.</p></div></div></div>
  <div class="panel-body"><?= copy_box('cppb', $pbUrl, true) ?>
    <p class="small" style="margin:10px 0 0">If the postback has a <code>click_id</code> too, the click wins and the coupon is ignored. Paused or expired codes are refused.</p></div>
</section>
<section class="panel">
  <div class="panel-head"><div><h2>All codes</h2><p>Conversions and revenue are approved only</p></div>
    <form method="get"><select name="campaign" onchange="this.form.submit()"><option value="">All campaigns</option><?php foreach ($camps as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $filter === (int) $c['id'] ? 'selected' : '' ?>><?= h($c['campaign_name']) ?></option><?php endforeach; ?></select></form></div>
  <?php if (!$rows): ?><div class="empty"><?= empty_art() ?><h3>No coupon codes yet</h3><p>Add codes above, then share the coupon postback with the advertiser.</p></div>
  <?php else: ?><div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>Code</th><th>Campaign</th><th>Publisher</th><th>Valid</th><th>Status</th><th class="num">Conversions</th><th class="num">Revenue</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $r): $expired = $r['ends_at'] && $r['ends_at'] < date('Y-m-d'); ?><tr>
      <td><span class="cell-title mono"><?= h($r['code']) ?></span><span class="small"><?= h($r['description'] ?: '') ?></span></td>
      <td><a href="<?= url('links/view.php?id=' . (int) $r['campaign_id']) ?>"><?= h($r['campaign_name']) ?></a></td>
      <td><?= $r['pub_id'] ? h($r['pub_name'] ?: '#' . $r['pub_id']) : '<span class="small">Campaign-wide</span>' ?></td>
      <td class="small"><?= $r['starts_at'] || $r['ends_at'] ? h(($r['starts_at'] ? date('d M', strtotime($r['starts_at'])) : 'Now') . ' – ' . ($r['ends_at'] ? date('d M Y', strtotime($r['ends_at'])) : 'no end')) : 'Always' ?></td>
      <td><?= $expired ? '<span class="pill off">Expired</span>' : ($r['status'] === 'active' ? '<span class="pill live"><span class="dot"></span>Active</span>' : '<span class="pill off">Paused</span>') ?></td>
      <td class="num"><?= fmt_n($r['conv']) ?></td><td class="num"><?= money($r['rev']) ?></td>
      <td><div class="actions" style="flex-wrap:nowrap">
        <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="do" value="toggle"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="back" value="<?= $filter ?>"><button class="btn ghost sm"><?= $r['status'] === 'active' ? 'Pause' : 'Activate' ?></button></form>
        <form method="post" style="margin:0" data-confirm="Delete coupon <?= h($r['code']) ?>?"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="back" value="<?= $filter ?>"><button class="btn danger sm">Delete</button></form></div></td>
    </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php ui_footer();
