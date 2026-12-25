<?php
/**
 * Aapnastore - Delivery Slots Action Dispatcher (Exact match with CloudShop delivery_slots_action.php)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

$user = require_login(['admin']);
$pdo = get_db();
$tenantId = $user['tenant_id'];

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS delivery_slots (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tenant_id INTEGER NOT NULL,
        label VARCHAR(64) NOT NULL,
        start_time VARCHAR(16) DEFAULT NULL,
        end_time VARCHAR(16) DEFAULT NULL,
        is_active INTEGER DEFAULT 1
    )");
} catch (Exception $e) {}

$do = $_REQUEST['do'] ?? '';

if ($do === 'add') {
    $label = trim($_POST['label'] ?? '');
    $start = trim($_POST['start_time'] ?? '');
    $end = trim($_POST['end_time'] ?? '');
    if ($label) {
        $pdo->prepare("INSERT INTO delivery_slots (tenant_id, label, start_time, end_time, is_active) VALUES (?, ?, ?, ?, 1)")
            ->execute([$tenantId, $label, $start, $end]);
    }
} elseif ($do === 'toggle') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $pdo->prepare("UPDATE delivery_slots SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = ? AND tenant_id = ?")
            ->execute([$id, $tenantId]);
    }
} elseif ($do === 'delete') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $pdo->prepare("DELETE FROM delivery_slots WHERE id = ? AND tenant_id = ?")->execute([$id, $tenantId]);
    }
}

header("Location: /admin/settings.php");
exit;
