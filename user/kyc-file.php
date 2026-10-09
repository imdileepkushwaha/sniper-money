<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/kyc.php';
require_user();

kyc_doc_send((string) ($_GET['f'] ?? ''), (int) $_SESSION['user_id']);
