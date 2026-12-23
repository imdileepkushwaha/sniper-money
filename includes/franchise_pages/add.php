<?php
require_once __DIR__ . '/_boot.php';
$pageTitle = 'Franchisee Add';

$editId = (int) ($_GET['edit'] ?? $_POST['id'] ?? 0);
$edit = $editId > 0 ? franchise_get($pdo, $editId) : null;
if ($editId > 0 && !$edit) {
    flash('error', 'Franchisee not found.');
    header('Location: franchisee-report.php');
    exit;
}

$types = franchise_types($pdo, true);
$errors = [];
$previewCode = $edit['franchisee_code'] ?? franchise_next_code($pdo);
$previewUser = $edit['username'] ?? franchise_next_username($pdo, $previewCode);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $typeId = (int) ($_POST['type_id'] ?? 0);
    $name = trim((string) ($_POST['name'] ?? ''));
    $contact = trim((string) ($_POST['contact_person'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $password2 = (string) ($_POST['password_confirm'] ?? '');
    $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

    if ($typeId < 1) {
        $errors[] = 'Select a franchise type.';
    }
    if ($name === '') {
        $errors[] = 'Franchise name is required.';
    }
    if ($contact === '') {
        $errors[] = 'Contact person is required.';
    }
    if ($phone === '' || !preg_match('/^[0-9]{10}$/', $phone)) {
        $errors[] = 'Enter a valid 10-digit mobile number.';
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }
    if (!$edit) {
        if ($password === '' || strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        }
        if ($password !== $password2) {
            $errors[] = 'Password and confirm password do not match.';
        }
    } elseif ($password !== '') {
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        }
        if ($password !== $password2) {
            $errors[] = 'Password and confirm password do not match.';
        }
    }

    if (!$errors) {
        try {
            if ($edit) {
                $sql = 'UPDATE franchisees SET type_id=?, name=?, contact_person=?, phone=?, email=?, status=?';
                $params = [$typeId, $name, $contact, $phone, $email, $status];
                if ($password !== '') {
                    $sql .= ', password=?';
                    $params[] = password_hash($password, PASSWORD_DEFAULT);
                }
                $sql .= ' WHERE id=?';
                $params[] = (int) $edit['id'];
                $pdo->prepare($sql)->execute($params);
                log_activity('franchise_edit', 'Updated franchisee #' . (int) $edit['id']);
                flash('success', 'Franchisee updated. KYC and address stay on their profile.');
            } else {
                $code = franchise_next_code($pdo);
                $username = franchise_next_username($pdo, $code);
                $joiningPaid = franchise_type_joining_amount($pdo, $typeId) > 0 ? 0 : 1;
                $pdo->prepare('
                    INSERT INTO franchisees
                        (type_id, franchisee_code, name, contact_person, phone, email, username, password, status, joining_paid, created_by_role, created_by_id)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?)
                ')->execute([
                    $typeId,
                    $code,
                    $name,
                    $contact,
                    $phone,
                    $email,
                    $username,
                    password_hash($password, PASSWORD_DEFAULT),
                    $status,
                    $joiningPaid,
                    $franchise_role,
                    $franchise_actor_id ?: null,
                ]);
                log_activity('franchise_add', "Added franchisee $code ($username)");
                flash('success', "Franchisee created. Code $code / Username $username. They can add wallet balance after login.");
            }
            header('Location: franchisee-report.php');
            exit;
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'uk_franchisee_username') !== false || strpos($e->getMessage(), 'username') !== false) {
                $errors[] = 'Generated username is already taken. Please try again.';
            } elseif (strpos($e->getMessage(), 'joining_paid') !== false || strpos($e->getMessage(), 'Unknown column') !== false) {
                // Older DB without joining_paid — retry minimal insert
                try {
                    $code = franchise_next_code($pdo);
                    $username = franchise_next_username($pdo, $code);
                    $pdo->prepare('
                        INSERT INTO franchisees
                            (type_id, franchisee_code, name, contact_person, phone, email, username, password, status, created_by_role, created_by_id)
                        VALUES (?,?,?,?,?,?,?,?,?,?,?)
                    ')->execute([
                        $typeId, $code, $name, $contact, $phone, $email, $username,
                        password_hash($password, PASSWORD_DEFAULT), $status,
                        $franchise_role, $franchise_actor_id ?: null,
                    ]);
                    log_activity('franchise_add', "Added franchisee $code ($username)");
                    flash('success', "Franchisee created. Code $code / Username $username.");
                    header('Location: franchisee-report.php');
                    exit;
                } catch (PDOException $e2) {
                    $errors[] = 'Could not save franchisee.';
                }
            } else {
                $errors[] = 'Could not save franchisee.';
            }
        }
    }
}

