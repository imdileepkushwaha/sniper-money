<?php
$pageTitle = 'Withdrawal Fund';
require_once __DIR__ . '/../includes/withdrawal.php';
require_once __DIR__ . '/../includes/kyc.php';

require_once __DIR__ . '/includes/auth.php';
require_user();
feature_guard_user_page('withdrawal-fund');

$user = current_user($pdo);
if (!$user || ($user['status'] ?? '') === 'blocked') {
    unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_code']);
    header('Location: login.php');
    exit;
}

$uid = (int) $user['id'];
$errors = [];
$sniperOn = function_exists('sniper_plan_enabled') && sniper_plan_enabled();
if ($sniperOn) {
    sniper_plan_ensure_schema($pdo);
}
$workingKey = $sniperOn ? sniper_plan_working_wallet() : 'income';
$tradeKey = $sniperOn ? sniper_plan_trade_wallet() : '';
$walletChoices = [];
if (wallet_enabled($workingKey)) {
    $walletChoices[$workingKey] = 'Income Wallet';
}
if ($tradeKey !== '' && $tradeKey !== $workingKey && wallet_enabled($tradeKey)) {
    $walletChoices[$tradeKey] = wallet_label($tradeKey);
}
if (!$walletChoices) {
    flash('error', 'No wallet is available for withdrawal.');
    header('Location: wallet.php');
    exit;
}
$defaultWallet = (string) array_key_first($walletChoices);
if ($sniperOn && count($walletChoices) > 1 && !sniper_plan_withdraw_day_ok($defaultWallet)) {
    foreach (array_keys($walletChoices) as $choiceKey) {
        if (sniper_plan_withdraw_day_ok((string) $choiceKey)) {
            $defaultWallet = (string) $choiceKey;
            break;
        }
    }
}
$selectedWallet = (string) ($_POST['wallet_type'] ?? $_GET['wallet'] ?? $defaultWallet);
if (!isset($walletChoices[$selectedWallet])) {
    $selectedWallet = $defaultWallet;
}

$minAmt = wd_min_amount();
$maxAmt = wd_max_amount();
$wallet = (float) wallet_balance($pdo, $uid, $selectedWallet);
$pendingSum = wd_pending_sum($pdo, $uid, $selectedWallet);
$available = wd_available_balance($pdo, $user, $selectedWallet);
$withdrawMult = $sniperOn ? sniper_plan_withdraw_multiple() : 0.0;
$withdrawMax = $available;
if ($maxAmt > 0) {
    $withdrawMax = min($available, $maxAmt);
}
$maxPayable = $withdrawMax;
if ($withdrawMult > 0) {
    $maxPayable = floor(($withdrawMax + 0.00001) / $withdrawMult) * $withdrawMult;
}
$choiceBalances = [];
foreach (array_keys($walletChoices) as $choiceKey) {
    $choiceBalances[$choiceKey] = (float) wallet_balance($pdo, $uid, $choiceKey);
}
$lastPayout = wd_last_usdt_payout($pdo, $uid);
$feePct = wd_fee_percent($selectedWallet);
$sampleBreak = wd_calc_breakdown($pdo, max($minAmt, 1000), $selectedWallet);
$kycGate = wd_kyc_gate_check($pdo, $uid);
$kycBlocked = !$kycGate['ok'];
$dayOk = !$sniperOn || sniper_plan_withdraw_day_ok($selectedWallet);

