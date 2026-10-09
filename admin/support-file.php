<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/support.php';
require_admin();

support_send_file($pdo, (string) ($_GET['f'] ?? ''), null);
