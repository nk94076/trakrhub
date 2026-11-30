<?php
require __DIR__ . '/../required/ui.php';
require_login();
$id   = (int) ($_GET['id'] ?? 0);
$link = load_link($id);

$st = db_one("SELECT COUNT(*) total, SUM(DATE(timestamp) = CURDATE()) today, SUM(timestamp >= CURDATE() - INTERVAL 6 DAY) week,
                     SUM(gclid <> '') gads, SUM(is_real = 0) bots FROM click_logs WHERE campaign_id = ?", 'i', [$id]) ?? [];
$recent = db_all("SELECT timestamp, ip_address, device_type, os, browser, location, gclid, is_real FROM click_logs
                  WHERE campaign_id = ? ORDER BY id DESC LIMIT 15", 'i', [$id]);
$active = ($link['status'] ?? '') === 'active';
$suffix = $link['gclid_param'] ? $link['gclid_param'] . '={gclid}' : '';

ui_header($link['campaign_name'], 'links', 'Link #' . $id);
$n = fn($k) => number_format((int) ($st[$k] ?? 0));
?>
<div class="card-head">
  <div class="actions"><?= status_badge($link['status']) ?><span class="small">Destination: <a href="<?= h($link['main_url']) ?>" target="_blank" rel="noopener"><?= h(mb_strimwidth($link['main_url'], 0, 70, '…')) ?></a></span></div>
  <div class="actions">
    <a class="btn ghost sm" href="<?= url('links/new.php?id=' . $id) ?>">Edit</a>
    <form method="post" action="<?= url('links/action.php') ?>" style="margin:0"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
      <input type="hidden" name="do" value="<?= $active ? 'pause' : 'activate' ?>"><button class="btn ghost sm"><?= $active ? 'Pause' : 'Activate' ?></button></form>
    <a class="btn ghost sm" href="<?= url('reports/clicks.php?link=' . $id) ?>">All clicks</a>
  </div>
</div>

<div class="grid g4" style="margin-bottom:20px">
  <div class="stat"><div class="lbl">Today</div><div class="val"><?= $n('today') ?></div></div>
  <div class="stat"><div class="lbl">Last 7 days</div><div class="val"><?= $n('week') ?></div></div>
  <div class="stat"><div class="lbl">All time</div><div class="val"><?= $n('total') ?></div></div>
  <div class="stat"><div class="lbl">From Google Ads</div><div class="val"><?= $n('gads') ?></div><div class="hint"><?= $n('bots') ?> bot clicks filtered</div></div>
</div>

<div class="grid g2">
  <div class="card">
    <h2>1. Tracking link</h2>
    <p class="sub">Use this anywhere except Google Ads: Facebook, Instagram, Telegram, WhatsApp, email, websites.</p>
    <?= copy_box('plainLink', tracking_link($link)) ?>
    <?php if (!$active): ?><div class="note warn">This link is paused, so the tracking link shows "not active". Activate it to send visitors.</div><?php endif; ?>
    <p class="small" style="margin:12px 0 0">Visitors go to your destination URL. Extra parameters on the link are passed along, plus our <code>click_id</code>.</p>
  </div>
  <div class="card">
    <h2>2. Google Ads tracking template</h2>
    <p class="sub">Use this only in Google Ads. Visitors land on the ad's Final URL; we record the click and the GCLID.</p>
    <?= copy_box('gTemplate', google_template($link)) ?>
    <ol class="step-list" style="margin-top:16px">
      <li><b>Paste the template</b><span class="small">Google Ads → Campaign → Settings → Additional settings → Campaign URL options → Tracking template.</span></li>
      <li><b>Keep your Final URL</b><span class="small">The ad's Final URL must be on the same domain as the display URL.</span></li>
      <?php if ($suffix): ?><li><b>Final URL suffix</b><span class="small">To send the click ID to your affiliate network, put <code><?= h($suffix) ?></code> in the Final URL suffix field.</span></li><?php endif; ?>
      <li><b>Test and save</b><span class="small">Click "Test" in Google Ads. It should show a redirect to your Final URL.</span></li>
    </ol>
    <a href="<?= url('google-ads.php?id=' . $id) ?>">Full Google Ads guide →</a>
  </div>
</div>

<div class="card">
  <div class="card-head"><h2>Latest clicks on this link</h2><a class="btn ghost sm" href="<?= url('reports/clicks.php?link=' . $id) ?>">See all</a></div>
  <?php if ($recent): ?>
  <div class="tbl-wrap"><table>
    <thead><tr><th>Time</th><th>Source</th><th>Device</th><th>OS / Browser</th><th>Location</th><th>IP</th></tr></thead>
    <tbody><?php foreach ($recent as $r): ?><tr>
      <td><?= h(date('d M, H:i:s', strtotime($r['timestamp']))) ?></td>
      <td><?= ($r['gclid'] ?? '') !== '' ? '<span class="badge b-active">Google Ads</span>' : '<span class="small">Direct link</span>' ?><?= (int) $r['is_real'] === 0 ? ' <span class="badge b-pending">Bot</span>' : '' ?></td>
      <td><?= h($r['device_type']) ?></td><td><?= h($r['os'] . ' / ' . $r['browser']) ?></td><td><?= h($r['location'] ?: '—') ?></td><td><?= h($r['ip_address']) ?></td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
  <?php else: ?><p class="small">No clicks yet. Open the tracking link once to test it.</p><?php endif; ?>
</div>
<?php ui_footer();
