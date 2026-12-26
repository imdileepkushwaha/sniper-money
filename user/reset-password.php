<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/password-reset.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

ensure_password_resets_table($pdo);

$company = setting('company_name', 'Binary MLM');
$logoUrl = company_logo_url();
$favUrl = company_favicon_url();
$token = trim($_GET['token'] ?? $_POST['token'] ?? '');
$errors = [];
$reset = $token !== '' ? pw_reset_find_valid($pdo, $token) : null;
$invalid = ($token === '' || !$reset);

if (!$invalid && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['password_confirm'] ?? '';

    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    $reset = pw_reset_find_valid($pdo, $token);
    if (!$reset) {
        $invalid = true;
        $errors[] = 'This reset link is invalid or has expired.';
    }

    if (!$errors && !$invalid) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $pdo->prepare('UPDATE members SET password = ? WHERE id = ?')
            ->execute([$hash, (int) $reset['mid']]);
        pw_reset_mark_used($pdo, (int) $reset['reset_id']);

        try {
            log_activity('password_reset_complete', 'Password reset for member #' . (int) $reset['mid']);
        } catch (Throwable $e) {
            // ignore
        }

        flash('success', 'Password updated successfully. Please sign in.');
        header('Location: login.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php csrf_boot(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#070b10">
    <style>html,body{background:#04070a;color-scheme:dark}</style>
    <title>Reset Password | <?= e($company) ?></title>
    <?php if ($favUrl): ?><link rel="icon" href="<?= e($favUrl) ?>"><?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=IBM+Plex+Sans:wght@400;500;600;700&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/user.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/user.css') ?>">
    <link rel="stylesheet" href="assets/css/login-trading.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/login-trading.css') ?>">
</head>
<body class="ulog-body">
<div class="ulog">
    <div class="ulog-stage" aria-hidden="true">
        <span class="ulog-grid"></span>
    </div>

    <aside class="ulog-rail">
        <div class="ulog-rail-top">
            <div>
                <strong>SNP / USDT</strong>
                <div>Account recovery</div>
            </div>
            <span>+2.48%</span>
        </div>
        <div class="ulog-chart" aria-hidden="true">
            <svg viewBox="0 0 420 210">
                <g stroke="rgba(232,238,244,0.08)" stroke-width="1">
                    <path d="M0 35H420M0 80H420M0 125H420M0 170H420"/>
                </g>
                <path d="M8 150 C 50 142, 80 118, 120 126 S 180 96, 220 104 S 280 72, 330 82 S 390 54, 412 48" fill="none" stroke="#22c55e" stroke-width="2.2"/>
                <g>
                    <line x1="42" y1="118" x2="42" y2="168" stroke="#22c55e" stroke-width="2"/>
                    <rect x="36" y="128" width="12" height="26" fill="#22c55e"/>
                </g>
                <g>
                    <line x1="82" y1="108" x2="82" y2="160" stroke="#ef4444" stroke-width="2"/>
                    <rect x="76" y="120" width="12" height="24" fill="#ef4444"/>
                </g>
                <g>
                    <line x1="122" y1="96" x2="122" y2="148" stroke="#22c55e" stroke-width="2"/>
                    <rect x="116" y="106" width="12" height="28" fill="#22c55e"/>
                </g>
                <g>
                    <line x1="162" y1="102" x2="162" y2="154" stroke="#22c55e" stroke-width="2"/>
                    <rect x="156" y="112" width="12" height="24" fill="#22c55e"/>
                </g>
                <g>
                    <line x1="202" y1="86" x2="202" y2="140" stroke="#ef4444" stroke-width="2"/>
                    <rect x="196" y="98" width="12" height="26" fill="#ef4444"/>
                </g>
                <g>
                    <line x1="242" y1="74" x2="242" y2="128" stroke="#22c55e" stroke-width="2"/>
                    <rect x="236" y="84" width="12" height="28" fill="#22c55e"/>
                </g>
                <g>
                    <line x1="282" y1="68" x2="282" y2="122" stroke="#22c55e" stroke-width="2"/>
                    <rect x="276" y="78" width="12" height="26" fill="#22c55e"/>
                </g>
                <g>
                    <line x1="322" y1="78" x2="322" y2="130" stroke="#ef4444" stroke-width="2"/>
                    <rect x="316" y="88" width="12" height="24" fill="#ef4444"/>
                </g>
                <g>
                    <line x1="362" y1="58" x2="362" y2="112" stroke="#22c55e" stroke-width="2"/>
                    <rect x="356" y="68" width="12" height="28" fill="#22c55e"/>
                </g>
                <g>
                    <line x1="398" y1="46" x2="398" y2="98" stroke="#22c55e" stroke-width="2"/>
                    <rect x="392" y="56" width="12" height="26" fill="#22c55e"/>
                </g>
            </svg>
        </div>
        <p class="ulog-rail-copy">New password.<br><em>Same account.</em></p>
        <div class="ulog-rail-stats">
            <div><small>Margin</small><strong>0.50%</strong></div>
            <div><small>Cap</small><strong>2X</strong></div>
            <div><small>Desk</small><strong>USDT</strong></div>
        </div>
    </aside>

    <main class="ulog-main">
        <a href="../index.php" class="ulog-home">← Welcome</a>
        <p class="ulog-kicker">Account recovery</p>
        <?php if ($logoUrl): ?>
        <img class="ulog-logo" src="<?= e($logoUrl) ?>" alt="<?= e($company) ?>">
        <?php else: ?>
        <p class="ulog-brand"><?= e($company) ?></p>
        <?php endif; ?>
        <?php if ($invalid): ?>
            <h1 class="ulog-title">This reset link isn’t valid</h1>
            <p class="ulog-lead">It may have expired or already been used. Request a new link to continue.</p>
            <div class="up-alert up-alert-err">This password reset link is invalid or has expired.</div>
            <div class="ulog-form">
                <a href="forgot-password.php" class="ulog-submit">
                    <span>Request new link</span>
                    <span class="ulog-submit-arrow" aria-hidden="true">→</span>
                </a>
            </div>
        <?php else: ?>
            <h1 class="ulog-title">Choose a new password</h1>
            <p class="ulog-lead">Hi <?= e($reset['full_name'] ?? 'Member') ?> — updating password for <strong>@<?= e($reset['username'] ?? '') ?></strong>. Link works once and expires in 1 hour.</p>
            <?php foreach ($errors as $err): ?>
                <div class="up-alert up-alert-err"><?= e($err) ?></div>
            <?php endforeach; ?>
            <form method="post" class="ulog-form" autocomplete="off">
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <div class="ulog-field">
                    <label for="password">New password</label>
                    <div class="up-password-wrap">
                        <input type="password" id="password" name="password" minlength="8" placeholder="At least 8 characters" required autofocus>
                        <button type="button" class="up-eye" data-password-toggle aria-label="Show password">
                            <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 01-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                        </button>
                    </div>
                </div>
                <div class="ulog-field">
                    <label for="password_confirm">Confirm password</label>
                    <div class="up-password-wrap">
                        <input type="password" id="password_confirm" name="password_confirm" minlength="8" placeholder="Re-enter password" required>
                        <button type="button" class="up-eye" data-password-toggle aria-label="Show password">
                            <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 01-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                        </button>
                    </div>
                </div>
                <button type="submit" class="ulog-submit">
                    <span>Update password</span>
                    <span class="ulog-submit-arrow" aria-hidden="true">→</span>
                </button>
            </form>
        <?php endif; ?>
        <footer class="ulog-foot">
            <p><a href="login.php">← Back to sign in</a></p>
            <p class="ulog-copy">&copy; <?= date('Y') ?> <?= e($company) ?></p>
        </footer>
    </main>
</div>
<script src="assets/js/user.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/user.js') ?>"></script>
<?php require __DIR__ . '/../includes/telegram_chat_widget.php'; ?>
</body>
</html>
