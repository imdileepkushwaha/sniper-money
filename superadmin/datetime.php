<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/ops.php';

$pageTitle = 'Date & Time';
ops_ensure_defaults($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $before = function_exists('feature_audit_snapshot') ? feature_audit_snapshot($pdo) : [];

    if ($action === 'save_timezone') {
        $tz = app_timezone_normalize((string) ($_POST['app_timezone'] ?? app_timezone_default()));
        feature_save($pdo, 'app_timezone', $tz);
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
        header('Location: datetime.php#timezone');
        exit;
    }

    if ($action === 'reapply_timezone') {
        $tz = app_apply_timezone($pdo, null, true);
        flash('success', 'Clock re-synced. PHP + MySQL session now use ' . $tz . ' (' . app_timezone_mysql_offset($tz) . ').');
        header('Location: datetime.php#check');
        exit;
    }

    if ($action === 'clock_shift_preview') {
        $preset = (string) ($_POST['shift_preset'] ?? '-12h');
        $scope = (string) ($_POST['shift_scope'] ?? 'joins');
        $preview = ops_clock_shift_preview($pdo, $preset, $scope);
        $_SESSION['ops_clock_shift_preview'] = $preview;
        if (!$preview['ok']) {
            flash('error', $preview['error'] !== '' ? $preview['error'] : 'Could not build preview.');
        } else {
            flash('success', 'Dry-run ready: ' . number_format((int) $preview['total']) . ' value(s) would shift.');
        }
        header('Location: datetime.php#repair');
        exit;
    }

    if ($action === 'clock_shift_apply') {
        $preset = (string) ($_POST['shift_preset'] ?? '');
        $scope = (string) ($_POST['shift_scope'] ?? '');
        $confirm = trim((string) ($_POST['confirm_text'] ?? ''));
        if (strtoupper($confirm) !== 'REPAIR') {
            flash('error', 'Type REPAIR in the confirm box to apply the shift.');
            header('Location: datetime.php#repair');
            exit;
        }
        $result = ops_clock_shift_apply($pdo, $preset, $scope, false);
        unset($_SESSION['ops_clock_shift_preview']);
        if (!$result['ok']) {
            flash('error', $result['error'] !== '' ? $result['error'] : 'Repair failed.');
            header('Location: datetime.php#repair');
            exit;
        }
        if (function_exists('feature_audit_log')) {
            feature_audit_log($pdo, 'ops_clock_repair', 'Shifted stored datetimes ' . $preset . ' on scope ' . $scope . ' (' . (int) $result['updated'] . ' cells)', $before, [
                'ops_clock_repair_last_at', 'ops_clock_repair_last_preset', 'ops_clock_repair_last_scope', 'ops_clock_repair_last_updated',
            ]);
        }
        flash('success', 'Repair applied: ' . number_format((int) $result['updated']) . ' datetime value(s) shifted (' . $preset . ', scope ' . $scope . ').');
        header('Location: datetime.php#repair');
        exit;
    }

    if ($action === 'clock_shift_clear_preview') {
        unset($_SESSION['ops_clock_shift_preview']);
        flash('success', 'Dry-run preview cleared.');
        header('Location: datetime.php#repair');
        exit;
    }

    flash('error', 'Unknown action.');
    header('Location: datetime.php');
    exit;
}

$health = ops_health_snapshot($pdo);
$clockDetails = ops_clock_details($pdo);
$health['mysql_global_tz'] = $clockDetails['mysql_global_tz'];
$health['mysql_system_tz'] = $clockDetails['mysql_system_tz'];
$clockPreview = $_SESSION['ops_clock_shift_preview'] ?? null;
if (!is_array($clockPreview)) {
    $clockPreview = null;
}
$clockLastAt = setting('ops_clock_repair_last_at', '');
$clockLastPreset = setting('ops_clock_repair_last_preset', '');
$clockLastScope = setting('ops_clock_repair_last_scope', '');
$clockLastUpdated = setting('ops_clock_repair_last_updated', '');
$activeTz = app_timezone();
$selPreset = is_array($clockPreview) ? (string) ($clockPreview['preset'] ?? '-12h') : '-12h';
$selScope = is_array($clockPreview) ? (string) ($clockPreview['scope'] ?? 'joins') : 'joins';

