<?php
$pageTitle = 'P2P Transfer';
require_once __DIR__ . '/../includes/wallet.php';
require_once __DIR__ . '/../includes/withdrawal.php';
require_once __DIR__ . '/../includes/txn_password.php';
require_once __DIR__ . '/includes/auth.php';
require_user();

$isAjax = isset($_GET['lookup']) || (($_POST['action'] ?? '') === 'set_txn');
if (!feature_module_allowed('p2p')) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'P2P transfer is disabled.']);
        exit;
    }
    flash('error', 'This feature is not available on your plan.');
    header('Location: index.php');
    exit;
}

$user = current_user($pdo);
if (!$user || ($user['status'] ?? '') === 'blocked') {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'Session expired. Please log in again.']);
        exit;
    }
    unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_code']);
    header('Location: login.php');
    exit;
}

wallet_ensure_schema($pdo);
$txnOn = txn_pwd_enabled();
if ($txnOn) {
    txn_pwd_ensure_schema($pdo);
}
$uid = (int) $user['id'];
$sourceTypes = wallet_p2p_source_types();

if (isset($_GET['lookup'])) {
    header('Content-Type: application/json');
    $now = time();
    $hits = array_values(array_filter((array) ($_SESSION['p2p_lookup_hits'] ?? []), static fn ($t) => (int) $t > $now - 300));
    if (count($hits) >= 30) {
        echo json_encode(['ok' => false, 'error' => 'Too many lookups. Please wait a few minutes.']);
        exit;
    }
    $hits[] = $now;
    $_SESSION['p2p_lookup_hits'] = $hits;
    $found = wallet_p2p_find_receiver($pdo, $uid, (string) $_GET['lookup']);
    echo json_encode($found['ok']
        ? ['ok' => true, 'member_id' => (string) $found['member']['member_id'], 'name' => (string) $found['member']['full_name']]
        : ['ok' => false, 'error' => $found['error']]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'set_txn') {
    header('Content-Type: application/json');
    if (!csrf_verify()) {
        echo json_encode(['ok' => false, 'error' => 'Your session expired. Please reload the page.']);
        exit;
    }
    if (!$txnOn) {
        echo json_encode(['ok' => false, 'error' => 'Transaction password is disabled.']);
        exit;
    }
    echo json_encode(txn_pwd_set(
        $pdo,
        $uid,
        (string) ($_POST['login_password'] ?? ''),
        (string) ($_POST['new_txn_password'] ?? ''),
        (string) ($_POST['confirm_txn_password'] ?? '')
    ));
    exit;
}

$errors = [];
$toCode = trim((string) ($_POST['to_member'] ?? ''));
$walletType = (string) ($_POST['wallet_type'] ?? ($sourceTypes[count($sourceTypes) - 1] ?? 'income'));
if (!in_array($walletType, $sourceTypes, true)) {
    $walletType = $sourceTypes[0];
}
$amount = (float) ($_POST['amount'] ?? 0);
$note = trim((string) ($_POST['note'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_verify()) {
    $errors[] = 'Your session expired. Please reload the page and try again.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $check = $txnOn
        ? txn_pwd_verify($pdo, $uid, (string) ($_POST['txn_password'] ?? ''))
        : ['ok' => true, 'error' => null];
    if (!$check['ok']) {
        $errors[] = $check['error'];
    } else {
        $res = wallet_p2p_send($pdo, $uid, $toCode, $walletType, $amount, $note !== '' ? $note : null);
        if ($res['ok']) {
            $chargeText = ($res['charge'] ?? 0) > 0 ? ' Charge: ' . wallet_money_text((float) $res['charge']) . '.' : '';
            flash('success', 'Sent ' . wallet_money_text($amount) . ' to ' . ($res['to_code'] ?? $toCode) . ' (' . wallet_label($walletType) . ').' . $chargeText);
            header('Location: wallet-p2p.php');
            exit;
        }
        $errors[] = $res['error'] ?? 'Transfer failed.';
    }
}

$balances = wallet_get_balances($pdo, $uid);
$sendable = [];
foreach ($sourceTypes as $t) {
    $sendable[$t] = $t === 'income' ? wallet_income_available($pdo, $user) : (float) ($balances[$t] ?? 0);
}
$rows = wallet_p2p_rows($pdo, $uid, 100000);
[$rows, $listPage, $listPages] = list_slice($rows);
$txnRow = $txnOn ? txn_pwd_row($pdo, $uid) : null;
$hasTxnPwd = txn_pwd_effective_hash($txnRow) !== '';
$chargePct = p2p_charge_percent();
$minAmt = p2p_min_amount();
$maxAmt = p2p_max_amount();
$dailyLimit = p2p_daily_limit();
$sentToday = $dailyLimit > 0 ? p2p_sent_today($pdo, $uid) : 0.0;
$isDefaultTxn = txn_pwd_is_default($txnRow);
$lockMinutes = txn_pwd_lock_minutes_left($txnRow);
$toneMap = ['income' => 'g-green', 'topup' => 'g-blue'];

require_once __DIR__ . '/includes/header.php';
$flash = get_flash();
?>
<div class="up-page-head">
    <div>
        <h1>P2P Transfer</h1>
        <p>Send wallet balance to another member using their Member ID. The receiver gets it in the same wallet.</p>
    </div>
    <div class="up-head-actions">
        <?php if ($txnOn): ?>
        <a href="transaction-password.php" class="up-btn up-btn-outline">Transaction Password</a>
        <?php endif; ?>
        <a href="wallet.php" class="up-btn up-btn-outline">All Wallets</a>
    </div>
</div>

<?php if ($flash): ?>
    <div class="up-alert up-alert-<?= $flash['type'] === 'error' ? 'err' : 'ok' ?>"><?= e($flash['message']) ?></div>
<?php endif; ?>

<?php if ($txnOn && $lockMinutes > 0): ?>
    <div class="up-alert up-alert-err">Transfers are locked after too many wrong transaction password attempts. Try again after <?= (int) $lockMinutes ?> minute(s).</div>
<?php endif; ?>

<div class="wal-stats">
    <?php foreach ($sendable as $t => $bal): ?>
    <article class="wal-stat <?= e($toneMap[$t] ?? 'g-blue') ?>">
        <span class="wal-stat-ico" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
        </span>
        <div class="wal-stat-copy">
            <span class="wal-stat-label"><?= e(wallet_label($t)) ?></span>
            <strong><?= currency($bal) ?></strong>
            <small>Available to send</small>
        </div>
    </article>
    <?php endforeach; ?>
</div>

<div class="wal-layout">
    <section class="wal-panel">
        <div class="wal-banner is-blue">
            <div class="wal-banner-main">
                <span class="wal-banner-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 1l4 4-4 4"/><path d="M3 11V9a4 4 0 014-4h14"/><path d="M7 23l-4-4 4-4"/><path d="M21 13v2a4 4 0 01-4 4H3"/></svg>
                </span>
                <div>
                    <span class="wal-kicker">Send</span>
                    <h2>Transfer to a member</h2>
                    <p>Instant credit to the receiver's wallet</p>
                </div>
            </div>
        </div>
        <div class="wal-form-body">
            <?php foreach ($errors as $err): ?>
                <div class="up-alert up-alert-err"><?= e($err) ?></div>
            <?php endforeach; ?>
            <form method="post" class="wal-form" id="p2pForm" autocomplete="off">
                <?= csrf_field() ?>
                <div class="up-form-grid">
                    <div class="up-field">
                        <label for="wallet_type">From wallet</label>
                        <select name="wallet_type" id="wallet_type" required>
                            <?php foreach ($sendable as $t => $bal): ?>
                                <option value="<?= e($t) ?>" data-balance="<?= e(number_format($bal, 2, '.', '')) ?>" <?= $walletType === $t ? 'selected' : '' ?>><?= e(wallet_label($t)) ?> (<?= strip_tags(currency($bal)) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="up-field">
                        <label for="amount">Amount</label>
                        <input type="number" name="amount" id="amount" min="<?= e(number_format(max(0.01, $minAmt), 2, '.', '')) ?>"<?= $maxAmt > 0 ? ' max="' . e(number_format($maxAmt, 2, '.', '')) . '"' : '' ?> step="0.01" required value="<?= $amount > 0 ? e(number_format($amount, 2, '.', '')) : '' ?>">
                    </div>
                    <div class="up-field">
                        <label for="to_member">Receiver Member ID</label>
                        <input type="text" name="to_member" id="to_member" required maxlength="40" value="<?= e($toCode) ?>" placeholder="e.g. <?= e(member_id_prefix()) ?>00002">
                    </div>
                    <div class="up-field">
                        <label for="to_name">Member Name</label>
                        <input type="text" id="to_name" readonly tabindex="-1" placeholder="Auto-filled from Member ID">
                        <small id="toNameMsg" class="wal-hint" style="margin:0.35rem 0 0" hidden></small>
                    </div>
                    <div class="up-field full">
                        <label for="note">Note (optional)</label>
                        <input type="text" name="note" id="note" maxlength="200" value="<?= e($note) ?>" placeholder="Optional message">
                    </div>
                </div>
                <input type="hidden" name="txn_password" id="txn_password_hidden" value="">
                <div class="up-actions" style="margin-top:1rem">
                    <button type="button" class="up-btn up-btn-primary" id="p2pSendBtn" disabled>Send Now</button>
                </div>
                <p class="wal-hint">
                    <?php if ($minAmt > 0): ?>Min <?= currency($minAmt) ?> per transfer.<?php endif; ?>
                    <?php if ($maxAmt > 0): ?>Max <?= currency($maxAmt) ?> per transfer.<?php endif; ?>
                    <?php if ($dailyLimit > 0): ?>Daily limit <?= currency($dailyLimit) ?> (<?= currency(max(0, $dailyLimit - $sentToday)) ?> left today).<?php endif; ?>
                    <?php if ($chargePct > 0): ?><?= e(rtrim(rtrim(number_format($chargePct, 2), '0'), '.')) ?>% charge is deducted from you on top of the amount.<?php endif; ?>
                    You cannot send to your own ID or to a blocked member.<?= $txnOn ? ' Every transfer needs your transaction password.' : '' ?> Income held for pending withdrawals cannot be sent.
                </p>
            </form>
        </div>
    </section>

    <section class="wal-panel">
        <div class="wal-banner is-navy">
            <div class="wal-banner-main">
                <span class="wal-banner-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><path d="M14 2v6h6"/></svg>
                </span>
                <div>
                    <span class="wal-kicker">History</span>
                    <h2>Sent and received</h2>
                    <p>Your last P2P transfers</p>
                </div>
            </div>
        </div>
        <div class="wal-table-wrap">
            <table class="wal-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Direction</th>
                        <th>Member</th>
                        <th>Wallet</th>
                        <th>Amount</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="5" class="wal-empty">No P2P transfers yet.</td></tr>
                <?php else: foreach ($rows as $t):
                    $sent = (int) $t['from_member_id'] === $uid;
                ?>
                    <tr>
                        <td><?= e(date('d M Y, h:i A', strtotime($t['created_at']))) ?></td>
                        <td>
                            <?= $sent ? 'Sent' : 'Received' ?>
                            <?php if (($t['status'] ?? 'success') === 'reversed'): ?><br><small class="is-out">Reversed by admin</small><?php endif; ?>
                        </td>
                        <td>
                            <?= e($sent ? (string) $t['to_code'] : (string) $t['from_code']) ?>
                            <br><small><?= e($sent ? (string) $t['to_name'] : (string) $t['from_name']) ?></small>
                            <?php if (!empty($t['note'])): ?><br><small><?= e((string) $t['note']) ?></small><?php endif; ?>
                        </td>
                        <td><?= e(wallet_label((string) $t['wallet_type'])) ?></td>
                        <td class="<?= $sent ? 'is-out' : 'is-in' ?>">
                            <?= $sent ? '−' : '+' ?><?= currency((float) $t['amount']) ?>
                            <?php if ($sent && (float) ($t['charge'] ?? 0) > 0): ?><br><small>+ <?= currency((float) $t['charge']) ?> charge</small><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
            <?php list_pager($listPage, $listPages); ?>
        </div>
    </section>
</div>

<div class="ut-modal" id="p2pModal" hidden aria-hidden="true">
    <div class="ut-modal-backdrop" data-p2p-close></div>
    <div class="ut-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="p2pModalTitle" style="width:min(460px,100%)">
        <div class="ut-modal-head">
            <div>
                <h3 id="p2pModalTitle">Confirm Transfer</h3>
                <p class="ut-modal-sub" id="p2pSummary"></p>
            </div>
            <button type="button" class="ut-modal-x" data-p2p-close aria-label="Close">&times;</button>
        </div>
        <div class="ut-modal-body">
            <div class="up-alert up-alert-err" id="p2pModalErr" hidden></div>

            <div id="p2pVerifyStep"<?= (!$txnOn || $hasTxnPwd) ? '' : ' hidden' ?>>
                <?php if ($txnOn): ?>
                <div class="ut-form-grid" style="grid-template-columns:1fr">
                    <div class="form-group">
                        <label for="txn_password_input">Transaction Password</label>
                        <input type="password" id="txn_password_input" autocomplete="off" placeholder="Enter transaction password">
                        <span class="ut-field-hint">
                            <?php if ($isDefaultTxn): ?>Your profile (login) password is your transaction password. <a href="transaction-password.php">Change it any time</a>.
                            <?php else: ?>Forgot it? <a href="transaction-password.php">Reset with your login password</a>.<?php endif; ?>
                        </span>
                    </div>
                </div>
                <?php endif; ?>
                <div class="ut-modal-foot">
                    <button type="button" class="up-btn up-btn-outline" data-p2p-close>Cancel</button>
                    <button type="button" class="up-btn up-btn-primary" id="p2pConfirmBtn">Confirm &amp; Send</button>
                </div>
            </div>

            <?php if ($txnOn): ?>
            <div id="p2pCreateStep"<?= $hasTxnPwd ? ' hidden' : '' ?>>
                <p class="ut-modal-sub" style="margin-bottom:0.85rem">You have not created a transaction password yet. Create one now to continue this transfer.</p>
                <div class="ut-form-grid" style="grid-template-columns:1fr">
                    <div class="form-group">
                        <label for="new_txn_password">New Transaction Password</label>
                        <input type="password" id="new_txn_password" minlength="<?= TXN_PWD_MIN_LENGTH ?>" autocomplete="new-password" placeholder="At least <?= TXN_PWD_MIN_LENGTH ?> characters">
                    </div>
                    <div class="form-group">
                        <label for="confirm_txn_password">Confirm Transaction Password</label>
                        <input type="password" id="confirm_txn_password" minlength="<?= TXN_PWD_MIN_LENGTH ?>" autocomplete="new-password" placeholder="Re-enter transaction password">
                    </div>
                    <div class="form-group">
                        <label for="login_password_create">Login Password</label>
                        <input type="password" id="login_password_create" autocomplete="current-password" placeholder="Your account login password">
                    </div>
                </div>
                <div class="ut-modal-foot">
                    <button type="button" class="up-btn up-btn-outline" data-p2p-close>Cancel</button>
                    <button type="button" class="up-btn up-btn-primary" id="p2pCreateBtn">Create Password</button>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
(function () {
    const form = document.getElementById('p2pForm');
    const walletEl = document.getElementById('wallet_type');
    const codeEl = document.getElementById('to_member');
    const nameEl = document.getElementById('to_name');
    const msgEl = document.getElementById('toNameMsg');
    const amountEl = document.getElementById('amount');
    const sendBtn = document.getElementById('p2pSendBtn');
    const modal = document.getElementById('p2pModal');
    const modalErr = document.getElementById('p2pModalErr');
    const summary = document.getElementById('p2pSummary');
    const verifyStep = document.getElementById('p2pVerifyStep');
    const createStep = document.getElementById('p2pCreateStep');
    const txnInput = document.getElementById('txn_password_input');
    const txnHidden = document.getElementById('txn_password_hidden');
    const currencySymbol = <?= json_encode(currency_symbol()) ?>;
    const txnOn = <?= $txnOn ? 'true' : 'false' ?>;
    const minLen = <?= (int) TXN_PWD_MIN_LENGTH ?>;
    const chargePct = <?= json_encode($chargePct) ?>;
    const csrfToken = <?= json_encode(csrf_token()) ?>;
    const chargeFor = (amt) => Math.round(amt * chargePct) / 100;
    let hasTxn = <?= $hasTxnPwd ? 'true' : 'false' ?>;
    let validReceiver = null;
    let lookupTimer = null;
    let lookupSeq = 0;
    let submitting = false;
    if (!form || !codeEl || !sendBtn) return;

    const selectedBalance = () => {
        const opt = walletEl.options[walletEl.selectedIndex];
        return parseFloat((opt && opt.dataset.balance) || '0');
    };
    const setMsg = (text, isErr) => {
        msgEl.hidden = !text;
        msgEl.textContent = text || '';
        msgEl.style.color = isErr ? '#dc2626' : '#059669';
    };
    const refreshSend = () => {
        const amt = parseFloat(amountEl.value || '0');
        sendBtn.disabled = !(validReceiver && amt > 0);
    };

    const lookup = () => {
        const code = codeEl.value.trim();
        validReceiver = null;
        nameEl.value = '';
        refreshSend();
        if (code === '') { setMsg('', false); return; }
        setMsg('Checking…', false);
        const seq = ++lookupSeq;
        fetch('wallet-p2p.php?lookup=' + encodeURIComponent(code), { credentials: 'same-origin' })
            .then((r) => r.json())
            .then((d) => {
                if (seq !== lookupSeq) return;
                if (d.ok) {
                    validReceiver = d;
                    nameEl.value = d.name;
                    setMsg('', false);
                } else {
                    setMsg(d.error || 'Member not found.', true);
                }
                refreshSend();
            })
            .catch(() => { if (seq === lookupSeq) setMsg('Could not check Member ID. Try again.', true); });
    };

    codeEl.addEventListener('input', () => {
        clearTimeout(lookupTimer);
        lookupTimer = setTimeout(lookup, 400);
    });
    codeEl.addEventListener('blur', () => { clearTimeout(lookupTimer); if (!validReceiver) lookup(); });
    amountEl.addEventListener('input', refreshSend);
    if (codeEl.value.trim() !== '') lookup();

    const showErr = (text) => { modalErr.hidden = !text; modalErr.textContent = text || ''; };
    const showStep = () => {
        const needCreate = txnOn && !hasTxn;
        verifyStep.hidden = needCreate;
        if (createStep) createStep.hidden = !needCreate;
        document.getElementById('p2pModalTitle').textContent = needCreate ? 'Create Transaction Password' : 'Confirm Transfer';
    };
    const openModal = () => {
        showErr('');
        showStep();
        const amt = parseFloat(amountEl.value || '0');
        const walletName = walletEl.options[walletEl.selectedIndex].text.replace(/\s*\(.*\)$/, '');
        const charge = chargeFor(amt);
        summary.textContent = 'Send ' + currencySymbol + amt.toFixed(2) + ' from ' + walletName + ' to ' + validReceiver.member_id + ' (' + validReceiver.name + ')'
            + (charge > 0 ? '. Charge ' + currencySymbol + charge.toFixed(2) + ', total deducted ' + currencySymbol + (amt + charge).toFixed(2) : '');
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('ut-modal-open');
        setTimeout(() => {
            const focusEl = txnOn ? (hasTxn ? txnInput : document.getElementById('new_txn_password')) : document.getElementById('p2pConfirmBtn');
            if (focusEl) focusEl.focus();
        }, 50);
    };
    const closeModal = () => {
        modal.hidden = true;
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('ut-modal-open');
        if (txnInput) txnInput.value = '';
    };

    sendBtn.addEventListener('click', () => {
        if (!validReceiver) return;
        const amt = parseFloat(amountEl.value || '0');
        if (!(amt > 0)) { amountEl.focus(); return; }
        if (amt + chargeFor(amt) > selectedBalance() + 0.00001) {
            alert(chargePct > 0 ? 'Amount plus charge is more than the available balance of the selected wallet.' : 'Amount is more than the available balance of the selected wallet.');
            return;
        }
        openModal();
    });
    modal.querySelectorAll('[data-p2p-close]').forEach((el) => el.addEventListener('click', closeModal));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !modal.hidden) closeModal(); });

    const submitTransfer = () => {
        if (txnOn) {
            const pwd = txnInput.value;
            if (pwd === '') { showErr('Enter your transaction password.'); txnInput.focus(); return; }
            txnHidden.value = pwd;
        }
        submitting = true;
        document.getElementById('p2pConfirmBtn').disabled = true;
        form.submit();
    };
    document.getElementById('p2pConfirmBtn').addEventListener('click', submitTransfer);
    if (txnInput) {
        txnInput.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); submitTransfer(); } });
    }

    const createBtn = document.getElementById('p2pCreateBtn');
    if (createBtn) {
        createBtn.addEventListener('click', () => {
            const newPwd = document.getElementById('new_txn_password').value;
            const confirmPwd = document.getElementById('confirm_txn_password').value;
            const loginPwd = document.getElementById('login_password_create').value;
            if (newPwd.length < minLen) { showErr('Transaction password must be at least ' + minLen + ' characters.'); return; }
            if (newPwd !== confirmPwd) { showErr('Transaction password and confirmation do not match.'); return; }
            if (loginPwd === '') { showErr('Enter your login password.'); return; }
            createBtn.disabled = true;
            const body = new URLSearchParams({
                action: 'set_txn',
                csrf_token: csrfToken,
                new_txn_password: newPwd,
                confirm_txn_password: confirmPwd,
                login_password: loginPwd,
            });
            fetch('wallet-p2p.php', { method: 'POST', credentials: 'same-origin', body })
                .then((r) => r.json())
                .then((d) => {
                    createBtn.disabled = false;
                    if (!d.ok) { showErr(d.error || 'Could not create transaction password.'); return; }
                    hasTxn = true;
                    ['new_txn_password', 'confirm_txn_password', 'login_password_create'].forEach((id) => { document.getElementById(id).value = ''; });
                    showErr('');
                    showStep();
                    txnInput.focus();
                })
                .catch(() => { createBtn.disabled = false; showErr('Could not create transaction password. Try again.'); });
        });
    }

    form.addEventListener('submit', (e) => {
        if (!submitting) { e.preventDefault(); if (!sendBtn.disabled) sendBtn.click(); }
    });
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
