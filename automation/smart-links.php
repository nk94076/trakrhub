<?php
require __DIR__ . '/../required/ui.php';
$me = require_login();
$uid = (int) $me['id'];
$own = fn(int $id) => db_one("SELECT * FROM smart_links WHERE id = ?" . ' AND ' . owned_sql('user_id'), 'i', [$id]);
$devices = ['all' => 'All devices', 'mobile' => 'Mobile', 'desktop' => 'Desktop', 'tablet' => 'Tablet'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $do = $_POST['do'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    $fb = trim((string) ($_POST['fallback_url'] ?? ''));
    if (in_array($do, ['create', 'save'], true) && $fb !== '' && !preg_match('#^https://[^\s]+$#i', $fb)) { flash('Fallback URL must start with https://', 'err'); redirect('automation/smart-links.php' . ($id ? '?id=' . $id : '')); }
    if ($do === 'create') {
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '') { flash('Give the smart link a name.', 'err'); redirect('automation/smart-links.php'); }
        $tok = substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(12))), 0, 10);
        db_exec("INSERT INTO smart_links (user_id, name, token, fallback_url, status, created_at) VALUES (?, ?, ?, ?, 'active', ?)", 'issss', [$uid, $name, $tok, $fb, date('Y-m-d H:i:s')]);
        global $conn; $nid = (int) $conn->insert_id;
        flash('Smart link created. Now add the campaigns it should rotate.');
        redirect('automation/smart-links.php?id=' . $nid);
    }
    $sl = $id ? $own($id) : null;
    if (!$sl) { flash('Smart link not found.', 'err'); redirect('automation/smart-links.php'); }
    if ($do === 'save') {
        db_exec("UPDATE smart_links SET name = ?, fallback_url = ?, status = ? WHERE id = ?", 'sssi',
                [trim((string) ($_POST['name'] ?? '')) ?: $sl['name'], $fb, ($_POST['status'] ?? '') === 'paused' ? 'paused' : 'active', $id]);
        flash('Smart link saved.');
    } elseif ($do === 'add_offer') {
        $cid = (int) ($_POST['campaign_id'] ?? 0);
        $camp = db_one("SELECT id FROM campaigns WHERE id = ? AND user_id = ?", 'ii', [$cid, (int) $sl['user_id']]);
        $cs = implode(',', array_filter(array_map(fn($x) => preg_replace('/[^A-Z]/', '', strtoupper(trim($x))), explode(',', (string) ($_POST['countries'] ?? ''))), fn($x) => strlen($x) === 2));
        $dv = array_key_exists($_POST['devices'] ?? '', $devices) ? $_POST['devices'] : 'all';
        if (!$camp) flash('Pick a campaign from this account.', 'err');
        else { db_exec("INSERT INTO smart_link_offers (smart_link_id, campaign_id, weight, countries, devices) VALUES (?, ?, ?, ?, ?)", 'iiiss',
                       [$id, $cid, max(1, min(1000, (int) ($_POST['weight'] ?? 1))), $cs, $dv]); flash('Campaign added to the rotation.'); }
    } elseif ($do === 'weight') {
        db_exec("UPDATE smart_link_offers SET weight = ? WHERE id = ? AND smart_link_id = ?", 'iii', [max(0, min(1000, (int) ($_POST['weight'] ?? 1))), (int) ($_POST['offer_id'] ?? 0), $id]);
        flash('Weight updated.');
    } elseif ($do === 'remove_offer') {
        db_exec("DELETE FROM smart_link_offers WHERE id = ? AND smart_link_id = ?", 'ii', [(int) ($_POST['offer_id'] ?? 0), $id]);
        flash('Campaign removed from the rotation.');
    } elseif ($do === 'delete') {
        db_exec("DELETE FROM smart_link_offers WHERE smart_link_id = ?", 'i', [$id]);
        db_exec("DELETE FROM smart_links WHERE id = ?", 'i', [$id]);
        flash('Smart link deleted.');
        redirect('automation/smart-links.php');
    }
    redirect('automation/smart-links.php?id=' . $id);
}

$base = tracker_base_url() . '/go.php?sl=';
$sl = isset($_GET['id']) ? $own((int) $_GET['id']) : null;

