<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/website.php';
$pageTitle = 'Add Gallery';
website_ensure_tables($pdo);

if (isset($_GET['toggle'])) {
    $pdo->prepare("UPDATE website_gallery SET status = IF(status='active','inactive','active') WHERE id = ?")->execute([(int) $_GET['toggle']]);
    flash('success', 'Gallery image status updated.');
    header('Location: website-gallery.php');
    exit;
}
if (isset($_GET['delete'])) {
    $id = (int) $_GET['delete'];
    $old = $pdo->prepare('SELECT image_path FROM website_gallery WHERE id = ?');
    $old->execute([$id]);
    website_delete_file((string) $old->fetchColumn());
    $pdo->prepare('DELETE FROM website_gallery WHERE id = ?')->execute([$id]);
    log_activity('website_gallery_delete', '#' . $id);
    flash('success', 'Gallery image deleted.');
    header('Location: website-gallery.php');
    exit;
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Session expired. Please try again.';
    }
    $id = (int) ($_POST['id'] ?? 0);
    $title = trim((string) ($_POST['title'] ?? ''));
    $sort = (int) ($_POST['sort_order'] ?? 0);
    $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
    if (mb_strlen($title) > 180) {
        $errors[] = 'Title is too long.';
    }
    $upload = website_store_image($_FILES['image'] ?? [], 'gallery');
    if (!$upload['ok']) {
        $errors[] = $upload['error'] ?? 'Image upload failed.';
    }
    $current = '';
    if ($id > 0) {
        $cur = $pdo->prepare('SELECT image_path FROM website_gallery WHERE id = ?');
        $cur->execute([$id]);
        $found = $cur->fetchColumn();
        if ($found === false) {
            $errors[] = 'Gallery image not found.';
        } else {
            $current = (string) $found;
        }
    }
    $image = !empty($upload['path']) ? $upload['path'] : $current;
    if ($image === '') {
        $errors[] = 'Gallery image is required.';
    }
    if (!$errors) {
        if (!empty($upload['path']) && $current !== '') {
            website_delete_file($current);
        }
        if ($id > 0) {
            $pdo->prepare('UPDATE website_gallery SET title=?, image_path=?, sort_order=?, status=? WHERE id=?')
                ->execute([$title, $image, $sort, $status, $id]);
            flash('success', 'Gallery image updated.');
        } else {
            $pdo->prepare('INSERT INTO website_gallery (title, image_path, sort_order, status) VALUES (?,?,?,?)')
                ->execute([$title, $image, $sort, $status]);
            flash('success', 'Gallery image added.');
        }
        log_activity($id ? 'website_gallery_edit' : 'website_gallery_add', $title !== '' ? $title : $image);
        header('Location: website-gallery.php');
        exit;
    }
}

$edit = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM website_gallery WHERE id = ?');
    $stmt->execute([(int) $_GET['edit']]);
    $edit = $stmt->fetch() ?: null;
}
$rows = $pdo->query('SELECT * FROM website_gallery ORDER BY sort_order ASC, id DESC')->fetchAll();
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
    <div class="panel-header"><h2><?= $edit ? 'Edit Gallery Image' : 'Add Gallery Image' ?></h2></div>
    <div class="panel-body">
        <?php if ($errors): ?><div class="alert alert-error"><?= e(implode(' ', $errors)) ?></div><?php endif; ?>
        <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
            <div class="form-grid">
                <div class="form-group"><label>Title</label><input type="text" name="title" maxlength="180" value="<?= e($v('title')) ?>" placeholder="Optional caption"></div>
                <div class="form-group"><label>Sort order</label><input type="number" name="sort_order" value="<?= e($v('sort_order', '0')) ?>"></div>
                <div class="form-group">
                    <label>Status</label>
                    <select name="status">
                        <option value="active" <?= $v('status', 'active') !== 'inactive' ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= $v('status') === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>
                <?php
                $galleryImg = website_asset_url($edit['image_path'] ?? '');
                website_upload_field([
                    'id' => 'galleryImage',
                    'heading' => 'Gallery Image',
                    'label' => 'Image',
                    'required' => !$edit,
                    'hint' => 'JPG, PNG or WebP · max 3MB',
                    'url' => $galleryImg ?? '',
                    'filename' => $galleryImg ? basename((string) ($edit['image_path'] ?? '')) : '',
                ]);
                ?>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $edit ? 'Update' : 'Add Image' ?></button>
                <?php if ($edit): ?><a href="website-gallery.php" class="btn btn-outline">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>
</div>
<div class="panel">
    <div class="panel-header"><h2>Gallery (<?= (int) $listTotal ?>)</h2></div>
    <div class="table-wrap">
        <table class="data">
            <thead><tr><th></th><th>Title</th><th>Order</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            <?php if (!$rows): ?><tr><td colspan="5">No gallery images yet.</td></tr>
            <?php else: foreach ($rows as $r): ?>
                <tr>
                    <td><?php if ($u = website_asset_url($r['image_path'])): ?><img src="<?= e($u) ?>" alt="" style="height:42px;width:72px;object-fit:cover;border-radius:6px"><?php endif; ?></td>
                    <td><?= e($r['title'] !== '' ? $r['title'] : '—') ?></td>
                    <td><?= (int) $r['sort_order'] ?></td>
                    <td><?= status_badge($r['status']) ?></td>
                    <td><div class="action-icons"><?= action_edit('?edit=' . (int) $r['id']) ?><?= action_toggle('?toggle=' . (int) $r['id'], $r['status']) ?><?= action_delete('?delete=' . (int) $r['id'], 'Delete this image?') ?></div></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php list_pager($listPage, $listPages); ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
