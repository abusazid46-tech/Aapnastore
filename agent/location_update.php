<?php
/**
 * Aapnastore - Delivery Rider Live Location Update Endpoint (MySQL + SQLite compatible)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=UTF-8');

$agent = require_agent_login();
$agentId = (int)$agent['id'];

$raw = file_get_contents('php://input');
$data = json_decode($raw, true) ?? [];

$lat = isset($data['lat']) ? (float)$data['lat'] : null;
$lng = isset($data['lng']) ? (float)$data['lng'] : null;

if ($lat === null || $lng === null) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing coordinates']);
    exit;
}

$pdo = get_db();
$stmt = $pdo->prepare("UPDATE agents SET current_lat = ?, current_lng = ?, location_updated_at = CURRENT_TIMESTAMP WHERE id = ?");
$stmt->execute([$lat, $lng, $agentId]);

echo json_encode(['ok' => true]);
