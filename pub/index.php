<?php
require __DIR__ . '/../required/ui.php';
require __DIR__ . '/../required/conversions.php';
$me = require_publisher();
process_holds();
$uid = (int) $me['id'];
$T = date('Y-m-d'); $Y = date('Y-m-d', strtotime('-1 day')); $M = date('Y-m-01'); $from = min($Y, $M);
$c = db_one("SELECT SUM(timestamp >= ?) t, SUM(timestamp >= ? AND timestamp < ?) y, SUM(timestamp >= ?) m FROM click_logs WHERE pub_id = ? AND is_real = 1 AND timestamp >= ?",
            'ssssis', [$T, $Y, $T, $M, $uid, $from]) ?? [];
$v = db_one("SELECT SUM(created_at >= ?) nt, SUM(created_at >= ? AND created_at < ?) ny, SUM(created_at >= ?) nm,
             SUM(IF(created_at >= ?, pub_payout, 0)) pt, SUM(IF(created_at >= ? AND created_at < ?, pub_payout, 0)) py, SUM(IF(created_at >= ?, pub_payout, 0)) pm
             FROM conversions WHERE pub_id = ? AND status = 'approved' AND created_at >= ?", 'ssssssssis', [$T, $Y, $T, $M, $T, $Y, $T, $M, $uid, $from]) ?? [];
$pending = db_one("SELECT COUNT(*) n, SUM(pub_payout) s FROM conversions WHERE pub_id = ? AND status = 'pending'", 'i', [$uid]) ?? [];
$rows = db_all("SELECT DATE(timestamp) d, COUNT(*) n FROM click_logs WHERE pub_id = ? AND is_real = 1 AND timestamp >= CURDATE() - INTERVAL 13 DAY GROUP BY DATE(timestamp)", 'i', [$uid]);
$conv = db_all("SELECT DATE(created_at) d, COUNT(*) n FROM conversions WHERE pub_id = ? AND status = 'approved' AND created_at >= CURDATE() - INTERVAL 13 DAY GROUP BY DATE(created_at)", 'i', [$uid]);
$top = db_all("SELECT c.id, c.campaign_name, c.currency, COUNT(cl.id) clicks,
               (SELECT COUNT(*) FROM conversions cv WHERE cv.pub_id = ? AND cv.campaign_id = c.id AND cv.status = 'approved' AND cv.created_at >= ?) conv,
               (SELECT COALESCE(SUM(pub_payout),0) FROM conversions cv WHERE cv.pub_id = ? AND cv.campaign_id = c.id AND cv.status = 'approved' AND cv.created_at >= ?) earn
               FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id WHERE cl.pub_id = ? AND cl.is_real = 1 AND cl.timestamp >= ?
               GROUP BY c.id ORDER BY clicks DESC LIMIT 10", 'isisis', [$uid, $M, $uid, $M, $uid, $M]);
$stat = function ($title, $ic, $col, array $vals, bool $money = false) {
    $h = '<section class="wcard"><div class="wstat" style="--wc:' . $col . '"><div class="wstat-h"><span class="wic">' . icon($ic) . '</span>' . h($title) . '</div><div class="wstat-r">';
    foreach (['Today', 'Yesterday', 'This month'] as $i => $l) $h .= '<div><span>' . $l . '</span><b>' . ($money ? money($vals[$i]) : fmt_n($vals[$i])) . '</b></div>';
    return $h . '</div></div></section>';
};
ui_header('Dashboard', 'dashboard');
page_head('Welcome, ' . explode(' ', display_name($me))[0], 'Your clicks, conversions and earnings.', '<a class="btn" href="' . url('pub/campaigns.php?show=all') . '">' . icon('search') . 'Find campaigns</a>', true);
?>
<div class="wgrid">
  <?= $stat('Clicks', 'click', '#2F7BF5', [(float) ($c['t'] ?? 0), (float) ($c['y'] ?? 0), (float) ($c['m'] ?? 0)]) ?>
  <?= $stat('Conversions', 'bolt', '#16A34A', [(float) ($v['nt'] ?? 0), (float) ($v['ny'] ?? 0), (float) ($v['nm'] ?? 0)]) ?>
  <?= $stat('Earnings', 'bars', '#5B3DF5', [(float) ($v['pt'] ?? 0), (float) ($v['py'] ?? 0), (float) ($v['pm'] ?? 0)], true) ?>
  <section class="panel wpanel span-3">
    <div class="panel-head"><div class="ph"><?= icon('bars') ?><div><h2>Last 14 days</h2><p><?= fmt_n($pending['n'] ?? 0) ?> conversions pending, worth <?= money($pending['s'] ?? 0) ?></p></div></div>
      <div class="legend"><span><i style="background:#5B3DF5"></i>Clicks</span><span><i style="background:#2F9BF5"></i>Conversions</span></div></div>
    <div class="chart-wrap"><?= area_chart(day_series($rows, 14), day_series($conv, 14), '#5B3DF5', '#2F9BF5', 1400, 300) ?></div>
  </section>
  <section class="panel wpanel span-3">
    <div class="panel-head"><div class="ph"><?= icon('link') ?><div><h2>Your campaigns this month</h2></div></div><a class="btn ghost sm" href="<?= url('pub/reports.php') ?>">Full report<?= icon('arrow') ?></a></div>
    <?php if (!$top): ?><div class="empty"><?= empty_art() ?><h3>No traffic yet</h3><p>Pick a campaign, copy your tracking link and start sending traffic.</p><a class="btn" href="<?= url('pub/campaigns.php?show=all') ?>">Find campaigns</a></div>
    <?php else: ?><div class="tbl-scroll"><table class="tbl"><thead><tr><th>Campaign</th><th class="num">Clicks</th><th class="num">Conversions</th><th class="num">CR %</th><th class="num">Earnings</th></tr></thead><tbody>
      <?php foreach ($top as $r): ?><tr><td><a class="cell-title" href="<?= url('pub/campaigns.php?id=' . (int) $r['id']) ?>"><?= h($r['campaign_name']) ?></a></td><td class="num"><?= fmt_n($r['clicks']) ?></td><td class="num"><?= fmt_n($r['conv']) ?></td>
        <td class="num"><?= $r['clicks'] ? number_format($r['conv'] / $r['clicks'] * 100, 2) : '0.00' ?>%</td><td class="num"><b><?= money($r['earn']) ?></b></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
  </section>
</div>
<?php ui_footer();
