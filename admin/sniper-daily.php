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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        flash('error', 'Session expired. Please try again.');
        header('Location: sniper-daily.php');
        exit;
    }
    $earnDate = trim((string) ($_POST['earn_date'] ?? date('Y-m-d')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $earnDate)) {
        flash('error', 'Enter a valid payout date.');
        header('Location: sniper-daily.php');
        exit;
    }
    try {
        $stats = sniper_plan_run_daily($pdo, $earnDate);
        feature_save($pdo, 'sniper_daily_last_run_at', date('Y-m-d H:i:s'));
        feature_save($pdo, 'sniper_daily_last_date', $earnDate);
        $message = 'trade=' . $stats['trade']
            . ' sponsor=' . $stats['sponsor']
            . ' level=' . $stats['level']
            . ' salary=' . $stats['salary']
            . ' members=' . $stats['members'];
        feature_save($pdo, 'sniper_daily_last_message', $message);
        log_activity('sniper_daily', 'Daily payout ' . $earnDate . ' ' . $message);
        flash('success', 'Daily payout finished for ' . $earnDate . '. Trade ' . currency($stats['trade'])
            . ', Sponsor ' . currency($stats['sponsor'])
            . ', Level ' . currency($stats['level'])
            . ', Salary ' . currency($stats['salary']) . '.');
    } catch (Throwable $e) {
        flash('error', 'Daily payout failed: ' . $e->getMessage());
    }
    header('Location: sniper-daily.php');
    exit;
}

$lastAt = setting('sniper_daily_last_run_at', '');
$lastDate = setting('sniper_daily_last_date', '');
$lastMsg = setting('sniper_daily_last_message', '');
$today = date('Y-m-d');

require_once __DIR__ . '/../includes/header.php';
?>

<div class="panel">
    <div class="panel-header">
        <div>
            <h2>Daily Payout</h2>
            <p class="tpin-panel-sub">Credits trade margin, sponsor income, level ROI and salary. Safe to run again for the same date.</p>
        </div>
    </div>
    <div class="panel-body">
        <div class="stats-grid">
            <div class="stat-card accent">
                <div class="label">Last run</div>
                <div class="value" style="font-size:1.05rem"><?= $lastAt !== '' ? e($lastAt) : 'Not run yet' ?></div>
            </div>
            <div class="stat-card">
                <div class="label">Payout date</div>
                <div class="value" style="font-size:1.05rem"><?= $lastDate !== '' ? e($lastDate) : '—' ?></div>
            </div>
            <div class="stat-card">
                <div class="label">Today</div>
                <div class="value" style="font-size:1.05rem"><?= e($today) ?></div>
            </div>
        </div>
        <?php if ($lastMsg !== ''): ?>
            <p class="muted" style="margin:0.85rem 0 0"><?= e($lastMsg) ?></p>
        <?php endif; ?>

        <form method="post" class="filters" style="align-items:flex-end;margin-top:1rem" onsubmit="return confirm('Run daily payout for this date?');">
            <?= csrf_field() ?>
            <div class="form-group">
                <label>Earn date</label>
                <input type="date" name="earn_date" value="<?= e($today) ?>" required>
            </div>
            <button type="submit" class="btn btn-primary">Run daily payout</button>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
