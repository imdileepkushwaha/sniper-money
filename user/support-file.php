<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/support.php';
require_user();

support_send_file($pdo, (string) ($_GET['f'] ?? ''), (int) $_SESSION['user_id']);
