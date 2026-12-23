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

ui_header($link['campaign_name'], 'camp-manage');
$adv = !empty($link['advertiser_id']) ? db_one("SELECT name FROM advertisers WHERE id = ?", 'i', [(int) $link['advertiser_id']]) : null;
$pubs = db_all("SELECT id, COALESCE(NULLIF(name,''), email) n FROM users WHERE role = 'publisher' AND " . tenant_users_sql() . " ORDER BY n");
$pixBase = tracker_base_url() . '/pixel.php?campaign_id=' . $id;
page_head($link['campaign_name'],
    '<a href="' . url('links/') . '">Campaigns</a> / #' . $id . ' &nbsp; ' . h(ago($st['last'] ?? null) === 'never' ? 'No clicks yet' : 'Last click ' . ago($st['last'] ?? null)),
    status_form($link, 'links/view.php?id=' . $id)
    . '<a class="btn ghost" href="' . url('links/new.php?id=' . $id) . '">' . icon('edit') . 'Edit</a>'
    . '<a class="btn ghost" href="' . url('reports/clicks.php?link=' . $id) . '">Click log</a>');
?>
<section class="panel">
  <div class="route" aria-label="Click route">
    <div class="node"><div class="t">Visitor clicks</div><div class="v">Ad, post or message</div></div>
    <div class="wire"></div>
    <div class="node core"><div class="t">Recorded by <?= h(app_brand()) ?></div><div class="v"><?= h(parse_url(tracker_base_url(), PHP_URL_HOST)) ?></div></div>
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
      <?php if (($netTpl = google_network_template($link)) !== ''): ?>
      <h3 style="margin:22px 0 6px;font-size:15px">Template through the campaign URL</h3>
      <p class="small" style="margin:0 0 10px">For affiliate networks. The click goes to <?= h($host) ?> first. The Final URL in your ad must be the exact page the network ends on, and the network must be on Google's certified click tracker list, or the ad can be disapproved. If you change the campaign URL, copy this again.</p>
      <?= copy_box('gNetTemplate', $netTpl, true) ?>
      <?php endif; ?>
      <p class="small" style="margin:16px 0 0"><a href="<?= url('google-ads.php?id=' . $id) ?>">Full Google Ads guide and FAQ</a></p>
    </div>
  </section>
  <section class="panel">
    <div class="panel-head"><div><h2>Tracking link</h2><p>For Facebook, Instagram, Telegram, WhatsApp, email and websites.</p></div><span class="pill direct">Direct</span></div>
    <div class="panel-body">
      <?= copy_box('plainLink', tracking_link($link)) ?>
      <?php if (!$active): ?><div class="note warn">This link is not active. <?= ($link['status'] ?? '') === 'paused' && trim((string) ($link['preview_url'] ?? '')) !== '' ? 'Visitors go to the preview URL until you switch it on above.' : 'Visitors go to the fallback URL, or see "not active" if there is none.' ?></div><?php endif; ?>
      <dl class="kv" style="margin-top:14px">
        <dt>Sends visitors to</dt><dd><a href="<?= h($link['main_url']) ?>" target="_blank" rel="noopener" class="mono"><?= h($link['main_url']) ?></a></dd>
        <dt>Adds to the URL</dt><dd><code>click_id</code> and any parameters on the link<?= $link['blocked_params'] ? ', except ' . h($link['blocked_params']) : '' ?></dd>
        <?php if ($link['description']): ?><dt>Notes</dt><dd><?= nl2br(h($link['description'])) ?></dd><?php endif; ?>
      </dl>
    </div>
  </section>
</div>

