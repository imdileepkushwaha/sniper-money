<?php
/**
 * Telegram bot bridge for website chat.
 * Token stays on the server. Visitor messages go to the admin chat,
 * and admin replies come back into the website widget.
 */

function telegram_chat_defaults(): array
{
    return [
        'telegram_chat_enabled' => '0',
        'telegram_bot_token' => '',
        'telegram_bot_username' => '',
        'telegram_admin_chat_id' => '',
        'telegram_welcome_message' => 'Hi, welcome. How can we help you?',
        'telegram_auto_reply' => 'Thanks, we received your message. Support will reply here.',
        'telegram_webhook_secret' => '',
        'telegram_update_offset' => '0',
        'telegram_webhook_on' => '0',
    ];
}

function telegram_chat_save_setting(PDO $pdo, string $key, string $value): void
{
    $stmt = $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    $stmt->execute([$key, $value]);
    clear_setting_cache($key);
}

function telegram_chat_ensure_defaults(PDO $pdo): void
{
    foreach (telegram_chat_defaults() as $key => $value) {
        $stmt = $pdo->prepare('SELECT setting_key FROM settings WHERE setting_key = ? LIMIT 1');
        $stmt->execute([$key]);
        if (!$stmt->fetchColumn()) {
            telegram_chat_save_setting($pdo, $key, $value);
        }
    }
    if (setting('telegram_webhook_secret', '') === '') {
        telegram_chat_save_setting($pdo, 'telegram_webhook_secret', bin2hex(random_bytes(16)));
    }
}