require __DIR__ . '/includes/header.php';
?>
<section class="sa-hero">
    <div>
        <span class="sa-hero-kicker">Platform clock</span>
        <h1>Date &amp; Time</h1>
        <p>Live clock check, timezone lock, and stored-datetime repair — same time Admin / User / Franchise panels me.</p>
    </div>
    <div class="sa-hero-actions">
        <a href="ops.php" class="btn btn-ghost">← Ops Center</a>
    </div>
</section>

<section class="sa-panel" id="check">
    <div class="sa-panel-head">
        <div>
            <h2>Live clock check</h2>
            <p>Phone / browser se compare karo. Jo yahan dikhe wahi panels me dikhna chahiye.</p>
        </div>
        <span class="sa-backup-badge <?= !empty($health['clock_ok']) ? 'is-safe' : 'is-danger' ?>">
            <?= !empty($health['clock_ok']) ? 'PHP ↔ MySQL synced' : 'Clock mismatch' ?>
        </span>
    </div>
    <div class="sa-panel-body">
        <div class="sa-dt-stat-grid">
            <article class="sa-dt-stat">
                <span class="sa-dt-stat-label">Business timezone</span>
                <strong><?= e((string) ($health['timezone'] ?? 'Asia/Kolkata')) ?></strong>
                <small>Offset <?= e((string) ($health['timezone_offset'] ?? '+05:30')) ?></small>
            </article>
            <article class="sa-dt-stat">
                <span class="sa-dt-stat-label">PHP now</span>
                <strong><code><?= e((string) ($health['php_now'] ?? '—')) ?></code></strong>
                <small>php.ini: <?= e((string) ($health['php_ini_timezone'] ?? '—')) ?></small>
            </article>
            <article class="sa-dt-stat">
                <span class="sa-dt-stat-label">MySQL NOW()</span>
                <strong><code><?= e((string) ($health['mysql_now'] ?? '—')) ?></code></strong>
                <small>session <?= e((string) ($health['mysql_session_tz'] ?? '—')) ?></small>
            </article>
            <article class="sa-dt-stat">
                <span class="sa-dt-stat-label">Browser now</span>
                <strong id="saBrowserNow">…</strong>
                <small id="saBrowserHint">Device local time</small>
            </article>
            <article class="sa-dt-stat">
                <span class="sa-dt-stat-label">Panel display</span>
                <strong><?= e((string) ($health['display_12h'] ?? '—')) ?></strong>
                <small>24h: <?= e((string) ($health['display_24h'] ?? '—')) ?></small>
            </article>
            <article class="sa-dt-stat">
                <span class="sa-dt-stat-label">Sample join_date</span>
                <strong><?= $clockDetails['sample_join_display'] !== '' ? e($clockDetails['sample_join_display']) : '—' ?></strong>
                <small><code><?= $clockDetails['sample_join'] !== '' ? e($clockDetails['sample_join']) : '—' ?></code></small>
            </article>
        </div>

        <div class="sa-dt-actions">
            <form method="post">
                <input type="hidden" name="action" value="reapply_timezone">
                <button type="submit" class="btn btn-secondary">Re-sync clock</button>
            </form>
            <a href="#repair" class="btn btn-ghost">Go to repair ↓</a>
        </div>
    </div>
</section>

<form method="post" class="sa-panel" id="timezone">
    <input type="hidden" name="action" value="save_timezone">
    <div class="sa-panel-head">
        <div>
            <h2>App timezone</h2>
            <p>Local + live server ke liye ek hi business clock.</p>
        </div>
    </div>
    <div class="sa-panel-body">
        <div class="sa-form-grid">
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
            </div>
        </div>
        <div class="sa-form-actions">
            <button type="submit" class="btn btn-primary">Save timezone</button>
        </div>
    </div>
</form>

