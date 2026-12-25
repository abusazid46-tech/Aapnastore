<?php
/**
 * API: Admin Counts Endpoint
 */
header('Content-Type: application/json');
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

$user = current_user();
if (!$user) {
    echo json_encode(['ok' => false]);
    exit;
}

$pdo = get_db();
$tenantId = $user['tenant_id'];

$stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE tenant_id = ? AND order_status = 'new'");
$stmt->execute([$tenantId]);
$newCount = (int)$stmt->fetchColumn();

echo json_encode(['ok' => true, 'new_count' => $newCount]);
