<?php
/**
 * Public member registration helpers
 */

function ensure_member_registration_columns(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $cols = [
        'name_title' => "VARCHAR(20) NULL AFTER full_name",
        'gender' => "VARCHAR(20) NULL AFTER name_title",
        'date_of_birth' => "DATE NULL AFTER gender",
        'country_id' => "INT NULL AFTER phone",
    ];
    foreach ($cols as $name => $def) {
        try {
            $check = $pdo->query("SHOW COLUMNS FROM members LIKE " . $pdo->quote($name));
            if ($check && !$check->fetch()) {
                $pdo->exec("ALTER TABLE members ADD COLUMN {$name} {$def}");
            }
        } catch (Throwable $e) {
            // ignore
        }
    }
    try {
        $idx = $pdo->query("SHOW INDEX FROM members WHERE Key_name = 'idx_members_country'")->fetch();
        if (!$idx) {
            $pdo->exec('ALTER TABLE members ADD KEY idx_members_country (country_id)');
        }
    } catch (Throwable $e) {
        // ignore
    }
    $done = true;
}

/** @return list<array{id:int,name:string,code:?string}> */
function reg_active_countries(PDO $pdo): array
{
    try {
        return $pdo->query("
            SELECT id, name, code
            FROM countries
            WHERE status = 'active'
            ORDER BY name ASC
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function reg_country_exists(PDO $pdo, int $countryId): bool
{
    if ($countryId <= 0) {
        return false;
    }
    try {
        $stmt = $pdo->prepare("SELECT id FROM countries WHERE id = ? AND status = 'active' LIMIT 1");
        $stmt->execute([$countryId]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function reg_find_binary_placement(PDO $pdo, int $startId, string $position): ?int
{
    $position = strtolower(trim($position));
    if ($startId < 1 || !in_array($position, ['left', 'right'], true)) {
        return null;
    }

    $parentId = $startId;
    $seen = [];
    $stmt = $pdo->prepare('SELECT id FROM members WHERE placement_id = ? AND position = ? LIMIT 1');
    while ($parentId > 0 && !isset($seen[$parentId])) {
        $seen[$parentId] = true;
        $stmt->execute([$parentId, $position]);
        $child = $stmt->fetch();
        if (!$child) {
            return $parentId;
        }
        $parentId = (int) $child['id'];
    }
    return null;
}

function reg_update_upline_counts(PDO $pdo, int $placementId, string $position): void
{
    $current = $placementId;
    $side = strtolower(trim($position));
    $seen = [];

    while ($current > 0 && !isset($seen[$current])) {
        $seen[$current] = true;
        $col = $side === 'left' ? 'left_count' : 'right_count';
        $pdo->prepare("UPDATE members SET {$col} = {$col} + 1 WHERE id = ?")->execute([$current]);

        $stmt = $pdo->prepare('SELECT placement_id, position FROM members WHERE id = ?');
        $stmt->execute([$current]);
        $row = $stmt->fetch();
        if (!$row || !$row['placement_id']) {
            break;
        }
        $current = (int) $row['placement_id'];
        $side = strtolower(trim((string) ($row['position'] ?? $side))) ?: $side;
    }
}

/** Digits-only mobile key; uses last 10 digits when long enough (e.g. +91…). */
function reg_phone_key(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if (strlen($digits) >= 10) {
        return substr($digits, -10);
    }
    return $digits;
}

/** True when another member already uses this email (case-insensitive). */
function reg_email_exists(PDO $pdo, string $email, ?int $excludeMemberId = null): bool
{
    $email = strtolower(trim($email));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $sql = 'SELECT id FROM members WHERE LOWER(TRIM(email)) = ?';
    $params = [$email];
    if ($excludeMemberId !== null && $excludeMemberId > 0) {
        $sql .= ' AND id != ?';
        $params[] = $excludeMemberId;
    }
    $sql .= ' LIMIT 1';
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

/** True when another member already uses this mobile (digit-normalized). */
function reg_phone_exists(PDO $pdo, string $phone, ?int $excludeMemberId = null): bool
{
    $phoneKey = reg_phone_key($phone);
    if (strlen($phoneKey) < 8) {
        return false;
    }
    $sql = "SELECT id, phone FROM members WHERE phone IS NOT NULL AND phone != ''";
    $params = [];
    if ($excludeMemberId !== null && $excludeMemberId > 0) {
        $sql .= ' AND id != ?';
        $params[] = $excludeMemberId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    foreach ($stmt->fetchAll() as $row) {
        $ex = reg_phone_key((string) ($row['phone'] ?? ''));
        if ($ex !== '' && $ex === $phoneKey) {
            return true;
        }
    }
    return false;
}

function reg_lookup_sponsor(PDO $pdo, string $code): ?array
{
    $code = trim($code);
    if ($code === '') {
        return null;
    }
    $stmt = $pdo->prepare("
        SELECT id, member_id, full_name, username, status, package_id
        FROM members
        WHERE member_id = ? OR username = ?
        LIMIT 1
    ");
    $stmt->execute([$code, $code]);
    $row = $stmt->fetch();
    if (!$row || ($row['status'] ?? '') === 'blocked') {
        return null;
    }
    return $row;
}

/** True when member can act as sponsor (activated with package, not blocked). */
function reg_sponsor_is_active(array $sponsor): bool
{
    if (($sponsor['status'] ?? '') === 'blocked') {
        return false;
    }
    return !empty($sponsor['package_id']);
}

function reg_unique_username(PDO $pdo, string $fullName): string
{
    $base = strtolower(preg_replace('/[^a-z0-9]/i', '', trim($fullName)));
    if (strlen($base) < 3) {
        $base = 'member';
    }
    $base = substr($base, 0, 20);
    $candidate = $base;
    $n = 0;
    $check = $pdo->prepare('SELECT id FROM members WHERE username = ? LIMIT 1');
    while (true) {
        $check->execute([$candidate]);
        if (!$check->fetch()) {
            return $candidate;
        }
        $n++;
        $candidate = $base . $n;
        if ($n > 500) {
            return $base . bin2hex(random_bytes(2));
        }
    }
}

/** Normalize DOB field for repopulating registration form (keeps leading zeros for month/day). */
function reg_form_dob_value(?string $raw, string $part): string
{
    $raw = trim((string) $raw);
    if ($raw === '') {
        return '';
    }
    if ($part === 'y') {
        $y = (int) $raw;
        return $y > 0 ? (string) $y : '';
    }
    $max = $part === 'm' ? 12 : 31;
    $n = (int) $raw;
    if ($n >= 1 && $n <= $max) {
        return sprintf('%02d', $n);
    }
    return $raw;
}

function reg_dob_option_selected(string $saved, string $optionValue, string $part): bool
{
    if ($saved === '' || $optionValue === '') {
        return false;
    }
    if ($part === 'y') {
        return (string) (int) $saved === (string) (int) $optionValue;
    }
    return reg_form_dob_value($saved, $part) === reg_form_dob_value($optionValue, $part);
}

function reg_unique_member_id(PDO $pdo): string
{
    for ($i = 0; $i < 30; $i++) {
        $code = generate_member_id($pdo);
        if ($i > 0) {
            $prefix = member_id_prefix();
            $pad = member_id_pad();
            $code = $prefix . str_pad((string) random_int(1, (int) str_repeat('9', $pad)), $pad, '0', STR_PAD_LEFT);
        }
        $stmt = $pdo->prepare('SELECT id FROM members WHERE member_id = ? LIMIT 1');
        $stmt->execute([$code]);
        if (!$stmt->fetch()) {
            return $code;
        }
    }
    return member_id_prefix() . strtoupper(bin2hex(random_bytes(3)));
}

function reg_captcha_generate(): string
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $code = '';
    for ($i = 0; $i < 6; $i++) {
        $code .= $chars[random_int(0, strlen($chars) - 1)];
    }
    $_SESSION['reg_captcha'] = $code;
    return $code;
}

function reg_captcha_code(): string
{
    if (empty($_SESSION['reg_captcha'])) {
        return reg_captcha_generate();
    }
    return (string) $_SESSION['reg_captcha'];
}

function reg_captcha_valid(string $input): bool
{
    $expected = (string) ($_SESSION['reg_captcha'] ?? '');
    return $expected !== '' && strcasecmp(trim($input), $expected) === 0;
}

/** Draw the registration code as an image so the answer is not returned as text. */
function reg_captcha_output_image(): void
{
    $code = reg_captcha_generate();
    if (!function_exists('imagecreatetruecolor')) {
        http_response_code(500);
        exit;
    }
    $img = imagecreatetruecolor(160, 48);
    $bg = imagecolorallocate($img, 15, 23, 42);
    $fg = imagecolorallocate($img, 248, 250, 252);
    $noise = imagecolorallocate($img, 71, 85, 105);
    imagefilledrectangle($img, 0, 0, 159, 47, $bg);
    for ($i = 0; $i < 40; $i++) {
        imagesetpixel($img, random_int(0, 159), random_int(0, 47), $noise);
    }
    imagestring($img, 5, 28, 16, $code, $fg);
    header('Content-Type: image/png');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('X-Content-Type-Options: nosniff');
    imagepng($img);
    imagedestroy($img);
    exit;
}
