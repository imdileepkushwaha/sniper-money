<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/sniper_plan.php';
$pageTitle = 'Commission Rates';

$saveSetting = static function (PDO $pdo, string $key, string $val): void {
    feature_save($pdo, $key, $val);
};

$sniperPlanOn = sniper_plan_enabled();

$sub = $_GET['sub'] ?? 'sniper';
if (!in_array($sub, ['sniper', 'binary', 'level'], true)) {
    $sub = 'sniper';
}
// Sniper plan ON: level % only on Sniper tab — hide duplicate Level tab
if ($sniperPlanOn && $sub === 'level') {
    header('Location: commission.php?sub=sniper');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postSub = $_POST['sub'] ?? 'sniper';
    if ($sniperPlanOn && $postSub === 'level') {
        flash('error', 'Level rates are edited on the Sniper Plan tab.');
        header('Location: commission.php?sub=sniper');
        exit;
    }
    $mode = plan_mode();
    $before = feature_audit_snapshot($pdo);
    $auditKeys = [];

    if ($postSub === 'sniper') {
        sniper_plan_ensure_schema($pdo);

        $withdrawDays = [];
        if (isset($_POST['withdraw_days_form'])) {
            $postedDays = is_array($_POST['withdraw_days'] ?? null) ? $_POST['withdraw_days'] : [];
            $withdrawDays = sniper_plan_parse_days(implode(',', array_map('strval', array_filter($postedDays, 'is_scalar'))));
            if (!$withdrawDays) {
                flash('error', 'Select at least one withdrawal day.');
                header('Location: commission.php?sub=sniper#cm-withdraw');
                exit;
            }
            $saveSetting($pdo, 'sniper_working_withdraw_days', implode(',', $withdrawDays));
        }
        if (isset($_POST['trade_withdraw_days_form'])) {
            $postedTradeDays = is_array($_POST['trade_withdraw_days'] ?? null) ? $_POST['trade_withdraw_days'] : [];
            $tradeWithdrawDays = sniper_plan_parse_days(implode(',', array_map('strval', array_filter($postedTradeDays, 'is_scalar'))));
            if (!$tradeWithdrawDays) {
                flash('error', 'Select at least one Daily ROI withdrawal day.');
                header('Location: commission.php?sub=sniper#cm-withdraw');
                exit;
            }
            $saveSetting($pdo, 'sniper_trade_withdraw_days', implode(',', $tradeWithdrawDays));
        }

        $enabled = isset($_POST['sniper_plan_enabled']) ? '1' : '0';
        $saveSetting($pdo, 'sniper_plan_enabled', $enabled);

        $keys = [
            'sniper_joining_multiple',
            'sniper_daily_margin_percent',
            'sniper_booster1_days',
            'sniper_booster1_direct_multiple',
            'sniper_booster1_margin_percent',
            'sniper_team_booster_days',
            'sniper_team_booster_directs',
            'sniper_team_booster_team_business',
            'sniper_team_booster_margin_percent',
            'sniper_trade_cap_multiple',
            'sniper_working_cap_multiple',
            'sniper_sponsor_daily_percent',
            'sniper_sponsor_days',
            'sniper_level_upgrade_percent',
            'sniper_level_base_max',
            'sniper_level_max',
            'sniper_level_open_all_directs',
            'sniper_level_upgrade_window_days',
            'sniper_working_withdraw_fee_percent',
            'sniper_trade_withdraw_fee_percent',
            'sniper_withdraw_multiple',
            'sniper_salary_leg_cap_percent',
        ];
        foreach ($keys as $key) {
            if (!isset($_POST[$key])) {
                continue;
            }
            $val = trim((string) $_POST[$key]);
            $saveSetting($pdo, $key, $val);
        }

        $maxLevel = max(1, min(20, (int) ($_POST['sniper_level_max'] ?? 20)));
        for ($i = 1; $i <= $maxLevel; $i++) {
            $key = 'sniper_level_' . $i . '_percent';
            $val = isset($_POST[$key]) ? trim((string) $_POST[$key]) : '0';
            if ($val === '' || !is_numeric($val)) {
                $val = '0';
            }
            $saveSetting($pdo, $key, $val);
            // Keep classic level_* in sync for reports / legacy UI
            $saveSetting($pdo, 'level_' . $i . '_percent', $val);
        }
        $saveSetting($pdo, 'level_income_levels', (string) $maxLevel);

        // Salary slabs from posted rows
        $slabKeys = $_POST['salary_key'] ?? [];
        $slabTeam = $_POST['salary_team'] ?? [];
        $slabMode = $_POST['salary_team_mode'] ?? [];
        $slabBiz = $_POST['salary_business'] ?? [];
        $slabPay = $_POST['salary_amount'] ?? [];
        $slabWeeks = $_POST['salary_weeks'] ?? [];
        $slabs = [];
        if (is_array($slabKeys)) {
            foreach ($slabKeys as $i => $rawKey) {
                $key = trim((string) $rawKey);
                if ($key === '') {
                    $key = 's' . ($i + 1);
                }
                $mode = strtolower(trim((string) ($slabMode[$i] ?? 'team')));
                if (!in_array($mode, ['direct', 'team'], true)) {
                    $mode = 'team';
                }
                $slabs[] = [
                    'key' => $key,
                    'team' => max(0, (int) ($slabTeam[$i] ?? 0)),
                    'team_mode' => $mode,
                    'business' => max(0, (float) ($slabBiz[$i] ?? 0)),
                    'salary' => max(0, (float) ($slabPay[$i] ?? 0)),
                    'weeks' => max(1, (int) ($slabWeeks[$i] ?? 1)),
                ];
            }
        }
        if ($slabs) {
            $saveSetting($pdo, 'sniper_salary_slabs', json_encode($slabs, JSON_UNESCAPED_UNICODE));
        }

        if ($enabled === '1') {
            $saveSetting($pdo, 'plan_mode', 'level');
            $saveSetting($pdo, 'feature_binary_income', '0');
            $saveSetting($pdo, 'binary_income_enabled', '0');
            $saveSetting($pdo, 'feature_matching_income', '0');
            $saveSetting($pdo, 'feature_level_income', '1');
            $saveSetting($pdo, 'level_income_enabled', '1');
            $saveSetting($pdo, 'feature_referral_income', '1');
            $saveSetting($pdo, 'referral_commission_percent', '0');
            $saveSetting($pdo, 'currency', 'USDT');
            $saveSetting($pdo, 'currency_symbol', '$');
            if (trim((string) setting('wallet_name_income', '')) === '') {
                $saveSetting($pdo, 'wallet_name_income', 'Income Wallet');
            }
            $saveSetting($pdo, 'min_withdrawal', (string) max(0, (float) ($_POST['sniper_withdraw_multiple'] ?? 10)));
            sniper_plan_seed_packages($pdo);
            sniper_plan_ensure_schema($pdo);
        }

        $auditKeys = array_merge(
            ['sniper_plan_enabled', 'sniper_salary_slabs', 'sniper_working_withdraw_days', 'sniper_trade_withdraw_days', 'plan_mode', 'currency', 'currency_symbol'],
            $keys
        );
        for ($i = 1; $i <= $maxLevel; $i++) {
            $auditKeys[] = 'sniper_level_' . $i . '_percent';
        }
    } elseif ($postSub === 'binary') {
        foreach (['binary_commission_percent', 'referral_commission_percent', 'matching_commission_percent', 'binary_flush_pairs', 'binary_pair_bv', 'daily_closing_admin_charge', 'binary_matching_ratio'] as $key) {
            if (isset($_POST[$key])) {
                $saveSetting($pdo, $key, trim((string) $_POST[$key]));
            }
        }
        $wantBinary = isset($_POST['binary_income_enabled']);
        if (in_array($mode, ['level', 'unilevel', 'matrix'], true) || sniper_plan_enabled()) {
            $wantBinary = false;
        } elseif ($mode === 'binary') {
            $wantBinary = true;
        }
        $saveSetting($pdo, 'binary_income_enabled', $wantBinary ? '1' : '0');
        $saveSetting($pdo, 'feature_binary_income', $wantBinary ? '1' : '0');
        if (!$wantBinary && in_array($mode, ['level', 'unilevel', 'matrix'], true)) {
            $saveSetting($pdo, 'feature_matching_income', '0');
        }
        $auditKeys = [
            'binary_commission_percent', 'referral_commission_percent', 'matching_commission_percent',
            'binary_flush_pairs', 'binary_pair_bv', 'daily_closing_admin_charge', 'binary_matching_ratio',
            'binary_income_enabled', 'feature_binary_income', 'feature_matching_income',
        ];
    } else {
        $levelCount = max(1, min(20, (int) ($_POST['level_income_levels'] ?? 10)));
        $saveSetting($pdo, 'level_income_levels', (string) $levelCount);
        $wantLevel = isset($_POST['level_income_enabled']);
        if (in_array($mode, ['level', 'unilevel', 'matrix'], true) || sniper_plan_enabled()) {
            $wantLevel = true;
        }
        $saveSetting($pdo, 'level_income_enabled', $wantLevel ? '1' : '0');
        $saveSetting($pdo, 'feature_level_income', $wantLevel ? '1' : '0');
        for ($i = 1; $i <= $levelCount; $i++) {
            $key = 'level_' . $i . '_percent';
            $val = isset($_POST[$key]) ? trim((string) $_POST[$key]) : '0';
            if ($val === '' || !is_numeric($val)) {
                $val = '0';
            }
            $saveSetting($pdo, $key, $val);
            $saveSetting($pdo, 'sniper_level_' . $i . '_percent', $val);
        }
        $auditKeys = ['level_income_levels', 'level_income_enabled', 'feature_level_income'];
        for ($i = 1; $i <= $levelCount; $i++) {
            $auditKeys[] = 'level_' . $i . '_percent';
        }
    }

    clear_setting_cache();
    feature_audit_log($pdo, 'commission_save', 'Updated ' . $postSub . ' rates', $before, $auditKeys);
    flash('success', 'Commission rates saved.');
    header('Location: commission.php?sub=' . urlencode($postSub));
    exit;
}

