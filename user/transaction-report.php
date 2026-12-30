<?php
$pageTitle = 'Transaction Report';
require_once __DIR__ . '/../includes/transactions.php';
require_once __DIR__ . '/../includes/income.php';
require_once __DIR__ . '/includes/header.php';

$uid = (int) $user['id'];
$kind = in_array((string) ($_GET['kind'] ?? ''), ['income', 'withdrawal'], true) ? (string) $_GET['kind'] : '';
$statusFilter = in_array((string) ($_GET['status'] ?? ''), ['pending', 'paid', 'approved', 'rejected', 'cancelled'], true) ? (string) $_GET['status'] : '';
$page = max(1, (int) ($_GET['page'] ?? 1));

$data = txn_fetch($pdo, $uid, $kind, $statusFilter, $page, list_per_page());
$rows = $data['rows'];
$total = $data['total'];
$totalPages = $data['total_pages'];
$page = $data['page'];
$creditSum = $data['credit_sum'];
$debitSum = $data['debit_sum'];
$net = $creditSum - $debitSum;
$showWithdrawUi = feature_module_allowed('withdrawals');
?>
<div class="txm">
    <div class="txm-top">
        <a href="index.php" class="txm-back" aria-label="Back to dashboard">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>Transaction</h1>
        <span class="txm-top-spacer" aria-hidden="true"></span>
    </div>

    <section class="txm-hero">
        <span class="txm-hero-ico" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M7 7h10M7 12h10M7 17h6"/><rect x="3" y="4" width="18" height="16" rx="2"/></svg>
        </span>
        <div class="txm-hero-copy">
            <strong><?= e($user['full_name']) ?></strong>
            <small><?= e($user['member_id']) ?> · Account ledger</small>
            <p>Income credits and withdrawal debits in one list.</p>
        </div>
    </section>

    <div class="txm-stats">
        <article class="txm-stat is-credit">
            <div class="txm-stat-head">
                <span class="txm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 19V5"/><path d="M6 11l6-6 6 6"/></svg>
                </span>
                <span class="txm-stat-label">Total credit</span>
            </div>
            <strong><?= currency($creditSum) ?></strong>
            <small>Income in</small>
        </article>
        <article class="txm-stat is-debit">
            <div class="txm-stat-head">
                <span class="txm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14"/><path d="M6 13l6 6 6-6"/></svg>
                </span>
                <span class="txm-stat-label">Total debit</span>
            </div>
            <strong><?= currency($debitSum) ?></strong>
            <small>Withdrawals</small>
        </article>
        <article class="txm-stat is-net">
            <div class="txm-stat-head">
                <span class="txm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19V9"/><path d="M10 19V5"/><path d="M16 19v-7"/><path d="M22 19V8"/></svg>
                </span>
                <span class="txm-stat-label">Net</span>
            </div>
            <strong><?= currency($net) ?></strong>
            <small><?= (int) $total ?> records</small>
        </article>
        <article class="txm-stat is-wallet">
            <div class="txm-stat-head">
                <span class="txm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18"/><path d="M16 14h2"/></svg>
                </span>
                <span class="txm-stat-label">Wallet now</span>
            </div>
            <strong><?= currency(function_exists('sniper_plan_enabled') && sniper_plan_enabled() ? wallet_balance($pdo, (int) $user['id'], sniper_plan_working_wallet()) + wallet_balance($pdo, (int) $user['id'], sniper_plan_trade_wallet()) : (float) $user['wallet_balance']) ?></strong>
            <small>Available balance</small>
        </article>
    </div>

    <section class="txm-card up-match-card">
        <?php user_panel_head('blue', 'History', 'All transactions', 'list', $showWithdrawUi ? '<a href="withdrawal-fund.php" class="txm-mini">Withdraw</a>' : '<a href="income-summary.php" class="txm-mini">Income</a>'); ?>
        <div class="up-panel-body">
        <form method="get" class="txm-filters" action="transaction-report.php">
            <label>
                <span>Type</span>
                <select name="kind" onchange="this.form.submit()">
                    <option value="" <?= $kind === '' ? 'selected' : '' ?>>All</option>
                    <option value="income" <?= $kind === 'income' ? 'selected' : '' ?>>Income</option>
                    <option value="withdrawal" <?= $kind === 'withdrawal' ? 'selected' : '' ?>>Withdrawals</option>
                </select>
            </label>
            <label>
                <span>Status</span>
                <select name="status" onchange="this.form.submit()">
                    <option value="" <?= $statusFilter === '' ? 'selected' : '' ?>>Any status</option>
                    <?php foreach (['pending', 'paid', 'approved', 'rejected', 'cancelled'] as $s): ?>
                        <option value="<?= e($s) ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <noscript><button type="submit">Apply</button></noscript>
        </form>

        <?php if (!$rows): ?>
            <div class="txm-empty">
                <strong>No transactions yet</strong>
                <p>Income credits and withdrawal requests will appear here.</p>
                <div class="txm-empty-actions">
                    <a href="income-summary.php">My Income</a>
                    <?php if ($showWithdrawUi): ?>
                    <a href="withdrawal-fund.php" class="is-primary">Withdraw</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <div class="txm-list">
                <?php foreach ($rows as $r):
                    $isOut = ($r['direction'] ?? '') === 'out';
                    $label = txn_type_label((string) $r['source'], (string) $r['type']);
                    ?>
                    <article class="txm-row<?= $isOut ? ' is-out' : ' is-in' ?>">
                        <div class="txm-row-top">
                            <div>
                                <strong><?= e($label) ?></strong>
                                <span>#<?= (int) $r['id'] ?> · <?= $isOut ? 'Debit' : 'Credit' ?></span>
                            </div>
                            <b class="<?= $isOut ? 'is-out' : 'is-in' ?>"><?= $isOut ? '−' : '+' ?><?= currency((float) $r['amount']) ?></b>
                        </div>
                        <p><?= e(income_display_text((string) ($r['description'] ?? '')) ?: '—') ?></p>
                        <div class="txm-row-foot">
                            <?= txn_status_pill((string) $r['status']) ?>
                            <time><?= e(app_datetime($r['txn_at'], 'd M Y, h:i A')) ?></time>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php list_pager($page, $totalPages); ?>
        <?php endif; ?>
        </div>
    </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
