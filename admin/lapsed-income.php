<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/activation.php';
$pageTitle = 'Lapsed Income';

income_lapse_ensure_table($pdo);

$q = trim((string) ($_GET['q'] ?? ''));
$reason = (string) ($_GET['reason'] ?? '');
$reasons = ['blocked', 'inactive', 'not_activated', 'not_found'];
if (!in_array($reason, $reasons, true)) {
    $reason = '';
}
$from = trim((string) ($_GET['from'] ?? ''));
$to = trim((string) ($_GET['to'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = '(s.member_id LIKE ? OR s.full_name LIKE ? OR f.member_id LIKE ? OR f.full_name LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($reason !== '') {
    $where[] = 'l.reason = ?';
    $params[] = $reason;
}
if ($from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
    $where[] = 'l.created_at >= ?';
    $params[] = $from . ' 00:00:00';
}
if ($to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    $where[] = 'l.created_at <= ?';
    $params[] = $to . ' 23:59:59';
}
$whereSql = implode(' AND ', $where);
$joinSql = 'FROM lapsed_income l
    LEFT JOIN members s ON s.id = l.member_id
    LEFT JOIN members f ON f.id = l.from_member_id';

$sumStmt = $pdo->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(l.amount), 0) AS total $joinSql WHERE $whereSql");
$sumStmt->execute($params);
$sum = $sumStmt->fetch() ?: ['cnt' => 0, 'total' => 0];
$total = (int) $sum['cnt'];
$totalPages = max(1, (int) ceil($total / $perPage));

$stmt = $pdo->prepare("SELECT l.*, s.member_id AS sponsor_code, s.full_name AS sponsor_name, f.member_id AS from_code, f.full_name AS from_name
    $joinSql WHERE $whereSql ORDER BY l.id DESC LIMIT $perPage OFFSET $offset");
$stmt->execute($params);
$rows = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="stats-grid">
    <div class="stat-card"><div class="label">Lapsed Entries</div><div class="value"><?= number_format($total) ?></div></div>
    <div class="stat-card"><div class="label">Lapsed Amount</div><div class="value"><?= currency((float) $sum['total']) ?></div></div>
</div>

<div class="panel members-panel">
    <div class="panel-header members-toolbar">
        <div>
            <h2>Lapsed Direct Income</h2>
            <p class="members-sub">Direct (referral) income that was not paid because the sponsor ID was inactive, blocked or not activated. This amount is not credited to anyone.</p>
        </div>
    </div>
    <div class="panel-body members-filters">
        <form class="members-filter-form" method="get">
            <div class="form-group">
                <label>Search</label>
                <input type="text" name="q" value="<?= e($q) ?>" placeholder="Sponsor / new member ID or name">
            </div>
            <div class="form-group">
                <label>Reason</label>
                <select name="reason">
                    <option value="">All</option>
                    <?php foreach ($reasons as $r): ?>
                        <option value="<?= e($r) ?>" <?= $reason === $r ? 'selected' : '' ?>><?= e(income_lapse_reason_label($r)) ?></option>
                    <?php endforeach; ?>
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
            <a href="lapsed-income.php" class="btn btn-outline">Reset</a>
        </form>
    </div>
    <div class="table-wrap">
        <table class="data members-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Sponsor (lost income)</th>
                    <th>From member</th>
                    <th>Amount</th>
                    <th>Reason</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="5"><div class="empty-state"><strong>No lapsed income</strong></div></td></tr>
            <?php else: foreach ($rows as $r): ?>
                <tr>
                    <td><?= e(date('d M Y, h:i A', strtotime((string) $r['created_at']))) ?></td>
                    <td>
                        <div class="member-cell">
                            <strong><a href="member-view.php?id=<?= (int) $r['member_id'] ?>"><?= e((string) ($r['sponsor_name'] ?? '—')) ?></a></strong>
                            <span><?= e((string) ($r['sponsor_code'] ?? ('#' . $r['member_id']))) ?></span>
                        </div>
                    </td>
                    <td>
                        <div class="member-cell">
                            <strong><?= e((string) ($r['from_name'] ?? '—')) ?></strong>
                            <span><?= e((string) ($r['from_code'] ?? '')) ?></span>
                        </div>
                    </td>
                    <td><?= currency((float) $r['amount']) ?></td>
                    <td><span class="badge badge-cancelled"><?= e(income_lapse_reason_label((string) $r['reason'])) ?></span></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totalPages > 1): ?>
    <div class="pagination members-pagination">
        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
            <a class="<?= $i === $page ? 'active' : '' ?>" href="?<?= e(http_build_query(array_filter(['q' => $q, 'reason' => $reason, 'from' => $from, 'to' => $to, 'page' => $i]))) ?>"><?= $i ?></a>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
