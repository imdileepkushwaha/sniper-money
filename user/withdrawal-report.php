<?php
$pageTitle = 'Withdrawal Report';
require_once __DIR__ . '/../includes/withdrawal.php';
require_once __DIR__ . '/../includes/wallet.php';
require_once __DIR__ . '/../includes/sniper_plan.php';
require_once __DIR__ . '/includes/header.php';

wd_ensure_columns($pdo);
$uid = (int) $user['id'];
$statusFilter = $_GET['status'] ?? '';
if (!in_array($statusFilter, ['pending', 'approved', 'rejected', 'paid'], true)) {
    $statusFilter = '';
}
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = list_per_page();
$offset = ($page - 1) * $perPage;

$where = ['w.member_id = ?'];
$params = [$uid];
if ($statusFilter !== '') {
    $where[] = 'w.status = ?';
    $params[] = $statusFilter;
}
$whereSql = implode(' AND ', $where);

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM withdrawals w WHERE $whereSql");
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

$stmt = $pdo->prepare("
    SELECT w.*
    FROM withdrawals w
    WHERE $whereSql
    ORDER BY w.id DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

$pendingCount = wd_pending_count($pdo, $uid);
$pendingSum = wd_pending_sum($pdo, $uid);

$ps = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM withdrawals WHERE member_id = ? AND status IN ('approved','paid')");
$ps->execute([$uid]);
$paidSum = (float) $ps->fetchColumn();

$ac = $pdo->prepare('SELECT COUNT(*) FROM withdrawals WHERE member_id = ?');
$ac->execute([$uid]);
$allCount = (int) $ac->fetchColumn();

$sniperOn = sniper_plan_enabled();
$reportWalletNow = (float) $user['wallet_balance'];
if ($sniperOn) {
    $reportWalletNow = wallet_balance($pdo, $uid, sniper_plan_working_wallet()) + wallet_balance($pdo, $uid, sniper_plan_trade_wallet());
}
$walletHint = $sniperOn ? 'Income + Daily ROI' : 'Available balance';

$statusTabs = [
    '' => 'All',
    'pending' => 'Pending',
    'approved' => 'Approved',
    'rejected' => 'Rejected',
    'paid' => 'Paid',
];
$emptyTitle = $statusFilter === ''
    ? 'No withdrawals found'
    : 'No ' . $statusFilter . ' withdrawals';
?>
<div class="wdr">
    <div class="wm-top">
        <a href="withdrawal-fund.php" class="wm-back" aria-label="Back to withdrawal">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>Withdrawal Report</h1>
        <a href="withdrawal-fund.php" class="wd-top-link">New</a>
    </div>

    <section class="wdr-hero">
        <div class="wdr-hero-top">
            <span class="wdr-hero-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><path d="M14 2v6h6"/><path d="M8 13h8M8 17h5"/></svg>
            </span>
            <div class="wdr-hero-copy">
                <small>Approved / paid</small>
                <strong><?= currency($paidSum) ?></strong>
                <p><?= (int) $allCount ?> request<?= $allCount === 1 ? '' : 's' ?> · Wallet <?= currency($reportWalletNow) ?></p>
            </div>
        </div>
        <div class="wdr-hero-meta">
            <span>Pending <?= currency($pendingSum) ?></span>
            <span><?= (int) $pendingCount ?> open</span>
        </div>
    </section>

    <div class="wdr-stats">
        <article class="wdr-stat is-pending">
            <span>Pending</span>
            <strong><?= (int) $pendingCount ?></strong>
            <small><?= currency($pendingSum) ?> locked</small>
        </article>
        <article class="wdr-stat is-paid">
            <span>Approved / Paid</span>
            <strong><?= currency($paidSum) ?></strong>
            <small>Processed amount</small>
        </article>
        <article class="wdr-stat is-total">
            <span>Total requests</span>
            <strong><?= (int) $allCount ?></strong>
            <small>All statuses</small>
        </article>
        <article class="wdr-stat is-wallet">
            <span>Wallet now</span>
            <strong><?= currency($reportWalletNow) ?></strong>
            <small><?= e($walletHint) ?></small>
        </article>
    </div>

    <section class="wdr-card up-match-card">
        <?php user_panel_head('blue', 'History', 'Your withdrawals', 'list', '<a href="withdrawal-fund.php">New</a>'); ?>
        <div class="up-panel-body">
            <nav class="wdr-filters" aria-label="Withdrawal status">
                <?php foreach ($statusTabs as $key => $label):
                    $href = $key === '' ? 'withdrawal-report.php' : 'withdrawal-report.php?status=' . rawurlencode($key);
                ?>
                    <a class="<?= $statusFilter === $key ? 'is-on' : '' ?>" href="<?= e($href) ?>"><?= e($label) ?></a>
                <?php endforeach; ?>
            </nav>

            <?php if (!$rows): ?>
                <div class="wdr-empty">
                    <strong><?= e($emptyTitle) ?></strong>
                    <p><?= $statusFilter === '' ? 'Submit a request from Withdrawal Fund to get started.' : 'Try another status, or submit a new request.' ?></p>
                    <a href="withdrawal-fund.php">Withdrawal Fund</a>
                </div>
            <?php else: ?>
                <div class="wdr-list">
                    <?php foreach ($rows as $r):
                        $wdKey = trim((string) ($r['wallet_type'] ?? ''));
                        $wdWalletLabel = $wdKey !== '' ? wallet_label($wdKey) : 'Wallet';
                        $status = strtolower((string) ($r['status'] ?? ''));
                        $feeTotal = (float) ($r['fee_amount'] ?? 0) + (float) ($r['tds_amount'] ?? 0) + (float) ($r['other_deduction'] ?? 0);
                        $payoutAddress = trim((string) ($r['account_details'] ?? ''));
                        $payoutRef = trim((string) ($r['payout_ref'] ?? ''));
                    ?>
                    <article class="wdr-row is-<?= e($status !== '' ? $status : 'pending') ?>">
                        <div class="wdr-row-top">
                            <div>
                                <strong>#<?= (int) $r['id'] ?> · <?= e($wdWalletLabel) ?></strong>
                                <span><?= e($r['payment_method'] ?? 'USDT') ?></span>
                            </div>
                            <?= wd_status_pill($status) ?>
                        </div>
                        <div class="wdr-row-amt">
                            <b><?= currency((float) $r['amount']) ?></b>
                            <span>Net <?= currency(wd_net_display($r)) ?></span>
                        </div>
                        <?php if ($payoutAddress !== ''): ?>
                            <div class="wdr-addr-row">
                                <small class="wdr-addr"><?= e($payoutAddress) ?></small>
                                <button type="button" class="wdf-copy" data-copy-text="<?= e($payoutAddress) ?>"><span>Copy</span></button>
                            </div>
                        <?php endif; ?>
                        <div class="wdr-row-foot">
                            <time><?= e(app_datetime($r['requested_at'], 'd M Y, h:i A')) ?></time>
                            <small>Fee <?= currency($feeTotal) ?></small>
                        </div>
                        <?php if ($payoutRef !== ''): ?>
                            <small class="wdr-addr">Tx <?= e($payoutRef) ?></small>
                        <?php endif; ?>
                        <?php if (!empty($r['admin_note'])): ?>
                            <small class="wdr-note"><?= e($r['admin_note']) ?></small>
                        <?php endif; ?>
                    </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php list_pager($page, $totalPages); ?>
        </div>
    </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
