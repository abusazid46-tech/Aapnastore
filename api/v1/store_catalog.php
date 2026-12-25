<?php
/**
 * Aapnastore API v1 - Store Catalog, Offers, Coupons & Delivery Areas
 */
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/commission.php';
require_once __DIR__ . '/../../includes/security.php';

api_cors_headers();
$pdo = get_db();
api_rate_limit($pdo, 'v1_catalog', 180, 60);

$storeId = (int)($_GET['store_id'] ?? 0);
$slug = trim($_GET['store'] ?? '');

if ($storeId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM tenants WHERE id = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([$storeId]);
} elseif ($slug !== '') {
    $stmt = $pdo->prepare("SELECT * FROM tenants WHERE subdomain = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([$slug]);
} else {
    api_error('store_id or store slug is required', 400);
}

$tenant = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$tenant) {
    api_error('Store not found or inactive', 404);
}

$tid = (int)$tenant['id'];
$accept = is_store_accepting_orders($tenant);

$stmtG = $pdo->prepare("SELECT id, name, image_url, sort_order FROM `groups` WHERE tenant_id = ? ORDER BY sort_order ASC, id ASC");
$stmtG->execute([$tid]);
$groups = $stmtG->fetchAll(PDO::FETCH_ASSOC);

$stmtC = $pdo->prepare("SELECT id, group_id, name, image_url, gst_rate, sort_order FROM categories WHERE tenant_id = ? ORDER BY sort_order ASC, id ASC");
$stmtC->execute([$tid]);
$categories = $stmtC->fetchAll(PDO::FETCH_ASSOC);

$stmtP = $pdo->prepare("SELECT p.id, p.category_id, p.name, p.description, p.price, p.mrp, p.unit, p.image_url, p.image_urls, p.track_inventory, p.stock_qty, p.max_qty_per_order, c.name AS category_name, c.group_id FROM products p LEFT JOIN categories c ON p.category_id = c.id WHERE p.tenant_id = ? AND p.is_available = 1 ORDER BY p.sort_order ASC, p.id DESC");
$stmtP->execute([$tid]);
$products = $stmtP->fetchAll(PDO::FETCH_ASSOC);
foreach ($products as &$pr) {
    $pr['id'] = (int)$pr['id'];
    $pr['category_id'] = (int)$pr['category_id'];
    $pr['price'] = (float)$pr['price'];
    $pr['mrp'] = (float)($pr['mrp'] ?? 0);
    $pr['track_inventory'] = (bool)$pr['track_inventory'];
    $pr['stock_qty'] = (int)$pr['stock_qty'];
    $pr['max_qty_per_order'] = (int)($pr['max_qty_per_order'] ?? 10);
    $pr['out_of_stock'] = $pr['track_inventory'] && $pr['stock_qty'] <= 0;
}
unset($pr);

$stmtA = $pdo->prepare("SELECT id, name, delivery_charge, charge_type FROM delivery_areas WHERE tenant_id = ? AND is_active = 1 ORDER BY id ASC");
$stmtA->execute([$tid]);
$areas = $stmtA->fetchAll(PDO::FETCH_ASSOC);

$stmtS = $pdo->prepare("SELECT id, label, start_time, end_time FROM delivery_slots WHERE tenant_id = ? AND is_active = 1 ORDER BY id ASC");
$stmtS->execute([$tid]);
$slots = $stmtS->fetchAll(PDO::FETCH_ASSOC);

$stmtCp = $pdo->prepare("SELECT id, code, discount_type, discount_value, min_order_amount, valid_until FROM coupons WHERE tenant_id = ? AND is_active = 1 AND (valid_until IS NULL OR valid_until >= CURRENT_DATE) ORDER BY id DESC");
$stmtCp->execute([$tid]);
$coupons = $stmtCp->fetchAll(PDO::FETCH_ASSOC);

$stmtOf = $pdo->prepare("SELECT id, code, title, type, discount_type, discount_value, min_order_amount, bogo_item_id, free_item_id FROM offers WHERE tenant_id = ? AND is_active = 1 AND (valid_until IS NULL OR valid_until >= CURRENT_DATE) ORDER BY id DESC");
$stmtOf->execute([$tid]);
$offers = $stmtOf->fetchAll(PDO::FETCH_ASSOC);

api_ok([
    'store' => [
        'id' => $tid,
        'subdomain' => $tenant['subdomain'],
        'name' => $tenant['name'],
        'tagline' => $tenant['tagline'],
        'city' => $tenant['city'],
        'address' => $tenant['address'],
        'logo_url' => $tenant['logo_url'],
        'delivery_time_tag' => $tenant['delivery_time_tag'],
        'store_category' => $tenant['store_category'] ?: 'General',
        'currency_symbol' => $tenant['currency_symbol'] ?: '₹',
        'min_order_amount' => (float)$tenant['min_order_amount'],
        'default_delivery_fee' => (float)$tenant['default_delivery_fee'],
        'free_delivery_above' => (float)$tenant['free_delivery_above'],
        'gst_mode' => $tenant['gst_mode'] ?: 'inclusive',
        'gst_percent' => (float)$tenant['gst_percent'],
        'is_open' => !isset($tenant['is_open']) || !empty($tenant['is_open']),
        'is_accepting_orders' => $accept['ok'],
        'status_reason' => $accept['reason'],
        'razorpay_active' => !empty($tenant['razorpay_active']),
        'razorpay_key_id' => !empty($tenant['razorpay_active']) ? ($tenant['razorpay_key_id'] ?? '') : '',
    ],
    'groups' => $groups,
    'categories' => $categories,
    'products' => $products,
    'offers' => $offers,
    'coupons' => $coupons,
    'delivery_areas' => $areas,
    'delivery_slots' => $slots,
]);
