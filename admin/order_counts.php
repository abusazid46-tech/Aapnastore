<?php
/**
 * Aapnastore - Live Order Counts Poller for Admin Topbar Chime & Badges
 */
header('Content-Type: application/json');
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

$user = get_authenticated_user();
if (!$user) {
    echo json_encode(['new' => 0, 'active' => 0]);
    exit;
}

$pdo = get_db();
$tenantId = $user['tenant_id'];

$stmt = $pdo->prepare("SELECT order_status, COUNT(*) as cnt FROM orders WHERE tenant_id = ? GROUP BY order_status");
$stmt->execute([$tenantId]);
$statusMap = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$counts = [
    'new' => (int)($statusMap['new'] ?? 0),
    'accepted' => (int)($statusMap['accepted'] ?? 0),
    'ready' => (int)($statusMap['ready'] ?? 0),
    'out_for_delivery' => (int)($statusMap['out_for_delivery'] ?? 0),
    'delivered' => (int)($statusMap['delivered'] ?? 0),
    'cancelled' => (int)($statusMap['cancelled'] ?? 0)
];

echo json_encode([
    'ok' => true,
    'counts' => $counts
]);
