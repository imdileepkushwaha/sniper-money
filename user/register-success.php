<?php
require_once __DIR__ . '/includes/auth.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$info = $_SESSION['reg_success'] ?? null;
if (!$info || empty($info['member_id'])) {
    header('Location: register.php');
    exit;
}

$company = setting('company_name', 'Binary MLM');
$logoUrl = function_exists('company_logo_url') ? company_logo_url() : null;
$favUrl = function_exists('company_favicon_url') ? company_favicon_url() : null;
$fullName = trim(($info['name_title'] ?? '') . ' ' . ($info['full_name'] ?? ''));
$memberId = (string) ($info['member_id'] ?? '');
$password = (string) ($info['password'] ?? '');
$initial = mb_strtoupper(mb_substr((string) ($info['full_name'] ?? 'U'), 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#070b10">
    <style>html,body{background:#04070a;color-scheme:dark}</style>
    <title>Registration Successful | <?= e($company) ?></title>
    <?php if ($favUrl): ?><link rel="icon" href="<?= e($favUrl) ?>"><?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=IBM+Plex+Sans:wght@400;500;600;700&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/user.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/user.css') ?>">
    <link rel="stylesheet" href="assets/css/login-trading.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/login-trading.css') ?>">
</head>
<body class="ulog-body urs-page">
<div class="ulog">
    <div class="ulog-stage" aria-hidden="true">
        <span class="ulog-grid"></span>
    </div>

    <main class="ulog-main">
        <a href="login.php" class="ulog-home">← Sign in</a>
        <p class="ulog-kicker">Account created</p>
        <?php if ($logoUrl): ?>
        <img class="ulog-logo urs-logo" src="<?= e($logoUrl) ?>" alt="<?= e($company) ?>">
        <?php else: ?>
        <p class="ulog-brand"><?= e($company) ?></p>
        <?php endif; ?>

        <div class="urs-success">
            <span class="urs-success-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><polyline points="20 6 9 17 4 12"/></svg>
            </span>
            <div>
                <h1 class="ulog-title">Welcome, <?= e($fullName !== '' ? $fullName : 'Member') ?></h1>
                <p class="ulog-lead">Your trading ID is ready. Save these details, then sign in.</p>
            </div>
        </div>

        <section class="urs-panel">
            <div class="urs-person">
                <span class="urs-avatar" aria-hidden="true"><?= e($initial) ?></span>
                <div>
                    <strong><?= e($fullName !== '' ? $fullName : 'New member') ?></strong>
                    <small>Registration successful</small>
                </div>
            </div>

            <div class="urs-cred">
                <div class="urs-cred-copy">
                    <small>Member ID</small>
                    <strong id="ursMemberId"><?= e($memberId) ?></strong>
                </div>
                <button type="button" class="urs-copy" data-copy-text="<?= e($memberId) ?>" data-label="Copy member ID" title="Copy member ID" aria-label="Copy member ID">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1"/></svg>
                </button>
            </div>

            <div class="urs-cred">
                <div class="urs-cred-copy">
                    <small>Password</small>
                    <?php if ($password !== ''): ?>
                    <strong id="ursPassword"><?= e($password) ?></strong>
                    <?php else: ?>
                    <strong class="urs-muted">Use Forgot Password on login</strong>
                    <?php endif; ?>
                </div>
                <?php if ($password !== ''): ?>
                <button type="button" class="urs-copy" data-copy-text="<?= e($password) ?>" data-label="Copy password" title="Copy password" aria-label="Copy password">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1"/></svg>
                </button>
                <?php endif; ?>
            </div>

            <p class="urs-note">Save your Member ID and password. You will need both to sign in.</p>
        </section>

        <a href="login.php" class="ulog-submit urs-login">
            <span>Go to Login</span>
            <span class="ulog-submit-arrow" aria-hidden="true">→</span>
        </a>

        <footer class="ulog-foot">
            <p class="ulog-copy">&copy; <?= date('Y') ?> <?= e($company) ?></p>
        </footer>
    </main>
</div>
<script src="assets/js/user.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/user.js') ?>"></script>
</body>
</html>
