<?php
/**
 * Admin sub-accounts: roles (page permission templates) + page access checks.
 * Main admin always has full access; sub admins only get pages ticked in their role.
 * Whole module is switched by Super Admin (feature_admin_roles_enabled).
 */

/** Super Admin switch: when off, roles pages are hidden and sub admins cannot sign in. */
function admin_roles_feature_on(): bool
{
    return feature_enabled('feature_admin_roles_enabled', false);
}

/** Pages every logged-in admin can open. */
function admin_access_public_pages(): array
{
    return ['index', 'login', 'logout', 'ajax-geo'];
}

/** Pages only the main admin can open (never grantable). */
function admin_access_main_pages(): array
{
    return ['admin-users', 'admin-roles'];
}

/** Helper pages that follow the permission of their parent page(s); any one parent is enough. */
function admin_access_aliases(): array
{
    return [
        'support-ticket' => ['support-tickets'],
        'support-file' => ['support-tickets'],
        'binary-tree' => ['tree-view'],
        'product-add' => ['product-form'],
        'product-status' => ['product-details'],
        'kyc-file' => ['approve-kyc', 'member-view'],
        'wallet-topup-file' => ['wallet-topup-requests'],
        'direct-income-reverse' => ['direct-income-reverse', 'sniper-daily'],
    ];
}

/**
 * Grantable pages grouped by module.
 * @return array<string, array{label: string, icon: string, pages: array<string, string>}>
 */
function admin_access_modules(): array
{
    return [
        'members' => ['label' => 'Members', 'icon' => '<path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/>', 'pages' => [
            'members' => 'Member List',
            'member-view' => 'View Member',
            'member-add' => 'Add Member',
            'member-edit' => 'Edit Member',
            'approve-kyc' => 'Approve KYC',
            'direct-member-login' => 'Direct Member Login',
        ]],
        'trees' => ['label' => 'Trees & Downline', 'icon' => '<circle cx="12" cy="5" r="3"/><circle cx="6" cy="19" r="3"/><circle cx="18" cy="19" r="3"/><line x1="12" y1="8" x2="6" y2="16"/><line x1="12" y1="8" x2="18" y2="16"/>', 'pages' => [
            'tree-view' => 'Binary Tree View',
            'matrix-tree' => 'Matrix Tree',
            'level-tree' => 'Level Tree',
            'downline' => 'Downline',
        ]],
        'activation' => ['label' => 'Activations & Packages', 'icon' => '<path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/>', 'pages' => [
            'activations' => 'Activations',
            'packages' => 'Packages',
            'package-assign-products' => 'Assign Product to Package',
        ]],
        'wallet' => ['label' => 'Wallets & Payouts', 'icon' => '<rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/>', 'pages' => [
            'wallets' => 'Wallets',
            'p2p-transfers' => 'P2P Transfers',
            'wallet-topup-requests' => 'Topup Requests',
            'withdrawals' => 'Withdrawals',
            'deductions' => 'Deductions',
        ]],
        'income' => ['label' => 'Income & Closing', 'icon' => '<line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/>', 'pages' => [
            'commissions' => 'Commissions',
            'sniper-daily' => 'Daily Payout',
            'direct-income-reverse' => 'Reverse Direct Income',
            'lapsed-income' => 'Lapsed Income',
            'binary-closing' => 'Binary Closing',
        ]],
        'reports' => ['label' => 'Reports', 'icon' => '<path d="M18 20V10M12 20V4M6 20v-6"/>', 'pages' => [
            'reports' => 'Reports Overview',
            'report-commission' => 'Commission Report',
            'report-joining' => 'Joining Report',
            'report-package-sales' => 'Package Sales',
            'report-top-earners' => 'Top Earners',
            'report-sniper' => 'Sniper Plan Report',
            'report-binary-closing' => 'Binary Closing Report',
        ]],
        'products' => ['label' => 'Products & Stock', 'icon' => '<path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/>', 'pages' => [
            'product-categories' => 'Categories',
            'product-subcategories' => 'Sub-Categories',
            'product-sizes' => 'Sizes',
            'product-colors' => 'Colors',
            'subcategory-settings' => 'Subcategory Setting',
            'product-form' => 'Add / Edit Product',
            'product-details' => 'Product Details',
            'product-orders' => 'Product Orders',
            'stock-report' => 'Stock Report',
            'vendors' => 'Vendor Master',
            'stock-purchase' => 'Stock Purchase',
            'purchase-details' => 'Purchase Details',
        ]],
        'franchise' => ['label' => 'Franchisee', 'icon' => '<path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><path d="M9 21v-6h6v6"/>', 'pages' => [
            'franchisee-types' => 'Franchisee Types',
            'franchisee-add' => 'Franchisee Add',
            'franchisee-report' => 'Franchisee Report',
            'franchisee-wallet' => 'Franchisee Wallet',
            'direct-franchise-login' => 'Direct Franchise Login',
            'franchisee-purchase' => 'Product Purchase',
            'franchisee-purchase-report' => 'Product Purchase Report',
            'franchisee-stock' => 'Stock Details',
        ]],
        'tpin' => ['label' => 'T-Pin', 'icon' => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/>', 'pages' => [
            'tpin' => 'Add T-Pin',
            'tpin-transfer' => 'Transfer T-Pin',
            'tpin-report' => 'T-Pin Report',
        ]],
        'support' => ['label' => 'Support', 'icon' => '<path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/>', 'pages' => [
            'support-tickets' => 'Support Tickets',
        ]],
        'website' => ['label' => 'Website Management', 'icon' => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 014 10 15.3 15.3 0 01-4 10 15.3 15.3 0 01-4-10 15.3 15.3 0 014-10z"/>', 'pages' => [
            'website-slider' => 'Add Slider',
            'website-popup' => 'Add Popup',
            'website-gallery' => 'Add Gallery',
            'website-legal' => 'Add Legal',
        ]],
        'masters' => ['label' => 'Utility Masters', 'icon' => '<path d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/>', 'pages' => [
            'countries' => 'Countries',
            'states' => 'States',
            'cities' => 'Cities',
            'banks' => 'Banks',
            'bank-accounts' => 'Bank Accounts',
            'news' => 'News',
        ]],
        'settings' => ['label' => 'Settings', 'icon' => '<circle cx="12" cy="12" r="3"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/>', 'pages' => [
            'settings' => 'Settings',
        ]],
    ];
}

