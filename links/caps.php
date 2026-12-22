<?php
require __DIR__ . '/../required/ui.php';
$me = require_login();
[$w, $t, $p] = scope('c');
$camps = db_all("SELECT c.id, c.campaign_name, c.fallback_url FROM campaigns c WHERE $w ORDER BY c.id DESC", $t, $p);
$campIds = array_map(fn($c) => (int) $c['id'], $camps);
$pubs = db_all("SELECT id, COALESCE(NULLIF(name,''), email) n FROM users WHERE role = 'publisher' AND " . tenant_users_sql() . " ORDER BY n");
$metrics = ['clicks' => 'Clicks', 'conversions' => 'Conversions', 'payout' => 'Payout', 'revenue' => 'Revenue'];
$periods = ['daily' => 'Per day', 'monthly' => 'Per month', 'lifetime' => 'Lifetime'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $cid = (int) ($_POST['campaign_id'] ?? 0);
    if (($_POST['do'] ?? '') === 'delete') {
        $cap = db_one("SELECT campaign_id FROM caps WHERE id = ?", 'i', [(int) ($_POST['id'] ?? 0)]);
        if ($cap && in_array((int) $cap['campaign_id'], $campIds, true)) { db_exec("DELETE FROM caps WHERE id = ?", 'i', [(int) $_POST['id']]); flash('Cap removed.'); }
        redirect('links/caps.php' . ($cid ? '?campaign=' . $cid : ''));
    }
    $metric = array_key_exists($_POST['metric'] ?? '', $metrics) ? $_POST['metric'] : 'conversions';
    $period = array_key_exists($_POST['period'] ?? '', $periods) ? $_POST['period'] : 'daily';
    $val = (float) ($_POST['cap_value'] ?? 0);
    $pub = (int) ($_POST['pub_id'] ?? 0) ?: null;
    if (!in_array($cid, $campIds, true)) { flash('Pick one of your campaigns.', 'err'); redirect('links/caps.php'); }
    if ($val <= 0) { flash('Enter a limit greater than 0.', 'err'); redirect('links/caps.php?campaign=' . $cid); }
    db_exec("DELETE FROM caps WHERE campaign_id = ? AND metric = ? AND period = ? AND " . ($pub ? 'pub_id = ?' : 'pub_id IS NULL'),
            $pub ? 'issi' : 'iss', $pub ? [$cid, $metric, $period, $pub] : [$cid, $metric, $period]);
    db_exec("INSERT INTO caps (campaign_id, pub_id, metric, period, cap_value, created_at) VALUES (?, ?, ?, ?, ?, ?)",
            'iissds', [$cid, $pub, $metric, $period, $val, date('Y-m-d H:i:s')]);
    flash('Cap saved. It starts counting right away.');
    redirect('links/caps.php?campaign=' . $cid);
}

