<?php
/**
 * Galamaal.online - Delivery Agent Availability Toggle Endpoint
 * 1:1 Match with CloudShop /cloudshop/agent/availability_action.php
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json');

$agent = require_agent_login();
$agentId = (int)$agent['id'];

$raw = file_get_contents('php://input');
$data = json_decode($raw, true) ?? [];

if (!isset($data['available'])) {
    echo json_encode(['ok' => false, 'error' => 'Missing parameter']);
    exit;
}

$available = $data['available'] ? 1 : 0;
$pdo = get_db();
$stmt = $pdo->prepare("UPDATE agents SET is_available = ? WHERE id = ?");
$stmt->execute([$available, $agentId]);

echo json_encode([
    'ok' => true,
    'available' => (bool)$available
]);
