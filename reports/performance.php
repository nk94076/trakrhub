<?php
/* Performance report: group clicks by any dimension, like a pivot table. */
require __DIR__ . '/../required/ui.php';
require_login();
[$w, $t, $p] = scope('c');

$dims = [
    'date'    => ['Date', "DATE(cl.timestamp)"],
    'link'    => ['Link', "CONCAT(c.campaign_name, ' (#', c.id, ')')"],
    'source'  => ['Source', "IF(cl.gclid <> '', 'Google Ads', 'Direct link')"],
    'country' => ['Country', "IF(cl.location = '' OR cl.location IS NULL, 'Unknown', SUBSTRING_INDEX(cl.location, ', ', -1))"],
    'city'    => ['City', "IF(cl.location = '' OR cl.location IS NULL, 'Unknown', SUBSTRING_INDEX(cl.location, ', ', 1))"],
    'device'  => ['Device', "cl.device_type"],
    'os'      => ['OS', "cl.os"],
    'browser' => ['Browser', "cl.browser"],
    'hour'    => ['Hour of day', "LPAD(HOUR(cl.timestamp), 2, '0')"],
];
$group = isset($dims[$_GET['group'] ?? '']) ? $_GET['group'] : 'date';
$ranges = ['today' => 'Today', 'yesterday' => 'Yesterday', '7d' => 'Last 7 days', '30d' => 'Last 30 days', 'month' => 'This month', 'custom' => 'Custom'];
$range = isset($ranges[$_GET['range'] ?? '']) ? $_GET['range'] : '7d';
$valid = fn($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $d);
[$from, $to] = match ($range) {
    'today' => [date('Y-m-d'), date('Y-m-d')],
    'yesterday' => [date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))],
    '30d' => [date('Y-m-d', strtotime('-29 days')), date('Y-m-d')],
    'month' => [date('Y-m-01'), date('Y-m-d')],
    'custom' => [$valid($_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-d', strtotime('-6 days')), $valid($_GET['to'] ?? '') ? $_GET['to'] : date('Y-m-d')],
    default => [date('Y-m-d', strtotime('-6 days')), date('Y-m-d')],
};
$linkId = (int) ($_GET['link'] ?? 0);
$links = db_all("SELECT c.id, c.campaign_name FROM campaigns c WHERE $w ORDER BY c.campaign_name", $t, $p);

$cond = [$w, 'cl.timestamp >= ? AND cl.timestamp < ? + INTERVAL 1 DAY']; $types = $t . 'ss'; $params = array_merge($p, [$from, $to]);
if ($linkId) { $cond[] = 'c.id = ?'; $types .= 'i'; $params[] = $linkId; }
$expr = $dims[$group][1];
$sql = "SELECT $expr k, COUNT(*) clicks, SUM(cl.is_real = 1) real_c, SUM(cl.is_real = 0) bots,
               SUM(cl.gclid <> '' AND cl.is_real = 1) gads, COUNT(DISTINCT cl.ip_address) ips
        FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id
        WHERE " . implode(' AND ', $cond) . " GROUP BY k ORDER BY " . ($group === 'date' || $group === 'hour' ? 'k DESC' : 'real_c DESC') . " LIMIT 1000";
$rows = db_all($sql, $types, $params);
$tot = ['clicks' => 0, 'real_c' => 0, 'bots' => 0, 'gads' => 0];
foreach ($rows as $r) foreach ($tot as $kk => $_) $tot[$kk] += (int) $r[$kk];
$ipsTotal = (int) (db_one("SELECT COUNT(DISTINCT cl.ip_address) n FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id WHERE " . implode(' AND ', $cond), $types, $params)['n'] ?? 0);

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="adstrackio-performance-' . $group . '-' . $from . '-' . $to . '.csv"');
    $o = fopen('php://output', 'w');
    fputcsv($o, [$dims[$group][0], 'Clicks', 'Real clicks', 'Google Ads clicks', 'Bot clicks', 'Bot %', 'Unique IPs']);
    foreach ($rows as $r) fputcsv($o, [$r['k'], $r['clicks'], $r['real_c'], $r['gads'], $r['bots'], $r['clicks'] ? round($r['bots'] / $r['clicks'] * 100, 1) : 0, $r['ips']]);
    exit;
}

$qs = fn(array $x) => '?' . http_build_query(array_merge($_GET, $x));
$maxReal = max(1, max(array_column($rows, 'real_c') ?: [0]));
ui_header('Performance report', 'reports-performance');
page_head('Performance report', 'Break your clicks down by date, link, source, country, device and more.',
          '<a class="btn ghost" href="' . h($qs(['export' => 'csv'])) . '">' . icon('download') . 'Export CSV</a>');
