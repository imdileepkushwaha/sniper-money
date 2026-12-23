<?php
$pageTitle = 'Wallet Transfer';
require_once __DIR__ . '/../includes/wallet.php';
require_once __DIR__ . '/../includes/sniper_plan.php';
require_once __DIR__ . '/includes/auth.php';
require_user();

$user = current_user($pdo);
if (!$user || ($user['status'] ?? '') === 'blocked') {
    unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_code']);
    header('Location: login.php');
    exit;
}

// Member wallet-to-wallet transfer stays hidden.
header('Location: wallet.php');
exit;

wallet_ensure_schema($pdo);
if (sniper_plan_enabled()) {
    sniper_plan_ensure_schema($pdo);
}
$uid = (int) $user['id'];
$balances = wallet_get_balances($pdo, $uid);
$types = wallet_types_enabled();
$errors = [];
$sniperOn = function_exists('sniper_plan_enabled') && sniper_plan_enabled();

$transferMap = wallet_transfer_allowed_map();
$routes = [];
foreach ($transferMap as $fromKey => $tos) {
    if (!wallet_enabled((string) $fromKey) || !$tos) {
        continue;
    }
    $enabledTos = [];
    foreach ($tos as $tk) {
        $tk = (string) $tk;
        if ($tk !== (string) $fromKey && wallet_enabled($tk)) {
            $enabledTos[] = $tk;
        }
    }
    if ($enabledTos) {
        $routes[(string) $fromKey] = $enabledTos;
    }
}
$allowedFrom = array_keys($routes);
if (!$allowedFrom || count($types) < 2) {
    flash('error', 'Wallet transfer is unavailable right now.');
    header('Location: wallet.php');
    exit;
}

$fromAvail = [];
foreach ($allowedFrom as $fromKey) {
    $fromAvail[$fromKey] = $fromKey === 'income'
        ? wallet_income_available($pdo, $user)
        : (float) ($balances[$fromKey] ?? 0);
}

$fromGet = (string) ($_GET['from'] ?? '');
$toGet = (string) ($_GET['to'] ?? '');
$amountGet = (float) ($_GET['amount'] ?? 0);
$next = (string) ($_GET['next'] ?? $_POST['next'] ?? '');
if (!in_array($next, ['shop', 'checkout', ''], true)) {
    $next = '';
}

$defaultFrom = in_array('income', $allowedFrom, true) ? 'income' : $allowedFrom[0];
$from = (string) ($_POST['from_wallet'] ?? (in_array($fromGet, $allowedFrom, true) ? $fromGet : $defaultFrom));
if (!isset($routes[$from])) {
    $from = $defaultFrom;
}
$destinations = $routes[$from];
$defaultTo = in_array('topup', $destinations, true) ? 'topup' : $destinations[0];
$to = (string) ($_POST['to_wallet'] ?? (in_array($toGet, $destinations, true) ? $toGet : $defaultTo));
if (!in_array($to, $destinations, true)) {
    $to = $defaultTo;
}
$amount = (float) ($_POST['amount'] ?? ($amountGet > 0 ? $amountGet : 0));
$note = trim((string) ($_POST['note'] ?? ($next === 'shop' ? 'Transfer for product purchase' : '')));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_verify()) {
    $errors[] = 'Your session expired. Please reload the page and try again.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $res = wallet_transfer($pdo, $uid, $from, $to, $amount, $note !== '' ? $note : null);
    if ($res['ok']) {
        if ($next === 'shop' && $to === 'shopping') {
            flash('success', 'Transferred to ' . wallet_label('shopping') . '. You can buy products now.');
            header('Location: purchase-product.php');
            exit;
        }
        if ($next === 'checkout' && $to === 'shopping') {
            flash('success', 'Transferred to ' . wallet_label('shopping') . '. Complete payment.');
            header('Location: purchase-checkout.php?step=payment');
            exit;
        }
        flash('success', 'Transferred successfully to ' . wallet_label($to) . '.');
        header('Location: wallet-transfer.php' . ($next !== '' ? '?next=' . rawurlencode($next) : ''));
        exit;
    }
    $errors[] = $res['error'] ?? 'Transfer failed.';
    $balances = wallet_get_balances($pdo, $uid);
    $user = current_user($pdo, true) ?? $user;
    foreach ($allowedFrom as $fromKey) {
        $fromAvail[$fromKey] = $fromKey === 'income'
            ? wallet_income_available($pdo, $user)
            : (float) ($balances[$fromKey] ?? 0);
    }
}

