<?php
require __DIR__ . '/../required/ui.php';
require_login();
[$w, $t, $p] = scope('c');

$q      = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? '';
$cond = [$w]; $types = $t; $params = $p;
if ($q !== '') { $cond[] = '(c.campaign_name LIKE ? OR c.main_url LIKE ?)'; $types .= 'ss'; array_push($params, "%$q%", "%$q%"); }
if ($status === 'active') { $cond[] = "c.status = 'active'"; }
if ($status === 'paused') { $cond[] = "c.status <> 'active'"; }

$rows = db_all("SELECT c.id, c.campaign_name, c.main_url, c.status, c.user_id, c.created_at,
                  COUNT(cl.id) total, SUM(cl.timestamp >= CURDATE() - INTERVAL 6 DAY) week, MAX(cl.timestamp) last_click
                FROM campaigns c LEFT JOIN click_logs cl ON cl.campaign_id = c.id
                WHERE " . implode(' AND ', $cond) . " GROUP BY c.id ORDER BY c.id DESC", $types, $params);
$owners = is_admin() ? array_column(db_all("SELECT id, COALESCE(NULLIF(name,''), email) n FROM users"), 'n', 'id') : [];

ui_header('All links', 'links', 'Every tracking link you have created');
?>
<div class="card-head">
  <form class="filters" method="get" style="margin:0">
    <div class="f">Search<input type="search" name="q" value="<?= h($q) ?>" placeholder="Name or URL"></div>
    <div class="f">Status<select name="status"><option value="">All</option><option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option><option value="paused" <?= $status === 'paused' ? 'selected' : '' ?>>Paused</option></select></div>
    <button class="btn ghost">Filter</button>
  </form>
  <a class="btn" href="<?= url('links/new.php') ?>"><?= icon('plus') ?>Create link</a>
</div>

<?php if (!$rows): ?>
  <div class="card empty"><h3><?= $q || $status ? 'No links match your filter' : 'No links yet' ?></h3>
    <p>A link tracks every click and sends the visitor to your landing page.</p>
    <a class="btn" href="<?= url('links/new.php') ?>"><?= icon('plus') ?>Create link</a></div>
<?php else: ?>
<div class="tbl-wrap"><table>
  <thead><tr><th>Name</th><th>Status</th><th class="num">Clicks (7 days)</th><th class="num">Total clicks</th><th>Last click</th><?php if ($owners): ?><th>Owner</th><?php endif; ?><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><a class="link-name" href="<?= url('links/view.php?id=' . (int) $r['id']) ?>"><?= h($r['campaign_name']) ?></a>
          <div class="small" style="max-width:360px;overflow:hidden;text-overflow:ellipsis"><?= h($r['main_url']) ?></div></td>
      <td><?= status_badge($r['status']) ?></td>
      <td class="num"><?= number_format((int) $r['week']) ?></td>
      <td class="num"><?= number_format((int) $r['total']) ?></td>
      <td><?= $r['last_click'] ? h(date('d M, H:i', strtotime($r['last_click']))) : '<span class="small">Never</span>' ?></td>
      <?php if ($owners): ?><td><?= h($owners[$r['user_id']] ?? '#' . $r['user_id']) ?></td><?php endif; ?>
      <td><div class="actions">
        <a class="btn sm" href="<?= url('links/view.php?id=' . (int) $r['id']) ?>">Get link</a>
        <a class="btn ghost sm" href="<?= url('links/new.php?id=' . (int) $r['id']) ?>">Edit</a>
      </div></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
<?php ui_footer();
