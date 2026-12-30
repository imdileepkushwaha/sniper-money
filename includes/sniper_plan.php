<?php
/**
 * Sniper Money compensation plan engine.
 * Daily trade margin, boosters, sponsor (0.5% × 40 days), ROI-to-ROI levels, salary, caps, retopup.
 */

require_once __DIR__ . '/wallet.php';

/** @return array<string,string> */
function sniper_plan_defaults(): array
{
    return [
        'sniper_plan_enabled' => '1',
        'sniper_joining_multiple' => '100',
        'sniper_daily_margin_percent' => '0.50',
        'sniper_booster1_days' => '7',
        'sniper_booster1_direct_multiple' => '2',
        'sniper_booster1_margin_percent' => '1',
        'sniper_team_booster_days' => '15',
        'sniper_team_booster_directs' => '5',
        'sniper_team_booster_team_business' => '5000',
        'sniper_team_booster_margin_percent' => '2',
        'sniper_trade_cap_multiple' => '2',
        'sniper_working_cap_multiple' => '2',
        'sniper_sponsor_daily_percent' => '0.50',
        'sniper_sponsor_days' => '40',
        'sniper_direct_income_enabled' => '1',
        'sniper_level_upgrade_percent' => '0.25',
        'sniper_level_base_max' => '10',
        'sniper_level_max' => '20',
        'sniper_level_open_all_directs' => '5',
        'sniper_level_upgrade_window_days' => '7',
        'sniper_working_withdraw_fee_percent' => '10',
        'sniper_trade_withdraw_fee_percent' => '0',
        'sniper_trade_withdraw_days' => '6,0', // Sat=6, Sun=0 (PHP date('w'))
        'sniper_working_withdraw_days' => '0,1,2,3,4,5,6',
        'sniper_withdraw_multiple' => '10',
        'sniper_repurchase_amount' => '20',
        'sniper_repurchase_days' => '30',
        'sniper_salary_leg_cap_percent' => '50',
        'sniper_trade_wallet_key' => 'trade_margin',
        'sniper_working_wallet_key' => 'income',
        'sniper_salary_slabs' => sniper_plan_default_salary_slabs_json(),
        // ROI-to-ROI level % (downline daily margin share)
        'sniper_level_1_percent' => '10',
        'sniper_level_2_percent' => '5',
        'sniper_level_3_percent' => '4',
        'sniper_level_4_percent' => '3',
        'sniper_level_5_percent' => '2',
        'sniper_level_6_percent' => '1',
        'sniper_level_7_percent' => '1',
        'sniper_level_8_percent' => '1',
        'sniper_level_9_percent' => '1',
        'sniper_level_10_percent' => '1',
        'sniper_level_11_percent' => '0.25',
        'sniper_level_12_percent' => '0.25',
        'sniper_level_13_percent' => '0.25',
        'sniper_level_14_percent' => '0.25',
        'sniper_level_15_percent' => '0.25',
        'sniper_level_16_percent' => '0.25',
        'sniper_level_17_percent' => '0.25',
        'sniper_level_18_percent' => '0.25',
        'sniper_level_19_percent' => '0.25',
        'sniper_level_20_percent' => '0.25',
    ];
}

function sniper_plan_default_salary_slabs_json(): string
{
    $slabs = [
        ['key' => 's1', 'team' => 5, 'team_mode' => 'direct', 'business' => 1500, 'salary' => 25, 'weeks' => 5],
        ['key' => 's2', 'team' => 10, 'team_mode' => 'team', 'business' => 5000, 'salary' => 50, 'weeks' => 5],
        ['key' => 's3', 'team' => 25, 'team_mode' => 'team', 'business' => 10000, 'salary' => 100, 'weeks' => 5],
        ['key' => 's4', 'team' => 50, 'team_mode' => 'team', 'business' => 30000, 'salary' => 250, 'weeks' => 7],
        ['key' => 's5', 'team' => 100, 'team_mode' => 'team', 'business' => 100000, 'salary' => 500, 'weeks' => 7],
        ['key' => 's6', 'team' => 200, 'team_mode' => 'team', 'business' => 500000, 'salary' => 700, 'weeks' => 9],
        ['key' => 's7', 'team' => 350, 'team_mode' => 'team', 'business' => 1500000, 'salary' => 1000, 'weeks' => 9],
        ['key' => 's8', 'team' => 500, 'team_mode' => 'team', 'business' => 5000000, 'salary' => 1500, 'weeks' => 11],
        ['key' => 's9', 'team' => 700, 'team_mode' => 'team', 'business' => 12500000, 'salary' => 2000, 'weeks' => 11],
        ['key' => 's10', 'team' => 1000, 'team_mode' => 'team', 'business' => 25000000, 'salary' => 2500, 'weeks' => 11],
        ['key' => 's11', 'team' => 1500, 'team_mode' => 'team', 'business' => 50000000, 'salary' => 3000, 'weeks' => 15],
        ['key' => 's12', 'team' => 3000, 'team_mode' => 'team', 'business' => 250000000, 'salary' => 5000, 'weeks' => 20],
    ];
    return json_encode($slabs, JSON_UNESCAPED_UNICODE);
}

function sniper_plan_enabled(): bool
{
    return setting('sniper_plan_enabled', '1') === '1';
}

function sniper_plan_setting(string $key, ?string $fallback = null): string
{
    $defaults = sniper_plan_defaults();
    if ($fallback === null) {
        $fallback = $defaults[$key] ?? '';
    }
    return setting($key, $fallback);
}

function sniper_plan_float(string $key, float $fallback = 0.0): float
{
    $raw = sniper_plan_setting($key, (string) $fallback);
    return is_numeric($raw) ? (float) $raw : $fallback;
}

function sniper_plan_int(string $key, int $fallback = 0): int
{
    return (int) round(sniper_plan_float($key, (float) $fallback));
}

/** @return list<array{key:string,team:int,team_mode:string,business:float,salary:float,weeks:int}> */
function sniper_plan_salary_slabs(): array
{
    $raw = sniper_plan_setting('sniper_salary_slabs', sniper_plan_default_salary_slabs_json());
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        $decoded = json_decode(sniper_plan_default_salary_slabs_json(), true) ?: [];
    }
    $out = [];
    foreach ($decoded as $i => $row) {
        if (!is_array($row)) {
            continue;
        }
        $key = trim((string) ($row['key'] ?? ('s' . ($i + 1))));
        if ($key === '') {
            $key = 's' . ($i + 1);
        }
        $mode = strtolower((string) ($row['team_mode'] ?? 'team'));
        if (!in_array($mode, ['direct', 'team'], true)) {
            $mode = 'team';
        }
        $out[] = [
            'key' => $key,
            'team' => max(0, (int) ($row['team'] ?? 0)),
            'team_mode' => $mode,
            'business' => max(0.0, (float) ($row['business'] ?? 0)),
            'salary' => max(0.0, (float) ($row['salary'] ?? 0)),
            'weeks' => max(1, (int) ($row['weeks'] ?? 1)),
        ];
    }
    return $out;
}

function sniper_plan_level_percent(int $level): float
{
    if ($level < 1 || $level > 20) {
        return 0.0;
    }
    $defaults = sniper_plan_defaults();
    $key = 'sniper_level_' . $level . '_percent';
    return sniper_plan_float($key, (float) ($defaults[$key] ?? 0));
}

function sniper_plan_income_type_label(string $type): string
{
    return match ($type) {
        'referral' => 'Sponsor',
        'level' => 'Level',
        'salary' => 'Salary',
        'trade_margin' => 'Daily ROI',
        'other' => 'Other',
        default => ucfirst(str_replace('_', ' ', $type)),
    };
}

function sniper_plan_trade_wallet(): string
{
    $key = wallet_normalize_key(sniper_plan_setting('sniper_trade_wallet_key', 'trade_margin'));
    return $key !== '' ? $key : 'trade_margin';
}

function sniper_plan_working_wallet(): string
{
    $key = wallet_normalize_key(sniper_plan_setting('sniper_working_wallet_key', 'income'));
    return $key !== '' ? $key : 'income';
}

