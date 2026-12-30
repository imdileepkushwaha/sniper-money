<?php
/**
 * Sniper Invest Fund — WoxCoin-style amount invest (no packages / no upgrade).
 */
require_once __DIR__ . '/../includes/activation.php';
require_once __DIR__ . '/../includes/wallet.php';
require_once __DIR__ . '/../includes/wallet_topup.php';
require_once __DIR__ . '/../includes/sniper_plan.php';
require_once __DIR__ . '/includes/auth.php';
require_user();
if (sniper_plan_enabled()) {
    sniper_plan_ensure_schema($pdo);
}
feature_guard_user_page('invest-fund');

$user = current_user($pdo);
if (!$user || ($user['status'] ?? '') === 'blocked') {
    unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_code']);
    header('Location: login.php');
    exit;
}

if (!activation_sniper_amount_mode()) {
    header('Location: activate.php');
    exit;
}

$pageTitle = 'Invest Fund';
$errors = [];
$isActive = !empty($user['package_id']);
$planRow = $isActive ? sniper_plan_load($pdo, (int) $user['id']) : null;
$currentPrincipal = $planRow
    ? (float) ($planRow['principal_amount'] ?? 0)
    : (float) (($isActive ? activation_member_package($pdo, $user)['amount'] ?? 0 : 0));
$pending = activation_pending_request($pdo, (int) $user['id']);
$pendingType = (string) ($pending['request_type'] ?? 'activation');
$joinMult = max(1, sniper_plan_int('sniper_joining_multiple', 100));
$dailyPct = sniper_plan_float('sniper_daily_margin_percent', 0.50);
$topupBal = wallet_balance($pdo, (int) $user['id'], 'topup');

if (!feature_enabled('feature_wallet_topup_enabled')) {
    flash('error', 'Topup Wallet is disabled. Please contact support.');
    header('Location: index.php');
    exit;
}

$payMode = 'wallet';
$addErrors = [];
$addForm = [
    'amount' => $_POST['add_amount'] ?? '',
    'utr_reference' => $_POST['add_utr'] ?? '',
    'note' => $_POST['add_note'] ?? '',
];

$retopup = $isActive ? sniper_plan_retopup_state($planRow) : null;
$retopupLocked = $isActive && empty($retopup['unlocked']);
$investMin = $isActive ? (float) ($retopup['min_amount'] ?? ($joinMult * 2)) : (float) $joinMult;
$amountIn = (float) ($_POST['amount'] ?? 0);
$amountMultipleOk = $amountIn <= 0 || (sniper_plan_joining_ok($amountIn) && $amountIn + 0.00001 >= $investMin);
$quickAmounts = $isActive
    ? array_values(array_unique([
        $investMin,
        $investMin + $joinMult,
        $investMin + ($joinMult * 4),
    ]))
    : array_values(array_unique([
        (float) $joinMult,
        (float) ($joinMult * 2),
        (float) ($joinMult * 5),
    ]));

