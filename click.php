<?php
// Never print errors on the click endpoint: any output before header()
// breaks the 302 redirect. Errors go to the server log instead.
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/required/transparent.php';

// Transparent (Google Ads) mode is decided and validated BEFORE anything
// else, so an invalid target always fails closed with HTTP 400.
$isGoogleAdsClick = is_transparent_request($_GET);
$redirectionUrl = null;
if ($isGoogleAdsClick) {
    $redirectionUrl = validate_redirection_url($_GET[ADSTRACKIO_TRANSPARENCY_PARAM] ?? null);
    if ($redirectionUrl === null) {
        reject_transparent();
    }
}

// Safety net: if anything fails later (DB down, missing table, PHP error),
// a valid transparent click still gets its 302 to redirection_url.
if ($isGoogleAdsClick) {
    set_exception_handler(function ($e) use ($redirectionUrl) {
        error_log('click.php: ' . $e->getMessage());
        if (!headers_sent()) {
            header('Cache-Control: no-store');
            header('Location: ' . $redirectionUrl, true, 302);
        }
        exit;
    });
}

// DB connection
require_once __DIR__ . '/required/config.php';

// Get offer & affiliate IDs
$campaignId = isset($_GET['offer_id']) ? (int) $_GET['offer_id'] : 0;
$userId = isset($_GET['aff_id']) ? (int) $_GET['aff_id'] : 0;

// A transparent click must still go to redirection_url even if the
// campaign IDs are missing/unknown (every path stays transparent).
function transparentPassThrough($url) {
    header('Cache-Control: no-store');
    header('Location: ' . $url, true, 302);
    exit;
}

if (!$campaignId || !$userId) {
    if ($isGoogleAdsClick) transparentPassThrough($redirectionUrl);
    die("Missing or invalid parameters");
}

// Fetch campaign details
$stmt = $conn->prepare("SELECT * FROM campaigns WHERE id = ? AND user_id = ? LIMIT 1");
$stmt->bind_param("ii", $campaignId, $userId);
$stmt->execute();
$result = $stmt->get_result();
$campaign = $result->fetch_assoc();
$stmt->close();

if (!$campaign) {
    if ($isGoogleAdsClick) transparentPassThrough($redirectionUrl);
    die("Invalid or expired tracking link.");
}

// Google Ads Tracking Template support (Transparent Click Tracker rules):
// the next hop is the visible redirection_url parameter ({lpurl} in the
// generated template). It was validated above; the campaign's backend
// main_url, safe_url, status and device/OS targeting are NEVER applied to
// transparent clicks — the visitor always goes exactly to redirection_url.
$hasValidRedirectionUrl = $redirectionUrl !== null;

// Only active campaigns redirect live traffic; pending/paused go to the safe URL
if (($campaign['status'] ?? 'paused') !== 'active' && !$isGoogleAdsClick) {
    header("Location: " . $campaign['safe_url']);
    exit;
}

// Handle blocked parameters
$blockedParams = array_filter(array_map('trim', explode(',', $campaign['blocked_params'] ?? '')));
$filteredParams = array_filter($_GET, function ($key) use ($blockedParams) {
    // click_id is excluded here too: it's still captured into click_logs from
    // the incoming request below, but the outgoing URL gets trakrhub's own
    // click_id (this click's log row ID) instead, so the two never collide.
    return !in_array($key, ['offer_id', 'aff_id', 'redirection_url', 'force_transparent', 'google_lpurl', 'click_id']) && !in_array($key, $blockedParams);
}, ARRAY_FILTER_USE_KEY);

// Build redirect URL — the visitor always lands on the Main URL (or the
// redirection_url override above, when present). A "custom" redirect type
// does NOT change where they go; it only overrides what gets logged as the
// referral source (see $referrer below), e.g. to attribute clicks to a
// specific blog post/pre-lander used to promote the offer.
$isCustomRedirect = ($campaign['redirect_type'] ?? '302') === 'custom' && !empty($campaign['custom_url']);
// Transparent clicks: no foreign parameters are appended (UTMs, sub IDs or
// any customer key=value). Only AdsTrackio's own click_id is added later.
$finalUrl = $hasValidRedirectionUrl ? $redirectionUrl : $campaign['main_url'];
if (!$hasValidRedirectionUrl && !empty($filteredParams)) {
    $queryString = http_build_query($filteredParams);
    $finalUrl .= (parse_url($finalUrl, PHP_URL_QUERY) ? '&' : '?') . $queryString;
}

