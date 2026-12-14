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

/**
 * @return array{ok:bool,error:string,preset:string,scope:string,seconds:int,targets:array<string,list<string>>,rows:list<array{table:string,column:string,count:int,sample_before:?string,sample_after:?string}>,total:int}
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

    $seconds = (int) $presets[$preset]['seconds'];
    $targets = ops_clock_shift_targets($scope);
    $rows = [];
    $total = 0;

    foreach ($targets as $table => $cols) {
        try {
            $exists = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table))->fetch();
            if (!$exists) {
                continue;
            }
        } catch (Throwable $e) {
            continue;
        }

        foreach ($cols as $col) {
            try {
                $meta = $pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '``', $table) . '` LIKE ' . $pdo->quote($col))->fetch();
                if (!$meta) {
                    continue;
                }
                $sqlTable = '`' . str_replace('`', '``', $table) . '`';
                $sqlCol = '`' . str_replace('`', '``', $col) . '`';
                $count = (int) $pdo->query(
                    "SELECT COUNT(*) FROM {$sqlTable} WHERE {$sqlCol} IS NOT NULL AND {$sqlCol} > '1970-01-01 00:00:00'"
                )->fetchColumn();
                $sampleBefore = null;
                $sampleAfter = null;
                if ($count > 0) {
                    $sampleBefore = (string) $pdo->query(
                        "SELECT {$sqlCol} FROM {$sqlTable} WHERE {$sqlCol} IS NOT NULL AND {$sqlCol} > '1970-01-01 00:00:00' ORDER BY {$sqlCol} DESC LIMIT 1"
                    )->fetchColumn();
                    if ($sampleBefore !== '') {
                        try {
                            $dt = new DateTimeImmutable($sampleBefore);
                            $sampleAfter = $dt->modify(($seconds >= 0 ? '+' : '') . $seconds . ' seconds')->format('Y-m-d H:i:s');
                        } catch (Throwable $e) {
                            $sampleAfter = null;
                        }
                    }
                }
                $rows[] = [
                    'table' => $table,
                    'column' => $col,
                    'count' => $count,
                    'sample_before' => $sampleBefore,
                    'sample_after' => $sampleAfter,
                ];
                $total += $count;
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
        'total' => $total,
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

    try {
        $pdo->beginTransaction();
        foreach ($preview['rows'] as $r) {
            if ((int) $r['count'] <= 0) {
                continue;
            }
            $sqlTable = '`' . str_replace('`', '``', $r['table']) . '`';
            $sqlCol = '`' . str_replace('`', '``', $r['column']) . '`';
            $setExpr = str_replace('{col}', $sqlCol, $expr);
            $stmt = $pdo->prepare(
                "UPDATE {$sqlTable}
                 SET {$sqlCol} = {$setExpr}
                 WHERE {$sqlCol} IS NOT NULL AND {$sqlCol} > '1970-01-01 00:00:00'"
            );
            $stmt->execute();
            $n = (int) $stmt->rowCount();
            $details[] = [
                'table' => $r['table'],
                'column' => $r['column'],
                'updated' => $n,
            ];
            $updated += $n;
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
