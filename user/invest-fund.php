<?php
/**
 * Sniper Invest Fund — WoxCoin-style amount invest (no packages / no upgrade).
 */
require_once __DIR__ . '/../includes/activation.php';
require_once __DIR__ . '/../includes/wallet.php';
require_once __DIR__ . '/../includes/wallet_topup.php';
require_once __DIR__ . '/includes/auth.php';
require_user();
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

$allowedPayModes = feature_activation_pay_modes();
if ($allowedPayModes === []) {
    flash('error', 'No investment method is enabled. Please contact support.');
    header('Location: index.php');
    exit;
}

$payMode = (string) ($_POST['pay_mode'] ?? feature_activation_default_pay_mode());
if (!in_array($payMode, $allowedPayModes, true)) {
    $payMode = feature_activation_default_pay_mode();
}

$amountIn = (float) ($_POST['amount'] ?? 0);
$amountMultipleOk = $amountIn <= 0 || sniper_plan_joining_ok($amountIn);
$quickAmounts = array_values(array_unique([
    (float) $joinMult,
    (float) ($joinMult * 2),
    (float) ($joinMult * 5),
]));

$depositNetwork = wallet_topup_deposit_network();
$depositAddress = wallet_topup_deposit_address();
$depositReady = wallet_topup_deposit_ready();
$depositMode = wallet_topup_deposit_mode_label();
$depositQrUrl = wallet_topup_deposit_qr_url();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$pending) {
    $amount = round((float) ($_POST['amount'] ?? 0), 2);
    $amountIn = $amount;

    if (!sniper_plan_joining_ok($amount)) {
        $errors[] = 'Enter an amount in multiples of ' . $joinMult . ' USDT (min ' . $joinMult . ').';
    }

    if (!$errors) {
        if (!in_array($payMode, $allowedPayModes, true)) {
            $errors[] = 'Selected payment mode is not available.';
        } elseif ($payMode === 'wallet') {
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
            $errors[] = $result['error'] ?? 'Deposit Wallet payment failed.';
        } else {
            $method = $depositMode;
            $utr = trim((string) ($_POST['utr_reference'] ?? ''));
            $note = trim((string) ($_POST['note'] ?? ''));
            $slipPath = null;

            $slipUp = activation_store_slip($_FILES['payment_slip'] ?? [], (int) $user['id']);
            if (!$slipUp['ok']) {
                $errors[] = $slipUp['error'] ?? 'Payment screenshot upload failed.';
            } else {
                $slipPath = $slipUp['path'];
            }

            if (!$errors) {
                if ($isActive) {
                    $result = activation_submit_reinvest_request($pdo, $user, $amount, $method, $utr, $note, $slipPath);
                } else {
                    $pkg = activation_package_for_amount($pdo, $amount);
                    if (!$pkg) {
                        $errors[] = 'Could not prepare this invest amount.';
                    } else {
                        $result = activation_submit_request(
                            $pdo,
                            $user,
                            (int) $pkg['id'],
                            $method,
                            $utr,
                            $note,
                            $slipPath
                        );
                    }
                }
                if (empty($errors) && !empty($result['ok'])) {
                    flash(
                        'success',
                        $isActive
                            ? 'Additional invest request submitted. Admin will verify and add to your fund.'
                            : 'Invest request submitted. Admin will verify payment and activate your fund.'
                    );
                    header('Location: invest-fund.php');
                    exit;
                }
                if (!empty($slipPath) && (empty($result['ok']))) {
                    $orphan = BASE_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $slipPath);
                    if (is_file($orphan)) {
                        @unlink($orphan);
                    }
                }
                if (empty($errors)) {
                    $errors[] = $result['error'] ?? 'Could not submit request.';
                }
            }
        }
    }
}

$previewAmount = ($amountIn > 0 && $amountMultipleOk) ? $amountIn : (float) $joinMult;
$dailyPreview = round($previewAmount * $dailyPct / 100, 4);
$afterPrincipal = $isActive ? round($currentPrincipal + $previewAmount, 2) : $previewAmount;

