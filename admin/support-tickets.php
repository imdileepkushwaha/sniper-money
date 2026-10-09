<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/support.php';
$pageTitle = 'Support Tickets';

support_ensure_tables($pdo);

$q = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
$type = (string) ($_GET['type'] ?? '');
$category = (string) ($_GET['category'] ?? '');
$priority = (string) ($_GET['priority'] ?? '');
if ($status !== '' && $status !== 'active' && !isset(support_statuses()[$status])) {
    $status = '';
}
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 25;
$offset = ($page - 1) * $perPage;

$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = '(t.ticket_no LIKE ? OR t.subject LIKE ? OR t.reference LIKE ? OR m.member_id LIKE ? OR m.full_name LIKE ? OR m.phone LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like, $like);
}
if ($status === 'active') {
    $where[] = "t.status IN ('open','in_progress')";
} elseif ($status !== '') {
    $where[] = 't.status = ?';
    $params[] = $status;
}
if (isset(support_types()[$type])) {
    $where[] = 't.type = ?';
    $params[] = $type;
}
if (isset(support_categories()[$category])) {
    $where[] = 't.category = ?';
    $params[] = $category;
}
if (isset(support_priorities()[$priority])) {
    $where[] = 't.priority = ?';
    $params[] = $priority;
}
$whereSql = implode(' AND ', $where);
$joinSql = 'FROM support_tickets t INNER JOIN members m ON m.id = t.member_id';

$sum = $pdo->query("SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'open'), 0) AS open_cnt,
        COALESCE(SUM(status = 'in_progress'), 0) AS prog_cnt,
        COALESCE(SUM(status = 'answered'), 0) AS ans_cnt,
        COALESCE(SUM(status = 'closed'), 0) AS closed_cnt,
        COALESCE(SUM(admin_unread = 1 AND status <> 'closed'), 0) AS unread_cnt,
        AVG(rating) AS avg_rating
    FROM support_tickets")->fetch() ?: [];

$cntStmt = $pdo->prepare("SELECT COUNT(*) $joinSql WHERE $whereSql");
$cntStmt->execute($params);
$total = (int) $cntStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));

