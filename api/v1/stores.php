<?php
/**
 * Aapnastore API v1 - Nearby & Filtered Active Stores (Web, Android, iOS)
 */
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/commission.php';
require_once __DIR__ . '/../../includes/security.php';

api_cors_headers();
$pdo = get_db();
api_rate_limit($pdo, 'v1_stores', 180, 60);

$q = trim($_GET['q'] ?? '');
$city = trim($_GET['city'] ?? '');
$type = trim($_GET['type'] ?? '');
$category = trim($_GET['category'] ?? '');
$lat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float)$_GET['lat'] : null;
$lng = isset($_GET['lng']) && is_numeric($_GET['lng']) ? (float)$_GET['lng'] : null;
$radiusOverride = isset($_GET['radius_km']) && is_numeric($_GET['radius_km']) ? (float)$_GET['radius_km'] : null;

$where = ["t.is_active = 1"];
$params = [];

if ($q !== '') {
    $where[] = "(t.name LIKE ? OR t.tagline LIKE ? OR t.city LIKE ? OR t.store_category LIKE ?)";
    $like = "%{$q}%";
    array_push($params, $like, $like, $like, $like);
}
if ($city !== '') {
    $where[] = "LOWER(t.city) = LOWER(?)";
    $params[] = $city;
}
if ($type !== '') {
    $where[] = "t.storefront_type = ?";
    $params[] = $type;
}
if ($category !== '') {
    $where[] = "LOWER(t.store_category) = LOWER(?)";
    $params[] = $category;
}

$sql = "SELECT t.*,
               (SELECT COUNT(*) FROM products p WHERE p.tenant_id = t.id AND p.is_available = 1) AS product_count
        FROM tenants t
        WHERE " . implode(' AND ', $where) . "
        ORDER BY t.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rawStores = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stores = [];
foreach ($rawStores as $st) {
    $distKm = null;
    if ($lat !== null && $lng !== null && !empty($st['lat']) && !empty($st['lng'])) {
        $distKm = haversine_km($lat, $lng, (float)$st['lat'], (float)$st['lng']);
        $maxRad = $radiusOverride !== null ? $radiusOverride : (float)($st['service_radius_km'] ?? 15);
        if ($maxRad > 0 && $distKm > $maxRad) {
            continue;
        }
    }
    $accept = is_store_accepting_orders($st);
    $stores[] = [
        'id' => (int)$st['id'],
        'subdomain' => $st['subdomain'],
        'name' => $st['name'],
        'tagline' => $st['tagline'],
        'city' => $st['city'],
        'state' => $st['state'],
        'address' => $st['address'],
        'logo_url' => $st['logo_url'],
        'delivery_time_tag' => $st['delivery_time_tag'],
        'storefront_type' => $st['storefront_type'],
        'store_category' => $st['store_category'] ?: 'General',
        'lat' => (float)($st['lat'] ?? 26.1445),
        'lng' => (float)($st['lng'] ?? 91.7362),
        'service_radius_km' => (float)($st['service_radius_km'] ?? 10),
        'distance_km' => $distKm,
        'is_open' => !isset($st['is_open']) || !empty($st['is_open']),
        'is_accepting_orders' => $accept['ok'],
        'status_reason' => $accept['reason'],
        'min_order_amount' => (float)$st['min_order_amount'],
        'default_delivery_fee' => (float)$st['default_delivery_fee'],
        'free_delivery_above' => (float)$st['free_delivery_above'],
        'currency_symbol' => $st['currency_symbol'] ?: '₹',
        'product_count' => (int)$st['product_count'],
    ];
}

if ($lat !== null && $lng !== null) {
    usort($stores, fn($a, $b) => ($a['distance_km'] ?? 9999) <=> ($b['distance_km'] ?? 9999));
}

api_ok([
    'app' => APP_NAME,
    'count' => count($stores),
    'stores' => $stores,
]);
