<?php
$pageTitle = 'My Downline';
require_once __DIR__ . '/../includes/team.php';
require_once __DIR__ . '/includes/header.php';

$uid = (int) $user['id'];
$useBinary = plan_uses_binary();
$useMatrix = plan_uses_matrix();
$leg = $_GET['leg'] ?? 'all';
if (!in_array($leg, ['all', 'left', 'right'], true)) {
    $leg = 'all';
}
$q = trim($_GET['q'] ?? '');

$leftCount = 0;
$rightCount = 0;
$modeLabel = 'Sponsor team';
$treeHref = 'level-tree.php';

if ($useBinary) {
    $modeLabel = 'Binary placement';
    $treeHref = 'my-treeview.php';
    $leftList = team_collect_downline($pdo, $uid, 'left');
    $rightList = team_collect_downline($pdo, $uid, 'right');
    $leftCount = count($leftList);
    $rightCount = count($rightList);
    if ($leg === 'left') {
        $rows = $leftList;
    } elseif ($leg === 'right') {
        $rows = $rightList;
    } else {
        $rows = array_merge($leftList, $rightList);
    }
} elseif ($useMatrix) {
    $modeLabel = 'Matrix placement';
    $treeHref = 'matrix-tree.php';
    $pack = team_collect_plan_downline($pdo, $uid, 'all');
    $rows = $pack['rows'];
} else {
    $modeLabel = 'Sponsor generations';
    $treeHref = 'level-tree.php';
    $pack = team_collect_plan_downline($pdo, $uid, 'all');
    $rows = $pack['rows'];
}

$allCount = count($rows);
$activeCount = count(array_filter($rows, static fn ($m) => member_is_active($m)));

if ($q !== '') {
    $ql = mb_strtolower($q);
    $rows = array_values(array_filter($rows, static function ($m) use ($ql) {
        $hay = mb_strtolower(($m['member_id'] ?? '') . ' ' . ($m['username'] ?? '') . ' ' . ($m['full_name'] ?? ''));
        return str_contains($hay, $ql);
    }));
}

