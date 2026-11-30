<?php
/**
 * AdsTrackio app helpers + layout.
 * Usage at the top of a page:
 *   require __DIR__ . '/../required/ui.php';
 *   $me = require_login();
 *   ui_header('Title', 'links');  ... ui_footer();
 */
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/transparent.php';
date_default_timezone_set('Asia/Kolkata');

function h($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function url(string $path): string { return '/' . ltrim($path, '/'); }
function redirect(string $path): void { header('Location: ' . url($path)); exit; }

/* ---------- auth ---------- */
function current_user(): ?array
{
    global $conn;
    static $u = false;
    if ($u !== false) return $u;
    $u = null;
    if (!empty($_SESSION['user_id'])) {
        $st = $conn->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        if ($st) {
            $id = (int) $_SESSION['user_id'];
            $st->bind_param('i', $id);
            $st->execute();
            $u = $st->get_result()->fetch_assoc() ?: null;
        }
    }
    return $u;
}
function require_login(): array
{
    $u = current_user();
    if (!$u) redirect('a/login.php');
    if (isset($u['status']) && $u['status'] !== null && (string) $u['status'] === '0') {
        session_destroy();
        redirect('a/login.php?disabled=1');
    }
    return $u;
}
function is_admin(): bool { return (current_user()['role'] ?? '') === 'admin'; }
function require_admin(): void { if (!is_admin()) { http_response_code(403); exit('Only admins can open this page.'); } }
function display_name(array $u): string { return $u['name'] ?: ($u['username'] ?? '') ?: $u['email']; }

/* ---------- csrf + flash ---------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function check_csrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals(csrf_token(), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(400); exit('Session expired. Go back, refresh the page and try again.');
    }
}
function flash(string $msg, string $type = 'ok'): void { $_SESSION['flash'] = [$type, $msg]; }
function show_flash(): void
{
    if (!empty($_SESSION['flash'])) {
        [$t, $m] = $_SESSION['flash']; unset($_SESSION['flash']);
        echo '<div class="flash ' . h($t) . '">' . h($m) . '</div>';
    }
}

/* ---------- db helpers ---------- */
function db_all(string $sql, string $types = '', array $params = []): array
{
    global $conn;
    $st = $conn->prepare($sql);
    if (!$st) { error_log('SQL error: ' . $conn->error . ' :: ' . $sql); return []; }
    if ($types !== '') $st->bind_param($types, ...$params);
    $st->execute();
    $r = $st->get_result();
    return $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
}
function db_one(string $sql, string $types = '', array $params = []): ?array { return db_all($sql, $types, $params)[0] ?? null; }
function db_exec(string $sql, string $types = '', array $params = []): bool
{
    global $conn;
    $st = $conn->prepare($sql);
    if (!$st) { error_log('SQL error: ' . $conn->error . ' :: ' . $sql); return false; }
    if ($types !== '') $st->bind_param($types, ...$params);
    return $st->execute();
}
function table_columns(string $table): array
{
    static $cache = [];
    if (!isset($cache[$table])) {
        $cache[$table] = array_column(db_all("SHOW COLUMNS FROM `" . preg_replace('/\W/', '', $table) . "`"), 'Field');
    }
    return $cache[$table];
}
/** SQL condition limiting campaigns to the current user (admins see all). */
function scope(string $alias = 'c'): array
{
    if (is_admin()) return ['1=1', '', []];
    return ["$alias.user_id = ?", 'i', [(int) current_user()['id']]];
}
/** Load one campaign the current user may see, or 404. */
function load_link(int $id): array
{
    [$w, $t, $p] = scope('c');
    $row = db_one("SELECT c.* FROM campaigns c WHERE c.id = ? AND $w LIMIT 1", 'i' . $t, array_merge([$id], $p));
    if (!$row) { http_response_code(404); exit('Link not found.'); }
    return $row;
}
function tracking_link(array $c): string
{
    return tracker_base_url() . '/click.php?aff_id=' . (int) $c['user_id'] . '&offer_id=' . (int) $c['id'];
}
function google_template(array $c): string
{
    return tracker_base_url() . '/click.php?offer_id=' . (int) $c['id'] . '&aff_id=' . (int) $c['user_id']
        . '&sub1={gclid}&force_transparent=true&redirection_url={lpurl}';
}
function status_badge(?string $s): string
{
    $s = in_array($s, ['active', 'paused', 'pending'], true) ? $s : 'paused';
    $label = ['active' => 'Active', 'paused' => 'Paused', 'pending' => 'Paused'][$s];
    $cls = $s === 'pending' ? 'paused' : $s;
    return '<span class="badge b-' . $cls . '">' . $label . '</span>';
}

/* ---------- icons ---------- */
function icon(string $n): string
{
    $p = [
        'home' => '<path d="M3 11 12 3l9 8"/><path d="M5 10v10h14V10"/>',
        'link' => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
        'google' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 9h10M7 13h6"/>',
        'chart' => '<path d="M4 19V5M4 19h16M8 15v-4M12 15V8M16 15v-6"/>',
        'cog' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'copy' => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/>',
        'out' => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3"/>',
        'menu' => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'download' => '<path d="M12 3v12M7 10l5 5 5-5M5 21h14"/>',
    ][$n] ?? '';
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $p . '</svg>';
}
function logo_svg(): string
{
    return '<svg viewBox="0 0 32 32"><rect width="32" height="32" rx="8" fill="#1f5eff"/><path d="M8 22 14 10l4 8 2.5-4H25" fill="none" stroke="#fff" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/><circle cx="25" cy="14" r="2.2" fill="#00b37e"/></svg>';
}

/* ---------- layout ---------- */
function ui_header(string $title, string $active = '', string $sub = ''): void
{
    $u = current_user();
    $menu = [
        'dashboard' => ['Dashboard', 'dashboard.php', 'home', []],
        'links'     => ['Links', 'links/', 'link', ['links' => ['All links', 'links/'], 'links-new' => ['Create link', 'links/new.php']]],
        'google'    => ['Google Ads Setup', 'google-ads.php', 'google', []],
        'reports'   => ['Reports', 'reports/clicks.php', 'chart', ['reports-clicks' => ['Clicks', 'reports/clicks.php'], 'reports-ip' => ['IP report', 'reports/ip.php'], 'reports-gclid' => ['GCLID lookup', 'reports/gclid.php']]],
        'settings'  => ['Settings', 'settings/profile.php', 'cog', array_merge(['settings-profile' => ['My profile', 'settings/profile.php']], is_admin() ? ['settings-users' => ['Users', 'settings/users.php']] : [])],
    ];
    $group = explode('-', $active)[0];
    ?><!DOCTYPE html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> | AdsTrackio</title>
<link rel="icon" href="https://adstrackio.com/assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= url('ui/app.css') ?>?v=1">
<meta name="robots" content="noindex">
</head><body>
<div class="app">
  <aside class="side" id="side">
    <a class="brand" href="<?= url('dashboard.php') ?>"><?= logo_svg() ?>AdsTrackio</a>
    <nav class="nav">
      <?php foreach ($menu as $key => [$label, $href, $ic, $subs]): ?>
        <a href="<?= url($href) ?>" class="<?= $group === $key ? 'on' : '' ?>"><?= icon($ic) ?><?= h($label) ?></a>
        <?php if ($subs && $group === $key): ?>
          <div class="sub"><?php foreach ($subs as $sk => [$sl, $sh]): ?><a href="<?= url($sh) ?>" class="<?= ($active === $sk || ($sk === $key && $active === $key)) ? 'on' : '' ?>"><?= h($sl) ?></a><?php endforeach; ?></div>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>
    <div class="side-foot"><a href="https://adstrackio.com/docs/click-tracking/" target="_blank">Tracking docs</a> &middot; <a href="https://adstrackio.com/contact/" target="_blank">Support</a></div>
  </aside>
  <div class="main">
    <header class="top">
      <div style="display:flex;align-items:center"><button class="menu-btn" onclick="document.getElementById('side').classList.toggle('open')" aria-label="Menu"><?= icon('menu') ?></button>
        <div><h1><?= h($title) ?></h1><?php if ($sub): ?><div class="small"><?= h($sub) ?></div><?php endif; ?></div></div>
      <div class="me"><span class="who"><?= h(display_name($u)) ?><?= is_admin() ? ' &middot; Admin' : '' ?></span>
        <div class="avatar"><?= h(strtoupper(mb_substr(display_name($u), 0, 1))) ?></div>
        <a class="btn ghost sm" href="<?= url('a/logout.php') ?>" title="Log out"><?= icon('out') ?></a></div>
    </header>
    <div class="content">
<?php
    show_flash();
}

function ui_footer(): void
{
    ?>
    </div>
  </div>
</div>
<script>
document.querySelectorAll('[data-copy]').forEach(function (b) {
  b.addEventListener('click', function () {
    var el = document.getElementById(b.getAttribute('data-copy'));
    el.select(); el.setSelectionRange(0, 99999);
    (navigator.clipboard ? navigator.clipboard.writeText(el.value) : Promise.reject()).catch(function () { document.execCommand('copy'); });
    var t = b.innerHTML; b.textContent = 'Copied'; setTimeout(function () { b.innerHTML = t; }, 1400);
  });
});
document.querySelectorAll('form[data-confirm]').forEach(function (f) {
  f.addEventListener('submit', function (e) { if (!confirm(f.getAttribute('data-confirm'))) e.preventDefault(); });
});
</script>
</body></html>
<?php
}

function copy_box(string $id, string $value): string
{
    return '<div class="copy"><input type="text" id="' . h($id) . '" value="' . h($value) . '" readonly onclick="this.select()">'
        . '<button type="button" class="btn" data-copy="' . h($id) . '">' . icon('copy') . 'Copy</button></div>';
}
