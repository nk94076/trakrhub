<?php
/**
 * Dashboard widgets. Each widget: title, description, grid span (1-3), admin-only flag, render callback.
 * User order / visibility is stored in dashboard_widgets.
 */

function widget_registry(): array
{
    return [
        'clicks'        => ['Clicks', 'Clicks for today, yesterday and this month', 1, false, 'w_stat'],
        'conversions'   => ['Conversions', 'Approved conversions from your postbacks', 1, false, 'w_stat'],
        'gads_clicks'   => ['Google Ads clicks', 'Clicks that came with a Google click ID', 1, false, 'w_stat'],
        'revenue'       => ['Revenue', 'Revenue reported by your postbacks', 1, false, 'w_stat'],
        'payout'        => ['Payout', 'Payout reported by your postbacks', 1, false, 'w_stat'],
        'profit'        => ['Profit', 'Revenue minus payout', 1, false, 'w_stat'],
        'performance'   => ['Performance chart', 'Daily clicks, Google Ads clicks and conversions', 3, false, 'w_performance'],
        'top_links'     => ['Top links', 'Your best links by clicks, with conversions and earnings', 3, false, 'w_top_links'],
        'top_users'     => ['Top users', 'Team members ranked by clicks and revenue', 3, true, 'w_top_users'],
        'unique_clicks' => ['Unique clicks', 'Clicks from distinct IP addresses', 1, false, 'w_stat'],
        'bot_clicks'    => ['Bot clicks', 'Clicks from bots and crawlers, kept out of reports', 1, false, 'w_stat'],
        'epc'           => ['EPC', 'Earnings per click (revenue / clicks)', 1, false, 'w_stat'],
        'hourly'        => ['Hourly data', "Today's clicks and conversions hour by hour", 3, false, 'w_hourly'],
        'link_status'   => ['Link status', 'How many links are active or paused', 2, false, 'w_link_status'],
        'top_geo'       => ['Top countries', 'Where your clicks came from this month', 1, false, 'w_top_geo'],
        'live_clicks'   => ['Live clicks', 'Newest clicks, updated every 10 seconds', 3, false, 'w_live'],
    ];
}

/** Widgets for this user, in their order, with enabled flag. */
function user_widgets(int $uid): array
{
    $reg = widget_registry();
    $saved = [];
    foreach (db_all("SELECT widget, position, enabled FROM dashboard_widgets WHERE user_id = ? ORDER BY position", 'i', [$uid]) as $r) {
        if (isset($reg[$r['widget']])) $saved[$r['widget']] = (bool) $r['enabled'];
    }
    $out = [];
    foreach ($saved as $k => $en) $out[$k] = $en;
    foreach ($reg as $k => $_) if (!array_key_exists($k, $out)) $out[$k] = true;   // new widgets show by default
    if (!is_admin()) unset($out['top_users']);
    return $out;
}

