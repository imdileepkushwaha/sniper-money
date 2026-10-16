<?php
require_once __DIR__ . '/../config/database.php';
require_admin();
$pageTitle = 'Admin Roles';

admin_roles_ensure_schema($pdo);
$modules = admin_access_available_modules();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        flash('error', 'Session expired. Please try again.');
        header('Location: admin-roles.php');
        exit;
    }
    $action = $_POST['action'] ?? 'save';
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'toggle' && $id > 0) {
        $pdo->prepare("UPDATE admin_roles SET status = IF(status = 'active', 'inactive', 'active') WHERE id = ?")->execute([$id]);
        log_activity('admin_role_toggle', 'Role #' . $id);
        flash('success', 'Role status updated.');
        header('Location: admin-roles.php');
        exit;
    }

    if ($action === 'delete' && $id > 0) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM admins WHERE role_id = ? AND role = 'sub'");
        $stmt->execute([$id]);
        if ((int) $stmt->fetchColumn() > 0) {
            flash('error', 'This role is assigned to admin users. Change their role first, then delete.');
        } else {
            $pdo->prepare('DELETE FROM admin_roles WHERE id = ?')->execute([$id]);
            log_activity('admin_role_delete', 'Role #' . $id);
            flash('success', 'Role deleted.');
        }
        header('Location: admin-roles.php');
        exit;
    }

    $name = trim((string) ($_POST['name'] ?? ''));
    $desc = trim((string) ($_POST['description'] ?? ''));
    $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
    $pages = admin_access_clean_pages((array) ($_POST['pages'] ?? []));

    if ($name === '' || mb_strlen($name) > 80) {
        $errors[] = 'Role name is required (max 80 characters).';
    }
    if (!$pages) {
        $errors[] = 'Select at least one page for this role.';
    }

    if (!$errors) {
        $json = json_encode($pages);
        try {
            if ($id > 0) {
                $pdo->prepare('UPDATE admin_roles SET name = ?, description = ?, permissions = ?, status = ? WHERE id = ?')
                    ->execute([$name, $desc !== '' ? $desc : null, $json, $status, $id]);
                flash('success', 'Role updated. Changes apply to its admins on their next page load.');
            } else {
                $pdo->prepare('INSERT INTO admin_roles (name, description, permissions, status) VALUES (?, ?, ?, ?)')
                    ->execute([$name, $desc !== '' ? $desc : null, $json, $status]);
                flash('success', 'Role created. Now add a sub admin with this role.');
            }
            log_activity($id ? 'admin_role_edit' : 'admin_role_add', $name . ' (' . count($pages) . ' pages)');
            header('Location: admin-roles.php');
            exit;
        } catch (PDOException $e) {
            $errors[] = 'A role with this name already exists.';
        }
    }
}

$edit = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM admin_roles WHERE id = ?');
    $stmt->execute([(int) $_GET['edit']]);
    $edit = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

if ($errors) {
    $selected = admin_access_clean_pages((array) ($_POST['pages'] ?? []));
    $form = [
        'id' => (int) ($_POST['id'] ?? 0),
        'name' => (string) ($_POST['name'] ?? ''),
        'description' => (string) ($_POST['description'] ?? ''),
        'status' => (string) ($_POST['status'] ?? 'active'),
    ];
} else {
    $selected = $edit ? admin_role_pages($edit['permissions']) : [];
    $form = [
        'id' => (int) ($edit['id'] ?? 0),
        'name' => (string) ($edit['name'] ?? ''),
        'description' => (string) ($edit['description'] ?? ''),
        'status' => (string) ($edit['status'] ?? 'active'),
    ];
}

$roles = admin_roles_list($pdo);
$listTotal = count($roles);
[$roles, $listPage, $listPages] = list_slice($roles);
$totalPages = count(admin_access_all_pages());
require_once __DIR__ . '/../includes/header.php';
?>

<div class="ar-tabs">
    <a href="admin-users.php">Sub Admins</a>
    <a href="admin-roles.php" class="is-active">Roles &amp; Permissions</a>
</div>

