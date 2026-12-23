<?php
/**
 * Member plan activation helpers
 */

require_once __DIR__ . '/procedures.php';
require_once __DIR__ . '/closing.php';
require_once __DIR__ . '/payment.php';
require_once __DIR__ . '/sniper_plan.php';

function activation_packages(PDO $pdo): array
{
    try {
        return $pdo->query("SELECT * FROM packages WHERE status = 'active' ORDER BY amount ASC")->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/** Sniper invest-fund mode: free amount (no package picker). */
function activation_sniper_amount_mode(): bool
{
    return function_exists('sniper_plan_enabled') && sniper_plan_enabled();
}

/** Activation / invest allowed when packages ON or Sniper amount mode is ON. */
function activation_allows_invest(): bool
{
    return feature_enabled('feature_package_enabled') || activation_sniper_amount_mode();
}

/**
 * Find or create an active package row for an exact joining amount (Sniper invest fund).
 * @return array<string,mixed>|null
 */
function activation_package_for_amount(PDO $pdo, float $amount): ?array
{
    $amount = round($amount, 2);
    if ($amount <= 0) {
        return null;
    }
    if (function_exists('sniper_plan_joining_ok') && !sniper_plan_joining_ok($amount)) {
        return null;
    }

    $stmt = $pdo->prepare("SELECT * FROM packages WHERE amount = ? AND status = 'active' ORDER BY id ASC LIMIT 1");
    $stmt->execute([$amount]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        return $row;
    }

    $name = 'Invest ' . rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.');
    $cap = round($amount * 2, 2);
    try {
        $pdo->prepare("
            INSERT INTO packages (name, amount, bv, capping, daily_roi, validity_days, description, status)
            VALUES (?, ?, ?, ?, 0, 0, ?, 'active')
        ")->execute([$name, $amount, $amount, $cap, 'Sniper invest amount (USDT)']);
        $id = (int) $pdo->lastInsertId();
        if ($id > 0) {
            $get = $pdo->prepare('SELECT * FROM packages WHERE id = ? LIMIT 1');
            $get->execute([$id]);
            $created = $get->fetch(PDO::FETCH_ASSOC);
            if ($created) {
                return $created;
            }
        }
    } catch (Throwable $e) {
        // fall through
    }

    // Retry select in case of race
    $stmt->execute([$amount]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/** Must run outside a transaction: CREATE TABLE commits implicitly in MySQL. */
function income_lapse_ensure_table(PDO $pdo): void
{
    static $done = false;
    if ($done || $pdo->inTransaction()) {
        return;
    }
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS lapsed_income (
                id INT AUTO_INCREMENT PRIMARY KEY,
                member_id INT NOT NULL,
                from_member_id INT NULL,
                type VARCHAR(20) NOT NULL,
                amount DECIMAL(18,2) NOT NULL DEFAULT 0,
                reason VARCHAR(30) NOT NULL,
                description VARCHAR(255) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_li_member (member_id),
                KEY idx_li_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        // ignore
    }
    $done = true;
}

/** Null when the sponsor may earn; otherwise the lapse reason (blocked / inactive / not_activated / not_found). */
function income_sponsor_block_reason(PDO $pdo, int $sponsorId): ?string
{
    $stmt = $pdo->prepare('SELECT status, package_id FROM members WHERE id = ? LIMIT 1');
    $stmt->execute([$sponsorId]);
    $row = $stmt->fetch();
    if (!$row) {
        return 'not_found';
    }
    $status = (string) ($row['status'] ?? '');
    if ($status === 'blocked') {
        return 'blocked';
    }
    if ($status !== 'active') {
        return 'inactive';
    }
    if (empty($row['package_id'])) {
        return 'not_activated';
    }
    return null;
}

function income_lapse_reason_label(string $reason): string
{
    return match ($reason) {
        'blocked' => 'Sponsor ID blocked',
        'inactive' => 'Sponsor ID inactive',
        'not_activated' => 'Sponsor ID not activated',
        'not_found' => 'Sponsor not found',
        default => ucwords(str_replace('_', ' ', $reason)),
    };
}

function activation_pay_referral(PDO $pdo, int $sponsorId, int $fromMemberId, string $memberCode, float $packageAmount): void
{
    if (!feature_enabled('feature_referral_income')) {
        return;
    }
    if ($sponsorId <= 0 || $packageAmount <= 0) {
        return;
    }
    $pct = (float) setting('referral_commission_percent', '0');
    $comm = round($packageAmount * $pct / 100, 2);
    if ($comm <= 0) {
        return;
    }
    $reason = income_sponsor_block_reason($pdo, $sponsorId);
    if ($reason !== null) {
        income_lapse_ensure_table($pdo);
        try {
            $pdo->prepare('INSERT INTO lapsed_income (member_id, from_member_id, type, amount, reason, description) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$sponsorId, $fromMemberId, 'referral', $comm, $reason, "Referral lapsed from $memberCode (" . income_lapse_reason_label($reason) . ')']);
        } catch (Throwable $e) {
            // lapsed_income missing: income is still not paid
        }
        return;
    }
    $desc = "Referral bonus from $memberCode";
    $pdo->prepare('INSERT INTO commissions (member_id, from_member_id, type, amount, description, status) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$sponsorId, $fromMemberId, 'referral', $comm, $desc, 'paid']);
    $cid = (int) $pdo->lastInsertId();
    wallet_credit($pdo, $sponsorId, 'income', $comm, 'commission', $cid ?: null, $desc);
}

/**
 * Activate member with selected package. Uses SP when available, else PHP fallback.
 * After success: credits BV up the placement tree + pays level income on sponsor chain.
 * Returns ['ok'=>bool,'error'=>?string,'package'=>?array]
 */
function activation_apply(PDO $pdo, array $user, int $packageId): array
{
    if (
        !activation_allows_invest()
        && !feature_enabled('feature_tpin_enabled')
        && !feature_enabled('feature_product_activates_package')
    ) {
        return ['ok' => false, 'error' => 'Investment activation is disabled for this client.'];
    }
    if (!empty($user['package_id'])) {
        return ['ok' => false, 'error' => 'Your account is already activated.'];
    }
    if (($user['status'] ?? '') === 'blocked') {
        return ['ok' => false, 'error' => 'Your account is blocked.'];
    }

    $stmt = $pdo->prepare("SELECT * FROM packages WHERE id = ? AND status = 'active' LIMIT 1");
    $stmt->execute([$packageId]);
    $pkg = $stmt->fetch();
    if (!$pkg) {
        return ['ok' => false, 'error' => 'Selected package is not available.'];
    }

    $uid = (int) $user['id'];
    closing_ensure_tables($pdo);
    income_lapse_ensure_table($pdo);
    if (function_exists('sniper_plan_enabled') && sniper_plan_enabled()) {
        sniper_plan_ensure_schema($pdo);
    }

    // The sp_activate_member procedure pays referral without checking the sponsor, so it is not used here.
    $amount = (float) $pkg['amount'];
    $memberCode = (string) ($user['member_id'] ?? '');

    if (function_exists('sniper_plan_enabled') && sniper_plan_enabled() && !sniper_plan_joining_ok($amount)) {
        return [
            'ok' => false,
            'error' => 'Joining amount must be a multiple of ' . sniper_plan_int('sniper_joining_multiple', 100) . ' USDT.',
        ];
    }

    $ownTx = !$pdo->inTransaction();
    try {
        if ($ownTx) {
            $pdo->beginTransaction();
        }
        $upd = $pdo->prepare("UPDATE members SET package_id = ?, status = 'active' WHERE id = ? AND package_id IS NULL");
        $upd->execute([$packageId, $uid]);

        if ($upd->rowCount() < 1) {
            if ($ownTx) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'error' => 'Your account is already activated.'];
        }

        if (function_exists('sniper_plan_enabled') && sniper_plan_enabled()) {
            $sniper = sniper_plan_on_activation($pdo, $user, $pkg);
            if (!$sniper['ok']) {
                if ($ownTx) {
                    $pdo->rollBack();
                }
                return ['ok' => false, 'error' => $sniper['error'] ?: 'Plan activation failed.'];
            }
        } else {
            if (!empty($user['sponsor_id'])) {
                activation_pay_referral($pdo, (int) $user['sponsor_id'], $uid, $memberCode, $amount);
            }
            closing_on_activation($pdo, $user, $pkg);
        }

        if ($ownTx) {
            $pdo->commit();
        }
        return ['ok' => true, 'error' => null, 'package' => $pkg];
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Activation failed. Please try again.'];
    }
}

function activation_ensure_requests_table(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS activation_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            member_id INT NOT NULL,
            package_id INT NOT NULL,
            from_package_id INT NULL,
            request_type VARCHAR(20) NOT NULL DEFAULT 'activation',
            amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            payment_method VARCHAR(50) NOT NULL DEFAULT 'Bank Transfer',
            utr_reference VARCHAR(100) NOT NULL,
            payment_slip VARCHAR(255) NULL,
            note TEXT NULL,
            status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
            admin_note TEXT NULL,
            processed_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            processed_at DATETIME NULL,
            INDEX idx_act_req_member (member_id),
            INDEX idx_act_req_status (status)
        ) ENGINE=InnoDB
    ");
    $alters = [
        'payment_slip' => "ALTER TABLE activation_requests ADD COLUMN payment_slip VARCHAR(255) NULL AFTER utr_reference",
        'from_package_id' => "ALTER TABLE activation_requests ADD COLUMN from_package_id INT NULL AFTER package_id",
        'request_type' => "ALTER TABLE activation_requests ADD COLUMN request_type VARCHAR(20) NOT NULL DEFAULT 'activation' AFTER from_package_id",
    ];
    foreach ($alters as $col => $sql) {
        try {
            $cols = $pdo->query("SHOW COLUMNS FROM activation_requests LIKE " . $pdo->quote($col))->fetch();
            if (!$cols) {
                $pdo->exec($sql);
            }
        } catch (Throwable $e) {
            // ignore
        }
    }
    $done = true;
}

/** @return array|null current package row for member */
function activation_member_package(PDO $pdo, array $user): ?array
{
    $pid = (int) ($user['package_id'] ?? 0);
    if ($pid <= 0) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM packages WHERE id = ? LIMIT 1');
    $stmt->execute([$pid]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** Higher-priced packages only (upgrade targets). */
function activation_upgrade_packages(PDO $pdo, float $currentAmount): array
{
    $all = activation_packages($pdo);
    $out = [];
    foreach ($all as $pkg) {
        if ((float) $pkg['amount'] > $currentAmount + 0.009) {
            $out[] = $pkg;
        }
    }
    return $out;
}

function activation_can_upgrade(PDO $pdo, array $user): bool
{
    // Sniper amount mode: no package/plan upgrade — use additional Invest instead.
    if (activation_sniper_amount_mode()) {
        return false;
    }
    $cur = activation_member_package($pdo, $user);
    if (!$cur) {
        return false;
    }
    return count(activation_upgrade_packages($pdo, (float) $cur['amount'])) > 0;
}

/**
 * UTR request to add capital (already active) — full amount, not upgrade difference.
 * @return array{ok:bool,error:?string,request_id:?int}
 */
function activation_submit_reinvest_request(
    PDO $pdo,
    array $user,
    float $amount,
    string $paymentMethod,
    string $utr,
    string $note = '',
    ?string $slipPath = null
): array {
    if (!feature_enabled('feature_utr_activation_enabled')) {
        return ['ok' => false, 'error' => 'USDT invest payment is disabled for this client.', 'request_id' => null];
    }
    if (!activation_sniper_amount_mode()) {
        return ['ok' => false, 'error' => 'Additional invest is only available on Sniper plan.', 'request_id' => null];
    }
    activation_ensure_requests_table($pdo);

    if (empty($user['package_id'])) {
        return ['ok' => false, 'error' => 'Activate / invest first, then you can add more.', 'request_id' => null];
    }
    if (($user['status'] ?? '') === 'blocked') {
        return ['ok' => false, 'error' => 'Your account is blocked.', 'request_id' => null];
    }

    $uid = (int) $user['id'];
    $amount = round($amount, 2);
    if (!sniper_plan_joining_ok($amount)) {
        return [
            'ok' => false,
            'error' => 'Invest amount must be a multiple of ' . sniper_plan_int('sniper_joining_multiple', 100) . '.',
            'request_id' => null,
        ];
    }
    if (function_exists('sniper_plan_load') && function_exists('sniper_plan_retopup_check')) {
        sniper_plan_ensure_schema($pdo);
        $retopup = sniper_plan_retopup_check(sniper_plan_load($pdo, $uid), $amount);
        if (!$retopup['ok']) {
            return ['ok' => false, 'error' => $retopup['error'] ?: 'Retopup is not available yet.', 'request_id' => null];
        }
    }
    if (activation_pending_request($pdo, $uid)) {
        return ['ok' => false, 'error' => 'You already have a pending invest request.', 'request_id' => null];
    }

    $pkg = activation_package_for_amount($pdo, $amount);
    if (!$pkg) {
        return ['ok' => false, 'error' => 'Could not prepare this invest amount.', 'request_id' => null];
    }

    $pay = activation_validate_payment($paymentMethod, $utr, $slipPath);
    if (!$pay['ok']) {
        return ['ok' => false, 'error' => $pay['error'], 'request_id' => null];
    }
    if (($pay['payment_method'] ?? '') !== 'Cash') {
        $uniq = payment_utr_assert_unique($pdo, (string) $pay['utr']);
        if (!$uniq['ok']) {
            return ['ok' => false, 'error' => $uniq['error'], 'request_id' => null];
        }
    }

    $pdo->prepare('
        INSERT INTO activation_requests
            (member_id, package_id, from_package_id, request_type, amount, payment_method, utr_reference, payment_slip, note, status)
        VALUES (?,?,?,?,?,?,?,?,?,?)
    ')->execute([
        $uid,
        (int) $pkg['id'],
        (int) $user['package_id'],
        'reinvest',
        $amount,
        $pay['payment_method'],
        $pay['utr'],
        $pay['slip'],
        $note !== '' ? $note : null,
        'pending',
    ]);

    return ['ok' => true, 'error' => null, 'request_id' => (int) $pdo->lastInsertId()];
}

function activation_diff_amount(array $fromPkg, array $toPkg): float
{
    return max(0.0, round((float) $toPkg['amount'] - (float) $fromPkg['amount'], 2));
}

function activation_diff_bv(array $fromPkg, array $toPkg): float
{
    return max(0.0, round((float) $toPkg['bv'] - (float) $fromPkg['bv'], 2));
}

/**
 * Store payment slip (JPG/PNG/WebP/PDF, max 3MB).
 * @return array{ok:bool,error:?string,path:?string}
 */
function activation_store_slip(array $file, int $memberId): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'Please upload your payment slip.', 'path' => null];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Slip upload failed. Please try again.', 'path' => null];
    }
    if (($file['size'] ?? 0) > 3 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Payment slip must be under 3MB.', 'path' => null];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'error' => 'Only JPG, PNG, WebP or PDF slips are allowed.', 'path' => null];
    }

    if ($mime !== 'application/pdf' && @getimagesize($file['tmp_name']) === false) {
        return ['ok' => false, 'error' => 'Invalid image file.', 'path' => null];
    }

    $uploadDir = BASE_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'activations';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        return ['ok' => false, 'error' => 'Could not create upload folder.', 'path' => null];
    }

    $name = 'slip_m' . $memberId . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    $dest = $uploadDir . DIRECTORY_SEPARATOR . $name;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['ok' => false, 'error' => 'Could not save payment slip.', 'path' => null];
    }

    return ['ok' => true, 'error' => null, 'path' => 'uploads/activations/' . $name];
}

