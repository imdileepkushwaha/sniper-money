<?php
/**
 * Super Admin Ops Center helpers:
 * maintenance, announcements, registration gate, admin limits, auto backup, health.
 */

/** @return array<string,string> */
function ops_defaults(): array
{
    return [
        'maintenance_mode' => 'off',
        'maintenance_message' => 'Portal is under maintenance. Please try again later.',
        'registration_open' => '1',
        'registration_closed_message' => 'New registrations are temporarily closed.',
        'global_announce_enabled' => '0',
        'global_announce_text' => '',
        'global_announce_tone' => 'info', // info | warn | danger
        'max_sub_admins' => '0', // 0 = unlimited
        'ops_backup_enabled' => '0',
        'ops_backup_time' => '23:58',
        'ops_backup_timezone' => 'Asia/Kolkata',
        'ops_backup_keep' => '14',
        'ops_backup_cron_token' => '',
        'ops_backup_last_slot' => '',
        'ops_backup_last_run_at' => '',
        'ops_backup_last_message' => '',
        'ops_backup_last_file' => '',
        'app_timezone' => 'Asia/Kolkata',
    ];
}

function ops_ensure_defaults(PDO $pdo): void
{
    if (!function_exists('feature_save')) {
        return;
    }
    foreach (ops_defaults() as $key => $val) {
        try {
            $stmt = $pdo->prepare('SELECT 1 FROM settings WHERE setting_key = ? LIMIT 1');
            $stmt->execute([$key]);
            if (!$stmt->fetchColumn()) {
                feature_save($pdo, $key, $val);
            }
        } catch (Throwable $e) {
            // settings may not exist yet
        }
    }
}

function ops_maintenance_message(): string
{
    $msg = trim(setting('maintenance_message', ''));
    return $msg !== '' ? $msg : 'Portal is under maintenance. Please try again later.';
}

function ops_registration_open(): bool
{
    return setting('registration_open', '1') === '1';
}

function ops_registration_closed_message(): string
{
    $msg = trim(setting('registration_closed_message', ''));
    return $msg !== '' ? $msg : 'New registrations are temporarily closed.';
}

function ops_max_sub_admins(): int
{
    return max(0, (int) setting('max_sub_admins', '0'));
}

function ops_sub_admin_count(PDO $pdo): int
{
    try {
        return (int) $pdo->query("SELECT COUNT(*) FROM admins WHERE role = 'sub'")->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

function ops_can_create_sub_admin(PDO $pdo): bool
{
    $max = ops_max_sub_admins();
    if ($max <= 0) {
        return true;
    }
    return ops_sub_admin_count($pdo) < $max;
}

/** @return array{enabled:bool,text:string,tone:string}|null */
function ops_announcement(): ?array
{
    if (setting('global_announce_enabled', '0') !== '1') {
        return null;
    }
    $text = trim(setting('global_announce_text', ''));
    if ($text === '') {
        return null;
    }
    $tone = setting('global_announce_tone', 'info');
    if (!in_array($tone, ['info', 'warn', 'danger'], true)) {
        $tone = 'info';
    }
    return ['enabled' => true, 'text' => $text, 'tone' => $tone];
}

function ops_announce_render(): void
{
    $a = ops_announcement();
    if (!$a) {
        return;
    }
    $tone = e($a['tone']);
    echo '<div class="ops-announce ops-announce-' . $tone . '" role="status">'
        . '<strong>Notice</strong><span>' . e($a['text']) . '</span>'
        . '</div>';
}

function ops_backup_dir(): string
{
    $dir = (defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__)) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups';
    return $dir;
}

function ops_backup_ensure_dir(): bool
{
    $dir = ops_backup_dir();
    if (!is_dir($dir)) {
        if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }
    }
    $deny = $dir . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($deny)) {
        @file_put_contents($deny, "Require all denied\nDeny from all\n");
    }
    $index = $dir . DIRECTORY_SEPARATOR . 'index.html';
    if (!is_file($index)) {
        @file_put_contents($index, '');
    }
    return is_dir($dir) && is_writable($dir);
}

/** @return array<string,mixed> */
function ops_backup_config(): array
{
    $time = trim(setting('ops_backup_time', '23:58'));
    if (!preg_match('/^\d{1,2}:\d{2}$/', $time)) {
        $time = '23:58';
    }
    if (strlen($time) === 4) {
        $time = '0' . $time;
    }
    return [
        'enabled' => setting('ops_backup_enabled', '0') === '1',
        'time' => $time,
        'timezone' => setting('ops_backup_timezone', '') ?: (function_exists('app_timezone') ? app_timezone() : 'Asia/Kolkata'),
        'keep' => max(1, min(90, (int) setting('ops_backup_keep', '14'))),
        'cron_token' => setting('ops_backup_cron_token', ''),
        'last_slot' => setting('ops_backup_last_slot', ''),
        'last_run_at' => setting('ops_backup_last_run_at', ''),
        'last_message' => setting('ops_backup_last_message', ''),
        'last_file' => setting('ops_backup_last_file', ''),
    ];
}

function ops_backup_ensure_token(PDO $pdo, bool $regenerate = false): string
{
    $token = setting('ops_backup_cron_token', '');
    if ($regenerate || $token === '') {
        $token = bin2hex(random_bytes(24));
        feature_save($pdo, 'ops_backup_cron_token', $token);
        clear_setting_cache('ops_backup_cron_token');
    }
    return $token;
}

