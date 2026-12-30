<?php
/**
 * Multi-wallet helpers: Income / Topup / Shopping + custom wallets (SA).
 * Core balances live on members.*; custom wallets use member_wallet_balances.
 */

/** @return list<string> */
function wallet_core_keys(): array
{
    return ['income', 'topup', 'shopping'];
}

function wallet_is_core(string $type): bool
{
    return in_array($type, wallet_core_keys(), true);
}

/** Normalize a custom wallet key: lowercase slug, 2–32 chars. */
function wallet_normalize_key(string $key): string
{
    $key = strtolower(trim($key));
    $key = preg_replace('/[^a-z0-9_]+/', '_', $key) ?? '';
    $key = trim($key, '_');
    if (strlen($key) > 32) {
        $key = substr($key, 0, 32);
    }
    return $key;
}

/**
 * Custom wallets stored as JSON in settings.wallet_custom_list
 * @return list<array{key:string,label:string,desc:string,enabled:string,tone:string}>
 */
function wallet_custom_list(): array
{
    $raw = setting('wallet_custom_list', '[]');
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return [];
    }
    $out = [];
    foreach ($decoded as $row) {
        if (!is_array($row)) {
            continue;
        }
        $key = wallet_normalize_key((string) ($row['key'] ?? ''));
        if ($key === '' || wallet_is_core($key)) {
            continue;
        }
        $label = trim((string) ($row['label'] ?? ''));
        if ($label === '') {
            $label = ucwords(str_replace('_', ' ', $key));
        }
        $tone = (string) ($row['tone'] ?? 'slate');
        if (!in_array($tone, ['green', 'blue', 'purple', 'orange', 'slate'], true)) {
            $tone = 'slate';
        }
        $out[] = [
            'key' => $key,
            'label' => mb_substr($label, 0, 60),
            'desc' => mb_substr(trim((string) ($row['desc'] ?? 'Custom wallet')), 0, 160),
            'enabled' => (($row['enabled'] ?? '1') === '1' || ($row['enabled'] ?? true) === true) ? '1' : '0',
            'tone' => $tone,
        ];
    }
    return $out;
}

/** @param list<array<string,mixed>> $list */
function wallet_custom_list_save(PDO $pdo, array $list): void
{
    $clean = [];
    foreach ($list as $row) {
        if (!is_array($row)) {
            continue;
        }
        $key = wallet_normalize_key((string) ($row['key'] ?? ''));
        if ($key === '' || wallet_is_core($key)) {
            continue;
        }
        $label = trim((string) ($row['label'] ?? ''));
        if ($label === '') {
            $label = ucwords(str_replace('_', ' ', $key));
        }
        $tone = (string) ($row['tone'] ?? 'slate');
        if (!in_array($tone, ['green', 'blue', 'purple', 'orange', 'slate'], true)) {
            $tone = 'slate';
        }
        $clean[] = [
            'key' => $key,
            'label' => mb_substr($label, 0, 60),
            'desc' => mb_substr(trim((string) ($row['desc'] ?? 'Custom wallet')), 0, 160),
            'enabled' => (($row['enabled'] ?? '1') === '1') ? '1' : '0',
            'tone' => $tone,
        ];
    }
    feature_save($pdo, 'wallet_custom_list', json_encode($clean, JSON_UNESCAPED_UNICODE));
    clear_setting_cache('wallet_custom_list');
}

/**
 * @return array{ok:bool,error:?string,key?:string}
 */
function wallet_custom_add(PDO $pdo, string $key, string $label, string $desc = '', string $tone = 'slate'): array
{
    $key = wallet_normalize_key($key);
    if ($key === '' || strlen($key) < 2) {
        return ['ok' => false, 'error' => 'Enter a valid wallet key (letters/numbers, min 2).'];
    }
    if (wallet_is_core($key)) {
        return ['ok' => false, 'error' => 'This key is reserved for a core wallet.'];
    }
    $reserved = ['wallet', 'transfer', 'p2p', 'overview', 'custom'];
    if (in_array($key, $reserved, true)) {
        return ['ok' => false, 'error' => 'This wallet key is reserved.'];
    }
    $list = wallet_custom_list();
    foreach ($list as $row) {
        if ($row['key'] === $key) {
            return ['ok' => false, 'error' => 'A wallet with this key already exists.'];
        }
    }
    if (count($list) >= 12) {
        return ['ok' => false, 'error' => 'Maximum 12 custom wallets allowed.'];
    }
    $label = trim($label);
    if ($label === '') {
        $label = ucwords(str_replace('_', ' ', $key));
    }
    $list[] = [
        'key' => $key,
        'label' => mb_substr($label, 0, 60),
        'desc' => mb_substr(trim($desc) !== '' ? trim($desc) : 'Custom wallet', 0, 160),
        'enabled' => '1',
        'tone' => $tone,
    ];
    wallet_ensure_schema($pdo);
    wallet_custom_list_save($pdo, $list);
    return ['ok' => true, 'error' => null, 'key' => $key];
}

/**
 * @return array{ok:bool,error:?string}
 */
function wallet_custom_delete(PDO $pdo, string $key): array
{
    $key = wallet_normalize_key($key);
    if ($key === '' || wallet_is_core($key)) {
        return ['ok' => false, 'error' => 'Core wallets cannot be deleted.'];
    }
    $list = wallet_custom_list();
    $next = array_values(array_filter($list, static fn ($r) => ($r['key'] ?? '') !== $key));
    if (count($next) === count($list)) {
        return ['ok' => false, 'error' => 'Wallet not found.'];
    }
    wallet_custom_list_save($pdo, $next);
    return ['ok' => true, 'error' => null];
}

