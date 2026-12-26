<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../../includes/kyc.php';
require_once __DIR__ . '/../../includes/withdrawal.php';
require_once __DIR__ . '/../../includes/activation.php';
require_once __DIR__ . '/../../includes/wallet.php';
require_user();
feature_guard_user_page();

$user = current_user($pdo);
if (!$user || ($user['status'] ?? '') === 'blocked') {
    unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_code']);
    header('Location: login.php');
    exit;
}

if (!function_exists('user_panel_icon')) {
    function user_panel_icon(string $name): string
    {
        $icons = [
            'grid' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>',
            'list' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 6h13M8 12h13M8 18h13"/><path d="M3 6h.01M3 12h.01M3 18h.01"/></svg>',
            'income' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 2v20M17 6H9.5a3.5 3.5 0 000 7H14a3.5 3.5 0 010 7H6"/></svg>',
            'clock' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
            'users' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>',
            'wallet' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>',
            'swap' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 1l4 4-4 4"/><path d="M3 11V9a4 4 0 014-4h14"/><path d="M7 23l-4-4 4-4"/><path d="M21 13v2a4 4 0 01-4 4H3"/></svg>',
            'user' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
            'lock' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>',
            'ticket' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 9a3 3 0 000 6v3a2 2 0 002 2h14a2 2 0 002-2v-3a3 3 0 010-6V6a2 2 0 00-2-2H5a2 2 0 00-2 2z"/></svg>',
            'news' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><path d="M14 2v6h6"/></svg>',
            'levels' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19h16M7 15V9M12 15V5M17 15v-3"/></svg>',
        ];
        return $icons[$name] ?? $icons['grid'];
    }
}

if (!function_exists('user_panel_head')) {
    function user_panel_head(string $tone, string $kicker, string $title, string $icon = 'grid', string $actionHtml = ''): void
    {
        if (!in_array($tone, ['blue', 'green', 'coral', 'gold'], true)) {
            $tone = 'blue';
        }
        ?>
        <div class="up-panel-head is-<?= e($tone) ?>">
            <div class="up-panel-head-main">
                <span class="up-panel-head-ico" aria-hidden="true"><?= user_panel_icon($icon) ?></span>
                <div>
                    <span class="up-panel-kicker"><?= e($kicker) ?></span>
                    <h2><?= e($title) ?></h2>
                </div>
            </div>
            <?php if ($actionHtml !== '') { echo $actionHtml; } ?>
        </div>
        <?php
    }
}

$company = setting('company_name', 'Binary MLM');
$logoUrl = company_logo_url();
$favUrl = company_favicon_url();
$pageTitle = $pageTitle ?? 'Dashboard';
$currentPage = basename($_SERVER['PHP_SELF'], '.php');
$initials = user_initials($user['full_name'] ?? 'User');

$featBinary = plan_uses_binary();
$featMatrix = plan_uses_matrix();
$featLevel = plan_uses_level() || plan_mode() === 'level' || plan_mode() === 'unilevel';
$featTpin = feature_module_allowed('tpin'); // false when SA T-PIN switch OFF or Product Only
$featActivations = feature_module_allowed('activations');
$featWalletTopup = feature_module_allowed('wallet_topup');
$featWalletActivate = feature_module_allowed('wallet_activate');
$featProducts = feature_module_allowed('products');
$featWithdrawals = feature_module_allowed('withdrawals');
$featKyc = feature_module_allowed('kyc');
$featIncomeBinary = feature_module_allowed('income_binary');
$featIncomeLevel = feature_module_allowed('income_level');
$featIncomeReferral = feature_module_allowed('income_referral');
$featIncomeMatching = feature_module_allowed('income_matching');
$productActivatesNav = feature_enabled('feature_product_activates_package');
$productMinActivate = product_activate_min_amount();

$needsActivationNav = $featActivations && empty($user['package_id']);
$needsShopActivationNav = !$featActivations && $productActivatesNav && $featProducts && empty($user['package_id']);
$canUpgradeNav = $featActivations && !$needsActivationNav && activation_can_upgrade($pdo, $user);
$sniperInvestNav = $featActivations && function_exists('activation_sniper_amount_mode') && activation_sniper_amount_mode();
$actPendingNav = $featActivations ? activation_pending_request($pdo, (int) $user['id']) : null;
$showPlanNav = $featActivations && ($needsActivationNav || $canUpgradeNav || $actPendingNav || $sniperInvestNav);
$planNavIsUpgrade = !$needsActivationNav && !$sniperInvestNav;
$planNavLabel = $sniperInvestNav
    ? 'Invest Fund'
    : ($planNavIsUpgrade ? 'Upgrade' : 'Activate');
$planNavHref = $sniperInvestNav ? 'invest-fund.php' : 'activate.php';
$planNavPending = (bool) $actPendingNav;