require_once __DIR__ . '/includes/header.php';
?>
<div class="invf">
    <div class="invf-top">
        <a href="index.php" class="invf-back" aria-label="Back">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>Invest Now</h1>
        <span class="invf-top-spacer" aria-hidden="true"></span>
    </div>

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
                ? 'Invest more to add capital. Full amount is added to your fund.'
                : 'Join with any multiple of ' . (int) $joinMult . ' USDT.' ?></p>
        </div>
        <div class="invf-bal-box">
            <span class="invf-bal-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 7H4a2 2 0 00-2 2v10a2 2 0 002 2h16a2 2 0 002-2V9a2 2 0 00-2-2z"/><path d="M16 7V5a2 2 0 00-2-2H6"/><circle cx="16" cy="14" r="1.5" fill="currentColor" stroke="none"/></svg>
            </span>
            <div>
                <span class="invf-bal-label">Deposit Balance</span>
                <strong class="invf-bal-val"><?= currency($topupBal) ?></strong>
            </div>
            <?php if (feature_enabled('feature_wallet_topup_enabled')): ?>
                <a href="wallet-topup.php" class="invf-bal-link">Add</a>
            <?php endif; ?>
        </div>
    </section>

    <form method="post" enctype="multipart/form-data" class="invf-form" id="invfForm" autocomplete="off">
        <section class="invf-card up-match-card">
            <?php user_panel_head('blue', 'Multiples of $' . (int) $joinMult, 'Enter amount', 'income'); ?>
            <div class="up-panel-body">
            <label class="invf-field-label" for="invfAmount">Invest Fund ($)</label>
            <div class="invf-amount-wrap">
                <span class="invf-currency">$</span>
                <input
                    type="number"
                    inputmode="decimal"
                    step="any"
                    min="<?= (int) $joinMult ?>"
                    id="invfAmount"
                    name="amount"
                    placeholder="Enter amount"
                    value="<?= $amountIn > 0 ? e(rtrim(rtrim(number_format($amountIn, 2, '.', ''), '0'), '.')) : '' ?>"
                    required
                    aria-describedby="invfAmountMsg"
                >
            </div>
            <p class="invf-amount-msg" id="invfAmountMsg" role="alert"<?= $amountMultipleOk ? ' hidden' : '' ?>>Enter amount in multiples of <?= (int) $joinMult ?> USDT. Example: <?= (int) $joinMult ?>, <?= (int) ($joinMult * 2) ?>, <?= (int) ($joinMult * 3) ?>.</p>

            <div class="invf-quick" role="group" aria-label="Quick amounts">
                <?php foreach ($quickAmounts as $qa): ?>
                    <button type="button" class="invf-chip<?= abs($amountIn - (float) $qa) < 0.001 || ($amountIn <= 0 && (float) $qa === (float) $joinMult) ? ' is-on' : '' ?>" data-invf-amount="<?= (float) $qa ?>">$<?= (int) $qa ?></button>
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

        <?php if (count($allowedPayModes) > 1): ?>
        <div class="invf-modes">
            <?php if (in_array('wallet', $allowedPayModes, true)): ?>
            <label class="invf-mode">
                <input type="radio" name="pay_mode" value="wallet" <?= $payMode === 'wallet' ? 'checked' : '' ?>>
                <span>Deposit Wallet</span>
            </label>
            <?php endif; ?>
            <?php if (in_array('utr', $allowedPayModes, true)): ?>
            <label class="invf-mode">
                <input type="radio" name="pay_mode" value="utr" <?= $payMode === 'utr' ? 'checked' : '' ?>>
                <span>USDT / QR</span>
            </label>
            <?php endif; ?>
        </div>
        <?php else: ?>
            <input type="hidden" name="pay_mode" value="<?= e($allowedPayModes[0]) ?>">
        <?php endif; ?>

        <div class="invf-utr invf-card up-match-card" id="invfUtrBlock" <?= $payMode === 'wallet' ? 'hidden' : '' ?>>
            <?php user_panel_head('gold', 'USDT wallet', 'Scan and pay', 'wallet'); ?>
            <div class="up-panel-body">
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

            <input type="hidden" name="payment_method" value="<?= e($depositMode) ?>">
            <div class="up-form-grid">
                <div class="up-field full" id="invfUtrWrap">
                    <label for="utr_reference">USDT transaction hash</label>
                    <input type="text" id="utr_reference" name="utr_reference" maxlength="100" value="<?= e((string) ($_POST['utr_reference'] ?? '')) ?>" placeholder="Paste transaction hash">
                </div>
                <div class="up-field full" id="invfSlipWrap">
                    <label for="payment_slip">Payment screenshot</label>
                    <div class="invf-upbox" id="invfSlipBox">
                        <input
                            type="file"
                            id="payment_slip"
                            name="payment_slip"
                            class="invf-upbox-input"
                            accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf"
                        >
                        <div class="invf-upbox-idle" id="invfSlipIdle">
                            <span class="invf-upbox-ico" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 16V5"/><path d="M8 8.5 12 4.5 16 8.5"/><path d="M5 16.5V18a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-1.5"/></svg>
                            </span>
                            <strong>Tap to upload payment screenshot</strong>
                            <small>JPG, PNG, WebP or PDF · max 3MB</small>
                            <span class="invf-upbox-cta">Choose file</span>
                        </div>
                        <div class="invf-upbox-picked" id="invfSlipPicked" hidden>
                            <div class="invf-upbox-thumb">
                                <img src="" alt="Payment slip preview" id="invfSlipImg" hidden>
                                <div class="invf-upbox-pdf" id="invfSlipPdf" hidden>
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                                    <span>PDF</span>
                                </div>
                            </div>
                            <div class="invf-upbox-meta">
                                <strong id="invfSlipName">—</strong>
                                <small id="invfSlipSize"></small>
                            </div>
                            <div class="invf-upbox-actions">
                                <button type="button" class="invf-upbox-btn" id="invfSlipChange">Change</button>
                                <button type="button" class="invf-upbox-btn is-clear" id="invfSlipClear">Remove</button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="up-field full">
                    <label for="note">Note (optional)</label>
                    <input type="text" id="note" name="note" value="<?= e((string) ($_POST['note'] ?? '')) ?>" placeholder="Optional remark">
                </div>
            </div>
            </div>
        </div>

        <button type="submit" class="invf-submit"<?= ($payMode !== 'wallet' && !$depositReady) ? ' disabled' : '' ?>>
            Invest Now
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>
        </button>
    </form>

    <?php endif; ?>

    <section class="invf-terms up-match-card">
        <?php user_panel_head('coral', 'Plan', 'Basic Terms', 'news'); ?>
        <div class="up-panel-body">
        <ol>
            <li>Deduction 10% (Deduction Only Working Model).</li>
            <li>Trade Margin Capping → 2X.</li>
            <li>Working Income Capping → 2X.</li>
            <li>Bep20  USDT.</li>
            <li>Trade Margin Withdrawal → Every Saturday–Sunday.</li>
            <li>Working Withdrawal → Every Day.</li>
            <li>Withdrawal Multiple of 10$.</li>
            <li>One Time – One Salary.</li>
            <li>ROI to ROI (Level, Aff Downline &amp; Base Principal Amount).</li>
            <li>For salary, team business is counted 50%-50%.</li>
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
        if (!Number.isFinite(v) || v < mult) return false;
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
    let lastValid = mult;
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

    const utrBlock = document.getElementById('invfUtrBlock');
    document.querySelectorAll('input[name="pay_mode"]').forEach((r) => {
        r.addEventListener('change', () => {
            if (!utrBlock) return;
            utrBlock.hidden = document.querySelector('input[name="pay_mode"]:checked')?.value === 'wallet';
        });
    });
    const checked = document.querySelector('input[name="pay_mode"]:checked');
    if (utrBlock && checked) utrBlock.hidden = checked.value === 'wallet';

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