function wallet_types(): array
{
    $base = [
        'income' => [
            'key' => 'income',
            'label' => 'Income Wallet',
            'short' => 'Income',
            'column' => 'wallet_balance',
            'page' => 'wallet-income.php',
            'desc' => 'Commission earnings. Withdraw or transfer to other wallets.',
            'tone' => 'green',
            'feature' => 'feature_wallet_income_enabled',
            'core' => true,
        ],
        'topup' => [
            'key' => 'topup',
            'label' => 'Topup Wallet',
            'short' => 'Topup',
            'column' => 'topup_wallet_balance',
            'page' => 'wallet-topup.php',
            'desc' => 'Add money with USDT payment proof, then invest from Topup Wallet.',
            'tone' => 'blue',
            'feature' => 'feature_wallet_topup_enabled',
            'core' => true,
        ],
        'shopping' => [
            'key' => 'shopping',
            'label' => 'Shopping Wallet',
            'short' => 'Shopping',
            'column' => 'shopping_wallet_balance',
            'page' => 'wallet-shopping.php',
            'desc' => 'Spendable balance for product / shopping purchases.',
            'tone' => 'purple',
            'feature' => 'feature_wallet_shopping_enabled',
            'core' => true,
        ],
    ];

    foreach ($base as $key => &$meta) {
        $customName = trim((string) setting('wallet_name_' . $key, ''));
        if ($customName !== '') {
            $meta['label'] = $customName;
            $meta['short'] = mb_strlen($customName) > 18 ? (mb_substr($customName, 0, 16) . '…') : $customName;
        }
    }
    unset($meta);

    if (function_exists('sniper_plan_enabled') && sniper_plan_enabled()) {
        $withdrawDaysLabel = sniper_plan_withdraw_days_label(sniper_plan_working_wallet());
        $base['income']['desc'] = 'Direct, level and salary income. '
            . ($withdrawDaysLabel === 'Every day' ? 'Withdraw every day.' : 'Withdraw on ' . $withdrawDaysLabel . '.');
        $incomeName = trim((string) setting('wallet_name_income', ''));
        if ($incomeName === '' || strcasecmp($incomeName, 'Working Wallet') === 0) {
            $base['income']['label'] = 'Income Wallet';
            $base['income']['short'] = 'Income';
        }
        $base['topup']['desc'] = 'Add money by USDT scan or admin credit. Use only for invest. This balance cannot be withdrawn.';
        if (trim((string) setting('wallet_name_topup', '')) === '') {
            $base['topup']['label'] = 'Topup Wallet';
            $base['topup']['short'] = 'Topup';
        }
    }

    foreach (wallet_custom_list() as $row) {
        $key = $row['key'];
        $label = $row['label'];
        $desc = $row['desc'];
        if (function_exists('sniper_plan_enabled') && sniper_plan_enabled()
            && function_exists('sniper_plan_trade_wallet')
            && $key === sniper_plan_trade_wallet()
        ) {
            $tradeDays = sniper_plan_withdraw_days_label($key);
            $desc = 'Daily ROI income. ' . ($tradeDays === 'Every day' ? 'Withdraw every day.' : 'Withdraw on ' . $tradeDays . '.');
        }
        $base[$key] = [
            'key' => $key,
            'label' => $label,
            'short' => mb_strlen($label) > 18 ? (mb_substr($label, 0, 16) . '…') : $label,
            'column' => null,
            'page' => 'wallet-view.php?type=' . rawurlencode($key),
            'desc' => $desc,
            'tone' => $row['tone'],
            'feature' => '',
            'core' => false,
            'custom_enabled' => $row['enabled'],
        ];
    }

    return $base;
}

/** Feature flag key for a core wallet type (empty for custom). */
function wallet_feature_key(string $type): string
{
    $map = [
        'income' => 'feature_wallet_income_enabled',
        'topup' => 'feature_wallet_topup_enabled',
        'shopping' => 'feature_wallet_shopping_enabled',
    ];
    return $map[$type] ?? '';
}

/** Whether a wallet type is switched on in Super Admin. */
function wallet_enabled(string $type): bool
{
    $types = wallet_types();
    if (!isset($types[$type])) {
        return false;
    }
    if ($type === 'shopping') {
        return false;
    }
    if (!empty($types[$type]['core'])) {
        $key = wallet_feature_key($type);
        if ($key === '') {
            return false;
        }
        $on = function_exists('feature_enabled')
            ? feature_enabled($key)
            : (setting($key, '1') === '1');
        // Sniper working income stays available even if the generic Income wallet switch is off.
        if (!$on && $type === 'income') {
            $sniperFile = __DIR__ . '/sniper_plan.php';
            if (!function_exists('sniper_plan_enabled') && is_file($sniperFile)) {
                require_once $sniperFile;
            }
            if (function_exists('sniper_plan_enabled') && sniper_plan_enabled()
                && function_exists('sniper_plan_working_wallet')
                && sniper_plan_working_wallet() === 'income'
            ) {
                return true;
            }
        }
        return $on;
    }
    return ($types[$type]['custom_enabled'] ?? '0') === '1';
}

/** Wallet cards / nav types enabled for this install. */
function wallet_types_enabled(): array
{
    $out = [];
    foreach (wallet_types() as $key => $meta) {
        if (wallet_enabled($key)) {
            $out[$key] = $meta;
        }
    }
    return $out;
}

