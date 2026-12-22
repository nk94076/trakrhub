<?php
require __DIR__ . '/required/ui.php';
$me = require_login();
$uid = (int) $me['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    require_admin();
    $do = $_POST['do'] ?? '';
    if ($do === 'plans' && is_owner()) {
        $plans = [];
        foreach ((array) ($_POST['plans'] ?? []) as $k => $p) {
            $k = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $k));
            if ($k === '' || trim((string) ($p['name'] ?? '')) === '') continue;
            $plans[$k] = ['name' => substr(trim($p['name']), 0, 40), 'price' => max(0, (float) ($p['price'] ?? 0)), 'clicks' => max(0, (int) ($p['clicks'] ?? 0)),
                          'features' => substr(trim((string) ($p['features'] ?? '')), 0, 500)];
        }
        if ($plans) db_exec("INSERT INTO account_settings (user_id, k, v) VALUES (0, 'plans', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)", 's', [json_encode($plans)]);
        $c = trim((string) ($_POST['upgrade_contact'] ?? ''));
        if ($c === '' || preg_match('#^(https://|mailto:)\S+$#i', $c)) db_exec("INSERT INTO account_settings (user_id, k, v) VALUES (0, 'upgrade_contact', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)", 's', [$c]);
        flash('Plans saved.');
    } elseif ($do === 'assign') {
        $plans = billing_plans();
        $plan = array_key_exists($_POST['plan'] ?? '', $plans) ? $_POST['plan'] : 'free';
        $until = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['plan_until'] ?? '')) ? $_POST['plan_until'] : null;
        $t = db_one("SELECT id, email, role, tenant_id FROM users WHERE id = ?", 'i', [(int) ($_POST['user_id'] ?? 0)]);
        if (!$t || !(is_owner() || can_manage_user($t))) { flash('You can\'t change this account\'s plan.', 'err'); redirect('billing.php'); }
        db_exec("UPDATE users SET plan = ?, plan_until = ? WHERE id = ?", 'ssi', [$plan, $until, (int) ($_POST['user_id'] ?? 0)]);
        unset($_SESSION['usage_cache']);
        flash('Plan updated.');
    }
    redirect('billing.php');
}

$plans = billing_plans();
$planKey = billing_plan_key($me);
$plan = $plans[$planKey] ?? reset($plans);
$used = billing_usage($uid, true);
$limit = (int) $plan['clicks'];
$pct = $limit > 0 ? min(100, $used / $limit * 100) : 0;
$contact = (string) (db_one("SELECT v FROM account_settings WHERE user_id = 0 AND k = 'upgrade_contact'")['v'] ?? '');
$daysLeft = (int) date('t') - (int) date('j') + 1;

ui_header('Billing', 'billing');
page_head('Billing', 'Your ' . app_brand() . ' plan and how many clicks you have used this month. Usage resets on the 1st.');
?>
<section class="panel">
  <div class="panel-head"><div class="ph"><?= icon('chart') ?><div><h2><?= h($plan['name']) ?> plan</h2><p><?= $plan['price'] > 0 ? '&#8377;' . number_format($plan['price']) . ' per month' : 'Free' ?><?= !empty($me['plan_until']) ? ' &middot; valid until ' . h(date('d M Y', strtotime($me['plan_until']))) : '' ?></p></div></div></div>
  <div class="panel-body">
    <div style="display:flex;justify-content:space-between;align-items:baseline;margin-bottom:8px"><b style="font-size:22px"><?= fmt_n($used) ?> <span class="small">of <?= $limit ? fmt_n($limit) : 'unlimited' ?> clicks</span></b><span class="small"><?= $daysLeft ?> day<?= $daysLeft === 1 ? '' : 's' ?> left this month</span></div>
    <div class="usage <?= $pct >= 100 ? 'full' : ($pct >= 80 ? 'warn' : '') ?>"><i style="width:<?= round($pct, 1) ?>%"></i></div>
    <p class="small" style="margin:10px 0 0"><?= $pct >= 100 ? 'You have used all clicks in your plan. Tracking keeps working so your ads are not affected, but please upgrade.' : ($pct >= 80 ? 'You are close to your monthly limit.' : 'Counted: clicks on your campaigns this month, excluding blocked ones.') ?></p>
  </div>