/** Is this page enabled in the current install (same rules as the admin sidebar)? */
function admin_access_page_available(string $page): bool
{
    static $cache = [];
    if (isset($cache[$page])) {
        return $cache[$page];
    }
    $extra = [
        'tree-view' => static fn () => plan_uses_binary(),
        'matrix-tree' => static fn () => plan_uses_matrix(),
        'level-tree' => static fn () => plan_uses_level(),
        'package-assign-products' => static fn () => feature_module_allowed('products'),
        'report-package-sales' => static fn () => feature_module_allowed('packages'),
        'lapsed-income' => static fn () => feature_enabled('feature_referral_income'),
        'direct-franchise-login' => static fn () => feature_module_allowed('franchise'),
    ];
    $ok = true;
    try {
        $map = feature_admin_page_map();
        if (isset($map[$page]) && !feature_module_allowed($map[$page])) {
            $ok = false;
        }
        if ($ok && isset($extra[$page])) {
            $ok = (bool) $extra[$page]();
        }
    } catch (Throwable $e) {
        $ok = true;
    }
    return $cache[$page] = $ok;
}

/** Modules with only the pages available in this install; empty modules removed. */
function admin_access_available_modules(): array
{
    $out = [];
    foreach (admin_access_modules() as $key => $mod) {
        $mod['pages'] = array_filter($mod['pages'], static fn ($label, $page) => admin_access_page_available($page), ARRAY_FILTER_USE_BOTH);
        if ($mod['pages']) {
            $out[$key] = $mod;
        }
    }
    return $out;
}

/** @return array<string, string> page key => label (available pages only) */
function admin_access_all_pages(): array
{
    $all = [];
    foreach (admin_access_available_modules() as $mod) {
        $all += $mod['pages'];
    }
    return $all;
}

/** Keep only known, available page keys. */
function admin_access_clean_pages(array $pages): array
{
    $valid = admin_access_all_pages();
    $out = [];
    foreach ($pages as $p) {
        $p = (string) $p;
        if (isset($valid[$p]) && !in_array($p, $out, true)) {
            $out[] = $p;
        }
    }
    return $out;
}

function admin_roles_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_roles (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(80) NOT NULL UNIQUE,
        description VARCHAR(255) NULL,
        permissions TEXT NULL,
        status ENUM('active','inactive') NOT NULL DEFAULT 'active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $cols = [];
    foreach ($pdo->query('SHOW COLUMNS FROM admins') as $c) {
        $cols[strtolower((string) $c['Field'])] = true;
    }
    if (!isset($cols['role'])) {
        $pdo->exec("ALTER TABLE admins ADD COLUMN role ENUM('main','sub') NOT NULL DEFAULT 'main' AFTER full_name");
    }
    if (!isset($cols['role_id'])) {
        $pdo->exec('ALTER TABLE admins ADD COLUMN role_id INT NULL DEFAULT NULL AFTER role');
    }
    if (!isset($cols['created_by'])) {
        $pdo->exec('ALTER TABLE admins ADD COLUMN created_by INT NULL DEFAULT NULL');
    }
}

