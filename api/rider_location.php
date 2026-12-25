<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

$agent = current_agent();
if (!$agent) {
    echo json_encode(['ok' => false]);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$lat = (float)($data['latitude'] ?? 0);
$lng = (float)($data['longitude'] ?? 0);

if ($lat != 0 && $lng != 0) {
    $pdo = get_db();
    $pdo->prepare("UPDATE agents SET current_lat = ?, current_lng = ?, location_updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([$lat, $lng, $agent['id']]);
}

echo json_encode(['ok' => true]);
