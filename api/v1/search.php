<?php
/**
 * Aapnastore API v1 - Global Search Across Stores & Products
 */
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/security.php';

api_cors_headers();
$pdo = get_db();
api_rate_limit($pdo, 'v1_search', 180, 60);

$q = trim($_GET['q'] ?? '');
$city = trim($_GET['city'] ?? '');
if ($q === '') {
    api_error('Search query q is required', 400);
}

$like = '%' . $q . '%';
$storeSql = "SELECT id, subdomain, name, tagline, city, logo_url, store_category, delivery_time_tag, is_open
             FROM tenants
             WHERE is_active = 1 AND (name LIKE ? OR tagline LIKE ? OR store_category LIKE ?)";
$storeParams = [$like, $like, $like];
if ($city !== '') {
    $storeSql .= " AND LOWER(city) = LOWER(?)";
    $storeParams[] = $city;
}
$storeSql .= " ORDER BY id DESC LIMIT 20";
$stmtS = $pdo->prepare($storeSql);
$stmtS->execute($storeParams);
$stores = $stmtS->fetchAll(PDO::FETCH_ASSOC);

$prodSql = "SELECT p.id, p.tenant_id, p.name, p.price, p.mrp, p.unit, p.image_url, t.name AS store_name, t.city AS store_city
            FROM products p
            JOIN tenants t ON p.tenant_id = t.id
            WHERE t.is_active = 1 AND p.is_available = 1 AND (p.name LIKE ? OR p.description LIKE ?)";
$prodParams = [$like, $like];
if ($city !== '') {
    $prodSql .= " AND LOWER(t.city) = LOWER(?)";
    $prodParams[] = $city;
}
$prodSql .= " ORDER BY p.id DESC LIMIT 40";
$stmtP = $pdo->prepare($prodSql);
$stmtP->execute($prodParams);
$products = $stmtP->fetchAll(PDO::FETCH_ASSOC);

api_ok([
    'query' => $q,
    'stores' => $stores,
    'products' => $products,
]);