function ops_backup_timezone(?array $cfg = null): DateTimeZone
{
    $cfg = $cfg ?? ops_backup_config();
    try {
        return new DateTimeZone((string) $cfg['timezone']);
    } catch (Throwable $e) {
        return new DateTimeZone('Asia/Kolkata');
    }
}

function ops_backup_now(?array $cfg = null): DateTimeImmutable
{
    return new DateTimeImmutable('now', ops_backup_timezone($cfg));
}

/** @return array{0:int,1:int} */
function ops_backup_parse_time(string $time): array
{
    if (!preg_match('/^(\d{1,2}):(\d{2})$/', $time, $m)) {
        return [23, 58];
    }
    return [max(0, min(23, (int) $m[1])), max(0, min(59, (int) $m[2]))];
}

function ops_backup_due_slot(?DateTimeImmutable $now = null, ?array $cfg = null): ?string
{
    $cfg = $cfg ?? ops_backup_config();
    if (empty($cfg['enabled'])) {
        return null;
    }
    $now = $now ?? ops_backup_now($cfg);
    [$h, $min] = ops_backup_parse_time((string) $cfg['time']);
    $slotDay = $now->setTime($h, $min, 0);
    if ($now < $slotDay) {
        $slotDay = $slotDay->modify('-1 day');
    }
    return $slotDay->format('Y-m-d');
}

function ops_backup_next_run(?array $cfg = null): ?DateTimeImmutable
{
    $cfg = $cfg ?? ops_backup_config();
    if (empty($cfg['enabled'])) {
        return null;
    }
    $now = ops_backup_now($cfg);
    [$h, $min] = ops_backup_parse_time((string) $cfg['time']);
    $next = $now->setTime($h, $min, 0);
    if ($next <= $now) {
        $next = $next->modify('+1 day');
    }
    return $next;
}

function ops_backup_prune(int $keep): void
{
    $dir = ops_backup_dir();
    if (!is_dir($dir)) {
        return;
    }
    $files = glob($dir . DIRECTORY_SEPARATOR . '*.sql') ?: [];
    usort($files, static function ($a, $b) {
        return (@filemtime($b) ?: 0) <=> (@filemtime($a) ?: 0);
    });
    foreach (array_slice($files, max(0, $keep)) as $old) {
        @unlink($old);
    }
}

/** @return list<array{name:string,path:string,bytes:int,mtime:int}> */
function ops_backup_list(): array
{
    $dir = ops_backup_dir();
    if (!is_dir($dir)) {
        return [];
    }
    $out = [];
    foreach (glob($dir . DIRECTORY_SEPARATOR . '*.sql') ?: [] as $path) {
        $out[] = [
            'name' => basename($path),
            'path' => $path,
            'bytes' => (int) (@filesize($path) ?: 0),
            'mtime' => (int) (@filemtime($path) ?: 0),
        ];
    }
    usort($out, static fn ($a, $b) => $b['mtime'] <=> $a['mtime']);
    return $out;
}

/**
 * @return array{ok:bool,skipped:bool,slot:string,message:string,file?:string}
 */
function ops_backup_run_auto(PDO $pdo, bool $force = false): array
{
    ops_ensure_defaults($pdo);
    $cfg = ops_backup_config();
    $slot = ops_backup_due_slot(null, $cfg) ?? ops_backup_now($cfg)->format('Y-m-d');

    if (!$force && empty($cfg['enabled'])) {
        return ['ok' => true, 'skipped' => true, 'slot' => $slot, 'message' => 'Auto backup disabled.'];
    }
    if (!$force && ($cfg['last_slot'] ?? '') === $slot) {
        return ['ok' => true, 'skipped' => true, 'slot' => $slot, 'message' => 'Already ran for slot ' . $slot];
    }
    if (!ops_backup_ensure_dir()) {
        $msg = 'Backup folder not writable.';
        feature_save($pdo, 'ops_backup_last_message', $msg);
        feature_save($pdo, 'ops_backup_last_run_at', date('Y-m-d H:i:s'));
        return ['ok' => false, 'skipped' => false, 'slot' => $slot, 'message' => $msg];
    }

    require_once __DIR__ . '/db_admin.php';
    $dbName = defined('DB_NAME') ? DB_NAME : 'database';
    $safe = preg_replace('/[^a-zA-Z0-9_-]+/', '-', strtolower($dbName)) ?: 'database';
    $filename = $safe . '-auto-' . date('Ymd-His') . '.sql';
    $path = ops_backup_dir() . DIRECTORY_SEPARATOR . $filename;

    $res = db_admin_write_backup($pdo, $dbName, $path);
    $msg = $res['ok']
        ? ('Saved ' . $filename . ' (' . number_format((int) ($res['bytes'] ?? 0) / 1024, 1) . ' KB)')
        : ($res['message'] ?? 'Backup failed');

    feature_save($pdo, 'ops_backup_last_slot', $slot);
    feature_save($pdo, 'ops_backup_last_run_at', date('Y-m-d H:i:s'));
    feature_save($pdo, 'ops_backup_last_message', $msg);
    if ($res['ok']) {
        feature_save($pdo, 'ops_backup_last_file', $filename);
        ops_backup_prune((int) $cfg['keep']);
    }
    clear_setting_cache();

    return [
        'ok' => !empty($res['ok']),
        'skipped' => false,
        'slot' => $slot,
        'message' => $msg,
        'file' => $res['ok'] ? $filename : '',
    ];
}

