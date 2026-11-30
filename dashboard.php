<?php
require __DIR__ . '/required/ui.php';
$me = require_login();
[$w, $t, $p] = scope('c');

$links  = db_one("SELECT COUNT(*) n, SUM(c.status = 'active') a FROM campaigns c WHERE $w", $t, $p) ?? [];
$clicks = db_one("SELECT
        SUM(DATE(cl.timestamp) = CURDATE()) today,
        SUM(cl.timestamp >= CURDATE() - INTERVAL 6 DAY) week,
        SUM(cl.timestamp >= CURDATE() - INTERVAL 29 DAY) month,
        SUM(cl.timestamp >= CURDATE() - INTERVAL 29 DAY AND cl.gclid <> '') gads
    FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id WHERE $w", $t, $p) ?? [];

$daily = [];
foreach (db_all("SELECT DATE(cl.timestamp) d, COUNT(*) n FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id
                 WHERE $w AND cl.timestamp >= CURDATE() - INTERVAL 13 DAY GROUP BY DATE(cl.timestamp)", $t, $p) as $r) {
    $daily[$r['d']] = (int) $r['n'];
}
$days = [];
for ($i = 13; $i >= 0; $i--) { $d = date('Y-m-d', strtotime("-$i day")); $days[$d] = $daily[$d] ?? 0; }
$max = max(1, max($days));

$top = db_all("SELECT c.id, c.campaign_name, c.status, COUNT(cl.id) n FROM campaigns c
               LEFT JOIN click_logs cl ON cl.campaign_id = c.id AND cl.timestamp >= CURDATE() - INTERVAL 6 DAY
               WHERE $w GROUP BY c.id ORDER BY n DESC, c.id DESC LIMIT 5", $t, $p);
$recent = db_all("SELECT cl.timestamp, cl.ip_address, cl.device_type, cl.location, cl.gclid, c.campaign_name, c.id cid
                  FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id WHERE $w ORDER BY cl.id DESC LIMIT 8", $t, $p);

ui_header('Dashboard', 'dashboard', 'Hello ' . display_name($me) . ', here is how your links are doing.');
$n = fn($k, $a) => number_format((int) ($a[$k] ?? 0));
?>
<div class="grid g4" style="margin-bottom:20px">
  <div class="stat"><div class="lbl">Clicks today</div><div class="val"><?= $n('today', $clicks) ?></div></div>
  <div class="stat"><div class="lbl">Clicks, last 7 days</div><div class="val"><?= $n('week', $clicks) ?></div></div>
  <div class="stat"><div class="lbl">Google Ads clicks, 30 days</div><div class="val"><?= $n('gads', $clicks) ?></div><div class="hint">Clicks that carried a GCLID</div></div>
  <div class="stat"><div class="lbl">Links</div><div class="val"><?= $n('n', $links) ?></div><div class="hint"><?= $n('a', $links) ?> active</div></div>
</div>

<?php if ((int) ($links['n'] ?? 0) === 0): ?>
  <div class="card empty">
    <h3>Create your first tracking link</h3>
    <p>It takes one minute: give it a name and paste your landing page URL.</p>
    <a class="btn" href="<?= url('links/new.php') ?>"><?= icon('plus') ?>Create link</a>
  </div>
<?php endif; ?>

<div class="grid g2">
  <div class="card">
    <h2>Clicks, last 14 days</h2>
    <p class="sub">All your links together</p>
    <div class="chart"><?php foreach ($days as $d => $v): ?><div class="bar" style="height:<?= round($v / $max * 100) ?>%" title="<?= h(date('d M', strtotime($d))) ?>: <?= $v ?> clicks"><?php if ($v): ?><span><?= $v ?></span><?php endif; ?></div><?php endforeach; ?></div>
    <div class="chart-x"><?php foreach ($days as $d => $v): ?><div><?= h(date('d', strtotime($d))) ?></div><?php endforeach; ?></div>
  </div>
  <div class="card">
    <div class="card-head"><div><h2>Top links this week</h2><p class="sub" style="margin:0">By clicks in the last 7 days</p></div><a class="btn ghost sm" href="<?= url('links/') ?>">All links</a></div>
    <?php if ($top): ?>
    <table><tbody>
      <?php foreach ($top as $r): ?><tr><td><a class="link-name" href="<?= url('links/view.php?id=' . (int) $r['id']) ?>"><?= h($r['campaign_name']) ?></a></td><td><?= status_badge($r['status']) ?></td><td class="num"><b><?= number_format((int) $r['n']) ?></b> clicks</td></tr><?php endforeach; ?>
    </tbody></table>
    <?php else: ?><p class="small">No links yet.</p><?php endif; ?>
  </div>
</div>

<div class="card">
  <div class="card-head"><div><h2>Latest clicks</h2></div><a class="btn ghost sm" href="<?= url('reports/clicks.php') ?>">All clicks</a></div>
  <?php if ($recent): ?>
  <div class="tbl-wrap"><table>
    <thead><tr><th>Time</th><th>Link</th><th>Device</th><th>Location</th><th>IP</th><th>Source</th></tr></thead>
    <tbody><?php foreach ($recent as $r): ?><tr>
      <td><?= h(date('d M, H:i', strtotime($r['timestamp']))) ?></td>
      <td><a href="<?= url('links/view.php?id=' . (int) $r['cid']) ?>"><?= h($r['campaign_name']) ?></a></td>
      <td><?= h($r['device_type']) ?></td><td><?= h($r['location'] ?: '—') ?></td><td><?= h($r['ip_address']) ?></td>
      <td><?= $r['gclid'] !== '' && $r['gclid'] !== null ? '<span class="badge b-active">Google Ads</span>' : '<span class="small">Direct link</span>' ?></td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
  <?php else: ?><p class="small">No clicks yet. Share a link or add your Google Ads template to start seeing data.</p><?php endif; ?>
</div>
<?php ui_footer();
