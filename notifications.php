<?php
require __DIR__ . '/required/ui.php';
require __DIR__ . '/required/conversions.php';
require_login();
process_holds();
[$w, $t, $p] = scope('c');
$items = [];
foreach (db_all("SELECT cl.ip_address, COUNT(*) n, MAX(cl.location) loc FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id
                 WHERE $w AND cl.timestamp >= CURDATE() GROUP BY cl.ip_address HAVING n >= 3 ORDER BY n DESC LIMIT 20", $t, $p) as $r)
    $items[] = ['warn', 'shield', 'IP ' . $r['ip_address'] . ' clicked ' . $r['n'] . ' times today', ($r['loc'] ?: 'Unknown location') . '. Check it for invalid traffic.', 'reports/ip.php?days=1&q=' . urlencode($r['ip_address'])];
foreach (db_all("SELECT pl.created_at, pl.http_code, COALESCE(NULLIF(u.name,''), u.email) pub FROM postback_logs pl JOIN campaigns c ON c.id = pl.campaign_id LEFT JOIN users u ON u.id = pl.pub_id
                 WHERE $w AND pl.direction = 'out' AND (pl.http_code IS NULL OR pl.http_code >= 400) AND pl.created_at >= NOW() - INTERVAL 2 DAY ORDER BY pl.id DESC LIMIT 10", $t, $p) as $r)
    $items[] = ['bad', 'bolt', 'Publisher postback failed for ' . ($r['pub'] ?: 'a publisher'), 'HTTP ' . ($r['http_code'] ?? 'no response') . ' at ' . date('d M, H:i', strtotime($r['created_at'])), 'reports/postback-logs.php?dir=out&fail=1'];
$pend = (int) (db_one("SELECT COUNT(*) n FROM campaign_access ca JOIN campaigns c ON c.id = ca.campaign_id WHERE $w AND ca.status = 'pending'", $t, $p)['n'] ?? 0);
if ($pend) $items[] = ['info', 'users', $pend . ' campaign access request' . ($pend > 1 ? 's' : '') . ' waiting', 'Publishers asked to run your permission-based campaigns.', 'partners/access.php'];
$pc = (int) (db_one("SELECT COUNT(*) n FROM conversions cv JOIN campaigns c ON c.id = cv.campaign_id WHERE $w AND cv.status = 'pending'", $t, $p)['n'] ?? 0);
if ($pc) $items[] = ['info', 'click', $pc . ' conversion' . ($pc > 1 ? 's' : '') . ' pending', 'Waiting for the hold period or your review.', 'reports/conversions.php?status=pending'];
foreach (db_all("SELECT c.id, c.campaign_name FROM campaigns c WHERE $w AND c.status = 'active'
                 AND NOT EXISTS (SELECT 1 FROM click_logs cl WHERE cl.campaign_id = c.id AND cl.timestamp >= NOW() - INTERVAL 3 DAY) LIMIT 10", $t, $p) as $r)
    $items[] = ['muted', 'link', '"' . $r['campaign_name'] . '" got no clicks in 3 days', 'The campaign is active. Check that the link is still placed.', 'links/view.php?id=' . (int) $r['id']];
foreach (db_all("SELECT c.id, c.campaign_name, c.end_at FROM campaigns c WHERE $w AND c.end_at IS NOT NULL AND c.end_at BETWEEN NOW() AND NOW() + INTERVAL 3 DAY", $t, $p) as $r)
    $items[] = ['warn', 'calendar', '"' . $r['campaign_name'] . '" ends ' . date('d M, H:i', strtotime($r['end_at'])), 'Its tracking links stop after that.', 'links/new.php?id=' . (int) $r['id']];

ui_header('Notifications', 'notify');
page_head('Notifications', 'Things that need your attention, checked live.');
$col = ['warn' => '#F59E0B', 'bad' => '#D23C3C', 'info' => '#5B3DF5', 'muted' => '#94A3B8'];
?>
<section class="panel">
<?php if (!$items): ?><div class="empty"><?= empty_art() ?><h3>All clear</h3><p>No suspicious IPs, failed postbacks, waiting requests or idle campaigns right now.</p></div>
<?php else: ?><ul class="check"><?php foreach ($items as [$k, $ic, $title, $sub, $href]): ?>
  <li><span class="row-ic" style="color:<?= $col[$k] ?>;background:color-mix(in srgb,<?= $col[$k] ?> 12%,transparent)"><?= icon($ic) ?></span><div><b style="text-decoration:none;color:var(--ink)"><?= h($title) ?></b><span><?= h($sub) ?></span></div><a class="btn ghost sm go" href="<?= url($href) ?>">Open</a></li>
<?php endforeach; ?></ul><?php endif; ?>
</section>
<?php ui_footer();
