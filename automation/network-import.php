<?php
require __DIR__ . '/../required/ui.php';
require __DIR__ . '/../required/networks.php';
$me = require_login();
$uid = (int) $me['id'];
$own = fn(int $id) => db_one("SELECT * FROM network_connections WHERE id = ?" . ' AND ' . owned_sql('user_id', $me), 'i', [$id]);
$advs = db_all("SELECT id, name FROM advertisers WHERE " . advertisers_sql() . " ORDER BY name");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $do = $_POST['do'] ?? '';
    if ($do === 'save') {
        $id = (int) ($_POST['id'] ?? 0);
        $old = $id ? $own($id) : null;
        if ($id && !$old) redirect('automation/network-import.php');
        $type = array_key_exists($_POST['type'] ?? '', NETWORK_TYPES) ? $_POST['type'] : 'json';
        $name = trim((string) ($_POST['name'] ?? '')) ?: NETWORK_TYPES[$type];
        $key = trim((string) ($_POST['api_key'] ?? ''));
        if ($key === '' && $old) $key = (string) $old['api_key'];          // blank = keep the saved key
        $apiUrl = trim((string) ($_POST['api_url'] ?? ''));
        if ($type === 'json' && !preg_match('#^https://\S+$#i', $apiUrl)) { flash('Enter the feed URL, starting with https://', 'err'); redirect('automation/network-import.php' . ($id ? '?edit=' . $id : '?new=1')); }
        $map = [];
        foreach (['id', 'name', 'url', 'payout', 'currency', 'countries', 'preview'] as $f) { $v = trim((string) ($_POST['map_' . $f] ?? '')); if ($v !== '') $map[$f] = $v; }
        $extra = json_encode(['network_id' => trim((string) ($_POST['network_id'] ?? '')), 'tracking_domain' => trim((string) ($_POST['tracking_domain'] ?? '')),
            'items_path' => trim((string) ($_POST['items_path'] ?? '')), 'header' => trim((string) ($_POST['header'] ?? '')),
            'click_param' => preg_replace('/[^A-Za-z0-9_\-]/', '', (string) ($_POST['click_param'] ?? '')), 'map' => $map]);
        $adv = (int) ($_POST['advertiser_id'] ?? 0) ?: null;
        if ($adv && !in_array($adv, array_map('intval', array_column($advs, 'id')), true)) $adv = null;
        if (!$adv && ($_POST['advertiser_id'] ?? '') === 'new') {
            db_exec("INSERT INTO advertisers (name, company, email, website, status, notes, manager_id, created_at) VALUES (?, ?, '', '', 'active', 'Created by network import', ?, ?)",
                    'ssis', [$name, $name, $uid, date('Y-m-d H:i:s')]);
            global $conn; $adv = (int) $conn->insert_id;
        }
        $vals = [$type, $name, $apiUrl, $key, trim((string) ($_POST['affiliate_id'] ?? '')), $extra, $adv];
        if ($old) db_exec("UPDATE network_connections SET type = ?, name = ?, api_url = ?, api_key = ?, affiliate_id = ?, extra = ?, advertiser_id = ? WHERE id = ?", 'ssssssii', array_merge($vals, [$id]));
        else { db_exec("INSERT INTO network_connections (type, name, api_url, api_key, affiliate_id, extra, advertiser_id, user_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)", 'ssssssiis', array_merge($vals, [$uid, date('Y-m-d H:i:s')])); global $conn; $id = (int) $conn->insert_id; }
        flash('Connection saved. Fetch offers to see what you can import.');
        redirect('automation/network-import.php?id=' . $id);
    }
    $cn = $own((int) ($_POST['id'] ?? 0));
    if (!$cn) redirect('automation/network-import.php');
    if ($do === 'delete') {
        db_exec("DELETE FROM network_connections WHERE id = ?", 'i', [(int) $cn['id']]);
        flash('Connection deleted. Imported campaigns were kept.');
        redirect('automation/network-import.php');
    }
    if ($do === 'import') {
        $offers = $_SESSION['net_offers'][(int) $cn['id']] ?? [];
        $pick = array_flip(array_map('strval', (array) ($_POST['offer'] ?? [])));
        $share = max(0, min(100, (float) ($_POST['pub_share'] ?? 70)));
        $status = ($_POST['status'] ?? '') === 'active' ? 'active' : 'paused';
        $vis = in_array($_POST['visibility'] ?? '', ['public', 'permission', 'private'], true) ? $_POST['visibility'] : 'permission';
        $upd = !empty($_POST['update_existing']);
        $cols = array_flip(table_columns('campaigns'));
        $new = 0; $updated = 0; $skipped = 0;
        foreach ($offers as $o) {
            if (!isset($pick[$o['id']])) continue;
            if (!preg_match('#^https?://#i', $o['url'])) { $skipped++; continue; }
            $ex = db_one("SELECT id FROM campaigns WHERE network_id = ? AND external_offer_id = ?", 'is', [(int) $cn['id'], $o['id']]);
            $rev = round((float) $o['payout'], 2);
            $data = ['campaign_name' => substr($o['name'], 0, 250), 'main_url' => $o['url'], 'revenue' => $rev, 'payout' => round($rev * $share / 100, 2),
                     'currency' => substr($o['currency'], 0, 8), 'preview_url' => $o['preview'], 'external_offer_id' => substr($o['id'], 0, 100)];
            if ($ex) {
                if (!$upd) { $skipped++; continue; }
                $data = array_intersect_key($data, $cols);
                db_exec("UPDATE campaigns SET " . implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($data))) . " WHERE id = ?",
                        implode('', array_map(fn($v) => is_float($v) ? 'd' : 's', $data)) . 'i', array_merge(array_values($data), [(int) $ex['id']]));
                $updated++;
                continue;
            }
            $data += ['user_id' => (int) $cn['user_id'], 'network_id' => (int) $cn['id'], 'advertiser_id' => $cn['advertiser_id'] ? (int) $cn['advertiser_id'] : null,
                      'status' => $status, 'visibility' => $vis, 'objective' => 'conversions', 'tracking_method' => 's2s', 'revenue_type' => 'fixed',
                      'geo_coverage' => $o['countries'], 'description' => substr($o['description'], 0, 5000), 'goal_name' => 'Default',
                      'safe_url' => '', 'google_pixel' => '', 'facebook_pixel' => '', 'redirect_type' => '302', 'custom_url' => ''];
            $data = array_intersect_key($data, $cols);
            db_exec("INSERT INTO campaigns (`" . implode('`,`', array_keys($data)) . "`) VALUES (" . rtrim(str_repeat('?,', count($data)), ',') . ")",
                    implode('', array_map(fn($v) => is_int($v) ? 'i' : (is_float($v) ? 'd' : 's'), $data)), array_values($data));
            $new++;
        }
        db_exec("UPDATE network_connections SET last_sync = ? WHERE id = ?", 'si', [date('Y-m-d H:i:s'), (int) $cn['id']]);
        flash("$new campaign" . ($new === 1 ? '' : 's') . " imported, $updated updated" . ($skipped ? ", $skipped skipped (already imported or no tracking link)" : '') . '.');
        redirect('automation/network-import.php?id=' . (int) $cn['id'] . '&fetch=1');
    }
    redirect('automation/network-import.php');
}

