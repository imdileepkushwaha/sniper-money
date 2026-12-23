<?php
/**
 * Franchise Portal - Register Sub-Franchise / Downline Member
 */
$pageTitle = 'Add Sub-Franchise';
require_once __DIR__ . '/includes/header.php';

$userHierarchy = (int) ($currentFranchise['hierarchy_level'] ?? 4);
if ($userHierarchy >= 4) {
    flash('error', 'Retailers cannot register sub-franchisees.');
    header('Location: index.php');
    exit;
}

$allowedTypes = franchise_allowed_child_types($pdo, $userHierarchy, $currentFranchise['can_create_types'] ?? null);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $typeId = (int) ($_POST['type_id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $contact = trim($_POST['contact_person'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $state = trim($_POST['state'] ?? '');
    $pincode = trim($_POST['pincode'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $password2 = (string) ($_POST['password_confirm'] ?? '');

    // Validate type is in allowed child types
    $validType = false;
    foreach ($allowedTypes as $at) {
        if ((int)$at['id'] === $typeId) {
            $validType = true;
            break;
        }
    }
    if (!$validType) {
        $errors[] = 'Please select a valid franchise type you are authorized to create.';
    }

    if ($name === '') {
        $errors[] = 'Franchise / business name is required.';
    }
    if ($phone === '' || !preg_match('/^[0-9]{10}$/', $phone)) {
        $errors[] = 'Enter a valid 10-digit mobile number.';
    }
    if ($city === '') {
        $errors[] = 'City is required.';
    }
    if ($state === '') {
        $errors[] = 'State is required.';
    }
    if ($username === '') {
        $errors[] = 'Login username is required.';
    }
    if ($password === '' || strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }
    if ($password !== $password2) {
        $errors[] = 'Password and confirm password do not match.';
    }

    if (empty($errors)) {
        try {
            $code = franchise_next_code($pdo);
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $sponsorId = (int) $currentFranchise['id'];

            $sql = '
                INSERT INTO franchisees 
                    (type_id, sponsor_id, franchisee_code, name, contact_person, phone, email, address, city, state, pincode, username, password, status, created_by_role, created_by_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "active", "franchise", ?)
            ';
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $typeId,
                $sponsorId,
                $code,
                $name,
                $contact !== '' ? $contact : null,
                $phone,
                $email !== '' ? $email : null,
                $address !== '' ? $address : null,
                $city,
                $state,
                $pincode !== '' ? $pincode : null,
                $username,
                $hash,
                $sponsorId
            ]);

            log_activity('franchise_create_sub', "Franchise {$currentFranchise['franchisee_code']} created sub-franchise $code ($name)");
            flash('success', "Sub-Franchise $code ($name) successfully created!");
            header('Location: team-report.php');
            exit;
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'uk_franchisee_username') !== false) {
                $errors[] = 'This username is already taken. Please choose another.';
            } else {
                $errors[] = 'Could not register franchise: ' . $e->getMessage();
            }
        }
    }
}
?>

