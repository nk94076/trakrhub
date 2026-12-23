<?php
/**
 * Adzvio click endpoint.
 *
 * Every click is logged and answered with ONE server-side HTTP 302.
 * No JavaScript, no pixels, no 200 pages, no device/OS/referrer tricks,
 * no "safe" alternate destinations.
 *
 *  - Google Ads / transparent clicks (force_transparent=true or
 *    redirection_url present): 302 to the validated redirection_url,
 *    plus Adzvio's own click_id only. Invalid target -> HTTP 400.
 *  - Plain tracking links: 302 to the campaign's destination URL, passing
 *    through incoming query parameters (minus blocked ones) + click_id.
 *    Paused campaign: 302 to its preview URL, if one is set.
 */
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/required/transparent.php';

function redirect302(string $url): void
{
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer-when-downgrade');
    header('Location: ' . $url, true, 302);
}

function plainError(int $code, string $msg): void
{
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo $msg . "\n";
    exit;
}

// 1. Transparent mode is decided and validated before anything else.
$isGoogleAdsClick = is_transparent_request($_GET);
$redirectionUrl = null;
if ($isGoogleAdsClick) {
    $redirectionUrl = validate_redirection_url($_GET[ADZVIO_TRANSPARENCY_PARAM] ?? null);
    if ($redirectionUrl === null) {
        reject_transparent();
    }
    // Safety net: any later failure (DB down, missing table) still redirects.
    set_exception_handler(function ($e) use ($redirectionUrl) {
        error_log('click.php: ' . $e->getMessage());
        if (!headers_sent()) {
            redirect302($redirectionUrl);
        }
        exit;
    });
}

require_once __DIR__ . '/required/config.php';

$campaignId = (int) ($_GET['offer_id'] ?? $_GET['campaign_id'] ?? 0);
$userId     = (int) ($_GET['aff_id'] ?? 0);
$pubId      = (int) ($_GET['pub_id'] ?? 0);
$cut = fn($k) => substr(trim((string) ($_GET[$k] ?? '')), 0, 255);
$pv = ['p1' => $cut('p1'), 'p2' => $cut('p2'), 'p3' => $cut('p3'), 'p4' => $cut('p4'), 'p5' => $cut('p5'), 'source' => substr($cut('source'), 0, 150)];

