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
        'clock_ok' => $clockOk,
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
