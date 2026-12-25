<?php
/**
 * Aapnastore - Live Notifications Center for Admin Bell Dropdown
 * 1:1 Match with CloudShop /cloudshop/admin/notifications_ajax.php
 */
header('Content-Type: application/json');
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

$user = get_authenticated_user();
if (!$user) {
    echo json_encode(['ok' => false, 'unread' => 0, 'notifications' => []]);
    exit;
}

$pdo = get_db();
$tenantId = (int)$user['tenant_id'];

function format_time_ago($datetime) {
    if (empty($datetime)) return 'just now';
    $time = strtotime($datetime . ' UTC');
    if (!$time || abs(time() - $time) > 86400 * 30) {
        $time = strtotime($datetime);
    }
    $diff = max(0, time() - $time);
    if ($diff < 60) return 'just now';
    if ($diff < 3600) return floor($diff / 60) . 'm ago';
    if ($diff < 86400) return floor($diff / 3600) . 'h ago';
    if ($diff < 86400 * 2) return '1d ago';
    return date('d M', $time);
}

// Handle Mark Read (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'mark_read') {
        $id = !empty($_POST['id']) ? (int)$_POST['id'] : 0;
        if ($id > 0) {
            $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND tenant_id = ?");
            $stmt->execute([$id, $tenantId]);
        } else {
            $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE tenant_id = ?");
            $stmt->execute([$tenantId]);
        }

        $stmtUnread = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE tenant_id = ? AND is_read = 0");
        $stmtUnread->execute([$tenantId]);
        $unread = (int)$stmtUnread->fetchColumn();

        echo json_encode(['ok' => true, 'unread' => $unread]);
        exit;
    }
}

// Auto-seed initial notifications from recent orders if table is empty for this tenant
$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE tenant_id = ?");
$stmtCount->execute([$tenantId]);
if ((int)$stmtCount->fetchColumn() === 0) {
    $stmtOrders = $pdo->prepare("SELECT id, order_code, customer_name, total_amount, order_status, fulfillment_type, created_at 
                                FROM orders WHERE tenant_id = ? ORDER BY id DESC LIMIT 10");
    $stmtOrders->execute([$tenantId]);
    $initOrders = $stmtOrders->fetchAll(PDO::FETCH_ASSOC);
    $ins = $pdo->prepare("INSERT INTO notifications (tenant_id, type, order_id, order_code, message, is_read, created_at) VALUES (?, 'new_order', ?, ?, ?, ?, ?)");
    foreach ($initOrders as $io) {
        $msg = "New " . ($io['fulfillment_type'] ?: 'delivery') . " order {$io['order_code']} from {$io['customer_name']} — ₹" . number_format($io['total_amount'], 2);
        $isRead = ($io['order_status'] === 'new') ? 0 : 1;
        $ins->execute([$tenantId, $io['id'], $io['order_code'], $msg, $isRead, $io['created_at']]);
    }
}

// Fetch recent 20 notifications
$stmt = $pdo->prepare("SELECT * FROM notifications WHERE tenant_id = ? ORDER BY id DESC LIMIT 20");
$stmt->execute([$tenantId]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$notifications = [];
foreach ($rows as $r) {
    $notifications[] = [
        'id' => (int)$r['id'],
        'type' => $r['type'] ?? 'new_order',
        'order_id' => !empty($r['order_id']) ? (int)$r['order_id'] : null,
        'order_code' => $r['order_code'] ?? '',
        'message' => $r['message'] ?? '',
        'time_ago' => format_time_ago($r['created_at']),
        'unread' => ((int)($r['is_read'] ?? 0) === 0)
    ];
}

$stmtUnread = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE tenant_id = ? AND is_read = 0");
$stmtUnread->execute([$tenantId]);
$unread = (int)$stmtUnread->fetchColumn();

echo json_encode([
    'ok' => true,
    'unread' => $unread,
    'notifications' => $notifications
]);
