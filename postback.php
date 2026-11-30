<?php
/**
 * Server-to-server conversion postback.
 *   https://app.adstrackio.com/postback.php?token=YOUR_TOKEN&click_id={click_id}&payout={payout}&txn_id={txn_id}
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
$clickId = (int) preg_replace('/\D/', '', (string) ($_REQUEST['click_id'] ?? $_REQUEST['clickid'] ?? $_REQUEST['sub1'] ?? ''));
if (strlen($token) !== 32) $done(401, 'Missing or invalid token');
if ($clickId <= 0) $done(400, 'Missing click_id');
$owner = db_one("SELECT pt.user_id, u.role FROM postback_tokens pt JOIN users u ON u.id = pt.user_id WHERE pt.token = ?", 's', [$token]);
if (!$owner) $done(401, 'Unknown token');
$click = db_one("SELECT cl.campaign_id, c.user_id FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id WHERE cl.id = ?", 'i', [$clickId]);
if (!$click) $done(404, 'Unknown click_id');
if ((int) $click['user_id'] !== (int) $owner['user_id'] && $owner['role'] !== 'admin') $done(403, 'This click belongs to another account', (int) $click['campaign_id']);

[$code, $msg, $convId] = record_conversion($clickId, [
    'payout' => $num('payout'), 'revenue' => $num('revenue') ?? $num('amount') ?? $num('sum'), 'sale_amount' => $num('sale_amount') ?? $num('sa'),
    'txn_id' => trim((string) ($_REQUEST['txn_id'] ?? $_REQUEST['transaction_id'] ?? $_REQUEST['order_id'] ?? '')),
    'status' => $_REQUEST['status'] ?? null, 'currency' => $_REQUEST['currency'] ?? null, 'goal' => $_REQUEST['goal'] ?? $_REQUEST['goal_value'] ?? null,
], 's2s');
$done($code, $msg, (int) $click['campaign_id'], $convId);