$directCount = team_direct_count($pdo, $uid);
?>
<div class="tm">
    <div class="tm-top">
        <a href="my-network.php" class="tm-back" aria-label="Back to My Network">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>My Downline</h1>
        <span class="tm-top-spacer" aria-hidden="true"></span>
    </div>

    <section class="tm-hero">
        <span class="tm-hero-ico" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="5" r="2"/><circle cx="5" cy="19" r="2"/><circle cx="19" cy="19" r="2"/><path d="M12 7v4M12 11L5 17M12 11l7 6"/></svg>
        </span>
        <div class="tm-hero-copy">
            <strong><?= e($user['full_name']) ?></strong>
            <small><?= e($user['member_id']) ?> · <?= e($modeLabel) ?></small>
            <p>Full downline under your account.</p>
        </div>
    </section>

    <div class="tm-stats">
        <?php if ($useBinary): ?>
        <article class="tm-stat is-paid">
            <div class="tm-stat-head">
                <span class="tm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                </span>
                <span class="tm-stat-label">Left downline</span>
            </div>
            <strong><?= (int) $leftCount ?></strong>
            <small>Cached <?= (int) $user['left_count'] ?></small>
        </article>
        <article class="tm-stat is-total">
            <div class="tm-stat-head">
                <span class="tm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                </span>
                <span class="tm-stat-label">Right downline</span>
            </div>
            <strong><?= (int) $rightCount ?></strong>
            <small>Cached <?= (int) $user['right_count'] ?></small>
        </article>
        <?php else: ?>
        <article class="tm-stat is-paid">
            <div class="tm-stat-head">
                <span class="tm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                </span>
                <span class="tm-stat-label">Direct referrals</span>
            </div>
            <strong><?= (int) $directCount ?></strong>
            <small>Level 1</small>
        </article>
        <article class="tm-stat is-total">
            <div class="tm-stat-head">
                <span class="tm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>
                </span>
                <span class="tm-stat-label">Total downline</span>
            </div>
            <strong><?= (int) $allCount ?></strong>
            <small><?= (int) $activeCount ?> active</small>
        </article>
        <?php endif; ?>
        <article class="tm-stat is-pending">
            <div class="tm-stat-head">
                <span class="tm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19V9"/><path d="M10 19V5"/><path d="M16 19v-7"/><path d="M22 19V8"/></svg>
                </span>
                <span class="tm-stat-label">Showing</span>
            </div>
            <strong><?= count($rows) ?></strong>
            <small><?= $q !== '' ? 'Search results' : 'Current list' ?></small>
        </article>
        <article class="tm-stat is-wallet">
            <div class="tm-stat-head">
                <span class="tm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg>
                </span>
                <span class="tm-stat-label">Active</span>
            </div>
            <strong><?= (int) $activeCount ?></strong>
            <small>In this team</small>
        </article>
    </div>

    <nav class="tm-switch" aria-label="Team pages">
        <a href="my-network.php">Network</a>
        <a href="my-direct.php">Direct</a>
        <a href="my-downline.php" class="is-on">Downline</a>
        <?php if (!empty($featLevel)): ?>
        <a href="level-tree.php">Level</a>
        <?php endif; ?>
    </nav>

    <section class="tm-card up-match-card">
        <?php user_panel_head('blue', (string) $modeLabel, 'Downline list', 'users', '<a href="' . e($treeHref) . '" class="tm-mini">Open tree</a>'); ?>
        <div class="up-panel-body">

        <?php if ($useBinary): ?>
        <div class="tm-tabs">
            <a href="?leg=all<?= $q !== '' ? '&q=' . rawurlencode($q) : '' ?>" class="<?= $leg === 'all' ? 'is-on' : '' ?>">All</a>
            <a href="?leg=left<?= $q !== '' ? '&q=' . rawurlencode($q) : '' ?>" class="<?= $leg === 'left' ? 'is-on' : '' ?>">Left (<?= (int) $leftCount ?>)</a>
            <a href="?leg=right<?= $q !== '' ? '&q=' . rawurlencode($q) : '' ?>" class="<?= $leg === 'right' ? 'is-on' : '' ?>">Right (<?= (int) $rightCount ?>)</a>
        </div>
        <?php endif; ?>

        <form method="get" class="tm-search">
            <?php if ($useBinary): ?>
            <input type="hidden" name="leg" value="<?= e($leg) ?>">
            <?php endif; ?>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, ID, username…">
            <button type="submit">Search</button>
        </form>
        <?php if ($q !== ''): ?>
            <a href="my-downline.php<?= $useBinary && $leg !== 'all' ? '?leg=' . e($leg) : '' ?>" class="tm-reset">Clear search</a>
        <?php endif; ?>

        <?php if (!$rows): ?>
            <div class="tm-empty">
                <strong><?= $q !== '' ? 'No matching members' : 'No downline yet' ?></strong>
                <p><?= $q !== '' ? 'Try another name or member ID.' : ($useBinary ? 'Place members under left or right to build the tree.' : 'Invite members with your sponsor link to grow your team.') ?></p>
            </div>
        <?php else: ?>
            <div class="tm-list">
                <?php foreach ($rows as $m):
                    $ini = user_initials((string) $m['full_name']);
                    $photo = user_photo_url($m['photo'] ?? null);
                    $legKey = (string) ($m['leg'] ?? '');
                    $legLabel = $useBinary ? ucfirst($legKey !== '' ? $legKey : '—') : ('Level ' . (int) ($m['level'] ?? 0));
                    ?>
                    <article class="tm-member<?= $legKey === 'left' ? ' is-left' : ($legKey === 'right' ? ' is-right' : '') ?>">
                        <div class="tm-member-top">
                            <?php if ($photo): ?>
                                <div class="tm-ava has-photo"><img src="<?= e($photo) ?>" alt=""></div>
                            <?php else: ?>
                                <div class="tm-ava"><?= e($ini) ?></div>
                            <?php endif; ?>
                            <div class="tm-member-copy">
                                <strong><?= e($m['full_name']) ?></strong>
                                <span><?= e($m['member_id']) ?> · @<?= e($m['username']) ?></span>
                            </div>
                            <?= team_status_pill($m) ?>
                        </div>
                        <div class="tm-meta">
                            <span class="tm-chip">L<?= (int) ($m['level'] ?? 0) ?></span>
                            <span><?= e($legLabel) ?></span>
                            <?php if (!empty($m['position'])): ?>
                            <span><?= e(ucfirst((string) $m['position'])) ?></span>
                            <?php endif; ?>
                            <span>Sponsor <?= e($m['sponsor_mid'] ?? '—') ?></span>
                            <span><?= e($m['package_name'] ?? 'No package') ?></span>
                            <span><?= e(app_datetime($m['join_date'], 'd M Y')) ?></span>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        </div>
    </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
