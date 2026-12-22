<?php
require __DIR__ . '/../required/ui.php';
$me = require_login();
$uid = (int) $me['id'];
$type = ($_GET['type'] ?? $_POST['party_type'] ?? 'publisher') === 'advertiser' ? 'advertiser' : 'publisher';
$campOwner = owned_sql('c.user_id');
$INV_KEYS = ['inv_company' => '', 'inv_address' => '', 'inv_gstin' => '', 'inv_email' => '', 'inv_prefix' => 'ATK', 'inv_bank' => '', 'inv_terms' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if (($_POST['do'] ?? '') === 'company') {
        foreach ($INV_KEYS as $k => $d) {
            $v = trim((string) ($_POST[$k] ?? ''));
            if ($k === 'inv_prefix') $v = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $v)) ?: 'ATK';
            db_exec("INSERT INTO account_settings (user_id, k, v) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)", 'iss', [$uid, $k, $v]);
        }
        flash('Invoice details saved. They print on every new invoice.');
        redirect('invoices/?type=' . $type);
    }
    // Generate an invoice from approved conversions
    $party = (int) ($_POST['party_id'] ?? 0);
    $month = preg_match('/^\d{4}-\d{2}$/', (string) ($_POST['month'] ?? '')) ? $_POST['month'] : date('Y-m', strtotime('first day of last month'));
    $from = $month . '-01';
    $to = date('Y-m-t', strtotime($from));
    $tax = max(0, min(50, (float) ($_POST['tax_pct'] ?? 0)));
    $due = max(0, min(120, (int) ($_POST['due_days'] ?? 15)));
    if ($type === 'publisher') {
        $ok = db_one("SELECT id FROM users WHERE id = ? AND role = 'publisher' AND " . tenant_users_sql(), 'i', [$party]);
        $lines = db_all("SELECT c.campaign_name name, c.id cid, COUNT(*) qty, SUM(cv.pub_payout) amt FROM conversions cv JOIN campaigns c ON c.id = cv.campaign_id
                         WHERE $campOwner AND cv.pub_id = ? AND cv.status = 'approved' AND cv.created_at >= ? AND cv.created_at < ? + INTERVAL 1 DAY
                         GROUP BY c.id ORDER BY amt DESC", 'iss', [$party, $from, $to]);
    } else {
        $ok = db_one("SELECT id FROM advertisers WHERE id = ? AND " . advertisers_sql(), 'i', [$party]);
        $lines = db_all("SELECT c.campaign_name name, c.id cid, COUNT(*) qty, SUM(cv.revenue) amt FROM conversions cv JOIN campaigns c ON c.id = cv.campaign_id
                         WHERE $campOwner AND c.advertiser_id = ? AND cv.status = 'approved' AND cv.created_at >= ? AND cv.created_at < ? + INTERVAL 1 DAY
                         GROUP BY c.id ORDER BY amt DESC", 'iss', [$party, $from, $to]);
    }
    if (!$ok) { flash('Pick a ' . $type . '.', 'err'); redirect('invoices/?type=' . $type); }
    $lines = array_values(array_filter($lines, fn($l) => (float) $l['amt'] > 0));
    if (!$lines) { flash('No approved conversions with an amount for this ' . $type . ' in ' . date('F Y', strtotime($from)) . '.', 'err'); redirect('invoices/?type=' . $type); }
    $sub = round(array_sum(array_map(fn($l) => (float) $l['amt'], $lines)), 2);
    $taxAmt = round($sub * $tax / 100, 2);
    $s = account_settings($uid) + $INV_KEYS;
    $prefix = ($s['inv_prefix'] ?? '') ?: 'ATK';
    $seq = (int) (db_one("SELECT COUNT(*) n FROM invoices WHERE user_id = ? AND YEAR(created_at) = ?", 'ii', [$uid, (int) date('Y')])['n'] ?? 0) + 1;
    $num = $prefix . '-' . date('Y') . '-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    while (db_one("SELECT id FROM invoices WHERE number = ? AND user_id = ?", 'si', [$num, $uid])) { $seq++; $num = $prefix . '-' . date('Y') . '-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT); }
    db_exec("INSERT INTO invoices (user_id, party_type, party_id, number, period_from, period_to, currency, subtotal, tax_pct, tax, total, status, notes, issued_at, due_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 'INR', ?, ?, ?, ?, 'draft', ?, ?, ?, ?)", 'isisssddddssss',
            [$uid, $type, $party, $num, $from, $to, $sub, $tax, $taxAmt, $sub + $taxAmt, trim((string) ($_POST['notes'] ?? '')) ?: ($s['inv_terms'] ?? ''),
             date('Y-m-d'), date('Y-m-d', strtotime("+$due days")), date('Y-m-d H:i:s')]);
    global $conn; $iid = (int) $conn->insert_id;
    foreach ($lines as $l) {
        $q = (float) $l['qty']; $a = round((float) $l['amt'], 2);
        db_exec("INSERT INTO invoice_items (invoice_id, description, qty, rate, amount) VALUES (?, ?, ?, ?, ?)", 'isddd',
                [$iid, $l['name'] . ' (#' . $l['cid'] . ') - approved conversions, ' . date('M Y', strtotime($from)), $q, $q ? $a / $q : 0, $a]);
    }
    flash('Draft invoice ' . $num . ' created. Check it, then mark it as sent.');
    redirect('invoices/view.php?id=' . $iid);
}

