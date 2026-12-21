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
            'sniper_trade_withdraw_days',
            'sniper_working_withdraw_days',
            'sniper_withdraw_multiple',
            'sniper_repurchase_amount',
            'sniper_repurchase_days',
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
                $saveSetting($pdo, 'wallet_name_income', 'Working Wallet');
            }
            $saveSetting($pdo, 'min_withdrawal', (string) max(0, (float) ($_POST['sniper_withdraw_multiple'] ?? 10)));
            sniper_plan_seed_packages($pdo);
            sniper_plan_ensure_schema($pdo);
        }

        $auditKeys = array_merge(
            ['sniper_plan_enabled', 'sniper_salary_slabs', 'plan_mode', 'currency', 'currency_symbol'],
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
?>
<section class="sa-hero">
    <div>
        <span class="sa-hero-kicker">Payout engine</span>
        <h1>Commission Rates</h1>
        <p>Only Super Admin can edit these. Sniper plan entries drive daily margin, boosters, sponsor, levels and salary.</p>
    </div>
</section>

<nav class="sa-tabs" aria-label="Commission sections">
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
<form method="post" class="sa-panel">
    <input type="hidden" name="sub" value="sniper">
    <div class="sa-panel-head">
        <div>
            <h2>Sniper Money plan</h2>
            <p>All entry values below are editable. Amounts are USDT ($).</p>
        </div>
    </div>
    <div class="sa-panel-body">
        <label class="sa-toggle-row">
            <input type="checkbox" name="sniper_plan_enabled" value="1" <?= $sniperOn ? 'checked' : '' ?>>
            Sniper plan enabled (sponsor / level engine)
        </label>

        <h3 style="margin:1.25rem 0 0.75rem;font-size:1rem">Joining &amp; daily trade margin</h3>
        <div class="sa-form-grid">
            <div class="form-group">
                <label>Joining multiple (USDT)</label>
                <input type="number" step="1" min="1" name="sniper_joining_multiple" value="<?= e($s('sniper_joining_multiple', '100')) ?>">
                <span class="sa-field-hint">100, 200, 300…</span>
            </div>
            <div class="form-group">
                <label>Daily trade margin %</label>
                <input type="number" step="0.01" min="0" name="sniper_daily_margin_percent" value="<?= e($s('sniper_daily_margin_percent', '0.50')) ?>">
            </div>
            <div class="form-group">
                <label>Trade margin cap (× principal)</label>
                <input type="number" step="0.01" min="1" name="sniper_trade_cap_multiple" value="<?= e($s('sniper_trade_cap_multiple', '2')) ?>">
            </div>
            <div class="form-group">
                <label>Working income cap (× principal)</label>
                <input type="number" step="0.01" min="1" name="sniper_working_cap_multiple" value="<?= e($s('sniper_working_cap_multiple', '2')) ?>">
            </div>
        </div>

        <h3 style="margin:1.25rem 0 0.75rem;font-size:1rem">Booster 1</h3>
        <div class="sa-form-grid">
            <div class="form-group">
                <label>Window (days)</label>
                <input type="number" step="1" min="1" name="sniper_booster1_days" value="<?= e($s('sniper_booster1_days', '7')) ?>">
            </div>
            <div class="form-group">
                <label>Direct business multiple</label>
                <input type="number" step="0.01" min="1" name="sniper_booster1_direct_multiple" value="<?= e($s('sniper_booster1_direct_multiple', '2')) ?>">
                <span class="sa-field-hint">2 = 2× own package</span>
            </div>
            <div class="form-group">
                <label>Margin after Booster 1 %</label>
                <input type="number" step="0.01" min="0" name="sniper_booster1_margin_percent" value="<?= e($s('sniper_booster1_margin_percent', '1')) ?>">
            </div>
        </div>

        <h3 style="margin:1.25rem 0 0.75rem;font-size:1rem">Team Booster</h3>
        <div class="sa-form-grid">
            <div class="form-group">
                <label>Window (days)</label>
                <input type="number" step="1" min="1" name="sniper_team_booster_days" value="<?= e($s('sniper_team_booster_days', '15')) ?>">
            </div>
            <div class="form-group">
                <label>Directs required</label>
                <input type="number" step="1" min="1" name="sniper_team_booster_directs" value="<?= e($s('sniper_team_booster_directs', '5')) ?>">
            </div>
            <div class="form-group">
                <label>Team business (USDT)</label>
                <input type="number" step="0.01" min="0" name="sniper_team_booster_team_business" value="<?= e($s('sniper_team_booster_team_business', '5000')) ?>">
            </div>
            <div class="form-group">
                <label>Margin after Team Booster %</label>
                <input type="number" step="0.01" min="0" name="sniper_team_booster_margin_percent" value="<?= e($s('sniper_team_booster_margin_percent', '2')) ?>">
            </div>
        </div>

        <h3 style="margin:1.25rem 0 0.75rem;font-size:1rem">Sponsor income (20% as daily)</h3>
        <div class="sa-form-grid">
            <div class="form-group">
                <label>Daily %</label>
                <input type="number" step="0.01" min="0" name="sniper_sponsor_daily_percent" value="<?= e($s('sniper_sponsor_daily_percent', '0.50')) ?>">
            </div>
            <div class="form-group">
                <label>Days</label>
                <input type="number" step="1" min="1" name="sniper_sponsor_days" value="<?= e($s('sniper_sponsor_days', '40')) ?>">
                <span class="sa-field-hint">0.50% × 40 = 20%</span>
            </div>
        </div>

        <h3 style="margin:1.25rem 0 0.75rem;font-size:1rem">Level ROI-to-ROI</h3>
        <div class="sa-form-grid">
            <div class="form-group">
                <label>Base levels max</label>
                <input type="number" step="1" min="1" max="20" name="sniper_level_base_max" value="<?= e($s('sniper_level_base_max', '10')) ?>">
            </div>
            <div class="form-group">
                <label>Max levels</label>
                <input type="number" step="1" min="1" max="20" name="sniper_level_max" value="<?= e((string) $sniperLevelMax) ?>">
            </div>
            <div class="form-group">
                <label>Directs to open all base levels</label>
                <input type="number" step="1" min="1" name="sniper_level_open_all_directs" value="<?= e($s('sniper_level_open_all_directs', '5')) ?>">
            </div>
            <div class="form-group">
                <label>Level 11–20 unlock window (days)</label>
                <input type="number" step="1" min="1" name="sniper_level_upgrade_window_days" value="<?= e($s('sniper_level_upgrade_window_days', '7')) ?>">
            </div>
            <div class="form-group">
                <label>Level 11–20 default %</label>
                <input type="number" step="0.01" min="0" name="sniper_level_upgrade_percent" value="<?= e($s('sniper_level_upgrade_percent', '0.25')) ?>">
                <span class="sa-field-hint">Informational; edit each level below</span>
            </div>
        </div>
        <div class="sa-form-grid" style="margin-top:0.75rem">
            <?php for ($i = 1; $i <= $sniperLevelMax; $i++): ?>
            <div class="form-group">
                <label>Level <?= $i ?> % (of downline daily margin)</label>
                <input type="number" step="0.01" min="0" name="sniper_level_<?= $i ?>_percent"
                       value="<?= e($s('sniper_level_' . $i . '_percent', (string) sniper_plan_level_percent($i))) ?>">
            </div>
            <?php endfor; ?>
        </div>

        <h3 style="margin:1.25rem 0 0.75rem;font-size:1rem">Withdraw &amp; repurchase</h3>
        <div class="sa-form-grid">
            <div class="form-group">
                <label>Working withdraw fee %</label>
                <input type="number" step="0.01" min="0" name="sniper_working_withdraw_fee_percent" value="<?= e($s('sniper_working_withdraw_fee_percent', '10')) ?>">
            </div>
            <div class="form-group">
                <label>Withdraw multiple (USDT)</label>
                <input type="number" step="0.01" min="0" name="sniper_withdraw_multiple" value="<?= e($s('sniper_withdraw_multiple', '10')) ?>">
            </div>
            <div class="form-group">
                <label>Trade withdraw weekdays</label>
                <input type="text" name="sniper_trade_withdraw_days" value="<?= e($s('sniper_trade_withdraw_days', '6,0')) ?>">
                <span class="sa-field-hint">PHP weekday: 0=Sun … 6=Sat</span>
            </div>
            <div class="form-group">
                <label>Working withdraw weekdays</label>
                <input type="text" name="sniper_working_withdraw_days" value="<?= e($s('sniper_working_withdraw_days', '0,1,2,3,4,5,6')) ?>">
            </div>
            <div class="form-group">
                <label>Repurchase amount (USDT)</label>
                <input type="number" step="0.01" min="0" name="sniper_repurchase_amount" value="<?= e($s('sniper_repurchase_amount', '20')) ?>">
            </div>
            <div class="form-group">
                <label>Repurchase every (days)</label>
                <input type="number" step="1" min="1" name="sniper_repurchase_days" value="<?= e($s('sniper_repurchase_days', '30')) ?>">
            </div>
            <div class="form-group">
                <label>Salary leg cap %</label>
                <input type="number" step="0.01" min="1" max="100" name="sniper_salary_leg_cap_percent" value="<?= e($s('sniper_salary_leg_cap_percent', '50')) ?>">
                <span class="sa-field-hint">50 = 50%–50% count</span>
            </div>
        </div>

        <h3 style="margin:1.25rem 0 0.75rem;font-size:1rem">Salary slabs</h3>
        <p class="sa-field-hint" style="margin-bottom:0.75rem">One active salary at a time. Each slab can be earned once. Salary amount is weekly for the listed weeks.</p>
        <div style="overflow-x:auto">
            <table class="sa-table" style="min-width:720px">
                <thead>
                    <tr>
                        <th>Key</th>
                        <th>Team count</th>
                        <th>Count mode</th>
                        <th>Business</th>
                        <th>Weekly salary</th>
                        <th>Weeks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($salarySlabs as $row): ?>
                    <tr>
                        <td><input type="text" name="salary_key[]" value="<?= e($row['key']) ?>" style="width:5rem"></td>
                        <td><input type="number" name="salary_team[]" value="<?= (int) $row['team'] ?>" min="0" style="width:6rem"></td>
                        <td>
                            <select name="salary_team_mode[]">
                                <option value="direct" <?= $row['team_mode'] === 'direct' ? 'selected' : '' ?>>Direct</option>
                                <option value="team" <?= $row['team_mode'] === 'team' ? 'selected' : '' ?>>Team</option>
                            </select>
                        </td>
                        <td><input type="number" step="0.01" name="salary_business[]" value="<?= e((string) $row['business']) ?>" min="0" style="width:8rem"></td>
                        <td><input type="number" step="0.01" name="salary_amount[]" value="<?= e((string) $row['salary']) ?>" min="0" style="width:7rem"></td>
                        <td><input type="number" name="salary_weeks[]" value="<?= (int) $row['weeks'] ?>" min="1" style="width:5rem"></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="sa-form-actions" style="margin-top:1.25rem">
            <button type="submit" class="btn btn-primary">Save Sniper plan</button>
        </div>
        <p class="sa-field-hint" style="margin-top:0.75rem">
            Daily cron: <code>php cron/daily-sniper.php</code>
            <?php if (!empty($settings['sniper_daily_last_run_at'])): ?>
                · Last run <?= e($settings['sniper_daily_last_run_at']) ?>
                (<?= e($settings['sniper_daily_last_message'] ?? '') ?>)
            <?php endif; ?>
        </p>
    </div>
</form>

<?php elseif ($sub === 'binary'): ?>
<form method="post" class="sa-panel">
    <input type="hidden" name="sub" value="binary">
    <div class="sa-panel-head">
        <div>
            <h2>Binary, referral &amp; matching</h2>
            <p>Legacy pair matching. Keep off while Sniper plan is enabled.</p>
        </div>
    </div>
    <div class="sa-panel-body">
        <label class="sa-toggle-row">
            <input type="checkbox" name="binary_income_enabled" value="1" <?= ($settings['binary_income_enabled'] ?? '1') === '1' ? 'checked' : '' ?> <?= $sniperOn ? 'disabled' : '' ?>>
            Binary income enabled
        </label>
        <div class="sa-form-grid">
            <div class="form-group">
                <label>Binary commission %</label>
                <input type="number" step="0.01" min="0" name="binary_commission_percent" value="<?= e($settings['binary_commission_percent'] ?? '0') ?>">
            </div>
            <div class="form-group">
                <label>Referral commission %</label>
                <input type="number" step="0.01" min="0" name="referral_commission_percent" value="<?= e($settings['referral_commission_percent'] ?? '0') ?>">
                <span class="sa-field-hint">Sniper sponsor uses its own daily schedule, not this %</span>
            </div>
            <div class="form-group">
                <label>Matching commission %</label>
                <input type="number" step="0.01" min="0" name="matching_commission_percent" value="<?= e($settings['matching_commission_percent'] ?? '0') ?>">
            </div>
            <div class="form-group">
                <label>Pair BV</label>
                <input type="number" step="0.01" min="0" name="binary_pair_bv" value="<?= e($settings['binary_pair_bv'] ?? '0') ?>">
            </div>
            <div class="form-group">
                <label>Binary Matching Ratio</label>
                <select name="binary_matching_ratio">
                    <option value="1:1" <?= ($settings['binary_matching_ratio'] ?? '1:1') === '1:1' ? 'selected' : '' ?>>1:1 (Always 1:1)</option>
                    <option value="2:1_then_1:1" <?= ($settings['binary_matching_ratio'] ?? '1:1') === '2:1_then_1:1' ? 'selected' : '' ?>>First Pair 2:1 or 1:2, then 1:1</option>
                    <option value="2:1" <?= ($settings['binary_matching_ratio'] ?? '1:1') === '2:1' ? 'selected' : '' ?>>2:1 or 1:2 (Always)</option>
                </select>
            </div>
            <div class="form-group">
                <label>Flush pairs (0 = no)</label>
                <input type="number" step="1" min="0" name="binary_flush_pairs" value="<?= e($settings['binary_flush_pairs'] ?? '0') ?>">
            </div>
            <div class="form-group">
                <label>Daily closing admin charge %</label>
                <input type="number" step="0.01" min="0" name="daily_closing_admin_charge" value="<?= e($settings['daily_closing_admin_charge'] ?? '0') ?>">
            </div>
        </div>
        <div class="sa-form-actions">
            <button type="submit" class="btn btn-primary">Save binary rates</button>
        </div>
    </div>
</form>
<?php else: ?>
<form method="post" class="sa-panel">
    <input type="hidden" name="sub" value="level">
    <div class="sa-panel-head">
        <div>
            <h2>Level income ladder</h2>
            <p>With Sniper plan on, these % are ROI-to-ROI (share of downline daily margin), not package %.</p>
        </div>
    </div>
    <div class="sa-panel-body">
        <label class="sa-toggle-row">
            <input type="checkbox" name="level_income_enabled" value="1" <?= ($settings['level_income_enabled'] ?? '1') === '1' ? 'checked' : '' ?>>
            Level income enabled
        </label>
        <div class="sa-form-grid" style="margin-bottom:1rem">
            <div class="form-group">
                <label>Number of levels (1–20)</label>
                <input type="number" min="1" max="20" name="level_income_levels" value="<?= (int) $levelCount ?>">
            </div>
        </div>
        <div class="sa-form-grid">
            <?php for ($i = 1; $i <= $levelCount; $i++): ?>
            <div class="form-group">
                <label>Level <?= $i ?> %</label>
                <input type="number" step="0.01" min="0" name="level_<?= $i ?>_percent" value="<?= e($settings['level_' . $i . '_percent'] ?? '0') ?>">
            </div>
            <?php endfor; ?>
        </div>
        <div class="sa-form-actions">
            <button type="submit" class="btn btn-primary">Save level rates</button>
        </div>
    </div>
</form>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
