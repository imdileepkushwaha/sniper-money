<?php
$pageTitle = 'My Wallets';
require_once __DIR__ . '/../includes/wallet.php';
require_once __DIR__ . '/../includes/withdrawal.php';
require_once __DIR__ . '/includes/header.php';

wallet_ensure_schema($pdo);
$uid = (int) $user['id'];
$balances = wallet_get_balances($pdo, $uid);
$types = wallet_types_enabled();
$totalAll = 0.0;
foreach (array_keys($types) as $wk) {
    $totalAll += (float) ($balances[$wk] ?? 0);
}
$recent = wallet_ledger_rows($pdo, $uid, null, 8);
$transfers = wallet_transfer_rows($pdo, $uid, 5);
$incomeAvail = wallet_income_available($pdo, $user);
$showWithdrawUi = feature_module_allowed('withdrawals');
$canTransfer = count($types) >= 2;
$sniperWalletOn = function_exists('sniper_plan_enabled') && sniper_plan_enabled();
$withdrawWalletKey = '';
if ($showWithdrawUi && wallet_enabled('income')) {
    $withdrawWalletKey = 'income';
} elseif ($showWithdrawUi && $sniperWalletOn) {
    foreach ([sniper_plan_working_wallet(), sniper_plan_trade_wallet()] as $candidate) {
        if ($candidate !== '' && wallet_enabled($candidate)) {
            $withdrawWalletKey = $candidate;
            break;
        }
    }
}
$canWithdraw = $withdrawWalletKey !== '';
$withdrawAvail = $canWithdraw ? wd_available_balance($pdo, $user, $withdrawWalletKey) : 0.0;
$withdrawWalletLabel = $canWithdraw ? wallet_short($withdrawWalletKey) : '';

