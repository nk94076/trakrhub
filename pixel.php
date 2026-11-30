<?php
/**
 * Conversion pixel for the advertiser's thank-you page (same browser that clicked).
 *   Image:  <img src="https://app.adstrackio.com/pixel.php?campaign_id=12&txn_id=ORDER1&sale_amount=999" width="1" height="1">
 *   iFrame: <iframe src="https://app.adstrackio.com/pixel.php?campaign_id=12&type=iframe" width="1" height="1" frameborder="0"></iframe>
 * Matches the click through the cookie set on the tracking-link click.
 */
require __DIR__ . '/required/ui.php';
require __DIR__ . '/required/conversions.php';
ensure_tables();
$campId = (int) ($_GET['campaign_id'] ?? $_GET['offer_id'] ?? 0);
$clickId = (int) ($_COOKIE['atc_' . $campId] ?? 0);
$num = function ($k) { $v = $_GET[$k] ?? ''; return is_numeric($v) ? round((float) $v, 2) : null; };
$msg = 'No click cookie';
if ($campId && $clickId) {
    $own = db_one("SELECT id FROM click_logs WHERE id = ? AND campaign_id = ?", 'ii', [$clickId, $campId]);
    if ($own) {
        [, $msg, $convId] = record_conversion($clickId, ['payout' => $num('payout'), 'revenue' => $num('revenue') ?? $num('amount'),
            'sale_amount' => $num('sale_amount'), 'txn_id' => trim((string) ($_GET['txn_id'] ?? '')), 'goal' => $_GET['goal'] ?? null], 'pixel');
    } else $msg = 'Click does not match campaign';
}
pb_log('in', $convId ?? null, $campId ?: null, null, preg_replace('/\?.*/', '', (string) ($_SERVER['REQUEST_URI'] ?? '')) . '?campaign_id=' . $campId . ' (pixel)', 200, $msg);
header('Cache-Control: no-store');
if (($_GET['type'] ?? '') === 'iframe') { header('Content-Type: text/html; charset=utf-8'); echo '<!doctype html><title>ok</title>'; exit; }
header('Content-Type: image/gif');
echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
