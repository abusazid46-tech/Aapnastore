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
$avail = !empty($data['is_available']) ? 1 : 0;

$pdo = get_db();
$pdo->prepare("UPDATE agents SET is_available = ? WHERE id = ?")->execute([$avail, $agent['id']]);

echo json_encode(['ok' => true, 'is_available' => $avail]);
