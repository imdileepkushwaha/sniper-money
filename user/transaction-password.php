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

require_once __DIR__ . '/includes/header.php';
$flash = get_flash();
?>
<div class="up-page-head">
    <div>
        <h1>Transaction Password</h1>
        <p>Your transaction password is required for every P2P transfer. It is separate from your login password.</p>
    </div>
    <?php if (feature_module_allowed('p2p')): ?>
    <a href="wallet-p2p.php" class="up-btn up-btn-outline">P2P Transfer</a>
    <?php endif; ?>
</div>

<?php if ($flash): ?>
    <div class="up-alert up-alert-<?= $flash['type'] === 'error' ? 'err' : 'ok' ?>"><?= e($flash['message']) ?></div>
<?php endif; ?>

<?php if ($isDefaultTxn): ?>
    <div class="up-alert up-alert-ok">Your profile (login) password is your transaction password. You can change it any time below.</div>
<?php endif; ?>

<div class="cpw">
    <aside class="cpw-side">
        <div class="cpw-tips-card">
            <div class="cpw-side-banner">
                <span class="cpw-orb a" aria-hidden="true"></span>
                <span class="cpw-orb b" aria-hidden="true"></span>
                <span class="cpw-kicker">Status</span>
                <div class="cpw-shield" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                </div>
            </div>
            <div class="cpw-side-body">
                <div class="cpw-side-intro">
                    <h2><?= $isDefaultTxn ? 'Using your login password' : 'Custom password is set' ?></h2>
                    <p>
                        <?php if ($lockMinutes > 0): ?>
                            Locked after <?= TXN_PWD_MAX_FAILS ?> wrong attempts. Unlocks in <?= (int) $lockMinutes ?> minute(s), or set a new password here to unlock now.
                        <?php elseif ($isDefaultTxn): ?>
                            Right now it is your current profile (login) password, and it follows any login password change. Set a separate one any time.
                        <?php elseif ($hasTxnPwd): ?>
                            Forgot it? Just set a new one using your login password.
                        <?php else: ?>
                            Create one to start sending P2P transfers.
                        <?php endif; ?>
                    </p>
                </div>
                <ul class="cpw-tips">
                    <li>
                        <span class="cpw-tip-ico" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
                        </span>
                        <div>
                            <strong>At least <?= TXN_PWD_MIN_LENGTH ?> characters</strong>
                            <small>By default it is your profile (login) password.</small>
                        </div>
                    </li>
                    <li>
                        <span class="cpw-tip-ico" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
                        </span>
                        <div>
                            <strong><?= TXN_PWD_MAX_FAILS ?> wrong attempts = <?= TXN_PWD_LOCK_MINUTES ?> min lock</strong>
                            <small>P2P transfers are paused during the lock.</small>
                        </div>
                    </li>
                    <li>
                        <span class="cpw-tip-ico" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                        </span>
                        <div>
                            <strong>Never share it</strong>
                            <small><?= e($company) ?> staff will never ask for it.</small>
                        </div>
                    </li>
                </ul>
            </div>
        </div>
    </aside>

    <section class="cpw-main">
        <div class="cpw-form-card">
            <div class="cpw-form-head up-panel-head is-gold">
                <div class="up-panel-head-main">
                    <span class="up-panel-head-ico" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 11-7.778 7.778 5.5 5.5 0 017.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>
                    </span>
                    <div>
                        <span class="up-panel-kicker">Wallet security</span>
                        <h2><?= $isDefaultTxn ? 'Set a Separate Transaction Password' : 'Change / Reset Transaction Password' ?></h2>
                        <p>Confirm with your login password, then choose the new transaction password.</p>
                    </div>
                </div>
            </div>

            <div class="cpw-form-body">
                <?php foreach ($errors as $err): ?>
                    <div class="up-alert up-alert-err"><?= e($err) ?></div>
                <?php endforeach; ?>

                <form method="post" autocomplete="off" class="cpw-form">
                    <?= csrf_field() ?>
                    <div class="cpw-field">
                        <label for="login_password">Login Password</label>
                        <div class="cpw-input-wrap">
                            <span class="cpw-input-ico" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
                            </span>
                            <div class="up-password-wrap">
                                <input type="password" id="login_password" name="login_password" placeholder="Your account login password" required>
                                <button type="button" class="up-eye" data-password-toggle aria-label="Show password">
                                    <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="cpw-divider" aria-hidden="true"><span>New transaction password</span></div>

                    <div class="cpw-field">
                        <label for="new_txn_password">New Transaction Password</label>
                        <div class="cpw-input-wrap">
                            <span class="cpw-input-ico" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
                            </span>
                            <div class="up-password-wrap">
                                <input type="password" id="new_txn_password" name="new_txn_password" minlength="<?= TXN_PWD_MIN_LENGTH ?>" placeholder="At least <?= TXN_PWD_MIN_LENGTH ?> characters" required autocomplete="new-password">
                                <button type="button" class="up-eye" data-password-toggle aria-label="Show password">
                                    <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="cpw-field">
                        <label for="confirm_txn_password">Confirm Transaction Password</label>
                        <div class="cpw-input-wrap">
                            <span class="cpw-input-ico" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
                            </span>
                            <div class="up-password-wrap">
                                <input type="password" id="confirm_txn_password" name="confirm_txn_password" minlength="<?= TXN_PWD_MIN_LENGTH ?>" placeholder="Re-enter transaction password" required autocomplete="new-password">
                                <button type="button" class="up-eye" data-password-toggle aria-label="Show password">
                                    <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="cpw-actions">
                        <button type="submit" class="up-btn up-btn-primary cpw-save"><?= $isDefaultTxn ? 'Save Transaction Password' : 'Update Transaction Password' ?></button>
                        <a href="<?= feature_module_allowed('p2p') ? 'wallet-p2p.php' : 'profile.php' ?>" class="up-btn up-btn-outline">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
