<?php
/**
 * Galamaal.online - Live Delivery Agent Location Endpoint (1:1 with LinkCloudly /cloudshop/agent_location.php)
 */
header('Content-Type: application/json');
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';

$code = trim($_GET['code'] ?? '');
if (empty($code)) {
    echo json_encode(['ok' => false, 'lat' => null, 'lng' => null]);
    exit;
}

$pdo = get_db();
$stmt = $pdo->prepare("SELECT o.order_status, a.name as agent_name, a.phone as agent_phone, a.current_lat as lat, a.current_lng as lng, a.location_updated_at 
                       FROM orders o 
                       JOIN agents a ON o.assigned_agent_id = a.id 
                       WHERE o.order_code = ? AND o.order_status = 'out_for_delivery' 
                       LIMIT 1");
$stmt->execute([$code]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if ($row && $row['lat'] !== null && $row['lng'] !== null) {
    echo json_encode([
        'ok' => true,
        'lat' => (float)$row['lat'],
        'lng' => (float)$row['lng'],
        'agent_name' => $row['agent_name'] ?? 'Delivery Partner',
        'updated_at' => $row['location_updated_at'] ?? ''
    ]);
} else {
    echo json_encode(['ok' => false, 'lat' => null, 'lng' => null]);
}

