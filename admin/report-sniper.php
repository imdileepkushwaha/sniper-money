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
    $sql .= " ORDER BY sp.last_invest_at ASC, sp.member_id ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $repurchaseRows = $stmt->fetchAll();
}

$today = date('Y-m-d');
$stats = [];
if ($tab === 'sponsor') {
    $active = 0;
    $daily = 0.0;
    $dueToday = 0;
    foreach ($sponsorRows as $row) {
        if (strtolower((string) $row['status']) === 'active') {
            $active++;
            $daily += (float) $row['daily_amount'];
            if (sniper_plan_direct_income_enabled() && (string) $row['next_pay_date'] !== '' && (string) $row['next_pay_date'] <= sniper_plan_direct_through_date($today)) {
                $dueToday++;
            }
        }
    }
    $stats = [
        ['Sponsor schedules', (string) count($sponsorRows), 'Matching rows', 'g-blue', 'users'],
        ['Active', (string) $active, 'Still paying', 'g-green', 'check'],
        ['Daily payout', currency($daily), 'Active schedules', 'g-orange', 'cash'],
        ['Due today', (string) $dueToday, sniper_plan_direct_income_enabled() ? 'Pays on the next morning closing' : 'Direct income is off', 'g-navy', 'clock'],
    ];
} elseif ($tab === 'salary') {
    $active = 0;
    $weekly = 0.0;
    $dueToday = 0;
    foreach ($salaryRows as $row) {
        if (strtolower((string) $row['status']) === 'active') {
            $active++;
            $weekly += (float) $row['weekly_amount'];
            if ((string) $row['next_pay_date'] !== '' && (string) $row['next_pay_date'] <= $today) {
                $dueToday++;
            }
        }
    }
    $stats = [
        ['Salary awards', (string) count($salaryRows), 'Matching rows', 'g-blue', 'users'],
        ['Active', (string) $active, 'Still paying', 'g-green', 'check'],
        ['Weekly payout', currency($weekly), 'Active awards', 'g-orange', 'cash'],
        ['Due today', (string) $dueToday, 'Next pay date reached', 'g-navy', 'clock'],
    ];
} else {
    $openNow = 0;
    $locked = 0;
    $principal = 0.0;
    foreach ($repurchaseRows as $row) {
        $principal += (float) $row['principal_amount'];
        $state = sniper_plan_retopup_state($row);
        if (!empty($state['unlocked'])) {
            $openNow++;
        } else {
            $locked++;
        }
    }
    $stats = [
        ['Plan members', (string) count($repurchaseRows), 'Matching rows', 'g-blue', 'users'],
        ['Retopup open', (string) $openNow, 'Package ROI complete', 'g-green', 'check'],
        ['Retopup locked', (string) $locked, 'Waiting for package ROI', 'g-orange', 'clock'],
        ['Principal', strip_tags(currency($principal)), 'Active fund total', 'g-navy', 'cash'],
    ];
}

$icons = [
    'users' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>',
    'check' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 6L9 17l-5-5"/></svg>',
    'cash' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="6" width="20" height="12" rx="2"/><path d="M2 10h20"/></svg>',
    'clock' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
];

$tabMeta = [
    'sponsor' => ['Sponsor schedule', sniper_plan_direct_income_enabled() ? 'Direct income for a day is credited on the next morning closing' : 'Direct income is off. Pending days stay unpaid until it is turned on', 'is-blue'],
    'salary' => ['Salary awards', 'Weekly salary slabs and remaining weeks', 'is-gold'],
    'repurchase' => ['Retopup window', 'Last invest, principal, and Daily ROI progress', 'is-coral'],
];
$head = $tabMeta[$tab];
$queryBase = 'report-sniper.php?tab=' . rawurlencode($tab);

require_once __DIR__ . '/../includes/header.php';

$memberCell = static function (int $id, string $name, string $code): string {
    $label = $name !== '' ? $name : '—';
    $mid = $code !== '' ? $code : ('#' . $id);
    return '<a class="rpt-member" href="member-view.php?id=' . $id . '"><strong>' . e($label) . '</strong><small>' . e($mid) . '</small></a>';
};
$dateCell = static function (?string $value): string {
    $value = trim((string) $value);
    if ($value === '' || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') {
        return '—';
    }
    return e(app_datetime($value, 'd M Y'));
};
$progressCell = static function (int $done, int $total): string {
    $pct = $total > 0 ? max(0, min(100, (int) round(($done / $total) * 100))) : 0;
    return '<div class="snr-progress"><span>' . $done . ' / ' . $total . '</span><b><i style="width:' . $pct . '%"></i></b></div>';
};
?>

