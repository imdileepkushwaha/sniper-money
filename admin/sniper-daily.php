<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/sniper_plan.php';
require_once __DIR__ . '/../includes/features.php';

$pageTitle = 'Daily Payout';

if (!sniper_plan_enabled()) {
    flash('error', 'Sniper plan is off.');
    header('Location: index.php');
    exit;
}

sniper_plan_ensure_schema($pdo);

$today = date('Y-m-d');
$earnDate = trim((string) ($_GET['earn_date'] ?? $_POST['earn_date'] ?? $today));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $earnDate)) {
    $earnDate = $today;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['action'] ?? '') === 'direct_income') {
    if (!csrf_verify()) {
        flash('error', 'Session expired. Please try again.');
        header('Location: sniper-daily.php');
        exit;
    }
    $turnOn = (string) ($_POST['direct_income'] ?? '') === 'on';
    sniper_plan_set_direct_income_enabled($pdo, $turnOn);
    log_activity('direct_income_switch', $turnOn ? 'Direct income turned on' : 'Direct income turned off');
    flash('success', $turnOn
        ? 'Direct income is on. The next daily payout will credit one pending day.'
        : 'Direct income is off. Daily payout will skip Direct income until it is turned on.');
    header('Location: sniper-daily.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        flash('error', 'Session expired. Please try again.');
        header('Location: sniper-daily.php?preview=1&earn_date=' . rawurlencode($earnDate));
        exit;
    }
    $postedDate = trim((string) ($_POST['earn_date'] ?? ''));
    $previewDate = trim((string) ($_POST['preview_date'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $postedDate) || $postedDate !== $previewDate) {
        flash('error', 'Preview this payout date before running it.');
        header('Location: sniper-daily.php?preview=1&earn_date=' . rawurlencode($earnDate));
        exit;
    }
    try {
        $stats = sniper_plan_run_daily($pdo, $postedDate);
        feature_save($pdo, 'sniper_daily_last_run_at', date('Y-m-d H:i:s'));
        feature_save($pdo, 'sniper_daily_last_date', $postedDate);
        $message = 'trade=' . $stats['trade']
            . ' sponsor=' . $stats['sponsor']
            . ' level=' . $stats['level']
            . ' salary=' . $stats['salary']
            . ' members=' . $stats['members']
            . ' direct=' . (sniper_plan_direct_income_enabled() ? 'on' : 'off');
        feature_save($pdo, 'sniper_daily_last_message', $message);
        log_activity('sniper_daily', 'Daily payout ' . $postedDate . ' ' . $message);
        flash('success', 'Daily payout finished for ' . $postedDate . '. Trade ' . currency($stats['trade'])
            . ', Sponsor ' . currency($stats['sponsor'])
            . ', Level ' . currency($stats['level'])
            . ', Salary ' . currency($stats['salary']) . '.');
    } catch (Throwable $e) {
        flash('error', 'Daily payout failed: ' . $e->getMessage());
    }
    header('Location: sniper-daily.php?preview=1&earn_date=' . rawurlencode($postedDate) . '&status=not_received');
    exit;
}

$lastAt = setting('sniper_daily_last_run_at', '');
$lastDate = setting('sniper_daily_last_date', '');
$lastMsg = setting('sniper_daily_last_message', '');
$directIncomeOn = sniper_plan_direct_income_enabled();
$directChangedAt = setting('sniper_direct_income_changed_at', '');
$directDue = sniper_plan_direct_due_count($pdo, $today);
$tomorrow = date('Y-m-d', strtotime($today . ' +1 day'));
$directDueTomorrow = sniper_plan_direct_due_count($pdo, $tomorrow);
$showPreview = isset($_GET['preview']) || isset($_GET['status']) || isset($_GET['q']);
$statusFilter = (string) ($_GET['status'] ?? 'not_received');
if (!in_array($statusFilter, ['all', 'not_received', 'received', 'skipped'], true)) {
    $statusFilter = 'not_received';
}
$q = trim((string) ($_GET['q'] ?? ''));

$preview = null;
$visibleRows = [];
if ($showPreview) {
    $preview = sniper_plan_preview_daily($pdo, $earnDate);
    foreach ($preview['rows'] as $row) {
        if ($statusFilter !== 'all' && ($row['state'] ?? '') !== $statusFilter) {
            continue;
        }
        if ($q !== '') {
            $hay = strtolower(($row['member_code'] ?? '') . ' ' . ($row['full_name'] ?? ''));
            if (!str_contains($hay, strtolower($q))) {
                continue;
            }
        }
        $visibleRows[] = $row;
    }
}

$previewUrl = static function (array $extra = []) use ($earnDate, $statusFilter, $q): string {
    $query = array_merge([
        'preview' => '1',
        'earn_date' => $earnDate,
        'status' => $statusFilter,
    ], $extra);
    if ($q !== '' && !array_key_exists('q', $extra)) {
        $query['q'] = $q;
    }
    if (($query['q'] ?? '') === '') {
        unset($query['q']);
    }
    return 'sniper-daily.php?' . http_build_query($query);
};

require_once __DIR__ . '/../includes/header.php';
?>

<div class="panel sdp-panel">
    <div class="panel-header">
        <div>
            <h2>Daily Payout</h2>
            <p class="tpin-panel-sub">Preview first to see who already received Daily ROI and who is still pending. Then run payout for that date. Direct income for a day is credited on the next morning closing. While Direct income is off, that closing skips Direct income and leaves the pending days unpaid.</p>
        </div>
    </div>
    <div class="panel-body">
        <div class="stats-grid">
            <div class="stat-card accent">
                <div class="label">Last run</div>
                <div class="value sdp-stat-value"><?= $lastAt !== '' ? e(str_replace(' ', ' · ', $lastAt)) : 'Not run yet' ?></div>
            </div>
            <div class="stat-card">
                <div class="label">Payout date</div>
                <div class="value sdp-stat-value"><?= $lastDate !== '' ? e($lastDate) : '—' ?></div>
            </div>
            <div class="stat-card">
                <div class="label">Today</div>
                <div class="value sdp-stat-value"><?= e($today) ?></div>
            </div>
        </div>
        <?php if ($lastMsg !== ''): ?>
            <p class="muted sdp-last-msg"><?= e($lastMsg) ?></p>
        <?php endif; ?>

        <div class="panel" style="margin-top:16px;">
            <div class="panel-header">
                <div>
                    <h2>Direct income</h2>
                    <p class="tpin-panel-sub">
                        <?php if ($directIncomeOn): ?>
                            Direct income is on. Each daily payout credits one pending Direct income day. Daily ROI, level income, and salary keep running.
                        <?php else: ?>
                            Direct income is off. Daily payout skips Direct income until you turn it on. Pending days stay unpaid. Daily ROI, level income, and salary keep running.
                        <?php endif; ?>
                        <?php if ($directChangedAt !== ''): ?>
                            Last changed <?= e($directChangedAt) ?>.
                        <?php endif; ?>
                    </p>
                </div>
                <span class="badge badge-<?= $directIncomeOn ? 'success' : 'pending' ?>"><?= $directIncomeOn ? 'On' : 'Off' ?></span>
            </div>
            <div class="panel-body">
                <p class="muted">
                    Pending Direct income schedules for today <?= e($today) ?>: <?= (int) $directDue ?>.
                    Pending for tomorrow <?= e($tomorrow) ?>: <?= (int) $directDueTomorrow ?>.
                    <?php if (!$directIncomeOn): ?>
                        Tomorrow's closing will not credit Direct income while this stays off.
                    <?php endif; ?>
                </p>
                <form method="post" onsubmit="return confirm('<?= $directIncomeOn ? 'Turn Direct income off? Daily payout will skip Direct income until you turn it on.' : 'Turn Direct income on? The next daily payout will credit one pending day.' ?>');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="direct_income">
                    <input type="hidden" name="direct_income" value="<?= $directIncomeOn ? 'off' : 'on' ?>">
                    <button type="submit" class="btn btn-primary"><?= $directIncomeOn ? 'Turn Direct income off' : 'Turn Direct income on' ?></button>
                </form>
            </div>
        </div>

        <ol class="sdp-steps">
            <li class="<?= $showPreview ? 'is-done' : 'is-current' ?>">1. Choose date</li>
            <li class="<?= $showPreview ? 'is-current' : '' ?>">2. Preview members</li>
            <li>3. Run payout</li>
        </ol>

        <form method="get" class="filters sdp-preview-form">
            <input type="hidden" name="preview" value="1">
            <div class="form-group">
                <label>Earn date</label>
                <input type="date" name="earn_date" value="<?= e($earnDate) ?>" required>
            </div>
            <div class="form-group">
                <label>Show</label>
                <select name="status">
                    <option value="not_received" <?= $statusFilter === 'not_received' ? 'selected' : '' ?>>Not received</option>
                    <option value="received" <?= $statusFilter === 'received' ? 'selected' : '' ?>>Received</option>
                    <option value="skipped" <?= $statusFilter === 'skipped' ? 'selected' : '' ?>>Skipped</option>
                    <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All members</option>
                </select>
            </div>
            <div class="form-group">
                <label>Search</label>
                <input type="text" name="q" value="<?= e($q) ?>" placeholder="Member ID or name">
            </div>
            <button type="submit" class="btn btn-primary">Preview payout</button>
        </form>
    </div>
</div>

<?php if ($showPreview && $preview): ?>
    <?php $sum = $preview['summary']; ?>
    <div class="stats-grid sdp-summary">
        <div class="stat-card">
            <div class="label">Checked</div>
            <div class="value"><?= (int) $sum['checked'] ?></div>
        </div>
        <div class="stat-card">
            <div class="label">Received</div>
            <div class="value"><?= (int) $sum['received'] ?></div>
        </div>
        <div class="stat-card accent">
            <div class="label">Not received</div>
            <div class="value"><?= (int) $sum['not_received'] ?></div>
        </div>
        <div class="stat-card">
            <div class="label">Pending ROI</div>
            <div class="value"><?= currency((float) $sum['pending_amount']) ?></div>
        </div>
    </div>

    <div class="panel">
        <div class="panel-header sdp-result-head">
            <div>
                <h2>Preview for <?= e(date('d M Y', strtotime($earnDate))) ?></h2>
                <p class="tpin-panel-sub">
                    <?= (int) $sum['not_received'] ?> member<?= (int) $sum['not_received'] === 1 ? '' : 's' ?> still pending,
                    <?= currency((float) $sum['paid_amount']) ?> already credited.
                    Skipped: <?= (int) $sum['skipped'] ?>.
                </p>
            </div>
            <div class="sdp-filters">
                <a class="sdp-chip <?= $statusFilter === 'not_received' ? 'is-active' : '' ?>" href="<?= e($previewUrl(['status' => 'not_received'])) ?>">Not received</a>
                <a class="sdp-chip <?= $statusFilter === 'received' ? 'is-active' : '' ?>" href="<?= e($previewUrl(['status' => 'received'])) ?>">Received</a>
                <a class="sdp-chip <?= $statusFilter === 'skipped' ? 'is-active' : '' ?>" href="<?= e($previewUrl(['status' => 'skipped'])) ?>">Skipped</a>
                <a class="sdp-chip <?= $statusFilter === 'all' ? 'is-active' : '' ?>" href="<?= e($previewUrl(['status' => 'all'])) ?>">All</a>
            </div>
        </div>
        <div class="table-wrap">
            <table class="data sdp-table">
                <thead>
                    <tr>
                        <th>Member</th>
                        <th>Principal</th>
                        <th>ROI</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$visibleRows): ?>
                    <tr><td colspan="4">No members match this preview filter.</td></tr>
                <?php else: foreach ($visibleRows as $row): ?>
                    <?php
                    $badge = $row['state'] === 'received' ? 'paid' : ($row['state'] === 'not_received' ? 'pending' : 'inactive');
                    $badgeLabel = $row['state'] === 'received' ? 'Received' : ($row['state'] === 'not_received' ? 'Not received' : 'Skipped');
                    $rateLabel = rtrim(rtrim(number_format((float) $row['rate'], 4, '.', ''), '0'), '.') . '%';
                    $investedLabel = $row['invested_on'] !== '' ? date('d M Y', strtotime($row['invested_on'])) : '—';
                    ?>
                    <tr>
                        <td>
                            <a href="member-view.php?id=<?= (int) $row['id'] ?>"><?= e($row['full_name']) ?></a>
                            <br><small><?= e($row['member_code']) ?></small>
                            <br><small>Invested <?= e($investedLabel) ?></small>
                        </td>
                        <td>
                            <?= currency((float) $row['principal']) ?>
                            <br><small><?= e($rateLabel) ?></small>
                        </td>
                        <td><?= currency((float) ($row['state'] === 'skipped' ? $row['expected'] : $row['amount'])) ?></td>
                        <td>
                            <span class="badge badge-<?= e($badge) ?>"><?= e($badgeLabel) ?></span>
                            <br><small><?= e($row['reason']) ?></small>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <div class="panel-body sdp-run-bar">
            <form method="post" onsubmit="return confirm('Run daily payout for <?= e($earnDate) ?>? Pending Daily ROI will be credited.');">
                <?= csrf_field() ?>
                <input type="hidden" name="earn_date" value="<?= e($earnDate) ?>">
                <input type="hidden" name="preview_date" value="<?= e($earnDate) ?>">
                <button type="submit" class="btn btn-primary">Run daily payout</button>
            </form>
            <p class="muted">Run only after checking the preview. The same date can be run again safely. Already credited members are skipped. <?= $directIncomeOn ? 'Direct income is on, so this run credits one pending Direct income day.' : 'Direct income is off, so this run will not credit Direct income.' ?></p>
        </div>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