/** @return array<string,mixed> */
function ops_health_snapshot(PDO $pdo): array
{
    $counts = [
        'members' => 0,
        'active_members' => 0,
        'pending_kyc' => 0,
        'pending_withdraw' => 0,
        'pending_activations' => 0,
        'admins' => 0,
        'sub_admins' => 0,
        'tables' => 0,
    ];
    try {
        $counts['members'] = (int) $pdo->query('SELECT COUNT(*) FROM members')->fetchColumn();
    } catch (Throwable $e) {
    }
    try {
        $counts['active_members'] = (int) $pdo->query("SELECT COUNT(*) FROM members WHERE status = 'active'")->fetchColumn();
    } catch (Throwable $e) {
    }
    try {
        $counts['admins'] = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
        $counts['sub_admins'] = (int) $pdo->query("SELECT COUNT(*) FROM admins WHERE role = 'sub'")->fetchColumn();
    } catch (Throwable $e) {
    }
    try {
        $counts['pending_withdraw'] = (int) $pdo->query("SELECT COUNT(*) FROM withdrawals WHERE status = 'pending'")->fetchColumn();
    } catch (Throwable $e) {
        try {
            $counts['pending_withdraw'] = (int) $pdo->query("SELECT COUNT(*) FROM withdrawal_requests WHERE status = 'pending'")->fetchColumn();
        } catch (Throwable $e2) {
        }
    }
    try {
        $counts['pending_activations'] = (int) $pdo->query("SELECT COUNT(*) FROM activation_requests WHERE status = 'pending'")->fetchColumn();
    } catch (Throwable $e) {
    }
    try {
        $counts['pending_kyc'] = (int) $pdo->query("SELECT COUNT(*) FROM kyc_submissions WHERE status = 'pending'")->fetchColumn();
    } catch (Throwable $e) {
        try {
            $counts['pending_kyc'] = (int) $pdo->query("SELECT COUNT(*) FROM member_kyc WHERE status = 'pending'")->fetchColumn();
        } catch (Throwable $e2) {
        }
    }
    try {
        $counts['tables'] = (int) count($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_NUM));
    } catch (Throwable $e) {
    }

    $backupDir = ops_backup_dir();
    $diskFree = @disk_free_space(defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__));
    $backupCfg = ops_backup_config();
    $closingLast = setting('closing_auto_last_run_at', '');

    $tzName = function_exists('app_timezone') ? app_timezone() : 'Asia/Kolkata';
    $tzOffset = function_exists('app_timezone_mysql_offset') ? app_timezone_mysql_offset($tzName) : '+05:30';
    $phpNow = (new DateTimeImmutable('now', new DateTimeZone($tzName)))->format('Y-m-d H:i:s');
    $mysqlNow = '';
    $mysqlSessionTz = '';
    try {
        $mysqlNow = (string) $pdo->query('SELECT NOW()')->fetchColumn();
        $mysqlSessionTz = (string) $pdo->query('SELECT @@session.time_zone')->fetchColumn();
    } catch (Throwable $e) {
    }
    $clockOk = $mysqlNow !== '' && abs(strtotime($phpNow) - strtotime($mysqlNow)) <= 2;
    $iniTz = (string) (ini_get('date.timezone') ?: '');
    $display12 = function_exists('app_datetime') ? app_datetime($phpNow, 'd M Y, h:i A') : $phpNow;
    $display24 = function_exists('app_datetime') ? app_datetime($phpNow, 'd M Y, H:i') : $phpNow;

    return [
        'counts' => $counts,
        'maintenance' => is_maintenance_mode(),
        'registration_open' => ops_registration_open(),
        'license_ok' => function_exists('client_license_ok') ? client_license_ok() : true,
        'backup_enabled' => !empty($backupCfg['enabled']),
        'backup_last_run' => $backupCfg['last_run_at'] ?? '',
        'backup_last_message' => $backupCfg['last_message'] ?? '',
        'backup_dir_writable' => ops_backup_ensure_dir(),
        'backup_files' => count(ops_backup_list()),
        'closing_last_run' => $closingLast,
        'disk_free_bytes' => $diskFree === false ? null : (int) $diskFree,
        'php_version' => PHP_VERSION,
        'db_name' => defined('DB_NAME') ? DB_NAME : '',
        'db_side' => defined('DB_ACTIVE_SIDE') ? DB_ACTIVE_SIDE : '',
        'announce' => ops_announcement(),
        'timezone' => $tzName,
        'timezone_offset' => $tzOffset,
        'php_now' => $phpNow,
        'mysql_now' => $mysqlNow,
        'mysql_session_tz' => $mysqlSessionTz,
        'mysql_global_tz' => '',
        'mysql_system_tz' => '',
        'php_ini_timezone' => $iniTz !== '' ? $iniTz : '(empty — falls back to system)',
        'utc_now' => gmdate('Y-m-d H:i:s'),
        'display_12h' => $display12,
        'display_24h' => $display24,
        'clock_ok' => $clockOk,
        'clock_skew_seconds' => ($mysqlNow !== '' ? (int) (strtotime($phpNow) - strtotime($mysqlNow)) : null),
    ];
}

/**
 * Extra MySQL timezone facts for Super Admin date-check panel.
 * @return array{mysql_global_tz:string,mysql_system_tz:string,sample_join:string,sample_join_display:string}
 */
