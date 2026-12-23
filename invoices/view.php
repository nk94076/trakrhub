<?php
require __DIR__ . '/../required/ui.php';
if (!empty($_SESSION['user_id'])) ensure_tables();
$me = current_user();
if (!$me) redirect('a/login.php');
$isPubViewer = is_publisher();
if (!$isPubViewer) $me = require_login();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$inv = db_one("SELECT * FROM invoices WHERE id = ?", 'i', [$id]);
$canEdit = $inv && !$isPubViewer && db_one("SELECT id FROM invoices WHERE id = ? AND " . owned_sql('user_id', $me), 'i', [$id]) !== null;
$sharedView = $inv && !$isPubViewer && !$canEdit && db_one("SELECT id FROM invoices WHERE id = ? AND " . owned_sql('user_id'), 'i', [$id]) !== null; // shared by the owner: view only
$canSee = $inv && ($canEdit || $sharedView || ($isPubViewer && $inv['party_type'] === 'publisher' && (int) $inv['party_id'] === (int) $me['id'] && $inv['status'] !== 'draft'));
if (!$canSee) { http_response_code(404); exit('Invoice not found.'); }

function inv_recalc(int $id): void
{
    $inv = db_one("SELECT tax_pct FROM invoices WHERE id = ?", 'i', [$id]);
    $sub = (float) (db_one("SELECT COALESCE(SUM(amount),0) s FROM invoice_items WHERE invoice_id = ?", 'i', [$id])['s'] ?? 0);
    $tax = round($sub * (float) $inv['tax_pct'] / 100, 2);
    db_exec("UPDATE invoices SET subtotal = ?, tax = ?, total = ? WHERE id = ?", 'dddi', [$sub, $tax, $sub + $tax, $id]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if (!$canEdit) { http_response_code(403); exit('Not allowed.'); }
    $do = $_POST['do'] ?? '';
    $draft = $inv['status'] === 'draft';
    if ($do === 'status' && in_array($_POST['status'] ?? '', ['draft', 'sent', 'paid'], true)) {
        $st = $_POST['status'];
        db_exec("UPDATE invoices SET status = ?, paid_at = ? WHERE id = ?", 'ssi', [$st, $st === 'paid' ? date('Y-m-d H:i:s') : null, $id]);
        flash(['draft' => 'Back to draft. You can edit it again.', 'sent' => 'Marked as sent.' . ($inv['party_type'] === 'publisher' ? ' The publisher can now see it in their panel.' : ''), 'paid' => 'Marked as paid.'][$st]);
    } elseif ($do === 'delete') {
        db_exec("DELETE FROM invoice_items WHERE invoice_id = ?", 'i', [$id]);
        db_exec("DELETE FROM invoices WHERE id = ?", 'i', [$id]);
        flash('Invoice ' . $inv['number'] . ' deleted.');
        redirect('invoices/?type=' . $inv['party_type']);
    } elseif ($draft && $do === 'add_line') {
        $desc = trim((string) ($_POST['description'] ?? ''));
        $amt = round((float) ($_POST['amount'] ?? 0), 2);
        if ($desc === '' || $amt == 0.0) flash('Enter a description and a non-zero amount (use minus for a deduction).', 'err');
        else { db_exec("INSERT INTO invoice_items (invoice_id, description, qty, rate, amount) VALUES (?, ?, 1, ?, ?)", 'isdd', [$id, substr($desc, 0, 255), $amt, $amt]); inv_recalc($id); flash('Line added.'); }
    } elseif ($draft && $do === 'remove_line') {
        db_exec("DELETE FROM invoice_items WHERE id = ? AND invoice_id = ?", 'ii', [(int) ($_POST['item'] ?? 0), $id]); inv_recalc($id); flash('Line removed.');
    } elseif ($draft && $do === 'details') {
        db_exec("UPDATE invoices SET tax_pct = ?, notes = ?, due_at = ? WHERE id = ?", 'dssi',
                [max(0, min(50, (float) ($_POST['tax_pct'] ?? 0))), trim((string) ($_POST['notes'] ?? '')), preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['due_at'] ?? '')) ? $_POST['due_at'] : $inv['due_at'], $id]);
        inv_recalc($id); flash('Invoice updated.');
    }
    redirect('invoices/view.php?id=' . $id);
}