$stmt = $pdo->prepare("SELECT t.*, m.member_id AS member_code, m.full_name AS member_name
    $joinSql WHERE $whereSql
    ORDER BY (t.status = 'closed'), t.admin_unread DESC, FIELD(t.priority, 'high', 'medium', 'low'), t.updated_at DESC
    LIMIT $perPage OFFSET $offset");
$stmt->execute($params);
$rows = $stmt->fetchAll();

$filterQs = static function (array $over = []) use ($q, $status, $type, $category, $priority): string {
    return http_build_query(array_filter(array_merge(compact('q', 'status', 'type', 'category', 'priority'), $over), static fn ($v) => $v !== '' && $v !== null));
};

require_once __DIR__ . '/../includes/header.php';
?>

<div class="stats-grid">
    <a class="stat-card" href="support-tickets.php?status=active"><div class="label">Waiting on Admin</div><div class="value"><?= number_format((int) ($sum['unread_cnt'] ?? 0)) ?></div></a>
    <a class="stat-card" href="support-tickets.php?status=open"><div class="label">Open</div><div class="value"><?= number_format((int) ($sum['open_cnt'] ?? 0)) ?></div></a>
    <a class="stat-card" href="support-tickets.php?status=in_progress"><div class="label">In Progress</div><div class="value"><?= number_format((int) ($sum['prog_cnt'] ?? 0)) ?></div></a>
    <a class="stat-card" href="support-tickets.php?status=answered"><div class="label">Answered</div><div class="value"><?= number_format((int) ($sum['ans_cnt'] ?? 0)) ?></div></a>
    <a class="stat-card" href="support-tickets.php?status=closed"><div class="label">Closed</div><div class="value"><?= number_format((int) ($sum['closed_cnt'] ?? 0)) ?></div></a>
    <div class="stat-card"><div class="label">Avg. Rating</div><div class="value"><?= $sum['avg_rating'] !== null && $sum['avg_rating'] !== '' ? number_format((float) $sum['avg_rating'], 1) . ' ★' : '—' ?></div></div>
</div>

<div class="panel members-panel">
    <div class="panel-header members-toolbar">
        <div>
            <h2>Support Tickets</h2>
            <p class="members-sub">Tickets raised by members from their ID. Open a ticket to reply — the reply appears in the member's Support page.</p>
        </div>
    </div>
    <div class="panel-body members-filters">
        <form class="members-filter-form" method="get">
            <div class="form-group">
                <label>Search</label>
                <input type="text" name="q" value="<?= e($q) ?>" placeholder="Ticket no, subject, member ID / name / phone">
            </div>
            <div class="form-group">
                <label>Status</label>
                <select name="status">
                    <option value="">All</option>
                    <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Open + In Progress</option>
                    <?php foreach (support_statuses() as $k => $label): ?>
                        <option value="<?= e($k) ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Type</label>
                <select name="type">
                    <option value="">All</option>
                    <?php foreach (support_types() as $k => $label): ?>
                        <option value="<?= e($k) ?>" <?= $type === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Category</label>
                <select name="category">
                    <option value="">All</option>
                    <?php foreach (support_categories() as $k => $label): ?>
                        <option value="<?= e($k) ?>" <?= $category === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Priority</label>
                <select name="priority">
                    <option value="">All</option>
                    <?php foreach (support_priorities() as $k => $label): ?>
                        <option value="<?= e($k) ?>" <?= $priority === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="support-tickets.php" class="btn btn-outline">Reset</a>
        </form>
    </div>
    <div class="table-wrap">
        <table class="data members-table">
            <thead>
                <tr>
                    <th>Ticket</th>
                    <th>Member</th>
                    <th>Subject</th>
                    <th>Type / Category</th>
                    <th>Priority</th>
                    <th>Status</th>
                    <th>Last Update</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="8"><div class="empty-state"><strong>No tickets found</strong></div></td></tr>
            <?php else: foreach ($rows as $r): $unread = !empty($r['admin_unread']) && $r['status'] !== 'closed'; ?>
                <tr<?= $unread ? ' style="background:#eff6ff"' : '' ?>>
                    <td>
                        <strong><a href="support-ticket.php?id=<?= (int) $r['id'] ?>"><?= e(support_ticket_label($r['ticket_no'])) ?></a></strong>
                        <?php if ($unread): ?><br><span class="badge badge-new"><?= $r['last_reply_by'] === 'member' && $r['created_at'] !== $r['updated_at'] ? 'Member replied' : 'New' ?></span><?php endif; ?>
                    </td>
                    <td>
                        <div class="member-cell">
                            <strong><a href="member-view.php?id=<?= (int) $r['member_id'] ?>"><?= e((string) $r['member_name']) ?></a></strong>
                            <span><?= e((string) $r['member_code']) ?></span>
                        </div>
                    </td>
                    <td><?= e((string) $r['subject']) ?><?php if (!empty($r['reference'])): ?><br><small>Ref: <?= e((string) $r['reference']) ?></small><?php endif; ?></td>
                    <td><?= e(support_label(support_types(), $r['type'])) ?><br><small><?= e(support_label(support_categories(), $r['category'])) ?></small></td>
                    <td><span class="badge <?= e(support_admin_badge((string) $r['priority'])) ?>"><?= e(support_label(support_priorities(), $r['priority'])) ?></span></td>
                    <td>
                        <span class="badge <?= e(support_admin_badge((string) $r['status'])) ?>"><?= e(support_label(support_statuses(), $r['status'])) ?></span>
                        <?php if (!empty($r['rating'])): ?><br><small><?= str_repeat('★', (int) $r['rating']) ?></small><?php endif; ?>
                    </td>
                    <td><?= e(date('d M Y, h:i A', strtotime((string) $r['updated_at']))) ?></td>
                    <td><a href="support-ticket.php?id=<?= (int) $r['id'] ?>" class="btn btn-outline btn-sm"><?= $r['status'] === 'closed' ? 'View' : 'Reply' ?></a></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totalPages > 1): ?>
    <div class="pagination members-pagination">
        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
            <a class="<?= $i === $page ? 'active' : '' ?>" href="?<?= e($filterQs(['page' => $i])) ?>"><?= $i ?></a>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
