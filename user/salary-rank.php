<?php
$pageTitle = 'Salary Rank';
require_once __DIR__ . '/../includes/sniper_plan.php';
require_once __DIR__ . '/includes/header.php';

if (!sniper_plan_enabled()) {
    flash('error', 'Salary rank is not available for this plan.');
    header('Location: index.php');
    exit;
}

$uid = (int) $user['id'];
$progress = sniper_plan_salary_progress($pdo, $uid);
$active = $progress['active'];
$next = $progress['next'];
$legCap = rtrim(rtrim(number_format((float) $progress['leg_cap'], 2, '.', ''), '0'), '.');

$pct = static function (float $have, float $need): int {
    if ($need <= 0) {
        return 100;
    }
    return (int) max(0, min(100, floor(($have / $need) * 100)));
};

$teamLabel = static function (array $row): string {
    return $row['team_mode'] === 'direct' ? 'Direct members' : 'Team members';
};

$statusLabel = static function (string $status): string {
    return match ($status) {
        'achieved' => 'Achieved',
        'running' => 'Running',
        'next' => 'Next rank',
        'stopped' => 'Stopped',
        default => 'Upcoming',
    };
};

$heroKicker = 'Salary rank';
$heroTitle = 'No rank yet';
$heroText = 'Build active directs and team business to achieve the next salary rank.';
$heroHtml = false;
if ($active) {
    $heroKicker = 'Current rank';
    $heroTitle = 'Rank ' . (int) $active['rank'];
    $heroText = currency((float) $active['weekly_amount']) . ' per week · ' . (int) $active['weeks_paid'] . ' of ' . (int) $active['weeks_total'] . ' weeks paid';
    $heroHtml = true;
} elseif ($next && !empty($next['qualified']) && !empty($progress['has_plan']) && empty($progress['income_paused'])) {
    $heroKicker = 'Ready to achieve';
    $heroTitle = 'Rank ' . (int) $next['rank'];
    $heroText = 'Rank conditions are complete. Salary starts when your plan is updated.';
} elseif ($next) {
    $heroKicker = 'Next rank';
    $heroTitle = 'Rank ' . (int) $next['rank'];
    $heroText = currency((float) $next['salary']) . ' per week for ' . (int) $next['weeks'] . ' weeks';
    $heroHtml = true;
} elseif ((int) $progress['achieved'] >= (int) $progress['total'] && (int) $progress['total'] > 0) {
    $heroKicker = 'Salary rank';
    $heroTitle = 'All ranks achieved';
    $heroText = 'You have completed every salary rank on this plan.';
}