$depositNetwork = wallet_topup_deposit_network();
$depositAddress = wallet_topup_deposit_address();
$depositReady = wallet_topup_deposit_ready();
$depositMode = wallet_topup_deposit_mode_label();
$depositQrUrl = wallet_topup_deposit_qr_url();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_money') {
    $amount = function_exists('app_parse_money') ? app_parse_money($_POST['add_amount'] ?? 0) : (float) ($_POST['add_amount'] ?? 0);
    $utr = trim((string) ($_POST['add_utr'] ?? ''));
    $note = trim((string) ($_POST['add_note'] ?? ''));
    $proofPath = null;

    $up = wallet_topup_store_proof($_FILES['add_proof'] ?? [], (int) $user['id']);
    if (!$up['ok']) {
        $addErrors[] = $up['error'] ?? 'Proof upload failed.';
    } else {
        $proofPath = $up['path'];
    }

    if (!$addErrors) {
        $res = wallet_topup_submit_request($pdo, (int) $user['id'], $amount, $depositMode, $utr, $proofPath, $note !== '' ? $note : null);
        if ($res['ok']) {
            flash('success', 'Add Money request submitted. Amount shows in Topup Wallet after admin approval. Then you can invest.');
            header('Location: invest-fund.php');
            exit;
        }
        if ($proofPath) {
            $orphan = BASE_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $proofPath);
            if (is_file($orphan)) {
                @unlink($orphan);
            }
        }
        $addErrors[] = $res['error'] ?? 'Could not submit request.';
    }

    $addForm['amount'] = $_POST['add_amount'] ?? '';
    $addForm['utr_reference'] = $_POST['add_utr'] ?? '';
    $addForm['note'] = $_POST['add_note'] ?? '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$pending && ($_POST['action'] ?? '') !== 'add_money') {
    $amount = round((float) ($_POST['amount'] ?? 0), 2);
    $amountIn = $amount;

    if (!sniper_plan_joining_ok($amount) || ($isActive && $amount + 0.00001 < $investMin)) {
        $errors[] = $isActive
            ? 'Enter a retopup amount in multiples of ' . $joinMult . ' USDT, more than last invest. Minimum ' . (int) $investMin . '.'
            : 'Enter an amount in multiples of ' . $joinMult . ' USDT (min ' . $joinMult . ').';
    } elseif ($isActive && $retopupLocked) {
        $errors[] = (string) ($retopup['error'] ?? 'Retopup opens when Daily ROI equals your package amount.');
    }

    if (!$errors) {
        $result = sniper_plan_wallet_invest($pdo, $user, $amount);
        if ($result['ok']) {
            flash(
                'success',
                ($result['mode'] === 'reinvest')
                    ? 'Invest added. New fund total ' . strip_tags(currency((float) $result['principal'])) . '.'
                    : 'Invest successful — your fund is now active.'
            );
            header('Location: invest-fund.php');
            exit;
        }
        $errors[] = $result['error'] ?? 'Topup Wallet payment failed.';
    }
}

$previewAmount = ($amountIn > 0 && $amountMultipleOk) ? $amountIn : $investMin;
$dailyPreview = round($previewAmount * $dailyPct / 100, 4);
$afterPrincipal = $isActive ? round($currentPrincipal + $previewAmount, 2) : $previewAmount;

