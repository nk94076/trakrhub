<?php
/* JSON: latest clicks for the live stream on the dashboard. ?after=<click id> */
require __DIR__ . '/../required/ui.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
if (!current_user()) { http_response_code(401); echo '[]'; exit; }
[$w, $t, $p] = scope('c');
$after = (int) ($_GET['after'] ?? 0);
$rows = db_all("SELECT cl.id, cl.timestamp, cl.gclid, cl.device_type, cl.os, cl.location, cl.is_real, c.campaign_name
                FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id
                WHERE $w AND cl.id > ? ORDER BY cl.id DESC LIMIT 20", $t . 'i', array_merge($p, [$after]));
echo json_encode(array_map(fn($r) => [
    'id' => (int) $r['id'], 'link' => $r['campaign_name'], 'g' => ($r['gclid'] ?? '') !== '',
    'meta' => trim(($r['location'] ?: 'Unknown location') . ', ' . $r['device_type'] . ', ' . $r['os']),
    'bot' => !(int) $r['is_real'], 'time' => date('H:i:s', strtotime($r['timestamp'])),
], $rows));
