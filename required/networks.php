<?php
/**
 * Network API import: fetch offers from affiliate networks and turn them into a common shape:
 *   ['id','name','url','payout','currency','countries','preview','description']
 * 'url' is the network tracking link with our macros already placed ({click_id}, {pub_id}).
 * Supported: Tune / HasOffers (affiliate API), Everflow (affiliate API), Awin (publisher API), any JSON feed.
 */

const NETWORK_TYPES = [
    'tune'     => 'Tune / HasOffers',
    'everflow' => 'Everflow',
    'awin'     => 'Awin',
    'json'     => 'Other (JSON feed)',
];

/** HTTP GET returning [httpCode, body|errorText]. Private / internal addresses are refused. */
function net_get(string $url, array $headers = []): array
{
    $host = parse_url($url, PHP_URL_HOST);
    if (!preg_match('#^https://#i', $url) || !$host) return [0, 'Only https:// URLs are allowed.'];
    foreach (gethostbynamel($host) ?: [] as $ip) if (is_blocked_ip($ip)) return [0, 'This address is not allowed.'];
    if (!function_exists('curl_init')) return [0, 'PHP curl extension is missing on the server.'];
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => array_merge(['Accept: application/json'], $headers), CURLOPT_USERAGENT => 'AdsTrackio-Import/1.0']);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($body === false) $body = curl_error($ch);
    curl_close($ch);
    return [$code, (string) $body];
}

/** Dot path into an array: "data.offers" */
function net_path($data, string $path)
{
    if ($path === '') return $data;
    foreach (explode('.', $path) as $k) {
        if (!is_array($data) || !array_key_exists($k, $data)) return null;
        $data = $data[$k];
    }
    return $data;
}
/** Set our macro params on a link: replaces the value if the param is already there, otherwise appends it. */
function net_add_params(string $url, array $params): string
{
    $frag = '';
    if (($p = strpos($url, '#')) !== false) { $frag = substr($url, $p); $url = substr($url, 0, $p); }
    [$base, $qs] = array_pad(explode('?', $url, 2), 2, '');
    $parts = $qs === '' ? [] : explode('&', $qs);
    foreach ($params as $k => $v) {
        $hit = false;
        foreach ($parts as $i => $pc) if (strtok($pc, '=') === $k) { $parts[$i] = $k . '=' . $v; $hit = true; }   // macros stay unencoded
        if (!$hit) $parts[] = $k . '=' . $v;
    }
    return $base . '?' . implode('&', $parts) . $frag;
}

/** Fetch + parse. Returns [offers[], error|null]. $cn = network_connections row. */
function net_fetch(array $cn): array
{
    $x = json_decode((string) ($cn['extra'] ?? ''), true) ?: [];
    $key = (string) $cn['api_key'];
    $aff = (string) $cn['affiliate_id'];
    switch ($cn['type']) {
        case 'tune':
            $nid = preg_replace('/[^A-Za-z0-9\-]/', '', (string) ($x['network_id'] ?? ''));
            if ($nid === '' || $key === '') return [[], 'Network ID and API key are required.'];
            [$code, $body] = net_get('https://' . $nid . '.api.hasoffers.com/Apiv3/json?' . http_build_query(['api_key' => $key, 'Target' => 'Affiliate_Offer',
                'Method' => 'findAll', 'filters' => ['status' => 'active'], 'limit' => 1000]));
            return net_parse_tune($code, $body, $x, $aff, $nid);
        case 'everflow':
            if ($key === '') return [[], 'API key is required.'];
            [$code, $body] = net_get('https://api.eflow.team/v1/affiliates/alloffers', ['X-Eflow-API-Key: ' . $key]);
            return net_parse_everflow($code, $body);
        case 'awin':
            if ($key === '' || $aff === '') return [[], 'Publisher ID and API token are required.'];
            [$code, $body] = net_get('https://api.awin.com/publishers/' . rawurlencode($aff) . '/programmes?relationship=joined', ['Authorization: Bearer ' . $key]);
            return net_parse_awin($code, $body, $aff);
        default:
            $u = (string) $cn['api_url'];
            $h = [];
            if ($key !== '') $h[] = (($x['header'] ?? '') !== '' ? $x['header'] : 'Authorization') . ': ' . (($x['header'] ?? '') !== '' ? '' : 'Bearer ') . $key;
            [$code, $body] = net_get($u, $h);
            return net_parse_json($code, $body, $x);
    }
}

function net_bad(int $code, string $body): ?string
{
    if ($code === 0) return 'Could not connect: ' . substr($body, 0, 200);
    if ($code === 401 || $code === 403) return 'The network refused the API key (HTTP ' . $code . '). Check the key and IP whitelist.';
    if ($code >= 400) return 'The network answered HTTP ' . $code . ': ' . substr(strip_tags($body), 0, 200);
    return null;
}

