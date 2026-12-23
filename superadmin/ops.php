<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/ops.php';

$pageTitle = 'Ops Center';
ops_ensure_defaults($pdo);
ops_backup_ensure_token($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $before = function_exists('feature_audit_snapshot') ? feature_audit_snapshot($pdo) : [];

    if ($action === 'save_timezone') {
        $tz = app_timezone_normalize((string) ($_POST['app_timezone'] ?? app_timezone_default()));
        feature_save($pdo, 'app_timezone', $tz);
        // Keep closing + auto-backup schedules on the same business clock
        feature_save($pdo, 'closing_auto_timezone', $tz);
        feature_save($pdo, 'ops_backup_timezone', $tz);
        clear_setting_cache();
        app_apply_timezone($pdo, $tz, true);
        if (function_exists('feature_audit_log')) {
            feature_audit_log($pdo, 'ops_timezone', 'Updated app timezone to ' . $tz, $before, [
                'app_timezone', 'closing_auto_timezone', 'ops_backup_timezone',
            ]);
        }
        flash('success', 'Timezone saved. PHP + MySQL now use ' . $tz . ' (' . app_timezone_mysql_offset($tz) . ').');
        header('Location: ops.php#timezone');
        exit;
    }

    if ($action === 'save_gates') {
        $maint = (isset($_POST['maintenance_mode']) && $_POST['maintenance_mode'] === 'on') ? 'on' : 'off';
        $maintMsg = trim((string) ($_POST['maintenance_message'] ?? ''));
        if ($maintMsg === '') {
            $maintMsg = 'Portal is under maintenance. Please try again later.';
        }
        $regOpen = isset($_POST['registration_open']) ? '1' : '0';
        $regMsg = trim((string) ($_POST['registration_closed_message'] ?? ''));
        if ($regMsg === '') {
            $regMsg = 'New registrations are temporarily closed.';
        }
        $maxSubs = max(0, min(500, (int) ($_POST['max_sub_admins'] ?? 0)));

        feature_save($pdo, 'maintenance_mode', $maint);
        feature_save($pdo, 'maintenance_message', mb_substr($maintMsg, 0, 500));
        feature_save($pdo, 'registration_open', $regOpen);
        feature_save($pdo, 'registration_closed_message', mb_substr($regMsg, 0, 500));
        feature_save($pdo, 'max_sub_admins', (string) $maxSubs);
        clear_setting_cache();

        if (function_exists('feature_audit_log')) {
            feature_audit_log($pdo, 'ops_gates', 'Updated maintenance / registration / admin limits', $before, [
                'maintenance_mode', 'maintenance_message', 'registration_open', 'registration_closed_message', 'max_sub_admins',
            ]);
        }
        flash('success', 'Access gates saved.');
        header('Location: ops.php#gates');
        exit;
    }

    if ($action === 'save_announce') {
        $enabled = isset($_POST['global_announce_enabled']) ? '1' : '0';
        $text = trim((string) ($_POST['global_announce_text'] ?? ''));
        $tone = (string) ($_POST['global_announce_tone'] ?? 'info');
        if (!in_array($tone, ['info', 'warn', 'danger'], true)) {
            $tone = 'info';
        }
        if ($enabled === '1' && $text === '') {
            flash('error', 'Announcement text is required when enabled.');
            header('Location: ops.php#announce');
            exit;
        }
        feature_save($pdo, 'global_announce_enabled', $enabled);
        feature_save($pdo, 'global_announce_text', mb_substr($text, 0, 1000));
        feature_save($pdo, 'global_announce_tone', $tone);
        clear_setting_cache();
        if (function_exists('feature_audit_log')) {
            feature_audit_log($pdo, 'ops_announce', 'Updated global announcement', $before, [
                'global_announce_enabled', 'global_announce_text', 'global_announce_tone',
            ]);
        }
        flash('success', 'Announcement saved.');
        header('Location: ops.php#announce');
        exit;
    }

    if ($action === 'save_wallet') {
        foreach (['p2p_min_amount', 'p2p_max_amount', 'p2p_daily_limit'] as $key) {
            $val = max(0, (float) ($_POST[$key] ?? 0));
            feature_save($pdo, $key, (string) $val);
        }
        $charge = max(0, min(100, (float) ($_POST['p2p_charge_percent'] ?? 0)));
        feature_save($pdo, 'p2p_charge_percent', (string) $charge);
        clear_setting_cache();
        if (function_exists('feature_audit_log')) {
            feature_audit_log($pdo, 'ops_wallet', 'Updated P2P wallet limits from Ops Center', $before, [
                'p2p_min_amount', 'p2p_max_amount', 'p2p_daily_limit', 'p2p_charge_percent',
            ]);
        }
        flash('success', 'Wallet / P2P limits saved.');
        header('Location: ops.php#wallet');
        exit;
    }

    if ($action === 'save_backup') {
        $enabled = isset($_POST['ops_backup_enabled']) ? '1' : '0';
        $time = trim((string) ($_POST['ops_backup_time'] ?? '23:58'));
        if (!preg_match('/^\d{1,2}:\d{2}$/', $time)) {
            $time = '23:58';
        }
        [$hh, $mm] = ops_backup_parse_time($time);
        $time = sprintf('%02d:%02d', $hh, $mm);
        $tz = trim((string) ($_POST['ops_backup_timezone'] ?? 'Asia/Kolkata'));
        try {
            new DateTimeZone($tz);
        } catch (Throwable $e) {
            $tz = 'Asia/Kolkata';
        }
        $keep = max(1, min(90, (int) ($_POST['ops_backup_keep'] ?? 14)));

        feature_save($pdo, 'ops_backup_enabled', $enabled);
        feature_save($pdo, 'ops_backup_time', $time);
        feature_save($pdo, 'ops_backup_timezone', $tz);
        feature_save($pdo, 'ops_backup_keep', (string) $keep);
        clear_setting_cache();
        if (function_exists('feature_audit_log')) {
            feature_audit_log($pdo, 'ops_backup', 'Updated auto backup schedule', $before, [
                'ops_backup_enabled', 'ops_backup_time', 'ops_backup_timezone', 'ops_backup_keep',
            ]);
        }
        flash('success', 'Auto backup schedule saved.');
        header('Location: ops.php#backup');
        exit;
    }

    if ($action === 'regen_backup_token') {
        ops_backup_ensure_token($pdo, true);
        if (function_exists('feature_audit_log')) {
            feature_audit_log($pdo, 'ops_backup_token', 'Regenerated auto-backup cron token', $before, ['ops_backup_cron_token']);
        }
        flash('success', 'Backup cron token regenerated. Update your cron URL.');
        header('Location: ops.php#backup');
        exit;
    }

    if ($action === 'run_backup_now') {
        $run = ops_backup_run_auto($pdo, true);
        flash($run['ok'] ? 'success' : 'error', $run['message']);
        header('Location: ops.php#backup');
        exit;
    }

    if ($action === 'download_backup') {
        $name = basename((string) ($_POST['file'] ?? ''));
        $path = ops_backup_dir() . DIRECTORY_SEPARATOR . $name;
        if ($name === '' || !preg_match('/\.sql$/i', $name) || !is_file($path)) {
            flash('error', 'Backup file not found.');
            header('Location: ops.php#backup');
            exit;
        }
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . (string) filesize($path));
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    if ($action === 'delete_backup') {
        $name = basename((string) ($_POST['file'] ?? ''));
        $path = ops_backup_dir() . DIRECTORY_SEPARATOR . $name;
        if ($name !== '' && preg_match('/\.sql$/i', $name) && is_file($path)) {
            @unlink($path);
            flash('success', 'Backup deleted: ' . $name);
        } else {
            flash('error', 'Backup file not found.');
        }
        header('Location: ops.php#backup');
        exit;
    }

    if ($action === 'export_members') {
        if (function_exists('feature_audit_log')) {
            feature_audit_log($pdo, 'ops_export_members', 'Exported members CSV', $before, []);
        }
        ops_export_members_csv($pdo);
    }

    if ($action === 'bulk_status') {
        $ids = (string) ($_POST['member_ids'] ?? '');
        $status = (string) ($_POST['bulk_status'] ?? 'inactive');
        $res = ops_bulk_member_status($pdo, $ids, $status);
        if (function_exists('feature_audit_log') && $res['ok']) {
            feature_audit_log($pdo, 'ops_bulk_status', $res['message'], $before, []);
        }
        flash($res['ok'] ? 'success' : 'error', $res['message']);
        header('Location: ops.php#bulk');
        exit;
    }

    flash('error', 'Unknown action.');
    header('Location: ops.php');
    exit;
}

