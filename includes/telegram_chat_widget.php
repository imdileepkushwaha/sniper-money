<?php
require_once __DIR__ . '/telegram_chat.php';
if (!isset($pdo) || !($pdo instanceof PDO) || !telegram_chat_ready()) {
    return;
}
$tgScript = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$tgDir = basename(dirname($tgScript));
$tgBase = in_array($tgDir, ['user', 'admin', 'franchise', 'member'], true) ? '../' : '';
$tgCss = __DIR__ . '/../assets/css/telegram-chat.css';
$tgJs = __DIR__ . '/../assets/js/telegram-chat.js';
$tgMember = !empty($_SESSION['user_id']);
?>
<link rel="stylesheet" href="<?= e($tgBase) ?>assets/css/telegram-chat.css?v=<?= (int) @filemtime($tgCss) ?>">
<div class="tg-chat<?= $tgMember ? ' is-member' : '' ?>" id="tgChat" hidden
     data-endpoint="<?= e($tgBase) ?>telegram-chat.php"
     data-page="<?= e($tgScript) ?>">
    <button type="button" class="tg-chat-launch" id="tgChatLaunch" aria-expanded="false" aria-controls="tgChatPanel">
        <span class="tg-chat-launch-ico" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 12a8.5 8.5 0 01-8.5 8.5H7l-4 3V12A8.5 8.5 0 0111.5 3.5 8.5 8.5 0 0121 12z"/></svg>
        </span>
        <span class="tg-chat-badge" id="tgChatBadge" hidden>0</span>
        <span class="tg-chat-launch-text">Chat</span>
    </button>
    <section class="tg-chat-panel" id="tgChatPanel" hidden>
        <header class="tg-chat-head">
            <div>
                <strong id="tgChatTitle">Support chat</strong>
                <small>We reply here</small>
            </div>
            <button type="button" class="tg-chat-close" id="tgChatClose" aria-label="Close chat">×</button>
        </header>
        <div class="tg-chat-log" id="tgChatLog" role="log" aria-live="polite"></div>
        <form class="tg-chat-form" id="tgChatForm">
            <input type="text" id="tgChatInput" maxlength="1000" autocomplete="off" placeholder="Type a message">
            <button type="submit">Send</button>
        </form>
        <p class="tg-chat-note" id="tgChatNote" hidden></p>
    </section>
</div>
<script src="<?= e($tgBase) ?>assets/js/telegram-chat.js?v=<?= (int) @filemtime($tgJs) ?>"></script>
