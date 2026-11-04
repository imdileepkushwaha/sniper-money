<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/wallet.php';
$pageTitle = 'Member Wallets';

wallet_ensure_schema($pdo);

// Adjust Wallet UI is temporarily hidden — keep POST disabled until re-enabled.
$allowWalletAdjust = false;

$errors = [];
$q = trim($_GET['q'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = list_per_page();
$offset = ($page - 1) * $perPage;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$allowWalletAdjust) {
        flash('error', 'Wallet adjust is temporarily disabled.');
        header('Location: wallets.php?q=' . urlencode($q));
        exit;
    }
    $memberId = (int) ($_POST['member_id'] ?? 0);
    $walletType = (string) ($_POST['wallet_type'] ?? 'income');
    $direction = (string) ($_POST['direction'] ?? 'credit');
    $amount = (float) ($_POST['amount'] ?? 0);
    $note = trim((string) ($_POST['note'] ?? ''));

    if ($memberId <= 0) {
        $errors[] = 'Select a valid member.';
    } elseif (!isset(wallet_types()[$walletType])) {
        $errors[] = 'Invalid wallet type.';
    } elseif ($amount <= 0) {
        $errors[] = 'Enter a valid amount.';
    } else {
        $adminId = (int) ($_SESSION['admin_id'] ?? 0);
        if ($direction === 'debit') {
            $res = wallet_debit($pdo, $memberId, $walletType, $amount, 'admin_debit', null, $note !== '' ? $note : 'Admin debit', $adminId);
        } else {
            $res = wallet_credit($pdo, $memberId, $walletType, $amount, 'admin_credit', null, $note !== '' ? $note : 'Admin credit', $adminId);
        }
        if ($res['ok']) {
            log_activity('wallet_' . $direction, ucfirst($direction) . " {$walletType} wallet #{$memberId} amount {$amount}");
            flash('success', wallet_label($walletType) . ' ' . $direction . 'd successfully. New balance: ' . strip_tags(currency($res['balance'])) . '.');
            header('Location: wallets.php?q=' . urlencode($q));
            exit;
        }
        $errors[] = $res['error'] ?? 'Wallet update failed.';
    }
}

$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = '(m.member_id LIKE ? OR m.username LIKE ? OR m.full_name LIKE ? OR m.email LIKE ? OR m.phone LIKE ?)';
    $like = '%' . $q . '%';
    $params = [$like, $like, $like, $like, $like];
}
$whereSql = implode(' AND ', $where);

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM members m WHERE $whereSql");
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));

