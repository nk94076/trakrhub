<?php
require __DIR__ . '/../required/ui.php';
require_login();
[$w, $t, $p] = scope('c');

$q      = trim($_GET['q'] ?? '');
$status = in_array($_GET['status'] ?? '', ['active', 'paused'], true) ? $_GET['status'] : '';
$cond = [$w]; $types = $t; $params = $p;
if ($q !== '') { $cond[] = '(c.campaign_name LIKE ? OR c.main_url LIKE ? OR c.id = ?)'; $types .= 'ssi'; array_push($params, "%$q%", "%$q%", (int) $q); }
$adv = (int) ($_GET['adv'] ?? 0);
if ($adv) { $cond[] = 'c.advertiser_id = ?'; $types .= 'i'; $params[] = $adv; }
if ($status === 'active') $cond[] = "c.status = 'active'";
if ($status === 'paused') $cond[] = "c.status <> 'active'";

$rows = db_all("SELECT c.*, COUNT(cl.id) total, SUM(cl.timestamp >= CURDATE()) today,
                  SUM(cl.timestamp >= CURDATE() - INTERVAL 6 DAY) week, SUM(cl.gclid <> '') gads, MAX(cl.timestamp) last_click
                FROM campaigns c LEFT JOIN click_logs cl ON cl.campaign_id = c.id AND cl.is_real = 1
                WHERE " . implode(' AND ', $cond) . " GROUP BY c.id ORDER BY c.id DESC", $types, $params);
$counts = db_one("SELECT COUNT(*) n, SUM(c.status = 'active') a FROM campaigns c WHERE $w", $t, $p) ?? [];
$spark = [];
if ($rows) {
    $ids = implode(',', array_map(fn($r) => (int) $r['id'], $rows));
    foreach (db_all("SELECT campaign_id cid, DATE(timestamp) d, COUNT(*) n FROM click_logs WHERE campaign_id IN ($ids) AND is_real = 1 AND timestamp >= CURDATE() - INTERVAL 13 DAY GROUP BY campaign_id, DATE(timestamp)") as $r)
        $spark[$r['cid']][] = $r;
}
$owners = is_admin() ? array_column(db_all("SELECT id, COALESCE(NULLIF(name,''), email) n FROM users"), 'n', 'id') : [];
$back = 'links/' . ($status ? '?status=' . $status : '');

ui_header('Campaigns', 'camp-manage');
page_head('Manage campaigns', 'Every offer you run. Open one to get its tracking link, Google Ads template, publisher links and pixel.',
          '<a class="btn" href="' . url('links/new.php') . '">' . icon('plus') . 'Create campaign</a>');
$tab = fn($v, $label, $n) => '<a href="' . url('links/' . ($v ? '?status=' . $v : '')) . '" class="' . ($status === $v ? 'on' : '') . '">' . $label . ' (' . fmt_n($n) . ')</a>';
?>
<section class="panel">
  <div class="toolbar" style="justify-content:space-between;align-items:center">
    <div class="seg"><?= $tab('', 'All', $counts['n'] ?? 0) . $tab('active', 'Active', $counts['a'] ?? 0) . $tab('paused', 'Paused', ($counts['n'] ?? 0) - ($counts['a'] ?? 0)) ?></div>
    <form method="get" class="actions"><?php if ($status): ?><input type="hidden" name="status" value="<?= h($status) ?>"><?php endif; ?>
      <input type="search" name="q" value="<?= h($q) ?>" placeholder="Search campaigns by name, URL or ID" style="width:260px"><button class="btn ghost">Search</button></form>
  </div>
  <?php if (!$rows): ?>
    <div class="empty"><?= empty_art() ?>
      <h3><?= $q || $status ? 'No campaigns match' : 'Create your first campaign' ?></h3>
      <p><?= $q || $status ? 'Try another search or switch the filter.' : 'A link records every click and sends the visitor on to your landing page with one fast redirect.' ?></p>
      <?php if (!$q && !$status): ?><a class="btn" href="<?= url('links/new.php') ?>"><?= icon('plus') ?>Create campaign</a><?php endif; ?></div>
  <?php else: ?>
  <div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>Campaign</th><th>Status</th><th>14-day trend</th><th class="num">Today</th><th class="num">7 days</th><th class="num">Google Ads</th><th class="num">Total</th><th>Last click</th><?php if ($owners): ?><th>Owner</th><?php endif; ?><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $id = (int) $r['id']; ?>
      <tr>
        <td><div style="display:flex;gap:12px;align-items:center"><span class="row-ic"><?= icon('link') ?></span><div style="min-width:0"><a class="cell-title" href="<?= url('links/view.php?id=' . $id) ?>"><?= h($r['campaign_name']) ?></a><span class="cell-sub">#<?= $id ?> &nbsp;<?= h($r['main_url']) ?></span></div></div></td>
        <td><?= status_form($r, $back) ?></td>
        <td><?= sparkline(array_values(day_series($spark[$id] ?? [], 14))) ?></td>
        <td class="num"><?= fmt_n($r['today']) ?></td>
        <td class="num"><b><?= fmt_n($r['week']) ?></b></td>
        <td class="num"><?= fmt_n($r['gads']) ?></td>
        <td class="num"><?= fmt_n($r['total']) ?></td>
        <td class="small"><?= h(ago($r['last_click'])) ?></td>
        <?php if ($owners): ?><td class="small"><?= h($owners[$r['user_id']] ?? '#' . $r['user_id']) ?></td><?php endif; ?>
        <td><div class="actions" style="flex-wrap:nowrap">
          <input type="hidden" id="tl<?= $id ?>" value="<?= h(tracking_link($r)) ?>">
          <button class="btn ghost sm" data-copy-hidden="tl<?= $id ?>" title="Copy tracking link"><?= icon('copy') ?>Link</button>
          <a class="btn sm" href="<?= url('links/view.php?id=' . $id . '#setup') ?>">Get template</a>
          <a class="btn quiet icon" href="<?= url('links/new.php?id=' . $id) ?>" title="Edit" aria-label="Edit"><?= icon('edit') ?></a>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php ui_footer(<<<'JS'
document.querySelectorAll('[data-copy-hidden]').forEach(function (b) {
  b.addEventListener('click', function () {
    var v = document.getElementById(b.getAttribute('data-copy-hidden')).value;
    var done = function () { var t = b.innerHTML; b.textContent = 'Copied'; setTimeout(function () { b.innerHTML = t; }, 1400); };
    if (navigator.clipboard) navigator.clipboard.writeText(v).then(done); else { prompt('Copy this link', v); }
  });
});
JS);
