<?php
/**
 * Aapnastore - Web Storefront Checkout Endpoint (delegates to order_service.php)
 */
header('Content-Type: application/json; charset=UTF-8');
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/order_service.php';
require_once __DIR__ . '/includes/security.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$data = api_json_body();
if (empty($data)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON input']);
    exit;
}

if (empty($data['store_id']) && !empty($_GET['store_id'])) {
    $data['store_id'] = (int)$_GET['store_id'];
}
if (empty($data['customer_id']) && !empty($_SESSION['aapnastore_customer']['id'])) {
    $data['customer_id'] = (int)$_SESSION['aapnastore_customer']['id'];
}

$pdo = get_db();
$res = create_marketplace_order($pdo, $data);
http_response_code($res['status'] ?? ($res['ok'] ? 201 : 400));

if (!$res['ok']) {
    echo json_encode(['ok' => false, 'error' => $res['error']]);
    exit;
}

echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
