<?php
/**
 * Aapnastore - WhatsApp Customer & Agent Notifier (Exact match with CloudShop notify.php)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_login(['admin', 'manager', 'cashier']);
$pdo = get_db();
$tenantId = (int)$user['tenant_id'];

$orderId = (int)($_GET['id'] ?? 0);
$kind = $_GET['kind'] ?? 'status';

$stmt = $pdo->prepare("SELECT o.*, t.name as store_name FROM orders o JOIN tenants t ON o.tenant_id = t.id WHERE o.id = ? AND o.tenant_id = ?");
$stmt->execute([$orderId, $tenantId]);
$order = $stmt->fetch();

if (!$order) {
    die("Order not found");
}

$host = $_SERVER['HTTP_HOST'] ?? 'localhost:8000';
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";

// 1. Notify Assigned Delivery Agent
if ($kind === 'agent') {
    if (empty($order['assigned_agent_id'])) {
        die("No agent assigned to this order yet.");
    }
    $stmtAg = $pdo->prepare("SELECT * FROM agents WHERE id = ? AND tenant_id = ?");
    $stmtAg->execute([$order['assigned_agent_id'], $tenantId]);
    $agent = $stmtAg->fetch();
    if (!$agent) {
        die("Assigned agent not found.");
    }
    
    $agPhone = preg_replace('/\D/', '', $agent['phone']);
    if (strlen($agPhone) === 10) $agPhone = '91' . $agPhone;
    
    $orderItemsStmt = $pdo->prepare("SELECT product_name, quantity FROM order_items WHERE order_id = ?");
    $orderItemsStmt->execute([$orderId]);
    $itemsList = $orderItemsStmt->fetchAll();
    $itemsText = "";
    foreach ($itemsList as $it) {
        $itemsText .= "• {$it['quantity']}x {$it['product_name']}\n";
    }
    
    $mapsLink = (!empty($order['customer_lat']) && !empty($order['customer_lng'])) 
        ? "\n📍 Navigation: https://www.google.com/maps?q={$order['customer_lat']},{$order['customer_lng']}" : "";
        
    $payBadge = ($order['payment_status'] === 'paid') ? "Prepaid Online" : "Collect Cash: ₹" . number_format($order['total_amount'], 2);
    
    $msg = "🛵 *NEW DELIVERY DISPATCH: #{$order['order_code']}*\n\n"
         . "👤 Customer: {$order['customer_name']}\n"
         . "📞 Phone: +{$order['customer_phone']}\n"
         . "📍 Address: {$order['delivery_address']}{$mapsLink}\n"
         . "💵 Payment: *{$payBadge}*\n\n"
         . "📦 Order Items:\n{$itemsText}\n"
         . "Open Rider Dashboard:\n{$protocol}{$host}/agent/";
         
    $waUrl = "https://wa.me/{$agPhone}?text=" . urlencode($msg);
    header("Location: " . $waUrl);
    exit;
}

// 2. Notify Customer of Status Update
$phone = preg_replace('/\D/', '', $order['customer_phone']);
if (strlen($phone) === 10) {
    $phone = '91' . $phone;
}

$statusLabel = ucwords(str_replace('_', ' ', $order['order_status']));
$trackUrl = "{$protocol}{$host}/order.php?code=" . urlencode($order['order_code']);

$msg = "Hello {$order['customer_name']},\n\nYour order *#{$order['order_code']}* from *{$order['store_name']}* is now *{$statusLabel}*.\n\n📄 View bill & live tracking here:\n{$trackUrl}";

$waUrl = "https://wa.me/{$phone}?text=" . urlencode($msg);
header("Location: " . $waUrl);
exit;
