<?php
/**
 * Aapnastore - Users Action Dispatcher (Exact match with CloudShop users_action.php)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

$user = require_login(['admin']);
$pdo = get_db();
$tenantId = $user['tenant_id'];

$do = $_POST['do'] ?? ($_GET['do'] ?? '');

if ($do === 'add') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? 'user';
    if ($username && $password) {
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $pdo->prepare("INSERT INTO users (tenant_id, username, password_hash, role, display_name) VALUES (?, ?, ?, ?, ?)")
            ->execute([$tenantId, $username, $hash, $role, $username]);
    }
} elseif ($do === 'update') {
    $id = (int)($_POST['id'] ?? 0);
    $role = $_POST['role'] ?? 'user';
    $active = isset($_POST['active']) ? 1 : 0;
    if ($id > 0) {
        $pdo->prepare("UPDATE users SET role = ?, is_active = ? WHERE id = ? AND tenant_id = ?")
            ->execute([$role, $active, $id, $tenantId]);
    }
} elseif ($do === 'reset_password') {
    $id = (int)($_POST['id'] ?? 0);
    $password = $_POST['password'] ?? '';
    if ($id > 0 && strlen($password) >= 6) {
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ? AND tenant_id = ?")
            ->execute([$hash, $id, $tenantId]);
    }
} elseif ($do === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    // Cannot delete own active user
    if ($id > 0 && $id !== (int)$user['id']) {
        $pdo->prepare("DELETE FROM users WHERE id = ? AND tenant_id = ?")->execute([$id, $tenantId]);
    }
} elseif ($do === 'revoke_session') {
    $sessionRowId = (int)($_POST['session_row_id'] ?? 0);
    if ($sessionRowId > 0) {
        $pdo->prepare("UPDATE sessions SET is_revoked = 1 WHERE id = ? AND tenant_id = ?")->execute([$sessionRowId, $tenantId]);
    }
} elseif ($do === 'revoke_all_others') {
    $currentSessionRowId = (int)($user['session_row_id'] ?? 0);
    $pdo->prepare("UPDATE sessions SET is_revoked = 1 WHERE tenant_id = ? AND id != ?")->execute([$tenantId, $currentSessionRowId]);
}

header("Location: /admin/users.php");
exit;
