<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/schema_setup.php';

if (!empty($_SESSION['admin_id'])) {
    session_enforce_idle('admin', 'login.php');
    header('Location: index.php');
    exit;
}

$error = '';
$flash = get_flash();

try {
    $schema = mlm_schema_status($pdo);
    $needsSetup = !$schema['complete'];
} catch (Throwable $e) {
    $needsSetup = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $waitMin = $username !== '' ? login_throttle_wait_minutes($pdo, 'admin', $username) : 0;
    if ($username === '' || $password === '') {
        $error = 'Username and password are required.';
    } elseif ($waitMin > 0) {
        $error = login_throttle_message($waitMin);
    } else {
        try {
            $stmt = $pdo->prepare('SELECT * FROM admins WHERE username = ? AND status = ? LIMIT 1');
            $stmt->execute([$username, 'active']);
            $admin = $stmt->fetch();
        } catch (Throwable $e) {
            $admin = false;
            $error = 'System is not ready. Please contact support.';
            $needsSetup = true;
        }

        if (empty($error) && $admin && password_verify($password, $admin['password'])) {
            $blockReason = admin_login_block_reason($admin);
            if (!client_license_ok()) {
                $error = client_license_message() ?: 'Access is temporarily unavailable. Please contact support.';
            } elseif ($blockReason !== '') {
                $error = $blockReason;
            } else {
                login_throttle_clear($pdo, 'admin', $username);
                session_login_regenerate();
                site_url_learn($pdo);
                $_SESSION['admin_id'] = $admin['id'];
                $_SESSION['admin_name'] = $admin['full_name'];
                $_SESSION['admin_username'] = $admin['username'];
                session_touch('admin');

                $pdo->prepare('UPDATE admins SET last_login = NOW() WHERE id = ?')->execute([$admin['id']]);
                log_activity('login', 'Admin logged in');

                header('Location: index.php');
                exit;
            }
        }
        if (empty($error)) {
            login_throttle_fail($pdo, 'admin', $username);
            $error = 'Invalid username or password.';
        }
    }
}

try {
    $company = setting('company_name', 'Binary MLM');
} catch (Throwable $e) {
    $company = 'Binary MLM';
    $needsSetup = true;
}
$logoUrl = function_exists('company_logo_url') ? company_logo_url() : null;
$favUrl = function_exists('company_favicon_url') ? company_favicon_url() : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php csrf_boot(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#061018">
    <style>html,body{background:#061018;color-scheme:dark}</style>
    <title>Admin Login | <?= e($company) ?></title>
    <?php if ($favUrl): ?><link rel="icon" href="<?= e($favUrl) ?>"><?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700&family=Outfit:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/admin.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/admin.css') ?>">
    <link rel="stylesheet" href="../assets/css/admin-login.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/admin-login.css') ?>">
    <link rel="stylesheet" href="../assets/css/process-loader.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/process-loader.css') ?>">
</head>
<body class="alog-body">
<div class="alog">
    <div class="alog-hex" aria-hidden="true"></div>

    <div class="alog-shell">
        <aside class="alog-vault">
            <div class="alog-orbit" aria-hidden="true">
                <span></span>
                <span></span>
                <span></span>
                <div class="alog-coin">₮</div>
            </div>
            <h2>Secure admin vault</h2>
            <p>Authorize treasury, member accounts and USDT settlement from the control console.</p>
            <div class="alog-chain">
                <div><small>Asset</small><strong>USDT</strong></div>
                <div><small>Chain</small><strong>BEP20</strong></div>
                <div><small>Access</small><strong>Admin only</strong></div>
            </div>
        </aside>

        <main class="alog-panel">
            <div class="alog-brand">
                <?php if ($logoUrl): ?>
                <img class="alog-logo" src="<?= e($logoUrl) ?>" alt="<?= e($company) ?>">
                <?php else: ?>
                <span class="alog-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="4" y="10" width="16" height="10" rx="2"/><path d="M8 10V7a4 4 0 018 0v3"/></svg>
                </span>
                <?php endif; ?>
                <div>
                    <p class="alog-kicker">Admin console</p>
                    <h1><?= e($company) ?></h1>
                </div>
            </div>
            <p class="alog-sub">Sign in to open the crypto control console.</p>

            <?php if (!empty($flash)): ?>
                <div class="alert alert-<?= e($flash['type'] === 'success' ? 'success' : ($flash['type'] === 'error' ? 'error' : 'info')) ?>"><?= e($flash['message']) ?></div>
            <?php endif; ?>
            <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

            <?php if (!empty($needsSetup)): ?>
            <div class="alert alert-info">
                System is not ready yet. Please contact support if you cannot sign in.
            </div>
            <?php endif; ?>

            <form method="post" autocomplete="off" class="alog-form" data-loader-text="Signing you in…">
                <div class="alog-field">
                    <label for="username">Username</label>
                    <div class="alog-input">
                        <input type="text" id="username" name="username" value="<?= e($_POST['username'] ?? '') ?>" placeholder="Enter username" required>
                    </div>
                </div>

                <div class="alog-field">
                    <label for="password">Password</label>
                    <div class="alog-input password-field">
                        <input type="password" id="password" name="password" placeholder="Enter password" required>
                        <button type="button" class="password-toggle" data-password-toggle aria-label="Show password" title="Show password">
                            <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19m-6.72-1.07a3 3 0 11-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="alog-submit">
                    <span>Unlock console</span>
                </button>
            </form>
            <p class="alog-foot">&copy; <?= date('Y') ?> <?= e($company) ?></p>
        </main>
    </div>
</div>
<script>
document.querySelectorAll('[data-password-toggle]').forEach((btn) => {
    btn.addEventListener('click', () => {
        const wrap = btn.closest('.password-field');
        const input = wrap && wrap.querySelector('input');
        if (!input) return;
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.classList.toggle('is-visible', show);
        btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        btn.setAttribute('title', show ? 'Hide password' : 'Show password');
    });
});
</script>
<script src="../assets/js/process-loader.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/process-loader.js') ?>"></script>
</body>
</html>
