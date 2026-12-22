<?php
require __DIR__ . '/../required/ui.php';
require __DIR__ . '/../required/conversions.php';
require_login();
process_holds();
[$w, $t, $p] = scope('c');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $id = (int) ($_POST['id'] ?? 0); $st = $_POST['status'] ?? '';
    $cv = db_one("SELECT cv.id, cv.status FROM conversions cv JOIN campaigns c ON c.id = cv.campaign_id WHERE cv.id = ? AND $w", 'i' . $t, array_merge([$id], $p));
    if ($cv && in_array($st, ['approved', 'pending', 'rejected'], true)) {
        db_exec("UPDATE conversions SET status = ?, note = 'Changed by hand' WHERE id = ?", 'si', [$st, $id]);
        if ($st === 'approved' && $cv['status'] !== 'approved') fire_publisher_postback($id);
        flash('Conversion #' . $id . ' set to ' . $st . '.');
    }
    redirect('reports/conversions.php?' . http_build_query(array_diff_key($_GET, ['x' => 1])));
}

$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-d', strtotime('-29 days'));
$to   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : date('Y-m-d');
$status = in_array($_GET['status'] ?? '', ['approved', 'pending', 'rejected'], true) ? $_GET['status'] : '';
$linkId = (int) ($_GET['link'] ?? 0); $pubId = (int) ($_GET['pub'] ?? 0); $q = trim($_GET['q'] ?? '');
$cond = [$w, 'cv.created_at >= ? AND cv.created_at < ? + INTERVAL 1 DAY']; $types = $t . 'ss'; $params = array_merge($p, [$from, $to]);
if ($status) { $cond[] = 'cv.status = ?'; $types .= 's'; $params[] = $status; }
if ($linkId) { $cond[] = 'c.id = ?'; $types .= 'i'; $params[] = $linkId; }
if ($pubId) { $cond[] = 'cv.pub_id = ?'; $types .= 'i'; $params[] = $pubId; }
if ($q !== '') { $cond[] = '(cv.txn_id LIKE ? OR cv.click_log_id = ?)'; $types .= 'si'; array_push($params, "%$q%", decode_click_id($q)); }
$where = implode(' AND ', $cond);
$base = "FROM conversions cv JOIN campaigns c ON c.id = cv.campaign_id LEFT JOIN users u ON u.id = cv.pub_id WHERE $where";

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="adstrackio-conversions-' . $from . '-' . $to . '.csv"');
    $o = fopen('php://output', 'w'); fputcsv($o, ['ID', 'Time', 'Campaign', 'Publisher', 'Click ID', 'Txn ID', 'Goal', 'Status', 'Revenue', 'Payout', 'Profit', 'Sale amount', 'Currency', 'Method', 'Note']);
    foreach (db_all("SELECT cv.*, c.campaign_name, COALESCE(NULLIF(u.name,''), u.email) pub $base ORDER BY cv.id DESC LIMIT 100000", $types, $params) as $r)
        fputcsv($o, [$r['id'], $r['created_at'], $r['campaign_name'], $r['pub'], $r['click_log_id'], $r['txn_id'], $r['goal'], $r['status'], $r['revenue'], $r['pub_payout'], round($r['revenue'] - $r['pub_payout'], 2), $r['sale_amount'], $r['currency'], $r['method'], $r['note']]);
    exit;
}
$sum = db_one("SELECT COUNT(*) n, SUM(cv.status = 'approved') a, SUM(cv.status = 'pending') pe, SUM(cv.status = 'rejected') rj,
               SUM(IF(cv.status = 'approved', cv.revenue, 0)) rv, SUM(IF(cv.status = 'approved', cv.pub_payout, 0)) po $base", $types, $params) ?? [];
$per = 50; $total = (int) ($sum['n'] ?? 0); $pages = max(1, (int) ceil($total / $per)); $page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
$rows = db_all("SELECT cv.*, c.campaign_name, COALESCE(NULLIF(u.name,''), u.email) pub $base ORDER BY cv.id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $types, $params);
$links = db_all("SELECT c.id, c.campaign_name FROM campaigns c WHERE $w ORDER BY c.campaign_name", $t, $p);
$pubs = db_all("SELECT id, COALESCE(NULLIF(name,''), email) n FROM users WHERE role = 'publisher' AND " . tenant_users_sql() . " ORDER BY n");
$qs = fn($x) => '?' . http_build_query(array_merge($_GET, $x));
$pill = fn($s) => $s === 'approved' ? '<span class="pill live">Approved</span>' : ($s === 'pending' ? '<span class="pill bot">Pending</span>' : '<span class="pill off">Rejected</span>');

ui_header('Conversions', 'reports-conv');
page_head('Conversions', 'Every conversion from postbacks and pixels. Approve or reject them by hand.', '<a class="btn ghost" href="' . h($qs(['export' => 'csv', 'page' => null])) . '">' . icon('download') . 'Export CSV</a>');
?>
<section class="panel">
  <form class="toolbar" method="get">
    <div class="f">From<input type="date" name="from" value="<?= h($from) ?>"></div><div class="f">To<input type="date" name="to" value="<?= h($to) ?>"></div>
    <div class="f">Status<select name="status"><option value="">All</option><?php foreach (['approved', 'pending', 'rejected'] as $s): ?><option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?></select></div>
    <div class="f">Campaign<select name="link"><option value="">All</option><?php foreach ($links as $l): ?><option value="<?= (int) $l['id'] ?>" <?= $linkId === (int) $l['id'] ? 'selected' : '' ?>><?= h($l['campaign_name']) ?></option><?php endforeach; ?></select></div>
    <div class="f">Publisher<select name="pub"><option value="">All</option><?php foreach ($pubs as $u): ?><option value="<?= (int) $u['id'] ?>" <?= $pubId === (int) $u['id'] ? 'selected' : '' ?>><?= h($u['n']) ?></option><?php endforeach; ?></select></div>
    <div class="f">Search<input type="search" name="q" value="<?= h($q) ?>" placeholder="Txn ID or click ID"></div>
    <button class="btn">Apply</button>
  </form>
  <div class="kpis" style="border:0;box-shadow:none;border-radius:0;margin:0;border-bottom:1px solid var(--line-2)">
    <div class="kpi"><div class="lbl">Approved</div><div class="val"><?= fmt_n($sum['a'] ?? 0) ?></div><div class="foot"><?= fmt_n($sum['pe'] ?? 0) ?> pending, <?= fmt_n($sum['rj'] ?? 0) ?> rejected</div></div>
    <div class="kpi"><div class="lbl">Revenue</div><div class="val"><?= money($sum['rv'] ?? 0) ?></div><div class="foot">Approved only</div></div>
    <div class="kpi"><div class="lbl">Publisher payout</div><div class="val"><?= money($sum['po'] ?? 0) ?></div><div class="foot">Approved only</div></div>
    <div class="kpi"><div class="lbl">Profit</div><div class="val"><?= money(($sum['rv'] ?? 0) - ($sum['po'] ?? 0)) ?></div><div class="foot">Revenue minus payout</div></div>
  </div>
  <?php if (!$rows): ?><div class="empty"><?= empty_art() ?><h3>No conversions in this period</h3><p>Set up your <a href="<?= url('postback-setup.php') ?>">postback or pixel</a> so advertisers can report conversions.</p></div>
  <?php else: ?><div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>Time</th><th>Campaign</th><th>Publisher</th><th class="num">Click ID</th><th>Txn ID</th><th>Goal</th><th>Status</th><th class="num">Revenue</th><th class="num">Payout</th><th>Method</th><th>Change</th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?><tr>
      <td><?= h(date('d M, H:i:s', strtotime($r['created_at']))) ?></td>
      <td><a class="cell-title" href="<?= url('links/view.php?id=' . (int) $r['campaign_id']) ?>"><?= h($r['campaign_name']) ?></a></td>
      <td class="small"><?= h($r['pub'] ?? '') ?: 'Direct' ?></td>
      <td class="num mono"><a href="<?= url('reports/gclid.php?q=' . encode_click_id((int) $r['click_log_id'])) ?>"><?= h(encode_click_id((int) $r['click_log_id'])) ?></a></td>
      <td class="mono small"><?= h($r['txn_id'] ?? '') ?: '-' ?></td><td class="small"><?= h($r['goal'] ?? '') ?></td>
      <td title="<?= h($r['note'] ?? '') ?>"><?= $pill($r['status']) ?><?= $r['note'] ? '<span class="small" style="display:block">' . h($r['note']) . '</span>' : '' ?></td>
      <td class="num"><?= money($r['revenue']) ?></td><td class="num"><?= money($r['pub_payout']) ?></td><td class="small"><?= h(strtoupper($r['method'] ?? 's2s')) ?></td>
      <td><form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
        <select name="status" onchange="this.form.submit()" style="width:auto;padding:5px 8px" aria-label="Change status"><?php foreach (['approved', 'pending', 'rejected'] as $s): ?><option value="<?= $s ?>" <?= $r['status'] === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?></select></form></td>
    </tr><?php endforeach; ?></tbody></table></div>
    <div class="pager"><span>Page <?= $page ?> of <?= $pages ?>, <?= fmt_n($total) ?> conversions</span><div class="actions">
      <?php if ($page > 1): ?><a class="btn ghost sm" href="<?= h($qs(['page' => $page - 1])) ?>">Previous</a><?php endif; ?><?php if ($page < $pages): ?><a class="btn ghost sm" href="<?= h($qs(['page' => $page + 1])) ?>">Next</a><?php endif; ?></div></div>
  <?php endif; ?>
</section>
<?php ui_footer();
