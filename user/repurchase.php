<?php
$pageTitle = 'Plan Repurchase';
require_once __DIR__ . '/../includes/sniper_plan.php';
require_once __DIR__ . '/../includes/wallet.php';
require_once __DIR__ . '/includes/auth.php';
require_user();

$user = current_user($pdo);
if (!$user || ($user['status'] ?? '') === 'blocked') {
    unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_code']);
    header('Location: login.php');
    exit;
}

if (!sniper_plan_enabled()) {
    flash('error', 'Repurchase is not required for this plan.');
    header('Location: index.php');
    exit;
}

sniper_plan_ensure_schema($pdo);
$uid = (int) $user['id'];
$plan = sniper_plan_load($pdo, $uid);
$amount = sniper_plan_float('sniper_repurchase_amount', 20);
$days = sniper_plan_int('sniper_repurchase_days', 30);
$errors = [];

$payOptions = [];
$workKey = sniper_plan_working_wallet();
$tradeKey = sniper_plan_trade_wallet();
if (wallet_enabled($workKey)) {
    $payOptions[$workKey] = wallet_label($workKey);
}
if (wallet_enabled('topup')) {
    $payOptions['topup'] = wallet_label('topup');
}
if ($tradeKey !== '' && $tradeKey !== $workKey && wallet_enabled($tradeKey)) {
    $payOptions[$tradeKey] = wallet_label($tradeKey);
}

$payBalances = [];
foreach (array_keys($payOptions) as $walletKey) {
    $payBalances[$walletKey] = (float) wallet_balance($pdo, $uid, $walletKey);
}

$payWallet = (string) ($_POST['pay_wallet'] ?? '');
if (!isset($payOptions[$payWallet])) {
    $payWallet = '';
    foreach ($payOptions as $walletKey => $_label) {
        if (($payBalances[$walletKey] ?? 0) + 0.00001 >= $amount) {
            $payWallet = $walletKey;
            break;
        }
    }
    if ($payWallet === '') {
        $payWallet = (string) (array_key_first($payOptions) ?? $workKey);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Your session expired. Please reload and try again.';
    } elseif (!$payOptions) {
        $errors[] = 'No wallet is available for repurchase.';
    } else {
        $result = sniper_plan_do_repurchase($pdo, $uid, $payWallet);
        if ($result['ok']) {
            flash('success', 'Repurchase successful. Income window extended by ' . $days . ' days.');
            header('Location: repurchase.php');
            exit;
        }
        $errors[] = $result['error'] ?: 'Repurchase failed.';
    }
}

require_once __DIR__ . '/includes/header.php';

$paused = $plan && (int) ($plan['income_paused'] ?? 0) === 1;
$dueRaw = $plan ? trim((string) ($plan['repurchase_due_at'] ?? '')) : '';
$untilRaw = $plan ? trim((string) ($plan['repurchase_ok_until'] ?? '')) : '';
$formatDay = static function (string $value): string {
    if ($value === '' || $value === '—') {
        return '—';
    }
    $ts = strtotime($value);
    return $ts ? date('d M Y', $ts) : $value;
};
$daysLeft = null;
if ($dueRaw !== '') {
    $dueTs = strtotime($dueRaw . ' 23:59:59');
    if ($dueTs) {
        $daysLeft = (int) floor(($dueTs - time()) / 86400);
    }
}
$daysLeftLabel = '—';
if ($paused) {
    $daysLeftLabel = 'Paused';
} elseif ($daysLeft !== null) {
    if ($daysLeft > 1) {
        $daysLeftLabel = $daysLeft . ' days left';
    } elseif ($daysLeft === 1) {
        $daysLeftLabel = '1 day left';
    } elseif ($daysLeft === 0) {
        $daysLeftLabel = 'Due today';
    } else {
        $daysLeftLabel = 'Overdue';
    }
}

$booster = 'Base rate';
$rateLabel = '—';
$levelsOpen = 0;
$principal = 0.0;
if ($plan) {
    if (!empty($plan['team_booster_at'])) {
        $booster = 'Team booster';
    } elseif (!empty($plan['booster1_at'])) {
        $booster = 'Booster 1';
    }
    $rateLabel = rtrim(rtrim(number_format((float) ($plan['margin_rate'] ?? 0), 2, '.', ''), '0'), '.') . '%';
    $levelsOpen = (int) ($plan['levels_open'] ?? 0);
    $principal = (float) ($plan['principal_amount'] ?? 0);
}

