<?php
/**
 * Smart link router: https://app.adstrackio.com/go.php?sl=TOKEN&pub_id=3&p1=...&source=...
 * Picks one eligible campaign (active, in date range, publisher allowed, country / device match,
 * caps not full) by weight, then hands over to click.php, so the visitor still gets ONE 302.
 * Nothing eligible -> smart link fallback URL -> account default fallback -> short message.
 * Google Ads transparent requests skip all of this and go straight to click.php.
 */
require_once __DIR__ . '/required/transparent.php';
if (is_transparent_request($_GET)) { require __DIR__ . '/click.php'; exit; }

require_once __DIR__ . '/required/config.php';
require_once __DIR__ . '/required/rules.php';

function sl_stop(int $code, string $msg): void
{
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo $msg;
    exit;
}
function sl_device(string $ua): string
{
    if (preg_match('/ipad|tablet/i', $ua)) return 'tablet';
    if (preg_match('/mobile|android|iphone/i', $ua)) return 'mobile';
    return 'desktop';
}
/** Visitor country (2 letters), only looked up when an offer needs it. */
function sl_country(string $ip): string
{
    if (!empty($_SERVER['HTTP_CF_IPCOUNTRY'])) return strtoupper(substr($_SERVER['HTTP_CF_IPCOUNTRY'], 0, 2));
    if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) return '';
    $key = 'slc_' . $ip;
    if (function_exists('apcu_fetch')) { $c = apcu_fetch($key, $ok); if ($ok) return (string) $c; }
    $ctx = stream_context_create(['http' => ['timeout' => 1.5]]);
    $cc = strtoupper(substr(trim((string) @file_get_contents('https://ipinfo.io/' . rawurlencode($ip) . '/country', false, $ctx)), 0, 2));
    if (function_exists('apcu_store')) apcu_store($key, $cc, 86400);
    return $cc;
}

if (!isset($conn) || !($conn instanceof mysqli) || $conn->connect_error) sl_stop(503, 'Tracking is temporarily unavailable.');
$tok = preg_replace('/[^A-Za-z0-9]/', '', (string) ($_GET['sl'] ?? ''));
$sl = $tok !== '' ? _rq("SELECT * FROM smart_links WHERE token = ?", 's', [$tok]) : null;
if (!$sl) sl_stop(404, 'This smart link does not exist.');

$pubId = (int) ($_GET['pub_id'] ?? 0);
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
$dev = sl_device($ua);
$now = date('Y-m-d H:i:s');
$pick = null;

if ($sl['status'] === 'active') {
    $offers = _rall("SELECT c.*, o.weight sl_weight, o.countries sl_countries, o.devices sl_devices FROM smart_link_offers o JOIN campaigns c ON c.id = o.campaign_id
                     WHERE o.smart_link_id = ? AND c.user_id = ?", 'ii', [(int) $sl['id'], (int) $sl['user_id']]);
    $pubOk = true;
    if ($pubId) {
        $pu = _rq("SELECT status FROM users WHERE id = ? AND role = 'publisher'", 'i', [$pubId]);
        $pubOk = $pu && (string) ($pu['status'] ?? '1') !== '0';
    }
    $country = null;
    $pool = [];
    foreach ($offers as $o) {
        if ($o['status'] !== 'active' || !$pubOk) continue;
        if ((!empty($o['start_at']) && $now < $o['start_at']) || (!empty($o['end_at']) && $now > $o['end_at'])) continue;
        if ($o['sl_devices'] !== 'all' && $o['sl_devices'] !== $dev) continue;
        $cs = array_filter(array_map('trim', explode(',', strtoupper((string) $o['sl_countries']))));
        if ($cs) {
            if ($country === null) $country = sl_country($ip);
            if ($country === '' || !in_array($country, $cs, true)) continue;
        }
        if ($pubId && ($o['visibility'] ?? 'public') !== 'public') {
            $acc = _rq("SELECT status FROM campaign_access WHERE campaign_id = ? AND pub_id = ?", 'ii', [(int) $o['id'], $pubId]);
            if (($acc['status'] ?? '') !== 'approved') continue;
        }
        if (cap_click_reason($o, $pubId)) continue;
        if ((int) $o['sl_weight'] > 0) $pool[] = $o;
    }
    if ($pool) {
        $total = array_sum(array_map(fn($o) => (int) $o['sl_weight'], $pool));
        $r = random_int(1, $total);
        foreach ($pool as $o) { $r -= (int) $o['sl_weight']; if ($r <= 0) { $pick = $o; break; } }
    }
}

if (!$pick) {
    $fb = trim((string) ($sl['fallback_url'] ?? ''));
    if ($fb === '') $fb = trim(account_settings((int) $sl['user_id'])['default_fallback'] ?? '');
    if (!preg_match('#^https://[^\s]+$#i', $fb)) sl_stop(404, 'No campaign is available for this link right now.');
    $fb = str_replace('{click_id}', '', strtr($fb, ['{pub_id}' => (string) $pubId, '{p1}' => rawurlencode((string) ($_GET['p1'] ?? '')),
        '{p2}' => rawurlencode((string) ($_GET['p2'] ?? '')), '{source}' => rawurlencode((string) ($_GET['source'] ?? ''))]));
    header('Cache-Control: no-store');
    header('Location: ' . $fb, true, 302);
    exit;
}

// Hand over to the normal click flow (logging, macros, click_id, fraud rules) with the chosen campaign.
$_GET['offer_id'] = (string) $pick['id'];
$_GET['aff_id'] = (string) $pick['user_id'];
unset($_GET['sl'], $_GET['campaign_id']);
$GLOBALS['SMART_LINK_ID'] = (int) $sl['id'];
require __DIR__ . '/click.php';
