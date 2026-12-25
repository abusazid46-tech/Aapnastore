<?php
/**
 * Aapnastore - Live Coupon Validation Endpoint (delegates to order_service.php)
 */
header('Content-Type: application/json; charset=UTF-8');
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/order_service.php';
require_once __DIR__ . '/includes/security.php';

$pdo = get_db();
$input = api_json_body();
$code = strtoupper(trim((string)($input['coupon_code'] ?? ($input['code'] ?? ''))));
$items = $input['items'] ?? [];
$storeId = (int)($input['store_id'] ?? ($_GET['store_id'] ?? 0));

if ($storeId <= 0) {
    $slug = trim((string)($_GET['store'] ?? ''));
    if ($slug !== '') {
        $stmtT = $pdo->prepare("SELECT id FROM tenants WHERE subdomain = ? LIMIT 1");
        $stmtT->execute([$slug]);
        $storeId = (int)$stmtT->fetchColumn();
    }
}

if ($storeId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'coupon_valid' => false, 'coupon_message' => 'store_id is required']);
    exit;
}

$subtotal = 0.0;
if (is_array($items)) {
    $stmtP = $pdo->prepare("SELECT price FROM products WHERE id = ? AND tenant_id = ? AND is_available = 1 LIMIT 1");
    foreach ($items as $it) {
        $pid = (int)($it['id'] ?? 0);
        $qty = max(1, (int)($it['qty'] ?? 1));
        if ($pid > 0) {
            $stmtP->execute([$pid, $storeId]);
            $price = $stmtP->fetchColumn();
            if ($price !== false) {
                $subtotal += ((float)$price * $qty);
            }
        }
    }
}

$res = validate_store_coupon($pdo, $storeId, $code, round($subtotal, 2));
if (!$res['ok']) {
    echo json_encode(['ok' => false, 'coupon_valid' => false, 'coupon_message' => $res['error']]);
    exit;
}

echo json_encode([
    'ok' => true,
    'coupon_valid' => true,
    'coupon_code' => $res['coupon_code'],
    'coupon_discount' => $res['discount'],
    'coupon_message' => $res['message'],
], JSON_UNESCAPED_UNICODE);
