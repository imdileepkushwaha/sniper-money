<?php
$pageTitle = 'Edit Profile';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/registration.php';
require_user();

$user = current_user($pdo);
if (!$user || ($user['status'] ?? '') === 'blocked') {
    unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_code']);
    header('Location: login.php');
    exit;
}

ensure_member_registration_columns($pdo);
$user = current_user($pdo, true) ?: $user;

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim($_POST['full_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $gender = trim($_POST['gender'] ?? '');
    $dob = trim($_POST['date_of_birth'] ?? '');

    if ($fullName === '') {
        $errors[] = 'Full name is required.';
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'A valid email is required.';
    }
    if ($gender !== '' && !in_array($gender, ['Male', 'Female', 'Other'], true)) {
        $errors[] = 'Select a valid gender.';
    }
    $dobValue = null;
    if ($dob !== '') {
        $dt = DateTime::createFromFormat('Y-m-d', $dob);
        if (!$dt || $dt->format('Y-m-d') !== $dob) {
            $errors[] = 'Enter a valid date of birth.';
        } else {
            $age = (int) $dt->diff(new DateTime('today'))->y;
            if ($age < 18) {
                $errors[] = 'You must be at least 18 years old.';
            } else {
                $dobValue = $dob;
            }
        }
    }

    $email = strtolower($email);

    if (!$errors && reg_email_exists($pdo, $email, (int) $user['id'])) {
        $errors[] = 'This email is already used by another member.';
    }

    if (!$errors && $phone !== '' && reg_phone_exists($pdo, $phone, (int) $user['id'])) {
        $errors[] = 'This mobile number is already used by another member.';
    }

    if (!$errors) {
        $upd = $pdo->prepare('UPDATE members SET full_name = ?, phone = ?, email = ?, gender = ?, date_of_birth = ? WHERE id = ?');
        $upd->execute([
            $fullName,
            $phone !== '' ? $phone : null,
            $email,
            $gender !== '' ? $gender : null,
            $dobValue,
            (int) $user['id'],
        ]);
        $_SESSION['user_name'] = $fullName;
        flash('success', 'Profile updated successfully.');
        header('Location: profile.php');
        exit;
    }
}

$form = [
    'full_name' => $_POST['full_name'] ?? $user['full_name'],
    'phone' => $_POST['phone'] ?? ($user['phone'] ?? ''),
    'email' => $_POST['email'] ?? $user['email'],
    'gender' => $_POST['gender'] ?? ($user['gender'] ?? ''),
    'date_of_birth' => $_POST['date_of_birth'] ?? ($user['date_of_birth'] ?? ''),
];

$initials = user_initials((string) $form['full_name']);
$status = member_effective_status($user);
$isActive = member_is_active($user);
$epPhoto = user_photo_url($user['photo'] ?? null);

require_once __DIR__ . '/includes/header.php';
?>
<div class="epm">
    <div class="epm-top">
        <a href="profile.php" class="epm-back" aria-label="Back to profile">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
        </a>
        <h1>Edit Profile</h1>
        <span class="epm-top-spacer" aria-hidden="true"></span>
    </div>

    <section class="epm-hero">
        <div class="epm-avatar-wrap">
            <?php if ($epPhoto): ?>
                <div class="epm-avatar has-photo"><img src="<?= e($epPhoto) ?>" alt="<?= e($form['full_name']) ?>"></div>
            <?php else: ?>
                <div class="epm-avatar"><?= e($initials) ?></div>
            <?php endif; ?>
        </div>
        <div class="epm-hero-copy">
            <strong><?= e($form['full_name']) ?></strong>
            <small>@<?= e($user['username']) ?> · <?= e($user['member_id']) ?></small>
            <span class="epm-pill<?= $isActive ? ' is-ok' : '' ?>"><?= e(ucfirst($status)) ?></span>
        </div>
        <a href="upload-photo.php" class="epm-photo">Photo</a>
    </section>

    <?php foreach ($errors as $err): ?>
        <div class="up-alert up-alert-err"><?= e($err) ?></div>
    <?php endforeach; ?>

    <form method="post" autocomplete="off" class="epm-form">
        <section class="epm-card up-match-card">
            <?php user_panel_head('gold', 'Account', 'Locked details', 'lock'); ?>
            <div class="up-panel-body">
            <label class="epm-field">
                <span>Member ID</span>
                <input type="text" id="member_id" value="<?= e($user['member_id']) ?>" readonly disabled>
            </label>
            <label class="epm-field">
                <span>Username</span>
                <input type="text" id="username" value="<?= e($user['username']) ?>" readonly disabled>
            </label>
            </div>
        </section>

        <section class="epm-card up-match-card">
            <?php user_panel_head('blue', 'Profile', 'Personal details', 'user'); ?>
            <div class="up-panel-body">
            <label class="epm-field">
                <span>Full Name</span>
                <input type="text" id="full_name" name="full_name" value="<?= e($form['full_name']) ?>" required>
            </label>
            <label class="epm-field">
                <span>Email</span>
                <input type="email" id="email" name="email" value="<?= e($form['email']) ?>" required>
            </label>
            <label class="epm-field">
                <span>Phone</span>
                <input type="text" id="phone" name="phone" value="<?= e($form['phone']) ?>" placeholder="Optional">
            </label>
            <div class="epm-split">
                <label class="epm-field">
                    <span>Gender</span>
                    <select id="gender" name="gender">
                        <option value="">Select Gender</option>
                        <?php foreach (['Male', 'Female', 'Other'] as $g): ?>
                            <option value="<?= e($g) ?>" <?= (string) $form['gender'] === $g ? 'selected' : '' ?>><?= e($g) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="epm-field">
                    <span>Date of Birth</span>
                    <input type="date" id="date_of_birth" name="date_of_birth" value="<?= e((string) $form['date_of_birth']) ?>" max="<?= e(date('Y-m-d', strtotime('-18 years'))) ?>">
                </label>
            </div>
            </div>
        </section>

        <div class="epm-actions">
            <button type="submit" class="epm-save">Save Changes</button>
            <a href="profile.php" class="epm-cancel">Cancel</a>
        </div>
    </form>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