/** Widen ENUM wallet_type columns so custom keys fit. */
function wallet_schema_widen_varchar(PDO $pdo, string $table, string $column, string $default = ''): void
{
    try {
        $stmt = $pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '``', $table) . '` LIKE ' . $pdo->quote($column));
        $col = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
        if (!$col) {
            return;
        }
        $type = strtolower((string) ($col['Type'] ?? ''));
        if (str_starts_with($type, 'varchar')) {
            return;
        }
        $defSql = $default !== '' ? " NOT NULL DEFAULT " . $pdo->quote($default) : ' NOT NULL';
        $pdo->exec('ALTER TABLE `' . str_replace('`', '``', $table) . '` MODIFY `' . str_replace('`', '``', $column) . '` VARCHAR(40)' . $defSql);
    } catch (Throwable $e) {
        // ignore on shared hosts that block ALTER
    }
}

function wallet_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done || $pdo->inTransaction()) {
        return;
    }

    $money = function_exists('app_money_sql_type') ? app_money_sql_type() : 'DECIMAL(18,2)';
    foreach ([
        'topup_wallet_balance' => "{$money} NOT NULL DEFAULT 0 AFTER wallet_balance",
        'shopping_wallet_balance' => "{$money} NOT NULL DEFAULT 0 AFTER topup_wallet_balance",
    ] as $col => $def) {
        try {
            $chk = $pdo->query('SHOW COLUMNS FROM members LIKE ' . $pdo->quote($col));
            if ($chk && !$chk->fetch()) {
                $pdo->exec("ALTER TABLE members ADD COLUMN {$col} {$def}");
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS wallet_ledger (
                id INT AUTO_INCREMENT PRIMARY KEY,
                member_id INT NOT NULL,
                wallet_type VARCHAR(40) NOT NULL,
                direction ENUM('credit','debit') NOT NULL,
                amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                balance_after DECIMAL(18,2) NOT NULL DEFAULT 0,
                ref_type VARCHAR(50) NULL,
                ref_id INT NULL,
                note VARCHAR(255) NULL,
                created_by INT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_wl_member (member_id),
                KEY idx_wl_wallet (wallet_type),
                KEY idx_wl_created (created_at),
                KEY idx_wl_ref (ref_type, ref_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        // ignore
    }

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS wallet_transfers (
                id INT AUTO_INCREMENT PRIMARY KEY,
                member_id INT NOT NULL,
                from_wallet VARCHAR(40) NOT NULL,
                to_wallet VARCHAR(40) NOT NULL,
                amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                note VARCHAR(255) NULL,
                status ENUM('success','failed') NOT NULL DEFAULT 'success',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_wt_member (member_id),
                KEY idx_wt_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        // ignore
    }

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS wallet_p2p (
                id INT AUTO_INCREMENT PRIMARY KEY,
                from_member_id INT NOT NULL,
                to_member_id INT NOT NULL,
                wallet_type VARCHAR(40) NOT NULL DEFAULT 'topup',
                amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                note VARCHAR(255) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_p2p_from (from_member_id),
                KEY idx_p2p_to (to_member_id),
                KEY idx_p2p_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        // ignore
    }

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS member_wallet_balances (
                member_id INT NOT NULL,
                wallet_key VARCHAR(40) NOT NULL,
                balance DECIMAL(18,2) NOT NULL DEFAULT 0,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (member_id, wallet_key),
                KEY idx_mwb_wallet (wallet_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        // ignore
    }

    wallet_schema_widen_varchar($pdo, 'wallet_ledger', 'wallet_type');
    wallet_schema_widen_varchar($pdo, 'wallet_transfers', 'from_wallet');
    wallet_schema_widen_varchar($pdo, 'wallet_transfers', 'to_wallet');
    wallet_schema_widen_varchar($pdo, 'wallet_p2p', 'wallet_type', 'topup');

    foreach ([
        'charge' => (function_exists('app_money_sql_type') ? app_money_sql_type() : 'DECIMAL(18,2)') . ' NOT NULL DEFAULT 0 AFTER amount',
        'status' => "ENUM('success','reversed') NOT NULL DEFAULT 'success' AFTER note",
        'reversed_at' => 'DATETIME NULL AFTER status',
        'reversed_by' => 'INT NULL AFTER reversed_at',
        'reverse_note' => 'VARCHAR(255) NULL AFTER reversed_by',
    ] as $col => $def) {
        try {
            $chk = $pdo->query('SHOW COLUMNS FROM wallet_p2p LIKE ' . $pdo->quote($col));
            if ($chk && !$chk->fetch()) {
                $pdo->exec("ALTER TABLE wallet_p2p ADD COLUMN {$col} {$def}");
            }
        } catch (Throwable $e) {
            // ignore
        }
    }

    if (function_exists('app_ensure_wide_money_columns')) {
        app_ensure_wide_money_columns($pdo);
    }

    $done = true;
}

function wallet_column(string $type): ?string
{
    $types = wallet_types();
    $col = $types[$type]['column'] ?? null;
    return $col !== null && $col !== '' ? (string) $col : null;
}

function wallet_label(string $type): string
{
    $types = wallet_types();
    return $types[$type]['label'] ?? ucfirst($type);
}

function wallet_short(string $type): string
{
    $types = wallet_types();
    return $types[$type]['short'] ?? ucfirst($type);
}

function wallet_get_balances(PDO $pdo, int $memberId): array
{
    wallet_ensure_schema($pdo);
    $stmt = $pdo->prepare('SELECT wallet_balance, topup_wallet_balance, shopping_wallet_balance FROM members WHERE id = ? LIMIT 1');
    $stmt->execute([$memberId]);
    $row = $stmt->fetch() ?: [];
    $out = [
        'income' => (float) ($row['wallet_balance'] ?? 0),
        'topup' => (float) ($row['topup_wallet_balance'] ?? 0),
        'shopping' => (float) ($row['shopping_wallet_balance'] ?? 0),
    ];
    try {
        $c = $pdo->prepare('SELECT wallet_key, balance FROM member_wallet_balances WHERE member_id = ?');
        $c->execute([$memberId]);
        while ($r = $c->fetch(PDO::FETCH_ASSOC)) {
            $k = (string) ($r['wallet_key'] ?? '');
            if ($k !== '' && !wallet_is_core($k)) {
                $out[$k] = (float) ($r['balance'] ?? 0);
            }
        }
    } catch (Throwable $e) {
        // table may not exist yet on first boot
    }
    foreach (wallet_custom_list() as $cw) {
        if (!array_key_exists($cw['key'], $out)) {
            $out[$cw['key']] = 0.0;
        }
    }
    return $out;
}

function wallet_balance(PDO $pdo, int $memberId, string $type): float
{
    $all = wallet_get_balances($pdo, $memberId);
    return (float) ($all[$type] ?? 0);
}

/** Sum of a wallet across all members (core column or custom table). */
function wallet_sum_all(PDO $pdo, string $type): float
{
    wallet_ensure_schema($pdo);
    $col = wallet_column($type);
    if ($col) {
        try {
            return (float) $pdo->query('SELECT COALESCE(SUM(`' . str_replace('`', '``', $col) . '`),0) FROM members')->fetchColumn();
        } catch (Throwable $e) {
            return 0.0;
        }
    }
    try {
        $stmt = $pdo->prepare('
            SELECT COALESCE(SUM(b.balance),0)
            FROM member_wallet_balances b
            INNER JOIN members m ON m.id = b.member_id
            WHERE b.wallet_key = ?
        ');
        $stmt->execute([$type]);
        return (float) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0.0;
    }
}

/**
 * Credit a wallet and write ledger row. Caller may wrap in transaction.
 * @return array{ok:bool,error:?string,balance:float,ledger_id:?int}
 */
function wallet_credit(PDO $pdo, int $memberId, string $type, float $amount, string $refType = 'manual', ?int $refId = null, ?string $note = null, ?int $createdBy = null, bool $countAsEarning = true): array
{
    wallet_ensure_schema($pdo);
    if (!isset(wallet_types()[$type])) {
        return ['ok' => false, 'error' => 'Invalid wallet type.', 'balance' => 0, 'ledger_id' => null];
    }
    $col = wallet_column($type);
    $amount = round($amount, 2);
    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'Amount must be greater than zero.', 'balance' => wallet_balance($pdo, $memberId, $type), 'ledger_id' => null];
    }

    try {
        if ($col) {
            $pdo->prepare("UPDATE members SET {$col} = {$col} + ? WHERE id = ?")->execute([$amount, $memberId]);
            if ($type === 'income' && $countAsEarning) {
                try {
                    $pdo->prepare('UPDATE members SET total_earnings = total_earnings + ? WHERE id = ?')->execute([$amount, $memberId]);
                } catch (Throwable $e) {
                    // ignore if column missing
                }
            }
        } else {
            $pdo->prepare('
                INSERT INTO member_wallet_balances (member_id, wallet_key, balance)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE balance = balance + VALUES(balance)
            ')->execute([$memberId, $type, $amount]);
            if ($countAsEarning && $refType === 'commission' && function_exists('sniper_plan_trade_wallet') && $type === sniper_plan_trade_wallet()) {
                try {
                    $pdo->prepare('UPDATE members SET total_earnings = total_earnings + ? WHERE id = ?')->execute([$amount, $memberId]);
                } catch (Throwable $e) {
                    // ignore if column missing
                }
            }
        }
        $bal = wallet_balance($pdo, $memberId, $type);
        $pdo->prepare('INSERT INTO wallet_ledger (member_id, wallet_type, direction, amount, balance_after, ref_type, ref_id, note, created_by) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([$memberId, $type, 'credit', $amount, $bal, $refType, $refId, $note, $createdBy]);
        $ledgerId = (int) $pdo->lastInsertId();
        return ['ok' => true, 'error' => null, 'balance' => $bal, 'ledger_id' => $ledgerId];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Could not credit wallet.', 'balance' => wallet_balance($pdo, $memberId, $type), 'ledger_id' => null];
    }
}

/**
 * Debit a wallet and write ledger row.
 * @return array{ok:bool,error:?string,balance:float,ledger_id:?int}
 */
function wallet_debit(PDO $pdo, int $memberId, string $type, float $amount, string $refType = 'manual', ?int $refId = null, ?string $note = null, ?int $createdBy = null): array
{
    wallet_ensure_schema($pdo);
    if (!isset(wallet_types()[$type])) {
        return ['ok' => false, 'error' => 'Invalid wallet type.', 'balance' => 0, 'ledger_id' => null];
    }
    $col = wallet_column($type);
    $amount = round($amount, 2);
    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'Amount must be greater than zero.', 'balance' => wallet_balance($pdo, $memberId, $type), 'ledger_id' => null];
    }

    $bal = wallet_balance($pdo, $memberId, $type);
    if ($bal + 0.00001 < $amount) {
        return ['ok' => false, 'error' => 'Insufficient ' . wallet_label($type) . ' balance.', 'balance' => $bal, 'ledger_id' => null];
    }

    try {
        if ($col) {
            $stmt = $pdo->prepare("UPDATE members SET {$col} = {$col} - ? WHERE id = ? AND {$col} >= ?");
            $stmt->execute([$amount, $memberId, $amount]);
            if ($stmt->rowCount() < 1) {
                return ['ok' => false, 'error' => 'Insufficient ' . wallet_label($type) . ' balance.', 'balance' => wallet_balance($pdo, $memberId, $type), 'ledger_id' => null];
            }
        } else {
            $stmt = $pdo->prepare('UPDATE member_wallet_balances SET balance = balance - ? WHERE member_id = ? AND wallet_key = ? AND balance >= ?');
            $stmt->execute([$amount, $memberId, $type, $amount]);
            if ($stmt->rowCount() < 1) {
                return ['ok' => false, 'error' => 'Insufficient ' . wallet_label($type) . ' balance.', 'balance' => wallet_balance($pdo, $memberId, $type), 'ledger_id' => null];
            }
        }
        $newBal = wallet_balance($pdo, $memberId, $type);
        $pdo->prepare('INSERT INTO wallet_ledger (member_id, wallet_type, direction, amount, balance_after, ref_type, ref_id, note, created_by) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([$memberId, $type, 'debit', $amount, $newBal, $refType, $refId, $note, $createdBy]);
        $ledgerId = (int) $pdo->lastInsertId();
        return ['ok' => true, 'error' => null, 'balance' => $newBal, 'ledger_id' => $ledgerId];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Could not debit wallet.', 'balance' => wallet_balance($pdo, $memberId, $type), 'ledger_id' => null];
    }
}

/** @return array<string, list<string>> */
function wallet_transfer_allowed_map(): array
{
    $customKeys = [];
    foreach (wallet_custom_list() as $row) {
        if (($row['enabled'] ?? '0') === '1') {
            $customKeys[] = $row['key'];
        }
    }
    $map = [
        'income' => array_values(array_unique(array_merge(['topup', 'shopping'], $customKeys))),
        'topup' => array_values(array_unique(array_merge(['shopping'], $customKeys))),
        'shopping' => [],
    ];
    foreach ($customKeys as $ck) {
        $map[$ck] = ['shopping'];
    }
    $sniperFile = __DIR__ . '/sniper_plan.php';
    if (!function_exists('sniper_plan_enabled') && is_file($sniperFile)) {
        require_once $sniperFile;
    }
    if (function_exists('sniper_plan_enabled') && sniper_plan_enabled()) {
        // Income can move to Topup for invest. Topup cannot move out.
        $map['income'] = wallet_enabled('topup') ? ['topup'] : [];
        $map['topup'] = [];
        $map['shopping'] = [];
        foreach ($customKeys as $ck) {
            $map[$ck] = [];
        }
    }
    return $map;
}

/**
 * Transfer between own wallets.
 * Core: income → topup/shopping/custom, topup → shopping/custom, custom → shopping.
 * Sniper: income → topup only; topup cannot transfer out.
 * @return array{ok:bool,error:?string,transfer_id:?int}
 */
function wallet_transfer(PDO $pdo, int $memberId, string $from, string $to, float $amount, ?string $note = null): array
{
    wallet_ensure_schema($pdo);
    $amount = round($amount, 2);
    $allowed = wallet_transfer_allowed_map();
    if ($from === $to) {
        return ['ok' => false, 'error' => 'Select two different wallets.', 'transfer_id' => null];
    }
    if (!wallet_enabled($from) || !wallet_enabled($to)) {
        return ['ok' => false, 'error' => 'One of the selected wallets is disabled.', 'transfer_id' => null];
    }
    if (!isset($allowed[$from]) || !in_array($to, $allowed[$from], true)) {
        return ['ok' => false, 'error' => 'This wallet transfer direction is not allowed.', 'transfer_id' => null];
    }
    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'Enter a valid transfer amount.', 'transfer_id' => null];
    }

    try {
        $pdo->beginTransaction();
        $locked = wallet_lock_members($pdo, [$memberId]);
        if ($from === 'income' && isset($locked[$memberId])) {
            $available = wallet_income_available($pdo, $locked[$memberId]);
            if ($available + 0.00001 < $amount) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Only ' . wallet_money_text($available) . ' of Income Wallet is free to transfer (rest is held for pending withdrawals).', 'transfer_id' => null];
            }
        }
        $debit = wallet_debit($pdo, $memberId, $from, $amount, 'transfer_out', null, $note ?: ('Transfer to ' . wallet_label($to)));
        if (!$debit['ok']) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => $debit['error'], 'transfer_id' => null];
        }
        $credit = wallet_credit($pdo, $memberId, $to, $amount, 'transfer_in', null, $note ?: ('Transfer from ' . wallet_label($from)));
        if (!$credit['ok']) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => $credit['error'], 'transfer_id' => null];
        }
        $pdo->prepare('INSERT INTO wallet_transfers (member_id, from_wallet, to_wallet, amount, note, status) VALUES (?,?,?,?,?,\'success\')')
            ->execute([$memberId, $from, $to, $amount, $note]);
        $tid = (int) $pdo->lastInsertId();
        // Link ledger refs
        if (!empty($debit['ledger_id'])) {
            $pdo->prepare("UPDATE wallet_ledger SET ref_id = ? WHERE id = ?")->execute([$tid, $debit['ledger_id']]);
        }
        if (!empty($credit['ledger_id'])) {
            $pdo->prepare("UPDATE wallet_ledger SET ref_id = ? WHERE id = ?")->execute([$tid, $credit['ledger_id']]);
        }
        $pdo->commit();
        return ['ok' => true, 'error' => null, 'transfer_id' => $tid];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Transfer failed. Please try again.', 'transfer_id' => null];
    }
}