require_once __DIR__ . '/includes/header.php';
$flash = get_flash();
?>
<div class="invf">
    <div class="invf-top">
        <a href="index.php" class="invf-back" aria-label="Back">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>Invest Now</h1>
        <span class="invf-top-spacer" aria-hidden="true"></span>
    </div>

    <?php if ($flash): ?>
        <div class="up-alert up-alert-<?= $flash['type'] === 'error' ? 'err' : 'ok' ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>
    <?php foreach ($errors as $err): ?>
        <div class="up-alert up-alert-err"><?= e($err) ?></div>
    <?php endforeach; ?>

    <?php if ($pending): ?>
        <section class="invf-pending">
            <span class="invf-pending-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
            </span>
            <span class="invf-pending-kicker">Awaiting approval</span>
            <h2><?= $pendingType === 'reinvest' ? 'Additional invest pending' : 'Invest request pending' ?></h2>
            <p>Admin will verify your payment shortly.</p>
            <dl class="invf-pending-meta">
                <div><dt>Amount</dt><dd><?= currency((float) ($pending['amount'] ?? 0)) ?></dd></div>
                <div><dt>Method</dt><dd><?= e((string) ($pending['payment_method'] ?? '—')) ?></dd></div>
                <div><dt>Tx Hash</dt><dd><?= e((string) ($pending['utr_reference'] ?? '—')) ?></dd></div>
            </dl>
            <a href="index.php" class="up-btn up-btn-outline invf-full">Back to Dashboard</a>
        </section>
    <?php else: ?>

    <section class="invf-hero">
        <span class="invf-hero-orb a" aria-hidden="true"></span>
        <span class="invf-hero-orb b" aria-hidden="true"></span>
        <div class="invf-hero-copy">
            <span class="invf-label">Current fund</span>
            <strong class="invf-hero-amt"><?= currency($isActive ? $currentPrincipal : 0) ?></strong>
            <p class="invf-hint"><?= $isActive
                ? ($retopupLocked
                    ? 'Retopup opens when Daily ROI reaches ' . strip_tags(currency((float) ($retopup['roi_target'] ?? $currentPrincipal))) . '. Received ' . strip_tags(currency((float) ($retopup['roi_earned'] ?? 0))) . ' so far.'
                    : 'Retopup must be more than last invest ' . strip_tags(currency((float) $retopup['last_amount'])) . '. Amount is added to your fund.')
                : 'Join with any multiple of ' . (int) $joinMult . ' USDT.' ?></p>
        </div>
        <div class="invf-bal-box">
            <span class="invf-bal-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 7H4a2 2 0 00-2 2v10a2 2 0 002 2h16a2 2 0 002-2V9a2 2 0 00-2-2z"/><path d="M16 7V5a2 2 0 00-2-2H6"/><circle cx="16" cy="14" r="1.5" fill="currentColor" stroke="none"/></svg>
            </span>
            <div>
                <span class="invf-bal-label">Topup Balance</span>
                <strong class="invf-bal-val"><?= currency($topupBal) ?></strong>
            </div>
            <a href="#invfAddMoney" class="invf-bal-link">Add</a>
        </div>
    </section>

    <?php if ($retopupLocked): ?>
        <div class="up-alert up-alert-info">
            Retopup stays locked until Daily ROI equals your package <?= currency((float) ($retopup['roi_target'] ?? $currentPrincipal)) ?>.
            Received <?= currency((float) ($retopup['roi_earned'] ?? 0)) ?>, <?= currency((float) ($retopup['roi_left'] ?? 0)) ?> left.
            Last invest <?= currency((float) ($retopup['last_amount'] ?? 0)) ?>. After that you can retopup <?= currency($investMin) ?> or any higher multiple of <?= (int) $joinMult ?>.
        </div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" class="invf-form" id="invfForm" autocomplete="off">
        <section class="invf-card up-match-card">
            <?php user_panel_head('blue', 'Multiples of $' . (int) $joinMult, $isActive ? 'Retopup amount' : 'Enter amount', 'income'); ?>
            <div class="up-panel-body">
            <label class="invf-field-label" for="invfAmount"><?= $isActive ? 'Retopup ($)' : 'Invest Fund ($)' ?></label>
            <div class="invf-amount-wrap">
                <span class="invf-currency">$</span>
                <input
                    type="number"
                    inputmode="decimal"
                    step="any"
                    min="<?= (int) $investMin ?>"
                    id="invfAmount"
                    name="amount"
                    placeholder="Enter amount"
                    value="<?= $amountIn > 0 ? e(rtrim(rtrim(number_format($amountIn, 2, '.', ''), '0'), '.')) : '' ?>"
                    required
                    aria-describedby="invfAmountMsg"
                    <?= $retopupLocked ? 'disabled' : '' ?>
                >
            </div>
            <p class="invf-amount-msg" id="invfAmountMsg" role="alert"<?= $amountMultipleOk ? ' hidden' : '' ?>><?= $isActive
                ? 'Enter a multiple of ' . (int) $joinMult . ' USDT above last invest. Example: ' . (int) $investMin . ', ' . (int) ($investMin + $joinMult) . ', ' . (int) ($investMin + ($joinMult * 2)) . '.'
                : 'Enter amount in multiples of ' . (int) $joinMult . ' USDT. Example: ' . (int) $joinMult . ', ' . (int) ($joinMult * 2) . ', ' . (int) ($joinMult * 3) . '.' ?></p>

            <div class="invf-quick" role="group" aria-label="Quick amounts">
                <?php foreach ($quickAmounts as $qa): ?>
                    <button type="button" class="invf-chip<?= abs($amountIn - (float) $qa) < 0.001 || ($amountIn <= 0 && abs((float) $qa - $investMin) < 0.001) ? ' is-on' : '' ?>" data-invf-amount="<?= (float) $qa ?>"<?= $retopupLocked ? ' disabled' : '' ?>>$<?= (int) $qa ?></button>
                <?php endforeach; ?>
            </div>

            <div class="invf-summary">
                <div class="invf-sum-row">
                    <span>This invest</span>
                    <strong id="invfSumAmount"><?= currency($previewAmount) ?></strong>
                </div>
                <?php if ($isActive): ?>
                <div class="invf-sum-row">
                    <span>Fund after invest</span>
                    <strong id="invfSumAfter"><?= currency($afterPrincipal) ?></strong>
                </div>
                <?php endif; ?>
                <div class="invf-sum-row is-daily">
                    <span>Daily margin (<?= e(rtrim(rtrim(number_format($dailyPct, 2, '.', ''), '0'), '.')) ?>%)</span>
                    <strong class="is-green" id="invfSumDaily"><?= currency($dailyPreview) ?></strong>
                </div>
            </div>
            </div>
        </section>

        <div class="invf-card up-match-card" id="invfWalletBlock">
            <?php user_panel_head('blue', 'Topup Wallet', 'Pay from topup', 'wallet'); ?>
            <div class="up-panel-body">
                <p class="invf-hint">This invest will be deducted from Topup Balance <?= currency($topupBal) ?>. Scan and add money first. After approval the amount shows in Topup Wallet, then invest.</p>
                <?php if ($topupBal + 0.00001 < $investMin): ?>
                <p class="invf-hint">Topup balance is low. Scan USDT below and wait for approval before investing.</p>
                <?php endif; ?>
            </div>
        </div>

        <button type="submit" class="invf-submit" id="invfSubmit"<?= $retopupLocked ? ' disabled' : '' ?>>
            <?= $isActive ? 'Retopup Now' : 'Invest Now' ?>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>
        </button>
    </form>

    <?php endif; ?>

    <section class="invf-card up-match-card" id="invfAddMoney">
        <?php user_panel_head('gold', 'USDT scan', 'Scan & Add Money', 'wallet'); ?>
        <div class="up-panel-body">
            <p class="invf-hint">Scan the QR, send USDT, then submit hash and screenshot. The amount is added to Topup Wallet after admin approval. Invest only after that credit.</p>
            <?php if ($addErrors): ?>
                <div class="up-alert up-alert-err">
                    <?php foreach ($addErrors as $err): ?>
                        <div><?= e($err) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if ($depositReady): ?>
            <div class="wal-usdt-card invf-usdt-card">
                <div class="wal-usdt-net">
                    <span><?= e($depositMode) ?></span>
                    <small>Scan QR in your USDT wallet app</small>
                </div>
                <div class="wal-upi-qr-wrap">
                    <?php if ($depositQrUrl): ?>
                        <img src="<?= e($depositQrUrl) ?>" alt="USDT wallet QR" class="wal-pay-qr">
                    <?php else: ?>
                        <div class="wal-usdt-qr" data-usdt-qr="<?= e($depositAddress) ?>"></div>
                    <?php endif; ?>
                    <span>Scan to pay</span>
                </div>
                <div class="wal-usdt-addr">
                    <small>Wallet address</small>
                    <strong><?= e($depositAddress) ?></strong>
                    <button type="button" class="wal-bank-copy" data-invf-copy="<?= e($depositAddress) ?>">Copy address</button>
                </div>
                <p class="wal-usdt-hint">Send only <?= e($depositMode) ?> to this address. Then paste the transaction hash and upload the payment screenshot.</p>
            </div>
            <?php else: ?>
            <div class="wal-upi-empty">USDT wallet address is not set. Ask admin to add the company USDT address.</div>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data" class="invf-form" id="invfAddForm">
                <input type="hidden" name="action" value="add_money">
                <div class="up-form-grid">
                    <div class="up-field full">
                        <label for="add_amount">Amount (USDT)</label>
                        <input type="number" name="add_amount" id="add_amount" min="1" step="0.01" required value="<?= e((string) $addForm['amount']) ?>" placeholder="Enter USDT amount">
                    </div>
                    <div class="up-field full">
                        <label for="add_utr">USDT transaction hash</label>
                        <input type="text" name="add_utr" id="add_utr" maxlength="100" required value="<?= e((string) $addForm['utr_reference']) ?>" placeholder="Paste transaction hash">
                    </div>
                    <div class="up-field full">
                        <label for="add_proof">Payment screenshot</label>
                        <input class="invf-add-file" type="file" name="add_proof" id="add_proof" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" required>
                    </div>
                    <div class="up-field full">
                        <label for="add_note">Note (optional)</label>
                        <input type="text" name="add_note" id="add_note" maxlength="200" value="<?= e((string) $addForm['note']) ?>" placeholder="Optional remark">
                    </div>
                </div>
                <button type="submit" class="invf-submit"<?= $depositReady ? '' : ' disabled' ?>>
                    Submit Add Money
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>
                </button>
            </form>
        </div>
    </section>

    <section class="invf-terms up-match-card">
        <?php user_panel_head('coral', 'Plan', 'Basic Terms', 'news'); ?>
        <div class="up-panel-body">
        <ol>
            <li>Deduction 10% on Income Wallet withdrawal.</li>
            <li>Deduction <?= e(sniper_plan_withdraw_fee_label(sniper_plan_trade_wallet())) ?>% on Daily ROI Wallet withdrawal.</li>
            <li>Daily ROI Capping → 2X.</li>
            <li>Other Income Capping → 2X.</li>
            <li>Bep20  USDT.</li>
            <li>Withdrawal from Income Wallet and Daily ROI Wallet.</li>
            <li>Income Wallet Withdrawal → <?= e(sniper_plan_withdraw_days_label(sniper_plan_working_wallet())) ?>.</li>
            <li>Daily ROI Wallet Withdrawal → <?= e(sniper_plan_withdraw_days_label(sniper_plan_trade_wallet())) ?>.</li>
            <li>Withdrawal Multiple of 10$.</li>
            <li>One Time – One Salary.</li>
            <li>ROI to ROI (Level, Aff Downline &amp; Base Principal Amount).</li>
            <li>For salary, team business is counted 50%-50%.</li>
            <li>Retopup opens when Daily ROI equals your current package amount, and must be more than the last invest in multiples of 100.</li>
        </ol>
        </div>
    </section>