/* ---------- shared data (computed once) ---------- */
function dash_data(): array
{
    static $d = null;
    if ($d !== null) return $d;
    [$w, $t, $p] = scope('c');
    $T = date('Y-m-d'); $Y = date('Y-m-d', strtotime('-1 day')); $M = date('Y-m-01');
    $from = min($Y, $M);
    $c = db_one("SELECT
        SUM(cl.is_real = 1 AND cl.timestamp >= ?) ct, SUM(cl.is_real = 1 AND cl.timestamp >= ? AND cl.timestamp < ?) cy, SUM(cl.is_real = 1 AND cl.timestamp >= ?) cm,
        SUM(cl.is_real = 1 AND cl.gclid <> '' AND cl.timestamp >= ?) gt, SUM(cl.is_real = 1 AND cl.gclid <> '' AND cl.timestamp >= ? AND cl.timestamp < ?) gy, SUM(cl.is_real = 1 AND cl.gclid <> '' AND cl.timestamp >= ?) gm,
        SUM(cl.is_real = 0 AND cl.timestamp >= ?) bt, SUM(cl.is_real = 0 AND cl.timestamp >= ? AND cl.timestamp < ?) bty, SUM(cl.is_real = 0 AND cl.timestamp >= ?) bm,
        COUNT(DISTINCT IF(cl.is_real = 1 AND cl.timestamp >= ?, cl.ip_address, NULL)) ut,
        COUNT(DISTINCT IF(cl.is_real = 1 AND cl.timestamp >= ? AND cl.timestamp < ?, cl.ip_address, NULL)) uy,
        COUNT(DISTINCT IF(cl.is_real = 1 AND cl.timestamp >= ?, cl.ip_address, NULL)) um
      FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id WHERE $w AND cl.timestamp >= ?",
      str_repeat('s', 16) . $t . 's', array_merge([$T, $Y, $T, $M, $T, $Y, $T, $M, $T, $Y, $T, $M, $T, $Y, $T, $M], $p, [$from])) ?? [];
    $v = db_one("SELECT
        SUM(cv.created_at >= ?) nt, SUM(cv.created_at >= ? AND cv.created_at < ?) ny, SUM(cv.created_at >= ?) nm,
        SUM(IF(cv.created_at >= ?, cv.revenue, 0)) rt, SUM(IF(cv.created_at >= ? AND cv.created_at < ?, cv.revenue, 0)) ry, SUM(IF(cv.created_at >= ?, cv.revenue, 0)) rm,
        SUM(IF(cv.created_at >= ?, cv.payout, 0)) pt, SUM(IF(cv.created_at >= ? AND cv.created_at < ?, cv.payout, 0)) py, SUM(IF(cv.created_at >= ?, cv.payout, 0)) pm
      FROM conversions cv JOIN campaigns c ON c.id = cv.campaign_id WHERE $w AND cv.status = 'approved' AND cv.created_at >= ?",
      str_repeat('s', 12) . $t . 's', array_merge([$T, $Y, $T, $M, $T, $Y, $T, $M, $T, $Y, $T, $M], $p, [$from])) ?? [];
    $f = fn($a, $k) => (float) ($a[$k] ?? 0);
    $epc = fn($r, $cl) => $cl > 0 ? $r / $cl : 0;
    $d = [
        'clicks'        => [$f($c, 'ct'), $f($c, 'cy'), $f($c, 'cm')],
        'gads_clicks'   => [$f($c, 'gt'), $f($c, 'gy'), $f($c, 'gm')],
        'bot_clicks'    => [$f($c, 'bt'), $f($c, 'bty'), $f($c, 'bm')],
        'unique_clicks' => [$f($c, 'ut'), $f($c, 'uy'), $f($c, 'um')],
        'conversions'   => [$f($v, 'nt'), $f($v, 'ny'), $f($v, 'nm')],
        'revenue'       => [$f($v, 'rt'), $f($v, 'ry'), $f($v, 'rm')],
        'payout'        => [$f($v, 'pt'), $f($v, 'py'), $f($v, 'pm')],
        'profit'        => [$f($v, 'rt') - $f($v, 'pt'), $f($v, 'ry') - $f($v, 'py'), $f($v, 'rm') - $f($v, 'pm')],
    ];
    $d['epc'] = [$epc($d['revenue'][0], $d['clicks'][0]), $epc($d['revenue'][1], $d['clicks'][1]), $epc($d['revenue'][2], $d['clicks'][2])];
    return $d;
}

/* ---------- renderers ---------- */
function w_stat(string $key, string $title): string
{
    $style = [
        'clicks' => ['click', '#2F7BF5', 'n'], 'conversions' => ['bolt', '#16A34A', 'n'], 'gads_clicks' => ['ads', '#5B3DF5', 'n'],
        'revenue' => ['bars', '#0EA5A4', 'm'], 'payout' => ['users', '#F97316', 'm'], 'profit' => ['chart', '#16A34A', 'm'],
        'unique_clicks' => ['user', '#2F7BF5', 'n'], 'bot_clicks' => ['shield', '#D23C3C', 'n'], 'epc' => ['bars', '#5B3DF5', 'e'],
    ][$key];
    [$ic, $col, $fmt] = $style;
    $vals = dash_data()[$key];
    $show = fn($v) => $fmt === 'm' ? money($v) : ($fmt === 'e' ? '&#8377;' . number_format($v, 3) : fmt_n($v));
    $h = '<div class="wstat" style="--wc:' . $col . '"><div class="wstat-h"><span class="wic">' . icon($ic) . '</span>' . h($title) . '</div><div class="wstat-r">';
    foreach (['Today', 'Yesterday', 'This month'] as $i => $lbl) $h .= '<div><span>' . $lbl . '</span><b>' . $show($vals[$i]) . '</b></div>';
    return $h . '</div></div>';
}