function net_parse_tune(int $code, string $body, array $x, string $aff, string $nid): array
{
    if ($e = net_bad($code, $body)) return [[], $e];
    $j = json_decode($body, true);
    if (!is_array($j)) return [[], 'The network did not return JSON.'];
    $resp = $j['response'] ?? [];
    if ((int) ($resp['status'] ?? 1) !== 1) return [[], 'Tune error: ' . implode('; ', array_map(fn($e) => is_array($e) ? ($e['publicMessage'] ?? json_encode($e)) : (string) $e, (array) ($resp['errors'] ?? ['unknown'])))];
    $data = $resp['data'] ?? [];
    if (isset($data['data']) && is_array($data['data'])) $data = $data['data'];   // paginated shape
    $dom = trim((string) ($x['tracking_domain'] ?? '')) ?: $nid . '.go2cloud.org';
    $dom = preg_replace('#^https?://#i', '', rtrim($dom, '/'));
    $out = [];
    foreach ((array) $data as $row) {
        $o = $row['Offer'] ?? $row;
        if (!is_array($o) || empty($o['id'])) continue;
        $out[] = ['id' => (string) $o['id'], 'name' => (string) ($o['name'] ?? 'Offer ' . $o['id']),
            'url' => 'https://' . $dom . '/aff_c?offer_id=' . rawurlencode((string) $o['id']) . '&aff_id=' . rawurlencode($aff) . '&aff_sub={click_id}&aff_sub2={pub_id}',
            'payout' => (float) ($o['default_payout'] ?? 0), 'currency' => strtoupper((string) ($o['currency'] ?? '')) ?: 'INR',
            'countries' => '', 'preview' => (string) ($o['preview_url'] ?? ''), 'description' => strip_tags((string) ($o['description'] ?? ''))];
    }
    return [$out, null];
}

function net_parse_everflow(int $code, string $body): array
{
    if ($e = net_bad($code, $body)) return [[], $e];
    $j = json_decode($body, true);
    if (!is_array($j)) return [[], 'The network did not return JSON.'];
    $out = [];
    foreach ((array) ($j['offers'] ?? []) as $o) {
        $id = (string) ($o['network_offer_id'] ?? '');
        if ($id === '') continue;
        $tu = (string) ($o['tracking_url'] ?? '');
        $pay = 0.0;
        foreach ((array) ($o['relationship']['payouts']['entries'] ?? []) as $pe) { $pay = (float) ($pe['payout_amount'] ?? 0); if ($pay) break; }
        $cc = [];
        foreach ((array) ($o['relationship']['ruleset']['countries'] ?? []) as $c) if (!empty($c['country_code'])) $cc[] = strtoupper($c['country_code']);
        $out[] = ['id' => $id, 'name' => (string) ($o['name'] ?? 'Offer ' . $id),
            'url' => $tu !== '' ? net_add_params($tu, ['sub1' => '{click_id}', 'sub2' => '{pub_id}']) : '',
            'payout' => $pay, 'currency' => strtoupper((string) ($o['currency_id'] ?? '')) ?: 'USD', 'countries' => implode(',', $cc),
            'preview' => (string) ($o['preview_url'] ?? ''), 'description' => strip_tags((string) ($o['html_description'] ?? ''))];
    }
    return [$out, null];
}

function net_parse_awin(int $code, string $body, string $aff): array
{
    if ($e = net_bad($code, $body)) return [[], $e];
    $j = json_decode($body, true);
    if (!is_array($j)) return [[], 'The network did not return JSON.'];
    $out = [];
    foreach ($j as $o) {
        if (!is_array($o) || empty($o['id'])) continue;
        $out[] = ['id' => (string) $o['id'], 'name' => (string) ($o['name'] ?? 'Programme ' . $o['id']),
            'url' => 'https://www.awin1.com/cread.php?awinmid=' . rawurlencode((string) $o['id']) . '&awinaffid=' . rawurlencode($aff) . '&clickref={click_id}&clickref2={pub_id}',
            'payout' => 0.0, 'currency' => strtoupper((string) ($o['currencyCode'] ?? '')) ?: 'GBP',
            'countries' => strtoupper((string) ($o['primaryRegion']['countryCode'] ?? '')), 'preview' => (string) ($o['displayUrl'] ?? ''), 'description' => strip_tags((string) ($o['description'] ?? ''))];
    }
    return [$out, null];
}

function net_parse_json(int $code, string $body, array $x): array
{
    if ($e = net_bad($code, $body)) return [[], $e];
    $j = json_decode($body, true);
    if (!is_array($j)) return [[], 'The feed did not return JSON.'];
    $items = net_path($j, trim((string) ($x['items_path'] ?? '')));
    if (!is_array($items)) return [[], 'No list found at "' . ($x['items_path'] ?? '') . '". Check the items path.'];
    $m = ($x['map'] ?? []) + ['id' => 'id', 'name' => 'name', 'url' => 'tracking_url', 'payout' => 'payout', 'currency' => 'currency', 'countries' => 'countries', 'preview' => 'preview_url'];
    $click = trim((string) ($x['click_param'] ?? ''));
    $out = [];
    foreach ($items as $o) {
        if (!is_array($o)) continue;
        $id = net_path($o, $m['id']);
        if ($id === null || $id === '') continue;
        $url = (string) (net_path($o, $m['url']) ?? '');
        if ($url !== '' && $click !== '' && strpos($url, '{click_id}') === false) $url = net_add_params($url, [$click => '{click_id}']);
        $cc = net_path($o, $m['countries']);
        $out[] = ['id' => (string) $id, 'name' => (string) (net_path($o, $m['name']) ?? 'Offer ' . $id), 'url' => $url,
            'payout' => (float) (net_path($o, $m['payout']) ?? 0), 'currency' => strtoupper((string) (net_path($o, $m['currency']) ?? '')) ?: 'INR',
            'countries' => strtoupper(is_array($cc) ? implode(',', $cc) : (string) ($cc ?? '')), 'preview' => (string) (net_path($o, $m['preview']) ?? ''), 'description' => ''];
    }
    return [$out, null];
}
