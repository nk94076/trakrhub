<?php
/**
 * Phase 2 rules shared by click.php, go.php and record_conversion():
 *  - account settings (default fallback URL, anti-fraud rules, invoice company details)
 *  - caps (clicks / conversions / payout / revenue, daily / monthly / lifetime, whole campaign or one publisher)
 *  - fallback URL for rejected plain clicks
 *  - anti-fraud checks for clicks and conversions
 * Uses the global mysqli $conn only, so it works without ui.php. Every query is guarded:
 * if a table is missing (DB not migrated yet) the rule is simply skipped.
 * Google Ads transparent clicks never reach these rules.
 */

function _rq(string $sql, string $types = '', array $params = []): ?array
{
    global $conn;
    $st = @$conn->prepare($sql);
    if (!$st) return null;
    if ($types !== '') $st->bind_param($types, ...$params);
    if (!$st->execute()) { $st->close(); return null; }
    $res = $st->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $st->close();
    return $row ?: null;
}
function _rall(string $sql, string $types = '', array $params = []): array
{
    global $conn;
    $st = @$conn->prepare($sql);
    if (!$st) return [];
    if ($types !== '') $st->bind_param($types, ...$params);
    if (!$st->execute()) { $st->close(); return []; }
    $res = $st->get_result();
    $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    $st->close();
    return $rows;
}

/* ---------- account settings ---------- */
const FRAUD_DEFAULTS = [
    'ip_blacklist' => '', 'max_clicks_ip_day' => '0', 'block_bots' => '0', 'block_empty_ua' => '0',
    'min_conv_seconds' => '0', 'max_conv_ip_day' => '0', 'reject_conv_on_bad_click' => '1', 'default_fallback' => '',
];
function account_settings(int $uid): array
{
    static $cache = [];
    if (isset($cache[$uid])) return $cache[$uid];
    $out = FRAUD_DEFAULTS;
    foreach (_rall("SELECT k, v FROM account_settings WHERE user_id = ?", 'i', [$uid]) as $r) $out[$r['k']] = (string) $r['v'];
    return $cache[$uid] = $out;
}

/* ---------- fallback ---------- */
function fallback_url_for(array $campaign): string
{
    $fb = trim((string) ($campaign['fallback_url'] ?? ''));
    if ($fb === '') $fb = trim(account_settings((int) $campaign['user_id'])['default_fallback'] ?? '');
    return preg_match('#^https://[^\s]+$#i', $fb) ? $fb : '';
}

/** Where plain clicks go while the campaign is paused ('' = not set). */
function preview_url_for(array $campaign): string
{
    $p = trim((string) ($campaign['preview_url'] ?? ''));
    return preg_match('#^https?://[^\s\x00-\x1F\x7F]+$#i', $p) ? $p : '';
}

/** Why a plain click is rejected, as [http code, message] for when there is no fallback. */
function reject_message(string $reason): array
{
    return [
        'paused'        => [404, 'This tracking link is not active.'],
        'not_running'   => [404, 'This campaign is not running right now.'],
        'unknown_pub'   => [403, 'Unknown or disabled publisher.'],
        'not_approved'  => [403, 'This publisher is not approved for this campaign yet.'],
        'cap'           => [403, 'This campaign has reached its limit for now.'],
        'fraud_ip'      => [403, 'Traffic from this IP is blocked.'],
        'fraud_ip_limit'=> [403, 'Too many clicks from this IP today.'],
        'fraud_bot'     => [403, 'Bot traffic is blocked.'],
        'no_offer'      => [404, 'No campaign is available for this link right now.'],
    ][$reason] ?? [403, 'This click was rejected.'];
}

/* ---------- caps ---------- */
function cap_period_start(string $period): string
{
    if ($period === 'daily') return date('Y-m-d 00:00:00');
    if ($period === 'monthly') return date('Y-m-01 00:00:00');
    return '1970-01-01 00:00:00';
}
/** Current usage of one cap. */
function cap_usage(array $cap): float
{
    $since = cap_period_start($cap['period']);
    $cid = (int) $cap['campaign_id'];
    $pub = $cap['pub_id'] !== null ? (int) $cap['pub_id'] : 0;
    $pw = $pub ? ' AND pub_id = ?' : '';
    $t = $pub ? 'isi' : 'is';
    $p = $pub ? [$cid, $since, $pub] : [$cid, $since];
    if ($cap['metric'] === 'clicks') {
        $r = _rq("SELECT COUNT(*) n FROM click_logs WHERE campaign_id = ? AND timestamp >= ? AND reject_reason IS NULL$pw", $t, $p);
        return (float) ($r['n'] ?? 0);
    }
    $col = ['conversions' => 'COUNT(*)', 'payout' => 'COALESCE(SUM(pub_payout),0)', 'revenue' => 'COALESCE(SUM(revenue),0)'][$cap['metric']] ?? 'COUNT(*)';
    $r = _rq("SELECT $col n FROM conversions WHERE campaign_id = ? AND created_at >= ? AND status IN ('approved','pending')$pw", $t, $p);
    return (float) ($r['n'] ?? 0);
}
/** Caps that apply to this campaign + publisher (whole-campaign caps and this publisher's caps). */
function caps_for(int $campaignId, int $pubId): array
{
    return _rall("SELECT * FROM caps WHERE campaign_id = ? AND (pub_id IS NULL OR pub_id = ?)", 'ii', [$campaignId, $pubId]);
}
/** Click time: any cap already full? */
function cap_click_reason(array $campaign, int $pubId): ?string
{
    foreach (caps_for((int) $campaign['id'], $pubId) as $cap) {
        if (cap_usage($cap) >= (float) $cap['cap_value']) return 'cap';
    }
    return null;
}
/** Conversion time: would this conversion go over a conversion / payout / revenue cap? */
function cap_conversion_reason(int $campaignId, int $pubId, float $pubPayout, float $revenue): ?string
{
    foreach (caps_for($campaignId, $pubId) as $cap) {
        if ($cap['metric'] === 'clicks') continue;
        $add = ['conversions' => 1, 'payout' => $pubPayout, 'revenue' => $revenue][$cap['metric']] ?? 1;
        if (cap_usage($cap) + $add > (float) $cap['cap_value'] + 0.0001) {
            return ucfirst($cap['period']) . ' ' . $cap['metric'] . ' cap of ' . rtrim(rtrim(number_format((float) $cap['cap_value'], 2, '.', ''), '0'), '.') . ' reached';
        }
    }
    return null;
}