function w_performance(): string
{
    [$w, $t, $p] = scope('c');
    $range = (int) ($_GET['range'] ?? 14); if (!in_array($range, [7, 14, 30, 90], true)) $range = 14;
    $rows = db_all("SELECT DATE(cl.timestamp) d, COUNT(*) n, SUM(cl.gclid <> '') g FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id
                    WHERE $w AND cl.is_real = 1 AND cl.timestamp >= CURDATE() - INTERVAL ? DAY GROUP BY DATE(cl.timestamp)", $t . 'i', array_merge($p, [$range - 1]));
    $conv = db_all("SELECT DATE(cv.created_at) d, COUNT(*) n FROM conversions cv JOIN campaigns c ON c.id = cv.campaign_id
                    WHERE $w AND cv.status = 'approved' AND cv.created_at >= CURDATE() - INTERVAL ? DAY GROUP BY DATE(cv.created_at)", $t . 'i', array_merge($p, [$range - 1]));
    $sel = '<form method="get" class="range-select">' . icon('calendar') . '<select name="range" onchange="this.form.submit()" aria-label="Date range">'
         . implode('', array_map(fn($d) => '<option value="' . $d . '"' . ($range === $d ? ' selected' : '') . '>Last ' . $d . ' days</option>', [7, 14, 30, 90])) . '</select></form>';
    $nc = array_sum(array_column($conv, 'n'));
    return '<div class="panel-head"><div class="ph">' . icon('bars') . '<div><h2>Performance</h2><p>Real clicks per day' . ($nc ? ', with ' . fmt_n($nc) . ' conversions in this period' : '') . '</p></div></div>'
         . '<div class="actions"><div class="legend"><span><i style="background:#5B3DF5"></i>All clicks</span><span><i style="background:#2F9BF5"></i>Google Ads</span></div>' . $sel . '</div></div>'
         . '<div class="chart-wrap">' . area_chart(day_series($rows, $range, 'n'), day_series($rows, $range, 'g'), '#5B3DF5', '#2F9BF5', 1400, 300) . '</div>';
}

function link_table(array $rows): string
{
    if (!$rows) return '<div class="empty" style="padding:30px"><p style="margin:0">No clicks in this period.</p></div>';
    $h = '<div class="tbl-scroll"><table class="tbl"><thead><tr><th>Link</th><th class="num">Clicks</th><th class="num">Conversions</th><th class="num">CR %</th><th class="num">EPC</th><th class="num">Revenue</th><th class="num">Payout</th><th class="num">Profit</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $cl = (int) $r['clicks']; $cv = (int) $r['conv']; $rv = (float) $r['rev']; $po = (float) $r['pay'];
        $h .= '<tr><td><div style="display:flex;gap:12px;align-items:center"><span class="row-ic">' . icon('link') . '</span><a class="cell-title" href="' . url('links/view.php?id=' . (int) $r['id']) . '">' . h($r['campaign_name']) . '</a></div></td>'
            . '<td class="num"><b>' . fmt_n($cl) . '</b></td><td class="num">' . fmt_n($cv) . '</td><td class="num">' . ($cl ? number_format($cv / $cl * 100, 2) : '0.00') . '%</td>'
            . '<td class="num">&#8377;' . ($cl ? number_format($rv / $cl, 3) : '0.000') . '</td><td class="num">' . money($rv) . '</td><td class="num">' . money($po) . '</td><td class="num"><b>' . money($rv - $po) . '</b></td></tr>';
    }
    return $h . '</tbody></table></div>';
}

function period_tabs(string $id, array $panels): string
{
    $tabs = ''; $body = ''; $i = 0;
    foreach ($panels as $label => $html) {
        $tabs .= '<a href="#" class="' . ($i === 0 ? 'on' : '') . '" data-tab="' . $id . $i . '">' . h($label) . '</a>';
        $body .= '<div id="' . $id . $i . '"' . ($i ? ' hidden' : '') . '>' . $html . '</div>';
        $i++;
    }
    return '<div class="seg wtabs" data-group="' . $id . '">' . $tabs . '</div>' . $body;
}

function periods(): array
{
    return ['Today' => [date('Y-m-d'), date('Y-m-d', strtotime('+1 day'))], 'Yesterday' => [date('Y-m-d', strtotime('-1 day')), date('Y-m-d')],
            'Last 7 days' => [date('Y-m-d', strtotime('-6 days')), date('Y-m-d', strtotime('+1 day'))], 'This month' => [date('Y-m-01'), date('Y-m-d', strtotime('+1 day'))]];
}

function w_top_links(): string
{
    [$w, $t, $p] = scope('c');
    $panels = [];
    foreach (periods() as $label => [$a, $b]) {
        $rows = db_all("SELECT c.id, c.campaign_name,
                (SELECT COUNT(*) FROM click_logs cl WHERE cl.campaign_id = c.id AND cl.is_real = 1 AND cl.timestamp >= ? AND cl.timestamp < ?) clicks,
                (SELECT COUNT(*) FROM conversions cv WHERE cv.campaign_id = c.id AND cv.status = 'approved' AND cv.created_at >= ? AND cv.created_at < ?) conv,
                (SELECT COALESCE(SUM(revenue),0) FROM conversions cv WHERE cv.campaign_id = c.id AND cv.status = 'approved' AND cv.created_at >= ? AND cv.created_at < ?) rev,
                (SELECT COALESCE(SUM(payout),0) FROM conversions cv WHERE cv.campaign_id = c.id AND cv.status = 'approved' AND cv.created_at >= ? AND cv.created_at < ?) pay
              FROM campaigns c WHERE $w HAVING clicks > 0 OR conv > 0 ORDER BY clicks DESC, rev DESC LIMIT 10",
              'ssssssss' . $t, array_merge([$a, $b, $a, $b, $a, $b, $a, $b], $p));
        $panels[$label] = link_table($rows);
    }
    return '<div class="panel-head"><div class="ph">' . icon('link') . '<div><h2>Top links</h2><p>Top 10 by clicks</p></div></div><a class="btn ghost sm" href="' . url('links/') . '">All links' . icon('arrow') . '</a></div>'
         . '<div class="panel-body" style="padding-bottom:0">' . period_tabs('tl', $panels) . '</div>';
}

function w_top_users(): string
{
    $panels = [];
    foreach (periods() as $label => [$a, $b]) {
        $rows = db_all("SELECT u.id, COALESCE(NULLIF(u.name,''), u.email) n,
                (SELECT COUNT(*) FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id WHERE c.user_id = u.id AND cl.is_real = 1 AND cl.timestamp >= ? AND cl.timestamp < ?) clicks,
                (SELECT COUNT(*) FROM conversions cv WHERE cv.user_id = u.id AND cv.status = 'approved' AND cv.created_at >= ? AND cv.created_at < ?) conv,
                (SELECT COALESCE(SUM(revenue),0) FROM conversions cv WHERE cv.user_id = u.id AND cv.status = 'approved' AND cv.created_at >= ? AND cv.created_at < ?) rev,
                (SELECT COALESCE(SUM(payout),0) FROM conversions cv WHERE cv.user_id = u.id AND cv.status = 'approved' AND cv.created_at >= ? AND cv.created_at < ?) pay
              FROM users u WHERE " . tenant_users_sql('u.') . " HAVING clicks > 0 OR conv > 0 ORDER BY clicks DESC LIMIT 10", 'ssssssss', [$a, $b, $a, $b, $a, $b, $a, $b]);
        if (!$rows) { $panels[$label] = '<div class="empty" style="padding:30px"><p style="margin:0">No activity in this period.</p></div>'; continue; }
        $h = '<div class="tbl-scroll"><table class="tbl"><thead><tr><th>User</th><th class="num">Clicks</th><th class="num">Conversions</th><th class="num">CR %</th><th class="num">Revenue</th><th class="num">Payout</th><th class="num">Profit</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $cl = (int) $r['clicks']; $cv = (int) $r['conv'];
            $h .= '<tr><td><div style="display:flex;gap:10px;align-items:center"><div class="avatar" style="width:28px;height:28px;flex-basis:28px;font-size:12px">' . h(strtoupper(mb_substr($r['n'], 0, 1))) . '</div><b>' . h($r['n']) . '</b></div></td>'
                . '<td class="num"><b>' . fmt_n($cl) . '</b></td><td class="num">' . fmt_n($cv) . '</td><td class="num">' . ($cl ? number_format($cv / $cl * 100, 2) : '0.00') . '%</td>'
                . '<td class="num">' . money($r['rev']) . '</td><td class="num">' . money($r['pay']) . '</td><td class="num"><b>' . money($r['rev'] - $r['pay']) . '</b></td></tr>';
        }
        $panels[$label] = $h . '</tbody></table></div>';
    }
    return '<div class="panel-head"><div class="ph">' . icon('users') . '<div><h2>Top users</h2><p>Team members by clicks</p></div></div></div>'
         . '<div class="panel-body" style="padding-bottom:0">' . period_tabs('tu', $panels) . '</div>';
}

function w_hourly(): string
{
    [$w, $t, $p] = scope('c');
    $cl = []; foreach (db_all("SELECT HOUR(cl.timestamp) hr, COUNT(*) n FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id WHERE $w AND cl.is_real = 1 AND cl.timestamp >= CURDATE() GROUP BY hr", $t, $p) as $r) $cl[(int) $r['hr']] = (int) $r['n'];
    $cv = []; foreach (db_all("SELECT HOUR(cv.created_at) hr, COUNT(*) n, SUM(cv.revenue) rv, SUM(cv.payout) po FROM conversions cv JOIN campaigns c ON c.id = cv.campaign_id WHERE $w AND cv.status = 'approved' AND cv.created_at >= CURDATE() GROUP BY hr", $t, $p) as $r) $cv[(int) $r['hr']] = $r;
    $now = (int) date('G'); $max = max(1, max($cl ?: [0]));
    $h = '<div class="panel-head"><div class="ph">' . icon('calendar') . '<div><h2>Hourly data</h2><p>Today, ' . h(date('d M Y')) . '</p></div></div></div><div class="tbl-scroll" style="max-height:380px"><table class="tbl"><thead><tr><th>Hour</th><th class="num">Clicks</th><th style="width:26%"></th><th class="num">Conversions</th><th class="num">CR %</th><th class="num">Revenue</th><th class="num">Profit</th></tr></thead><tbody>';
    for ($hr = $now; $hr >= 0; $hr--) {
        $c = $cl[$hr] ?? 0; $v = $cv[$hr] ?? ['n' => 0, 'rv' => 0, 'po' => 0];
        $h .= '<tr><td><b>' . sprintf('%02d:00', $hr) . '</b></td><td class="num">' . fmt_n($c) . '</td><td><div class="minibar"><i style="width:' . round($c / $max * 100) . '%"></i></div></td>'
            . '<td class="num">' . fmt_n($v['n']) . '</td><td class="num">' . ($c ? number_format($v['n'] / $c * 100, 2) : '0.00') . '%</td><td class="num">' . money($v['rv']) . '</td><td class="num">' . money($v['rv'] - $v['po']) . '</td></tr>';
    }
    return $h . '</tbody></table></div>';
}

function w_link_status(): string
{
    [$w, $t, $p] = scope('c');
    $r = db_one("SELECT SUM(c.status = 'active') a, SUM(c.status <> 'active') pz, COUNT(*) n,
                  SUM(EXISTS(SELECT 1 FROM click_logs cl WHERE cl.campaign_id = c.id AND cl.timestamp >= CURDATE() - INTERVAL 6 DAY)) live,
                  SUM(c.status = 'active' AND NOT EXISTS(SELECT 1 FROM click_logs cl WHERE cl.campaign_id = c.id AND cl.timestamp >= CURDATE() - INTERVAL 6 DAY)) idle
                 FROM campaigns c WHERE $w", $t, $p) ?? [];
    $box = fn($n, $l, $c, $href) => '<a class="sbox" href="' . url($href) . '" style="--sc:' . $c . '"><b>' . fmt_n($n) . '</b><span>' . $l . '</span></a>';
    return '<div class="panel-head"><div class="ph">' . icon('link') . '<div><h2>Link status</h2><p>All your links at a glance</p></div></div></div><div class="panel-body"><div class="sboxes">'
         . $box($r['a'] ?? 0, 'Active', '#16A34A', 'links/?status=active') . $box($r['pz'] ?? 0, 'Paused', '#F59E0B', 'links/?status=paused')
         . $box($r['live'] ?? 0, 'Got clicks this week', '#5B3DF5', 'links/') . $box($r['idle'] ?? 0, 'Active, no clicks this week', '#D23C3C', 'links/?status=active')
         . '</div></div>';
}

function w_top_geo(): string
{
    [$w, $t, $p] = scope('c');
    $rows = db_all("SELECT IF(cl.location = '' OR cl.location IS NULL, '??', SUBSTRING_INDEX(cl.location, ', ', -1)) k, COUNT(*) n
                    FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id WHERE $w AND cl.is_real = 1 AND cl.timestamp >= ?
                    GROUP BY k ORDER BY n DESC", $t . 's', array_merge($p, [date('Y-m-01')]));
    $head = '<div class="panel-head"><div class="ph">' . icon('search') . '<div><h2>Top countries</h2><p>This month</p></div></div></div>';
    if (!$rows) return $head . '<div class="empty" style="padding:30px"><p style="margin:0">No clicks this month yet.</p></div>';
    $top = array_slice($rows, 0, 5); $other = array_sum(array_column(array_slice($rows, 5), 'n'));
    if ($other) $top[] = ['k' => 'Other', 'n' => $other];
    $total = array_sum(array_column($top, 'n'));
    $cols = ['#5B3DF5', '#2F9BF5', '#16A34A', '#F59E0B', '#EC4899', '#94A3B8'];
    $names = ['IN' => 'India', 'AE' => 'UAE', 'US' => 'United States', 'GB' => 'United Kingdom', 'SG' => 'Singapore', 'SA' => 'Saudi Arabia', 'CA' => 'Canada', 'AU' => 'Australia', 'NP' => 'Nepal', 'BD' => 'Bangladesh', '??' => 'Unknown'];
    $svg = '<svg viewBox="0 0 42 42" class="donut" aria-hidden="true"><circle cx="21" cy="21" r="15.9" fill="none" stroke="#EEF0F6" stroke-width="6"/>';
    $off = 25; $leg = '';
    foreach ($top as $i => $r) {
        $pct = $r['n'] / $total * 100;
        $svg .= '<circle cx="21" cy="21" r="15.9" fill="none" stroke="' . $cols[$i] . '" stroke-width="6" stroke-dasharray="' . round($pct, 2) . ' ' . round(100 - $pct, 2) . '" stroke-dashoffset="' . round($off, 2) . '"/>';
        $off -= $pct;
        $leg .= '<li><i style="background:' . $cols[$i] . '"></i><span>' . h($names[$r['k']] ?? $r['k']) . '</span><b>' . round($pct) . '%</b></li>';
    }
    $svg .= '<text x="21" y="20" text-anchor="middle" font-size="5.2" font-weight="800" fill="currentColor">' . fmt_n($total) . '</text><text x="21" y="26" text-anchor="middle" font-size="2.8" fill="#7A8799">clicks</text></svg>';
    return $head . '<div class="panel-body geo">' . $svg . '<ul class="geo-leg">' . $leg . '</ul></div>';
}

function w_live(): string
{
    [$w, $t, $p] = scope('c');
    $stream = db_all("SELECT cl.id, cl.timestamp, cl.gclid, cl.device_type, cl.os, cl.location, cl.is_real, c.campaign_name FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id WHERE $w ORDER BY cl.id DESC LIMIT 10", $t, $p);
    $GLOBALS['live_last_id'] = (int) ($stream[0]['id'] ?? 0);
    $h = '<div class="panel-head"><div class="ph">' . icon('bolt') . '<div><h2>Live clicks</h2><p>Updates every 10 seconds</p></div></div><span class="pill live"><span class="dot"></span>Live</span></div><ul class="stream" id="stream" style="height:auto;max-height:360px">';
    foreach ($stream as $r) {
        $g = ($r['gclid'] ?? '') !== '';
        $h .= '<li><span class="src ' . ($g ? 'g' : 'd') . '">' . ($g ? 'G' : 'D') . '</span><div class="what"><b>' . h($r['campaign_name']) . '</b><span>' . h(($r['location'] ?: 'Unknown location') . ', ' . $r['device_type'] . ', ' . $r['os']) . (!$r['is_real'] ? ' (bot)' : '') . '</span></div><time>' . h(date('d M, H:i:s', strtotime($r['timestamp']))) . '</time></li>';
    }
    if (!$stream) $h .= '<li id="stream-empty" style="display:block;color:var(--muted)">No clicks yet. Open one of your tracking links and watch it arrive here.</li>';
    return $h . '</ul>';
}