/** Member wallet screens hide reversed Direct income credits and their reversal debits. */
function wallet_member_ledger_visible_sql(): string
{
    return "NOT (
        COALESCE(ref_type, '') = 'direct_reverse'
        OR (
            COALESCE(ref_type, '') = 'commission'
            AND ref_id IS NOT NULL
            AND EXISTS (
                SELECT 1 FROM commissions c_rev
                WHERE c_rev.id = wallet_ledger.ref_id
                  AND c_rev.member_id = wallet_ledger.member_id
                  AND c_rev.status = 'cancelled'
                  AND c_rev.type = 'referral'
                  AND c_rev.description LIKE 'Direct income day %'
            )
        )
    )";
}

/**
 * @return list<array>
 */
function wallet_ledger_rows(PDO $pdo, int $memberId, ?string $type = null, int $limit = 50, int $offset = 0): array
{
    wallet_ensure_schema($pdo);
    $sql = 'SELECT * FROM wallet_ledger WHERE member_id = ? AND ' . wallet_member_ledger_visible_sql();
    $params = [$memberId];
    if ($type && isset(wallet_types()[$type])) {
        $sql .= ' AND wallet_type = ?';
        $params[] = $type;
    }
    $sql .= ' ORDER BY id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll() ?: [];
}

function wallet_ledger_count(PDO $pdo, int $memberId, ?string $type = null): int
{
    wallet_ensure_schema($pdo);
    $sql = 'SELECT COUNT(*) FROM wallet_ledger WHERE member_id = ? AND ' . wallet_member_ledger_visible_sql();
    $params = [$memberId];
    if ($type && isset(wallet_types()[$type])) {
        $sql .= ' AND wallet_type = ?';
        $params[] = $type;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

/**
 * @return list<array>
 */
function wallet_transfer_rows(PDO $pdo, int $memberId, int $limit = 20): array
{
    wallet_ensure_schema($pdo);
    $stmt = $pdo->prepare('SELECT * FROM wallet_transfers WHERE member_id = ? ORDER BY id DESC LIMIT ' . (int) $limit);
    $stmt->execute([$memberId]);
    return $stmt->fetchAll() ?: [];
}

/** Wallets a member may send to another member (same wallet type is credited to the receiver). */
function wallet_p2p_source_types(): array
{
    $out = [];
    if (wallet_enabled('income')) {
        $out[] = 'income';
    }
    $sniperFile = __DIR__ . '/sniper_plan.php';
    if (!function_exists('sniper_plan_enabled') && is_file($sniperFile)) {
        require_once $sniperFile;
    }
    $sniperOn = function_exists('sniper_plan_enabled') && sniper_plan_enabled();
    if (!$sniperOn && wallet_enabled('topup')) {
        $out[] = 'topup';
    }
    return $out;
}

/**
 * Resolve a P2P receiver by Member ID or username.
 * @return array{ok:bool,error:?string,member:?array}
 */
function wallet_p2p_find_receiver(PDO $pdo, int $fromMemberId, string $toCode): array
{
    $toCode = trim($toCode);
    if ($toCode === '') {
        return ['ok' => false, 'error' => 'Enter the receiver Member ID.', 'member' => null];
    }
    $stmt = $pdo->prepare('SELECT id, member_id, full_name, status FROM members WHERE member_id = ? OR username = ? LIMIT 1');
    $stmt->execute([$toCode, $toCode]);
    $to = $stmt->fetch();
    if (!$to) {
        return ['ok' => false, 'error' => 'Member not found.', 'member' => null];
    }
    if ((int) $to['id'] === $fromMemberId) {
        return ['ok' => false, 'error' => 'You cannot transfer to your own ID.', 'member' => null];
    }
    if (($to['status'] ?? '') === 'blocked') {
        return ['ok' => false, 'error' => 'This member is blocked.', 'member' => null];
    }
    return ['ok' => true, 'error' => null, 'member' => $to];
}

/**
 * Send wallet balance to another member's same wallet.
 * @return array{ok:bool,error:?string,transfer_id:?int}
 */
function wallet_p2p_send(PDO $pdo, int $fromMemberId, string $toCode, string $walletType, float $amount, ?string $note = null): array
{
    wallet_ensure_schema($pdo);
    $amount = round($amount, 2);
    if (!in_array($walletType, wallet_p2p_source_types(), true)) {
        return ['ok' => false, 'error' => 'Select a valid wallet.', 'transfer_id' => null];
    }
    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'Enter a valid amount.', 'transfer_id' => null];
    }

    $lookup = wallet_p2p_find_receiver($pdo, $fromMemberId, $toCode);
    if (!$lookup['ok']) {
        return ['ok' => false, 'error' => $lookup['error'], 'transfer_id' => null];
    }
    $to = $lookup['member'];

    $toId = (int) $to['id'];

    $minAmt = p2p_min_amount();
    if ($minAmt > 0 && $amount + 0.00001 < $minAmt) {
        return ['ok' => false, 'error' => 'Minimum P2P transfer is ' . wallet_money_text($minAmt) . '.', 'transfer_id' => null];
    }
    $maxAmt = p2p_max_amount();
    if ($maxAmt > 0 && $amount > $maxAmt + 0.00001) {
        return ['ok' => false, 'error' => 'Maximum P2P transfer is ' . wallet_money_text($maxAmt) . ' per transaction.', 'transfer_id' => null];
    }
    $charge = p2p_charge_for($amount);
    $total = round($amount + $charge, 2);
    $note = trim((string) $note);

    $fail = static function (string $error) use ($pdo): array {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => $error, 'transfer_id' => null];
    };

    try {
        $pdo->beginTransaction();
        $locked = wallet_lock_members($pdo, [$fromMemberId, $toId]);
        $from = $locked[$fromMemberId] ?? null;
        if (!$from || !isset($locked[$toId])) {
            return $fail('Member not found.');
        }
        if (($from['status'] ?? '') === 'blocked') {
            return $fail('Your account is blocked.');
        }
        if (p2p_require_active() && ($from['status'] ?? '') !== 'active') {
            return $fail('Only active members can send P2P transfers. Activate your ID first.');
        }
        if (($locked[$toId]['status'] ?? '') === 'blocked') {
            return $fail('This member is blocked.');
        }

        $daily = p2p_daily_limit();
        if ($daily > 0) {
            $sentToday = p2p_sent_today($pdo, $fromMemberId);
            if ($sentToday + $amount > $daily + 0.00001) {
                return $fail('Daily P2P limit is ' . wallet_money_text($daily) . '. You can send ' . wallet_money_text(max(0, $daily - $sentToday)) . ' more today.');
            }
        }

        if ($walletType === 'income') {
            $available = wallet_income_available($pdo, $from);
            if ($available + 0.00001 < $total) {
                return $fail('Only ' . wallet_money_text($available) . ' of Income Wallet is free to send'
                    . ($charge > 0 ? ' (amount + ' . wallet_money_text($charge) . ' charge needed)' : '')
                    . '. The rest is held for pending withdrawals.');
            }
        }

        $outNote = 'P2P to ' . $to['member_id'] . ($note !== '' ? ' — ' . $note : '');
        $inNote = 'P2P from ' . $from['member_id'] . ($note !== '' ? ' — ' . $note : '');

        $debit = wallet_debit($pdo, $fromMemberId, $walletType, $amount, 'p2p_out', null, $outNote);
        if (!$debit['ok']) {
            return $fail($debit['error'] ?: 'Insufficient balance.');
        }
        $chargeLedger = null;
        if ($charge > 0) {
            $chg = wallet_debit($pdo, $fromMemberId, $walletType, $charge, 'p2p_charge', null, 'P2P charge for ' . $to['member_id']);
            if (!$chg['ok']) {
                return $fail('Not enough balance for the transfer charge of ' . wallet_money_text($charge) . '.');
            }
            $chargeLedger = $chg['ledger_id'] ?? null;
        }
        $credit = wallet_credit($pdo, $toId, $walletType, $amount, 'p2p_in', null, $inNote, null, false);
        if (!$credit['ok']) {
            return $fail($credit['error'] ?: 'Could not credit the receiver.');
        }
        $pdo->prepare('INSERT INTO wallet_p2p (from_member_id, to_member_id, wallet_type, amount, charge, note) VALUES (?,?,?,?,?,?)')
            ->execute([$fromMemberId, $toId, $walletType, $amount, $charge, $note !== '' ? $note : null]);
        $tid = (int) $pdo->lastInsertId();
        foreach ([$debit['ledger_id'] ?? null, $chargeLedger, $credit['ledger_id'] ?? null] as $lid) {
            if (!empty($lid)) {
                $pdo->prepare('UPDATE wallet_ledger SET ref_id = ? WHERE id = ?')->execute([$tid, $lid]);
            }
        }
        $pdo->commit();
        return ['ok' => true, 'error' => null, 'transfer_id' => $tid, 'to_code' => (string) $to['member_id'], 'charge' => $charge];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Transfer failed. Please try again.', 'transfer_id' => null];
    }
}

