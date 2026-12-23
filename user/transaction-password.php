<?php
$pageTitle = 'Transaction Password';
require_once __DIR__ . '/../includes/txn_password.php';
require_once __DIR__ . '/includes/auth.php';
require_user();
feature_guard_user_page('transaction-password');

$user = current_user($pdo);
if (!$user || ($user['status'] ?? '') === 'blocked') {
    unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_code']);
    header('Location: login.php');
    exit;
}

$uid = (int) $user['id'];
txn_pwd_ensure_schema($pdo);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_verify()) {
    $errors[] = 'Your session expired. Please reload the page and try again.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $wasSet = !txn_pwd_is_default(txn_pwd_row($pdo, $uid));
    $res = txn_pwd_set(
        $pdo,
        $uid,
        (string) ($_POST['login_password'] ?? ''),
        (string) ($_POST['new_txn_password'] ?? ''),
        (string) ($_POST['confirm_txn_password'] ?? '')
    );
    if ($res['ok']) {
        flash('success', $wasSet ? 'Transaction password updated successfully.' : 'Transaction password created successfully.');
        header('Location: transaction-password.php');
        exit;
    }
    $errors[] = $res['error'];
}

$txnRow = txn_pwd_row($pdo, $uid);
$hasTxnPwd = txn_pwd_effective_hash($txnRow) !== '';
$isDefaultTxn = txn_pwd_is_default($txnRow);
$lockMinutes = txn_pwd_lock_minutes_left($txnRow);
$initials = user_initials((string) ($user['full_name'] ?? 'User'));
$backHref = feature_module_allowed('p2p') ? 'wallet-p2p.php' : 'settings.php';

require_once __DIR__ . '/includes/header.php';
$flash = get_flash();
?>
<div class="cpm">
    <div class="cpm-top">
        <a href="<?= e($backHref) ?>" class="cpm-back" aria-label="Back">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>Transaction Password</h1>
        <span class="cpm-top-spacer" aria-hidden="true"></span>
    </div>

    <section class="cpm-hero">
        <span class="cpm-hero-ico" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
        </span>
        <div class="cpm-hero-copy">
            <strong><?= e($user['full_name']) ?></strong>
            <small><?= e($user['member_id']) ?> · P2P security</small>
            <span class="cpm-pill<?= $isDefaultTxn ? '' : ' is-ok' ?>"><?= $isDefaultTxn ? 'Using login password' : 'Custom password set' ?></span>
        </div>
        <span class="cpm-avatar" aria-hidden="true"><?= e($initials) ?></span>
    </section>

    <?php if ($flash): ?>
        <div class="up-alert up-alert-<?= $flash['type'] === 'error' ? 'err' : 'ok' ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>

    <?php if ($lockMinutes > 0): ?>
        <div class="up-alert up-alert-err">Locked after <?= TXN_PWD_MAX_FAILS ?> wrong attempts. Unlocks in <?= (int) $lockMinutes ?> minute(s), or set a new password here to unlock now.</div>
    <?php elseif ($isDefaultTxn): ?>
        <div class="up-alert up-alert-ok">Your profile (login) password is your transaction password. You can change it any time below.</div>
    <?php endif; ?>

    <?php foreach ($errors as $err): ?>
        <div class="up-alert up-alert-err"><?= e($err) ?></div>
    <?php endforeach; ?>

    <form method="post" autocomplete="off" class="cpm-form">
        <?= csrf_field() ?>
        <section class="cpm-card up-match-card">
            <?php user_panel_head('gold', 'Security', $isDefaultTxn ? 'Set a separate password' : 'Change transaction password', 'lock'); ?>
            <div class="up-panel-body">
            <label class="cpm-field" for="login_password">
                <span>Login Password</span>
                <div class="up-password-wrap">
                    <input type="password" id="login_password" name="login_password" placeholder="Your account login password" required>
                    <button type="button" class="up-eye" data-password-toggle aria-label="Show password">
                        <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                    </button>
                </div>
            </label>

            <label class="cpm-field" for="new_txn_password">
                <span>New Transaction Password</span>
                <div class="up-password-wrap">
                    <input type="password" id="new_txn_password" name="new_txn_password" minlength="<?= TXN_PWD_MIN_LENGTH ?>" placeholder="At least <?= TXN_PWD_MIN_LENGTH ?> characters" required autocomplete="new-password">
                    <button type="button" class="up-eye" data-password-toggle aria-label="Show password">
                        <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                    </button>
                </div>
            </label>

            <label class="cpm-field" for="confirm_txn_password">
                <span>Confirm Transaction Password</span>
                <div class="up-password-wrap">
                    <input type="password" id="confirm_txn_password" name="confirm_txn_password" minlength="<?= TXN_PWD_MIN_LENGTH ?>" placeholder="Re-enter transaction password" required autocomplete="new-password">
                    <button type="button" class="up-eye" data-password-toggle aria-label="Show password">
                        <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                    </button>
                </div>
            </label>
            </div>
        </section>

        <div class="cpm-actions">
            <button type="submit" class="cpm-save"><?= $isDefaultTxn ? 'Save Transaction Password' : 'Update Transaction Password' ?></button>
            <a href="<?= e($backHref) ?>" class="cpm-cancel">Cancel</a>
        </div>
    </form>

    <section class="cpm-card up-match-card">
        <?php user_panel_head('blue', 'Tips', 'Keep it safe', 'lock'); ?>
        <div class="up-panel-body">
        <ul class="cpm-tips">
            <li>
                <span class="cpm-tip-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
                </span>
                <div>
                    <strong>At least <?= TXN_PWD_MIN_LENGTH ?> characters</strong>
                    <small>By default it is your profile (login) password.</small>
                </div>
            </li>
            <li>
                <span class="cpm-tip-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
                </span>
                <div>
                    <strong><?= TXN_PWD_MAX_FAILS ?> wrong attempts = <?= TXN_PWD_LOCK_MINUTES ?> min lock</strong>
                    <small>P2P transfers pause during the lock.</small>
                </div>
            </li>
            <li>
                <span class="cpm-tip-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                </span>
                <div>
                    <strong>Never share it</strong>
                    <small><?= e($company) ?> staff will never ask for it.</small>
                </div>
            </li>
        </ul>
        </div>
    </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
