<?php
$pageTitle = 'Dashboard';
require_once __DIR__ . '/../includes/closing.php';
require_once __DIR__ . '/../includes/activation.php';
require_once __DIR__ . '/includes/header.php';

$showBinaryUi = plan_uses_binary();
$showWithdrawUi = feature_module_allowed('withdrawals');
$featActivations = feature_module_allowed('activations');
$featProducts = feature_module_allowed('products');
$productActivates = feature_enabled('feature_product_activates_package');
$directCount = 0;
try {
    $ds = $pdo->prepare('SELECT COUNT(*) FROM members WHERE sponsor_id = ?');
    $ds->execute([(int) $user['id']]);
    $directCount = (int) $ds->fetchColumn();
} catch (Throwable $e) {
    $directCount = 0;
}

$sniperDash = function_exists('sniper_plan_enabled') && sniper_plan_enabled();
$dashPackageAmt = 0.0;
$dashAvailable = 0.0;
$dashDailyReturn = 0.0;
$dashPayout = 0.0;
$dashDirectTeam = $directCount;
$dashTotalTeam = 0;
$dashDirectBiz = 0.0;
$dashTeamBiz = 0.0;
$dashMarginRate = 0.0;
$dashLevelsOpen = 0;
$dashRepurchaseDue = '';
$dashDueLabel = '—';
$dashDaysLeftLabel = '';
$dashIncomePaused = false;
$dashBooster = 'Base rate';
if ($sniperDash) {
    $uidDash = (int) $user['id'];
    sniper_plan_ensure_schema($pdo);
    $planDash = sniper_plan_load($pdo, $uidDash);
    if ($planDash) {
        sniper_plan_refresh_member_state($pdo, $uidDash);
        $planDash = sniper_plan_load($pdo, $uidDash) ?: $planDash;
    }
    $dashPackageAmt = (float) ($planDash['principal_amount'] ?? 0);
    if ($dashPackageAmt <= 0 && !empty($user['package_id'])) {
        try {
            $pkgAmt = $pdo->prepare('SELECT amount FROM packages WHERE id = ? LIMIT 1');
            $pkgAmt->execute([(int) $user['package_id']]);
            $dashPackageAmt = (float) ($pkgAmt->fetchColumn() ?: 0);
        } catch (Throwable $e) {
            $dashPackageAmt = 0.0;
        }
    }
    $tradeKey = sniper_plan_trade_wallet();
    $workKey = sniper_plan_working_wallet();
    $dashAvailable = (float) wallet_balance($pdo, $uidDash, $tradeKey);
    if ($workKey !== $tradeKey) {
        $dashAvailable += (float) wallet_balance($pdo, $uidDash, $workKey);
    }
    $dashDailyReturn = (float) ($planDash['trade_earned'] ?? 0);
    if ($dashDailyReturn <= 0) {
        try {
            $tm = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM commissions WHERE member_id = ? AND type = 'trade_margin' AND status = 'paid'");
            $tm->execute([$uidDash]);
            $dashDailyReturn = (float) $tm->fetchColumn();
        } catch (Throwable $e) {
            $dashDailyReturn = 0.0;
        }
    }
    try {
        $ps = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM withdrawals WHERE member_id = ? AND status IN ('approved','paid')");
        $ps->execute([$uidDash]);
        $dashPayout = (float) $ps->fetchColumn();
    } catch (Throwable $e) {
        $dashPayout = 0.0;
    }
    $dashDirectTeam = sniper_plan_count_directs($pdo, $uidDash);
    $dashTotalTeam = sniper_plan_team_count($pdo, $uidDash);
    $dashDirectBiz = sniper_plan_direct_business($pdo, $uidDash);
    $dashTeamBiz = sniper_plan_team_business($pdo, $uidDash);
    $dashMarginRate = (float) ($planDash['margin_rate'] ?? sniper_plan_float('sniper_daily_margin_percent', 0.50));
    $dashLevelsOpen = (int) ($planDash['levels_open'] ?? 0);
    $dashRepurchaseDue = (string) ($planDash['repurchase_due_at'] ?? '');
    $dashIncomePaused = (int) ($planDash['income_paused'] ?? 0) === 1;
    $dashDueLabel = '—';
    $dashDaysLeftLabel = '';
    if ($dashRepurchaseDue !== '') {
        $dueTs = strtotime($dashRepurchaseDue);
        $dashDueLabel = $dueTs ? date('d M Y', $dueTs) : $dashRepurchaseDue;
        $dueEndTs = strtotime($dashRepurchaseDue . ' 23:59:59');
        if ($dueEndTs) {
            $daysLeft = (int) floor(($dueEndTs - time()) / 86400);
            if ($dashIncomePaused) {
                $dashDaysLeftLabel = 'Income paused';
            } elseif ($daysLeft > 1) {
                $dashDaysLeftLabel = $daysLeft . ' days left';
            } elseif ($daysLeft === 1) {
                $dashDaysLeftLabel = '1 day left';
            } elseif ($daysLeft === 0) {
                $dashDaysLeftLabel = 'Due today';
            } else {
                $dashDaysLeftLabel = 'Overdue';
            }
        }
    }
    if (!empty($planDash['team_booster_at'])) {
        $dashBooster = 'Team booster';
    } elseif (!empty($planDash['booster1_at'])) {
        $dashBooster = 'Booster 1';
    } else {
        $dashBooster = 'Base rate';
    }
}

$dashSalary = null;
$dashSalaryPct = static function (float $have, float $need): int {
    if ($need <= 0) {
        return 100;
    }
    return (int) max(0, min(100, floor(($have / $need) * 100)));
};
if ($sniperDash) {
    $dashSalary = sniper_plan_salary_progress($pdo, (int) $user['id']);
}