$campaign = null;
if ($campaignId && $userId) {
    $stmt = $conn->prepare("SELECT * FROM campaigns WHERE id = ? AND user_id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("ii", $campaignId, $userId);
        $stmt->execute();
        $campaign = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
}

if (!$campaign) {
    if ($isGoogleAdsClick) {
        redirect302($redirectionUrl);   // every path stays transparent
        exit;
    }
    plainError(404, 'This tracking link does not exist.');
}

// 2. Destination
$rejectReason = null;
$slId = (int) ($GLOBALS['SMART_LINK_ID'] ?? 0) ?: null;   // set by go.php
$macros = ['{pub_id}' => (string) $pubId, '{publisher_id}' => (string) $pubId, '{campaign_id}' => (string) $campaignId,
    '{p1}' => rawurlencode($pv['p1']), '{p2}' => rawurlencode($pv['p2']), '{p3}' => rawurlencode($pv['p3']), '{p4}' => rawurlencode($pv['p4']),
    '{p5}' => rawurlencode($pv['p5']), '{source}' => rawurlencode($pv['source']), '{gclid}' => rawurlencode((string) ($_GET['gclid'] ?? $_GET['sub1'] ?? ''))];
if ($isGoogleAdsClick) {
    $finalUrl = $redirectionUrl;          // no foreign parameters added, no caps / fallback / fraud rules
} else {
    require_once __DIR__ . '/required/rules.php';
    $now = date('Y-m-d H:i:s');
    if (($campaign['status'] ?? 'paused') !== 'active') {
        $rejectReason = 'paused';
    } elseif ((!empty($campaign['start_at']) && $now < $campaign['start_at']) || (!empty($campaign['end_at']) && $now > $campaign['end_at'])) {
        $rejectReason = 'not_running';
    }
    if (!$rejectReason && $pubId) {
        $pubOk = false;
        $pst = $conn->prepare("SELECT u.status FROM users u WHERE u.id = ? AND u.role = 'publisher'");
        if ($pst) { $pst->bind_param('i', $pubId); $pst->execute(); $pu = $pst->get_result()->fetch_assoc(); $pst->close();
            $pubOk = $pu && (string) ($pu['status'] ?? '1') !== '0'; }
        if (!$pubOk) $rejectReason = 'unknown_pub';
        elseif (($campaign['visibility'] ?? 'public') !== 'public') {
            $ast = $conn->prepare("SELECT status FROM campaign_access WHERE campaign_id = ? AND pub_id = ?");
            $acc = null; if ($ast) { $ast->bind_param('ii', $campaignId, $pubId); $ast->execute(); $acc = $ast->get_result()->fetch_assoc(); $ast->close(); }
            if (($acc['status'] ?? '') !== 'approved') $rejectReason = 'not_approved';
        }
    }
    if (!$rejectReason) $rejectReason = fraud_click_reason($campaign, (string) ($_SERVER['REMOTE_ADDR'] ?? ''), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if (!$rejectReason) $rejectReason = cap_click_reason($campaign, $pubId);

    if ($rejectReason) {
        // Paused: send to the campaign's preview URL. Other rejections, or no preview URL: fallback URL, otherwise show the reason.
        $fb = ($campaign['status'] ?? '') === 'paused' ? preview_url_for($campaign) : '';
        if ($fb === '') $fb = fallback_url_for($campaign);
        if ($fb === '') {
            [$code, $msg] = reject_message($rejectReason);
            plainError($code, $msg);
        }
        $finalUrl = str_replace('{click_id}', '', strtr($fb, $macros));
    } else {
        $finalUrl = trim((string) $campaign['main_url']);
        if (!preg_match('#^https?://#i', $finalUrl) || preg_match('/[\x00-\x1F\x7F]/', $finalUrl)) {
            plainError(500, 'This tracking link has an invalid destination.');
        }
        $finalUrl = strtr($finalUrl, $macros);
        $blocked = array_filter(array_map('trim', explode(',', (string) ($campaign['blocked_params'] ?? ''))));
        $internal = ['offer_id', 'campaign_id', 'aff_id', 'pub_id', 'p1', 'p2', 'p3', 'p4', 'p5', 'source', 'redirection_url', 'force_transparent', 'google_lpurl', 'click_id', 'sl'];
        $pass = array_filter($_GET, fn($k) => !in_array($k, $internal, true) && !in_array($k, $blocked, true), ARRAY_FILTER_USE_KEY);
        if ($pass) {
            $finalUrl .= (parse_url($finalUrl, PHP_URL_QUERY) !== null ? '&' : '?') . http_build_query($pass);
        }
    }
}

// 3. Log the click
$ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
function detectOs(string $ua): string {
    foreach (['/android/i' => 'Android', '/iphone|ipad|ipod/i' => 'iPhone', '/windows nt/i' => 'Windows',
              '/macintosh|mac os x/i' => 'Mac OS', '/linux/i' => 'Linux'] as $re => $v) {
        if (preg_match($re, $ua)) return $v;
    }
    return 'Unknown';
}
function detectBrowser(string $ua): string {
    foreach (['/edg\//i' => 'Edge', '/opr\/|opera/i' => 'Opera', '/chrome|crios/i' => 'Chrome',
              '/firefox|fxios/i' => 'Firefox', '/safari/i' => 'Safari', '/msie|trident/i' => 'Internet Explorer'] as $re => $v) {
        if (preg_match($re, $ua)) return $v;
    }
    return 'Unknown';
}
function detectDevice(string $ua): string {
    if (preg_match('/ipad|tablet/i', $ua)) return 'Tablet';
    if (preg_match('/mobile|android|iphone/i', $ua)) return 'Mobile';
    return 'Desktop';
}
$param = fn($k) => (string) ($_GET[$k] ?? '');

$ip        = $_SERVER['REMOTE_ADDR'] ?? '';
$referrer  = $_SERVER['HTTP_REFERER'] ?? '';
$language  = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '';
$timestamp = date('Y-m-d H:i:s');
$gclid     = $param('sub1') !== '' ? $param('sub1') : $param('gclid');
$os        = detectOs($ua);
$browser   = detectBrowser($ua);
$device    = detectDevice($ua);
$isBot     = preg_match('/bot|crawl|slurp|spider|mediapartners|adsbot/i', $ua) ? 1 : 0;
$isReal    = $isBot ? 0 : 1;
$location  = '';
$fbclid = $param('fbclid'); $us = $param('utm_source'); $um = $param('utm_medium'); $uc = $param('utm_campaign');
$ut = $param('utm_term'); $uct = $param('utm_content'); $sid = $param('session_id'); $cid = $param('click_id');
$ccode = $param('campaign_code'); $cev = $param('custom_event');

$insertedId = 0;
// Unique click: same IP on the same campaign inside the campaign's unique-click window.
$isUnique = 1;
$hrs = max(1, (int) ($campaign['unique_click_hours'] ?? 168));
$uq = $conn->prepare("SELECT 1 FROM click_logs WHERE campaign_id = ? AND ip_address = ? AND timestamp >= ? LIMIT 1");
if ($uq) { $since = date('Y-m-d H:i:s', time() - $hrs * 3600); $uq->bind_param('iss', $campaignId, $ip, $since); $uq->execute(); $isUnique = $uq->get_result()->num_rows ? 0 : 1; $uq->close(); }
$pubNull = $pubId ?: null;
$log = $conn->prepare("INSERT INTO click_logs (
    campaign_id, user_id, ip_address, user_agent, referrer, language,
    gclid, fbclid, utm_source, utm_medium, utm_campaign, utm_term, utm_content,
    session_id, click_id, campaign_code, custom_event, timestamp,
    browser, os, device_type, location, is_bot, is_real,
    pub_id, source, p1, p2, p3, p4, p5, is_unique, reject_reason, smart_link_id
) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
if ($log) {
    $log->bind_param("iissssssssssssssssssssiiissssssisi",
        $campaignId, $userId, $ip, $ua, $referrer, $language,
        $gclid, $fbclid, $us, $um, $uc, $ut, $uct, $sid, $cid, $ccode, $cev, $timestamp,
        $browser, $os, $device, $location, $isBot, $isReal,
        $pubNull, $pv['source'], $pv['p1'], $pv['p2'], $pv['p3'], $pv['p4'], $pv['p5'], $isUnique, $rejectReason, $slId);
} else {
    // Database not upgraded yet: log without publisher columns.
    $log = $conn->prepare("INSERT INTO click_logs (
        campaign_id, user_id, ip_address, user_agent, referrer, language,
        gclid, fbclid, utm_source, utm_medium, utm_campaign, utm_term, utm_content,
        session_id, click_id, campaign_code, custom_event, timestamp,
        browser, os, device_type, location, is_bot, is_real
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    if ($log) $log->bind_param("iissssssssssssssssssssii",
        $campaignId, $userId, $ip, $ua, $referrer, $language,
        $gclid, $fbclid, $us, $um, $uc, $ut, $uct, $sid, $cid, $ccode, $cev, $timestamp,
        $browser, $os, $device, $location, $isBot, $isReal);
}
if ($log) {
    $log->execute();
    $insertedId = (int) $conn->insert_id;
    $log->close();
}
// Cookie for pixel conversions (advertiser thank-you page on our domain). Not for rejected / fallback clicks.
if ($insertedId && !$rejectReason) {
    setcookie('atc_' . $campaignId, (string) $insertedId, ['expires' => time() + 30 * 86400, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'None']);
}

// 4. One server-side 302, then finish slow work after the visitor has left.
if ($insertedId && !$rejectReason) {
    // {click_id} may sit anywhere in the destination (e.g. an affiliate sub-ID).
    if (strpos($finalUrl, '{click_id}') !== false) {
        $finalUrl = str_replace('{click_id}', encode_click_id($insertedId), $finalUrl);
    } else {
        $finalUrl = append_click_id($finalUrl, $insertedId);
    }
}
if ($isGoogleAdsClick) $finalUrl = str_replace('{click_id}', '', $finalUrl);   // click could not be logged
redirect302($finalUrl);
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
}
$br = google_braids($_GET);
if ($insertedId && ($br['gbraid'] !== '' || $br['wbraid'] !== '')) {
    $u = $conn->prepare("UPDATE click_logs SET gbraid = NULLIF(?, ''), wbraid = NULLIF(?, '') WHERE id = ?");
    if ($u) { $u->bind_param("ssi", $br['gbraid'], $br['wbraid'], $insertedId); $u->execute(); $u->close(); }
}
if ($insertedId && $ip !== '') {
    $ctx = stream_context_create(['http' => ['timeout' => 2]]);
    $geo = @json_decode((string) @file_get_contents('https://ipinfo.io/' . rawurlencode($ip) . '/json', false, $ctx));
    if ($geo && isset($geo->city)) {
        $loc = $geo->city . ', ' . ($geo->region ?? '') . ', ' . ($geo->country ?? '');
        $u = $conn->prepare("UPDATE click_logs SET location = ? WHERE id = ?");
        if ($u) { $u->bind_param("si", $loc, $insertedId); $u->execute(); $u->close(); }
    }
}
exit;
