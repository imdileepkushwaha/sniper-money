<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/website.php';
$pageTitle = 'Add Popup';
website_ensure_tables($pdo);

if (isset($_GET['toggle'])) {
    $pdo->prepare("UPDATE website_popups SET status = IF(status='active','inactive','active') WHERE id = ?")->execute([(int) $_GET['toggle']]);
    flash('success', 'Popup status updated.');
    header('Location: website-popup.php');
    exit;
}
if (isset($_GET['delete'])) {
    $id = (int) $_GET['delete'];
    $old = $pdo->prepare('SELECT image_path FROM website_popups WHERE id = ?');
    $old->execute([$id]);
    website_delete_file((string) $old->fetchColumn());
    $pdo->prepare('DELETE FROM website_popups WHERE id = ?')->execute([$id]);
    log_activity('website_popup_delete', '#' . $id);
    flash('success', 'Popup deleted.');
    header('Location: website-popup.php');
    exit;
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Session expired. Please try again.';
    }
    $id = (int) ($_POST['id'] ?? 0);
    $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
    $upload = website_store_image($_FILES['image'] ?? [], 'popups');
    if (!$upload['ok']) {
        $errors[] = $upload['error'] ?? 'Image upload failed.';
    }
    $current = '';
    if ($id > 0) {
        $cur = $pdo->prepare('SELECT image_path FROM website_popups WHERE id = ?');
        $cur->execute([$id]);
        $found = $cur->fetchColumn();
        if ($found === false) {
            $errors[] = 'Popup not found.';
        } else {
            $current = (string) $found;
        }
    }
    $image = !empty($upload['path']) ? $upload['path'] : $current;
    if ($image === '') {
        $errors[] = 'Popup image is required.';
    }
    if (!$errors) {
        if (!empty($upload['path']) && $current !== '') {
            website_delete_file($current);
        }
        $title = 'Popup';
        if ($id > 0) {
            $pdo->prepare('UPDATE website_popups SET title=?, content=?, image_path=?, button_text=?, button_link=?, show_on_home=1, show_on_dashboard=1, status=? WHERE id=?')
                ->execute([$title, '', $image, '', '', $status, $id]);
            flash('success', 'Popup updated.');
        } else {
            $pdo->prepare('INSERT INTO website_popups (title, content, image_path, button_text, button_link, show_on_home, show_on_dashboard, status) VALUES (?,?,?,?,?,1,1,?)')
                ->execute([$title, '', $image, '', '', $status]);
            flash('success', 'Popup added.');
        }
        log_activity($id ? 'website_popup_edit' : 'website_popup_add', $title);
        header('Location: website-popup.php');
        exit;
    }
}

$edit = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM website_popups WHERE id = ?');
    $stmt->execute([(int) $_GET['edit']]);
    $edit = $stmt->fetch() ?: null;
}
$rows = $pdo->query('SELECT * FROM website_popups ORDER BY id DESC')->fetchAll();
$listTotal = count($rows);
[$rows, $listPage, $listPages] = list_slice($rows);
require_once __DIR__ . '/../includes/header.php';
$v = static function (string $k, string $d = '') use ($edit): string {
    if (is_array($edit) && array_key_exists($k, $edit)) {
        return (string) $edit[$k];
    }
    return (string) ($_POST[$k] ?? $d);
};
?>
<div class="panel">
    <div class="panel-header"><h2><?= $edit ? 'Edit Popup' : 'Add Popup' ?></h2></div>
    <div class="panel-body">
        <?php if ($errors): ?><div class="alert alert-error"><?= e(implode(' ', $errors)) ?></div><?php endif; ?>
        <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
            <div class="form-grid">
                <?php
                $popupImg = website_asset_url($edit['image_path'] ?? '');
                website_upload_field([
                    'id' => 'popupImage',
                    'heading' => 'Popup Image',
                    'label' => 'Image',
                    'required' => !$edit || $popupImg === null,
                    'hint' => 'JPG, PNG or WebP · max 3MB',
                    'url' => $popupImg ?? '',
                    'filename' => $popupImg ? basename((string) ($edit['image_path'] ?? '')) : '',
                ]);
                ?>
                <div class="form-group">
                    <label>Status</label>
                    <select name="status">
                        <option value="active" <?= $v('status', 'active') !== 'inactive' ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= $v('status') === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $edit ? 'Update Popup' : 'Add Popup' ?></button>
                <?php if ($edit): ?><a href="website-popup.php" class="btn btn-outline">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>
</div>
<div class="panel">
    <div class="panel-header"><h2>All Popups (<?= (int) $listTotal ?>)</h2></div>
    <div class="table-wrap">
        <table class="data">
            <thead><tr><th>Image</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            <?php if (!$rows): ?><tr><td colspan="3">No popups yet.</td></tr>
            <?php else: foreach ($rows as $r): ?>
                <tr>
                    <td><?php if ($u = website_asset_url($r['image_path'])): ?><img src="<?= e($u) ?>" alt="" style="height:42px;width:72px;object-fit:cover;border-radius:6px"><?php else: ?>—<?php endif; ?></td>
                    <td><?= status_badge($r['status']) ?></td>
                    <td><div class="action-icons"><?= action_edit('?edit=' . (int) $r['id']) ?><?= action_toggle('?toggle=' . (int) $r['id'], $r['status']) ?><?= action_delete('?delete=' . (int) $r['id'], 'Delete this popup?') ?></div></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php list_pager($listPage, $listPages); ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
