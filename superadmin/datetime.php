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
        header('Location: datetime.php#clock');
        exit;
    }

    if ($action === 'reapply_timezone') {
        $tz = app_apply_timezone($pdo, null, true);
        flash('success', 'Clock re-synced. PHP + MySQL session now use ' . $tz . ' (' . app_timezone_mysql_offset($tz) . ').');
        header('Location: datetime.php#clock');
        exit;
    }

    if ($action === 'fix_wrong_dates') {
        $result = ops_clock_wrong_dates_apply($pdo);
        unset($_SESSION['ops_clock_shift_preview']);
        if (!$result['ok']) {
            flash('error', $result['error'] !== '' ? $result['error'] : 'Dates could not be fixed.');
            header('Location: datetime.php');
            exit;
        }
        $updated = (int) $result['updated'];
        if ($updated > 0 && function_exists('feature_audit_log')) {
            feature_audit_log($pdo, 'ops_clock_repair', 'Corrected ' . $updated . ' wrong datetime value(s)', $before, [
                'ops_clock_repair_last_at', 'ops_clock_repair_last_preset', 'ops_clock_repair_last_scope', 'ops_clock_repair_last_updated',
            ]);
        }
        if ($updated > 0) {
            flash('success', $updated === 1 ? '1 date fixed.' : $updated . ' dates fixed.');
        } else {
            flash('success', 'No wrong dates left to fix.');
        }
        header('Location: datetime.php');
        exit;
    }

    flash('error', 'Unknown action.');
    header('Location: datetime.php');
    exit;
}

$health = ops_health_snapshot($pdo);
$clockDetails = ops_clock_details($pdo);
$wrongDates = ops_clock_wrong_dates_preview($pdo);
$wrongTotal = (int) ($wrongDates['total'] ?? 0);
$clockLastAt = setting('ops_clock_repair_last_at', '');
$clockLastUpdated = setting('ops_clock_repair_last_updated', '');
$activeTz = app_timezone();
$clockOk = !empty($health['clock_ok']);

require __DIR__ . '/includes/header.php';
?>
<section class="sa-hero">
    <div>
        <span class="sa-hero-kicker">Platform clock</span>
        <h1>Date &amp; Time</h1>
        <p>Wrong dates appear here. One button corrects them.</p>
    </div>
    <div class="sa-hero-actions">
        <a href="ops.php" class="btn btn-ghost">← Ops Center</a>
    </div>
</section>

<section class="sa-panel" id="repair">
    <div class="sa-panel-head">
        <div>
            <h2>Wrong dates</h2>
            <p>The page checks dates as soon as it opens. A corrected entry does not appear again.</p>
        </div>
        <span class="sa-backup-badge <?= $wrongTotal > 0 ? 'is-danger' : 'is-safe' ?>">
            <?= $wrongTotal > 0 ? number_format($wrongTotal) . ' to fix' : 'All clear' ?>
        </span>
    </div>
    <div class="sa-panel-body">
        <div class="sa-dt-now">
            <div>
                <span>Panel time</span>
                <strong><?= e((string) ($health['display_12h'] ?? '—')) ?></strong>
            </div>
            <div>
                <span>Clock</span>
                <strong class="<?= $clockOk ? 'is-ok' : 'is-bad' ?>"><?= $clockOk ? 'Synced' : 'Mismatch' ?></strong>
            </div>
            <a href="datetime.php" class="btn btn-secondary">Check again</a>
        </div>

        <?php if ($clockLastAt !== ''): ?>
            <div class="sa-dt-last">
                Last fix
                <strong><?= e(app_datetime($clockLastAt, 'd M Y, H:i')) ?></strong>
                <span><?= e(number_format((int) $clockLastUpdated)) ?> date(s)</span>
            </div>
        <?php endif; ?>

        <?php if ($wrongTotal === 0): ?>
            <div class="sa-dt-empty sa-dt-empty-block">No wrong dates found. Corrected entries are not listed again.</div>
        <?php else: ?>
            <div class="sa-dt-list sa-dt-list-plain" role="list">
                <?php foreach ($wrongDates['rows'] as $r): ?>
                    <article class="sa-dt-row" role="listitem">
                        <div class="sa-dt-row-main">
                            <div class="sa-dt-row-title">
                                <span class="sa-dt-table"><?= e((string) $r['label']) ?></span>
                                <span class="sa-dt-col"><?= e(ops_clock_field_label((string) $r['table'], (string) $r['column'])) ?></span>
                            </div>
                        </div>
                        <div class="sa-dt-row-samples">
                            <div class="sa-dt-sample">
                                <span>Wrong</span>
                                <strong><?= e(app_datetime((string) $r['sample_before'])) ?></strong>
                                <code><?= e((string) $r['sample_before']) ?></code>
                            </div>
                            <span class="sa-dt-arrow" aria-hidden="true">→</span>
                            <div class="sa-dt-sample is-fixed">
                                <span>Will become</span>
                                <strong><?= e(app_datetime((string) $r['sample_after'])) ?></strong>
                                <code><?= e((string) $r['sample_after']) ?></code>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <form method="post" class="sa-dt-fixbar" onsubmit="return confirm('<?= $wrongTotal === 1 ? 'This wrong date will be corrected.' : 'These wrong dates will be corrected.' ?> Continue?');">
                <input type="hidden" name="action" value="fix_wrong_dates">
                <button type="submit" class="btn btn-primary">Fix <?= $wrongTotal === 1 ? 'this date' : 'these dates' ?></button>
            </form>
        <?php endif; ?>
    </div>
</section>

<details class="sa-panel sa-dt-advanced" id="clock">
    <summary class="sa-panel-head">
        <div>
            <h2>Clock &amp; timezone</h2>
            <p>Open this only when the time does not match.</p>
        </div>
    </summary>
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
                <span class="sa-dt-stat-label">Latest join</span>
                <strong><?= $clockDetails['sample_join_display'] !== '' ? e($clockDetails['sample_join_display']) : '—' ?></strong>
                <small><code><?= $clockDetails['sample_join'] !== '' ? e($clockDetails['sample_join']) : '—' ?></code></small>
            </article>
        </div>

        <div class="sa-dt-actions">
            <form method="post">
                <input type="hidden" name="action" value="reapply_timezone">
                <button type="submit" class="btn btn-secondary">Re-sync clock</button>
            </form>
        </div>

        <form method="post" class="sa-dt-tz-form">
            <input type="hidden" name="action" value="save_timezone">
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
            <button type="submit" class="btn btn-primary">Save timezone</button>
        </form>
    </div>
</details>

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
