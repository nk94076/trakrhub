<?php
require __DIR__ . '/../required/ui.php';
$me = require_login();
$cols = table_columns('users');

function publisher_link(array $c, int $pub): string
{
    return tracker_base_url() . '/click.php?offer_id=' . (int) $c['id'] . '&aff_id=' . (int) $c['user_id'] . '&pub_id=' . $pub . '&p1={your_click_id}&source={sub_id}';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $do = $_POST['do'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    if ($do === 'add') {
        $name = trim($_POST['name'] ?? ''); $email = trim($_POST['email'] ?? ''); $pass = (string) ($_POST['password'] ?? '');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 8) {
            flash('Enter a name, a valid email and a password of at least 8 characters.', 'err');
        } elseif (is_owner(['email' => $email])) {
            flash('This email is reserved for the owner.', 'err');
        } elseif (db_one("SELECT id FROM users WHERE email = ?", 's', [$email])) {
            flash('Someone already uses this email.', 'err');
        } else {
            $data = array_intersect_key(['name' => $name, 'username' => $name, 'email' => $email, 'password' => password_hash($pass, PASSWORD_DEFAULT),
                'role' => 'publisher', 'status' => 1, 'approved' => 1, 'created_by' => (int) $me['id'], 'tenant_id' => my_tenant_id($me), 'phone' => '', 'address' => '', 'city' => '', 'postal_code' => '',
                'company_name' => trim($_POST['company'] ?? ''), 'position' => 'Publisher', 'about_me' => ''], array_flip($cols));
            $types = implode('', array_map(fn($v) => is_int($v) ? 'i' : 's', $data));
            if (db_exec("INSERT INTO users (`" . implode('`,`', array_keys($data)) . "`) VALUES (" . rtrim(str_repeat('?,', count($data)), ',') . ")", $types, array_values($data))) {
                global $conn; $pid = (int) $conn->insert_id;
                db_exec("INSERT INTO publisher_settings (user_id, postback_url, traffic_source, manager_id) VALUES (?, ?, ?, ?)", 'issi',
                        [$pid, trim($_POST['postback_url'] ?? '') ?: null, trim($_POST['traffic_source'] ?? ''), (int) $me['id']]);
                flash("Publisher added (ID $pid). They can log in at " . tracker_base_url() . "/a/login.php with this email and password.");
            } else flash('Could not add the publisher.', 'err');
        }
    } elseif ($id && db_one("SELECT id FROM users WHERE id = ? AND role = 'publisher' AND " . tenant_users_sql(), 'i', [$id])) {
        if ($do === 'save') {
            $pb = trim($_POST['postback_url'] ?? '');
            if ($pb !== '' && !preg_match('#^https?://#i', $pb)) { flash('Postback URL must start with https://', 'err'); redirect('partners/publishers.php?edit=' . $id); }
            db_exec("INSERT INTO publisher_settings (user_id, postback_url, postback_status, traffic_source) VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE postback_url = VALUES(postback_url), postback_status = VALUES(postback_status), traffic_source = VALUES(traffic_source)", 'isss',
                    [$id, $pb ?: null, ($_POST['postback_status'] ?? '') === 'off' ? 'off' : 'approved', trim($_POST['traffic_source'] ?? '')]);
            if (in_array('status', $cols, true)) db_exec("UPDATE users SET status = ? WHERE id = ?", 'ii', [($_POST['status'] ?? '1') === '0' ? 0 : 1, $id]);
            if (strlen((string) ($_POST['password'] ?? '')) >= 8) db_exec("UPDATE users SET password = ? WHERE id = ?", 'si', [password_hash($_POST['password'], PASSWORD_DEFAULT), $id]);
            flash('Publisher saved.');
        }
        if ($do === 'delete') {
            db_exec("DELETE FROM users WHERE id = ?", 'i', [$id]);
            db_exec("DELETE FROM publisher_settings WHERE user_id = ?", 'i', [$id]);
            db_exec("DELETE FROM campaign_access WHERE pub_id = ?", 'i', [$id]);
            flash('Publisher deleted. Their past clicks stay in reports.');
        }
    }
    redirect('partners/publishers.php');
}

