<?php
/**
 * Aapnastore API v1 - Single-Store Order Placement with Server-Side Stock, Coupon, GST & Commission
 */
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/order_service.php';
require_once __DIR__ . '/../../includes/security.php';

api_cors_headers();
$pdo = get_db();
api_rate_limit($pdo, 'v1_place_order', 60, 60);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_error('Method not allowed', 405);
}

$data = api_json_body();
if (empty($data)) {
    api_error('Invalid JSON payload', 400);
}

// Attach authenticated customer if Bearer token or web session is present
$token = api_bearer_token();
if ($token !== '') {
    $stmtC = $pdo->prepare("SELECT id, name, phone FROM customers WHERE api_token = ? AND is_active = 1 LIMIT 1");
    $stmtC->execute([$token]);
    $cust = $stmtC->fetch(PDO::FETCH_ASSOC);
    if (!$cust) {
        api_error('Invalid customer token', 401);
    }
    $data['customer_id'] = (int)$cust['id'];
    if (empty($data['customer_name'])) {
        $data['customer_name'] = $cust['name'];
    }
    if (empty($data['customer_phone'])) {
        $data['customer_phone'] = $cust['phone'];
    }
} elseif (!empty($_SESSION['aapnastore_customer']['id'])) {
    $data['customer_id'] = (int)$_SESSION['aapnastore_customer']['id'];
}

$res = create_marketplace_order($pdo, $data);
if (!$res['ok']) {
    api_error($res['error'], (int)($res['status'] ?? 400));
}

unset($res['ok'], $res['status']);
api_ok($res, 201);
