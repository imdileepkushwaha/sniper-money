<?php
/**
 * Shared income report UI.
 * Expects $incomeType (binary|referral|matching|level|other) set before include.
 */
require_once __DIR__ . '/../../includes/income.php';

$enabledIncome = income_types();
if (($incomeType ?? '') === 'other' || empty($incomeType) || !isset($enabledIncome[$incomeType])) {
    header('Location: income-summary.php');
    exit;
}
$meta = $enabledIncome[$incomeType];

$pageTitle = $meta['label'];
require_once __DIR__ . '/header.php';

$uid = (int) $user['id'];
$statusFilter = in_array((string) ($_GET['status'] ?? ''), ['paid', 'pending', 'cancelled'], true) ? (string) $_GET['status'] : '';
$page = max(1, (int) ($_GET['page'] ?? 1));
$reportTypes = income_report_types((string) $meta['key']);
$data = income_fetch_rows_types($pdo, $uid, $reportTypes, $statusFilter, $page, list_per_page());
$rows = $data['rows'];
$total = $data['total'];
$totalPages = $data['total_pages'];
$page = $data['page'];

$paidSum = income_sum_types($pdo, $uid, $reportTypes, 'paid');
$pendingSum = income_sum_types($pdo, $uid, $reportTypes, 'pending');
$paidCount = income_count_types($pdo, $uid, $reportTypes, 'paid');
$pendingCount = income_count_types($pdo, $uid, $reportTypes, 'pending');
$allCount = income_count_types($pdo, $uid, $reportTypes);
$grandTotal = $paidSum + $pendingSum;

$currentReport = basename($_SERVER['PHP_SELF'], '.php');
$incomeLinks = income_nav_links();
$reportTitle = $meta['label'];
$reportDesc = $meta['desc'];
$reportKicker = $meta['kicker'];
?>
<div class="inm">
    <div class="inm-top">
        <a href="income-summary.php" class="inm-back" aria-label="Back to income summary">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1><?= e($reportTitle) ?></h1>
        <span class="inm-top-spacer" aria-hidden="true"></span>
    </div>

    <section class="inm-hero">
        <span class="inm-hero-ico" aria-hidden="true"><?= income_type_icon((string) $meta['key']) ?></span>
        <div class="inm-hero-copy">
            <small><?= e($user['member_id']) ?> · <?= e($reportKicker) ?></small>
            <strong><?= currency($grandTotal) ?></strong>
            <p><?= e($reportDesc) ?></p>
        </div>
    </section>

    <div class="inm-stats">
        <article class="inm-stat is-paid">
            <div class="inm-stat-head">
                <span class="inm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg>
                </span>
                <span class="inm-stat-label">Paid</span>
            </div>
            <strong><?= currency($paidSum) ?></strong>
            <small><?= (int) $paidCount ?> entr<?= (int) $paidCount === 1 ? 'y' : 'ies' ?></small>
        </article>
        <article class="inm-stat is-pending">
            <div class="inm-stat-head">
                <span class="inm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="8"/><path d="M12 8v4l2.5 1.5"/></svg>
                </span>
                <span class="inm-stat-label">Pending</span>
            </div>
            <strong><?= currency($pendingSum) ?></strong>
            <small><?= (int) $pendingCount ?> entr<?= (int) $pendingCount === 1 ? 'y' : 'ies' ?></small>
        </article>
        <article class="inm-stat is-total">
            <div class="inm-stat-head">
                <span class="inm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19V9"/><path d="M10 19V5"/><path d="M16 19v-7"/><path d="M22 19V8"/></svg>
                </span>
                <span class="inm-stat-label">Type total</span>
            </div>
            <strong><?= currency($grandTotal) ?></strong>
            <small><?= (int) $allCount ?> record<?= (int) $allCount === 1 ? '' : 's' ?></small>
        </article>
        <article class="inm-stat is-wallet">
            <div class="inm-stat-head">
                <span class="inm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18"/><path d="M16 14h2"/></svg>
                </span>
                <span class="inm-stat-label">Wallet</span>
            </div>
            <strong><?= currency(function_exists('sniper_plan_enabled') && sniper_plan_enabled() ? wallet_balance($pdo, (int) $user['id'], sniper_plan_working_wallet()) + wallet_balance($pdo, (int) $user['id'], sniper_plan_trade_wallet()) : (float) $user['wallet_balance']) ?></strong>
            <small>Available</small>
        </article>
    </div>

    <nav class="inm-switch" aria-label="Income pages">
        <?php foreach ($incomeLinks as $link): ?>
            <a href="<?= e($link['href']) ?>" class="<?= $currentReport === $link['page'] ? 'is-on' : '' ?>"><?= e($link['label']) ?></a>
        <?php endforeach; ?>
    </nav>

    <section class="inm-card up-match-card">
        <?php user_panel_head('blue', ((int) $total) . ' record' . ((int) $total === 1 ? '' : 's'), (string) $reportTitle, 'income'); ?>
        <div class="up-panel-body">
        <form method="get" class="inm-filter">
            <label>
                <span>Status</span>
                <select name="status" onchange="this.form.submit()">
                    <option value="" <?= $statusFilter === '' ? 'selected' : '' ?>>All statuses</option>
                    <?php foreach (['paid', 'pending', 'cancelled'] as $s): ?>
                        <option value="<?= e($s) ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </form>

        <?php if (!$rows): ?>
            <div class="inm-empty">
                <?php if ($statusFilter !== ''): ?>
                    <strong>No <?= e($statusFilter) ?> <?= e(strtolower($reportTitle)) ?></strong>
                    <p>Nothing matches this status filter.</p>
                    <a href="<?= e(basename($_SERVER['PHP_SELF'])) ?>">Show all</a>
                <?php else: ?>
                    <strong>No <?= e(strtolower($reportTitle)) ?> yet</strong>
                    <p>When this income is credited, it will appear here.</p>
                    <a href="income-summary.php">View summary</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="inm-list">
                <?php foreach ($rows as $r):
                    $rowMeta = income_type_meta((string) $r['type']);
                    ?>
                    <article class="inm-row">
                        <div class="inm-row-top">
                            <div>
                                <strong><?= e($rowMeta['label'] ?? ucfirst((string) $r['type'])) ?></strong>
                                <span>#<?= (int) $r['id'] ?><?= !empty($r['from_mid']) ? ' · ' . e($r['from_name'] ?: $r['from_mid']) : ' · System' ?></span>
                            </div>
                            <b><?= currency((float) $r['amount']) ?></b>
                        </div>
                        <p><?= e(income_display_text((string) ($r['description'] ?? '')) ?: '—') ?></p>
                        <div class="inm-row-foot">
                            <?= income_status_pill((string) $r['status']) ?>
                            <time><?= e(app_datetime($r['created_at'], 'd M Y, h:i A')) ?></time>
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
