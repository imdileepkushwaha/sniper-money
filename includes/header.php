<?php
/**
 * Shared header / sidebar for admin panel
 */
require_admin();
feature_guard_admin_page();
$company = setting('company_name', 'Binary MLM');
$favUrl = company_favicon_url();
$currentPage = basename($_SERVER['PHP_SELF'], '.php');
$adminName = $_SESSION['admin_name'] ?? 'Admin';
$adminAccess = admin_access();
$isMainAdmin = $adminAccess['main'];
$adminRoleLabel = $isMainAdmin ? 'Client Admin' : $adminAccess['role_name'];
$can = static fn (string $page): bool => admin_can($page);
$showAdminRoles = $isMainAdmin && admin_roles_feature_on();

$featBinary = plan_uses_binary() && $can('tree-view');
$featMatrix = plan_uses_matrix() && $can('matrix-tree');
$featLevel = plan_uses_level() && $can('level-tree');
$featPackages = feature_module_allowed('packages');
$featProducts = feature_module_allowed('products');
$featTpin = feature_module_allowed('tpin');
$featActivations = feature_module_allowed('activations') && $can('activations');
$featWalletTopup = feature_module_allowed('wallet_topup') && $can('wallet-topup-requests');
$featWithdrawals = feature_module_allowed('withdrawals') && $can('withdrawals');
$featKyc = feature_module_allowed('kyc') && $can('approve-kyc');
$featUtility = feature_module_allowed('utility');
$featReports = feature_module_allowed('reports');
$featBinaryClosing = feature_module_allowed('binary_closing');
$featFranchise = feature_module_allowed('franchise');
$canSupport = $can('support-tickets');

$utilityPages = [
    'countries', 'states', 'cities', 'banks', 'bank-accounts',
    'news', 'direct-member-login',
];
$utilityOpen = in_array($currentPage, $utilityPages, true);

$memberPages = [
    'members', 'member-view', 'member-add', 'member-edit',
    'approve-kyc', 'tree-view', 'binary-tree', 'matrix-tree', 'level-tree', 'downline',
];
$membersOpen = in_array($currentPage, $memberPages, true);

$productPages = [
    'product-categories', 'product-subcategories', 'product-sizes', 'product-colors',
    'subcategory-settings', 'product-add', 'product-form', 'product-details', 'product-status',
    'product-orders', 'stock-report', 'vendors', 'stock-purchase', 'purchase-details',
];
$productOpen = in_array($currentPage, $productPages, true);

$franchisePages = [
    'franchisee-types', 'franchisee-add', 'franchisee-report', 'franchisee-wallet',
    'franchisee-purchase', 'franchisee-purchase-report', 'franchisee-stock',
];
$franchiseOpen = in_array($currentPage, $franchisePages, true);

$packagePages = ['packages', 'package-assign-products'];
$packageOpen = in_array($currentPage, $packagePages, true);

$reportPages = [
    'reports', 'report-commission', 'report-joining', 'report-package-sales',
    'report-top-earners', 'report-sniper', 'report-binary-closing', 'stock-report', 'tpin-report',
];
$reportOpen = in_array($currentPage, $reportPages, true);

$tpinPages = ['tpin', 'tpin-transfer', 'tpin-report'];
$tpinOpen = in_array($currentPage, $tpinPages, true);

$websitePages = ['website-slider', 'website-popup', 'website-gallery', 'website-legal'];
$websiteOpen = in_array($currentPage, $websitePages, true);

$notifyCount = 0;
$actNotifyCount = 0;
$topupNotifyCount = 0;
try {
    if ($featWithdrawals) {
        $notifyCount = (int) $pdo->query("SELECT COUNT(*) FROM withdrawals WHERE status = 'pending'")->fetchColumn();
    }
} catch (Throwable $e) {
    $notifyCount = 0;
}
try {
    if ($featActivations) {
        require_once __DIR__ . '/activation.php';
        $actNotifyCount = activation_pending_count($pdo);
    }
} catch (Throwable $e) {
    $actNotifyCount = 0;
}
try {
    if ($featWalletTopup) {
        require_once __DIR__ . '/wallet_topup.php';
        $topupNotifyCount = wallet_topup_pending_count($pdo);
    }
} catch (Throwable $e) {
    $topupNotifyCount = 0;
}
require_once __DIR__ . '/support.php';
$supportNotifyCount = $canSupport ? support_admin_pending_count($pdo) : 0;
$totalNotifyCount = $notifyCount + $actNotifyCount + $topupNotifyCount + $supportNotifyCount;
$adminUsername = $_SESSION['admin_username'] ?? 'admin';

