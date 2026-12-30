<?php
$pageTitle = 'My Profile';
require_once __DIR__ . '/../includes/closing.php';
require_once __DIR__ . '/../includes/sniper_plan.php';
require_once __DIR__ . '/../includes/income.php';
require_once __DIR__ . '/includes/header.php';

$showWithdrawUi = feature_module_allowed('withdrawals');
$uid = (int) $user['id'];
$memberCode = (string) ($user['member_id'] ?? '');
$username = (string) ($user['username'] ?? '');
$status = member_effective_status($user);
$isActive = member_is_active($user);
$kyc = strtolower((string) ($user['kyc_status'] ?? 'not_submitted'));
$kycOk = ($kyc === 'approved');
$featKycUi = feature_module_allowed('kyc');

$sponsor = null;
if (!empty($user['sponsor_id'])) {
    $ss = $pdo->prepare('SELECT member_id FROM members WHERE id = ? LIMIT 1');
    $ss->execute([(int) $user['sponsor_id']]);
    $sponsor = $ss->fetch() ?: null;
}

$directCount = 0;
$teamCount = 0;
if (function_exists('sniper_plan_enabled') && sniper_plan_enabled()) {
    sniper_plan_ensure_schema($pdo);
    $directCount = sniper_plan_count_directs($pdo, $uid);
    $teamCount = sniper_plan_team_count($pdo, $uid);
} else {
    try {
        $ds = $pdo->prepare('SELECT COUNT(*) FROM members WHERE sponsor_id = ?');
        $ds->execute([$uid]);
        $directCount = (int) $ds->fetchColumn();
        $teamCount = $directCount;
    } catch (Throwable $e) {
        $directCount = 0;
        $teamCount = 0;
    }
}

