<?php
/**
 * Adzvio app helpers + layout.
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
require_once __DIR__ . '/rules.php';
date_default_timezone_set('Asia/Kolkata');
// Click times are stored in IST by PHP; make MySQL's CURDATE()/NOW() use IST too.
if (isset($conn) && $conn instanceof mysqli && !$conn->connect_error) { @$conn->query("SET time_zone = '+05:30'"); }

/** Create / upgrade tables added by newer versions. Runs once per session. */
function add_column(string $table, string $col, string $def): void
{
    global $conn;
    $r = $conn->query("SHOW COLUMNS FROM `$table` LIKE '" . $conn->real_escape_string($col) . "'");
    if ($r && $r->num_rows === 0) $conn->query("ALTER TABLE `$table` ADD COLUMN `$col` $def");
}
function ensure_tables(): void
{
    global $conn;
    if (!empty($_SESSION['tables_v9'] ?? null)) return;
    $conn->query("CREATE TABLE IF NOT EXISTS conversions (
        id INT AUTO_INCREMENT PRIMARY KEY, click_log_id INT NULL, campaign_id INT NOT NULL, user_id INT NOT NULL,
        payout DECIMAL(12,2) NOT NULL DEFAULT 0, revenue DECIMAL(12,2) NOT NULL DEFAULT 0, sale_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
        currency VARCHAR(8) NOT NULL DEFAULT 'INR', txn_id VARCHAR(120) NULL, status VARCHAR(20) NOT NULL DEFAULT 'approved',
        ip VARCHAR(45) NULL, created_at DATETIME NOT NULL,
        UNIQUE KEY uniq_txn (campaign_id, txn_id), KEY k_click (click_log_id), KEY k_user_time (user_id, created_at), KEY k_camp_time (campaign_id, created_at)
    ) DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS postback_tokens (user_id INT PRIMARY KEY, token CHAR(32) NOT NULL UNIQUE) DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS dashboard_widgets (user_id INT NOT NULL, widget VARCHAR(40) NOT NULL, position INT NOT NULL DEFAULT 0,
        enabled TINYINT(1) NOT NULL DEFAULT 1, PRIMARY KEY (user_id, widget)) DEFAULT CHARSET=utf8mb4");
    // v2: network model
    $conn->query("CREATE TABLE IF NOT EXISTS advertisers (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(150) NOT NULL, company VARCHAR(150) NULL,
        email VARCHAR(150) NULL, website VARCHAR(255) NULL, manager_id INT NULL, status VARCHAR(20) NOT NULL DEFAULT 'active', notes TEXT NULL,
        created_at DATETIME NOT NULL) DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS publisher_settings (user_id INT PRIMARY KEY, postback_url TEXT NULL, postback_status VARCHAR(20) NOT NULL DEFAULT 'approved',
        traffic_source VARCHAR(255) NULL, manager_id INT NULL) DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS campaign_access (campaign_id INT NOT NULL, pub_id INT NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'pending',
        message TEXT NULL, created_at DATETIME NOT NULL, PRIMARY KEY (campaign_id, pub_id), KEY k_pub (pub_id)) DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS postback_logs (id INT AUTO_INCREMENT PRIMARY KEY, direction VARCHAR(4) NOT NULL, conversion_id INT NULL,
        campaign_id INT NULL, pub_id INT NULL, url TEXT NULL, http_code INT NULL, response VARCHAR(500) NULL, created_at DATETIME NOT NULL,
        KEY k_time (created_at), KEY k_pub (pub_id)) DEFAULT CHARSET=utf8mb4");
    foreach ([
        'objective' => "VARCHAR(20) NOT NULL DEFAULT 'conversions'", 'advertiser_id' => 'INT NULL', 'preview_url' => 'TEXT NULL',
        'tracking_method' => "VARCHAR(10) NOT NULL DEFAULT 's2s'", 'visibility' => "VARCHAR(12) NOT NULL DEFAULT 'public'",
        'revenue_type' => "VARCHAR(10) NOT NULL DEFAULT 'fixed'", 'currency' => "VARCHAR(8) NOT NULL DEFAULT 'INR'",
        'revenue' => 'DECIMAL(12,2) NOT NULL DEFAULT 0', 'payout' => 'DECIMAL(12,2) NOT NULL DEFAULT 0',
        'goal_name' => "VARCHAR(80) NOT NULL DEFAULT 'Default'", 'geo_coverage' => 'VARCHAR(255) NULL', 'allowed_channels' => 'VARCHAR(255) NULL',
        'external_offer_id' => 'VARCHAR(100) NULL', 'app_name' => 'VARCHAR(150) NULL', 'conversion_flow' => 'TEXT NULL',
        'unique_click_hours' => 'INT NOT NULL DEFAULT 168', 'hold_days' => 'INT NOT NULL DEFAULT 0',
        'hold_status' => "VARCHAR(10) NOT NULL DEFAULT 'approved'", 'start_at' => 'DATETIME NULL', 'end_at' => 'DATETIME NULL',
    ] as $c => $d) add_column('campaigns', $c, $d);
    foreach (['pub_id' => 'INT NULL', 'source' => 'VARCHAR(150) NULL', 'p1' => 'VARCHAR(255) NULL', 'p2' => 'VARCHAR(255) NULL',
              'p3' => 'VARCHAR(255) NULL', 'p4' => 'VARCHAR(255) NULL', 'p5' => 'VARCHAR(255) NULL', 'is_unique' => 'TINYINT(1) NOT NULL DEFAULT 1'] as $c => $d)
        add_column('click_logs', $c, $d);
    foreach (['pub_id' => 'INT NULL', 'pub_payout' => 'DECIMAL(12,2) NOT NULL DEFAULT 0', 'goal' => 'VARCHAR(80) NULL',
              'note' => 'VARCHAR(255) NULL', 'method' => "VARCHAR(10) NOT NULL DEFAULT 's2s'"] as $c => $d)
        add_column('conversions', $c, $d);
    $r = $conn->query("SHOW INDEX FROM click_logs WHERE Key_name = 'k_pub'");
    if ($r && $r->num_rows === 0) $conn->query("ALTER TABLE click_logs ADD INDEX k_pub (pub_id)");
    // v3: caps, fallback, anti-fraud, smart links, invoices
    $conn->query("CREATE TABLE IF NOT EXISTS account_settings (user_id INT NOT NULL, k VARCHAR(40) NOT NULL, v TEXT NULL, PRIMARY KEY (user_id, k)) DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS caps (id INT AUTO_INCREMENT PRIMARY KEY, campaign_id INT NOT NULL, pub_id INT NULL,
        metric VARCHAR(12) NOT NULL DEFAULT 'conversions', period VARCHAR(10) NOT NULL DEFAULT 'daily', cap_value DECIMAL(14,2) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL, KEY k_camp (campaign_id)) DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS smart_links (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, name VARCHAR(150) NOT NULL,
        token VARCHAR(16) NOT NULL UNIQUE, fallback_url TEXT NULL, status VARCHAR(10) NOT NULL DEFAULT 'active', created_at DATETIME NOT NULL,
        KEY k_user (user_id)) DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS smart_link_offers (id INT AUTO_INCREMENT PRIMARY KEY, smart_link_id INT NOT NULL, campaign_id INT NOT NULL,
        weight INT NOT NULL DEFAULT 1, countries VARCHAR(255) NULL, devices VARCHAR(20) NOT NULL DEFAULT 'all', KEY k_sl (smart_link_id)) DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS invoices (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, party_type VARCHAR(12) NOT NULL,
        party_id INT NOT NULL, number VARCHAR(30) NOT NULL, period_from DATE NOT NULL, period_to DATE NOT NULL, currency VARCHAR(8) NOT NULL DEFAULT 'INR',
        subtotal DECIMAL(14,2) NOT NULL DEFAULT 0, tax_pct DECIMAL(5,2) NOT NULL DEFAULT 0, tax DECIMAL(14,2) NOT NULL DEFAULT 0,
        total DECIMAL(14,2) NOT NULL DEFAULT 0, status VARCHAR(10) NOT NULL DEFAULT 'draft', notes TEXT NULL, issued_at DATE NOT NULL,
        due_at DATE NULL, paid_at DATETIME NULL, created_at DATETIME NOT NULL, KEY k_user (user_id), KEY k_party (party_type, party_id)) DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS invoice_items (id INT AUTO_INCREMENT PRIMARY KEY, invoice_id INT NOT NULL, description VARCHAR(255) NOT NULL,
        qty DECIMAL(14,2) NOT NULL DEFAULT 1, rate DECIMAL(14,4) NOT NULL DEFAULT 0, amount DECIMAL(14,2) NOT NULL DEFAULT 0, KEY k_inv (invoice_id)) DEFAULT CHARSET=utf8mb4");
    add_column('campaigns', 'fallback_url', 'TEXT NULL');
    add_column('click_logs', 'reject_reason', 'VARCHAR(40) NULL');
    add_column('click_logs', 'smart_link_id', 'INT NULL');
    add_column('click_logs', 'gbraid', 'VARCHAR(255) NULL');
    add_column('click_logs', 'wbraid', 'VARCHAR(255) NULL');
    foreach (['k_camp_time' => '(campaign_id, timestamp)', 'k_ip_time' => '(ip_address(45), timestamp)', 'k_gclid' => '(gclid(64))'] as $ix => $cols) {
        $r = $conn->query("SHOW INDEX FROM click_logs WHERE Key_name = '$ix'");
        if ($r && $r->num_rows === 0) $conn->query("ALTER TABLE click_logs ADD INDEX $ix $cols");
    }
    $_SESSION['tables_v3'] = 1;
    // v4: creatives, coupons, network import, billing plans
    $conn->query("CREATE TABLE IF NOT EXISTS creatives (id INT AUTO_INCREMENT PRIMARY KEY, campaign_id INT NOT NULL, type VARCHAR(10) NOT NULL DEFAULT 'image',
        name VARCHAR(150) NOT NULL, file VARCHAR(255) NULL, width INT NULL, height INT NULL, body TEXT NULL, status VARCHAR(10) NOT NULL DEFAULT 'active',
        created_at DATETIME NOT NULL, KEY k_camp (campaign_id)) DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS coupons (id INT AUTO_INCREMENT PRIMARY KEY, campaign_id INT NOT NULL, code VARCHAR(60) NOT NULL, pub_id INT NULL,
        description VARCHAR(255) NULL, status VARCHAR(10) NOT NULL DEFAULT 'active', starts_at DATE NULL, ends_at DATE NULL, created_at DATETIME NOT NULL,
        UNIQUE KEY uniq_code (campaign_id, code), KEY k_pub (pub_id)) DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS network_connections (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, type VARCHAR(12) NOT NULL,
        name VARCHAR(120) NOT NULL, api_url VARCHAR(255) NULL, api_key TEXT NULL, affiliate_id VARCHAR(80) NULL, extra TEXT NULL,
        advertiser_id INT NULL, last_sync DATETIME NULL, created_at DATETIME NOT NULL, KEY k_user (user_id)) DEFAULT CHARSET=utf8mb4");
    add_column('campaigns', 'network_id', 'INT NULL');
    add_column('users', 'plan', "VARCHAR(20) NOT NULL DEFAULT 'free'");
    add_column('users', 'plan_until', 'DATE NULL');
    // older databases may have a fixed list of roles; 'super_admin' has to fit
    $rt = $conn->query("SHOW COLUMNS FROM users LIKE 'role'");
    if ($rt && stripos((string) ($rt->fetch_assoc()['Type'] ?? ''), 'enum') === 0) $conn->query("ALTER TABLE users MODIFY role VARCHAR(20) DEFAULT 'client'");
    // v6: role hierarchy (owner/super_admin/admin/team), tenant isolation, approval, login audit
    add_column('users', 'created_by', 'INT NULL');
    add_column('users', 'tenant_id', 'INT NULL');
    add_column('users', 'approved', 'TINYINT NOT NULL DEFAULT 1'); // existing users stay approved
    $conn->query("CREATE TABLE IF NOT EXISTS login_logs (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL,
        email VARCHAR(190) NOT NULL, ip VARCHAR(64) NULL, user_agent VARCHAR(255) NULL,
        country VARCHAR(80) NULL, region VARCHAR(120) NULL, city VARCHAR(120) NULL, isp VARCHAR(160) NULL,
        login_at DATETIME NOT NULL, last_seen_at DATETIME NULL,
        KEY k_user (user_id), KEY k_time (login_at)) DEFAULT CHARSET=utf8mb4");
    // v7: per-role / per-user feature access rules (scoped to a tenant)
    $conn->query("CREATE TABLE IF NOT EXISTS access_rules (id INT AUTO_INCREMENT PRIMARY KEY, tenant_id INT NOT NULL,
        kind VARCHAR(8) NOT NULL, subject VARCHAR(190) NOT NULL, caps TEXT NULL, updated_at DATETIME NULL,
        UNIQUE KEY uniq_rule (tenant_id, kind, subject)) DEFAULT CHARSET=utf8mb4");
    // v8: the owner can let a super admin view another account (view only)
    $conn->query("CREATE TABLE IF NOT EXISTS data_shares (viewer_id INT NOT NULL, tenant_id INT NOT NULL, created_at DATETIME NOT NULL,
        PRIMARY KEY (viewer_id, tenant_id)) DEFAULT CHARSET=utf8mb4");
    // owners are always active, approved, and their own tenant root; can never be locked out
    foreach (owner_emails() as $oe) {
        $conn->query("UPDATE users SET role = 'admin', status = 1, approved = 1, tenant_id = id WHERE LOWER(email) = '" . $conn->real_escape_string($oe) . "'");
    }
    // every super admin is the root of their own tenant, never inside the owner's or another super admin's
    $conn->query("UPDATE users SET tenant_id = id WHERE role = 'super_admin' AND (tenant_id IS NULL OR tenant_id <> id)");
    // publishers added from the Publishers page used to be saved without a tenant: give them to whoever added them
    $conn->query("UPDATE users p JOIN publisher_settings ps ON ps.user_id = p.id JOIN users m ON m.id = ps.manager_id
                  SET p.tenant_id = m.tenant_id, p.created_by = m.id WHERE p.role = 'publisher' AND p.created_by IS NULL AND m.tenant_id > 0");
    // backfill: any legacy user without a tenant joins the first owner's tenant (owner sees all anyway).
    // No owner set up yet: the oldest admin holds the tenant, so nobody loses sight of existing campaigns.
    $ownerId = (int) ($conn->query("SELECT id FROM users WHERE LOWER(email) = '" . $conn->real_escape_string(owner_emails()[0] ?? '') . "' LIMIT 1")->fetch_assoc()['id'] ?? 0);
    if (!$ownerId) $ownerId = (int) ($conn->query("SELECT COALESCE(NULLIF(tenant_id, 0), id) id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetch_assoc()['id'] ?? 0);
    if ($ownerId) $conn->query("UPDATE users SET tenant_id = $ownerId WHERE approved = 1 AND (tenant_id IS NULL OR tenant_id = 0)");
    $_SESSION['tables_v9'] = 1;
}
function postback_token(int $uid): string
{
    $row = db_one("SELECT token FROM postback_tokens WHERE user_id = ?", 'i', [$uid]);
    if ($row) return $row['token'];
    $tok = bin2hex(random_bytes(16));
    db_exec("INSERT INTO postback_tokens (user_id, token) VALUES (?, ?)", 'is', [$uid, $tok]);
    return $tok;
}
function money($v): string { return '&#8377;' . number_format((float) $v, 2); }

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
    if (!empty($_SESSION['user_id'])) ensure_tables();   // before the user row is read, so new columns are in it
    $u = current_user();
    if (!$u) redirect('a/login.php');
    if (is_owner($u)) { touch_login(); return $u; }
    // self-registered accounts must be approved by the owner / a super admin first
    if (array_key_exists('approved', $u) && (string) $u['approved'] === '0') {
        session_destroy();
        redirect('a/login.php?pending=1');
    }
    if (isset($u['status']) && $u['status'] !== null && (string) $u['status'] === '0') {
        session_destroy();
        redirect('a/login.php?disabled=1');
    }
    if (is_super_admin($u)) { touch_login(); return $u; }
    if (($u['role'] ?? '') === 'publisher') redirect('pub/');
    enforce_route_access();   // members/admins restricted to the sections their access allows
    touch_login();
    return $u;
}
/* Super admins: always treated as admin, can never be demoted/disabled/deleted,
   and can log in as any user (impersonate) from the Team page. */
const SUPER_ADMINS = []; // owners come from OWNER_EMAILS (env / required/local-config.php), never git
/* role hierarchy: owner > super_admin > admin > member/publisher.
   OWNERS are the top of the tree: they see everything and are the only ones who
   see the login audit. Owner addresses are NOT stored in git — set them on the
   server in required/local-config.php, e.g.:
       putenv('OWNER_EMAILS=you@yourdomain.com');   // comma-separate for several
   (SUPER_ADMINS can also hold extra owner addresses if ever needed.) */
function owner_emails(): array
{
    $raw = getenv('OWNER_EMAILS');
    if ($raw === false && defined('OWNER_EMAILS_LIST')) $raw = (string) OWNER_EMAILS_LIST;
    $env = array_filter(array_map('trim', explode(',', (string) $raw)));
    $all = array_merge(SUPER_ADMINS, $env);
    return array_values(array_unique(array_map(fn($e) => strtolower(trim((string) $e)), $all)));
}
function is_owner(?array $u = null): bool
{
    $u = ($u === null) ? current_user() : $u;
    if (!$u) return false;
    return in_array(strtolower(trim((string) ($u['email'] ?? ''))), owner_emails(), true);
}
function user_role(?array $u = null): string
{
    $u = ($u === null) ? current_user() : $u;
    if (!$u) return '';
    if (is_owner($u)) return 'owner';
    return (string) ($u['role'] ?? 'client');
}
function is_super_admin(?array $u = null): bool { $r = user_role($u); return $r === 'owner' || $r === 'super_admin'; }
function is_admin(): bool { $r = user_role(); return $r === 'owner' || $r === 'super_admin' || $r === 'admin'; }
function is_publisher(): bool { return user_role() === 'publisher'; }
/* Brand is per-instance: set APP_BRAND / APP_COMPANY / APP_SITE_URL in local-config.php. */
function app_brand(): string { return getenv('APP_BRAND') ?: 'Adzvio'; }
function app_company(): string { return getenv('APP_COMPANY') ?: 'AdHook Media Pvt. Ltd.'; }
function app_site_url(): string { return rtrim(getenv('APP_SITE_URL') ?: 'https://adzvio.com', '/'); }
function my_tenant_id(?array $u = null): int
{
    $u = ($u === null) ? current_user() : $u;
    if (!$u) return 0;
    $t = (int) ($u['tenant_id'] ?? 0);
    return $t ?: (int) $u['id'];
}
function role_label(string $r): string
{
    return ['owner' => 'Owner', 'super_admin' => 'Super admin', 'admin' => 'Admin', 'publisher' => 'Publisher', 'client' => 'Member'][$r] ?? 'Member';
}
/* Roles the current user may create / assign. */
function creatable_roles(?array $u = null): array
{
    switch (user_role($u)) {
        case 'owner':       return ['super_admin', 'admin', 'client', 'publisher'];
        case 'super_admin': return ['admin', 'client', 'publisher'];
        case 'admin':       return ['client', 'publisher'];
        default:            return [];
    }
}
function role_rank(string $r): int { return ['owner' => 4, 'super_admin' => 3, 'admin' => 2][$r] ?? 1; }
/* Can the current user manage (edit/approve/impersonate) this target user?
   Only someone strictly higher in rank, and (unless owner) inside the same tenant. */
function can_manage_user(array $target): bool
{
    if (is_owner($target)) return false;                 // the owner account is untouchable
    $me = current_user();
    if (!$me) return false;
    if (role_rank(user_role($me)) <= role_rank(user_role($target))) return false; // never sideways or upward
    if (is_owner($me)) return true;                      // owner manages everyone below
    if (!is_super_admin($me) && user_role($me) !== 'admin') return false;
    return my_tenant_id($me) === (int) ($target['tenant_id'] ?? 0); // only inside own tenant
}

/* ---------- feature access (per role, with per-user overrides) ----------
   Capabilities map to the main nav sections. Owner and super admins always have
   all of them; admins/members are governed by role defaults, which a super admin
   can change per role or per individual user from Users -> Role & user access. */
const CAPS = ['campaigns', 'reports', 'partners', 'invoices', 'automation', 'billing', 'customize', 'notify', 'team'];
const CAP_LABELS = ['campaigns' => 'Campaigns', 'reports' => 'Reports', 'partners' => 'Partners', 'invoices' => 'Invoices',
                    'automation' => 'Automation', 'billing' => 'Billing', 'customize' => 'Customize', 'notify' => 'Notifications', 'team' => 'Team / users'];
const DEFAULT_ROLE_CAPS = ['admin' => CAPS, 'client' => ['campaigns', 'reports'], 'publisher' => []];
function configurable_roles(): array { return ['admin', 'client']; } // roles whose access a manager can tune
function role_caps(string $role, int $tenant): array
{
    $r = db_one("SELECT caps FROM access_rules WHERE tenant_id = ? AND kind = 'role' AND subject = ? LIMIT 1", 'is', [$tenant, $role]);
    if ($r !== null) return array_values(array_filter(array_map('trim', explode(',', (string) $r['caps']))));
    return DEFAULT_ROLE_CAPS[$role] ?? [];
}
function user_caps(?array $u = null): array
{
    $u = ($u === null) ? current_user() : $u;
    if (!$u) return [];
    if (is_owner($u) || in_array(user_role($u), ['owner', 'super_admin'], true)) return CAPS; // always full
    $tenant = my_tenant_id($u);
    $o = db_one("SELECT caps FROM access_rules WHERE tenant_id = ? AND kind = 'user' AND subject = ? LIMIT 1", 'is', [$tenant, (string) $u['id']]);
    if ($o !== null) return array_values(array_filter(array_map('trim', explode(',', (string) $o['caps'])))); // explicit per-user set overrides role
    return role_caps(user_role($u), $tenant);
}
function has_user_access_rule(int $userId, int $tenant): bool
{
    return db_one("SELECT id FROM access_rules WHERE tenant_id = ? AND kind = 'user' AND subject = ? LIMIT 1", 'is', [$tenant, (string) $userId]) !== null;
}
function can_access(string $cap, ?array $u = null): bool
{
    $u = ($u === null) ? current_user() : $u;
    if (!$u) return false;
    if (is_owner($u) || in_array(user_role($u), ['owner', 'super_admin'], true)) return true;
    return in_array($cap, user_caps($u), true);
}
/* Which capability (if any) the current request's page requires. */
function current_cap(): ?string
{
    $p = ltrim((string) ($_SERVER['SCRIPT_NAME'] ?? $_SERVER['PHP_SELF'] ?? ''), '/');
    $map = ['links/' => 'campaigns', 'google-ads.php' => 'campaigns', 'reports/' => 'reports', 'partners/' => 'partners',
            'invoices/' => 'invoices', 'automation/' => 'automation', 'postback-setup.php' => 'automation',
            'billing.php' => 'billing', 'settings/widgets.php' => 'customize', 'notifications.php' => 'notify', 'settings/users.php' => 'team'];
    foreach ($map as $frag => $cap) if ($frag !== '' && strpos($p, $frag) !== false) return $cap;
    return null;
}
function enforce_route_access(): void
{
    $u = current_user();
    if (!$u || is_owner($u) || in_array(user_role($u), ['owner', 'super_admin'], true)) return;
    $cap = current_cap();
    if ($cap !== null && !can_access($cap, $u)) { flash('You don\'t have access to that section.', 'err'); redirect('dashboard.php'); }
}

/* ---------- impersonation (owner / super admin -> log in as a user they manage) ---------- */
function is_impersonating(): bool { return !empty($_SESSION['impersonator_id']); }
function impersonator_email(): string { return (string) ($_SESSION['impersonator_email'] ?? ''); }
function start_impersonation(int $targetId): bool
{
    $me = current_user();
    if (!$me || (int) $me['id'] === $targetId) return false;
    $target = db_one("SELECT id, email, role, tenant_id FROM users WHERE id = ? LIMIT 1", 'i', [$targetId]);
    if (!$target || !can_manage_user($target)) return false;
    $origId = (int) $me['id']; $origEmail = (string) $me['email'];
    session_regenerate_id(true);
    $_SESSION['impersonator_id'] = $origId;
    $_SESSION['impersonator_email'] = $origEmail;
    $_SESSION['user_id'] = (int) $target['id'];
    $_SESSION['user_email'] = $target['email'];
    $_SESSION['role'] = $target['role'] ?? 'client';
    return true;
}
function stop_impersonation(): void
{
    if (empty($_SESSION['impersonator_id'])) return;
    $orig = (int) $_SESSION['impersonator_id'];
    $o = db_one("SELECT id, email, role FROM users WHERE id = ? LIMIT 1", 'i', [$orig]);
    unset($_SESSION['impersonator_id'], $_SESSION['impersonator_email']);
    session_regenerate_id(true);
    if ($o) { $_SESSION['user_id'] = (int) $o['id']; $_SESSION['user_email'] = $o['email']; $_SESSION['role'] = $o['role'] ?? 'admin'; }
}

/* ---------- login audit (owner-only view): who, when, how long, from which IP + location ---------- */
function client_ip(): string
{
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $k) {
        if (!empty($_SERVER[$k])) { $ip = trim(explode(',', (string) $_SERVER[$k])[0]); if ($ip !== '') return $ip; }
    }
    return '';
}
function geo_lookup(string $ip): array
{
    if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return [];
    $url = 'http://ip-api.com/json/' . urlencode($ip) . '?fields=status,country,regionName,city,isp';
    $raw = '';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 2, CURLOPT_CONNECTTIMEOUT => 2]);
        $raw = (string) curl_exec($ch); curl_close($ch);
    } elseif (ini_get('allow_url_fopen')) {
        $raw = (string) @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 2]]));
    }
    $j = $raw ? json_decode($raw, true) : null;
    if (!is_array($j) || ($j['status'] ?? '') !== 'success') return [];
    return ['country' => $j['country'] ?? '', 'region' => $j['regionName'] ?? '', 'city' => $j['city'] ?? '', 'isp' => $j['isp'] ?? ''];
}
function log_login(int $userId, string $email): void
{
    global $conn;
    $ip = client_ip(); $g = geo_lookup($ip);
    $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    $now = date('Y-m-d H:i:s');
    db_exec("INSERT INTO login_logs (user_id, email, ip, user_agent, country, region, city, isp, login_at, last_seen_at) VALUES (?,?,?,?,?,?,?,?,?,?)",
        'isssssssss', [$userId, $email, $ip, $ua, $g['country'] ?? '', $g['region'] ?? '', $g['city'] ?? '', $g['isp'] ?? '', $now, $now]);
    $_SESSION['login_log_id'] = (int) $conn->insert_id;
}
function touch_login(): void
{
    if (empty($_SESSION['login_log_id'])) return;
    static $done = false; if ($done) return; $done = true;
    db_exec("UPDATE login_logs SET last_seen_at = ? WHERE id = ?", 'si', [date('Y-m-d H:i:s'), (int) $_SESSION['login_log_id']]);
}
function require_publisher(): array
{
    if (!empty($_SESSION['user_id'])) ensure_tables();   // before the user row is read, so new columns are in it
    $u = current_user();
    if (!$u) redirect('a/login.php');
    if (array_key_exists('approved', $u) && (string) $u['approved'] === '0') { session_destroy(); redirect('a/login.php?pending=1'); }
    if (isset($u['status']) && (string) $u['status'] === '0') { session_destroy(); redirect('a/login.php?disabled=1'); }
    if (($u['role'] ?? '') !== 'publisher') redirect('dashboard.php');
    touch_login();
    return $u;
}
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
/** Tenants a user may see. Normally only their own. A super admin also sees the accounts the owner has shared with
    them, but only while viewing (GET): every change, and every call for an explicit user, stays inside their own tenant. */
