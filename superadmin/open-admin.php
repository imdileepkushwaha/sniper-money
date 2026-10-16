<?php
/**
 * Super Admin opens the Client Admin panel already signed in as the main admin.
 */
require_once __DIR__ . '/../config/database.php';
require_superadmin();

if (!client_license_ok()) {
    flash('error', client_license_message() ?: 'Client Admin access is turned off.');
    header('Location: index.php');
    exit;
}

$stmt = $pdo->query("SELECT id, username, full_name FROM admins WHERE role = 'main' AND status = 'active' ORDER BY id LIMIT 1");
$admin = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
if (!$admin) {
    $stmt = $pdo->query("SELECT id, username, full_name FROM admins WHERE status = 'active' ORDER BY id LIMIT 1");
    $admin = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
}
if (!$admin) {
    flash('error', 'No active Client Admin account found.');
    header('Location: index.php');
    exit;
}

$_SESSION['admin_id'] = (int) $admin['id'];
$_SESSION['admin_name'] = (string) $admin['full_name'];
$_SESSION['admin_username'] = (string) $admin['username'];
session_touch('admin');
session_touch('superadmin');
log_superadmin_activity('open_client_admin', 'Signed in as ' . $admin['username']);

header('Location: ../admin/index.php');
exit;
