<?php
/**
 * Google Ads Transparent Click Tracker helpers.
 *
 * Rules implemented (Google Ads Help 13707399):
 *  - The next hop is the visible `redirection_url` query parameter, and the
 *    server follows it instead of any backend-configured destination.
 *  - `force_transparent=true` (optional) must come before it.
 *  - Server-side validation blocks unsafe targets (non-HTTPS, credentials,
 *    control characters, private/loopback/link-local/metadata hosts).
 *  - Only service-specific (non-foreign) parameters may be added: click_id.
 */

const ADZVIO_TRANSPARENCY_PARAM = 'redirection_url';
const ADZVIO_NON_FOREIGN_PARAMS = ['click_id'];

/** Tracker domain used in generated links/templates. */
function tracker_base_url(): string
{
    $domain = getenv('TRACKER_DOMAIN') ?: 'app.adzvio.com';
    return 'https://' . $domain;
}

/** True when the request asks for transparent (Google Ads) handling. */
function is_transparent_request(array $get): bool
{
    return (isset($get['force_transparent']) && strtolower((string) $get['force_transparent']) === 'true')
        || array_key_exists(ADZVIO_TRANSPARENCY_PARAM, $get);
}

/** True if an IP is private, loopback, link-local, reserved or metadata. */
function is_blocked_ip(string $ip): bool
{
    if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
        return true;
    }
    if (in_array($ip, ['169.254.169.254', 'fd00:ec2::254'], true)) {
        return true;
    }
    return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
}

/**
 * Validate a transparent redirect target. Returns the URL to redirect to, or
 * null if it must be rejected (caller answers HTTP 400, no fallback).
 *
 * $resolve: optional callable(string $host): string[] of IPs, injectable for tests.
 */
function validate_redirection_url(?string $url, ?callable $resolve = null): ?string
{
    if ($url === null) {
        return null;
    }
    $url = trim($url);
    if ($url === '' || strlen($url) > 4096) {
        return null;
    }
    // Control characters / whitespace (header injection, smuggling).
    if (preg_match('/[\x00-\x20\x7F]/', $url)) {
        return null;
    }
    // Unresolved Google macro (someone opened the template directly).
    if (stripos($url, '{lpurl') !== false || stripos($url, '{unescapedlpurl') !== false) {
        return null;
    }
    $parts = parse_url($url);
    if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
        return null;
    }
    if (strtolower($parts['scheme']) !== 'https') {
        return null;
    }
    if (isset($parts['user']) || isset($parts['pass'])) {
        return null;
    }
    if (isset($parts['port']) && (int) $parts['port'] !== 443) {
        return null;
    }
    $host = strtolower(rtrim($parts['host'], '.'));
    $host = trim($host, '[]');
    if ($host === 'localhost' || str_ends_with($host, '.localhost')
        || str_ends_with($host, '.internal') || str_ends_with($host, '.local')
        || $host === 'metadata.google.internal') {
        return null;
    }
    if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
        return is_blocked_ip($host) ? null : $url;
    }
    // Must look like a public hostname with a TLD.
    if (!preg_match('/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{1,62}$/', $host)) {
        return null;
    }
    $resolve = $resolve ?? static function (string $h): array {
        $ips = [];
        foreach (@dns_get_record($h, DNS_A | DNS_AAAA) ?: [] as $r) {
            if (!empty($r['ip'])) $ips[] = $r['ip'];
            if (!empty($r['ipv6'])) $ips[] = $r['ipv6'];
        }
        return $ips;
    };
    $ips = $resolve($host);
    if (!$ips) {
        return null;
    }
    foreach ($ips as $ip) {
        if (is_blocked_ip($ip)) {
            return null;
        }
    }
    return $url;
}

/**
 * Public click IDs: 38 random-looking alphanumeric chars, e.g. QI8wZrXLtxycUKW2ey3UR2FUkrRVtxKWzGZR80.
 * Built from the click row id (scrambled, 7 base-62 chars at positions 12-18) plus 31 chars derived
 * from an HMAC of the id, so the same click always has the same ID and forged IDs fail verification.
 * No DB column needed. Old numeric IDs and the short "AT…" IDs are still accepted.
 */