require __DIR__ . '/includes/header.php';

sniper_plan_ensure_schema($pdo);

$settings = [];
try {
    foreach ($pdo->query('SELECT setting_key, setting_value FROM settings') as $row) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
} catch (Throwable $e) {
}
$levelCount = max(1, min(20, (int) ($settings['level_income_levels'] ?? 10)));
$sniperLevelMax = max(1, min(20, (int) ($settings['sniper_level_max'] ?? 20)));
$salarySlabs = sniper_plan_salary_slabs();
$sniperOn = ($settings['sniper_plan_enabled'] ?? '1') === '1';
$s = static function (string $key, string $fallback = '') use ($settings): string {
    return (string) ($settings[$key] ?? $fallback);
};

$cmIco = static function (string $path): string {
    return '<span class="sa-cm-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">' . $path . '</svg></span>';
};

$dailyMargin = $s('sniper_daily_margin_percent', '0.50');
$booster1Margin = $s('sniper_booster1_margin_percent', '1');
$teamBoosterMargin = $s('sniper_team_booster_margin_percent', '2');
$sponsorDaily = $s('sniper_sponsor_daily_percent', '0.50');
$sponsorDays = $s('sniper_sponsor_days', '40');
$joinMultiple = $s('sniper_joining_multiple', '100');
?>
<div class="sa-cm-page">
<section class="sa-hero sa-cm-hero">
    <div>
        <span class="sa-hero-kicker">Payout engine</span>
        <h1>Commission Rates</h1>
        <p>Only Super Admin can edit these. Sniper plan entries drive daily margin, boosters, sponsor, levels and salary.</p>
        <div class="sa-cm-hero-pills" aria-label="Current saved rates">
            <span class="sa-cm-hero-pill <?= $sniperOn ? 'is-on' : 'is-off' ?>"><?= $sniperOn ? 'Sniper plan on' : 'Sniper plan off' ?></span>
            <span class="sa-cm-hero-pill">Daily <?= e($dailyMargin) ?>%</span>
            <span class="sa-cm-hero-pill">Booster 1 · <?= e($booster1Margin) ?>%</span>
            <span class="sa-cm-hero-pill">Team booster · <?= e($teamBoosterMargin) ?>%</span>
            <span class="sa-cm-hero-pill">Sponsor <?= e($sponsorDaily) ?>% × <?= e($sponsorDays) ?>d</span>
            <span class="sa-cm-hero-pill">Join × <?= e($joinMultiple) ?></span>
        </div>
    </div>
