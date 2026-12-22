<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/telegram_chat.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

telegram_chat_ensure_schema($pdo);

$action = (string) ($_GET['action'] ?? $_POST['action'] ?? 'bootstrap');

if (!telegram_chat_ready()) {
    echo json_encode(['ok' => true, 'enabled' => false]);
    exit;
}

if ($action === 'bootstrap') {
    telegram_chat_pull_updates($pdo);
    $page = substr((string) ($_GET['page'] ?? ''), 0, 255);
    $thread = telegram_chat_thread($pdo, $page);
    echo json_encode([
        'ok' => true,
        'enabled' => true,
        'csrf' => csrf_token(),
        'title' => setting('company_name', 'Support'),
        'messages' => telegram_chat_messages($pdo, (int) $thread['id']),
    ]);
    exit;
}

if ($action === 'poll') {
    telegram_chat_pull_updates($pdo);
    $thread = telegram_chat_thread($pdo);
    $after = (int) ($_GET['after'] ?? 0);
    echo json_encode([
        'ok' => true,
        'enabled' => true,
        'messages' => telegram_chat_messages($pdo, (int) $thread['id'], $after),
    ]);
    exit;
}

if ($action === 'send') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify()) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Session expired. Reload the page and try again.']);
        exit;
    }
    $result = telegram_chat_visitor_send(
        $pdo,
        (string) ($_POST['message'] ?? ''),
        substr((string) ($_POST['page'] ?? ''), 0, 255)
    );
    echo json_encode($result);
    exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'error' => 'Unknown action.']);