function visible_tenants(?array $u = null): array
{
    $me = $u ?? current_user();
    if (!$me) return [0];
    $ids = [my_tenant_id($me)];
    if ($u !== null || user_role($me) !== 'super_admin' || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') return $ids;
    static $shared = null;
    if ($shared === null) $shared = array_map('intval', array_column(db_all("SELECT tenant_id FROM data_shares WHERE viewer_id = ?", 'i', [(int) $me['id']]), 'tenant_id'));
    return array_values(array_unique(array_merge($ids, $shared)));
}
/** SQL condition: rows whose $col (a user id) belongs to someone the user may see. Values are ints, safe to inline.
    Pass $u to get only that user's own tenant, without shared accounts. */
function owned_sql(string $col, ?array $u = null): string
{
    $me = $u ?? current_user();
    if (!$me) return '1=0';
    if (is_owner($me)) return '1=1';
    if (role_rank(user_role($me)) >= 2) return "$col IN (SELECT id FROM users WHERE tenant_id IN (" . implode(',', visible_tenants($u)) . "))";
    return "$col = " . (int) $me['id'];
}
/** SQL condition on the users table: people in the tenants the user may see (the owner sees everyone). */
function tenant_users_sql(string $prefix = '', ?array $u = null): string
{
    $me = $u ?? current_user();
    if (!$me) return '1=0';
    return is_owner($me) ? '1=1' : $prefix . 'tenant_id IN (' . implode(',', visible_tenants($u)) . ')';
}
/** SQL condition on advertisers: shared by a whole tenant, so members can pick them for campaigns. */
function advertisers_sql(string $prefix = ''): string
{
    $me = current_user();
    if (!$me) return '1=0';
    return is_owner($me) ? '1=1' : $prefix . 'manager_id IN (SELECT id FROM users WHERE tenant_id IN (' . implode(',', visible_tenants()) . '))';
}
function scope(string $alias = 'c'): array { return [owned_sql("$alias.user_id"), '', []]; }
/** Load one campaign the current user may see, or 404. */
function load_link(int $id): array
{
    [$w, $t, $p] = scope('c');
    $row = db_one("SELECT c.* FROM campaigns c WHERE c.id = ? AND $w LIMIT 1", 'i' . $t, array_merge([$id], $p));
    if (!$row) { http_response_code(404); exit(is_super_admin() && $_SERVER['REQUEST_METHOD'] === 'POST' ? 'Link not found, or it belongs to an account that is shared with you for viewing only.' : 'Link not found.'); }
    return $row;
}
function tracking_link(array $c): string
{
    return tracker_base_url() . '/click.php?aff_id=' . (int) $c['user_id'] . '&offer_id=' . (int) $c['id'];
}
/** True when the campaign URL is an affiliate link: it is on another site than the preview (product) page. */
function is_affiliate_campaign(array $c): bool
{
    $u = trim((string) ($c['main_url'] ?? ''));
    $host = fn($x) => preg_replace('/^www\./', '', strtolower((string) parse_url(trim((string) $x), PHP_URL_HOST)));
    $a = $host($u); $b = $host($c['preview_url'] ?? '');
    if ($a === '' || $b === '' || !preg_match('#^https://\S+$#i', $u)) return false;
    return $a !== $b && !str_ends_with($a, '.' . $b) && !str_ends_with($b, '.' . $a);
}
/** Affiliate link domains on Google's certified click tracker list (Google Ads Help 13707634, checked Dec 2026).
    Google disapproves ads whose template passes through any other tracker. */
const GOOGLE_CERTIFIED_NETWORKS = ['linksredirect.com', 'lnks.co.in', 'ad.admitad.com', 'tjzuh.com', 'sjv.io', 'pxf.io', 'awin1.com'];
function is_google_certified_network(array $c): bool
{
    $h = strtolower((string) parse_url(trim((string) ($c['main_url'] ?? '')), PHP_URL_HOST));
    foreach (GOOGLE_CERTIFIED_NETWORKS as $d) if ($h === $d || str_ends_with($h, '.' . $d)) return true;
    return false;
}
/** Google Ads tracking template. Certified affiliate links go through the campaign URL, all others straight to the
    ad's Final URL. The next hop is always visible in redirection_url, as Google requires. */
function google_template(array $c): string
{
    $base = tracker_base_url() . '/click.php?offer_id=' . (int) $c['id'] . '&aff_id=' . (int) $c['user_id'] . '&sub1={gclid}';
    if (!is_affiliate_campaign($c) || !is_google_certified_network($c)) return $base . '&force_transparent=true&redirection_url={lpurl}';
    // {gclid} is filled by Google, {click_id} by click.php; the other macros have no value on ad clicks.
    $u = strtr(trim((string) $c['main_url']), ['{campaign_id}' => (string) (int) $c['id'], '{pub_id}' => '', '{publisher_id}' => '',
        '{source}' => '', '{p1}' => '', '{p2}' => '', '{p3}' => '', '{p4}' => '', '{p5}' => '']);
    // redirection_url stays last: Google reads everything after it as the next hop.
    return $base . '&google_lpurl={lpurl}&force_transparent=true&redirection_url=' . str_replace('%7Bgclid%7D', '{gclid}', rawurlencode($u));
}
/** Which Final URL to use with the template. */
function google_final_url_hint(array $c): string
{
    if (is_affiliate_campaign($c) && !is_google_certified_network($c))
        return 'Ad clicks will not go through your affiliate link, because its network is not on our list of Google-certified click trackers. To earn commission, send ads to your own page and put the tracking link on its button.';
    return is_affiliate_campaign($c)
        ? 'Use this Final URL in your ads: <code style="word-break:break-all">' . h(trim((string) $c['preview_url'])) . '</code>'
        : "Leave your ads' Final URLs as they are.";
}
/* ---------- billing ---------- */
const DEFAULT_PLANS = [
    'free'    => ['name' => 'Free', 'price' => 0, 'clicks' => 10000, 'features' => "All tracking features\nGoogle Ads transparent tracking"],
    'starter' => ['name' => 'Starter', 'price' => 999, 'clicks' => 100000, 'features' => "Publishers and postbacks\nEmail support"],
    'growth'  => ['name' => 'Growth', 'price' => 2999, 'clicks' => 1000000, 'features' => "Smart links and caps\nAnti-fraud rules\nPriority support"],
    'pro'     => ['name' => 'Pro', 'price' => 7999, 'clicks' => 5000000, 'features' => "Network API import\nInvoices\nDedicated manager"],
];
function billing_plans(): array
{
    $r = db_one("SELECT v FROM account_settings WHERE user_id = 0 AND k = 'plans'");
    $p = $r ? json_decode((string) $r['v'], true) : null;
    return is_array($p) && $p ? $p : DEFAULT_PLANS;
}
function billing_plan_key(array $u): string
{
    $plans = billing_plans();
    $k = (string) ($u['plan'] ?? 'free');
    if (!empty($u['plan_until']) && $u['plan_until'] < date('Y-m-d')) $k = array_key_first($plans);   // expired -> first (free) plan
    return isset($plans[$k]) ? $k : (string) array_key_first($plans);
}
/** Clicks on this user's campaigns this month (cached 10 min in the session for the header). */
function billing_usage(int $uid, bool $fresh = false): int
{
    $c = $_SESSION['usage_cache'][$uid] ?? null;
    if (!$fresh && $c && $c[1] > time()) return $c[0];
    $n = (int) (db_one("SELECT COUNT(*) n FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id WHERE c.user_id = ? AND cl.timestamp >= ? AND cl.reject_reason IS NULL",
                       'is', [$uid, date('Y-m-01 00:00:00')])['n'] ?? 0);
    $_SESSION['usage_cache'][$uid] = [$n, time() + 600];
    return $n;
}
function billing_banner(array $u): string
{
    if (($u['role'] ?? '') === 'publisher') return '';
    $plans = billing_plans();
    $lim = (int) ($plans[billing_plan_key($u)]['clicks'] ?? 0);
    if ($lim <= 0) return '';
    $used = billing_usage((int) $u['id']);
    if ($used < $lim * 0.9) return '';
    return '<div class="plan-banner">' . ($used >= $lim ? 'You have used all ' . number_format($lim) . ' clicks in your plan this month. Tracking keeps running.' : 'You have used ' . round($used / $lim * 100) . '% of your monthly clicks.')
         . ' <a href="' . url('billing.php') . '">See plans</a></div>';
}
function inv_status(string $s): string
{
    return ['draft' => '<span class="pill off"><span class="dot"></span>Draft</span>', 'sent' => '<span class="pill warn"><span class="dot"></span>Sent</span>',
            'paid' => '<span class="pill live"><span class="dot"></span>Paid</span>'][$s] ?? h($s);
}
function status_badge(?string $s): string
{
    return ($s === 'active') ? '<span class="pill live"><span class="dot"></span>Active</span>' : '<span class="pill off"><span class="dot"></span>Paused</span>';
}

/* ---------- small view helpers ---------- */
function fmt_n($n): string { return number_format((int) $n); }
function delta(float $cur, float $prev): string
{
    if ($prev <= 0) return $cur > 0 ? '<span class="delta up">new</span>' : '<span class="delta flat">0%</span>';
    $d = ($cur - $prev) / $prev * 100;
    $cls = abs($d) < 0.5 ? 'flat' : ($d > 0 ? 'up' : 'down');
    return '<span class="delta ' . $cls . '">' . ($d > 0 ? '+' : '') . round($d) . '%</span>';
}
function source_pill(?string $gclid, $isReal = 1): string
{
    $p = ($gclid ?? '') !== '' ? '<span class="pill gads">Google Ads</span>' : '<span class="pill direct">Direct</span>';
    return $p . ((int) $isReal === 0 ? ' <span class="pill bot">Bot</span>' : '');
}
function ago(?string $ts): string
{
    if (!$ts) return 'never';
    $s = time() - strtotime($ts);
    if ($s < 60) return 'just now';
    if ($s < 3600) return floor($s / 60) . ' min ago';
    if ($s < 86400) return floor($s / 3600) . ' h ago';
    return date('d M', strtotime($ts));
}
/** Daily counts for the last $days days, keyed Y-m-d, zero-filled. */
function day_series(array $rows, int $days, string $key = 'n'): array
{
    $m = [];
    foreach ($rows as $r) $m[$r['d']] = (int) $r[$key];
    $out = [];
    for ($i = $days - 1; $i >= 0; $i--) { $d = date('Y-m-d', strtotime("-$i day")); $out[$d] = $m[$d] ?? 0; }
    return $out;
}
/** Smooth-ish area chart for up to two series. */
function area_chart(array $a, array $b = [], string $ca = '#0B8A6B', string $cb = '#E9A400', int $W = 720, int $H = 290): string
{ $pl = 34; $pr = 8; $pt = 14; $pb = 26;
    $n = count($a); if ($n < 2) return '';
    $max = max(1, max(array_merge(array_values($a), array_values($b ?: [0]))));
    $nice = (int) ceil($max / 4) * 4 ?: 4;
    $x = fn($i) => $pl + ($W - $pl - $pr) * $i / ($n - 1);
    $y = fn($v) => $pt + ($H - $pt - $pb) * (1 - $v / $nice);
    $path = function (array $s) use ($x, $y) {
        $pts = []; $i = 0; foreach ($s as $v) $pts[] = [$x($i), $y($v)] + [2 => $i++];
        $d = 'M' . round($pts[0][0], 1) . ' ' . round($pts[0][1], 1);
        for ($k = 1; $k < count($pts); $k++) {
            $cx = ($pts[$k - 1][0] + $pts[$k][0]) / 2;
            $d .= ' C' . round($cx, 1) . ' ' . round($pts[$k - 1][1], 1) . ' ' . round($cx, 1) . ' ' . round($pts[$k][1], 1) . ' ' . round($pts[$k][0], 1) . ' ' . round($pts[$k][1], 1);
        }
        return $d;
    };
    $base = $y(0);
    $svg = '<svg class="chart-svg" viewBox="0 0 ' . $W . ' ' . $H . '" role="img"><defs>'
         . '<linearGradient id="ga" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $ca . '" stop-opacity=".22"/><stop offset="1" stop-color="' . $ca . '" stop-opacity="0"/></linearGradient>'
         . '<linearGradient id="gb" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $cb . '" stop-opacity=".18"/><stop offset="1" stop-color="' . $cb . '" stop-opacity="0"/></linearGradient></defs>';
    for ($g = 0; $g <= 4; $g++) {
        $v = $nice * $g / 4; $yy = round($y($v), 1);
        $svg .= '<line x1="' . $pl . '" x2="' . ($W - $pr) . '" y1="' . $yy . '" y2="' . $yy . '" stroke="#EEF2F7"/>'
              . '<text x="' . ($pl - 8) . '" y="' . ($yy + 4) . '" text-anchor="end" font-size="11" fill="#7A8799">' . fmt_n($v) . '</text>';
    }
    $keys = array_keys($a); $step = max(1, (int) ceil($n / 8));
    foreach ($keys as $i => $k) if (($i % $step === 0 && $n - 1 - $i >= $step * 0.75) || $i === $n - 1)
        $svg .= '<line x1="' . round($x($i), 1) . '" x2="' . round($x($i), 1) . '" y1="' . $pt . '" y2="' . $base . '" stroke="#F1F2F8"/><text x="' . round($x($i), 1) . '" y="' . ($H - 6) . '" text-anchor="' . ($i === $n - 1 ? 'end' : ($i === 0 ? 'start' : 'middle')) . '" font-size="11" fill="#7A8799">' . date('d M', strtotime($k)) . '</text>';
    foreach ([[$a, $ca, 'ga'], [$b, $cb, 'gb']] as [$s, $c, $gid]) {
        if (!$s) continue;
        $d = $path($s);
        $svg .= '<path d="' . $d . ' L' . round($x($n - 1), 1) . ' ' . $base . ' L' . $pl . ' ' . $base . ' Z" fill="url(#' . $gid . ')"/>'
              . '<path d="' . $d . '" fill="none" stroke="' . $c . '" stroke-width="2.2" stroke-linecap="round"/>';
    }
    return $svg . '</svg>';
}
function sparkline(array $s, string $c = '#14A983'): string
{
    $n = count($s); if ($n < 2) return '';
    $max = max(1, max($s)); $W = 96; $H = 28; $i = 0; $pts = [];
    foreach ($s as $v) { $pts[] = round($W * $i++ / ($n - 1), 1) . ',' . round($H - 3 - ($H - 6) * $v / $max, 1); }
    return '<svg class="spark" viewBox="0 0 ' . $W . ' ' . $H . '"><polyline points="' . implode(' ', $pts) . '" fill="none" stroke="' . $c . '" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round"/></svg>';
}
function spark_area(array $s, string $c): string
{
    $n = count($s); if ($n < 2) return '';
    $max = max(1, max($s)); $W = 84; $H = 34; $i = 0; $pts = [];
    foreach ($s as $v) { $pts[] = [round($W * $i++ / ($n - 1), 1), round($H - 2 - ($H - 6) * $v / $max, 1)]; }
    $d = 'M' . $pts[0][0] . ' ' . $pts[0][1];
    for ($k = 1; $k < $n; $k++) { $cx = ($pts[$k - 1][0] + $pts[$k][0]) / 2; $d .= " C$cx {$pts[$k-1][1]} $cx {$pts[$k][1]} {$pts[$k][0]} {$pts[$k][1]}"; }
    $id = 'sp' . substr(md5($c . $d), 0, 6);
    return '<svg class="kspark" viewBox="0 0 ' . $W . ' ' . $H . '" aria-hidden="true"><defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $c . '" stop-opacity=".35"/><stop offset="1" stop-color="' . $c . '" stop-opacity="0"/></linearGradient></defs>'
         . '<path d="' . $d . ' L' . $W . ' ' . $H . ' L0 ' . $H . 'Z" fill="url(#' . $id . ')"/><path d="' . $d . '" fill="none" stroke="' . $c . '" stroke-width="1.8" stroke-linecap="round"/></svg>';
}
function empty_art(): string
{
    return '<svg viewBox="0 0 120 80" fill="none"><rect x="6" y="28" width="30" height="24" rx="7" fill="#EDF2FF" stroke="#C9D6FF"/><rect x="45" y="22" width="30" height="36" rx="8" fill="#fff" stroke="#2F5BFF" stroke-width="2"/><rect x="84" y="28" width="30" height="24" rx="7" fill="#E3F6F5" stroke="#A6E3E1"/><path d="M37 40h7M76 40h7" stroke="#2F5BFF" stroke-width="2" stroke-dasharray="3 3"/><path d="M53 40l5 5 9-10" stroke="#2F5BFF" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
}

/* ---------- icons ---------- */
function icon(string $n): string
{
    $p = [
        'home' => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/>',
        'link' => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
        'google' => '<path d="M4 4h16v12H5l-1 4z"/><path d="M8 9h8M8 12h5"/>',
        'chart' => '<path d="M4 19V5M4 19h16"/><path d="m7 15 4-4 3 3 5-6"/>',
        'table' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M9 10v10"/>',
        'shield' => '<path d="M12 3 4 6v6c0 4.5 3.4 8 8 9 4.6-1 8-4.5 8-9V6z"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.5 3-5.5 6.5-5.5s6.5 2 6.5 5.5"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14.8c2.2.6 3.5 2.4 3.5 5.2"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'copy' => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/>',
        'out' => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3"/>',
        'menu' => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'download' => '<path d="M12 3v12M7 10l5 5 5-5M5 21h14"/>',
        'book' => '<path d="M4 4h6a3 3 0 0 1 3 3v13a2 2 0 0 0-2-2H4z"/><path d="M20 4h-6a3 3 0 0 0-3 3v13a2 2 0 0 1 2-2h7z"/>',
        'edit' => '<path d="M4 20h4L19 9l-4-4L4 16z"/>',
 'bell' => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.9 1.9 0 0 0 3.4 0"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'moon' => '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>',
        'click' => '<path d="M9 9l5 12 1.8-5.2L21 14z"/><path d="M7.2 2.2 8 5.1M5.1 8 2.2 7.2M14 4.1 12 6.2M6.2 12 4.1 14"/>',
        'ads' => '<path d="M9.5 4.5 3 16a3 3 0 1 0 5.2 3L14.7 7.5"/><path d="M9.5 4.5a3 3 0 0 1 5.2 3l5.6 9.8a3 3 0 1 1-5.2 3l-5.6-9.8"/>',
        'headset' => '<path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="3" y="14" width="4" height="6" rx="1.5"/><rect x="17" y="14" width="4" height="6" rx="1.5"/><path d="M19 20a3 3 0 0 1-3 2h-3"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
        'bolt' => '<path d="M13 2 4 14h7l-1 8 9-12h-7z"/>',
        'bars' => '<path d="M5 20v-6M10 20v-10M15 20V7M20 20V4"/>',
        'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'ext' => '<path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
        'shield' => '<path d="M12 3l7 3v5c0 4.4-3 7.6-7 9-4-1.4-7-4.6-7-9V6z"/><path d="M9.3 12l1.8 1.8 3.6-3.6"/>',
    ][$n] ?? '';
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}
function logo_svg(): string
{
    // Adzvio mark: a Z-shaped route ending in a marigold dot
    return '<svg viewBox="0 0 32 32" aria-hidden="true"><rect width="32" height="32" rx="10" fill="#0B8A6B"/><path d="M9.5 10.5h12.5L10 21.5h11" fill="none" stroke="#fff" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"/><circle cx="23.8" cy="21.5" r="2.6" fill="#F2B705"/></svg>';
}

/* ---------- layout ---------- */
function ui_header(string $title, string $active = ''): void
{
    $u = current_user();
    $pub = is_publisher();
    // [label, href|null, icon, children[key => [label, href|null(=soon)]]]
    $groups = $pub ? [
        'dashboard' => ['Dashboard', 'pub/', 'home', []],
        'pcamp'     => ['Campaigns', null, 'link', ['pcamp-mine' => ['My campaigns', 'pub/campaigns.php'], 'pcamp-all' => ['Find campaigns', 'pub/campaigns.php?show=all']]],
        'preports'  => ['Reports', null, 'bars', ['preports-perf' => ['Performance', 'pub/reports.php'], 'preports-conv' => ['Conversions', 'pub/reports.php?view=conversions']]],
        'ppostback' => ['Postback', 'pub/postback.php', 'bolt', []],
        'pinv'      => ['Invoices', 'pub/invoices.php', 'table', []],
    ] : [
        'dashboard' => ['Dashboard', 'dashboard.php', 'home', []],
        'camp'      => ['Campaigns', null, 'link', ['camp-manage' => ['Manage campaigns', 'links/'], 'camp-new' => ['Create campaign', 'links/new.php'],
                         'camp-access' => ['Campaign access', 'partners/access.php'], 'camp-caps' => ['Caps', 'links/caps.php'], 'camp-google' => ['Google Ads setup', 'google-ads.php'],
                         'camp-creatives' => ['Creatives', 'links/creatives.php'], 'camp-coupons' => ['Coupon codes', 'links/coupons.php']]],
        'reports'   => ['Reports', null, 'bars', ['reports-performance' => ['Performance', 'reports/performance.php'], 'reports-clicks' => ['Click log', 'reports/clicks.php'],
                         'reports-conv' => ['Conversions', 'reports/conversions.php'], 'reports-pblogs' => ['Postback logs', 'reports/postback-logs.php'],
                         'reports-ip' => ['IP & fraud check', 'reports/ip.php'], 'reports-gclid' => ['GCLID lookup', 'reports/gclid.php']]],
        'partners'  => ['Partners', null, 'users', ['partners-pubs' => ['Publishers', 'partners/publishers.php'], 'partners-advs' => ['Advertisers', 'partners/advertisers.php']]],
        'invoices'  => ['Invoices', null, 'table', ['inv-pub' => ['Publisher invoices', 'invoices/?type=publisher'], 'inv-adv' => ['Advertiser invoices', 'invoices/?type=advertiser']]],
        'auto'      => ['Automation', null, 'calendar', ['postback' => ['Postback & pixel', 'postback-setup.php'], 'auto-smart' => ['Smart links', 'automation/smart-links.php'],
                         'auto-fraud' => ['Anti-fraud rules', 'automation/fraud.php'], 'auto-network' => ['Network API import', 'automation/network-import.php']]],
        'users'     => ['Users', null, 'shield', array_merge(
                         is_admin() ? ['settings-users' => ['Team members', 'settings/users.php']] : [],
                         is_super_admin() ? ['settings-access' => ['Role & user access', 'settings/access.php']] : [],
                         is_owner() ? ['settings-shares' => ['Data sharing', 'settings/shares.php'], 'settings-logins' => ['Login activity', 'settings/logins.php']] : [])],
        'custom'    => ['Customize', 'settings/widgets.php', 'edit', []],
        'notify'    => ['Notification', 'notifications.php', 'bell', []],
        'support'   => ['Support', 'https://adzvio.com/contact/', 'headset', []],
        'billing'   => ['Billing', 'billing.php', 'chart', []],
    ];
    // hide nav sections the current user has no access to (owner/super admin keep all)
    $navCap = ['camp' => 'campaigns', 'reports' => 'reports', 'partners' => 'partners', 'invoices' => 'invoices',
               'auto' => 'automation', 'custom' => 'customize', 'notify' => 'notify', 'billing' => 'billing', 'users' => 'team'];
    if (!$pub) foreach ($navCap as $gk => $cap) { if (isset($groups[$gk]) && !can_access($cap)) unset($groups[$gk]); }
    foreach ($groups as $gk => $g) { if ($g[1] === null && empty($g[3]) && $gk !== 'dashboard') unset($groups[$gk]); } // drop now-empty groups
    $grp = explode('-', $active)[0];
    // Bell: IPs with 3+ clicks today
    [$w, $t, $p] = $pub ? ['c.id = 0', '', []] : scope('c');
    $alerts = (int) (db_one("SELECT COUNT(*) n FROM (SELECT cl.ip_address FROM click_logs cl JOIN campaigns c ON c.id = cl.campaign_id
                             WHERE $w AND cl.timestamp >= CURDATE() GROUP BY cl.ip_address HAVING COUNT(*) >= 3) x", $t, $p)['n'] ?? 0);
    ?><!DOCTYPE html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> | <?= h(app_brand()) ?></title>
<script>try{if(localStorage.getItem('at-theme')==='dark')document.documentElement.classList.add('dark')}catch(e){}</script>
<link rel="icon" href="https://adzvio.com/assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= url('ui/app.css') ?>?v=23">
<meta name="robots" content="noindex">
</head><body>
<?php if (is_impersonating()): ?>
<div class="imp-bar">
  <span><?= icon('users') ?>You are logged in as <b><?= h(display_name($u)) ?></b> (<?= h($u['email']) ?>) &mdash; viewing their account as <?= h(impersonator_email()) ?></span>
  <form method="post" action="<?= url('impersonate.php') ?>" style="margin:0"><?= csrf_field() ?><input type="hidden" name="do" value="stop"><button class="btn sm">Stop &amp; go back</button></form>
</div>
<?php endif; ?>
<div class="app">
  <aside class="side" id="side">
    <a class="brand" href="<?= url('dashboard.php') ?>"><?= logo_svg() ?><?= h(app_brand()) ?></a>
    <nav class="nav">
      <?php foreach ($groups as $gk => [$label, $href, $ic, $kids]):
          $open = $grp === $gk || isset($kids[$active]) || $active === $gk;
          if (!$kids): ?>
          <?php if ($href): ?><a href="<?= strpos($href, 'http') === 0 ? h($href) . '" target="_blank" rel="noopener' : url($href) ?>" class="<?= $open ? 'on' : '' ?>"><?= icon($ic) ?><?= h($label) ?></a>
          <?php else: ?><span class="nav-soon"><?= icon($ic) ?><?= h($label) ?><em>Soon</em></span><?php endif; ?>
        <?php else: ?>
          <details class="nav-g" <?= $open ? 'open' : '' ?>><summary class="<?= $open ? 'cur' : '' ?>"><?= icon($ic) ?><?= h($label) ?><i class="chev"></i></summary>
            <div class="sub"><?php foreach ($kids as $kk => [$kl, $kh]): ?>
              <?php if ($kh): ?><a href="<?= url($kh) ?>" class="<?= $active === $kk ? 'on' : '' ?>"><?= h($kl) ?></a>
              <?php else: ?><span class="nav-soon"><?= h($kl) ?><em>Soon</em></span><?php endif; ?>
            <?php endforeach; ?></div></details>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>
    <div class="side-user">
      <div class="avatar"><?= h(strtoupper(mb_substr(display_name($u), 0, 1))) ?></div>
      <a class="who" href="<?= url($pub ? 'pub/postback.php' : 'settings/profile.php') ?>" style="width:auto;height:auto;display:block;place-items:initial" title="My profile"><b><?= h(display_name($u)) ?></b><span class="role-pill"><?= role_label(user_role()) ?></span></a>
      <a href="<?= url('a/logout.php') ?>" title="Log out" aria-label="Log out"><?= icon('out') ?></a>
    </div>
  </aside>
  <div class="main">
    <header class="top">
      <button class="menu-btn" onclick="document.getElementById('side').classList.toggle('open')" aria-label="Open menu"><?= icon('menu') ?></button>
      <form class="search" action="<?= url($pub ? 'pub/campaigns.php' : 'links/') ?>" method="get" role="search"><?= icon('search') ?>
        <input type="search" id="gsearch" name="q" placeholder="Search campaigns by name, URL or ID" value="<?= h($_GET['q'] ?? '') ?>" aria-label="Search links">
        <span class="kbd"><span>Ctrl</span><span>K</span></span></form>
      <div class="spacer"></div>
      <a class="icon-btn" href="<?= url($pub ? 'pub/' : 'notifications.php') ?>" title="<?= $alerts ? $alerts . ' IPs clicked 3+ times today' : 'No suspicious IPs today' ?>" aria-label="Alerts"><?= icon('bell') ?><?php if ($alerts): ?><span class="ping"></span><?php endif; ?></a>
      <button class="icon-btn round" id="themeBtn" title="Switch light / dark" aria-label="Switch theme"><?= icon('sun') ?></button>
      <?php if (!$pub): ?><a class="btn primary-lg" href="<?= url('links/new.php') ?>"><?= icon('plus') ?>Create campaign</a><?php endif; ?>
    </header>
    <main class="content">
<?php
    show_flash();
    if ($u) echo billing_banner($u);
}

/* ---------- login / register layout ---------- */
function auth_open(string $title): void
{
    ?><!DOCTYPE html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> | <?= h(app_brand()) ?></title>
<link rel="icon" href="https://adzvio.com/assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= url('ui/app.css') ?>?v=23"><meta name="robots" content="noindex">
</head><body class="a2">
<header class="a2-top"><a class="a2-brand" href="<?= h(app_site_url()) ?>/"><?= logo_svg() ?><?= h(app_brand()) ?></a><a class="a2-back" href="<?= h(app_site_url()) ?>/">&larr; Back to <?= h(parse_url(app_site_url(), PHP_URL_HOST)) ?></a></header>
<main class="a2-main"><section class="a2-card">
<?php
}
function auth_close(): void
{
    $rows = [['09:41:07', 'Google Ads', 'IN', 'Mobile', 'ok', '302 sent'], ['09:41:05', 'Telegram', 'IN', 'Mobile', 'conv', 'Converted &#8377;80'],
             ['09:41:02', 'Google Ads', 'AE', 'Desktop', 'ok', '302 sent'], ['09:40:58', 'Coupon site', 'IN', 'Desktop', 'ok', '302 sent'],
             ['09:40:55', 'Unknown', 'US', 'Bot', 'bad', 'Blocked: bot'], ['09:40:51', 'Meta', 'IN', 'Mobile', 'hold', 'On hold 7 days'],
             ['09:40:47', 'Google Ads', 'GB', 'Tablet', 'ok', '302 sent']];
    ?></section>
<aside class="a2-feed" aria-hidden="true">
  <div class="a2-feed-h"><span class="a2-live"></span>Live clicks<small>sample</small></div>
  <div class="a2-rows"><?php foreach ($rows as $i => $r): ?>
    <div class="a2-row" style="--i:<?= $i ?>"><span class="t"><?= $r[0] ?></span><span class="src"><?= $r[1] ?></span><span class="geo"><?= $r[2] ?> &middot; <?= $r[3] ?></span><span class="st <?= $r[4] ?>"><?= $r[5] ?></span></div>
  <?php endforeach; ?></div>
  <div class="a2-facts"><div><b>1</b><span>server-side 302 per click</span></div><div><b>0</b><span>hidden redirects</span></div><div><b>38</b><span>character click ID</span></div></div>
</aside>
</main>
<footer class="a2-foot">&copy; <?= date('Y') ?> <?= h(app_brand()) ?>, a product of <?= h(app_company()) ?> &middot; <a href="<?= h(app_site_url()) ?>/privacy-policy/">Privacy</a> &middot; <a href="<?= h(app_site_url()) ?>/terms/">Terms</a></footer>
</body></html><?php
}

function page_head(string $title, string $sub = '', string $actions = '', bool $wave = false, string $suffix = ''): void
{
    $wv = $wave ? '<svg class="wave" viewBox="0 0 520 120" aria-hidden="true"><defs><linearGradient id="wv" x1="0" x2="1"><stop offset="0" stop-color="#9ED9C4" stop-opacity="0"/><stop offset=".5" stop-color="#F2D36B" stop-opacity=".55"/><stop offset="1" stop-color="#BFE6D8" stop-opacity=".2"/></linearGradient></defs><path d="M0 95 C 90 95, 120 40, 200 45 S 330 95, 400 60 S 480 20, 520 30 L520 120 L0 120Z" fill="url(#wv)"/><path d="M0 105 C 110 100, 150 70, 230 75 S 360 110, 430 85 S 500 60, 520 65 L520 120 L0 120Z" fill="#E2F4EE" opacity=".7"/></svg>' : '';
    echo '<div class="page-head">' . $wv . '<div><h1>' . h($title) . $suffix . '</h1>' . ($sub ? '<p>' . $sub . '</p>' : '') . '</div>'
       . ($actions ? '<div class="actions">' . $actions . '</div>' : '') . '</div>';
}

function ui_footer(string $js = ''): void
{
    ?>
    </main>
  </div>
</div>
<script>
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-copy]'); if (!b) return;
  var el = document.getElementById(b.getAttribute('data-copy'));
  el.select(); el.setSelectionRange(0, 99999);
  (navigator.clipboard ? navigator.clipboard.writeText(el.value) : Promise.reject()).catch(function () { document.execCommand('copy'); });
  var t = b.innerHTML; b.textContent = 'Copied'; setTimeout(function () { b.innerHTML = t; }, 1400);
});
(function(){var b=document.getElementById('themeBtn');if(!b)return;var set=function(){var d=document.documentElement.classList.contains('dark');b.innerHTML=d?'<?= addslashes(icon('moon')) ?>':'<?= addslashes(icon('sun')) ?>';};set();
b.addEventListener('click',function(){var d=document.documentElement.classList.toggle('dark');try{localStorage.setItem('at-theme',d?'dark':'light')}catch(e){}set();});})();
document.addEventListener('keydown',function(e){if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='k'){var s=document.getElementById('gsearch');if(s){e.preventDefault();s.focus();}}});
document.querySelectorAll('form[data-confirm]').forEach(function (f) {
  f.addEventListener('submit', function (e) { if (!confirm(f.getAttribute('data-confirm'))) e.preventDefault(); });
});
<?= $js ?>
</script>
</body></html>
<?php
}

function copy_box(string $id, string $value, bool $dark = false): string
{
    return '<div class="url' . ($dark ? ' url-dark' : '') . '"><input type="text" id="' . h($id) . '" value="' . h($value) . '" readonly onclick="this.select()" aria-label="URL">'
        . '<button type="button" data-copy="' . h($id) . '">' . icon('copy') . 'Copy</button></div>';
}
function status_form(array $link, string $back = ''): string
{
    $on = ($link['status'] ?? '') === 'active';
    return '<form method="post" action="' . url('links/action.php') . '" style="margin:0">' . csrf_field()
        . '<input type="hidden" name="id" value="' . (int) $link['id'] . '"><input type="hidden" name="do" value="' . ($on ? 'pause' : 'activate') . '">'
        . '<input type="hidden" name="back" value="' . h($back) . '">'
        . '<button class="switch' . ($on ? ' on' : '') . '" title="' . ($on ? 'Pause link' : 'Activate link') . '"><span class="track"></span>' . ($on ? 'Active' : 'Paused') . '</button></form>';
}