$cardIco = [
    'income' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 1v22"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>',
    'topup' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>',
    'shopping' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 6h15l-1.5 9h-12z"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/><path d="M6 6L5 3H2"/></svg>',
];
$walletIco = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>';
?>
<div class="wm">
    <div class="wm-top">
        <a href="index.php" class="wm-back" aria-label="Back to dashboard">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>Wallets</h1>
        <span class="wm-top-spacer" aria-hidden="true"></span>
    </div>

    <section class="wm-hero">
        <span class="wm-hero-ico" aria-hidden="true"><?= $walletIco ?></span>
        <div class="wm-hero-copy">
            <small><?= e($user['member_id']) ?> · Total balance</small>
            <strong><?= currency($totalAll) ?></strong>
            <p><?= (int) count($types) ?> wallet<?= count($types) === 1 ? '' : 's' ?> available</p>
        </div>
    </section>

    <div class="wm-stats">
        <article class="wm-stat is-total">
            <div class="wm-stat-head">
                <span class="wm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18"/><path d="M16 14h2"/></svg>
                </span>
                <span class="wm-stat-label">Total balance</span>
            </div>
            <strong><?= currency($totalAll) ?></strong>
            <small>Across enabled wallets</small>
        </article>
        <?php if ($canWithdraw): ?>
        <article class="wm-stat is-cash">
            <div class="wm-stat-head">
                <span class="wm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3v12"/><path d="M8 11l4 4 4-4"/><path d="M5 21h14"/></svg>
                </span>
                <span class="wm-stat-label">Withdrawable</span>
            </div>
            <strong class="is-in"><?= currency($withdrawAvail) ?></strong>
            <small><?= e($withdrawWalletLabel) ?> after pending</small>
        </article>
        <?php else: ?>
        <article class="wm-stat is-count">
            <div class="wm-stat-head">
                <span class="wm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="6" rx="1.5"/><rect x="3" y="14" width="18" height="6" rx="1.5"/></svg>
                </span>
                <span class="wm-stat-label">Wallets</span>
            </div>
            <strong><?= (int) count($types) ?></strong>
            <small>Open a wallet below</small>
        </article>
        <?php endif; ?>
    </div>

    <div class="wm-actions">
        <?php if ($canWithdraw): ?>
        <a href="withdrawal-fund.php?wallet=<?= e(rawurlencode($withdrawWalletKey)) ?>" class="is-primary">Withdraw</a>
        <?php endif; ?>
        <?php if ($canTransfer): ?>
        <a href="wallet-transfer.php">Transfer</a>
        <?php endif; ?>
        <a href="transaction-report.php">Transactions</a>
        <?php if (wallet_enabled('income')): ?>
        <a href="wallet-income.php">Income</a>
        <?php endif; ?>
    </div>

    <section class="wm-card up-match-card">
        <?php user_panel_head('blue', 'Balances', 'Your wallets', 'wallet'); ?>
        <div class="up-panel-body">
        <?php if (!$types): ?>
            <div class="wm-empty">
                <strong>No wallet enabled</strong>
                <p>Wallet balances will appear here when a wallet is switched on.</p>
            </div>
        <?php else: ?>
            <div class="wm-wallets">
                <?php foreach ($types as $key => $meta): ?>
                    <a href="<?= e($meta['page']) ?>" class="wm-wallet tone-<?= e($meta['tone']) ?>">
                        <span class="wm-wallet-ico" aria-hidden="true"><?= $cardIco[$key] ?? $walletIco ?></span>
                        <span class="wm-wallet-copy">
                            <strong><?= e($meta['label']) ?></strong>
                            <small><?= e($meta['desc']) ?></small>
                        </span>
                        <b><?= currency($balances[$key] ?? 0) ?></b>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        </div>
    </section>

    <section class="wm-card up-match-card">
        <?php user_panel_head('green', 'Activity', 'Recent ledger', 'list', '<a href="' . (wallet_enabled('income') ? 'wallet-income.php' : 'transaction-report.php') . '" class="wm-mini">' . (wallet_enabled('income') ? 'View income' : 'All transactions') . '</a>'); ?>
        <div class="up-panel-body">
        <?php if (!$recent): ?>
            <div class="wm-empty">
                <strong>No wallet transactions yet</strong>
                <p>Credits and debits will show here.</p>
            </div>
        <?php else: ?>
            <div class="wm-list">
                <?php foreach ($recent as $r):
                    $isOut = ($r['direction'] ?? '') !== 'credit';
                    ?>
                    <article class="wm-row<?= $isOut ? ' is-out' : ' is-in' ?>">
                        <div class="wm-row-top">
                            <div>
                                <strong><?= e(wallet_ref_label((string) $r['ref_type'])) ?></strong>
                                <span><?= e(wallet_label((string) $r['wallet_type'])) ?></span>
                            </div>
                            <b class="<?= $isOut ? 'is-out' : 'is-in' ?>"><?= $isOut ? '−' : '+' ?><?= currency((float) $r['amount']) ?></b>
                        </div>
                        <div class="wm-row-foot">
                            <time><?= e(app_datetime($r['created_at'], 'd M Y, h:i A')) ?></time>
                            <span>Bal <?= currency((float) $r['balance_after']) ?></span>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        </div>
    </section>

    <section class="wm-card up-match-card">
        <?php user_panel_head('gold', 'Moves', 'Recent transfers', 'swap', '<a href="wallet-transfer.php" class="wm-mini">New transfer</a>'); ?>
        <div class="up-panel-body">
        <?php if (!$transfers): ?>
            <div class="wm-empty">
                <strong>No transfers yet</strong>
                <p>Wallet-to-wallet moves will show here.</p>
            </div>
        <?php else: ?>
            <div class="wm-list">
                <?php foreach ($transfers as $t): ?>
                    <article class="wm-row">
                        <div class="wm-row-top">
                            <div>
                                <strong><?= e(wallet_label((string) $t['from_wallet'])) ?> → <?= e(wallet_label((string) $t['to_wallet'])) ?></strong>
                                <span><?= e(app_datetime($t['created_at'], 'd M Y, h:i A')) ?></span>
                            </div>
                            <b><?= currency((float) $t['amount']) ?></b>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        </div>
    </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
