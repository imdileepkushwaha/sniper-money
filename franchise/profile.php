<?php
/**
 * Franchise Profile & Password Management
 */
$pageTitle = 'My Profile';
require_once __DIR__ . '/includes/header.php';

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $currentPass = (string) ($_POST['current_password'] ?? '');
    $newPass = (string) ($_POST['new_password'] ?? '');
    $confirmPass = (string) ($_POST['confirm_password'] ?? '');

    if ($currentPass === '' || $newPass === '') {
        $errors[] = 'Please fill in all password fields.';
    } elseif (strlen($newPass) < 6) {
        $errors[] = 'New password must be at least 6 characters.';
    } elseif ($newPass !== $confirmPass) {
        $errors[] = 'New password and confirm password do not match.';
    } else {
        // Verify current password
        $checkStmt = $pdo->prepare('SELECT password FROM franchisees WHERE id = ? LIMIT 1');
        $checkStmt->execute([(int) $currentFranchise['id']]);
        $currentHash = $checkStmt->fetchColumn();

        if (!$currentHash || !password_verify($currentPass, $currentHash)) {
            $errors[] = 'Current password is incorrect.';
        } else {
            $newHash = password_hash($newPass, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE franchisees SET password = ? WHERE id = ?')->execute([$newHash, (int) $currentFranchise['id']]);
            log_activity('franchise_password_change', "Franchisee {$currentFranchise['franchisee_code']} changed their password");
            $success = 'Password has been updated successfully.';
        }
    }
}
?>

<div class="franchise-dash-split fr-profile">
    <!-- Franchise Profile Details -->
    <div class="panel fr-profile-panel">
        <div class="panel-header">
            <div>
                <h2>Franchise Account Details</h2>
                <div class="panel-subtitle">Registered credentials and franchise information</div>
            </div>
            <span class="badge badge-success"><?= e(strtoupper($currentFranchise['status'])) ?></span>
        </div>
        <div class="panel-body fr-profile-body">
            <div class="fr-profile-hero">
                <div class="user-avatar fr-avatar fr-profile-avatar">
                    <?= strtoupper(substr($currentFranchise['name'] ?? 'F', 0, 1)) ?>
                </div>
                <div>
                    <h3 class="fr-profile-name"><?= e($currentFranchise['name']) ?></h3>
                    <div class="fr-profile-meta">
                        <span class="fr-profile-code"><?= e($currentFranchise['franchisee_code']) ?></span>
                        <span class="fr-profile-type"><?= e($currentFranchise['type_name'] ?? 'Franchise') ?></span>
                    </div>
                </div>
            </div>

            <div class="fr-profile-rows">
                <div class="fr-profile-row">
                    <span>Contact Person:</span>
                    <strong><?= e($currentFranchise['contact_person'] ?? '—') ?></strong>
                </div>
                <div class="fr-profile-row">
                    <span>Username:</span>
                    <code><?= e($currentFranchise['username'] ?? '—') ?></code>
                </div>
                <div class="fr-profile-row">
                    <span>Mobile Number:</span>
                    <span><?= e($currentFranchise['phone'] ?? '—') ?></span>
                </div>
                <div class="fr-profile-row">
                    <span>Email Address:</span>
                    <span><?= e($currentFranchise['email'] ?? '—') ?></span>
                </div>
                <div class="fr-profile-row">
                    <span>Address:</span>
                    <span class="fr-profile-addr"><?= e($currentFranchise['address'] ?? '—') ?>, <?= e($currentFranchise['city'] ?? '') ?>, <?= e($currentFranchise['state'] ?? '') ?> <?= e($currentFranchise['pincode'] ?? '') ?></span>
                </div>
                <?php if (!empty($currentFranchise['sponsor_code'])): ?>
                <div class="fr-profile-row">
                    <span>Sponsor Franchise:</span>
                    <span><?= e($currentFranchise['sponsor_name']) ?> (<code><?= e($currentFranchise['sponsor_code']) ?></code>)</span>
                </div>
                <?php endif; ?>
            </div>

            <h4 class="fr-profile-kyc-title">Identification &amp; KYC Documents</h4>
            <div class="fr-profile-kyc">
                <div class="fr-profile-kyc-item">
                    <span>Aadhaar: <strong><?= e($currentFranchise['aadhaar_no'] ?: '—') ?></strong></span>
                    <?php if (!empty($currentFranchise['aadhaar_file'])): ?>
                        <a href="../<?= e(ltrim($currentFranchise['aadhaar_file'], '/')) ?>" target="_blank" class="btn btn-outline btn-sm">View File ↗</a>
                    <?php endif; ?>
                </div>
                <div class="fr-profile-kyc-item">
                    <span>PAN: <strong><?= e($currentFranchise['pan_no'] ?: '—') ?></strong></span>
                    <?php if (!empty($currentFranchise['pan_file'])): ?>
                        <a href="../<?= e(ltrim($currentFranchise['pan_file'], '/')) ?>" target="_blank" class="btn btn-outline btn-sm">View File ↗</a>
                    <?php endif; ?>
                </div>
                <div class="fr-profile-kyc-item">
                    <span>GSTIN: <strong><?= e($currentFranchise['gst_no'] ?: '—') ?></strong></span>
                    <?php if (!empty($currentFranchise['gst_file'])): ?>
                        <a href="../<?= e(ltrim($currentFranchise['gst_file'], '/')) ?>" target="_blank" class="btn btn-outline btn-sm">View File ↗</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Security / Password Update -->
    <div class="panel fr-profile-panel">
        <div class="panel-header">
            <div>
                <h2>Change Password</h2>
                <div class="panel-subtitle">Update your franchise portal account password</div>
            </div>
        </div>
        <div class="panel-body fr-profile-body">
            <?php if ($success !== ''): ?>
                <div class="alert alert-success fr-profile-alert">
                    <?= e($success) ?>
                </div>
            <?php endif; ?>

            <?php if ($errors): ?>
                <div class="alert alert-danger fr-profile-alert">
                    <ul>
                        <?php foreach ($errors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="post" action="profile.php" class="fr-profile-pass-form">
                <input type="hidden" name="change_password" value="1">

                <div class="form-group">
                    <label class="form-label" for="fr_current_password">Current Password *</label>
                    <div class="password-field">
                        <input type="password" id="fr_current_password" name="current_password" class="form-control" required placeholder="Enter current password" autocomplete="current-password">
                        <button type="button" class="password-toggle" data-password-toggle aria-label="Show password" title="Show password">
                            <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19m-6.72-1.07a3 3 0 11-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                        </button>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="fr_new_password">New Password *</label>
                    <div class="password-field">
                        <input type="password" id="fr_new_password" name="new_password" class="form-control" minlength="6" required placeholder="Minimum 6 characters" autocomplete="new-password">
                        <button type="button" class="password-toggle" data-password-toggle aria-label="Show password" title="Show password">
                            <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19m-6.72-1.07a3 3 0 11-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                        </button>
                    </div>
                </div>

                <div class="form-group fr-profile-pass-last">
                    <label class="form-label" for="fr_confirm_password">Confirm New Password *</label>
                    <div class="password-field">
                        <input type="password" id="fr_confirm_password" name="confirm_password" class="form-control" minlength="6" required placeholder="Re-enter new password" autocomplete="new-password">
                        <button type="button" class="password-toggle" data-password-toggle aria-label="Show password" title="Show password">
                            <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19m-6.72-1.07a3 3 0 11-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary fr-profile-pass-btn">
                    Update Password
                </button>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