$dashBoosters = [];
$dashBoostParts = static function (int $endTs): array {
    $left = max(0, $endTs - time());
    return [
        'days' => intdiv($left, 86400),
        'hours' => intdiv($left % 86400, 3600),
        'mins' => intdiv($left % 3600, 60),
        'secs' => $left % 60,
        'open' => $endTs > time(),
    ];
};
if ($sniperDash) {
    $activatedAt = (string) ($planDash['activated_at'] ?? '');
    $activatedTs = $activatedAt !== '' ? strtotime($activatedAt) : false;
    $b1Days = max(1, sniper_plan_int('sniper_booster1_days', 7));
    $b1Mult = max(1.0, sniper_plan_float('sniper_booster1_direct_multiple', 2));
    $b1Rate = sniper_plan_float('sniper_booster1_margin_percent', 1);
    $tbDays = max(1, sniper_plan_int('sniper_team_booster_days', 15));
    $tbDirects = max(1, sniper_plan_int('sniper_team_booster_directs', 5));
    $tbBiz = sniper_plan_float('sniper_team_booster_team_business', 5000);
    $tbRate = sniper_plan_float('sniper_team_booster_margin_percent', 2);
    $principalNow = (float) ($planDash['principal_amount'] ?? $dashPackageAmt);
    $b1Need = round($principalNow * $b1Mult, 2);
    $b1Have = (float) $dashDirectBiz;
    $b1End = $activatedTs ? ($activatedTs + (($b1Days + 1) * 86400)) : 0;
    $tbEnd = $activatedTs ? ($activatedTs + (($tbDays + 1) * 86400)) : 0;
    $b1Done = !empty($planDash['booster1_at']);
    $tbDone = !empty($planDash['team_booster_at']);
    $b1Parts = $dashBoostParts($b1End);
    $tbParts = $dashBoostParts($tbEnd);
    $hasPlanBoost = !empty($planDash) && $activatedTs;

    $b1Status = 'Invest to start';
    $b1Tone = 'locked';
    if ($hasPlanBoost && $b1Done) {
        $b1Status = 'Achieved';
        $b1Tone = 'done';
    } elseif ($hasPlanBoost && $b1Parts['open']) {
        $b1Status = 'Time left';
        $b1Tone = 'live';
    } elseif ($hasPlanBoost) {
        $b1Status = 'Window closed';
        $b1Tone = 'closed';
    }

    $tbStatus = 'Invest to start';
    $tbTone = 'locked';
    if ($hasPlanBoost && $tbDone) {
        $tbStatus = 'Achieved';
        $tbTone = 'done';
    } elseif ($hasPlanBoost && !$b1Done) {
        $tbStatus = $tbParts['open'] ? 'Needs Booster 1' : 'Window closed';
        $tbTone = $tbParts['open'] ? 'wait' : 'closed';
    } elseif ($hasPlanBoost && $tbParts['open']) {
        $tbStatus = 'Time left';
        $tbTone = 'live';
    } elseif ($hasPlanBoost) {
        $tbStatus = 'Window closed';
        $tbTone = 'closed';
    }

    $dashBoosters = [
        [
            'key' => 'b1',
            'title' => 'Booster 1',
            'rate' => rtrim(rtrim(number_format($b1Rate, 2, '.', ''), '0'), '.') . '%',
            'window' => $b1Days . '-day window',
            'status' => $b1Status,
            'tone' => $b1Tone,
            'end' => $b1End,
            'parts' => $b1Parts,
            'running' => $hasPlanBoost && $b1Parts['open'],
            'hint' => 'Direct business ' . rtrim(rtrim(number_format($b1Mult, 2, '.', ''), '0'), '.') . '× of your fund',
            'meters' => [
                [
                    'label' => 'Direct business',
                    'value' => strip_tags(currency($b1Have)) . ' / ' . strip_tags(currency($b1Need)),
                    'pct' => $dashSalaryPct($b1Have, $b1Need),
                ],
            ],
        ],
        [
            'key' => 'tb',
            'title' => 'Team booster',
            'rate' => rtrim(rtrim(number_format($tbRate, 2, '.', ''), '0'), '.') . '%',
            'window' => $tbDays . '-day window',
            'status' => $tbStatus,
            'tone' => $tbTone,
            'end' => $tbEnd,
            'parts' => $tbParts,
            'running' => $hasPlanBoost && $tbParts['open'],
            'hint' => 'Starts after Booster 1',
            'meters' => [
                [
                    'label' => 'Directs',
                    'value' => (int) $dashDirectTeam . ' / ' . $tbDirects,
                    'pct' => $dashSalaryPct((float) $dashDirectTeam, (float) $tbDirects),
                ],
                [
                    'label' => 'Team business',
                    'value' => strip_tags(currency((float) $dashTeamBiz)) . ' / ' . strip_tags(currency($tbBiz)),
                    'pct' => $dashSalaryPct((float) $dashTeamBiz, $tbBiz),
                ],
            ],
        ],
    ];
}

$needsActivation = empty($user['package_id']);
$actPending = $featActivations ? activation_pending_request($pdo, (int) $user['id']) : null;
$canUpgrade = $featActivations && !$needsActivation && activation_can_upgrade($pdo, $user);
$upgradePending = $actPending && (($actPending['request_type'] ?? '') === 'upgrade');
$showUpgradeCta = $canUpgrade || $upgradePending;
$showActivateCta = $needsActivation && $featActivations;
$showShopActivateHint = $needsActivation && !$featActivations && $productActivates && $featProducts;
$sniperInvest = activation_sniper_amount_mode();
$investHref = $sniperInvest ? 'invest-fund.php' : 'activate.php';
$investCtaLabel = $sniperInvest
    ? ($actPending ? 'View Request' : 'Invest Fund')
    : ($actPending ? 'View Request' : 'Activate Account');
$investNowLabel = $sniperInvest
    ? ($actPending ? 'View Request' : 'Invest Now')
    : ($actPending ? 'View Request' : 'Activate Now');
$upgradeCtaLabel = $upgradePending ? 'View Upgrade' : 'Upgrade Plan';
// Sniper: no upgrade ladder — always Invest Fund (first or add capital)
$showUpgradeCta = $sniperInvest ? false : $showUpgradeCta;
$showInvestAlways = $sniperInvest && $featActivations;
$activateBannerTitle = $sniperInvest
    ? ($actPending ? 'Invest under review' : 'Invest your fund')
    : ($actPending ? 'Activation under review' : 'Activate your account');
$activateBannerBody = $sniperInvest
    ? ($actPending
        ? 'Your invest payment is with admin. It will post after verification.'
        : 'Enter any multiple of ' . sniper_plan_int('sniper_joining_multiple', 100) . ' USDT. Additional invests add full amount to your fund.')
    : ($actPending
        ? 'Your payment is with the admin team. You will get Active status once it is verified.'
        : 'Choose a package and pay to unlock earnings.');
