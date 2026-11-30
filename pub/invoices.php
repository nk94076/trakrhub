<?php
require __DIR__ . '/../required/ui.php';
$me = require_publisher();
ensure_tables();
$rows = db_all("SELECT * FROM invoices WHERE party_type = 'publisher' AND party_id = ? AND status <> 'draft' ORDER BY id DESC", 'i', [(int) $me['id']]);
$due = 0.0; $paid = 0.0;
foreach ($rows as $r) { if ($r['status'] === 'paid') $paid += (float) $r['total']; else $due += (float) $r['total']; }
ui_header('Invoices', 'pinv');
page_head('Invoices', 'Payout statements from your network. Each one lists your approved conversions for the month.');
?>
<div class="kpis">
  <div class="kpi"><div class="lbl">To be paid</div><div class="val"><?= money($due) ?></div><div class="foot">Sent, not paid yet</div></div>
  <div class="kpi"><div class="lbl">Paid</div><div class="val"><?= money($paid) ?></div><div class="foot">All time</div></div>
</div>
<section class="panel">
  <div class="panel-head"><div><h2>Your statements</h2></div></div>
  <?php if (!$rows): ?><div class="empty"><?= empty_art() ?><h3>No statements yet</h3><p>Your network creates these at the end of each month. You will see them here.</p></div>
  <?php else: ?><div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>Number</th><th>Period</th><th>Status</th><th class="num">Amount</th><th>Pay by</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?><tr>
      <td class="mono"><?= h($r['number']) ?></td><td><?= h(date('F Y', strtotime($r['period_from']))) ?></td><td><?= inv_status($r['status']) ?></td>
      <td class="num"><b><?= money($r['total']) ?></b></td><td class="small"><?= $r['due_at'] ? h(date('d M Y', strtotime($r['due_at']))) : '-' ?></td>
      <td><a class="btn ghost sm" href="<?= url('invoices/view.php?id=' . (int) $r['id']) ?>">Open</a></td>
    </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php ui_footer();