// Capture environment data
$ip         = $_SERVER['REMOTE_ADDR'] ?? '';
$userAgent  = $_SERVER['HTTP_USER_AGENT'] ?? '';
// For a "custom" redirect, the report's Referrer column shows the custom
// URL the click is attributed to, not the raw browser Referer header
// (which is usually empty on a fresh ad click anyway).
$referrer   = $isCustomRedirect ? $campaign['custom_url'] : ($_SERVER['HTTP_REFERER'] ?? '');
$language   = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '';
$timestamp  = date('Y-m-d H:i:s');

function getOS($userAgent) {
    $osArray = [
        // Android and iOS checked first: their user agents also contain
        // "Linux"/"Mac OS X" respectively, which would otherwise shadow them.
        '/android/i' => 'Android',
        '/iphone|ipad|ipod/i' => 'iPhone',
        '/windows nt 10/i' => 'Windows 10',
        '/macintosh|mac os x/i' => 'Mac OS',
        '/linux/i' => 'Linux',
    ];
    foreach ($osArray as $regex => $value) {
        if (preg_match($regex, $userAgent)) return $value;
    }
    return 'Unknown';
}

function getBrowser($userAgent) {
    $browsers = [
        '/chrome/i' => 'Chrome',
        '/firefox/i' => 'Firefox',
        '/safari/i' => 'Safari',
        '/edge/i' => 'Edge',
        '/opera/i' => 'Opera',
        '/msie|trident/i' => 'Internet Explorer',
    ];
    foreach ($browsers as $regex => $browser) {
        if (preg_match($regex, $userAgent)) return $browser;
    }
    return 'Unknown';
}

function getDevice($userAgent) {
    if (preg_match('/mobile/i', $userAgent)) return 'Mobile';
    elseif (preg_match('/tablet/i', $userAgent)) return 'Tablet';
    else return 'Desktop';
}

$os      = getOS($userAgent);
$browser = getBrowser($userAgent);
$device  = getDevice($userAgent);

function isBot($agent) {
    return preg_match('/bot|crawl|slurp|spider|mediapartners/i', $agent);
}
$isBot = isBot($userAgent) ? 1 : 0;
$realClick = $isBot ? 0 : 1;

// Geo lookup is slow; for transparent clicks it runs after the redirect has
// been sent (see bottom), so it never delays the visitor.
function lookupLocation($ip) {
    $ctx = stream_context_create(['http' => ['timeout' => 2]]);
    $geo = @json_decode(@file_get_contents("https://ipinfo.io/" . rawurlencode($ip) . "/json", false, $ctx));
    if ($geo && isset($geo->city)) {
        return $geo->city . ', ' . ($geo->region ?? '') . ', ' . ($geo->country ?? '');
    }
    return '';
}
$location = $isGoogleAdsClick ? '' : lookupLocation($ip);

// Assign tracking params (only if not blocked)
function safeParam($key, $blockedParams) {
    return in_array($key, $blockedParams) ? '' : ($_GET[$key] ?? '');
}

// Some privacy-focused browsers strip well-known tracking parameters like
// "gclid" from URLs on navigation. The Google Ads Tracking Template (see
// view-link.php) uses the less recognizable "sub1" name for this same value,
// falling back to "gclid" for older already-deployed templates.
$gclid = safeParam('sub1', $blockedParams);
if ($gclid === '') {
    $gclid = safeParam('gclid', $blockedParams);
}
$fbclid        = safeParam('fbclid', $blockedParams);
$utm_source    = safeParam('utm_source', $blockedParams);
$utm_medium    = safeParam('utm_medium', $blockedParams);
$utm_campaign  = safeParam('utm_campaign', $blockedParams);
$utm_term      = safeParam('utm_term', $blockedParams);
$utm_content   = safeParam('utm_content', $blockedParams);
$session_id    = safeParam('session_id', $blockedParams);
$click_id      = safeParam('click_id', $blockedParams);
$campaign_code = safeParam('campaign_code', $blockedParams);
$custom_event  = safeParam('custom_event', $blockedParams);