<div class="cols c-2">
  <section class="panel">
    <div class="panel-head"><div class="ph"><?= icon('users') ?><div><h2>Publisher tracking link</h2><p>For an affiliate. Their clicks and conversions are tracked separately.</p></div></div></div>
    <div class="panel-body">
      <?php if (!$pubs): ?><p class="small" style="margin:0">No publishers yet. <a href="<?= url('partners/publishers.php') ?>">Add a publisher</a> to get their link.</p>
      <?php else: ?>
      <select id="pubSel" aria-label="Publisher" style="margin-bottom:10px"><?php foreach ($pubs as $u): ?><option value="<?= (int) $u['id'] ?>"><?= h($u['n']) ?> (#<?= (int) $u['id'] ?>)</option><?php endforeach; ?></select>
      <?= copy_box('pubLink', tracking_link($link) . '&pub_id=' . (int) $pubs[0]['id'] . '&p1={your_click_id}&source={sub_id}') ?>
      <p class="small" style="margin:8px 0 0">The publisher puts their click ID macro in <code>p1</code> and sub-source in <code>source</code>. <?= ($link['visibility'] ?? 'public') !== 'public' ? '<b>Not public:</b> approve the publisher in <a href="' . url('partners/access.php') . '">Campaign access</a>.' : '' ?></p>
      <?php endif; ?>
    </div>
  </section>
  <section class="panel">
    <div class="panel-head"><div class="ph"><?= icon('bolt') ?><div><h2>Conversion pixel</h2><p>For advertisers who can't send a server postback. Place on the thank-you page.</p></div></div></div>
    <div class="panel-body">
      <span class="lbl-strong">Image pixel</span><?= copy_box('pxImg', '<img src="' . $pixBase . '&txn_id=ORDER_ID&sale_amount=AMOUNT" width="1" height="1" alt="">') ?>
      <span class="lbl-strong" style="margin-top:12px">iFrame pixel</span><?= copy_box('pxIfr', '<iframe src="' . $pixBase . '&type=iframe&txn_id=ORDER_ID" width="1" height="1" frameborder="0"></iframe>') ?>
      <p class="small" style="margin:8px 0 0">Server postback is more reliable. Your postback URL is on <a href="<?= url('postback-setup.php') ?>">Postback &amp; pixel</a>.</p>
    </div>
  </section>
</div>

<section class="panel">
  <div class="panel-head"><div class="ph"><?= icon('table') ?><div><h2>Campaign details</h2></div></div><a class="btn ghost sm" href="<?= url('links/new.php?id=' . $id) ?>">Edit</a></div>
  <div class="panel-body"><dl class="kv">
    <dt>Advertiser</dt><dd><?= h($adv['name'] ?? 'None') ?></dd>
    <dt>Objective</dt><dd><?= h(ucwords(str_replace('_', ' ', $link['objective'] ?? 'conversions'))) ?>, goal "<?= h($link['goal_name'] ?? 'Default') ?>"</dd>
    <dt>Revenue / payout</dt><dd><?= h($link['currency'] ?? 'INR') ?> <?= h(number_format((float) ($link['revenue'] ?? 0), 2)) ?> / <?= h(number_format((float) ($link['payout'] ?? 0), 2)) ?><?= ($link['revenue_type'] ?? 'fixed') !== 'fixed' ? ' (' . h($link['revenue_type']) . ')' : '' ?></dd>
    <dt>Visibility</dt><dd><?= h(ucfirst($link['visibility'] ?? 'public')) ?></dd>
    <dt>Tracking method</dt><dd><?= h(['s2s' => 'Server postback', 'iframe' => 'iFrame pixel', 'image' => 'Image pixel'][$link['tracking_method'] ?? 's2s'] ?? 'Server postback') ?></dd>
    <?php if (!empty($link['geo_coverage'])): ?><dt>Geo coverage</dt><dd><?= h($link['geo_coverage']) ?></dd><?php endif; ?>
    <?php if (!empty($link['allowed_channels'])): ?><dt>Allowed channels</dt><dd><?= h($link['allowed_channels']) ?></dd><?php endif; ?>
    <?php if (!empty($link['kpi'])): ?><dt>KPI</dt><dd><?= nl2br(h($link['kpi'])) ?></dd><?php endif; ?>
    <?php if (!empty($link['start_at']) || !empty($link['end_at'])): ?><dt>Runs</dt><dd><?= h($link['start_at'] ? date('d M Y, H:i', strtotime($link['start_at'])) : 'now') ?> to <?= h($link['end_at'] ? date('d M Y, H:i', strtotime($link['end_at'])) : 'no end') ?></dd><?php endif; ?>
  </dl></div>
</section>

<section class="panel">
  <div class="panel-head"><div><h2>Clicks, last 30 days</h2><p>Real clicks only</p></div><div class="legend"><span><i style="background:#0B8A6B"></i>Google Ads</span><span><i style="background:#E9A400"></i>Direct</span></div></div>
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
<?php ui_footer(<<<JS
var ps = document.getElementById('pubSel'); if (ps) ps.addEventListener('change', function () {
  var i = document.getElementById('pubLink'); i.value = i.value.replace(/pub_id=\d+/, 'pub_id=' + ps.value); });
JS);
