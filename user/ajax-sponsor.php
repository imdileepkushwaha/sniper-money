<?php
/**
 * AJAX: sponsor lookup and captcha image for registration
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/registration.php';

$action = $_GET['action'] ?? 'sponsor';

if ($action === 'captcha') {
    reg_captcha_output_image();
}

header('Content-Type: application/json; charset=utf-8');

$now = time();
$hits = array_values(array_filter((array) ($_SESSION['sponsor_lookup_hits'] ?? []), static fn ($t) => (int) $t > $now - 600));
if (count($hits) >= 20) {
    echo json_encode(['ok' => false, 'error' => 'Too many lookups. Please wait a few minutes.']);
    exit;
}
$hits[] = $now;
$_SESSION['sponsor_lookup_hits'] = $hits;

$code = trim($_GET['id'] ?? $_POST['id'] ?? '');
$sponsor = reg_lookup_sponsor($pdo, $code);

if (!$sponsor) {
    echo json_encode(['ok' => false, 'error' => 'Sponsor not found']);
    exit;
}

if (($sponsor['status'] ?? '') !== 'active') {
    echo json_encode(['ok' => false, 'error' => 'Sponsor account is not active']);
    exit;
}

echo json_encode([
    'ok' => true,
    'member_id' => $sponsor['member_id'],
    'full_name' => $sponsor['full_name'],
]);
