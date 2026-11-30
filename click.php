<?php
/**
 * AdsTrackio click endpoint.
 *
 * Every click is logged and answered with ONE server-side HTTP 302.
 * No JavaScript, no pixels, no 200 pages, no device/OS/referrer tricks,
 * no "safe" alternate destinations.
 *
 *  - Google Ads / transparent clicks (force_transparent=true or
 *    redirection_url present): 302 to the validated redirection_url,
 *    plus AdsTrackio's own click_id only. Invalid target -> HTTP 400.
 *  - Plain tracking links: 302 to the campaign's destination URL, passing
 *    through incoming query parameters (minus blocked ones) + click_id.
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
    $redirectionUrl = validate_redirection_url($_GET[ADSTRACKIO_TRANSPARENCY_PARAM] ?? null);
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

$campaignId = (int) ($_GET['offer_id'] ?? 0);
$userId     = (int) ($_GET['aff_id'] ?? 0);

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
if ($isGoogleAdsClick) {
    $finalUrl = $redirectionUrl;          // no foreign parameters added
} else {
    if (($campaign['status'] ?? 'paused') !== 'active') {
        plainError(404, 'This tracking link is not active.');
    }
    $finalUrl = trim((string) $campaign['main_url']);
    if (!preg_match('#^https?://#i', $finalUrl) || preg_match('/[\x00-\x1F\x7F]/', $finalUrl)) {
        plainError(500, 'This tracking link has an invalid destination.');
    }
    $blocked = array_filter(array_map('trim', explode(',', (string) ($campaign['blocked_params'] ?? ''))));
    $internal = ['offer_id', 'aff_id', 'redirection_url', 'force_transparent', 'google_lpurl', 'click_id'];
    $pass = array_filter($_GET, fn($k) => !in_array($k, $internal, true) && !in_array($k, $blocked, true), ARRAY_FILTER_USE_KEY);
    if ($pass) {
        $finalUrl .= (parse_url($finalUrl, PHP_URL_QUERY) !== null ? '&' : '?') . http_build_query($pass);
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
$log = $conn->prepare("INSERT INTO click_logs (
    campaign_id, user_id, ip_address, user_agent, referrer, language,
    gclid, fbclid, utm_source, utm_medium, utm_campaign, utm_term, utm_content,
    session_id, click_id, campaign_code, custom_event, timestamp,
    browser, os, device_type, location, is_bot, is_real
) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
if ($log) {
    $log->bind_param("iissssssssssssssssssssii",
        $campaignId, $userId, $ip, $ua, $referrer, $language,
        $gclid, $fbclid, $us, $um, $uc, $ut, $uct, $sid, $cid, $ccode, $cev, $timestamp,
        $browser, $os, $device, $location, $isBot, $isReal);
    $log->execute();
    $insertedId = (int) $conn->insert_id;
    $log->close();
}

// 4. One server-side 302, then finish slow work after the visitor has left.
if ($insertedId) {
    // Plain links may place {click_id} anywhere in the destination (e.g. an affiliate sub-ID).
    if (!$isGoogleAdsClick && strpos($finalUrl, '{click_id}') !== false) {
        $finalUrl = str_replace('{click_id}', (string) $insertedId, $finalUrl);
    } else {
        $finalUrl = append_click_id($finalUrl, $insertedId);
    }
}
redirect302($finalUrl);
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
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