$packageAmount = 0.0;
$plan = null;
if (function_exists('sniper_plan_enabled') && sniper_plan_enabled()) {
    $plan = sniper_plan_load($pdo, $uid);
    $packageAmount = (float) ($plan['principal_amount'] ?? 0);
}
if ($packageAmount <= 0 && !empty($user['package_id'])) {
    try {
        $ps = $pdo->prepare('SELECT amount FROM packages WHERE id = ? LIMIT 1');
        $ps->execute([(int) $user['package_id']]);
        $packageAmount = (float) ($ps->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        $packageAmount = 0.0;
    }
}

$wallet = (float) ($user['wallet_balance'] ?? 0);
if (function_exists('sniper_plan_enabled') && sniper_plan_enabled()) {
    $wallet = (float) wallet_balance($pdo, $uid, sniper_plan_working_wallet())
        + (float) wallet_balance($pdo, $uid, sniper_plan_trade_wallet());
}
$earnings = (float) ($user['total_earnings'] ?? 0);
$sponsorInitials = $sponsor ? 'ID' : '—';
$ppPhoto = user_photo_url($user['photo'] ?? null);

$transactions = [];
try {
    $cs = $pdo->prepare("
        SELECT id, type, amount, description, status, created_at AS txn_at, 'commission' AS source
        FROM commissions
        WHERE member_id = ?
          AND " . income_hide_reversed_direct_sql() . "
        ORDER BY created_at DESC
        LIMIT 6
    ");
    $cs->execute([$uid]);
    foreach ($cs->fetchAll() as $row) {
        $transactions[] = $row;
    }
} catch (Throwable $e) {
    // ignore
}
if ($showWithdrawUi) {
    try {
        $ws2 = $pdo->prepare("
            SELECT id, 'withdrawal' AS type, amount, payment_method AS description, status, requested_at AS txn_at, 'withdrawal' AS source
            FROM withdrawals
            WHERE member_id = ?
            ORDER BY requested_at DESC
            LIMIT 4
        ");
        $ws2->execute([$uid]);
        foreach ($ws2->fetchAll() as $row) {
            $transactions[] = $row;
        }
    } catch (Throwable $e) {
        // ignore
    }
}
usort($transactions, static function ($a, $b) {
    return strtotime((string) ($b['txn_at'] ?? '')) <=> strtotime((string) ($a['txn_at'] ?? ''));
});
$transactions = array_slice($transactions, 0, 6);
?>
<div class="pf">
    <div class="wm-top">
        <a href="index.php" class="wm-back" aria-label="Back to dashboard">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>My Profile</h1>
        <span class="wm-top-spacer" aria-hidden="true"></span>
    </div>
    <section class="pf-hero">
        <div class="pf-hero-banner">
            <span class="pf-hero-orb a" aria-hidden="true"></span>
            <span class="pf-hero-orb b" aria-hidden="true"></span>
            <span class="pf-hero-kicker">Member Profile</span>
            <button type="button" class="pf-id-chip" data-copy-text="<?= e($memberCode) ?>">
                <span><?= e($memberCode) ?></span>
            </button>
        </div>
        <div class="pf-hero-body">
            <div class="pf-avatar-wrap">
                <?php if ($ppPhoto): ?>
                    <div class="pf-avatar has-photo"><img src="<?= e($ppPhoto) ?>" alt="<?= e($user['full_name']) ?>"></div>
                <?php else: ?>
                    <div class="pf-avatar"><?= e($initials) ?></div>
                <?php endif; ?>
                <span class="pf-online<?= $isActive ? '' : ' is-off' ?>" title="<?= e(ucfirst($status)) ?>"></span>
            </div>
            <h1><?= e($user['full_name']) ?></h1>
            <p><?= $username !== '' ? '@' . e($username) : 'User Id: ' . e($memberCode) ?></p>
            <div class="pf-badges">
                <span class="pf-pill<?= $isActive ? ' is-ok' : '' ?>"><?= e(ucfirst($status)) ?></span>
                <?php if ($featKycUi): ?>
                <span class="pf-pill<?= $kycOk ? ' is-ok' : '' ?>">KYC <?= $kycOk ? 'Verified' : e(ucfirst(str_replace('_', ' ', $kyc))) ?></span>
                <?php endif; ?>
            </div>
            <div class="pf-hero-actions">
                <a href="edit-profile.php" class="pf-btn is-primary">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 013 3L7 19l-4 1 1-4 12.5-12.5z"/></svg>
                    Edit
                </a>
                <a href="upload-photo.php" class="pf-btn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M23 19a2 2 0 01-2 2H3a2 2 0 01-2-2V8a2 2 0 012-2h4l2-3h6l2 3h4a2 2 0 012 2z"/><circle cx="12" cy="13" r="4"/></svg>
                    Photo
                </a>
                <button type="button" class="pf-btn" data-copy-text="<?= e($memberCode) ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1"/></svg>
                    <span>Copy ID</span>
                </button>
            </div>
        </div>
    </section>

    <section class="pf-stats" aria-label="Account stats">
        <a href="my-direct.php" class="pf-stat is-blue">
            <span class="pf-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>
            </span>
            <span class="pf-stat-copy">
                <small>Direct</small>
                <strong><?= (int) $directCount ?></strong>
            </span>
            <span class="pf-stat-go" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6"/></svg></span>
        </a>
        <a href="my-downline.php" class="pf-stat is-green">
            <span class="pf-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>
            </span>
            <span class="pf-stat-copy">
                <small>Team</small>
                <strong><?= (int) $teamCount ?></strong>
            </span>
            <span class="pf-stat-go" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6"/></svg></span>
        </a>
        <a href="wallet.php" class="pf-stat is-orange">
            <span class="pf-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 7H4a2 2 0 00-2 2v10a2 2 0 002 2h16a2 2 0 002-2V9a2 2 0 00-2-2z"/><path d="M16 7V5a2 2 0 00-2-2H6"/><circle cx="16" cy="14" r="1.5" fill="currentColor" stroke="none"/></svg>
            </span>
            <span class="pf-stat-copy">
                <small>Balance</small>
                <strong><?= currency($wallet) ?></strong>
            </span>
            <span class="pf-stat-go" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6"/></svg></span>
        </a>
        <a href="income-summary.php" class="pf-stat is-purple">
            <span class="pf-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 2v20M17 6H9.5a3.5 3.5 0 000 7H14a3.5 3.5 0 010 7H6"/></svg>
            </span>
            <span class="pf-stat-copy">
                <small>Earnings</small>
                <strong><?= currency($earnings) ?></strong>
            </span>
            <span class="pf-stat-go" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6"/></svg></span>
        </a>
    </section>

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
            <small>Share your code and earn direct income</small>
        </span>
        <span class="up-invite-share">
            Share
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                <path d="M5 12h14"/><path d="M13 6l6 6-6 6"/>
            </svg>
        </span>
    </a>

    <nav class="pf-quick" aria-label="Profile shortcuts">
        <a href="my-direct.php">
            <span class="pf-quick-ico is-blue" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>
            </span>
            <strong>My Team</strong>
        </a>
        <a href="wallet.php">
            <span class="pf-quick-ico is-green" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 7H4a2 2 0 00-2 2v10a2 2 0 002 2h16a2 2 0 002-2V9a2 2 0 00-2-2z"/><path d="M16 7V5a2 2 0 00-2-2H6"/></svg>
            </span>
            <strong>Wallets</strong>
        </a>
        <a href="share.php">
            <span class="pf-quick-ico is-gold" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 13.5l6.8 4M15.4 6.5l-6.8 4"/></svg>
            </span>
            <strong>Share</strong>
        </a>
        <a href="change-password.php">
            <span class="pf-quick-ico is-red" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
            </span>
            <strong>Password</strong>
        </a>
    </nav>

    <section class="pf-card up-match-card">
        <?php user_panel_head('blue', 'Profile', 'Account details', 'user', '<a href="edit-profile.php" class="up-panel-action">Edit</a>'); ?>
        <div class="up-panel-body">
        <ul class="pf-list">
            <li>
                <span class="pf-list-ico is-blue" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 6h16v12H4z"/><path d="M4 7l8 6 8-6"/></svg>
                </span>
                <span class="pf-list-copy">
                    <small>Email</small>
                    <strong><?= e($user['email'] ?: 'Not set') ?></strong>
                </span>
            </li>
            <li>
                <span class="pf-list-ico is-green" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M22 16.9v3a2 2 0 01-2.2 2 19.8 19.8 0 01-8.6-3.1 19.5 19.5 0 01-6-6A19.8 19.8 0 012.1 4.2 2 2 0 014.1 2h3a2 2 0 012 1.7c.1.9.3 1.8.6 2.6a2 2 0 01-.5 2.1L8.1 9.9a16 16 0 006 6l1.5-1.1a2 2 0 012.1-.5c.8.3 1.7.5 2.6.6A2 2 0 0122 16.9z"/></svg>
                </span>
                <span class="pf-list-copy">
                    <small>Phone</small>
                    <strong><?= e($user['phone'] ?: 'Not set') ?></strong>
                </span>
            </li>
            <li>
                <span class="pf-list-ico is-gold" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 2l3 7h7l-5.5 4.5L18 21l-6-4-6 4 1.5-7.5L2 9h7z"/></svg>
                </span>
                <span class="pf-list-copy">
                    <small><?= $plan ? 'Principal' : 'Package' ?></small>
                    <strong><?= $packageAmount > 0 ? currency($packageAmount) : e($user['package_name'] ?? 'Not activated') ?></strong>
                </span>
            </li>
            <li>
                <span class="pf-list-ico is-purple" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>
                </span>
                <span class="pf-list-copy">
                    <small>Joined</small>
                    <strong><?= !empty($user['join_date']) ? e(app_datetime($user['join_date'], 'd M Y')) : '—' ?></strong>
                </span>
            </li>
            <?php if ($plan): ?>
            <li>
                <span class="pf-list-ico is-gold" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 17l6-6 4 4 8-8"/><path d="M14 7h7v7"/></svg>
                </span>
                <span class="pf-list-copy">
                    <small>Daily rate · levels</small>
                    <strong><?= e(rtrim(rtrim(number_format((float) $plan['margin_rate'], 2, '.', ''), '0'), '.')) ?>% · <?= (int) $plan['levels_open'] ?> open</strong>
                </span>
            </li>
            <li>
                <span class="pf-list-ico is-purple" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>
                </span>
                <span class="pf-list-copy">
                    <small>Retopup opens</small>
                    <strong><a href="invest-fund.php"><?php
                        $retopupProfile = sniper_plan_retopup_state($plan);
                        echo e(!empty($retopupProfile['unlocked'])
                            ? 'Open now'
                            : (strip_tags(currency((float) ($retopupProfile['roi_left'] ?? 0))) . ' ROI left'));
                    ?></a></strong>
                </span>
            </li>
            <?php endif; ?>
        </ul>
        </div>
    </section>

    <section class="pf-card up-match-card">
        <?php user_panel_head('green', 'Upline', 'Sponsor', 'users'); ?>
        <div class="up-panel-body">
        <div class="pf-sponsor">
            <span class="pf-sponsor-av"><?= e($sponsorInitials) ?></span>
            <div>
                <strong><?= $sponsor ? e($sponsor['member_id']) : 'No sponsor' ?></strong>
                <small><?= $sponsor ? 'Sponsor ID' : 'No sponsor assigned' ?></small>
            </div>
            <span class="pf-sponsor-tag"><?= $sponsor ? 'Upline' : 'Root' ?></span>
        </div>
        </div>
    </section>

    <section class="pf-card up-match-card">
        <?php user_panel_head('gold', 'Latest', 'Recent activity', 'clock', '<a href="transaction-report.php" class="up-panel-action">View all</a>'); ?>
        <div class="up-panel-body">
        <?php if (!$transactions): ?>
            <div class="pf-empty">
                <span class="pf-empty-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                </span>
                <strong>No transactions yet</strong>
                <p>Earnings and withdrawals will show up here.</p>
            </div>
        <?php else: ?>
            <ul class="pf-txn">
                <?php foreach ($transactions as $txn):
                    $isOut = ($txn['source'] ?? '') === 'withdrawal';
                    $typeLabel = ucfirst(str_replace('_', ' ', strtolower((string) ($txn['type'] ?? 'other'))));
                    $title = $isOut ? 'Withdrawal' : ($typeLabel . ' Income');
                    $amt = (float) ($txn['amount'] ?? 0);
                    $st = strtolower((string) ($txn['status'] ?? ''));
                ?>
                <li>
                    <span class="pf-txn-ico <?= $isOut ? 'is-out' : 'is-in' ?>" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="<?= $isOut ? 'M12 5v14M6 13l6 6 6-6' : 'M12 19V5M6 11l6-6 6 6' ?>"/></svg>
                    </span>
                    <div>
                        <strong><?= e($title) ?></strong>
                        <small><?= !empty($txn['txn_at']) ? e(app_datetime($txn['txn_at'], 'd M Y')) : '—' ?><?= $st !== '' ? ' · ' . e(ucfirst($st)) : '' ?></small>
                    </div>
                    <b class="<?= $isOut ? 'is-out' : 'is-in' ?>"><?= $isOut ? '−' : '+' ?><?= currency($amt) ?></b>
                </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        </div>
    </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
