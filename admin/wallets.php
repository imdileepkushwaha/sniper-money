<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/wallet.php';
require_once __DIR__ . '/../includes/sniper_plan.php';
$pageTitle = 'Member Wallets';

wallet_ensure_schema($pdo);
if (sniper_plan_enabled()) {
    sniper_plan_ensure_schema($pdo);
}
$sniperDepositOnly = sniper_plan_enabled() && wallet_enabled('topup');

$errors = [];
$q = trim($_GET['q'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = list_per_page();
$offset = ($page - 1) * $perPage;
$creditCode = strtoupper(trim((string) ($_POST['member_code'] ?? $_GET['credit'] ?? '')));
$creditWallet = (string) ($_POST['wallet_type'] ?? ($sniperDepositOnly ? 'topup' : 'income'));
if ($sniperDepositOnly) {
    $creditWallet = 'topup';
}
$creditAmount = trim((string) ($_POST['amount'] ?? ''));
$creditNote = trim((string) ($_POST['note'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['action'] ?? '') === 'credit') {
    if (!csrf_verify()) {
        $errors[] = 'Your session expired. Please reload the page and try again.';
    } else {
        $amount = function_exists('app_parse_money') ? app_parse_money($creditAmount) : round((float) $creditAmount, 2);
        $hardMax = function_exists('app_money_request_max') ? app_money_request_max() : 0.0;
        $member = null;
        if ($creditCode === '') {
            $errors[] = 'Enter a member ID.';
        } else {
            $find = $pdo->prepare('SELECT id, member_id, full_name, status FROM members WHERE member_id = ? OR username = ? LIMIT 1');
            $find->execute([$creditCode, $creditCode]);
            $member = $find->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$member) {
                $errors[] = 'Member not found. Check the member ID.';
            } elseif (($member['status'] ?? '') === 'blocked') {
                $errors[] = 'This member is blocked. Unblock the ID before adding fund.';
            }
        }
        if ($sniperDepositOnly) {
            $creditWallet = 'topup';
        }
        if (!isset(wallet_types()[$creditWallet]) || !wallet_enabled($creditWallet)) {
            $errors[] = 'Select an enabled wallet.';
        }
        if ($amount <= 0) {
            $errors[] = 'Enter a valid amount.';
        } elseif ($hardMax > 0 && $amount > $hardMax + 0.00001) {
            $errors[] = 'Amount is too large.';
        }
        if (!$errors && $member) {
            $adminId = (int) ($_SESSION['admin_id'] ?? 0);
            $memberId = (int) $member['id'];
            $res = wallet_credit(
                $pdo,
                $memberId,
                $creditWallet,
                $amount,
                'admin_credit',
                null,
                $creditNote !== '' ? $creditNote : 'Admin fund added',
                $adminId > 0 ? $adminId : null,
                false
            );
            if ($res['ok']) {
                log_activity('wallet_credit', 'Admin credit ' . $creditWallet . ' wallet ' . $member['member_id'] . ' amount ' . $amount);
                flash(
                    'success',
                    currency($amount) . ' added to ' . wallet_label($creditWallet) . ' of ' . $member['member_id']
                    . '. New balance: ' . strip_tags(currency((float) $res['balance'])) . '.'
                );
                header('Location: wallets.php?q=' . urlencode((string) $member['member_id']));
                exit;
            }
            $errors[] = $res['error'] ?? 'Could not add fund.';
        }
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

$memberCount = (int) $pdo->query('SELECT COUNT(*) FROM members')->fetchColumn();

$types = wallet_types();
$enabledTypes = wallet_types_enabled();
if ($enabledTypes && !isset($enabledTypes[$creditWallet])) {
    $creditWallet = (string) array_key_first($enabledTypes);
}
$sumByKey = [];
foreach (array_keys($enabledTypes) as $ek) {
    $sumByKey[$ek] = wallet_sum_all($pdo, $ek);
}
$statTone = [
    'income' => 'is-green',
    'topup' => 'is-blue',
    'shopping' => 'is-purple',
];
$statIco = [
    'income' => '<path d="M12 1v22"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/>',
    'topup' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
    'shopping' => '<path d="M6 6h15l-1.5 9h-12z"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/><path d="M6 6L5 3H2"/>',
];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="mw-page">
    <div class="mw-stats">
        <?php foreach ($enabledTypes as $ek => $emeta): ?>
        <article class="mw-stat <?= e($statTone[$ek] ?? 'is-slate') ?>">
            <span class="mw-stat-ico" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><?= $statIco[$ek] ?? $statIco['topup'] ?></svg>
            </span>
            <div>
                <span class="mw-stat-label"><?= e($emeta['label']) ?></span>
                <strong><?= currency((float) ($sumByKey[$ek] ?? 0)) ?></strong>
            </div>
        </article>
        <?php endforeach; ?>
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

    <div class="panel mw-credit" id="mwCredit">
        <div class="panel-header">
            <div>
                <h2>Add fund to wallet</h2>
                <p class="members-sub"><?= $sniperDepositOnly
                    ? 'Credit Topup Wallet by member ID. This fund can be used only for invest. Income wallets stay separate for withdrawal.'
                    : 'Credit a member wallet by member ID. This adds wallet balance only.' ?></p>
            </div>
        </div>
        <div class="panel-body">
            <?php if (!$enabledTypes): ?>
                <div class="alert alert-error">No wallet is enabled. Turn a wallet on before adding fund.</div>
            <?php else: ?>
            <form method="post" class="mw-credit-form" autocomplete="off">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="credit">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="member_code">Member ID *</label>
                        <input type="text" id="member_code" name="member_code" required maxlength="40" placeholder="SM544849" value="<?= e($creditCode) ?>">
                    </div>
                    <div class="form-group">
                        <label for="wallet_type">Wallet *</label>
                        <?php if ($sniperDepositOnly): ?>
                            <input type="hidden" name="wallet_type" value="topup">
                            <input type="text" id="wallet_type" value="<?= e(wallet_label('topup')) ?>" readonly>
                        <?php else: ?>
                        <select id="wallet_type" name="wallet_type" required>
                            <?php foreach ($enabledTypes as $key => $meta): ?>
                                <option value="<?= e($key) ?>" <?= $creditWallet === $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label for="amount">Amount *</label>
                        <input type="number" id="amount" name="amount" min="0.01" step="0.01" required placeholder="0.00" value="<?= e($creditAmount) ?>">
                    </div>
                    <div class="form-group">
                        <label for="note">Note</label>
                        <input type="text" id="note" name="note" maxlength="200" placeholder="Optional note" value="<?= e($creditNote) ?>">
                    </div>
                </div>
                <div class="mw-credit-actions">
                    <button type="submit" class="btn btn-primary" data-confirm="Add this fund to the member wallet?">Add fund</button>
                </div>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="panel mw-panel">
        <div class="panel-header members-toolbar">
            <div>
                <h2>Member Wallet Balances</h2>
                <p class="members-sub">Showing <?= count($rows) ?> of <?= number_format($total) ?> members</p>
            </div>
            <?php if (wallet_enabled('topup')): ?>
            <a href="wallet-topup-requests.php" class="btn btn-outline btn-sm">Topup Requests</a>
            <?php endif; ?>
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
                    $balMap = wallet_get_balances($pdo, (int) $r['id']);
                    $totalBal = 0.0;
                    foreach (array_keys($enabledTypes) as $ek) {
                        $totalBal += (float) ($balMap[$ek] ?? 0);
                    }
                    $balClass = ['income' => 'is-income', 'topup' => 'is-topup', 'shopping' => 'is-shop'];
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
                        <?php foreach ($enabledTypes as $ek => $emeta): ?>
                        <div class="mw-bal <?= e($balClass[$ek] ?? 'is-total') ?>">
                            <span><?= e($emeta['short']) ?></span>
                            <strong><?= currency((float) ($balMap[$ek] ?? 0)) ?></strong>
                        </div>
                        <?php endforeach; ?>
                        <div class="mw-bal is-total">
                            <span>Total</span>
                            <strong><?= currency($totalBal) ?></strong>
                        </div>
                    </div>

                    <div class="mw-row-actions">
                        <a href="wallets.php?credit=<?= e(urlencode((string) $r['member_id'])) ?>#mwCredit" class="btn btn-primary btn-sm">Add fund</a>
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