$health = ops_health_snapshot($pdo);
$backupCfg = ops_backup_config();
$token = ops_backup_ensure_token($pdo);
$backupCfg = ops_backup_config();
$nextBackup = ops_backup_next_run($backupCfg);
$cronUrl = rtrim(APP_URL, '/') . '/cron/auto-backup.php';
$backupFiles = ops_backup_list();
$currencySym = currency_symbol();
$subCount = ops_sub_admin_count($pdo);
$maxSubs = ops_max_sub_admins();

require __DIR__ . '/includes/header.php';
?>
<section class="sa-hero">
    <div>
        <span class="sa-hero-kicker">Platform ops</span>
        <h1>Ops Center</h1>
        <p>Maintenance, announcements, registration gate, auto backup, health &amp; bulk tools — without touching live DB wipe.</p>
    </div>
</section>

<section class="sa-panel" id="health">
    <div class="sa-panel-head">
        <div>
            <h2>System health</h2>
            <p>Live snapshot of the client install.</p>
        </div>
    </div>
    <div class="sa-panel-body">
        <div class="sa-form-grid">
            <div class="form-group">
                <label>Members</label>
                <strong><?= (int) $health['counts']['members'] ?></strong>
                <span class="sa-field-hint"><?= (int) $health['counts']['active_members'] ?> active</span>
            </div>
            <div class="form-group">
                <label>Pending</label>
                <strong><?= (int) $health['counts']['pending_withdraw'] ?> WD</strong>
                <span class="sa-field-hint"><?= (int) $health['counts']['pending_activations'] ?> activations · <?= (int) $health['counts']['pending_kyc'] ?> KYC</span>
            </div>
            <div class="form-group">
                <label>Admins</label>
                <strong><?= (int) $health['counts']['admins'] ?></strong>
                <span class="sa-field-hint"><?= (int) $health['counts']['sub_admins'] ?> sub-admins<?= $maxSubs > 0 ? ' / max ' . $maxSubs : '' ?></span>
            </div>
            <div class="form-group">
                <label>Database</label>
                <strong><?= e((string) $health['db_name']) ?></strong>
                <span class="sa-field-hint"><?= e((string) $health['db_side']) ?> · <?= (int) $health['counts']['tables'] ?> tables · PHP <?= e((string) $health['php_version']) ?></span>
            </div>
            <div class="form-group">
                <label>Flags</label>
                <strong><?= !empty($health['maintenance']) ? 'Maintenance ON' : 'Live' ?></strong>
                <span class="sa-field-hint">
                    Reg <?= !empty($health['registration_open']) ? 'open' : 'closed' ?>
                    · License <?= !empty($health['license_ok']) ? 'OK' : 'blocked' ?>
                    · Backup <?= !empty($health['backup_enabled']) ? 'on' : 'off' ?>
                </span>
            </div>
            <div class="form-group">
                <label>Disk free</label>
                <strong><?php
                    $df = $health['disk_free_bytes'];
                    echo $df === null ? '—' : number_format($df / (1024 * 1024 * 1024), 2) . ' GB';
                ?></strong>
                <span class="sa-field-hint"><?= (int) $health['backup_files'] ?> backup file(s) · folder <?= !empty($health['backup_dir_writable']) ? 'writable' : 'not writable' ?></span>
            </div>
            <div class="form-group">
                <label>App clock</label>
                <strong><?= e((string) ($health['timezone'] ?? 'Asia/Kolkata')) ?> (<?= e((string) ($health['timezone_offset'] ?? '+05:30')) ?>)</strong>
                <span class="sa-field-hint">
                    PHP <?= e((string) ($health['php_now'] ?? '—')) ?>
                    · MySQL <?= e((string) ($health['mysql_now'] ?? '—')) ?>
                    · <?= !empty($health['clock_ok']) ? 'synced' : 'mismatch' ?>
                </span>
            </div>
        </div>
    </div>
