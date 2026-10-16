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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle ?? $company) ?></title>
    <?php if (!empty($pageDescription)): ?><meta name="description" content="<?= e($pageDescription) ?>"><?php endif; ?>
    <?php if ($favUrl): ?><link rel="icon" href="<?= e($favUrl) ?>"><?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;500;600;700;800&family=Source+Serif+4:opsz,wght@8..60,400;8..60,600&family=Manrope:wght@400;500;600;700&display=swap" rel="stylesheet">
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
                    <a href="user/register.php" class="lp-nav-cta">Join now</a>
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
                <a href="user/register.php" class="lp-nav-cta">Join now</a>
            </div>
        </div>
    </header>
