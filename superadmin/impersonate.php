<?php
/**
 * Galamaal.online - Super-Admin 1-Click Store Impersonation
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/auth.php';

require_superadmin();

$tenantId = (int)($_GET['id'] ?? 0);
if (!$tenantId) {
    header("Location: /superadmin/");
    exit;
}

$pdo = get_db();
$stmtT = $pdo->prepare("SELECT * FROM tenants WHERE id = ?");
$stmtT->execute([$tenantId]);
$tenant = $stmtT->fetch(PDO::FETCH_ASSOC);

if (!$tenant) {
    header("Location: /superadmin/?error=tenant_not_found");
    exit;
}

// Find primary admin user for this tenant
$stmtU = $pdo->prepare("SELECT * FROM users WHERE tenant_id = ? AND role = 'admin' LIMIT 1");
$stmtU->execute([$tenantId]);
$user = $stmtU->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    // If no admin user exists, create one on the fly
    $passHash = password_hash('admin#2026', PASSWORD_DEFAULT);
    $pdo->prepare("INSERT INTO users (tenant_id, username, password_hash, role, display_name) VALUES (?, 'admin', ?, 'admin', 'Store Admin')")
        ->execute([$tenantId, $passHash]);
    $stmtU->execute([$tenantId]);
    $user = $stmtU->fetch(PDO::FETCH_ASSOC);
}

// Log in as this merchant
$_SESSION['galamaal_user'] = [
    'id' => $user['id'],
    'tenant_id' => $tenant['id'],
    'username' => $user['username'],
    'role' => $user['role'],
    'display_name' => $user['display_name']
];
$_SESSION['user_id'] = $user['id'];
$_SESSION['tenant_id'] = $tenant['id'];
$_SESSION['active_store'] = $tenant['subdomain'];
$_SESSION['impersonated_by_superadmin'] = true;
if (!headers_sent()) {
    setcookie('active_store', $tenant['subdomain'], time() + 86400 * 30, '/');
    setcookie('is_superadmin', '1', 0, '/');
}

$target = "/admin/dashboard.php?store=" . urlencode($tenant['subdomain']);
header("Location: {$target}");
exit;