$productMinActivate = product_activate_min_amount();
$productOnly = feature_product_only_activation();
$shopActivateHref = $showShopActivateHint ? product_shop_activation_cta_href($pdo, $user) : 'purchase-product.php';
$shopActivateNeedsTopup = $showShopActivateHint && str_contains($shopActivateHref, 'wallet-topup');
$shopActivateNeedsTransfer = $showShopActivateHint && str_contains($shopActivateHref, 'wallet-transfer');
$shopActivateCopy = $shopActivateNeedsTopup
    ? 'First add money to your Topup Wallet. After admin approval, transfer to Shopping Wallet and buy a product to activate.'
    : ($shopActivateNeedsTransfer
        ? 'Transfer your Topup balance to Shopping Wallet, then buy a product to activate your ID.'
        : ($productOnly
            ? ($productMinActivate > 0
                ? 'Buy a product priced at least ' . strip_tags(currency($productMinActivate)) . ' to activate your ID.'
                : 'Buy any product from the shop to activate your ID.')
            : ($productMinActivate > 0
                ? 'Buy a product priced at least ' . strip_tags(currency($productMinActivate)) . ' (with a linked package) to activate your ID.'
                : 'Buy an eligible product from the shop to activate your package and unlock earnings.')));
$shopActivateBtn = $shopActivateNeedsTopup ? 'Add Money' : ($shopActivateNeedsTransfer ? 'Transfer to Shopping' : 'Open Shop');

$leftBv = (float) ($user['left_bv'] ?? 0);
$rightBv = (float) ($user['right_bv'] ?? 0);
$pairBv = closing_pair_bv();
$flush = max(0, (int) setting('binary_flush_pairs', '0'));
$openMatch = closing_compute_match($leftBv, $rightBv, $pairBv, $flush);
$openPairs = (float) ($openMatch['pairs'] ?? 0);