$items = db_all("SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY id", 'i', [$id]);
$co = account_settings((int) $inv['user_id']);
if ($inv['party_type'] === 'publisher') {
    $party = db_one("SELECT u.*, COALESCE(NULLIF(u.name,''), u.email) n FROM users u WHERE u.id = ?", 'i', [(int) $inv['party_id']]) ?? [];
    $partyLines = array_filter([$party['n'] ?? '', $party['company'] ?? '', $party['email'] ?? '']);
} else {
    $party = db_one("SELECT *, name n FROM advertisers WHERE id = ?", 'i', [(int) $inv['party_id']]) ?? [];
    $partyLines = array_filter([$party['n'] ?? '', $party['company'] ?? '', $party['email'] ?? '', $party['website'] ?? '']);
}
$isPubInv = $inv['party_type'] === 'publisher';
$title = $isPubInv ? 'Payout statement' : 'Invoice';
$coLines = array_filter([$co['inv_company'] ?? '', $co['inv_address'] ?? '', !empty($co['inv_gstin']) ? 'GSTIN: ' . $co['inv_gstin'] : '', $co['inv_email'] ?? '']);
$rs = fn($v) => '&#8377;' . number_format((float) $v, 2);

ui_header($title . ' ' . $inv['number'], $isPubViewer ? 'pinv' : ($isPubInv ? 'inv-pub' : 'inv-adv'));
?>
<div class="no-print">
<?php page_head($title . ' ' . $inv['number'],
    ($isPubViewer ? '<a href="' . url('pub/invoices.php') . '">My invoices</a>' : '<a href="' . url('invoices/?type=' . $inv['party_type']) . '">' . ($isPubInv ? 'Publisher' : 'Advertiser') . ' invoices</a>') . ' / ' . inv_status($inv['status']),
    '<button class="btn" type="button" onclick="window.print()">' . icon('copy') . 'Print / Save as PDF</button>'); ?>
<?php if ($canEdit): ?>
<section class="panel"><div class="panel-body actions" style="justify-content:space-between">
  <div class="actions">
    <?php foreach (['draft' => 'Back to draft', 'sent' => 'Mark as sent', 'paid' => 'Mark as paid'] as $k => $l): if ($k === $inv['status']) continue; ?>
      <form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="do" value="status"><input type="hidden" name="status" value="<?= $k ?>"><button class="btn <?= $k === 'draft' ? 'ghost' : '' ?> sm"><?= $l ?></button></form>
    <?php endforeach; ?>
  </div>
  <form method="post" style="margin:0" data-confirm="Delete invoice <?= h($inv['number']) ?>?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="do" value="delete"><button class="btn danger sm">Delete</button></form>
</div></section>
<?php endif; ?>
</div>

