<?php
$pageTitle = 'Settings';
require_once __DIR__ . '/includes/header.php';

$memberCode = (string) ($user['member_id'] ?? '');
$kycHref = $featKyc ? 'kyc-pan.php' : 'profile.php';
$teamHref = 'my-direct.php';
?>
<div class="stg">
    <div class="wm-top">
        <a href="index.php" class="wm-back" aria-label="Back to dashboard">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>Settings</h1>
        <span class="wm-top-spacer" aria-hidden="true"></span>
    </div>
    <a href="profile.php" class="stg-user">
        <?= user_avatar_html($user, 'up-avatar stg-avatar') ?>
        <span class="stg-user-copy">
            <strong><?= e($user['full_name'] ?? 'Member') ?></strong>
            <small>User Id: <?= e($memberCode) ?></small>
        </span>
        <svg class="stg-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
    </a>

    <div class="stg-list">
        <a href="profile.php" class="stg-row">
            <span class="stg-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            </span>
            <span class="stg-copy"><strong>Profile</strong></span>
            <svg class="stg-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
        </a>
        <a href="change-password.php" class="stg-row">
            <span class="stg-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
            </span>
            <span class="stg-copy"><strong>Change Password</strong></span>
            <svg class="stg-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
        </a>
        <a href="<?= e($teamHref) ?>" class="stg-row">
            <span class="stg-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>
            </span>
            <span class="stg-copy"><strong>My Team</strong></span>
            <svg class="stg-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
        </a>
        <a href="my-network.php" class="stg-row">
            <span class="stg-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="5" r="2"/><circle cx="5" cy="19" r="2"/><circle cx="19" cy="19" r="2"/><path d="M12 7v4M12 11L5 17M12 11l7 6"/></svg>
            </span>
            <span class="stg-copy">
                <strong>My Network</strong>
                <small>Level and downline</small>
            </span>
            <svg class="stg-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
        </a>
        <a href="income-summary.php" class="stg-row">
            <span class="stg-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12"/><path d="M6 8h12"/><path d="m6 13 8.5 8"/><path d="M6 13h3"/><path d="M9 13c6.667 0 6.667-10 0-10"/></svg>
            </span>
            <span class="stg-copy">
                <strong>My Earning</strong>
                <small>Income summary</small>
            </span>
            <svg class="stg-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
        </a>
        <?php if (function_exists('sniper_plan_enabled') && sniper_plan_enabled()): ?>
        <a href="salary-rank.php" class="stg-row">
            <span class="stg-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 21h8"/><path d="M12 17v4"/><path d="M7 4h10v4a5 5 0 01-10 0V4z"/><path d="M7 6H5a2 2 0 00-2 2 4 4 0 004 4"/><path d="M17 6h2a2 2 0 012 2 4 4 0 01-4 4"/></svg>
            </span>
            <span class="stg-copy">
                <strong>Salary Rank</strong>
                <small>Achieve next rank</small>
            </span>
            <svg class="stg-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
        </a>
        <?php endif; ?>
        <?php if ($featWithdrawals): ?>
        <a href="withdrawal-fund.php" class="stg-row">
            <span class="stg-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v11"/><path d="M8 11.5 12 15.5 16 11.5"/><path d="M5 19h14"/></svg>
            </span>
            <span class="stg-copy">
                <strong>Withdraw</strong>
                <small>Request a payout</small>
            </span>
            <svg class="stg-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
        </a>
        <?php endif; ?>
        <?php if ($featKyc): ?>
        <a href="<?= e($kycHref) ?>" class="stg-row">
            <span class="stg-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M7 9h4M7 13h10"/></svg>
            </span>
            <span class="stg-copy">
                <strong>KYC</strong>
                <small>Complete KYC to withdraw</small>
            </span>
            <svg class="stg-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
        </a>
        <?php endif; ?>
        <a href="share.php" class="stg-row">
            <span class="stg-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 13.5l6.8 4M15.4 6.5l-6.8 4"/></svg>
            </span>
            <span class="stg-copy">
                <strong>Share to friends</strong>
                <small>Invite friends and earn direct income</small>
            </span>
            <svg class="stg-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
        </a>
        <?php if (function_exists('sniper_plan_enabled') && sniper_plan_enabled()): ?>
        <a href="invest-fund.php" class="stg-row">
            <span class="stg-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3v3M12 18v3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M3 12h3M18 12h3M4.9 19.1 7 17M17 7l2.1-2.1"/><circle cx="12" cy="12" r="3"/></svg>
            </span>
            <span class="stg-copy">
                <strong>Retopup</strong>
                <small>Opens when Daily ROI equals package</small>
            </span>
            <svg class="stg-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
        </a>
        <?php endif; ?>
        <a href="transaction-report.php" class="stg-row">
            <span class="stg-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
            </span>
            <span class="stg-copy"><strong>Transaction History</strong></span>
            <svg class="stg-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
        </a>
        <button type="button" class="stg-row stg-theme" data-theme-toggle>
            <span class="stg-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 14.5A8.5 8.5 0 1110.5 3 7 7 0 0021 14.5z"/></svg>
            </span>
            <span class="stg-copy">
                <strong>Dark Theme</strong>
                <small>Enable or disable dark mode</small>
            </span>
            <span class="stg-switch" aria-hidden="true"></span>
        </button>
        <a href="support.php" class="stg-row">
            <span class="stg-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 18v-6a9 9 0 0118 0v6"/><path d="M21 19a2 2 0 01-2 2h-1v-6h3zM3 19a2 2 0 002 2h1v-6H3z"/></svg>
            </span>
            <span class="stg-copy"><strong>Support</strong></span>
            <svg class="stg-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
        </a>
        <a href="logout.php" class="stg-row is-logout">
            <span class="stg-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
            </span>
            <span class="stg-copy"><strong>Log Out</strong></span>
        </a>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