/** @return list<array> */
function wallet_p2p_rows(PDO $pdo, int $memberId, int $limit = 30): array
{
    wallet_ensure_schema($pdo);
    $stmt = $pdo->prepare('
        SELECT p.*, fm.member_id AS from_code, fm.full_name AS from_name, tm.member_id AS to_code, tm.full_name AS to_name
        FROM wallet_p2p p
        INNER JOIN members fm ON fm.id = p.from_member_id
        INNER JOIN members tm ON tm.id = p.to_member_id
        WHERE p.from_member_id = ? OR p.to_member_id = ?
        ORDER BY p.id DESC
        LIMIT ' . (int) $limit . '
    ');
    $stmt->execute([$memberId, $memberId]);
    return $stmt->fetchAll() ?: [];
}

/**
 * Lock member rows (in id order to avoid deadlocks). Must be called inside a transaction.
 * @param list<int> $ids
 * @return array<int, array>
 */
function wallet_lock_members(PDO $pdo, array $ids): array
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    sort($ids);
    if (!$ids) {
        return [];
    }
    $stmt = $pdo->prepare('SELECT * FROM members WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id FOR UPDATE');
    $stmt->execute($ids);
    $out = [];
    foreach ($stmt->fetchAll() ?: [] as $row) {
        $out[(int) $row['id']] = $row;
    }
    return $out;
}

