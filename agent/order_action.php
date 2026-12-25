<?php
/**
 * Aapnastore - Delivery Rider Order Action Dispatcher
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/order_service.php';
require_once __DIR__ . '/../includes/security.php';

$agent = require_agent_login();
$pdo = get_db();
$agentId = (int)$agent['id'];
$isPlatform = (($agent['fleet_type'] ?? 'store') === 'platform');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
}

$action = $_REQUEST['action'] ?? '';
$orderId = (int)($_REQUEST['id'] ?? 0);
$status = $_REQUEST['status'] ?? 'all';
$payment = $_REQUEST['payment'] ?? '';
$store = $_REQUEST['store'] ?? '';
$otp = trim((string)($_REQUEST['otp'] ?? ''));

if ($orderId > 0 && $action !== '') {
    // Platform riders can claim unassigned ready/accepted delivery orders or act on assigned orders
    if ($action === 'claim' && $isPlatform) {
        $stmtC = $pdo->prepare("UPDATE orders SET assigned_agent_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND assigned_agent_id IS NULL AND fulfillment_type = 'delivery' AND order_status IN ('accepted','ready')");
        $stmtC->execute([$agentId, $orderId]);
    } else {
        $stmtOrd = $pdo->prepare("SELECT * FROM orders WHERE id = ? AND assigned_agent_id = ? LIMIT 1");
        $stmtOrd->execute([$orderId, $agentId]);
        $order = $stmtOrd->fetch(PDO::FETCH_ASSOC);

        if ($order) {
            if ($action === 'out_for_delivery') {
                transition_order_status($pdo, $orderId, 'out_for_delivery');
            } elseif ($action === 'delivered') {
                $payMethod = ($payment === 'online') ? 'online' : (($payment === 'cash') ? 'cash' : $order['payment_method']);
                transition_order_status($pdo, $orderId, 'delivered', [
                    'payment_method' => $payMethod,
                    'require_otp' => ($otp !== ''),
                    'otp' => $otp,
                ]);
            }
        }
    }
}

$redirect = "/agent/index.php?status=" . urlencode($status);
if ($store !== '') {
    $redirect .= "&store=" . urlencode($store);
}
header("Location: " . $redirect);
exit;