</section>

<section class="sa-panel" id="datecheck">
    <div class="sa-panel-head">
        <div>
            <h2>Date &amp; Time</h2>
            <p>Clock check, timezone, and stored-datetime repair are now on a dedicated page.</p>
        </div>
    </div>
    <div class="sa-panel-body">
        <div class="sa-dt-link-card">
            <div>
                <strong>Open Date &amp; Time tools</strong>
                <span>
                    PHP <?= e((string) ($health['php_now'] ?? '—')) ?>
                    · MySQL <?= e((string) ($health['mysql_now'] ?? '—')) ?>
                    · <?= !empty($health['clock_ok']) ? 'synced' : 'mismatch' ?>
                </span>
            </div>
            <a href="datetime.php" class="btn btn-primary">Open page</a>
        </div>
    </div>
</section>

<form method="post" class="sa-panel" id="timezone">
    <input type="hidden" name="action" value="save_timezone">
    <div class="sa-panel-head">
        <div>
            <h2>App timezone</h2>
            <p>Same timezone for local + live server. PHP <code>date()</code> and MySQL <code>NOW()</code> stay locked together so dates do not jump after deploy.</p>
        </div>
    </div>
    <div class="sa-panel-body">
        <?php $activeTz = app_timezone(); ?>
        <div class="form-group">
            <label for="app_timezone">Business timezone</label>
            <select name="app_timezone" id="app_timezone">
                <?php foreach (app_timezone_choices() as $tzId => $tzLabel): ?>
                    <option value="<?= e($tzId) ?>" <?= $activeTz === $tzId ? 'selected' : '' ?>><?= e($tzLabel) ?></option>
                <?php endforeach; ?>
                <?php if (!isset(app_timezone_choices()[$activeTz])): ?>
                    <option value="<?= e($activeTz) ?>" selected><?= e($activeTz) ?> (current)</option>
                <?php endif; ?>
            </select>
            <span class="sa-field-hint">
                Recommended for India: <strong>Asia/Kolkata</strong>.
                Live check — PHP: <code><?= e((string) ($health['php_now'] ?? '')) ?></code>
                · MySQL: <code><?= e((string) ($health['mysql_now'] ?? '')) ?></code>
                · session: <code><?= e((string) ($health['mysql_session_tz'] ?? '')) ?></code>
            </span>
        </div>
        <div class="sa-form-actions">
            <button type="submit" class="btn btn-primary">Save timezone</button>
        </div>
    </div>