<div class="panel">
    <div class="panel-header">
        <h2><?= $form['id'] ? 'Edit Role' : 'Create Role' ?></h2>
        <a href="admin-users.php" class="btn btn-outline btn-sm">Sub Admins</a>
    </div>
    <div class="panel-body">
        <?php if ($errors): ?><div class="alert alert-error"><?= e(implode(' ', $errors)) ?></div><?php endif; ?>
        <form method="post" data-ar-form>
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $form['id'] ?>">
            <div class="form-grid">
                <div class="form-group">
                    <label>Role Name *</label>
                    <input type="text" name="name" maxlength="80" value="<?= e($form['name']) ?>" placeholder="e.g. Accounts Team" required>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <input type="text" name="description" maxlength="255" value="<?= e($form['description']) ?>" placeholder="What this role handles">
                </div>
                <div class="form-group">
                    <label>Status</label>
                    <select name="status">
                        <option value="active" <?= $form['status'] !== 'inactive' ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= $form['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>
            </div>

            <div class="ar-perm-head">
                <div>
                    <strong>Page Access</strong>
                    <small>Admins with this role can open only the ticked pages. Dashboard is always allowed.</small>
                </div>
                <div class="ar-perm-tools">
                    <span class="ar-count"><b data-ar-count><?= count($selected) ?></b> / <?= $totalPages ?> pages</span>
                    <button type="button" class="btn btn-outline btn-sm" data-ar-all="1">Select all</button>
                    <button type="button" class="btn btn-outline btn-sm" data-ar-all="0">Clear</button>
                </div>
            </div>

            <div class="ar-perm-grid">
                <?php foreach ($modules as $mod): ?>
                <div class="ar-mod" data-ar-mod>
                    <div class="ar-mod-head">
                        <span class="ar-mod-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><?= $mod['icon'] ?></svg></span>
                        <div class="ar-mod-title">
                            <strong><?= e($mod['label']) ?></strong>
                            <small><b data-ar-mod-count>0</b> of <?= count($mod['pages']) ?> selected</small>
                        </div>
                        <label class="ar-switch" title="Select all">
                            <input type="checkbox" data-ar-mod-all aria-label="Select all <?= e($mod['label']) ?> pages">
                            <span class="ar-switch-track"><span class="ar-switch-knob"></span></span>
                        </label>
                    </div>
                    <div class="ar-mod-bar"><i data-ar-mod-bar></i></div>
                    <div class="ar-mod-pages">
                        <?php foreach ($mod['pages'] as $pageKey => $pageLabel): ?>
                        <label class="ar-check">
                            <input type="checkbox" name="pages[]" value="<?= e($pageKey) ?>" <?= in_array($pageKey, $selected, true) ? 'checked' : '' ?>>
                            <span class="ar-box"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg></span>
                            <span class="ar-check-label"><?= e($pageLabel) ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $form['id'] ? 'Update Role' : 'Create Role' ?></button>
                <?php if ($form['id']): ?><a href="admin-roles.php" class="btn btn-outline">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>
</div>

<div class="panel">
    <div class="panel-header"><h2>All Roles (<?= (int) $listTotal ?>)</h2></div>
    <div class="table-wrap">
        <table class="data">
            <thead><tr><th>Role</th><th>Pages</th><th>Admins</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            <?php if (!$roles): ?><tr><td colspan="5">No roles yet. Create a role above, then assign it to sub admins.</td></tr>
            <?php else: foreach ($roles as $r): $rp = admin_role_pages($r['permissions']); ?>
                <tr>
                    <td>
                        <strong><?= e($r['name']) ?></strong>
                        <?php if (!empty($r['description'])): ?><br><small class="muted"><?= e($r['description']) ?></small><?php endif; ?>
                    </td>
                    <td><span class="ar-pill"><?= count($rp) ?> / <?= $totalPages ?></span></td>
                    <td><?= (int) $r['admin_count'] ?></td>
                    <td><?= status_badge($r['status']) ?></td>
                    <td>
                        <div class="action-icons">
                            <?= action_edit('?edit=' . (int) $r['id']) ?>
                            <form method="post" class="inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                <button type="submit" class="btn-icon btn-icon-toggle <?= $r['status'] === 'active' ? 'is-on' : 'is-off' ?>" title="<?= $r['status'] === 'active' ? 'Active — click to deactivate' : 'Inactive — click to activate' ?>"><?= icon_svg($r['status'] === 'active' ? 'toggle-on' : 'toggle-off') ?></button>
                            </form>
                            <form method="post" class="inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                <button type="submit" class="btn-icon btn-icon-delete" title="Delete" data-confirm="Delete this role?"><?= icon_svg('delete') ?></button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
(function () {
    const form = document.querySelector('[data-ar-form]');
    if (!form) return;
    const counter = form.querySelector('[data-ar-count]');
    const sync = () => {
        form.querySelectorAll('[data-ar-mod]').forEach((mod) => {
            const boxes = mod.querySelectorAll('input[name="pages[]"]');
            const on = [...boxes].filter((b) => b.checked).length;
            mod.querySelector('[data-ar-mod-all]').checked = on === boxes.length;
            mod.querySelector('[data-ar-mod-count]').textContent = on;
            mod.querySelector('[data-ar-mod-bar]').style.width = (boxes.length ? on / boxes.length * 100 : 0) + '%';
            mod.classList.toggle('is-on', on > 0);
            mod.classList.toggle('is-full', on === boxes.length);
            mod.classList.toggle('is-partial', on > 0 && on < boxes.length);
        });
        counter.textContent = form.querySelectorAll('input[name="pages[]"]:checked').length;
    };
    form.addEventListener('change', (ev) => {
        if (ev.target.matches('[data-ar-mod-all]')) {
            ev.target.closest('[data-ar-mod]').querySelectorAll('input[name="pages[]"]').forEach((b) => { b.checked = ev.target.checked; });
        }
        sync();
    });
    form.querySelectorAll('[data-ar-all]').forEach((btn) => btn.addEventListener('click', () => {
        form.querySelectorAll('input[name="pages[]"]').forEach((b) => { b.checked = btn.dataset.arAll === '1'; });
        sync();
    }));
    sync();
})();
</script>
<?php list_pager($listPage, $listPages); ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
