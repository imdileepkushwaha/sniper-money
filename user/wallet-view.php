<?php
/**
 * Generic wallet detail for any type (core or custom).
 * Usage: wallet-view.php?type=bonus
 */
require_once __DIR__ . '/../includes/wallet.php';
require_once __DIR__ . '/includes/auth.php';
require_user();

$type = wallet_normalize_key((string) ($_GET['type'] ?? ''));
$types = wallet_types_enabled();
if ($type === '' || !isset($types[$type])) {
    flash('error', 'This wallet is not available.');
    header('Location: wallet.php');
    exit;
}

// Core wallets keep their dedicated pages for existing links/bookmarks
if ($type === 'income') {
    header('Location: wallet-income.php');
    exit;
}
if ($type === 'topup') {
    header('Location: wallet-topup.php');
    exit;
}
if ($type === 'shopping') {
    header('Location: wallet-shopping.php');
    exit;
}

$walletKey = $type;
require_once __DIR__ . '/includes/wallet-detail.php';