function nav_ico(string $svg): string
{
    return '<span class="nav-ico">' . $svg . '</span>';
}

$icoDash = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 14a2 2 0 100-4 2 2 0 000 4z"/><path d="M16.24 7.76a6 6 0 010 8.49m-8.48-.01a6 6 0 010-8.49m11.31-2.82a10 10 0 010 14.14m-14.14 0a10 10 0 010-14.14"/></svg>';
$icoUsers = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>';
$icoTree = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="5" r="3"/><circle cx="6" cy="19" r="3"/><circle cx="18" cy="19" r="3"/><line x1="12" y1="8" x2="6" y2="16"/><line x1="12" y1="8" x2="18" y2="16"/></svg>';
$icoUtil = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/></svg>';
$icoPkg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg>';
$icoProduct = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>';
$icoMoney = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>';
$icoCard = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>';
$icoChart = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M18 20V10M12 20V4M6 20v-6"/></svg>';
$icoGear = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="3"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>';
$icoFranchise = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><path d="M9 21v-6h6v6"/><path d="M9 10h.01M15 10h.01"/></svg>';

$icoShield = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/></svg>';

/** Submenu link, shown only when the admin may open the page. */
$navSub = static function (string $page, string $label, string $currentPage, array $activeOn = []) use ($can): string {
    if (!$can($page)) {
        return '';
    }
    $active = in_array($currentPage, $activeOn ?: [$page], true) ? 'active' : '';
    return '<a href="' . $page . '.php" class="' . $active . '"><span class="dot"></span>' . e($label) . '</a>';
};

