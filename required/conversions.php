<?php
/**
 * Shared conversion logic for postback.php (S2S) and pixel.php (image / iframe pixel).
 * Requires required/ui.php to be loaded first (db helpers, ensure_tables).
 */

function pb_log(string $dir, ?int $convId, ?int $campId, ?int $pubId, string $url, ?int $code, string $resp): void
{
    db_exec("INSERT INTO postback_logs (direction, conversion_id, campaign_id, pub_id, url, http_code, response, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            'siiisiss', [$dir, $convId, $campId, $pubId, substr($url, 0, 2000), $code, substr($resp, 0, 500), date('Y-m-d H:i:s')]);
}

/**
 * Record a conversion for a click. $in: payout, revenue, sale_amount, txn_id, status, currency, goal.
 * Returns [httpCode, message, conversionId|null].
 */
function record_conversion(int $clickId, array $in, string $method): array
{
    $click = db_one("SELECT cl.*, c.user_id owner_id, c.revenue c_revenue, c.payout c_payout, c.revenue_type, c.currency c_currency,
                            c.goal_name, c.geo_coverage, c.devices c_devices, c.os c_os, c.hold_days, c.status c_status
                     FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id WHERE cl.id = ?", 'i', [$clickId]);
    if (!$click) return [404, 'Unknown click_id', null];
    $campId = (int) $click['campaign_id'];
    $pubId  = $click['pub_id'] ? (int) $click['pub_id'] : null;

    $txn = isset($in['txn_id']) && $in['txn_id'] !== '' ? substr((string) $in['txn_id'], 0, 120) : null;
    if ($txn !== null && db_one("SELECT id FROM conversions WHERE campaign_id = ? AND txn_id = ?", 'is', [$campId, $txn])) return [200, 'DUPLICATE', null];

    $sale = (float) ($in['sale_amount'] ?? 0);
    $pct  = fn($v) => $click['revenue_type'] === 'revshare' ? $sale * (float) $v / 100 : (float) $v;
    $revenue = $in['revenue'] ?? null;
    $payout  = $in['payout'] ?? null;
    if ($revenue === null) $revenue = $payout !== null ? $payout : $pct($click['c_revenue']);
    $pubPayout = $click['revenue_type'] === 'revshare' ? $sale * (float) $click['c_payout'] / 100 : (float) $click['c_payout'];
    if ($pubId) {
        // Advertiser's "payout" is what the network earns; the publisher always gets the campaign payout
        // unless an explicit pub_payout is passed (e.g. manual conversion).
        if (isset($in['pub_payout']) && $in['pub_payout'] !== '') $pubPayout = (float) $in['pub_payout'];
        $payout = $pubPayout;
    } else {
        if ($payout === null) $payout = 0.0;
        $pubPayout = 0.0;
    }

    // Status: given, or approved; then conversion-level targeting and hold period.
    $status = in_array($in['status'] ?? '', ['approved', 'pending', 'rejected'], true) ? $in['status'] : 'approved';
    $note = null;
    $country = strtoupper((string) substr(strrchr(', ' . (string) $click['location'], ','), 2));
    $geo = array_filter(explode(',', (string) ($click['geo_coverage'] ?? '')));
    if ($geo && $country !== '' && !in_array($country, $geo, true)) { $status = 'rejected'; $note = "Country $country not in geo coverage"; }
    $dev = strtolower((string) $click['c_devices']);
    if ($dev && $dev !== 'all' && strtolower((string) $click['device_type']) !== $dev) { $status = 'rejected'; $note = 'Device ' . $click['device_type'] . ' not allowed'; }
    $osMap = ['android' => 'Android', 'ios' => 'iPhone', 'windows' => 'Windows', 'macos' => 'Mac OS', 'linux' => 'Linux'];
    $cos = strtolower((string) $click['c_os']);
    if ($cos && $cos !== 'all' && isset($osMap[$cos]) && $click['os'] !== $osMap[$cos]) { $status = 'rejected'; $note = 'OS ' . $click['os'] . ' not allowed'; }
    // Phase 2: anti-fraud rules and caps (only checked if nothing has rejected it yet)
    if ($status !== 'rejected' && function_exists('fraud_conversion_reason') && ($why = fraud_conversion_reason($click))) { $status = 'rejected'; $note = 'Fraud: ' . $why; }
    if ($status !== 'rejected' && function_exists('cap_conversion_reason') && ($why = cap_conversion_reason($campId, (int) $pubId, (float) $pubPayout, (float) $revenue))) { $status = 'rejected'; $note = $why; }
    if ($status === 'approved' && (int) $click['hold_days'] > 0) { $status = 'pending'; $note = 'On hold for ' . (int) $click['hold_days'] . ' days'; }

    $cur  = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string) ($in['currency'] ?? $click['c_currency'] ?? 'INR')), 0, 8)) ?: 'INR';
    $goal = substr((string) ($in['goal'] ?? '') ?: (string) $click['goal_name'], 0, 80);
    $ok = db_exec("INSERT INTO conversions (click_log_id, campaign_id, user_id, pub_id, payout, pub_payout, revenue, sale_amount, currency, txn_id, status, goal, note, method, ip, created_at)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", 'iiiiddddssssssss',
                  [$clickId, $campId, (int) $click['owner_id'], $pubId, round((float) $payout, 2), round($pubPayout, 2), round((float) $revenue, 2), round($sale, 2),
                   $cur, $txn, $status, $goal, $note, $method, $_SERVER['REMOTE_ADDR'] ?? '', date('Y-m-d H:i:s')]);
    if (!$ok) return [500, 'ERROR', null];
    global $conn; $convId = (int) $conn->insert_id;
    if ($status === 'approved' && $pubId) fire_publisher_postback($convId);
    return [200, 'OK' . ($status !== 'approved' ? ' (' . $status . ($note ? ': ' . $note : '') . ')' : ''), $convId];
}