</section>

<nav class="sa-tabs sa-cm-tabs" aria-label="Commission sections">
    <a href="commission.php?sub=sniper" class="sa-tab <?= $sub === 'sniper' ? 'active' : '' ?>">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M13 2L3 14h8l-1 8 10-12h-8l1-8z"/></svg>
        Sniper Plan
    </a>
    <a href="commission.php?sub=binary" class="sa-tab <?= $sub === 'binary' ? 'active' : '' ?>">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="5" r="3"/><circle cx="6" cy="19" r="3"/><circle cx="18" cy="19" r="3"/></svg>
        Binary / Referral
    </a>
    <?php if (!$sniperOn): ?>
    <a href="commission.php?sub=level" class="sa-tab <?= $sub === 'level' ? 'active' : '' ?>">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/></svg>
        Level income
    </a>
    <?php endif; ?>
</nav>

<?php if ($sub === 'sniper'): ?>
<form method="post" class="sa-cm-form">
    <input type="hidden" name="sub" value="sniper">

    <div class="sa-cm-jump" aria-label="Jump to section">
        <a href="#cm-plan">Plan</a>
        <a href="#cm-joining">Joining</a>
        <a href="#cm-booster1">Booster 1</a>
        <a href="#cm-team">Team</a>
        <a href="#cm-sponsor">Sponsor</a>
        <a href="#cm-levels">Levels</a>
        <a href="#cm-withdraw">Withdraw</a>
        <a href="#cm-salary">Salary</a>
    </div>

    <section class="sa-cm-card" id="cm-plan">
        <div class="sa-cm-card-head">
            <?= $cmIco('<path d="M13 2L3 14h8l-1 8 10-12h-8l1-8z"/>') ?>
            <div>
                <h2>Sniper Money plan</h2>
                <p>All entry values below are editable. Amounts are USDT ($).</p>
            </div>
        </div>
        <div class="sa-cm-card-body">
            <label class="sa-cm-switch">
                <input type="checkbox" name="sniper_plan_enabled" value="1" <?= $sniperOn ? 'checked' : '' ?>>
                <span class="sa-cm-switch-ui" aria-hidden="true"></span>
                <span class="sa-cm-switch-copy">
                    <strong>Sniper plan enabled</strong>
                    <small>Sponsor and level engine. Binary matching stays off while this is on.</small>
                </span>
            </label>
        </div>
    </section>

    <section class="sa-cm-card" id="cm-joining">
        <div class="sa-cm-card-head">
            <?= $cmIco('<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M7 9h4M7 13h10"/>') ?>
            <div>
                <h3>Joining &amp; daily trade margin</h3>
                <p>Package step, daily ROI rate, and 2X income caps.</p>
            </div>
        </div>
        <div class="sa-cm-card-body">
            <div class="sa-form-grid">
                <div class="form-group">
                    <label for="sniper_joining_multiple">Joining multiple (USDT)</label>
                    <input id="sniper_joining_multiple" type="number" step="1" min="1" name="sniper_joining_multiple" value="<?= e($s('sniper_joining_multiple', '100')) ?>">
                    <span class="sa-field-hint">100, 200, 300…</span>
                </div>
                <div class="form-group">
                    <label for="sniper_daily_margin_percent">Daily trade margin %</label>
                    <input id="sniper_daily_margin_percent" type="number" step="0.01" min="0" name="sniper_daily_margin_percent" value="<?= e($s('sniper_daily_margin_percent', '0.50')) ?>">
                </div>
                <div class="form-group">
                    <label for="sniper_trade_cap_multiple">Trade margin cap (× principal)</label>
                    <input id="sniper_trade_cap_multiple" type="number" step="0.01" min="1" name="sniper_trade_cap_multiple" value="<?= e($s('sniper_trade_cap_multiple', '2')) ?>">
                </div>
                <div class="form-group">
                    <label for="sniper_working_cap_multiple">Working income cap (× principal)</label>
                    <input id="sniper_working_cap_multiple" type="number" step="0.01" min="1" name="sniper_working_cap_multiple" value="<?= e($s('sniper_working_cap_multiple', '2')) ?>">
                </div>
            </div>
        </div>
    </section>

    <div class="sa-cm-split">
        <section class="sa-cm-card" id="cm-booster1">
            <div class="sa-cm-card-head">
                <?= $cmIco('<path d="M12 2l2.4 6.9H22l-5.6 4.2 2.1 6.9L12 16.8 5.5 20l2.1-6.9L2 8.9h7.6z"/>') ?>
                <div>
                    <h3>Booster 1</h3>
                    <p>Direct business window that lifts daily margin.</p>
                </div>
            </div>
            <div class="sa-cm-card-body">
                <div class="sa-form-grid sa-cm-grid-1">
                    <div class="form-group">
                        <label for="sniper_booster1_days">Window (days)</label>
                        <input id="sniper_booster1_days" type="number" step="1" min="1" name="sniper_booster1_days" value="<?= e($s('sniper_booster1_days', '7')) ?>">
                    </div>
                    <div class="form-group">
                        <label for="sniper_booster1_direct_multiple">Direct business multiple</label>
                        <input id="sniper_booster1_direct_multiple" type="number" step="0.01" min="1" name="sniper_booster1_direct_multiple" value="<?= e($s('sniper_booster1_direct_multiple', '2')) ?>">
                        <span class="sa-field-hint">2 = 2× own package</span>
                    </div>
                    <div class="form-group">
                        <label for="sniper_booster1_margin_percent">Margin after Booster 1 %</label>
                        <input id="sniper_booster1_margin_percent" type="number" step="0.01" min="0" name="sniper_booster1_margin_percent" value="<?= e($s('sniper_booster1_margin_percent', '1')) ?>">
                    </div>
                </div>
            </div>
        </section>

        <section class="sa-cm-card" id="cm-team">
            <div class="sa-cm-card-head">
                <?= $cmIco('<circle cx="9" cy="8" r="3"/><circle cx="17" cy="9" r="2.4"/><path d="M3.5 19c.6-3.2 2.8-5 5.5-5s4.9 1.8 5.5 5"/><path d="M14 19c.4-2.1 1.8-3.4 3.6-3.4 1.5 0 2.8.9 3.4 2.4"/>') ?>
                <div>
                    <h3>Team Booster</h3>
                    <p>Directs plus team business for the higher margin.</p>
                </div>
            </div>
            <div class="sa-cm-card-body">
                <div class="sa-form-grid sa-cm-grid-1">
                    <div class="form-group">
                        <label for="sniper_team_booster_days">Window (days)</label>
                        <input id="sniper_team_booster_days" type="number" step="1" min="1" name="sniper_team_booster_days" value="<?= e($s('sniper_team_booster_days', '15')) ?>">
                    </div>
                    <div class="form-group">
                        <label for="sniper_team_booster_directs">Directs required</label>
                        <input id="sniper_team_booster_directs" type="number" step="1" min="1" name="sniper_team_booster_directs" value="<?= e($s('sniper_team_booster_directs', '5')) ?>">
                    </div>
                    <div class="form-group">
                        <label for="sniper_team_booster_team_business">Team business (USDT)</label>
                        <input id="sniper_team_booster_team_business" type="number" step="0.01" min="0" name="sniper_team_booster_team_business" value="<?= e($s('sniper_team_booster_team_business', '5000')) ?>">
                    </div>
                    <div class="form-group">
                        <label for="sniper_team_booster_margin_percent">Margin after Team Booster %</label>
                        <input id="sniper_team_booster_margin_percent" type="number" step="0.01" min="0" name="sniper_team_booster_margin_percent" value="<?= e($s('sniper_team_booster_margin_percent', '2')) ?>">
                    </div>
                </div>
            </div>
        </section>
    </div>

    <section class="sa-cm-card" id="cm-sponsor">
        <div class="sa-cm-card-head">
            <?= $cmIco('<path d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/>') ?>
            <div>
                <h3>Sponsor income (20% as daily)</h3>
                <p>Paid daily from the sponsor schedule, not from the binary referral %.</p>
            </div>
        </div>
        <div class="sa-cm-card-body">
            <div class="sa-form-grid">
                <div class="form-group">
                    <label for="sniper_sponsor_daily_percent">Daily %</label>
                    <input id="sniper_sponsor_daily_percent" type="number" step="0.01" min="0" name="sniper_sponsor_daily_percent" value="<?= e($s('sniper_sponsor_daily_percent', '0.50')) ?>">
                </div>
                <div class="form-group">
                    <label for="sniper_sponsor_days">Days</label>
                    <input id="sniper_sponsor_days" type="number" step="1" min="1" name="sniper_sponsor_days" value="<?= e($s('sniper_sponsor_days', '40')) ?>">
                    <span class="sa-field-hint">0.50% × 40 = 20%</span>
                </div>
            </div>
        </div>
    </section>

    <section class="sa-cm-card" id="cm-levels">
        <div class="sa-cm-card-head">
            <?= $cmIco('<path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/>') ?>
            <div>
                <h3>Level ROI-to-ROI</h3>
                <p>Each level is a share of the downline daily margin.</p>
            </div>
        </div>
        <div class="sa-cm-card-body">
            <div class="sa-form-grid">
                <div class="form-group">
                    <label for="sniper_level_base_max">Base levels max</label>
                    <input id="sniper_level_base_max" type="number" step="1" min="1" max="20" name="sniper_level_base_max" value="<?= e($s('sniper_level_base_max', '10')) ?>">
                </div>
                <div class="form-group">
                    <label for="sniper_level_max">Max levels</label>
                    <input id="sniper_level_max" type="number" step="1" min="1" max="20" name="sniper_level_max" value="<?= e((string) $sniperLevelMax) ?>">
                </div>
                <div class="form-group">
                    <label for="sniper_level_open_all_directs">Directs to open all base levels</label>
                    <input id="sniper_level_open_all_directs" type="number" step="1" min="1" name="sniper_level_open_all_directs" value="<?= e($s('sniper_level_open_all_directs', '5')) ?>">
                </div>
                <div class="form-group">
                    <label for="sniper_level_upgrade_window_days">Level 11–20 unlock window (days)</label>
                    <input id="sniper_level_upgrade_window_days" type="number" step="1" min="1" name="sniper_level_upgrade_window_days" value="<?= e($s('sniper_level_upgrade_window_days', '7')) ?>">
                </div>
                <div class="form-group">
                    <label for="sniper_level_upgrade_percent">Level 11–20 default %</label>
                    <input id="sniper_level_upgrade_percent" type="number" step="0.01" min="0" name="sniper_level_upgrade_percent" value="<?= e($s('sniper_level_upgrade_percent', '0.25')) ?>">
                    <span class="sa-field-hint">Informational; edit each level below</span>
                </div>
            </div>

            <div class="sa-cm-level-head">
                <strong>Level rates</strong>
                <span><?= (int) $sniperLevelMax ?> levels · % of downline daily margin</span>
            </div>
            <div class="sa-cm-levels">
                <?php for ($i = 1; $i <= $sniperLevelMax; $i++): ?>
                <label class="sa-cm-level<?= $i > 10 ? ' is-upgrade' : '' ?>">
                    <span>L<?= $i ?></span>
                    <input type="number" step="0.01" min="0" name="sniper_level_<?= $i ?>_percent" aria-label="Level <?= $i ?> % of downline daily margin"
                           value="<?= e($s('sniper_level_' . $i . '_percent', (string) sniper_plan_level_percent($i))) ?>">
                    <em>%</em>
                </label>
                <?php endfor; ?>
            </div>
        </div>
    </section>

    <section class="sa-cm-card" id="cm-withdraw">
        <div class="sa-cm-card-head">
            <?= $cmIco('<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M12 14h6"/>') ?>
            <div>
                <h3>Withdraw</h3>
                <p>Fee, step amount, weekday windows, and salary leg cap.</p>
            </div>
        </div>
        <div class="sa-cm-card-body">
            <div class="sa-form-grid">
                <div class="form-group">
                    <label for="sniper_trade_withdraw_fee_percent">Daily ROI withdraw fee %</label>
                    <input id="sniper_trade_withdraw_fee_percent" type="number" step="0.01" min="0" name="sniper_trade_withdraw_fee_percent" value="<?= e($s('sniper_trade_withdraw_fee_percent', '0')) ?>">
                </div>
                <div class="form-group">
                    <label for="sniper_working_withdraw_fee_percent">Working withdraw fee %</label>
                    <input id="sniper_working_withdraw_fee_percent" type="number" step="0.01" min="0" name="sniper_working_withdraw_fee_percent" value="<?= e($s('sniper_working_withdraw_fee_percent', '10')) ?>">
                </div>
                <div class="form-group">
                    <label for="sniper_withdraw_multiple">Withdraw multiple (USDT)</label>
                    <input id="sniper_withdraw_multiple" type="number" step="0.01" min="0" name="sniper_withdraw_multiple" value="<?= e($s('sniper_withdraw_multiple', '10')) ?>">
                </div>
                <div class="form-group">
                    <label for="sniper_salary_leg_cap_percent">Salary leg cap %</label>
                    <input id="sniper_salary_leg_cap_percent" type="number" step="0.01" min="1" max="100" name="sniper_salary_leg_cap_percent" value="<?= e($s('sniper_salary_leg_cap_percent', '50')) ?>">
                    <span class="sa-field-hint">50 = 50%–50% count</span>
                </div>
            </div>

            <?php $savedWithdrawDays = sniper_plan_withdraw_days(sniper_plan_working_wallet()); ?>
            <div class="sa-cm-level-head">
                <strong>Income Wallet withdrawal days</strong>
                <span>Members can request an Income Wallet withdrawal only on the selected days.</span>
            </div>
            <input type="hidden" name="withdraw_days_form" value="1">
            <div class="sa-cm-days" role="group" aria-label="Income Wallet withdrawal days">
                <?php foreach (sniper_plan_weekdays() as $dayNum => $dayName): ?>
                <label class="sa-cm-day">
                    <input type="checkbox" name="withdraw_days[]" value="<?= (int) $dayNum ?>" <?= in_array($dayNum, $savedWithdrawDays, true) ? 'checked' : '' ?>>
                    <span><?= e($dayName) ?></span>
                </label>
                <?php endforeach; ?>
            </div>

            <?php $savedTradeWithdrawDays = sniper_plan_withdraw_days(sniper_plan_trade_wallet()); ?>
            <div class="sa-cm-level-head">
                <strong>Daily ROI Wallet withdrawal days</strong>
                <span>Members can request a Daily ROI Wallet withdrawal only on the selected days.</span>
            </div>
            <input type="hidden" name="trade_withdraw_days_form" value="1">
            <div class="sa-cm-days" role="group" aria-label="Daily ROI Wallet withdrawal days">
                <?php foreach (sniper_plan_weekdays() as $dayNum => $dayName): ?>
                <label class="sa-cm-day">
                    <input type="checkbox" name="trade_withdraw_days[]" value="<?= (int) $dayNum ?>" <?= in_array($dayNum, $savedTradeWithdrawDays, true) ? 'checked' : '' ?>>
                    <span><?= e($dayName) ?></span>
                </label>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="sa-cm-card" id="cm-salary">
        <div class="sa-cm-card-head">
            <?= $cmIco('<path d="M12 1v22"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/>') ?>
            <div>
                <h3>Salary slabs</h3>
                <p>One active salary at a time. Each slab can be earned once. Salary amount is weekly for the listed weeks.</p>
            </div>
        </div>
        <div class="sa-cm-card-body">
            <div class="sa-cm-salary">
                <div class="sa-cm-salary-head" aria-hidden="true">
                    <span>Key</span>
                    <span>Team count</span>
                    <span>Count mode</span>
                    <span>Business</span>
                    <span>Weekly salary</span>
                    <span>Weeks</span>
                </div>
                <?php foreach ($salarySlabs as $row): ?>
                <div class="sa-cm-slab">
                    <label>
                        <span>Key</span>
                        <input type="text" name="salary_key[]" value="<?= e($row['key']) ?>">
                    </label>
                    <label>
                        <span>Team count</span>
                        <input type="number" name="salary_team[]" value="<?= (int) $row['team'] ?>" min="0">
                    </label>
                    <label>
                        <span>Count mode</span>
                        <select name="salary_team_mode[]">
                            <option value="direct" <?= $row['team_mode'] === 'direct' ? 'selected' : '' ?>>Direct</option>
                            <option value="team" <?= $row['team_mode'] === 'team' ? 'selected' : '' ?>>Team</option>
                        </select>
                    </label>
                    <label>
                        <span>Business</span>
                        <input type="number" step="0.01" name="salary_business[]" value="<?= e((string) $row['business']) ?>" min="0">
                    </label>
                    <label>
                        <span>Weekly salary</span>
                        <input type="number" step="0.01" name="salary_amount[]" value="<?= e((string) $row['salary']) ?>" min="0">
                    </label>
                    <label>
                        <span>Weeks</span>
                        <input type="number" name="salary_weeks[]" value="<?= (int) $row['weeks'] ?>" min="1">
                    </label>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <div class="sa-cm-note">
        <strong>Daily cron</strong>
        <code>php cron/daily-sniper.php</code>
        <?php if (!empty($settings['sniper_daily_last_run_at'])): ?>
            <span>Last run <?= e($settings['sniper_daily_last_run_at']) ?>
            (<?= e($settings['sniper_daily_last_message'] ?? '') ?>)</span>
        <?php endif; ?>
    </div>

    <div class="sa-cm-sticky">
        <div class="sa-cm-sticky-copy">
            <strong>Save Sniper plan</strong>
            <span>Rates update for daily margin, boosters, levels and salary.</span>
        </div>
        <button type="submit" class="btn btn-primary">Save Sniper plan</button>
    </div>
