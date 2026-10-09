<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/wallet.php';
$pageTitle = 'P2P Transfers';

wallet_ensure_schema($pdo);

$errors = [];
$q = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
if (!in_array($status, ['', 'success', 'reversed'], true)) {
    $status = '';
}
$from = trim((string) ($_GET['from'] ?? ''));
$to = trim((string) ($_GET['to'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;
$backQuery = http_build_query(array_filter(['q' => $q, 'status' => $status, 'from' => $from, 'to' => $to, 'page' => $page > 1 ? $page : null]));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reverse') {
    if (!csrf_verify()) {
        $errors[] = 'Your session expired. Please reload the page and try again.';
    } else {
        $tid = (int) ($_POST['transfer_id'] ?? 0);
        $reason = trim((string) ($_POST['reason'] ?? ''));
        $res = wallet_p2p_reverse($pdo, $tid, (int) ($_SESSION['admin_id'] ?? 0), $reason);
        if ($res['ok']) {
            log_activity('p2p_reverse', "Reversed P2P transfer #{$tid}" . ($reason !== '' ? " ({$reason})" : ''));
            flash('success', 'P2P transfer #' . $tid . ' reversed. Sender refunded (amount + charge).');
            header('Location: p2p-transfers.php' . ($backQuery !== '' ? '?' . $backQuery : ''));
            exit;
        }
        $errors[] = $res['error'] ?? 'Reversal failed.';
    }
}

$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = '(fm.member_id LIKE ? OR fm.full_name LIKE ? OR tm.member_id LIKE ? OR tm.full_name LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($status !== '') {
    $where[] = 'p.status = ?';
    $params[] = $status;
}
if ($from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
    $where[] = 'p.created_at >= ?';
    $params[] = $from . ' 00:00:00';
}
if ($to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    $where[] = 'p.created_at <= ?';
    $params[] = $to . ' 23:59:59';
}
$whereSql = implode(' AND ', $where);
$joinSql = 'FROM wallet_p2p p
    INNER JOIN members fm ON fm.id = p.from_member_id
    INNER JOIN members tm ON tm.id = p.to_member_id';

$sumStmt = $pdo->prepare("SELECT COUNT(*) AS cnt,
        COALESCE(SUM(CASE WHEN p.status = 'success' THEN p.amount ELSE 0 END), 0) AS total,
        COALESCE(SUM(CASE WHEN p.status = 'success' THEN p.charge ELSE 0 END), 0) AS charges,
        COALESCE(SUM(CASE WHEN p.status = 'reversed' THEN 1 ELSE 0 END), 0) AS reversed
    $joinSql WHERE $whereSql");
$sumStmt->execute($params);
$sum = $sumStmt->fetch() ?: ['cnt' => 0, 'total' => 0, 'charges' => 0, 'reversed' => 0];
$total = (int) $sum['cnt'];
$totalPages = max(1, (int) ceil($total / $perPage));

$stmt = $pdo->prepare("SELECT p.*, fm.member_id AS from_code, fm.full_name AS from_name, tm.member_id AS to_code, tm.full_name AS to_name
    $joinSql WHERE $whereSql ORDER BY p.id DESC LIMIT $perPage OFFSET $offset");
$stmt->execute($params);
$rows = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
<?php endforeach; ?>

<div class="stats-grid">
    <div class="stat-card"><div class="label">Transfers</div><div class="value"><?= number_format($total) ?></div></div>
    <div class="stat-card"><div class="label">Amount Moved</div><div class="value"><?= currency((float) $sum['total']) ?></div></div>
    <div class="stat-card"><div class="label">Charges Collected</div><div class="value"><?= currency((float) $sum['charges']) ?></div></div>
    <div class="stat-card"><div class="label">Reversed</div><div class="value"><?= number_format((int) $sum['reversed']) ?></div></div>
</div>

<div class="panel members-panel">
    <div class="panel-header members-toolbar">
        <div>
            <h2>Member P2P Transfers</h2>
            <p class="members-sub">Wallet transfers between members. Reverse takes the amount back from the receiver and refunds the sender (amount + charge).</p>
        </div>
    </div>
    <div class="panel-body members-filters">
        <form class="members-filter-form" method="get">
            <div class="form-group">
                <label>Search</label>
                <input type="text" name="q" value="<?= e($q) ?>" placeholder="Sender / receiver ID or name">
            </div>
            <div class="form-group">
                <label>Status</label>
                <select name="status">
                    <option value="">All</option>
                    <option value="success" <?= $status === 'success' ? 'selected' : '' ?>>Success</option>
                    <option value="reversed" <?= $status === 'reversed' ? 'selected' : '' ?>>Reversed</option>
                </select>
            </div>
            <div class="form-group">
                <label>From</label>
                <input type="date" name="from" value="<?= e($from) ?>">
            </div>
            <div class="form-group">
                <label>To</label>
                <input type="date" name="to" value="<?= e($to) ?>">
            </div>
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="p2p-transfers.php" class="btn btn-outline">Reset</a>
        </form>
    </div>
    <div class="table-wrap">
        <table class="data members-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Date</th>
                    <th>Sender</th>
                    <th>Receiver</th>
                    <th>Wallet</th>
                    <th>Amount</th>
                    <th>Charge</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="9"><div class="empty-state"><strong>No P2P transfers found</strong></div></td></tr>
            <?php else: foreach ($rows as $r): $isReversed = ($r['status'] ?? 'success') === 'reversed'; ?>
                <tr>
                    <td><?= (int) $r['id'] ?></td>
                    <td><?= e(date('d M Y, h:i A', strtotime((string) $r['created_at']))) ?></td>
                    <td>
                        <div class="member-cell">
                            <strong><a href="member-view.php?id=<?= (int) $r['from_member_id'] ?>"><?= e((string) $r['from_name']) ?></a></strong>
                            <span><?= e((string) $r['from_code']) ?></span>
                        </div>
                    </td>
                    <td>
                        <div class="member-cell">
                            <strong><a href="member-view.php?id=<?= (int) $r['to_member_id'] ?>"><?= e((string) $r['to_name']) ?></a></strong>
                            <span><?= e((string) $r['to_code']) ?></span>
                        </div>
                    </td>
                    <td><?= e(wallet_label((string) $r['wallet_type'])) ?></td>
                    <td>
                        <?= currency((float) $r['amount']) ?>
                        <?php if (!empty($r['note'])): ?><br><small><?= e((string) $r['note']) ?></small><?php endif; ?>
                    </td>
                    <td><?= currency((float) ($r['charge'] ?? 0)) ?></td>
                    <td>
                        <?php if ($isReversed): ?>
                            <span class="badge badge-cancelled">Reversed</span>
                            <?php if (!empty($r['reversed_at'])): ?><br><small><?= e(date('d M Y, h:i A', strtotime((string) $r['reversed_at']))) ?></small><?php endif; ?>
                            <?php if (!empty($r['reverse_note'])): ?><br><small><?= e((string) $r['reverse_note']) ?></small><?php endif; ?>
                        <?php else: ?>
                            <span class="badge badge-success">Success</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if (!$isReversed): ?>
                        <form method="post" onsubmit="var r = prompt('Reverse transfer #<?= (int) $r['id'] ?>? Optional reason:', ''); if (r === null) return false; this.reason.value = r; return true;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="reverse">
                            <input type="hidden" name="transfer_id" value="<?= (int) $r['id'] ?>">
                            <input type="hidden" name="reason" value="">
                            <button type="submit" class="btn btn-outline btn-sm">Reverse</button>
                        </form>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totalPages > 1): ?>
    <div class="pagination members-pagination">
        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
            <a class="<?= $i === $page ? 'active' : '' ?>" href="?<?= e(http_build_query(array_filter(['q' => $q, 'status' => $status, 'from' => $from, 'to' => $to, 'page' => $i]))) ?>"><?= $i ?></a>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
