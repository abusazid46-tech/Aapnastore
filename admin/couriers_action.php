<?php
/**
 * Aapnastore - Couriers Action Dispatcher
 * Pixel-perfect match with CloudShop couriers_action.php
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

$user = require_login(['admin', 'manager']);
$pdo = get_db();
$tenantId = (int)$user['tenant_id'];

$do = $_POST['do'] ?? ($_GET['do'] ?? '');

if ($do === 'add') {
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $trackingUrl = trim($_POST['tracking_url_template'] ?? '');
    if ($name) {
        $pdo->prepare("INSERT INTO couriers (tenant_id, name, phone, tracking_url_template, is_active) VALUES (?, ?, ?, ?, 1)")
            ->execute([$tenantId, $name, $phone, $trackingUrl]);
        $_SESSION['flash_msg'] = "Courier '$name' added successfully.";
    }
} elseif ($do === 'update') {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $trackingUrl = trim($_POST['tracking_url_template'] ?? '');
    $active = isset($_POST['active']) ? 1 : 0;
    if ($id > 0 && $name) {
        $pdo->prepare("UPDATE couriers SET name = ?, phone = ?, tracking_url_template = ?, is_active = ? WHERE id = ? AND tenant_id = ?")
            ->execute([$name, $phone, $trackingUrl, $active, $id, $tenantId]);
        $_SESSION['flash_msg'] = "Courier details updated.";
    }
} elseif ($do === 'delete') {
    $id = (int)($_POST['id'] ?? ($_GET['id'] ?? 0));
    if ($id > 0) {
        $pdo->prepare("DELETE FROM couriers WHERE id = ? AND tenant_id = ?")->execute([$id, $tenantId]);
        $_SESSION['flash_msg'] = "Courier deleted.";
    }
}

header("Location: /admin/couriers.php");
exit;