$editing = isset($_GET['new']) ? [] : (isset($_GET['edit']) ? $own((int) $_GET['edit']) : null);
$cn = isset($_GET['id']) ? $own((int) $_GET['id']) : null;

/* ---------- add / edit connection ---------- */
if ($editing !== null) {
    $x = json_decode((string) ($editing['extra'] ?? ''), true) ?: [];
    $m = $x['map'] ?? [];
    $type = $editing['type'] ?? 'tune';
    ui_header('Network connection', 'auto-network');
    page_head($editing ? 'Edit ' . $editing['name'] : 'Connect a network', '<a href="' . url('automation/network-import.php') . '">Network API import</a>');
    $v = fn($k) => h($editing[$k] ?? '');
    ?>
<form method="post" class="cform"><?= csrf_field() ?><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">
<section class="panel"><div class="panel-body">
  <div class="frow"><div class="fl"><b>Network type</b></div><div class="fc"><select name="type" id="ntype"><?php foreach (NETWORK_TYPES as $k => $l): ?><option value="<?= $k ?>" <?= $type === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
    <div class="help" data-t="tune">For Tune / HasOffers networks (many Indian CPA networks run on it). In the network panel: Support &rarr; API, copy your API key and the network ID from the API URL.</div>
    <div class="help" data-t="everflow">In Everflow: Account &rarr; API, create an affiliate API key.</div>
    <div class="help" data-t="awin">In Awin: Toolbox &rarr; API credentials. Your publisher ID is in the top bar.</div>
    <div class="help" data-t="json">Any URL that returns a JSON list of offers. Tell us where the list is and which field holds what.</div></div></div>
  <div class="frow"><div class="fl"><b>Name</b><span>Shown in your list, e.g. vCommission.</span></div><div class="fc"><input type="text" name="name" value="<?= $v('name') ?>"></div></div>
  <div class="frow" data-t="tune"><div class="fl"><b>Network ID</b><span>The part before .api.hasoffers.com</span></div><div class="fc"><input type="text" name="network_id" value="<?= h($x['network_id'] ?? '') ?>" placeholder="vcm"></div></div>
  <div class="frow" data-t="tune"><div class="fl"><b>Tracking domain</b><span>Optional. Default: networkid.go2cloud.org</span></div><div class="fc"><input type="text" name="tracking_domain" value="<?= h($x['tracking_domain'] ?? '') ?>" placeholder="tracking.vcommission.com"></div></div>
  <div class="frow" data-t="json"><div class="fl"><b>Feed URL *</b></div><div class="fc"><input type="url" name="api_url" value="<?= $v('api_url') ?>" placeholder="https://network.com/api/offers?key=..."></div></div>
  <div class="frow" data-t="tune awin"><div class="fl"><b><span data-t="tune">Affiliate ID</span><span data-t="awin">Publisher ID</span></b></div><div class="fc"><input type="text" name="affiliate_id" value="<?= $v('affiliate_id') ?>"></div></div>
  <div class="frow"><div class="fl"><b>API key / token</b><span><?= $editing ? 'Leave empty to keep the saved key.' : 'Stored on your server, never shown again in full.' ?></span></div><div class="fc"><input type="password" name="api_key" autocomplete="off" placeholder="<?= $editing && $editing['api_key'] ? '•••••••• ' . h(substr((string) $editing['api_key'], -4)) : '' ?>"></div></div>
  <div class="frow" data-t="json"><div class="fl"><b>Key header</b><span>Empty = Authorization: Bearer KEY</span></div><div class="fc"><input type="text" name="header" value="<?= h($x['header'] ?? '') ?>" placeholder="X-Api-Key"></div></div>
  <div class="frow" data-t="json"><div class="fl"><b>Where is the list?</b><span>Dot path to the offers array. Empty if the whole response is the list.</span></div><div class="fc"><input type="text" name="items_path" value="<?= h($x['items_path'] ?? '') ?>" placeholder="data.offers"></div></div>
  <div class="frow" data-t="json"><div class="fl"><b>Field names</b><span>Which field in each offer holds what.</span></div><div class="fc"><div class="mini-form">
    <?php foreach (['id' => 'id', 'name' => 'name', 'url' => 'tracking_url', 'payout' => 'payout', 'currency' => 'currency', 'countries' => 'countries', 'preview' => 'preview_url'] as $f => $d): ?>
      <div class="f"><?= ucfirst($f === 'url' ? 'tracking link' : $f) ?><input type="text" name="map_<?= $f ?>" value="<?= h($m[$f] ?? '') ?>" placeholder="<?= $d ?>"></div><?php endforeach; ?></div></div></div>
  <div class="frow" data-t="json"><div class="fl"><b>Click ID parameter</b><span>The network's sub-ID parameter. We add <code>={click_id}</code> to each link.</span></div><div class="fc"><input type="text" name="click_param" value="<?= h($x['click_param'] ?? '') ?>" placeholder="subid"></div></div>
  <div class="frow"><div class="fl"><b>Advertiser</b><span>Imported campaigns belong to this advertiser.</span></div><div class="fc"><select name="advertiser_id"><option value="">None</option><option value="new">Create one with this name</option><?php foreach ($advs as $a): ?><option value="<?= (int) $a['id'] ?>" <?= (int) ($editing['advertiser_id'] ?? 0) === (int) $a['id'] ? 'selected' : '' ?>><?= h($a['name']) ?></option><?php endforeach; ?></select></div></div>
</div></section>
<div class="actions" style="margin-bottom:22px"><button class="btn">Save connection</button><a class="btn ghost" href="<?= url('automation/network-import.php') ?>">Cancel</a></div>
</form>
<?php
    ui_footer('var s=document.getElementById("ntype");function sw(){document.querySelectorAll("[data-t]").forEach(function(e){e.style.display=e.getAttribute("data-t").split(" ").indexOf(s.value)>-1?"":"none";});}s.addEventListener("change",sw);sw();');
    exit;
}

