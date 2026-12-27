<?php
/**
 * Database Configuration - Binary MLM
 * Credentials: config/db-credentials.php (Super Admin → Settings → Online & Offline DB)
 * Fallback: built-in online / offline defaults with Auto mode.
 */
$hostName = $_SERVER['HTTP_HOST'] ?? 'localhost';
$isLocal = (bool) preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/i', $hostName);

require_once __DIR__ . '/../includes/db_admin.php';

// Lock PHP clock before any date()/NOW() usage (MySQL session set on connect).
app_apply_timezone(null, app_timezone_default());

$__dbCreds = db_admin_load_credentials();
$__dbAttempts = db_admin_connection_attempts($isLocal, $__dbCreds);
$__dbLastError = 'Database connection failed.';
$pdo = null;
$__dbActive = null;

foreach ($__dbAttempts as $__attempt) {
    $__try = db_admin_try_pdo($__attempt);
    if ($__try['ok'] && $__try['pdo'] instanceof PDO) {
        $pdo = $__try['pdo'];
        $__dbActive = $__attempt;
        break;
    }
    $__dbLastError = $__try['message'];
}

if (!$pdo || !$__dbActive) {
    http_response_code(500);
    die('Database connection failed.');
}

if (!defined('DB_HOST')) {
    define('DB_HOST', (string) $__dbActive['host']);
}
if (!defined('DB_PORT')) {
    define('DB_PORT', (string) ($__dbActive['port'] ?? '3306'));
}
if (!defined('DB_NAME')) {
    define('DB_NAME', (string) $__dbActive['name']);
}
if (!defined('DB_USER')) {
    define('DB_USER', (string) $__dbActive['user']);
}
if (!defined('DB_PASS')) {
    define('DB_PASS', (string) $__dbActive['pass']);
}
if (!defined('DB_CHARSET')) {
    define('DB_CHARSET', 'utf8mb4');
}
if (!defined('DB_ACTIVE_SIDE')) {
    define('DB_ACTIVE_SIDE', (string) ($__dbActive['side'] ?? 'offline'));
}
if (!defined('DB_CONNECTION_MODE')) {
    define('DB_CONNECTION_MODE', (string) ($__dbCreds['mode'] ?? 'auto'));
}

unset($__dbCreds, $__dbAttempts, $__dbLastError, $__dbActive, $__attempt, $__try);

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
define('APP_NAME', 'Binary MLM Admin');
define('APP_URL', $scheme . '://' . $hostName);
define('BASE_PATH', dirname(__DIR__));

