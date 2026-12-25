<?php
/**
 * Aapnastore API v1 - Coupon Validation Endpoint
 */
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/order_service.php';
require_once __DIR__ . '/../../includes/security.php';

api_cors_headers();
$pdo = get_db();
api_rate_limit($pdo, 'v1_coupon', 120, 60);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_error('Method not allowed', 405);
}

$data = api_json_body();
$storeId = (int)($data['store_id'] ?? 0);
$code = strtoupper(trim((string)($data['coupon_code'] ?? ($data['code'] ?? ''))));
$items = $data['items'] ?? [];

if ($storeId <= 0 || $code === '') {
    api_error('store_id and coupon_code are required', 400);
}

$subtotal = 0.0;
if (is_array($items) && !empty($items)) {
    $stmtP = $pdo->prepare("SELECT price FROM products WHERE id = ? AND tenant_id = ? AND is_available = 1 LIMIT 1");
    foreach ($items as $it) {
        $pid = (int)($it['id'] ?? ($it['product_id'] ?? 0));
        $qty = max(1, (int)($it['qty'] ?? ($it['quantity'] ?? 1)));
        if ($pid > 0) {
            $stmtP->execute([$pid, $storeId]);
            $price = $stmtP->fetchColumn();
            if ($price !== false) {
                $subtotal += ((float)$price * $qty);
            }
        }
    }
} elseif (isset($data['subtotal'])) {
    $subtotal = (float)$data['subtotal'];
}

$res = validate_store_coupon($pdo, $storeId, $code, round($subtotal, 2));
if (!$res['ok']) {
    api_error($res['error'], 422);
}

api_ok($res);
