<?php
/**
 * Aapnastore - Fixed Customers Action Dispatcher
 * Pixel-perfect match with CloudShop fixed_customers_action.php
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

$user = require_login(['admin', 'manager']);
$pdo = get_db();
$tenantId = $user['tenant_id'];

$do = $_REQUEST['do'] ?? '';
$id = (int)($_REQUEST['id'] ?? 0);

// Helper function to recalculate customer balance
function recalculateCustomerBalance($pdo, $tenantId, $customerId) {
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN type = 'charge' THEN amount ELSE -amount END), 0) FROM fixed_customer_ledger WHERE fixed_customer_id = ? AND tenant_id = ?");
    $stmt->execute([$customerId, $tenantId]);
    $bal = (float)$stmt->fetchColumn();
    $pdo->prepare("UPDATE fixed_customers SET balance = ? WHERE id = ? AND tenant_id = ?")
        ->execute([$bal, $customerId, $tenantId]);
    return $bal;
}

if ($do === 'approve' && $id > 0) {
    // Generate clean 6-digit login password
    $plainPass = (string)rand(100000, 999999);
    $hash = password_hash($plainPass, PASSWORD_DEFAULT);
    $pdo->prepare("UPDATE fixed_customers SET status = 'approved', is_active = 1, password_hash = ? WHERE id = ? AND tenant_id = ?")
        ->execute([$hash, $id, $tenantId]);

    $_SESSION['flash_msg'] = "Customer approved! Generated login password: $plainPass";
    $_SESSION['flash_pass'] = $plainPass;
    $_SESSION['flash_id'] = $id;
    header("Location: /admin/fixed_customers.php?view=" . $id);
    exit;

} elseif ($do === 'regenerate_password' && $id > 0) {
    $plainPass = (string)rand(100000, 999999);
    $hash = password_hash($plainPass, PASSWORD_DEFAULT);
    $pdo->prepare("UPDATE fixed_customers SET password_hash = ? WHERE id = ? AND tenant_id = ?")
        ->execute([$hash, $id, $tenantId]);

    $_SESSION['flash_msg'] = "New password generated: $plainPass";
    $_SESSION['flash_pass'] = $plainPass;
    $_SESSION['flash_id'] = $id;
    header("Location: /admin/fixed_customers.php?view=" . $id);
    exit;

} elseif ($do === 'delete' && $id > 0) {
    $pdo->prepare("DELETE FROM fixed_customer_ledger WHERE fixed_customer_id = ? AND tenant_id = ?")->execute([$id, $tenantId]);
    $pdo->prepare("DELETE FROM fixed_customers WHERE id = ? AND tenant_id = ?")->execute([$id, $tenantId]);
    $_SESSION['flash_msg'] = "Fixed customer and their ledger deleted.";
    header("Location: /admin/fixed_customers.php");
    exit;

} elseif ($do === 'toggle' && $id > 0) {
    $pdo->prepare("UPDATE fixed_customers SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = ? AND tenant_id = ?")
        ->execute([$id, $tenantId]);
    header("Location: /admin/fixed_customers.php");
    exit;

} elseif ($do === 'add') {
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $whatsapp = trim($_POST['whatsapp'] ?? $phone);
    $address = trim($_POST['address'] ?? '');
    $createLogin = !empty($_POST['create_login']);

    if ($name && $phone) {
        $plainPass = null;
        $hash = null;
        if ($createLogin) {
            $plainPass = (string)rand(100000, 999999);
            $hash = password_hash($plainPass, PASSWORD_DEFAULT);
        }

        $stmt = $pdo->prepare("INSERT INTO fixed_customers (tenant_id, name, phone, whatsapp, address, password_hash, status, is_active) VALUES (?, ?, ?, ?, ?, ?, 'approved', 1)");
        $stmt->execute([$tenantId, $name, $phone, $whatsapp, $address, $hash]);
        $newId = (int)$pdo->lastInsertId();

        if ($createLogin) {
            $_SESSION['flash_msg'] = "Customer added with login account! Password: $plainPass";
            $_SESSION['flash_pass'] = $plainPass;
            $_SESSION['flash_id'] = $newId;
            header("Location: /admin/fixed_customers.php?view=" . $newId);
            exit;
        } else {
            $_SESSION['flash_msg'] = "Customer added successfully.";
        }
    }
    header("Location: /admin/fixed_customers.php");
    exit;

} elseif ($do === 'update_customer' && $id > 0) {
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $whatsapp = trim($_POST['whatsapp'] ?? $phone);
    $address = trim($_POST['address'] ?? '');

    if ($name && $phone) {
        $pdo->prepare("UPDATE fixed_customers SET name = ?, phone = ?, whatsapp = ?, address = ? WHERE id = ? AND tenant_id = ?")
            ->execute([$name, $phone, $whatsapp, $address, $id, $tenantId]);
        $_SESSION['flash_msg'] = "Customer details updated.";
    }
    header("Location: /admin/fixed_customers.php?view=" . $id);
    exit;

} elseif ($do === 'add_charge') {
    $customerId = (int)($_POST['fixed_customer_id'] ?? 0);
    $amount = (float)($_POST['amount'] ?? 0);
    $note = trim($_POST['note'] ?? '');
    $entryDate = !empty($_POST['entry_date']) ? $_POST['entry_date'] : date('Y-m-d');

    if ($customerId > 0 && $amount > 0) {
        $pdo->prepare("INSERT INTO fixed_customer_ledger (tenant_id, fixed_customer_id, type, amount, note, entry_date) VALUES (?, ?, 'charge', ?, ?, ?)")
            ->execute([$tenantId, $customerId, $amount, $note, $entryDate]);
        recalculateCustomerBalance($pdo, $tenantId, $customerId);
        $_SESSION['flash_msg'] = "Charge of ₹" . number_format($amount, 2) . " added to ledger.";
    }
    header("Location: /admin/fixed_customers.php?view=" . $customerId);
    exit;

} elseif ($do === 'add_payment') {
    $customerId = (int)($_POST['fixed_customer_id'] ?? 0);
    $amount = (float)($_POST['amount'] ?? 0);
    $note = trim($_POST['note'] ?? '');
    $entryDate = !empty($_POST['entry_date']) ? $_POST['entry_date'] : date('Y-m-d');

    if ($customerId > 0 && $amount > 0) {
        $pdo->prepare("INSERT INTO fixed_customer_ledger (tenant_id, fixed_customer_id, type, amount, note, entry_date) VALUES (?, ?, 'payment', ?, ?, ?)")
            ->execute([$tenantId, $customerId, $amount, $note, $entryDate]);
        recalculateCustomerBalance($pdo, $tenantId, $customerId);
        $_SESSION['flash_msg'] = "Payment of ₹" . number_format($amount, 2) . " recorded in ledger.";
    }
    header("Location: /admin/fixed_customers.php?view=" . $customerId);
    exit;

} elseif ($do === 'delete_entry') {
    $entryId = (int)($_REQUEST['entry_id'] ?? 0);
    $customerId = (int)($_REQUEST['id'] ?? 0);

    if ($entryId > 0 && $customerId > 0) {
        $pdo->prepare("DELETE FROM fixed_customer_ledger WHERE id = ? AND fixed_customer_id = ? AND tenant_id = ?")
            ->execute([$entryId, $customerId, $tenantId]);
        recalculateCustomerBalance($pdo, $tenantId, $customerId);
        $_SESSION['flash_msg'] = "Ledger entry removed.";
    }
    header("Location: /admin/fixed_customers.php?view=" . $customerId);
    exit;
}

header("Location: /admin/fixed_customers.php");
exit;
