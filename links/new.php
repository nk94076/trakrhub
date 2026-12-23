<?php
/* Create (no id) or edit (?id=) a campaign — Trackier-style sections. */
require __DIR__ . '/../required/ui.php';
$me = require_login();

$id   = (int) ($_GET['id'] ?? 0);
$link = $id ? load_link($id) : null;
$advertisers = db_all("SELECT id, name, company FROM advertisers WHERE status = 'active' AND " . advertisers_sql() . " ORDER BY name");
$channels = ['Google Ads', 'Facebook', 'Instagram', 'YouTube', 'Telegram', 'WhatsApp', 'Email', 'SEO / Blog', 'Native', 'Push', 'Display', 'Influencer', 'Cashback / Coupon'];
$currencies = ['INR', 'USD', 'EUR', 'GBP', 'AED'];

$f = [
    'objective' => 'conversions', 'campaign_name' => '', 'description' => '', 'advertiser_id' => '', 'preview_url' => '', 'main_url' => '',
    'tracking_method' => 's2s', 'status' => 'active', 'visibility' => 'public', 'kpi' => '', 'note' => '', 'terms_conditions' => '',
    'require_tnc' => 0, 'category' => '', 'devices' => 'all', 'os' => 'all', 'allowed_channels' => '', 'revenue_type' => 'fixed',
    'currency' => 'INR', 'goal_name' => 'Default', 'revenue' => '0', 'payout' => '0', 'geo_coverage' => '', 'external_offer_id' => '',
    'app_name' => '', 'conversion_flow' => '', 'unique_click_hours' => 168, 'hold_days' => 0, 'hold_status' => 'approved',
    'start_at' => '', 'end_at' => '', 'gclid_param' => '', 'blocked_params' => '', 'fallback_url' => '',
];
if ($link) foreach ($f as $k => $v) if (array_key_exists($k, $link) && $link[$k] !== null) $f[$k] = $link[$k];
if ($link) $f['status'] = ($link['status'] ?? '') === 'active' ? 'active' : (($link['status'] ?? '') === 'pending' ? 'pending' : 'paused');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    foreach ($f as $k => $v) if ($k !== 'allowed_channels' && $k !== 'require_tnc') $f[$k] = trim((string) ($_POST[$k] ?? ''));
    $f['require_tnc'] = empty($_POST['require_tnc']) ? 0 : 1;
    $f['allowed_channels'] = implode(', ', array_intersect((array) ($_POST['allowed_channels'] ?? []), $channels));
    $pick = fn($v, array $ok, $def) => in_array($v, $ok, true) ? $v : $def;
    $f['objective'] = $pick($f['objective'], ['conversions', 'sale', 'leads', 'app_installs', 'impressions', 'clicks'], 'conversions');
    $f['tracking_method'] = $pick($f['tracking_method'], ['s2s', 'iframe', 'image'], 's2s');
    $f['status'] = $pick($f['status'], ['active', 'paused', 'pending'], 'active');
    $f['visibility'] = $pick($f['visibility'], ['public', 'private', 'permission'], 'public');
    $f['revenue_type'] = $pick($f['revenue_type'], ['fixed', 'revshare', 'hybrid'], 'fixed');
    $f['currency'] = $pick($f['currency'], $currencies, 'INR');
    $f['hold_status'] = $pick($f['hold_status'], ['approved', 'rejected'], 'approved');
    $f['devices'] = $pick($f['devices'], ['all', 'desktop', 'mobile', 'tablet'], 'all');
    $f['os'] = $pick($f['os'], ['all', 'android', 'ios', 'windows', 'macos', 'linux'], 'all');
    $f['geo_coverage'] = implode(',', array_filter(array_map(fn($x) => strtoupper(preg_replace('/[^A-Za-z]/', '', $x)), explode(',', $f['geo_coverage'])), fn($x) => strlen($x) === 2));
    $f['gclid_param'] = preg_replace('/[^A-Za-z0-9_\-]/', '', $f['gclid_param']);
    $f['blocked_params'] = implode(',', array_filter(array_map(fn($x) => preg_replace('/[^A-Za-z0-9_\-]/', '', trim($x)), explode(',', $f['blocked_params']))));
    foreach (['revenue', 'payout'] as $k) $f[$k] = is_numeric($f[$k]) ? round((float) $f[$k], 2) : 0;
    foreach (['unique_click_hours' => [1, 8760, 168], 'hold_days' => [0, 365, 0]] as $k => [$lo, $hi, $d]) $f[$k] = max($lo, min($hi, (int) ($f[$k] !== '' ? $f[$k] : $d)));
    foreach (['start_at', 'end_at'] as $k) $f[$k] = $f[$k] !== '' && strtotime($f[$k]) ? date('Y-m-d H:i:s', strtotime($f[$k])) : null;

    // A macro on its own in the query string (?{p1}&{p2}) has no parameter name; give it one: ?p1={p1}&p2={p2}
    $f['main_url'] = preg_replace_callback('/([?&])\{([a-z0-9_]+)\}(?=&|#|$)/i', fn($m) => $m[1] . $m[2] . '={' . $m[2] . '}', trim($f['main_url']));
    if ($f['campaign_name'] === '') $errors['campaign_name'] = 'Enter a campaign title.';
    if (!preg_match('#^https?://[^\s/$.?\#].[^\s]*$#i', $f['main_url'])) $errors['main_url'] = 'Enter the full campaign URL, starting with https://';
    $f['fallback_url'] = trim($f['fallback_url']);
    if ($f['fallback_url'] !== '' && !preg_match('#^https://[^\s]+$#i', $f['fallback_url'])) $errors['fallback_url'] = 'Fallback URL must start with https://';
    if ($f['preview_url'] !== '' && !preg_match('#^https?://#i', $f['preview_url'])) $errors['preview_url'] = 'Preview URL must start with https://';
    if ($f['start_at'] && $f['end_at'] && $f['end_at'] <= $f['start_at']) $errors['end_at'] = 'End date must be after the start date.';

    if (!$errors) {
        $data = $f;
        $data['advertiser_id'] = (int) $f['advertiser_id'] ?: null;
        if ($data['advertiser_id'] && $data['advertiser_id'] !== (int) ($link['advertiser_id'] ?? 0)
            && !in_array($data['advertiser_id'], array_map('intval', array_column($advertisers, 'id')), true)) $data['advertiser_id'] = null;
        $data['goal_name'] = $f['goal_name'] ?: 'Default';
        if (!$link) $data += ['user_id' => (int) $me['id'], 'safe_url' => '', 'google_pixel' => '', 'facebook_pixel' => '', 'redirect_type' => '302', 'custom_url' => ''];
        $data = array_intersect_key($data, array_flip(table_columns('campaigns')));
        $types = implode('', array_map(fn($v) => is_int($v) ? 'i' : (is_float($v) ? 'd' : 's'), $data));
        if ($link) {
            $ok = db_exec("UPDATE campaigns SET " . implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($data))) . " WHERE id = ?", $types . 'i', array_merge(array_values($data), [$id]));
            $newId = $id;
        } else {
            $ok = db_exec("INSERT INTO campaigns (`" . implode('`,`', array_keys($data)) . "`) VALUES (" . rtrim(str_repeat('?,', count($data)), ',') . ")", $types, array_values($data));
            global $conn; $newId = (int) $conn->insert_id;
        }
        if ($ok) { flash($link ? 'Campaign saved.' : 'Campaign created. Copy its links below.'); redirect('links/view.php?id=' . $newId); }
        $errors['_'] = 'Could not save the campaign. Please try again.';
    }
}

