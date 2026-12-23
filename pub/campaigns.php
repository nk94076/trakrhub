<?php
require __DIR__ . '/../required/ui.php';
require __DIR__ . '/../required/pubstats.php';
$me = require_publisher();
$uid = (int) $me['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $cid = (int) ($_POST['campaign_id'] ?? 0);
    $c = db_one("SELECT c.* FROM campaigns c WHERE c.id = ? AND c.status = 'active' AND c.visibility = 'permission' AND " . pub_scope_sql($me), 'i', [$cid]);
    if ($c) {
        if (!empty($c['require_tnc']) && empty($_POST['accept'])) { flash('Please accept the terms and conditions first.', 'err'); redirect('pub/campaigns.php?id=' . $cid); }
        db_exec("INSERT IGNORE INTO campaign_access (campaign_id, pub_id, status, message, created_at) VALUES (?, ?, 'pending', ?, ?)", 'iiss',
                [$cid, $uid, substr(trim($_POST['message'] ?? ''), 0, 1000), date('Y-m-d H:i:s')]);
        flash('Request sent. You will see the link here once it is approved.');
    }
    redirect('pub/campaigns.php?id=' . $cid);
}

$acc = array_column(db_all("SELECT campaign_id, status FROM campaign_access WHERE pub_id = ?", 'i', [$uid]), 'status', 'campaign_id');