$logStmt = $conn->prepare("INSERT INTO click_logs (
    campaign_id, user_id, ip_address, user_agent, referrer, language,
    gclid, fbclid, utm_source, utm_medium, utm_campaign, utm_term, utm_content,
    session_id, click_id, campaign_code, custom_event, timestamp,
    browser, os, device_type, location, is_bot, is_real
) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

$logStmt->bind_param(
    "iissssssssssssssssssssii",
    $campaignId, $userId, $ip, $userAgent, $referrer, $language,
    $gclid, $fbclid, $utm_source, $utm_medium, $utm_campaign, $utm_term, $utm_content,
    $session_id, $click_id, $campaign_code, $custom_event, $timestamp,
    $browser, $os, $device, $location, $isBot, $realClick
);

$logStmt->execute();
$insertedId = $conn->insert_id; // ← CHANGE 1: log_id capture kiya
$logStmt->close();

// Device/OS targeting: mismatched traffic is logged above but sent to the safe
// URL — skipped for Google Ads Tracking Template clicks (see $isGoogleAdsClick).
$allowedDevices = ($campaign['devices'] ?? 'all') === 'all' ? null : explode(',', $campaign['devices']);
if ($allowedDevices !== null && !in_array(strtolower($device), $allowedDevices, true) && !$isGoogleAdsClick) {
    header("Location: " . $campaign['safe_url']);
    exit;
}

$osTargetMap = ['Windows 10' => 'windows', 'Mac OS' => 'macos', 'Linux' => 'linux', 'Android' => 'android', 'iPhone' => 'ios'];
$allowedOs = $campaign['os'] ?? 'all';
if ($allowedOs !== 'all' && ($osTargetMap[$os] ?? null) !== $allowedOs && !$isGoogleAdsClick) {
    header("Location: " . $campaign['safe_url']);
    exit;
}

// Append trakrhub's own click_id (this click's click_logs row ID) for any
// landing-page-side conversion tracking/postback integration.
$finalUrl = append_click_id($finalUrl, (int) $insertedId);

// Transparent clicks: server-side HTTP 302 only. No pixels, no JavaScript,
// no meta refresh, no 200 pages, no referrer tricks.
if ($isGoogleAdsClick) {
    header('Cache-Control: no-store');
    header('Location: ' . $finalUrl, true, 302);
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    $loc = lookupLocation($ip);
    if ($loc !== '') {
        $u = $conn->prepare("UPDATE click_logs SET location = ? WHERE id = ?");
        $u->bind_param("si", $loc, $insertedId);
        $u->execute();
        $u->close();
    }
    exit;
}

$has_pixel = !empty($campaign['facebook_pixel']) || !empty($campaign['google_pixel']);

if ($has_pixel) {
    $fbPixelJs = json_encode((string) $campaign['facebook_pixel']);
    $gaPixelJs = json_encode((string) $campaign['google_pixel']);
    $finalUrlJs = json_encode($finalUrl);

    echo "<script>\n";
    if (!empty($campaign['facebook_pixel'])) {
        echo <<<FB
!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){
n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};
if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
n.queue=[];t=b.createElement(e);t.async=!0;
t.src=v;s=b.getElementsByTagName(e)[0];
s.parentNode.insertBefore(t,s)}(window, document,'script',
'https://connect.facebook.net/en_US/fbevents.js');
fbq('init', {$fbPixelJs});
fbq('track', 'PageView');
FB;
    }
    if (!empty($campaign['google_pixel'])) {
        echo <<<GT
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('js', new Date());
gtag('config', {$gaPixelJs});
GT;
    }
    echo "setTimeout(function(){ window.location.href = {$finalUrlJs}; }, 1000);";
    echo "</script>";
    exit;
} else {
    $redirectType = $campaign['redirect_type'] ?? '302';

    if (in_array($redirectType, ['302_hrf', '200_hrf'], true)) {
        header('Referrer-Policy: no-referrer');
    }

    if ($redirectType === '200' || $redirectType === '200_hrf') {
        http_response_code(200);
        echo "<script>window.location.href = " . json_encode($finalUrl) . ";</script>";
    } else {
        header("Location: $finalUrl", true, 302);
    }
    exit;
}
