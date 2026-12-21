<?php
$pageTitle = 'My Network';
require_once __DIR__ . '/../includes/team.php';
require_once __DIR__ . '/../includes/sniper_plan.php';
require_once __DIR__ . '/includes/header.php';

$uid = (int) $user['id'];
$sniperOn = function_exists('sniper_plan_enabled') && sniper_plan_enabled();
$maxLevel = $sniperOn ? max(1, min(20, sniper_plan_int('sniper_level_max', 20))) : 20;
$downline = team_collect_sponsor_downline($pdo, $uid, $maxLevel);
$grouped = team_group_by_level($downline);
$directs = team_get_directs($pdo, $uid);

$directTotal = count($directs);
$directActive = 0;
foreach ($directs as $member) {
    if (member_is_active($member)) {
        $directActive++;
    }
}

$teamTotal = count($downline);
$teamActive = 0;
$levelRows = [];
$showUntil = max(10, $grouped ? max(array_keys($grouped)) : 0);
$showUntil = min($maxLevel, max(1, $showUntil));

$amountById = [];
if ($downline) {
    $ids = array_map(static fn ($m) => (int) $m['id'], $downline);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    try {
        $sql = $sniperOn
            ? "SELECT m.id, COALESCE(sp.principal_amount, p.amount, 0) AS amount
               FROM members m
               LEFT JOIN sniper_member_plan sp ON sp.member_id = m.id
               LEFT JOIN packages p ON p.id = m.package_id
               WHERE m.id IN ($placeholders)"
            : "SELECT m.id, COALESCE(p.amount, 0) AS amount
               FROM members m
               LEFT JOIN packages p ON p.id = m.package_id
               WHERE m.id IN ($placeholders)";
        $amtStmt = $pdo->prepare($sql);
        $amtStmt->execute($ids);
        foreach ($amtStmt->fetchAll() as $row) {
            $amountById[(int) $row['id']] = (float) $row['amount'];
        }
    } catch (Throwable $e) {
        $amountById = [];
    }
}

foreach ($downline as $member) {
    if (member_is_active($member)) {
        $teamActive++;
    }
}

for ($level = 1; $level <= $showUntil; $level++) {
    $members = $grouped[$level] ?? [];
    $active = 0;
    $business = 0.0;
    foreach ($members as $member) {
        if (!member_is_active($member)) {
            continue;
        }
        $active++;
        $business += (float) ($amountById[(int) $member['id']] ?? 0);
    }
    $levelRows[] = [
        'level' => $level,
        'total' => count($members),
        'active' => $active,
        'business' => $business,
        'percent' => $sniperOn ? sniper_plan_level_percent($level) : 0.0,
    ];
}

$directBiz = $sniperOn ? sniper_plan_direct_business($pdo, $uid) : 0.0;
$teamBiz = $sniperOn ? sniper_plan_team_business($pdo, $uid) : 0.0;
if (!$sniperOn) {
    foreach ($directs as $member) {
        if (member_is_active($member)) {
            $directBiz += (float) ($amountById[(int) $member['id']] ?? 0);
        }
    }
    foreach ($levelRows as $row) {
        $teamBiz += (float) $row['business'];
    }
}

