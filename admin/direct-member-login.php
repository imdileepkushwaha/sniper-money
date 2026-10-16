<?php
require_once __DIR__ . '/../config/database.php';
$pageTitle = 'Direct Member Login';

$error = '';
$nameQ = trim($_GET['name'] ?? '');
$memberCode = trim($_GET['member_id'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $memberId = (int) ($_POST['member_id'] ?? 0);
    $stmt = $pdo->prepare("SELECT * FROM members WHERE id = ? AND status IN ('active','inactive')");
    $stmt->execute([$memberId]);
    $member = $stmt->fetch();

    if (!$member) {
        $error = 'Member not found, or this account is blocked.';
    } else {
        // Same session keys as user/login.php — real user panel access
        $_SESSION['user_id'] = (int) $member['id'];
        $_SESSION['user_name'] = $member['full_name'];
        $_SESSION['user_code'] = $member['member_id'];
        $_SESSION['user_login_by_admin'] = true;
        $_SESSION['user_login_admin_id'] = $_SESSION['admin_id'] ?? null;
        session_touch('user');

        // Keep admin session alive in the original tab
        if (!empty($_SESSION['admin_id'])) {
            session_touch('admin');
        }

        log_activity('direct_member_login', 'Admin logged in as ' . $member['member_id']);
        header('Location: ../user/index.php');
        exit;
    }
}

$where = "status IN ('active','inactive')";
$params = [];
if ($nameQ !== '') {
    $where .= ' AND full_name LIKE ?';
    $params[] = '%' . $nameQ . '%';
}
if ($memberCode !== '') {
    $where .= ' AND member_id LIKE ?';
    $params[] = '%' . $memberCode . '%';
}

$stmt = $pdo->prepare("SELECT id, member_id, username, full_name, email, phone, wallet_balance, status FROM members WHERE $where ORDER BY id DESC");
$stmt->execute($params);
$members = $stmt->fetchAll();
[$members, $listPage, $listPages] = list_slice($members);

require_once __DIR__ . '/../includes/header.php';
?>

<div class="panel">
    <div class="panel-header"><h2>Direct Member Login</h2></div>
    <div class="panel-body">
        <p style="color:var(--ink-muted);margin-bottom:1rem;font-size:0.9rem">
            Login as member opens the real user dashboard in a <strong>new tab</strong>. Your admin session stays in this tab.
        </p>
        <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

        <form class="filters" method="get" data-no-autosubmit>
            <div class="form-group">
                <label>Name</label>
                <input type="text" name="name" value="<?= e($nameQ) ?>" placeholder="Member name">
            </div>
            <div class="form-group">
                <label>Member ID</label>
                <input type="text" name="member_id" value="<?= e($memberCode) ?>" placeholder="Member ID">
            </div>
            <button type="submit" class="btn btn-primary">Search</button>
            <a href="direct-member-login.php" class="btn btn-outline">Reset</a>
        </form>
    </div>
    <div class="table-wrap">
        <table class="data">
            <thead>
                <tr>
                    <th>Member ID</th>
                    <th>Name</th>
                    <th>Username</th>
                    <th>Email</th>
                    <th>Wallet</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$members): ?>
                <tr><td colspan="7">No members found.</td></tr>
            <?php else: foreach ($members as $m): ?>
                <tr>
                    <td><?= e($m['member_id']) ?></td>
                    <td><strong><?= e($m['full_name']) ?></strong></td>
                    <td><?= e($m['username']) ?></td>
                    <td><?= e($m['email']) ?></td>
                    <td><?= currency((float)$m['wallet_balance']) ?></td>
                    <td><?= status_badge((string) $m['status']) ?></td>
                    <td>
                        <form method="post" target="_blank" rel="noopener" style="display:inline">
                            <input type="hidden" name="member_id" value="<?= (int)$m['id'] ?>">
                            <button type="submit" class="btn btn-accent btn-sm" data-confirm="Login as <?= e($m['member_id']) ?> in a new tab?">Login as Member</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php list_pager($listPage, $listPages); ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
