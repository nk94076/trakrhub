<?php
require __DIR__ . '/../required/ui.php';
require __DIR__ . '/../required/conversions.php';
$me = require_publisher();
$uid = (int) $me['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $do = $_POST['do'] ?? '';
    if ($do === 'postback') {
        $pb = trim($_POST['postback_url'] ?? '');
        if ($pb !== '' && !preg_match('#^https?://[^\s]+$#i', $pb)) { flash('Postback URL must start with https:// and have no spaces.', 'err'); redirect('pub/postback.php'); }
        db_exec("INSERT INTO publisher_settings (user_id, postback_url) VALUES (?, ?) ON DUPLICATE KEY UPDATE postback_url = VALUES(postback_url)", 'is', [$uid, $pb ?: null]);
        flash($pb ? 'Postback saved. It fires on every approved conversion.' : 'Postback removed.');
    }
    if ($do === 'test') {
        $ps = db_one("SELECT postback_url FROM publisher_settings WHERE user_id = ?", 'i', [$uid]);
        if (empty($ps['postback_url'])) { flash('Save a postback URL first.', 'err'); redirect('pub/postback.php'); }
        $url = strtr($ps['postback_url'], ['{p1}' => 'TEST_CLICK', '{p2}' => '', '{p3}' => '', '{p4}' => '', '{p5}' => '', '{source}' => 'test', '{click_id}' => '0',
            '{payout}' => '1.00', '{txn_id}' => 'TEST-' . time(), '{campaign_id}' => '0', '{goal}' => 'test', '{currency}' => 'INR', '{status}' => 'approved', '{conversion_id}' => '0', '{sale_amount}' => '0']);
        $host = parse_url($url, PHP_URL_HOST); $bad = false;
        foreach ($host ? (gethostbynamel($host) ?: []) : [] as $ipx) if (is_blocked_ip($ipx)) $bad = true;
        if ($bad || !preg_match('#^https?://#i', $url)) { flash('That URL points to a private address and cannot be called.', 'err'); redirect('pub/postback.php'); }
        $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS]);
        $body = (string) curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
        pb_log('out', null, null, $uid, $url . ' (test)', $code ?: null, $err ?: $body);
        flash($code ? "Test sent. Your server answered HTTP $code." : 'Test failed: ' . ($err ?: 'no response'), $code && $code < 400 ? 'ok' : 'err');
    }
    if ($do === 'password') {
        if (!password_verify((string) ($_POST['current'] ?? ''), $me['password'])) flash('Current password is wrong.', 'err');
        elseif (strlen((string) ($_POST['new'] ?? '')) < 8) flash('New password must be at least 8 characters.', 'err');
        else { db_exec("UPDATE users SET password = ? WHERE id = ?", 'si', [password_hash($_POST['new'], PASSWORD_DEFAULT), $uid]); flash('Password changed.'); }
    }
    redirect('pub/postback.php');
}
$ps = db_one("SELECT * FROM publisher_settings WHERE user_id = ?", 'i', [$uid]) ?? [];
$logs = db_all("SELECT * FROM postback_logs WHERE pub_id = ? AND direction = 'out' ORDER BY id DESC LIMIT 15", 'i', [$uid]);
ui_header('Postback', 'ppostback');
page_head('Postback & account', 'We call your postback URL on every approved conversion from your traffic.');
?>
<div class="cols c-main">
  <section class="panel">
    <div class="panel-head"><div class="ph"><?= icon('bolt') ?><div><h2>Global postback URL</h2><p>One URL for all campaigns.</p></div></div></div>
    <div class="panel-body">
      <form method="post" id="pbf"><?= csrf_field() ?><input type="hidden" name="do" value="postback">
        <div class="field"><input type="url" name="postback_url" class="mono" value="<?= h($ps['postback_url'] ?? '') ?>" placeholder="https://yourtracker.com/postback?clickid={p1}&payout={payout}&txn={txn_id}"></div></form>
      <form method="post" id="pbt"><?= csrf_field() ?><input type="hidden" name="do" value="test"></form>
      <div class="actions"><button class="btn" form="pbf">Save</button><button class="btn ghost" form="pbt">Send test</button></div>
      <?php if (($ps['postback_status'] ?? '') === 'off'): ?><div class="note warn">Your postback is switched off by your manager.</div><?php endif; ?>
    </div>
  </section>
  <section class="panel">
    <div class="panel-head"><div><h2>Macros</h2><p>We replace these with real values.</p></div></div>
    <div class="panel-body"><dl class="kv" style="grid-template-columns:110px 1fr">
      <dt><code>{p1}</code></dt><dd>Your click ID (from <code>p1</code> on the tracking link)</dd>
      <dt><code>{p2}</code>-<code>{p5}</code></dt><dd>Your other values</dd>
      <dt><code>{source}</code></dt><dd>Your sub-source</dd>
      <dt><code>{payout}</code></dt><dd>Your earning for this conversion</dd>
      <dt><code>{txn_id}</code></dt><dd>Transaction ID</dd>
      <dt><code>{campaign_id}</code></dt><dd>Campaign ID</dd>
      <dt><code>{goal}</code></dt><dd>Goal name</dd>
    </dl></div>
  </section>
</div>
<section class="panel">
  <div class="panel-head"><div><h2>Recent postbacks sent to you</h2></div></div>
  <?php if (!$logs): ?><div class="empty" style="padding:30px"><p style="margin:0">Nothing sent yet.</p></div>
  <?php else: ?><div class="tbl-scroll"><table class="tbl"><thead><tr><th>Time</th><th>HTTP</th><th>Response</th><th>URL</th></tr></thead><tbody>
    <?php foreach ($logs as $r): ?><tr><td class="small"><?= h(date('d M, H:i:s', strtotime($r['created_at']))) ?></td><td><?= $r['http_code'] && $r['http_code'] < 400 ? '<span class="pill live">' . (int) $r['http_code'] . '</span>' : '<span class="pill bot">' . ($r['http_code'] ?: 'fail') . '</span>' ?></td>
      <td class="small mono" style="white-space:normal;max-width:240px"><?= h($r['response']) ?></td><td class="small mono" style="white-space:normal;word-break:break-all;max-width:460px"><?= h($r['url']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</section>
<section class="panel">
  <div class="panel-head"><div><h2>Change password</h2><p>Logged in as <?= h($me['email']) ?>, publisher ID <?= $uid ?></p></div></div>
  <form method="post" class="panel-body"><?= csrf_field() ?><input type="hidden" name="do" value="password">
    <div class="mini-form"><div class="f">Current password<input type="password" name="current" required></div><div class="f">New password<input type="password" name="new" minlength="8" required></div><button class="btn">Change password</button></div></form>
</section>
<?php ui_footer();