if (empty($progress['has_plan'])) {
    $heroText = 'Invest first. Salary rank starts after your plan is active.';
    $heroHtml = false;
} elseif (!empty($progress['income_paused'])) {
    $heroText = 'Income is paused. Salary resumes when income is active again.';
    $heroHtml = false;
}
?>
<div class="srk">
    <div class="wm-top">
        <a href="index.php" class="wm-back" aria-label="Back to dashboard">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>Salary Rank Achieve</h1>
        <span class="wm-top-spacer" aria-hidden="true"></span>
    </div>

    <section class="srk-hero<?= !empty($progress['income_paused']) ? ' is-paused' : '' ?>">
        <div class="srk-hero-top">
            <span class="srk-hero-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 21h8"/><path d="M12 17v4"/><path d="M7 4h10v4a5 5 0 01-10 0V4z"/><path d="M7 6H5a2 2 0 00-2 2 4 4 0 004 4"/><path d="M17 6h2a2 2 0 012 2 4 4 0 01-4 4"/></svg>
            </span>
            <div class="srk-hero-copy">
                <small><?= e($heroKicker) ?></small>
                <strong><?= e($heroTitle) ?></strong>
                <p><?= $heroHtml ? $heroText : e($heroText) ?></p>
            </div>
        </div>
        <div class="srk-hero-meta">
            <span><?= (int) $progress['achieved'] ?> / <?= (int) $progress['total'] ?> achieved</span>
            <span><?= (int) $progress['directs'] ?> directs</span>
            <span><?= (int) $progress['team'] ?> team</span>
        </div>
    </section>

    <?php if (empty($progress['has_plan'])): ?>
        <section class="srk-card">
            <div class="srk-empty">
                <strong>No active plan</strong>
                <p>Invest to unlock salary ranks and weekly salary.</p>
                <a href="invest-fund.php" class="up-btn up-btn-primary">Invest Fund</a>
            </div>
        </section>
    <?php elseif ($next): ?>
        <section class="srk-card">
            <div class="srk-card-head">
                <div>
                    <small>Progress</small>
                    <h2>Rank <?= (int) $next['rank'] ?></h2>
                </div>
                <span class="srk-pill is-next"><?= !empty($next['qualified']) ? 'Qualified' : 'In progress' ?></span>
            </div>
            <div class="srk-meters">
                <div>
                    <div class="srk-meter-top">
                        <span><?= e($teamLabel($next)) ?></span>
                        <b><?= (int) $next['have_count'] ?> / <?= (int) $next['team'] ?></b>
                    </div>
                    <div class="srk-bar"><span style="width: <?= $pct((float) $next['have_count'], (float) $next['team']) ?>%"></span></div>
                </div>
                <div>
                    <div class="srk-meter-top">
                        <span>Countable business</span>
                        <b><?= currency((float) $next['countable']) ?> / <?= currency((float) $next['business']) ?></b>
                    </div>
                    <div class="srk-bar"><span style="width: <?= $pct((float) $next['countable'], (float) $next['business']) ?>%"></span></div>
                </div>
            </div>
            <p class="srk-note">Each direct leg counts up to <?= e($legCap) ?>% of the required business. One salary rank runs at a time.<?php if ($active && !empty($next['qualified'])): ?> Rank <?= (int) $next['rank'] ?> starts after Rank <?= (int) $active['rank'] ?> weeks finish.<?php endif; ?></p>
        </section>
    <?php endif; ?>

    <section class="srk-card">
        <div class="srk-card-head">
            <div>
                <small>All ranks</small>
                <h2>Salary ranks</h2>
            </div>
            <a href="income-salary.php" class="srk-link">Salary income</a>
        </div>
        <div class="srk-list">
            <?php foreach ($progress['slabs'] as $row): ?>
                <?php
                $status = (string) $row['status'];
                $showBars = in_array($status, ['next', 'upcoming'], true) || ($status === 'running' && empty($row['qualified']));
                ?>
                <article class="srk-rank is-<?= e($status) ?>">
                    <div class="srk-rank-top">
                        <div>
                            <strong>Rank <?= (int) $row['rank'] ?></strong>
                            <small><?= currency((float) $row['weekly_amount']) ?> / week · <?= (int) $row['weeks_total'] ?> weeks</small>
                        </div>
                        <span class="srk-pill is-<?= e($status) ?>"><?= e($statusLabel($status)) ?></span>
                    </div>
                    <div class="srk-rank-need">
                        <span><?= (int) $row['team'] ?> <?= $row['team_mode'] === 'direct' ? 'directs' : 'team' ?></span>
                        <span><?= currency((float) $row['business']) ?> business</span>
                    </div>
                    <?php if ($status === 'running' || $status === 'achieved' || $status === 'stopped'): ?>
                        <div class="srk-meter-top">
                            <span>Weeks paid</span>
                            <b><?= (int) $row['weeks_paid'] ?> / <?= (int) $row['weeks_total'] ?></b>
                        </div>
                        <div class="srk-bar"><span style="width: <?= $pct((float) $row['weeks_paid'], (float) $row['weeks_total']) ?>%"></span></div>
                    <?php elseif ($showBars): ?>
                        <div class="srk-meter-top">
                            <span><?= e($teamLabel($row)) ?></span>
                            <b><?= (int) $row['have_count'] ?> / <?= (int) $row['team'] ?></b>
                        </div>
                        <div class="srk-bar"><span style="width: <?= $pct((float) $row['have_count'], (float) $row['team']) ?>%"></span></div>
                        <div class="srk-meter-top">
                            <span>Business</span>
                            <b><?= currency((float) $row['countable']) ?> / <?= currency((float) $row['business']) ?></b>
                        </div>
                        <div class="srk-bar"><span style="width: <?= $pct((float) $row['countable'], (float) $row['business']) ?>%"></span></div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
