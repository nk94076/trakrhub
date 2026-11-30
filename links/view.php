<?php
require __DIR__ . '/../required/ui.php';
require_login();
$id   = (int) ($_GET['id'] ?? 0);
$link = load_link($id);

$st = db_one("SELECT COUNT(*) total, SUM(timestamp >= CURDATE()) today, SUM(timestamp >= CURDATE() - INTERVAL 1 DAY AND timestamp < CURDATE()) yday,
                     SUM(timestamp >= CURDATE() - INTERVAL 6 DAY) week, SUM(timestamp >= CURDATE() - INTERVAL 13 DAY AND timestamp < CURDATE() - INTERVAL 6 DAY) pweek,
                     SUM(gclid <> '') gads, MAX(timestamp) last
              FROM click_logs WHERE campaign_id = ? AND is_real = 1", 'i', [$id]) ?? [];
$bots = (int) (db_one("SELECT COUNT(*) n FROM click_logs WHERE campaign_id = ? AND is_real = 0", 'i', [$id])['n'] ?? 0);
$rows = db_all("SELECT DATE(timestamp) d, SUM(gclid <> '') g, SUM(gclid = '' OR gclid IS NULL) dr FROM click_logs
                WHERE campaign_id = ? AND is_real = 1 AND timestamp >= CURDATE() - INTERVAL 29 DAY GROUP BY DATE(timestamp)", 'i', [$id]);
$recent = db_all("SELECT id, timestamp, ip_address, device_type, os, browser, location, gclid, is_real FROM click_logs
                  WHERE campaign_id = ? ORDER BY id DESC LIMIT 12", 'i', [$id]);
$active = ($link['status'] ?? '') === 'active';
$host = parse_url($link['main_url'], PHP_URL_HOST) ?: $link['main_url'];

ui_header($link['campaign_name'], 'links');
page_head($link['campaign_name'],
    '<a href="' . url('links/') . '">Links</a> / #' . $id . ' &nbsp; ' . h(ago($st['last'] ?? null) === 'never' ? 'No clicks yet' : 'Last click ' . ago($st['last'] ?? null)),
    status_form($link, 'links/view.php?id=' . $id)
    . '<a class="btn ghost" href="' . url('links/new.php?id=' . $id) . '">' . icon('edit') . 'Edit</a>'
    . '<a class="btn ghost" href="' . url('reports/clicks.php?link=' . $id) . '">Click log</a>');
?>
<section class="panel">
  <div class="route" aria-label="Click route">
    <div class="node"><div class="t">Visitor clicks</div><div class="v">Ad, post or message</div></div>
    <div class="wire"></div>
    <div class="node core"><div class="t">Recorded by AdsTrackio</div><div class="v"><?= h(parse_url(tracker_base_url(), PHP_URL_HOST)) ?></div></div>
    <div class="wire"></div>
    <div class="node"><div class="t">Tracking link lands on</div><div class="v" title="<?= h($link['main_url']) ?>"><?= h($host) ?></div></div>
  </div>
  <div class="kpis" style="border:0;box-shadow:none;border-radius:0;margin:0">
    <div class="kpi"><div class="lbl">Today</div><div class="val"><?= fmt_n($st['today'] ?? 0) ?></div><div class="foot"><?= delta((float) ($st['today'] ?? 0), (float) ($st['yday'] ?? 0)) ?> vs yesterday</div></div>
    <div class="kpi"><div class="lbl">Last 7 days</div><div class="val"><?= fmt_n($st['week'] ?? 0) ?></div><div class="foot"><?= delta((float) ($st['week'] ?? 0), (float) ($st['pweek'] ?? 0)) ?> vs previous 7 days</div></div>
    <div class="kpi"><div class="lbl">From Google Ads</div><div class="val"><?= fmt_n($st['gads'] ?? 0) ?></div><div class="foot">All time, with a GCLID</div></div>
    <div class="kpi"><div class="lbl">All time</div><div class="val"><?= fmt_n($st['total'] ?? 0) ?></div><div class="foot"><?= fmt_n($bots) ?> bot clicks excluded</div></div>
  </div>
</section>

<div class="cols c-2" id="setup">
  <section class="panel">
    <div class="panel-head"><div><h2>Google Ads tracking template</h2><p>Paste once in Google Ads. Visitors land on the ad's Final URL.</p></div><span class="pill gads">Google Ads</span></div>
    <div class="panel-body">
      <?= copy_box('gTemplate', google_template($link), true) ?>
      <ol class="steps" style="margin-top:20px">
        <li><b>Open campaign settings</b><span>Campaign, then Settings, Additional settings, Campaign URL options.</span></li>
        <li><b>Paste into Tracking template</b><span>Leave your ads' Final URLs as they are.</span></li>
        <?php if ($link['gclid_param']): ?><li><b>Set the Final URL suffix</b><span>Enter <code><?= h($link['gclid_param']) ?>={gclid}</code> so your affiliate network gets the click ID.</span></li><?php endif; ?>
        <li><b>Click Test, then Save</b><span>Google should show a redirect through <?= h(parse_url(tracker_base_url(), PHP_URL_HOST)) ?>.</span></li>
      </ol>
      <p class="small" style="margin:16px 0 0"><a href="<?= url('google-ads.php?id=' . $id) ?>">Full Google Ads guide and FAQ</a></p>
    </div>
  </section>
  <section class="panel">
    <div class="panel-head"><div><h2>Tracking link</h2><p>For Facebook, Instagram, Telegram, WhatsApp, email and websites.</p></div><span class="pill direct">Direct</span></div>
    <div class="panel-body">
      <?= copy_box('plainLink', tracking_link($link)) ?>
      <?php if (!$active): ?><div class="note warn">This link is paused, so the tracking link shows "not active". Switch it on above to send visitors.</div><?php endif; ?>
      <dl class="kv" style="margin-top:14px">
        <dt>Sends visitors to</dt><dd><a href="<?= h($link['main_url']) ?>" target="_blank" rel="noopener" class="mono"><?= h($link['main_url']) ?></a></dd>
        <dt>Adds to the URL</dt><dd><code>click_id</code> and any parameters on the link<?= $link['blocked_params'] ? ', except ' . h($link['blocked_params']) : '' ?></dd>
        <?php if ($link['description']): ?><dt>Notes</dt><dd><?= nl2br(h($link['description'])) ?></dd><?php endif; ?>
      </dl>
    </div>
  </section>
</div>

<section class="panel">
  <div class="panel-head"><div><h2>Clicks, last 30 days</h2><p>Real clicks only</p></div><div class="legend"><span><i style="background:#5B3DF5"></i>Google Ads</span><span><i style="background:#2F9BF5"></i>Direct</span></div></div>
  <div class="chart-wrap"><?= area_chart(day_series($rows, 30, 'g'), day_series($rows, 30, 'dr')) ?></div>
</section>

<section class="panel">
  <div class="panel-head"><div><h2>Latest clicks</h2></div><a class="btn ghost sm" href="<?= url('reports/clicks.php?link=' . $id) ?>">Open click log</a></div>
  <?php if ($recent): ?>
  <div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>Time</th><th>Source</th><th>Location</th><th>Device</th><th>OS / browser</th><th>IP</th><th class="num">Click ID</th></tr></thead>
    <tbody><?php foreach ($recent as $r): ?><tr>
      <td><?= h(date('d M, H:i:s', strtotime($r['timestamp']))) ?></td><td><?= source_pill($r['gclid'], $r['is_real']) ?></td>
      <td><?= h($r['location'] ?: 'Unknown') ?></td><td><?= h($r['device_type']) ?></td><td><?= h($r['os'] . ' / ' . $r['browser']) ?></td>
      <td class="mono"><?= h($r['ip_address']) ?></td><td class="num mono"><?= (int) $r['id'] ?></td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
  <?php else: ?><div class="empty"><?= empty_art() ?><h3>Waiting for the first click</h3><p>Open your tracking link once in a new tab. The click shows up here right away.</p></div><?php endif; ?>
</section>
<?php ui_footer();
