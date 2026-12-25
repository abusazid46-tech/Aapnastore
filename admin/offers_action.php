<?php
/**
 * Aapnastore - Offers & Coupons Action Dispatcher
 * Pixel-perfect match with CloudShop offers_action.php
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

$user = require_login(['admin', 'manager']);
$pdo = get_db();
$tenantId = (int)$user['tenant_id'];

$do = $_REQUEST['do'] ?? '';

// 1. Reward Tiers
if ($do === 'add_reward_tier') {
    $minAmount = (float)($_POST['min_order_amount'] ?? 0);
    $discType = $_POST['discount_type'] ?? 'flat';
    $discVal = (float)($_POST['discount_value'] ?? 0);
    $validDays = (int)($_POST['validity_days'] ?? 30);
    if ($minAmount > 0 && $discVal > 0) {
        $pdo->prepare("INSERT INTO reward_tiers (tenant_id, min_order_amount, discount_type, discount_value, validity_days, is_active) VALUES (?, ?, ?, ?, ?, 1)")
            ->execute([$tenantId, $minAmount, $discType, $discVal, $validDays]);
        $_SESSION['flash_msg'] = "Auto-reward tier for orders over ₹" . number_format($minAmount, 2) . " added.";
    }
} elseif ($do === 'toggle_reward_tier') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $pdo->prepare("UPDATE reward_tiers SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = ? AND tenant_id = ?")
            ->execute([$id, $tenantId]);
    }
} elseif ($do === 'delete_reward_tier') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $pdo->prepare("DELETE FROM reward_tiers WHERE id = ? AND tenant_id = ?")->execute([$id, $tenantId]);
        $_SESSION['flash_msg'] = "Reward tier deleted.";
    }
}

// 2. Coupons
if ($do === 'add_coupon') {
    $code = strtoupper(trim($_POST['code'] ?? ''));
    $discType = $_POST['discount_type'] ?? 'percent';
    $discVal = (float)($_POST['discount_value'] ?? 0);
    $minOrder = (float)($_POST['min_order_amount'] ?? 0);
    $usageLimit = !empty($_POST['usage_limit']) ? (int)$_POST['usage_limit'] : null;
    $validFrom = !empty($_POST['valid_from']) ? $_POST['valid_from'] : null;
    $validUntil = !empty($_POST['valid_until']) ? $_POST['valid_until'] : null;
    if ($code && $discVal > 0) {
        $pdo->prepare("INSERT INTO coupons (tenant_id, code, discount_type, discount_value, min_order_amount, usage_limit, valid_from, valid_until, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)")
            ->execute([$tenantId, $code, $discType, $discVal, $minOrder, $usageLimit, $validFrom, $validUntil]);
        $_SESSION['flash_msg'] = "Coupon '$code' created successfully.";
    }
} elseif ($do === 'toggle_coupon') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $pdo->prepare("UPDATE coupons SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = ? AND tenant_id = ?")
            ->execute([$id, $tenantId]);
    }
} elseif ($do === 'delete_coupon') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $pdo->prepare("DELETE FROM coupons WHERE id = ? AND tenant_id = ?")->execute([$id, $tenantId]);
        $_SESSION['flash_msg'] = "Coupon deleted.";
    }
}

// 3. Offers (Free items & BOGO)
if ($do === 'add_offer') {
    $title = trim($_POST['title'] ?? '');
    $type = $_POST['type'] ?? 'free_item';
    $freeItem = !empty($_POST['free_item_id']) ? (int)$_POST['free_item_id'] : null;
    $bogoItem = !empty($_POST['bogo_item_id']) ? (int)$_POST['bogo_item_id'] : null;
    $minOrder = (float)($_POST['min_order_amount'] ?? 0);
    $validFrom = !empty($_POST['valid_from']) ? $_POST['valid_from'] : null;
    $validUntil = !empty($_POST['valid_until']) ? $_POST['valid_until'] : null;
    if ($title) {
        $pdo->prepare("INSERT INTO offers (tenant_id, title, type, free_item_id, bogo_item_id, min_order_amount, valid_from, valid_until, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)")
            ->execute([$tenantId, $title, $type, $freeItem, $bogoItem, $minOrder, $validFrom, $validUntil]);
        $_SESSION['flash_msg'] = "Offer '$title' created successfully.";
    }
} elseif ($do === 'toggle_offer') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $pdo->prepare("UPDATE offers SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = ? AND tenant_id = ?")
            ->execute([$id, $tenantId]);
    }
} elseif ($do === 'delete_offer') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $pdo->prepare("DELETE FROM offers WHERE id = ? AND tenant_id = ?")->execute([$id, $tenantId]);
        $_SESSION['flash_msg'] = "Offer deleted.";
    }
}

header("Location: /admin/offers.php");
exit;
