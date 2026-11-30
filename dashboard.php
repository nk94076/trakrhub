<?php
require __DIR__ . '/required/ui.php';
$me = require_login();
[$w, $t, $p] = scope('c');
$J = "FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id WHERE $w";

$k = db_one("SELECT
    SUM(cl.timestamp >= CURDATE()) today,
    SUM(cl.timestamp >= CURDATE() - INTERVAL 1 DAY AND cl.timestamp < CURDATE()) yday,
    SUM(cl.timestamp >= CURDATE() - INTERVAL 6 DAY) w,
    SUM(cl.timestamp >= CURDATE() - INTERVAL 13 DAY AND cl.timestamp < CURDATE() - INTERVAL 6 DAY) pw,
    SUM(cl.timestamp >= CURDATE() - INTERVAL 6 DAY AND cl.gclid <> '') gw,
    SUM(cl.timestamp >= CURDATE() - INTERVAL 13 DAY AND cl.timestamp < CURDATE() - INTERVAL 6 DAY AND cl.gclid <> '') gpw,
    SUM(cl.timestamp >= CURDATE() - INTERVAL 6 DAY AND cl.is_real = 0) bw
  $J AND cl.timestamp >= CURDATE() - INTERVAL 13 DAY", $t, $p) ?? [];
$L = db_one("SELECT COUNT(*) n, SUM(c.status = 'active') a FROM campaigns c WHERE $w", $t, $p) ?? [];
$everClick = (int) (db_one("SELECT COUNT(*) n $J", $t, $p)['n'] ?? 0);
$everG     = (int) (db_one("SELECT COUNT(*) n $J AND cl.gclid <> ''", $t, $p)['n'] ?? 0);

$range = (int) ($_GET['range'] ?? 30); if (!in_array($range, [7, 14, 30, 90], true)) $range = 30;
$rows = db_all("SELECT DATE(cl.timestamp) d, SUM(cl.gclid <> '') g, SUM(cl.gclid = '' OR cl.gclid IS NULL) dr, COUNT(*) n
                $J AND cl.timestamp >= CURDATE() - INTERVAL ? DAY AND cl.is_real = 1 GROUP BY DATE(cl.timestamp)", $t . 'i', array_merge($p, [$range - 1]));
$sg = day_series($rows, $range, 'g'); $sd = day_series($rows, $range, 'dr');
$s14 = array_slice(array_values(day_series($rows, $range, 'n')), -14);
$g14 = array_slice(array_values($sg), -14);
$lk = db_all("SELECT DATE(c.created_at) d, COUNT(*) n FROM campaigns c WHERE $w AND c.created_at >= CURDATE() - INTERVAL 13 DAY GROUP BY DATE(c.created_at)", $t, $p);
$l14 = []; $acc = max(0, (int) ($L['n'] ?? 0) - array_sum(array_column($lk, 'n'))); foreach (day_series($lk, 14) as $v) { $acc += $v; $l14[] = $acc; }

$top = db_all("SELECT c.id, c.campaign_name, c.status, c.main_url, COUNT(cl.id) n FROM campaigns c
               LEFT JOIN click_logs cl ON cl.campaign_id = c.id AND cl.timestamp >= CURDATE() - INTERVAL 6 DAY AND cl.is_real = 1
               WHERE $w GROUP BY c.id ORDER BY n DESC, c.id DESC LIMIT 6", $t, $p);
$spark = [];
if ($top) {
    $ids = implode(',', array_map(fn($r) => (int) $r['id'], $top));
    foreach (db_all("SELECT campaign_id cid, DATE(timestamp) d, COUNT(*) n FROM click_logs WHERE campaign_id IN ($ids) AND timestamp >= CURDATE() - INTERVAL 13 DAY AND is_real = 1 GROUP BY campaign_id, DATE(timestamp)") as $r)
        $spark[$r['cid']][] = $r;
}
$stream = db_all("SELECT cl.id, cl.timestamp, cl.gclid, cl.device_type, cl.os, cl.location, cl.is_real, c.campaign_name $J ORDER BY cl.id DESC LIMIT 12", $t, $p);
$lastId = (int) ($stream[0]['id'] ?? 0);

ui_header('Dashboard', 'dashboard');
$hour = (int) date('G');
$rangeSel = '<form method="get" class="range-select">' . icon('calendar') . '<select name="range" onchange="this.form.submit()" aria-label="Date range">'
  . implode('', array_map(fn($d) => '<option value="' . $d . '"' . ($range === $d ? ' selected' : '') . '>Last ' . $d . ' days</option>', [7, 14, 30, 90])) . '</select></form>';
page_head(($hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening')) . ', ' . explode(' ', display_name($me))[0],
          'Here is your traffic for today and the last 7 days.',
          $rangeSel . '<a class="btn ghost" href="' . url('reports/performance.php') . '">' . icon('bars') . 'Performance report</a>', true, ' <span class="wave-hand" aria-hidden="true">&#128075;</span>');
?>
<section class="kcards" aria-label="Key numbers">
  <div class="kcard k-blue"><div class="kic"><?= icon('click') ?></div><div><div class="lbl">Clicks today</div><div class="val"><?= fmt_n($k['today'] ?? 0) ?></div><div class="foot"><?= delta((float) ($k['today'] ?? 0), (float) ($k['yday'] ?? 0)) ?> vs yesterday</div></div><?= spark_area($s14, '#2F7BF5') ?></div>
  <div class="kcard k-violet"><div class="kic"><?= icon('click') ?></div><div><div class="lbl">Clicks, last 7 days</div><div class="val"><?= fmt_n($k['w'] ?? 0) ?></div><div class="foot"><?= delta((float) ($k['w'] ?? 0), (float) ($k['pw'] ?? 0)) ?> vs previous 7 days</div></div><?= spark_area($s14, '#7C5CFF') ?></div>
  <div class="kcard k-green"><div class="kic"><?= icon('ads') ?></div><div><div class="lbl">Google Ads clicks, 7 days</div><div class="val"><?= fmt_n($k['gw'] ?? 0) ?></div><div class="foot"><?= delta((float) ($k['gw'] ?? 0), (float) ($k['gpw'] ?? 0)) ?> vs previous 7 days</div></div><?= spark_area($g14, '#22C55E') ?></div>
  <div class="kcard k-orange"><div class="kic"><?= icon('link') ?></div><div><div class="lbl">Active links</div><div class="val"><?= fmt_n($L['a'] ?? 0) ?></div><div class="foot"><?= fmt_n($L['n'] ?? 0) ?> total, <?= fmt_n($k['bw'] ?? 0) ?> bots blocked</div></div><?= spark_area($l14, '#FB923C') ?></div>
</section>

<?php if (!$L['n'] || !$everClick || !$everG): ?>
<section class="panel">
  <div class="panel-head"><div><h2>Get set up</h2><p>Three steps to start tracking your Google Ads clicks.</p></div></div>
  <ul class="check">
    <li class="<?= $L['n'] ? 'done' : '' ?>"><span class="tick"></span><div><b>Create your first link</b><span>Give it a name and your landing page URL.</span></div><?php if (!$L['n']): ?><a class="btn sm go" href="<?= url('links/new.php') ?>">Create link</a><?php endif; ?></li>
    <li class="<?= $everClick ? 'done' : '' ?>"><span class="tick"></span><div><b>Test it with one click</b><span>Open your tracking link once. It should appear here within seconds.</span></div><?php if ($L['n'] && !$everClick): ?><a class="btn ghost sm go" href="<?= url('links/') ?>">Open links</a><?php endif; ?></li>
    <li class="<?= $everG ? 'done' : '' ?>"><span class="tick"></span><div><b>Add the template to Google Ads</b><span>Paste your tracking template in the campaign's URL options.</span></div><?php if ($L['n'] && !$everG): ?><a class="btn ghost sm go" href="<?= url('google-ads.php') ?>">Show me how</a><?php endif; ?></li>
  </ul>
</section>
<?php endif; ?>

<div class="cols c-main">
  <section class="panel">
    <div class="panel-head"><div class="ph"><?= icon('bars') ?><div><h2>Traffic, last <?= $range ?> days</h2><p>Real clicks only. Bots are excluded.</p></div></div>
      <div class="legend"><span><i style="background:#5B3DF5"></i>Google Ads</span><span><i style="background:#2F9BF5"></i>Direct links</span></div></div>
    <div class="chart-wrap"><?= area_chart($sg, $sd) ?></div>
  </section>

  <section class="panel">
    <div class="panel-head"><div class="ph"><?= icon('bolt') ?><div><h2>Live clicks</h2><p>Updates every 10 seconds</p></div></div><span class="pill live"><span class="dot"></span>Live</span></div>
    <ul class="stream" id="stream">
      <?php foreach ($stream as $r): $g = ($r['gclid'] ?? '') !== ''; ?>
        <li><span class="src <?= $g ? 'g' : 'd' ?>" title="<?= $g ? 'Google Ads' : 'Direct link' ?>"><?= $g ? 'G' : 'D' ?></span>
          <div class="what"><b><?= h($r['campaign_name']) ?></b><span><?= h(($r['location'] ?: 'Unknown location') . ', ' . $r['device_type'] . ', ' . $r['os']) ?><?= !$r['is_real'] ? ' (bot)' : '' ?></span></div>
          <time><?= h(date('H:i:s', strtotime($r['timestamp']))) ?></time></li>
      <?php endforeach; ?>
      <?php if (!$stream): ?><li id="stream-empty" style="display:block;color:var(--muted)">No clicks yet. Open one of your tracking links and watch it arrive here.</li><?php endif; ?>
    </ul>
  </section>
</div>

<section class="panel">
  <div class="panel-head"><div class="ph"><?= icon('link') ?><div><h2>Top links this week</h2><p>Real clicks in the last 7 days, with a 14-day trend</p></div></div><a class="btn ghost sm" href="<?= url('links/') ?>">View all links<?= icon('arrow') ?></a></div>
  <?php if ($top): ?>
  <div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>Link</th><th>Status</th><th>14-day trend</th><th class="num">Clicks, 7 days</th></tr></thead>
    <tbody><?php foreach ($top as $r): ?><tr>
      <td><div style="display:flex;gap:12px;align-items:center"><span class="row-ic"><?= icon('link') ?></span><div style="min-width:0"><a class="cell-title" href="<?= url('links/view.php?id=' . (int) $r['id']) ?>"><?= h($r['campaign_name']) ?></a><span class="cell-sub"><?= h($r['main_url']) ?></span></div></div></td>
      <td><?= status_badge($r['status']) ?></td>
      <td><?= sparkline(array_values(day_series($spark[$r['id']] ?? [], 14))) ?></td>
      <td class="num"><b><?= fmt_n($r['n']) ?></b></td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
  <?php else: ?>
    <div class="empty"><?= empty_art() ?><h3>No links yet</h3><p>Create a link for each offer or landing page you promote.</p><a class="btn" href="<?= url('links/new.php') ?>"><?= icon('plus') ?>Create link</a></div>
  <?php endif; ?>
</section>
<?php
ui_footer(<<<JS
(function () {
  var last = {$lastId}, ul = document.getElementById('stream');
  function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
  function poll() {
    fetch('/api/live.php?after=' + last, {credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (rows) {
      if (!rows.length) return;
      var e = document.getElementById('stream-empty'); if (e) e.remove();
      rows.reverse().forEach(function (c) {
        last = Math.max(last, c.id);
        var li = document.createElement('li'); li.className = 'new';
        li.innerHTML = '<span class="src ' + (c.g ? 'g' : 'd') + '">' + (c.g ? 'G' : 'D') + '</span><div class="what"><b>' + esc(c.link) + '</b><span>' + esc(c.meta) + (c.bot ? ' (bot)' : '') + '</span></div><time>' + esc(c.time) + '</time>';
        ul.insertBefore(li, ul.firstChild);
      });
      while (ul.children.length > 30) ul.removeChild(ul.lastChild);
    }).catch(function () {});
  }
  setInterval(function () { if (!document.hidden) poll(); }, 10000);
})();
JS);
