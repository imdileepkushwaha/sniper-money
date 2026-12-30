<?php
$pageTitle = 'My Income';
require_once __DIR__ . '/../includes/income.php';
require_once __DIR__ . '/includes/header.php';

if (function_exists('sniper_plan_enabled') && sniper_plan_enabled()) {
    sniper_plan_ensure_schema($pdo);
}

$uid = (int) $user['id'];
$types = income_types();
$showWithdrawUi = feature_module_allowed('withdrawals');

$paidTotal = income_sum($pdo, $uid, null, 'paid');
$pendingTotal = income_sum($pdo, $uid, null, 'pending');
$allCount = income_count($pdo, $uid);
$grand = $paidTotal + $pendingTotal;

$typeCards = [];
foreach ($types as $key => $meta) {
    $typeCards[] = [
        'meta' => $meta,
        'paid' => income_sum($pdo, $uid, $key, 'paid'),
        'pending' => income_sum($pdo, $uid, $key, 'pending'),
        'count' => income_count($pdo, $uid, $key),
    ];
}

$recent = [];
try {
    $rs = $pdo->prepare("
        SELECT c.*, fm.member_id AS from_mid, fm.full_name AS from_name
        FROM commissions c
        LEFT JOIN members fm ON fm.id = c.from_member_id
        WHERE c.member_id = ?
          AND " . income_hide_reversed_direct_sql('c') . "
        ORDER BY c.id DESC
        LIMIT 10
    ");
    $rs->execute([$uid]);
    $recent = $rs->fetchAll();
} catch (Throwable $e) {
    $recent = [];
}

$needsActivation = empty($user['package_id']);
$canUpgrade = !$needsActivation && activation_can_upgrade($pdo, $user);
$upgradePending = false;
if (!$needsActivation) {
    $upPending = activation_pending_request($pdo, (int) $user['id']);
    $upgradePending = $upPending && (($upPending['request_type'] ?? '') === 'upgrade');
}

$incomeLinks = income_nav_links();
foreach ($incomeLinks as &$incomeLink) {
    $incomeLink['on'] = $incomeLink['page'] === 'income-summary';
}
unset($incomeLink);
?>
<div class="inm">
    <div class="inm-top">
        <a href="index.php" class="inm-back" aria-label="Back to dashboard">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>My Income</h1>
        <span class="inm-top-spacer" aria-hidden="true"></span>
    </div>

    <section class="inm-hero">
        <span class="inm-hero-ico" aria-hidden="true"><?= income_type_icon('summary') ?></span>
        <div class="inm-hero-copy">
            <small><?= e($user['member_id']) ?> · All income</small>
            <strong><?= currency($grand) ?></strong>
            <p><?= (int) $allCount ?> entries · Paid <?= currency($paidTotal) ?></p>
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
            <strong><?= currency($paidTotal) ?></strong>
            <small>Credited</small>
        </article>
        <article class="inm-stat is-pending">
            <div class="inm-stat-head">
                <span class="inm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="8"/><path d="M12 8v4l2.5 1.5"/></svg>
                </span>
                <span class="inm-stat-label">Pending</span>
            </div>
            <strong><?= currency($pendingTotal) ?></strong>
            <small>Waiting</small>
        </article>
        <article class="inm-stat is-total">
            <div class="inm-stat-head">
                <span class="inm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19V9"/><path d="M10 19V5"/><path d="M16 19v-7"/><path d="M22 19V8"/></svg>
                </span>
                <span class="inm-stat-label">All income</span>
            </div>
            <strong><?= currency($grand) ?></strong>
            <small><?= (int) $allCount ?> entries</small>
        </article>
        <article class="inm-stat is-wallet">
            <div class="inm-stat-head">
                <span class="inm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18"/><path d="M16 14h2"/></svg>
                </span>
                <span class="inm-stat-label">Wallet</span>
            </div>
            <strong><?php
                $incomeWalletShow = (float) $user['wallet_balance'];
                if (function_exists('sniper_plan_enabled') && sniper_plan_enabled()) {
                    require_once __DIR__ . '/../includes/wallet.php';
                    $incomeWalletShow = wallet_balance($pdo, $uid, sniper_plan_working_wallet())
                        + wallet_balance($pdo, $uid, sniper_plan_trade_wallet());
                }
                echo currency($incomeWalletShow);
            ?></strong>
            <small>Available</small>
        </article>
    </div>

    <nav class="inm-switch" aria-label="Income pages">
        <?php foreach ($incomeLinks as $link): ?>
            <a href="<?= e($link['href']) ?>" class="<?= $link['on'] ? 'is-on' : '' ?>"><?= e($link['label']) ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if ($showWithdrawUi): ?>
    <a href="withdrawal-fund.php" class="inm-withdraw">Withdraw</a>
    <?php endif; ?>

    <section class="inm-card up-match-card">
        <?php user_panel_head('blue', 'Shortcuts', 'Income pages', 'grid'); ?>
        <div class="up-panel-body">
        <div class="inm-links">
            <a href="income-referral.php" class="inm-link tone-green">
                <span class="inm-link-ico" aria-hidden="true"><?= income_type_icon('referral') ?></span>
                <span>
                    <strong><?= (function_exists('sniper_plan_enabled') && sniper_plan_enabled()) ? 'Direct income' : 'Referral income' ?></strong>
                    <small><?= (function_exists('sniper_plan_enabled') && sniper_plan_enabled()) ? 'Daily direct credits' : 'Direct sponsor credits' ?></small>
                </span>
                <b><?= currency(income_sum($pdo, $uid, 'referral', 'paid') + income_sum($pdo, $uid, 'referral', 'pending')) ?></b>
            </a>
            <a href="income-level.php" class="inm-link tone-purple">
                <span class="inm-link-ico" aria-hidden="true"><?= income_type_icon('level') ?></span>
                <span>
                    <strong>Level income</strong>
                    <small>Generation credits</small>
                </span>
                <b><?= currency(income_sum($pdo, $uid, 'level', 'paid') + income_sum($pdo, $uid, 'level', 'pending')) ?></b>
            </a>
            <a href="income-salary.php" class="inm-link tone-gold">
                <span class="inm-link-ico" aria-hidden="true"><?= income_type_icon('salary') ?></span>
                <span>
                    <strong>Salary income</strong>
                    <small>Weekly slab salary</small>
                </span>
                <b><?= currency(income_sum($pdo, $uid, 'salary', 'paid') + income_sum($pdo, $uid, 'salary', 'pending')) ?></b>
            </a>
            <a href="income-trade.php" class="inm-link tone-blue">
                <span class="inm-link-ico" aria-hidden="true"><?= income_type_icon('trade_margin') ?></span>
                <span>
                    <strong>Daily ROI</strong>
                    <small>Daily ROI credits</small>
                </span>
                <b><?= currency(income_sum($pdo, $uid, 'trade_margin', 'paid') + income_sum($pdo, $uid, 'trade_margin', 'pending')) ?></b>
            </a>
        </div>
        </div>
    </section>

    <section class="inm-card up-match-card">
        <?php user_panel_head('green', 'Breakdown', 'By type', 'income'); ?>
        <div class="up-panel-body">
        <div class="inm-types">
            <?php foreach ($typeCards as $card):
                $m = $card['meta'];
                if (($m['key'] ?? '') === 'other') {
                    continue;
                }
                $totalType = $card['paid'] + $card['pending'];
                ?>
                <a href="<?= e($m['file']) ?>" class="inm-type tone-<?= e($m['tone']) ?>">
                    <span class="inm-type-ico" aria-hidden="true"><?= income_type_icon((string) $m['key']) ?></span>
                    <span class="inm-type-copy">
                        <strong><?= e($m['label']) ?></strong>
                        <small><?= (int) $card['count'] ?> rows · Paid <?= currency($card['paid']) ?></small>
                    </span>
                    <b><?= currency($totalType) ?></b>
                </a>
            <?php endforeach; ?>
        </div>
        </div>
    </section>

    <section class="inm-card up-match-card">
        <?php user_panel_head('gold', 'Latest', 'Recent income', 'clock'); ?>
        <div class="up-panel-body">
        <?php if (!$recent): ?>
            <div class="inm-empty">
                <?php if ($needsActivation): ?>
                    <strong>No income records yet</strong>
                    <p>Activate your plan and grow your team to start earning.</p>
                    <a href="activate.php">Activate Account</a>
                <?php elseif ($canUpgrade || $upgradePending): ?>
                    <strong>No income records yet</strong>
                    <p>Grow your team to earn, or upgrade your plan.</p>
                    <a href="activate.php"><?= $upgradePending ? 'View Upgrade' : 'Upgrade Plan' ?></a>
                <?php else: ?>
                    <strong>No income records yet</strong>
                    <p>Share your referral links and grow your team to start earning.</p>
                    <a href="my-direct.php">View Directs</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="inm-list">
                <?php foreach ($recent as $r):
                    if ((string) $r['type'] === 'other') {
                        continue;
                    }
                    $tMeta = income_type_meta((string) $r['type']);
                    ?>
                    <article class="inm-row">
                        <div class="inm-row-top">
                            <div>
                                <strong><?= e($tMeta['label'] ?? ucfirst((string) $r['type'])) ?></strong>
                                <span>#<?= (int) $r['id'] ?><?= !empty($r['from_mid']) ? ' · ' . e($r['from_mid']) : '' ?></span>
                            </div>
                            <b><?= currency((float) $r['amount']) ?></b>
                        </div>
                        <div class="inm-row-foot">
                            <?= income_status_pill((string) $r['status']) ?>
                            <time><?= e(app_datetime($r['created_at'], 'd M Y, h:i A')) ?></time>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        </div>
    </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