$title = $link ? 'Edit campaign' : 'Create campaign';
ui_header($title, $link ? 'camp-manage' : 'camp-new');
page_head($title, $link ? h($link['campaign_name']) : 'Fields marked * are required. Everything else can be added later.',
          $link ? '<a class="btn ghost" href="' . url('links/view.php?id=' . $id) . '">Back to campaign</a>' : '');
$err = fn($k) => isset($errors[$k]) ? '<div class="error">' . h($errors[$k]) . '</div>' : '';
$radio = function (string $name, array $opts, $cur) {
    $h = '<div class="choice">';
    foreach ($opts as $v => [$l, $d]) $h .= '<label class="opt"><input type="radio" name="' . $name . '" value="' . h($v) . '"' . ((string) $cur === (string) $v ? ' checked' : '') . '><span><b>' . h($l) . '</b>' . ($d ? '<small>' . h($d) . '</small>' : '') . '</span></label>';
    return $h . '</div>';
};
$dt = fn($v) => $v ? date('Y-m-d\TH:i', strtotime($v)) : '';
?>
<?php if (isset($errors['_'])): ?><div class="flash err"><?= h($errors['_']) ?></div><?php endif; ?>
<?php if ($errors && !isset($errors['_'])): ?><div class="flash err">Please fix the highlighted fields.</div><?php endif; ?>
<form method="post" class="cform" novalidate>
  <?= csrf_field() ?>

  <section class="panel">
    <div class="panel-head"><div class="ph"><?= icon('link') ?><div><h2>Details</h2></div></div></div>
    <div class="panel-body">
      <div class="frow"><div class="fl"><b>Objective *</b><span>What the advertiser pays for.</span></div><div class="fc">
        <?= $radio('objective', ['conversions' => ['Conversions', 'Any goal the advertiser tracks'], 'sale' => ['Sale', 'Orders, often with a sale amount'], 'leads' => ['Leads', 'Sign-ups or form fills'], 'app_installs' => ['App installs', 'Install campaigns'], 'impressions' => ['Impressions', 'Paid per view'], 'clicks' => ['Clicks', 'Paid per click']], $f['objective']) ?></div></div>
      <div class="frow"><div class="fl"><b>Title *</b><span>The campaign name publishers see.</span></div><div class="fc"><input type="text" name="campaign_name" value="<?= h($f['campaign_name']) ?>" placeholder="Flipkart Home Decor, India" class="<?= isset($errors['campaign_name']) ? 'has-err' : '' ?>"><?= $err('campaign_name') ?></div></div>
      <div class="frow"><div class="fl"><b>Advertiser</b><span>Who gave you this offer.</span></div><div class="fc">
        <select name="advertiser_id"><option value="">No advertiser</option><?php foreach ($advertisers as $a): ?><option value="<?= (int) $a['id'] ?>" <?= (int) $f['advertiser_id'] === (int) $a['id'] ? 'selected' : '' ?>><?= h($a['name'] . ($a['company'] ? ' (' . $a['company'] . ')' : '')) ?></option><?php endforeach; ?></select>
        <div class="help"><a href="<?= url('partners/advertisers.php') ?>" target="_blank">Add an advertiser</a></div></div></div>
      <div class="frow"><div class="fl"><b>Description</b><span>Offer details for publishers, for example payout rules or allowed promo methods.</span></div><div class="fc"><textarea name="description" rows="4"><?= h($f['description']) ?></textarea></div></div>
      <div class="frow"><div class="fl"><b>Preview URL</b><span>The landing page publishers can look at. Visitors also go here while the campaign is paused.</span></div><div class="fc"><input type="url" name="preview_url" value="<?= h($f['preview_url']) ?>" placeholder="https://www.example.com/offer" class="<?= isset($errors['preview_url']) ? 'has-err' : '' ?>"><?= $err('preview_url') ?></div></div>
      <div class="frow"><div class="fl"><b>Default campaign URL *</b><span>The advertiser's tracking URL. Insert macros where the advertiser expects our values.</span></div><div class="fc">
        <textarea name="main_url" id="murl" rows="2" class="mono <?= isset($errors['main_url']) ? 'has-err' : '' ?>" placeholder="https://advertiser.com/click?offer=12&aff_sub={click_id}&source={pub_id}"><?= h($f['main_url']) ?></textarea><?= $err('main_url') ?>
        <div class="chips"><span class="small">Insert macro:</span><?php foreach (['{click_id}', '{pub_id}', '{campaign_id}', '{source}', '{p1}', '{p2}', '{p3}', '{gclid}'] as $m): ?><button type="button" class="chip" data-macro="<?= $m ?>"><?= $m ?></button><?php endforeach; ?></div>
        <div class="help">Every macro needs a parameter name: write <code>sub1={p1}</code>, not just <code>{p1}</code>. Put <code>{click_id}</code> in the advertiser's sub-ID so their postback can send it back. If there is no <code>{click_id}</code>, we add <code>click_id=...</code> at the end.</div>
        <div class="url-ex">
          <b>Examples</b>
          <div class="ex-row"><span>Your own site</span><code>https://adzvio.com/?p1={p1}&amp;p2={p2}&amp;click_id={click_id}</code><button type="button" class="chip" data-use="https://adzvio.com/?p1={p1}&amp;p2={p2}&amp;click_id={click_id}">Use</button></div>
          <div class="ex-row"><span>Affiliate network</span><code>https://network.com/click?offer=12&amp;aff_sub={click_id}&amp;aff_sub2={pub_id}&amp;source={source}</code><button type="button" class="chip" data-use="https://network.com/click?offer=12&amp;aff_sub={click_id}&amp;aff_sub2={pub_id}&amp;source={source}">Use</button></div>
          <div class="ex-row"><span>Flipkart</span><code>https://www.flipkart.com/sale?affid=YOURID&amp;affExtParam1={click_id}&amp;affExtParam2={pub_id}</code><button type="button" class="chip" data-use="https://www.flipkart.com/sale?affid=YOURID&amp;affExtParam1={click_id}&amp;affExtParam2={pub_id}">Use</button></div>
          <div class="ex-prev"><span>After a click, the visitor lands on:</span><code id="mprev">Type a campaign URL to see a preview</code></div>
        </div></div></div>
      <div class="frow"><div class="fl"><b>Conversion tracking *</b><span>How the advertiser tells us about conversions.</span></div><div class="fc">
        <?= $radio('tracking_method', ['s2s' => ['Server postback', 'Server-to-server, most reliable'], 'iframe' => ['iFrame pixel', 'HTML tag on the thank-you page'], 'image' => ['Image pixel', '1x1 image on the thank-you page']], $f['tracking_method']) ?></div></div>
      <div class="frow"><div class="fl"><b>Status *</b></div><div class="fc">
        <?= $radio('status', ['active' => ['Active', 'Running and redirecting traffic'], 'paused' => ['Paused', 'Visitors go to the preview URL'], 'pending' => ['Pending', 'Being set up, not live yet']], $f['status']) ?></div></div>
      <div class="frow"><div class="fl"><b>Visibility</b><span>Which publishers can run it.</span></div><div class="fc">
        <?= $radio('visibility', ['public' => ['Public', 'Every publisher'], 'private' => ['Private', 'Only publishers you add'], 'permission' => ['Ask for permission', 'Publishers request, you approve']], $f['visibility']) ?></div></div>
    </div>
  </section>

  <section class="panel">
    <div class="panel-head"><div class="ph"><?= icon('shield') ?><div><h2>KPI & basic targeting</h2></div></div></div>
    <div class="panel-body">
      <div class="frow"><div class="fl"><b>KPI</b><span>Rules publishers must follow, for example "CR above 2%".</span></div><div class="fc"><textarea name="kpi" rows="3"><?= h($f['kpi']) ?></textarea></div></div>
      <div class="frow"><div class="fl"><b>Note</b><span>Internal only. Publishers and advertisers don't see it.</span></div><div class="fc"><textarea name="note" rows="2"><?= h($f['note']) ?></textarea></div></div>
      <div class="frow"><div class="fl"><b>Terms and conditions</b></div><div class="fc"><textarea name="terms_conditions" rows="3"><?= h($f['terms_conditions']) ?></textarea>
        <label class="inline"><input type="checkbox" name="require_tnc" value="1" <?= $f['require_tnc'] ? 'checked' : '' ?>> Publishers must accept these terms before they get the link</label></div></div>
      <div class="frow"><div class="fl"><b>Category</b></div><div class="fc"><input type="text" name="category" value="<?= h($f['category']) ?>" placeholder="E-commerce, Finance, Fashion"></div></div>
      <div class="frow"><div class="fl"><b>Devices and OS</b><span>Checked on conversions: conversions from other devices are rejected. Clicks are never blocked.</span></div><div class="fc two">
        <select name="devices" aria-label="Devices"><?php foreach (['all' => 'All devices', 'mobile' => 'Mobile only', 'desktop' => 'Desktop only', 'tablet' => 'Tablet only'] as $v => $l): ?><option value="<?= $v ?>" <?= $f['devices'] === $v ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
        <select name="os" aria-label="Operating system"><?php foreach (['all' => 'All operating systems', 'android' => 'Android', 'ios' => 'iOS', 'windows' => 'Windows', 'macos' => 'macOS', 'linux' => 'Linux'] as $v => $l): ?><option value="<?= $v ?>" <?= $f['os'] === $v ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div></div>
      <div class="frow"><div class="fl"><b>Allowed traffic channels</b><span>Shown to publishers.</span></div><div class="fc"><div class="checks">
        <?php $sel = array_map('trim', explode(',', (string) $f['allowed_channels'])); foreach ($channels as $c): ?><label><input type="checkbox" name="allowed_channels[]" value="<?= h($c) ?>" <?= in_array($c, $sel, true) ? 'checked' : '' ?>><?= h($c) ?></label><?php endforeach; ?></div></div></div>
    </div>
  </section>

  <section class="panel">
    <div class="panel-head"><div class="ph"><?= icon('bars') ?><div><h2>Revenue and payout</h2></div></div></div>
    <div class="panel-body">
      <div class="frow"><div class="fl"><b>Type</b></div><div class="fc">
        <?= $radio('revenue_type', ['fixed' => ['Fixed', 'Same amount per conversion'], 'revshare' => ['Revshare', 'A % of the sale amount'], 'hybrid' => ['Hybrid', 'Fixed amount plus a %']], $f['revenue_type']) ?></div></div>
      <div class="frow"><div class="fl"><b>Currency *</b></div><div class="fc"><select name="currency" style="max-width:200px"><?php foreach ($currencies as $c): ?><option <?= $f['currency'] === $c ? 'selected' : '' ?>><?= $c ?></option><?php endforeach; ?></select></div></div>
      <div class="frow"><div class="fl"><b>Default goal name</b><span>The first event you track, for example Install or Sale.</span></div><div class="fc"><input type="text" name="goal_name" value="<?= h($f['goal_name']) ?>" style="max-width:300px"></div></div>
      <div class="frow"><div class="fl"><b>Revenue *</b><span>What the advertiser pays you per conversion. With Revshare, enter a percent.</span></div><div class="fc"><div class="money-in"><span id="cur1"><?= h($f['currency']) ?></span><input type="text" inputmode="decimal" name="revenue" value="<?= h($f['revenue']) ?>"></div></div></div>
      <div class="frow"><div class="fl"><b>Payout *</b><span>What you pay the publisher per conversion. Used when the postback doesn't send an amount.</span></div><div class="fc"><div class="money-in"><span id="cur2"><?= h($f['currency']) ?></span><input type="text" inputmode="decimal" name="payout" value="<?= h($f['payout']) ?>"></div></div></div>
      <div class="frow"><div class="fl"><b>Geo coverage</b><span>Country codes where conversions count. Others are rejected. Leave empty for all.</span></div><div class="fc"><input type="text" name="geo_coverage" value="<?= h($f['geo_coverage']) ?>" placeholder="IN, AE, US" style="max-width:300px"></div></div>
    </div>
  </section>

  <section class="panel">
    <div class="panel-head"><div class="ph"><?= icon('calendar') ?><div><h2>Advanced settings</h2></div></div></div>
    <div class="panel-body">
      <div class="frow"><div class="fl"><b>External offer ID</b><span>The advertiser's own ID for this offer.</span></div><div class="fc"><input type="text" name="external_offer_id" value="<?= h($f['external_offer_id']) ?>" style="max-width:300px"></div></div>
      <div class="frow"><div class="fl"><b>App name</b></div><div class="fc"><input type="text" name="app_name" value="<?= h($f['app_name']) ?>" placeholder="com.example.app" style="max-width:300px"></div></div>
      <div class="frow"><div class="fl"><b>Conversion flow</b><span>What the user must do to count as a conversion.</span></div><div class="fc"><textarea name="conversion_flow" rows="2"><?= h($f['conversion_flow']) ?></textarea></div></div>
      <div class="frow"><div class="fl"><b>Affiliate sub-ID parameter</b><span>For Google Ads: we show the Final URL suffix that sends the GCLID to this parameter.</span></div><div class="fc"><input type="text" name="gclid_param" value="<?= h($f['gclid_param']) ?>" placeholder="subId1" style="max-width:300px"></div></div>
      <div class="frow"><div class="fl"><b>Unique click session</b><span>Repeat clicks from the same IP within this time count as non-unique.</span></div><div class="fc"><div class="money-in" style="max-width:200px"><input type="number" name="unique_click_hours" value="<?= (int) $f['unique_click_hours'] ?>" min="1"><span>hours</span></div></div></div>
      <div class="frow"><div class="fl"><b>Conversion hold period</b><span>Keep new conversions pending for this many days, then set them to:</span></div><div class="fc two">
        <div class="money-in"><input type="number" name="hold_days" value="<?= (int) $f['hold_days'] ?>" min="0"><span>days</span></div>
        <select name="hold_status" aria-label="Status after hold"><option value="approved" <?= $f['hold_status'] === 'approved' ? 'selected' : '' ?>>Approved after hold</option><option value="rejected" <?= $f['hold_status'] === 'rejected' ? 'selected' : '' ?>>Rejected after hold</option></select></div></div>
      <div class="frow"><div class="fl"><b>Campaign start and end</b><span>Outside these dates the tracking link shows "not active".</span></div><div class="fc two">
        <input type="datetime-local" name="start_at" value="<?= h($dt($f['start_at'])) ?>" aria-label="Start">
        <input type="datetime-local" name="end_at" value="<?= h($dt($f['end_at'])) ?>" aria-label="End" class="<?= isset($errors['end_at']) ? 'has-err' : '' ?>"></div><?= $err('end_at') ?></div>
      <div class="frow"><div class="fl"><b>Fallback URL</b><span>Where visitors go when this campaign can't take them: paused, ended, cap reached, publisher not approved or blocked by anti-fraud. Empty = your default fallback from Anti-fraud settings.</span></div><div class="fc"><input type="url" name="fallback_url" value="<?= h($f['fallback_url']) ?>" placeholder="https://adzvio.com/" class="<?= isset($errors['fallback_url']) ? 'has-err' : '' ?>"><?= $err('fallback_url') ?><div class="help">Macros <code>{p1}</code>, <code>{pub_id}</code>, <code>{source}</code> work here too. No <code>click_id</code> is added.</div></div></div>
      <div class="frow"><div class="fl"><b>Remove parameters</b><span>Incoming parameters you don't want passed to the campaign URL.</span></div><div class="fc"><input type="text" name="blocked_params" value="<?= h($f['blocked_params']) ?>" placeholder="fbclid, utm_source"></div></div>
    </div>
  </section>

  <div class="save-bar"><button class="btn primary-lg"><?= $link ? 'Save campaign' : 'Create campaign' ?></button><a class="btn ghost" href="<?= url($link ? 'links/view.php?id=' . $id : 'links/') ?>">Cancel</a></div>