/** Plain-text money for messages that get HTML-escaped later. */
function wallet_money_text(float $amount): string
{
    return html_entity_decode(strip_tags(currency($amount)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function p2p_min_amount(): float
{
    return max(0.0, (float) setting('p2p_min_amount', '1'));
}

function p2p_max_amount(): float
{
    return max(0.0, (float) setting('p2p_max_amount', '0'));
}

function p2p_daily_limit(): float
{
    return max(0.0, (float) setting('p2p_daily_limit', '0'));
}

function p2p_charge_percent(): float
{
    return min(100.0, max(0.0, (float) setting('p2p_charge_percent', '0')));
}

function p2p_require_active(): bool
{
    return setting('p2p_require_active', '0') === '1';
}

function p2p_charge_for(float $amount): float
{
    return round($amount * p2p_charge_percent() / 100, 2);
}

function p2p_sent_today(PDO $pdo, int $memberId): float
{
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM wallet_p2p WHERE from_member_id = ? AND status = 'success' AND created_at >= CURDATE()");
    $stmt->execute([$memberId]);
    return (float) $stmt->fetchColumn();
}

/** "Rahul Kumar" → "Ra*** Ku***" so Member ID lookups do not expose full names. */
function wallet_p2p_mask_name(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $out = [];
    foreach ($parts as $p) {
        if ($p === '') {
            continue;
        }
        $out[] = mb_substr($p, 0, 2, 'UTF-8') . str_repeat('*', max(1, min(4, mb_strlen($p, 'UTF-8') - 2)));
    }
    return $out ? implode(' ', $out) : '***';
}

/**
 * Admin reversal: take the amount back from the receiver and refund amount + charge to the sender.
 * @return array{ok:bool,error:?string}
 */
function wallet_p2p_reverse(PDO $pdo, int $transferId, int $adminId, string $reason = ''): array
{
    wallet_ensure_schema($pdo);
    $fail = static function (string $error) use ($pdo): array {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => $error];
    };

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT * FROM wallet_p2p WHERE id = ? FOR UPDATE');
        $stmt->execute([$transferId]);
        $row = $stmt->fetch();
        if (!$row) {
            return $fail('Transfer not found.');
        }
        if (($row['status'] ?? 'success') !== 'success') {
            return $fail('This transfer is already reversed.');
        }
        $fromId = (int) $row['from_member_id'];
        $toId = (int) $row['to_member_id'];
        $type = (string) $row['wallet_type'];
        $amount = (float) $row['amount'];
        $refund = round($amount + (float) ($row['charge'] ?? 0), 2);
        $locked = wallet_lock_members($pdo, [$fromId, $toId]);
        if (!isset($locked[$fromId], $locked[$toId])) {
            return $fail('Sender or receiver no longer exists.');
        }
        $reason = trim($reason);
        $noteTail = 'P2P #' . $transferId . ' reversed by admin' . ($reason !== '' ? ' — ' . $reason : '');

        $debit = wallet_debit($pdo, $toId, $type, $amount, 'p2p_reversal', $transferId, $noteTail, $adminId);
        if (!$debit['ok']) {
            return $fail('Receiver ' . $locked[$toId]['member_id'] . ' does not have ' . wallet_money_text($amount) . ' in ' . wallet_label($type) . ' to take back.');
        }
        $credit = wallet_credit($pdo, $fromId, $type, $refund, 'p2p_reversal', $transferId, $noteTail, $adminId, false);
        if (!$credit['ok']) {
            return $fail('Could not refund the sender.');
        }
        $pdo->prepare("UPDATE wallet_p2p SET status = 'reversed', reversed_at = NOW(), reversed_by = ?, reverse_note = ? WHERE id = ?")
            ->execute([$adminId ?: null, $reason !== '' ? $reason : null, $transferId]);
        $pdo->commit();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        return $fail('Reversal failed. Please try again.');
    }
}

function wallet_ref_label(string $refType): string
{
    return match ($refType) {
        'commission' => 'Commission',
        'direct_reverse' => 'Direct Income Reversal',
        'withdrawal' => 'Withdrawal',
        'transfer_in' => 'Transfer In',
        'transfer_out' => 'Transfer Out',
        'p2p_out' => 'P2P Sent',
        'p2p_in' => 'P2P Received',
        'p2p_charge' => 'P2P Charge',
        'p2p_reversal' => 'P2P Reversal',
        'admin_credit' => 'Admin Credit',
        'admin_debit' => 'Admin Debit',
        'admin_shift_in' => 'Moved to Topup',
        'admin_shift_out' => 'Moved from Income',
        'trade_merge_out' => 'Moved to Income',
        'trade_merge_in' => 'Daily ROI moved in',
        'trade_split_out' => 'Moved to Daily ROI Wallet',
        'trade_split_in' => 'Daily ROI moved in',
        'activation' => 'Activation',
        'activation_refund' => 'Activation Refund',
        'topup_request' => 'Topup Request',
        'shopping' => 'Shopping',
        'product_order' => 'Product Order',
        'manual' => 'Manual',
        default => ucwords(str_replace('_', ' ', $refType)),
    };
}

/**
 * Available income for withdrawal (income wallet − pending withdrawal requests).
 */
function wallet_income_available(PDO $pdo, array $user): float
{
    require_once __DIR__ . '/withdrawal.php';
    return wd_available_balance($pdo, $user);
}

/**
 * Inactive members activating via product purchase must fund Shopping Wallet first.
 * @return string|null Relative redirect (topup / transfer), or null when shop is allowed.
 */
function product_shop_activation_fund_redirect(PDO $pdo, array $member): ?string
{
    if (!function_exists('feature_enabled') || !feature_enabled('feature_product_activates_package')) {
        return null;
    }
    if (!empty($member['package_id'])) {
        return null;
    }
    if (function_exists('feature_module_allowed') && !feature_module_allowed('wallet_topup')) {
        return null;
    }
    $uid = (int) ($member['id'] ?? 0);
    if ($uid < 1) {
        return null;
    }
    wallet_ensure_schema($pdo);
    if (wallet_balance($pdo, $uid, 'shopping') > 0) {
        return null;
    }
    if (wallet_balance($pdo, $uid, 'topup') > 0) {
        return 'wallet-transfer.php?from=topup&to=shopping&next=shop';
    }
    return 'wallet-topup.php?next=shop&add=1';
}

/** Preferred CTA for “activate via shop”: add money → transfer → shop. */
function product_shop_activation_cta_href(PDO $pdo, array $member): string
{
    return product_shop_activation_fund_redirect($pdo, $member) ?? 'purchase-product.php';
}

/**
 * Enforce fund gate on shop pages. Redirects and exits when blocked.
 */
function product_shop_activation_require_funds(PDO $pdo, array $member): void
{
    $to = product_shop_activation_fund_redirect($pdo, $member);
    if ($to === null) {
        return;
    }
    if (str_contains($to, 'wallet-transfer.php')) {
        flash('error', 'Transfer Topup → Shopping Wallet first, then buy a product to activate.');
    } else {
        flash('error', 'Add money first. After approval, transfer to Shopping Wallet and buy a product to activate.');
    }
    header('Location: ' . $to);
    exit;
}
