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

ui_header('IP report', 'reports-ip', 'Spot repeated clicks from the same IP address');
?>
<form class="card filters" method="get">
  <div class="f">Period<select name="days"><?php foreach ([1 => 'Today', 7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days'] as $k => $v): ?><option value="<?= $k ?>" <?= $days === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
  <div class="f">Minimum clicks per IP<select name="min"><?php foreach ([1, 2, 3, 5, 10] as $m): ?><option <?= $min === $m ? 'selected' : '' ?>><?= $m ?></option><?php endforeach; ?></select></div>
  <div class="f">IP address<input type="search" name="q" value="<?= h($q) ?>" placeholder="e.g. 49.36."></div>
  <button class="btn">Apply</button>
</form>
<div class="note">An IP with many clicks in a short time can mean repeat visitors, shared networks (offices, mobile carriers) or invalid traffic. Rows with 3 or more clicks are highlighted.</div>
<?php if (!$rows): ?>
  <div class="card empty"><h3>No IPs found</h3><p>Try a longer period or a lower minimum.</p></div>
<?php else: ?>
<div class="tbl-wrap"><table>
  <thead><tr><th>IP address</th><th class="num">Clicks</th><th class="num">Google Ads</th><th class="num">Links</th><th>Location</th><th>Device</th><th>First seen</th><th>Last seen</th><th></th></tr></thead>
  <tbody><?php foreach ($rows as $r): ?><tr <?= $r['n'] >= 3 ? 'style="background:var(--warn-soft)"' : '' ?>>
    <td><b><?= h($r['ip_address']) ?></b><?= $r['bots'] ? ' <span class="badge b-pending">Bot</span>' : '' ?></td>
    <td class="num"><?= (int) $r['n'] ?></td><td class="num"><?= (int) $r['g'] ?></td><td class="num"><?= (int) $r['links'] ?></td>
    <td><?= h($r['location'] ?: '—') ?></td><td><?= h($r['device']) ?></td>
    <td><?= h(date('d M, H:i', strtotime($r['first_seen']))) ?></td><td><?= h(date('d M, H:i', strtotime($r['last_seen']))) ?></td>
    <td><a class="btn ghost sm" href="<?= url('reports/clicks.php?bots=1&from=' . date('Y-m-d', strtotime('-' . ($days - 1) . ' days')) . '&q=' . urlencode($r['ip_address'])) ?>">Clicks</a></td>
  </tr><?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<?php ui_footer();
