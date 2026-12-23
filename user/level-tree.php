<?php
$pageTitle = 'Level Tree';
require_once __DIR__ . '/../includes/team.php';
require_once __DIR__ . '/includes/header.php';

$uid = (int) $user['id'];
$maxLevel = max(1, min(20, (int) ($_GET['max'] ?? 10)));

$downline = team_collect_sponsor_downline($pdo, $uid, $maxLevel);
$grouped = team_group_by_level($downline);
$deepest = $grouped ? max(array_keys($grouped)) : 0;
$directCount = isset($grouped[1]) ? count($grouped[1]) : 0;
$activeCount = count(array_filter($downline, static fn ($m) => member_is_active($m)));
?>
<div class="tm">
    <div class="tm-top">
        <a href="my-network.php" class="tm-back" aria-label="Back to My Network">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>Level Team</h1>
        <span class="tm-top-spacer" aria-hidden="true"></span>
    </div>

    <section class="tm-hero">
        <span class="tm-hero-ico" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19h16M7 15V9M12 15V5M17 15v-3"/></svg>
        </span>
        <div class="tm-hero-copy">
            <strong><?= e($user['full_name']) ?></strong>
            <small><?= e($user['member_id']) ?> · Sponsor generations</small>
            <p>Level-wise team up to level <?= (int) $maxLevel ?>.</p>
        </div>
    </section>

    <div class="tm-stats">
        <article class="tm-stat is-paid">
            <div class="tm-stat-head">
                <span class="tm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>
                </span>
                <span class="tm-stat-label">Total downline</span>
            </div>
            <strong><?= count($downline) ?></strong>
            <small><?= (int) $activeCount ?> active</small>
        </article>
        <article class="tm-stat is-total">
            <div class="tm-stat-head">
                <span class="tm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19h16M7 15V9M12 15V5M17 15v-3"/></svg>
                </span>
                <span class="tm-stat-label">Levels filled</span>
            </div>
            <strong><?= count($grouped) ?></strong>
            <small>Of <?= (int) $maxLevel ?> shown</small>
        </article>
        <article class="tm-stat is-pending">
            <div class="tm-stat-head">
                <span class="tm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                </span>
                <span class="tm-stat-label">Level 1</span>
            </div>
            <strong><?= (int) $directCount ?></strong>
            <small>Direct members</small>
        </article>
        <article class="tm-stat is-wallet">
            <div class="tm-stat-head">
                <span class="tm-stat-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 19V5"/><path d="M6 11l6-6 6 6"/></svg>
                </span>
                <span class="tm-stat-label">Deepest</span>
            </div>
            <strong><?= (int) $deepest ?></strong>
            <small>Shown generation</small>
        </article>
    </div>

    <nav class="tm-switch" aria-label="Team pages">
        <a href="my-network.php">Network</a>
        <a href="my-direct.php">Direct</a>
        <a href="my-downline.php">Downline</a>
        <a href="level-tree.php" class="is-on">Level</a>
    </nav>

    <section class="tm-card up-match-card">
        <?php user_panel_head('blue', 'Depth', 'Show up to', 'levels'); ?>
        <div class="up-panel-body">
        <form method="get" class="tm-levels">
            <?php foreach ([5, 8, 10, 12, 15, 20] as $n): ?>
                <button type="submit" name="max" value="<?= $n ?>" class="<?= $maxLevel === $n ? 'is-on' : '' ?>">Up to <?= $n ?></button>
            <?php endforeach; ?>
        </form>
        <p class="tm-depth-hint">All levels up to the selected number are shown.</p>
        </div>
    </section>

    <?php if (!$grouped): ?>
    <section class="tm-card up-match-card">
        <?php user_panel_head('gold', 'Team', 'Level members', 'users'); ?>
        <div class="up-panel-body">
        <div class="tm-empty">
            <strong>No level data yet</strong>
            <p>When members join under your sponsor link, generations appear here.</p>
        </div>
        </div>
    </section>
    <?php else: foreach ($grouped as $level => $members): ?>
    <section class="tm-card up-match-card">
        <?php user_panel_head(((int) $level % 2 === 0) ? 'green' : 'blue', count($members) . ' member' . (count($members) === 1 ? '' : 's'), 'Level ' . (int) $level, 'levels'); ?>
        <div class="up-panel-body">
        <div class="tm-list">
            <?php foreach ($members as $m):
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
                        </div>
                        <?= team_status_pill($m) ?>
                    </div>
                    <div class="tm-meta">
                        <span>Sponsor <?= e($m['sponsor_mid'] ?? '—') ?></span>
                        <span><?= e($m['package_name'] ?? 'No package') ?></span>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        </div>
    </section>
    <?php endforeach; endif; ?>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