</div>

<script>
(() => {
    const amount = document.getElementById('invfAmount');
    const amountMsg = document.getElementById('invfAmountMsg');
    const amountWrap = amount ? amount.closest('.invf-amount-wrap') : null;
    const form = document.getElementById('invfForm');
    const sumAmount = document.getElementById('invfSumAmount');
    const sumDaily = document.getElementById('invfSumDaily');
    const sumAfter = document.getElementById('invfSumAfter');
    const mult = <?= (int) $joinMult ?>;
    const minAmt = <?= json_encode($investMin) ?>;
    const dailyPct = <?= json_encode($dailyPct) ?>;
    const current = <?= json_encode($currentPrincipal) ?>;
    const isActive = <?= $isActive ? 'true' : 'false' ?>;
    const currency = (n) => {
        const v = Number(n || 0);
        return '$' + v.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };
    const amountIsMultiple = (raw) => {
        const text = String(raw || '').trim();
        if (text === '') return true;
        const v = Number(text);
        if (!Number.isFinite(v) || v < minAmt) return false;
        const ratio = v / mult;
        return Math.abs(ratio - Math.round(ratio)) < 0.00001;
    };
    const syncAmountMsg = () => {
        const ok = amountIsMultiple(amount?.value || '');
        if (amountMsg) amountMsg.hidden = ok;
        if (amountWrap) amountWrap.classList.toggle('is-bad', !ok);
        if (amount) amount.setAttribute('aria-invalid', ok ? 'false' : 'true');
        return ok;
    };
    let lastValid = minAmt;
    const refresh = () => {
        const raw = String(amount?.value || '').trim();
        const typed = Number(raw);
        if (raw !== '' && amountIsMultiple(raw)) lastValid = typed;
        const v = lastValid;
        const daily = v * dailyPct / 100;
        if (sumAmount) sumAmount.textContent = currency(v);
        if (sumDaily) sumDaily.textContent = currency(daily);
        if (sumAfter && isActive) sumAfter.textContent = currency(current + v);
    };
    const syncChips = () => {
        let currentAmt = Number(amount?.value || 0);
        if (!currentAmt || !amountIsMultiple(amount?.value || '')) currentAmt = lastValid;
        document.querySelectorAll('[data-invf-amount]').forEach((btn) => {
            const chipAmt = Number(btn.getAttribute('data-invf-amount') || 0);
            btn.classList.toggle('is-on', Math.abs(currentAmt - chipAmt) < 0.001);
        });
    };
    document.querySelectorAll('[data-invf-amount]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!amount) return;
            amount.value = btn.getAttribute('data-invf-amount') || '';
            syncAmountMsg();
            refresh();
            syncChips();
        });
    });
    amount?.addEventListener('input', () => {
        syncAmountMsg();
        refresh();
        syncChips();
    });
    form?.addEventListener('submit', (e) => {
        if (!syncAmountMsg()) {
            e.preventDefault();
            amount?.focus();
        }
    });
    syncAmountMsg();
    refresh();
    syncChips();

    const slipInput = document.getElementById('payment_slip');
    const slipBox = document.getElementById('invfSlipBox');
    const slipIdle = document.getElementById('invfSlipIdle');
    const slipPicked = document.getElementById('invfSlipPicked');
    const slipImg = document.getElementById('invfSlipImg');
    const slipPdf = document.getElementById('invfSlipPdf');
    const slipName = document.getElementById('invfSlipName');
    const slipSize = document.getElementById('invfSlipSize');
    const slipChange = document.getElementById('invfSlipChange');
    const slipClear = document.getElementById('invfSlipClear');
    const slipWrap = document.getElementById('invfSlipWrap');
    const utrWrap = document.getElementById('invfUtrWrap');
    let slipObjectUrl = null;

    const formatBytes = (n) => {
        const size = Number(n || 0);
        if (size < 1024) return size + ' B';
        if (size < 1024 * 1024) return (size / 1024).toFixed(1) + ' KB';
        return (size / (1024 * 1024)).toFixed(2) + ' MB';
    };
    const resetSlipPreview = () => {
        if (slipObjectUrl) {
            URL.revokeObjectURL(slipObjectUrl);
            slipObjectUrl = null;
        }
        if (slipImg) {
            slipImg.src = '';
            slipImg.hidden = true;
        }
        if (slipPdf) slipPdf.hidden = true;
        if (slipIdle) slipIdle.hidden = false;
        if (slipPicked) slipPicked.hidden = true;
        if (slipBox) slipBox.classList.remove('has-file', 'is-drag');
        if (slipName) slipName.textContent = '—';
        if (slipSize) slipSize.textContent = '';
    };
    const renderSlipFile = (file) => {
        if (!file) {
            resetSlipPreview();
            return;
        }
        if (slipObjectUrl) {
            URL.revokeObjectURL(slipObjectUrl);
            slipObjectUrl = null;
        }
        if (slipIdle) slipIdle.hidden = true;
        if (slipPicked) slipPicked.hidden = false;
        if (slipBox) slipBox.classList.add('has-file');
        if (slipName) slipName.textContent = file.name;
        if (slipSize) slipSize.textContent = formatBytes(file.size);
        const isPdf = file.type === 'application/pdf' || /\.pdf$/i.test(file.name);
        if (isPdf) {
            if (slipImg) {
                slipImg.hidden = true;
                slipImg.src = '';
            }
            if (slipPdf) slipPdf.hidden = false;
        } else {
            slipObjectUrl = URL.createObjectURL(file);
            if (slipPdf) slipPdf.hidden = true;
            if (slipImg) {
                slipImg.hidden = false;
                slipImg.src = slipObjectUrl;
            }
        }
    };
    const openSlipPicker = () => {
        if (slipInput && !slipInput.disabled) slipInput.click();
    };
    const syncCashProof = () => {
        if (slipWrap) slipWrap.hidden = false;
        if (utrWrap) utrWrap.hidden = false;
        if (slipInput) slipInput.disabled = false;
        const utrInput = document.getElementById('utr_reference');
        if (utrInput) utrInput.disabled = false;
    };

    slipInput?.addEventListener('change', () => {
        renderSlipFile(slipInput.files && slipInput.files[0] ? slipInput.files[0] : null);
    });
    slipBox?.addEventListener('click', (e) => {
        if (slipBox.classList.contains('has-file')) return;
        if (e.target.closest('button')) return;
        openSlipPicker();
    });
    slipChange?.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        openSlipPicker();
    });
    slipClear?.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        if (slipInput) slipInput.value = '';
        resetSlipPreview();
    });
    if (slipBox) {
        ['dragenter', 'dragover'].forEach((ev) => {
            slipBox.addEventListener(ev, (e) => {
                e.preventDefault();
                if (!slipInput || slipInput.disabled) return;
                slipBox.classList.add('is-drag');
            });
        });
        ['dragleave', 'drop'].forEach((ev) => {
            slipBox.addEventListener(ev, (e) => {
                e.preventDefault();
                slipBox.classList.remove('is-drag');
            });
        });
        slipBox.addEventListener('drop', (e) => {
            if (!slipInput || slipInput.disabled) return;
            const file = e.dataTransfer?.files?.[0];
            if (!file) return;
            const dt = new DataTransfer();
            dt.items.add(file);
            slipInput.files = dt.files;
            renderSlipFile(file);
        });
    }
    syncCashProof();
    document.querySelectorAll('[data-invf-copy]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const value = btn.getAttribute('data-invf-copy') || '';
            if (!value || !navigator.clipboard) return;
            navigator.clipboard.writeText(value).then(() => {
                const prev = btn.textContent;
                btn.textContent = 'Copied';
                btn.classList.add('is-copied');
                setTimeout(() => {
                    btn.textContent = prev;
                    btn.classList.remove('is-copied');
                }, 1200);
            });
        });
    });
})();
</script>
<script src="../assets/js/qrcode-generator.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/qrcode-generator.js') ?>"></script>
<script src="../assets/js/usdt-qr.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/usdt-qr.js') ?>"></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
