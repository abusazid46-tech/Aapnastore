<?php
/**
 * Galamaal.online - Live Order Status Polling Endpoint (1:1 with LinkCloudly /cloudshop/order_status.php)
 */
header('Content-Type: application/json');
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';

$code = trim($_GET['code'] ?? '');
if (empty($code)) {
    echo json_encode(['ok' => false, 'error' => 'Code missing']);
    exit;
}

$pdo = get_db();
$stmt = $pdo->prepare("SELECT order_status, payment_status, assigned_agent_id FROM orders WHERE order_code = ? LIMIT 1");
$stmt->execute([$code]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if ($order) {
    echo json_encode([
        'ok' => true,
        'status' => $order['order_status'],
        'payment_status' => $order['payment_status'],
        'assigned_agent_id' => $order['assigned_agent_id']
    ]);
} else {
    echo json_encode(['ok' => false, 'error' => 'Not found']);
}