$s = account_settings($uid) + $INV_KEYS;
$parties = $type === 'publisher'
    ? db_all("SELECT id, COALESCE(NULLIF(name,''), email) n FROM users WHERE role = 'publisher' AND " . tenant_users_sql() . " ORDER BY n")
    : db_all("SELECT id, name n FROM advertisers WHERE " . advertisers_sql() . " ORDER BY name");
$pmap = array_column($parties, 'n', 'id');
$rows = db_all("SELECT * FROM invoices WHERE party_type = ?" . ' AND ' . owned_sql('user_id') . " ORDER BY id DESC LIMIT 300", 's', [$type]);
$tot = ['draft' => 0, 'sent' => 0, 'paid' => 0];
foreach ($rows as $r) $tot[$r['status']] = ($tot[$r['status']] ?? 0) + (float) $r['total'];
$months = []; for ($i = 0; $i < 12; $i++) { $m = date('Y-m', strtotime("first day of -$i month")); $months[$m] = date('F Y', strtotime($m . '-01')); }
$def = date('Y-m', strtotime('first day of last month'));

$isPub = $type === 'publisher';
ui_header($isPub ? 'Publisher invoices' : 'Advertiser invoices', $isPub ? 'inv-pub' : 'inv-adv');
page_head($isPub ? 'Publisher invoices' : 'Advertiser invoices',
    $isPub ? 'Payout statements for what you owe each publisher, built from their approved conversions. Publishers see them in their panel once sent.'
           : 'Invoices for what each advertiser owes you, built from approved conversion revenue on their campaigns.',
    '<a class="btn ghost" href="' . url('invoices/?type=' . ($isPub ? 'advertiser' : 'publisher')) . '">' . ($isPub ? 'Advertiser invoices' : 'Publisher invoices') . '</a>');
?>
<div class="kpis">
  <div class="kpi"><div class="lbl">Draft</div><div class="val"><?= money($tot['draft']) ?></div><div class="foot">Not sent yet</div></div>
  <div class="kpi"><div class="lbl"><?= $isPub ? 'Sent, to pay' : 'Sent, unpaid' ?></div><div class="val"><?= money($tot['sent']) ?></div><div class="foot"><?= $isPub ? 'You still owe this' : 'Waiting for payment' ?></div></div>
  <div class="kpi"><div class="lbl">Paid</div><div class="val"><?= money($tot['paid']) ?></div><div class="foot">Last 300 invoices</div></div>
