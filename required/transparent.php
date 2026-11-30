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

const ADSTRACKIO_TRANSPARENCY_PARAM = 'redirection_url';
const ADSTRACKIO_NON_FOREIGN_PARAMS = ['click_id'];

/** Tracker domain used in generated links/templates. */
function tracker_base_url(): string
{
    $domain = getenv('TRACKER_DOMAIN') ?: 'app.adstrackio.com';
    return 'https://' . $domain;
}

/** True when the request asks for transparent (Google Ads) handling. */
function is_transparent_request(array $get): bool
{
    return (isset($get['force_transparent']) && strtolower((string) $get['force_transparent']) === 'true')
        || array_key_exists(ADSTRACKIO_TRANSPARENCY_PARAM, $get);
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
 * Public click IDs: the numeric row id is scrambled (reversible 40-bit Feistel) and written
 * as "AT" + 8 base-36 chars, e.g. AT4K9X2M7Q. No DB lookup needed; old numeric IDs still decode.
 */
function _ck_round(int $v, int $i): int { return crc32($v . '|adstrackio|' . $i) & 0xFFFFF; }
function encode_click_id(int $id): string
{
    if ($id <= 0 || $id >= (1 << 40)) return (string) $id;
    $l = ($id >> 20) & 0xFFFFF; $r = $id & 0xFFFFF;
    for ($i = 0; $i < 4; $i++) { [$l, $r] = [$r, $l ^ _ck_round($r, $i)]; }
    return 'AT' . strtoupper(str_pad(base_convert((string) (($l << 20) | $r), 10, 36), 8, '0', STR_PAD_LEFT));
}
function decode_click_id(string $s): int
{
    $s = trim($s);
    if (ctype_digit($s)) return (int) $s;                       // legacy numeric click_id
    if (!preg_match('/^AT([0-9A-Z]{8})$/i', $s, $m)) return 0;
    $n = (int) base_convert(strtolower($m[1]), 36, 10);
    if ($n >= (1 << 40)) return 0;
    $l = ($n >> 20) & 0xFFFFF; $r = $n & 0xFFFFF;
    for ($i = 3; $i >= 0; $i--) { [$l, $r] = [$r ^ _ck_round($l, $i), $l]; }
    return ($l << 20) | $r;
}

/** Append only AdsTrackio's own non-foreign click_id to the next hop. */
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