$recent = wallet_transfer_rows($pdo, $uid, 100000);
[$recent, $listPage, $listPages] = list_slice($recent);
$selectedAvail = (float) ($fromAvail[$from] ?? 0);
$sym = currency_symbol();
$walletIco = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>';
$swapIco = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 1l4 4-4 4"/><path d="M3 11V9a4 4 0 014-4h14"/><path d="M7 23l-4-4 4-4"/><path d="M21 13v2a4 4 0 01-4 4H3"/></svg>';
$labelMap = [];
foreach ($types as $typeKey => $_meta) {
    $labelMap[$typeKey] = wallet_label((string) $typeKey);
}

require_once __DIR__ . '/includes/header.php';
$flash = get_flash();
$incomeAvail = (float) ($fromAvail['income'] ?? wallet_income_available($pdo, $user));
$topupBal = (float) ($balances['topup'] ?? 0);
?>
<?php if ($sniperOn): ?>
<div class="wdf wtf wtf-simple">
    <div class="wm-top">
        <a href="wallet.php" class="wm-back" aria-label="Back to wallets">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>Transfer to Topup</h1>
        <a href="wallet.php" class="wd-top-link">Wallets</a>
    </div>

    <section class="wtf-route" aria-label="Transfer route">
        <article class="wtf-route-card is-from">
            <small>From</small>
            <strong>Income Wallet</strong>
            <b><?= currency($incomeAvail) ?></b>
            <span>Available to move</span>
        </article>
        <span class="wtf-route-arrow" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>
        </span>
        <article class="wtf-route-card is-to">
            <small>To</small>
            <strong>Topup Wallet</strong>
            <b><?= currency($topupBal) ?></b>
            <span>Use for invest</span>
        </article>
    </section>

    <?php if ($flash): ?>
        <div class="up-alert up-alert-<?= $flash['type'] === 'error' ? 'err' : 'ok' ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>

    <?php foreach ($errors as $err): ?>
        <div class="up-alert up-alert-err"><?= e($err) ?></div>
    <?php endforeach; ?>

    <section class="wdf-card up-match-card">
        <?php user_panel_head('gold', 'Move', 'Income to Topup', 'swap'); ?>
        <div class="up-panel-body">
            <form method="post" class="wdf-form" autocomplete="off" id="wtfForm">
                <?= csrf_field() ?>
                <input type="hidden" name="from_wallet" value="income">
                <input type="hidden" name="to_wallet" value="topup">

                <div class="wdf-field">
                    <label class="wdf-label" for="amount">
                        <span>Amount</span>
                        <small id="wtfMaxLabel">Max <?= currency($incomeAvail) ?></small>
                    </label>
                    <div class="wdf-amount">
                        <span aria-hidden="true"><?= e($sym) ?></span>
                        <input type="number" name="amount" id="amount" min="0.01" step="0.01" max="<?= e(number_format($incomeAvail, 2, '.', '')) ?>"
                               value="<?= $amount > 0 ? e(number_format($amount, 2, '.', '')) : '' ?>" placeholder="0.00" required>
                        <button type="button" id="wtfMaxBtn">MAX</button>
                    </div>
                </div>

                <p class="wtf-hint">Only Income Wallet can send money to Topup Wallet. Topup cannot move back to Income, and Topup cannot be withdrawn. Add money to Topup by USDT scan or admin credit, then invest.</p>

                <div class="wdf-actions">
                    <a href="wallet.php">Cancel</a>
                    <button type="submit"<?= $incomeAvail < 0.01 ? ' disabled' : '' ?>>Transfer to Topup</button>
                </div>
            </form>
        </div>
    </section>

    <section class="wdf-card up-match-card">
        <?php user_panel_head('blue', 'History', 'Recent transfers', 'list'); ?>
        <div class="up-panel-body">
            <?php if (!$recent): ?>
                <div class="wm-empty">
                    <strong>No transfers yet</strong>
                    <p>Income to Topup transfers will show here.</p>
                </div>
            <?php else: ?>
                <div class="wm-list wtf-list">
                    <?php foreach ($recent as $t): ?>
                        <article class="wm-row">
                            <div class="wm-row-top">
                                <div>
                                    <strong><?= e(wallet_label((string) $t['from_wallet'])) ?> → <?= e(wallet_label((string) $t['to_wallet'])) ?></strong>
                                    <span><?= e($t['note'] ?: 'Wallet transfer') ?></span>
                                </div>
                                <b><?= currency((float) $t['amount']) ?></b>
                            </div>
                            <div class="wm-row-foot">
                                <time><?= e(app_datetime($t['created_at'], 'd M Y, h:i A')) ?></time>
                                <span>Success</span>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
                <?php list_pager($listPage, $listPages); ?>
            <?php endif; ?>
        </div>
    </section>