<section class="sa-panel" id="repair">
    <div class="sa-panel-head">
        <div>
            <h2>Datetime repair</h2>
            <p>Stored DB values shift. Pehle dry-run, sample check, phir <code>REPAIR</code> type karke apply.</p>
        </div>
        <span class="sa-backup-badge is-danger">Rewrites DB</span>
    </div>
    <div class="sa-panel-body">
        <?php if ($clockLastAt !== ''): ?>
            <div class="sa-dt-last">
                Last repair
                <strong><?= e(app_datetime($clockLastAt, 'd M Y, H:i')) ?></strong>
                <span><?= e($clockLastPreset) ?> · <?= e($clockLastScope) ?> · <?= e(number_format((int) $clockLastUpdated)) ?> cells</span>
            </div>
        <?php endif; ?>

        <form method="post" class="sa-dt-controls">
            <input type="hidden" name="action" value="clock_shift_preview">
            <div class="form-group">
                <label for="shift_preset">Shift</label>
                <select name="shift_preset" id="shift_preset">
                    <?php foreach (ops_clock_shift_presets() as $pid => $meta): ?>
                        <option value="<?= e($pid) ?>" <?= $selPreset === $pid ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="shift_scope">Tables</label>
                <select name="shift_scope" id="shift_scope">
                    <?php foreach (ops_clock_shift_scopes() as $sid => $slabel): ?>
                        <option value="<?= e($sid) ?>" <?= $selScope === $sid ? 'selected' : '' ?>><?= e($slabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="sa-dt-controls-go">
                <button type="submit" class="btn btn-primary">Dry-run preview</button>
            </div>
        </form>

        <?php if (is_array($clockPreview) && !empty($clockPreview['ok'])): ?>
            <div class="sa-dt-preview">
                <div class="sa-dt-preview-head">
                    <div>
                        <h3>Preview list</h3>
                        <p>
                            <strong><?= number_format((int) $clockPreview['total']) ?></strong> value(s)
                            · <code><?= e((string) $clockPreview['preset']) ?></code>
                            · scope <code><?= e((string) $clockPreview['scope']) ?></code>
                        </p>
                    </div>
                </div>

                <div class="sa-dt-list" role="list">
                    <?php foreach ($clockPreview['rows'] as $r):
                        $hasRows = (int) $r['count'] > 0;
                        ?>
                        <article class="sa-dt-row<?= $hasRows ? '' : ' is-empty' ?>" role="listitem">
                            <div class="sa-dt-row-main">
                                <div class="sa-dt-row-title">
                                    <span class="sa-dt-table"><?= e($r['table']) ?></span>
                                    <span class="sa-dt-col">.<?= e($r['column']) ?></span>
                                </div>
                                <span class="sa-dt-count<?= $hasRows ? '' : ' is-zero' ?>"><?= number_format((int) $r['count']) ?> rows</span>
                            </div>
                            <div class="sa-dt-row-samples">
                                <div class="sa-dt-sample">
                                    <span>Before</span>
                                    <code><?= $r['sample_before'] ? e((string) $r['sample_before']) : '—' ?></code>
                                </div>
                                <span class="sa-dt-arrow" aria-hidden="true">→</span>
                                <div class="sa-dt-sample is-after">
                                    <span>After</span>
                                    <code><?= $r['sample_after'] ? e((string) $r['sample_after']) : '—' ?></code>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <div class="sa-dt-apply">
                    <form method="post" class="sa-dt-apply-form" onsubmit="return confirm('This will rewrite stored datetimes. Continue?');">
                        <input type="hidden" name="action" value="clock_shift_apply">
                        <input type="hidden" name="shift_preset" value="<?= e((string) $clockPreview['preset']) ?>">
                        <input type="hidden" name="shift_scope" value="<?= e((string) $clockPreview['scope']) ?>">
                        <div class="form-group">
                            <label for="confirm_text">Type REPAIR to apply</label>
                            <input type="text" name="confirm_text" id="confirm_text" placeholder="REPAIR" autocomplete="off" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Apply repair</button>
                    </form>
                    <form method="post">
                        <input type="hidden" name="action" value="clock_shift_clear_preview">
                        <button type="submit" class="btn btn-secondary">Clear preview</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<script>
(function () {
    var el = document.getElementById('saBrowserNow');
    var hint = document.getElementById('saBrowserHint');
    if (!el) return;
    function pad(n) { return n < 10 ? '0' + n : String(n); }
    function tick() {
        var d = new Date();
        el.textContent = d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate())
            + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds());
        try {
            var ist = new Intl.DateTimeFormat('en-GB', {
                timeZone: 'Asia/Kolkata',
                year: 'numeric', month: '2-digit', day: '2-digit',
                hour: '2-digit', minute: '2-digit', second: '2-digit',
                hour12: false
            }).format(d);
            hint.textContent = 'Asia/Kolkata: ' + ist;
        } catch (e) {
            hint.textContent = 'Device local time';
        }
    }
    tick();
    setInterval(tick, 1000);
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