if ($sl) {
    $offers = db_all("SELECT o.*, c.campaign_name, c.status c_status, c.visibility, c.payout FROM smart_link_offers o JOIN campaigns c ON c.id = o.campaign_id
                      WHERE o.smart_link_id = ? ORDER BY o.weight DESC, o.id", 'i', [(int) $sl['id']]);
    $hits = [];
    foreach (db_all("SELECT campaign_id, COUNT(*) n FROM click_logs WHERE smart_link_id = ? AND timestamp >= ? GROUP BY campaign_id", 'is', [(int) $sl['id'], date('Y-m-01 00:00:00')]) as $r) $hits[(int) $r['campaign_id']] = (int) $r['n'];
    $camps = db_all("SELECT id, campaign_name FROM campaigns WHERE user_id = ? ORDER BY id DESC", 'i', [(int) $sl['user_id']]);
    $pubs = db_all("SELECT id, COALESCE(NULLIF(name,''), email) n FROM users WHERE role = 'publisher' AND " . tenant_users_sql() . " ORDER BY n");
    $totalW = array_sum(array_map(fn($o) => (int) $o['weight'], $offers)) ?: 1;

    ui_header($sl['name'], 'auto-smart');
    page_head($sl['name'], '<a href="' . url('automation/smart-links.php') . '">Smart links</a> / ' . ($sl['status'] === 'active' ? 'Active' : 'Paused'),
        '<form method="post" style="margin:0" data-confirm="Delete this smart link? Its URL will stop working."><input type="hidden" name="csrf" value="' . h(csrf_token()) . '"><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="' . (int) $sl['id'] . '"><button class="btn danger">Delete</button></form>');
    ?>
<section class="panel">
  <div class="panel-head"><div class="ph"><?= icon('link') ?><div><h2>Smart link URL</h2><p>Give this to publishers. Add <code>pub_id</code> so clicks are credited to them.</p></div></div></div>
  <div class="panel-body">
    <?= copy_box('slurl', $base . $sl['token']) ?>
    <div class="mini-form" style="margin-top:14px">
      <div class="f">Link for publisher<select id="slpub"><option value="">No publisher (your own traffic)</option><?php foreach ($pubs as $u): ?><option value="<?= (int) $u['id'] ?>"><?= h($u['n']) ?> (#<?= (int) $u['id'] ?>)</option><?php endforeach; ?></select></div>
    </div>
    <div id="slpubbox" style="margin-top:10px;display:none"><?= copy_box('slpuburl', '') ?></div>
  </div>
</section>
<section class="panel">
  <div class="panel-head"><div><h2>Campaigns in rotation</h2><p>Each click picks one eligible campaign by weight. A campaign is skipped when it is paused, outside its dates, its cap is full, the publisher isn't approved, or the country / device doesn't match.</p></div></div>
  <?php if (!$offers): ?><div class="empty"><?= empty_art() ?><h3>No campaigns yet</h3><p>Add at least one campaign below. Until then, visitors go to the fallback URL.</p></div>
  <?php else: ?><div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>Campaign</th><th>Countries</th><th>Device</th><th style="width:170px">Weight</th><th class="num">Share</th><th class="num">Clicks this month</th><th></th></tr></thead>
    <tbody><?php foreach ($offers as $o): ?><tr>
      <td><a class="cell-title" href="<?= url('links/view.php?id=' . (int) $o['campaign_id']) ?>"><?= h($o['campaign_name']) ?></a><span class="small">#<?= (int) $o['campaign_id'] ?> &middot; <?= status_badge($o['c_status']) ?></span></td>
      <td><?= $o['countries'] ? h(str_replace(',', ', ', $o['countries'])) : '<span class="small">All</span>' ?></td>
      <td><?= h($devices[$o['devices']] ?? $o['devices']) ?></td>
      <td><form method="post" class="actions" style="margin:0;flex-wrap:nowrap"><?= csrf_field() ?><input type="hidden" name="do" value="weight"><input type="hidden" name="id" value="<?= (int) $sl['id'] ?>"><input type="hidden" name="offer_id" value="<?= (int) $o['id'] ?>"><input type="number" name="weight" min="0" max="1000" value="<?= (int) $o['weight'] ?>" style="width:80px"><button class="btn ghost sm">Set</button></form></td>
      <td class="num"><?= round((int) $o['weight'] / $totalW * 100) ?>%</td>
      <td class="num"><?= fmt_n($hits[(int) $o['campaign_id']] ?? 0) ?></td>
      <td><form method="post" style="margin:0" data-confirm="Remove this campaign from the rotation?"><?= csrf_field() ?><input type="hidden" name="do" value="remove_offer"><input type="hidden" name="id" value="<?= (int) $sl['id'] ?>"><input type="hidden" name="offer_id" value="<?= (int) $o['id'] ?>"><button class="btn danger sm">Remove</button></form></td>
    </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
  <form method="post" class="panel-body" style="border-top:1px solid var(--line-2)"><?= csrf_field() ?><input type="hidden" name="do" value="add_offer"><input type="hidden" name="id" value="<?= (int) $sl['id'] ?>">
    <div class="mini-form">
      <div class="f">Add campaign *<select name="campaign_id" required><?php foreach ($camps as $c): ?><option value="<?= (int) $c['id'] ?>"><?= h($c['campaign_name']) ?> (#<?= (int) $c['id'] ?>)</option><?php endforeach; ?></select></div>
      <div class="f">Weight<input type="number" name="weight" min="1" max="1000" value="1"></div>
      <div class="f">Countries<input type="text" name="countries" placeholder="IN, US (empty = all)"></div>
      <div class="f">Device<select name="devices"><?php foreach ($devices as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="actions" style="margin-top:12px"><button class="btn"><?= icon('plus') ?>Add to rotation</button><span class="small">Weight 3 vs 1 means about 75% vs 25% of clicks.</span></div>
  </form>
</section>
<section class="panel">
  <div class="panel-head"><div><h2>Settings</h2></div></div>
  <form method="post" class="panel-body"><?= csrf_field() ?><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= (int) $sl['id'] ?>">
    <div class="mini-form">
      <div class="f">Name<input type="text" name="name" value="<?= h($sl['name']) ?>"></div>
      <div class="f">Fallback URL<input type="url" name="fallback_url" value="<?= h($sl['fallback_url']) ?>" placeholder="https://adstrackio.com/"></div>
      <div class="f">Status<select name="status"><option value="active">Active</option><option value="paused" <?= $sl['status'] === 'paused' ? 'selected' : '' ?>>Paused (everyone goes to fallback)</option></select></div>
    </div>
    <div class="actions" style="margin-top:12px"><button class="btn">Save</button></div>
  </form>
</section>
<?php
    $js = 'var b=' . json_encode($base . $sl['token']) . ';var s=document.getElementById("slpub");s.addEventListener("change",function(){var box=document.getElementById("slpubbox"),i=document.getElementById("slpuburl");'
        . 'if(!s.value){box.style.display="none";return;}var v=b+"&pub_id="+s.value+"&p1={your_click_id}&source={source}";box.style.display="";if(i.tagName==="INPUT")i.value=v;else i.textContent=v;});';
    ui_footer($js);
    exit;
}

$rows = db_all("SELECT s.*, (SELECT COUNT(*) FROM smart_link_offers o WHERE o.smart_link_id = s.id) offers,
                       (SELECT COUNT(*) FROM click_logs cl WHERE cl.smart_link_id = s.id AND cl.timestamp >= ?) today,
                       (SELECT COUNT(*) FROM click_logs cl WHERE cl.smart_link_id = s.id AND cl.timestamp >= ?) month
                FROM smart_links s" . ' WHERE ' . owned_sql('s.user_id') . " ORDER BY s.id DESC", 'ss', [date('Y-m-d 00:00:00'), date('Y-m-01 00:00:00')]);
ui_header('Smart links', 'auto-smart');
page_head('Smart links', 'One link that rotates traffic across several campaigns by weight, country and device, and skips campaigns that are paused or capped.');
?>
<section class="panel">
  <div class="panel-head"><div class="ph"><?= icon('plus') ?><div><h2>New smart link</h2></div></div></div>
  <form method="post" class="panel-body"><?= csrf_field() ?><input type="hidden" name="do" value="create">
    <div class="mini-form">
      <div class="f">Name *<input type="text" name="name" required placeholder="India shopping offers"></div>
      <div class="f">Fallback URL<input type="url" name="fallback_url" placeholder="https://adstrackio.com/"></div>
    </div>
    <div class="actions" style="margin-top:12px"><button class="btn"><?= icon('plus') ?>Create smart link</button></div>
  </form>
</section>
<section class="panel">
  <div class="panel-head"><div><h2>All smart links</h2></div></div>
  <?php if (!$rows): ?><div class="empty"><?= empty_art() ?><h3>No smart links yet</h3><p>Create one above, then add the campaigns it should rotate.</p></div>
  <?php else: ?><div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>Smart link</th><th>Status</th><th class="num">Campaigns</th><th class="num">Clicks today</th><th class="num">This month</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?><tr>
      <td><a class="cell-title" href="<?= url('automation/smart-links.php?id=' . (int) $r['id']) ?>"><?= h($r['name']) ?></a><span class="small mono"><?= h($base . $r['token']) ?></span></td>
      <td><?= $r['status'] === 'active' ? '<span class="pill live"><span class="dot"></span>Active</span>' : '<span class="pill off"><span class="dot"></span>Paused</span>' ?></td>
      <td class="num"><?= fmt_n($r['offers']) ?></td><td class="num"><?= fmt_n($r['today']) ?></td><td class="num"><?= fmt_n($r['month']) ?></td>
      <td><a class="btn ghost sm" href="<?= url('automation/smart-links.php?id=' . (int) $r['id']) ?>">Manage</a></td>
    </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php ui_footer();
