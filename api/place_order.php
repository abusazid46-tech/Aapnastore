<?php
/**
 * API: Place Order Endpoint
 */
header('Content-Type: application/json');
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';

$pdo = get_db();
$raw = file_get_contents('php://input');
$payload = json_decode($raw, true);

if (!$payload) {
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON payload']);
    exit;
}

$tenantId = (int)($payload['tenant_id'] ?? 1);
$stmtT = $pdo->prepare("SELECT * FROM tenants WHERE id = ? AND is_active = 1");
$stmtT->execute([$tenantId]);
$tenant = $stmtT->fetch();

if (!$tenant) {
    echo json_encode(['ok' => false, 'error' => 'Store not found']);
    exit;
}

$customerName = trim($payload['customer_name'] ?? '');
$customerPhone = trim($payload['customer_phone'] ?? '');
$deliveryAddress = trim($payload['delivery_address'] ?? '');
$areaId = !empty($payload['area_id']) ? (int)$payload['area_id'] : null;
$slotId = !empty($payload['slot_id']) ? (int)$payload['slot_id'] : null;
$fulfillmentType = in_array($payload['fulfillment_type'] ?? '', ['delivery', 'pickup']) ? $payload['fulfillment_type'] : 'delivery';
$paymentMethod = in_array($payload['payment_method'] ?? '', ['cash', 'upi', 'khata']) ? $payload['payment_method'] : 'upi';
$items = $payload['items'] ?? [];

if (empty($customerName) || empty($customerPhone)) {
    echo json_encode(['ok' => false, 'error' => 'Customer name and phone number are required']);
    exit;
}
if (empty($items) || !is_array($items)) {
    echo json_encode(['ok' => false, 'error' => 'Order must contain at least 1 item']);
    exit;
}

// Calculate subtotal and fetch verified product details from DB
$orderLines = [];
$subtotal = 0;

foreach ($items as $item) {
    $pId = (int)($item['product_id'] ?? 0);
    $qty = (int)($item['quantity'] ?? 1);
    if ($pId <= 0 || $qty <= 0) continue;

    $stmtP = $pdo->prepare("SELECT id, name, price, is_available FROM products WHERE id = ? AND tenant_id = ?");
    $stmtP->execute([$pId, $tenantId]);
    $prod = $stmtP->fetch();

    if ($prod && $prod['is_available']) {
        $lineTotal = $prod['price'] * $qty;
        $subtotal += $lineTotal;
        $orderLines[] = [
            'product_id' => $prod['id'],
            'product_name' => $prod['name'],
            'quantity' => $qty,
            'unit_price' => $prod['price'],
            'total_price' => $lineTotal
        ];
    }
}

if (empty($orderLines)) {
    echo json_encode(['ok' => false, 'error' => 'No valid products in cart']);
    exit;
}

// Check Minimum Order Amount
if ($tenant['min_order_amount'] > 0 && $subtotal < $tenant['min_order_amount']) {
    echo json_encode(['ok' => false, 'error' => "Minimum order amount is {$tenant['currency_symbol']}{$tenant['min_order_amount']}"]);
    exit;
}

// Delivery Charge Calculation
$deliveryCharge = 0;
if ($fulfillmentType === 'delivery') {
    if ($subtotal < $tenant['free_delivery_above']) {
        if ($areaId) {
            $stmtA = $pdo->prepare("SELECT delivery_charge FROM delivery_areas WHERE id = ? AND tenant_id = ?");
            $stmtA->execute([$areaId, $tenantId]);
            $deliveryCharge = (float)($stmtA->fetchColumn() ?: $tenant['default_delivery_fee']);
        } else {
            $deliveryCharge = (float)$tenant['default_delivery_fee'];
        }
    }
}

// GST Calculation
$gst = calculate_gst($subtotal, $tenant['gst_percent'], $tenant['gst_mode']);
$discount = 0;
$totalAmount = $subtotal - $discount + $deliveryCharge;

$orderCode = generate_order_code('GM');

// Save or Update Customer Record
$stmtC = $pdo->prepare("SELECT id FROM customers WHERE tenant_id = ? AND phone = ?");
$stmtC->execute([$tenantId, $customerPhone]);
$custId = $stmtC->fetchColumn();

if (!$custId) {
    $stmtInsC = $pdo->prepare("INSERT INTO customers (tenant_id, name, phone, whatsapp, address) VALUES (?, ?, ?, ?, ?)");
    $stmtInsC->execute([$tenantId, $customerName, $customerPhone, $customerPhone, $deliveryAddress]);
    $custId = $pdo->lastInsertId();
}

// Insert Order
$stmtOrder = $pdo->prepare("INSERT INTO orders (
    tenant_id, order_code, customer_id, customer_name, customer_phone, delivery_address, 
    area_id, slot_id, fulfillment_type, subtotal, delivery_charge, discount, cgst, sgst, 
    total_amount, payment_method, payment_status, order_status
) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'new')");

$paymentStatus = ($paymentMethod === 'cash') ? 'unpaid' : 'pending';
$stmtOrder->execute([
    $tenantId, $orderCode, $custId, $customerName, $customerPhone, $deliveryAddress,
    $areaId, $slotId, $fulfillmentType, $subtotal, $deliveryCharge, $discount, $gst['cgst'], $gst['sgst'],
    $totalAmount, $paymentMethod, $paymentStatus
]);
$orderId = $pdo->lastInsertId();

// Insert Order Items
$stmtItem = $pdo->prepare("INSERT INTO order_items (order_id, product_id, product_name, quantity, unit_price, total_price) 
                           VALUES (?, ?, ?, ?, ?, ?)");
foreach ($orderLines as $l) {
    $stmtItem->execute([$orderId, $l['product_id'], $l['product_name'], $l['quantity'], $l['unit_price'], $l['total_price']]);
}

// Format WhatsApp Order Message
$msg = "🛒 *NEW ORDER: {$orderCode}*\n";
$msg .= "-------------------------\n";
$msg .= "👤 *Customer:* {$customerName}\n";
$msg .= "📞 *Phone:* {$customerPhone}\n";
if ($fulfillmentType === 'delivery') {
    $msg .= "📍 *Address:* {$deliveryAddress}\n";
} else {
    $msg .= "🛍️ *Mode:* Store Pickup\n";
}
$msg .= "-------------------------\n";
foreach ($orderLines as $l) {
    $msg .= "• {$l['product_name']} × {$l['quantity']} = {$tenant['currency_symbol']}" . number_format($l['total_price'], 2) . "\n";
}
$msg .= "-------------------------\n";
$msg .= "Subtotal: {$tenant['currency_symbol']}" . number_format($subtotal, 2) . "\n";
if ($deliveryCharge > 0) {
    $msg .= "Delivery Fee: {$tenant['currency_symbol']}" . number_format($deliveryCharge, 2) . "\n";
}
$msg .= "💰 *Grand Total:* {$tenant['currency_symbol']}" . number_format($totalAmount, 2) . "\n";
$msg .= "Payment: " . strtoupper($paymentMethod) . "\n\n";

$trackUrl = "https://" . BASE_DOMAIN . "/order.php?code=" . $orderCode;
$msg .= "Track & Bill: {$trackUrl}";

$waLink = generate_whatsapp_link($tenant['whatsapp_number'], $msg);

echo json_encode([
    'ok' => true,
    'order_code' => $orderCode,
    'order_id' => $orderId,
    'total_amount' => $totalAmount,
    'whatsapp_link' => $waLink
]);
