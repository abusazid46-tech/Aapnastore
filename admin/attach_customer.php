<?php
/**
 * Aapnastore - Attach Order Customer to Fixed Customers (Khata)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

$user = require_login(['admin', 'manager', 'cashier']);
$pdo = get_db();
$tenantId = $user['tenant_id'];

$orderId = (int)($_GET['order_id'] ?? 0);
if ($orderId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? AND tenant_id = ?");
    $stmt->execute([$orderId, $tenantId]);
    $order = $stmt->fetch();

    if ($order && !empty($order['customer_phone'])) {
        $phone = preg_replace('/[^0-9]/', '', $order['customer_phone']);
        $name = trim($order['customer_name'] ?: 'Customer');
        $address = trim($order['delivery_address'] ?: '');

        // Check if table exists, create if not
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS fixed_customers (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                tenant_id INTEGER NOT NULL,
                name VARCHAR(128) NOT NULL,
                phone VARCHAR(32) NOT NULL,
                address TEXT,
                status VARCHAR(32) DEFAULT 'approved',
                credit_limit DECIMAL(10,2) DEFAULT 5000.00,
                balance DECIMAL(10,2) DEFAULT 0.00,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )");
        } catch (Exception $e) {}

        // Check if customer already exists
        $chk = $pdo->prepare("SELECT id FROM fixed_customers WHERE tenant_id = ? AND phone = ?");
        $chk->execute([$tenantId, $phone]);
        $existing = $chk->fetch();

        if (!$existing) {
            $ins = $pdo->prepare("INSERT INTO fixed_customers (tenant_id, name, phone, address, status, credit_limit, balance) VALUES (?, ?, ?, ?, 'approved', 5000.00, 0.00)");
            $ins->execute([$tenantId, $name, $phone, $address]);
        }
    }
}

header("Location: /admin/orders.php?status=" . urlencode($_GET['status'] ?? 'active'));
exit;