$showLevelTeam = plan_uses_level() || plan_mode() === 'level' || plan_mode() === 'unilevel';
if (function_exists('feature_module_allowed')) {
    $showLevelTeam = $showLevelTeam && feature_module_allowed('level_tree');
}
$levelHref = $showLevelTeam ? 'level-tree.php' : (plan_uses_binary() ? 'my-treeview.php' : (plan_uses_matrix() ? 'matrix-tree.php' : 'level-tree.php'));
$levelLabel = $showLevelTeam ? 'Level Team' : (plan_uses_binary() ? 'Binary Tree' : (plan_uses_matrix() ? 'Matrix Tree' : 'Level Team'));
?>
<div class="mnw">
    <div class="mnw-top">
        <a href="index.php" class="mnw-back" aria-label="Back to dashboard">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>My Network</h1>
        <span class="mnw-top-spacer" aria-hidden="true"></span>
    </div>

    <section class="mnw-hero">
        <span class="mnw-hero-ico" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="5" r="2"/><circle cx="5" cy="19" r="2"/><circle cx="19" cy="19" r="2"/><path d="M12 7v4M12 11L5 17M12 11l7 6"/></svg>
        </span>
        <div class="mnw-hero-copy">
            <strong><?= e($user['full_name']) ?></strong>
            <small><?= e($user['member_id']) ?> · Sponsor network</small>
            <p>Direct, level team and full downline in one place.</p>
        </div>
    </section>

    <div class="mnw-stats">
        <article class="mnw-stat is-paid">
            <div class="mnw-stat-head">
                <span class="mnw-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                </span>
                <span class="mnw-stat-label">Direct</span>
            </div>
            <strong><?= (int) $directTotal ?></strong>
            <small><?= (int) $directActive ?> active</small>
        </article>
        <article class="mnw-stat is-total">
            <div class="mnw-stat-head">
                <span class="mnw-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>
                </span>
                <span class="mnw-stat-label">Total team</span>
            </div>
            <strong><?= (int) $teamTotal ?></strong>
            <small><?= (int) $teamActive ?> active</small>
        </article>
        <article class="mnw-stat is-pending">
            <div class="mnw-stat-head">
                <span class="mnw-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v20M17 6H9.5a3.5 3.5 0 000 7H14a3.5 3.5 0 010 7H6"/></svg>
                </span>
                <span class="mnw-stat-label">Direct business</span>
            </div>
            <strong><?= currency($directBiz) ?></strong>
            <small>Active directs</small>
        </article>
        <article class="mnw-stat is-wallet">
            <div class="mnw-stat-head">
                <span class="mnw-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18"/><path d="M16 14h2"/></svg>
                </span>
                <span class="mnw-stat-label">Team business</span>
            </div>
            <strong><?= currency($teamBiz) ?></strong>
            <small>Active downline</small>
        </article>
    </div>

    <section class="mnw-card up-match-card">
        <?php user_panel_head('blue', 'Team', 'Open team pages', 'users'); ?>
        <div class="up-panel-body">
        <div class="mnw-links">
            <a href="<?= e($levelHref) ?>" class="mnw-link">
                <span class="mnw-link-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19h16M7 15V9M12 15V5M17 15v-3"/></svg>
                </span>
                <span>
                    <strong><?= e($levelLabel) ?></strong>
                    <small>Generation-wise team view</small>
                </span>
                <svg class="mnw-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 18l6-6-6-6"/></svg>
            </a>
            <a href="my-downline.php" class="mnw-link">
                <span class="mnw-link-ico is-green" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>
                </span>
                <span>
                    <strong>My Downline</strong>
                    <small>Full downline member list</small>
                </span>
                <svg class="mnw-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 18l6-6-6-6"/></svg>
            </a>
            <a href="my-direct.php" class="mnw-link">
                <span class="mnw-link-ico is-blue" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                </span>
                <span>
                    <strong>My Direct</strong>
                    <small>Level 1 sponsored members</small>
                </span>
                <svg class="mnw-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 18l6-6-6-6"/></svg>
            </a>
        </div>
        </div>
    </section>

    <section class="mnw-card up-match-card">
        <?php user_panel_head('green', 'Generations', 'Level team', 'levels', '<a href="' . e($levelHref) . '" class="mnw-mini">View</a>'); ?>
        <div class="up-panel-body">
        <?php if ($teamTotal === 0): ?>
            <div class="mnw-empty">
                <strong>No team yet</strong>
                <p>Share your invite link to start building levels.</p>
            </div>
        <?php endif; ?>
        <div class="mnw-levels">
            <?php foreach ($levelRows as $row): ?>
                <a href="<?= e($levelHref) ?>" class="mnw-level<?= $row['total'] > 0 ? ' is-filled' : '' ?>">
                    <span class="mnw-level-no">L<?= (int) $row['level'] ?></span>
                    <span class="mnw-level-copy">
                        <strong>Level <?= (int) $row['level'] ?></strong>
                        <small><?= (int) $row['active'] ?> active · <?= (int) $row['total'] ?> total<?= $sniperOn ? ' · ' . rtrim(rtrim(number_format((float) $row['percent'], 2), '0'), '.') . '%' : '' ?></small>
                    </span>
                    <b><?= currency((float) $row['business']) ?></b>
                </a>
            <?php endforeach; ?>
        </div>
        </div>
    </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
