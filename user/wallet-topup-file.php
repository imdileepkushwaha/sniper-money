<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/wallet_topup.php';
require_user();

wallet_topup_proof_send((string) ($_GET['f'] ?? ''), (int) $_SESSION['user_id']);
