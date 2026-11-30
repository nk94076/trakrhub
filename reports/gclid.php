<?php
require __DIR__ . '/../required/ui.php';
require_login();
[$w, $t, $p] = scope('c');
$q = trim($_GET['q'] ?? '');
$rows = [];
if ($q !== '') {
    $rows = db_all("SELECT cl.*, c.campaign_name, c.id cid FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id
                    WHERE $w AND (cl.gclid = ? OR cl.id = ?) ORDER BY cl.id DESC LIMIT 20",
                   $t . 'si', array_merge($p, [$q, ctype_digit($q) ? (int) $q : 0]));
}
ui_header('GCLID lookup', 'reports-gclid', 'Find a single click by Google click ID or AdsTrackio click_id');
?>
<form class="card filters" method="get">
  <div class="f" style="flex:1">GCLID or click_id<input type="search" name="q" value="<?= h($q) ?>" placeholder="Paste a GCLID (e.g. EAIaIQobChMI...) or a click_id number" style="width:100%" autofocus></div>
  <button class="btn">Find click</button>
</form>
<p class="small">Use this when an affiliate network or a conversion report gives you a GCLID or our <code>click_id</code>, to see which link, device, IP and time it belongs to.</p>
<?php if ($q !== '' && !$rows): ?>
  <div class="card empty"><h3>No click found</h3><p>Check the value. GCLIDs are case-sensitive.</p></div>
<?php endif; ?>
<?php foreach ($rows as $r): ?>
  <div class="card">
    <div class="card-head"><h2>Click #<?= (int) $r['id'] ?></h2><a class="btn ghost sm" href="<?= url('links/view.php?id=' . (int) $r['cid']) ?>">Open link</a></div>
    <dl class="kv">
      <dt>Time</dt><dd><?= h(date('d M Y, H:i:s', strtotime($r['timestamp']))) ?> (IST)</dd>
      <dt>Link</dt><dd><?= h($r['campaign_name']) ?></dd>
      <dt>GCLID</dt><dd><?= h($r['gclid'] ?: '—') ?></dd>
      <dt>IP address</dt><dd><?= h($r['ip_address']) ?></dd>
      <dt>Location</dt><dd><?= h($r['location'] ?: '—') ?></dd>
      <dt>Device / OS / Browser</dt><dd><?= h($r['device_type'] . ' / ' . $r['os'] . ' / ' . $r['browser']) ?></dd>
      <dt>Referrer</dt><dd><?= h($r['referrer'] ?: '—') ?></dd>
      <dt>Language</dt><dd><?= h($r['language'] ?: '—') ?></dd>
      <dt>Bot</dt><dd><?= $r['is_real'] ? 'No' : 'Yes' ?></dd>
      <dt>User agent</dt><dd class="small"><?= h($r['user_agent']) ?></dd>
    </dl>
  </div>
<?php endforeach; ?>
<?php ui_footer();
