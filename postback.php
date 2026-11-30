<?php
/**
 * Server-to-server conversion postback.
 *   https://app.adzvio.com/postback.php?token=YOUR_TOKEN&click_id={click_id}&payout={payout}&txn_id={txn_id}
 * Required: token, click_id. Optional: payout, revenue (or amount/sum), sale_amount, txn_id, status, currency, goal.
 * Answers plain text: OK, DUPLICATE, or an error with HTTP 4xx.
 */
require __DIR__ . '/required/ui.php';
require __DIR__ . '/required/conversions.php';
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
ensure_tables();

$self = (empty($_SERVER['HTTPS']) ? 'http' : 'https') . '://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '');
$done = function (int $code, string $msg, ?int $campId = null, ?int $convId = null) use ($self) {
    pb_log('in', $convId, $campId, null, preg_replace('/token=[a-f0-9]+/i', 'token=***', $self), $code, $msg);
    http_response_code($code); echo $msg, "\n"; exit;
};
$num = function ($k) { $v = $_REQUEST[$k] ?? ''; return is_numeric($v) ? round((float) $v, 2) : null; };

$token   = preg_replace('/[^a-f0-9]/', '', strtolower((string) ($_REQUEST['token'] ?? $_REQUEST['security_token'] ?? '')));
$clickId = decode_click_id((string) ($_REQUEST['click_id'] ?? $_REQUEST['clickid'] ?? $_REQUEST['sub1'] ?? ''));
if (strlen($token) !== 32) $done(401, 'Missing or invalid token');
$owner = db_one("SELECT pt.user_id, u.role FROM postback_tokens pt JOIN users u ON u.id = pt.user_id WHERE pt.token = ?", 's', [$token]);
if (!$owner) $done(401, 'Unknown token');
$method = 's2s';
$coupon = strtoupper(preg_replace('/[^A-Za-z0-9_\-]/', '', (string) ($_REQUEST['coupon'] ?? $_REQUEST['coupon_code'] ?? '')));
$gclidIn = trim((string) ($_REQUEST['gclid'] ?? ''));
if ($clickId <= 0 && $gclidIn !== '') {
    // Networks that only know the Google click ID (e.g. uid={gclid}) can send it back as gclid=
    $own = $owner['role'] === 'admin' ? '1=1' : 'c.user_id = ' . (int) $owner['user_id'];
    $cidReq = (int) ($_REQUEST['campaign_id'] ?? $_REQUEST['offer_id'] ?? 0);
    $hit = db_one("SELECT cl.id FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id WHERE $own AND cl.gclid = ?"
                . ($cidReq ? ' AND cl.campaign_id = ' . $cidReq : '') . " ORDER BY cl.id DESC LIMIT 1", 's', [substr($gclidIn, 0, 255)]);
    if (!$hit) $done(404, 'Unknown gclid');
    $clickId = (int) $hit['id'];
}
if ($clickId <= 0 && $coupon !== '') {
    // Coupon attribution: no click, so record one for the code's publisher, then the conversion.
    $cidReq = (int) ($_REQUEST['campaign_id'] ?? $_REQUEST['offer_id'] ?? 0);
    $own = $owner['role'] === 'admin' ? '1=1' : 'c.user_id = ' . (int) $owner['user_id'];
    $found = db_all("SELECT cp.*, c.user_id owner FROM coupons cp JOIN campaigns c ON c.id = cp.campaign_id WHERE $own AND cp.code = ?" . ($cidReq ? ' AND cp.campaign_id = ' . $cidReq : ''), 's', [$coupon]);
    if (!$found) $done(404, 'Unknown coupon');
    if (count($found) > 1) $done(400, 'Coupon is used in several campaigns; add campaign_id');
    $cp = $found[0];
    $today = date('Y-m-d');
    if ($cp['status'] !== 'active' || ($cp['starts_at'] && $today < $cp['starts_at']) || ($cp['ends_at'] && $today > $cp['ends_at'])) $done(410, 'Coupon is paused or expired', (int) $cp['campaign_id']);
    $txnIn = trim((string) ($_REQUEST['txn_id'] ?? $_REQUEST['transaction_id'] ?? $_REQUEST['order_id'] ?? ''));
    if ($txnIn !== '' && db_one("SELECT id FROM conversions WHERE campaign_id = ? AND txn_id = ?", 'is', [(int) $cp['campaign_id'], substr($txnIn, 0, 120)])) $done(200, 'DUPLICATE', (int) $cp['campaign_id']);
    $cols = table_columns('click_logs');
    $row = ['campaign_id' => (int) $cp['campaign_id'], 'user_id' => (int) $cp['owner'], 'ip_address' => '', 'user_agent' => 'coupon', 'referrer' => '', 'language' => '',
            'gclid' => '', 'timestamp' => date('Y-m-d H:i:s'), 'browser' => '', 'os' => '', 'device_type' => '', 'location' => '', 'is_bot' => 0, 'is_real' => 1,
            'pub_id' => $cp['pub_id'] !== null ? (int) $cp['pub_id'] : null, 'source' => 'coupon', 'p1' => $coupon, 'is_unique' => 1];
    $row = array_intersect_key($row, array_flip($cols));
    db_exec("INSERT INTO click_logs (`" . implode('`,`', array_keys($row)) . "`) VALUES (" . rtrim(str_repeat('?,', count($row)), ',') . ")",
            implode('', array_map(fn($v) => is_int($v) ? 'i' : 's', $row)), array_values($row));
    global $conn; $clickId = (int) $conn->insert_id;
    $method = 'coupon';
}
if ($clickId <= 0) $done(400, 'Missing or invalid click_id');
$click = db_one("SELECT cl.campaign_id, c.user_id FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id WHERE cl.id = ?", 'i', [$clickId]);
if (!$click) $done(404, 'Unknown click_id');
if ((int) $click['user_id'] !== (int) $owner['user_id'] && $owner['role'] !== 'admin') $done(403, 'This click belongs to another account', (int) $click['campaign_id']);

[$code, $msg, $convId] = record_conversion($clickId, [
    'payout' => $num('payout'), 'revenue' => $num('revenue') ?? $num('amount') ?? $num('sum'), 'sale_amount' => $num('sale_amount') ?? $num('sa'),
    'txn_id' => trim((string) ($_REQUEST['txn_id'] ?? $_REQUEST['transaction_id'] ?? $_REQUEST['order_id'] ?? '')),
    'status' => $_REQUEST['status'] ?? null, 'currency' => $_REQUEST['currency'] ?? null, 'goal' => $_REQUEST['goal'] ?? $_REQUEST['goal_value'] ?? null,
], $method);
$done($code, $msg, (int) $click['campaign_id'], $convId);
