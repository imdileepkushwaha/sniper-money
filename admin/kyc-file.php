<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/kyc.php';
require_admin();

kyc_doc_send((string) ($_GET['f'] ?? ''), null);
