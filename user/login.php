<?php
require_once __DIR__ . '/includes/auth.php';

unset($_SESSION['reg_success']);

$maintenanceOn = is_maintenance_mode();
$licenseBlocked = !client_license_ok();
$wasSignedOut = false;

if (($maintenanceOn || $licenseBlocked) && !empty($_SESSION['user_id'])) {
    user_logout_session();
    $wasSignedOut = true;
    if (empty($_SESSION['flash'])) {
        flash('error', $licenseBlocked
            ? (client_license_message() ?: 'Access is temporarily unavailable. Please contact support.')
            : ops_maintenance_message());
    }
}

if (!$maintenanceOn && !$licenseBlocked && !empty($_SESSION['user_id'])) {
    session_enforce_idle('user', 'login.php');
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($licenseBlocked || !client_license_ok()) {
        $error = client_license_message() ?: 'Access is temporarily unavailable. Please contact support.';
        $licenseBlocked = true;
    } elseif ($maintenanceOn || is_maintenance_mode()) {
        clear_setting_cache('maintenance_mode');
        $error = ops_maintenance_message();
        $maintenanceOn = true;
    } else {
        $login = trim($_POST['login'] ?? '');
        $password = $_POST['password'] ?? '';

        $waitMin = $login !== '' ? login_throttle_wait_minutes($pdo, 'user', $login) : 0;
        if ($login === '' || $password === '') {
            $error = 'Member ID and password are required.';
        } elseif ($waitMin > 0) {
            $error = login_throttle_message($waitMin);
        } else {
            $stmt = $pdo->prepare('
                SELECT * FROM members
                WHERE member_id = ?
                LIMIT 1
            ');
            $stmt->execute([$login]);
            $member = $stmt->fetch();

            clear_setting_cache('maintenance_mode');
            if (!client_license_ok()) {
                $error = client_license_message() ?: 'Access is temporarily unavailable. Please contact support.';
                $licenseBlocked = true;
            } elseif (is_maintenance_mode()) {
                $error = ops_maintenance_message();
                $maintenanceOn = true;
            } elseif ($member && password_verify($password, $member['password'])) {
                if (($member['status'] ?? '') === 'blocked') {
                    $error = 'Your account has been blocked. Contact support.';
                } else {
                    login_throttle_clear($pdo, 'user', $login);
                    session_login_regenerate();
                    $_SESSION['user_id'] = (int) $member['id'];
                    $_SESSION['user_name'] = $member['full_name'];
                    $_SESSION['user_code'] = $member['member_id'];
                    session_touch('user');
                    header('Location: index.php');
                    exit;
                }
            } else {
                login_throttle_fail($pdo, 'user', $login);
                $error = 'Invalid Member ID or password.';
            }
        }
    }
}

$company = setting('company_name', 'Binary MLM');
$logoUrl = company_logo_url();
$favUrl = company_favicon_url();
$flash = get_flash();
$signedOutMsg = '';
$portalLocked = $maintenanceOn || $licenseBlocked;
if ($flash && $flash['type'] === 'error' && (
    stripos((string) $flash['message'], 'maintenance') !== false
    || stripos((string) $flash['message'], 'license') !== false
    || stripos((string) $flash['message'], 'suspended') !== false
    || stripos((string) $flash['message'], 'expired') !== false
)) {
    $signedOutMsg = (string) $flash['message'];
    $wasSignedOut = true;
    $flash = null;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php csrf_boot(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#070b10">
    <title>Sign in | <?= e($company) ?></title>
    <?php if ($favUrl): ?><link rel="icon" href="<?= e($favUrl) ?>"><?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=IBM+Plex+Sans:wght@400;500;600;700&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/user.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/user.css') ?>">
    <link rel="stylesheet" href="assets/css/login-trading.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/login-trading.css') ?>">
    <link rel="stylesheet" href="../assets/css/process-loader.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/process-loader.css') ?>">
</head>
<body class="ulog-body<?= $portalLocked ? ' is-maintenance' : '' ?>">
<div class="ulog"<?= $portalLocked ? ' aria-hidden="true"' : '' ?>>
    <div class="ulog-stage" aria-hidden="true">
        <span class="ulog-grid"></span>
    </div>

    <aside class="ulog-rail">
        <div class="ulog-rail-top">
            <div>
                <strong>SNP / USDT</strong>
                <div>Member desk</div>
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
        <p class="ulog-rail-copy">Snipe the move.<br><em>Open your desk.</em></p>
        <div class="ulog-rail-stats">
            <div><small>Margin</small><strong>0.50%</strong></div>
            <div><small>Cap</small><strong>2X</strong></div>
            <div><small>Desk</small><strong>USDT</strong></div>
        </div>
    </aside>

    <main class="ulog-main">
        <a href="../index.php" class="ulog-home">← Welcome</a>
        <p class="ulog-kicker">Member desk access</p>
        <?php if ($logoUrl): ?>
        <img class="ulog-logo" src="<?= e($logoUrl) ?>" alt="<?= e($company) ?>">
        <?php else: ?>
        <p class="ulog-brand"><?= e($company) ?></p>
        <?php endif; ?>
        <h1 class="ulog-title">Sign in to your trading desk</h1>
        <p class="ulog-lead">Use your Member ID to continue.</p>

        <?php if ($flash):
            $ftype = $flash['type'] === 'success' ? 'ok' : ($flash['type'] === 'error' ? 'err' : 'info');
        ?>
            <div class="up-alert up-alert-<?= e($ftype) ?>"><?= e($flash['message']) ?></div>
        <?php endif; ?>

        <?php if ($error && !$portalLocked): ?>
            <div class="up-alert up-alert-err"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" class="ulog-form" autocomplete="off" data-loader-text="Signing you in…"<?= $portalLocked ? ' inert' : '' ?>>
            <div class="ulog-field">
                <label for="login">Member ID</label>
                <input type="text" id="login" name="login" value="<?= e($_POST['login'] ?? '') ?>" placeholder="Your Member ID" required<?= $portalLocked ? ' disabled' : ' autofocus' ?>>
            </div>

            <div class="ulog-field">
                <div class="ulog-label-row">
                    <label for="password">Password</label>
                    <a href="forgot-password.php" class="ulog-forgot">Forgot?</a>
                </div>
                <div class="up-password-wrap">
                    <input type="password" id="password" name="password" placeholder="Your password" required<?= $portalLocked ? ' disabled' : '' ?>>
                    <button type="button" class="up-eye" data-password-toggle aria-label="Show password"<?= $portalLocked ? ' disabled' : '' ?>>
                        <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                    </button>
                </div>
            </div>

            <button type="submit" class="ulog-submit"<?= $portalLocked ? ' disabled' : '' ?>>
                <span>Enter trading desk</span>
                <span class="ulog-submit-arrow" aria-hidden="true">→</span>
            </button>
        </form>

        <footer class="ulog-foot">
            <?php
            $showFranchiseLogin = function_exists('feature_enabled') && feature_enabled('feature_franchise_enabled');
            $regOpen = ops_registration_open();
            ?>
            <?php if ($regOpen || $showFranchiseLogin): ?>
            <p>
                <?php if ($regOpen): ?>New here? <a href="register.php">Open an ID</a><?php endif; ?>
                <?php if ($regOpen && $showFranchiseLogin): ?> &bull; <?php endif; ?>
                <?php if ($showFranchiseLogin): ?><a href="../franchise/login.php">Franchise Login</a><?php endif; ?>
            </p>
            <?php endif; ?>
            <p class="ulog-copy">&copy; <?= date('Y') ?> <?= e($company) ?></p>
        </footer>
    </main>
</div>

<?php if ($portalLocked): ?>
<div class="maint-overlay" role="dialog" aria-modal="true" aria-labelledby="maintTitle" data-locked="1">
    <div class="maint-backdrop" aria-hidden="true"></div>
    <div class="maint-modal">
        <div class="maint-glow" aria-hidden="true"></div>
        <div class="maint-icon-wrap" aria-hidden="true">
            <span class="maint-ring"></span>
            <span class="maint-mark">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/>
                </svg>
            </span>
        </div>
        <header class="maint-head">
            <p class="maint-kicker">Temporarily offline</p>
            <h2 id="maintTitle"><?= $licenseBlocked ? 'Access unavailable' : 'Under maintenance' ?></h2>
            <p class="maint-sub"><?= $licenseBlocked ? 'Please contact support for help' : 'Member portal is temporarily unavailable' ?></p>
        </header>
        <div class="maint-box is-warn">
            <span class="maint-box-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="16" x2="12.01" y2="17"/></svg>
            </span>
            <div>
                <strong><?= $licenseBlocked ? 'Access blocked' : 'Maintenance mode is ON' ?></strong>
                <span><?= e($licenseBlocked ? (client_license_message() ?: 'Please contact support.') : ops_maintenance_message()) ?></span>
            </div>
        </div>
        <?php if ($wasSignedOut || $signedOutMsg !== ''): ?>
        <div class="maint-box is-err">
            <span class="maint-box-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
            </span>
            <div>
                <strong>Signed out</strong>
                <span><?= e($signedOutMsg !== '' ? $signedOutMsg : ($licenseBlocked ? (client_license_message() ?: 'Access blocked.') : ops_maintenance_message())) ?></span>
            </div>
        </div>
        <?php endif; ?>
        <?php if ($error): ?>
        <div class="maint-box is-err">
            <span class="maint-box-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            </span>
            <div>
                <strong>Login blocked</strong>
                <span><?= e($error) ?></span>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
<script>
(function () {
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); }
    }, true);
    var overlay = document.querySelector('.maint-overlay');
    if (!overlay) return;
    document.querySelectorAll('.ulog-form').forEach(function (form) {
        form.addEventListener('submit', function (e) { e.preventDefault(); e.stopPropagation(); }, true);
    });
    var observer = new MutationObserver(function () {
        if (!document.querySelector('.maint-overlay[data-locked="1"]')) {
            document.body.classList.add('is-maintenance');
            if (!document.querySelector('.maint-overlay')) document.body.appendChild(overlay);
        }
    });
    observer.observe(document.body, { childList: true, subtree: true });
})();
</script>
<?php endif; ?>

<script src="assets/js/user.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/user.js') ?>"></script>
<script src="../assets/js/process-loader.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/process-loader.js') ?>"></script>
<?php require __DIR__ . '/../includes/telegram_chat_widget.php'; ?>
</body>
</html>