</form>

<form method="post" class="sa-panel" id="gates">
    <input type="hidden" name="action" value="save_gates">
    <div class="sa-panel-head">
        <div>
            <h2>Access gates</h2>
            <p>Maintenance locks the member portal. Registration can be closed separately. Sub-admin cap applies in Client Admin.</p>
        </div>
    </div>
    <div class="sa-panel-body">
        <label class="sa-toggle-row">
            <input type="checkbox" name="maintenance_mode" value="on" <?= is_maintenance_mode() ? 'checked' : '' ?>>
            Maintenance mode (member portal)
        </label>
        <div class="form-group">
            <label for="maintenance_message">Maintenance message</label>
            <input type="text" name="maintenance_message" id="maintenance_message" maxlength="500"
                   value="<?= e(setting('maintenance_message', 'Portal is under maintenance. Please try again later.')) ?>">
        </div>
        <label class="sa-toggle-row">
            <input type="checkbox" name="registration_open" value="1" <?= ops_registration_open() ? 'checked' : '' ?>>
            Registration open
        </label>
        <div class="form-group">
            <label for="registration_closed_message">Closed registration message</label>
            <input type="text" name="registration_closed_message" id="registration_closed_message" maxlength="500"
                   value="<?= e(ops_registration_closed_message()) ?>">
        </div>
        <div class="form-group">
            <label for="max_sub_admins">Max sub-admins (0 = unlimited)</label>
            <input type="number" min="0" max="500" name="max_sub_admins" id="max_sub_admins" value="<?= (int) $maxSubs ?>">
            <span class="sa-field-hint">Current sub-admins: <?= (int) $subCount ?></span>
        </div>
        <div class="sa-form-actions">
            <button type="submit" class="btn btn-primary">Save gates</button>
        </div>
    </div>
</form>

<form method="post" class="sa-panel" id="announce">
    <input type="hidden" name="action" value="save_announce">
    <div class="sa-panel-head">
        <div>
            <h2>Global announcement</h2>
            <p>Banner shown in Admin + Member panels (not Super Admin).</p>
        </div>
    </div>
    <div class="sa-panel-body">
        <label class="sa-toggle-row">
            <input type="checkbox" name="global_announce_enabled" value="1" <?= setting('global_announce_enabled', '0') === '1' ? 'checked' : '' ?>>
            Show announcement banner
        </label>
        <div class="form-group">
            <label for="global_announce_text">Message</label>
            <textarea name="global_announce_text" id="global_announce_text" rows="3" maxlength="1000"><?= e(setting('global_announce_text', '')) ?></textarea>
        </div>
        <div class="form-group">
            <label for="global_announce_tone">Tone</label>
            <?php $tone = setting('global_announce_tone', 'info'); ?>
            <select name="global_announce_tone" id="global_announce_tone">
                <option value="info" <?= $tone === 'info' ? 'selected' : '' ?>>Info</option>
                <option value="warn" <?= $tone === 'warn' ? 'selected' : '' ?>>Warning</option>
                <option value="danger" <?= $tone === 'danger' ? 'selected' : '' ?>>Urgent</option>
            </select>
        </div>
        <div class="sa-form-actions">
            <button type="submit" class="btn btn-primary">Save announcement</button>
        </div>
    </div>