function ops_clock_details(PDO $pdo): array
{
    $globalTz = '';
    $systemTz = '';
    try {
        $globalTz = (string) $pdo->query('SELECT @@global.time_zone')->fetchColumn();
        $systemTz = (string) $pdo->query('SELECT @@system_time_zone')->fetchColumn();
    } catch (Throwable $e) {
    }

    $sampleJoin = '';
    $sampleDisplay = '';
    try {
        $sampleJoin = (string) ($pdo->query('SELECT join_date FROM members ORDER BY id DESC LIMIT 1')->fetchColumn() ?: '');
        if ($sampleJoin !== '' && function_exists('app_datetime')) {
            $sampleDisplay = app_datetime($sampleJoin, 'd M Y, h:i A');
        }
    } catch (Throwable $e) {
    }

    return [
        'mysql_global_tz' => $globalTz,
        'mysql_system_tz' => $systemTz,
        'sample_join' => $sampleJoin,
        'sample_join_display' => $sampleDisplay,
    ];
}

/**
 * Allowed clock-shift presets for stored datetime repair.
 * @return array<string,array{label:string,seconds:int}>
 */
function ops_clock_shift_presets(): array
{
    return [
        '-12h' => ['label' => '−12 hours (AM/PM / half-day ahead)', 'seconds' => -12 * 3600],
        '-5:30' => ['label' => '−5 hours 30 min (IST vs UTC ahead)', 'seconds' => -19800],
        '+5:30' => ['label' => '+5 hours 30 min (undo −5:30)', 'seconds' => 19800],
        '+12h' => ['label' => '+12 hours (undo −12h)', 'seconds' => 12 * 3600],
    ];
}

/**
 * Repair scopes → human labels.
 * @return array<string,string>
 */
function ops_clock_shift_scopes(): array
{
    return [
        'joins' => 'Joins only (members.join_date)',
        'wallet' => 'Wallet / topup / ledger / P2P',
        'withdrawals' => 'Withdrawals + payout log',
        'all' => 'All listed money + member date columns',
    ];
}

/**
 * Table → datetime columns for a repair scope.
 * @return array<string,list<string>>
 */
function ops_clock_shift_targets(string $scope): array
{
    $joins = [
        'members' => ['join_date'],
    ];
    $wallet = [
        'wallet_topup_requests' => ['created_at', 'processed_at'],
        'wallet_ledger' => ['created_at'],
        'wallet_transfers' => ['created_at'],
        'wallet_p2p' => ['created_at', 'reversed_at'],
        'commissions' => ['created_at'],
        'activation_requests' => ['created_at', 'processed_at'],
        'franchisee_wallet_topups' => ['created_at', 'reviewed_at'],
    ];
    $withdrawals = [
        'withdrawals' => ['requested_at', 'processed_at'],
        'withdrawal_payout_log' => ['created_at'],
    ];
    $extra = [
        'support_tickets' => ['created_at', 'updated_at', 'closed_at'],
        'support_replies' => ['created_at'],
        'news' => ['published_at'],
        'product_orders' => ['created_at'],
        'admins' => ['last_login', 'created_at'],
        'closing_runs' => ['created_at'],
        'tpins' => ['created_at'],
        'tpin_transfers' => ['created_at'],
    ];

    return match ($scope) {
        'joins' => $joins,
        'wallet' => $wallet,
        'withdrawals' => $withdrawals,
        'all' => array_merge($joins, $wallet, $withdrawals, $extra),
        default => [],
    };
}

