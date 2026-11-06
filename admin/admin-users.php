<?php
require_once __DIR__ . '/../config/database.php';
require_admin();
$pageTitle = 'Sub Admins';

admin_roles_ensure_schema($pdo);
$meId = (int) $_SESSION['admin_id'];
$errors = [];

$findAdmin = static function (int $id) use ($pdo): ?array {
    $stmt = $pdo->prepare('SELECT * FROM admins WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        flash('error', 'Session expired. Please try again.');
        header('Location: admin-users.php');
        exit;
    }
    $action = $_POST['action'] ?? 'save';
    $id = (int) ($_POST['id'] ?? 0);
    $target = $id > 0 ? $findAdmin($id) : null;

    if (in_array($action, ['toggle', 'delete'], true)) {
        if (!$target || ($target['role'] ?? 'main') !== 'sub' || $id === $meId) {
            flash('error', 'The main admin account cannot be blocked or deleted.');
        } elseif ($action === 'toggle') {
            $new = $target['status'] === 'active' ? 'inactive' : 'active';
            $pdo->prepare('UPDATE admins SET status = ? WHERE id = ?')->execute([$new, $id]);
            log_activity('admin_user_' . ($new === 'active' ? 'unblock' : 'block'), $target['username']);
            flash('success', 'Admin ' . $target['username'] . ($new === 'active' ? ' activated.' : ' blocked. They are logged out on their next page load.'));
        } else {
            try {
                $pdo->prepare("DELETE FROM admins WHERE id = ? AND role = 'sub'")->execute([$id]);
                log_activity('admin_user_delete', $target['username']);
                flash('success', 'Admin ' . $target['username'] . ' deleted.');
            } catch (PDOException $e) {
                flash('error', 'This admin has linked records and cannot be deleted. Block the account instead.');
            }
        }
        header('Location: admin-users.php');
        exit;
    }

    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $username = trim((string) ($_POST['username'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $roleId = (int) ($_POST['role_id'] ?? 0);
    $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
    $isMainTarget = $target && ($target['role'] ?? 'main') !== 'sub';

    if ($id > 0 && !$target) {
        $errors[] = 'Admin user not found.';
    }
    if ($fullName === '' || mb_strlen($fullName) > 100) {
        $errors[] = 'Full name is required.';
    }
    if (!preg_match('/^[A-Za-z0-9_.]{3,50}$/', $username)) {
        $errors[] = 'Username must be 3-50 characters (letters, numbers, _ or .).';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }
    if ($id === 0 || $password !== '') {
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        } elseif ($password !== (string) ($_POST['password_confirm'] ?? '')) {
            $errors[] = 'Password and confirm password do not match.';
        }
    }
    if (!$isMainTarget) {
        $stmt = $pdo->prepare("SELECT id FROM admin_roles WHERE id = ? AND status = 'active'");
        $stmt->execute([$roleId]);
        if (!$stmt->fetchColumn()) {
            $errors[] = 'Select an active role.';
        }
    }
    if (!$errors) {
        $stmt = $pdo->prepare('SELECT username, email FROM admins WHERE (username = ? OR email = ?) AND id <> ? LIMIT 1');
        $stmt->execute([$username, $email, $id]);
        if ($dup = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $errors[] = strcasecmp($dup['username'], $username) === 0 ? 'This username is already taken.' : 'This email is already used by another admin.';
        }
    }

    if (!$errors) {
        if ($id > 0) {
            $sets = ['full_name = ?', 'username = ?', 'email = ?'];
            $params = [$fullName, $username, $email];
            if (!$isMainTarget) {
                $sets[] = 'role_id = ?';
                $sets[] = 'status = ?';
                $params[] = $roleId;
                $params[] = $status;
            }
            if ($password !== '') {
                $sets[] = 'password = ?';
                $params[] = password_hash($password, PASSWORD_DEFAULT);
            }
            $params[] = $id;
            $pdo->prepare('UPDATE admins SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($params);
            if ($id === $meId) {
                $_SESSION['admin_name'] = $fullName;
                $_SESSION['admin_username'] = $username;
            }
            log_activity('admin_user_edit', $username . ($password !== '' ? ' (password reset)' : ''));
            flash('success', 'Admin ' . $username . ' updated.');
        } else {
            if (!ops_can_create_sub_admin($pdo)) {
                $errors[] = 'Sub-admin limit reached (max ' . ops_max_sub_admins() . '). Ask Super Admin to raise the limit in Ops Center.';
            } else {
                $pdo->prepare("INSERT INTO admins (username, email, password, full_name, role, role_id, status, created_by) VALUES (?, ?, ?, ?, 'sub', ?, ?, ?)")
                    ->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT), $fullName, $roleId, $status, $meId]);
                log_activity('admin_user_add', $username);
                flash('success', 'Admin ' . $username . ' created. They can sign in from the admin login page.');
            }
        }
        if (!$errors) {
            header('Location: admin-users.php');
            exit;
        }
    }
}