</div>
<section class="panel">
  <div class="panel-head"><div class="ph"><?= icon('plus') ?><div><h2>Create invoice</h2><p>Lines are added automatically, one per campaign, from approved conversions in the month.</p></div></div></div>
  <form method="post" class="panel-body"><?= csrf_field() ?><input type="hidden" name="party_type" value="<?= $type ?>">
    <div class="mini-form">
      <div class="f"><?= $isPub ? 'Publisher' : 'Advertiser' ?> *<select name="party_id" required><?php foreach ($parties as $p): ?><option value="<?= (int) $p['id'] ?>"><?= h($p['n']) ?> (#<?= (int) $p['id'] ?>)</option><?php endforeach; ?></select></div>
      <div class="f">Month<select name="month"><?php foreach ($months as $k => $l): ?><option value="<?= $k ?>" <?= $k === $def ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
      <div class="f">Tax %<input type="number" name="tax_pct" min="0" max="50" step="0.01" value="<?= $isPub ? 0 : 18 ?>"></div>
      <div class="f">Due in (days)<input type="number" name="due_days" min="0" max="120" value="15"></div>
      <div class="f">Notes<input type="text" name="notes" placeholder="Empty = your default terms"></div>
    </div>
    <div class="actions" style="margin-top:12px"><button class="btn"<?= $parties ? '' : ' disabled' ?>><?= icon('plus') ?>Create draft</button>
      <?php if (!$parties): ?><span class="small">Add <?= $isPub ? 'a publisher' : 'an advertiser' ?> first under Partners.</span><?php endif; ?></div>
  </form>
</section>
<section class="panel">
  <div class="panel-head"><div><h2>All <?= $isPub ? 'publisher' : 'advertiser' ?> invoices</h2></div></div>
  <?php if (!$rows): ?><div class="empty"><?= empty_art() ?><h3>No invoices yet</h3><p>Create the first one above. It starts as a draft you can check before sending.</p></div>
  <?php else: ?><div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>Number</th><th><?= $isPub ? 'Publisher' : 'Advertiser' ?></th><th>Period</th><th>Status</th><th class="num">Total</th><th>Due</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?><tr>
      <td class="mono"><a href="<?= url('invoices/view.php?id=' . (int) $r['id']) ?>"><?= h($r['number']) ?></a></td>
      <td><?= h($pmap[$r['party_id']] ?? '#' . $r['party_id']) ?></td>
      <td><?= h(date('M Y', strtotime($r['period_from']))) ?></td>
      <td><?= inv_status($r['status']) ?></td>
      <td class="num"><b><?= money($r['total']) ?></b></td>
      <td class="small"><?= $r['due_at'] ? h(date('d M Y', strtotime($r['due_at']))) : '-' ?><?= $r['status'] === 'sent' && $r['due_at'] && $r['due_at'] < date('Y-m-d') ? ' &middot; <b style="color:var(--bad)">Overdue</b>' : '' ?></td>
      <td><a class="btn ghost sm" href="<?= url('invoices/view.php?id=' . (int) $r['id']) ?>">Open</a></td>
    </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<details class="panel" <?= $s['inv_company'] === '' ? 'open' : '' ?>>
  <summary class="panel-head" style="cursor:pointer"><div class="ph"><?= icon('edit') ?><div><h2>Your company details</h2><p>Printed on every invoice. <?= $s['inv_company'] === '' ? '<b>Fill this in before sending invoices.</b>' : h($s['inv_company']) ?></p></div></div></summary>
  <form method="post" class="panel-body"><?= csrf_field() ?><input type="hidden" name="do" value="company">
    <div class="mini-form">
      <div class="f">Company name<input type="text" name="inv_company" value="<?= h($s['inv_company']) ?>" placeholder="<?= h(app_company()) ?>"></div>
      <div class="f">GSTIN<input type="text" name="inv_gstin" value="<?= h($s['inv_gstin']) ?>" placeholder="09ABCDE1234F1Z5"></div>
      <div class="f">Billing email<input type="email" name="inv_email" value="<?= h($s['inv_email']) ?>"></div>
      <div class="f">Invoice number prefix<input type="text" name="inv_prefix" value="<?= h($s['inv_prefix']) ?>" maxlength="8"></div>
    </div>
    <div class="mini-form" style="margin-top:12px;grid-template-columns:1fr 1fr">
      <div class="f">Address<textarea name="inv_address" rows="3"><?= h($s['inv_address']) ?></textarea></div>
      <div class="f">Bank / UPI details<textarea name="inv_bank" rows="3" placeholder="Bank, account name, IFSC, UPI ID"><?= h($s['inv_bank']) ?></textarea></div>
    </div>
    <div class="f" style="margin-top:12px">Default terms / notes<textarea name="inv_terms" rows="2" placeholder="Payment within 15 days. Late payments may pause traffic."><?= h($s['inv_terms']) ?></textarea></div>
    <div class="actions" style="margin-top:12px"><button class="btn">Save details</button></div>
  </form>
</details>
<?php ui_footer();
