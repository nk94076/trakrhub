<?php
require __DIR__ . '/../required/ui.php';
$me = require_login();
if (!is_owner()) { http_response_code(403); exit('Only the owner can view login activity.'); }

$rows = db_all("SELECT l.*, u.name, u.role FROM login_logs l LEFT JOIN users u ON u.id = l.user_id ORDER BY l.login_at DESC LIMIT 300");

function dur_human(?string $a, ?string $b): string
{
    if (!$a || !$b) return '—';
    $s = max(0, strtotime($b) - strtotime($a));
    if ($s < 60) return $s . 's';
    if ($s < 3600) return floor($s / 60) . 'm ' . ($s % 60) . 's';
    if ($s < 86400) return floor($s / 3600) . 'h ' . floor(($s % 3600) / 60) . 'm';
    return floor($s / 86400) . 'd ' . floor(($s % 86400) / 3600) . 'h';
}

ui_header('Login activity', 'settings-logins');
page_head('Login activity', 'Every login across all accounts — who, when, how long, from which IP and where. Owner only.');
?>
<section class="panel">
  <?php if (!$rows): ?><div class="empty" style="padding:26px">No logins recorded yet.</div>
  <?php else: ?><div class="tbl-scroll"><table class="tbl">
    <thead><tr><th>User</th><th>Logged in</th><th>Session</th><th>IP address</th><th>Location</th><th>Network</th></tr></thead>
    <tbody><?php foreach ($rows as $r):
        $loc = array_filter([$r['city'] ?? '', $r['region'] ?? '', $r['country'] ?? '']);
    ?><tr>
      <td><span class="cell-title"><?= h($r['name'] ?: $r['email']) ?></span><span class="small"><?= h($r['email']) ?> · <?= h(role_label($r['role'] ? ((in_array(strtolower($r['email']), owner_emails(), true)) ? 'owner' : $r['role']) : 'client')) ?></span></td>
      <td class="small"><?= h($r['login_at']) ?></td>
      <td class="small"><?= h(dur_human($r['login_at'] ?? null, $r['last_seen_at'] ?? null)) ?></td>
      <td class="small" style="font-family:var(--mono,monospace)"><?= h($r['ip'] ?: '—') ?></td>
      <td class="small"><?= $loc ? h(implode(', ', $loc)) : '<span class="small">Unknown</span>' ?></td>
      <td class="small"><?= h($r['isp'] ?: '—') ?></td>
    </tr><?php endforeach; ?></tbody>
  </table></div>
  <p class="small" style="padding:10px 2px 0">Session length = time between login and the user's last seen page. "Logged in" is in server time.</p>
  <?php endif; ?>
</section>
<?php ui_footer();
