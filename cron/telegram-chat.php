<?php
/**
 * Pull Telegram replies for website chat.
 * CLI: php cron/telegram-chat.php
 * HTTP: /cron/telegram-chat.php?token=YOUR_TOKEN
 */

if (PHP_SAPI === 'cli' && empty($_SERVER['HTTP_HOST'])) {
    $_SERVER['HTTP_HOST'] = 'localhost';
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/telegram_chat.php';

if (!headers_sent()) {
    header('Content-Type: text/plain; charset=utf-8');
}

$isCli = PHP_SAPI === 'cli';
$tokenOk = $isCli;
if (!$isCli) {
    $expected = setting('closing_auto_cron_token', '');
    if ($expected === '') {
        $expected = setting('sniper_cron_token', '');
    }
    $given = (string) ($_GET['token'] ?? $_POST['token'] ?? '');
    if ($expected !== '' && hash_equals($expected, $given)) {
        $tokenOk = true;
    }
}
if (!$tokenOk) {
    http_response_code(403);
    echo "Forbidden\n";
    exit;
}

$pull = telegram_chat_pull_updates($pdo);
echo ($pull['ok'] ? 'OK' : 'ERR') . ' updates=' . (int) $pull['count'] . ($pull['error'] !== '' ? ' ' . $pull['error'] : '') . "\n";
