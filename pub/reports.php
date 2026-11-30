<?php
require __DIR__ . '/../required/ui.php';
$me = require_publisher();
$uid = (int) $me['id'];
$view = ($_GET['view'] ?? '') === 'conversions' ? 'conversions' : 'perf';
$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-d', strtotime('-6 days'));
$to   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : date('Y-m-d');
$dims = ['date' => ['Date', 'DATE(cl.timestamp)'], 'campaign' => ['Campaign', "CONCAT(c.campaign_name, ' (#', c.id, ')')"], 'source' => ['Sub source', "IF(cl.source IS NULL OR cl.source = '', '(none)', cl.source)"],
         'country' => ['Country', "IF(cl.location = '' OR cl.location IS NULL, 'Unknown', SUBSTRING_INDEX(cl.location, ', ', -1))"], 'device' => ['Device', 'cl.device_type']];
$group = isset($dims[$_GET['group'] ?? '']) ? $_GET['group'] : 'date';
$qs = fn($x) => '?' . http_build_query(array_merge($_GET, $x));

ui_header('Reports', $view === 'conversions' ? 'preports-conv' : 'preports-perf');
page_head($view === 'conversions' ? 'Conversions' : 'Performance', 'Only traffic you sent.');
?>
<section class="panel">
  <form class="toolbar" method="get"><input type="hidden" name="view" value="<?= h($view) ?>"><input type="hidden" name="group" value="<?= h($group) ?>">
    <div class="f">From<input type="date" name="from" value="<?= h($from) ?>"></div><div class="f">To<input type="date" name="to" value="<?= h($to) ?>"></div><button class="btn">Apply</button></form>
<?php if ($view === 'perf'):
    $rows = db_all("SELECT {$dims[$group][1]} k, COUNT(DISTINCT cl.id) clicks, COUNT(DISTINCT IF(cl.is_unique = 1, cl.id, NULL)) uniq,
                    COUNT(cv.id) conv, COALESCE(SUM(cv.pub_payout), 0) earn
                    FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id
                    LEFT JOIN conversions cv ON cv.click_log_id = cl.id AND cv.status = 'approved' AND cv.pub_id = cl.pub_id
                    WHERE cl.pub_id = ? AND cl.is_real = 1 AND cl.timestamp >= ? AND cl.timestamp < ? + INTERVAL 1 DAY
                    GROUP BY k ORDER BY " . ($group === 'date' ? 'k DESC' : 'clicks DESC') . " LIMIT 500", 'iss', [$uid, $from, $to]);
    $tot = ['clicks' => 0, 'uniq' => 0, 'conv' => 0, 'earn' => 0]; foreach ($rows as $r) foreach ($tot as $k => $_) $tot[$k] += (float) $r[$k]; ?>
  <div class="toolbar" style="align-items:center"><span class="small" style="font-weight:600">Group by</span><div class="seg"><?php foreach ($dims as $k => [$l]): ?><a href="<?= h($qs(['group' => $k])) ?>" class="<?= $group === $k ? 'on' : '' ?>"><?= $l ?></a><?php endforeach; ?></div></div>
  <?php if (!$rows): ?><div class="empty"><?= empty_art() ?><h3>No clicks in this period</h3></div>
  <?php else: ?><div class="tbl-scroll"><table class="tbl"><thead><tr><th><?= $dims[$group][0] ?></th><th class="num">Clicks</th><th class="num">Unique</th><th class="num">Conversions</th><th class="num">CR %</th><th class="num">EPC</th><th class="num">Earnings</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr><td><b><?= h($group === 'date' ? date('D, d M Y', strtotime($r['k'])) : $r['k']) ?></b></td><td class="num"><?= fmt_n($r['clicks']) ?></td><td class="num"><?= fmt_n($r['uniq']) ?></td><td class="num"><?= fmt_n($r['conv']) ?></td>
      <td class="num"><?= $r['clicks'] ? number_format($r['conv'] / $r['clicks'] * 100, 2) : '0.00' ?>%</td><td class="num">&#8377;<?= $r['clicks'] ? number_format($r['earn'] / $r['clicks'], 3) : '0.000' ?></td><td class="num"><b><?= money($r['earn']) ?></b></td></tr><?php endforeach; ?>
    </tbody><tfoot><tr style="font-weight:700;background:#FAFBFD"><td>Total</td><td class="num"><?= fmt_n($tot['clicks']) ?></td><td class="num"><?= fmt_n($tot['uniq']) ?></td><td class="num"><?= fmt_n($tot['conv']) ?></td><td class="num"><?= $tot['clicks'] ? number_format($tot['conv'] / $tot['clicks'] * 100, 2) : '0.00' ?>%</td><td></td><td class="num"><?= money($tot['earn']) ?></td></tr></tfoot></table></div><?php endif; ?>
<?php else:
    $rows = db_all("SELECT cv.created_at, cv.status, cv.pub_payout, cv.txn_id, cv.goal, c.campaign_name, cl.p1, cl.source FROM conversions cv JOIN campaigns c ON c.id = cv.campaign_id
                    LEFT JOIN click_logs cl ON cl.id = cv.click_log_id WHERE cv.pub_id = ? AND cv.created_at >= ? AND cv.created_at < ? + INTERVAL 1 DAY ORDER BY cv.id DESC LIMIT 500", 'iss', [$uid, $from, $to]); ?>
  <?php if (!$rows): ?><div class="empty"><?= empty_art() ?><h3>No conversions in this period</h3></div>
  <?php else: ?><div class="tbl-scroll"><table class="tbl"><thead><tr><th>Time</th><th>Campaign</th><th>Your click ID (p1)</th><th>Sub source</th><th>Goal</th><th>Status</th><th class="num">Earning</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr><td><?= h(date('d M, H:i', strtotime($r['created_at']))) ?></td><td><?= h($r['campaign_name']) ?></td><td class="mono small"><?= h($r['p1'] ?? '') ?: '-' ?></td><td class="small"><?= h($r['source'] ?? '') ?: '-' ?></td><td class="small"><?= h($r['goal']) ?></td>
      <td><?= $r['status'] === 'approved' ? '<span class="pill live">Approved</span>' : ($r['status'] === 'pending' ? '<span class="pill bot">Pending</span>' : '<span class="pill off">Rejected</span>') ?></td><td class="num"><b><?= money($r['pub_payout']) ?></b></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
<?php endif; ?>
</section>
<?php ui_footer();
