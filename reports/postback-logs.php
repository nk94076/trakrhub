<?php
require __DIR__ . '/../required/ui.php';
require_login();
[$w, $t, $p] = scope('c');
$dir = in_array($_GET['dir'] ?? '', ['in', 'out'], true) ? $_GET['dir'] : '';
$fail = ($_GET['fail'] ?? '') === '1';
$cond = ["(pl.campaign_id IS NULL OR $w)"]; $types = $t; $params = $p;
if (!is_admin()) $cond[0] = $w;
if ($dir) { $cond[] = 'pl.direction = ?'; $types .= 's'; $params[] = $dir; }
if ($fail) $cond[] = '(pl.http_code IS NULL OR pl.http_code >= 400)';
$rows = db_all("SELECT pl.*, c.campaign_name, COALESCE(NULLIF(u.name,''), u.email) pub FROM postback_logs pl
                LEFT JOIN campaigns c ON c.id = pl.campaign_id LEFT JOIN users u ON u.id = pl.pub_id
                WHERE " . implode(' AND ', $cond) . " ORDER BY pl.id DESC LIMIT 200", $types, $params);
ui_header('Postback logs', 'reports-pblogs');
page_head('Postback logs', 'Postbacks we received from advertisers (In) and sent to publishers (Out). Use this to debug missing conversions.');
$qs = fn($x) => url('reports/postback-logs.php') . '?' . http_build_query(array_merge(['dir' => $dir, 'fail' => $fail ? '1' : ''], $x));
?>
<section class="panel">
  <div class="toolbar" style="align-items:center;justify-content:space-between">
    <div class="seg"><a href="<?= h($qs(['dir' => ''])) ?>" class="<?= $dir === '' ? 'on' : '' ?>">All</a><a href="<?= h($qs(['dir' => 'in'])) ?>" class="<?= $dir === 'in' ? 'on' : '' ?>">Received (In)</a><a href="<?= h($qs(['dir' => 'out'])) ?>" class="<?= $dir === 'out' ? 'on' : '' ?>">Sent to publishers (Out)</a></div>
    <a class="btn ghost sm" href="<?= h($qs(['fail' => $fail ? '' : '1'])) ?>"><?= $fail ? 'Show all' : 'Only failed' ?></a>
  </div>
  <?php if (!$rows): ?><div class="empty"><?= empty_art() ?><h3>No postbacks logged</h3><p>Every postback and pixel hit is listed here with the response we gave or got.</p></div>
  <?php else: ?><div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>Time</th><th>Type</th><th>Campaign</th><th>Publisher</th><th>HTTP</th><th>Response</th><th>URL</th></tr></thead>
    <tbody><?php foreach ($rows as $r): $okc = $r['http_code'] !== null && (int) $r['http_code'] < 400; ?><tr>
      <td class="small"><?= h(date('d M, H:i:s', strtotime($r['created_at']))) ?></td>
      <td><?= $r['direction'] === 'in' ? '<span class="pill gads">In</span>' : '<span class="pill direct">Out</span>' ?></td>
      <td class="small"><?= h($r['campaign_name'] ?? '') ?: '-' ?></td><td class="small"><?= h($r['pub'] ?? '') ?: '-' ?></td>
      <td><?= $okc ? '<span class="pill live">' . (int) $r['http_code'] . '</span>' : '<span class="pill bot">' . ($r['http_code'] ?? 'fail') . '</span>' ?></td>
      <td class="small mono" style="white-space:normal;max-width:240px"><?= h($r['response'] ?? '') ?></td>
      <td class="small mono" style="white-space:normal;max-width:420px;word-break:break-all"><?= h($r['url'] ?? '') ?></td>
    </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php ui_footer();