</form>

<form method="post" class="sa-panel" id="wallet">
    <input type="hidden" name="action" value="save_wallet">
    <div class="sa-panel-head">
        <div>
            <h2>Wallet / P2P limits</h2>
            <p>Same keys as Plan &amp; Features — edited here for quick ops control.</p>
        </div>
    </div>
    <div class="sa-panel-body">
        <div class="sa-form-grid">
            <div class="form-group">
                <label for="p2p_min_amount">Min per transfer (<?= e($currencySym) ?>)</label>
                <input type="number" step="0.01" min="0" name="p2p_min_amount" id="p2p_min_amount" value="<?= e(setting('p2p_min_amount', '1')) ?>">
            </div>
            <div class="form-group">
                <label for="p2p_max_amount">Max per transfer (<?= e($currencySym) ?>)</label>
                <input type="number" step="0.01" min="0" name="p2p_max_amount" id="p2p_max_amount" value="<?= e(setting('p2p_max_amount', '0')) ?>">
                <span class="sa-field-hint">0 = no limit</span>
            </div>
            <div class="form-group">
                <label for="p2p_daily_limit">Daily send limit (<?= e($currencySym) ?>)</label>
                <input type="number" step="0.01" min="0" name="p2p_daily_limit" id="p2p_daily_limit" value="<?= e(setting('p2p_daily_limit', '0')) ?>">
                <span class="sa-field-hint">0 = no limit</span>
            </div>
            <div class="form-group">
                <label for="p2p_charge_percent">Transfer charge (%)</label>
                <input type="number" step="0.01" min="0" max="100" name="p2p_charge_percent" id="p2p_charge_percent" value="<?= e(setting('p2p_charge_percent', '0')) ?>">
            </div>
        </div>
        <div class="sa-form-actions">
            <button type="submit" class="btn btn-primary">Save wallet limits</button>
            <a href="features.php" class="btn btn-outline">Full feature settings</a>
        </div>
    </div>
</form>

<form method="post" class="sa-panel" id="backup">
    <input type="hidden" name="action" value="save_backup">
    <div class="sa-panel-head">
        <div>
            <h2>Daily auto backup</h2>
            <p>Writes SQL dumps under <code>storage/backups/</code>. Manual download/restore still available in Settings.</p>
        </div>
    </div>
    <div class="sa-panel-body">
        <label class="sa-toggle-row">
            <input type="checkbox" name="ops_backup_enabled" value="1" <?= !empty($backupCfg['enabled']) ? 'checked' : '' ?>>
            Enable scheduled auto backup
        </label>
        <div class="sa-form-grid">
            <div class="form-group">
                <label for="ops_backup_time">Run time</label>
                <input type="time" name="ops_backup_time" id="ops_backup_time" value="<?= e($backupCfg['time']) ?>">
            </div>
            <div class="form-group">
                <label for="ops_backup_timezone">Timezone</label>
                <input type="text" name="ops_backup_timezone" id="ops_backup_timezone" value="<?= e($backupCfg['timezone']) ?>">
            </div>
            <div class="form-group">
                <label for="ops_backup_keep">Keep last N files</label>
                <input type="number" min="1" max="90" name="ops_backup_keep" id="ops_backup_keep" value="<?= (int) $backupCfg['keep'] ?>">
            </div>
            <div class="form-group">
                <label>Next / last</label>
                <strong><?= $nextBackup ? e($nextBackup->format('Y-m-d H:i T')) : '—' ?></strong>
                <span class="sa-field-hint">
                    Last: <?= e($backupCfg['last_run_at'] ?: 'never') ?>
                    <?= $backupCfg['last_message'] !== '' ? ' · ' . e($backupCfg['last_message']) : '' ?>
                </span>
            </div>
        </div>
        <div class="form-group">
            <label>Cron URL</label>
            <input type="text" readonly value="<?= e($cronUrl) ?>" onclick="this.select()">
            <span class="sa-field-hint">Example crontab: <code>58 23 * * * curl -fsS -X POST -H "X-Cron-Token: <?= e($token) ?>" "<?= e($cronUrl) ?>"</code></span>
        </div>
        <div class="sa-form-actions">
            <button type="submit" class="btn btn-primary">Save backup schedule</button>
        </div>
    </div>
