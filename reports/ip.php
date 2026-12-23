<?php
require __DIR__ . '/../required/ui.php';
require_login();
[$w, $t, $p] = scope('c');

$days = (int) ($_GET['days'] ?? 7); if (!in_array($days, [1, 7, 30, 90], true)) $days = 7;
$min  = max(1, (int) ($_GET['min'] ?? 1));
$q    = trim($_GET['q'] ?? '');

$cond = [$w, 'cl.timestamp >= CURDATE() - INTERVAL ? DAY']; $types = $t . 'i'; $params = array_merge($p, [$days - 1]);
if ($q !== '') { $cond[] = 'cl.ip_address LIKE ?'; $types .= 's'; $params[] = "%$q%"; }
$rows = db_all("SELECT cl.ip_address, COUNT(*) n, COUNT(DISTINCT c.id) links, SUM(cl.gclid <> '') g, SUM(cl.is_real = 0) bots,
                       MAX(cl.location) location, MAX(cl.device_type) device, MIN(cl.timestamp) first_seen, MAX(cl.timestamp) last_seen
                FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id
                WHERE " . implode(' AND ', $cond) . " GROUP BY cl.ip_address HAVING n >= ? ORDER BY n DESC LIMIT 500",
               $types . 'i', array_merge($params, [$min]));

ui_header('IP & fraud check', 'reports-ip');
page_head('IP & fraud check', 'IPs that click many times can mean invalid traffic. Rows with 3 or more clicks are highlighted.');
?>
<section class="panel">
  <form class="toolbar" method="get">
    <div class="f">Period<select name="days"><?php foreach ([1 => 'Today', 7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days'] as $kk => $v): ?><option value="<?= $kk ?>" <?= $days === $kk ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
    <div class="f">Minimum clicks per IP<select name="min"><?php foreach ([1, 2, 3, 5, 10] as $m): ?><option <?= $min === $m ? 'selected' : '' ?>><?= $m ?></option><?php endforeach; ?></select></div>
    <div class="f">IP address<input type="search" name="q" value="<?= h($q) ?>" placeholder="49.36."></div>
    <button class="btn">Apply</button>
  </form>
<?php if (!$rows): ?>
  <div class="empty"><?= empty_art() ?><h3>No IPs match</h3><p>Try a longer period or a lower minimum.</p></div>
<?php else: ?>
  <div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>IP address</th><th class="num">Clicks</th><th class="num">Google Ads</th><th class="num">Links</th><th>Location</th><th>Device</th><th>First seen</th><th>Last seen</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?><tr <?= $r['n'] >= 3 ? 'style="background:var(--warn-soft)"' : '' ?>>
      <td class="mono"><b><?= h($r['ip_address']) ?></b> <?= $r['bots'] ? '<span class="pill bot">Bot</span>' : '' ?><?= $r['n'] >= 3 ? ' <span class="pill bot">Check</span>' : '' ?></td>
      <td class="num"><b><?= (int) $r['n'] ?></b></td><td class="num"><?= (int) $r['g'] ?></td><td class="num"><?= (int) $r['links'] ?></td>
      <td><?= h($r['location'] ?: 'Unknown') ?></td><td><?= h($r['device']) ?></td>
      <td class="small"><?= h(date('d M, H:i', strtotime($r['first_seen']))) ?></td><td class="small"><?= h(date('d M, H:i', strtotime($r['last_seen']))) ?></td>
      <td><a class="btn ghost sm" href="<?= url('reports/clicks.php?bots=1&from=' . date('Y-m-d', strtotime('-' . ($days - 1) . ' days')) . '&q=' . urlencode($r['ip_address'])) ?>">See clicks</a></td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
<?php endif; ?>
</section>
<?php ui_footer();