franchise_header();
?>

<div class="panel">
    <div class="panel-header">
        <h2><?= $edit ? 'Edit Franchisee' : 'Add Franchisee' ?></h2>
    </div>
    <div class="panel-body">
        <?php if ($errors): ?>
            <div class="alert alert-error"><?= e(implode(' ', $errors)) ?></div>
        <?php endif; ?>
        <p style="color:#64748b;margin:0 0 1.1rem;font-size:0.88rem">
            Only login fields are collected here. Address and KYC can be filled later from the franchise profile.
            After login they should add wallet balance before buying stock.
        </p>
        <form method="post">
            <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
            <div class="form-grid">
                <div class="form-group">
                    <label>Franchise Name *</label>
                    <input type="text" name="name" value="<?= e($edit['name'] ?? $_POST['name'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label>Type *</label>
                    <select name="type_id" required>
                        <option value="">-- Select type --</option>
                        <?php foreach ($types as $t): ?>
                            <?php $sel = (int) ($edit['type_id'] ?? $_POST['type_id'] ?? 0) === (int) $t['id']; ?>
                            <option value="<?= (int) $t['id'] ?>" <?= $sel ? 'selected' : '' ?>>
                                <?= e($t['name']) ?>
                                <?php if ((float) ($t['joining_amount'] ?? 0) > 0): ?>
                                    — ₹<?= number_format((float) $t['joining_amount'], 2) ?>
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Contact Person *</label>
                    <input type="text" name="contact_person" value="<?= e($edit['contact_person'] ?? $_POST['contact_person'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label>Mobile *</label>
                    <input type="tel" name="phone" value="<?= e($edit['phone'] ?? $_POST['phone'] ?? '') ?>" pattern="[0-9]{10}" maxlength="10" required>
                </div>
                <div class="form-group">
                    <label>Email *</label>
                    <input type="email" name="email" value="<?= e($edit['email'] ?? $_POST['email'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label>Code (auto)</label>
                    <input type="text" value="<?= e($previewCode) ?>" readonly>
                </div>
                <div class="form-group">
                    <label>Username (auto)</label>
                    <input type="text" value="<?= e($previewUser) ?>" readonly>
                </div>
                <div class="form-group">
                    <label><?= $edit ? 'New Password' : 'Password *' ?></label>
                    <input type="password" name="password" autocomplete="new-password" <?= $edit ? '' : 'required minlength="8"' ?>>
                </div>
                <div class="form-group">
                    <label><?= $edit ? 'Confirm New Password' : 'Confirm Password *' ?></label>
                    <input type="password" name="password_confirm" autocomplete="new-password" <?= $edit ? '' : 'required minlength="8"' ?>>
                </div>
                <div class="form-group">
                    <label>Status</label>
                    <select name="status">
                        <option value="active" <?= (($edit['status'] ?? 'active') === 'active') ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= (($edit['status'] ?? '') === 'inactive') ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $edit ? 'Update' : 'Create Franchisee' ?></button>
                <a href="franchisee-report.php" class="btn btn-outline">Cancel</a>
            </div>
        </form>
    </div>
</div>
<?php franchise_footer(); ?>
