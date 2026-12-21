<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/sniper_plan.php';
require_once __DIR__ . '/../includes/report_helpers.php';

$pageTitle = 'Sniper Plan Report';

if (!sniper_plan_enabled()) {
    flash('error', 'Sniper plan is off.');
    header('Location: reports.php');
    exit;
}

sniper_plan_ensure_schema($pdo);
$tab = (string) ($_GET['tab'] ?? 'sponsor');
if (!in_array($tab, ['sponsor', 'salary', 'repurchase'], true)) {
    $tab = 'sponsor';
}
$q = trim((string) ($_GET['q'] ?? ''));

$sponsorRows = [];
$salaryRows = [];
$repurchaseRows = [];

if ($tab === 'sponsor') {
    $sql = "
        SELECT s.*, sm.member_id AS sponsor_code, sm.full_name AS sponsor_name,
               fm.member_id AS from_code, fm.full_name AS from_name
        FROM sniper_sponsor_schedule s
        INNER JOIN members sm ON sm.id = s.sponsor_id
        INNER JOIN members fm ON fm.id = s.from_member_id
    ";
    $params = [];
    if ($q !== '') {
        $sql .= " WHERE sm.member_id LIKE ? OR sm.full_name LIKE ? OR fm.member_id LIKE ? OR fm.full_name LIKE ?";
        $like = '%' . $q . '%';
        $params = [$like, $like, $like, $like];
    }
    $sql .= " ORDER BY s.status ASC, s.next_pay_date ASC, s.id DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $sponsorRows = $stmt->fetchAll();
} elseif ($tab === 'salary') {
    $sql = "
        SELECT a.*, m.member_id AS code, m.full_name
        FROM sniper_salary_awards a
        INNER JOIN members m ON m.id = a.member_id
    ";
    $params = [];
    if ($q !== '') {
        $sql .= " WHERE m.member_id LIKE ? OR m.full_name LIKE ? OR a.slab_key LIKE ?";
        $like = '%' . $q . '%';
        $params = [$like, $like, $like];
    }
    $sql .= " ORDER BY a.status ASC, a.next_pay_date ASC, a.id DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $salaryRows = $stmt->fetchAll();
} else {
    $sql = "
        SELECT sp.*, m.member_id AS code, m.full_name, m.status AS member_status
        FROM sniper_member_plan sp
        INNER JOIN members m ON m.id = sp.member_id
    ";
    $params = [];
    if ($q !== '') {
        $sql .= " WHERE m.member_id LIKE ? OR m.full_name LIKE ?";
        $like = '%' . $q . '%';
        $params = [$like, $like];
    }
    $sql .= " ORDER BY sp.income_paused DESC, sp.repurchase_due_at ASC, sp.member_id ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $repurchaseRows = $stmt->fetchAll();
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="panel tpin-panel">
    <div class="panel-header">
        <div>
            <h2>Sniper Plan Report</h2>
            <p class="tpin-panel-sub">Sponsor schedule, salary awards and repurchase window</p>
        </div>
    </div>
    <div class="panel-body">
        <div class="tpin-gen-grid" style="margin-bottom:1rem">
            <a class="btn <?= $tab === 'sponsor' ? 'btn-primary' : 'btn-outline' ?>" href="report-sniper.php?tab=sponsor">Sponsor schedule</a>
            <a class="btn <?= $tab === 'salary' ? 'btn-primary' : 'btn-outline' ?>" href="report-sniper.php?tab=salary">Salary awards</a>
            <a class="btn <?= $tab === 'repurchase' ? 'btn-primary' : 'btn-outline' ?>" href="report-sniper.php?tab=repurchase">Repurchase due</a>
        </div>
        <form class="filters" method="get">
            <input type="hidden" name="tab" value="<?= e($tab) ?>">
            <div class="form-group">
                <label>Search</label>
                <input type="text" name="q" value="<?= e($q) ?>" placeholder="Member ID or name">
            </div>
            <button type="submit" class="btn btn-primary">Filter</button>
        </form>
    </div>

    <div class="table-wrap">
        <?php if ($tab === 'sponsor'): ?>
        <table class="data">
            <thead>
                <tr>
                    <th>Sponsor</th>
                    <th>From</th>
                    <th>Daily</th>
                    <th>Paid days</th>
                    <th>Next pay</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$sponsorRows): ?>
                <tr><td colspan="6">No sponsor schedules found.</td></tr>
            <?php else: foreach ($sponsorRows as $r): ?>
                <tr>
                    <td><?= e(($r['sponsor_name'] ?: '—') . ' · ' . ($r['sponsor_code'] ?: '#' . $r['sponsor_id'])) ?></td>
                    <td><?= e(($r['from_name'] ?: '—') . ' · ' . ($r['from_code'] ?: '#' . $r['from_member_id'])) ?></td>
                    <td><?= currency((float) $r['daily_amount']) ?></td>
                    <td><?= (int) $r['days_paid'] ?> / <?= (int) $r['days_total'] ?></td>
                    <td><?= e((string) $r['next_pay_date']) ?></td>
                    <td><?= e(ucfirst((string) $r['status'])) ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
        <?php elseif ($tab === 'salary'): ?>
        <table class="data">
            <thead>
                <tr>
                    <th>Member</th>
                    <th>Slab</th>
                    <th>Weekly</th>
                    <th>Weeks paid</th>
                    <th>Next pay</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$salaryRows): ?>
                <tr><td colspan="6">No salary awards found.</td></tr>
            <?php else: foreach ($salaryRows as $r): ?>
                <tr>
                    <td><?= e(($r['full_name'] ?: '—') . ' · ' . ($r['code'] ?: '#' . $r['member_id'])) ?></td>
                    <td><?= e((string) $r['slab_key']) ?></td>
                    <td><?= currency((float) $r['weekly_amount']) ?></td>
                    <td><?= (int) $r['weeks_paid'] ?> / <?= (int) $r['weeks_total'] ?></td>
                    <td><?= e((string) $r['next_pay_date']) ?></td>
                    <td><?= e(ucfirst((string) $r['status'])) ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
        <?php else: ?>
        <table class="data">
            <thead>
                <tr>
                    <th>Member</th>
                    <th>Principal</th>
                    <th>Rate</th>
                    <th>Levels open</th>
                    <th>Due</th>
                    <th>Valid until</th>
                    <th>Income</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$repurchaseRows): ?>
                <tr><td colspan="7">No plan rows found.</td></tr>
            <?php else: foreach ($repurchaseRows as $r): ?>
                <tr>
                    <td><?= e(($r['full_name'] ?: '—') . ' · ' . ($r['code'] ?: '#' . $r['member_id'])) ?></td>
                    <td><?= currency((float) $r['principal_amount']) ?></td>
                    <td><?= e(rtrim(rtrim(number_format((float) $r['margin_rate'], 4, '.', ''), '0'), '.')) ?>%</td>
                    <td><?= (int) $r['levels_open'] ?></td>
                    <td><?= e((string) ($r['repurchase_due_at'] ?: '—')) ?></td>
                    <td><?= e((string) ($r['repurchase_ok_until'] ?: '—')) ?></td>
                    <td><?= (int) $r['income_paused'] === 1 ? 'Paused' : 'Active' ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
