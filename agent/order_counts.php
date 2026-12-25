<?php
/**
 * Galamaal.online - Delivery Agent Assignment Counts Endpoint
 * 1:1 Match with CloudShop /cloudshop/agent/order_counts.php
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json');

$agent = require_agent_login();
$agentId = (int)$agent['id'];

$pdo = get_db();
// New assignments are orders assigned to this agent that are pending pickup
$stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE assigned_agent_id = ? AND order_status IN ('new', 'accepted', 'ready')");
$stmt->execute([$agentId]);
$newCount = (int)$stmt->fetchColumn();

// Active deliveries currently out on the road
$stmtActive = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE assigned_agent_id = ? AND order_status = 'out_for_delivery'");
$stmtActive->execute([$agentId]);
$activeCount = (int)$stmtActive->fetchColumn();

echo json_encode([
    'ok' => true,
    'count' => $newCount,
    'new' => $newCount,
    'active' => $activeCount
]);