/** Send the publisher's global postback for an approved conversion. */
function fire_publisher_postback(int $convId): void
{
    $cv = db_one("SELECT cv.*, cl.p1, cl.p2, cl.p3, cl.p4, cl.p5, cl.source, ps.postback_url, ps.postback_status
                  FROM conversions cv JOIN click_logs cl ON cl.id = cv.click_log_id JOIN publisher_settings ps ON ps.user_id = cv.pub_id
                  WHERE cv.id = ?", 'i', [$convId]);
    if (!$cv || !$cv['postback_url'] || $cv['postback_status'] === 'off') return;
    $e = fn($v) => rawurlencode((string) $v);
    $url = strtr($cv['postback_url'], [
        '{p1}' => $e($cv['p1']), '{p2}' => $e($cv['p2']), '{p3}' => $e($cv['p3']), '{p4}' => $e($cv['p4']), '{p5}' => $e($cv['p5']),
        '{source}' => $e($cv['source']), '{click_id}' => $e(encode_click_id((int) $cv['click_log_id'])), '{payout}' => $e(number_format((float) $cv['pub_payout'], 2, '.', '')),
        '{txn_id}' => $e($cv['txn_id']), '{campaign_id}' => $e($cv['campaign_id']), '{goal}' => $e($cv['goal']), '{currency}' => $e($cv['currency']),
        '{status}' => $e($cv['status']), '{conversion_id}' => $e($cv['id']), '{sale_amount}' => $e($cv['sale_amount']),
    ]);
    if (!preg_match('#^https?://#i', $url)) { pb_log('out', $convId, (int) $cv['campaign_id'], (int) $cv['pub_id'], $url, null, 'Invalid URL'); return; }
    $host = parse_url($url, PHP_URL_HOST);
    $ips = $host ? (gethostbynamel($host) ?: []) : [];
    foreach ($ips as $ipx) if (is_blocked_ip($ipx)) { pb_log('out', $convId, (int) $cv['campaign_id'], (int) $cv['pub_id'], $url, null, 'Blocked private address'); return; }
    $code = null; $body = '';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_FOLLOWLOCATION => false,
                                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'AdsTrackio-Postback/1.0']);
        $body = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE) ?: null;
        if ($code === null) $body = curl_error($ch);
        curl_close($ch);
    } else {
        $ctx = stream_context_create(['http' => ['timeout' => 6, 'ignore_errors' => true, 'follow_location' => 0]]);
        $body = (string) @file_get_contents($url, false, $ctx);
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) $code = (int) $m[1];
    }
    pb_log('out', $convId, (int) $cv['campaign_id'], (int) $cv['pub_id'], $url, $code, $body);
}

/** Move conversions whose hold period ended to the campaign's after-hold status. Cheap; call on page loads. */
function process_holds(): void
{
    $due = db_all("SELECT cv.id, c.hold_status FROM conversions cv JOIN campaigns c ON c.id = cv.campaign_id
                   WHERE cv.status = 'pending' AND cv.note LIKE 'On hold%' AND c.hold_days > 0
                   AND cv.created_at <= NOW() - INTERVAL c.hold_days DAY LIMIT 500");
    foreach ($due as $d) {
        $st = $d['hold_status'] === 'rejected' ? 'rejected' : 'approved';
        db_exec("UPDATE conversions SET status = ?, note = 'Hold period ended' WHERE id = ?", 'si', [$st, (int) $d['id']]);
        if ($st === 'approved') fire_publisher_postback((int) $d['id']);
    }
}