</div>
<script>
(function () {
    var amount = document.getElementById('amount');
    var maxBtn = document.getElementById('wtfMaxBtn');
    if (maxBtn && amount) {
        maxBtn.addEventListener('click', function () {
            amount.value = amount.max || '';
            amount.focus();
        });
    }
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
<?php exit; endif; ?>
<div class="wdf wtf">
    <div class="wm-top">
        <a href="wallet.php" class="wm-back" aria-label="Back to wallets">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>Wallet Transfer</h1>
        <a href="wallet.php" class="wd-top-link">Wallets</a>
    </div>

    <section class="wdf-hero">
        <div class="wdf-hero-top">
            <span class="wdf-hero-ico" aria-hidden="true"><?= $swapIco ?></span>
            <div class="wdf-hero-copy">
                <small><?= e($user['member_id']) ?> · Available to move</small>
                <strong id="wtfHeroAmt"><?= currency($selectedAvail) ?></strong>
                <p><?= $sniperOn
                    ? 'Move Working or Trade Margin balance into Topup for invest. Topup stays for invest only.'
                    : 'Move funds between your own wallets.' ?></p>
            </div>
        </div>
        <div class="wdf-hero-meta">
            <span id="wtfHeroFrom"><?= e(wallet_label($from)) ?></span>
            <span id="wtfHeroTo">To <?= e(wallet_label($to)) ?></span>
        </div>
    </section>

    <div class="wdf-stats">
        <?php foreach ($types as $key => $meta): ?>
        <article class="wdf-stat <?= $key === 'topup' ? 'is-available' : ($key === 'income' ? 'is-wallet' : 'is-pending') ?>">
            <span><?= e($meta['short']) ?></span>
            <strong><?= currency($balances[$key] ?? 0) ?></strong>
            <small><?= e($meta['label']) ?></small>
        </article>
        <?php endforeach; ?>
    </div>

    <?php if ($flash): ?>
        <div class="up-alert up-alert-<?= $flash['type'] === 'error' ? 'err' : 'ok' ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>

    <?php foreach ($errors as $err): ?>
        <div class="up-alert up-alert-err"><?= e($err) ?></div>
    <?php endforeach; ?>

    <?php if ($next === 'shop' || $next === 'checkout'): ?>
        <div class="up-alert up-alert-ok">
            Transfer to <strong>Shopping Wallet</strong>, then continue to
            <?= $next === 'checkout'
                ? '<a href="purchase-checkout.php?step=payment">checkout payment</a>'
                : '<a href="purchase-product.php">shop</a>' ?>.
        </div>
    <?php endif; ?>

    <section class="wdf-card up-match-card">
        <?php user_panel_head('gold', 'Move', 'New transfer', 'swap'); ?>
        <div class="up-panel-body">
            <form method="post" class="wdf-form" autocomplete="off" id="wtfForm">
                <?= csrf_field() ?>
                <?php if ($next !== ''): ?><input type="hidden" name="next" value="<?= e($next) ?>"><?php endif; ?>
                <input type="hidden" name="from_wallet" id="from_wallet" value="<?= e($from) ?>">
                <input type="hidden" name="to_wallet" id="to_wallet" value="<?= e($to) ?>">

                <div class="wdf-field">
                    <span class="wdf-label">From wallet</span>
                    <div class="wdf-wallets" id="wtfFromList">
                        <?php foreach ($allowedFrom as $k): ?>
                        <button type="button" class="wdf-wallet<?= $from === $k ? ' is-on' : '' ?>" data-wtf-from="<?= e($k) ?>">
                            <span class="wdf-wallet-ico" aria-hidden="true"><?= $walletIco ?></span>
                            <span class="wdf-wallet-copy">
                                <strong><?= e(wallet_label($k)) ?></strong>
                                <small>Available <?= currency($fromAvail[$k] ?? 0) ?></small>
                            </span>
                            <b><?= currency($balances[$k] ?? 0) ?></b>
                        </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="wdf-field">
                    <span class="wdf-label">To wallet</span>
                    <div class="wdf-wallets" id="wtfToList">
                        <?php
                        $toChoices = [];
                        foreach ($routes as $dests) {
                            foreach ($dests as $dk) {
                                $toChoices[$dk] = true;
                            }
                        }
                        foreach (array_keys($toChoices) as $k):
                            $show = in_array($k, $destinations, true);
                        ?>
                        <button type="button" class="wdf-wallet<?= $to === $k ? ' is-on' : '' ?>" data-wtf-to="<?= e($k) ?>"<?= $show ? '' : ' hidden' ?>>
                            <span class="wdf-wallet-ico" aria-hidden="true"><?= $walletIco ?></span>
                            <span class="wdf-wallet-copy">
                                <strong><?= e(wallet_label($k)) ?></strong>
                                <small><?= $k === 'topup' ? 'Use this balance for invest' : 'Receives this transfer' ?></small>
                            </span>
                            <b><?= currency($balances[$k] ?? 0) ?></b>
                        </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="wdf-field">
                    <label class="wdf-label" for="amount">
                        <span>Amount</span>
                        <small id="wtfMaxLabel">Max <?= currency($selectedAvail) ?></small>
                    </label>
                    <div class="wdf-amount">
                        <span aria-hidden="true"><?= e($sym) ?></span>
                        <input type="number" name="amount" id="amount" min="0.01" step="0.01" max="<?= e(number_format($selectedAvail, 2, '.', '')) ?>"
                               value="<?= $amount > 0 ? e(number_format($amount, 2, '.', '')) : '' ?>" placeholder="0.00" required>
                        <button type="button" id="wtfMaxBtn">MAX</button>
                    </div>
                </div>

                <div class="wdf-field">
                    <label class="wdf-label" for="note"><span>Note</span><small>Optional</small></label>
                    <input class="wdf-address" type="text" name="note" id="note" maxlength="200" value="<?= e($note) ?>" placeholder="e.g. Move to Topup for invest">
                </div>

                <p class="wtf-hint"><?= $sniperOn
                    ? 'Topup Wallet can receive funds. Topup balance cannot be transferred out or withdrawn. Use it on Invest Fund.'
                    : 'Allowed: Income → Topup, Income → Shopping, Topup → Shopping. Withdrawals use Income Wallet only.' ?></p>

                <div class="wdf-actions">
                    <a href="wallet.php">Cancel</a>
                    <button type="submit">Transfer now</button>
                </div>
            </form>
        </div>
    </section>

    <section class="wdf-card up-match-card">
        <?php user_panel_head('blue', 'History', 'Recent transfers', 'list'); ?>
        <div class="up-panel-body">
            <?php if (!$recent): ?>
                <div class="wm-empty">
                    <strong>No transfers yet</strong>
                    <p>Wallet-to-wallet moves will show here.</p>
                </div>
            <?php else: ?>
                <div class="wm-list wtf-list">
                    <?php foreach ($recent as $t): ?>
                        <article class="wm-row">
                            <div class="wm-row-top">
                                <div>
                                    <strong><?= e(wallet_label((string) $t['from_wallet'])) ?> → <?= e(wallet_label((string) $t['to_wallet'])) ?></strong>
                                    <span><?= e($t['note'] ?: 'Wallet transfer') ?></span>
                                </div>
                                <b><?= currency((float) $t['amount']) ?></b>
                            </div>
                            <div class="wm-row-foot">
                                <time><?= e(app_datetime($t['created_at'], 'd M Y, h:i A')) ?></time>
                                <span>Success</span>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
                <?php list_pager($listPage, $listPages); ?>
            <?php endif; ?>
        </div>
    </section>
</div>
<script>
(function () {
    var routes = <?= json_encode($routes, JSON_UNESCAPED_UNICODE) ?>;
    var avail = <?= json_encode($fromAvail) ?>;
    var labels = <?= json_encode($labelMap, JSON_UNESCAPED_UNICODE) ?>;
    var balances = <?= json_encode($balances) ?>;
    var fromInput = document.getElementById('from_wallet');
    var toInput = document.getElementById('to_wallet');
    var amount = document.getElementById('amount');
    var maxBtn = document.getElementById('wtfMaxBtn');
    var heroAmt = document.getElementById('wtfHeroAmt');
    var heroFrom = document.getElementById('wtfHeroFrom');
    var heroTo = document.getElementById('wtfHeroTo');
    var maxLabel = document.getElementById('wtfMaxLabel');
    var sym = <?= json_encode($sym) ?>;

    function money(n) {
        return sym + (Math.max(0, Number(n) || 0)).toFixed(2);
    }
    function currentFrom() {
        return fromInput ? fromInput.value : '';
    }
    function dests() {
        return routes[currentFrom()] || [];
    }
    function syncToButtons() {
        var allowed = dests();
        var current = toInput ? toInput.value : '';
        if (allowed.indexOf(current) === -1) {
            current = allowed.indexOf('topup') !== -1 ? 'topup' : (allowed[0] || '');
            if (toInput) toInput.value = current;
        }
        document.querySelectorAll('[data-wtf-to]').forEach(function (btn) {
            var key = btn.getAttribute('data-wtf-to');
            var on = allowed.indexOf(key) !== -1;
            btn.hidden = !on;
            btn.classList.toggle('is-on', on && key === current);
        });
        if (heroTo) heroTo.textContent = 'To ' + (labels[current] || current);
    }
    function syncFrom() {
        var key = currentFrom();
        var max = Number(avail[key] || 0);
        document.querySelectorAll('[data-wtf-from]').forEach(function (btn) {
            btn.classList.toggle('is-on', btn.getAttribute('data-wtf-from') === key);
        });
        if (heroAmt) heroAmt.textContent = money(max);
        if (heroFrom) heroFrom.textContent = labels[key] || key;
        if (maxLabel) maxLabel.textContent = 'Max ' + money(max);
        if (amount) amount.max = max.toFixed(2);
        syncToButtons();
    }

    document.querySelectorAll('[data-wtf-from]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (fromInput) fromInput.value = btn.getAttribute('data-wtf-from') || '';
            syncFrom();
        });
    });
    document.querySelectorAll('[data-wtf-to]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (btn.hidden || !toInput) return;
            toInput.value = btn.getAttribute('data-wtf-to') || '';
            syncToButtons();
        });
    });
    if (maxBtn && amount) {
        maxBtn.addEventListener('click', function () {
            amount.value = amount.max || '';
            amount.focus();
        });
    }
    syncFrom();
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