if (!headers_sent()) {
    header('Content-Type: text/html; charset=utf-8');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(self), microphone=(), geolocation=()');
    if ($scheme === 'https') {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

if (!defined('APP_PASSWORD_MIN')) {
    define('APP_PASSWORD_MIN', 8);
}

if (session_status() === PHP_SESSION_NONE) {
    // Keep PHP session files alive long enough for admin/superadmin 2-hour idle logout.
    ini_set('session.gc_maxlifetime', (string) max(7200, (int) ini_get('session.gc_maxlifetime')));
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $scheme === 'https',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** Default idle timeout in seconds (15 minutes) for member/user/franchise. */
define('SESSION_IDLE_TIMEOUT', 15 * 60);

/** Admin and Super Admin idle timeout in seconds (2 hours). */
define('SESSION_IDLE_TIMEOUT_ADMIN', 2 * 60 * 60);

/** Idle timeout for a session scope. */
function session_idle_timeout(string $scope): int
{
    if ($scope === 'admin' || $scope === 'superadmin') {
        return SESSION_IDLE_TIMEOUT_ADMIN;
    }
    return SESSION_IDLE_TIMEOUT;
}

/** Human label for an idle timeout, used in expiry messages. */
function session_idle_timeout_label(int $seconds): string
{
    if ($seconds >= 3600 && $seconds % 3600 === 0) {
        $hours = (int) ($seconds / 3600);
        return $hours === 1 ? '1 hour' : $hours . ' hours';
    }
    $minutes = max(1, (int) round($seconds / 60));
    return $minutes === 1 ? '1 minute' : $minutes . ' minutes';
}

/**
 * Record last activity for a session scope (user|admin|member).
 */
function session_touch(string $scope): void
{
    $_SESSION[$scope . '_last_activity'] = time();
}

/**
 * Clear keys for a session scope after timeout / logout.
 */
function session_clear_scope(string $scope): void
{
    $map = [
        'user' => ['user_id', 'user_name', 'user_code', 'user_last_activity'],
        'admin' => ['admin_id', 'admin_name', 'admin_username', 'admin_last_activity'],
        'superadmin' => [
            'superadmin_id', 'superadmin_name', 'superadmin_username', 'superadmin_last_activity',
        ],
        'member' => [
            'member_id', 'member_code', 'member_name',
            'member_login_by_admin', 'member_login_admin_id', 'member_last_activity',
        ],
        'franchise' => [
            'franchise_id', 'franchise_code', 'franchise_name', 'franchise_type',
            'franchise_login_by_admin', 'franchise_last_activity',
        ],
    ];
    foreach ($map[$scope] ?? [] as $key) {
        unset($_SESSION[$key]);
    }
}

/**
 * Enforce idle timeout for an authenticated scope.
 * Call after confirming the primary session id key exists.
 */
function session_enforce_idle(string $scope, string $loginUrl): void
{
    $activityKey = $scope . '_last_activity';
    $now = time();
    $last = (int) ($_SESSION[$activityKey] ?? 0);

    $timeout = session_idle_timeout($scope);
    if ($last > 0 && ($now - $last) > $timeout) {
        session_clear_scope($scope);
        flash('error', 'Your session expired after ' . session_idle_timeout_label($timeout) . ' of inactivity. Please sign in again.');
        header('Location: ' . $loginUrl);
        exit;
    }

    $_SESSION[$activityKey] = $now;
}

/**
 * Shared settings cache used by setting() / clear_setting_cache().
 * @return array<string, string>
 */
function &settings_cache_store(): array
{
    static $cache = [];
    return $cache;
}

function setting(string $key, string $default = ''): string
{
    global $pdo;
    $cache = &settings_cache_store();
    if (!array_key_exists($key, $cache)) {
        $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        $cache[$key] = $row ? (string) $row['setting_value'] : $default;
    }
    return $cache[$key];
}

/** Drop cached settings (call after admin saves settings). */
function clear_setting_cache(?string $key = null): void
{
    $cache = &settings_cache_store();
    if ($key === null) {
        foreach (array_keys($cache) as $k) {
            unset($cache[$k]);
        }
        return;
    }
    unset($cache[$key]);
}

function is_maintenance_mode(): bool
{
    return setting('maintenance_mode', 'off') === 'on';
}

/** Clear member portal session keys. */
function user_logout_session(): void
{
    session_clear_scope('user');
}

function currency(float $amount): string
{
    return htmlspecialchars(currency_symbol(), ENT_QUOTES, 'UTF-8') . number_format($amount, 2);
}

/** True when a saved symbol is empty or a broken rupee (â‚¹ / &#8377;). */
function currency_symbol_is_broken(string $symbol): bool
{
    $symbol = trim($symbol);
    if ($symbol === '' || $symbol === '?' || $symbol === '??') {
        return true;
    }
    return (bool) preg_match('/â|Ã.|Ôé|&#0*8377;|&amp;#0*8377;/u', $symbol);
}

/** Normalize a symbol. Broken or INR aliases become the real rupee sign. */
function currency_symbol_normalize(string $symbol, string $code = 'INR'): string
{
    $symbol = trim($symbol);
    $code = strtoupper(trim($code));
    $rupee = "\u{20B9}";
    if ($symbol === $rupee || strcasecmp($symbol, 'rs') === 0 || strcasecmp($symbol, 'rs.') === 0 || strcasecmp($symbol, 'inr') === 0 || currency_symbol_is_broken($symbol)) {
        return $rupee;
    }
    if ($symbol === '' && ($code === '' || $code === 'INR')) {
        return $rupee;
    }
    return $symbol;
}

/** Normalized currency symbol for display (fixes corrupted UTF-8 in DB). */
function currency_symbol(): string
{
    return currency_symbol_normalize(setting('currency_symbol', ''), setting('currency', 'INR'));
}

/** HTML-safe currency symbol for labels. */
function currency_symbol_html(): string
{
    return htmlspecialchars(currency_symbol(), ENT_QUOTES, 'UTF-8');
}

function e(?string $str): string
{
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Checks the token from POST body or the X-CSRF-Token header. */
function csrf_verify(): bool
{
    $sent = (string) ($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    return $sent !== '' && !empty($_SESSION['csrf_token']) && hash_equals((string) $_SESSION['csrf_token'], $sent);
}

/** Meta tag plus a small script that adds the CSRF field to POST forms. */
function csrf_boot(): void
{
    $token = e(csrf_token());
    echo '<meta name="csrf-token" content="' . $token . '">';
    echo '<script>(function(){var m=document.querySelector(\'meta[name="csrf-token"]\');if(!m)return;var t=m.getAttribute("content")||"";function add(f){if(!f||String(f.getAttribute("method")||"get").toLowerCase()!=="post")return;if(f.querySelector(\'input[name="csrf_token"]\'))return;var i=document.createElement("input");i.type="hidden";i.name="csrf_token";i.value=t;f.appendChild(i);}function scan(){document.querySelectorAll("form").forEach(add);}if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",scan);else scan();document.addEventListener("submit",function(e){add(e.target);},true);})();</script>';
}

/** Insert a CSRF field into server-rendered POST forms. */
function csrf_inject_forms(string $html): string
{
    if ($html === '' || !preg_match('/<(?:!DOCTYPE|html|form|head|body)\b/i', $html) || stripos($html, '<form') === false) {
        return $html;
    }
    $field = csrf_field();
    return (string) preg_replace_callback('/<form\b([^>]*)>/i', static function (array $m) use ($field): string {
        $attrs = $m[1];
        if (!preg_match('/\bmethod\s*=\s*([\'"]?)post\1/i', $attrs)) {
            return $m[0];
        }
        return '<form' . $attrs . '>' . $field;
    }, $html);
}

/** Cron token from header or POST. Query-string tokens are ignored. */
function cron_request_token(): string
{
    $header = trim((string) ($_SERVER['HTTP_X_CRON_TOKEN'] ?? ''));
    if ($header !== '') {
        return $header;
    }
    $auth = trim((string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''));
    if (stripos($auth, 'Bearer ') === 0) {
        return trim(substr($auth, 7));
    }
    return trim((string) ($_POST['token'] ?? ''));
}

function cron_token_ok(string $expected): bool
{
    $given = cron_request_token();
    return $expected !== '' && $given !== '' && hash_equals($expected, $given);
}

function require_admin(): void
{
    if (empty($_SESSION['admin_id'])) {
        header('Location: login.php');
        exit;
    }
    if (!admin_session_valid()) {
        session_clear_scope('admin');
        flash('error', 'Your admin session is no longer valid. Please sign in again.');
        header('Location: login.php');
        exit;
    }
    if (!client_license_ok()) {
        session_clear_scope('admin');
        flash('error', client_license_message() ?: 'Access is temporarily unavailable. Please contact support.');
        header('Location: login.php');
        exit;
    }
    session_enforce_idle('admin', 'login.php');
    admin_guard_page();
}

function require_superadmin(): void
{
    if (empty($_SESSION['superadmin_id'])) {
        header('Location: login.php');
        exit;
    }
    session_enforce_idle('superadmin', 'login.php');
}

function log_superadmin_activity(string $action, string $details = ''): void
{
    global $pdo;
    try {
        $stmt = $pdo->prepare('INSERT INTO activity_logs (admin_id, action, details, ip_address) VALUES (?, ?, ?, ?)');
        $stmt->execute([
            null,
            'superadmin:' . $action,
            $details,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Throwable $e) {
        // activity_logs may be unavailable during setup
    }
}

/** Session admin still exists and is active (stale ids appear after wipe/reinstall or a shared localhost cookie). */
function admin_session_valid(): bool
{
    global $pdo;
    static $valid = null;
    $id = (int) ($_SESSION['admin_id'] ?? 0);
    if ($id <= 0) {
        return false;
    }
    if ($valid === null) {
        try {
            $stmt = $pdo->prepare("SELECT 1 FROM admins WHERE id = ? AND status = 'active' LIMIT 1");
            $stmt->execute([$id]);
            $valid = (bool) $stmt->fetchColumn();
        } catch (Throwable $e) {
            $valid = true;
        }
    }
    return $valid;
}

function log_activity(string $action, string $details = ''): void
{
    global $pdo;
    $adminId = (int) ($_SESSION['admin_id'] ?? 0);
    $row = [$adminId > 0 ? $adminId : null, $action, $details, $_SERVER['REMOTE_ADDR'] ?? null];
    try {
        $pdo->prepare('INSERT INTO activity_logs (admin_id, action, details, ip_address) VALUES (?, ?, ?, ?)')->execute($row);
    } catch (Throwable $e) {
        try {
            $row[0] = null;
            $pdo->prepare('INSERT INTO activity_logs (admin_id, action, details, ip_address) VALUES (?, ?, ?, ?)')->execute($row);
        } catch (Throwable $e2) {
            // logging must never break the page
        }
    }
}

function member_id_prefix(): string
{
    $raw = setting('member_id_prefix', 'MLM');
    $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $raw) ?? '');
    return $prefix !== '' ? substr($prefix, 0, 10) : 'MLM';
}

function member_id_pad(): int
{
    return max(3, min(8, (int) setting('member_id_pad', '5')));
}

/** Sample ID for settings preview (does not reserve). */
function member_id_preview(PDO $pdo): string
{
    $prefix = member_id_prefix();
    $pad = member_id_pad();
    $n = random_int(1, (10 ** $pad) - 1);
    return $prefix . str_pad((string) $n, $pad, '0', STR_PAD_LEFT);
}

function member_id_next_number(PDO $pdo, string $prefix): int
{
    $max = 0;
    try {
        $stmt = $pdo->prepare('SELECT member_id FROM members WHERE member_id LIKE ?');
        $stmt->execute([$prefix . '%']);
        $plen = strlen($prefix);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $mid) {
            $suffix = substr((string) $mid, $plen);
            if ($suffix !== '' && ctype_digit($suffix)) {
                $max = max($max, (int) $suffix);
            }
        }
    } catch (Throwable $e) {
        // fall through
    }
    return $max + 1;
}

function generate_member_id(PDO $pdo): string
{
    $prefix = member_id_prefix();
    $pad = member_id_pad();
    $max = (10 ** $pad) - 1;
    $check = $pdo->prepare('SELECT id FROM members WHERE member_id = ? LIMIT 1');
    for ($i = 0; $i < 40; $i++) {
        $code = $prefix . str_pad((string) random_int(1, $max), $pad, '0', STR_PAD_LEFT);
        $check->execute([$code]);
        if (!$check->fetch()) {
            return $code;
        }
    }

    return $prefix . strtoupper(bin2hex(random_bytes(4)));
}

require_once __DIR__ . '/../includes/utility.php';
require_once __DIR__ . '/../includes/features.php';
require_once __DIR__ . '/../includes/matrix.php';
require_once __DIR__ . '/../includes/login_throttle.php';
require_once __DIR__ . '/../includes/admin_roles.php';
require_once __DIR__ . '/../includes/ops.php';

// Ensure feature defaults + super_admins when DB is ready (no-op if tables missing).
try {
    feature_ensure_defaults($pdo);
    feature_ensure_superadmin_table($pdo);
} catch (Throwable $e) {
    // ignore during early install
}

// Re-apply timezone from settings so live + local always share the same clock.
try {
    app_apply_timezone($pdo, null, true);
} catch (Throwable $e) {
    app_apply_timezone($pdo, app_timezone_default());
}

const APP_SCHEMA_VERSION = '2026.12.21-sniper1';

/**
 * Create every table/column used inside money transactions once, outside any
 * transaction (DDL inside a transaction is skipped by AppPDO).
 */
function app_schema_bootstrap(PDO $pdo, bool $force = false): void
{
    if (!$force && setting('schema_boot_version', '') === APP_SCHEMA_VERSION) {
        return;
    }
    $inc = __DIR__ . '/../includes/';
    foreach (['wallet', 'closing', 'activation', 'tpin', 'withdrawal', 'txn_password', 'product_orders',
              'package_products', 'franchise', 'wallet_topup', 'registration', 'password-reset', 'kyc', 'support', 'website', 'sniper_plan'] as $f) {
        require_once $inc . $f . '.php';
    }
    foreach ([
        'wallet_ensure_schema', 'closing_ensure_tables', 'income_lapse_ensure_table', 'activation_ensure_requests_table',
        'tpin_ensure_tables', 'wd_ensure_columns', 'wd_ensure_payout_log_table', 'txn_pwd_ensure_schema',
        'product_orders_ensure_tables', 'product_orders_ensure_fulfillment_columns', 'product_orders_ensure_gst_columns', 'product_shipping_ensure_table',
        'package_products_ensure_table', 'franchise_ensure_tables', 'wallet_topup_ensure_requests_table',
        'ensure_member_registration_columns', 'ensure_password_resets_table', 'ensure_kyc_documents_table',
        'login_throttle_ensure', 'support_ensure_tables', 'admin_roles_ensure_schema', 'website_ensure_tables',
        'app_ensure_wide_money_columns', 'sniper_plan_ensure_schema',
    ] as $fn) {
        try {
            $fn($pdo);
        } catch (Throwable $e) {
            // keep going; a missing base table is handled by install
        }
    }
    $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
                   ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)')
        ->execute(['schema_boot_version', APP_SCHEMA_VERSION]);
    clear_setting_cache('schema_boot_version');
}

try {
    app_schema_bootstrap($pdo);
} catch (Throwable $e) {
    // ignore during early install
}

/** New session id on login so a pre-set (fixated) session cookie cannot be reused. */
function session_login_regenerate(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

function request_from_loopback(): bool
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return in_array($ip, ['127.0.0.1', '::1'], true);
}

/** Clean "https://example.com[/path]" or null when invalid. */
function site_url_normalize(string $url): ?string
{
    $url = rtrim(trim($url), '/');
    if ($url === '' || !preg_match('#^https?://#i', $url)) {
        return null;
    }
    $parts = parse_url($url);
    if (!$parts || empty($parts['host']) || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])) {
        return null;
    }
    if (!preg_match('/^[a-z0-9.-]+$/i', $parts['host'])) {
        return null;
    }
    return $url;
}

/**
 * Base URL for links sent outside the browser (email/SMS).
 * Never trusts the request Host header: the client controls it.
 * Returns '' when no trusted URL is known yet.
 */
function app_trusted_url(): string
{
    $saved = site_url_normalize(setting('site_url', ''));
    if ($saved !== null) {
        return $saved;
    }
    return request_from_loopback() ? rtrim(APP_URL, '/') : '';
}

/** On a real admin login, remember the site address if none is saved yet. */
function site_url_learn(PDO $pdo): void
{
    if (PHP_SAPI === 'cli' || request_from_loopback() || site_url_normalize(setting('site_url', '')) !== null) {
        return;
    }
    $url = site_url_normalize(APP_URL);
    if ($url === null) {
        return;
    }
    try {
        $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
                       ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)')
            ->execute(['site_url', $url]);
        clear_setting_cache('site_url');
    } catch (Throwable $e) {
        // ignore
    }
}

