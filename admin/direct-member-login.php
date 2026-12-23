<?php
require_once __DIR__ . '/../config/database.php';
$pageTitle = 'Direct Member Login';

$error = '';
$nameQ = trim($_GET['name'] ?? '');
$memberCode = trim($_GET['member_id'] ?? '');
$resetOpenId = 0;
$resetWho = '';

$returnQuery = [];
if ($nameQ !== '') {
    $returnQuery['name'] = $nameQ;
}
if ($memberCode !== '') {
    $returnQuery['member_id'] = $memberCode;
}
if (!empty($_GET['page'])) {
    $returnQuery['page'] = (string) max(1, (int) $_GET['page']);
}
$returnUrl = 'direct-member-login.php' . ($returnQuery ? '?' . http_build_query($returnQuery) : '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? 'login');
    $memberId = (int) ($_POST['member_id'] ?? 0);

    if ($action === 'reset_password') {
        $pass = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        $stmt = $pdo->prepare('SELECT id, member_id, full_name FROM members WHERE id = ? LIMIT 1');
        $stmt->execute([$memberId]);
        $member = $stmt->fetch();

        if (!$member) {
            $error = 'Member not found.';
        } elseif (strlen($pass) < 8) {
            $error = 'Password must be at least 8 characters.';
            $resetOpenId = (int) $member['id'];
            $resetWho = $member['member_id'] . ' · ' . $member['full_name'];
        } elseif ($pass !== $confirm) {
            $error = 'Passwords do not match.';
            $resetOpenId = (int) $member['id'];
            $resetWho = $member['member_id'] . ' · ' . $member['full_name'];
        } else {
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE members SET password = ? WHERE id = ?')->execute([$hash, (int) $member['id']]);
            log_activity('member_password_reset', 'Reset password for member #' . (int) $member['id'] . ' (' . $member['member_id'] . ')');
            flash('success', 'Password reset for ' . $member['member_id'] . '.');
            header('Location: ' . $returnUrl);
            exit;
        }
    } else {
        $stmt = $pdo->prepare("SELECT * FROM members WHERE id = ? AND status IN ('active','inactive')");
        $stmt->execute([$memberId]);
        $member = $stmt->fetch();

        if (!$member) {
            $error = 'Member not found, or this account is blocked.';
        } else {
            // Same session keys as user/login.php — real user panel access
            $_SESSION['user_id'] = (int) $member['id'];
            $_SESSION['user_name'] = $member['full_name'];
            $_SESSION['user_code'] = $member['member_id'];
            $_SESSION['user_login_by_admin'] = true;
            $_SESSION['user_login_admin_id'] = $_SESSION['admin_id'] ?? null;
            session_touch('user');

            // Keep admin session alive in the original tab
            if (!empty($_SESSION['admin_id'])) {
                session_touch('admin');
            }

            log_activity('direct_member_login', 'Admin logged in as ' . $member['member_id']);
            header('Location: ../user/index.php');
            exit;
        }
    }
}

$where = "status IN ('active','inactive')";
$params = [];
if ($nameQ !== '') {
    $where .= ' AND full_name LIKE ?';
    $params[] = '%' . $nameQ . '%';
}
if ($memberCode !== '') {
    $where .= ' AND member_id LIKE ?';
    $params[] = '%' . $memberCode . '%';
}

$stmt = $pdo->prepare("SELECT id, member_id, username, full_name, email, phone, wallet_balance, status FROM members WHERE $where ORDER BY id DESC");
$stmt->execute($params);
$members = $stmt->fetchAll();
[$members, $listPage, $listPages] = list_slice($members);

require_once __DIR__ . '/../includes/header.php';
?>