/* ---------- single campaign ---------- */
if (isset($_GET['id'])) {
    $c = db_one("SELECT c.*, a.name adv FROM campaigns c LEFT JOIN advertisers a ON a.id = c.advertiser_id WHERE c.id = ? AND c.status = 'active' AND " . pub_scope_sql($me), 'i', [(int) $_GET['id']]);
    $state = $c ? pub_campaign_state($c, $acc[$c['id']] ?? null) : 'hidden';
    if (!$c || $state === 'hidden') { http_response_code(404); exit('Campaign not found.'); }
    ui_header($c['campaign_name'], 'pcamp-all');
    page_head($c['campaign_name'], '<a href="' . url('pub/campaigns.php?show=all') . '">Campaigns</a> / #' . (int) $c['id']);
    ?>
    <div class="cols c-main">
      <section class="panel">
        <div class="panel-head"><div class="ph"><?= icon('link') ?><div><h2>Your tracking links</h2></div></div>
          <?= $state === 'run' ? '<span class="pill live"><span class="dot"></span>Approved</span>' : ($state === 'pending' ? '<span class="pill bot">Request pending</span>' : ($state === 'rejected' ? '<span class="pill off">Not approved</span>' : '<span class="pill gads">Needs approval</span>')) ?></div>
        <div class="panel-body">
        <?php if ($state === 'run'): ?>
          <span class="lbl-strong">Tracking link</span><?= copy_box('pl', pub_link($c, $uid), true) ?>
          <p class="small" style="margin:8px 0 16px">Replace <code>{your_click_id}</code> with your click ID macro and <code>{sub_id}</code> with your sub-source. We send <code>p1</code> back in your postback.</p>
          <?php if (strpos((string) $c['allowed_channels'], 'Google Ads') !== false || !$c['allowed_channels']): ?>
          <span class="lbl-strong">Google Ads tracking template</span><?= copy_box('pg', pub_gads_template($c, $uid)) ?>
          <p class="small" style="margin:8px 0 0">Paste in Google Ads, Campaign settings, Campaign URL options, Tracking template. Visitors land on your ad's Final URL.</p>
          <?php endif; ?>
        <?php elseif ($state === 'request'): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="campaign_id" value="<?= (int) $c['id'] ?>">
            <div class="field"><label>How will you promote it?</label><textarea name="message" rows="3" placeholder="Traffic source, expected volume, sample placement"></textarea></div>
            <?php if (!empty($c['require_tnc'])): ?><label class="inline" style="margin-bottom:14px"><input type="checkbox" name="accept" value="1"> I accept the terms and conditions below</label><?php endif; ?>
            <button class="btn">Request access</button></form>
        <?php elseif ($state === 'pending'): ?><p style="margin:0">Your request is waiting for approval. Your links appear here once it is approved.</p>
        <?php else: ?><p style="margin:0">This campaign was not approved for you. Contact your manager if you think this is a mistake.</p><?php endif; ?>
        </div>
      </section>
      <section class="panel">
        <div class="panel-head"><div><h2>Offer details</h2></div></div>
        <div class="panel-body"><dl class="kv" style="grid-template-columns:130px 1fr">
          <dt>Payout</dt><dd><b><?= h($c['currency'] ?? 'INR') ?> <?= h(number_format((float) $c['payout'], 2)) ?></b><?= ($c['revenue_type'] ?? 'fixed') === 'revshare' ? '% of sale' : ' per ' . h(strtolower($c['goal_name'] ?: 'conversion')) ?></dd>
          <dt>Objective</dt><dd><?= h(ucwords(str_replace('_', ' ', $c['objective'] ?? 'conversions'))) ?></dd>
          <?php if ($c['geo_coverage']): ?><dt>Countries</dt><dd><?= h($c['geo_coverage']) ?></dd><?php endif; ?>
          <?php if ($c['allowed_channels']): ?><dt>Allowed traffic</dt><dd><?= h($c['allowed_channels']) ?></dd><?php endif; ?>
          <?php if ($c['preview_url']): ?><dt>Preview</dt><dd><a href="<?= h($c['preview_url']) ?>" target="_blank" rel="noopener">Open landing page</a></dd><?php endif; ?>
          <?php if ($c['category']): ?><dt>Category</dt><dd><?= h($c['category']) ?></dd><?php endif; ?>
        </dl></div>
      </section>
    </div>
    <?php if ($state === 'run'):
      $crs = db_all("SELECT * FROM creatives WHERE campaign_id = ? AND status = 'active' ORDER BY id DESC", 'i', [(int) $c['id']]);
      $cps = db_all("SELECT * FROM coupons WHERE campaign_id = ? AND status = 'active' AND (pub_id IS NULL OR pub_id = ?) AND (ends_at IS NULL OR ends_at >= CURDATE()) ORDER BY pub_id DESC, code", 'ii', [(int) $c['id'], $uid]);
      $base = tracker_base_url() . '/click.php?offer_id=' . (int) $c['id'] . '&aff_id=' . (int) $c['user_id'] . '&pub_id=' . $uid;
      if ($cps): ?>
      <section class="panel"><div class="panel-head"><div class="ph"><?= icon('table') ?><div><h2>Coupon codes</h2><p>Orders with your code are credited to you, even without a click.</p></div></div></div>
        <div class="tbl-scroll"><table class="tbl"><thead><tr><th>Code</th><th>Offer</th><th>Valid until</th><th>For</th></tr></thead><tbody>
        <?php foreach ($cps as $cp): ?><tr><td><b class="mono"><?= h($cp['code']) ?></b></td><td><?= h($cp['description'] ?: '-') ?></td><td class="small"><?= $cp['ends_at'] ? h(date('d M Y', strtotime($cp['ends_at']))) : 'No end date' ?></td><td><?= $cp['pub_id'] ? '<span class="pill live">Only you</span>' : '<span class="small">Everyone</span>' ?></td></tr><?php endforeach; ?>
        </tbody></table></div></section>
      <?php endif;
      if ($crs): ?>
      <section class="panel"><div class="panel-head"><div class="ph"><?= icon('edit') ?><div><h2>Creatives</h2><p>Copy the code. Your tracking link is already inside.</p></div></div></div>
        <div class="cr-grid"><?php foreach ($crs as $cr):
          $link = $base . '&source=creative_' . (int) $cr['id'];
          if ($cr['type'] === 'image') { $img = tracker_base_url() . '/uploads/creatives/' . rawurlencode((string) $cr['file']); $code = '<a href="' . $link . '" target="_blank" rel="sponsored noopener"><img src="' . $img . '" width="' . (int) $cr['width'] . '" height="' . (int) $cr['height'] . '" alt="' . h($cr['name']) . '"></a>'; }
          else $code = str_replace('{tracking_link}', $link, (string) $cr['body']); ?>
          <div class="cr-card"><div class="cr-prev"><?php if ($cr['type'] === 'image'): ?><img src="<?= h($img) ?>" alt="<?= h($cr['name']) ?>" loading="lazy">
            <?php elseif ($cr['type'] === 'html'): ?><iframe sandbox srcdoc="<?= h($code) ?>" title="Preview"></iframe><?php else: ?><div class="cr-text"><?= nl2br(h($code)) ?></div><?php endif; ?></div>
            <div class="cr-meta"><b><?= h($cr['name']) ?></b><span class="small"><?= $cr['width'] ? (int) $cr['width'] . '×' . (int) $cr['height'] : h(ucfirst($cr['type'])) ?></span></div>
            <div style="padding:0 14px 14px"><?= copy_box('cr' . (int) $cr['id'], $code) ?><?php if ($cr['type'] === 'image'): ?><a class="small" href="<?= h($img) ?>" download>Download image</a><?php endif; ?></div>
          </div><?php endforeach; ?></div></section>
      <?php endif; endif; ?>
    <?php foreach (['description' => 'Description', 'kpi' => 'KPI', 'conversion_flow' => 'Conversion flow', 'terms_conditions' => 'Terms and conditions'] as $k => $l): if (!empty($c[$k])): ?>
      <section class="panel"><div class="panel-head"><div><h2><?= $l ?></h2></div></div><div class="panel-body" style="white-space:pre-line"><?= h($c[$k]) ?></div></section>
    <?php endif; endforeach;
    ui_footer();
    exit;
}