$allowedMethods = array_keys(wd_usdt_networks());
$form = [
    'amount' => $_POST['amount'] ?? '',
    'payment_method' => 'BEP20',
    'account_details' => wd_normalize_usdt_address((string) ($_POST['wallet_address'] ?? '')),
    'address_scanned' => (string) ($_POST['address_scanned'] ?? '') === '1',
    'wallet_type' => $selectedWallet,
];
if (!$form['address_scanned'] || wd_usdt_address_error('BEP20', $form['account_details']) !== '') {
    $form['account_details'] = '';
    $form['address_scanned'] = false;
}
if (!in_array($form['payment_method'], $allowedMethods, true)) {
    $form['payment_method'] = 'BEP20';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Your session expired. Please reload the page and try again.';
    } elseif (!wd_assert_enabled()) {
        $errors[] = 'Withdrawals are disabled for this client.';
    } elseif ($kycBlocked) {
        $errors[] = $kycGate['message'];
    } else {
        $amount = function_exists('app_parse_money') ? app_parse_money($_POST['amount'] ?? 0) : (float) ($_POST['amount'] ?? 0);
        $method = 'BEP20';
        $details = wd_normalize_usdt_address((string) ($_POST['wallet_address'] ?? ''));
        $form['payment_method'] = $method !== '' ? $method : $form['payment_method'];
        $form['account_details'] = $details;
        $selectedWallet = (string) ($_POST['wallet_type'] ?? $workingKey);
        if (!isset($walletChoices[$selectedWallet])) {
            $selectedWallet = $workingKey;
        }
        $form['wallet_type'] = $selectedWallet;
        $feePct = wd_fee_percent($selectedWallet);
        $dayOk = !$sniperOn || sniper_plan_withdraw_day_ok($selectedWallet);

        // Refresh balances under lock-ish re-read
        $user = current_user($pdo, true) ?? $user;
        $available = wd_available_balance($pdo, $user, $selectedWallet);
        $wallet = (float) wallet_balance($pdo, $uid, $selectedWallet);
        $pendingSum = wd_pending_sum($pdo, $uid, $selectedWallet);
        $withdrawMax = $available;
        if ($maxAmt > 0) {
            $withdrawMax = min($available, $maxAmt);
        }
        $maxPayable = $withdrawMax;
        if ($withdrawMult > 0) {
            $maxPayable = floor(($withdrawMax + 0.00001) / $withdrawMult) * $withdrawMult;
        }
        foreach (array_keys($walletChoices) as $choiceKey) {
            $choiceBalances[$choiceKey] = (float) wallet_balance($pdo, $uid, $choiceKey);
        }

        if (!$dayOk) {
            $errors[] = 'Withdrawal requests can be submitted only on ' . sniper_plan_withdraw_days_label($selectedWallet) . '.';
        }
        if ($amount <= 0) {
            $errors[] = 'Enter a valid withdrawal amount.';
        } elseif ($amount < $minAmt) {
            $errors[] = 'Minimum withdrawal is ' . strip_tags(currency($minAmt)) . '.';
        } elseif ($withdrawMult > 0) {
            $amtCents = (int) round($amount * 100);
            $multCents = (int) round($withdrawMult * 100);
            if ($multCents > 0 && $amtCents % $multCents !== 0) {
                $errors[] = 'Withdrawal amount must be a multiple of ' . strip_tags(currency($withdrawMult)) . '.';
            }
        }
        if (!$errors && $maxAmt > 0 && $amount > $maxAmt + 0.00001) {
            $errors[] = 'Maximum withdrawal per request is ' . strip_tags(currency($maxAmt)) . '.';
        }
        if (!$errors && $amount > $available + 0.00001) {
            $errors[] = 'Amount exceeds available balance (wallet minus pending requests).';
        }
        $addressScanned = (string) ($_POST['address_scanned'] ?? '') === '1';
        if (!$addressScanned) {
            $errors[] = 'Scan your receiving wallet QR before submitting.';
        }
        $addressError = wd_usdt_address_error($method, $details);
        if ($addressError !== '') {
            $errors[] = $addressError;
        }

        if (!$errors) {
            // Re-check KYC gate at submit time
            $kycGate = wd_kyc_gate_check($pdo, $uid);
            if (!$kycGate['ok']) {
                $errors[] = $kycGate['message'];
            }
        }

        if (!$errors) {
            wd_ensure_columns($pdo);
            if ($sniperOn) {
                sniper_plan_ensure_schema($pdo);
            }
            $break = wd_calc_breakdown($pdo, $amount, $selectedWallet);
            $pdo->beginTransaction();
            $lockStmt = $pdo->prepare('SELECT * FROM members WHERE id = ? FOR UPDATE');
            $lockStmt->execute([$uid]);
            $lockedUser = $lockStmt->fetch() ?: $user;
            if ($amount > wd_available_balance($pdo, $lockedUser, $selectedWallet) + 0.00001) {
                $pdo->rollBack();
                $errors[] = 'Amount exceeds available balance (wallet minus pending requests).';
            }
        }

        if (!$errors) {
            $pdo->prepare('INSERT INTO withdrawals (member_id, wallet_type, amount, tds_amount, fee_amount, other_deduction, net_amount, payment_method, account_details, status) VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute([
                    $uid,
                    $selectedWallet,
                    $break['gross'],
                    $break['tds_amount'],
                    $break['fee_amount'],
                    $break['other_deduction'],
                    $break['net_amount'],
                    wd_usdt_method_label($method),
                    $details,
                    'pending',
                ]);
            $pdo->commit();
            flash('success', 'Withdrawal request submitted. Net USDT after deductions: ' . strip_tags(currency($break['net_amount'])) . '. Waiting for admin approval.');
            header('Location: withdrawal-report.php');
            exit;
        }

        $form = [
            'amount' => (string) ($_POST['amount'] ?? ''),
            'payment_method' => 'BEP20',
            'account_details' => $details,
            'address_scanned' => ((string) ($_POST['address_scanned'] ?? '') === '1') && wd_usdt_address_error('BEP20', $details) === '',
            'wallet_type' => $selectedWallet,
        ];
        if (!$form['address_scanned']) {
            $form['account_details'] = '';
        }
    }
}