$edit = isset($_GET['edit']) ? $findAdmin((int) $_GET['edit']) : null;
$src = $errors ? $_POST : ($edit ?? []);
$form = [
    'id' => (int) ($errors ? ($_POST['id'] ?? 0) : ($edit['id'] ?? 0)),
    'full_name' => (string) ($src['full_name'] ?? ''),
    'username' => (string) ($src['username'] ?? ''),
    'email' => (string) ($src['email'] ?? ''),
    'role_id' => (int) ($src['role_id'] ?? 0),
    'status' => (string) ($src['status'] ?? 'active'),
];
$formTarget = $form['id'] > 0 ? $findAdmin($form['id']) : null;
$formIsMain = $formTarget && ($formTarget['role'] ?? 'main') !== 'sub';

$roles = admin_roles_list($pdo);
$activeRoles = array_filter($roles, static fn ($r) => $r['status'] === 'active');
$rows = $pdo->query('SELECT a.id, a.username, a.email, a.full_name, a.role, a.status, a.last_login, a.created_at, r.name AS role_name, r.status AS role_status
    FROM admins a LEFT JOIN admin_roles r ON r.id = a.role_id
    ORDER BY (a.role = \'main\') DESC, a.full_name')->fetchAll(PDO::FETCH_ASSOC);

$stats = ['total' => count($rows), 'active' => 0, 'blocked' => 0];
foreach ($rows as $r) {
    if ($r['role'] === 'sub') {
        $stats[$r['status'] === 'active' ? 'active' : 'blocked']++;
    }
}
$listTotal = count($rows);
[$rows, $listPage, $listPages] = list_slice($rows);
require_once __DIR__ . '/../includes/header.php';
?>

<div class="ar-tabs">
    <a href="admin-users.php" class="is-active">Sub Admins</a>
    <a href="admin-roles.php">Roles &amp; Permissions</a>
</div>

<div class="stats-grid">
    <div class="stat-card accent"><div class="label">Total Admins</div><div class="value"><?= $stats['total'] ?></div></div>
    <div class="stat-card"><div class="label">Active Sub Admins</div><div class="value"><?= $stats['active'] ?></div></div>
    <div class="stat-card"><div class="label">Blocked Sub Admins</div><div class="value"><?= $stats['blocked'] ?></div></div>
    <a href="admin-roles.php" class="stat-card"><div class="label">Roles</div><div class="value"><?= count($roles) ?></div></a>
</div>

<div class="panel">
    <div class="panel-header">
        <h2><?= $form['id'] ? ($formIsMain ? 'Edit Main Admin' : 'Edit Sub Admin') : 'Add Sub Admin' ?></h2>
        <a href="admin-roles.php" class="btn btn-outline btn-sm">Manage Roles</a>
    </div>
    <div class="panel-body">
        <?php if ($errors): ?><div class="alert alert-error"><?= e(implode(' ', $errors)) ?></div><?php endif; ?>
        <?php if (!$activeRoles && !$formIsMain): ?>
        <div class="alert alert-info">Create a role first in <a href="admin-roles.php">Roles &amp; Permissions</a>, then add sub admins with that role.</div>
        <?php endif; ?>
        <form method="post" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $form['id'] ?>">
            <div class="form-grid">
                <div class="form-group">
                    <label>Full Name *</label>
                    <input type="text" name="full_name" maxlength="100" value="<?= e($form['full_name']) ?>" required>
                </div>
                <div class="form-group">
                    <label>Username *</label>
                    <input type="text" name="username" maxlength="50" value="<?= e($form['username']) ?>" pattern="[A-Za-z0-9_.]{3,50}" required>
                </div>
                <div class="form-group">
                    <label>Email *</label>
                    <input type="email" name="email" maxlength="100" value="<?= e($form['email']) ?>" required>
                </div>
                <?php if ($formIsMain): ?>
                <div class="form-group">
                    <label>Role</label>
                    <input type="text" value="Main Admin (full access)" disabled>
                </div>
                <?php else: ?>
                <div class="form-group">
                    <label>Role *</label>
                    <select name="role_id" required>
                        <option value="">Select role</option>
                        <?php foreach ($activeRoles as $r): ?>
                        <option value="<?= (int) $r['id'] ?>" <?= $form['role_id'] === (int) $r['id'] ? 'selected' : '' ?>><?= e($r['name']) ?> (<?= count(admin_role_pages($r['permissions'])) ?> pages)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Status</label>
                    <select name="status">
                        <option value="active" <?= $form['status'] !== 'inactive' ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= $form['status'] === 'inactive' ? 'selected' : '' ?>>Blocked</option>
                    </select>
                </div>
                <?php endif; ?>
                <div class="form-group">
                    <label><?= $form['id'] ? 'New Password' : 'Password *' ?></label>
                    <input type="password" name="password" minlength="8" autocomplete="new-password" <?= $form['id'] ? 'placeholder="Leave blank to keep current"' : 'required' ?>>
                </div>
                <div class="form-group">
                    <label><?= $form['id'] ? 'Confirm New Password' : 'Confirm Password *' ?></label>
                    <input type="password" name="password_confirm" minlength="8" autocomplete="new-password" <?= $form['id'] ? '' : 'required' ?>>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $form['id'] ? 'Update Admin' : 'Create Admin' ?></button>
                <?php if ($form['id']): ?><a href="admin-users.php" class="btn btn-outline">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>
</div>

<div class="panel">
    <div class="panel-header"><h2>All Admin Users (<?= (int) $listTotal ?>)</h2></div>
    <div class="table-wrap">
        <table class="data">
            <thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Status</th><th>Last Login</th><th>Created</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): $isMain = $r['role'] !== 'sub'; ?>
                <tr>
                    <td>
                        <strong><?= e($r['full_name']) ?></strong>
                        <?php if ((int) $r['id'] === $meId): ?><span class="ar-pill is-me">You</span><?php endif; ?>
                        <br><small class="muted"><?= e($r['email']) ?></small>
                    </td>
                    <td>@<?= e($r['username']) ?></td>
                    <td>
                        <?php if ($isMain): ?>
                        <span class="ar-role is-main">Main Admin</span>
                        <?php elseif ($r['role_name']): ?>
                        <span class="ar-role"><?= e($r['role_name']) ?></span>
                        <?php if ($r['role_status'] !== 'active'): ?><br><small class="muted">Role inactive — dashboard only</small><?php endif; ?>
                        <?php else: ?>
                        <span class="muted">No role</span>
                        <?php endif; ?>
                    </td>
                    <td><?= status_badge($r['status'] === 'active' ? 'active' : 'blocked') ?></td>
                    <td><?= $r['last_login'] ? e(date('d M Y, h:i A', strtotime($r['last_login']))) : '<span class="muted">Never</span>' ?></td>
                    <td><?= e(date('d M Y', strtotime($r['created_at']))) ?></td>
                    <td>
                        <div class="action-icons">
                            <?= action_edit('?edit=' . (int) $r['id']) ?>
                            <?php if (!$isMain): ?>
                            <form method="post" class="inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                <button type="submit" class="btn-icon btn-icon-toggle <?= $r['status'] === 'active' ? 'is-on' : 'is-off' ?>" title="<?= $r['status'] === 'active' ? 'Active — click to block' : 'Blocked — click to activate' ?>" data-confirm="<?= $r['status'] === 'active' ? 'Block this admin?' : 'Activate this admin?' ?>"><?= icon_svg($r['status'] === 'active' ? 'toggle-on' : 'toggle-off') ?></button>
                            </form>
                            <form method="post" class="inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                <button type="submit" class="btn-icon btn-icon-delete" title="Delete" data-confirm="Delete this admin user permanently?"><?= icon_svg('delete') ?></button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php list_pager($listPage, $listPages); ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