</form>

<div class="sa-panel">
    <div class="sa-panel-body" style="display:flex;flex-wrap:wrap;gap:.6rem;align-items:center">
        <form method="post" style="margin:0">
            <input type="hidden" name="action" value="run_backup_now">
            <button type="submit" class="btn btn-outline">Run backup now</button>
        </form>
        <form method="post" style="margin:0" onsubmit="return confirm('Regenerate cron token? Update server cron after this.');">
            <input type="hidden" name="action" value="regen_backup_token">
            <button type="submit" class="btn btn-outline">Regenerate token</button>
        </form>
        <a href="settings.php?tab=backup" class="btn btn-outline">Manual backup / restore</a>
    </div>
    <?php if ($backupFiles): ?>
    <div class="sa-panel-body" style="padding-top:0">
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                <tr><th>File</th><th>Size</th><th>Saved</th><th></th></tr>
                </thead>
                <tbody>
                <?php foreach (array_slice($backupFiles, 0, 20) as $bf): ?>
                    <tr>
                        <td><code><?= e($bf['name']) ?></code></td>
                        <td><?= number_format($bf['bytes'] / 1024, 1) ?> KB</td>
                        <td><?= e(app_datetime((string) $bf['mtime'], 'Y-m-d H:i')) ?></td>
                        <td style="white-space:nowrap">
                            <form method="post" style="display:inline">
                                <input type="hidden" name="action" value="download_backup">
                                <input type="hidden" name="file" value="<?= e($bf['name']) ?>">
                                <button type="submit" class="btn btn-sm btn-outline">Download</button>
                            </form>
                            <form method="post" style="display:inline" onsubmit="return confirm('Delete this backup file?');">
                                <input type="hidden" name="action" value="delete_backup">
                                <input type="hidden" name="file" value="<?= e($bf['name']) ?>">
                                <button type="submit" class="btn btn-sm btn-outline">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>

<section class="sa-panel" id="bulk">
    <div class="sa-panel-head">
        <div>
            <h2>Bulk tools</h2>
            <p>Export members CSV or update status by Member ID list (max 200).</p>
        </div>
    </div>
    <div class="sa-panel-body">
        <form method="post" style="margin-bottom:1.2rem">
            <input type="hidden" name="action" value="export_members">
            <button type="submit" class="btn btn-outline">Export members CSV</button>
        </form>
        <form method="post">
            <input type="hidden" name="action" value="bulk_status">
            <div class="form-group">
                <label for="member_ids">Member IDs (comma / space / newline)</label>
                <textarea name="member_ids" id="member_ids" rows="4" placeholder="MBR001, MBR002, ..."></textarea>
            </div>
            <div class="form-group">
                <label for="bulk_status">Set status</label>
                <select name="bulk_status" id="bulk_status">
                    <option value="inactive">Inactive</option>
                    <option value="blocked">Blocked</option>
                    <option value="active">Active</option>
                </select>
            </div>
            <div class="sa-form-actions">
                <button type="submit" class="btn btn-primary" onclick="return confirm('Apply status to listed members?');">Apply bulk status</button>
            </div>
        </form>
    </div>
</section>

<section class="sa-panel">
    <div class="sa-panel-head">
        <div>
            <h2>Danger zone</h2>
            <p>Database wipe / credential tools stay in Settings — not duplicated here.</p>
        </div>
    </div>
    <div class="sa-panel-body sa-form-actions">
        <a href="settings.php?tab=wipe" class="btn btn-outline">Open wipe tools</a>
        <a href="settings.php?tab=backup" class="btn btn-outline">Backup &amp; restore</a>
        <a href="open-admin.php" class="btn btn-outline" target="_blank" rel="noopener">Open Client Admin</a>
    </div>
</section>

<style>
.ops-announce{display:flex;gap:.75rem;align-items:flex-start;padding:.75rem 1rem;margin:0 0 1rem;border-radius:10px;border:1px solid rgba(0,0,0,.08);background:#eef6ff;color:#0b3a66}
.ops-announce strong{flex:0 0 auto}
.ops-announce-warn{background:#fff8e8;color:#7a4d00;border-color:#f0d59a}
.ops-announce-danger{background:#fdecec;color:#7a1212;border-color:#f0b4b4}
</style>
<?php require __DIR__ . '/includes/footer.php'; ?>