/* ---------- one connection: fetch + import ---------- */
if ($cn) {
    $offers = null; $err = null;
    if (isset($_GET['fetch'])) {
        [$offers, $err] = net_fetch($cn);
        if (!$err) $_SESSION['net_offers'][(int) $cn['id']] = $offers;
    }
    $have = [];
    foreach (db_all("SELECT id, external_offer_id FROM campaigns WHERE network_id = ?", 'i', [(int) $cn['id']]) as $r) $have[(string) $r['external_offer_id']] = (int) $r['id'];
    ui_header($cn['name'], 'auto-network');
    page_head($cn['name'], '<a href="' . url('automation/network-import.php') . '">Network API import</a> / ' . h(NETWORK_TYPES[$cn['type']] ?? $cn['type']) . ($cn['last_sync'] ? ' &middot; last import ' . h(ago($cn['last_sync'])) : ''),
        '<a class="btn" href="' . url('automation/network-import.php?id=' . (int) $cn['id'] . '&fetch=1') . '">' . icon('bolt') . 'Fetch offers</a><a class="btn ghost" href="' . url('automation/network-import.php?edit=' . (int) $cn['id']) . '">' . icon('edit') . 'Edit</a>');
    if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif;
    if ($offers === null): ?>
      <section class="panel"><div class="empty"><?= empty_art() ?><h3>Fetch the offers</h3><p>We read the network's offer list and show it here. Nothing is imported until you pick offers and press Import.</p><p><a class="btn" href="<?= url('automation/network-import.php?id=' . (int) $cn['id'] . '&fetch=1') ?>">Fetch offers</a></p></div></section>
    <?php elseif (!$err): ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="import"><input type="hidden" name="id" value="<?= (int) $cn['id'] ?>">
      <section class="panel">
        <div class="panel-head"><div><h2><?= count($offers) ?> offers found</h2><p><?= count($have) ?> already imported. Network payout becomes your revenue.</p></div>
          <input type="search" id="nf" placeholder="Filter offers" style="width:220px"></div>
        <div class="panel-body" style="border-bottom:1px solid var(--line-2)"><div class="mini-form">
          <div class="f">Publisher gets (% of network payout)<input type="number" name="pub_share" min="0" max="100" step="1" value="70"></div>
          <div class="f">Status after import<select name="status"><option value="paused">Paused (check first)</option><option value="active">Active</option></select></div>
          <div class="f">Visibility<select name="visibility"><option value="permission">Needs approval</option><option value="public">Public</option><option value="private">Private</option></select></div>
          <div class="f">Already imported<label class="inline" style="margin-top:6px"><input type="checkbox" name="update_existing" value="1" checked> Update name, link and payout</label></div>
        </div></div>
        <?php if (!$offers): ?><div class="empty"><h3>No offers returned</h3><p>The network answered but the list is empty. Check that you are approved for offers.</p></div>
        <?php else: ?><div class="tbl-scroll" style="max-height:560px"><table class="tbl" id="nt">
          <thead><tr><th style="width:34px"><input type="checkbox" id="nall" aria-label="Select all"></th><th>Offer</th><th class="num">Payout</th><th>Countries</th><th>Tracking link</th><th>In <?= h(app_brand()) ?></th></tr></thead>
          <tbody><?php foreach ($offers as $o): $ok = preg_match('#^https?://#i', $o['url']); ?><tr>
            <td><input type="checkbox" name="offer[]" value="<?= h($o['id']) ?>" <?= $ok ? '' : 'disabled' ?>></td>
            <td><span class="cell-title"><?= h($o['name']) ?></span><span class="small">ID <?= h($o['id']) ?><?= $o['preview'] ? ' &middot; <a href="' . h($o['preview']) . '" target="_blank" rel="noopener">preview</a>' : '' ?></span></td>
            <td class="num"><?= h($o['currency']) ?> <?= number_format((float) $o['payout'], 2) ?></td>
            <td class="small"><?= h($o['countries'] ?: 'All') ?></td>
            <td class="small mono" style="max-width:320px;word-break:break-all"><?= $ok ? h($o['url']) : '<span style="color:var(--bad)">No link (not approved?)</span>' ?></td>
            <td><?= isset($have[$o['id']]) ? '<a href="' . url('links/view.php?id=' . $have[$o['id']]) . '">#' . $have[$o['id']] . '</a>' : '<span class="small">New</span>' ?></td>
          </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
        <div class="panel-body actions"><button class="btn"><?= icon('plus') ?>Import selected</button><span class="small">The network's click macros are set for you: <code>{click_id}</code> goes back in the network's postback.</span></div>
      </section></form>
    <?php endif;
    ui_footer('var a=document.getElementById("nall");if(a)a.addEventListener("change",function(){document.querySelectorAll("#nt tbody tr").forEach(function(r){if(r.style.display!=="none"){var c=r.querySelector("input[type=checkbox]");if(!c.disabled)c.checked=a.checked;}});});'
            . 'var f=document.getElementById("nf");if(f)f.addEventListener("input",function(){var q=f.value.toLowerCase();document.querySelectorAll("#nt tbody tr").forEach(function(r){r.style.display=r.textContent.toLowerCase().indexOf(q)>-1?"":"none";});});');
    exit;
}