function telegram_chat_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    telegram_chat_ensure_defaults($pdo);
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS telegram_chat_threads (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            public_token CHAR(64) NOT NULL,
            member_id INT NULL,
            visitor_name VARCHAR(120) NOT NULL DEFAULT '',
            page_url VARCHAR(255) NOT NULL DEFAULT '',
            status VARCHAR(20) NOT NULL DEFAULT 'open',
            auto_replied TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_tg_thread_token (public_token),
            KEY idx_tg_thread_member (member_id),
            KEY idx_tg_thread_updated (updated_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS telegram_chat_messages (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            thread_id INT UNSIGNED NOT NULL,
            sender VARCHAR(16) NOT NULL,
            body TEXT NOT NULL,
            telegram_message_id BIGINT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_tg_msg_thread (thread_id, id),
            KEY idx_tg_msg_telegram (telegram_message_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function telegram_chat_token(): string
{
    return trim(setting('telegram_bot_token', ''));
}

function telegram_chat_admin_id(): string
{
    return trim(setting('telegram_admin_chat_id', ''));
}

function telegram_chat_ready(): bool
{
    return setting('telegram_chat_enabled', '0') === '1'
        && telegram_chat_token() !== ''
        && telegram_chat_admin_id() !== '';
}

function telegram_chat_mask_token(string $token): string
{
    $token = trim($token);
    if ($token === '') {
        return '';
    }
    $len = strlen($token);
    if ($len <= 8) {
        return str_repeat('•', $len);
    }
    return str_repeat('•', $len - 4) . substr($token, -4);
}

function telegram_chat_public_url(string $file): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    $scheme = $https ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $dir = str_replace('\\', '/', dirname($script));
    $leaf = basename($dir);
    if (in_array($leaf, ['admin', 'user', 'cron', 'superadmin', 'franchise', 'member'], true)) {
        $dir = str_replace('\\', '/', dirname($dir));
    }
    if ($dir === '/' || $dir === '\\' || $dir === '.' || $dir === '') {
        $dir = '';
    }
    return $scheme . '://' . $host . rtrim($dir, '/') . '/' . ltrim($file, '/');
}

function telegram_chat_api(string $method, array $params = []): array
{
    $token = telegram_chat_token();
    if ($token === '') {
        return ['ok' => false, 'error' => 'Bot token is missing.', 'result' => null];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'cURL is not available on this server.', 'result' => null];
    }
    $url = 'https://api.telegram.org/bot' . $token . '/' . $method;
    $ch = curl_init($url);
    if ($ch === false) {
        return ['ok' => false, 'error' => 'Could not start Telegram request.', 'result' => null];
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($params, JSON_UNESCAPED_UNICODE),
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $body = curl_exec($ch);
    $errno = curl_errno($ch);
    $err = curl_error($ch);
    curl_close($ch);
    if ($errno || !is_string($body)) {
        return ['ok' => false, 'error' => $err !== '' ? $err : 'Telegram request failed.', 'result' => null];
    }
    $json = json_decode($body, true);
    if (!is_array($json) || empty($json['ok'])) {
        $desc = is_array($json) ? (string) ($json['description'] ?? 'Telegram rejected the request.') : 'Telegram returned an invalid response.';
        return ['ok' => false, 'error' => $desc, 'result' => null];
    }
    return ['ok' => true, 'error' => '', 'result' => $json['result'] ?? null];
}

function telegram_chat_refresh_bot(): array
{
    $me = telegram_chat_api('getMe');
    if (!$me['ok'] || !is_array($me['result'])) {
        return ['ok' => false, 'error' => $me['error'] ?: 'Could not reach the bot.'];
    }
    $username = trim((string) ($me['result']['username'] ?? ''));
    if ($username !== '') {
        global $pdo;
        telegram_chat_save_setting($pdo, 'telegram_bot_username', $username);
    }
    return ['ok' => true, 'error' => '', 'username' => $username, 'name' => (string) ($me['result']['first_name'] ?? '')];
}

function telegram_chat_send_admin(string $text, ?int $replyTo = null): array
{
    $chatId = telegram_chat_admin_id();
    if ($chatId === '') {
        return ['ok' => false, 'error' => 'Admin chat ID is missing.', 'message_id' => 0];
    }
    $params = [
        'chat_id' => $chatId,
        'text' => $text,
        'disable_web_page_preview' => true,
    ];
    if ($replyTo && $replyTo > 0) {
        $params['reply_to_message_id'] = $replyTo;
    }
    $sent = telegram_chat_api('sendMessage', $params);
    $messageId = 0;
    if ($sent['ok'] && is_array($sent['result'])) {
        $messageId = (int) ($sent['result']['message_id'] ?? 0);
    }
    return ['ok' => $sent['ok'], 'error' => $sent['error'], 'message_id' => $messageId];
}

function telegram_chat_clean_text(string $text, int $max = 1000): string
{
    $text = trim(preg_replace("/[ \t]+/", ' ', str_replace(["\r\n", "\r"], "\n", $text)) ?? '');
    $text = strip_tags($text);
    if (function_exists('mb_substr')) {
        return mb_substr($text, 0, $max);
    }
    return substr($text, 0, $max);
}

function telegram_chat_add_message(PDO $pdo, int $threadId, string $sender, string $body, ?int $telegramMessageId = null): int
{
    $pdo->prepare('INSERT INTO telegram_chat_messages (thread_id, sender, body, telegram_message_id, created_at) VALUES (?, ?, ?, ?, ?)')
        ->execute([$threadId, $sender, $body, $telegramMessageId, date('Y-m-d H:i:s')]);
    $pdo->prepare('UPDATE telegram_chat_threads SET updated_at = ? WHERE id = ?')
        ->execute([date('Y-m-d H:i:s'), $threadId]);
    return (int) $pdo->lastInsertId();
}

function telegram_chat_messages(PDO $pdo, int $threadId, int $afterId = 0): array
{
    $stmt = $pdo->prepare('SELECT id, sender, body, created_at FROM telegram_chat_messages WHERE thread_id = ? AND id > ? ORDER BY id ASC LIMIT 200');
    $stmt->execute([$threadId, $afterId]);
    $rows = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $rows[] = [
            'id' => (int) $row['id'],
            'sender' => (string) $row['sender'],
            'body' => (string) $row['body'],
            'time' => (string) $row['created_at'],
        ];
    }
    return $rows;
}

function telegram_chat_cookie_token(): string
{
    $token = (string) ($_COOKIE['sniper_tg_chat'] ?? '');
    return preg_match('/^[a-f0-9]{64}$/', $token) ? $token : '';
}

function telegram_chat_set_cookie(string $token): void
{
    if (headers_sent()) {
        return;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    setcookie('sniper_tg_chat', $token, [
        'expires' => time() + 180 * 86400,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE['sniper_tg_chat'] = $token;
}

function telegram_chat_visitor_label(PDO $pdo): array
{
    $memberId = (int) ($_SESSION['user_id'] ?? 0);
    if ($memberId > 0) {
        $stmt = $pdo->prepare('SELECT member_id, full_name FROM members WHERE id = ? LIMIT 1');
        $stmt->execute([$memberId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $name = trim((string) ($row['full_name'] ?? ''));
            $code = trim((string) ($row['member_id'] ?? ''));
            return [$memberId, trim($code . ($name !== '' ? ' · ' . $name : ''))];
        }
    }
    return [0, 'Website visitor'];
}

function telegram_chat_thread(PDO $pdo, string $pageUrl = ''): array
{
    telegram_chat_ensure_schema($pdo);
    [$memberId, $label] = telegram_chat_visitor_label($pdo);
    $thread = null;

    if ($memberId > 0) {
        $stmt = $pdo->prepare('SELECT * FROM telegram_chat_threads WHERE member_id = ? ORDER BY id DESC LIMIT 1');
        $stmt->execute([$memberId]);
        $thread = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    if (!$thread) {
        $cookie = telegram_chat_cookie_token();
        if ($cookie !== '') {
            $stmt = $pdo->prepare('SELECT * FROM telegram_chat_threads WHERE public_token = ? LIMIT 1');
            $stmt->execute([$cookie]);
            $thread = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($thread && $memberId > 0 && empty($thread['member_id'])) {
                $pdo->prepare('UPDATE telegram_chat_threads SET member_id = ?, visitor_name = ? WHERE id = ?')
                    ->execute([$memberId, $label, (int) $thread['id']]);
                $thread['member_id'] = $memberId;
                $thread['visitor_name'] = $label;
            }
        }
    }
    if (!$thread) {
        $token = bin2hex(random_bytes(32));
        $now = date('Y-m-d H:i:s');
        $pdo->prepare('INSERT INTO telegram_chat_threads (public_token, member_id, visitor_name, page_url, status, auto_replied, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 0, ?, ?)')
            ->execute([$token, $memberId > 0 ? $memberId : null, $label, substr($pageUrl, 0, 255), 'open', $now, $now]);
        $id = (int) $pdo->lastInsertId();
        $stmt = $pdo->prepare('SELECT * FROM telegram_chat_threads WHERE id = ?');
        $stmt->execute([$id]);
        $thread = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    telegram_chat_set_cookie((string) $thread['public_token']);

    $count = $pdo->prepare('SELECT COUNT(*) FROM telegram_chat_messages WHERE thread_id = ?');
    $count->execute([(int) $thread['id']]);
    if ((int) $count->fetchColumn() === 0) {
        $welcome = telegram_chat_clean_text(setting('telegram_welcome_message', 'Hi, welcome. How can we help you?'), 500);
        if ($welcome !== '') {
            telegram_chat_add_message($pdo, (int) $thread['id'], 'bot', $welcome);
        }
    }
    return $thread;
}

function telegram_chat_rate_ok(): bool
{
    $now = time();
    $hits = $_SESSION['tg_chat_hits'] ?? [];
    if (!is_array($hits)) {
        $hits = [];
    }
    $hits = array_values(array_filter($hits, static fn ($t) => ($now - (int) $t) < 60));
    if (count($hits) >= 8) {
        $_SESSION['tg_chat_hits'] = $hits;
        return false;
    }
    $hits[] = $now;
    $_SESSION['tg_chat_hits'] = $hits;
    return true;
}

function telegram_chat_forward(PDO $pdo, array $thread, string $body): array
{
    $page = trim((string) ($thread['page_url'] ?? ''));
    $who = trim((string) ($thread['visitor_name'] ?? 'Website visitor'));
    $text = "Website chat #" . (int) $thread['id'] . "\n"
        . $who . "\n"
        . ($page !== '' ? "Page: {$page}\n" : '')
        . "\n" . $body
        . "\n\nReply to this message to answer.";
    return telegram_chat_send_admin($text);
}

function telegram_chat_visitor_send(PDO $pdo, string $body, string $pageUrl): array
{
    if (!telegram_chat_ready()) {
        return ['ok' => false, 'error' => 'Website chat is off.'];
    }
    $body = telegram_chat_clean_text($body);
    if ($body === '') {
        return ['ok' => false, 'error' => 'Type a message first.'];
    }
    if (!telegram_chat_rate_ok()) {
        return ['ok' => false, 'error' => 'Please wait a moment before sending more messages.'];
    }
    $thread = telegram_chat_thread($pdo, $pageUrl);
    $threadId = (int) $thread['id'];
    if ($pageUrl !== '') {
        $pdo->prepare('UPDATE telegram_chat_threads SET page_url = ? WHERE id = ?')->execute([substr($pageUrl, 0, 255), $threadId]);
        $thread['page_url'] = $pageUrl;
    }
    $msgId = telegram_chat_add_message($pdo, $threadId, 'visitor', $body);
    $forward = telegram_chat_forward($pdo, $thread, $body);
    if ($forward['ok'] && $forward['message_id'] > 0) {
        $pdo->prepare('UPDATE telegram_chat_messages SET telegram_message_id = ? WHERE id = ?')
            ->execute([$forward['message_id'], $msgId]);
    }
    if ((int) ($thread['auto_replied'] ?? 0) === 0) {
        $auto = telegram_chat_clean_text(setting('telegram_auto_reply', ''), 500);
        if ($auto !== '') {
            telegram_chat_add_message($pdo, $threadId, 'bot', $auto);
        }
        $pdo->prepare('UPDATE telegram_chat_threads SET auto_replied = 1 WHERE id = ?')->execute([$threadId]);
    }
    telegram_chat_pull_updates($pdo);
    return [
        'ok' => true,
        'error' => $forward['ok'] ? '' : 'Message saved. Telegram delivery will work after a valid bot token is connected.',
        'delivered' => $forward['ok'],
        'messages' => telegram_chat_messages($pdo, $threadId),
    ];
}

function telegram_chat_thread_by_telegram_message(PDO $pdo, int $telegramMessageId): int
{
    if ($telegramMessageId <= 0) {
        return 0;
    }
    $stmt = $pdo->prepare('SELECT thread_id FROM telegram_chat_messages WHERE telegram_message_id = ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$telegramMessageId]);
    return (int) ($stmt->fetchColumn() ?: 0);
}

function telegram_chat_bind_admin(PDO $pdo, string $chatId): void
{
    telegram_chat_save_setting($pdo, 'telegram_admin_chat_id', $chatId);
}

function telegram_chat_handle_update(PDO $pdo, array $update): void
{
    telegram_chat_ensure_schema($pdo);
    $message = $update['message'] ?? null;
    if (!is_array($message)) {
        return;
    }
    $chatId = (string) ($message['chat']['id'] ?? '');
    $text = telegram_chat_clean_text((string) ($message['text'] ?? ''), 1000);
    if ($chatId === '' || $text === '') {
        return;
    }
    if (!empty($message['from']['is_bot'])) {
        return;
    }

    $adminId = telegram_chat_admin_id();
    $chatType = (string) ($message['chat']['type'] ?? '');
    if ($adminId === '') {
        if ($chatType === 'private' && str_starts_with($text, '/start')) {
            telegram_chat_bind_admin($pdo, $chatId);
            telegram_chat_api('sendMessage', [
                'chat_id' => $chatId,
                'text' => "Admin chat linked.\nWebsite messages will arrive here. Reply to a website chat message to answer the visitor.",
            ]);
        }
        return;
    }
    if ($chatId !== $adminId) {
        return;
    }
    if (str_starts_with($text, '/start')) {
        telegram_chat_send_admin("Website chat is linked.\nReply to a visitor message to answer on the website.");
        return;
    }

    $threadId = 0;
    $replyTo = (int) ($message['reply_to_message']['message_id'] ?? 0);
    if ($replyTo > 0) {
        $threadId = telegram_chat_thread_by_telegram_message($pdo, $replyTo);
    }
    if ($threadId <= 0 && preg_match('/^#(\d+)\b/', $text, $m)) {
        $threadId = (int) $m[1];
        $text = telegram_chat_clean_text(preg_replace('/^#\d+\s*/', '', $text) ?? '');
    }
    if ($threadId <= 0 || $text === '') {
        telegram_chat_send_admin('Reply to a website chat message, or start the reply with #chatid.');
        return;
    }
    $exists = $pdo->prepare('SELECT id FROM telegram_chat_threads WHERE id = ? LIMIT 1');
    $exists->execute([$threadId]);
    if (!$exists->fetchColumn()) {
        telegram_chat_send_admin('That website chat was not found.');
        return;
    }
    $savedId = (int) ($message['message_id'] ?? 0);
    telegram_chat_add_message($pdo, $threadId, 'admin', $text, $savedId > 0 ? $savedId : null);
}

function telegram_chat_pull_updates(PDO $pdo): array
{
    telegram_chat_ensure_schema($pdo);
    if (telegram_chat_token() === '') {
        return ['ok' => false, 'error' => 'Bot token is missing.', 'count' => 0];
    }
    $lock = $pdo->query("SELECT GET_LOCK('telegram_chat_pull', 0)")->fetchColumn();
    if ((string) $lock !== '1') {
        return ['ok' => true, 'error' => '', 'count' => 0];
    }
    $count = 0;
    $error = '';
    try {
        if (setting('telegram_webhook_on', '0') === '1') {
            return ['ok' => true, 'error' => '', 'count' => 0];
        }
        $offset = (int) setting('telegram_update_offset', '0');
        $params = [
            'timeout' => 0,
            'allowed_updates' => ['message'],
        ];
        if ($offset > 0) {
            $params['offset'] = $offset;
        }
        $updates = telegram_chat_api('getUpdates', $params);
        if (!$updates['ok'] || !is_array($updates['result'])) {
            $error = $updates['error'] ?: 'Could not read Telegram replies.';
        } else {
            foreach ($updates['result'] as $update) {
                if (!is_array($update)) {
                    continue;
                }
                telegram_chat_handle_update($pdo, $update);
                $updateId = (int) ($update['update_id'] ?? 0);
                if ($updateId >= $offset) {
                    $offset = $updateId + 1;
                }
                $count++;
            }
            telegram_chat_save_setting($pdo, 'telegram_update_offset', (string) $offset);
        }
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('telegram_chat_pull')");
    }
    return ['ok' => $error === '', 'error' => $error, 'count' => $count];
}

function telegram_chat_detect_admin(PDO $pdo): array
{
    $pull = telegram_chat_pull_updates($pdo);
    $chatId = telegram_chat_admin_id();
    if ($chatId !== '') {
        return ['ok' => true, 'error' => '', 'chat_id' => $chatId];
    }
    if (!$pull['ok']) {
        return ['ok' => false, 'error' => $pull['error'], 'chat_id' => ''];
    }
    return ['ok' => false, 'error' => 'Send /start to the bot from the admin Telegram account, then detect again.', 'chat_id' => ''];
}

function telegram_chat_set_webhook(PDO $pdo): array
{
    $secret = setting('telegram_webhook_secret', '');
    if ($secret === '') {
        $secret = bin2hex(random_bytes(16));
        telegram_chat_save_setting($pdo, 'telegram_webhook_secret', $secret);
    }
    $url = telegram_chat_public_url('telegram-webhook.php');
    if (!str_starts_with($url, 'https://')) {
        telegram_chat_api('deleteWebhook', ['drop_pending_updates' => false]);
        telegram_chat_save_setting($pdo, 'telegram_webhook_on', '0');
        return ['ok' => false, 'error' => 'Webhook needs a public HTTPS URL. This install will read replies by polling.'];
    }
    $set = telegram_chat_api('setWebhook', [
        'url' => $url,
        'secret_token' => $secret,
        'allowed_updates' => ['message'],
        'drop_pending_updates' => false,
    ]);
    telegram_chat_save_setting($pdo, 'telegram_webhook_on', $set['ok'] ? '1' : '0');
    return ['ok' => $set['ok'], 'error' => $set['error']];
}

function telegram_chat_recent_threads(PDO $pdo, int $limit = 12): array
{
    telegram_chat_ensure_schema($pdo);
    $limit = max(1, min(30, $limit));
    $sql = "
        SELECT t.id, t.visitor_name, t.page_url, t.updated_at,
               (SELECT m.body FROM telegram_chat_messages m WHERE m.thread_id = t.id ORDER BY m.id DESC LIMIT 1) AS last_body,
               (SELECT m.sender FROM telegram_chat_messages m WHERE m.thread_id = t.id ORDER BY m.id DESC LIMIT 1) AS last_sender
        FROM telegram_chat_threads t
        ORDER BY t.updated_at DESC
        LIMIT {$limit}
    ";
    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function telegram_chat_admin_reply(PDO $pdo, int $threadId, string $body): array
{
    $body = telegram_chat_clean_text($body);
    if ($threadId <= 0 || $body === '') {
        return ['ok' => false, 'error' => 'Enter a reply first.'];
    }
    telegram_chat_ensure_schema($pdo);
    $stmt = $pdo->prepare('SELECT id FROM telegram_chat_threads WHERE id = ? LIMIT 1');
    $stmt->execute([$threadId]);
    if (!$stmt->fetchColumn()) {
        return ['ok' => false, 'error' => 'Chat not found.'];
    }
    telegram_chat_add_message($pdo, $threadId, 'admin', $body);
    return ['ok' => true, 'error' => ''];
}