$filter = (int) ($_GET['campaign'] ?? 0);
$in = $campIds ? implode(',', $campIds) : '0';
$caps = db_all("SELECT k.*, c.campaign_name, c.fallback_url, COALESCE(NULLIF(u.name,''), u.email) pub_name FROM caps k
                JOIN campaigns c ON c.id = k.campaign_id LEFT JOIN users u ON u.id = k.pub_id
                WHERE k.campaign_id IN ($in)" . ($filter ? ' AND k.campaign_id = ' . $filter : '') . " ORDER BY c.campaign_name, k.pub_id, k.period");
$fmt = fn($m, $v) => in_array($m, ['payout', 'revenue'], true) ? money($v) : fmt_n($v);

ui_header('Caps', 'camp-caps');
page_head('Caps', 'Limit clicks, conversions or money per day, month or lifetime. When a cap is full, new clicks go to the fallback URL and extra conversions are rejected.');
?>
<section class="panel">
  <div class="panel-head"><div class="ph"><?= icon('plus') ?><div><h2>Add a cap</h2><p>Same campaign + publisher + limit type + period replaces the old cap.</p></div></div></div>
  <form method="post" class="panel-body"><?= csrf_field() ?>
    <div class="mini-form">
      <div class="f">Campaign *<select name="campaign_id" required><?php foreach ($camps as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $filter === (int) $c['id'] ? 'selected' : '' ?>><?= h($c['campaign_name']) ?> (#<?= (int) $c['id'] ?>)</option><?php endforeach; ?></select></div>
      <div class="f">Applies to<select name="pub_id"><option value="">Whole campaign (all traffic)</option><?php foreach ($pubs as $u): ?><option value="<?= (int) $u['id'] ?>">Only <?= h($u['n']) ?> (#<?= (int) $u['id'] ?>)</option><?php endforeach; ?></select></div>
      <div class="f">Limit type<select name="metric"><?php foreach ($metrics as $k => $l): ?><option value="<?= $k ?>" <?= $k === 'conversions' ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
      <div class="f">Period<select name="period"><?php foreach ($periods as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div>
      <div class="f">Limit *<input type="number" name="cap_value" min="0.01" step="0.01" required placeholder="100"></div>
    </div>
    <div class="actions" style="margin-top:14px"><button class="btn"><?= icon('plus') ?>Save cap</button><span class="small">Days and months follow India time (IST).</span></div>
  </form>
</section>
<section class="panel">
  <div class="panel-head"><div><h2>Active caps</h2><p>Usage is live. Conversion caps count approved + pending.</p></div>
    <form method="get" class="actions"><select name="campaign" onchange="this.form.submit()"><option value="">All campaigns</option><?php foreach ($camps as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $filter === (int) $c['id'] ? 'selected' : '' ?>><?= h($c['campaign_name']) ?></option><?php endforeach; ?></select></form></div>
  <?php if (!$caps): ?><div class="empty"><?= empty_art() ?><h3>No caps yet</h3><p>Add a cap above, for example 100 conversions per day for a campaign, or 50 per day for one publisher.</p></div>
  <?php else: ?><div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>Campaign</th><th>Applies to</th><th>Limit</th><th style="width:24%">Used</th><th>When full</th><th></th></tr></thead>
    <tbody><?php foreach ($caps as $k): $used = cap_usage($k); $pct = min(100, $k['cap_value'] > 0 ? $used / $k['cap_value'] * 100 : 0); ?><tr>
      <td><a class="cell-title" href="<?= url('links/view.php?id=' . (int) $k['campaign_id']) ?>"><?= h($k['campaign_name']) ?></a><span class="small">#<?= (int) $k['campaign_id'] ?></span></td>
      <td><?= $k['pub_id'] ? h($k['pub_name'] ?: 'Publisher #' . $k['pub_id']) : '<span class="small">Whole campaign</span>' ?></td>
      <td><b><?= $fmt($k['metric'], $k['cap_value']) ?></b> <span class="small"><?= strtolower($metrics[$k['metric']] ?? $k['metric']) ?> <?= strtolower($periods[$k['period']] ?? '') ?></span></td>
      <td><div class="capbar <?= $pct >= 100 ? 'full' : ($pct >= 80 ? 'warn' : '') ?>"><i style="width:<?= round($pct, 1) ?>%"></i></div><span class="small"><?= $fmt($k['metric'], $used) ?> of <?= $fmt($k['metric'], $k['cap_value']) ?> &middot; <?= round($pct) ?>%<?= $pct >= 100 ? ' &middot; <b style="color:var(--bad)">Full</b>' : '' ?></span></td>
      <td class="small"><?= fallback_url_for($k + ['user_id' => (int) (db_one("SELECT user_id FROM campaigns WHERE id = ?", 'i', [(int) $k['campaign_id']])['user_id'] ?? 0)]) !== '' ? 'Fallback URL' : 'Limit page &middot; <a href="' . url('links/new.php?id=' . (int) $k['campaign_id']) . '">Set fallback</a>' ?></td>
      <td><form method="post" style="margin:0" data-confirm="Remove this cap?"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int) $k['id'] ?>"><input type="hidden" name="campaign_id" value="<?= $filter ?>"><button class="btn danger sm">Remove</button></form></td>
    </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php ui_footer();