</form>
<?php if ($link): ?>
<section class="panel" style="margin-top:20px"><div class="panel-head"><div><h2>Delete campaign</h2><p>Tracking links stop working and its clicks leave your reports. To stop it for a while, set Status to Paused instead.</p></div>
  <form method="post" action="<?= url('links/action.php') ?>" data-confirm="Delete this campaign? Its tracking links stop working right away."><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="do" value="delete"><button class="btn danger">Delete</button></form></div></section>
<?php endif; ?>
<?php ui_footer(<<<'JS'
document.querySelectorAll('[data-macro]').forEach(function (b) { b.addEventListener('click', function () {
  var t = document.getElementById('murl'), m = b.dataset.macro, s = t.selectionStart || t.value.length;
  var prev = t.value.slice(0, s).slice(-1);
  if (prev === '?' || prev === '&') m = m.replace(/[{}]/g, '') + '=' + m;          // ?  ->  ?p1={p1}
  else if (/^https?:\/\/[^?]*$/i.test(t.value.slice(0, s)) && s === t.value.length) m = '?' + m.replace(/[{}]/g, '') + '=' + m;
  else if (prev !== '=' && /\?/.test(t.value.slice(0, s))) m = '&' + m.replace(/[{}]/g, '') + '=' + m;
  t.value = t.value.slice(0, s) + m + t.value.slice(t.selectionEnd || s); t.focus(); t.selectionStart = t.selectionEnd = s + m.length; showPrev(); }); });
document.querySelectorAll('[data-use]').forEach(function (b) { b.addEventListener('click', function () { var t = document.getElementById('murl'); t.value = b.dataset.use; t.focus(); showPrev(); }); });
var SAMPLE = {click_id: 'QI8wZrXLtxycUKW2ey3UR2FUkrRVtxKWzGZR80', pub_id: '3', publisher_id: '3', campaign_id: '46', source: 'telegram', p1: 'abc123', p2: 'banner2', p3: 'x', p4: 'x', p5: 'x', gclid: 'EAIaIQobChMI'};
function showPrev() {
  var v = document.getElementById('murl').value.trim(), out = document.getElementById('mprev');
  if (!/^https?:\/\//i.test(v)) { out.textContent = v ? 'URL must start with https://' : 'Type a campaign URL to see a preview'; return; }
  v = v.replace(/([?&])\{([a-z0-9_]+)\}(?=&|#|$)/gi, '$1$2={$2}');
  var hasCk = v.indexOf('{click_id}') !== -1;
  v = v.replace(/\{([a-z0-9_]+)\}/gi, function (a, k) { return SAMPLE[k.toLowerCase()] !== undefined ? SAMPLE[k.toLowerCase()] : a; });
  if (!hasCk) v += (v.indexOf('?') === -1 ? '?' : '&') + 'click_id=' + SAMPLE.click_id;
  out.textContent = v;
}
document.getElementById('murl').addEventListener('input', showPrev); showPrev();
var cur = document.querySelector('select[name=currency]'); cur.addEventListener('change', function () { document.getElementById('cur1').textContent = document.getElementById('cur2').textContent = cur.value; });
JS);
