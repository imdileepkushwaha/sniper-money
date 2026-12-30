<?php
/**
 * Shared single-wallet detail page.
 * Expects $walletKey before include (income|topup|shopping|custom).
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../../includes/wallet.php';
require_once __DIR__ . '/../../includes/sniper_plan.php';
require_once __DIR__ . '/../../includes/income.php';
require_user();

$types = wallet_types();
$enabled = wallet_types_enabled();
if (empty($walletKey) || !isset($types[$walletKey]) || !isset($enabled[$walletKey])) {
    header('Location: wallet.php');
    exit;
}
$meta = $types[$walletKey];
$pageTitle = $meta['label'];

require_once __DIR__ . '/header.php';

wallet_ensure_schema($pdo);
if (function_exists('sniper_plan_enabled') && sniper_plan_enabled()) {
    sniper_plan_ensure_schema($pdo);
}
$uid = (int) $user['id'];
$balances = wallet_get_balances($pdo, $uid);
$balance = (float) ($balances[$walletKey] ?? 0);
$showWithdrawUi = feature_module_allowed('withdrawals');

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = list_per_page();
$totalRows = wallet_ledger_count($pdo, $uid, $walletKey);
$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;
$rows = wallet_ledger_rows($pdo, $uid, $walletKey, $perPage, $offset);

$sniperOn = function_exists('sniper_plan_enabled') && sniper_plan_enabled();
$incomeLabels = [];
$commissionTypes = [];
if ($sniperOn && ($walletKey === 'income' || $walletKey === sniper_plan_trade_wallet())) {
    require_once __DIR__ . '/../../includes/income.php';
    foreach (income_types() as $typeKey => $typeMeta) {
        $incomeLabels[$typeKey] = (string) ($typeMeta['label'] ?? $typeKey);
    }
    $refIds = [];
    foreach ($rows as $ledgerRow) {
        if (($ledgerRow['ref_type'] ?? '') === 'commission' && (int) ($ledgerRow['ref_id'] ?? 0) > 0) {
            $refIds[] = (int) $ledgerRow['ref_id'];
        }
    }
    if ($refIds) {
        $in = implode(',', array_fill(0, count($refIds), '?'));
        $commStmt = $pdo->prepare("SELECT id, type FROM commissions WHERE member_id = ? AND id IN ($in)");
        $commStmt->execute(array_merge([$uid], $refIds));
        foreach ($commStmt->fetchAll(PDO::FETCH_ASSOC) as $commRow) {
            $commissionTypes[(int) $commRow['id']] = (string) $commRow['type'];
        }
    }
}
$withdrawKeys = ['income'];
if ($sniperOn) {
    $withdrawKeys[] = sniper_plan_working_wallet();
    $withdrawKeys[] = sniper_plan_trade_wallet();
}
$canWithdraw = $showWithdrawUi && in_array($walletKey, $withdrawKeys, true);
$withdrawAvail = null;
$withdrawDayOk = true;
if ($canWithdraw) {
    require_once __DIR__ . '/../../includes/withdrawal.php';
    $withdrawAvail = wd_available_balance($pdo, $user, $walletKey);
    $withdrawDayOk = !$sniperOn || sniper_plan_withdraw_day_ok($walletKey);
}

$transferMap = wallet_transfer_allowed_map();
$canTransfer = false;
if (false) { // Wallet-to-wallet transfer hidden
foreach ($transferMap[$walletKey] ?? [] as $dest) {
    if (isset($enabled[$dest])) {
        $canTransfer = true;
        break;
    }
}
}

$walletIco = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>';
$cardIco = [
    'income' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 1v22"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>',
    'topup' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>',
    'shopping' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 6h15l-1.5 9h-12z"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/><path d="M6 6L5 3H2"/></svg>',
];
$otherWallets = $enabled;
unset($otherWallets[$walletKey]);
$heroTitle = (string) $meta['label'];
?>
<div class="wm">
    <div class="wm-top">
        <a href="wallet.php" class="wm-back" aria-label="Back to wallets">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1><?= e($meta['label']) ?></h1>
        <span class="wm-top-spacer" aria-hidden="true"></span>
    </div>

    <section class="wm-hero">
        <span class="wm-hero-ico" aria-hidden="true"><?= $cardIco[$walletKey] ?? $walletIco ?></span>
        <div class="wm-hero-copy">
            <small><?= e($user['member_id']) ?> · <?= e($heroTitle) ?></small>
            <strong><?= currency($balance) ?></strong>
            <p><?= e($meta['desc']) ?></p>
        </div>
    </section>

    <div class="wm-stats">
        <?php if ($canWithdraw): ?>
        <article class="wm-stat is-cash">
            <div class="wm-stat-head">
                <span class="wm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3v12"/><path d="M8 11l4 4 4-4"/><path d="M5 21h14"/></svg>
                </span>
                <span class="wm-stat-label">Available</span>
            </div>
            <strong class="is-in"><?= currency((float) $withdrawAvail) ?></strong>
            <small>After pending requests</small>
        </article>
        <?php else: ?>
        <article class="wm-stat is-total">
            <div class="wm-stat-head">
                <span class="wm-stat-ico" aria-hidden="true"><?= $walletIco ?></span>
                <span class="wm-stat-label">Balance</span>
            </div>
            <strong><?= currency($balance) ?></strong>
            <small>Current balance</small>
        </article>
        <?php endif; ?>
        <article class="wm-stat is-count">
            <div class="wm-stat-head">
                <span class="wm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><path d="M14 2v6h6"/></svg>
                </span>
                <span class="wm-stat-label">Ledger</span>
            </div>
            <strong><?= (int) $totalRows ?></strong>
            <small>Credits and debits</small>
        </article>
    </div>

    <?php if ($canWithdraw && !$withdrawDayOk): ?>
        <p class="wm-note"><?= e($meta['label']) ?> withdrawals can be requested only on <?= e(sniper_plan_withdraw_days_label($walletKey)) ?>.</p>
    <?php endif; ?>

    <div class="wm-actions">
        <?php if ($canWithdraw): ?>
        <a href="withdrawal-fund.php?wallet=<?= e(rawurlencode($walletKey)) ?>" class="is-primary">Withdraw</a>
        <?php endif; ?>
        <?php if ($canTransfer): ?>
        <a href="wallet-transfer.php">Transfer</a>
        <?php endif; ?>
        <a href="wallet.php">All wallets</a>
        <a href="transaction-report.php">Transactions</a>
    </div>

    <?php if ($sniperOn && in_array($walletKey, $withdrawKeys, true)):
        $incomeRows = [];
        try {
            $incomeFilter = $walletKey === sniper_plan_trade_wallet() ? " AND type = 'trade_margin'" : " AND type != 'trade_margin'";
            $incomeStmt = $pdo->prepare("SELECT type, amount, description, created_at FROM commissions WHERE member_id = ? AND status = 'paid'" . $incomeFilter . " ORDER BY id DESC LIMIT 12");
            $incomeStmt->execute([$uid]);
            $incomeRows = $incomeStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            $incomeRows = [];
        }
    ?>
    <section class="wm-card up-match-card">
        <?php user_panel_head('green', 'Received', 'Income received', 'list'); ?>
        <div class="up-panel-body">
        <?php if (!$incomeRows): ?>
            <div class="wm-empty">
                <strong>No income yet</strong>
                <p>Daily ROI, direct, level and salary credits will show here.</p>
            </div>
        <?php else: ?>
            <div class="wm-list">
                <?php foreach ($incomeRows as $incomeRow):
                    $typeKey = (string) ($incomeRow['type'] ?? '');
                    $typeLabel = $incomeLabels[$typeKey] ?? ucwords(str_replace('_', ' ', $typeKey));
                ?>
                    <article class="wm-row is-in">
                        <div class="wm-row-top">
                            <div>
                                <strong><?= e($typeLabel) ?></strong>
                                <span><?= e(income_display_text((string) ($incomeRow['description'] ?? '')) ?: 'Income credit') ?></span>
                            </div>
                            <b class="is-in">+<?= currency((float) $incomeRow['amount']) ?></b>
                        </div>
                        <div class="wm-row-foot">
                            <time><?= e(app_datetime($incomeRow['created_at'], 'd M Y, h:i A')) ?></time>
                            <span><?= e($meta['label']) ?></span>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($otherWallets): ?>
    <section class="wm-card up-match-card">
        <?php user_panel_head('blue', 'Wallets', 'Other wallets', 'wallet'); ?>
        <div class="up-panel-body">
        <div class="wm-wallets">
            <?php foreach ($otherWallets as $key => $item): ?>
                <a href="<?= e($item['page']) ?>" class="wm-wallet tone-<?= e($item['tone']) ?>">
                    <span class="wm-wallet-ico" aria-hidden="true"><?= $cardIco[$key] ?? $walletIco ?></span>
                    <span class="wm-wallet-copy">
                        <strong><?= e($item['label']) ?></strong>
                        <small><?= e($item['desc']) ?></small>
                    </span>
                    <b><?= currency($balances[$key] ?? 0) ?></b>
                </a>
            <?php endforeach; ?>
        </div>
        </div>
    </section>
    <?php endif; ?>

    <section class="wm-card up-match-card">
        <?php user_panel_head('gold', (int) $totalRows . ' entr' . ((int) $totalRows === 1 ? 'y' : 'ies'), 'Ledger', 'list'); ?>
        <div class="up-panel-body">
        <?php if (!$rows): ?>
            <div class="wm-empty">
                <strong>No transactions yet</strong>
                <p>Credits and debits for this wallet will show here.</p>
            </div>
        <?php else: ?>
            <div class="wm-list">
                <?php foreach ($rows as $r):
                    $isOut = ($r['direction'] ?? '') !== 'credit';
                    $rowTitle = wallet_ref_label((string) $r['ref_type']);
                    if (($r['ref_type'] ?? '') === 'commission') {
                        $commType = $commissionTypes[(int) ($r['ref_id'] ?? 0)] ?? '';
                        if ($commType !== '' && isset($incomeLabels[$commType])) {
                            $rowTitle = $incomeLabels[$commType];
                        }
                    }
                    ?>
                    <article class="wm-row<?= $isOut ? ' is-out' : ' is-in' ?>">
                        <div class="wm-row-top">
                            <div>
                                <strong><?= e($rowTitle) ?></strong>
                                <span><?= e(income_display_text((string) ($r['note'] ?? '')) ?: '—') ?></span>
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
            <?php list_pager($page, $totalPages); ?>
        <?php endif; ?>
        </div>
    </section>
</div>
<?php require_once __DIR__ . '/footer.php'; ?>
