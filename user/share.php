<?php
/**
 * Invite / share page — WoxCoin-style referral code share.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/sniper_plan.php';
require_user();
feature_guard_user_page();

$user = current_user($pdo);
if (!$user || ($user['status'] ?? '') === 'blocked') {
    unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_code']);
    header('Location: login.php');
    exit;
}

$pageTitle = 'Invite Now';
$memberCode = (string) ($user['member_id'] ?? '');
$company = setting('company_name', 'Sniper Money');

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
$scheme = $https ? 'https' : 'http';
$host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
$script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/user/share.php'));
$dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
$inviteUrl = $scheme . '://' . $host . $dir . '/register.php?ref=' . rawurlencode($memberCode);

$joinMult = 100;
$dailyPct = '0.50';
if (function_exists('sniper_plan_int')) {
    $joinMult = max(1, sniper_plan_int('sniper_joining_multiple', 100));
}
if (function_exists('sniper_plan_float')) {
    $dailyPct = rtrim(rtrim(number_format(sniper_plan_float('sniper_daily_margin_percent', 0.50), 2, '.', ''), '0'), '.');
}

$waText = $company . " — Invite & Earn\n\n"
    . "Join with my referral code: " . $memberCode . "\n"
    . "Start from " . $joinMult . " USDT\n"
    . "Daily trade margin " . $dailyPct . "%\n"
    . "Sponsor income 20% (0.50% x 40 days)\n\n"
    . $inviteUrl;
$tgText = 'Join me on ' . $company . ' with referral code ' . $memberCode;
$waUrl = 'https://wa.me/?text=' . rawurlencode($waText);
$tgUrl = 'https://t.me/share/url?url=' . rawurlencode($inviteUrl) . '&text=' . rawurlencode($tgText);

require_once __DIR__ . '/includes/header.php';
?>
<div class="shr">
    <div class="shr-top">
        <a href="index.php" class="shr-back" aria-label="Back">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>Invite Now</h1>
        <span class="shr-top-spacer" aria-hidden="true"></span>
    </div>

    <section class="shr-hero">
        <h2>Invite Friends to Earn</h2>
        <p class="shr-commission">Up to <span>20% Sponsor Income</span></p>
        <p class="shr-lead">Refer friends to <?= e($company) ?> and earn sponsor income for 40 days.</p>

        <div class="shr-art" aria-hidden="true">
            <svg viewBox="0 0 320 220" fill="none">
                <circle cx="160" cy="118" r="78" fill="#ecfdf3"/>
                <circle cx="78" cy="128" r="34" fill="#bbf7d0"/>
                <circle cx="242" cy="128" r="34" fill="#86efac"/>
                <circle cx="160" cy="86" r="38" fill="#16a34a"/>
                <circle cx="78" cy="120" r="14" fill="#fff"/>
                <circle cx="242" cy="120" r="14" fill="#fff"/>
                <circle cx="160" cy="78" r="16" fill="#fff"/>
                <path d="M62 156c8-18 24-26 32-26s24 8 32 26" stroke="#15803d" stroke-width="8" stroke-linecap="round"/>
                <path d="M194 156c8-18 24-26 32-26s24 8 32 26" stroke="#166534" stroke-width="8" stroke-linecap="round"/>
                <path d="M128 150c10-22 22-32 32-32s22 10 32 32" stroke="#14532d" stroke-width="9" stroke-linecap="round"/>
                <path d="M118 58c10-16 28-24 42-24s32 8 42 24" stroke="#f59e0b" stroke-width="6" stroke-linecap="round"/>
                <circle cx="160" cy="34" r="7" fill="#f59e0b"/>
            </svg>
        </div>

        <p class="shr-hint">Share your referral code below and start earning now!</p>

        <div class="shr-code">
            <strong id="shrRefCode"><?= e($memberCode) ?></strong>
            <button type="button" class="shr-copy urs-copy" data-copy-text="<?= e($memberCode) ?>" data-label="Copy referral code" aria-label="Copy referral code" title="Copy referral code">
                <svg class="shr-copy-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1"/></svg>
                <svg class="shr-copy-ok" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" hidden><path d="M5 12l5 5L20 7"/></svg>
            </button>
        </div>

        <div class="shr-share">
            <a href="<?= e($waUrl) ?>" class="shr-wa" target="_blank" rel="noopener noreferrer">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.435 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
                WhatsApp
            </a>
            <a href="<?= e($tgUrl) ?>" class="shr-tg" target="_blank" rel="noopener noreferrer">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M21.8 4.3 2.9 11.6c-1.3.5-1.3 1.2-.2 1.5l4.8 1.5 1.9 5.7c.2.7.4.9 1 .9.6 0 .8-.3 1.1-.6l2.7-2.6 5.6 4.1c1 .6 1.8.3 2-.1.3-.5 2.4-11.3 2.4-11.3.4-1.4-.5-2-1.4-1.6zM9.3 14.6l9.7-6.1c.5-.3.9-.1.6.2l-8.3 7.5-.3 3.4-1.7-5z"/></svg>
                Telegram
            </a>
        </div>
    </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