function sniper_plan_ensure_defaults(PDO $pdo): void
{
    foreach (sniper_plan_defaults() as $key => $val) {
        try {
            $stmt = $pdo->prepare('SELECT 1 FROM settings WHERE setting_key = ? LIMIT 1');
            $stmt->execute([$key]);
            if (!$stmt->fetchColumn()) {
                feature_save($pdo, $key, $val);
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    // One-time switch of existing installs to weekend withdrawals.
    try {
        $flag = $pdo->prepare('SELECT 1 FROM settings WHERE setting_key = ? LIMIT 1');
        $flag->execute(['sniper_withdraw_days_weekend_v1']);
        if (!$flag->fetchColumn()) {
            feature_save($pdo, 'sniper_working_withdraw_days', '6,0');
            feature_save($pdo, 'sniper_withdraw_days_weekend_v1', '1');
        }
    } catch (Throwable $e) {
        // ignore
    }
}

function sniper_plan_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done || $pdo->inTransaction()) {
        return;
    }

    sniper_plan_ensure_defaults($pdo);
    wallet_ensure_schema($pdo);

    // Widen commissions.type for sniper income keys
    try {
        $col = $pdo->query("SHOW COLUMNS FROM commissions LIKE 'type'")->fetch(PDO::FETCH_ASSOC);
        if ($col && stripos((string) ($col['Type'] ?? ''), 'enum') !== false) {
            $pdo->exec("ALTER TABLE commissions MODIFY COLUMN type VARCHAR(40) NOT NULL DEFAULT 'other'");
        }
    } catch (Throwable $e) {
        // ignore
    }

    // Withdrawals can target trade or working wallet
    try {
        $chk = $pdo->query("SHOW COLUMNS FROM withdrawals LIKE 'wallet_type'");
        if ($chk && !$chk->fetch()) {
            $pdo->exec("ALTER TABLE withdrawals ADD COLUMN wallet_type VARCHAR(40) NOT NULL DEFAULT 'income' AFTER member_id");
        }
    } catch (Throwable $e) {
        // ignore
    }

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS sniper_member_plan (
                member_id INT NOT NULL PRIMARY KEY,
                principal_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                activated_at DATETIME NOT NULL,
                margin_rate DECIMAL(8,4) NOT NULL DEFAULT 0.50,
                booster1_at DATETIME NULL,
                team_booster_at DATETIME NULL,
                levels_open INT NOT NULL DEFAULT 0,
                level_upgrade_locked TINYINT(1) NOT NULL DEFAULT 0,
                level_upgrade_unlocked_at DATETIME NULL,
                trade_earned DECIMAL(18,2) NOT NULL DEFAULT 0,
                cycle_trade_earned DECIMAL(18,2) NOT NULL DEFAULT 0,
                working_earned DECIMAL(18,2) NOT NULL DEFAULT 0,
                repurchase_due_at DATE NULL,
                repurchase_ok_until DATE NULL,
                last_invest_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                last_invest_at DATETIME NULL,
                income_paused TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_smp_activated (activated_at),
                KEY idx_smp_paused (income_paused)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        // ignore
    }

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS sniper_sponsor_schedule (
                id INT AUTO_INCREMENT PRIMARY KEY,
                sponsor_id INT NOT NULL,
                from_member_id INT NOT NULL,
                principal_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                daily_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                days_total INT NOT NULL DEFAULT 40,
                days_paid INT NOT NULL DEFAULT 0,
                start_date DATE NOT NULL,
                next_pay_date DATE NOT NULL,
                status ENUM('active','completed','cancelled') NOT NULL DEFAULT 'active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_sss_from (from_member_id),
                KEY idx_sss_sponsor (sponsor_id),
                KEY idx_sss_next (status, next_pay_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        // ignore
    }

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS sniper_level_from (
                upline_id INT NOT NULL,
                from_member_id INT NOT NULL,
                earned_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (upline_id, from_member_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        // ignore
    }

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS sniper_salary_awards (
                id INT AUTO_INCREMENT PRIMARY KEY,
                member_id INT NOT NULL,
                slab_key VARCHAR(40) NOT NULL,
                weekly_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                weeks_total INT NOT NULL DEFAULT 1,
                weeks_paid INT NOT NULL DEFAULT 0,
                next_pay_date DATE NOT NULL,
                status ENUM('active','completed','cancelled') NOT NULL DEFAULT 'active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_ssa_member_slab (member_id, slab_key),
                KEY idx_ssa_next (status, next_pay_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        // ignore
    }

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS sniper_daily_log (
                id INT AUTO_INCREMENT PRIMARY KEY,
                member_id INT NOT NULL,
                earn_date DATE NOT NULL,
                income_type VARCHAR(40) NOT NULL,
                amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                from_member_id INT NULL,
                meta VARCHAR(255) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_sdl (member_id, earn_date, income_type, from_member_id),
                KEY idx_sdl_date (earn_date),
                KEY idx_sdl_type (income_type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        // ignore
    }

    // Ensure Daily ROI custom wallet exists
    try {
        $tradeKey = sniper_plan_trade_wallet();
        $list = wallet_custom_list();
        $found = false;
        $changed = false;
        foreach ($list as $i => $row) {
            if (($row['key'] ?? '') === $tradeKey) {
                $found = true;
                if (strcasecmp((string) ($row['label'] ?? ''), 'Trade Margin Wallet') === 0) {
                    $list[$i]['label'] = 'Daily ROI Wallet';
                    $changed = true;
                }
                if (($row['desc'] ?? '') === 'Daily trade margin. Withdraw Sat–Sun only.') {
                    $list[$i]['desc'] = 'Daily ROI income. Withdraw on the selected days.';
                    $changed = true;
                }
                if (($row['enabled'] ?? '1') !== '1') {
                    $list[$i]['enabled'] = '1';
                    $changed = true;
                }
                break;
            }
        }
        if ($changed) {
            wallet_custom_list_save($pdo, $list);
        }
        if (!$found && $tradeKey !== 'income' && $tradeKey !== 'topup' && $tradeKey !== 'shopping') {
            wallet_custom_add(
                $pdo,
                $tradeKey,
                'Daily ROI Wallet',
                'Daily ROI income. Withdraw on the selected days.',
                'orange'
            );
        }
    } catch (Throwable $e) {
        // ignore
    }

    // Friendly working wallet label
    try {
        $incomeName = trim((string) setting('wallet_name_income', ''));
        if ($incomeName === '' || strcasecmp($incomeName, 'Working Wallet') === 0) {
            feature_save($pdo, 'wallet_name_income', 'Income Wallet');
        }
    } catch (Throwable $e) {
        // ignore
    }

    // Admin fund lives in Deposit/Topup and is used only for invest.
    try {
        if (sniper_plan_enabled()) {
            if (setting('feature_wallet_topup_enabled', '0') !== '1') {
                feature_save($pdo, 'feature_wallet_topup_enabled', '1');
            }
            $topupName = trim((string) setting('wallet_name_topup', ''));
            if ($topupName === '' || strcasecmp($topupName, 'Deposit Wallet') === 0) {
                feature_save($pdo, 'wallet_name_topup', 'Topup Wallet');
            }
            sniper_plan_shift_admin_fund_to_deposit($pdo);
            sniper_plan_split_trade_from_income($pdo);
            sniper_plan_ensure_retopup_columns($pdo);
        }
    } catch (Throwable $e) {
        // ignore
    }

    $done = true;
}

/**
 * Move leftover admin wallet credits from Income Wallet into Topup Wallet.
 * Income already earned stays in Income Wallet and can still be withdrawn.
 */
function sniper_plan_shift_admin_fund_to_deposit(PDO $pdo): void
{
    if (setting('sniper_admin_fund_shifted_to_deposit', '0') === '1') {
        return;
    }
    if (!wallet_enabled('topup')) {
        return;
    }

    $work = sniper_plan_working_wallet();
    $failed = false;
    try {
        $memberIds = $pdo->query('SELECT id FROM members')->fetchAll(PDO::FETCH_COLUMN) ?: [];
    } catch (Throwable $e) {
        return;
    }

    $creditStmt = $pdo->prepare(
        "SELECT COALESCE(SUM(amount), 0) FROM wallet_ledger
         WHERE member_id = ? AND wallet_type = ? AND direction = 'credit' AND ref_type = 'admin_credit'"
    );
    $shiftStmt = $pdo->prepare(
        "SELECT COALESCE(SUM(amount), 0) FROM wallet_ledger
         WHERE member_id = ? AND wallet_type = ? AND direction = 'debit' AND ref_type = 'admin_shift_out'"
    );

    foreach ($memberIds as $memberId) {
        $memberId = (int) $memberId;
        if ($memberId <= 0) {
            continue;
        }
        try {
            $pdo->beginTransaction();
            wallet_lock_members($pdo, [$memberId]);
            $creditStmt->execute([$memberId, $work]);
            $shiftStmt->execute([$memberId, $work]);
            $credited = round((float) $creditStmt->fetchColumn(), 2);
            $shifted = round((float) $shiftStmt->fetchColumn(), 2);
            $workingBal = round(wallet_balance($pdo, $memberId, $work), 2);
            $move = round(min(max(0, $credited - $shifted), $workingBal), 2);
            if ($move > 0) {
                $debit = wallet_debit(
                    $pdo,
                    $memberId,
                    $work,
                    $move,
                    'admin_shift_out',
                    null,
                    'Admin fund moved to Topup Wallet'
                );
                if (!$debit['ok']) {
                    $pdo->rollBack();
                    $failed = true;
                    continue;
                }
                $credit = wallet_credit(
                    $pdo,
                    $memberId,
                    'topup',
                    $move,
                    'admin_shift_in',
                    null,
                    'Admin fund moved from Income Wallet to Topup Wallet',
                    null,
                    false
                );
                if (!$credit['ok']) {
                    $pdo->rollBack();
                    $failed = true;
                    continue;
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $failed = true;
        }
    }

    if (!$failed) {
        feature_save($pdo, 'sniper_admin_fund_shifted_to_deposit', '1');
    }
}

/**
 * Split Daily ROI out of Income Wallet into the Daily ROI Wallet once.
 * Daily ROI credits the Daily ROI Wallet and working income credits the Income Wallet.
 */
function sniper_plan_split_trade_from_income(PDO $pdo): void
{
    if (setting('sniper_trade_split_v1', '0') === '1') {
        return;
    }

    $trade = sniper_plan_trade_wallet();
    $income = sniper_plan_working_wallet();
    if ($trade === '' || $income === '' || $trade === $income) {
        feature_save($pdo, 'sniper_trade_split_v1', '1');
        return;
    }

    require_once __DIR__ . '/withdrawal.php';
    $failed = false;
    try {
        $rows = $pdo->prepare("
            SELECT l.member_id,
                   SUM(CASE WHEN l.direction = 'credit' AND (l.ref_type = 'trade_merge_in' OR (l.ref_type = 'commission' AND c.type = 'trade_margin')) THEN l.amount ELSE 0 END) AS roi_in,
                   SUM(CASE WHEN l.direction = 'credit' AND COALESCE(l.ref_type, '') NOT IN ('admin_credit', 'trade_merge_in') AND NOT (COALESCE(l.ref_type, '') = 'commission' AND COALESCE(c.type, '') = 'trade_margin') THEN l.amount ELSE 0 END) AS other_in
            FROM wallet_ledger l
            LEFT JOIN commissions c ON l.ref_type = 'commission' AND c.id = l.ref_id
            WHERE l.wallet_type = ?
              AND NOT EXISTS (SELECT 1 FROM wallet_ledger d WHERE d.member_id = l.member_id AND d.ref_type = 'trade_split_out')
            GROUP BY l.member_id
            HAVING roi_in > 0
        ");
        $rows->execute([$income]);
        $holders = $rows->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return;
    }

    foreach ($holders as $row) {
        $memberId = (int) ($row['member_id'] ?? 0);
        $roiIn = round((float) ($row['roi_in'] ?? 0), 2);
        $otherIn = round((float) ($row['other_in'] ?? 0), 2);
        if ($memberId <= 0 || $roiIn <= 0) {
            continue;
        }
        try {
            $pdo->beginTransaction();
            wallet_lock_members($pdo, [$memberId]);
            $free = max(0, round(wallet_balance($pdo, $memberId, $income) - wd_pending_sum($pdo, $memberId, $income), 2));
            $share = $otherIn > 0 ? $roiIn / ($roiIn + $otherIn) : 1.0;
            $move = min($roiIn, round($free * $share, 2));
            if ($move > 0) {
                $debit = wallet_debit($pdo, $memberId, $income, $move, 'trade_split_out', null, 'Daily ROI moved to Daily ROI Wallet');
                if (!$debit['ok']) {
                    $pdo->rollBack();
                    $failed = true;
                    continue;
                }
                $credit = wallet_credit($pdo, $memberId, $trade, $move, 'trade_split_in', null, 'Daily ROI moved from Income Wallet', null, false);
                if (!$credit['ok']) {
                    $pdo->rollBack();
                    $failed = true;
                    continue;
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $failed = true;
        }
    }

    if (!$failed) {
        feature_save($pdo, 'sniper_working_withdraw_days', '0,1,2,3,4,5,6');
        feature_save($pdo, 'sniper_withdraw_days_weekend_v1', '1');
        feature_save($pdo, 'sniper_trade_split_v1', '1');
    }
}

function sniper_plan_apply_install_settings(PDO $pdo): void
{
    sniper_plan_ensure_schema($pdo);

    $map = [
        'sniper_plan_enabled' => '1',
        'plan_mode' => 'level',
        'feature_binary_income' => '0',
        'binary_income_enabled' => '0',
        'feature_matching_income' => '0',
        'feature_level_income' => '1',
        'level_income_enabled' => '1',
        'feature_referral_income' => '1',
        'referral_commission_percent' => '0',
        'level_income_levels' => '20',
        'currency' => 'USDT',
        'currency_symbol' => '$',
        'wallet_name_income' => 'Income Wallet',
        'min_withdrawal' => '10',
        'processing_fee_percent' => '0',
    ];
    foreach ($map as $k => $v) {
        feature_save($pdo, $k, $v);
    }

    // Seed ROI percents into classic level_* only for display compatibility (engine uses sniper_level_*)
    for ($i = 1; $i <= 20; $i++) {
        feature_save($pdo, 'level_' . $i . '_percent', (string) sniper_plan_level_percent($i));
        feature_save($pdo, 'sniper_level_' . $i . '_percent', (string) sniper_plan_level_percent($i));
    }

    sniper_plan_seed_packages($pdo);
}

function sniper_plan_seed_packages(PDO $pdo): void
{
    try {
        $count = (int) $pdo->query('SELECT COUNT(*) FROM packages')->fetchColumn();
    } catch (Throwable $e) {
        return;
    }
    if ($count > 0) {
        return;
    }
    $rows = [
        ['Starter 100', 100, 200],
        ['Growth 200', 200, 400],
        ['Pro 500', 500, 1000],
        ['Elite 1000', 1000, 2000],
        ['Prime 5000', 5000, 10000],
    ];
    $ins = $pdo->prepare("
        INSERT INTO packages (name, amount, bv, capping, daily_roi, validity_days, description, status)
        VALUES (?, ?, ?, ?, 0.50, 0, ?, 'active')
    ");
    foreach ($rows as [$name, $amount, $cap]) {
        $ins->execute([$name, $amount, $amount, $cap, 'Sniper joining package (USDT)']);
    }
}

function sniper_plan_joining_ok(float $amount): bool
{
    $mult = max(1.0, sniper_plan_float('sniper_joining_multiple', 100));
    if ($amount < $mult) {
        return false;
    }
    $ratio = $amount / $mult;
    return abs($ratio - round($ratio)) < 0.00001;
}

/** @return array{ok:bool,error:?string} */
function sniper_plan_on_activation(PDO $pdo, array $user, array $pkg): array
{
    if (!sniper_plan_enabled()) {
        return ['ok' => true, 'error' => null];
    }
    sniper_plan_ensure_schema($pdo);

    $uid = (int) ($user['id'] ?? 0);
    $amount = round((float) ($pkg['amount'] ?? 0), 2);
    if ($uid <= 0 || $amount <= 0) {
        return ['ok' => false, 'error' => 'Invalid activation amount.'];
    }
    if (!sniper_plan_joining_ok($amount)) {
        return ['ok' => false, 'error' => 'Joining amount must be a multiple of ' . sniper_plan_int('sniper_joining_multiple', 100) . '.'];
    }

    $now = date('Y-m-d H:i:s');
    $today = date('Y-m-d');
    $baseRate = sniper_plan_float('sniper_daily_margin_percent', 0.50);

    $exists = $pdo->prepare('SELECT member_id FROM sniper_member_plan WHERE member_id = ? LIMIT 1');
    $exists->execute([$uid]);
    if (!$exists->fetchColumn()) {
        $pdo->prepare("
            INSERT INTO sniper_member_plan
                (member_id, principal_amount, activated_at, margin_rate, levels_open, last_invest_amount, last_invest_at, income_paused)
            VALUES (?, ?, ?, ?, 0, ?, ?, 0)
        ")->execute([$uid, $amount, $now, $baseRate, $amount, $now]);
    }

    // Sponsor 20% as 0.50% × 40 days
    $sponsorId = (int) ($user['sponsor_id'] ?? 0);
    if ($sponsorId > 0) {
        sniper_plan_schedule_sponsor($pdo, $sponsorId, $uid, $amount, $today);
        sniper_plan_refresh_member_state($pdo, $sponsorId);
        sniper_plan_try_award_salary($pdo, $sponsorId);
    }

    // Refresh self levels (0 directs initially)
    sniper_plan_refresh_member_state($pdo, $uid);

    return ['ok' => true, 'error' => null];
}

/**
 * Add more capital to an already-active Sniper member (no package upgrade).
 * Increases principal; sponsor 40-day schedule stays first-join only.
 *
 * @return array{ok:bool,error:?string,principal:float,added:float}
 */
function sniper_plan_add_invest(PDO $pdo, array $user, float $amount): array
{
    if (!sniper_plan_enabled()) {
        return ['ok' => false, 'error' => 'Sniper plan is off.', 'principal' => 0.0, 'added' => 0.0];
    }
    sniper_plan_ensure_schema($pdo);

    $uid = (int) ($user['id'] ?? 0);
    $amount = round($amount, 2);
    if ($uid <= 0 || $amount <= 0) {
        return ['ok' => false, 'error' => 'Invalid invest amount.', 'principal' => 0.0, 'added' => 0.0];
    }
    if (!sniper_plan_joining_ok($amount)) {
        return [
            'ok' => false,
            'error' => 'Invest amount must be a multiple of ' . sniper_plan_int('sniper_joining_multiple', 100) . '.',
            'principal' => 0.0,
            'added' => 0.0,
        ];
    }
    if (($user['status'] ?? '') === 'blocked') {
        return ['ok' => false, 'error' => 'Your account is blocked.', 'principal' => 0.0, 'added' => 0.0];
    }

    $plan = sniper_plan_load($pdo, $uid);
    if (!$plan) {
        // Active without plan row — bootstrap then add
        $boot = sniper_plan_on_activation($pdo, $user, ['amount' => $amount]);
        if (!$boot['ok']) {
            return ['ok' => false, 'error' => $boot['error'] ?: 'Could not open invest plan.', 'principal' => 0.0, 'added' => 0.0];
        }
        $plan = sniper_plan_load($pdo, $uid);
    }
    if (!$plan) {
        return ['ok' => false, 'error' => 'Invest plan not found.', 'principal' => 0.0, 'added' => 0.0];
    }

    $retopup = sniper_plan_retopup_check($plan, $amount);
    if (!$retopup['ok']) {
        return ['ok' => false, 'error' => $retopup['error'], 'principal' => 0.0, 'added' => 0.0];
    }

    $newPrincipal = round((float) ($plan['principal_amount'] ?? 0) + $amount, 2);
    $now = date('Y-m-d H:i:s');
    $pdo->prepare('UPDATE sniper_member_plan SET principal_amount = ?, last_invest_amount = ?, last_invest_at = ?, cycle_trade_earned = 0, income_paused = 0 WHERE member_id = ?')
        ->execute([$newPrincipal, $amount, $now, $uid]);

    // Keep members.package_id aligned to total principal for display
    if (function_exists('activation_package_for_amount')) {
        $pkg = activation_package_for_amount($pdo, $newPrincipal);
        if ($pkg) {
            $pdo->prepare("UPDATE members SET package_id = ?, status = 'active' WHERE id = ?")
                ->execute([(int) $pkg['id'], $uid]);
        }
    }

    $sponsorId = (int) ($user['sponsor_id'] ?? 0);
    if ($sponsorId > 0) {
        sniper_plan_refresh_member_state($pdo, $sponsorId);
        sniper_plan_try_award_salary($pdo, $sponsorId);
    }
    sniper_plan_refresh_member_state($pdo, $uid);

    return ['ok' => true, 'error' => null, 'principal' => $newPrincipal, 'added' => $amount];
}

/**
 * Instant invest from Topup/Deposit wallet — first time activates, later adds capital.
 *
 * @return array{ok:bool,error:?string,mode:?string,principal:float}
 */
function sniper_plan_wallet_invest(PDO $pdo, array $user, float $amount): array
{
    require_once __DIR__ . '/wallet.php';
    require_once __DIR__ . '/activation.php';

    if (!feature_enabled('feature_wallet_topup_enabled')) {
        return ['ok' => false, 'error' => 'Topup wallet is disabled.', 'mode' => null, 'principal' => 0.0];
    }
    $uid = (int) ($user['id'] ?? 0);
    $amount = round($amount, 2);
    if ($uid <= 0 || !sniper_plan_joining_ok($amount)) {
        return ['ok' => false, 'error' => 'Enter a valid invest amount.', 'mode' => null, 'principal' => 0.0];
    }

    wallet_ensure_schema($pdo);
    sniper_plan_ensure_schema($pdo);

    $pkg = activation_package_for_amount($pdo, $amount);
    if (!$pkg) {
        return ['ok' => false, 'error' => 'Could not prepare invest amount.', 'mode' => null, 'principal' => 0.0];
    }

    try {
        $pdo->beginTransaction();
        $locked = wallet_lock_members($pdo, [$uid]);
        $row = $locked[$uid] ?? null;
        if (!$row) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Member not found.', 'mode' => null, 'principal' => 0.0];
        }
        $user = array_merge($user, $row);
        $bal = wallet_balance($pdo, $uid, 'topup');
        if ($bal + 0.00001 < $amount) {
            $pdo->rollBack();
            return [
                'ok' => false,
                'error' => 'Insufficient Topup Wallet. Need ' . strip_tags(currency($amount)) . ', available ' . strip_tags(currency($bal)) . '.',
                'mode' => null,
                'principal' => 0.0,
            ];
        }

        $isFirst = empty($user['package_id']);
        $debit = wallet_debit($pdo, $uid, 'topup', $amount, 'invest', (int) $pkg['id'], 'Invest Fund ' . $amount);
        if (!$debit['ok']) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => $debit['error'] ?: 'Could not debit Topup Wallet.', 'mode' => null, 'principal' => 0.0];
        }

        if ($isFirst) {
            $result = activation_apply($pdo, $user, (int) $pkg['id']);
            if (!$result['ok']) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => $result['error'] ?: 'Activation failed.', 'mode' => null, 'principal' => 0.0];
            }
            $plan = sniper_plan_load($pdo, $uid);
            $pdo->commit();
            return [
                'ok' => true,
                'error' => null,
                'mode' => 'activation',
                'principal' => (float) ($plan['principal_amount'] ?? $amount),
            ];
        }

        $add = sniper_plan_add_invest($pdo, $user, $amount);
        if (!$add['ok']) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => $add['error'] ?: 'Invest failed.', 'mode' => null, 'principal' => 0.0];
        }
        $pdo->commit();
        return ['ok' => true, 'error' => null, 'mode' => 'reinvest', 'principal' => (float) $add['principal']];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Invest failed. Please try again.', 'mode' => null, 'principal' => 0.0];
    }
}

/**
 * Direct income for a calendar day is credited on the next morning closing.
 * A 05:00 run on $earnDate pays schedule dates through the previous day.
 */
function sniper_plan_direct_through_date(string $earnDate): string
{
    $ts = strtotime($earnDate . ' -1 day');
    return $ts ? date('Y-m-d', $ts) : $earnDate;
}

/** Direct income stays payable until admin turns this off. Missing setting means on. */
function sniper_plan_direct_income_enabled(): bool
{
    return setting('sniper_direct_income_enabled', '1') !== '0';
}

function sniper_plan_set_direct_income_enabled(PDO $pdo, bool $enabled): void
{
    feature_save($pdo, 'sniper_direct_income_enabled', $enabled ? '1' : '0');
    feature_save($pdo, 'sniper_direct_income_changed_at', date('Y-m-d H:i:s'));
}

/** Active sponsor schedules whose next day is payable on this closing date. */
function sniper_plan_direct_due_count(PDO $pdo, string $earnDate): int
{
    $through = sniper_plan_direct_through_date($earnDate);
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM sniper_sponsor_schedule
        WHERE status = 'active' AND days_paid < days_total AND next_pay_date <= ?
    ");
    $stmt->execute([$through]);
    return (int) $stmt->fetchColumn();
}

function sniper_plan_schedule_sponsor(PDO $pdo, int $sponsorId, int $fromMemberId, float $principal, string $startDate): void
{
    $days = max(1, sniper_plan_int('sniper_sponsor_days', 40));
    $pct = sniper_plan_float('sniper_sponsor_daily_percent', 0.50);
    $daily = round($principal * $pct / 100, 2);
    if ($daily <= 0 || $sponsorId <= 0 || $fromMemberId <= 0) {
        return;
    }
    $chk = $pdo->prepare('SELECT id FROM sniper_sponsor_schedule WHERE from_member_id = ? LIMIT 1');
    $chk->execute([$fromMemberId]);
    if ($chk->fetchColumn()) {
        return;
    }
    $pdo->prepare("
        INSERT INTO sniper_sponsor_schedule
            (sponsor_id, from_member_id, principal_amount, daily_amount, days_total, days_paid, start_date, next_pay_date, status)
        VALUES (?, ?, ?, ?, ?, 0, ?, ?, 'active')
    ")->execute([$sponsorId, $fromMemberId, $principal, $daily, $days, $startDate, $startDate]);
}

function sniper_plan_load(PDO $pdo, int $memberId): ?array
{
    if ($memberId <= 0) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM sniper_member_plan WHERE member_id = ? LIMIT 1');
    $stmt->execute([$memberId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function sniper_plan_count_directs(PDO $pdo, int $memberId): int
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM members
        WHERE sponsor_id = ? AND status = 'active' AND package_id IS NOT NULL
    ");
    $stmt->execute([$memberId]);
    return (int) $stmt->fetchColumn();
}

function sniper_plan_direct_business(PDO $pdo, int $memberId): float
{
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(COALESCE(sp.principal_amount, p.amount, 0)), 0)
        FROM members m
        LEFT JOIN sniper_member_plan sp ON sp.member_id = m.id
        LEFT JOIN packages p ON p.id = m.package_id
        WHERE m.sponsor_id = ? AND m.status = 'active' AND m.package_id IS NOT NULL
    ");
    $stmt->execute([$memberId]);
    return round((float) $stmt->fetchColumn(), 2);
}

/**
 * Team business under a member (all activated downline package amounts via sponsor chain).
 * Uses recursive CTE when available; falls back to BFS.
 */
function sniper_plan_team_business(PDO $pdo, int $memberId): float
{
    try {
        $stmt = $pdo->prepare("
            WITH RECURSIVE tree AS (
                SELECT id FROM members WHERE sponsor_id = ?
                UNION ALL
                SELECT m.id FROM members m INNER JOIN tree t ON m.sponsor_id = t.id
            )
            SELECT COALESCE(SUM(COALESCE(sp.principal_amount, p.amount, 0)), 0)
            FROM tree t
            INNER JOIN members m ON m.id = t.id
            LEFT JOIN sniper_member_plan sp ON sp.member_id = m.id
            LEFT JOIN packages p ON p.id = m.package_id
            WHERE m.status = 'active' AND m.package_id IS NOT NULL
        ");
        $stmt->execute([$memberId]);
        return round((float) $stmt->fetchColumn(), 2);
    } catch (Throwable $e) {
        return sniper_plan_team_business_bfs($pdo, $memberId);
    }
}

function sniper_plan_team_business_bfs(PDO $pdo, int $memberId): float
{
    $total = 0.0;
    $frontier = [$memberId];
    $seen = [$memberId => true];
    $childStmt = $pdo->prepare('SELECT id FROM members WHERE sponsor_id = ?');
    $amtStmt = $pdo->prepare("
        SELECT COALESCE(sp.principal_amount, p.amount, 0)
        FROM members m
        LEFT JOIN sniper_member_plan sp ON sp.member_id = m.id
        LEFT JOIN packages p ON p.id = m.package_id
        WHERE m.id = ? AND m.status = 'active' AND m.package_id IS NOT NULL
        LIMIT 1
    ");
    while ($frontier) {
        $id = array_pop($frontier);
        if ($id !== $memberId) {
            $amtStmt->execute([$id]);
            $total += (float) $amtStmt->fetchColumn();
        }
        $childStmt->execute([$id]);
        foreach ($childStmt->fetchAll(PDO::FETCH_COLUMN) as $cid) {
            $cid = (int) $cid;
            if (!isset($seen[$cid])) {
                $seen[$cid] = true;
                $frontier[] = $cid;
            }
        }
    }
    return round($total, 2);
}

function sniper_plan_team_count(PDO $pdo, int $memberId): int
{
    try {
        $stmt = $pdo->prepare("
            WITH RECURSIVE tree AS (
                SELECT id FROM members WHERE sponsor_id = ?
                UNION ALL
                SELECT m.id FROM members m INNER JOIN tree t ON m.sponsor_id = t.id
            )
            SELECT COUNT(*)
            FROM tree t
            INNER JOIN members m ON m.id = t.id
            WHERE m.status = 'active' AND m.package_id IS NOT NULL
        ");
        $stmt->execute([$memberId]);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $e) {
        $biz = 0;
        // reuse BFS style count
        $frontier = [$memberId];
        $seen = [$memberId => true];
        $childStmt = $pdo->prepare('SELECT id, status, package_id FROM members WHERE sponsor_id = ?');
        $count = 0;
        while ($frontier) {
            $id = array_pop($frontier);
            $childStmt->execute([$id]);
            foreach ($childStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $cid = (int) $row['id'];
                if (isset($seen[$cid])) {
                    continue;
                }
                $seen[$cid] = true;
                $frontier[] = $cid;
                if (($row['status'] ?? '') === 'active' && !empty($row['package_id'])) {
                    $count++;
                }
            }
        }
        return $count;
    }
}

/**
 * Countable team business with 50/50 leg cap against required volume.
 * Each direct subtree can contribute at most (required * legCap%).
 */
function sniper_plan_salary_countable_business(PDO $pdo, int $memberId, float $requiredBusiness): float
{
    $legPct = max(1.0, min(100.0, sniper_plan_float('sniper_salary_leg_cap_percent', 50)));
    $legCap = $requiredBusiness > 0 ? round($requiredBusiness * $legPct / 100, 2) : 0.0;

    $directs = $pdo->prepare("SELECT id FROM members WHERE sponsor_id = ?");
    $directs->execute([$memberId]);
    $sum = 0.0;
    foreach ($directs->fetchAll(PDO::FETCH_COLUMN) as $did) {
        $did = (int) $did;
        // include the direct's own package + their team
        $own = 0.0;
        $amt = $pdo->prepare("
            SELECT COALESCE(p.amount, 0)
            FROM members m
            LEFT JOIN packages p ON p.id = m.package_id
            WHERE m.id = ? AND m.status = 'active' AND m.package_id IS NOT NULL
            LIMIT 1
        ");
        $amt->execute([$did]);
        $own = (float) $amt->fetchColumn();
        $sub = sniper_plan_team_business($pdo, $did);
        $leg = round($own + $sub, 2);
        if ($legCap > 0) {
            $leg = min($leg, $legCap);
        }
        $sum += $leg;
    }
    return round($sum, 2);
}

function sniper_plan_refresh_member_state(PDO $pdo, int $memberId): void
{
    $plan = sniper_plan_load($pdo, $memberId);
    if (!$plan) {
        return;
    }

    $activatedAt = (string) ($plan['activated_at'] ?? '');
    $activatedTs = $activatedAt !== '' ? strtotime($activatedAt) : time();
    $daysSince = max(0, (int) floor((time() - $activatedTs) / 86400));

    $directs = sniper_plan_count_directs($pdo, $memberId);
    $directBiz = sniper_plan_direct_business($pdo, $memberId);
    $teamBiz = sniper_plan_team_business($pdo, $memberId);
    $principal = (float) ($plan['principal_amount'] ?? 0);

    $baseMax = max(1, sniper_plan_int('sniper_level_base_max', 10));
    $allAt = max(1, sniper_plan_int('sniper_level_open_all_directs', 5));
    $upgradeWindow = max(1, sniper_plan_int('sniper_level_upgrade_window_days', 7));
    $maxLevels = max($baseMax, sniper_plan_int('sniper_level_max', 20));

    $levelsOpen = min($baseMax, $directs);
    if ($directs >= $allAt) {
        $levelsOpen = $baseMax;
    }

    $upgradeLocked = (int) ($plan['level_upgrade_locked'] ?? 0);
    $upgradeUnlockedAt = $plan['level_upgrade_unlocked_at'] ?? null;

    if (!$upgradeLocked && empty($upgradeUnlockedAt)) {
        if ($levelsOpen >= $baseMax && $daysSince <= $upgradeWindow) {
            $upgradeUnlockedAt = date('Y-m-d H:i:s');
            $levelsOpen = $maxLevels;
        } elseif ($daysSince > $upgradeWindow) {
            $upgradeLocked = 1;
        }
    } elseif (!empty($upgradeUnlockedAt)) {
        $levelsOpen = $maxLevels;
    }

    // Boosters
    $margin = sniper_plan_float('sniper_daily_margin_percent', 0.50);
    $booster1At = $plan['booster1_at'] ?? null;
    $teamBoosterAt = $plan['team_booster_at'] ?? null;

    $b1Days = max(1, sniper_plan_int('sniper_booster1_days', 7));
    $b1Mult = max(1.0, sniper_plan_float('sniper_booster1_direct_multiple', 2));
    $b1Rate = sniper_plan_float('sniper_booster1_margin_percent', 1);

    if (empty($booster1At) && $daysSince <= $b1Days && $principal > 0 && $directBiz + 0.00001 >= $principal * $b1Mult) {
        $booster1At = date('Y-m-d H:i:s');
    }
    if (!empty($booster1At)) {
        $margin = $b1Rate;
    }

    $tbDays = max(1, sniper_plan_int('sniper_team_booster_days', 15));
    $tbDirects = max(1, sniper_plan_int('sniper_team_booster_directs', 5));
    $tbBiz = sniper_plan_float('sniper_team_booster_team_business', 5000);
    $tbRate = sniper_plan_float('sniper_team_booster_margin_percent', 2);

    if (!empty($booster1At) && empty($teamBoosterAt)
        && $daysSince <= $tbDays
        && $directs >= $tbDirects
        && $teamBiz + 0.00001 >= $tbBiz
    ) {
        $teamBoosterAt = date('Y-m-d H:i:s');
    }
    if (!empty($teamBoosterAt)) {
        $margin = $tbRate;
    }

    $pdo->prepare("
        UPDATE sniper_member_plan SET
            margin_rate = ?,
            booster1_at = ?,
            team_booster_at = ?,
            levels_open = ?,
            level_upgrade_locked = ?,
            level_upgrade_unlocked_at = ?
        WHERE member_id = ?
    ")->execute([
        $margin,
        $booster1At,
        $teamBoosterAt,
        $levelsOpen,
        $upgradeLocked,
        $upgradeUnlockedAt,
        $memberId,
    ]);
}

function sniper_plan_try_award_salary(PDO $pdo, int $memberId, ?string $startDate = null): void
{
    $plan = sniper_plan_load($pdo, $memberId);
    if (!$plan || (int) ($plan['income_paused'] ?? 0) === 1) {
        return;
    }

    // One salary at a time
    $active = $pdo->prepare("SELECT id FROM sniper_salary_awards WHERE member_id = ? AND status = 'active' LIMIT 1");
    $active->execute([$memberId]);
    if ($active->fetchColumn()) {
        return;
    }

    $directs = sniper_plan_count_directs($pdo, $memberId);
    $teamCount = sniper_plan_team_count($pdo, $memberId);
    $today = $startDate ?? date('Y-m-d');
    // The next rank starts one week after the previous rank's last payment.
    $prev = $pdo->prepare("SELECT MAX(next_pay_date) FROM sniper_salary_awards WHERE member_id = ? AND status = 'completed'");
    $prev->execute([$memberId]);
    $prevNext = (string) ($prev->fetchColumn() ?: '');
    if ($prevNext !== '' && $prevNext > $today) {
        $today = $prevNext;
    }

    foreach (sniper_plan_salary_slabs() as $slab) {
        $key = $slab['key'];
        $had = $pdo->prepare('SELECT id FROM sniper_salary_awards WHERE member_id = ? AND slab_key = ? LIMIT 1');
        $had->execute([$memberId, $key]);
        if ($had->fetchColumn()) {
            continue;
        }

        $teamNeed = (int) $slab['team'];
        $teamOk = $slab['team_mode'] === 'direct'
            ? ($directs >= $teamNeed)
            : ($teamCount >= $teamNeed);
        if (!$teamOk) {
            continue;
        }

        $bizNeed = (float) $slab['business'];
        $countable = sniper_plan_salary_countable_business($pdo, $memberId, $bizNeed);
        if ($countable + 0.00001 < $bizNeed) {
            continue;
        }

        $weekly = round((float) $slab['salary'], 2);
        $weeks = max(1, (int) $slab['weeks']);
        if ($weekly <= 0) {
            continue;
        }

        $pdo->prepare("
            INSERT INTO sniper_salary_awards
                (member_id, slab_key, weekly_amount, weeks_total, weeks_paid, next_pay_date, status)
            VALUES (?, ?, ?, ?, 0, ?, 'active')
        ")->execute([$memberId, $key, $weekly, $weeks, $today]);
        // One time one salary: award only the first matching unearned slab this pass
        break;
    }
}

/**
 * Salary rank progress using the same team, business and award rules.
 * @return array{
 *   has_plan:bool,
 *   income_paused:bool,
 *   directs:int,
 *   team:int,
 *   leg_cap:float,
 *   active:?array,
 *   next:?array,
 *   achieved:int,
 *   total:int,
 *   slabs:list<array>
 * }
 */
function sniper_plan_salary_progress(PDO $pdo, int $memberId): array
{
    sniper_plan_ensure_schema($pdo);
    $plan = sniper_plan_load($pdo, $memberId);
    $directs = sniper_plan_count_directs($pdo, $memberId);
    $team = sniper_plan_team_count($pdo, $memberId);
    $legCap = max(1.0, min(100.0, sniper_plan_float('sniper_salary_leg_cap_percent', 50)));

    $awards = [];
    $stmt = $pdo->prepare('SELECT * FROM sniper_salary_awards WHERE member_id = ?');
    $stmt->execute([$memberId]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $awards[(string) ($row['slab_key'] ?? '')] = $row;
    }

    $slabsOut = [];
    $active = null;
    $next = null;
    $achieved = 0;
    foreach (sniper_plan_salary_slabs() as $i => $slab) {
        $key = (string) $slab['key'];
        $award = $awards[$key] ?? null;
        $needCount = (int) $slab['team'];
        $haveCount = $slab['team_mode'] === 'direct' ? $directs : $team;
        $bizNeed = (float) $slab['business'];
        $countable = sniper_plan_salary_countable_business($pdo, $memberId, $bizNeed);
        $teamOk = $haveCount >= $needCount;
        $bizOk = $countable + 0.00001 >= $bizNeed;
        $qualified = $teamOk && $bizOk;

        $status = 'upcoming';
        if ($award) {
            $awStatus = (string) ($award['status'] ?? '');
            if ($awStatus === 'active') {
                $status = 'running';
            } elseif ($awStatus === 'cancelled') {
                $status = 'stopped';
            } else {
                $status = 'achieved';
                $achieved++;
            }
        } elseif ($next === null) {
            $status = 'next';
        }

        $row = [
            'key' => $key,
            'rank' => $i + 1,
            'team' => $needCount,
            'team_mode' => (string) $slab['team_mode'],
            'business' => $bizNeed,
            'salary' => (float) $slab['salary'],
            'weeks' => (int) $slab['weeks'],
            'have_count' => $haveCount,
            'countable' => $countable,
            'team_ok' => $teamOk,
            'business_ok' => $bizOk,
            'qualified' => $qualified,
            'status' => $status,
            'weeks_paid' => $award ? (int) ($award['weeks_paid'] ?? 0) : 0,
            'weeks_total' => $award ? max(1, (int) ($award['weeks_total'] ?? $slab['weeks'])) : (int) $slab['weeks'],
            'weekly_amount' => $award ? (float) ($award['weekly_amount'] ?? $slab['salary']) : (float) $slab['salary'],
            'next_pay_date' => $award ? (string) ($award['next_pay_date'] ?? '') : '',
        ];
        if ($status === 'running') {
            $active = $row;
        }
        if ($status === 'next') {
            $next = $row;
        }
        $slabsOut[] = $row;
    }

    return [
        'has_plan' => (bool) $plan,
        'income_paused' => $plan ? ((int) ($plan['income_paused'] ?? 0) === 1) : false,
        'directs' => $directs,
        'team' => $team,
        'leg_cap' => $legCap,
        'active' => $active,
        'next' => $next,
        'achieved' => $achieved,
        'total' => count($slabsOut),
        'slabs' => $slabsOut,
    ];
}

/**
 * Credit income with working/trade caps. Returns actual credited amount.
 */
function sniper_plan_credit(
    PDO $pdo,
    int $memberId,
    string $walletKey,
    string $incomeType,
    float $amount,
    ?int $fromMemberId,
    string $desc,
    string $earnDate,
    bool $countsWorkingCap
): float {
    $amount = round(max(0, $amount), 2);
    if ($amount <= 0 || $memberId <= 0) {
        return 0.0;
    }

    $memberExists = $pdo->prepare('SELECT 1 FROM members WHERE id = ? LIMIT 1');
    $memberExists->execute([$memberId]);
    if (!$memberExists->fetchColumn()) {
        return 0.0;
    }
    if ($fromMemberId && $fromMemberId > 0) {
        $memberExists->execute([$fromMemberId]);
        if (!$memberExists->fetchColumn()) {
            $fromMemberId = null;
        }
    }

    $plan = sniper_plan_load($pdo, $memberId);
    if (!$plan) {
        return 0.0;
    }
    $principal = (float) ($plan['principal_amount'] ?? 0);
    $tradeCapMult = max(1.0, sniper_plan_float('sniper_trade_cap_multiple', 2));
    $workCapMult = max(1.0, sniper_plan_float('sniper_working_cap_multiple', 2));
    $tradeCap = round($principal * $tradeCapMult, 2);
    $workCap = round($principal * $workCapMult, 2);

    $isTradeIncome = ($incomeType === 'trade_margin');
    if ($isTradeIncome) {
        $walletKey = sniper_plan_trade_wallet();
    }
    if ($isTradeIncome) {
        $earned = (float) ($plan['trade_earned'] ?? 0);
        $room = max(0, round($tradeCap - $earned, 2));
        if ($room <= 0) {
            return 0.0;
        }
        $amount = min($amount, $room);
    } elseif ($countsWorkingCap) {
        $earned = (float) ($plan['working_earned'] ?? 0);
        $room = max(0, round($workCap - $earned, 2));
        if ($room <= 0) {
            return 0.0;
        }
        $amount = min($amount, $room);
    }

    // Level income: cap by downline principal total from this source
    if ($incomeType === 'level' && $fromMemberId) {
        $fromPlan = sniper_plan_load($pdo, $fromMemberId);
        $fromPrincipal = (float) ($fromPlan['principal_amount'] ?? 0);
        if ($fromPrincipal > 0) {
            $got = $pdo->prepare('SELECT earned_amount FROM sniper_level_from WHERE upline_id = ? AND from_member_id = ? LIMIT 1');
            $got->execute([$memberId, $fromMemberId]);
            $already = (float) ($got->fetchColumn() ?: 0);
            $roomFrom = max(0, round($fromPrincipal - $already, 2));
            if ($roomFrom <= 0) {
                return 0.0;
            }
            $amount = min($amount, $roomFrom);
        }
    }

    if ($amount <= 0) {
        return 0.0;
    }

    // Idempotent daily log (use 0 instead of NULL so UNIQUE works)
    $fromKey = $fromMemberId && $fromMemberId > 0 ? $fromMemberId : 0;
    try {
        $pdo->prepare("
            INSERT INTO sniper_daily_log (member_id, earn_date, income_type, amount, from_member_id, meta)
            VALUES (?, ?, ?, ?, ?, ?)
        ")->execute([$memberId, $earnDate, $incomeType, $amount, $fromKey, $desc]);
    } catch (Throwable $e) {
        // unique conflict → already paid
        return 0.0;
    }

    $pdo->prepare('INSERT INTO commissions (member_id, from_member_id, type, amount, description, status) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$memberId, $fromMemberId ?: null, $incomeType, $amount, $desc, 'paid']);
    $cid = (int) $pdo->lastInsertId();
    wallet_credit($pdo, $memberId, $walletKey, $amount, 'commission', $cid ?: null, $desc);

    if ($isTradeIncome) {
        $pdo->prepare('UPDATE sniper_member_plan SET trade_earned = ROUND(trade_earned + ?, 2), cycle_trade_earned = ROUND(cycle_trade_earned + ?, 2) WHERE member_id = ?')
            ->execute([$amount, $amount, $memberId]);
    } elseif ($countsWorkingCap) {
        $pdo->prepare('UPDATE sniper_member_plan SET working_earned = ROUND(working_earned + ?, 2) WHERE member_id = ?')
            ->execute([$amount, $memberId]);
    }

    if ($incomeType === 'level' && $fromMemberId) {
        $pdo->prepare("
            INSERT INTO sniper_level_from (upline_id, from_member_id, earned_amount)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE earned_amount = ROUND(earned_amount + VALUES(earned_amount), 2)
        ")->execute([$memberId, $fromMemberId, $amount]);
    }

    return $amount;
}

function sniper_plan_pay_level_roi(PDO $pdo, int $fromMemberId, string $memberCode, float $marginPaid, string $earnDate): float
{
    if ($marginPaid <= 0 || $fromMemberId <= 0) {
        return 0.0;
    }
    $credited = 0.0;
    $stmt = $pdo->prepare('SELECT sponsor_id FROM members WHERE id = ? LIMIT 1');
    $stmt->execute([$fromMemberId]);
    $sponsorId = (int) ($stmt->fetchColumn() ?: 0);
    $maxLevels = max(1, sniper_plan_int('sniper_level_max', 20));
    $load = $pdo->prepare('SELECT sponsor_id, status, package_id FROM members WHERE id = ? LIMIT 1');
    $seen = [$fromMemberId => true];

    for ($level = 1; $level <= $maxLevels && $sponsorId > 0; $level++) {
        if (isset($seen[$sponsorId])) {
            break;
        }
        $seen[$sponsorId] = true;
        $load->execute([$sponsorId]);
        $upline = $load->fetch(PDO::FETCH_ASSOC);
        if (!$upline) {
            break;
        }
        $nextId = (int) ($upline['sponsor_id'] ?? 0);
        $upPlan = sniper_plan_load($pdo, $sponsorId);
        $upActive = strtolower(trim((string) ($upline['status'] ?? ''))) === 'active' && !empty($upline['package_id']);
        if (!$upPlan || !$upActive || (int) ($upPlan['income_paused'] ?? 0) === 1) {
            $sponsorId = $nextId;
            continue;
        }
        $open = (int) ($upPlan['levels_open'] ?? 0);
        if ($open >= $level) {
            $pct = sniper_plan_level_percent($level);
            $comm = round($marginPaid * $pct / 100, 2);
            if ($comm > 0) {
                $credited += sniper_plan_credit(
                    $pdo,
                    $sponsorId,
                    sniper_plan_working_wallet(),
                    'level',
                    $comm,
                    $fromMemberId,
                    "Level {$level} ROI from {$memberCode}",
                    $earnDate,
                    true
                );
            }
        }
        $sponsorId = $nextId;
    }

    return round($credited, 2);
}

/**
 * Read-only daily ROI preview for one earn date. Does not credit wallets.
 *
 * @return array{
 *   earn_date:string,
 *   rows:list<array<string,mixed>>,
 *   summary:array{checked:int,received:int,not_received:int,skipped:int,paid_amount:float,pending_amount:float}
 * }
 */
function sniper_plan_preview_daily(PDO $pdo, string $earnDate): array
{
    sniper_plan_ensure_schema($pdo);
    $empty = [
        'earn_date' => $earnDate,
        'rows' => [],
        'summary' => [
            'checked' => 0,
            'received' => 0,
            'not_received' => 0,
            'skipped' => 0,
            'paid_amount' => 0.0,
            'pending_amount' => 0.0,
        ],
    ];
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $earnDate)) {
        return $empty;
    }

    $paidMap = [];
    $paidStmt = $pdo->prepare("
        SELECT member_id, amount
        FROM sniper_daily_log
        WHERE earn_date = ? AND income_type = 'trade_margin' AND COALESCE(from_member_id, 0) = 0
    ");
    $paidStmt->execute([$earnDate]);
    foreach ($paidStmt->fetchAll(PDO::FETCH_ASSOC) as $paidRow) {
        $paidMap[(int) $paidRow['member_id']] = round((float) $paidRow['amount'], 2);
    }

    $capMult = max(1.0, sniper_plan_float('sniper_trade_cap_multiple', 2));
    $members = $pdo->query("
        SELECT m.id, m.member_id AS member_code, m.full_name, m.status, m.package_id,
               sp.principal_amount, sp.margin_rate, sp.trade_earned, sp.income_paused, sp.activated_at
        FROM members m
        LEFT JOIN sniper_member_plan sp ON sp.member_id = m.id
        WHERE sp.member_id IS NOT NULL
           OR (m.status = 'active' AND m.package_id IS NOT NULL)
        ORDER BY m.full_name ASC, m.id ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $rows = [];
    $summary = $empty['summary'];
    foreach ($members as $member) {
        $memberId = (int) ($member['id'] ?? 0);
        $principal = round((float) ($member['principal_amount'] ?? 0), 2);
        $rate = (float) ($member['margin_rate'] ?? 0);
        $expected = round($principal * $rate / 100, 2);
        $tradeEarned = round((float) ($member['trade_earned'] ?? 0), 2);
        $cap = round($principal * $capMult, 2);
        $room = max(0, round($cap - $tradeEarned, 2));
        $payable = min($expected, $room);
        $status = strtolower(trim((string) ($member['status'] ?? '')));
        $hasPlan = $member['principal_amount'] !== null;
        $paidAmount = $paidMap[$memberId] ?? null;
        $investedOn = substr(trim((string) ($member['activated_at'] ?? '')), 0, 10);

        $state = 'skipped';
        $reason = 'Not eligible';
        $amount = 0.0;

        if ($paidAmount !== null) {
            $state = 'received';
            $reason = 'Daily ROI already credited';
            $amount = $paidAmount;
        } elseif (!$hasPlan) {
            $reason = 'No investment yet';
        } elseif ($status !== 'active') {
            $reason = $status === 'blocked' ? 'Account blocked' : 'Account inactive';
        } elseif (empty($member['package_id'])) {
            $reason = 'No package assigned';
        } elseif ((int) ($member['income_paused'] ?? 0) === 1) {
            $reason = 'Income paused';
        } elseif ($principal <= 0 || $expected <= 0) {
            $reason = 'ROI amount is zero';
        } elseif ($room <= 0) {
            $reason = 'ROI cap reached';
        } else {
            $state = 'not_received';
            $reason = 'Daily ROI not credited yet';
            $amount = $payable;
        }

        $summary['checked']++;
        if ($state === 'received') {
            $summary['received']++;
            $summary['paid_amount'] = round($summary['paid_amount'] + $amount, 2);
        } elseif ($state === 'not_received') {
            $summary['not_received']++;
            $summary['pending_amount'] = round($summary['pending_amount'] + $amount, 2);
        } else {
            $summary['skipped']++;
        }

        $rows[] = [
            'id' => $memberId,
            'member_code' => (string) ($member['member_code'] ?? ''),
            'full_name' => (string) ($member['full_name'] ?? ''),
            'member_status' => $status,
            'principal' => $principal,
            'rate' => $rate,
            'invested_on' => $investedOn,
            'expected' => $expected,
            'amount' => $amount,
            'state' => $state,
            'reason' => $reason,
        ];
    }

    return [
        'earn_date' => $earnDate,
        'rows' => $rows,
        'summary' => $summary,
    ];
}

/**
 * Run daily payouts for a date (Y-m-d). Safe to re-run (idempotent).
 * @return array{trade:float,sponsor:float,level:float,salary:float,members:int}
 */
function sniper_plan_run_daily(PDO $pdo, ?string $earnDate = null): array
{
    sniper_plan_ensure_schema($pdo);
    $earnDate = $earnDate ?: date('Y-m-d');
    $stats = ['trade' => 0.0, 'sponsor' => 0.0, 'level' => 0.0, 'salary' => 0.0, 'members' => 0];

    if (!sniper_plan_enabled()) {
        return $stats;
    }

    $rows = $pdo->query("
        SELECT sp.*, m.member_id AS member_code, m.status
        FROM sniper_member_plan sp
        INNER JOIN members m ON m.id = sp.member_id
        WHERE m.status = 'active' AND m.package_id IS NOT NULL
    ")->fetchAll(PDO::FETCH_ASSOC);

    // Refresh every member first so uplines have current open levels before level income is paid.
    foreach ($rows as $row) {
        sniper_plan_refresh_member_state($pdo, (int) $row['member_id']);
    }

    foreach ($rows as $row) {
        $mid = (int) $row['member_id'];
        $plan = sniper_plan_load($pdo, $mid);
        if (!$plan || (int) ($plan['income_paused'] ?? 0) === 1) {
            continue;
        }
        $stats['members']++;

        $principal = (float) ($plan['principal_amount'] ?? 0);
        $rate = (float) ($plan['margin_rate'] ?? 0);
        $code = (string) ($row['member_code'] ?? ('#' . $mid));
        $margin = round($principal * $rate / 100, 2);
        if ($margin > 0) {
            // Daily ROI and its level income are saved together.
            $ownTx = !$pdo->inTransaction();
            if ($ownTx) {
                $pdo->beginTransaction();
            }
            try {
                $paid = sniper_plan_credit(
                    $pdo,
                    $mid,
                    sniper_plan_trade_wallet(),
                    'trade_margin',
                    $margin,
                    null,
                    'Daily ROI ' . rtrim(rtrim(number_format($rate, 4, '.', ''), '0'), '.') . '%',
                    $earnDate,
                    false
                );
                $levelPaid = $paid > 0 ? sniper_plan_pay_level_roi($pdo, $mid, $code, $paid, $earnDate) : 0.0;
                if ($ownTx) {
                    $pdo->commit();
                }
            } catch (Throwable $e) {
                if ($ownTx && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
            $stats['trade'] = round($stats['trade'] + $paid, 2);
            $stats['level'] = round($stats['level'] + $levelPaid, 2);
        }
    }

    // Direct income for a day is paid on the next morning.
    // While Direct income is off, schedules stay pending and this closing pays none.
    // When it is on, each schedule receives only the next pending day.
    if (sniper_plan_direct_income_enabled()) {
        $directThrough = sniper_plan_direct_through_date($earnDate);
        $sched = $pdo->prepare("
            SELECT * FROM sniper_sponsor_schedule
            WHERE status = 'active' AND next_pay_date <= ?
            ORDER BY id ASC
        ");
        $sched->execute([$directThrough]);
        foreach ($sched->fetchAll(PDO::FETCH_ASSOC) as $s) {
            $sid = (int) $s['sponsor_id'];
            $fromId = (int) $s['from_member_id'];
            $daily = (float) $s['daily_amount'];
            $paidDays = (int) $s['days_paid'];
            $totalDays = (int) $s['days_total'];
            $nextDate = (string) $s['next_pay_date'];
            $schedId = (int) $s['id'];
            $sponsorExists = $pdo->prepare('SELECT 1 FROM members WHERE id = ? LIMIT 1');
            $sponsorExists->execute([$sid]);
            if (!$sponsorExists->fetchColumn()) {
                $pdo->prepare("UPDATE sniper_sponsor_schedule SET status = 'cancelled' WHERE id = ?")->execute([$schedId]);
                continue;
            }
            if ($paidDays >= $totalDays || $daily <= 0) {
                $pdo->prepare("UPDATE sniper_sponsor_schedule SET status = 'completed' WHERE id = ?")->execute([$schedId]);
                continue;
            }
            if ($nextDate > $directThrough) {
                continue;
            }
            $fromCodeStmt = $pdo->prepare('SELECT member_id FROM members WHERE id = ? LIMIT 1');
            $fromCodeStmt->execute([$fromId]);
            $fromCode = (string) ($fromCodeStmt->fetchColumn() ?: ('#' . $fromId));

            $paid = sniper_plan_credit(
                $pdo,
                $sid,
                sniper_plan_working_wallet(),
                'referral',
                $daily,
                $fromId,
                "Direct income day " . ($paidDays + 1) . " from {$fromCode}",
                $nextDate,
                true
            );
            $stats['sponsor'] = round($stats['sponsor'] + $paid, 2);
            $paidDays++;
            $nextDate = date('Y-m-d', strtotime($nextDate . ' +1 day'));
            if ($paidDays >= $totalDays) {
                $pdo->prepare("UPDATE sniper_sponsor_schedule SET days_paid = ?, next_pay_date = ?, status = 'completed' WHERE id = ?")
                    ->execute([$paidDays, $nextDate, $schedId]);
            } else {
                $pdo->prepare("UPDATE sniper_sponsor_schedule SET days_paid = ?, next_pay_date = ? WHERE id = ?")
                    ->execute([$paidDays, $nextDate, $schedId]);
            }
        }
    }

    // Award any qualified salary rank that has not started yet.
    $awardStart = max($earnDate, date('Y-m-d'));
    $awarded = array_flip(array_map('intval', $pdo->query("SELECT member_id FROM sniper_salary_awards WHERE status = 'active'")->fetchAll(PDO::FETCH_COLUMN)));
    foreach ($rows as $row) {
        $mid = (int) $row['member_id'];
        if (!isset($awarded[$mid])) {
            sniper_plan_try_award_salary($pdo, $mid, $awardStart);
        }
    }

    // Salary weekly (catch up)
    $sal = $pdo->prepare("
        SELECT * FROM sniper_salary_awards
        WHERE status = 'active' AND next_pay_date <= ?
        ORDER BY id ASC
    ");
    $sal->execute([$earnDate]);
    foreach ($sal->fetchAll(PDO::FETCH_ASSOC) as $aw) {
        $mid = (int) $aw['member_id'];
        $weekly = (float) $aw['weekly_amount'];
        $weeksPaid = (int) $aw['weeks_paid'];
        $weeksTotal = (int) $aw['weeks_total'];
        $nextDate = (string) $aw['next_pay_date'];
        $awId = (int) $aw['id'];
        $salaryMember = $pdo->prepare('SELECT 1 FROM members WHERE id = ? LIMIT 1');
        $salaryMember->execute([$mid]);
        if (!$salaryMember->fetchColumn()) {
            $pdo->prepare("UPDATE sniper_salary_awards SET status = 'cancelled' WHERE id = ?")->execute([$awId]);
            continue;
        }
        while ($weeksPaid < $weeksTotal && $nextDate <= $earnDate) {
            $paid = sniper_plan_credit(
                $pdo,
                $mid,
                sniper_plan_working_wallet(),
                'salary',
                $weekly,
                null,
                'Salary slab ' . $aw['slab_key'] . ' week ' . ($weeksPaid + 1),
                $nextDate,
                true
            );
            $stats['salary'] = round($stats['salary'] + $paid, 2);
            $weeksPaid++;
            $nextDate = date('Y-m-d', strtotime($nextDate . ' +7 days'));
            if ($weeksPaid >= $weeksTotal) {
                $pdo->prepare("UPDATE sniper_salary_awards SET weeks_paid = ?, next_pay_date = ?, status = 'completed' WHERE id = ?")
                    ->execute([$weeksPaid, $nextDate, $awId]);
                sniper_plan_try_award_salary($pdo, $mid, max($awardStart, $nextDate));
            } else {
                $pdo->prepare("UPDATE sniper_salary_awards SET weeks_paid = ?, next_pay_date = ? WHERE id = ?")
                    ->execute([$weeksPaid, $nextDate, $awId]);
            }
        }
    }

    return $stats;
}

function sniper_plan_retopup_wait_days(): int
{
    return 40;
}

function sniper_plan_backfill_cycle_trade(PDO $pdo): void
{
    $rows = $pdo->query('SELECT member_id, activated_at, last_invest_at, last_invest_amount, principal_amount, trade_earned FROM sniper_member_plan')->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) {
        return;
    }
    $sum = $pdo->prepare("
        SELECT COALESCE(SUM(amount), 0)
        FROM sniper_daily_log
        WHERE member_id = ? AND income_type = 'trade_margin' AND earn_date >= ?
    ");
    $sumAfter = $pdo->prepare("
        SELECT COALESCE(SUM(amount), 0)
        FROM sniper_daily_log
        WHERE member_id = ? AND income_type = 'trade_margin' AND earn_date > ?
    ");
    $upd = $pdo->prepare('UPDATE sniper_member_plan SET cycle_trade_earned = ? WHERE member_id = ?');
    foreach ($rows as $row) {
        $memberId = (int) ($row['member_id'] ?? 0);
        if ($memberId <= 0) {
            continue;
        }
        $activated = substr(trim((string) ($row['activated_at'] ?? '')), 0, 10);
        $lastAt = substr(trim((string) ($row['last_invest_at'] ?? '')), 0, 10);
        if ($lastAt === '') {
            $lastAt = $activated;
        }
        $firstCycle = ($activated !== '' && $lastAt === $activated);
        if ($firstCycle) {
            $cycle = (float) ($row['trade_earned'] ?? 0);
            if ($cycle <= 0 && $activated !== '') {
                $sum->execute([$memberId, $activated]);
                $cycle = (float) $sum->fetchColumn();
            }
        } elseif ($lastAt !== '') {
            $sumAfter->execute([$memberId, $lastAt]);
            $cycle = (float) $sumAfter->fetchColumn();
        } else {
            $cycle = (float) ($row['trade_earned'] ?? 0);
        }
        $upd->execute([round(max(0, $cycle), 2), $memberId]);
    }
}

function sniper_plan_ensure_retopup_columns(PDO $pdo): void
{
    try {
        $amountCol = $pdo->query("SHOW COLUMNS FROM sniper_member_plan LIKE 'last_invest_amount'")->fetch();
        if (!$amountCol) {
            $pdo->exec("ALTER TABLE sniper_member_plan ADD COLUMN last_invest_amount DECIMAL(18,2) NOT NULL DEFAULT 0 AFTER principal_amount");
        }
        $atCol = $pdo->query("SHOW COLUMNS FROM sniper_member_plan LIKE 'last_invest_at'")->fetch();
        if (!$atCol) {
            $pdo->exec("ALTER TABLE sniper_member_plan ADD COLUMN last_invest_at DATETIME NULL AFTER last_invest_amount");
        }
        $cycleCol = $pdo->query("SHOW COLUMNS FROM sniper_member_plan LIKE 'cycle_trade_earned'")->fetch();
        if (!$cycleCol) {
            $pdo->exec("ALTER TABLE sniper_member_plan ADD COLUMN cycle_trade_earned DECIMAL(18,2) NOT NULL DEFAULT 0 AFTER trade_earned");
            sniper_plan_backfill_cycle_trade($pdo);
        }
        $pdo->exec("UPDATE sniper_member_plan SET last_invest_amount = principal_amount WHERE last_invest_amount <= 0 AND principal_amount > 0");
        $pdo->exec("UPDATE sniper_member_plan SET last_invest_at = activated_at WHERE last_invest_at IS NULL");
        $pdo->exec("UPDATE sniper_member_plan SET income_paused = 0 WHERE income_paused = 1");
    } catch (Throwable $e) {
        // ignore
    }
}

/**
 * @return array{ok:bool,unlocked:bool,error:?string,last_amount:float,min_amount:float,unlock_date:string,days_left:int,wait_days:int,roi_earned:float,roi_target:float,roi_left:float}
 */
function sniper_plan_retopup_state(?array $plan): array
{
    $mult = max(1, sniper_plan_int('sniper_joining_multiple', 100));
    $empty = [
        'ok' => false,
        'unlocked' => false,
        'error' => 'Invest first, then retopup opens when Daily ROI equals your package amount.',
        'last_amount' => 0.0,
        'min_amount' => (float) $mult,
        'unlock_date' => '',
        'days_left' => 0,
        'wait_days' => 0,
        'roi_earned' => 0.0,
        'roi_target' => 0.0,
        'roi_left' => 0.0,
    ];
    if (!$plan) {
        return $empty;
    }

    $lastAmount = (float) ($plan['last_invest_amount'] ?? 0);
    if ($lastAmount <= 0) {
        $lastAmount = (float) ($plan['principal_amount'] ?? 0);
    }
    $principal = round((float) ($plan['principal_amount'] ?? 0), 2);
    $roiEarned = round(max(0, (float) ($plan['cycle_trade_earned'] ?? 0)), 2);
    $roiLeft = round(max(0, $principal - $roiEarned), 2);
    $unlocked = $principal > 0 && ($roiEarned + 0.00001) >= $principal;
    $minAmount = (floor(($lastAmount + 0.00001) / $mult) + 1) * $mult;
    if ($minAmount <= $lastAmount) {
        $minAmount += $mult;
    }

    $targetLabel = function_exists('currency') ? strip_tags(currency($principal)) : number_format($principal, 2);
    $earnedLabel = function_exists('currency') ? strip_tags(currency($roiEarned)) : number_format($roiEarned, 2);
    $leftLabel = function_exists('currency') ? strip_tags(currency($roiLeft)) : number_format($roiLeft, 2);

    return [
        'ok' => $unlocked,
        'unlocked' => $unlocked,
        'error' => $unlocked ? null : ('Retopup opens when Daily ROI reaches ' . $targetLabel . '. Received ' . $earnedLabel . ', ' . $leftLabel . ' left.'),
        'last_amount' => round($lastAmount, 2),
        'min_amount' => round((float) $minAmount, 2),
        'unlock_date' => '',
        'days_left' => 0,
        'wait_days' => 0,
        'roi_earned' => $roiEarned,
        'roi_target' => $principal,
        'roi_left' => $unlocked ? 0.0 : $roiLeft,
    ];
}

/** @return array{ok:bool,error:?string} */
function sniper_plan_retopup_check(?array $plan, float $amount): array
{
    $state = sniper_plan_retopup_state($plan);
    if (!$state['unlocked']) {
        return ['ok' => false, 'error' => $state['error'] ?: 'Retopup is locked until Daily ROI equals your package amount.'];
    }
    $amount = round($amount, 2);
    $mult = max(1, sniper_plan_int('sniper_joining_multiple', 100));
    if (!sniper_plan_joining_ok($amount)) {
        return ['ok' => false, 'error' => 'Retopup amount must be a multiple of ' . $mult . '.'];
    }
    if ($amount + 0.00001 < (float) $state['min_amount']) {
        return [
            'ok' => false,
            'error' => 'Retopup must be more than last invest ' . strip_tags(currency((float) $state['last_amount']))
                . '. Minimum is ' . strip_tags(currency((float) $state['min_amount'])) . '.',
        ];
    }
    return ['ok' => true, 'error' => null];
}

/** @return array{ok:bool,error:?string} */
function sniper_plan_do_repurchase(PDO $pdo, int $memberId, string $payWallet = 'topup'): array
{
    return ['ok' => false, 'error' => 'Repurchase is closed. Use Retopup from Invest Fund.'];
}

/** @return list<int> */
function sniper_plan_parse_days(string $csv): array
{
    $out = [];
    foreach (explode(',', $csv) as $part) {
        $part = trim($part);
        if ($part === '' || !is_numeric($part)) {
            continue;
        }
        $d = (int) $part;
        if ($d >= 0 && $d <= 6) {
            $out[] = $d;
        }
    }
    return array_values(array_unique($out));
}

/** @return array<int,string> Monday-first weekday names keyed by PHP date('w'). */
function sniper_plan_weekdays(): array
{
    return [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 0 => 'Sunday'];
}

/** @return list<int> */
function sniper_plan_withdraw_days(?string $walletKey = null): array
{
    if ($walletKey !== null && $walletKey === sniper_plan_trade_wallet()) {
        return sniper_plan_parse_days(sniper_plan_setting('sniper_trade_withdraw_days', '6,0'));
    }
    if (setting('sniper_trade_split_v1', '') !== '1') {
        return [0, 1, 2, 3, 4, 5, 6];
    }
    $days = sniper_plan_parse_days(sniper_plan_setting('sniper_working_withdraw_days', '0,1,2,3,4,5,6'));
    return $days === [] ? [0, 1, 2, 3, 4, 5, 6] : $days;
}

function sniper_plan_withdraw_days_label(?string $walletKey = null): string
{
    $days = sniper_plan_withdraw_days($walletKey);
    if (count($days) === 7) {
        return 'Every day';
    }
    $names = [];
    foreach (sniper_plan_weekdays() as $d => $name) {
        if (in_array($d, $days, true)) {
            $names[] = $name;
        }
    }
    if (count($names) <= 1) {
        return implode('', $names);
    }
    $last = array_pop($names);
    return implode(', ', $names) . ' and ' . $last;
}

function sniper_plan_withdraw_day_ok(string $walletKey, ?int $dow = null): bool
{
    $dow = $dow ?? (int) date('w');
    return in_array($dow, sniper_plan_withdraw_days($walletKey), true);
}

function sniper_plan_withdraw_fee_percent(string $walletKey): float
{
    if ($walletKey === sniper_plan_working_wallet()) {
        return max(0.0, sniper_plan_float('sniper_working_withdraw_fee_percent', 10));
    }
    if ($walletKey === sniper_plan_trade_wallet()) {
        return max(0.0, sniper_plan_float('sniper_trade_withdraw_fee_percent', 0));
    }
    return 0.0;
}

function sniper_plan_withdraw_fee_label(string $walletKey): string
{
    return rtrim(rtrim(number_format(sniper_plan_withdraw_fee_percent($walletKey), 2, '.', ''), '0'), '.');
}

function sniper_plan_withdraw_multiple(): float
{
    return max(0.0, sniper_plan_float('sniper_withdraw_multiple', 10));
}

function sniper_plan_direct_day_from_desc(string $desc): int
{
    if (preg_match('/^Direct income day ([12]) from /', $desc, $m)) {
        return (int) $m[1];
    }
    return 0;
}

/**
 * Paid Direct income day 1 and day 2 credited on one date.
 * @return array{paid_date:string,rows:list<array<string,mixed>>,summary:array<string,int|float>}
 */
function sniper_plan_preview_direct_reverse(PDO $pdo, string $paidDate): array
{
    sniper_plan_ensure_schema($pdo);
    require_once __DIR__ . '/withdrawal.php';
    $empty = [
        'paid_date' => $paidDate,
        'rows' => [],
        'summary' => ['members' => 0, 'rows' => 0, 'amount' => 0.0, 'ready' => 0, 'blocked' => 0],
    ];
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $paidDate)) {
        return $empty;
    }

    $stmt = $pdo->prepare("
        SELECT c.id, c.member_id, c.from_member_id, c.amount, c.description, c.created_at,
               m.member_id AS member_code, m.full_name,
               fm.member_id AS from_code, fm.full_name AS from_name
        FROM commissions c
        INNER JOIN members m ON m.id = c.member_id
        LEFT JOIN members fm ON fm.id = c.from_member_id
        WHERE c.type = 'referral'
          AND c.status = 'paid'
          AND DATE(c.created_at) = ?
          AND (c.description LIKE 'Direct income day 1 from %' OR c.description LIKE 'Direct income day 2 from %')
        ORDER BY m.member_id ASC, c.from_member_id ASC, c.id ASC
    ");
    $stmt->execute([$paidDate]);
    $found = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $schedStmt = $pdo->prepare('SELECT * FROM sniper_sponsor_schedule WHERE sponsor_id = ? AND from_member_id = ? LIMIT 1');
    $paidDaysStmt = $pdo->prepare("
        SELECT description FROM commissions
        WHERE member_id = ? AND from_member_id = ? AND type = 'referral' AND status = 'paid'
          AND (description LIKE 'Direct income day 1 from %' OR description LIKE 'Direct income day 2 from %')
    ");

    $groups = [];
    foreach ($found as $row) {
        $day = sniper_plan_direct_day_from_desc((string) $row['description']);
        if ($day < 1) {
            continue;
        }
        $key = (int) $row['member_id'] . ':' . (int) $row['from_member_id'];
        $groups[$key][] = $row + ['day' => $day];
    }

    $walletKey = sniper_plan_working_wallet();
    $memberNeed = [];
    $rows = [];
    foreach ($groups as $items) {
        $first = $items[0];
        $sponsorId = (int) $first['member_id'];
        $fromId = (int) $first['from_member_id'];
        $schedStmt->execute([$sponsorId, $fromId]);
        $sched = $schedStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        $paidDaysStmt->execute([$sponsorId, $fromId]);
        $paidDayNos = [];
        foreach ($paidDaysStmt->fetchAll(PDO::FETCH_COLUMN) as $desc) {
            $paidDayNos[] = sniper_plan_direct_day_from_desc((string) $desc);
        }
        $paidDayNos = array_values(array_unique(array_filter($paidDayNos)));
        sort($paidDayNos);
        $daysInPreview = [];
        foreach ($items as $item) {
            $daysInPreview[] = (int) $item['day'];
        }
        $daysInPreview = array_values(array_unique($daysInPreview));
        sort($daysInPreview);

        $reason = '';
        $ready = true;
        $daysPaid = (int) ($sched['days_paid'] ?? 0);
        if (!$sched) {
            $ready = false;
            $reason = 'Sponsor schedule not found';
        } elseif ($daysPaid > 2) {
            $ready = false;
            $reason = 'Later Direct income days are already paid';
        } elseif ($daysPaid < 1 || $paidDayNos === [] || max($paidDayNos) !== $daysPaid) {
            $ready = false;
            $reason = 'Schedule does not match paid day 1 or day 2';
        } elseif ($daysInPreview !== $paidDayNos) {
            $ready = false;
            $reason = 'Day 1 and day 2 were not both credited on this date';
        }

        foreach ($items as $item) {
            $amount = round((float) $item['amount'], 2);
            $memberNeed[$sponsorId] = round(($memberNeed[$sponsorId] ?? 0) + $amount, 2);
            $rows[] = [
                'commission_id' => (int) $item['id'],
                'member_id' => $sponsorId,
                'member_code' => (string) $item['member_code'],
                'full_name' => (string) $item['full_name'],
                'from_member_id' => $fromId,
                'from_code' => (string) ($item['from_code'] ?? ''),
                'from_name' => (string) ($item['from_name'] ?? ''),
                'day' => (int) $item['day'],
                'amount' => $amount,
                'credited_at' => (string) $item['created_at'],
                'days_paid' => $daysPaid,
                'ready' => $ready,
                'reason' => $ready ? 'Ready to reverse' : $reason,
            ];
        }
    }

    $blockedMembers = [];
    foreach ($memberNeed as $memberId => $need) {
        $wallet = round(wallet_balance($pdo, (int) $memberId, $walletKey), 2);
        $pending = round(wd_pending_sum($pdo, (int) $memberId, $walletKey), 2);
        $free = round($wallet - $pending, 2);
        if ($free + 0.00001 < $need) {
            $blockedMembers[(int) $memberId] = 'Income Wallet free balance is less than the reverse amount';
        }
    }
    foreach ($rows as &$row) {
        if (!empty($blockedMembers[$row['member_id']])) {
            $row['ready'] = false;
            $row['reason'] = $blockedMembers[$row['member_id']];
        }
    }
    unset($row);

    $members = [];
    $amount = 0.0;
    $readyCount = 0;
    $blockedCount = 0;
    foreach ($rows as $row) {
        $members[$row['member_id']] = true;
        $amount = round($amount + (float) $row['amount'], 2);
        if (!empty($row['ready'])) {
            $readyCount++;
        } else {
            $blockedCount++;
        }
    }

    return [
        'paid_date' => $paidDate,
        'rows' => $rows,
        'summary' => [
            'members' => count($members),
            'rows' => count($rows),
            'amount' => $amount,
            'ready' => $readyCount,
            'blocked' => $blockedCount,
        ],
    ];
}

/**
 * Reverse paid Direct income day 1 and day 2 credited on one date.
 * @return array{ok:bool,error:?string,reversed:int,amount:float,members:int}
 */
function sniper_plan_reverse_direct_days(PDO $pdo, string $paidDate, int $adminId = 0): array
{
    $preview = sniper_plan_preview_direct_reverse($pdo, $paidDate);
    if (($preview['summary']['rows'] ?? 0) < 1) {
        return ['ok' => false, 'error' => 'No paid Direct income day 1 or day 2 found for this date.', 'reversed' => 0, 'amount' => 0.0, 'members' => 0];
    }
    if (($preview['summary']['blocked'] ?? 0) > 0) {
        return ['ok' => false, 'error' => 'Some rows are blocked. Fix those before reversing.', 'reversed' => 0, 'amount' => 0.0, 'members' => 0];
    }

    $walletKey = sniper_plan_working_wallet();
    $bySchedule = [];
    foreach ($preview['rows'] as $row) {
        $key = (int) $row['member_id'] . ':' . (int) $row['from_member_id'];
        $bySchedule[$key][] = $row;
    }

    $reversed = 0;
    $amount = 0.0;
    $members = [];
    try {
        $pdo->beginTransaction();
        foreach ($bySchedule as $items) {
            usort($items, static fn (array $a, array $b): int => (int) $b['day'] <=> (int) $a['day']);
            $sponsorId = (int) $items[0]['member_id'];
            $fromId = (int) $items[0]['from_member_id'];
            $schedStmt = $pdo->prepare('SELECT * FROM sniper_sponsor_schedule WHERE sponsor_id = ? AND from_member_id = ? LIMIT 1 FOR UPDATE');
            $schedStmt->execute([$sponsorId, $fromId]);
            $sched = $schedStmt->fetch(PDO::FETCH_ASSOC);
            if (!$sched) {
                throw new RuntimeException('Sponsor schedule not found.');
            }
            $startDate = (string) $sched['start_date'];
            foreach ($items as $item) {
                $commissionId = (int) $item['commission_id'];
                $day = (int) $item['day'];
                $pay = round((float) $item['amount'], 2);
                $lock = $pdo->prepare("SELECT id, status, amount FROM commissions WHERE id = ? AND member_id = ? AND status = 'paid' LIMIT 1 FOR UPDATE");
                $lock->execute([$commissionId, $sponsorId]);
                $commission = $lock->fetch(PDO::FETCH_ASSOC);
                if (!$commission || round((float) $commission['amount'], 2) !== $pay) {
                    throw new RuntimeException('Direct income row changed before reverse.');
                }
                $note = 'Direct income day ' . $day . ' reversed from ' . (string) $item['from_code'];
                $debit = wallet_debit($pdo, $sponsorId, $walletKey, $pay, 'direct_reverse', $commissionId, $note, $adminId > 0 ? $adminId : null);
                if (empty($debit['ok'])) {
                    throw new RuntimeException((string) ($debit['error'] ?? 'Could not debit Income Wallet.'));
                }
                if ($walletKey === 'income') {
                    try {
                        $pdo->prepare('UPDATE members SET total_earnings = GREATEST(0, ROUND(total_earnings - ?, 2)) WHERE id = ?')
                            ->execute([$pay, $sponsorId]);
                    } catch (Throwable $e) {
                        // earnings column may be absent
                    }
                }
                $pdo->prepare("UPDATE commissions SET status = 'cancelled' WHERE id = ? AND status = 'paid'")->execute([$commissionId]);
                $earnDate = date('Y-m-d', strtotime($startDate . ' +' . ($day - 1) . ' day'));
                $pdo->prepare("
                    DELETE FROM sniper_daily_log
                    WHERE member_id = ? AND earn_date = ? AND income_type = 'referral' AND from_member_id = ?
                ")->execute([$sponsorId, $earnDate, $fromId]);
                $pdo->prepare('UPDATE sniper_member_plan SET working_earned = GREATEST(0, ROUND(working_earned - ?, 2)) WHERE member_id = ?')
                    ->execute([$pay, $sponsorId]);

                $daysPaid = max(0, (int) $sched['days_paid'] - 1);
                $nextPay = date('Y-m-d', strtotime((string) $sched['next_pay_date'] . ' -1 day'));
                $pdo->prepare("UPDATE sniper_sponsor_schedule SET days_paid = ?, next_pay_date = ?, status = 'active' WHERE id = ?")
                    ->execute([$daysPaid, $nextPay, (int) $sched['id']]);
                $sched['days_paid'] = $daysPaid;
                $sched['next_pay_date'] = $nextPay;

                $reversed++;
                $amount = round($amount + $pay, 2);
                $members[$sponsorId] = true;
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => $e->getMessage(), 'reversed' => 0, 'amount' => 0.0, 'members' => 0];
    }

    return ['ok' => true, 'error' => null, 'reversed' => $reversed, 'amount' => $amount, 'members' => count($members)];
}