/** Decode a role's permissions column into a clean page list. */
function admin_role_pages(?string $json): array
{
    $list = json_decode((string) $json, true);
    return is_array($list) ? admin_access_clean_pages($list) : [];
}

/**
 * Current admin's access, loaded fresh per request so role edits / blocks apply immediately.
 * @return array{ok: bool, main: bool, pages: array<int, string>, role_name: string, reason: string}
 */
function admin_access(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    global $pdo;
    $none = ['ok' => false, 'main' => false, 'pages' => [], 'role_name' => '', 'reason' => 'Your admin account is inactive. Please contact the main admin.'];
    $full = ['ok' => true, 'main' => true, 'pages' => [], 'role_name' => 'Main Admin', 'reason' => ''];
    $adminId = (int) ($_SESSION['admin_id'] ?? 0);
    if ($adminId <= 0 || !$pdo instanceof PDO) {
        return $cache = $none;
    }
    $sql = 'SELECT a.status, a.role, r.name AS role_name, r.permissions, r.status AS role_status
        FROM admins a LEFT JOIN admin_roles r ON r.id = a.role_id WHERE a.id = ? LIMIT 1';
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$adminId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        try {
            admin_roles_ensure_schema($pdo);
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$adminId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e2) {
            // No role columns yet means no sub admins can exist — single main admin.
            return $cache = $full;
        }
    }
    if (!$row || $row['status'] !== 'active') {
        return $cache = $none;
    }
    if ($row['role'] !== 'sub') {
        return $cache = $full;
    }
    if (!admin_roles_feature_on()) {
        return $cache = ['reason' => 'Sub admin access is turned off. Please contact the main admin.'] + $none;
    }
    $pages = ($row['role_status'] ?? '') === 'active' ? admin_role_pages($row['permissions']) : [];
    return $cache = [
        'ok' => true,
        'main' => false,
        'pages' => $pages,
        'role_name' => (string) ($row['role_name'] ?? 'Sub Admin'),
        'reason' => '',
    ];
}

function admin_is_main(): bool
{
    return admin_access()['main'];
}

/** Can the current admin open this page key (file name without .php)? */
function admin_can(string $page): bool
{
    $page = strtolower(basename($page, '.php'));
    $access = admin_access();
    if (!$access['ok']) {
        return false;
    }
    if (in_array($page, admin_access_main_pages(), true)) {
        return $access['main'] && admin_roles_feature_on();
    }
    if ($access['main'] || in_array($page, admin_access_public_pages(), true)) {
        return true;
    }
    foreach (admin_access_aliases()[$page] ?? [$page] as $p) {
        if (in_array($p, $access['pages'], true)) {
            return true;
        }
    }
    return false;
}

/** True if the admin can open at least one of the given pages. */
function admin_can_any(array $pages): bool
{
    foreach ($pages as $p) {
        if (admin_can($p)) {
            return true;
        }
    }
    return false;
}

/**
 * Central guard: runs from require_admin() before any admin page code,
 * so every admin page (and its POST actions) is covered without per-page checks.
 */
function admin_guard_page(): void
{
    $access = admin_access();
    if (!$access['ok']) {
        session_clear_scope('admin');
        flash('error', $access['reason']);
        header('Location: login.php');
        exit;
    }
    $page = basename($_SERVER['PHP_SELF'] ?? '', '.php');
    if ($page === '' || admin_can($page)) {
        return;
    }
    flash('error', in_array($page, admin_access_main_pages(), true) && $access['main']
        ? 'Admin Roles is not enabled for this account.'
        : 'Access denied. You do not have permission to open that page.');
    header('Location: index.php');
    exit;
}

/** Reason a matching admins row may not sign in, or '' when allowed. */
function admin_login_block_reason(array $admin): string
{
    if (($admin['role'] ?? 'main') === 'sub' && !admin_roles_feature_on()) {
        return 'Sub admin access is turned off. Please contact the main admin.';
    }
    return '';
}

/** @return array<int, array<string, mixed>> */
function admin_roles_list(PDO $pdo, bool $activeOnly = false): array
{
    admin_roles_ensure_schema($pdo);
    $sql = 'SELECT r.*, (SELECT COUNT(*) FROM admins a WHERE a.role_id = r.id AND a.role = \'sub\') AS admin_count
        FROM admin_roles r' . ($activeOnly ? " WHERE r.status = 'active'" : '') . ' ORDER BY r.name';
    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}