<div class="inv-sheet">
  <div class="inv-top">
    <div><h1><?= $title ?></h1><div style="font-size:13.5px;line-height:1.55"><b><?= h($co['inv_company'] ?? '') ?: 'Your company name' ?></b><br><?= nl2br(h(implode("\n", array_slice($coLines, 1)))) ?></div></div>
    <div class="inv-meta">
      <span>Number</span><b><?= h($inv['number']) ?></b>
      <span>Date</span><b><?= h(date('d M Y', strtotime($inv['issued_at']))) ?></b>
      <span>Period</span><b><?= h(date('d M', strtotime($inv['period_from']))) ?> – <?= h(date('d M Y', strtotime($inv['period_to']))) ?></b>
      <?php if ($inv['due_at']): ?><span><?= $isPubInv ? 'Pay by' : 'Due' ?></span><b><?= h(date('d M Y', strtotime($inv['due_at']))) ?></b><?php endif; ?>
      <span>Status</span><b><?= h(ucfirst($inv['status'])) ?></b>
    </div>
  </div>
  <div class="inv-parties">
    <div><b><?= $isPubInv ? 'PAYEE (PUBLISHER)' : 'BILL TO' ?></b><?= nl2br(h(implode("\n", $partyLines))) ?></div>
    <div><b><?= $isPubInv ? 'PAID BY' : 'PAY TO' ?></b><?= nl2br(h(trim(($co['inv_company'] ?? '') . "\n" . ($isPubInv ? '' : ($co['inv_bank'] ?? ''))))) ?: '-' ?></div>
  </div>
  <table class="inv-table">
    <thead><tr><th>Description</th><th class="num">Qty</th><th class="num">Rate</th><th class="num">Amount</th><?php if ($canEdit && $inv['status'] === 'draft'): ?><th class="no-print"></th><?php endif; ?></tr></thead>
    <tbody><?php foreach ($items as $it): ?><tr>
      <td><?= h($it['description']) ?></td><td class="num"><?= rtrim(rtrim(number_format((float) $it['qty'], 2), '0'), '.') ?></td><td class="num"><?= $rs($it['rate']) ?></td><td class="num"><?= $rs($it['amount']) ?></td>
      <?php if ($canEdit && $inv['status'] === 'draft'): ?><td class="no-print"><form method="post" style="margin:0"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="do" value="remove_line"><input type="hidden" name="item" value="<?= (int) $it['id'] ?>"><button class="btn ghost sm" title="Remove line">×</button></form></td><?php endif; ?>
    </tr><?php endforeach; ?></tbody>
  </table>
  <div class="inv-tot">
    <div><span>Subtotal</span><span><?= $rs($inv['subtotal']) ?></span></div>
    <?php if ((float) $inv['tax_pct'] > 0): ?><div><span>Tax (<?= rtrim(rtrim(number_format((float) $inv['tax_pct'], 2), '0'), '.') ?>%)</span><span><?= $rs($inv['tax']) ?></span></div><?php endif; ?>
    <div class="grand"><span>Total</span><span><?= $rs($inv['total']) ?></span></div>
  </div>
  <?php if (trim((string) $inv['notes']) !== ''): ?><div class="inv-notes"><?= h($inv['notes']) ?></div><?php endif; ?>
</div>

<?php if ($canEdit && $inv['status'] === 'draft'): ?>
<div class="grid2 no-print" style="margin-top:22px">
<section class="panel">
  <div class="panel-head"><div><h2>Add a line</h2><p>Bonus, adjustment or deduction (use a minus amount).</p></div></div>
  <form method="post" class="panel-body"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="do" value="add_line">
    <div class="mini-form" style="grid-template-columns:2fr 1fr"><div class="f">Description<input type="text" name="description" placeholder="Performance bonus"></div><div class="f">Amount (₹)<input type="number" name="amount" step="0.01"></div></div>
    <div class="actions" style="margin-top:12px"><button class="btn sm"><?= icon('plus') ?>Add line</button></div>
  </form>
</section>
<section class="panel">
  <div class="panel-head"><div><h2>Details</h2></div></div>
  <form method="post" class="panel-body"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="do" value="details">
    <div class="mini-form" style="grid-template-columns:1fr 1fr"><div class="f">Tax %<input type="number" name="tax_pct" min="0" max="50" step="0.01" value="<?= h($inv['tax_pct']) ?>"></div><div class="f">Due date<input type="date" name="due_at" value="<?= h($inv['due_at']) ?>"></div></div>
    <div class="f" style="margin-top:12px">Notes<textarea name="notes" rows="2"><?= h($inv['notes']) ?></textarea></div>
    <div class="actions" style="margin-top:12px"><button class="btn sm">Save</button></div>
  </form>
</section>
</div>
<?php endif; ?>
<?php ui_footer();
