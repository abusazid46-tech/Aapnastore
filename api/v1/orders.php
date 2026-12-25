<?php
/**
 * Aapnastore API v1 - Global Customer Orders & Live Tracking (Web, Android, iOS)
 */
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/security.php';

api_cors_headers();
$pdo = get_db();
api_rate_limit($pdo, 'v1_orders', 180, 60);

$phone = normalize_phone((string)($_GET['phone'] ?? ''));
$orderCode = trim((string)($_GET['order_code'] ?? ''));
$token = api_bearer_token();

if ($orderCode !== '') {
    $stmt = $pdo->prepare("SELECT o.*, t.name AS store_name, t.city AS store_city, t.phone AS store_phone, t.lat AS store_lat, t.lng AS store_lng,
                                  a.name AS rider_name, a.phone AS rider_phone, a.current_lat AS rider_lat, a.current_lng AS rider_lng, a.location_updated_at AS rider_location_at
                           FROM orders o
                           JOIN tenants t ON o.tenant_id = t.id
                           LEFT JOIN agents a ON o.assigned_agent_id = a.id
                           WHERE o.order_code = ? LIMIT 1");
    $stmt->execute([$orderCode]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
        api_error('Order not found', 404);
    }
    $stmtItems = $pdo->prepare("SELECT product_id, product_name, quantity, unit_price, total_price FROM order_items WHERE order_id = ?");
    $stmtItems->execute([(int)$order['id']]);
    $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
    api_ok(['order' => $order, 'items' => $items]);
}

if ($token !== '') {
    $stmtC = $pdo->prepare("SELECT id, phone FROM customers WHERE api_token = ? AND is_active = 1 LIMIT 1");
    $stmtC->execute([$token]);
    $cust = $stmtC->fetch(PDO::FETCH_ASSOC);
    if (!$cust) {
        api_error('Invalid customer token', 401);
    }
    $p10 = substr(normalize_phone($cust['phone']), -10);
    $stmt = $pdo->prepare("SELECT o.id, o.order_code, o.tenant_id, t.name AS store_name, t.logo_url AS store_logo, o.subtotal, o.discount, o.delivery_charge, o.total_amount, o.order_status, o.payment_status, o.payment_method, o.delivery_otp, o.created_at FROM orders o JOIN tenants t ON o.tenant_id = t.id WHERE o.customer_id = ? OR o.customer_phone LIKE ? ORDER BY o.id DESC LIMIT 50");
    $stmt->execute([(int)$cust['id'], "%{$p10}"]);
    api_ok(['orders' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
}

if (strlen($phone) < 10) {
    api_error('Provide Bearer token, order_code, or 10-digit phone', 400);
}

$p10 = substr($phone, -10);
$stmt = $pdo->prepare("SELECT o.id, o.order_code, o.tenant_id, t.name AS store_name, o.subtotal, o.discount, o.delivery_charge, o.total_amount, o.order_status, o.payment_status, o.created_at FROM orders o JOIN tenants t ON o.tenant_id = t.id WHERE o.customer_phone LIKE ? ORDER BY o.id DESC LIMIT 30");
$stmt->execute(["%{$p10}"]);
api_ok(['orders' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
