<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/report_helpers.php';
require_once __DIR__ . '/../includes/sniper_plan.php';
$pageTitle = 'Top Earners';

[$from, $to] = report_parse_dates();
$q = trim((string) ($_GET['q'] ?? ''));
$packageId = (int) ($_GET['package_id'] ?? 0);
$status = trim((string) ($_GET['status'] ?? ''));
$minEarn = trim((string) ($_GET['min_earn'] ?? ''));
$minEarnVal = is_numeric($minEarn) ? (float) $minEarn : null;
$sniperOn = sniper_plan_enabled();
if ($sniperOn) {
    sniper_plan_ensure_schema($pdo);
}

$packages = $pdo->query('SELECT id, name FROM packages ORDER BY amount ASC')->fetchAll();

$where = ['1=1'];
$params = [$from, $to];

if ($packageId > 0) {
    $where[] = 'm.package_id = ?';
    $params[] = $packageId;
}
if ($status !== '' && in_array($status, ['active', 'inactive', 'blocked'], true)) {
    $where[] = 'm.status = ?';
    $params[] = $status;
}
if ($minEarnVal !== null) {
    $where[] = 'm.total_earnings >= ?';
    $params[] = $minEarnVal;
}
if ($q !== '') {
    $where[] = '(m.member_id LIKE ? OR m.full_name LIKE ? OR m.username LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}

$planJoin = $sniperOn
    ? 'LEFT JOIN sniper_member_plan sp ON sp.member_id = m.id'
    : '';
$planCols = $sniperOn
    ? ', sp.principal_amount, sp.margin_rate, sp.levels_open, sp.income_paused'
    : ', NULL AS principal_amount, NULL AS margin_rate, NULL AS levels_open, 0 AS income_paused';

$sql = '
    SELECT m.id, m.member_id, m.full_name, m.wallet_balance, m.status, m.package_id,
           p.name AS package_name,
           m.total_earnings,
           COALESCE(pe.period_earn, 0) AS period_earn
           ' . $planCols . '
    FROM members m
    LEFT JOIN packages p ON p.id = m.package_id
    ' . $planJoin . '
    LEFT JOIN (
        SELECT member_id, COALESCE(SUM(amount),0) AS period_earn
        FROM commissions
        WHERE status != \'cancelled\' AND DATE(created_at) BETWEEN ? AND ?
        GROUP BY member_id
    ) pe ON pe.member_id = m.id
    WHERE ' . implode(' AND ', $where) . '
    ORDER BY period_earn DESC, m.total_earnings DESC
';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$allRows = $stmt->fetchAll();
$listTotal = count($allRows);

$periodTotal = 0.0;
$earningCount = 0;
$walletTotal = 0.0;
foreach ($allRows as $row) {
    $period = (float) ($row['period_earn'] ?? 0);
    $periodTotal += $period;
    $walletTotal += (float) ($row['wallet_balance'] ?? 0);
    if ($period > 0) {
        $earningCount++;
    }
}
$topEarn = $allRows ? (float) ($allRows[0]['period_earn'] ?? 0) : 0.0;
$podium = array_slice($allRows, 0, 3);

[$rows, $listPage, $listPages] = list_slice($allRows);
$rankStart = (($listPage - 1) * list_per_page()) + 1;

$fmtPct = static function ($value): string {
    return rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.') . '%';
};

$baseRoi = sniper_plan_float('sniper_daily_margin_percent', 0.50);
$b1Days = sniper_plan_int('sniper_booster1_days', 7);
$b1Mult = sniper_plan_float('sniper_booster1_direct_multiple', 2);
$b1Rate = sniper_plan_float('sniper_booster1_margin_percent', 1);
$tbDays = sniper_plan_int('sniper_team_booster_days', 15);
$tbDirects = sniper_plan_int('sniper_team_booster_directs', 5);
$tbBiz = sniper_plan_float('sniper_team_booster_team_business', 5000);
$tbRate = sniper_plan_float('sniper_team_booster_margin_percent', 2);
$tradeCap = sniper_plan_float('sniper_trade_cap_multiple', 2);
$workCap = sniper_plan_float('sniper_working_cap_multiple', 2);
$levelBase = sniper_plan_int('sniper_level_base_max', 10);
$levelMax = sniper_plan_int('sniper_level_max', 20);
$levelAllDirects = sniper_plan_int('sniper_level_open_all_directs', 5);
$levelWindow = sniper_plan_int('sniper_level_upgrade_window_days', 7);
$repDays = sniper_plan_int('sniper_repurchase_days', 30);
$repAmount = sniper_plan_float('sniper_repurchase_amount', 20);

$levelBits = [];
for ($lv = 1; $lv <= max(1, $levelMax); $lv++) {
    $levelBits[] = 'L' . $lv . ' ' . $fmtPct(sniper_plan_level_percent($lv));
}

$icons = [
    'users' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>',
    'cash' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="6" width="20" height="12" rx="2"/><path d="M2 10h20"/></svg>',
    'trophy' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 4h8v3a4 4 0 01-8 0V4z"/><path d="M8 5H5a3 3 0 003 5M16 5h3a3 3 0 01-3 5"/><path d="M12 11v3M9 20h6M10 14h4v3h-4z"/></svg>',
    'wallet' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="6" width="18" height="13" rx="2"/><path d="M16 12h5"/><path d="M3 9h18"/></svg>',
];

require_once __DIR__ . '/../includes/header.php';
?>

<div class="ear-page">
    <div class="rpt-stats">
        <article class="rpt-stat g-blue">
            <span class="rpt-stat-ico"><?= $icons['users'] ?></span>
            <div>
                <span class="rpt-stat-label">Members</span>
                <strong><?= (int) $listTotal ?></strong>
                <small><?= (int) $earningCount ?> earned in period</small>
            </div>
        </article>
        <article class="rpt-stat g-green">
            <span class="rpt-stat-ico"><?= $icons['cash'] ?></span>
            <div>
                <span class="rpt-stat-label">Period earn</span>
                <strong class="<?= strlen(strip_tags(currency($periodTotal))) > 10 ? 'is-sm' : '' ?>"><?= currency($periodTotal) ?></strong>
                <small><?= e(report_period_label($from, $to)) ?></small>
            </div>
        </article>
        <article class="rpt-stat g-orange">
            <span class="rpt-stat-ico"><?= $icons['trophy'] ?></span>
            <div>
                <span class="rpt-stat-label">Top earner</span>
                <strong class="<?= strlen(strip_tags(currency($topEarn))) > 10 ? 'is-sm' : '' ?>"><?= currency($topEarn) ?></strong>
                <small><?= $podium ? e((string) $podium[0]['full_name']) : 'No member' ?></small>
            </div>
        </article>
        <article class="rpt-stat g-navy">
            <span class="rpt-stat-ico"><?= $icons['wallet'] ?></span>
            <div>
                <span class="rpt-stat-label">Wallet total</span>
                <strong class="<?= strlen(strip_tags(currency($walletTotal))) > 10 ? 'is-sm' : '' ?>"><?= currency($walletTotal) ?></strong>
                <small>Matching members</small>
            </div>
        </article>
    </div>

    <?php if ($sniperOn): ?>
    <section class="rpt-panel ear-rule">
        <div class="rpt-panel-head is-gold">
            <div class="rpt-panel-main">
                <span class="rpt-panel-ico"><?= $icons['trophy'] ?></span>
                <div>
                    <span class="rpt-kicker">ROI rule</span>
                    <h2>Daily ROI and level ROI</h2>
                </div>
            </div>
            <span class="snr-count">Base <?= e($fmtPct($baseRoi)) ?></span>
        </div>
        <div class="rpt-panel-body">
            <div class="ear-rule-grid">
                <article>
                    <span>Base daily ROI</span>
                    <strong><?= e($fmtPct($baseRoi)) ?></strong>
                    <small>Principal × <?= e($fmtPct($baseRoi)) ?> every day</small>
                </article>
                <article>
                    <span>Booster 1</span>
                    <strong><?= e($fmtPct($b1Rate)) ?></strong>
                    <small><?= (int) $b1Days ?> days · direct business <?= e(rtrim(rtrim(number_format($b1Mult, 2, '.', ''), '0'), '.')) ?>× principal</small>
                </article>
                <article>
                    <span>Team booster</span>
                    <strong><?= e($fmtPct($tbRate)) ?></strong>
                    <small><?= (int) $tbDays ?> days · <?= (int) $tbDirects ?> directs · team <?= currency($tbBiz) ?></small>
                </article>
                <article>
                    <span>Income cap</span>
                    <strong><?= e(rtrim(rtrim(number_format($tradeCap, 2, '.', ''), '0'), '.')) ?>×</strong>
                    <small>Trade <?= e(rtrim(rtrim(number_format($tradeCap, 2, '.', ''), '0'), '.')) ?>× · working <?= e(rtrim(rtrim(number_format($workCap, 2, '.', ''), '0'), '.')) ?>× principal</small>
                </article>
            </div>
            <p class="ear-rule-note">
                Level ROI is a share of downline daily ROI, paid only for open levels.
                First <?= (int) $levelBase ?> levels open with directs; <?= (int) $levelAllDirects ?> directs open all <?= (int) $levelBase ?>.
                Levels <?= (int) $levelBase + 1 ?>–<?= (int) $levelMax ?> open only if <?= (int) $levelBase ?> levels unlock within <?= (int) $levelWindow ?> days.
                One downline can pay an upline at most that downline’s principal.
                Team booster starts only after Booster 1.
                Income pauses if repurchase <?= currency($repAmount) ?> is missed after <?= (int) $repDays ?> days.
                This leaderboard ranks period earnings, and the ROI column shows each member’s current daily rate.
            </p>
            <div class="ear-levels">
                <?php foreach ($levelBits as $bit): ?>
                    <span><?= e($bit) ?></span>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <section class="rpt-panel">
        <div class="rpt-panel-head is-blue">
            <div class="rpt-panel-main">
                <span class="rpt-panel-ico"><?= $icons['users'] ?></span>
                <div>
                    <span class="rpt-kicker">Leaderboard</span>
                    <h2>Top earners</h2>
                </div>
            </div>
            <span class="snr-count"><?= (int) $listTotal ?> members</span>
        </div>
        <div class="rpt-panel-body ear-filters">
            <?php
            $pkgOpts = ['' => 'All packages'];
            foreach ($packages as $p) {
                $pkgOpts[(string) $p['id']] = $p['name'];
            }
            report_filter_form('report-top-earners.php', $from, $to, [
                ['name' => 'q', 'label' => 'Search', 'type' => 'text', 'value' => $q, 'placeholder' => 'Member ID / name', 'wide' => true],
                ['name' => 'package_id', 'label' => 'Package', 'type' => 'select', 'value' => $packageId > 0 ? (string) $packageId : '', 'options' => $pkgOpts],
                ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'value' => $status, 'options' => [
                    '' => 'All status', 'active' => 'Active', 'inactive' => 'Inactive', 'blocked' => 'Blocked',
                ]],
                ['name' => 'min_earn', 'label' => 'Min earnings', 'type' => 'number', 'value' => $minEarn, 'placeholder' => '0'],
            ]);
            ?>
        </div>

        <?php if ($podium): ?>
        <div class="ear-podium">
            <?php foreach ($podium as $i => $star):
                $rank = $i + 1;
            ?>
            <a class="ear-pod ear-pod-<?= $rank ?>" href="member-view.php?id=<?= (int) $star['id'] ?>">
                <span class="ear-pod-rank">#<?= $rank ?></span>
                <strong><?= e((string) ($star['full_name'] !== '' ? $star['full_name'] : '—')) ?></strong>
                <small><?= e((string) $star['member_id']) ?></small>
                <b><?= currency((float) ($star['period_earn'] ?? 0)) ?></b>
                <em>Period earn</em>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="rpt-table-wrap">
            <table class="rpt-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Member</th>
                        <th>Package</th>
                        <?php if ($sniperOn): ?><th>Daily ROI</th><?php endif; ?>
                        <th>Period earn</th>
                        <th>Total earnings</th>
                        <th>Wallet</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$rows): ?>
                    <tr>
                        <td colspan="<?= $sniperOn ? 8 : 7 ?>">
                            <div class="rpt-empty">
                                <strong>No members found</strong>
                                <p>Try another member, package, or date range.</p>
                            </div>
                        </td>
                    </tr>
                <?php else: foreach ($rows as $i => $e):
                    $rank = $rankStart + $i;
                    $paused = (int) ($e['income_paused'] ?? 0) === 1;
                    $rate = $e['margin_rate'];
                ?>
                    <tr>
                        <td><span class="rpt-rank<?= $rank <= 3 ? ' is-top' : '' ?>"><?= $rank ?></span></td>
                        <td>
                            <a class="rpt-member" href="member-view.php?id=<?= (int) $e['id'] ?>">
                                <strong><?= e((string) ($e['full_name'] !== '' ? $e['full_name'] : '—')) ?></strong>
                                <small><?= e((string) $e['member_id']) ?></small>
                            </a>
                        </td>
                        <td><?= e((string) ($e['package_name'] ?? '—')) ?></td>
                        <?php if ($sniperOn): ?>
                        <td>
                            <?php if ($rate === null || $rate === ''): ?>
                                <span class="ear-roi is-off">—</span>
                            <?php else: ?>
                                <span class="ear-roi<?= $paused ? ' is-paused' : '' ?>"><?= e($fmtPct($rate)) ?></span>
                                <small class="ear-roi-sub"><?php
                                    $openLv = (int) ($e['levels_open'] ?? 0);
                                    echo $paused ? 'Paused' : ($openLv . ' level' . ($openLv === 1 ? '' : 's'));
                                ?></small>
                            <?php endif; ?>
                        </td>
                        <?php endif; ?>
                        <td><strong class="rpt-amt"><?= currency((float) ($e['period_earn'] ?? 0)) ?></strong></td>
                        <td><?= currency((float) $e['total_earnings']) ?></td>
                        <td><?= currency((float) $e['wallet_balance']) ?></td>
                        <td><?= status_badge((string) $e['status']) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php list_pager($listPage, $listPages); ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