</form>

<?php elseif ($sub === 'binary'): ?>
<form method="post" class="sa-cm-form">
    <input type="hidden" name="sub" value="binary">
    <section class="sa-cm-card">
        <div class="sa-cm-card-head">
            <?= $cmIco('<circle cx="12" cy="5" r="3"/><circle cx="6" cy="19" r="3"/><circle cx="18" cy="19" r="3"/>') ?>
            <div>
                <h2>Binary, referral &amp; matching</h2>
                <p>Legacy pair matching. Keep off while Sniper plan is enabled.</p>
            </div>
        </div>
        <div class="sa-cm-card-body">
            <?php if ($sniperOn): ?>
            <p class="sa-cm-banner">Sniper plan is on, so binary income stays locked off. These fields are kept for the legacy plan.</p>
            <?php endif; ?>
            <label class="sa-cm-switch">
                <input type="checkbox" name="binary_income_enabled" value="1" <?= ($settings['binary_income_enabled'] ?? '1') === '1' ? 'checked' : '' ?> <?= $sniperOn ? 'disabled' : '' ?>>
                <span class="sa-cm-switch-ui" aria-hidden="true"></span>
                <span class="sa-cm-switch-copy">
                    <strong>Binary income enabled</strong>
                    <small><?= $sniperOn ? 'Locked while Sniper plan is enabled.' : 'Turn on for pair matching on the binary plan.' ?></small>
                </span>
            </label>
            <div class="sa-form-grid">
                <div class="form-group">
                    <label for="binary_commission_percent">Binary commission %</label>
                    <input id="binary_commission_percent" type="number" step="0.01" min="0" name="binary_commission_percent" value="<?= e($settings['binary_commission_percent'] ?? '0') ?>">
                </div>
                <div class="form-group">
                    <label for="referral_commission_percent">Referral commission %</label>
                    <input id="referral_commission_percent" type="number" step="0.01" min="0" name="referral_commission_percent" value="<?= e($settings['referral_commission_percent'] ?? '0') ?>">
                    <span class="sa-field-hint">Sniper sponsor uses its own daily schedule, not this %</span>
                </div>
                <div class="form-group">
                    <label for="matching_commission_percent">Matching commission %</label>
                    <input id="matching_commission_percent" type="number" step="0.01" min="0" name="matching_commission_percent" value="<?= e($settings['matching_commission_percent'] ?? '0') ?>">
                </div>
                <div class="form-group">
                    <label for="binary_pair_bv">Pair BV</label>
                    <input id="binary_pair_bv" type="number" step="0.01" min="0" name="binary_pair_bv" value="<?= e($settings['binary_pair_bv'] ?? '0') ?>">
                </div>
                <div class="form-group">
                    <label for="binary_matching_ratio">Binary Matching Ratio</label>
                    <select id="binary_matching_ratio" name="binary_matching_ratio">
                        <option value="1:1" <?= ($settings['binary_matching_ratio'] ?? '1:1') === '1:1' ? 'selected' : '' ?>>1:1 (Always 1:1)</option>
                        <option value="2:1_then_1:1" <?= ($settings['binary_matching_ratio'] ?? '1:1') === '2:1_then_1:1' ? 'selected' : '' ?>>First Pair 2:1 or 1:2, then 1:1</option>
                        <option value="2:1" <?= ($settings['binary_matching_ratio'] ?? '1:1') === '2:1' ? 'selected' : '' ?>>2:1 or 1:2 (Always)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="binary_flush_pairs">Flush pairs (0 = no)</label>
                    <input id="binary_flush_pairs" type="number" step="1" min="0" name="binary_flush_pairs" value="<?= e($settings['binary_flush_pairs'] ?? '0') ?>">
                </div>
                <div class="form-group">
                    <label for="daily_closing_admin_charge">Daily closing admin charge %</label>
                    <input id="daily_closing_admin_charge" type="number" step="0.01" min="0" name="daily_closing_admin_charge" value="<?= e($settings['daily_closing_admin_charge'] ?? '0') ?>">
                </div>
            </div>
        </div>
    </section>
    <div class="sa-cm-sticky">
        <div class="sa-cm-sticky-copy">
            <strong>Save binary rates</strong>
            <span>Legacy matching values stay stored even while Sniper is on.</span>
        </div>
        <button type="submit" class="btn btn-primary">Save binary rates</button>
    </div>