const CLICK_ID_SECRET = 'adzvio-click-id-v1';
const CLICK_ID_B62 = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
function _ck_round(int $v, int $i): int { return crc32($v . '|adzvio|' . $i) & 0xFFFFF; }
function _ck_scramble(int $id): int
{
    $l = ($id >> 20) & 0xFFFFF; $r = $id & 0xFFFFF;
    for ($i = 0; $i < 4; $i++) { [$l, $r] = [$r, $l ^ _ck_round($r, $i)]; }
    return ($l << 20) | $r;
}
function _ck_unscramble(int $n): int
{
    $l = ($n >> 20) & 0xFFFFF; $r = $n & 0xFFFFF;
    for ($i = 3; $i >= 0; $i--) { [$l, $r] = [$r ^ _ck_round($l, $i), $l]; }
    return ($l << 20) | $r;
}
function encode_click_id(int $id): string
{
    if ($id <= 0 || $id >= (1 << 40)) return (string) $id;
    $n = _ck_scramble($id); $core = '';
    for ($i = 0; $i < 7; $i++) { $core = CLICK_ID_B62[$n % 62] . $core; $n = intdiv($n, 62); }
    $h = hash_hmac('sha256', (string) $id, CLICK_ID_SECRET, true); $fill = '';
    for ($i = 0; $i < 31; $i++) $fill .= CLICK_ID_B62[ord($h[$i]) % 62];
    return substr($fill, 0, 12) . $core . substr($fill, 12);
}
function decode_click_id(string $s): int
{
    $s = trim($s);
    if (ctype_digit($s)) return (int) $s;                                   // legacy numeric click_id
    if (preg_match('/^AT([0-9A-Z]{8})$/i', $s, $m)) {                        // short AT… IDs (Nov 2026)
        $n = (int) base_convert(strtolower($m[1]), 36, 10);
        return $n < (1 << 40) ? _ck_unscramble($n) : 0;
    }
    if (!preg_match('/^[0-9A-Za-z]{38}$/', $s)) return 0;
    $n = 0; $core = substr($s, 12, 7);
    for ($i = 0; $i < 7; $i++) $n = $n * 62 + strpos(CLICK_ID_B62, $core[$i]);
    if ($n >= (1 << 40)) return 0;
    $id = _ck_unscramble($n);
    return hash_equals(encode_click_id($id), $s) ? $id : 0;                 // reject forged IDs
}

/** Google's iOS click IDs (used when there is no gclid): sent directly, or inside the ad's landing page URL. */
function google_braids(array $get): array
{
    $out = ['gbraid' => '', 'wbraid' => ''];
    $sources = [$get];
    foreach (['redirection_url', 'google_lpurl'] as $k) {
        if (!is_string($get[$k] ?? null)) continue;
        parse_str((string) parse_url($get[$k], PHP_URL_QUERY), $q);
        $sources[] = $q;
    }
    foreach ($sources as $s) foreach ($out as $k => $v) {
        if ($v === '' && is_string($s[$k] ?? null) && preg_match('/^[\w\-]{1,255}$/', $s[$k])) $out[$k] = $s[$k];
    }
    return $out;
}

/** Append only Adzvio's own non-foreign click_id to the next hop. */
function append_click_id(string $url, int $clickId): string
{
    $clickId = encode_click_id($clickId);
    $fragment = '';
    if (($pos = strpos($url, '#')) !== false) {
        $fragment = substr($url, $pos);
        $url = substr($url, 0, $pos);
    }
    $sep = parse_url($url, PHP_URL_QUERY) !== null ? '&' : '?';
    return $url . $sep . 'click_id=' . $clickId . $fragment;
}

/** Fail closed: HTTP 400, no backend fallback. */
function reject_transparent(string $reason = 'Invalid or missing redirection_url'): void
{
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo "400 Bad Request: {$reason}\n";
    exit;
}
