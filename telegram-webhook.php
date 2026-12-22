<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/telegram_chat.php';

header('Content-Type: text/plain; charset=utf-8');

telegram_chat_ensure_schema($pdo);

$secret = setting('telegram_webhook_secret', '');
$given = (string) ($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '');
if ($secret === '' || $given === '' || !hash_equals($secret, $given)) {
    http_response_code(403);
    echo 'Forbidden';
    exit;
}

$raw = file_get_contents('php://input');
$update = json_decode(is_string($raw) ? $raw : '', true);
if (is_array($update)) {
    telegram_chat_handle_update($pdo, $update);
}

echo 'OK';