<div class="panel fr-team-add">
    <div class="panel-header">
        <h2>Register Sub-Franchise / Downline Point</h2>
        <p class="panel-subtitle">
            As a <strong><?= e($currentFranchise['type_name'] ?? '') ?></strong>, you can appoint distributors and retailers under your channel.
        </p>
    </div>

    <div class="panel-body">
        <?php if ($errors): ?>
            <div class="alert alert-danger fr-team-alert">
                <ul>
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="team-add.php" class="fr-team-form">
            <div class="fr-sponsor-card">
                <div class="fr-sponsor-glow fr-sponsor-glow-a" aria-hidden="true"></div>
                <div class="fr-sponsor-glow fr-sponsor-glow-b" aria-hidden="true"></div>

                <div class="fr-sponsor-head">
                    <div class="fr-sponsor-title-row">
                        <div class="fr-sponsor-ico" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                                <path d="m9 12 2 2 4-4"/>
                            </svg>
                        </div>
                        <div>
                            <span class="fr-sponsor-kicker">Authorized Appointer</span>
                            <h3>1. Sponsor &amp; Uplink Information</h3>
                        </div>
                    </div>
                    <div class="fr-sponsor-lock">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                        <span>Direct Channel Parent Locked</span>
                    </div>
                </div>

                <div class="fr-sponsor-grid">
                    <div class="fr-sponsor-tile">
                        <div class="fr-sponsor-tile-top">
                            <span>Sponsor Franchise Code</span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="16" rx="2"/><line x1="7" y1="8" x2="17" y2="8"/><line x1="7" y1="12" x2="13" y2="12"/></svg>
                        </div>
                        <div class="fr-sponsor-code-row">
                            <span class="fr-sponsor-code"><?= e($currentFranchise['franchisee_code']) ?></span>
                            <span class="fr-sponsor-tag">ID LOCK</span>
                        </div>
                    </div>

                    <div class="fr-sponsor-tile">
                        <div class="fr-sponsor-tile-top">
                            <span>Franchise / Owner Name</span>
                            <svg class="is-violet" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        </div>
                        <div class="fr-sponsor-name"><?= e($currentFranchise['name']) ?></div>
                        <?php if (!empty($currentFranchise['contact_person'])): ?>
                            <small>Contact: <?= e($currentFranchise['contact_person']) ?></small>
                        <?php endif; ?>
                    </div>

                    <div class="fr-sponsor-tile">
                        <div class="fr-sponsor-tile-top">
                            <span>Your Tier &amp; Authority</span>
                            <svg class="is-gold" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>
                        </div>
                        <div class="fr-sponsor-badges">
                            <span class="fr-sponsor-role"><?= e($currentFranchise['type_name'] ?? 'Franchise') ?></span>
                            <?php if ((float)($currentFranchise['commission_percent'] ?? 0) > 0): ?>
                                <span class="fr-sponsor-margin"><?= number_format((float)$currentFranchise['commission_percent'], 0) ?>% Margin</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="fr-sponsor-foot">
                    <span>The new sub-franchise created below will be automatically bound under your network hierarchy for overriding commissions.</span>
                    <span class="fr-sponsor-status">Status: <em>Active Uplink</em></span>
                </div>
            </div>

            <div class="fr-team-section">
                <h3>2. Appointee Business Details</h3>
                <div class="form-grid">
                    <div class="form-group">
                        <label>Appoint As Role / Type *</label>
                        <select name="type_id" required>
                            <option value="">-- Select Franchise Role --</option>
                            <?php foreach ($allowedTypes as $at): ?>
                                <option value="<?= (int) $at['id'] ?>" <?= ((int)($_POST['type_id'] ?? 0) === (int)$at['id']) ? 'selected' : '' ?>>
                                    <?= e($at['name']) ?> (Margin: <?= number_format((float)($at['commission_percent'] ?? 0), 0) ?>%)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="fr-field-hint">Only roles below your tier are available</small>
                    </div>

                    <div class="form-group">
                        <label>Franchise / Store Name *</label>
                        <input type="text" name="name" value="<?= e($_POST['name'] ?? '') ?>" placeholder="e.g. Shyam Store / City Agency" required>
                    </div>

                    <div class="form-group">
                        <label>Contact Person Name</label>
                        <input type="text" name="contact_person" value="<?= e($_POST['contact_person'] ?? '') ?>" placeholder="e.g. Ramesh Kumar">
                    </div>

                    <div class="form-group">
                        <label>Mobile Number (10 Digits) *</label>
                        <input type="tel" name="phone" value="<?= e($_POST['phone'] ?? '') ?>" placeholder="9876543210" pattern="[0-9]{10}" required>
                    </div>

                    <div class="form-group">
                        <label>Email Address</label>
                        <input type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" placeholder="franchise@example.com">
                    </div>

                    <div class="form-group">
                        <label>City *</label>
                        <input type="text" name="city" value="<?= e($_POST['city'] ?? '') ?>" placeholder="City" required>
                    </div>

                    <div class="form-group">
                        <label>State *</label>
                        <input type="text" name="state" value="<?= e($_POST['state'] ?? '') ?>" placeholder="State" required>
                    </div>

                    <div class="form-group">
                        <label>Pincode</label>
                        <input type="text" name="pincode" value="<?= e($_POST['pincode'] ?? '') ?>" placeholder="Pincode">
                    </div>

                    <div class="form-group fr-team-full">
                        <label>Full Address</label>
                        <textarea name="address" rows="2" placeholder="Shop / Office address..."><?= e($_POST['address'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>

            <div class="fr-team-section">
                <h3>3. Portal Login Credentials</h3>
                <div class="form-grid">
                    <div class="form-group">
                        <label>Login Username *</label>
                        <input type="text" name="username" value="<?= e($_POST['username'] ?? '') ?>" placeholder="e.g. shyamstore" required autocomplete="off">
                    </div>

                    <div class="form-group">
                        <label>Login Password *</label>
                        <input type="password" name="password" minlength="8" placeholder="At least 8 characters" required autocomplete="new-password">
                    </div>

                    <div class="form-group">
                        <label>Confirm Password *</label>
                        <input type="password" name="password_confirm" minlength="8" placeholder="Repeat password" required autocomplete="new-password">
                    </div>
                </div>
            </div>

            <div class="form-actions fr-team-actions">
                <button type="submit" class="btn btn-primary fr-team-submit">Create Sub-Franchise</button>
                <a href="team-report.php" class="btn btn-outline">Cancel</a>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