$M = date('Y-m-01');
$rows = db_all("SELECT u.id, u.email, u.status, COALESCE(NULLIF(u.name,''), u.email) n, u.company_name, ps.postback_url, ps.postback_status, ps.traffic_source,
    (SELECT COUNT(*) FROM click_logs cl WHERE cl.pub_id = u.id AND cl.is_real = 1 AND cl.timestamp >= ?) clicks,
    (SELECT COUNT(*) FROM conversions cv WHERE cv.pub_id = u.id AND cv.status = 'approved' AND cv.created_at >= ?) conv,
    (SELECT COALESCE(SUM(cv.pub_payout),0) FROM conversions cv WHERE cv.pub_id = u.id AND cv.status = 'approved' AND cv.created_at >= ?) payout,
    (SELECT COALESCE(SUM(cv.revenue),0) FROM conversions cv WHERE cv.pub_id = u.id AND cv.status = 'approved' AND cv.created_at >= ?) rev
  FROM users u LEFT JOIN publisher_settings ps ON ps.user_id = u.id WHERE u.role = 'publisher' AND " . tenant_users_sql('u.') . " ORDER BY u.id DESC", 'ssss', [$M, $M, $M, $M]);
$edit = null;
foreach ($rows as $r) if ((int) $r['id'] === (int) ($_GET['edit'] ?? 0)) $edit = $r;
[$w, $t, $p] = scope('c');
$camps = db_all("SELECT c.id, c.user_id, c.campaign_name, c.visibility FROM campaigns c WHERE $w ORDER BY c.id DESC", $t, $p);
$genC = (int) ($_GET['c'] ?? 0); $genP = (int) ($_GET['p'] ?? 0); $gen = null;
foreach ($camps as $c) if ((int) $c['id'] === $genC) $gen = $c;

ui_header('Publishers', 'partners-pubs');
page_head('Publishers', 'Affiliates who send traffic to your campaigns. Each gets their own login, tracking links and postback.');
?>
<div class="cols c-main">
<section class="panel">
  <?php if ($edit): ?>
  <div class="panel-head"><div class="ph"><?= icon('edit') ?><div><h2>Edit <?= h($edit['n']) ?></h2><p>ID <?= (int) $edit['id'] ?>, <?= h($edit['email']) ?></p></div></div><a class="btn ghost sm" href="<?= url('partners/publishers.php') ?>">Close</a></div>
  <form method="post" class="panel-body"><?= csrf_field() ?><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
    <div class="field"><label>Global postback URL</label><input type="url" name="postback_url" class="mono" value="<?= h($edit['postback_url'] ?? '') ?>" placeholder="https://publisher.com/postback?clickid={p1}&payout={payout}">
      <div class="help">Fired on every approved conversion from this publisher. Macros: <code>{p1}</code>-<code>{p5}</code> <code>{source}</code> <code>{click_id}</code> <code>{payout}</code> <code>{txn_id}</code> <code>{campaign_id}</code> <code>{goal}</code> <code>{currency}</code> <code>{status}</code></div></div>
    <div class="mini-form">
      <div class="f">Postback<select name="postback_status"><option value="approved">On</option><option value="off" <?= ($edit['postback_status'] ?? '') === 'off' ? 'selected' : '' ?>>Off</option></select></div>
      <div class="f">Account<select name="status"><option value="1">Active</option><option value="0" <?= (string) $edit['status'] === '0' ? 'selected' : '' ?>>Disabled</option></select></div>
      <div class="f">Traffic source<input type="text" name="traffic_source" value="<?= h($edit['traffic_source'] ?? '') ?>"></div>
      <div class="f">New password<input type="text" name="password" minlength="8" placeholder="Leave empty to keep"></div>
    </div>
    <div class="actions" style="margin-top:14px"><button class="btn">Save publisher</button></div>
  </form>
  <?php else: ?>
  <div class="panel-head"><div class="ph"><?= icon('plus') ?><div><h2>Add publisher</h2><p>They log in at <?= h(parse_url(tracker_base_url(), PHP_URL_HOST)) ?> and see only their own data.</p></div></div></div>
  <form method="post" class="panel-body"><?= csrf_field() ?><input type="hidden" name="do" value="add">
    <div class="mini-form">
      <div class="f">Name *<input type="text" name="name" required></div>
      <div class="f">Email *<input type="email" name="email" required></div>
      <div class="f">Password *<input type="text" name="password" required minlength="8" placeholder="At least 8 characters"></div>
      <div class="f">Company<input type="text" name="company"></div>
      <div class="f">Traffic source<input type="text" name="traffic_source" placeholder="Telegram, SEO, Google Ads"></div>
    </div>
    <div class="field" style="margin-top:12px"><label>Postback URL (optional)</label><input type="url" name="postback_url" class="mono" placeholder="https://publisher.com/postback?clickid={p1}&payout={payout}"></div>
    <button class="btn"><?= icon('plus') ?>Add publisher</button>
  </form>
  <?php endif; ?>
</section>

<section class="panel">
  <div class="panel-head"><div class="ph"><?= icon('link') ?><div><h2>Generate tracking link</h2><p>For one publisher and one campaign.</p></div></div></div>
  <form method="get" class="panel-body"><div class="mini-form" style="grid-template-columns:1fr">
    <div class="f">Campaign<select name="c"><?php foreach ($camps as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $genC === (int) $c['id'] ? 'selected' : '' ?>><?= h($c['campaign_name']) ?> (#<?= (int) $c['id'] ?>)</option><?php endforeach; ?></select></div>
    <div class="f">Publisher<select name="p"><?php foreach ($rows as $r): ?><option value="<?= (int) $r['id'] ?>" <?= $genP === (int) $r['id'] ? 'selected' : '' ?>><?= h($r['n']) ?> (#<?= (int) $r['id'] ?>)</option><?php endforeach; ?></select></div>
    <button class="btn" <?= !$rows || !$camps ? 'disabled' : '' ?>>Generate</button></div>
    <?php if ($gen && $genP): ?>
      <div style="margin-top:14px"><?= copy_box('plink', publisher_link($gen, $genP), true) ?></div>
      <p class="small" style="margin:8px 0 0">The publisher replaces <code>{your_click_id}</code> with their own click ID macro and <code>{sub_id}</code> with their sub-source.
      <?= $gen['visibility'] !== 'public' ? '<br><b>This campaign is not public.</b> Approve this publisher in <a href="' . url('partners/access.php') . '">Campaign access</a> or the link shows "not approved".' : '' ?></p>
    <?php endif; ?>
  </form>
</section>
</div>

<section class="panel">
  <div class="panel-head"><div><h2>All publishers</h2><p>Numbers are for this month</p></div></div>
  <?php if (!$rows): ?><div class="empty"><?= empty_art() ?><h3>No publishers yet</h3><p>Add your first affiliate above. They get a login to pick campaigns, copy links and set their postback.</p></div>
  <?php else: ?><div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>ID</th><th>Publisher</th><th>Status</th><th>Postback</th><th class="num">Clicks</th><th class="num">Conversions</th><th class="num">Revenue</th><th class="num">Payout</th><th class="num">Profit</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?><tr>
      <td class="mono small"><?= (int) $r['id'] ?></td>
      <td><div style="display:flex;gap:10px;align-items:center"><div class="avatar" style="width:30px;height:30px;flex-basis:30px;font-size:12px"><?= h(strtoupper(mb_substr($r['n'], 0, 1))) ?></div><div><span class="cell-title"><?= h($r['n']) ?></span><span class="small"><?= h($r['email']) ?><?= $r['traffic_source'] ? ', ' . h($r['traffic_source']) : '' ?></span></div></div></td>
      <td><?= (string) $r['status'] === '0' ? '<span class="pill off"><span class="dot"></span>Disabled</span>' : '<span class="pill live"><span class="dot"></span>Active</span>' ?></td>
      <td><?= $r['postback_url'] ? ($r['postback_status'] === 'off' ? '<span class="pill off">Off</span>' : '<span class="pill gads">Set</span>') : '<span class="small">None</span>' ?></td>
      <td class="num"><?= fmt_n($r['clicks']) ?></td><td class="num"><?= fmt_n($r['conv']) ?></td><td class="num"><?= money($r['rev']) ?></td><td class="num"><?= money($r['payout']) ?></td><td class="num"><b><?= money($r['rev'] - $r['payout']) ?></b></td>
      <td><div class="actions" style="flex-wrap:nowrap"><a class="btn ghost sm" href="<?= url('partners/publishers.php?edit=' . (int) $r['id']) ?>">Edit</a>
        <a class="btn ghost sm" href="<?= url('reports/performance.php?group=link&range=30d&pub=' . (int) $r['id']) ?>">Report</a>
        <form method="post" style="margin:0" data-confirm="Delete publisher <?= h($r['email']) ?>? Their login stops working."><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn danger sm">Delete</button></form></div></td>
    </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php ui_footer();