/* ---------- list ---------- */
$all = ($_GET['show'] ?? '') === 'all';
$q = trim($_GET['q'] ?? '');
$cond = ["c.status = 'active'", pub_scope_sql($me)]; $types = ''; $params = [];
if ($q !== '') { $cond[] = '(c.campaign_name LIKE ? OR c.category LIKE ?)'; $types .= 'ss'; array_push($params, "%$q%", "%$q%"); }
$rows = db_all("SELECT c.*, (SELECT COUNT(*) FROM click_logs cl WHERE cl.campaign_id = c.id AND cl.pub_id = ? AND cl.timestamp >= DATE_FORMAT(CURDATE(), '%Y-%m-01')) myclicks
                FROM campaigns c WHERE " . implode(' AND ', $cond) . " ORDER BY c.id DESC", 'i' . $types, array_merge([$uid], $params));
$list = [];
foreach ($rows as $r) {
    $st = pub_campaign_state($r, $acc[$r['id']] ?? null);
    if ($st === 'hidden') continue;
    if (!$all && $st !== 'run') continue;
    $r['state'] = $st; $list[] = $r;
}
ui_header('Campaigns', $all ? 'pcamp-all' : 'pcamp-mine');
page_head($all ? 'Find campaigns' : 'My campaigns', $all ? 'Every campaign you can run or request.' : 'Campaigns you can run right now.');
?>
<section class="panel">
  <div class="toolbar" style="justify-content:space-between;align-items:center">
    <div class="seg"><a href="<?= url('pub/campaigns.php') ?>" class="<?= !$all ? 'on' : '' ?>">My campaigns</a><a href="<?= url('pub/campaigns.php?show=all') ?>" class="<?= $all ? 'on' : '' ?>">All available</a></div>
    <form method="get" class="actions"><?php if ($all): ?><input type="hidden" name="show" value="all"><?php endif; ?><input type="search" name="q" value="<?= h($q) ?>" placeholder="Search campaigns" style="width:240px"><button class="btn ghost">Search</button></form>
  </div>
  <?php if (!$list): ?><div class="empty"><?= empty_art() ?><h3><?= $all ? 'No campaigns available' : 'No approved campaigns yet' ?></h3><p><?= $all ? 'Check back soon.' : 'Open "All available" to find campaigns and request access.' ?></p></div>
  <?php else: ?><div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>Campaign</th><th>Payout</th><th>Countries</th><th>Traffic</th><th class="num">Your clicks (month)</th><th>Access</th><th></th></tr></thead>
    <tbody><?php foreach ($list as $r): ?><tr>
      <td><a class="cell-title" href="<?= url('pub/campaigns.php?id=' . (int) $r['id']) ?>"><?= h($r['campaign_name']) ?></a><span class="small"><?= h($r['category'] ?: ucwords(str_replace('_', ' ', $r['objective'] ?? ''))) ?></span></td>
      <td><b><?= h($r['currency'] ?? 'INR') ?> <?= h(number_format((float) $r['payout'], 2)) ?></b><?= ($r['revenue_type'] ?? '') === 'revshare' ? '%' : '' ?></td>
      <td class="small"><?= h($r['geo_coverage'] ?: 'All') ?></td><td class="small" style="white-space:normal;max-width:220px"><?= h($r['allowed_channels'] ?: 'Any') ?></td>
      <td class="num"><?= fmt_n($r['myclicks']) ?></td>
      <td><?= ['run' => '<span class="pill live">Approved</span>', 'request' => '<span class="pill gads">Ask</span>', 'pending' => '<span class="pill bot">Pending</span>', 'rejected' => '<span class="pill off">Rejected</span>'][$r['state']] ?></td>
      <td><a class="btn <?= $r['state'] === 'run' ? '' : 'ghost' ?> sm" href="<?= url('pub/campaigns.php?id=' . (int) $r['id']) ?>"><?= $r['state'] === 'run' ? 'Get link' : ($r['state'] === 'request' ? 'Request' : 'View') ?></a></td>
    </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php ui_footer();
