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
$workingKey = $sniperOn ? sniper_plan_working_wallet() : 'income';
$tradeKey = $sniperOn ? sniper_plan_trade_wallet() : '';
$walletChoices = [];
if (wallet_enabled($workingKey)) {
    $walletChoices[$workingKey] = $sniperOn ? 'Working Wallet' : 'Income Wallet';
}
if ($sniperOn && $tradeKey !== '' && $tradeKey !== $workingKey && wallet_enabled($tradeKey)) {
    $walletChoices[$tradeKey] = 'Trade Margin Wallet';
}
if (!$walletChoices) {
    flash('error', 'No wallet is available for withdrawal.');
    header('Location: wallet.php');
    exit;
}
$defaultWallet = (string) array_key_first($walletChoices);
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
$tdsPct = wd_tds_percent();
$feePct = wd_fee_percent($selectedWallet);
$sampleBreak = wd_calc_breakdown($pdo, max($minAmt, 1000), $selectedWallet);
$kycGate = wd_kyc_gate_check($pdo, $uid);
$kycBlocked = !$kycGate['ok'];
$dayOk = !$sniperOn || sniper_plan_withdraw_day_ok($selectedWallet);

$allowedMethods = array_keys(wd_usdt_networks());
$form = [
    'amount' => $_POST['amount'] ?? '',
    'payment_method' => wd_normalize_usdt_network((string) ($_POST['payment_method'] ?? ($lastPayout['network'] ?? 'TRC20'))),
    'account_details' => wd_normalize_usdt_address((string) ($_POST['wallet_address'] ?? ($lastPayout['address'] ?? ''))),
    'wallet_type' => $selectedWallet,
];
if (!in_array($form['payment_method'], $allowedMethods, true)) {
    $form['payment_method'] = 'TRC20';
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
        $method = wd_normalize_usdt_network((string) ($_POST['payment_method'] ?? ''));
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
            $errors[] = $selectedWallet === $tradeKey
                ? 'Trade Margin Wallet can be withdrawn only on Saturday and Sunday.'
                : 'This wallet cannot be withdrawn today.';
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
            'payment_method' => $method !== '' ? $method : 'TRC20',
            'account_details' => $details,
            'wallet_type' => $selectedWallet,
        ];
    }
}

