<?php
/**
 * Server-to-server conversion postback.
 *
 *   https://app.adstrackio.com/postback.php?token=YOUR_TOKEN&click_id={click_id}&payout={payout}&txn_id={txn_id}
 *
 * Params: token (required), click_id (required, the AdsTrackio click_id we appended to the landing URL),
 *         payout / revenue / amount (optional numbers), sale_amount, txn_id, status (approved|pending|rejected), currency.
 * Answers plain text: "OK", "DUPLICATE", or an error with HTTP 4xx.
 */
ini_set('display_errors', '0');
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
require __DIR__ . '/required/ui.php';
ensure_tables();

function pb_fail(int $code, string $msg): void { http_response_code($code); echo $msg, "\n"; exit; }
$num = function ($k) { $v = $_REQUEST[$k] ?? ''; return is_numeric($v) ? round((float) $v, 2) : null; };

$token   = preg_replace('/[^a-f0-9]/', '', strtolower((string) ($_REQUEST['token'] ?? '')));
$clickId = (int) preg_replace('/\D/', '', (string) ($_REQUEST['click_id'] ?? $_REQUEST['clickid'] ?? $_REQUEST['sub1'] ?? ''));
if (strlen($token) !== 32) pb_fail(401, 'Missing or invalid token');
if ($clickId <= 0) pb_fail(400, 'Missing click_id');

$owner = db_one("SELECT user_id FROM postback_tokens WHERE token = ?", 's', [$token]);
if (!$owner) pb_fail(401, 'Unknown token');

$click = db_one("SELECT cl.id, cl.campaign_id, c.user_id FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id WHERE cl.id = ?", 'i', [$clickId]);
if (!$click) pb_fail(404, 'Unknown click_id');
$ownerUser = db_one("SELECT role FROM users WHERE id = ?", 'i', [(int) $owner['user_id']]);
if ((int) $click['user_id'] !== (int) $owner['user_id'] && ($ownerUser['role'] ?? '') !== 'admin') pb_fail(403, 'This click belongs to another account');

$payout  = $num('payout');
$revenue = $num('revenue') ?? $num('amount') ?? $num('sum');
if ($revenue === null) $revenue = $payout ?? 0.0;
if ($payout === null) $payout = 0.0;
$sale    = $num('sale_amount') ?? 0.0;
$status  = in_array($_REQUEST['status'] ?? '', ['approved', 'pending', 'rejected'], true) ? $_REQUEST['status'] : 'approved';
$txn     = substr(trim((string) ($_REQUEST['txn_id'] ?? $_REQUEST['transaction_id'] ?? $_REQUEST['order_id'] ?? '')), 0, 120);
$txn     = $txn === '' ? null : $txn;
$cur     = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string) ($_REQUEST['currency'] ?? 'INR')), 0, 8)) ?: 'INR';
$ip      = $_SERVER['REMOTE_ADDR'] ?? '';

if ($txn !== null && db_one("SELECT id FROM conversions WHERE campaign_id = ? AND txn_id = ?", 'is', [(int) $click['campaign_id'], $txn])) {
    echo "DUPLICATE\n"; exit;
}
$ok = db_exec("INSERT INTO conversions (click_log_id, campaign_id, user_id, payout, revenue, sale_amount, currency, txn_id, status, ip, created_at)
               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", 'iiidddsssss',
              [(int) $click['id'], (int) $click['campaign_id'], (int) $click['user_id'], $payout, $revenue, $sale, $cur, $txn, $status, $ip, date('Y-m-d H:i:s')]);
echo $ok ? "OK\n" : "ERROR\n";