$formLocked = $kycBlocked || !$dayOk || $maxPayable + 0.00001 < $minAmt;
$feeLabel = rtrim(rtrim(number_format((float) $feePct, 2, '.', ''), '0'), '.');
$sym = currency_symbol();

require_once __DIR__ . '/includes/header.php';
?>
<div class="wdf">
    <div class="wm-top">
        <a href="wallet.php" class="wm-back" aria-label="Back to wallets">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>Withdrawal Fund</h1>
        <a href="withdrawal-report.php" class="wd-top-link">Report</a>
    </div>

    <section class="wdf-hero">
        <div class="wdf-hero-top">
            <span class="wdf-hero-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
            </span>
            <div class="wdf-hero-copy">
                <small>Available to withdraw</small>
                <strong><?= currency($available) ?></strong>
                <p><?= e($walletChoices[$selectedWallet] ?? 'Wallet') ?> · <?= e($sniperOn ? sniper_plan_withdraw_days_label($selectedWallet) : 'Every day') ?>, <?= e($feeLabel) ?>% fee</p>
            </div>
        </div>
        <div class="wdf-hero-meta">
            <span>Min <?= currency($minAmt) ?></span>
            <?php if ($withdrawMult > 0): ?><span>Multiple of <?= currency($withdrawMult) ?></span><?php endif; ?>
            <span>Max <?= currency($maxPayable) ?></span>
        </div>
    </section>

    <div class="wdf-stats">
        <article class="wdf-stat is-wallet">
            <span><?= e($walletChoices[$selectedWallet] ?? 'Wallet') ?></span>
            <strong><?= currency($wallet) ?></strong>
            <small>Wallet balance</small>
        </article>
        <article class="wdf-stat is-pending">
            <span>Pending</span>
            <strong><?= currency($pendingSum) ?></strong>
            <small>Open requests</small>
        </article>
        <article class="wdf-stat is-available">
            <span>Available</span>
            <strong><?= currency($available) ?></strong>
            <small>After pending</small>
        </article>
        <article class="wdf-stat is-min">
            <span>Minimum</span>
            <strong><?= currency($minAmt) ?></strong>
            <small><?= $withdrawMult > 0 ? 'Multiple of ' . strip_tags(currency($withdrawMult)) : 'Per request' ?></small>
        </article>
    </div>

    <?php foreach ($errors as $err): ?>
        <div class="up-alert up-alert-err"><?= e($err) ?></div>
    <?php endforeach; ?>

    <?php if ($kycBlocked): ?>
        <div class="up-alert up-alert-err">
            <?= e($kycGate['message']) ?>
            <div class="wdf-alert-action">
                <a href="kyc-pan.php" class="up-btn up-btn-outline">Go to KYC</a>
            </div>
        </div>
    <?php endif; ?>

    <div class="up-alert up-alert-info">Withdrawal will be received within 24 hours after you submit the request.</div>

    <?php if (!$dayOk): ?>
        <div class="up-alert up-alert-err">
            Withdrawal requests can be submitted only on <?= e(sniper_plan_withdraw_days_label($selectedWallet)) ?>.
        </div>
    <?php elseif ($maxPayable + 0.00001 < $minAmt): ?>
        <div class="up-alert up-alert-info">Available balance is below the minimum withdrawal of <?= currency($minAmt) ?>.</div>
    <?php endif; ?>

    <section class="wdf-card up-match-card">
        <?php user_panel_head('gold', 'Payout', 'Withdrawal request', 'wallet'); ?>
        <div class="up-panel-body">
            <form method="post" class="wdf-form" autocomplete="off" id="wdForm"<?= $kycBlocked ? ' onsubmit="return false;"' : '' ?>>
                <?= csrf_field() ?>
                <input type="hidden" name="wallet_type" value="<?= e($selectedWallet) ?>">

                <?php if (count($walletChoices) > 1): ?>
                <div class="wdf-field">
                    <span class="wdf-label">Pay from wallet</span>
                    <div class="wdf-wallets">
                        <?php foreach ($walletChoices as $wKey => $wLabel):
                            $on = $selectedWallet === $wKey;
                            $bal = (float) ($choiceBalances[$wKey] ?? 0);
                        ?>
                        <a class="wdf-wallet<?= $on ? ' is-on' : '' ?>" href="withdrawal-fund.php?wallet=<?= e(rawurlencode($wKey)) ?>">
                            <span class="wdf-wallet-ico" aria-hidden="true">
                                <?php if ($wKey === $tradeKey): ?>
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19V5"/><path d="M4 19h16"/><path d="M8 15l3-4 3 2 4-6"/></svg>
                                <?php else: ?>
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
                                <?php endif; ?>
                            </span>
                            <span class="wdf-wallet-copy">
                                <strong><?= e($wLabel) ?></strong>
                                <small><?= e($sniperOn ? sniper_plan_withdraw_days_label((string) $wKey) : 'Every day') ?>, <?= e(sniper_plan_withdraw_fee_label((string) $wKey)) ?>% fee</small>
                            </span>
                            <b><?= currency($bal) ?></b>
                        </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <div class="wdf-field">
                    <label class="wdf-label" for="amount">
                        <span>Amount</span>
                        <small>Max <?= currency($maxPayable) ?><?= $withdrawMult > 0 ? ' · multiple of ' . strip_tags(currency($withdrawMult)) : '' ?></small>
                    </label>
                    <div class="wdf-amount">
                        <span aria-hidden="true"><?= e($sym) ?></span>
                        <input type="number" step="0.01" min="<?= e((string) $minAmt) ?>" max="<?= e((string) $maxPayable) ?>"
                               id="amount" name="amount" value="<?= e($form['amount']) ?>"
                               placeholder="0.00" required <?= $formLocked ? 'disabled' : '' ?>>
                        <button type="button" id="wdMaxBtn" <?= $formLocked ? 'disabled' : '' ?>>MAX</button>
                    </div>
                </div>

                <div class="wdf-field">
                    <span class="wdf-label">USDT network</span>
                    <div class="wdf-methods" role="radiogroup" aria-label="USDT network">
                        <label class="wdf-method is-on">
                            <input type="radio" name="payment_method" value="BEP20" checked
                                   <?= $formLocked ? 'disabled' : '' ?> required>
                            <span class="wdf-method-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3l8 4.5v9L12 21l-8-4.5v-9L12 3z"/></svg></span>
                            <span>BEP20</span>
                        </label>
                    </div>
                </div>

                <div class="wdf-field">
                    <label class="wdf-label" for="wallet_address">
                        <span>Receiving USDT address</span>
                        <small>Scan QR</small>
                    </label>
                    <input type="hidden" name="address_scanned" id="wdScanned" value="<?= !empty($form['address_scanned']) ? '1' : '0' ?>">
                    <div class="wdf-scan" id="wdScanBox">
                        <button type="button" class="wdf-scan-btn" id="wdScanBtn" <?= $formLocked ? 'disabled' : '' ?>>Scan receiving QR</button>
                        <label class="wdf-scan-file">
                            <input type="file" id="wdScanFile" accept="image/*" <?= $formLocked ? 'disabled' : '' ?>>
                            <span>Scan QR image</span>
                        </label>
                    </div>
                    <div class="wdf-addr-row">
                        <input class="wdf-address" type="text" id="wallet_address" name="wallet_address"
                               value="<?= e($form['account_details']) ?>"
                               placeholder="Scan your receiving wallet QR"
                               autocomplete="off" spellcheck="false" readonly required <?= $formLocked ? 'disabled' : '' ?>>
                        <button type="button" class="wdf-copy" id="wdCopyBtn" data-copy="#wallet_address" <?= $form['account_details'] === '' ? 'disabled' : '' ?>><span>Copy</span></button>
                    </div>
                    <small class="wdf-hint" id="wdAddrHint"><?= !empty($form['address_scanned']) ? 'Receiving address scanned. Copy it if you want to check it.' : 'Scan your BEP20 receiving wallet QR. Typing the address is not allowed.' ?></small>
                    <?php if ($lastPayout && !empty($lastPayout['address'])): ?>
                        <div class="wdf-last">
                            <small>Last used address</small>
                            <strong><?= e((string) $lastPayout['address']) ?></strong>
                            <button type="button" class="wdf-copy" data-copy-text="<?= e((string) $lastPayout['address']) ?>"><span>Copy</span></button>
                        </div>
                    <?php endif; ?>
                    <div class="wdf-scan-stage" id="wdScanStage" hidden>
                        <video id="wdScanVideo" playsinline muted></video>
                        <canvas id="wdScanCanvas" hidden></canvas>
                        <button type="button" class="wdf-scan-close" id="wdScanClose">Close scanner</button>
                    </div>
                </div>

                <div class="wdf-break" id="wdBreak">
                    <div><span>Gross request</span><strong id="wdGross">—</strong></div>
                    <div><span>Admin charges (<?= e($feeLabel) ?>%)</span><strong id="wdFee">—</strong></div>
                    <div><span>Other deductions</span><strong id="wdOther">—</strong></div>
                    <div class="is-net"><span>You receive</span><strong id="wdNet">—</strong></div>
                    <p><?= e($walletChoices[$selectedWallet] ?? 'Wallet') ?> deducts the gross amount on approval. Net USDT is sent to your wallet address.</p>
                </div>

                <div class="wdf-actions">
                    <a href="withdrawal-report.php">Cancel</a>
                    <button type="submit" <?= $formLocked ? 'disabled data-locked="1"' : (empty($form['address_scanned']) ? 'disabled' : '') ?>>Submit request</button>
                </div>
            </form>
        </div>
    </section>

    <section class="wdf-card up-match-card">
        <?php user_panel_head('blue', 'Process', 'How it works', 'clock'); ?>
        <div class="up-panel-body">
            <ol class="wdf-steps">
                <li><b>1</b><div><strong>Submit request</strong><small>Enter amount, then scan your receiving USDT QR</small></div></li>
                <li><b>2</b><div><strong>Pending review</strong><small>Request waits for admin approval</small></div></li>
                <li><b>3</b><div><strong>Admin approves</strong><small>Selected wallet is deducted on approval</small></div></li>
                <li><b>4</b><div><strong>USDT sent</strong><small>Net amount is received within 24 hours of the request</small></div></li>
            </ol>
        </div>
    </section>

    <section class="wdf-card up-match-card">
        <?php user_panel_head('coral', 'Helpful', 'Tips', 'news'); ?>
        <div class="up-panel-body">
            <div class="wdf-tips">
                <div><strong>Within 24 hours</strong><small>Withdrawal is received within 24 hours after the request is submitted</small></div>
                <div><strong>Pending locks balance</strong><small>Open requests reduce the available amount</small></div>
                <div><strong>Use BEP20</strong><small>Send and receive only on the BEP20 network</small></div>
                <div><strong>Track every request</strong><small>Tx hash appears in Withdrawal Report after payout</small></div>
            </div>
            <a href="withdrawal-report.php" class="wdf-kyc">
                <span><strong>Withdrawal report</strong><small>Check address, status, and transaction hash</small></span>
                <b aria-hidden="true">→</b>
            </a>
        </div>
    </section>