function ops_clock_repair_ensure_table(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ops_clock_repair_rows (
            id INT AUTO_INCREMENT PRIMARY KEY,
            table_name VARCHAR(64) NOT NULL,
            column_name VARCHAR(64) NOT NULL,
            row_id VARCHAR(64) NOT NULL,
            preset VARCHAR(16) NOT NULL,
            before_value DATETIME NOT NULL,
            after_value DATETIME NOT NULL,
            repaired_at DATETIME NOT NULL,
            UNIQUE KEY uniq_clock_cell (table_name, column_name, row_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $done = true;
}

function ops_clock_quote_ident(string $name): string
{
    return '`' . str_replace('`', '``', $name) . '`';
}

function ops_clock_table_pk(PDO $pdo, string $table): ?string
{
    static $cache = [];
    if (array_key_exists($table, $cache)) {
        return $cache[$table];
    }
    try {
        $keys = $pdo->query('SHOW KEYS FROM ' . ops_clock_quote_ident($table) . " WHERE Key_name = 'PRIMARY'")->fetchAll(PDO::FETCH_ASSOC);
        $cols = [];
        foreach ($keys as $key) {
            $cols[] = (string) ($key['Column_name'] ?? $key['column_name'] ?? '');
        }
        $cols = array_values(array_filter($cols));
        $cache[$table] = count($cols) === 1 ? $cols[0] : null;
    } catch (Throwable $e) {
        $cache[$table] = null;
    }
    return $cache[$table];
}

function ops_clock_shift_value(string $value, int $seconds): ?string
{
    try {
        $dt = new DateTimeImmutable($value, new DateTimeZone(app_timezone()));
        return $dt->modify(($seconds >= 0 ? '+' : '') . $seconds . ' seconds')->format('Y-m-d H:i:s');
    } catch (Throwable $e) {
        return null;
    }
}

function ops_clock_opposite_preset(string $preset): string
{
    return match ($preset) {
        '-12h' => '+12h',
        '+12h' => '-12h',
        '-5:30' => '+5:30',
        '+5:30' => '-5:30',
        default => '',
    };
}

/** @return array<string,array{preset:string,after_value:string}> */
function ops_clock_repair_log_map(PDO $pdo): array
{
    ops_clock_repair_ensure_table($pdo);
    $map = [];
    try {
        $rows = $pdo->query('SELECT table_name, column_name, row_id, preset, after_value FROM ops_clock_repair_rows')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $key = $row['table_name'] . '.' . $row['column_name'] . '#' . $row['row_id'];
            $map[$key] = [
                'preset' => (string) $row['preset'],
                'after_value' => (string) $row['after_value'],
            ];
        }
    } catch (Throwable $e) {
        return [];
    }
    return $map;
}

function ops_clock_sibling_value(PDO $pdo, string $table, string $column, string $pk, string $rowId): ?string
{
    $pairs = [
        'members.join_date' => ['sniper_member_plan', 'member_id', 'activated_at'],
        'activation_requests.created_at' => ['activation_requests', 'id', 'processed_at'],
        'activation_requests.processed_at' => ['activation_requests', 'id', 'created_at'],
        'wallet_topup_requests.created_at' => ['wallet_topup_requests', 'id', 'processed_at'],
        'wallet_topup_requests.processed_at' => ['wallet_topup_requests', 'id', 'created_at'],
        'withdrawals.requested_at' => ['withdrawals', 'id', 'processed_at'],
        'withdrawals.processed_at' => ['withdrawals', 'id', 'requested_at'],
        'franchisee_wallet_topups.created_at' => ['franchisee_wallet_topups', 'id', 'reviewed_at'],
        'franchisee_wallet_topups.reviewed_at' => ['franchisee_wallet_topups', 'id', 'created_at'],
    ];
    $pair = $pairs[$table . '.' . $column] ?? null;
    if (!$pair) {
        return null;
    }
    try {
        $sql = 'SELECT ' . ops_clock_quote_ident($pair[2]) . ' FROM ' . ops_clock_quote_ident($pair[0])
            . ' WHERE ' . ops_clock_quote_ident($pair[1]) . ' = ? LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$rowId]);
        $value = $stmt->fetchColumn();
        if ($value === false || $value === null || $value === '' || $value === '0000-00-00 00:00:00') {
            return null;
        }
        return (string) $value;
    } catch (Throwable $e) {
        return null;
    }
}

function ops_clock_seconds_apart(string $a, string $b): ?int
{
    try {
        $tz = new DateTimeZone(app_timezone());
        $da = new DateTimeImmutable($a, $tz);
        $db = new DateTimeImmutable($b, $tz);
        return $da->getTimestamp() - $db->getTimestamp();
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * A stored value is wrong for this shift only when the shift moves it back onto the business clock.
 * Already-correct values must not be listed again.
 */
function ops_clock_value_needs_shift(string $stored, int $seconds, string $now, ?string $sibling): bool
{
    $shifted = ops_clock_shift_value($stored, $seconds);
    if ($shifted === null || $seconds === 0) {
        return false;
    }
    $tolerance = 90;
    $storedTs = ops_clock_seconds_apart($stored, $now);
    $shiftedTs = ops_clock_seconds_apart($shifted, $now);
    if ($storedTs === null || $shiftedTs === null) {
        return false;
    }

    // Future value that this shift brings back to now or earlier.
    if ($seconds < 0 && $storedTs > 120 && $shiftedTs <= 120) {
        return true;
    }

    if ($sibling) {
        $gap = ops_clock_seconds_apart($stored, $sibling);
        $aligned = ops_clock_seconds_apart($shifted, $sibling);
        if ($gap !== null && $aligned !== null
            && abs(abs($gap) - abs($seconds)) <= $tolerance
            && abs($aligned) <= $tolerance) {
            if ($seconds < 0 && $gap > 0) {
                return true;
            }
            if ($seconds > 0 && $gap < 0) {
                return true;
            }
        }
    }

    return false;
}

function ops_clock_row_label(PDO $pdo, string $table, string $pk, string $rowId): string
{
    if ($table === 'members') {
        try {
            $stmt = $pdo->prepare('SELECT member_id FROM members WHERE id = ? LIMIT 1');
            $stmt->execute([$rowId]);
            $code = (string) ($stmt->fetchColumn() ?: '');
            if ($code !== '') {
                return $code;
            }
        } catch (Throwable $e) {
        }
    }
    return '#' . $rowId;
}

/**
 * @return array{ok:bool,error:string,preset:string,scope:string,seconds:int,targets:array<string,list<string>>,rows:list<array{table:string,column:string,row_id:string,label:string,count:int,sample_before:?string,sample_after:?string}>,total:int}
 */
function ops_clock_shift_preview(PDO $pdo, string $preset, string $scope): array
{
    $presets = ops_clock_shift_presets();
    $scopes = ops_clock_shift_scopes();
    if (!isset($presets[$preset])) {
        return [
            'ok' => false, 'error' => 'Invalid shift preset.', 'preset' => $preset, 'scope' => $scope,
            'seconds' => 0, 'targets' => [], 'rows' => [], 'total' => 0,
        ];
    }
    if (!isset($scopes[$scope])) {
        return [
            'ok' => false, 'error' => 'Invalid repair scope.', 'preset' => $preset, 'scope' => $scope,
            'seconds' => 0, 'targets' => [], 'rows' => [], 'total' => 0,
        ];
    }

    ops_clock_repair_ensure_table($pdo);
    $seconds = (int) $presets[$preset]['seconds'];
    $targets = ops_clock_shift_targets($scope);
    $rows = [];
    $now = app_now_sql();
    $log = ops_clock_repair_log_map($pdo);
    $undoOf = ops_clock_opposite_preset($preset);

    foreach ($targets as $table => $cols) {
        try {
            $exists = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table))->fetch();
            if (!$exists) {
                continue;
            }
        } catch (Throwable $e) {
            continue;
        }
        $pk = ops_clock_table_pk($pdo, $table);
        if ($pk === null) {
            continue;
        }
        $sqlTable = ops_clock_quote_ident($table);
        $sqlPk = ops_clock_quote_ident($pk);

        foreach ($cols as $col) {
            try {
                $meta = $pdo->query('SHOW COLUMNS FROM ' . $sqlTable . ' LIKE ' . $pdo->quote($col))->fetch();
                if (!$meta) {
                    continue;
                }
                $sqlCol = ops_clock_quote_ident($col);
                $stmt = $pdo->query(
                    "SELECT {$sqlPk} AS row_id, {$sqlCol} AS stored_value
                     FROM {$sqlTable}
                     WHERE {$sqlCol} IS NOT NULL AND {$sqlCol} > '1970-01-01 00:00:00'"
                );
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $item) {
                    $rowId = (string) $item['row_id'];
                    $stored = (string) $item['stored_value'];
                    $logKey = $table . '.' . $col . '#' . $rowId;
                    $logged = $log[$logKey] ?? null;
                    $settled = is_array($logged) && (string) $logged['after_value'] === $stored;

                    if ($settled) {
                        // Same check must not offer the corrected row again.
                        // The reverse shift can list it only when the admin explicitly chooses undo.
                        if ($undoOf === '' || (string) $logged['preset'] !== $undoOf) {
                            continue;
                        }
                    } else {
                        $sibling = ops_clock_sibling_value($pdo, $table, $col, $pk, $rowId);
                        if (!ops_clock_value_needs_shift($stored, $seconds, $now, $sibling)) {
                            continue;
                        }
                    }

                    $after = ops_clock_shift_value($stored, $seconds);
                    if ($after === null) {
                        continue;
                    }
                    $rows[] = [
                        'table' => $table,
                        'column' => $col,
                        'row_id' => $rowId,
                        'label' => ops_clock_row_label($pdo, $table, $pk, $rowId),
                        'count' => 1,
                        'sample_before' => $stored,
                        'sample_after' => $after,
                    ];
                }
            } catch (Throwable $e) {
                // skip missing/odd columns
            }
        }
    }

    return [
        'ok' => true,
        'error' => '',
        'preset' => $preset,
        'scope' => $scope,
        'seconds' => $seconds,
        'targets' => $targets,
        'rows' => $rows,
        'total' => count($rows),
    ];
}