</section>
<section class="panel">
  <div class="panel-head"><div><h2>Plans</h2></div></div>
  <div class="panel-body"><div class="plan-grid">
    <?php foreach ($plans as $k => $p): $cur = $k === $planKey; ?>
      <div class="plan <?= $cur ? 'cur' : '' ?>"><h3><?= h($p['name']) ?></h3>
        <div class="price"><?= $p['price'] > 0 ? '&#8377;' . number_format($p['price']) . '<small> /month</small>' : 'Free' ?></div>
        <ul><li><?= $p['clicks'] ? fmt_n($p['clicks']) . ' clicks per month' : 'Unlimited clicks' ?></li><?php foreach (array_filter(array_map('trim', explode("\n", (string) $p['features']))) as $f): ?><li><?= h($f) ?></li><?php endforeach; ?></ul>
        <?php if ($cur): ?><span class="btn ghost" style="pointer-events:none">Current plan</span>
        <?php elseif ($contact !== ''): ?><a class="btn" href="<?= h($contact . (strpos($contact, 'wa.me') !== false ? (strpos($contact, '?') === false ? '?' : '&') . 'text=' . rawurlencode('Hi, I want the ' . $p['name'] . '' . ' plan on ' . app_brand() . '. Account: ' . ($me['email'] ?? '')) : '')) ?>" target="_blank" rel="noopener">Choose <?= h($p['name']) ?></a>
        <?php else: ?><span class="small">Contact your admin to change plan.</span><?php endif; ?></div>
    <?php endforeach; ?>
  </div></div>
</section>
<?php if (is_admin()):
    $members = db_all("SELECT id, COALESCE(NULLIF(name,''), email) n, email, role, plan, plan_until FROM users WHERE role <> 'publisher' AND " . tenant_users_sql('', $me) . " ORDER BY id"); ?>
<section class="panel">
  <div class="panel-head"><div><h2>Members and plans</h2><p>Admin only. Set each customer's plan after they pay.</p></div></div>
  <div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>Member</th><th class="num">Clicks this month</th><th>Plan</th><th>Valid until</th><th></th></tr></thead>
    <tbody><?php foreach ($members as $m): $u = billing_usage((int) $m['id']); $lim = (int) ($plans[billing_plan_key($m)]['clicks'] ?? 0); ?><tr>
      <td><span class="cell-title"><?= h($m['n']) ?></span><span class="small"><?= h($m['email']) ?> &middot; <?= h($m['role']) ?></span></td>
      <td class="num"><?= fmt_n($u) ?><?= $lim ? ' <span class="small">/ ' . fmt_n($lim) . '</span>' : '' ?><?= $lim && $u >= $lim ? ' <b style="color:var(--bad)">over</b>' : '' ?></td>
      <td colspan="3"><form method="post" class="actions" style="margin:0;flex-wrap:nowrap"><?= csrf_field() ?><input type="hidden" name="do" value="assign"><input type="hidden" name="user_id" value="<?= (int) $m['id'] ?>">
        <select name="plan" style="width:150px"><?php foreach ($plans as $k => $p): ?><option value="<?= $k ?>" <?= billing_plan_key($m) === $k ? 'selected' : '' ?>><?= h($p['name']) ?></option><?php endforeach; ?></select>
        <input type="date" name="plan_until" value="<?= h($m['plan_until'] ?? '') ?>" style="width:160px"><button class="btn ghost sm">Save</button></form></td>
    </tr><?php endforeach; ?></tbody></table></div>
</section>
<?php if (is_owner()): ?><details class="panel">
  <summary class="panel-head" style="cursor:pointer"><div class="ph"><?= icon('edit') ?><div><h2>Edit plans and prices</h2><p>Owner only. Prices are in ₹ per month. 0 clicks = unlimited.</p></div></div></summary>
  <form method="post" class="panel-body"><?= csrf_field() ?><input type="hidden" name="do" value="plans">
    <?php foreach ($plans as $k => $p): ?><div class="mini-form" style="margin-bottom:12px;grid-template-columns:1fr 1fr 1fr 2fr">
      <div class="f">Plan name<input type="text" name="plans[<?= h($k) ?>][name]" value="<?= h($p['name']) ?>"></div>
      <div class="f">Price ₹/month<input type="number" name="plans[<?= h($k) ?>][price]" min="0" value="<?= h($p['price']) ?>"></div>
      <div class="f">Clicks / month<input type="number" name="plans[<?= h($k) ?>][clicks]" min="0" value="<?= h($p['clicks']) ?>"></div>
      <div class="f">Features (one per line)<textarea name="plans[<?= h($k) ?>][features]" rows="2"><?= h($p['features']) ?></textarea></div>
    </div><?php endforeach; ?>
    <div class="f">Upgrade link<input type="text" name="upgrade_contact" value="<?= h($contact) ?>" placeholder="https://wa.me/91XXXXXXXXXX or mailto:billing@adzvio.com or a Razorpay payment page"></div>
    <div class="actions" style="margin-top:12px"><button class="btn">Save plans</button></div>
  </form>
</details><?php endif; ?>
<?php endif;
ui_footer();