</div>
<script>
(function () {
    var maxBtn = document.getElementById('wdMaxBtn');
    var amount = document.getElementById('amount');
    var feePct = <?= json_encode($feePct) ?>;
    var otherPct = <?= json_encode((float) ($sampleBreak['other_percent'] ?? 0)) ?>;
    var otherFixed = <?= json_encode((float) ($sampleBreak['other_fixed'] ?? 0)) ?>;
    var sym = <?= json_encode($sym) ?>;

    function fmt(n) {
        return sym + (Math.max(0, n)).toFixed(2);
    }
    function refreshBreak() {
        var g = parseFloat(amount && amount.value ? amount.value : '0') || 0;
        var fee = Math.round(g * feePct * 100) / 10000;
        fee = Math.round(fee * 100) / 100;
        var other = Math.round((g * otherPct / 100 + otherFixed) * 100) / 100;
        var net = Math.round((g - fee - other) * 100) / 100;
        var el = function (id) { return document.getElementById(id); };
        if (el('wdGross')) el('wdGross').textContent = fmt(g);
        if (el('wdFee')) el('wdFee').textContent = fmt(fee);
        if (el('wdOther')) el('wdOther').textContent = fmt(other);
        if (el('wdNet')) el('wdNet').textContent = fmt(Math.max(0, net));
    }

    if (maxBtn && amount && !amount.disabled) {
        maxBtn.addEventListener('click', function () {
            amount.value = amount.getAttribute('max') || '';
            amount.focus();
            refreshBreak();
        });
    }
    if (amount) {
        amount.addEventListener('input', refreshBreak);
        refreshBreak();
    }
    var address = document.getElementById('wallet_address');
    if (address && !address.disabled) {
        address.placeholder = 'Scan your receiving wallet QR';
    }
})();
</script>
<script src="../assets/js/jsQR.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/jsQR.js') ?>"></script>
<script src="../assets/js/usdt-receive-scan.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/usdt-receive-scan.js') ?>"></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