/** True when the browser says the request came from another site. */
function request_is_cross_site(): bool
{
    $site = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
    if ($site !== '') {
        return !in_array($site, ['same-origin', 'none'], true);
    }
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $header) {
        $value = trim((string) ($_SERVER[$header] ?? ''));
        if ($value === '') {
            continue;
        }
        if ($value === 'null') {
            return true;
        }
        $parts = parse_url($value);
        $from = strtolower(($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : ''));
        return $from !== $host;
    }
    return false;
}

/** POST, or a GET that carries an action-style parameter (delete/block/approve links). */
function request_changes_state(): bool
{
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
        return true;
    }
    foreach (['delete', 'del', 'remove', 'action', 'toggle', 'approve', 'reject', 'block', 'activate', 'deactivate'] as $key) {
        if (isset($_GET[$key])) {
            return true;
        }
    }
    return false;
}

/**
 * Panel pages often handle POST/GET actions before including their header,
 * so authentication must happen here, before any page code runs.
 */
function panel_auth_guard(): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }
    $script = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    if ($script === false) {
        return;
    }
    $dir = strtolower(str_replace('\\', '/', dirname($script)));
    $page = strtolower(basename($script));
    $root = strtolower(str_replace('\\', '/', (string) (realpath(BASE_PATH) ?: BASE_PATH)));
    $public = ['login.php', 'logout.php'];

    $panelDirs = ['/admin', '/superadmin', '/user', '/franchise', '/member'];
    foreach ($panelDirs as $panel) {
        if ($dir === $root . $panel && request_changes_state() && request_is_cross_site()) {
            http_response_code(403);
            header('Content-Type: text/html; charset=utf-8');
            echo '<!DOCTYPE html><meta charset="utf-8"><title>Request blocked</title>'
                . '<div style="font-family:system-ui,sans-serif;max-width:480px;margin:15vh auto;padding:24px;border:1px solid #e2e8f0;border-radius:12px">'
                . '<h2 style="margin:0 0 8px">Request blocked</h2>'
                . '<p style="color:#475569">This action came from another website, so it was blocked for your safety. Open the page from this site and try again.</p>'
                . '<a href="javascript:history.back()">Go back</a></div>';
            exit;
        }
    }

    if ($dir === $root . '/admin' && !in_array($page, $public, true)) {
        require_admin();
    } elseif ($dir === $root . '/superadmin' && !in_array($page, $public, true)) {
        require_superadmin();
    }

    $panelDirs = ['/admin', '/superadmin', '/user', '/franchise', '/member'];
    $inPanel = false;
    foreach ($panelDirs as $panel) {
        if ($dir === $root . $panel) {
            $inPanel = true;
            break;
        }
    }
    if ($inPanel && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST' && !csrf_verify()) {
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><meta charset="utf-8"><title>Request blocked</title>'
            . '<div style="font-family:system-ui,sans-serif;max-width:480px;margin:15vh auto;padding:24px;border:1px solid #e2e8f0;border-radius:12px">'
            . '<h2 style="margin:0 0 8px">Request blocked</h2>'
            . '<p style="color:#475569">This form expired or was missing a security token. Reload the page and try again.</p>'
            . '<a href="javascript:history.back()">Go back</a></div>';
        exit;
    }
    if ($inPanel) {
        ob_start('csrf_inject_forms');
    }
}
panel_auth_guard();

