<?php
require __DIR__ . '/../required/ui.php';
require_login();
[$w, $t, $p] = scope('c');
$q = trim($_GET['q'] ?? '');
$rows = [];
if ($q !== '') {
    $rows = db_all("SELECT cl.*, c.campaign_name, c.id cid FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id
                    WHERE $w AND (cl.gclid = ? OR cl.id = ?) ORDER BY cl.id DESC LIMIT 20",
                   $t . 'si', array_merge($p, [$q, decode_click_id($q)]));
}
ui_header('GCLID lookup', 'reports-gclid');
page_head('GCLID lookup', 'Paste a Google click ID or an ' . app_brand() . ' click_id to see exactly where that click came from.');
?>
<section class="panel">
  <form class="toolbar" method="get" style="border:0">
    <div class="f" style="flex:1">GCLID or click_id<input type="search" name="q" value="<?= h($q) ?>" placeholder="EAIaIQobChMI... or 10482" style="width:100%;font-family:var(--mono)" autofocus></div>
    <button class="btn"><?= icon('search') ?>Find click</button>
  </form>
</section>
<?php if ($q !== '' && !$rows): ?>
  <section class="panel"><div class="empty"><?= empty_art() ?><h3>No click with this ID</h3><p>GCLIDs are case-sensitive. Copy the full value from your network or conversion report.</p></div></section>
<?php endif; ?>
<?php foreach ($rows as $r): ?>
  <section class="panel">
    <div class="panel-head"><div><h2>Click <?= h(encode_click_id((int) $r['id'])) ?></h2><p><?= h(date('l, d M Y, H:i:s', strtotime($r['timestamp']))) ?> IST</p></div>
      <div class="actions"><?= source_pill($r['gclid'], $r['is_real']) ?><a class="btn ghost sm" href="<?= url('links/view.php?id=' . (int) $r['cid']) ?>">Open link</a></div></div>
    <div class="panel-body"><dl class="kv">
      <dt>Link</dt><dd><?= h($r['campaign_name']) ?></dd>
      <dt>GCLID</dt><dd class="mono"><?= h($r['gclid'] ?: 'None (direct click)') ?></dd>
      <?php foreach (['gbraid', 'wbraid'] as $k) if (!empty($r[$k])): ?><dt><?= strtoupper($k) ?></dt><dd class="mono"><?= h($r[$k]) ?></dd><?php endif; ?>
      <dt>IP address</dt><dd class="mono"><?= h($r['ip_address']) ?></dd>
      <dt>Location</dt><dd><?= h($r['location'] ?: 'Unknown') ?></dd>
      <dt>Device, OS, browser</dt><dd><?= h($r['device_type'] . ', ' . $r['os'] . ', ' . $r['browser']) ?></dd>
      <dt>Referrer</dt><dd><?= h($r['referrer'] ?: 'None') ?></dd>
      <dt>Language</dt><dd><?= h($r['language'] ?: 'Unknown') ?></dd>
      <dt>User agent</dt><dd class="small mono"><?= h($r['user_agent']) ?></dd>
    </dl></div>
  </section>
<?php endforeach; ?>
<?php ui_footer();
