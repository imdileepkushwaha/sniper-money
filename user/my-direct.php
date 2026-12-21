<?php
$pageTitle = 'My Direct';
require_once __DIR__ . '/../includes/team.php';
require_once __DIR__ . '/includes/header.php';

$uid = (int) $user['id'];
$q = trim($_GET['q'] ?? '');
$allRows = team_get_directs($pdo, $uid);
$rows = $allRows;

if ($q !== '') {
    $ql = mb_strtolower($q);
    $rows = array_values(array_filter($rows, static function ($m) use ($ql) {
        $hay = mb_strtolower(($m['member_id'] ?? '') . ' ' . ($m['username'] ?? '') . ' ' . ($m['full_name'] ?? '') . ' ' . ($m['phone'] ?? ''));
        return str_contains($hay, $ql);
    }));
}

$total = count($allRows);
$active = count(array_filter($allRows, static fn ($m) => member_is_active($m)));
$inactive = max(0, $total - $active);
$leftSum = array_sum(array_map(fn ($m) => (int) $m['left_count'], $allRows));
$rightSum = array_sum(array_map(fn ($m) => (int) $m['right_count'], $allRows));
$useBinary = plan_uses_binary();
?>
<div class="tm">
    <div class="tm-top">
        <a href="my-network.php" class="tm-back" aria-label="Back to My Network">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>My Direct</h1>
        <span class="tm-top-spacer" aria-hidden="true"></span>
    </div>

    <section class="tm-hero">
        <span class="tm-hero-ico" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
        </span>
        <div class="tm-hero-copy">
            <strong><?= e($user['full_name']) ?></strong>
            <small><?= e($user['member_id']) ?> · Level 1 referrals</small>
            <p>Members you personally sponsored.</p>
        </div>
    </section>

    <div class="tm-stats">
        <article class="tm-stat is-paid">
            <div class="tm-stat-head">
                <span class="tm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                </span>
                <span class="tm-stat-label">Total direct</span>
            </div>
            <strong><?= (int) $total ?></strong>
            <small>Sponsored members</small>
        </article>
        <article class="tm-stat is-total">
            <div class="tm-stat-head">
                <span class="tm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg>
                </span>
                <span class="tm-stat-label">Active</span>
            </div>
            <strong><?= (int) $active ?></strong>
            <small><?= (int) $inactive ?> inactive</small>
        </article>
        <?php if ($useBinary): ?>
        <article class="tm-stat is-pending">
            <div class="tm-stat-head">
                <span class="tm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                </span>
                <span class="tm-stat-label">Left team</span>
            </div>
            <strong><?= (int) $leftSum ?></strong>
            <small>Direct left sum</small>
        </article>
        <article class="tm-stat is-wallet">
            <div class="tm-stat-head">
                <span class="tm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                </span>
                <span class="tm-stat-label">Right team</span>
            </div>
            <strong><?= (int) $rightSum ?></strong>
            <small>Direct right sum</small>
        </article>
        <?php else: ?>
        <article class="tm-stat is-pending">
            <div class="tm-stat-head">
                <span class="tm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19V9"/><path d="M10 19V5"/><path d="M16 19v-7"/><path d="M22 19V8"/></svg>
                </span>
                <span class="tm-stat-label">Showing</span>
            </div>
            <strong><?= count($rows) ?></strong>
            <small><?= $q !== '' ? 'Search results' : 'All directs' ?></small>
        </article>
        <article class="tm-stat is-wallet">
            <div class="tm-stat-head">
                <span class="tm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="8"/><path d="M12 8v4l2.5 1.5"/></svg>
                </span>
                <span class="tm-stat-label">Inactive</span>
            </div>
            <strong><?= (int) $inactive ?></strong>
            <small>Not active yet</small>
        </article>
        <?php endif; ?>
    </div>

    <nav class="tm-switch" aria-label="Team pages">
        <a href="my-network.php">Network</a>
        <a href="my-direct.php" class="is-on">Direct</a>
        <a href="my-downline.php">Downline</a>
        <?php if (!empty($featLevel)): ?>
        <a href="level-tree.php">Level</a>
        <?php endif; ?>
    </nav>

    <section class="tm-card up-match-card">
        <?php user_panel_head('blue', 'Level 1', 'Direct members', 'users', '<a href="my-downline.php" class="tm-mini">Downline</a>'); ?>
        <div class="up-panel-body">
        <form method="get" class="tm-search">
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, ID, phone…">
            <button type="submit">Search</button>
        </form>
        <?php if ($q !== ''): ?>
            <a href="my-direct.php" class="tm-reset">Clear search</a>
        <?php endif; ?>

        <?php if (!$rows): ?>
            <div class="tm-empty">
                <strong><?= $q !== '' ? 'No matching directs' : 'No direct members yet' ?></strong>
                <p><?= $q !== '' ? 'Try another name, ID or phone.' : 'Share your invite link to grow your team.' ?></p>
            </div>
        <?php else: ?>
            <div class="tm-list">
                <?php foreach ($rows as $m):
                    $ini = user_initials((string) $m['full_name']);
                    $photo = user_photo_url($m['photo'] ?? null);
                    ?>
                    <article class="tm-member">
                        <div class="tm-member-top">
                            <?php if ($photo): ?>
                                <div class="tm-ava has-photo"><img src="<?= e($photo) ?>" alt=""></div>
                            <?php else: ?>
                                <div class="tm-ava"><?= e($ini) ?></div>
                            <?php endif; ?>
                            <div class="tm-member-copy">
                                <strong><?= e($m['full_name']) ?></strong>
                                <span><?= e($m['member_id']) ?> · @<?= e($m['username']) ?></span>
                                <?php if (!empty($m['phone'])): ?><span><?= e($m['phone']) ?></span><?php endif; ?>
                            </div>
                            <?= team_status_pill($m) ?>
                        </div>
                        <div class="tm-meta">
                            <?php if ($useBinary): ?>
                            <span><?= e(ucfirst((string) ($m['position'] ?: '—'))) ?></span>
                            <span>L/R <?= (int) $m['left_count'] ?>/<?= (int) $m['right_count'] ?></span>
                            <?php endif; ?>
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