$selectedBalance = (float) ($payBalances[$payWallet] ?? 0);
$canPay = $plan && $payOptions && $selectedBalance + 0.00001 >= $amount;
$amountText = strip_tags(currency($amount));
?>
<div class="rp">
    <div class="wm-top">
        <a href="index.php" class="wm-back" aria-label="Back to dashboard">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>Plan Repurchase</h1>
        <span class="wm-top-spacer" aria-hidden="true"></span>
    </div>

    <section class="rp-hero<?= $paused ? ' is-paused' : '' ?>">
        <div class="rp-hero-top">
            <span class="rp-hero-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3v3"/><path d="M12 18v3"/><path d="M4.2 7.2 6.3 9.3"/><path d="M17.7 14.7l2.1 2.1"/><path d="M3 12h3"/><path d="M18 12h3"/><path d="M4.2 16.8 6.3 14.7"/><path d="M17.7 9.3l2.1-2.1"/><circle cx="12" cy="12" r="3.2"/></svg>
            </span>
            <div class="rp-hero-copy">
                <small><?= $paused ? 'Income paused' : 'Keep income active' ?></small>
                <strong><?= currency($amount) ?></strong>
                <p>Pay every <?= (int) $days ?> days to keep sponsor, level, salary and trade income running.</p>
            </div>
        </div>
        <div class="rp-hero-meta">
            <span><?= e($paused ? 'Paused' : 'Active') ?></span>
            <span><?= e($daysLeftLabel) ?></span>
            <span><?= (int) $days ?>-day cycle</span>
        </div>
    </section>

    <?php foreach ($errors as $err): ?>
        <div class="up-alert up-alert-err"><?= e($err) ?></div>
    <?php endforeach; ?>

    <?php if (!$plan): ?>
        <section class="rp-card">
            <div class="rp-empty">
                <strong>No active plan</strong>
                <p>Invest first. Repurchase starts after your plan is active.</p>
                <a href="invest-fund.php" class="up-btn up-btn-primary">Invest Fund</a>
            </div>
        </section>
    <?php else: ?>
        <div class="rp-stats">
            <article class="rp-stat is-status<?= $paused ? ' is-paused' : '' ?>">
                <span>Status</span>
                <strong><?= $paused ? 'Paused' : 'Active' ?></strong>
                <small><?= $paused ? 'Income stopped' : 'Income running' ?></small>
            </article>
            <article class="rp-stat is-amount">
                <span>Amount</span>
                <strong><?= currency($amount) ?></strong>
                <small>Every <?= (int) $days ?> days</small>
            </article>
            <article class="rp-stat is-due">
                <span>Next due</span>
                <strong><?= e($formatDay($dueRaw)) ?></strong>
                <small><?= e($daysLeftLabel) ?></small>
            </article>
            <article class="rp-stat is-valid">
                <span>Valid until</span>
                <strong><?= e($formatDay($untilRaw)) ?></strong>
                <small>Income window</small>
            </article>
        </div>

        <section class="rp-card rp-snap up-match-card<?= $paused ? ' is-paused' : '' ?>">
            <?php user_panel_head($paused ? 'coral' : 'gold', 'Plan', 'Plan snapshot', 'levels'); ?>
            <div class="up-panel-body">
                <div class="rp-plan">
                    <div class="is-principal">
                        <span class="rp-plan-ico" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
                        </span>
                        <div>
                            <small>Principal</small>
                            <b><?= currency($principal) ?></b>
                        </div>
                    </div>
                    <div class="is-rate">
                        <span class="rp-plan-ico" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3v18"/><path d="M7 8h7.5a2.5 2.5 0 010 5H9a2.5 2.5 0 000 5h8"/></svg>
                        </span>
                        <div>
                            <small>Daily rate</small>
                            <b><?= e($rateLabel) ?></b>
                        </div>
                    </div>
                    <div class="is-booster">
                        <span class="rp-plan-ico" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M13 2L4 14h7l-1 8 10-14h-7l0-6z"/></svg>
                        </span>
                        <div>
                            <small>Booster</small>
                            <b><?= e($booster) ?></b>
                        </div>
                    </div>
                    <div class="is-levels">
                        <span class="rp-plan-ico" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19h16"/><path d="M7 15V9"/><path d="M12 15V5"/><path d="M17 15v-3"/></svg>
                        </span>
                        <div>
                            <small>Levels open</small>
                            <b><?= $levelsOpen ?></b>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="rp-card">
            <div class="rp-card-head">
                <h2>Pay from wallet</h2>
                <small>Selected wallet is charged <?= e($amountText) ?></small>
            </div>

            <?php if (!$payOptions): ?>
                <div class="up-alert up-alert-err">No wallet is available for repurchase.</div>
            <?php else: ?>
            <form method="post" class="rp-form" id="rpForm">
                <?= csrf_field() ?>
                <div class="rp-wallets" role="radiogroup" aria-label="Pay from wallet">
                    <?php foreach ($payOptions as $key => $label):
                        $bal = (float) ($payBalances[$key] ?? 0);
                        $low = $bal + 0.00001 < $amount;
                        $on = $payWallet === $key;
                    ?>
                    <label class="rp-wallet<?= $on ? ' is-on' : '' ?><?= $low ? ' is-low' : '' ?>">
                        <input type="radio" name="pay_wallet" value="<?= e($key) ?>" data-balance="<?= e(number_format($bal, 2, '.', '')) ?>" <?= $on ? 'checked' : '' ?>>
                        <span class="rp-wallet-ico" aria-hidden="true">
                            <?php if ($key === $tradeKey): ?>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19V5"/><path d="M4 19h16"/><path d="M8 15l3-4 3 2 4-6"/></svg>
                            <?php elseif ($key === 'topup'): ?>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 5v14"/><path d="M5 12h14"/></svg>
                            <?php else: ?>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
                            <?php endif; ?>
                        </span>
                        <span class="rp-wallet-copy">
                            <strong><?= e($label) ?></strong>
                            <small><?= $low ? 'Balance is below ' . e($amountText) : 'Ready to pay' ?></small>
                        </span>
                        <b><?= currency($bal) ?></b>
                    </label>
                    <?php endforeach; ?>
                </div>
                <p class="rp-pay-note" id="rpPayNote"><?= $canPay ? 'Payment extends income for another ' . (int) $days . ' days.' : 'Choose a wallet with at least ' . e($amountText) . '.' ?></p>
                <button type="submit" class="rp-pay" id="rpPayBtn" <?= $canPay ? '' : 'disabled' ?>>Pay <?= currency($amount) ?></button>
            </form>
            <?php endif; ?>
        </section>

        <section class="rp-card">
            <div class="rp-card-head">
                <h2>What stays active</h2>
                <small>After a successful repurchase</small>
            </div>
            <div class="rp-keep">
                <span>Sponsor income</span>
                <span>Level income</span>
                <span>Salary</span>
                <span>Trade margin</span>
            </div>
        </section>
    <?php endif; ?>
</div>
<?php if ($plan && $payOptions): ?>
<script>
(function () {
    var amount = <?= json_encode(round($amount, 2)) ?>;
    var days = <?= (int) $days ?>;
    var note = document.getElementById('rpPayNote');
    var btn = document.getElementById('rpPayBtn');
    var form = document.getElementById('rpForm');
    if (!form || !btn || !note) return;
    function sync() {
        var picked = form.querySelector('input[name="pay_wallet"]:checked');
        form.querySelectorAll('.rp-wallet').forEach(function (el) {
            el.classList.toggle('is-on', el.contains(picked));
        });
        var bal = picked ? parseFloat(picked.getAttribute('data-balance') || '0') : 0;
        var ok = bal + 0.00001 >= amount;
        btn.disabled = !ok;
        note.textContent = ok
            ? ('Payment extends income for another ' + days + ' days.')
            : 'Choose a wallet with enough balance.';
    }
    form.addEventListener('change', sync);
    sync();
})();
</script>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