$chevronDown = '<svg class="nav-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="6 9 12 15 18 9"/></svg>';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php csrf_boot(); ?>
    <script>(function(){try{if(localStorage.getItem('mlm-theme')==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}})();</script>
    <style>html[data-theme="dark"]{color-scheme:dark;background:#000}html[data-theme="dark"] body{background:#000;color:#fff}</style>
    <title><?= e($pageTitle ?? 'Admin') ?> | <?= e($company) ?></title>
    <?php if ($favUrl): ?><link rel="icon" href="<?= e($favUrl) ?>"><?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/admin.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/admin.css') ?>">
    <link rel="stylesheet" href="../assets/css/theme-dark-admin.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/theme-dark-admin.css') ?>">
    <link rel="stylesheet" href="../assets/css/process-loader.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/process-loader.css') ?>">
</head>
<body>
<div class="app">
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            <div class="admin-brand-row">
                <span class="admin-brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                </span>
                <div class="admin-brand-copy">
                    <div class="brand-text">Client Admin</div>
                    <span class="admin-brand-sub">Client control</span>
                </div>
            </div>
            <div class="browse-card">
                <div class="browse-card-text">
                    <span class="browse-label">Browse</span>
                    <strong class="browse-nav">Navigation</strong>
                </div>
                <span class="browse-pill">Client Admin</span>
            </div>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-section">
                <div class="nav-section-head">
                    <span class="nav-section-label">Main</span>
                    <span class="nav-section-line"></span>
                </div>

                <a href="index.php" class="nav-link <?= $currentPage === 'index' ? 'active' : '' ?>">
                    <span class="nav-link-left">
                        <?= nav_ico($icoDash) ?>
                        <span class="nav-label">Dashboard</span>
                    </span>
                </a>

                <?php if ($featKyc || $featBinary || $featMatrix || $featLevel || $can('members') || $can('downline')): ?>
                <div class="nav-group <?= $membersOpen ? 'open' : '' ?>" data-nav-group>
                    <button type="button" class="nav-link nav-group-toggle <?= $membersOpen ? 'active' : '' ?>" data-nav-toggle>
                        <span class="nav-link-left">
                            <?= nav_ico($icoUsers) ?>
                            <span class="nav-label">Members</span>
                        </span>
                        <?= $chevronDown ?>
                    </button>
                    <div class="nav-submenu">
                        <?= $navSub('members', 'Member List', $currentPage, ['members', 'member-view', 'member-add', 'member-edit']) ?>
                        <?php if ($featKyc): ?>
                        <a href="approve-kyc.php" class="<?= $currentPage === 'approve-kyc' ? 'active' : '' ?>"><span class="dot"></span>Approve KYC</a>
                        <?php endif; ?>
                        <?php if ($featBinary): ?>
                        <a href="tree-view.php" class="<?= in_array($currentPage, ['tree-view', 'binary-tree'], true) ? 'active' : '' ?>"><span class="dot"></span>Tree View</a>
                        <?php endif; ?>
                        <?php if ($featMatrix): ?>
                        <a href="matrix-tree.php" class="<?= $currentPage === 'matrix-tree' ? 'active' : '' ?>"><span class="dot"></span>Matrix Tree</a>
                        <?php endif; ?>
                        <?php if ($featLevel): ?>
                        <a href="level-tree.php" class="<?= $currentPage === 'level-tree' ? 'active' : '' ?>"><span class="dot"></span>Level Tree</a>
                        <?php endif; ?>
                        <?= $navSub('downline', 'Downline', $currentPage) ?>
                    </div>
                </div>
                <?php endif; ?>
                <?php if ($showAdminRoles): ?>
                <a href="admin-users.php" class="nav-link <?= in_array($currentPage, ['admin-users', 'admin-roles'], true) ? 'active' : '' ?>">
                    <span class="nav-link-left">
                        <?= nav_ico($icoShield) ?>
                        <span class="nav-label">Admin Users &amp; Roles</span>
                    </span>
                </a>
                <?php endif; ?>
            </div>

            <div class="nav-section">
                <div class="nav-section-head">
                    <span class="nav-section-label">Modules</span>
                    <span class="nav-section-line"></span>
                </div>

                <?php if ($featUtility && admin_can_any($utilityPages)): ?>
                <div class="nav-group <?= $utilityOpen ? 'open' : '' ?>" data-nav-group>
                    <button type="button" class="nav-link nav-group-toggle <?= $utilityOpen ? 'active' : '' ?>" data-nav-toggle>
                        <span class="nav-link-left">
                            <?= nav_ico($icoUtil) ?>
                            <span class="nav-label">Utility Management</span>
                        </span>
                        <?= $chevronDown ?>
                    </button>
                    <div class="nav-submenu">
                        <?= $navSub('countries', 'Add Country', $currentPage) ?>
                        <?= $navSub('states', 'Add State', $currentPage) ?>
                        <?= $navSub('cities', 'Add City', $currentPage) ?>
                        <?= $navSub('bank-accounts', 'Payment Details', $currentPage) ?>
                        <?= $navSub('news', 'News Add', $currentPage) ?>
                        <?= $navSub('direct-member-login', 'Direct Member Login', $currentPage) ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if (false && $featProducts && admin_can_any($productPages)): // Product module removed ?>
                <div class="nav-group <?= $productOpen ? 'open' : '' ?>" data-nav-group>
                    <button type="button" class="nav-link nav-group-toggle <?= $productOpen ? 'active' : '' ?>" data-nav-toggle>
                        <span class="nav-link-left">
                            <?= nav_ico($icoProduct) ?>
                            <span class="nav-label">Product Management</span>
                        </span>
                        <?= $chevronDown ?>
                    </button>
                    <div class="nav-submenu">
                        <?= $navSub('product-categories', 'Add Category', $currentPage) ?>
                        <?= $navSub('product-subcategories', 'Add Sub-Category', $currentPage) ?>
                        <?= $navSub('product-sizes', 'Add Size', $currentPage) ?>
                        <?= $navSub('product-colors', 'Add Color', $currentPage) ?>
                        <?= $navSub('subcategory-settings', 'Subcategory Setting', $currentPage) ?>
                        <?= $navSub('product-form', 'Add Product', $currentPage, ['product-form', 'product-add']) ?>
                        <?= $navSub('product-details', 'Product Details', $currentPage, ['product-details', 'product-status']) ?>
                        <?= $navSub('product-orders', 'Product Orders', $currentPage) ?>
                        <?= $navSub('stock-report', 'Stock Report', $currentPage) ?>
                        <?= $navSub('vendors', 'Vendor Master', $currentPage) ?>
                        <?= $navSub('stock-purchase', 'Stock Purchase', $currentPage) ?>
                        <?= $navSub('purchase-details', 'Purchase Details', $currentPage) ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if (false && $featFranchise && admin_can_any($franchisePages)): // Franchise module removed ?>
                <div class="nav-group <?= $franchiseOpen ? 'open' : '' ?>" data-nav-group>
                    <button type="button" class="nav-link nav-group-toggle <?= $franchiseOpen ? 'active' : '' ?>" data-nav-toggle>
                        <span class="nav-link-left">
                            <?= nav_ico($icoFranchise) ?>
                            <span class="nav-label">Franchisee Master</span>
                        </span>
                        <?= $chevronDown ?>
                    </button>
                    <div class="nav-submenu">
                        <?= $navSub('franchisee-types', 'Franchisee Type Master', $currentPage) ?>
                        <?= $navSub('franchisee-add', 'Franchisee Add', $currentPage) ?>
                        <?= $navSub('franchisee-report', 'Franchisee Report', $currentPage) ?>
                        <?= $navSub('franchisee-wallet', 'Franchisee Wallet', $currentPage) ?>
                        <?= $navSub('franchisee-purchase', 'Product Purchase', $currentPage) ?>
                        <?= $navSub('franchisee-purchase-report', 'Product Purchase Report', $currentPage) ?>
                        <?= $navSub('franchisee-stock', 'Stock Details', $currentPage) ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($featPackages && admin_can_any($packagePages)): ?>
                <div class="nav-group <?= $packageOpen ? 'open' : '' ?>" data-nav-group>
                    <button type="button" class="nav-link nav-group-toggle <?= $packageOpen ? 'active' : '' ?>" data-nav-toggle>
                        <span class="nav-link-left">
                            <?= nav_ico($icoPkg) ?>
                            <span class="nav-label">Packages</span>
                        </span>
                        <?= $chevronDown ?>
                    </button>
                    <div class="nav-submenu">
                        <?= $navSub('packages', 'Add Packages', $currentPage) ?>
                        <?php if ($featProducts): ?>
                        <?= $navSub('package-assign-products', 'Assign Product', $currentPage) ?>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($featActivations): ?>
                <a href="activations.php" class="nav-link <?= $currentPage === 'activations' ? 'active' : '' ?>">
                    <span class="nav-link-left">
                        <?= nav_ico($icoPkg) ?>
                        <span class="nav-label">Activations</span>
                    </span>
                    <?php if ($actNotifyCount > 0): ?>
                    <span class="nav-badge"><?= $actNotifyCount > 9 ? '9+' : $actNotifyCount ?></span>
                    <?php endif; ?>
                </a>
                <?php endif; ?>

                <?php if ($featTpin && admin_can_any($tpinPages)): ?>
                <div class="nav-group <?= $tpinOpen ? 'open' : '' ?>" data-nav-group>
                    <button type="button" class="nav-link nav-group-toggle <?= $tpinOpen ? 'active' : '' ?>" data-nav-toggle>
                        <span class="nav-link-left">
                            <?= nav_ico($icoCard) ?>
                            <span class="nav-label">T-Pin Management</span>
                        </span>
                        <?= $chevronDown ?>
                    </button>
                    <div class="nav-submenu">
                        <?= $navSub('tpin', 'Add T-Pin', $currentPage) ?>
                        <?= $navSub('tpin-transfer', 'Transfer T-Pin', $currentPage) ?>
                        <?= $navSub('tpin-report', 'T-Pin Report', $currentPage) ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($can('commissions')): ?>
                <a href="commissions.php" class="nav-link <?= $currentPage === 'commissions' ? 'active' : '' ?>">
                    <span class="nav-link-left">
                        <?= nav_ico($icoMoney) ?>
                        <span class="nav-label">Commissions</span>
                    </span>
                </a>
                <?php endif; ?>

                <?php
                $sniperAdminOn = false;
                if (is_file(__DIR__ . '/sniper_plan.php')) {
                    require_once __DIR__ . '/sniper_plan.php';
                    $sniperAdminOn = sniper_plan_enabled();
                }
                ?>
                <?php if ($sniperAdminOn && $can('sniper-daily')): ?>
                <a href="sniper-daily.php" class="nav-link <?= $currentPage === 'sniper-daily' ? 'active' : '' ?>">
                    <span class="nav-link-left">
                        <?= nav_ico($icoMoney) ?>
                        <span class="nav-label">Daily Payout</span>
                    </span>
                </a>
                <?php endif; ?>

                <?php if ($sniperAdminOn && $can('direct-income-reverse')): ?>
                <a href="direct-income-reverse.php" class="nav-link <?= $currentPage === 'direct-income-reverse' ? 'active' : '' ?>">
                    <span class="nav-link-left">
                        <?= nav_ico($icoMoney) ?>
                        <span class="nav-label">Reverse Direct Income</span>
                    </span>
                </a>
                <?php endif; ?>

                <?php if (feature_enabled('feature_referral_income') && $can('lapsed-income')): ?>
                <a href="lapsed-income.php" class="nav-link <?= $currentPage === 'lapsed-income' ? 'active' : '' ?>">
                    <span class="nav-link-left">
                        <?= nav_ico($icoMoney) ?>
                        <span class="nav-label">Lapsed Income</span>
                    </span>
                </a>
                <?php endif; ?>

                <?php if ($featBinaryClosing && $can('binary-closing')): ?>
                <a href="binary-closing.php" class="nav-link <?= $currentPage === 'binary-closing' ? 'active' : '' ?>">
                    <span class="nav-link-left">
                        <?= nav_ico($icoTree) ?>
                        <span class="nav-label">Binary Closing</span>
                    </span>
                </a>
                <?php endif; ?>

                <?php if ($featWithdrawals): ?>
                <a href="withdrawals.php" class="nav-link <?= $currentPage === 'withdrawals' ? 'active' : '' ?>">
                    <span class="nav-link-left">
                        <?= nav_ico($icoCard) ?>
                        <span class="nav-label">Withdrawals</span>
                    </span>
                </a>
                <?php endif; ?>

                <?php if ($can('wallets')): ?>
                <a href="wallets.php" class="nav-link <?= $currentPage === 'wallets' ? 'active' : '' ?>">
                    <span class="nav-link-left">
                        <?= nav_ico($icoMoney) ?>
                        <span class="nav-label">Wallets</span>
                    </span>
                </a>
                <?php endif; ?>

                <?php if (feature_module_allowed('p2p') && $can('p2p-transfers')): ?>
                <a href="p2p-transfers.php" class="nav-link <?= $currentPage === 'p2p-transfers' ? 'active' : '' ?>">
                    <span class="nav-link-left">
                        <?= nav_ico($icoMoney) ?>
                        <span class="nav-label">P2P Transfers</span>
                    </span>
                </a>
                <?php endif; ?>

                <?php if ($featWalletTopup): ?>
                <a href="wallet-topup-requests.php" class="nav-link <?= $currentPage === 'wallet-topup-requests' ? 'active' : '' ?>">
                    <span class="nav-link-left">
                        <?= nav_ico($icoMoney) ?>
                        <span class="nav-label">Topup Requests</span>
                    </span>
                    <?php if ($topupNotifyCount > 0): ?>
                    <span class="nav-badge"><?= $topupNotifyCount > 9 ? '9+' : $topupNotifyCount ?></span>
                    <?php endif; ?>
                </a>
                <?php endif; ?>

                <?php if ($canSupport): ?>
                <a href="support-tickets.php" class="nav-link <?= in_array($currentPage, ['support-tickets', 'support-ticket'], true) ? 'active' : '' ?>">
                    <span class="nav-link-left">
                        <?= nav_ico('<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>') ?>
                        <span class="nav-label">Support Tickets</span>
                    </span>
                    <?php if ($supportNotifyCount > 0): ?>
                    <span class="nav-badge"><?= $supportNotifyCount > 9 ? '9+' : $supportNotifyCount ?></span>
                    <?php endif; ?>
                </a>
                <?php endif; ?>

                <?php if ($featReports && admin_can_any(array_merge($reportPages, $featProducts ? ['product-orders'] : []))): ?>
                <div class="nav-group <?= $reportOpen ? 'open' : '' ?>" data-nav-group>
                    <button type="button" class="nav-link nav-group-toggle <?= $reportOpen ? 'active' : '' ?>" data-nav-toggle>
                        <span class="nav-link-left">
                            <?= nav_ico($icoChart) ?>
                            <span class="nav-label">Reports</span>
                        </span>
                        <?= $chevronDown ?>
                    </button>
                    <div class="nav-submenu">
                        <?= $navSub('reports', 'Overview', $currentPage) ?>
                        <?= $navSub('report-commission', 'Commission Report', $currentPage) ?>
                        <?= $navSub('report-joining', 'Joining Report', $currentPage) ?>
                        <?php if ($featPackages): ?>
                        <?= $navSub('report-package-sales', 'Package Sales', $currentPage) ?>
                        <?php endif; ?>
                        <?= $navSub('report-top-earners', 'Top Earners', $currentPage) ?>
                        <?php if (!empty($sniperAdminOn)): ?>
                        <?= $navSub('report-sniper', 'Sniper Plan', $currentPage) ?>
                        <?php endif; ?>
                        <?php if ($featBinaryClosing): ?>
                        <?= $navSub('report-binary-closing', 'Binary Closing', $currentPage) ?>
                        <?php endif; ?>
                        <?php if ($featProducts): ?>
                        <?= $navSub('product-orders', 'Product Orders', $currentPage) ?>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($can('website-popup')): ?>
                <div class="nav-group <?= $websiteOpen ? 'open' : '' ?>" data-nav-group>
                    <button type="button" class="nav-link nav-group-toggle <?= $websiteOpen ? 'active' : '' ?>" data-nav-toggle>
                        <span class="nav-link-left">
                            <?= nav_ico('<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 014 10 15.3 15.3 0 01-4 10 15.3 15.3 0 01-4-10 15.3 15.3 0 014-10z"/></svg>') ?>
                            <span class="nav-label">Website Management</span>
                        </span>
                        <?= $chevronDown ?>
                    </button>
                    <div class="nav-submenu">
                        <?php if (false): // Add Slider hidden ?>
                        <?= $navSub('website-slider', 'Add Slider', $currentPage) ?>
                        <?php endif; ?>
                        <?= $navSub('website-popup', 'Add Popup', $currentPage) ?>
                        <?php if (false): // Add Gallery and Add Legal hidden ?>
                        <?= $navSub('website-gallery', 'Add Gallery', $currentPage) ?>
                        <?= $navSub('website-legal', 'Add Legal', $currentPage) ?>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($can('settings')): ?>
                <a href="settings.php" class="nav-link <?= $currentPage === 'settings' ? 'active' : '' ?>">
                    <span class="nav-link-left">
                        <?= nav_ico($icoGear) ?>
                        <span class="nav-label">Settings</span>
                    </span>
                </a>
                <?php endif; ?>
            </div>
        </nav>

        <div class="sidebar-footer">
            <a href="logout.php" class="logout-btn">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                Logout
            </a>
        </div>
    </aside>
    <div class="main">
        <header class="topbar">
            <button class="menu-toggle" id="menuToggle" aria-label="Menu">☰</button>
            <div class="topbar-welcome">
                <span class="eyebrow">Welcome back</span>
            </div>

            <div class="topbar-right">
                <button type="button" class="topbar-btn" data-theme-toggle title="Dark mode" aria-label="Switch to dark mode">
                    <svg class="theme-ico-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M21 14.5A8.5 8.5 0 1110.5 3a7 7 0 0010.5 11.5z"/></svg>
                    <svg class="theme-ico-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" hidden><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
                </button>
                <button type="button" class="topbar-btn" id="fullscreenBtn" title="Toggle fullscreen" aria-label="Fullscreen">
                    <svg class="ico-expand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><polyline points="15 3 21 3 21 9"/><polyline points="9 21 3 21 3 15"/><line x1="21" y1="3" x2="14" y2="10"/><line x1="3" y1="21" x2="10" y2="14"/></svg>
                    <svg class="ico-compress" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" hidden><polyline points="4 14 10 14 10 20"/><polyline points="20 10 14 10 14 4"/><line x1="14" y1="10" x2="21" y2="3"/><line x1="3" y1="21" x2="10" y2="14"/></svg>
                </button>

                <div class="topbar-dropdown" data-dropdown>
                    <button type="button" class="topbar-btn" data-dropdown-toggle title="Notifications" aria-label="Notifications" aria-expanded="false">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 01-3.46 0"/></svg>
                        <?php if ($totalNotifyCount > 0): ?>
                        <span class="notify-badge"><?= $totalNotifyCount > 9 ? '9+' : $totalNotifyCount ?></span>
                        <?php endif; ?>
                    </button>
                    <div class="dropdown-menu dropdown-notify" data-dropdown-menu>
                        <div class="dropdown-head">Notifications</div>
                        <?php if ($totalNotifyCount > 0): ?>
                        <?php if ($actNotifyCount > 0): ?>
                        <a href="activations.php?status=pending" class="dropdown-item">
                            <span class="ni red"></span>
                            <div>
                                <strong><?= $actNotifyCount ?> pending activation<?= $actNotifyCount > 1 ? 's' : '' ?></strong>
                                <small>Verify transaction hash &amp; approve</small>
                            </div>
                        </a>
                        <?php endif; ?>
                        <?php if ($topupNotifyCount > 0): ?>
                        <a href="wallet-topup-requests.php?status=pending" class="dropdown-item">
                            <span class="ni red"></span>
                            <div>
                                <strong><?= $topupNotifyCount ?> pending topup<?= $topupNotifyCount > 1 ? 's' : '' ?></strong>
                                <small>Credit Topup Wallet</small>
                            </div>
                        </a>
                        <?php endif; ?>
                        <?php if ($supportNotifyCount > 0): ?>
                        <a href="support-tickets.php?status=active" class="dropdown-item">
                            <span class="ni red"></span>
                            <div>
                                <strong><?= $supportNotifyCount ?> support ticket<?= $supportNotifyCount > 1 ? 's' : '' ?></strong>
                                <small>Waiting for reply</small>
                            </div>
                        </a>
                        <?php endif; ?>
                        <?php if ($notifyCount > 0): ?>
                        <a href="withdrawals.php?status=pending" class="dropdown-item">
                            <span class="ni red"></span>
                            <div>
                                <strong><?= $notifyCount ?> pending withdrawal<?= $notifyCount > 1 ? 's' : '' ?></strong>
                                <small>Action required</small>
                            </div>
                        </a>
                        <?php endif; ?>
                        <?php else: ?>
                        <div class="dropdown-empty">No new notifications</div>
                        <?php endif; ?>
                        <?php if ($featWalletTopup): ?>
                        <a href="wallet-topup-requests.php?status=pending" class="dropdown-foot">View topup requests</a>
                        <?php elseif ($featWithdrawals): ?>
                        <a href="withdrawals.php?status=pending" class="dropdown-foot">View withdrawals</a>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="topbar-dropdown" data-dropdown>
                    <button type="button" class="user-pill" data-dropdown-toggle aria-expanded="false" aria-haspopup="true">
                        <span class="user-avatar">
                            <?= strtoupper(substr($adminName, 0, 1)) ?>
                            <span class="online-dot"></span>
                        </span>
                        <span class="user-meta">
                            <strong><?= e($adminUsername) ?></strong>
                            <small><?= e($adminRoleLabel) ?></small>
                        </span>
                        <svg class="user-caret" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                    </button>
                    <div class="dropdown-menu dropdown-user" data-dropdown-menu>
                        <div class="dropdown-user-head">
                            <span class="user-avatar sm"><?= strtoupper(substr($adminName, 0, 1)) ?></span>
                            <div>
                                <strong><?= e($adminName) ?></strong>
                                <small>@<?= e($adminUsername) ?></small>
                            </div>
                        </div>
                        <?php if ($can('settings')): ?>
                        <a href="settings.php" class="dropdown-item">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="3"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>
                            Settings
                        </a>
                        <?php endif; ?>
                        <?php if ($showAdminRoles): ?>
                        <a href="admin-users.php" class="dropdown-item">
                            <?= $icoShield ?>
                            Admin Users &amp; Roles
                        </a>
                        <?php endif; ?>
                        <?php if ($featReports && $can('reports')): ?>
                        <a href="reports.php" class="dropdown-item">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M18 20V10M12 20V4M6 20v-6"/></svg>
                            Reports
                        </a>
                        <?php endif; ?>
                        <div class="dropdown-divider"></div>
                        <a href="logout.php" class="dropdown-item danger">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                            Logout
                        </a>
                    </div>
                </div>
            </div>
        </header>
        <main class="content">
            <?php if (function_exists('ops_announce_render')) { ops_announce_render(); } ?>
            <?php $flash = get_flash(); if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
            <?php endif; ?>

            <?php
            $pageLabel = $pageTitle ?? 'Dashboard';
            $breadcrumbs = [['label' => 'Dashboard', 'href' => 'index.php']];

            if ($currentPage === 'index') {
                $breadcrumbs = [['label' => 'Dashboard', 'href' => null]];
            } elseif ($membersOpen) {
                $breadcrumbs[] = ['label' => 'Members', 'href' => $currentPage === 'members' ? null : 'members.php'];
                if ($currentPage !== 'members') {
                    $breadcrumbs[] = ['label' => $pageLabel, 'href' => null];
                } else {
                    $breadcrumbs[count($breadcrumbs) - 1] = ['label' => $pageLabel, 'href' => null];
                }
            } elseif ($websiteOpen) {
                $breadcrumbs[] = ['label' => 'Website Management', 'href' => null];
                $breadcrumbs[] = ['label' => $pageLabel, 'href' => null];
            } elseif ($utilityOpen) {
                $breadcrumbs[] = ['label' => 'Utility', 'href' => null];
                $breadcrumbs[] = ['label' => $pageLabel, 'href' => null];
            } elseif ($productOpen) {
                $breadcrumbs[] = ['label' => 'Products', 'href' => $currentPage === 'product-details' ? null : 'product-details.php'];
                if ($currentPage === 'purchase-details') {
                    $breadcrumbs[] = ['label' => 'Stock Purchase', 'href' => 'stock-purchase.php'];
                    $breadcrumbs[] = ['label' => $pageLabel, 'href' => null];
                } elseif ($currentPage === 'product-details') {
                    $breadcrumbs[count($breadcrumbs) - 1] = ['label' => $pageLabel, 'href' => null];
                } else {
                    $breadcrumbs[] = ['label' => $pageLabel, 'href' => null];
                }
            } elseif ($packageOpen) {
                $breadcrumbs[] = ['label' => 'Packages', 'href' => 'packages.php'];
                $breadcrumbs[] = ['label' => $pageLabel, 'href' => null];
            } elseif ($reportOpen) {
                $breadcrumbs[] = ['label' => 'Reports', 'href' => 'reports.php'];
                $breadcrumbs[] = ['label' => $pageLabel, 'href' => null];
            } elseif ($tpinOpen) {
                $breadcrumbs[] = ['label' => 'T-Pin Management', 'href' => 'tpin.php'];
                $breadcrumbs[] = ['label' => $pageLabel, 'href' => null];
            } else {
                $breadcrumbs[] = ['label' => $pageLabel, 'href' => null];
            }
            ?>
            <div class="page-banner">
                <div class="page-banner-left">
                    <div class="page-banner-icon">
                        <svg viewBox="0 0 24 24"><path d="M12 14a2 2 0 100-4 2 2 0 000 4z"/><path d="M16.24 7.76a6 6 0 010 8.49m-8.48-.01a6 6 0 010-8.49m11.31-2.82a10 10 0 010 14.14m-14.14 0a10 10 0 010-14.14"/></svg>
                    </div>
                    <div class="page-banner-meta">
                        <span class="page-banner-badge"><span class="dot"></span> Admin Panel</span>
                        <h2><?= e($pageLabel) ?></h2>
                    </div>
                </div>
                <nav class="page-breadcrumb" aria-label="Breadcrumb">
                    <ol>
                        <li class="page-breadcrumb-home" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 14a2 2 0 100-4 2 2 0 000 4z"/><path d="M16.24 7.76a6 6 0 010 8.49m-8.48-.01a6 6 0 010-8.49m11.31-2.82a10 10 0 010 14.14m-14.14 0a10 10 0 010-14.14"/></svg>
                        </li>
                        <?php foreach ($breadcrumbs as $i => $crumb): ?>
                        <li>
                            <span class="page-breadcrumb-sep" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="9 18 15 12 9 6"/></svg>
                            </span>
                            <?php if (!empty($crumb['href'])): ?>
                                <a href="<?= e($crumb['href']) ?>"><?= e($crumb['label']) ?></a>
                            <?php else: ?>
                                <span class="current" aria-current="page"><?= e($crumb['label']) ?></span>
                            <?php endif; ?>
                        </li>
                        <?php endforeach; ?>
                    </ol>
                </nav>
            </div>
