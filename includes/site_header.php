<?php
/**
 * Public website header. Set $pageTitle, $pageDescription, $lpBodyClass, $lpExtraCss before including.
 */
$company = $company ?? setting('company_name', 'Binary MLM');
$logoUrl = $logoUrl ?? company_logo_url();
$favUrl = $favUrl ?? company_favicon_url();
$lpBodyClass = $lpBodyClass ?? 'lp';
$lpPage = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
$lpHome = $lpPage === 'index.php' ? '' : 'index.php';
$lpOnContact = $lpPage === 'contact.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php csrf_boot(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle ?? $company) ?></title>
    <?php if (!empty($pageDescription)): ?><meta name="description" content="<?= e($pageDescription) ?>"><?php endif; ?>
    <?php if ($favUrl): ?><link rel="icon" href="<?= e($favUrl) ?>"><?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=IBM+Plex+Sans:wght@400;500;600;700&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/landing.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/landing.css') ?>">
    <?php if (!empty($lpExtraCss)): ?>
    <link rel="stylesheet" href="<?= e($lpExtraCss) ?>?v=<?= (int) @filemtime(__DIR__ . '/../' . ltrim($lpExtraCss, '/')) ?>">
    <?php endif; ?>
</head>
<body class="<?= e($lpBodyClass) ?>">
    <div class="lp-grain" aria-hidden="true"></div>

    <header class="lp-header" id="lpHeader">
        <div class="lp-shell lp-header-inner">
            <div class="lp-nav">
                <a class="lp-brand" href="index.php">
                    <?php if ($logoUrl): ?>
                    <img src="<?= e($logoUrl) ?>" alt="<?= e($company) ?>" class="lp-brand-logo">
                    <?php else: ?>
                    <span class="lp-brand-mark" aria-hidden="true"></span>
                    <span class="lp-brand-name"><?= e($company) ?></span>
                    <?php endif; ?>
                </a>
                <nav class="lp-nav-links" aria-label="Primary">
                    <a href="<?= e($lpHome) ?>#about">About</a>
                    <a href="<?= e($lpHome) ?>#how">How it works</a>
                    <a href="<?= e($lpHome) ?>#income">Income</a>
                    <a href="<?= e($lpHome) ?>#stories">Stories</a>
                    <a href="contact.php"<?= $lpOnContact ? ' aria-current="page"' : '' ?>>Contact</a>
                    <a href="user/login.php" class="lp-nav-ghost">Member login</a>
                    <a href="user/register.php" class="lp-nav-cta">Open ID</a>
                </nav>
                <button type="button" class="lp-nav-toggle" id="lpNavToggle" aria-label="Open menu" aria-expanded="false">
                    <span></span><span></span>
                </button>
            </div>
            <div class="lp-drawer" id="lpDrawer" hidden>
                <a href="<?= e($lpHome) ?>#about">About</a>
                <a href="<?= e($lpHome) ?>#how">How it works</a>
                <a href="<?= e($lpHome) ?>#income">Income</a>
                <a href="<?= e($lpHome) ?>#stories">Stories</a>
                <a href="contact.php"<?= $lpOnContact ? ' aria-current="page"' : '' ?>>Contact</a>
                <a href="user/login.php">Member login</a>
                <a href="user/register.php" class="lp-nav-cta">Open ID</a>
            </div>
        </div>
        <div class="lp-ticker" aria-hidden="true">
            <div class="lp-ticker-track">
                <span class="lp-ticker-item"><b>SNP/USDT</b> 1.248 <span class="lp-up">+2.48%</span></span>
                <span class="lp-ticker-item"><b>MARGIN</b> 0.50% daily</span>
                <span class="lp-ticker-item"><b>CAP</b> 2X</span>
                <span class="lp-ticker-item"><b>BOOST</b> 1.00% <span class="lp-up">LIVE</span></span>
                <span class="lp-ticker-item"><b>BTC</b> desk ref <span class="lp-down">-0.32%</span></span>
                <span class="lp-ticker-item"><b>PAYOUT</b> SAT–SUN</span>
                <span class="lp-ticker-item"><b>SNP/USDT</b> 1.248 <span class="lp-up">+2.48%</span></span>
                <span class="lp-ticker-item"><b>MARGIN</b> 0.50% daily</span>
                <span class="lp-ticker-item"><b>CAP</b> 2X</span>
                <span class="lp-ticker-item"><b>BOOST</b> 1.00% <span class="lp-up">LIVE</span></span>
                <span class="lp-ticker-item"><b>BTC</b> desk ref <span class="lp-down">-0.32%</span></span>
                <span class="lp-ticker-item"><b>PAYOUT</b> SAT–SUN</span>
            </div>
        </div>
    </header>
