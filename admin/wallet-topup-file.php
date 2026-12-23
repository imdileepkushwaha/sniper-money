<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/wallet_topup.php';
require_admin();

wallet_topup_proof_send((string) ($_GET['f'] ?? ''), null);