$newsItems = [];
try {
    $newsItems = $pdo->query("
        SELECT title, content, published_at
        FROM news
        WHERE status = 'active'
        ORDER BY COALESCE(published_at, '1970-01-01') DESC, id DESC
        LIMIT 6
    ")->fetchAll();
} catch (Throwable $e) {
    $newsItems = [];
}
?>
<?php if ($showActivateCta): ?>
<section class="up-activate-banner">
    <div class="up-activate-copy">
        <span class="up-activate-kicker"><?= $actPending ? 'Pending approval' : 'Action required' ?></span>
        <h2><?= e($activateBannerTitle) ?></h2>
        <p><?= e($activateBannerBody) ?></p>
        <div class="up-activate-actions">
            <a href="<?= e($investHref) ?>" class="up-btn up-btn-primary"><?= e($investNowLabel) ?></a>
            <a href="profile.php" class="up-btn up-btn-outline up-activate-ghost">View Profile</a>
        </div>
    </div>
    <div class="up-activate-visual" aria-hidden="true">
        <span class="up-activate-ico">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>
        </span>
        <strong><?= $actPending ? 'Pending' : 'Inactive' ?></strong>
        <small><?= $actPending ? 'Awaiting admin' : 'No package assigned' ?></small>
    </div>
</section>
<?php elseif ($showShopActivateHint): ?>
<section class="up-activate-banner">
    <div class="up-activate-copy">
        <span class="up-activate-kicker">Action required</span>
        <h2>Activate via product purchase</h2>
        <p><?= e($shopActivateCopy) ?></p>
        <div class="up-activate-actions">
            <a href="<?= e($shopActivateHref) ?>" class="up-btn up-btn-primary"><?= e($shopActivateBtn) ?></a>
            <a href="profile.php" class="up-btn up-btn-outline up-activate-ghost">View Profile</a>
        </div>
    </div>
    <div class="up-activate-visual" aria-hidden="true">
        <span class="up-activate-ico">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 6h15l-1.5 9h-12z"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/><path d="M6 6L5 3H2"/></svg>
        </span>
        <strong>Inactive</strong>
        <small>Shop to activate</small>
    </div>
</section>
<?php elseif ($showUpgradeCta): ?>
<section class="up-activate-banner">
    <div class="up-activate-copy">
        <span class="up-activate-kicker"><?= $upgradePending ? 'Pending approval' : 'Grow further' ?></span>
        <h2><?= $upgradePending ? 'Upgrade under review' : 'Upgrade your plan' ?></h2>
        <p><?= $upgradePending
            ? 'Your difference payment is with admin. Your package will update after verification.'
            : 'Move to a higher package and pay only the difference amount — not the full package price.' ?></p>
        <div class="up-activate-actions">
            <a href="<?= e($investHref) ?>" class="up-btn up-btn-primary"><?= $upgradePending ? 'View Request' : 'Upgrade Now' ?></a>
            <a href="profile.php" class="up-btn up-btn-outline up-activate-ghost">View Profile</a>
        </div>
    </div>
    <div class="up-activate-visual" aria-hidden="true">
        <span class="up-activate-ico">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 19V5"/><path d="M5 12l7-7 7 7"/></svg>
        </span>
        <strong><?= $upgradePending ? 'Pending' : 'Upgrade' ?></strong>
        <small><?= $upgradePending ? 'Awaiting admin' : 'Difference only' ?></small>
    </div>
</section>
<?php endif; ?>

<?php if ($sniperDash): ?>
<div class="up-stats">
    <article class="up-stat g-blue">
        <div class="up-stat-bg" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg>
        </div>
        <div class="up-stat-inner">
            <span class="up-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg>
            </span>
            <div class="up-stat-copy">
                <div class="up-stat-label">Package</div>
                <div class="up-stat-value"><?= currency($dashPackageAmt) ?></div>
                <div class="up-stat-foot">
                    <?php if ($showActivateCta || ($showInvestAlways && $needsActivation)): ?>
                        <a href="<?= e($investHref) ?>" style="color:inherit;font-weight:800;text-decoration:underline"><?= $actPending ? 'Pending →' : 'Invest →' ?></a>
                    <?php else: ?>
                        <span>fund</span> Invested
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </article>
    <article class="up-stat g-green">
        <div class="up-stat-bg" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
        </div>
        <div class="up-stat-inner">
            <span class="up-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
            </span>
            <div class="up-stat-copy">
                <div class="up-stat-label">Available Balance</div>
                <div class="up-stat-value"><?= currency($dashAvailable) ?></div>
                <div class="up-stat-foot"><a href="wallet.php">All wallets</a></div>
            </div>
        </div>
    </article>
    <article class="up-stat g-orange">
        <div class="up-stat-bg" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 17l6-6 4 4 8-8"/><path d="M14 7h7v7"/></svg>
        </div>
        <div class="up-stat-inner">
            <span class="up-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 17l6-6 4 4 8-8"/><path d="M14 7h7v7"/></svg>
            </span>
            <div class="up-stat-copy">
                <div class="up-stat-label">Daily Return</div>
                <div class="up-stat-value"><?= currency($dashDailyReturn) ?></div>
                <div class="up-stat-foot"><span>roi</span> Earned</div>
            </div>
        </div>
    </article>
    <article class="up-stat g-purple">
        <div class="up-stat-bg" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 1v22"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>
        </div>
        <div class="up-stat-inner">
            <span class="up-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 1v22"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>
            </span>
            <div class="up-stat-copy">
                <div class="up-stat-label">Payout</div>
                <div class="up-stat-value"><?= currency($dashPayout) ?></div>
                <div class="up-stat-foot">
                    <?php if ($showWithdrawUi): ?>
                        <a href="withdrawal-report.php" style="color:inherit;font-weight:800;text-decoration:underline">Withdrawn →</a>
                    <?php else: ?>
                        <span>out</span> Withdrawn
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </article>
    <article class="up-stat g-blue">
        <div class="up-stat-bg" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="5" r="2"/><circle cx="5" cy="19" r="2"/><circle cx="19" cy="19" r="2"/><path d="M12 7v4M12 11L5 17M12 11l7 6"/></svg>
        </div>
        <div class="up-stat-inner">
            <span class="up-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="5" r="2"/><circle cx="5" cy="19" r="2"/><circle cx="19" cy="19" r="2"/><path d="M12 7v4M12 11L5 17M12 11l7 6"/></svg>
            </span>
            <div class="up-stat-copy">
                <div class="up-stat-label">Direct Team</div>
                <div class="up-stat-value"><?= (int) $dashDirectTeam ?></div>
                <div class="up-stat-foot"><span>team</span> Referrals</div>
            </div>
        </div>
    </article>
    <article class="up-stat g-green">
        <div class="up-stat-bg" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>
        </div>
        <div class="up-stat-inner">
            <span class="up-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>
            </span>
            <div class="up-stat-copy">
                <div class="up-stat-label">Total Team</div>
                <div class="up-stat-value"><?= (int) $dashTotalTeam ?></div>
                <div class="up-stat-foot"><span>team</span> Downline</div>
            </div>
        </div>
    </article>
    <article class="up-stat g-orange">
        <div class="up-stat-bg" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12"/><path d="M6 8h12"/><path d="m6 13 8.5 8"/><path d="M6 13h3"/><path d="M9 13c6.667 0 6.667-10 0-10"/></svg>
        </div>
        <div class="up-stat-inner">
            <span class="up-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12"/><path d="M6 8h12"/><path d="m6 13 8.5 8"/><path d="M6 13h3"/><path d="M9 13c6.667 0 6.667-10 0-10"/></svg>
            </span>
            <div class="up-stat-copy">
                <div class="up-stat-label">Direct Business</div>
                <div class="up-stat-value"><?= currency($dashDirectBiz) ?></div>
                <div class="up-stat-foot"><span>biz</span> Direct</div>
            </div>
        </div>
    </article>
    <article class="up-stat g-purple">
        <div class="up-stat-bg" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v2"/><path d="M2 13h20"/></svg>
        </div>
        <div class="up-stat-inner">
            <span class="up-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v2"/><path d="M2 13h20"/></svg>
            </span>
            <div class="up-stat-copy">
                <div class="up-stat-label">Team Business</div>
                <div class="up-stat-value"><?= currency($dashTeamBiz) ?></div>
                <div class="up-stat-foot"><span>biz</span> Team</div>
            </div>
        </div>
    </article>
</div>
<?php else: ?>
<div class="up-stats">
    <article class="up-stat g-blue">
        <div class="up-stat-bg" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
        </div>
        <div class="up-stat-inner">
            <span class="up-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
            </span>
            <div class="up-stat-copy">
                <div class="up-stat-label">Income Wallet</div>
                <div class="up-stat-value"><?= currency((float) $user['wallet_balance']) ?></div>
                <div class="up-stat-foot"><a href="wallet.php">All wallets</a> · Available payout</div>
            </div>
        </div>
    </article>
    <article class="up-stat g-green">
        <div class="up-stat-bg" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12"/><path d="M6 8h12"/><path d="m6 13 8.5 8"/><path d="M6 13h3"/><path d="M9 13c6.667 0 6.667-10 0-10"/></svg>
        </div>
        <div class="up-stat-inner">
            <span class="up-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12"/><path d="M6 8h12"/><path d="m6 13 8.5 8"/><path d="M6 13h3"/><path d="M9 13c6.667 0 6.667-10 0-10"/></svg>
            </span>
            <div class="up-stat-copy">
                <div class="up-stat-label">Total Earnings</div>
                <div class="up-stat-value"><?= currency((float) $user['total_earnings']) ?></div>
                <div class="up-stat-foot"><span>+ income</span> Lifetime total</div>
            </div>
        </div>
    </article>
    <article class="up-stat g-orange">
        <div class="up-stat-bg" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="5" r="2"/><circle cx="5" cy="19" r="2"/><circle cx="19" cy="19" r="2"/><path d="M12 7v4M12 11L5 17M12 11l7 6"/></svg>
        </div>
        <div class="up-stat-inner">
            <span class="up-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="5" r="2"/><circle cx="5" cy="19" r="2"/><circle cx="19" cy="19" r="2"/><path d="M12 7v4M12 11L5 17M12 11l7 6"/></svg>
            </span>
            <div class="up-stat-copy">
                <?php if ($showBinaryUi): ?>
                <div class="up-stat-label">Left / Right</div>
                <div class="up-stat-value"><?= (int) $user['left_count'] ?> / <?= (int) $user['right_count'] ?></div>
                <div class="up-stat-foot"><span>team</span> Binary count</div>
                <?php else: ?>
                <div class="up-stat-label">Direct Team</div>
                <div class="up-stat-value"><?= (int) $directCount ?></div>
                <div class="up-stat-foot"><span>team</span> Referrals</div>
                <?php endif; ?>
            </div>
        </div>
    </article>
    <article class="up-stat g-purple">
        <div class="up-stat-bg" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg>
        </div>
        <div class="up-stat-inner">
            <span class="up-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg>
            </span>
            <div class="up-stat-copy">
                <div class="up-stat-label">Package</div>
                <div class="up-stat-value is-sm"><?= e($user['package_name'] ?? ($needsActivation ? 'Not activated' : '—')) ?></div>
                <div class="up-stat-foot">
                    <?php if ($showActivateCta): ?>
                        <a href="<?= e($investHref) ?>" style="color:inherit;font-weight:800;text-decoration:underline"><?= $actPending ? 'Pending →' : (activation_sniper_amount_mode() ? 'Invest →' : 'Activate →') ?></a>
                    <?php elseif ($showShopActivateHint): ?>
                        <a href="<?= e($shopActivateHref) ?>" style="color:inherit;font-weight:800;text-decoration:underline"><?= $shopActivateNeedsTopup ? 'Add Money →' : ($shopActivateNeedsTransfer ? 'Transfer →' : 'Shop →') ?></a>
                    <?php elseif ($showUpgradeCta): ?>
                        <a href="<?= e($investHref) ?>" style="color:inherit;font-weight:800;text-decoration:underline"><?= $upgradePending ? 'Pending →' : 'Upgrade →' ?></a>
                    <?php else: ?>
                        <span>plan</span> Active package
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </article>
</div>
<?php endif; ?>

<?php if ($showBinaryUi): ?>
<div class="up-stats up-stats-bv">
    <article class="up-stat g-mint">
        <div class="up-stat-inner">
            <span class="up-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
            </span>
            <div class="up-stat-copy">
                <div class="up-stat-label">Left BV</div>
                <div class="up-stat-value"><?= number_format($leftBv, 0) ?></div>
                <div class="up-stat-foot"><span>volume</span> Left leg</div>
            </div>
        </div>
    </article>
    <article class="up-stat g-coral">
        <div class="up-stat-inner">
            <span class="up-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
            </span>
            <div class="up-stat-copy">
                <div class="up-stat-label">Right BV</div>
                <div class="up-stat-value"><?= number_format($rightBv, 0) ?></div>
                <div class="up-stat-foot"><span>volume</span> Right leg</div>
            </div>
        </div>
    </article>
    <article class="up-stat g-teal">
        <div class="up-stat-inner">
            <span class="up-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M8 12h8M12 8v8"/></svg>
            </span>
            <div class="up-stat-copy">
                <div class="up-stat-label">Open Pairs</div>
                <div class="up-stat-value"><?= number_format($openPairs, $openPairs == floor($openPairs) ? 0 : 2) ?></div>
                <div class="up-stat-foot"><span>match</span> BV <?= number_format((float) ($openMatch['matched_bv'] ?? 0), 0) ?></div>
            </div>
        </div>
    </article>
    <article class="up-stat g-slate">
        <div class="up-stat-inner">
            <span class="up-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83"/></svg>
            </span>
            <div class="up-stat-copy">
                <div class="up-stat-label">Pair Size</div>
                <div class="up-stat-value"><?= number_format($pairBv, 0) ?></div>
                <div class="up-stat-foot"><span>BV</span> Per pair</div>
            </div>
        </div>
    </article>
</div>
<?php endif; ?>

<?php
$dashInvestHref = $investHref;
$dashInvestLabel = $sniperInvest ? ($actPending ? 'View Request' : 'Invest Fund') : $investCtaLabel;
if ($showShopActivateHint) {
    $dashInvestHref = $shopActivateHref;
    $dashInvestLabel = $shopActivateBtn;
} elseif ($showUpgradeCta) {
    $dashInvestLabel = $upgradeCtaLabel;
}
$showDashInvest = $showActivateCta || $showInvestAlways || $showShopActivateHint || $showUpgradeCta;
?>
<?php if ($showDashInvest): ?>
<a href="<?= e($dashInvestHref) ?>" class="up-dash-invest">
    <span><?= e($dashInvestLabel) ?></span>
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>
</a>
<?php endif; ?>

<?php if ($sniperDash && !empty($planDash)): ?>
<section class="up-card up-panel-card up-match-card up-plan-status<?= $dashIncomePaused ? ' is-paused' : '' ?>">
    <?php
    user_panel_head(
        $dashIncomePaused ? 'coral' : 'gold',
        'Plan',
        'Plan status',
        'income',
        '<a class="up-panel-action" href="repurchase.php">' . ($dashIncomePaused ? 'Repurchase now' : 'Repurchase') . '</a>'
    );
    ?>
    <div class="up-panel-body">
        <div class="up-plan-status-bar">
            <span class="up-plan-pill<?= $dashIncomePaused ? ' is-paused' : '' ?>"><?= $dashIncomePaused ? 'Paused' : 'Active' ?></span>
            <?php if ($dashDaysLeftLabel !== ''): ?>
                <span class="up-plan-days"><?= e($dashDaysLeftLabel) ?></span>
            <?php endif; ?>
        </div>
        <div class="up-plan-status-grid">
            <div class="is-rate">
                <span class="up-plan-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3v18"/><path d="M7 8h7.5a2.5 2.5 0 010 5H9a2.5 2.5 0 000 5h8"/></svg>
                </span>
                <div>
                    <small>Daily rate</small>
                    <b><?= e(rtrim(rtrim(number_format($dashMarginRate, 2, '.', ''), '0'), '.')) ?>%</b>
                </div>
            </div>
            <div class="is-booster">
                <span class="up-plan-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M13 2L4 14h7l-1 8 10-14h-7l0-6z"/></svg>
                </span>
                <div>
                    <small>Booster</small>
                    <b><?= e($dashBooster) ?></b>
                </div>
            </div>
            <div class="is-levels">
                <span class="up-plan-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19h16"/><path d="M7 15V9"/><path d="M12 15V5"/><path d="M17 15v-3"/></svg>
                </span>
                <div>
                    <small>Levels open</small>
                    <b><?= (int) $dashLevelsOpen ?></b>
                </div>
            </div>
            <div class="is-due">
                <span class="up-plan-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/></svg>
                </span>
                <div>
                    <small>Repurchase due</small>
                    <b><?= e($dashDueLabel) ?></b>
                </div>
            </div>
        </div>
        <?php if ($dashIncomePaused): ?>
            <p>Income is paused. Complete repurchase to resume.</p>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<?php if ($sniperDash && is_array($dashSalary)): ?>
<?php
$salActive = $dashSalary['active'] ?? null;
$salNext = $dashSalary['next'] ?? null;
$salHasPlan = !empty($dashSalary['has_plan']);
$salPaused = !empty($dashSalary['income_paused']);
$salHeroRank = 'Rank';
$salHeroState = 'Start your salary rank';
$salHeroPay = 'Track team, business and weekly salary';
$salHeroPayHtml = false;
$salWeekPct = 0;
if ($salActive) {
    $salHeroRank = 'Rank ' . (int) $salActive['rank'];
    $salHeroState = $salPaused ? 'Paused' : 'Running';
    $salHeroPay = currency((float) $salActive['weekly_amount']) . ' / week';
    $salHeroPayHtml = true;
    $salWeekPct = $dashSalaryPct((float) $salActive['weeks_paid'], (float) $salActive['weeks_total']);
} elseif ($salNext && !empty($salNext['qualified']) && $salHasPlan && !$salPaused) {
    $salHeroRank = 'Rank ' . (int) $salNext['rank'];
    $salHeroState = 'Ready to achieve';
    $salHeroPay = 'Salary starts on plan update';
} elseif ($salNext) {
    $salHeroRank = 'Rank ' . (int) $salNext['rank'];
    $salHeroState = 'Next target';
    $salHeroPay = currency((float) $salNext['salary']) . ' / week';
    $salHeroPayHtml = true;
} elseif ((int) ($dashSalary['achieved'] ?? 0) >= (int) ($dashSalary['total'] ?? 0) && (int) ($dashSalary['total'] ?? 0) > 0) {
    $salHeroRank = 'Complete';
    $salHeroState = 'All ranks achieved';
    $salHeroPay = 'Every salary rank is complete';
}
if (!$salHasPlan) {
    $salHeroRank = 'Locked';
    $salHeroState = 'Invest to start';
    $salHeroPay = 'Salary rank opens after your plan is active';
    $salHeroPayHtml = false;
} elseif ($salPaused && !$salActive) {
    $salHeroState = 'Paused';
    $salHeroPay = 'Repurchase to keep salary running';
    $salHeroPayHtml = false;
}
$salTeamPct = $salNext ? $dashSalaryPct((float) $salNext['have_count'], (float) $salNext['team']) : 0;
$salBizPct = $salNext ? $dashSalaryPct((float) $salNext['countable'], (float) $salNext['business']) : 0;
?>
<section class="up-salary-rank<?= $salPaused ? ' is-paused' : '' ?><?= !$salHasPlan ? ' is-locked' : '' ?>">
    <a href="salary-rank.php" class="up-sr-card">
        <div class="up-sr-hero">
            <div class="up-sr-hero-top">
                <span class="up-sr-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 21h8"/><path d="M12 17v4"/><path d="M7 4h10v4a5 5 0 01-10 0V4z"/><path d="M7 6H5a2 2 0 00-2 2 4 4 0 004 4"/><path d="M17 6h2a2 2 0 012 2 4 4 0 01-4 4"/></svg>
                </span>
                <div class="up-sr-hero-copy">
                    <small>Salary Rank Achieve</small>
                    <strong><?= e($salHeroRank) ?></strong>
                    <em><?= e($salHeroState) ?> · <?= $salHeroPayHtml ? $salHeroPay : e($salHeroPay) ?></em>
                </div>
                <span class="up-sr-count"><?= (int) $dashSalary['achieved'] ?> of <?= (int) $dashSalary['total'] ?></span>
            </div>
            <?php if ($salActive): ?>
            <div class="up-sr-week">
                <div class="up-sr-week-top">
                    <span>Weeks paid</span>
                    <b><?= (int) $salActive['weeks_paid'] ?> / <?= (int) $salActive['weeks_total'] ?></b>
                </div>
                <div class="up-sr-bar is-gold"><span style="width: <?= (int) $salWeekPct ?>%"></span></div>
            </div>
            <?php endif; ?>
        </div>
        <div class="up-sr-body">
            <?php if ($salNext && $salHasPlan): ?>
            <div class="up-sr-next">
                <span>Next rank</span>
                <b>Rank <?= (int) $salNext['rank'] ?><?= !empty($salNext['qualified']) ? ' · ready' : '' ?></b>
            </div>
            <div class="up-sr-tiles">
                <div class="up-sr-tile<?= $salTeamPct >= 100 ? ' is-done' : '' ?>">
                    <span><?= $salNext['team_mode'] === 'direct' ? 'Directs' : 'Team' ?></span>
                    <strong><?= (int) $salNext['have_count'] ?> / <?= (int) $salNext['team'] ?></strong>
                    <div class="up-sr-bar"><span style="width: <?= (int) $salTeamPct ?>%"></span></div>
                </div>
                <div class="up-sr-tile<?= $salBizPct >= 100 ? ' is-done' : '' ?>">
                    <span>Business</span>
                    <strong><?= currency((float) $salNext['countable']) ?></strong>
                    <small>of <?= currency((float) $salNext['business']) ?></small>
                    <div class="up-sr-bar"><span style="width: <?= (int) $salBizPct ?>%"></span></div>
                </div>
            </div>
            <?php elseif (!$salHasPlan): ?>
            <p class="up-sr-note">Invest first, then build directs and team business to achieve salary ranks.</p>
            <?php endif; ?>
            <span class="up-sr-cta">
                View all ranks
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>
            </span>
        </div>
    </a>
</section>
<?php endif; ?>

<a href="share.php" class="up-invite-dash" aria-label="Invite Now">
    <span class="up-invite-ico" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <path d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"/>
            <circle cx="9" cy="7" r="4"/>
            <path d="M22 21v-2a4 4 0 00-3-3.87"/>
            <path d="M16 3.13a4 4 0 010 7.75"/>
        </svg>
    </span>
    <span class="up-invite-copy">
        <strong>Invite Now</strong>
        <small>Share your code and earn sponsor income</small>
    </span>
    <span class="up-invite-share">
        Share
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
            <path d="M5 12h14"/><path d="M13 6l6 6-6 6"/>
        </svg>
    </span>
</a>

<?php if ($sniperDash && $dashBoosters): ?>
<section class="up-boost" aria-label="Booster time">
    <div class="up-boost-head">
        <div>
            <small>Boosters</small>
            <strong>Booster time</strong>
        </div>
        <span>Live countdown</span>
    </div>
    <div class="up-boost-grid">
        <?php foreach ($dashBoosters as $boost): ?>
        <article class="up-boost-card is-<?= e($boost['key']) ?> is-<?= e($boost['tone']) ?>" data-boost-card data-boost-end="<?= (int) $boost['end'] ?>" data-boost-running="<?= !empty($boost['running']) ? '1' : '0' ?>">
            <div class="up-boost-banner">
                <span class="up-boost-ico" aria-hidden="true">
                    <?php if ($boost['key'] === 'tb'): ?>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>
                    <?php else: ?>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M13 2L4 14h7l-1 8 10-14h-7l0-6z"/></svg>
                    <?php endif; ?>
                </span>
                <div class="up-boost-copy">
                    <small><?= e($boost['window']) ?></small>
                    <strong><?= e($boost['title']) ?></strong>
                    <em>Daily ROI <?= e($boost['rate']) ?></em>
                </div>
                <span class="up-boost-status"><?= e($boost['status']) ?></span>
            </div>
            <div class="up-boost-clock" aria-live="polite">
                <div><b data-boost-days><?= !empty($boost['running']) ? str_pad((string) (int) $boost['parts']['days'], 2, '0', STR_PAD_LEFT) : '00' ?></b><span>Days</span></div>
                <i>:</i>
                <div><b data-boost-hours><?= !empty($boost['running']) ? str_pad((string) (int) $boost['parts']['hours'], 2, '0', STR_PAD_LEFT) : '00' ?></b><span>Hours</span></div>
                <i>:</i>
                <div><b data-boost-mins><?= !empty($boost['running']) ? str_pad((string) (int) $boost['parts']['mins'], 2, '0', STR_PAD_LEFT) : '00' ?></b><span>Min</span></div>
                <i>:</i>
                <div><b data-boost-secs><?= !empty($boost['running']) ? str_pad((string) (int) $boost['parts']['secs'], 2, '0', STR_PAD_LEFT) : '00' ?></b><span>Sec</span></div>
            </div>
            <div class="up-boost-meters">
                <?php foreach (($boost['meters'] ?? []) as $meter): ?>
                <div class="up-boost-meter<?= ((int) $meter['pct'] >= 100) ? ' is-done' : '' ?>">
                    <div class="up-boost-meter-top">
                        <span><?= e($meter['label']) ?></span>
                        <b><?= e($meter['value']) ?></b>
                    </div>
                    <div class="up-boost-bar"><span style="width: <?= (int) $meter['pct'] ?>%"></span></div>
                </div>
                <?php endforeach; ?>
            </div>
            <small class="up-boost-hint"><?= e($boost['hint']) ?></small>
        </article>
        <?php endforeach; ?>
    </div>
</section>
<?php if (!empty($planDash)): ?>
<script>
(function () {
    var cards = document.querySelectorAll('[data-boost-card][data-boost-running="1"]');
    if (!cards.length) return;
    function pad(n) { return String(n).padStart(2, '0'); }
    function tick() {
        var now = Math.floor(Date.now() / 1000);
        cards.forEach(function (card) {
            var end = parseInt(card.getAttribute('data-boost-end') || '0', 10);
            var left = Math.max(0, end - now);
            var days = Math.floor(left / 86400);
            var hours = Math.floor((left % 86400) / 3600);
            var mins = Math.floor((left % 3600) / 60);
            var secs = left % 60;
            var daysEl = card.querySelector('[data-boost-days]');
            var hoursEl = card.querySelector('[data-boost-hours]');
            var minsEl = card.querySelector('[data-boost-mins]');
            var secsEl = card.querySelector('[data-boost-secs]');
            if (daysEl) daysEl.textContent = pad(days);
            if (hoursEl) hoursEl.textContent = pad(hours);
            if (minsEl) minsEl.textContent = pad(mins);
            if (secsEl) secsEl.textContent = pad(secs);
            if (left <= 0) {
                card.setAttribute('data-boost-running', '0');
                card.classList.remove('is-live', 'is-wait');
                if (!card.classList.contains('is-done')) {
                    card.classList.add('is-closed');
                    var status = card.querySelector('.up-boost-status');
                    if (status) status.textContent = 'Window closed';
                }
            }
        });
    }
    tick();
    setInterval(tick, 1000);
})();
</script>
<?php endif; ?>
<?php endif; ?>

    <section class="up-card up-panel-card up-quick-panel">
        <div class="up-panel-head is-blue">
            <div class="up-panel-head-main">
                <span class="up-panel-head-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                </span>
                <div>
                    <span class="up-panel-kicker">Shortcuts</span>
                    <h2>Quick Navigation</h2>
                    <p>Jump to common account actions instantly.</p>
                </div>
            </div>
        </div>
        <div class="up-quick">
            <a href="wallet.php" class="up-q-tile c1">
                <span class="up-quick-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg></span>
                <strong>Wallet</strong>
                <small>Balance &amp; ledger</small>
            </a>
            <a href="income-summary.php" class="up-q-tile c4">
                <span class="up-quick-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12"/><path d="M6 8h12"/><path d="m6 13 8.5 8"/><path d="M6 13h3"/><path d="M9 13c6.667 0 6.667-10 0-10"/></svg></span>
                <strong>Earnings</strong>
                <small>Income view</small>
            </a>
            <a href="my-network.php" class="up-q-tile c5">
                <span class="up-quick-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="5" r="2"/><circle cx="5" cy="19" r="2"/><circle cx="19" cy="19" r="2"/><path d="M12 7v4M12 11L5 17M12 11l7 6"/></svg></span>
                <strong>My Network</strong>
                <small>Level &amp; downline</small>
            </a>
            <?php if ($sniperDash): ?>
            <a href="salary-rank.php" class="up-q-tile c3">
                <span class="up-quick-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 21h8"/><path d="M12 17v4"/><path d="M7 4h10v4a5 5 0 01-10 0V4z"/><path d="M7 6H5a2 2 0 00-2 2 4 4 0 004 4"/><path d="M17 6h2a2 2 0 012 2 4 4 0 01-4 4"/></svg></span>
                <strong>Salary Rank</strong>
                <small>Achieve next rank</small>
            </a>
            <?php endif; ?>
            <a href="transaction-report.php" class="up-q-tile c6">
                <span class="up-quick-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M7 7h10M7 12h10M7 17h6"/><rect x="3" y="4" width="18" height="16" rx="2"/></svg></span>
                <strong>Transaction</strong>
                <small>Account ledger</small>
            </a>
            <?php if ($showActivateCta || $showInvestAlways): ?>
            <a href="<?= e($investHref) ?>" class="up-q-tile c7">
                <span class="up-quick-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg></span>
                <strong><?= $sniperInvest ? 'Invest' : 'Activate' ?></strong>
                <small><?= $actPending ? 'View request' : ($sniperInvest ? 'Enter amount' : 'Pay &amp; submit') ?></small>
            </a>
            <?php elseif ($showShopActivateHint): ?>
            <a href="<?= e($shopActivateHref) ?>" class="up-q-tile c7">
                <span class="up-quick-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 6h15l-1.5 9h-12z"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/><path d="M6 6L5 3H2"/></svg></span>
                <strong><?= $shopActivateNeedsTopup ? 'Add Money' : ($shopActivateNeedsTransfer ? 'Transfer' : 'Shop') ?></strong>
                <small><?= $shopActivateNeedsTopup ? 'Fund wallet first' : ($shopActivateNeedsTransfer ? 'Topup → Shopping' : 'Buy to activate') ?></small>
            </a>
            <?php elseif ($showUpgradeCta): ?>
            <a href="<?= e($investHref) ?>" class="up-q-tile c7">
                <span class="up-quick-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 19V5"/><path d="M5 12l7-7 7 7"/></svg></span>
                <strong>Upgrade</strong>
                <small><?= $upgradePending ? 'View request' : 'Difference only' ?></small>
            </a>
            <?php else: ?>
            <a href="my-direct.php" class="up-q-tile c7">
                <span class="up-quick-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg></span>
                <strong>Directs</strong>
                <small>Your referrals</small>
            </a>
            <?php endif; ?>
        </div>
    </section>

    <?php if (false): // Account Snapshot hidden ?>
    <section class="up-card up-panel-card up-snap-panel">
        <div class="up-panel-head is-green">
            <div class="up-panel-head-main">
                <span class="up-panel-head-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                </span>
                <div>
                    <span class="up-panel-kicker">Live console</span>
                    <h2>Account Snapshot</h2>
                    <p>Live summary of your membership status.</p>
                </div>
            </div>
        </div>
        <div class="up-snap-body">
            <div class="up-snap-list">
                <div class="up-snap-item">
                    <span class="dot a" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></span>
                    <div class="up-snap-meta">
                        <strong>Direct sponsors</strong>
                        <small>Members under your ID</small>
                    </div>
                    <span class="badge"><?= $directCount ?></span>
                </div>
                <div class="up-snap-item">
                    <span class="dot b" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg></span>
                    <div class="up-snap-meta">
                        <strong>Account status</strong>
                        <small>Current membership state</small>
                    </div>
                    <span class="badge is-status<?= member_is_active($user) ? '' : ' is-inactive' ?>"><?= e(ucfirst(member_effective_status($user))) ?></span>
                </div>
                <div class="up-snap-item">
                    <span class="dot c" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg></span>
                    <div class="up-snap-meta">
                        <strong>Joined</strong>
                        <small>Registration date</small>
                    </div>
                    <span class="badge is-date"><?= $user['join_date'] ? app_datetime($user['join_date'], 'd M Y') : '—' ?></span>
                </div>
            </div>
            <?php if ($showActivateCta): ?>
                <a href="<?= e($investHref) ?>" class="up-btn up-btn-primary up-btn-block"><?= activation_sniper_amount_mode() ? 'Invest Fund →' : 'Activate Account →' ?></a>
            <?php elseif ($showShopActivateHint): ?>
                <a href="<?= e($shopActivateHref) ?>" class="up-btn up-btn-primary up-btn-block"><?= e($shopActivateBtn) ?> →</a>
            <?php elseif ($showUpgradeCta): ?>
                <a href="<?= e($investHref) ?>" class="up-btn up-btn-primary up-btn-block"><?= $upgradePending ? 'View Upgrade →' : 'Upgrade Plan →' ?></a>
            <?php else: ?>
                <a href="profile.php" class="up-btn up-btn-soft up-btn-block">Open profile →</a>
            <?php endif; ?>
        </div>
    </section>
    <?php endif; ?>

<section class="up-card up-panel-card up-news-panel" aria-labelledby="newsTitle">
    <div class="up-panel-head is-gold">
        <div class="up-panel-head-main">
            <span class="up-panel-head-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><line x1="10" y1="9" x2="8" y2="9"/></svg>
            </span>
            <div>
                <span class="up-panel-kicker">Company updates</span>
                <h2 id="newsTitle">Latest News</h2>
                <p>Announcements and notices from the admin team.</p>
            </div>
        </div>
        <?php if ($newsItems): ?>
            <span class="up-news-count"><?= count($newsItems) ?> update<?= count($newsItems) === 1 ? '' : 's' ?></span>
        <?php endif; ?>
    </div>
    <div class="up-news-body">
        <?php if (!$newsItems): ?>
            <div class="up-news-empty">
                <span class="up-news-empty-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 01-3.46 0"/></svg>
                </span>
                <div>
                    <strong>No updates yet</strong>
                    <p>Company notices will appear here.</p>
                </div>
            </div>
        <?php else: ?>
            <div class="up-news-list">
                <?php foreach ($newsItems as $i => $n): ?>
                    <article class="up-news-item<?= $i === 0 ? ' is-latest' : '' ?>">
                        <div class="up-news-item-top">
                            <?php if (!empty($n['published_at'])): ?>
                                <time datetime="<?= e($n['published_at']) ?>"><?= e(app_datetime($n['published_at'], 'd M Y')) ?></time>
                            <?php endif; ?>
                            <?php if ($i === 0): ?>
                                <span class="up-news-new">Latest</span>
                            <?php endif; ?>
                        </div>
                        <strong><?= e($n['title']) ?></strong>
                        <p><?= nl2br(e($n['content'])) ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php
require_once __DIR__ . '/../includes/website.php';
website_render_popup_sequence($pdo);
require_once __DIR__ . '/includes/footer.php';
?>
