<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/sniper_plan.php';
require_once __DIR__ . '/../includes/features.php';

$pageTitle = 'Reverse Direct Income';

if (!sniper_plan_enabled()) {
    flash('error', 'Sniper plan is off.');
    header('Location: index.php');
    exit;
}

sniper_plan_ensure_schema($pdo);

$today = date('Y-m-d');
$paidDate = trim((string) ($_GET['paid_date'] ?? $_POST['paid_date'] ?? $today));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $paidDate)) {
    $paidDate = $today;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        flash('error', 'Session expired. Please try again.');
        header('Location: direct-income-reverse.php?preview=1&paid_date=' . rawurlencode($paidDate));
        exit;
    }
    $postedDate = trim((string) ($_POST['paid_date'] ?? ''));
    $previewDate = trim((string) ($_POST['preview_date'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $postedDate) || $postedDate !== $previewDate) {
        flash('error', 'Preview this credited date before reversing.');
        header('Location: direct-income-reverse.php?preview=1&paid_date=' . rawurlencode($paidDate));
        exit;
    }
    $result = sniper_plan_reverse_direct_days($pdo, $postedDate, (int) ($_SESSION['admin_id'] ?? 0));
    if (!empty($result['ok'])) {
        log_activity(
            'direct_income_reverse',
            'Reversed Direct income day 1 and day 2 credited on ' . $postedDate
            . ' rows=' . (int) $result['reversed']
            . ' amount=' . $result['amount']
        );
        flash(
            'success',
            'Reversed ' . (int) $result['reversed'] . ' Direct income rows, '
            . currency((float) $result['amount']) . ', for ' . (int) $result['members'] . ' members.'
        );
    } else {
        flash('error', (string) ($result['error'] ?? 'Reverse failed.'));
    }
    header('Location: direct-income-reverse.php?preview=1&paid_date=' . rawurlencode($postedDate));
    exit;
}

$showPreview = isset($_GET['preview']);
$preview = $showPreview ? sniper_plan_preview_direct_reverse($pdo, $paidDate) : null;

require_once __DIR__ . '/../includes/header.php';
?>

<div class="panel">
    <div class="panel-header">
        <div>
            <h2>Reverse Direct Income</h2>
            <p class="tpin-panel-sub">Preview paid Direct income day 1 and day 2 for one credited date, then reverse those rows. Wallet, commission, daily log, and sponsor schedule are updated together. Reversed entries leave the member income list and wallet ledger. The cancelled commission stays in admin. The next morning closing can credit the unpaid days again.</p>
        </div>
    </div>
    <div class="panel-body">
        <form method="get" class="filters">
            <input type="hidden" name="preview" value="1">
            <div class="form-group">
                <label>Credited on</label>
                <input type="date" name="paid_date" value="<?= e($paidDate) ?>" required>
            </div>
            <button type="submit" class="btn btn-primary">Preview reverse</button>
        </form>
    </div>
</div>

<?php if ($showPreview && $preview): ?>
    <?php $sum = $preview['summary']; ?>
    <div class="stats-grid">
        <div class="stat-card">
            <div class="label">Members</div>
            <div class="value"><?= (int) $sum['members'] ?></div>
        </div>
        <div class="stat-card">
            <div class="label">Rows</div>
            <div class="value"><?= (int) $sum['rows'] ?></div>
        </div>
        <div class="stat-card">
            <div class="label">Amount</div>
            <div class="value"><?= currency((float) $sum['amount']) ?></div>
        </div>
        <div class="stat-card">
            <div class="label">Ready</div>
            <div class="value"><?= (int) $sum['ready'] ?></div>
        </div>
        <div class="stat-card">
            <div class="label">Blocked</div>
            <div class="value"><?= (int) $sum['blocked'] ?></div>
        </div>
    </div>

    <div class="panel">
        <div class="panel-header">
            <h2>Preview for <?= e(date('d M Y', strtotime($paidDate))) ?></h2>
        </div>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th>Member</th>
                        <th>From</th>
                        <th>Day</th>
                        <th>Amount</th>
                        <th>Schedule</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$preview['rows']): ?>
                    <tr><td colspan="6">No paid Direct income day 1 or day 2 found for this date.</td></tr>
                <?php else: foreach ($preview['rows'] as $row): ?>
                    <tr>
                        <td>
                            <strong><?= e($row['full_name']) ?></strong>
                            <br><small><?= e($row['member_code']) ?></small>
                        </td>
                        <td>
                            <strong><?= e($row['from_name'] !== '' ? $row['from_name'] : '—') ?></strong>
                            <br><small><?= e($row['from_code']) ?></small>
                        </td>
                        <td>Day <?= (int) $row['day'] ?></td>
                        <td><?= currency((float) $row['amount']) ?></td>
                        <td><?= (int) $row['days_paid'] ?> paid</td>
                        <td>
                            <span class="badge badge-<?= !empty($row['ready']) ? 'success' : 'pending' ?>"><?= !empty($row['ready']) ? 'Ready' : 'Blocked' ?></span>
                            <br><small><?= e($row['reason']) ?></small>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ((int) $sum['rows'] > 0): ?>
        <div class="panel-body">
            <form method="post" onsubmit="return confirm('Reverse Direct income day 1 and day 2 credited on <?= e($paidDate) ?>?');">
                <?= csrf_field() ?>
                <input type="hidden" name="paid_date" value="<?= e($paidDate) ?>">
                <input type="hidden" name="preview_date" value="<?= e($paidDate) ?>">
                <button type="submit" class="btn btn-primary" <?= (int) $sum['blocked'] > 0 ? 'disabled' : '' ?>>Reverse day 1 and day 2</button>
            </form>
            <p class="muted">Reverse only after checking the preview. Blocked rows must be cleared first. This does not run the next payout.</p>
        </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