/**
 * Apply (or dry-run) a stored datetime shift.
 * @return array{ok:bool,error:string,dry_run:bool,updated:int,details:list<array{table:string,column:string,updated:int}>,preview:array}
 */
function ops_clock_shift_apply(PDO $pdo, string $preset, string $scope, bool $dryRun = true): array
{
    $preview = ops_clock_shift_preview($pdo, $preset, $scope);
    if (!$preview['ok']) {
        return [
            'ok' => false,
            'error' => $preview['error'],
            'dry_run' => $dryRun,
            'updated' => 0,
            'details' => [],
            'preview' => $preview,
        ];
    }

    if ($dryRun) {
        return [
            'ok' => true,
            'error' => '',
            'dry_run' => true,
            'updated' => (int) $preview['total'],
            'details' => array_map(static fn ($r) => [
                'table' => $r['table'],
                'column' => $r['column'],
                'updated' => (int) $r['count'],
            ], $preview['rows']),
            'preview' => $preview,
        ];
    }

    $seconds = (int) $preview['seconds'];
    if ($seconds === 0) {
        return [
            'ok' => false,
            'error' => 'Shift is zero — nothing to do.',
            'dry_run' => false,
            'updated' => 0,
            'details' => [],
            'preview' => $preview,
        ];
    }

    $details = [];
    $updated = 0;
    $abs = abs($seconds);
    $expr = $seconds >= 0
        ? "DATE_ADD({col}, INTERVAL {$abs} SECOND)"
        : "DATE_SUB({col}, INTERVAL {$abs} SECOND)";
    $undoOf = ops_clock_opposite_preset($preset);

    try {
        ops_clock_repair_ensure_table($pdo);
        $pdo->beginTransaction();
        $logUpsert = $pdo->prepare("
            INSERT INTO ops_clock_repair_rows
                (table_name, column_name, row_id, preset, before_value, after_value, repaired_at)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                preset = VALUES(preset),
                before_value = VALUES(before_value),
                after_value = VALUES(after_value),
                repaired_at = VALUES(repaired_at)
        ");
        $logDelete = $pdo->prepare('DELETE FROM ops_clock_repair_rows WHERE table_name = ? AND column_name = ? AND row_id = ?');
        $logFind = $pdo->prepare('SELECT preset, before_value, after_value FROM ops_clock_repair_rows WHERE table_name = ? AND column_name = ? AND row_id = ? LIMIT 1');

        foreach ($preview['rows'] as $r) {
            $pk = ops_clock_table_pk($pdo, (string) $r['table']);
            if ($pk === null || empty($r['row_id'])) {
                continue;
            }
            $sqlTable = ops_clock_quote_ident((string) $r['table']);
            $sqlCol = ops_clock_quote_ident((string) $r['column']);
            $sqlPk = ops_clock_quote_ident($pk);
            $setExpr = str_replace('{col}', $sqlCol, $expr);
            $stmt = $pdo->prepare(
                "UPDATE {$sqlTable}
                 SET {$sqlCol} = {$setExpr}
                 WHERE {$sqlPk} = ? AND {$sqlCol} = ?"
            );
            $stmt->execute([(string) $r['row_id'], (string) $r['sample_before']]);
            if ($stmt->rowCount() < 1) {
                continue;
            }

            $read = $pdo->prepare("SELECT {$sqlCol} FROM {$sqlTable} WHERE {$sqlPk} = ? LIMIT 1");
            $read->execute([(string) $r['row_id']]);
            $after = (string) ($read->fetchColumn() ?: $r['sample_after']);

            $logFind->execute([(string) $r['table'], (string) $r['column'], (string) $r['row_id']]);
            $logged = $logFind->fetch(PDO::FETCH_ASSOC) ?: null;
            if (is_array($logged) && (string) $logged['preset'] === $undoOf && (string) $logged['after_value'] === (string) $r['sample_before']) {
                $logDelete->execute([(string) $r['table'], (string) $r['column'], (string) $r['row_id']]);
            } else {
                $logUpsert->execute([
                    (string) $r['table'],
                    (string) $r['column'],
                    (string) $r['row_id'],
                    $preset,
                    (string) $r['sample_before'],
                    $after,
                    app_now_sql(),
                ]);
            }

            $details[] = [
                'table' => $r['table'],
                'column' => $r['column'],
                'updated' => 1,
            ];
            $updated++;
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return [
            'ok' => false,
            'error' => 'Repair failed: ' . $e->getMessage(),
            'dry_run' => false,
            'updated' => 0,
            'details' => [],
            'preview' => $preview,
        ];
    }

    try {
        feature_save($pdo, 'ops_clock_repair_last_at', app_now_sql());
        feature_save($pdo, 'ops_clock_repair_last_preset', $preset);
        feature_save($pdo, 'ops_clock_repair_last_scope', $scope);
        feature_save($pdo, 'ops_clock_repair_last_updated', (string) $updated);
    } catch (Throwable $e) {
        // ignore settings write
    }

    return [
        'ok' => true,
        'error' => '',
        'dry_run' => false,
        'updated' => $updated,
        'details' => $details,
        'preview' => $preview,
    ];
}

/**
 * Find every currently wrong stored datetime. Already corrected rows stay out.
 * @return array{ok:bool,error:string,rows:list<array{table:string,column:string,row_id:string,label:string,preset:string,seconds:int,sample_before:string,sample_after:string}>,total:int}
 */
function ops_clock_wrong_dates_preview(PDO $pdo): array
{
    $rows = [];
    $seen = [];
    $log = ops_clock_repair_log_map($pdo);
    $order = ['-12h', '-5:30', '+12h', '+5:30'];

    foreach ($order as $preset) {
        $preview = ops_clock_shift_preview($pdo, $preset, 'all');
        if (empty($preview['ok'])) {
            continue;
        }
        $seconds = (int) ($preview['seconds'] ?? 0);
        foreach ($preview['rows'] as $row) {
            $key = $row['table'] . '.' . $row['column'] . '#' . $row['row_id'];
            if (isset($seen[$key])) {
                continue;
            }
            $logged = $log[$key] ?? null;
            if (is_array($logged) && (string) $logged['after_value'] === (string) $row['sample_before']) {
                continue;
            }
            $seen[$key] = true;
            $rows[] = [
                'table' => (string) $row['table'],
                'column' => (string) $row['column'],
                'row_id' => (string) $row['row_id'],
                'label' => (string) $row['label'],
                'preset' => $preset,
                'seconds' => $seconds,
                'sample_before' => (string) $row['sample_before'],
                'sample_after' => (string) $row['sample_after'],
            ];
        }
    }

    return [
        'ok' => true,
        'error' => '',
        'rows' => $rows,
        'total' => count($rows),
    ];
}

function ops_clock_field_label(string $table, string $column): string
{
    $labels = [
        'members.join_date' => 'Join date',
        'wallet_topup_requests.created_at' => 'Topup requested',
        'wallet_topup_requests.processed_at' => 'Topup processed',
        'wallet_ledger.created_at' => 'Wallet entry',
        'wallet_transfers.created_at' => 'Wallet transfer',
        'wallet_p2p.created_at' => 'P2P transfer',
        'wallet_p2p.reversed_at' => 'P2P reversed',
        'commissions.created_at' => 'Commission',
        'activation_requests.created_at' => 'Activation requested',
        'activation_requests.processed_at' => 'Activation processed',
        'franchisee_wallet_topups.created_at' => 'Franchise topup',
        'franchisee_wallet_topups.reviewed_at' => 'Franchise topup reviewed',
        'withdrawals.requested_at' => 'Withdrawal requested',
        'withdrawals.processed_at' => 'Withdrawal processed',
        'withdrawal_payout_log.created_at' => 'Withdrawal payout',
        'support_tickets.created_at' => 'Support ticket',
        'support_tickets.updated_at' => 'Support updated',
        'support_tickets.closed_at' => 'Support closed',
        'support_replies.created_at' => 'Support reply',
        'news.published_at' => 'News published',
        'product_orders.created_at' => 'Product order',
        'admins.last_login' => 'Admin login',
        'admins.created_at' => 'Admin created',
        'closing_runs.created_at' => 'Closing run',
        'tpins.created_at' => 'TPIN created',
        'tpin_transfers.created_at' => 'TPIN transfer',
    ];
    return $labels[$table . '.' . $column] ?? ($table . '.' . $column);
}

/**
 * Correct only the dates that are wrong right now.
 * @return array{ok:bool,error:string,updated:int,preview:array}
 */
function ops_clock_wrong_dates_apply(PDO $pdo): array
{
    $preview = ops_clock_wrong_dates_preview($pdo);
    if (empty($preview['ok'])) {
        return [
            'ok' => false,
            'error' => $preview['error'] !== '' ? $preview['error'] : 'Could not check dates.',
            'updated' => 0,
            'preview' => $preview,
        ];
    }
    if ((int) $preview['total'] === 0) {
        return [
            'ok' => true,
            'error' => '',
            'updated' => 0,
            'preview' => $preview,
        ];
    }

    $updated = 0;
    try {
        ops_clock_repair_ensure_table($pdo);
        $pdo->beginTransaction();
        $logUpsert = $pdo->prepare("
            INSERT INTO ops_clock_repair_rows
                (table_name, column_name, row_id, preset, before_value, after_value, repaired_at)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                preset = VALUES(preset),
                before_value = VALUES(before_value),
                after_value = VALUES(after_value),
                repaired_at = VALUES(repaired_at)
        ");

        foreach ($preview['rows'] as $row) {
            $seconds = (int) $row['seconds'];
            $pk = ops_clock_table_pk($pdo, (string) $row['table']);
            if ($pk === null || $seconds === 0 || $row['row_id'] === '') {
                continue;
            }
            $sqlTable = ops_clock_quote_ident((string) $row['table']);
            $sqlCol = ops_clock_quote_ident((string) $row['column']);
            $sqlPk = ops_clock_quote_ident($pk);
            $abs = abs($seconds);
            $setExpr = $seconds >= 0
                ? "DATE_ADD({$sqlCol}, INTERVAL {$abs} SECOND)"
                : "DATE_SUB({$sqlCol}, INTERVAL {$abs} SECOND)";
            $stmt = $pdo->prepare(
                "UPDATE {$sqlTable}
                 SET {$sqlCol} = {$setExpr}
                 WHERE {$sqlPk} = ? AND {$sqlCol} = ?"
            );
            $stmt->execute([(string) $row['row_id'], (string) $row['sample_before']]);
            if ($stmt->rowCount() < 1) {
                continue;
            }

            $read = $pdo->prepare("SELECT {$sqlCol} FROM {$sqlTable} WHERE {$sqlPk} = ? LIMIT 1");
            $read->execute([(string) $row['row_id']]);
            $after = (string) ($read->fetchColumn() ?: $row['sample_after']);
            $logUpsert->execute([
                (string) $row['table'],
                (string) $row['column'],
                (string) $row['row_id'],
                (string) $row['preset'],
                (string) $row['sample_before'],
                $after,
                app_now_sql(),
            ]);
            $updated++;
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return [
            'ok' => false,
            'error' => 'Repair failed: ' . $e->getMessage(),
            'updated' => 0,
            'preview' => $preview,
        ];
    }

    try {
        feature_save($pdo, 'ops_clock_repair_last_at', app_now_sql());
        feature_save($pdo, 'ops_clock_repair_last_preset', 'auto');
        feature_save($pdo, 'ops_clock_repair_last_scope', 'wrong');
        feature_save($pdo, 'ops_clock_repair_last_updated', (string) $updated);
    } catch (Throwable $e) {
        // ignore settings write
    }

    return [
        'ok' => true,
        'error' => '',
        'updated' => $updated,
        'preview' => $preview,
    ];
}

/**
 * Export members as CSV download (exits).
 */
function ops_export_members_csv(PDO $pdo): void
{
    $filename = 'members-export-' . date('Ymd-His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('X-Content-Type-Options: nosniff');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['id', 'member_id', 'username', 'full_name', 'email', 'phone', 'status', 'sponsor_id', 'join_date']);
    try {
        $stmt = $pdo->query('SELECT id, member_id, username, full_name, email, phone, status, sponsor_id, join_date FROM members ORDER BY id ASC');
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            fputcsv($out, [
                $row['id'] ?? '',
                $row['member_id'] ?? '',
                $row['username'] ?? '',
                $row['full_name'] ?? '',
                $row['email'] ?? '',
                $row['phone'] ?? '',
                $row['status'] ?? '',
                $row['sponsor_id'] ?? '',
                $row['join_date'] ?? '',
            ]);
        }
    } catch (Throwable $e) {
        fputcsv($out, ['error', $e->getMessage()]);
    }
    fclose($out);
    exit;
}

/**
 * Freeze/activate members by member_id list.
 * @return array{ok:bool,message:string,updated:int}
 */
function ops_bulk_member_status(PDO $pdo, string $idsRaw, string $status): array
{
    if (!in_array($status, ['active', 'inactive', 'blocked'], true)) {
        $status = 'inactive';
    }
    $parts = preg_split('/[\s,;]+/', trim($idsRaw)) ?: [];
    $codes = [];
    foreach ($parts as $p) {
        $p = trim($p);
        if ($p !== '' && preg_match('/^[A-Za-z0-9_-]{2,40}$/', $p)) {
            $codes[$p] = true;
        }
    }
    $codes = array_keys($codes);
    if (!$codes) {
        return ['ok' => false, 'message' => 'Enter at least one valid Member ID.', 'updated' => 0];
    }
    if (count($codes) > 200) {
        return ['ok' => false, 'message' => 'Max 200 Member IDs per bulk action.', 'updated' => 0];
    }
    $updated = 0;
    try {
        $stmt = $pdo->prepare('UPDATE members SET status = ? WHERE member_id = ?');
        foreach ($codes as $code) {
            $stmt->execute([$status, $code]);
            $updated += $stmt->rowCount() > 0 ? 1 : 0;
        }
    } catch (Throwable $e) {
        return ['ok' => false, 'message' => 'Bulk update failed: ' . $e->getMessage(), 'updated' => $updated];
    }
    return [
        'ok' => true,
        'message' => 'Updated ' . $updated . ' member(s) to ' . $status . '.',
        'updated' => $updated,
    ];
}