$isDash = ($currentPage === 'index');
$isActivate = ($currentPage === 'activate' || $currentPage === 'invest-fund');
$isShare = ($currentPage === 'share');
$isTpin = ($currentPage === 'tpin');
$featP2p = feature_module_allowed('p2p');
$featTxnPwd = feature_module_allowed('txn_password');
$profilePages = ['profile', 'edit-profile', 'change-password', 'upload-photo'];
if ($featTxnPwd) {
    $profilePages[] = 'transaction-password';
}
$profileOpen = in_array($currentPage, $profilePages, true);
$kycPages = ['kyc-pan', 'kyc-aadhar'];
$kycOpen = in_array($currentPage, $kycPages, true);
$kycIncomplete = $featKyc ? kyc_incomplete_count($pdo, (int) $user['id']) : 0;
$kycBadge = $kycIncomplete > 0 ? $kycIncomplete : count($kycPages);
$kycBadgeAlert = $kycIncomplete > 0;
$teamPages = ['my-network', 'my-direct', 'my-downline'];
if ($featBinary) {
    $teamPages[] = 'my-treeview';
}
if ($featMatrix) {
    $teamPages[] = 'matrix-tree';
}
if ($featLevel) {
    $teamPages[] = 'level-tree';
}
$teamOpen = in_array($currentPage, $teamPages, true);
$teamBadge = count($teamPages);
$shopPages = ['purchase-product', 'purchase-cart', 'purchase-checkout', 'purchase-report', 'purchase-tracking', 'purchase-invoice'];
$shopOpen = in_array($currentPage, $shopPages, true);
$shopBadge = count($shopPages);
$wdPages = ['withdrawal-fund', 'withdrawal-report'];
$wdOpen = in_array($currentPage, $wdPages, true);
$wdPendingBadge = $featWithdrawals ? wd_pending_count($pdo, (int) $user['id']) : 0;
$wdBadge = $wdPendingBadge > 0 ? $wdPendingBadge : count($wdPages);
$wdBadgeAlert = $wdPendingBadge > 0;
$walletEnabledTypes = function_exists('wallet_types_enabled') ? wallet_types_enabled() : [];
$walletPages = ['wallet', 'wallet-transfer'];
foreach ($walletEnabledTypes as $wk => $wmeta) {
    $walletPages[] = pathinfo((string) ($wmeta['page'] ?? ''), PATHINFO_FILENAME);
}
if ($featWalletActivate) {
    $walletPages[] = 'wallet-topup-activate';
}
if ($featP2p) {
    $walletPages[] = 'wallet-p2p';
}
$walletOpen = in_array($currentPage, $walletPages, true);
$walletBadge = count($walletPages);
$incomePages = ['income-summary', 'income-salary', 'income-trade', 'salary-rank'];
if ($featIncomeBinary) {
    $incomePages[] = 'income-binary';
}
if ($featIncomeReferral) {
    $incomePages[] = 'income-referral';
}
if ($featIncomeMatching) {
    $incomePages[] = 'income-matching';
}
if ($featIncomeLevel) {
    $incomePages[] = 'income-level';
}
$incomeOpen = in_array($currentPage, $incomePages, true);
$incomeBadge = count($incomePages);
$reportPages = ['transaction-report'];
$reportOpen = in_array($currentPage, $reportPages, true);
$reportBadge = count($reportPages);

