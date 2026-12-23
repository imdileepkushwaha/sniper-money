<?php
$pageTitle = 'Upload Photo';
require_once __DIR__ . '/includes/auth.php';
require_user();

$user = current_user($pdo);
if (!$user || ($user['status'] ?? '') === 'blocked') {
    unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_code']);
    header('Location: login.php');
    exit;
}

ensure_member_photo_column($pdo);

$errors = [];
$uploadDir = BASE_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'members';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'upload';

    if ($action === 'remove') {
        if (!empty($user['photo'])) {
            user_delete_photo_file($user['photo']);
            $pdo->prepare('UPDATE members SET photo = NULL WHERE id = ?')->execute([(int) $user['id']]);
            flash('success', 'Profile photo removed.');
        } else {
            flash('error', 'No photo to remove.');
        }
        header('Location: upload-photo.php');
        exit;
    }

    $upload = user_store_photo($_FILES['photo'] ?? [], (int) $user['id'], $uploadDir);
    if (!$upload['ok']) {
        $errors[] = $upload['error'];
    } else {
        $old = $user['photo'] ?? null;
        $pdo->prepare('UPDATE members SET photo = ? WHERE id = ?')->execute([$upload['path'], (int) $user['id']]);
        if ($old && $old !== $upload['path']) {
            user_delete_photo_file($old);
        }
        flash('success', 'Profile photo updated successfully.');
        header('Location: upload-photo.php');
        exit;
    }
}

// Re-load user after possible failed attempt state / for display
$user = current_user($pdo, true) ?? $user;
$photoUrl = user_photo_url($user['photo'] ?? null);
$hasPhoto = $photoUrl !== null;
$initials = user_initials((string) ($user['full_name'] ?? 'User'));

require_once __DIR__ . '/includes/header.php';
?>
<div class="epm pho">
    <div class="epm-top">
        <a href="profile.php" class="epm-back" aria-label="Back to profile">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>Upload Photo</h1>
        <span class="epm-top-spacer" aria-hidden="true"></span>
    </div>

    <section class="epm-hero">
        <div class="epm-avatar-wrap">
            <div class="epm-avatar pho-avatar<?= $hasPhoto ? ' has-photo' : '' ?>" id="phAvatarPreview">
                <?php if ($hasPhoto): ?>
                    <img src="<?= e($photoUrl) ?>" alt="<?= e($user['full_name']) ?>" id="phPreviewImg">
                <?php else: ?>
                    <span id="phPreviewInitials"><?= e($initials) ?></span>
                    <img src="" alt="" id="phPreviewImg" hidden>
                <?php endif; ?>
            </div>
        </div>
        <div class="epm-hero-copy">
            <strong><?= e($user['full_name']) ?></strong>
            <small>@<?= e($user['username']) ?> · <?= e($user['member_id']) ?></small>
            <span class="epm-pill <?= $hasPhoto ? 'is-ok' : '' ?>" id="phStatusChip"><?= $hasPhoto ? 'Photo set' : 'No photo' ?></span>
        </div>
    </section>

    <?php user_flash_render(); ?>

    <?php foreach ($errors as $err): ?>
        <div class="up-alert up-alert-err"><?= e($err) ?></div>
    <?php endforeach; ?>

    <section class="epm-card up-match-card">
        <?php user_panel_head('gold', 'Photo', 'Profile picture', 'user'); ?>
        <div class="up-panel-body">
            <form method="post" enctype="multipart/form-data" class="pho-form" id="phUploadForm">
                <input type="hidden" name="action" value="upload">
                <label class="pho-drop" for="phPhotoInput" id="phDropzone">
                    <input type="file" name="photo" id="phPhotoInput" accept="image/jpeg,image/png,image/webp" required>
                    <span class="pho-drop-ico" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                    </span>
                    <strong>Choose a photo</strong>
                    <small>JPG, PNG or WebP · up to 2MB</small>
                    <span class="pho-file-name" id="phFileName">No file selected</span>
                </label>
                <div class="cpm-actions">
                    <button type="submit" class="cpm-save" id="phUploadBtn" disabled>Upload Photo</button>
                    <a href="profile.php" class="cpm-cancel">Cancel</a>
                </div>
            </form>

            <?php if ($hasPhoto): ?>
            <form method="post" class="pho-remove" onsubmit="return confirm('Remove your profile photo?');">
                <input type="hidden" name="action" value="remove">
                <button type="submit">Remove Photo</button>
            </form>
            <?php endif; ?>
        </div>
    </section>

    <section class="epm-card up-match-card">
        <?php user_panel_head('blue', 'Tips', 'Photo guide', 'user'); ?>
        <div class="up-panel-body">
            <ul class="cpm-tips">
                <li>
                    <span class="cpm-tip-ico" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    </span>
                    <div>
                        <strong>Use a clear face photo</strong>
                        <small>A square crop looks best on your profile.</small>
                    </div>
                </li>
                <li>
                    <span class="cpm-tip-ico" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="10.5" r="1.5"/><path d="M21 16l-5-5-4 4-2-2-5 5"/></svg>
                    </span>
                    <div>
                        <strong>Max size 2MB</strong>
                        <small>JPG, PNG and WebP are accepted.</small>
                    </div>
                </li>
            </ul>
        </div>
    </section>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
