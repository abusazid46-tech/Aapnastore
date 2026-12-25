<?php
/**
 * Aapnastore API v1 - Razorpay Payment Order Creation & Signature Verification
 */
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/order_service.php';
require_once __DIR__ . '/../../includes/security.php';

api_cors_headers();
$pdo = get_db();
api_rate_limit($pdo, 'v1_payment', 60, 60);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_error('Method not allowed', 405);
}

$action = trim($_REQUEST['action'] ?? 'verify_razorpay');
$data = api_json_body();
$orderCode = trim((string)($data['order_code'] ?? ''));

if ($orderCode === '') {
    api_error('order_code is required', 400);
}

$stmt = $pdo->prepare("SELECT o.*, t.razorpay_active, t.razorpay_key_id, t.razorpay_key_secret FROM orders o JOIN tenants t ON o.tenant_id = t.id WHERE o.order_code = ? LIMIT 1");
$stmt->execute([$orderCode]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$order) {
    api_error('Order not found', 404);
}

$keyId = !empty($order['razorpay_active']) && !empty($order['razorpay_key_id'])
    ? $order['razorpay_key_id']
    : PLATFORM_RAZORPAY_KEY_ID;
$keySecret = !empty($order['razorpay_active']) && !empty($order['razorpay_key_secret'])
    ? $order['razorpay_key_secret']
    : PLATFORM_RAZORPAY_KEY_SECRET;

if ($action === 'create_razorpay_order') {
    if ($keyId === '' || $keySecret === '') {
        api_error('Razorpay is not configured for this store or platform', 422);
    }
    if ($order['payment_status'] === 'paid') {
        api_error('Order is already paid', 409);
    }

    $amountPaise = (int)round((float)$order['total_amount'] * 100);
    $ch = curl_init('https://api.razorpay.com/v1/orders');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_USERPWD => $keyId . ':' . $keySecret,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode([
            'amount' => $amountPaise,
            'currency' => 'INR',
            'receipt' => $order['order_code'],
            'notes' => ['order_id' => $order['id'], 'store_id' => $order['tenant_id']],
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
    ]);
    $resp = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $rzp = json_decode((string)$resp, true);
    if ($httpCode < 200 || $httpCode >= 300 || empty($rzp['id'])) {
        api_error('Failed to create Razorpay order', 502, $rzp);
    }

    $pdo->prepare("UPDATE orders SET razorpay_order_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([$rzp['id'], (int)$order['id']]);

    api_ok([
        'order_code' => $order['order_code'],
        'razorpay_order_id' => $rzp['id'],
        'razorpay_key_id' => $keyId,
        'amount_paise' => $amountPaise,
        'currency' => 'INR',
    ]);
}

if ($action === 'verify_razorpay') {
    $rzpOrderId = trim((string)($data['razorpay_order_id'] ?? ($order['razorpay_order_id'] ?? '')));
    $rzpPaymentId = trim((string)($data['razorpay_payment_id'] ?? ''));
    $rzpSignature = trim((string)($data['razorpay_signature'] ?? ''));
    $overrideSecret = (APP_DEBUG && !empty($data['test_secret'])) ? (string)$data['test_secret'] : '';
    $secret = $keySecret ?: $overrideSecret;

    if ($secret === '') {
        api_error('Razorpay secret not configured', 422);
    }
    if (!verify_razorpay_signature($rzpOrderId, $rzpPaymentId, $rzpSignature, $secret)) {
        api_error('Invalid Razorpay payment signature', 400);
    }

    $pdo->prepare("UPDATE orders SET payment_status = 'paid', payment_method = 'razorpay', razorpay_order_id = ?, razorpay_payment_id = ?, razorpay_signature = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([$rzpOrderId, $rzpPaymentId, $rzpSignature, (int)$order['id']]);

    api_ok([
        'order_code' => $order['order_code'],
        'payment_status' => 'paid',
        'razorpay_payment_id' => $rzpPaymentId,
    ]);
}

api_error('Invalid payment action', 400);
