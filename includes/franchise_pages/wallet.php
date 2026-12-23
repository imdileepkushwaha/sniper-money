<?php
require_once __DIR__ . '/_boot.php';
$pageTitle = 'Franchisee Wallet';

$adminId = (int) ($franchise_actor_id ?? 0);
$status = (string) ($_GET['status'] ?? $_POST['status'] ?? 'pending');
if (!in_array($status, ['pending', 'approved', 'rejected', ''], true)) {
    $status = 'pending';
}
$q = trim((string) ($_GET['q'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int) ($_POST['id'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');
    $note = trim((string) ($_POST['admin_note'] ?? ''));
    if ($action === 'approve') {
        $result = franchise_wallet_approve($pdo, $id, $adminId, $note !== '' ? $note : null);
        flash($result['ok'] ? 'success' : 'error', $result['message']);
        if ($result['ok']) {
            log_activity('franchise_wallet_approve', "Approved franchise wallet #$id");
        }
    } elseif ($action === 'reject') {
        $result = franchise_wallet_reject($pdo, $id, $adminId, $note !== '' ? $note : 'Rejected by admin');
        flash($result['ok'] ? 'success' : 'error', $result['message']);
        if ($result['ok']) {
            log_activity('franchise_wallet_reject', "Rejected franchise wallet #$id");
        }
    }
    $redir = 'franchisee-wallet.php';
    $qs = [];
    if ($status !== '') {
        $qs['status'] = $status;
    }
    if ($q !== '') {
        $qs['q'] = $q;
    }
    if ($qs) {
        $redir .= '?' . http_build_query($qs);
    }
    header('Location: ' . $redir);
    exit;
}

franchise_wallet_close_duplicate_pendings($pdo);

$pendingCount = (int) $pdo->query("SELECT COUNT(*) FROM franchisee_wallet_topups WHERE status = 'pending'")->fetchColumn();
$approvedCount = (int) $pdo->query("SELECT COUNT(*) FROM franchisee_wallet_topups WHERE status = 'approved'")->fetchColumn();
$rejectedCount = (int) $pdo->query("SELECT COUNT(*) FROM franchisee_wallet_topups WHERE status = 'rejected'")->fetchColumn();
$pendingSum = (float) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM franchisee_wallet_topups WHERE status = 'pending'")->fetchColumn();

$rows = franchise_wallet_requests($pdo, array_filter([
    'status' => $status !== '' ? $status : null,
    'q' => $q !== '' ? $q : null,
], static fn ($v) => $v !== null));

$heading = match ($status) {
    'approved' => 'Approved Requests',
    'rejected' => 'Rejected Requests',
    '' => 'All Wallet Requests',
    default => 'Pending Wallet Requests',
};

franchise_header();
?>

<div class="stats-grid">
    <div class="stat-card accent"><div class="label">Pending Requests</div><div class="value"><?= $pendingCount ?></div></div>
    <div class="stat-card"><div class="label">Pending Amount</div><div class="value"><?= currency($pendingSum) ?></div></div>
    <div class="stat-card"><div class="label">Approved</div><div class="value"><?= $approvedCount ?></div></div>
    <div class="stat-card"><div class="label">Rejected</div><div class="value"><?= $rejectedCount ?></div></div>
</div>

<div class="panel">
    <div class="panel-header">
        <h2><?= e($heading) ?> (<?= count($rows) ?>)</h2>
    </div>
    <div class="panel-body">
        <form class="filters" method="get">
            <div class="form-group">
                <label>Status</label>
                <select name="status">
                    <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="approved" <?= $status === 'approved' ? 'selected' : '' ?>>Approved</option>
                    <option value="rejected" <?= $status === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                    <option value="" <?= $status === '' ? 'selected' : '' ?>>All</option>
                </select>
            </div>
            <div class="form-group">
                <label>Search</label>
                <input type="text" name="q" value="<?= e($q) ?>" placeholder="Franchisee / code / reference / phone">
            </div>
            <div class="form-group" style="align-self:end">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="franchisee-wallet.php" class="btn btn-outline">Reset</a>
            </div>
        </form>

        <?php if (!$rows): ?>
        <div class="empty-state" style="padding:2rem;text-align:center;color:#64748b">
            <strong><?= ($q !== '' || $status !== 'pending') ? 'No matching requests' : 'No pending requests' ?></strong>
            <p><?= ($q !== '' || $status !== 'pending')
                ? 'Nothing matches your filters.'
                : 'When a franchisee submits Add Wallet Balance, pending requests appear here.' ?></p>
        </div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Franchisee</th>
                        <th>Amount</th>
                        <th>Mode</th>
                        <th>Reference</th>
                        <th>Proof</th>
                        <th>Wallet</th>
                        <th>Status</th>
                        <th>Submitted</th>
                        <th><?= $status === 'pending' || $status === '' ? 'Actions' : 'Note' ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $r):
                    $st = (string) ($r['status'] ?? '');
                    $proof = trim((string) ($r['proof_path'] ?? ''));
                    $proofUrl = $proof !== '' ? '../' . ltrim($proof, '/') : '';
                    $submitted = app_datetime((string) ($r['created_at'] ?? ''), 'd M Y H:i');
                    ?>
                    <tr>
                        <td>#<?= (int) $r['id'] ?></td>
                        <td>
                            <strong><?= e($r['franchisee_name']) ?></strong><br>
                            <small><?= e($r['franchisee_code']) ?><?= !empty($r['phone']) ? ' · ' . e($r['phone']) : '' ?></small>
                        </td>
                        <td><strong><?= currency((float) $r['amount']) ?></strong></td>
                        <td><?= e(strtoupper((string) ($r['payment_mode'] ?? '—'))) ?></td>
                        <td>
                            <strong><?= e($r['utr_reference'] ?: '—') ?></strong>
                            <?php if (!empty($r['note'])): ?>
                                <br><small><?= e($r['note']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($proofUrl): ?>
                                <a href="<?= e($proofUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm">View</a>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>
                        <td><?= currency((float) ($r['wallet_balance'] ?? 0)) ?></td>
                        <td><?= status_badge($st) ?></td>
                        <td>
                            <?= e($submitted) ?>
                            <?php if ($st !== 'pending' && !empty($r['reviewed_at'])): ?>
                                <br><small>Processed: <?= e(app_datetime((string) $r['reviewed_at'], 'd M Y H:i')) ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($st === 'pending'): ?>
                            <form method="post" style="display:flex;gap:0.35rem;flex-wrap:wrap;align-items:center">
                                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                <input type="hidden" name="status" value="<?= e($status) ?>">
                                <input type="text" name="admin_note" placeholder="Note" style="width:90px">
                                <button type="submit" name="action" value="approve" class="btn btn-primary btn-sm" onclick="return confirm('Credit franchise wallet for this request?')">Approve</button>
                                <button type="submit" name="action" value="reject" class="btn btn-outline btn-sm" onclick="return confirm('Reject this franchise wallet request?')">Reject</button>
                            </form>
                            <?php else: ?>
                                <small><?= e($r['admin_note'] ?: '—') ?></small>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php franchise_footer(); ?>