$formLocked = $kycBlocked || !$dayOk || $maxPayable + 0.00001 < $minAmt;
$feeLabel = rtrim(rtrim(number_format((float) $feePct, 2, '.', ''), '0'), '.');
$workingFeeLabel = $sniperOn
    ? rtrim(rtrim(number_format((float) sniper_plan_withdraw_fee_percent($workingKey), 2, '.', ''), '0'), '.')
    : '0';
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
                <p><?= e($walletChoices[$selectedWallet] ?? 'Wallet') ?> · <?= $selectedWallet === $tradeKey ? 'Sat–Sun, no fee' : ('Every day, ' . e($feeLabel) . '% fee') ?></p>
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

    <?php if (!$dayOk): ?>
        <div class="up-alert up-alert-err">
            <?= $selectedWallet === $tradeKey
                ? 'Trade Margin withdraw is open Saturday–Sunday only.'
                : 'This wallet cannot be withdrawn today.' ?>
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
                                <small><?= $wKey === $tradeKey ? 'Sat–Sun, no fee' : ('Every day, ' . e($workingFeeLabel) . '% fee') ?></small>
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
                        <?php
                        $methods = [
                            'TRC20' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="8"/><path d="M8 12h8M12 8v8"/></svg>',
                            'BEP20' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3l8 4.5v9L12 21l-8-4.5v-9L12 3z"/></svg>',
                            'ERC20' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3l7 9-7 9-7-9 7-9z"/></svg>',
                        ];
                        foreach ($methods as $opt => $ico):
                            $checked = $form['payment_method'] === $opt;
                        ?>
                            <label class="wdf-method<?= $checked ? ' is-on' : '' ?>">
                                <input type="radio" name="payment_method" value="<?= e($opt) ?>"
                                       <?= $checked ? 'checked' : '' ?>
                                       <?= $formLocked ? 'disabled' : '' ?> required>
                                <span class="wdf-method-ico" aria-hidden="true"><?= $ico ?></span>
                                <span><?= e($opt) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="wdf-field">
                    <label class="wdf-label" for="wallet_address">
                        <span>USDT wallet address</span>
                        <?php if ($lastPayout): ?><small>Last used address</small><?php endif; ?>
                    </label>
                    <input class="wdf-address" type="text" id="wallet_address" name="wallet_address"
                           value="<?= e($form['account_details']) ?>"
                           placeholder="<?= $form['payment_method'] === 'TRC20' ? 'T…' : '0x…' ?>"
                           autocomplete="off" spellcheck="false" required <?= $formLocked ? 'disabled' : '' ?>>
                    <small class="wdf-hint" id="wdAddrHint"><?= $form['payment_method'] === 'TRC20' ? 'TRC20 address starts with T.' : 'BEP20 and ERC20 addresses start with 0x.' ?></small>
                </div>

                <div class="wdf-break" id="wdBreak">
                    <div><span>Gross request</span><strong id="wdGross">—</strong></div>
                    <div><span>TDS (<?= e(rtrim(rtrim(number_format($tdsPct, 2, '.', ''), '0'), '.')) ?>%)</span><strong id="wdTds">—</strong></div>
                    <div><span>Admin charges (<?= e($feeLabel) ?>%)</span><strong id="wdFee">—</strong></div>
                    <div><span>Other deductions</span><strong id="wdOther">—</strong></div>
                    <div class="is-net"><span>You receive</span><strong id="wdNet">—</strong></div>
                    <p><?= e($walletChoices[$selectedWallet] ?? 'Wallet') ?> deducts the gross amount on approval. Net USDT is sent to your wallet address.</p>
                </div>

                <div class="wdf-actions">
                    <a href="withdrawal-report.php">Cancel</a>
                    <button type="submit" <?= ($formLocked) ? 'disabled' : '' ?>>Submit request</button>
                </div>
            </form>
        </div>
    </section>

    <section class="wdf-card up-match-card">
        <?php user_panel_head('blue', 'Process', 'How it works', 'clock'); ?>
        <div class="up-panel-body">
            <ol class="wdf-steps">
                <li><b>1</b><div><strong>Submit request</strong><small>Enter amount, network, and USDT address</small></div></li>
                <li><b>2</b><div><strong>Pending review</strong><small>Request waits for admin approval</small></div></li>
                <li><b>3</b><div><strong>Admin approves</strong><small>Selected wallet is deducted on approval</small></div></li>
                <li><b>4</b><div><strong>USDT sent</strong><small>Net amount is transferred to your wallet</small></div></li>
            </ol>
        </div>
    </section>

    <section class="wdf-card up-match-card">
        <?php user_panel_head('coral', 'Helpful', 'Tips', 'news'); ?>
        <div class="up-panel-body">
            <div class="wdf-tips">
                <div><strong>Pending locks balance</strong><small>Open requests reduce the available amount</small></div>
                <div><strong>Match the network</strong><small>TRC20, BEP20, and ERC20 addresses are different</small></div>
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
    var tdsPct = <?= json_encode($tdsPct) ?>;
    var feePct = <?= json_encode($feePct) ?>;
    var otherPct = <?= json_encode((float) ($sampleBreak['other_percent'] ?? 0)) ?>;
    var otherFixed = <?= json_encode((float) ($sampleBreak['other_fixed'] ?? 0)) ?>;
    var sym = <?= json_encode($sym) ?>;

    function fmt(n) {
        return sym + (Math.max(0, n)).toFixed(2);
    }
    function refreshBreak() {
        var g = parseFloat(amount && amount.value ? amount.value : '0') || 0;
        var tds = Math.round(g * tdsPct * 100) / 10000;
        tds = Math.round(tds * 100) / 100;
        var fee = Math.round(g * feePct * 100) / 10000;
        fee = Math.round(fee * 100) / 100;
        var other = Math.round((g * otherPct / 100 + otherFixed) * 100) / 100;
        var net = Math.round((g - tds - fee - other) * 100) / 100;
        var el = function (id) { return document.getElementById(id); };
        if (el('wdGross')) el('wdGross').textContent = fmt(g);
        if (el('wdTds')) el('wdTds').textContent = fmt(tds);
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
    var hint = document.getElementById('wdAddrHint');
    function syncNetwork(network) {
        if (address && !address.disabled) {
            address.placeholder = network === 'TRC20' ? 'T…' : '0x…';
        }
        if (hint) {
            hint.textContent = network === 'TRC20'
                ? 'TRC20 address starts with T.'
                : 'BEP20 and ERC20 addresses start with 0x.';
        }
    }
    document.querySelectorAll('.wdf-method input[type="radio"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            document.querySelectorAll('.wdf-method').forEach(function (el) {
                el.classList.toggle('is-on', el.querySelector('input') === radio && radio.checked);
            });
            syncNetwork(radio.value);
        });
    });
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