$stmt = $pdo->prepare("
    SELECT m.id, m.member_id, m.username, m.full_name, m.email, m.phone, m.status,
           m.wallet_balance, m.topup_wallet_balance, m.shopping_wallet_balance
    FROM members m
    WHERE $whereSql
    ORDER BY m.id DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

$sumIncome = (float) $pdo->query('SELECT COALESCE(SUM(wallet_balance),0) FROM members')->fetchColumn();
$sumTopup = (float) $pdo->query('SELECT COALESCE(SUM(topup_wallet_balance),0) FROM members')->fetchColumn();
$sumShop = (float) $pdo->query('SELECT COALESCE(SUM(shopping_wallet_balance),0) FROM members')->fetchColumn();
$memberCount = (int) $pdo->query('SELECT COUNT(*) FROM members')->fetchColumn();

$types = wallet_types();
require_once __DIR__ . '/../includes/header.php';
?>

<div class="mw-page">
    <div class="mw-stats">
        <article class="mw-stat is-green">
            <span class="mw-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 1v22"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>
            </span>
            <div>
                <span class="mw-stat-label">Income Wallets</span>
                <strong><?= currency($sumIncome) ?></strong>
            </div>
        </article>
        <article class="mw-stat is-blue">
            <span class="mw-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
            </span>
            <div>
                <span class="mw-stat-label">Topup Wallets</span>
                <strong><?= currency($sumTopup) ?></strong>
            </div>
        </article>
        <article class="mw-stat is-purple">
            <span class="mw-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 6h15l-1.5 9h-12z"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/><path d="M6 6L5 3H2"/></svg>
            </span>
            <div>
                <span class="mw-stat-label">Shopping Wallets</span>
                <strong><?= currency($sumShop) ?></strong>
            </div>
        </article>
        <article class="mw-stat is-slate">
            <span class="mw-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>
            </span>
            <div>
                <span class="mw-stat-label">Members</span>
                <strong><?= number_format($memberCount) ?></strong>
            </div>
        </article>
    </div>

    <?php foreach ($errors as $err): ?>
        <div class="alert alert-error"><?= e($err) ?></div>
    <?php endforeach; ?>

    <?php if ($allowWalletAdjust): ?>
    <div class="panel">
        <div class="panel-header">
            <div>
                <h2>Adjust Wallet</h2>
                <p class="members-sub">Credit or debit Income / Topup / Shopping wallet for a member</p>
            </div>
        </div>
        <div class="panel-body">
            <form method="post" class="filters" style="align-items:end">
                <div class="form-group">
                    <label>Member ID (internal)</label>
                    <input type="number" name="member_id" min="1" required placeholder="members.id" value="<?= e($_POST['member_id'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label>Wallet</label>
                    <select name="wallet_type" required>
                        <?php foreach ($types as $key => $meta): ?>
                            <option value="<?= e($key) ?>" <?= (($_POST['wallet_type'] ?? 'income') === $key) ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Action</label>
                    <select name="direction" required>
                        <option value="credit" <?= (($_POST['direction'] ?? '') === 'debit') ? '' : 'selected' ?>>Credit (+)</option>
                        <option value="debit" <?= (($_POST['direction'] ?? '') === 'debit') ? 'selected' : '' ?>>Debit (−)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Amount</label>
                    <input type="number" name="amount" min="0.01" step="0.01" required value="<?= e($_POST['amount'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label>Note</label>
                    <input type="text" name="note" maxlength="200" value="<?= e($_POST['note'] ?? '') ?>" placeholder="Optional note">
                </div>
                <button type="submit" class="btn btn-primary">Submit</button>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <div class="panel mw-panel">
        <div class="panel-header members-toolbar">
            <div>
                <h2>Member Wallet Balances</h2>
                <p class="members-sub">Showing <?= count($rows) ?> of <?= number_format($total) ?> members</p>
            </div>
            <a href="wallet-topup-requests.php" class="btn btn-outline btn-sm">Topup Requests</a>
        </div>

        <div class="panel-body members-filters">
            <form class="members-filter-form mw-filter" method="get">
                <div class="search-field">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search member ID, name, phone…">
                </div>
                <button type="submit" class="btn btn-primary">Search</button>
                <a href="wallets.php" class="btn btn-outline">Reset</a>
            </form>
        </div>

        <?php if (!$rows): ?>
            <div class="act-empty">
                <div class="act-empty-visual" aria-hidden="true">
                    <span class="act-empty-ring"></span>
                    <span class="act-empty-ico">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
                    </span>
                </div>
                <strong><?= $q !== '' ? 'No matching members' : 'No members yet' ?></strong>
                <p><?= $q !== '' ? 'Try a different search term.' : 'Member wallets will appear here after registrations.' ?></p>
                <?php if ($q !== ''): ?>
                    <a href="wallets.php" class="btn btn-primary btn-sm">Clear search</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="mw-list" role="list">
                <?php foreach ($rows as $r):
                    $income = (float) $r['wallet_balance'];
                    $topup = (float) ($r['topup_wallet_balance'] ?? 0);
                    $shop = (float) ($r['shopping_wallet_balance'] ?? 0);
                    $totalBal = $income + $topup + $shop;
                    $initial = strtoupper(substr((string) ($r['full_name'] ?: '?'), 0, 1));
                ?>
                <article class="mw-row" role="listitem">
                    <div class="mw-row-member">
                        <span class="mw-avatar" aria-hidden="true"><?= e($initial) ?></span>
                        <div class="mw-row-meta">
                            <a class="mw-name" href="member-view.php?id=<?= (int) $r['id'] ?>"><?= e($r['full_name']) ?></a>
                            <span class="mw-codes">
                                <em><?= e($r['member_id']) ?></em>
                                <span>·</span>
                                <span>@<?= e($r['username']) ?></span>
                            </span>
                            <?= status_badge($r['status']) ?>
                        </div>
                    </div>

                    <div class="mw-bals">
                        <div class="mw-bal is-income">
                            <span>Income</span>
                            <strong><?= currency($income) ?></strong>
                        </div>
                        <div class="mw-bal is-topup">
                            <span>Topup</span>
                            <strong><?= currency($topup) ?></strong>
                        </div>
                        <div class="mw-bal is-shop">
                            <span>Shopping</span>
                            <strong><?= currency($shop) ?></strong>
                        </div>
                        <div class="mw-bal is-total">
                            <span>Total</span>
                            <strong><?= currency($totalBal) ?></strong>
                        </div>
                    </div>

                    <div class="mw-row-actions">
                        <a href="member-view.php?id=<?= (int) $r['id'] ?>" class="btn btn-outline btn-sm">View</a>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
            <?php list_pager($page, $totalPages); ?>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
