<?php
$pageTitle = 'Change Password';
require_once __DIR__ . '/includes/auth.php';
require_user();

$user = current_user($pdo);
if (!$user || ($user['status'] ?? '') === 'blocked') {
    unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_code']);
    header('Location: login.php');
    exit;
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = $_POST['current_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if ($current === '' || $new === '' || $confirm === '') {
        $errors[] = 'All password fields are required.';
    } elseif (!password_verify($current, $user['password'])) {
        $errors[] = 'Current password is incorrect.';
    } elseif (strlen($new) < 8) {
        $errors[] = 'New password must be at least 8 characters.';
    } elseif ($new !== $confirm) {
        $errors[] = 'New password and confirmation do not match.';
    }

    if (!$errors) {
        $hash = password_hash($new, PASSWORD_DEFAULT);
        $pdo->prepare('UPDATE members SET password = ? WHERE id = ?')->execute([$hash, (int) $user['id']]);
        flash('success', 'Password changed successfully.');
        header('Location: profile.php');
        exit;
    }
}

$initials = user_initials((string) ($user['full_name'] ?? 'User'));
$status = member_effective_status($user);
$isActive = member_is_active($user);

require_once __DIR__ . '/includes/header.php';
?>
<div class="cpm">
    <div class="cpm-top">
        <a href="profile.php" class="cpm-back" aria-label="Back to profile">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>Change Password</h1>
        <span class="cpm-top-spacer" aria-hidden="true"></span>
    </div>

    <section class="cpm-hero">
        <span class="cpm-hero-ico" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
        </span>
        <div class="cpm-hero-copy">
            <strong><?= e($user['full_name']) ?></strong>
            <small><?= e($user['member_id']) ?> · Login security</small>
            <span class="cpm-pill<?= $isActive ? ' is-ok' : '' ?>"><?= e(ucfirst($status)) ?></span>
        </div>
        <span class="cpm-avatar" aria-hidden="true"><?= e($initials) ?></span>
    </section>

    <?php foreach ($errors as $err): ?>
        <div class="up-alert up-alert-err"><?= e($err) ?></div>
    <?php endforeach; ?>

    <form method="post" autocomplete="off" class="cpm-form" id="cpwForm">
        <section class="cpm-card up-match-card">
            <?php user_panel_head('blue', 'Security', 'Update password', 'lock'); ?>
            <div class="up-panel-body">
            <label class="cpm-field" for="current_password">
                <span>Current Password</span>
                <div class="up-password-wrap">
                    <input type="password" id="current_password" name="current_password" placeholder="Enter current password" required>
                    <button type="button" class="up-eye" data-password-toggle aria-label="Show password">
                        <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                    </button>
                </div>
            </label>

            <label class="cpm-field" for="new_password">
                <span>New Password</span>
                <div class="up-password-wrap">
                    <input type="password" id="new_password" name="new_password" minlength="8" placeholder="At least 8 characters" required>
                    <button type="button" class="up-eye" data-password-toggle aria-label="Show password">
                        <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                    </button>
                </div>
            </label>
            <div class="cpm-strength" id="cpwStrength" aria-live="polite">
                <span class="cpm-strength-bar"><i id="cpwStrengthFill"></i></span>
                <small id="cpwStrengthLabel">Password strength</small>
            </div>

            <label class="cpm-field" for="confirm_password">
                <span>Confirm New Password</span>
                <div class="up-password-wrap">
                    <input type="password" id="confirm_password" name="confirm_password" minlength="8" placeholder="Re-enter new password" required>
                    <button type="button" class="up-eye" data-password-toggle aria-label="Show password">
                        <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                    </button>
                </div>
            </label>
            <p class="cpm-match" id="cpwMatch" hidden>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                Passwords match
            </p>

            <ul class="cpm-checklist" id="cpwChecklist">
                <li id="cpwCheckLen"><span class="cpm-check-dot"></span> At least 8 characters</li>
                <li id="cpwCheckMatch"><span class="cpm-check-dot"></span> Passwords match</li>
            </ul>
            </div>
        </section>

        <div class="cpm-actions">
            <button type="submit" class="cpm-save">Update Password</button>
            <a href="profile.php" class="cpm-cancel">Cancel</a>
        </div>
    </form>

    <section class="cpm-card up-match-card">
        <?php user_panel_head('gold', 'Tips', 'Keep it safe', 'lock'); ?>
        <div class="up-panel-body">
        <ul class="cpm-tips">
            <li>
                <span class="cpm-tip-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                </span>
                <div>
                    <strong>Never share your password</strong>
                    <small><?= e($company) ?> staff will never ask for it.</small>
                </div>
            </li>
            <li>
                <span class="cpm-tip-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
                </span>
                <div>
                    <strong>Use a unique password</strong>
                    <small>Mix letters, numbers and symbols.</small>
                </div>
            </li>
            <li>
                <span class="cpm-tip-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                </span>
                <div>
                    <strong>Don't reuse old passwords</strong>
                    <small>Pick something you haven't used elsewhere.</small>
                </div>
            </li>
        </ul>
        <a href="forgot-password.php" class="cpm-forgot">Forgot password?</a>
        </div>
    </section>
</div>
<script>
(function () {
    const newPw = document.getElementById('new_password');
    const confirmPw = document.getElementById('confirm_password');
    const strengthFill = document.getElementById('cpwStrengthFill');
    const strengthLabel = document.getElementById('cpwStrengthLabel');
    const matchEl = document.getElementById('cpwMatch');
    const checkLen = document.getElementById('cpwCheckLen');
    const checkMatch = document.getElementById('cpwCheckMatch');
    if (!newPw || !confirmPw) return;

    const score = (val) => {
        let s = 0;
        if (val.length >= 8) s++;
        if (val.length >= 10) s++;
        if (/[A-Z]/.test(val) && /[a-z]/.test(val)) s++;
        if (/\d/.test(val)) s++;
        if (/[^A-Za-z0-9]/.test(val)) s++;
        return Math.min(s, 4);
    };

    const update = () => {
        const val = newPw.value;
        const confirm = confirmPw.value;
        const sc = score(val);
        const levels = ['', 'Weak', 'Fair', 'Good', 'Strong'];
        const colors = ['#e2e8f0', '#f87171', '#fb923c', '#34d399', '#059669'];
        if (strengthFill) {
            strengthFill.style.width = val ? (sc * 25) + '%' : '0';
            strengthFill.style.background = colors[sc] || colors[0];
        }
        if (strengthLabel) strengthLabel.textContent = val ? levels[sc] : 'Password strength';

        const lenOk = val.length >= 8;
        const matchOk = val !== '' && val === confirm;
        checkLen?.classList.toggle('is-ok', lenOk);
        checkMatch?.classList.toggle('is-ok', matchOk);
        if (matchEl) matchEl.hidden = !matchOk;
    };

    newPw.addEventListener('input', update);
    confirmPw.addEventListener('input', update);
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