</form>
<?php else: ?>
<form method="post" class="sa-cm-form">
    <input type="hidden" name="sub" value="level">
    <section class="sa-cm-card">
        <div class="sa-cm-card-head">
            <?= $cmIco('<path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/>') ?>
            <div>
                <h2>Level income ladder</h2>
                <p>With Sniper plan on, these % are ROI-to-ROI (share of downline daily margin), not package %.</p>
            </div>
        </div>
        <div class="sa-cm-card-body">
            <label class="sa-cm-switch">
                <input type="checkbox" name="level_income_enabled" value="1" <?= ($settings['level_income_enabled'] ?? '1') === '1' ? 'checked' : '' ?>>
                <span class="sa-cm-switch-ui" aria-hidden="true"></span>
                <span class="sa-cm-switch-copy">
                    <strong>Level income enabled</strong>
                    <small>Required when the install uses level, unilevel, matrix, or Sniper.</small>
                </span>
            </label>
            <div class="sa-form-grid" style="margin-bottom:1rem">
                <div class="form-group">
                    <label for="level_income_levels">Number of levels (1–20)</label>
                    <input id="level_income_levels" type="number" min="1" max="20" name="level_income_levels" value="<?= (int) $levelCount ?>">
                </div>
            </div>
            <div class="sa-cm-levels">
                <?php for ($i = 1; $i <= $levelCount; $i++): ?>
                <label class="sa-cm-level">
                    <span>L<?= $i ?></span>
                    <input type="number" step="0.01" min="0" name="level_<?= $i ?>_percent" aria-label="Level <?= $i ?> %" value="<?= e($settings['level_' . $i . '_percent'] ?? '0') ?>">
                    <em>%</em>
                </label>
                <?php endfor; ?>
            </div>
        </div>
    </section>
    <div class="sa-cm-sticky">
        <div class="sa-cm-sticky-copy">
            <strong>Save level rates</strong>
            <span>Level income percentages update for this install.</span>
        </div>
        <button type="submit" class="btn btn-primary">Save level rates</button>
    </div>
</form>
<?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