/** Public URL path for a stored slip (from user/ or admin/). */
function activation_slip_url(?string $path): ?string
{
    if ($path === null || $path === '') {
        return null;
    }
    $path = str_replace('\\', '/', $path);
    if (str_starts_with($path, 'uploads/')) {
        return '../' . $path;
    }
    return $path;
}

/** @return array|null pending request for member */
function activation_pending_request(PDO $pdo, int $memberId): ?array
{
    activation_ensure_requests_table($pdo);
    $stmt = $pdo->prepare("
        SELECT r.*, p.name AS package_name, fp.name AS from_package_name
        FROM activation_requests r
        LEFT JOIN packages p ON p.id = r.package_id
        LEFT JOIN packages fp ON fp.id = r.from_package_id
        WHERE r.member_id = ? AND r.status = 'pending'
        ORDER BY r.id DESC
        LIMIT 1
    ");
    $stmt->execute([$memberId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Shared payment validation for activation / upgrade submit.
 * @return array{ok:bool,error:?string,payment_method:string,utr:string,slip:?string}
 */
function activation_validate_payment(string $paymentMethod, string $utr, ?string $slipPath): array
{
    if (activation_sniper_amount_mode()) {
        require_once __DIR__ . '/wallet_topup.php';
        if (!wallet_topup_deposit_ready()) {
            return ['ok' => false, 'error' => 'USDT deposit address is not set. Please contact support.', 'payment_method' => $paymentMethod, 'utr' => $utr, 'slip' => null];
        }
        $paymentMethod = wallet_topup_deposit_mode_label();
        $network = wallet_topup_deposit_network();
        $utr = wd_normalize_tx_hash($utr);
        $hashError = wd_tx_hash_error($network, $utr);
        if ($hashError !== '') {
            return ['ok' => false, 'error' => $hashError, 'payment_method' => $paymentMethod, 'utr' => $utr, 'slip' => null];
        }
        if ($slipPath === null || $slipPath === '') {
            return ['ok' => false, 'error' => 'Please upload your USDT payment screenshot.', 'payment_method' => $paymentMethod, 'utr' => $utr, 'slip' => null];
        }
        return ['ok' => true, 'error' => null, 'payment_method' => $paymentMethod, 'utr' => $utr, 'slip' => $slipPath];
    }

    $allowed = ['Bank Transfer', 'UPI', 'Cash', 'Other'];
    if (!in_array($paymentMethod, $allowed, true)) {
        $paymentMethod = 'Bank Transfer';
    }

    $isCash = ($paymentMethod === 'Cash');
    $utr = trim($utr);
    if ($isCash) {
        $utr = $utr !== '' ? $utr : 'CASH';
        $slipPath = null;
    } else {
        if (strlen($utr) < 4) {
            return ['ok' => false, 'error' => 'Enter a valid USDT transaction hash.', 'payment_method' => $paymentMethod, 'utr' => $utr, 'slip' => null];
        }
        if ($slipPath === null || $slipPath === '') {
            return ['ok' => false, 'error' => 'Please upload your payment slip.', 'payment_method' => $paymentMethod, 'utr' => $utr, 'slip' => null];
        }
    }

    return ['ok' => true, 'error' => null, 'payment_method' => $paymentMethod, 'utr' => $utr, 'slip' => $slipPath];
}

/**
 * Submit paid activation request (awaiting admin approval).
 * @return array{ok:bool,error:?string,request_id:?int}
 */
function activation_submit_request(
    PDO $pdo,
    array $user,
    int $packageId,
    string $paymentMethod,
    string $utr,
    string $note = '',
    ?string $slipPath = null
): array {
    if (!feature_enabled('feature_utr_activation_enabled')) {
        return ['ok' => false, 'error' => 'USDT payment activation is disabled for this client.', 'request_id' => null];
    }
    if (!activation_allows_invest()) {
        return ['ok' => false, 'error' => 'Investment activation is disabled for this client.', 'request_id' => null];
    }
    activation_ensure_requests_table($pdo);

    if (!empty($user['package_id'])) {
        return ['ok' => false, 'error' => 'Your account is already activated. Use plan upgrade instead.', 'request_id' => null];
    }
    if (($user['status'] ?? '') === 'blocked') {
        return ['ok' => false, 'error' => 'Your account is blocked.', 'request_id' => null];
    }

    $uid = (int) $user['id'];
    if (activation_pending_request($pdo, $uid)) {
        return ['ok' => false, 'error' => 'You already have a pending activation request.', 'request_id' => null];
    }

    $stmt = $pdo->prepare("SELECT * FROM packages WHERE id = ? AND status = 'active' LIMIT 1");
    $stmt->execute([$packageId]);
    $pkg = $stmt->fetch();
    if (!$pkg) {
        return ['ok' => false, 'error' => 'Selected package is not available.', 'request_id' => null];
    }

    $pay = activation_validate_payment($paymentMethod, $utr, $slipPath);
    if (!$pay['ok']) {
        return ['ok' => false, 'error' => $pay['error'], 'request_id' => null];
    }
    if (($pay['payment_method'] ?? '') !== 'Cash') {
        $uniq = payment_utr_assert_unique($pdo, (string) $pay['utr']);
        if (!$uniq['ok']) {
            return ['ok' => false, 'error' => $uniq['error'], 'request_id' => null];
        }
    }

    $pdo->prepare('
        INSERT INTO activation_requests
            (member_id, package_id, from_package_id, request_type, amount, payment_method, utr_reference, payment_slip, note, status)
        VALUES (?,?,?,?,?,?,?,?,?,?)
    ')->execute([
        $uid,
        $packageId,
        null,
        'activation',
        (float) $pkg['amount'],
        $pay['payment_method'],
        $pay['utr'],
        $pay['slip'],
        $note !== '' ? $note : null,
        'pending',
    ]);

    return ['ok' => true, 'error' => null, 'request_id' => (int) $pdo->lastInsertId()];
}

/**
 * Submit package upgrade request — payable amount is difference only.
 * @return array{ok:bool,error:?string,request_id:?int}
 */
function activation_submit_upgrade_request(
    PDO $pdo,
    array $user,
    int $packageId,
    string $paymentMethod,
    string $utr,
    string $note = '',
    ?string $slipPath = null
): array {
    if (!feature_enabled('feature_utr_activation_enabled')) {
        return ['ok' => false, 'error' => 'USDT payment activation is disabled for this client.', 'request_id' => null];
    }
    if (!activation_allows_invest()) {
        return ['ok' => false, 'error' => 'Investment upgrade is disabled for this client.', 'request_id' => null];
    }
    activation_ensure_requests_table($pdo);

    if (empty($user['package_id'])) {
        return ['ok' => false, 'error' => 'Activate your account first before upgrading.', 'request_id' => null];
    }
    if (($user['status'] ?? '') === 'blocked') {
        return ['ok' => false, 'error' => 'Your account is blocked.', 'request_id' => null];
    }

    $uid = (int) $user['id'];
    if (activation_pending_request($pdo, $uid)) {
        return ['ok' => false, 'error' => 'You already have a pending request.', 'request_id' => null];
    }

    $fromPkg = activation_member_package($pdo, $user);
    if (!$fromPkg) {
        return ['ok' => false, 'error' => 'Current package not found.', 'request_id' => null];
    }

    $stmt = $pdo->prepare("SELECT * FROM packages WHERE id = ? AND status = 'active' LIMIT 1");
    $stmt->execute([$packageId]);
    $toPkg = $stmt->fetch();
    if (!$toPkg) {
        return ['ok' => false, 'error' => 'Selected package is not available.', 'request_id' => null];
    }

    if ((int) $toPkg['id'] === (int) $fromPkg['id']) {
        return ['ok' => false, 'error' => 'You are already on this package.', 'request_id' => null];
    }

    $diff = activation_diff_amount($fromPkg, $toPkg);
    if ($diff <= 0) {
        return ['ok' => false, 'error' => 'You can only upgrade to a higher package.', 'request_id' => null];
    }

    $pay = activation_validate_payment($paymentMethod, $utr, $slipPath);
    if (!$pay['ok']) {
        return ['ok' => false, 'error' => $pay['error'], 'request_id' => null];
    }
    if (($pay['payment_method'] ?? '') !== 'Cash') {
        $uniq = payment_utr_assert_unique($pdo, (string) $pay['utr']);
        if (!$uniq['ok']) {
            return ['ok' => false, 'error' => $uniq['error'], 'request_id' => null];
        }
    }

    $pdo->prepare('
        INSERT INTO activation_requests
            (member_id, package_id, from_package_id, request_type, amount, payment_method, utr_reference, payment_slip, note, status)
        VALUES (?,?,?,?,?,?,?,?,?,?)
    ')->execute([
        $uid,
        (int) $toPkg['id'],
        (int) $fromPkg['id'],
        'upgrade',
        $diff,
        $pay['payment_method'],
        $pay['utr'],
        $pay['slip'],
        $note !== '' ? $note : null,
        'pending',
    ]);

    return ['ok' => true, 'error' => null, 'request_id' => (int) $pdo->lastInsertId()];
}

/**
 * Apply package upgrade (difference BV / referral / level).
 * @return array{ok:bool,error:?string,package:?array,diff:float}
 */
function activation_apply_upgrade(PDO $pdo, array $user, int $newPackageId, ?int $requestId = null): array
{
    if (!activation_allows_invest() && !feature_enabled('feature_tpin_enabled')) {
        return ['ok' => false, 'error' => 'Investment upgrade is disabled for this client.', 'package' => null, 'diff' => 0.0];
    }
    if (empty($user['package_id'])) {
        return ['ok' => false, 'error' => 'Member is not activated yet.', 'package' => null, 'diff' => 0.0];
    }
    if (($user['status'] ?? '') === 'blocked') {
        return ['ok' => false, 'error' => 'Member account is blocked.', 'package' => null, 'diff' => 0.0];
    }

    $fromPkg = activation_member_package($pdo, $user);
    if (!$fromPkg) {
        return ['ok' => false, 'error' => 'Current package not found.', 'package' => null, 'diff' => 0.0];
    }

    $stmt = $pdo->prepare("SELECT * FROM packages WHERE id = ? AND status = 'active' LIMIT 1");
    $stmt->execute([$newPackageId]);
    $toPkg = $stmt->fetch();
    if (!$toPkg) {
        return ['ok' => false, 'error' => 'Selected package is not available.', 'package' => null, 'diff' => 0.0];
    }

    $diff = activation_diff_amount($fromPkg, $toPkg);
    if ($diff <= 0) {
        return ['ok' => false, 'error' => 'Target package is not higher than the current plan.', 'package' => null, 'diff' => 0.0];
    }

    $uid = (int) $user['id'];
    $memberCode = (string) ($user['member_id'] ?? '');
    closing_ensure_tables($pdo);
    income_lapse_ensure_table($pdo);

    if (function_exists('sniper_plan_enabled') && sniper_plan_enabled()) {
        if (!sniper_plan_joining_ok((float) $toPkg['amount'])) {
            return [
                'ok' => false,
                'error' => 'Target package must be a multiple of ' . sniper_plan_int('sniper_joining_multiple', 100) . ' USDT.',
                'package' => null,
                'diff' => 0.0,
            ];
        }
    }

    try {
        $pdo->beginTransaction();
        $upd = $pdo->prepare('UPDATE members SET package_id = ?, status = \'active\' WHERE id = ? AND package_id = ?');
        $upd->execute([$newPackageId, $uid, (int) $fromPkg['id']]);
        if ($upd->rowCount() < 1) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Package changed meanwhile. Refresh and try again.', 'package' => null, 'diff' => 0.0];
        }

        if (function_exists('sniper_plan_enabled') && sniper_plan_enabled()) {
            sniper_plan_ensure_schema($pdo);
            $plan = sniper_plan_load($pdo, $uid);
            if ($plan) {
                $newPrincipal = round((float) $toPkg['amount'], 2);
                $pdo->prepare('UPDATE sniper_member_plan SET principal_amount = ? WHERE member_id = ?')
                    ->execute([$newPrincipal, $uid]);
            }
            if (!empty($user['sponsor_id'])) {
                sniper_plan_schedule_sponsor($pdo, (int) $user['sponsor_id'], $uid, $diff, date('Y-m-d'));
                sniper_plan_refresh_member_state($pdo, (int) $user['sponsor_id']);
                sniper_plan_try_award_salary($pdo, (int) $user['sponsor_id']);
            }
            sniper_plan_refresh_member_state($pdo, $uid);
        } else {
            if (!empty($user['sponsor_id'])) {
                activation_pay_referral($pdo, (int) $user['sponsor_id'], $uid, $memberCode, $diff);
            }
            $eventKey = $requestId ? ('upgrade:' . $requestId) : ('upgrade:' . $uid . ':' . $newPackageId);
            closing_on_upgrade($pdo, $user, $fromPkg, $toPkg, $eventKey);
        }

        $pdo->commit();
        return ['ok' => true, 'error' => null, 'package' => $toPkg, 'diff' => $diff];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Upgrade failed. Please try again.', 'package' => null, 'diff' => 0.0];
    }
}

/**
 * Admin approves pending activation / upgrade request.
 * @return array{ok:bool,message:string}
 */
function activation_approve_request(PDO $pdo, int $requestId, ?int $adminId = null, string $adminNote = ''): array
{
    activation_ensure_requests_table($pdo);
    $stmt = $pdo->prepare("SELECT * FROM activation_requests WHERE id = ? AND status = 'pending' LIMIT 1");
    $stmt->execute([$requestId]);
    $req = $stmt->fetch();
    if (!$req) {
        return ['ok' => false, 'message' => 'Request not found or already processed.'];
    }

    $mStmt = $pdo->prepare('SELECT * FROM members WHERE id = ? LIMIT 1');
    $mStmt->execute([(int) $req['member_id']]);
    $member = $mStmt->fetch();
    if (!$member) {
        return ['ok' => false, 'message' => 'Member not found.'];
    }

    $payMethod = (string) ($req['payment_method'] ?? '');
    $utr = trim((string) ($req['utr_reference'] ?? ''));
    if ($payMethod !== 'Cash' && $utr !== '' && strtoupper($utr) !== 'CASH') {
        $uniq = payment_utr_assert_unique($pdo, $utr, [
            'exclude_source' => 'activation',
            'exclude_id' => $requestId,
        ]);
        if (!$uniq['ok']) {
            return ['ok' => false, 'message' => $uniq['error'] ?: 'Duplicate transaction hash. Reject this request.'];
        }
    }

    $type = (string) ($req['request_type'] ?? 'activation');
    if ($type === 'reinvest') {
        if (empty($member['package_id'])) {
            return ['ok' => false, 'message' => 'Member is not activated; cannot approve additional invest.'];
        }
        $addAmt = round((float) ($req['amount'] ?? 0), 2);
        $add = sniper_plan_add_invest($pdo, $member, $addAmt);
        if (!$add['ok']) {
            return ['ok' => false, 'message' => $add['error'] ?? 'Additional invest failed.'];
        }
        $pdo->prepare("
            UPDATE activation_requests
            SET status = 'approved', admin_note = ?, processed_by = ?, processed_at = NOW()
            WHERE id = ? AND status = 'pending'
        ")->execute([$adminNote !== '' ? $adminNote : null, $adminId, $requestId]);
        return [
            'ok' => true,
            'message' => 'Additional invest approved. Added ' . currency($addAmt)
                . '. New principal ' . currency((float) $add['principal']) . '.',
        ];
    }
    if ($type === 'upgrade') {
        if (activation_sniper_amount_mode()) {
            return ['ok' => false, 'message' => 'Package upgrade is disabled. Use additional Invest instead.'];
        }
        if (empty($member['package_id'])) {
            return ['ok' => false, 'message' => 'Member is not activated; cannot approve upgrade.'];
        }
        $result = activation_apply_upgrade($pdo, $member, (int) $req['package_id'], $requestId);
        if (!$result['ok']) {
            return ['ok' => false, 'message' => $result['error'] ?? 'Upgrade failed.'];
        }

        $pdo->prepare("
            UPDATE activation_requests
            SET status = 'approved', admin_note = ?, processed_by = ?, processed_at = NOW()
            WHERE id = ? AND status = 'pending'
        ")->execute([$adminNote !== '' ? $adminNote : null, $adminId, $requestId]);

        $diff = currency((float) ($result['diff'] ?? $req['amount']));
        $pkgName = (string) ($result['package']['name'] ?? 'package');
        return ['ok' => true, 'message' => "Upgrade approved to {$pkgName}. Difference credited: {$diff}."];
    }

    if (!empty($member['package_id'])) {
        $pdo->prepare("
            UPDATE activation_requests
            SET status = 'approved', admin_note = ?, processed_by = ?, processed_at = NOW()
            WHERE id = ? AND status = 'pending'
        ")->execute([
            $adminNote !== '' ? $adminNote : 'Member already had a package; request closed.',
            $adminId,
            $requestId,
        ]);
        return ['ok' => true, 'message' => 'Member was already activated. Request marked approved.'];
    }

    $result = activation_apply($pdo, $member, (int) $req['package_id']);
    if (!$result['ok']) {
        return ['ok' => false, 'message' => $result['error'] ?? 'Activation failed.'];
    }

    $pdo->prepare("
        UPDATE activation_requests
        SET status = 'approved', admin_note = ?, processed_by = ?, processed_at = NOW()
        WHERE id = ? AND status = 'pending'
    ")->execute([$adminNote !== '' ? $adminNote : null, $adminId, $requestId]);

    return ['ok' => true, 'message' => 'Activation approved and package assigned.'];
}

/**
 * Admin rejects pending activation request.
 * @return array{ok:bool,message:string}
 */
function activation_reject_request(PDO $pdo, int $requestId, ?int $adminId = null, string $adminNote = ''): array
{
    activation_ensure_requests_table($pdo);
    $upd = $pdo->prepare("
        UPDATE activation_requests
        SET status = 'rejected', admin_note = ?, processed_by = ?, processed_at = NOW()
        WHERE id = ? AND status = 'pending'
    ");
    $upd->execute([$adminNote !== '' ? $adminNote : 'Rejected by admin', $adminId, $requestId]);
    if ($upd->rowCount() < 1) {
        return ['ok' => false, 'message' => 'Request not found or already processed.'];
    }
    return ['ok' => true, 'message' => 'Request rejected.'];
}

function activation_pending_count(PDO $pdo): int
{
    try {
        activation_ensure_requests_table($pdo);
        return (int) $pdo->query("SELECT COUNT(*) FROM activation_requests WHERE status = 'pending'")->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}