<div class="snr-page">
    <div class="rpt-stats">
        <?php foreach ($stats as $stat): ?>
        <article class="rpt-stat <?= e($stat[3]) ?>">
            <span class="rpt-stat-ico"><?= $icons[$stat[4]] ?></span>
            <div>
                <span class="rpt-stat-label"><?= e($stat[0]) ?></span>
                <strong class="<?= strlen(strip_tags($stat[1])) > 10 ? 'is-sm' : '' ?>"><?= $stat[1] ?></strong>
                <small><?= e($stat[2]) ?></small>
            </div>
        </article>
        <?php endforeach; ?>
    </div>

    <section class="rpt-panel">
        <div class="rpt-panel-head <?= e($head[2]) ?>">
            <div class="rpt-panel-main">
                <span class="rpt-panel-ico"><?= $icons[$tab === 'repurchase' ? 'clock' : ($tab === 'salary' ? 'cash' : 'users')] ?></span>
                <div>
                    <span class="rpt-kicker">Sniper plan</span>
                    <h2><?= e($head[0]) ?></h2>
                </div>
            </div>
            <span class="snr-count"><?= $tab === 'sponsor' ? count($sponsorRows) : ($tab === 'salary' ? count($salaryRows) : count($repurchaseRows)) ?> rows</span>
        </div>

        <div class="snr-toolbar">
            <nav class="snr-tabs" aria-label="Sniper report tabs">
                <a class="<?= $tab === 'sponsor' ? 'is-on' : '' ?>" href="report-sniper.php?tab=sponsor<?= $q !== '' ? '&q=' . rawurlencode($q) : '' ?>">Sponsor schedule</a>
                <a class="<?= $tab === 'salary' ? 'is-on' : '' ?>" href="report-sniper.php?tab=salary<?= $q !== '' ? '&q=' . rawurlencode($q) : '' ?>">Salary awards</a>
                <a class="<?= $tab === 'repurchase' ? 'is-on' : '' ?>" href="report-sniper.php?tab=repurchase<?= $q !== '' ? '&q=' . rawurlencode($q) : '' ?>">Retopup</a>
            </nav>
            <form class="snr-search" method="get">
                <input type="hidden" name="tab" value="<?= e($tab) ?>">
                <input type="search" name="q" value="<?= e($q) ?>" placeholder="Member ID or name" aria-label="Search member">
                <button type="submit" class="btn btn-primary">Search</button>
                <?php if ($q !== ''): ?>
                    <a class="btn btn-outline" href="<?= e($queryBase) ?>">Clear</a>
                <?php endif; ?>
            </form>
        </div>
        <p class="snr-help"><?= e($head[1]) ?><?= $q !== '' ? ' · Filtered by “' . e($q) . '”' : '' ?></p>

        <div class="rpt-table-wrap">
            <?php if ($tab === 'sponsor'): ?>
            <table class="rpt-table">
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
                    <tr><td colspan="6"><div class="rpt-empty"><strong>No sponsor schedules found</strong><p>Try another member ID or name.</p></div></td></tr>
                <?php else: foreach ($sponsorRows as $r): ?>
                    <tr>
                        <td><?= $memberCell((int) $r['sponsor_id'], (string) ($r['sponsor_name'] ?? ''), (string) ($r['sponsor_code'] ?? '')) ?></td>
                        <td><?= $memberCell((int) $r['from_member_id'], (string) ($r['from_name'] ?? ''), (string) ($r['from_code'] ?? '')) ?></td>
                        <td><strong class="rpt-amt"><?= currency((float) $r['daily_amount']) ?></strong></td>
                        <td><?= $progressCell((int) $r['days_paid'], (int) $r['days_total']) ?></td>
                        <td class="snr-date"><?= $dateCell((string) $r['next_pay_date']) ?></td>
                        <td><?= status_badge((string) $r['status']) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
            <?php elseif ($tab === 'salary'): ?>
            <table class="rpt-table">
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
                    <tr><td colspan="6"><div class="rpt-empty"><strong>No salary awards found</strong><p>Try another member ID, name, or slab.</p></div></td></tr>
                <?php else: foreach ($salaryRows as $r): ?>
                    <tr>
                        <td><?= $memberCell((int) $r['member_id'], (string) ($r['full_name'] ?? ''), (string) ($r['code'] ?? '')) ?></td>
                        <td><span class="snr-slab"><?= e((string) $r['slab_key']) ?></span></td>
                        <td><strong class="rpt-amt"><?= currency((float) $r['weekly_amount']) ?></strong></td>
                        <td><?= $progressCell((int) $r['weeks_paid'], (int) $r['weeks_total']) ?></td>
                        <td class="snr-date"><?= $dateCell((string) $r['next_pay_date']) ?></td>
                        <td><?= status_badge((string) $r['status']) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
            <?php else: ?>
            <table class="rpt-table">
                <thead>
                    <tr>
                        <th>Member</th>
                        <th>Principal</th>
                        <th>Rate</th>
                        <th>Levels open</th>
                        <th>Last invest</th>
                        <th>ROI progress</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$repurchaseRows): ?>
                    <tr><td colspan="7"><div class="rpt-empty"><strong>No plan rows found</strong><p>Try another member ID or name.</p></div></td></tr>
                <?php else: foreach ($repurchaseRows as $r):
                    $retopupRow = sniper_plan_retopup_state($r);
                    $lastInvest = (float) ($retopupRow['last_amount'] ?? 0);
                ?>
                    <tr>
                        <td><?= $memberCell((int) $r['member_id'], (string) ($r['full_name'] ?? ''), (string) ($r['code'] ?? '')) ?></td>
                        <td><strong class="rpt-amt"><?= currency((float) $r['principal_amount']) ?></strong></td>
                        <td><?= e(rtrim(rtrim(number_format((float) $r['margin_rate'], 4, '.', ''), '0'), '.')) ?>%</td>
                        <td><span class="snr-levels"><?= (int) $r['levels_open'] ?></span></td>
                        <td class="snr-date"><?= currency($lastInvest) ?></td>
                        <td class="snr-date"><?= !empty($retopupRow['unlocked'])
                            ? 'Open now'
                            : (currency((float) ($retopupRow['roi_earned'] ?? 0)) . ' / ' . currency((float) ($retopupRow['roi_target'] ?? 0))) ?></td>
                        <td><?= status_badge(!empty($retopupRow['unlocked']) ? 'active' : 'pending') ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </section>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
