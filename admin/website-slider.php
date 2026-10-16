<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/website.php';
$pageTitle = 'Add Slider';
website_ensure_tables($pdo);

if (isset($_GET['toggle'])) {
    $pdo->prepare("UPDATE website_sliders SET status = IF(status='active','inactive','active') WHERE id = ?")->execute([(int) $_GET['toggle']]);
    flash('success', 'Slider status updated.');
    header('Location: website-slider.php');
    exit;
}
if (isset($_GET['delete'])) {
    $id = (int) $_GET['delete'];
    $old = $pdo->prepare('SELECT image_path FROM website_sliders WHERE id = ?');
    $old->execute([$id]);
    website_delete_file((string) $old->fetchColumn());
    $pdo->prepare('DELETE FROM website_sliders WHERE id = ?')->execute([$id]);
    log_activity('website_slider_delete', '#' . $id);
    flash('success', 'Slider deleted.');
    header('Location: website-slider.php');
    exit;
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Session expired. Please try again.';
    }
    $id = (int) ($_POST['id'] ?? 0);
    $title = trim((string) ($_POST['title'] ?? ''));
    $eyebrow = trim((string) ($_POST['eyebrow'] ?? ''));
    $buttonText = trim((string) ($_POST['button_text'] ?? ''));
    $buttonLink = website_safe_link((string) ($_POST['button_link'] ?? ''));
    $sort = (int) ($_POST['sort_order'] ?? 0);
    $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
    if ($title === '' || mb_strlen($title) > 180) {
        $errors[] = 'Title is required (max 180 characters).';
    }
    if (trim((string) ($_POST['button_link'] ?? '')) !== '' && $buttonLink === '') {
        $errors[] = 'Button link must be a full http(s) URL or a path starting with /.';
    }
    $upload = website_store_image($_FILES['image'] ?? [], 'sliders');
    if (!$upload['ok']) {
        $errors[] = $upload['error'] ?? 'Image upload failed.';
    }
    $current = '';
    if ($id > 0) {
        $cur = $pdo->prepare('SELECT image_path FROM website_sliders WHERE id = ?');
        $cur->execute([$id]);
        $current = (string) $cur->fetchColumn();
        if ($current === '') {
            $errors[] = 'Slider not found.';
        }
    }
    $image = $current;
    if (!empty($upload['path'])) {
        $image = $upload['path'];
    }
    if ($image === '') {
        $errors[] = 'Slider image is required.';
    }
    if (!$errors) {
        if (!empty($upload['path']) && $current !== '') {
            website_delete_file($current);
        }
        if ($id > 0) {
            $pdo->prepare('UPDATE website_sliders SET title=?, eyebrow=?, button_text=?, button_link=?, image_path=?, sort_order=?, status=? WHERE id=?')
                ->execute([$title, $eyebrow, $buttonText, $buttonLink, $image, $sort, $status, $id]);
            flash('success', 'Slider updated.');
        } else {
            $pdo->prepare('INSERT INTO website_sliders (title, eyebrow, button_text, button_link, image_path, sort_order, status) VALUES (?,?,?,?,?,?,?)')
                ->execute([$title, $eyebrow, $buttonText, $buttonLink, $image, $sort, $status]);
            flash('success', 'Slider added.');
        }
        log_activity($id ? 'website_slider_edit' : 'website_slider_add', $title);
        header('Location: website-slider.php');
        exit;
    }
}

$edit = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM website_sliders WHERE id = ?');
    $stmt->execute([(int) $_GET['edit']]);
    $edit = $stmt->fetch() ?: null;
}
$rows = $pdo->query('SELECT * FROM website_sliders ORDER BY sort_order ASC, id DESC')->fetchAll();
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
    <div class="panel-header"><h2><?= $edit ? 'Edit Slider' : 'Add Slider' ?></h2></div>
    <div class="panel-body">
        <?php if ($errors): ?><div class="alert alert-error"><?= e(implode(' ', $errors)) ?></div><?php endif; ?>
        <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
            <div class="form-grid">
                <div class="form-group"><label>Title *</label><input type="text" name="title" maxlength="180" value="<?= e($v('title')) ?>" required></div>
                <div class="form-group"><label>Eyebrow</label><input type="text" name="eyebrow" maxlength="120" value="<?= e($v('eyebrow')) ?>" placeholder="Small line above the title"></div>
                <div class="form-group"><label>Button text</label><input type="text" name="button_text" maxlength="80" value="<?= e($v('button_text')) ?>" placeholder="Shop now"></div>
                <div class="form-group"><label>Button link</label><input type="text" name="button_link" maxlength="255" value="<?= e($v('button_link')) ?>" placeholder="https:// or /page"></div>
                <div class="form-group"><label>Sort order</label><input type="number" name="sort_order" value="<?= e($v('sort_order', '0')) ?>"></div>
                <div class="form-group">
                    <label>Status</label>
                    <select name="status">
                        <option value="active" <?= $v('status', 'active') !== 'inactive' ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= $v('status') === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>
                <?php
                $sliderImg = website_asset_url($edit['image_path'] ?? '');
                website_upload_field([
                    'id' => 'sliderImage',
                    'heading' => 'Slider Image',
                    'label' => 'Banner image',
                    'required' => !$edit,
                    'hint' => 'JPG, PNG or WebP · max 3MB',
                    'url' => $sliderImg ?? '',
                    'filename' => $sliderImg ? basename((string) ($edit['image_path'] ?? '')) : '',
                ]);
                ?>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $edit ? 'Update Slider' : 'Add Slider' ?></button>
                <?php if ($edit): ?><a href="website-slider.php" class="btn btn-outline">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>
</div>
<div class="panel">
    <div class="panel-header"><h2>All Sliders (<?= (int) $listTotal ?>)</h2></div>
    <div class="table-wrap">
        <table class="data">
            <thead><tr><th></th><th>Title</th><th>Button</th><th>Order</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            <?php if (!$rows): ?><tr><td colspan="6">No sliders yet.</td></tr>
            <?php else: foreach ($rows as $r): ?>
                <tr>
                    <td><?php if ($u = website_asset_url($r['image_path'])): ?><img src="<?= e($u) ?>" alt="" style="height:42px;width:72px;object-fit:cover;border-radius:6px"><?php endif; ?></td>
                    <td><strong><?= e($r['title']) ?></strong><?php if ($r['eyebrow'] !== ''): ?><br><small class="muted"><?= e($r['eyebrow']) ?></small><?php endif; ?></td>
                    <td><?= e($r['button_text'] ?: '—') ?></td>
                    <td><?= (int) $r['sort_order'] ?></td>
                    <td><?= status_badge($r['status']) ?></td>
                    <td><div class="action-icons"><?= action_edit('?edit=' . (int) $r['id']) ?><?= action_toggle('?toggle=' . (int) $r['id'], $r['status']) ?><?= action_delete('?delete=' . (int) $r['id'], 'Delete this slider?') ?></div></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php list_pager($listPage, $listPages); ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
