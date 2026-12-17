<?php
require __DIR__ . '/required/ui.php';
$me = require_login();
$uid = (int) $me['id'];
$token = postback_token($uid);
$base = tracker_base_url() . '/postback.php?token=' . $token;
[$w, $t, $p] = scope('c');
$recent = db_all("SELECT cv.*, c.campaign_name FROM conversions cv JOIN campaigns c ON c.id = cv.campaign_id WHERE $w ORDER BY cv.id DESC LIMIT 25", $t, $p);
$sum = db_one("SELECT COUNT(*) n, SUM(cv.payout) po, SUM(cv.revenue) rv FROM conversions cv JOIN campaigns c ON c.id = cv.campaign_id
               WHERE $w AND cv.status = 'approved' AND cv.created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')", $t, $p) ?? [];

ui_header('Postback & pixel', 'postback');
page_head('Postback & pixel', 'Let your affiliate network or advertiser tell ' . app_brand() . ' when a click converts. Conversions, revenue and profit then show up on your dashboard.');
?>
<div class="cols c-main">
  <section class="panel">
    <div class="panel-head"><div class="ph"><?= icon('bolt') ?><div><h2>Your postback URL</h2><p>Give this to your network. Keep the token private.</p></div></div></div>
    <div class="panel-body">
      <?= copy_box('pb', $base . '&click_id={click_id}&payout={payout}&txn_id={txn_id}', true) ?>
      <p class="small" style="margin:10px 0 0">Replace each <code>{...}</code> with your network's own macro. Example for a network that calls them <code>{aff_sub}</code> and <code>{payout}</code>:</p>
      <?= copy_box('pbex', $base . '&click_id={aff_sub}&payout={payout}&txn_id={transaction_id}') ?>
      <ol class="steps" style="margin-top:22px">
        <li><b>Send our click_id to the network</b><span>Every click adds <code>click_id=12345</code> to your landing URL. For tracking links you can also put <code>{click_id}</code> inside the destination, for example <code>https://network.com/aff?offer=9&amp;aff_sub={click_id}</code>.</span></li>
        <li><b>Paste the postback URL in the network</b><span>Usually under Postback, S2S pixel or Conversion tracking. Map their sub-ID macro to <code>click_id</code>.</span></li>
        <li><b>Test it</b><span>Open the URL once with a real click_id from the <a href="<?= url('reports/clicks.php') ?>">Click log</a>. It should answer <code>OK</code> and the conversion appears below.</span></li>
      </ol>
    </div>
  </section>
  <section class="panel">
    <div class="panel-head"><div class="ph"><?= icon('table') ?><div><h2>Parameters</h2><p>Only token and click_id are required.</p></div></div></div>
    <div class="panel-body"><dl class="kv" style="grid-template-columns:120px 1fr">
      <dt><code>token</code></dt><dd>Your private key. Required.</dd>
      <dt><code>click_id</code></dt><dd>The <?= h(app_brand()) ?> click ID. Required.</dd>
      <dt><code>payout</code></dt><dd>What you pay out for this conversion.</dd>
      <dt><code>revenue</code></dt><dd>What you earn. If missing, payout is used.</dd>
      <dt><code>sale_amount</code></dt><dd>Order value, for reference.</dd>
      <dt><code>txn_id</code></dt><dd>Order or transaction ID. Repeats are ignored.</dd>
      <dt><code>status</code></dt><dd>approved, pending or rejected. Default approved.</dd>
    </dl></div>
  </section>
</div>

<section class="panel">
  <div class="panel-head"><div class="ph"><?= icon('click') ?><div><h2>Latest conversions</h2><p>This month: <?= fmt_n($sum['n'] ?? 0) ?> approved, revenue <?= money($sum['rv'] ?? 0) ?>, payout <?= money($sum['po'] ?? 0) ?></p></div></div></div>
  <?php if (!$recent): ?>
    <div class="empty"><?= empty_art() ?><h3>No conversions yet</h3><p>Once your network fires the postback, each conversion shows up here with its click and amount.</p></div>
  <?php else: ?>
  <div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>Time</th><th>Link</th><th class="num">Click ID</th><th>Transaction</th><th>Status</th><th class="num">Revenue</th><th class="num">Payout</th><th class="num">Profit</th></tr></thead>
    <tbody><?php foreach ($recent as $r): ?><tr>
      <td><?= h(date('d M, H:i:s', strtotime($r['created_at']))) ?></td><td><a class="cell-title" href="<?= url('links/view.php?id=' . (int) $r['campaign_id']) ?>"><?= h($r['campaign_name']) ?></a></td>
      <td class="num mono"><a href="<?= url('reports/gclid.php?q=' . (int) $r['click_log_id']) ?>"><?= (int) $r['click_log_id'] ?></a></td><td class="mono small"><?= h($r['txn_id'] ?? '') ?: '-' ?></td>
      <td><?= $r['status'] === 'approved' ? '<span class="pill live">Approved</span>' : ($r['status'] === 'pending' ? '<span class="pill bot">Pending</span>' : '<span class="pill off">Rejected</span>') ?></td>
      <td class="num"><?= money($r['revenue']) ?></td><td class="num"><?= money($r['payout']) ?></td><td class="num"><b><?= money($r['revenue'] - $r['payout']) ?></b></td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php ui_footer();