/* ---------- list ---------- */
$rows = db_all("SELECT n.*, (SELECT COUNT(*) FROM campaigns c WHERE c.network_id = n.id) camps FROM network_connections n" . ' WHERE ' . owned_sql('n.user_id', $me) . " ORDER BY n.id DESC");
ui_header('Network API import', 'auto-network');
page_head('Network API import', 'Pull offers from affiliate networks and turn them into campaigns, with the network tracking link and click ID already set.',
    '<a class="btn" href="' . url('automation/network-import.php?new=1') . '">' . icon('plus') . 'Connect a network</a>');
?>
<section class="panel">
  <?php if (!$rows): ?><div class="empty"><?= empty_art() ?><h3>No networks connected</h3><p>Connect Tune / HasOffers, Everflow, Awin or any JSON offer feed.</p><p><a class="btn" href="<?= url('automation/network-import.php?new=1') ?>">Connect a network</a></p></div>
  <?php else: ?><div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>Network</th><th>Type</th><th class="num">Campaigns</th><th>Last import</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?><tr>
      <td><a class="cell-title" href="<?= url('automation/network-import.php?id=' . (int) $r['id']) ?>"><?= h($r['name']) ?></a></td>
      <td><?= h(NETWORK_TYPES[$r['type']] ?? $r['type']) ?></td><td class="num"><?= fmt_n($r['camps']) ?></td><td class="small"><?= $r['last_sync'] ? h(ago($r['last_sync'])) : 'Never' ?></td>
      <td><div class="actions" style="flex-wrap:nowrap"><a class="btn ghost sm" href="<?= url('automation/network-import.php?id=' . (int) $r['id'] . '&fetch=1') ?>">Fetch offers</a><a class="btn ghost sm" href="<?= url('automation/network-import.php?edit=' . (int) $r['id']) ?>">Edit</a>
        <form method="post" style="margin:0" data-confirm="Delete this connection? Imported campaigns stay."><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn danger sm">Delete</button></form></div></td>
    </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php ui_footer();
