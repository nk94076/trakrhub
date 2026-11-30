<?php
require __DIR__ . '/../required/ui.php';
$me = require_login();
$uid = (int) $me['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $ips = [];
    foreach (preg_split('/[\s,]+/', (string) ($_POST['ip_blacklist'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $ip) {
        $base = explode('/', $ip)[0];
        if (filter_var($base, FILTER_VALIDATE_IP)) $ips[] = $ip;
    }
    $fb = trim((string) ($_POST['default_fallback'] ?? ''));
    if ($fb !== '' && !preg_match('#^https://[^\s]+$#i', $fb)) { flash('Default fallback URL must start with https://', 'err'); redirect('automation/fraud.php'); }
    $vals = [
        'ip_blacklist' => implode("\n", array_unique($ips)),
        'max_clicks_ip_day' => (string) max(0, (int) ($_POST['max_clicks_ip_day'] ?? 0)),
        'block_bots' => isset($_POST['block_bots']) ? '1' : '0',
        'block_empty_ua' => isset($_POST['block_empty_ua']) ? '1' : '0',
        'min_conv_seconds' => (string) max(0, (int) ($_POST['min_conv_seconds'] ?? 0)),
        'max_conv_ip_day' => (string) max(0, (int) ($_POST['max_conv_ip_day'] ?? 0)),
        'reject_conv_on_bad_click' => isset($_POST['reject_conv_on_bad_click']) ? '1' : '0',
        'default_fallback' => $fb,
    ];
    foreach ($vals as $k => $v) db_exec("INSERT INTO account_settings (user_id, k, v) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)", 'iss', [$uid, $k, $v]);
    flash('Anti-fraud rules saved. They apply to new clicks and conversions from now on.');
    redirect('automation/fraud.php');
}

$s = account_settings($uid);
[$w, $t, $p] = scope('c');
$since = date('Y-m-d 00:00:00', strtotime('-6 days'));
$rej = db_all("SELECT cl.reject_reason r, COUNT(*) n FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id
               WHERE $w AND cl.timestamp >= ? AND cl.reject_reason IS NOT NULL GROUP BY cl.reject_reason ORDER BY n DESC", $t . 's', array_merge($p, [$since]));
$convRej = db_all("SELECT cv.id, cv.created_at, cv.note, cv.txn_id, c.campaign_name FROM conversions cv JOIN campaigns c ON c.id = cv.campaign_id
                   WHERE $w AND cv.status = 'rejected' AND cv.created_at >= ? AND (cv.note LIKE 'Fraud:%' OR cv.note LIKE '%cap%') ORDER BY cv.id DESC LIMIT 15",
                  $t . 's', array_merge($p, [$since]));
$labels = ['paused' => 'Campaign paused', 'not_running' => 'Outside start / end date', 'unknown_pub' => 'Unknown publisher', 'not_approved' => 'Publisher not approved',
           'cap' => 'Cap reached', 'fraud_ip' => 'Blacklisted IP', 'fraud_ip_limit' => 'Too many clicks from one IP', 'fraud_bot' => 'Bot / no user agent'];
$chk = fn($k) => $s[$k] === '1' ? 'checked' : '';

ui_header('Anti-fraud rules', 'auto-fraud');
page_head('Anti-fraud rules', 'Block bad traffic before it reaches the advertiser, and reject suspicious conversions. Google Ads transparent clicks are never blocked or redirected elsewhere.');
?>
<form method="post" class="cform"><?= csrf_field() ?>
<section class="panel">
  <div class="panel-head"><div class="ph"><?= icon('link') ?><div><h2>Click rules</h2><p>A blocked click goes to the fallback URL, or sees a short "blocked" page if there is none.</p></div></div></div>
  <div class="panel-body">
    <div class="frow"><div class="fl"><b>Blocked IPs</b><span>One per line. Single IPs or ranges like 103.21.244.0/22.</span></div><div class="fc"><textarea name="ip_blacklist" rows="4" class="mono" placeholder="45.12.33.10&#10;103.21.244.0/22"><?= h($s['ip_blacklist']) ?></textarea></div></div>
    <div class="frow"><div class="fl"><b>Clicks per IP per day</b><span>Per campaign. 0 = no limit.</span></div><div class="fc"><input type="number" name="max_clicks_ip_day" min="0" value="<?= (int) $s['max_clicks_ip_day'] ?>" style="max-width:160px"></div></div>
    <div class="frow"><div class="fl"><b>Bots</b></div><div class="fc">
      <label class="inline"><input type="checkbox" name="block_bots" value="1" <?= $chk('block_bots') ?>> Block bots, crawlers and scripts (curl, python, headless browsers)</label>
      <label class="inline"><input type="checkbox" name="block_empty_ua" value="1" <?= $chk('block_empty_ua') ?>> Block clicks with no user agent</label></div></div>
    <div class="frow"><div class="fl"><b>Default fallback URL</b><span>Used for any campaign without its own fallback URL.</span></div><div class="fc"><input type="url" name="default_fallback" value="<?= h($s['default_fallback']) ?>" placeholder="https://adstrackio.com/"></div></div>
  </div>
</section>
<section class="panel">
  <div class="panel-head"><div class="ph"><?= icon('bolt') ?><div><h2>Conversion rules</h2><p>Matching conversions are saved as rejected with the reason, and no publisher postback is sent.</p></div></div></div>
  <div class="panel-body">
    <div class="frow"><div class="fl"><b>Minimum time to convert</b><span>Seconds between click and conversion. Real buyers take time. 0 = off.</span></div><div class="fc"><input type="number" name="min_conv_seconds" min="0" value="<?= (int) $s['min_conv_seconds'] ?>" style="max-width:160px"></div></div>
    <div class="frow"><div class="fl"><b>Conversions per IP per day</b><span>Per campaign. 0 = no limit.</span></div><div class="fc"><input type="number" name="max_conv_ip_day" min="0" value="<?= (int) $s['max_conv_ip_day'] ?>" style="max-width:160px"></div></div>
    <div class="frow"><div class="fl"><b>Rejected clicks</b></div><div class="fc"><label class="inline"><input type="checkbox" name="reject_conv_on_bad_click" value="1" <?= $chk('reject_conv_on_bad_click') ?>> Reject conversions from clicks that were blocked or sent to the fallback</label></div></div>
  </div>
</section>
<div class="actions" style="margin-bottom:22px"><button class="btn">Save rules</button></div>
</form>
<div class="grid2">
<section class="panel">
  <div class="panel-head"><div><h2>Blocked clicks, last 7 days</h2><p>Includes paused campaigns, caps and fraud rules</p></div></div>
  <?php if (!$rej): ?><div class="empty"><h3>Nothing blocked</h3><p>All clicks in the last 7 days went to their campaigns.</p></div>
  <?php else: ?><table class="tbl"><tbody><?php foreach ($rej as $r): ?><tr><td><?= h($labels[$r['r']] ?? $r['r']) ?></td><td class="num"><b><?= fmt_n($r['n']) ?></b></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
</section>
<section class="panel">
  <div class="panel-head"><div><h2>Rejected conversions, last 7 days</h2><p>By fraud rules or caps</p></div><a class="btn ghost sm" href="<?= url('reports/conversions.php?status=rejected') ?>">All rejected</a></div>
  <?php if (!$convRej): ?><div class="empty"><h3>None</h3><p>No conversions were rejected by fraud rules or caps.</p></div>
  <?php else: ?><table class="tbl"><tbody><?php foreach ($convRej as $r): ?><tr><td><span class="cell-title"><?= h($r['campaign_name']) ?></span><span class="small"><?= h($r['note']) ?></span></td><td class="small"><?= h(ago($r['created_at'])) ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
</section>
</div>
<?php ui_footer();
