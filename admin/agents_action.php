<?php
/**
 * Aapnastore - Delivery Agents Action Dispatcher (Exact match with CloudShop agents_action.php)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

$user = require_login(['admin', 'manager']);
$pdo = get_db();
$tenantId = (int)$user['tenant_id'];

$do = $_POST['do'] ?? ($_GET['do'] ?? '');

if ($do === 'add') {
    $name = trim($_POST['name'] ?? '');
    $whatsapp = trim($_POST['whatsapp'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($name && $username && $password) {
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $check = $pdo->prepare("SELECT id FROM agents WHERE tenant_id = ? AND username = ?");
        $check->execute([$tenantId, $username]);
        if (!$check->fetchColumn()) {
            $pdo->prepare("INSERT INTO agents (tenant_id, name, phone, username, password_hash, is_active, is_available, commission_per_order) VALUES (?, ?, ?, ?, ?, 1, 1, 30)")
                ->execute([$tenantId, $name, $whatsapp, $username, $hash]);
        }
    }
} elseif ($do === 'toggle') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $pdo->prepare("UPDATE agents SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = ? AND tenant_id = ?")
            ->execute([$id, $tenantId]);
    }
} elseif ($do === 'delete') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $pdo->prepare("DELETE FROM agents WHERE id = ? AND tenant_id = ?")->execute([$id, $tenantId]);
    }
}

if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    header('Content-Type: application/json');
    echo json_encode(['ok' => true]);
    exit;
}

header("Location: /admin/agents.php");
exit;