$userNotifyItems = [];
if ($needsActivationNav) {
    if ($actPendingNav) {
        $userNotifyItems[] = [
            'href' => $planNavHref,
            'title' => 'Invest request pending approval',
            'small' => 'Payment submitted — waiting for admin',
            'tone' => 'amber',
        ];
    } else {
        $userNotifyItems[] = [
            'href' => $planNavHref,
            'title' => (str_contains($planNavHref, 'invest') ? 'Invest Fund' : 'Activate your account'),
            'small' => (str_contains($planNavHref, 'invest') ? 'Enter amount and submit payment' : 'Pay package amount and submit transaction hash'),
            'tone' => 'red',
        ];
    }
} elseif ($needsShopActivationNav) {
    $shopActivateHref = product_shop_activation_cta_href($pdo, $user);
    $minHint = str_contains($shopActivateHref, 'wallet-topup')
        ? 'Add money first, then buy a product'
        : (str_contains($shopActivateHref, 'wallet-transfer')
            ? 'Transfer Topup → Shopping, then buy'
            : ($productMinActivate > 0
                ? 'Buy a product of at least ' . strip_tags(currency($productMinActivate))
                : 'Buy an eligible product from the shop'));
    $userNotifyItems[] = [
        'href' => $shopActivateHref,
        'title' => 'Activate via product purchase',
        'small' => $minHint,
        'tone' => 'red',
    ];
} elseif ($actPendingNav && in_array(($actPendingNav['request_type'] ?? ''), ['upgrade', 'reinvest'], true)) {
    $userNotifyItems[] = [
        'href' => $planNavHref,
        'title' => (($actPendingNav['request_type'] ?? '') === 'reinvest')
            ? 'Additional invest pending'
            : 'Upgrade pending approval',
        'small' => (($actPendingNav['request_type'] ?? '') === 'reinvest')
            ? 'Payment under review'
            : 'Difference payment under review',
        'tone' => 'amber',
    ];
} elseif ($canUpgradeNav) {
    $userNotifyItems[] = [
        'href' => $planNavHref,
        'title' => 'Upgrade your plan',
        'small' => 'Pay only the package difference',
        'tone' => 'blue',
    ];
}
if ($wdPendingBadge > 0) {
    $userNotifyItems[] = [
        'href' => 'withdrawal-report.php',
        'title' => $wdPendingBadge . ' withdrawal request' . ($wdPendingBadge > 1 ? 's' : '') . ' pending',
        'small' => 'Track payout status',
        'tone' => 'blue',
    ];
}
try {
    $newsNotify = $pdo->query("
        SELECT title, published_at
        FROM news
        WHERE status = 'active'
        ORDER BY COALESCE(published_at, '1970-01-01') DESC, id DESC
        LIMIT 3
    ")->fetchAll();
    foreach ($newsNotify as $nn) {
        $userNotifyItems[] = [
            'href' => 'index.php#newsTitle',
            'title' => (string) $nn['title'],
            'small' => !empty($nn['published_at']) ? app_datetime($nn['published_at'], 'd M Y') : 'Company news',
            'tone' => 'green',
        ];
    }
} catch (Throwable $e) {
    // ignore
}
$userNotifyCount = count($userNotifyItems);

$icoDash = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/></svg>';
$icoKyc = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 2l3 7h7l-5.5 4.5L18 21l-6-4-6 4 1.5-7.5L2 9h7z"/></svg>';
$icoTeam = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>';
$icoIncome = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12"/><path d="M6 8h12"/><path d="m6 13 8.5 8"/><path d="M6 13h3"/><path d="M9 13c6.667 0 6.667-10 0-10"/></svg>';
$icoWd = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><circle cx="16" cy="15" r="1.5" fill="currentColor" stroke="none"/></svg>';
$icoWallet = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 7H4a2 2 0 00-2 2v10a2 2 0 002 2h16a2 2 0 002-2V9a2 2 0 00-2-2z"/><path d="M16 7V5a2 2 0 00-2-2H6"/><circle cx="16" cy="14" r="1.5" fill="currentColor" stroke="none"/></svg>';
$icoShop = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg>';
$icoReports = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><line x1="10" y1="9" x2="8" y2="9"/></svg>';
$icoActivate = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>';
$icoTpin = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M7 9h4M7 13h10M15 9h2"/></svg>';
$chevron = '<svg class="up-nav-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="6 9 12 15 18 9"/></svg>';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#070b10">
    <?php csrf_boot(); ?>
    <script>(function(){try{if(localStorage.getItem('mlm-theme')==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}})();</script>
    <style>html{background:#05080c}html[data-theme="dark"]{color-scheme:dark;background:#0b1220}html[data-theme="dark"] body{background:#0b1220;color:#e5e7eb}</style>
    <title><?= e($pageTitle) ?> | <?= e($company) ?></title>
    <?php if ($favUrl): ?><link rel="icon" href="<?= e($favUrl) ?>"><?php endif; ?>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;0,700;1,500&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/user.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/user.css') ?>">
    <link rel="stylesheet" href="assets/css/theme-dark.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/theme-dark.css') ?>">
    <link rel="stylesheet" href="assets/css/user-app-shell.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/user-app-shell.css') ?>">
    <link rel="stylesheet" href="../assets/css/process-loader.css?v=<?= (int) @filemtime(__DIR__ . '/../../assets/css/process-loader.css') ?>">
</head>
<body class="up-body<?= !empty($bodyClass) ? ' ' . e($bodyClass) : '' ?>">
<div class="up-app">
    <aside class="up-sidebar" id="upSidebar">
        <div class="up-brand<?= $logoUrl ? ' has-logo' : '' ?>">
            <?php if ($logoUrl): ?>
            <img class="up-brand-logo" src="<?= e($logoUrl) ?>" alt="<?= e($company) ?>">
            <?php else: ?>
            <span class="up-brand-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
            </span>
            <div class="up-brand-text"><?= e($company) ?></div>
            <?php endif; ?>
        </div>

        <nav class="up-nav">
            <?php if (false || $featTpin): // Dashboard, Invest Fund, Invite Now sidebar hidden ?>
            <div class="up-nav-section">
                <div class="up-nav-label">Dashboard</div>
                <?php if (false): // Dashboard sidebar hidden ?>
                <a href="index.php" class="up-nav-item<?= $isDash ? ' is-active' : '' ?>">
                    <span class="up-nav-ico"><?= $icoDash ?></span>
                    <span class="up-nav-text">Dashboard</span>
                </a>
                <?php endif; ?>
                <?php if (false && $showPlanNav): // Invest Fund sidebar hidden ?>
                <a href="<?= e($planNavHref) ?>" class="up-nav-item<?= $isActivate ? ' is-active' : '' ?>">
                    <span class="up-nav-ico"><?= $icoActivate ?></span>
                    <span class="up-nav-text"><?= e($planNavLabel) ?></span>
                    <?php if ($planNavPending): ?>
                        <span class="up-nav-badge">1</span>
                    <?php endif; ?>
                </a>
                <?php endif; ?>
                <?php if (false): // Invite Now sidebar hidden ?>
                <a href="share.php" class="up-nav-item<?= $isShare ? ' is-active' : '' ?>">
                    <span class="up-nav-ico"><?= $icoTeam ?></span>
                    <span class="up-nav-text">Invite Now</span>
                </a>
                <?php endif; ?>
                <?php if ($featTpin): ?>
                <a href="tpin.php" class="up-nav-item<?= $isTpin ? ' is-active' : '' ?>">
                    <span class="up-nav-ico"><?= $icoTpin ?></span>
                    <span class="up-nav-text">T-Pin</span>
                </a>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if ($featKyc): // My Team and My Income sidebar hidden ?>
            <div class="up-nav-section">
                <div class="up-nav-label">Network</div>
                <?php if ($featKyc): ?>
                <div class="up-nav-group<?= $kycOpen ? ' is-open' : '' ?>" data-up-nav-group>
                    <button type="button" class="up-nav-item up-nav-toggle<?= $kycOpen ? ' is-active' : '' ?>" data-up-nav-toggle aria-expanded="<?= $kycOpen ? 'true' : 'false' ?>">
                        <span class="up-nav-ico"><?= $icoKyc ?></span>
                        <span class="up-nav-text">KYC</span>
                        <span class="up-nav-badge<?= $kycBadgeAlert ? ' is-alert' : '' ?>" title="<?= $kycBadgeAlert ? 'Incomplete KYC documents' : 'KYC documents' ?>"><?= (int) $kycBadge ?></span>
                        <?= $chevron ?>
                    </button>
                    <div class="up-nav-sub" id="upNavSubKyc">
                        <div class="up-nav-sub-inner">
                            <a href="kyc-pan.php" class="up-nav-sublink<?= $currentPage === 'kyc-pan' ? ' is-active' : '' ?>">Pan Card</a>
                            <a href="kyc-aadhar.php" class="up-nav-sublink<?= $currentPage === 'kyc-aadhar' ? ' is-active' : '' ?>">Address Proof/Aadhar</a>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <?php if (false): // My Team sidebar hidden ?>
                <div class="up-nav-group<?= $teamOpen ? ' is-open' : '' ?>" data-up-nav-group>
                    <button type="button" class="up-nav-item up-nav-toggle<?= $teamOpen ? ' is-active' : '' ?>" data-up-nav-toggle aria-expanded="<?= $teamOpen ? 'true' : 'false' ?>">
                        <span class="up-nav-ico"><?= $icoTeam ?></span>
                        <span class="up-nav-text">My Team</span>
                        <span class="up-nav-badge"><?= (int) $teamBadge ?></span>
                        <?= $chevron ?>
                    </button>
                    <div class="up-nav-sub" id="upNavSubTeam">
                        <div class="up-nav-sub-inner">
                            <a href="my-network.php" class="up-nav-sublink<?= $currentPage === 'my-network' ? ' is-active' : '' ?>">My Network</a>
                            <a href="my-direct.php" class="up-nav-sublink<?= $currentPage === 'my-direct' ? ' is-active' : '' ?>">My Direct</a>
                            <a href="my-downline.php" class="up-nav-sublink<?= $currentPage === 'my-downline' ? ' is-active' : '' ?>">My Downline</a>
                            <?php if ($featBinary): ?>
                            <a href="my-treeview.php" class="up-nav-sublink<?= $currentPage === 'my-treeview' ? ' is-active' : '' ?>">My Treeview</a>
                            <?php endif; ?>
                            <?php if ($featMatrix): ?>
                            <a href="matrix-tree.php" class="up-nav-sublink<?= $currentPage === 'matrix-tree' ? ' is-active' : '' ?>">Matrix Tree</a>
                            <?php endif; ?>
                            <?php if ($featLevel): ?>
                            <a href="level-tree.php" class="up-nav-sublink<?= $currentPage === 'level-tree' ? ' is-active' : '' ?>">Level Tree</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <?php if (false): // My Income sidebar hidden ?>
                <div class="up-nav-group<?= $incomeOpen ? ' is-open' : '' ?>" data-up-nav-group>
                    <button type="button" class="up-nav-item up-nav-toggle<?= $incomeOpen ? ' is-active' : '' ?>" data-up-nav-toggle aria-expanded="<?= $incomeOpen ? 'true' : 'false' ?>">
                        <span class="up-nav-ico"><?= $icoIncome ?></span>
                        <span class="up-nav-text">My Income</span>
                        <span class="up-nav-badge"><?= (int) $incomeBadge ?></span>
                        <?= $chevron ?>
                    </button>
                    <div class="up-nav-sub" id="upNavSubIncome">
                        <div class="up-nav-sub-inner">
                            <a href="income-summary.php" class="up-nav-sublink<?= $currentPage === 'income-summary' ? ' is-active' : '' ?>">Income Summary</a>
                            <?php if ($featIncomeBinary): ?>
                            <a href="income-binary.php" class="up-nav-sublink<?= $currentPage === 'income-binary' ? ' is-active' : '' ?>">Binary Income</a>
                            <?php endif; ?>
                            <?php if ($featIncomeReferral): ?>
                            <a href="income-referral.php" class="up-nav-sublink<?= $currentPage === 'income-referral' ? ' is-active' : '' ?>">Direct Income</a>
                            <?php endif; ?>
                            <?php if ($featIncomeMatching): ?>
                            <a href="income-matching.php" class="up-nav-sublink<?= $currentPage === 'income-matching' ? ' is-active' : '' ?>">Matching Income</a>
                            <?php endif; ?>
                            <?php if ($featIncomeLevel): ?>
                            <a href="income-level.php" class="up-nav-sublink<?= $currentPage === 'income-level' ? ' is-active' : '' ?>">Level Income</a>
                            <?php endif; ?>
                            <?php if (function_exists('sniper_plan_enabled') && sniper_plan_enabled()): ?>
                            <a href="salary-rank.php" class="up-nav-sublink<?= $currentPage === 'salary-rank' ? ' is-active' : '' ?>">Salary Rank</a>
                            <a href="income-salary.php" class="up-nav-sublink<?= $currentPage === 'income-salary' ? ' is-active' : '' ?>">Salary Income</a>
                            <a href="income-trade.php" class="up-nav-sublink<?= $currentPage === 'income-trade' ? ' is-active' : '' ?>">Daily ROI</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

            </div>
            <?php endif; ?>

            <?php if (false): // My Wallets sidebar hidden ?>
            <div class="up-nav-section">
                <div class="up-nav-label">Wallets</div>
                <div class="up-nav-group<?= $walletOpen ? ' is-open' : '' ?>" data-up-nav-group>
                    <button type="button" class="up-nav-item up-nav-toggle<?= $walletOpen ? ' is-active' : '' ?>" data-up-nav-toggle aria-expanded="<?= $walletOpen ? 'true' : 'false' ?>">
                        <span class="up-nav-ico"><?= $icoWallet ?></span>
                        <span class="up-nav-text">My Wallets</span>
                        <span class="up-nav-badge"><?= (int) $walletBadge ?></span>
                        <?= $chevron ?>
                    </button>
                    <div class="up-nav-sub" id="upNavSubWallet">
                        <div class="up-nav-sub-inner">
                            <a href="wallet.php" class="up-nav-sublink<?= $currentPage === 'wallet' ? ' is-active' : '' ?>">Overview</a>
                            <?php foreach ($walletEnabledTypes as $wk => $wmeta):
                                $wPage = pathinfo((string) ($wmeta['page'] ?? ''), PATHINFO_FILENAME);
                            ?>
                            <a href="<?= e((string) $wmeta['page']) ?>" class="up-nav-sublink<?= $currentPage === $wPage ? ' is-active' : '' ?>"><?= e((string) $wmeta['label']) ?></a>
                            <?php endforeach; ?>
                            <?php if ($featWalletActivate): ?>
                            <a href="wallet-topup-activate.php" class="up-nav-sublink<?= $currentPage === 'wallet-topup-activate' ? ' is-active' : '' ?>">Activate Member</a>
                            <?php endif; ?>
                            <?php if (false && count($walletEnabledTypes) >= 2): // Wallet-to-wallet transfer hidden ?>
                            <a href="wallet-transfer.php" class="up-nav-sublink<?= $currentPage === 'wallet-transfer' ? ' is-active' : '' ?>">Transfer</a>
                            <?php endif; ?>
                            <?php if ($featP2p): ?>
                            <a href="wallet-p2p.php" class="up-nav-sublink<?= $currentPage === 'wallet-p2p' ? ' is-active' : '' ?>">P2P Transfer</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if (false && $featProducts): // Product module removed ?>
            <div class="up-nav-section">
                <div class="up-nav-label">Shopping</div>
                <div class="up-nav-group<?= $shopOpen ? ' is-open' : '' ?>" data-up-nav-group>
                    <button type="button" class="up-nav-item up-nav-toggle<?= $shopOpen ? ' is-active' : '' ?>" data-up-nav-toggle aria-expanded="<?= $shopOpen ? 'true' : 'false' ?>">
                        <span class="up-nav-ico"><?= $icoShop ?></span>
                        <span class="up-nav-text">Product Purchase</span>
                        <span class="up-nav-badge"><?= (int) $shopBadge ?></span>
                        <?= $chevron ?>
                    </button>
                    <div class="up-nav-sub" id="upNavSubShop">
                        <div class="up-nav-sub-inner">
                            <a href="purchase-product.php" class="up-nav-sublink<?= $currentPage === 'purchase-product' ? ' is-active' : '' ?>">Purchase Product</a>
                            <a href="purchase-cart.php" class="up-nav-sublink<?= in_array($currentPage, ['purchase-cart', 'purchase-checkout'], true) ? ' is-active' : '' ?>">Cart / Checkout</a>
                            <a href="purchase-tracking.php" class="up-nav-sublink<?= $currentPage === 'purchase-tracking' ? ' is-active' : '' ?>">Purchase Tracking</a>
                            <a href="purchase-report.php" class="up-nav-sublink<?= $currentPage === 'purchase-report' ? ' is-active' : '' ?>">Purchase Report</a>
                            <a href="purchase-invoice.php" class="up-nav-sublink<?= $currentPage === 'purchase-invoice' ? ' is-active' : '' ?>">Purchase Invoice</a>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($featWithdrawals): ?>
            <div class="up-nav-section">
                <div class="up-nav-label">Withdrawal</div>
                <div class="up-nav-group<?= $wdOpen ? ' is-open' : '' ?>" data-up-nav-group>
                    <button type="button" class="up-nav-item up-nav-toggle<?= $wdOpen ? ' is-active' : '' ?>" data-up-nav-toggle aria-expanded="<?= $wdOpen ? 'true' : 'false' ?>">
                        <span class="up-nav-ico"><?= $icoWd ?></span>
                        <span class="up-nav-text">Withdrawal</span>
                        <span class="up-nav-badge<?= $wdBadgeAlert ? ' is-alert' : '' ?>" title="<?= $wdBadgeAlert ? 'Pending withdrawal requests' : 'Withdrawal menu' ?>"><?= (int) $wdBadge ?></span>
                        <?= $chevron ?>
                    </button>
                    <div class="up-nav-sub" id="upNavSubWithdrawal">
                        <div class="up-nav-sub-inner">
                            <a href="withdrawal-fund.php" class="up-nav-sublink<?= $currentPage === 'withdrawal-fund' ? ' is-active' : '' ?>">Withdrawal Fund</a>
                            <a href="withdrawal-report.php" class="up-nav-sublink<?= $currentPage === 'withdrawal-report' ? ' is-active' : '' ?>">Withdrawal Report</a>
                            <?php if (function_exists('sniper_plan_enabled') && sniper_plan_enabled()): ?>
                            <a href="invest-fund.php" class="up-nav-sublink<?= $currentPage === 'invest-fund' ? ' is-active' : '' ?>">Retopup</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if (false): // Reports sidebar hidden ?>
            <div class="up-nav-section">
                <div class="up-nav-label">Reports</div>
                <div class="up-nav-group<?= $reportOpen ? ' is-open' : '' ?>" data-up-nav-group>
                    <button type="button" class="up-nav-item up-nav-toggle<?= $reportOpen ? ' is-active' : '' ?>" data-up-nav-toggle aria-expanded="<?= $reportOpen ? 'true' : 'false' ?>">
                        <span class="up-nav-ico"><?= $icoReports ?></span>
                        <span class="up-nav-text">Reports</span>
                        <span class="up-nav-badge"><?= (int) $reportBadge ?></span>
                        <?= $chevron ?>
                    </button>
                    <div class="up-nav-sub" id="upNavSubReports">
                        <div class="up-nav-sub-inner">
                            <a href="transaction-report.php" class="up-nav-sublink<?= $currentPage === 'transaction-report' ? ' is-active' : '' ?>">Transaction Report</a>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </nav>
    </aside>

    <div class="up-main">
        <header class="up-topbar">
            <?php if (false): // Sidebar stays closed ?>
            <button type="button" class="up-menu-btn" id="upMenuBtn" aria-label="Toggle menu">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
            <?php endif; ?>
            <a href="index.php" class="up-top-logo" aria-label="<?= e($company) ?>">
                <?php if ($logoUrl): ?>
                <img src="<?= e($logoUrl) ?>" alt="<?= e($company) ?>">
                <?php else: ?>
                <span><?= e($company) ?></span>
                <?php endif; ?>
            </a>
            <div class="up-search" data-up-search>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
                <input type="search" id="upSearchInput" placeholder="Search pages…" autocomplete="off" aria-label="Search pages">
                <div class="up-search-drop" id="upSearchDrop" hidden>
                    <a href="index.php" data-search="dashboard home">Dashboard</a>
                    <a href="share.php" data-search="invite share referral code">Invite Now</a>
                    <a href="profile.php" data-search="profile account">My Profile</a>
                    <a href="edit-profile.php" data-search="edit profile">Edit Profile</a>
                    <a href="my-network.php" data-search="network team level downline">My Network</a>
                    <a href="my-direct.php" data-search="direct team">My Direct</a>
                    <a href="my-downline.php" data-search="downline team">My Downline</a>
                    <?php if ($featBinary): ?>
                    <a href="my-treeview.php" data-search="team tree binary">My Treeview</a>
                    <?php endif; ?>
                    <?php if ($featMatrix): ?>
                    <a href="matrix-tree.php" data-search="matrix tree">Matrix Tree</a>
                    <?php endif; ?>
                    <?php if ($featLevel): ?>
                    <a href="level-tree.php" data-search="level tree generations">Level Tree</a>
                    <?php endif; ?>
                    <a href="income-summary.php" data-search="income earnings">Income Summary</a>
                    <?php if ($featIncomeBinary): ?>
                    <a href="income-binary.php" data-search="binary income">Binary Income</a>
                    <?php endif; ?>
                    <?php if ($featIncomeReferral): ?>
                    <a href="income-referral.php" data-search="referral direct income sponsor">Direct Income</a>
                    <?php endif; ?>
                    <?php if ($featIncomeMatching): ?>
                    <a href="income-matching.php" data-search="matching income">Matching Income</a>
                    <?php endif; ?>
                    <?php if ($featIncomeLevel): ?>
                    <a href="income-level.php" data-search="level income">Level Income</a>
                    <?php endif; ?>
                    <?php if (function_exists('sniper_plan_enabled') && sniper_plan_enabled()): ?>
                    <a href="salary-rank.php" data-search="salary rank achieve">Salary Rank</a>
                    <a href="income-salary.php" data-search="salary income">Salary Income</a>
                    <a href="income-trade.php" data-search="daily roi income trade margin">Daily ROI</a>
                    <?php endif; ?>
                    <a href="wallet.php" data-search="wallet income">My Wallets</a>
                    <?php foreach ($walletEnabledTypes as $wk => $wmeta): ?>
                    <a href="<?= e((string) $wmeta['page']) ?>" data-search="<?= e(strtolower((string) $wmeta['label'] . ' ' . $wk)) ?>"><?= e((string) $wmeta['label']) ?></a>
                    <?php endforeach; ?>
                    <?php if ($featWalletActivate): ?>
                    <a href="wallet-topup-activate.php" data-search="activate member topup">Activate with Topup</a>
                    <?php endif; ?>
                    <?php if (false && $featProducts): // Product module removed ?>
                    <a href="purchase-product.php" data-search="purchase product shop buy cart">Purchase Product</a>
                    <a href="purchase-cart.php" data-search="cart checkout">Cart / Checkout</a>
                    <a href="purchase-tracking.php" data-search="purchase tracking delivery courier shipment">Purchase Tracking</a>
                    <a href="purchase-report.php" data-search="purchase report orders history">Purchase Report</a>
                    <a href="purchase-invoice.php" data-search="purchase invoice bill">Purchase Invoice</a>
                    <?php endif; ?>
                    <?php if (false && count($walletEnabledTypes) >= 2): // Wallet-to-wallet transfer hidden ?>
                    <a href="wallet-transfer.php" data-search="wallet transfer fund">Wallet Transfer</a>
                    <?php endif; ?>
                    <?php if ($featP2p): ?>
                    <a href="wallet-p2p.php" data-search="p2p member transfer send fund">P2P Transfer</a>
                    <?php endif; ?>
                    <?php if ($featTxnPwd): ?>
                    <a href="transaction-password.php" data-search="transaction password txn security">Transaction Password</a>
                    <?php endif; ?>
                    <?php if ($featKyc): ?>
                    <a href="kyc-pan.php" data-search="kyc pan card">Pan Card KYC</a>
                    <a href="kyc-aadhar.php" data-search="kyc aadhar address proof">Aadhaar KYC</a>
                    <?php endif; ?>
                    <?php if ($featWithdrawals): ?>
                    <a href="withdrawal-fund.php" data-search="withdraw payout">Withdrawal Fund</a>
                    <a href="withdrawal-report.php" data-search="withdraw report">Withdrawal Report</a>
                    <?php endif; ?>
                    <?php if (function_exists('sniper_plan_enabled') && sniper_plan_enabled()): ?>
                    <a href="invest-fund.php" data-search="retopup invest fund roi">Retopup</a>
                    <?php endif; ?>
                    <a href="transaction-report.php" data-search="transaction report">Transaction Report</a>
                    <a href="settings.php" data-search="settings theme kyc support withdraw earning network salary">Settings</a>
                    <a href="support.php" data-search="support help contact">Support</a>
                    <?php if ($needsActivationNav): ?>
                    <a href="<?= e($planNavHref) ?>" data-search="activate package payment invest fund"><?= e($planNavLabel) ?></a>
                    <?php if ($featTpin): ?>
                    <a href="tpin.php" data-search="tpin topup pin transfer epin">T-Pin</a>
                    <?php endif; ?>
                    <?php elseif ($needsShopActivationNav): ?>
                    <a href="<?= e(product_shop_activation_cta_href($pdo, $user)) ?>" data-search="activate product shop purchase add money">Activate via Shop</a>
                    <?php elseif ($canUpgradeNav || $planNavPending): ?>
                    <a href="<?= e($planNavHref) ?>" data-search="upgrade package difference invest"><?= e($planNavLabel) ?></a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="up-top-actions">
                <button type="button" class="up-icon-btn" data-theme-toggle title="Dark mode" aria-label="Switch to dark mode">
                    <svg class="theme-ico-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M21 14.5A8.5 8.5 0 1110.5 3a7 7 0 0010.5 11.5z"/></svg>
                    <svg class="theme-ico-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" hidden><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
                </button>
                <?php if (false): // Fullscreen hidden ?>
                <button type="button" class="up-icon-btn" id="upFullscreenBtn" title="Fullscreen" aria-label="Fullscreen">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 3H5a2 2 0 00-2 2v3m18 0V5a2 2 0 00-2-2h-3m0 18h3a2 2 0 002-2v-3M3 16v3a2 2 0 002 2h3"/></svg>
                </button>
                <?php endif; ?>
                <div class="up-user-dd up-notify-dd" data-up-dropdown>
                    <button type="button" class="up-icon-btn" data-up-dropdown-toggle title="Notifications" aria-label="Notifications" aria-expanded="false">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 01-3.46 0"/></svg>
                        <?php if ($userNotifyCount > 0): ?>
                        <span class="up-notify-badge"><?= $userNotifyCount > 9 ? '9+' : $userNotifyCount ?></span>
                        <?php endif; ?>
                    </button>
                    <div class="up-user-menu up-notify-menu" data-up-dropdown-menu role="menu">
                        <div class="up-notify-head">Notifications</div>
                        <?php if (!$userNotifyItems): ?>
                            <div class="up-notify-empty">No new notifications</div>
                        <?php else: foreach ($userNotifyItems as $ni): ?>
                            <a href="<?= e($ni['href']) ?>" class="up-notify-item" role="menuitem">
                                <span class="up-notify-dot <?= e($ni['tone']) ?>"></span>
                                <div>
                                    <strong><?= e($ni['title']) ?></strong>
                                    <small><?= e($ni['small']) ?></small>
                                </div>
                            </a>
                        <?php endforeach; endif; ?>
                        <a href="index.php" class="up-notify-foot">Open dashboard</a>
                    </div>
                </div>
                <?php if (false): // User chip hidden ?>
                <div class="up-user-dd" data-up-dropdown>
                    <button type="button" class="up-user-chip" data-up-dropdown-toggle aria-expanded="false" aria-haspopup="true">
                        <div class="up-user-meta">
                            <strong><?= e($user['full_name']) ?></strong>
                            <small><?= e($user['member_id']) ?></small>
                        </div>
                        <?= user_avatar_html($user, 'up-avatar', true) ?>
                        <svg class="up-user-caret" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
                    </button>
                    <div class="up-user-menu" data-up-dropdown-menu role="menu">
                        <div class="up-user-menu-head">
                            <?= user_avatar_html($user, 'up-avatar sm') ?>
                            <div>
                                <strong><?= e($user['full_name']) ?></strong>
                                <small>@<?= e($user['member_id']) ?></small>
                            </div>
                        </div>
                        <a href="profile.php" class="up-user-item" role="menuitem">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                            My Profile
                        </a>
                        <a href="change-password.php" class="up-user-item" role="menuitem">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
                            Change Password
                        </a>
                        <?php if ($featTxnPwd): ?>
                        <a href="transaction-password.php" class="up-user-item" role="menuitem">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                            Transaction Password
                        </a>
                        <?php endif; ?>
                        <div class="up-user-divider"></div>
                        <a href="logout.php" class="up-user-item danger" role="menuitem">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                            Logout
                        </a>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </header>

        <main class="up-content">
            <?php if (function_exists('ops_announce_render')) { ops_announce_render(); } ?>
            <?php user_flash_render(); ?>