/* ---------- anti-fraud ---------- */
function ip_in_list(string $ip, string $list): bool
{
    if ($ip === '') return false;
    foreach (preg_split('/[\s,]+/', $list, -1, PREG_SPLIT_NO_EMPTY) as $rule) {
        if (strpos($rule, '/') === false) { if ($rule === $ip) return true; continue; }
        [$net, $bits] = explode('/', $rule, 2);
        $a = @inet_pton($ip); $b = @inet_pton($net); $bits = (int) $bits;
        if ($a === false || $b === false || strlen($a) !== strlen($b)) continue;
        $bytes = intdiv($bits, 8); $rem = $bits % 8;
        if ($bytes && substr($a, 0, $bytes) !== substr($b, 0, $bytes)) continue;
        if ($rem && ((ord($a[$bytes]) ^ ord($b[$bytes])) & (0xFF << (8 - $rem)) & 0xFF)) continue;
        return true;
    }
    return false;
}
function is_bot_ua(string $ua): bool
{
    return (bool) preg_match('/bot|crawl|slurp|spider|mediapartners|headless|phantom|python-requests|curl\/|wget|scrapy|httpclient|go-http/i', $ua);
}
function fraud_click_reason(array $campaign, string $ip, string $ua): ?string
{
    $s = account_settings((int) $campaign['user_id']);
    if ($s['ip_blacklist'] !== '' && ip_in_list($ip, $s['ip_blacklist'])) return 'fraud_ip';
    if ($s['block_bots'] === '1' && is_bot_ua($ua)) return 'fraud_bot';
    if ($s['block_empty_ua'] === '1' && trim($ua) === '') return 'fraud_bot';
    $max = (int) $s['max_clicks_ip_day'];
    if ($max > 0 && $ip !== '') {
        $r = _rq("SELECT COUNT(*) n FROM click_logs WHERE ip_address = ? AND campaign_id = ? AND timestamp >= ? AND reject_reason IS NULL",
                 'sis', [$ip, (int) $campaign['id'], date('Y-m-d 00:00:00')]);
        if ((int) ($r['n'] ?? 0) >= $max) return 'fraud_ip_limit';
    }
    return null;
}
/** Conversion time fraud check; $click has cl.* plus owner_id. Returns a note or null. */
function fraud_conversion_reason(array $click): ?string
{
    $s = account_settings((int) $click['owner_id']);
    if (($click['source'] ?? '') === 'coupon') return null;   // coupon orders have no real click to judge
    if ($s['reject_conv_on_bad_click'] === '1' && !empty($click['reject_reason'])) return 'Click was rejected (' . $click['reject_reason'] . ')';
    if ($s['ip_blacklist'] !== '' && ip_in_list((string) $click['ip_address'], $s['ip_blacklist'])) return 'Click IP is blacklisted';
    $min = (int) $s['min_conv_seconds'];
    if ($min > 0 && !empty($click['timestamp'])) {
        $gap = time() - strtotime($click['timestamp']);
        if ($gap >= 0 && $gap < $min) return "Converted $gap s after the click (minimum $min s)";
    }
    $max = (int) $s['max_conv_ip_day'];
    if ($max > 0 && !empty($click['ip_address'])) {
        $r = _rq("SELECT COUNT(*) n FROM conversions cv JOIN click_logs cl ON cl.id = cv.click_log_id
                  WHERE cl.ip_address = ? AND cv.campaign_id = ? AND cv.created_at >= ? AND cv.status IN ('approved','pending')",
                 'sis', [$click['ip_address'], (int) $click['campaign_id'], date('Y-m-d 00:00:00')]);
        if ((int) ($r['n'] ?? 0) >= $max) return "More than $max conversions from this IP today";
    }
    return null;
}
