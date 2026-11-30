<?php
require __DIR__ . '/../required/ui.php';
require_login();
[$w, $t, $p] = scope('c');

$links  = db_all("SELECT c.id, c.campaign_name FROM campaigns c WHERE $w ORDER BY c.campaign_name", $t, $p);
$from   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-d', strtotime('-6 days'));
$to     = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : date('Y-m-d');
$linkId = (int) ($_GET['link'] ?? 0);
$source = $_GET['source'] ?? '';
$device = $_GET['device'] ?? '';
$q      = trim($_GET['q'] ?? '');
$bots   = ($_GET['bots'] ?? '') === '1';

$cond = [$w, 'DATE(cl.timestamp) BETWEEN ? AND ?']; $types = $t . 'ss'; $params = array_merge($p, [$from, $to]);
if ($linkId) { $cond[] = 'c.id = ?'; $types .= 'i'; $params[] = $linkId; }
if ($source === 'google') $cond[] = "cl.gclid <> ''";
if ($source === 'direct') $cond[] = "(cl.gclid = '' OR cl.gclid IS NULL)";
if (in_array($device, ['Desktop', 'Mobile', 'Tablet'], true)) { $cond[] = 'cl.device_type = ?'; $types .= 's'; $params[] = $device; }
if ($q !== '') { $cond[] = '(cl.ip_address LIKE ? OR cl.location LIKE ? OR cl.gclid LIKE ?)'; $types .= 'sss'; array_push($params, "%$q%", "%$q%", "%$q%"); }
if (!$bots) $cond[] = 'cl.is_real = 1';
$where = implode(' AND ', $cond);
$base  = "FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id WHERE $where";
$cols  = "cl.id, cl.timestamp, c.campaign_name, c.id cid, cl.gclid, cl.device_type, cl.os, cl.browser, cl.location, cl.ip_address, cl.referrer, cl.utm_source, cl.utm_campaign, cl.is_real";

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="adstrackio-clicks-' . $from . '-to-' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Click ID', 'Time', 'Link', 'GCLID', 'Device', 'OS', 'Browser', 'Location', 'IP', 'Referrer', 'utm_source', 'utm_campaign', 'Bot']);
    foreach (db_all("SELECT $cols $base ORDER BY cl.id DESC LIMIT 100000", $types, $params) as $r) {
        fputcsv($out, [encode_click_id((int) $r['id']), $r['timestamp'], $r['campaign_name'], $r['gclid'], $r['device_type'], $r['os'], $r['browser'], $r['location'], $r['ip_address'], $r['referrer'], $r['utm_source'], $r['utm_campaign'], $r['is_real'] ? 'No' : 'Yes']);
    }
    exit;
}

$sum   = db_one("SELECT COUNT(*) n, SUM(cl.gclid <> '') g, COUNT(DISTINCT cl.ip_address) ips $base", $types, $params) ?? [];
$total = (int) ($sum['n'] ?? 0);
$per   = 50;
$pages = max(1, (int) ceil($total / $per));
$page  = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
$rows  = db_all("SELECT $cols $base ORDER BY cl.id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $types, $params);
$qs    = fn($extra) => '?' . http_build_query(array_merge($_GET, $extra));

ui_header('Click log', 'reports-clicks');
page_head('Click log', 'Every single click, newest first.', '<a class="btn ghost" href="' . h($qs(['export' => 'csv', 'page' => null])) . '">' . icon('download') . 'Export CSV</a>');
?>
<section class="panel">
  <form class="toolbar" method="get">
    <div class="f">From<input type="date" name="from" value="<?= h($from) ?>"></div>
    <div class="f">To<input type="date" name="to" value="<?= h($to) ?>"></div>
    <div class="f">Link<select name="link"><option value="">All links</option><?php foreach ($links as $l): ?><option value="<?= (int) $l['id'] ?>" <?= $linkId === (int) $l['id'] ? 'selected' : '' ?>><?= h($l['campaign_name']) ?></option><?php endforeach; ?></select></div>
    <div class="f">Source<select name="source"><option value="">All sources</option><option value="google" <?= $source === 'google' ? 'selected' : '' ?>>Google Ads</option><option value="direct" <?= $source === 'direct' ? 'selected' : '' ?>>Direct link</option></select></div>
    <div class="f">Device<select name="device"><option value="">All devices</option><?php foreach (['Desktop', 'Mobile', 'Tablet'] as $d): ?><option <?= $device === $d ? 'selected' : '' ?>><?= $d ?></option><?php endforeach; ?></select></div>
    <div class="f">Search<input type="search" name="q" value="<?= h($q) ?>" placeholder="IP, city or GCLID"></div>
    <label class="small" style="display:flex;gap:6px;align-items:center;padding-bottom:9px;font-weight:600"><input type="checkbox" name="bots" value="1" <?= $bots ? 'checked' : '' ?>> Show bots</label>
    <button class="btn">Apply</button>
  </form>
  <div class="kpis" style="border:0;box-shadow:none;border-radius:0;margin:0;grid-template-columns:repeat(3,1fr);border-bottom:1px solid var(--line-2)">
    <div class="kpi"><div class="lbl">Clicks</div><div class="val"><?= fmt_n($total) ?></div></div>
    <div class="kpi"><div class="lbl">From Google Ads</div><div class="val"><?= fmt_n($sum['g'] ?? 0) ?></div></div>
    <div class="kpi"><div class="lbl">Unique IPs</div><div class="val"><?= fmt_n($sum['ips'] ?? 0) ?></div></div>
  </div>
<?php if (!$rows): ?>
  <div class="empty"><?= empty_art() ?><h3>No clicks found</h3><p>Try a wider date range or clear a filter.</p></div>
<?php else: ?>
  <div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>Time</th><th>Link</th><th>Source</th><th>Location</th><th>Device</th><th>OS / browser</th><th>IP</th><th class="num">Click ID</th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?><tr>
      <td><?= h(date('d M Y, H:i:s', strtotime($r['timestamp']))) ?></td>
      <td><a class="cell-title" href="<?= url('links/view.php?id=' . (int) $r['cid']) ?>"><?= h($r['campaign_name']) ?></a></td>
      <td title="<?= h($r['gclid'] ?? '') ?>"><?= source_pill($r['gclid'], $r['is_real']) ?></td>
      <td><?= h($r['location'] ?: 'Unknown') ?></td><td><?= h($r['device_type']) ?></td><td><?= h($r['os'] . ' / ' . $r['browser']) ?></td>
      <td class="mono"><a href="<?= url('reports/ip.php?q=' . urlencode($r['ip_address'])) ?>"><?= h($r['ip_address']) ?></a></td>
      <td class="num mono"><a href="<?= url('reports/gclid.php?q=' . encode_click_id((int) $r['id'])) ?>"><?= h(encode_click_id((int) $r['id'])) ?></a></td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
  <div class="pager"><span>Page <?= $page ?> of <?= $pages ?>, <?= fmt_n($total) ?> clicks</span><div class="actions">
    <?php if ($page > 1): ?><a class="btn ghost sm" href="<?= h($qs(['page' => $page - 1])) ?>">Previous</a><?php endif; ?>
    <?php if ($page < $pages): ?><a class="btn ghost sm" href="<?= h($qs(['page' => $page + 1])) ?>">Next</a><?php endif; ?></div></div>
<?php endif; ?>
</section>
<?php ui_footer();