?>
<section class="panel">
  <form class="toolbar" method="get" id="pf">
    <div class="f">Date range<select name="range" onchange="document.getElementById('cr').style.display=this.value==='custom'?'flex':'none'"><?php foreach ($ranges as $kk => $v): ?><option value="<?= $kk ?>" <?= $range === $kk ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
    <div id="cr" style="display:<?= $range === 'custom' ? 'flex' : 'none' ?>;gap:10px">
      <div class="f">From<input type="date" name="from" value="<?= h($from) ?>"></div><div class="f">To<input type="date" name="to" value="<?= h($to) ?>"></div></div>
    <div class="f">Link<select name="link"><option value="">All links</option><?php foreach ($links as $l): ?><option value="<?= (int) $l['id'] ?>" <?= $linkId === (int) $l['id'] ? 'selected' : '' ?>><?= h($l['campaign_name']) ?></option><?php endforeach; ?></select></div>
    <input type="hidden" name="group" value="<?= h($group) ?>">
    <button class="btn">Apply</button>
  </form>
  <div class="toolbar" style="align-items:center">
    <span class="small" style="font-weight:600">Group by</span>
    <div class="seg" style="flex-wrap:wrap"><?php foreach ($dims as $kk => [$label]): ?><a href="<?= h($qs(['group' => $kk])) ?>" class="<?= $group === $kk ? 'on' : '' ?>"><?= h($label) ?></a><?php endforeach; ?></div>
  </div>
  <div class="kpis" style="border:0;box-shadow:none;border-radius:0;margin:0;border-bottom:1px solid var(--line-2)">
    <div class="kpi"><div class="lbl">Real clicks</div><div class="val"><?= fmt_n($tot['real_c']) ?></div><div class="foot"><?= h(date('d M', strtotime($from))) ?> to <?= h(date('d M Y', strtotime($to))) ?></div></div>
    <div class="kpi"><div class="lbl">Google Ads clicks</div><div class="val"><?= fmt_n($tot['gads']) ?></div><div class="foot"><?= $tot['real_c'] ? round($tot['gads'] / $tot['real_c'] * 100) : 0 ?>% of real clicks</div></div>
    <div class="kpi"><div class="lbl">Unique IPs</div><div class="val"><?= fmt_n($ipsTotal) ?></div><div class="foot"><?= $ipsTotal ? round($tot['clicks'] / $ipsTotal, 2) : 0 ?> clicks per IP</div></div>
    <div class="kpi"><div class="lbl">Bot clicks</div><div class="val"><?= fmt_n($tot['bots']) ?></div><div class="foot"><?= $tot['clicks'] ? round($tot['bots'] / $tot['clicks'] * 100, 1) : 0 ?>% of all clicks</div></div>
  </div>
  <?php if (!$rows): ?>
    <div class="empty"><?= empty_art() ?><h3>No clicks in this period</h3><p>Pick a longer date range or another link.</p></div>
  <?php else: ?>
  <div class="tbl-scroll"><table class="tbl">
    <thead><tr><th><?= h($dims[$group][0]) ?></th><th class="num">Real clicks</th><th style="width:22%"></th><th class="num">Google Ads</th><th class="num">Bots</th><th class="num">Bot %</th><th class="num">Unique IPs</th></tr></thead>
    <tbody>
    <?php
$cn = ['IN' => 'India', 'AE' => 'United Arab Emirates', 'US' => 'United States', 'GB' => 'United Kingdom', 'SG' => 'Singapore', 'SA' => 'Saudi Arabia', 'NP' => 'Nepal', 'BD' => 'Bangladesh', 'PK' => 'Pakistan', 'LK' => 'Sri Lanka', 'CA' => 'Canada', 'AU' => 'Australia', 'DE' => 'Germany', 'FR' => 'France', 'NL' => 'Netherlands', 'QA' => 'Qatar', 'KW' => 'Kuwait', 'OM' => 'Oman', 'MY' => 'Malaysia', 'ID' => 'Indonesia'];
$flag = fn($c) => preg_match('/^[A-Z]{2}$/', $c) ? mb_chr(0x1F1E6 + ord($c[0]) - 65) . mb_chr(0x1F1E6 + ord($c[1]) - 65) . ' ' : '';
foreach ($rows as $r): $k = $group === 'country' && preg_match('/^[A-Z]{2}$/', (string) $r['k']) ? $flag($r['k']) . ($cn[$r['k']] ?? $r['k']) : ($group === 'date' ? date('D, d M Y', strtotime($r['k'])) : ($group === 'hour' ? $r['k'] . ':00 to ' . $r['k'] . ':59' : ($r['k'] ?: 'Unknown'))); ?>
      <tr><td><b><?= h($k) ?></b></td>
        <td class="num"><b><?= fmt_n($r['real_c']) ?></b></td>
        <td><div style="height:8px;border-radius:4px;background:var(--line-2)"><div style="height:8px;border-radius:4px;background:var(--brand);width:<?= round($r['real_c'] / $maxReal * 100) ?>%"></div></div></td>
        <td class="num"><?= fmt_n($r['gads']) ?></td><td class="num"><?= fmt_n($r['bots']) ?></td>
        <td class="num"><?= $r['clicks'] ? round($r['bots'] / $r['clicks'] * 100, 1) : 0 ?>%</td><td class="num"><?= fmt_n($r['ips']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr style="background:#FAFBFD;font-weight:700"><td>Total</td><td class="num"><?= fmt_n($tot['real_c']) ?></td><td></td><td class="num"><?= fmt_n($tot['gads']) ?></td><td class="num"><?= fmt_n($tot['bots']) ?></td><td class="num"><?= $tot['clicks'] ? round($tot['bots'] / $tot['clicks'] * 100, 1) : 0 ?>%</td><td class="num"><?= fmt_n($ipsTotal) ?></td></tr></tfoot>
  </table></div>
  <?php endif; ?>
</section>
<?php ui_footer();