<div class="panel">
    <div class="panel-header"><h2>Direct Member Login</h2></div>
    <div class="panel-body">
        <p style="color:var(--ink-muted);margin-bottom:1rem;font-size:0.9rem">
            Login as member opens the real user dashboard in a <strong>new tab</strong>. Your admin session stays in this tab.
        </p>
        <?php if ($error && $resetOpenId <= 0): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

        <form class="filters" method="get" data-no-autosubmit>
            <div class="form-group">
                <label>Name</label>
                <input type="text" name="name" value="<?= e($nameQ) ?>" placeholder="Member name">
            </div>
            <div class="form-group">
                <label>Member ID</label>
                <input type="text" name="member_id" value="<?= e($memberCode) ?>" placeholder="Member ID">
            </div>
            <button type="submit" class="btn btn-primary">Search</button>
            <a href="direct-member-login.php" class="btn btn-outline">Reset</a>
        </form>
    </div>
    <div class="table-wrap">
        <table class="data">
            <thead>
                <tr>
                    <th>Member ID</th>
                    <th>Name</th>
                    <th>Username</th>
                    <th>Email</th>
                    <th>Wallet</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$members): ?>
                <tr><td colspan="7">No members found.</td></tr>
            <?php else: foreach ($members as $m): ?>
                <tr>
                    <td><?= e($m['member_id']) ?></td>
                    <td><strong><?= e($m['full_name']) ?></strong></td>
                    <td><?= e($m['username']) ?></td>
                    <td><?= e($m['email']) ?></td>
                    <td><?= currency((float)$m['wallet_balance']) ?></td>
                    <td><?= status_badge((string) $m['status']) ?></td>
                    <td>
                        <div class="dml-actions">
                            <button type="button" class="btn btn-outline btn-sm" data-dml-reset data-id="<?= (int) $m['id'] ?>" data-code="<?= e($m['member_id']) ?>" data-name="<?= e($m['full_name']) ?>">Reset Password</button>
                            <form method="post" action="<?= e($returnUrl) ?>" target="_blank" rel="noopener">
                                <input type="hidden" name="action" value="login">
                                <input type="hidden" name="member_id" value="<?= (int)$m['id'] ?>">
                                <button type="submit" class="btn btn-accent btn-sm" data-confirm="Login as <?= e($m['member_id']) ?> in a new tab?">Login</button>
                            </form>
                            
                        </div>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="tv-modal" id="dmlResetModal" hidden>
    <div class="tv-modal-backdrop" data-dml-close></div>
    <div class="tv-modal-dialog dml-reset-dialog" role="dialog" aria-modal="true" aria-labelledby="dmlResetTitle">
        <div class="tv-modal-head">
            <div>
                <h3 id="dmlResetTitle">Reset Password</h3>
                <p class="tv-modal-sub" id="dmlResetWho"><?= $resetWho !== '' ? e($resetWho) : 'Set a new password for this member' ?></p>
            </div>
            <button type="button" class="tv-modal-x" data-dml-close aria-label="Close">&times;</button>
        </div>
        <form method="post" action="<?= e($returnUrl) ?>" class="tv-modal-body" id="dmlResetForm">
            <input type="hidden" name="action" value="reset_password">
            <input type="hidden" name="member_id" id="dmlResetMemberId" value="<?= (int) $resetOpenId ?>">
            <?php if ($error && $resetOpenId > 0): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
            <div class="form-group">
                <label for="dmlNewPassword">New Password</label>
                <div class="password-field">
                    <input type="password" id="dmlNewPassword" name="new_password" required minlength="8" autocomplete="new-password">
                    <button type="button" class="password-toggle" data-password-toggle aria-label="Show password" title="Show password">
                        <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19m-6.72-1.07a3 3 0 11-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                    </button>
                </div>
            </div>
            <div class="form-group">
                <label for="dmlConfirmPassword">Confirm Password</label>
                <div class="password-field">
                    <input type="password" id="dmlConfirmPassword" name="confirm_password" required minlength="8" autocomplete="new-password">
                    <button type="button" class="password-toggle" data-password-toggle aria-label="Show password" title="Show password">
                        <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19m-6.72-1.07a3 3 0 11-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                    </button>
                </div>
            </div>
            <p class="dml-reset-hint">Password must be at least 8 characters. The old password cannot be shown.</p>
            <div class="tv-modal-foot">
                <button type="button" class="btn btn-outline" data-dml-close>Cancel</button>
                <button type="submit" class="btn btn-primary">Update Password</button>
            </div>
        </form>
    </div>
</div>
<script>
(function () {
    const modal = document.getElementById('dmlResetModal');
    const memberInput = document.getElementById('dmlResetMemberId');
    const who = document.getElementById('dmlResetWho');
    const newPass = document.getElementById('dmlNewPassword');
    const confirmPass = document.getElementById('dmlConfirmPassword');
    if (!modal || !memberInput) return;

    const openModal = (id, label) => {
        memberInput.value = id;
        if (who && label) who.textContent = label;
        modal.hidden = false;
        document.body.classList.add('tv-modal-open');
        if (newPass) newPass.focus();
    };
    const closeModal = () => {
        modal.hidden = true;
        document.body.classList.remove('tv-modal-open');
        if (newPass) newPass.value = '';
        if (confirmPass) confirmPass.value = '';
    };

    document.querySelectorAll('[data-dml-reset]').forEach((btn) => {
        btn.addEventListener('click', () => {
            openModal(btn.getAttribute('data-id') || '', (btn.getAttribute('data-code') || '') + ' · ' + (btn.getAttribute('data-name') || ''));
        });
    });
    modal.querySelectorAll('[data-dml-close]').forEach((btn) => {
        btn.addEventListener('click', closeModal);
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !modal.hidden) closeModal();
    });

    <?php if ($resetOpenId > 0): ?>
    openModal(<?= (int) $resetOpenId ?>, <?= json_encode($resetWho, JSON_UNESCAPED_UNICODE) ?>);
    <?php endif; ?>
})();
</script>
<?php list_pager($listPage, $listPages); ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
