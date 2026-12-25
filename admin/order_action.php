<?php
/**
 * Aapnastore Vendor Admin - Order Action Dispatcher
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/order_service.php';
require_once __DIR__ . '/../includes/security.php';

$user = require_login(['admin', 'manager', 'cashier']);
$pdo = get_db();
$tenantId = (int)$user['tenant_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
}

$action = $_REQUEST['action'] ?? '';
$orderId = (int)($_REQUEST['id'] ?? 0);
$status = $_REQUEST['status'] ?? 'active';
$q = $_REQUEST['q'] ?? '';

if ($orderId > 0 && $action) {
    // Ensure order belongs to this vendor tenant
    $stmtChk = $pdo->prepare("SELECT id FROM orders WHERE id = ? AND tenant_id = ? LIMIT 1");
    $stmtChk->execute([$orderId, $tenantId]);
    if ($stmtChk->fetchColumn()) {
        if ($action === 'set_status' || in_array($action, ['accept', 'accepted', 'ready', 'delivered', 'cancelled', 'new', 'out_for_delivery'], true)) {
            $newStatus = ($action === 'set_status')
                ? ($_REQUEST['status_val'] ?? $_REQUEST['status'])
                : ($action === 'accept' ? 'accepted' : $action);
            transition_order_status($pdo, $orderId, (string)$newStatus, [
                'reason' => trim((string)($_REQUEST['reason'] ?? 'Order cancelled in vendor admin')),
            ]);
        } elseif ($action === 'assign_agent') {
            $agentId = !empty($_REQUEST['agent_id']) ? (int)$_REQUEST['agent_id'] : null;
            if ($agentId) {
                $stmtAg = $pdo->prepare("SELECT id FROM agents WHERE id = ? AND is_active = 1 AND (tenant_id = ? OR fleet_type = 'platform') LIMIT 1");
                $stmtAg->execute([$agentId, $tenantId]);
                if ($stmtAg->fetchColumn()) {
                    $pdo->prepare("UPDATE orders SET assigned_agent_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND tenant_id = ?")
                        ->execute([$agentId, $orderId, $tenantId]);
                }
            } else {
                $pdo->prepare("UPDATE orders SET assigned_agent_id = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND tenant_id = ?")
                    ->execute([$orderId, $tenantId]);
            }
        } elseif ($action === 'assign_courier') {
            $courierId = !empty($_REQUEST['courier_id']) ? (int)$_REQUEST['courier_id'] : null;
            $tracking = trim((string)($_REQUEST['tracking_number'] ?? ''));
            $pdo->prepare("UPDATE orders SET courier_id = ?, tracking_number = ?, order_status = 'out_for_delivery', updated_at = CURRENT_TIMESTAMP WHERE id = ? AND tenant_id = ?")
                ->execute([$courierId, $tracking, $orderId, $tenantId]);
        } elseif ($action === 'set_payment_status') {
            $pStatus = $_REQUEST['payment_status'] ?? 'paid';
            if (in_array($pStatus, ['unpaid', 'pending', 'pending_payment', 'paid'], true)) {
                $pdo->prepare("UPDATE orders SET payment_status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND tenant_id = ?")
                    ->execute([$pStatus, $orderId, $tenantId]);
            }
        } elseif ($action === 'set_payment_method') {
            $pMethod = $_REQUEST['payment_method'] ?? 'cash';
            if (in_array($pMethod, ['cash', 'online', 'upi', 'razorpay', 'khata'], true)) {
                $pdo->prepare("UPDATE orders SET payment_method = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND tenant_id = ?")
                    ->execute([$pMethod, $orderId, $tenantId]);
            }
        } elseif ($action === 'update_phone') {
            $phone = normalize_phone((string)($_REQUEST['phone'] ?? ''));
            if ($phone !== '') {
                $pdo->prepare("UPDATE orders SET customer_phone = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND tenant_id = ?")
                    ->execute([$phone, $orderId, $tenantId]);
            }
        }
    }
}

$redirect = "/admin/orders.php?status=" . urlencode($status);
if ($q !== '') {
    $redirect .= "&q=" . urlencode($q);
}
if (!empty($_REQUEST['store'])) {
    $redirect .= "&store=" . urlencode($_REQUEST['store']);
}
header("Location: " . $redirect);
exit;
