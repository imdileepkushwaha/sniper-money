<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/website.php';
$pageTitle = 'Add Legal';
website_ensure_tables($pdo);

if (isset($_GET['toggle'])) {
    $pdo->prepare("UPDATE website_legal_documents SET status = IF(status='active','inactive','active') WHERE id = ?")->execute([(int) $_GET['toggle']]);
    flash('success', 'Legal document status updated.');
    header('Location: website-legal.php');
    exit;
}
if (isset($_GET['delete'])) {
    $id = (int) $_GET['delete'];
    $old = $pdo->prepare('SELECT file_path FROM website_legal_documents WHERE id = ?');
    $old->execute([$id]);
    website_delete_file((string) $old->fetchColumn());
    $pdo->prepare('DELETE FROM website_legal_documents WHERE id = ?')->execute([$id]);
    log_activity('website_legal_delete', '#' . $id);
    flash('success', 'Legal document deleted.');
    header('Location: website-legal.php');
    exit;
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Session expired. Please try again.';
    }
    $id = (int) ($_POST['id'] ?? 0);
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($_POST['code'] ?? '')) ?? '');
    $title = trim((string) ($_POST['title'] ?? ''));
    $issuer = trim((string) ($_POST['issuer'] ?? ''));
    $sort = (int) ($_POST['sort_order'] ?? 0);
    $home = isset($_POST['show_on_home']) ? 1 : 0;
    $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
    if ($title === '' || mb_strlen($title) > 180) {
        $errors[] = 'Title is required (max 180 characters).';
    }
    if (strlen($code) > 40) {
        $errors[] = 'Code is too long.';
    }
    $upload = website_store_pdf($_FILES['file'] ?? []);
    if (!$upload['ok']) {
        $errors[] = $upload['error'] ?? 'PDF upload failed.';
    }
    $current = '';
    if ($id > 0) {
        $cur = $pdo->prepare('SELECT file_path FROM website_legal_documents WHERE id = ?');
        $cur->execute([$id]);
        $found = $cur->fetchColumn();
        if ($found === false) {
            $errors[] = 'Document not found.';
        } else {
            $current = (string) $found;
        }
    }
    $file = !empty($upload['path']) ? $upload['path'] : $current;
    if ($file === '') {
        $errors[] = 'PDF file is required.';
    }
    if (!$errors) {
        if (!empty($upload['path']) && $current !== '') {
            website_delete_file($current);
        }
        if ($id > 0) {
            $pdo->prepare('UPDATE website_legal_documents SET code=?, title=?, issuer=?, file_path=?, sort_order=?, show_on_home=?, status=? WHERE id=?')
                ->execute([$code, $title, $issuer, $file, $sort, $home, $status, $id]);
            flash('success', 'Legal document updated.');
        } else {
            $pdo->prepare('INSERT INTO website_legal_documents (code, title, issuer, file_path, sort_order, show_on_home, status) VALUES (?,?,?,?,?,?,?)')
                ->execute([$code, $title, $issuer, $file, $sort, $home, $status]);
            flash('success', 'Legal document added.');
        }
        log_activity($id ? 'website_legal_edit' : 'website_legal_add', $title);
        header('Location: website-legal.php');
        exit;
    }
}

$edit = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM website_legal_documents WHERE id = ?');
    $stmt->execute([(int) $_GET['edit']]);
    $edit = $stmt->fetch() ?: null;
}
$rows = $pdo->query('SELECT * FROM website_legal_documents ORDER BY sort_order ASC, id DESC')->fetchAll();
$listTotal = count($rows);
[$rows, $listPage, $listPages] = list_slice($rows);
require_once __DIR__ . '/../includes/header.php';
$v = static function (string $k, string $d = '') use ($edit): string {
    if (is_array($edit) && array_key_exists($k, $edit)) {
        return (string) $edit[$k];
    }
    return (string) ($_POST[$k] ?? $d);
};
$homeOn = $_SERVER['REQUEST_METHOD'] === 'POST' ? isset($_POST['show_on_home']) : ($edit ? !empty($edit['show_on_home']) : true);
?>
<div class="panel">
    <div class="panel-header"><h2><?= $edit ? 'Edit Legal Document' : 'Add Legal Document' ?></h2></div>
    <div class="panel-body">
        <?php if ($errors): ?><div class="alert alert-error"><?= e(implode(' ', $errors)) ?></div><?php endif; ?>
        <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
            <div class="form-grid">
                <div class="form-group"><label>Title *</label><input type="text" name="title" maxlength="180" value="<?= e($v('title')) ?>" placeholder="Certificate of Incorporation" required></div>
                <div class="form-group"><label>Code</label><input type="text" name="code" maxlength="40" value="<?= e($v('code')) ?>" placeholder="COI"></div>
                <div class="form-group"><label>Issued by</label><input type="text" name="issuer" maxlength="180" value="<?= e($v('issuer')) ?>" placeholder="Ministry of Corporate Affairs"></div>
                <div class="form-group"><label>Sort order</label><input type="number" name="sort_order" value="<?= e($v('sort_order', '0')) ?>"></div>
                <div class="form-group">
                    <label>Status</label>
                    <select name="status">
                        <option value="active" <?= $v('status', 'active') !== 'inactive' ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= $v('status') === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>
                <div class="form-group"><label><input type="checkbox" name="show_on_home" value="1" <?= $homeOn ? 'checked' : '' ?>> Show on website home</label></div>
                <?php
                $legalFile = website_asset_url($edit['file_path'] ?? '');
                website_upload_field([
                    'id' => 'legalFile',
                    'name' => 'file',
                    'kind' => 'pdf',
                    'accept' => 'application/pdf',
                    'heading' => 'Legal PDF',
                    'label' => 'PDF file',
                    'pick' => 'Choose PDF',
                    'required' => !$edit,
                    'hint' => 'PDF · max 8MB',
                    'url' => $legalFile ?? '',
                    'filename' => $legalFile ? basename((string) ($edit['file_path'] ?? '')) : '',
                ]);
                ?>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $edit ? 'Update Document' : 'Add Document' ?></button>
                <?php if ($edit): ?><a href="website-legal.php" class="btn btn-outline">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>
</div>
<div class="panel">
    <div class="panel-header"><h2>Legal Documents (<?= (int) $listTotal ?>)</h2></div>
    <div class="table-wrap">
        <table class="data">
            <thead><tr><th>Title</th><th>Code</th><th>Issuer</th><th>Home</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            <?php if (!$rows): ?><tr><td colspan="6">No legal documents yet.</td></tr>
            <?php else: foreach ($rows as $r): ?>
                <tr>
                    <td><strong><?= e($r['title']) ?></strong><?php if ($u = website_asset_url($r['file_path'])): ?><br><a href="<?= e($u) ?>" target="_blank" rel="noopener">View PDF</a><?php endif; ?></td>
                    <td><?= e($r['code'] ?: '—') ?></td>
                    <td><?= e($r['issuer'] ?: '—') ?></td>
                    <td><?= !empty($r['show_on_home']) ? 'Yes' : 'No' ?></td>
                    <td><?= status_badge($r['status']) ?></td>
                    <td><div class="action-icons"><?= action_edit('?edit=' . (int) $r['id']) ?><?= action_toggle('?toggle=' . (int) $r['id'], $r['status']) ?><?= action_delete('?delete=' . (int) $r['id'], 'Delete this document?') ?></div></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php list_pager($listPage, $listPages); ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
