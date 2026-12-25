<?php
/**
 * Aapnastore - Delivery Areas Action Dispatcher (Exact match with CloudShop delivery_areas_action.php)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

$user = require_login(['admin']);
$pdo = get_db();
$tenantId = $user['tenant_id'];

$do = $_POST['do'] ?? ($_GET['do'] ?? '');

if ($do === 'add') {
    $name = trim($_POST['name'] ?? '');
    $chargeType = $_POST['charge_type'] ?? 'fixed';
    $charge = (float)($_POST['delivery_charge'] ?? 0);
    if ($name) {
        $pdo->prepare("INSERT INTO delivery_areas (tenant_id, name, delivery_charge, charge_type, is_active) VALUES (?, ?, ?, ?, 1)")
            ->execute([$tenantId, $name, $charge, $chargeType]);
    }
} elseif ($do === 'update') {
    $id = (int)($_POST['id'] ?? 0);
    $chargeType = $_POST['charge_type'] ?? 'fixed';
    $charge = (float)($_POST['delivery_charge'] ?? 0);
    if ($id > 0) {
        $pdo->prepare("UPDATE delivery_areas SET charge_type = ?, delivery_charge = ? WHERE id = ? AND tenant_id = ?")
            ->execute([$chargeType, $charge, $id, $tenantId]);
    }
} elseif ($do === 'toggle') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $pdo->prepare("UPDATE delivery_areas SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = ? AND tenant_id = ?")
            ->execute([$id, $tenantId]);
    }
} elseif ($do === 'delete') {
    $id = (int)($_POST['id'] ?? ($_GET['id'] ?? 0));
    if ($id > 0) {
        $pdo->prepare("DELETE FROM delivery_areas WHERE id = ? AND tenant_id = ?")->execute([$id, $tenantId]);
    }
}

header("Location: /admin/settings.php");
exit;
