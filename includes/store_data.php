<?php
/**
 * Galamaal.online - Shared Storefront Data Loader
 * Prepares all tenant context, catalogs, sections, offers, and settings
 * for either the default storefront or custom tenant themes.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/tenant.php';
require_once __DIR__ . '/helpers.php';

if (!isset($tenant) || !$tenant) {
    $tenant = resolve_tenant();
}
if (!$tenant) {
    $pdo = get_db();
    $tenant = $pdo->query("SELECT * FROM tenants WHERE id = 1 LIMIT 1")->fetch();
}

$isExpired = !empty($tenant['license_valid_until']) && (strtotime($tenant['license_valid_until']) < strtotime('today'));
if (empty($tenant['is_active']) || $isExpired) {
    require __DIR__ . '/../store/inactive.php';
    exit;
}

check_custom_domain_redirect($tenant);

$pdo = get_db();
$tenantId = (int)$tenant['id'];

// 1. Fetch Categories & Groups with counts
$groups = $pdo->query("SELECT g.*, COUNT(DISTINCT p.id) as product_count 
                       FROM `groups` g 
                       LEFT JOIN categories c ON c.group_id = g.id 
                       LEFT JOIN products p ON p.category_id = c.id AND p.is_available = 1
                       WHERE g.tenant_id = {$tenantId} 
                       GROUP BY g.id 
                       ORDER BY g.sort_order ASC, g.id ASC")->fetchAll();

$categories = $pdo->query("SELECT c.*, COUNT(DISTINCT p.id) as product_count 
                           FROM categories c 
                           LEFT JOIN products p ON p.category_id = c.id AND p.is_available = 1
                           WHERE c.tenant_id = {$tenantId} 
                           GROUP BY c.id 
                           ORDER BY c.sort_order ASC, c.id ASC")->fetchAll();

// 2. Fetch Products
$products = $pdo->query("SELECT p.*, c.name as category_name, c.group_id as group_id 
                         FROM products p 
                         LEFT JOIN categories c ON p.category_id = c.id 
                         WHERE p.tenant_id = {$tenantId} AND p.is_available = 1 
                         ORDER BY p.sort_order ASC, p.id DESC")->fetchAll();

// 3. Fetch Delivery Areas & Slots
$areas = $pdo->query("SELECT name, delivery_charge as charge, charge_type as chargeType FROM delivery_areas WHERE tenant_id = {$tenantId} AND is_active = 1")->fetchAll();
$deliveryAreasList = $pdo->query("SELECT * FROM delivery_areas WHERE tenant_id = {$tenantId} AND is_active = 1")->fetchAll();

// 4. Fetch active Home Sections with assigned products
$stmtHomeSec = $pdo->prepare("SELECT * FROM home_sections WHERE tenant_id = ? AND is_active = 1 ORDER BY id ASC");
$stmtHomeSec->execute([$tenantId]);
$rawHomeSections = $stmtHomeSec->fetchAll();

$homeSections = [];
foreach ($rawHomeSections as $hs) {
    $pids = array_filter(array_map('intval', explode(',', $hs['product_ids'] ?? '')));
    if (empty($pids)) continue;
    
    $inClause = implode(',', $pids);
    $stmtSecProds = $pdo->query("SELECT p.*, c.name as category_name 
                                  FROM products p 
                                  LEFT JOIN categories c ON p.category_id = c.id 
                                  WHERE p.id IN ($inClause) AND p.tenant_id = {$tenantId} AND p.is_available = 1");
    $secProdsMap = [];
    foreach ($stmtSecProds->fetchAll() as $sp) {
        $secProdsMap[$sp['id']] = $sp;
    }
    
    $orderedProds = [];
    foreach ($pids as $pid) {
        if (isset($secProdsMap[$pid])) {
            $orderedProds[] = $secProdsMap[$pid];
        }
    }
    
    if (!empty($orderedProds)) {
        $hs['products'] = $orderedProds;
        $homeSections[] = $hs;
    }
}

// Fallback: If no custom home sections are configured in admin, show active discounted/featured items
if (empty($homeSections)) {
    $stmtDiscounted = $pdo->query("SELECT p.*, c.name as category_name 
                                   FROM products p 
                                   LEFT JOIN categories c ON p.category_id = c.id 
                                   WHERE p.tenant_id = {$tenantId} AND p.mrp > p.price AND p.is_available = 1 
                                   ORDER BY ((p.mrp - p.price) / p.mrp) DESC LIMIT 10");
    $discProds = $stmtDiscounted ? $stmtDiscounted->fetchAll() : [];
    if (!empty($discProds)) {
        $homeSections[] = [
            'id' => 0,
            'title' => 'Featured Deals & Offers',
            'icon' => '⭐',
            'products' => $discProds
        ];
    }
}

// 5. Format MENU_ITEMS json
$menuItems = [];
foreach ($products as $p) {
    $prodImages = [];
    if (!empty($p['image_urls'])) {
        $decoded = json_decode($p['image_urls'], true);
        if (is_array($decoded)) $prodImages = $decoded;
    }
    if (empty($prodImages) && !empty($p['image_url'])) {
        $prodImages = [$p['image_url']];
    }
    $isOos = !(bool)$p['is_available'] || ((bool)$p['track_inventory'] && (int)$p['stock_qty'] <= 0);

    $menuItems[] = [
        'id' => (int)$p['id'],
        'name' => $p['name'],
        'price' => (float)$p['price'],
        'mrp' => !empty($p['mrp']) && $p['mrp'] > $p['price'] ? (float)$p['mrp'] : null,
        'description' => $p['description'] ?: '',
        'image' => $prodImages[0] ?? null,
        'images' => $prodImages,
        'video' => $p['video_url'] ?: null,
        'maxQty' => $p['max_qty_per_order'] ?: null,
        'trackInventory' => (bool)$p['track_inventory'],
        'stockQty' => (int)$p['stock_qty'],
        'outOfStock' => $isOos,
        'stockNote' => ((bool)$p['track_inventory'] && (int)$p['stock_qty'] <= 5 && (int)$p['stock_qty'] > 0) ? "Only {$p['stock_qty']} left" : null,
        'category_id' => (int)$p['category_id'],
        'category' => $p['category_name'] ?: '',
        'group_id' => (int)($p['group_id'] ?? 0),
        'subscribable' => !empty($p['is_subscribable'])
    ];
}

// 6. Kitchen Config
$areas = $pdo->query("SELECT name, delivery_charge as charge, charge_type as chargeType FROM delivery_areas WHERE tenant_id = {$tenantId} AND is_active = 1")->fetchAll();
$kitchenConfig = [
    'whatsappNumber' => preg_replace('/[^0-9]/', '', $tenant['whatsapp_number']),
    'subdomain' => $tenant['subdomain'] ?? '',
    'siteName' => $tenant['name'],
    'currency' => $tenant['currency_symbol'] ?: '₹',
    'minOrder' => (float)$tenant['min_order_amount'],
    'courierCharge' => (float)($tenant['ecom_courier_charge'] ?? 60),
    'deliveryFee' => (float)$tenant['default_delivery_fee'],
    'freeDeliveryAbove' => (float)$tenant['free_delivery_above'],
    'deliveryAreas' => $areas,
    'gstMode' => $tenant['gst_mode'] ?: 'inclusive',
    'gstPercent' => (float)$tenant['gst_percent'],
    'enabledModes' => ['delivery', 'pickup', 'ecom'],
    'shopOpen' => ['open' => true, 'message' => null, 'open_time' => null, 'close_time' => null]
];

// 7. Dynamic Active Offers
$offers = [];
$stmtActiveOffers = $pdo->prepare("SELECT o.*, p1.price as bogo_item_price FROM offers o LEFT JOIN products p1 ON o.bogo_item_id = p1.id WHERE o.tenant_id = ? AND o.is_active = 1 AND (o.valid_until IS NULL OR o.valid_until >= CURRENT_DATE)");
$stmtActiveOffers->execute([$tenantId]);
foreach ($stmtActiveOffers->fetchAll() as $of) {
    $offers[] = [
        'type' => $of['type'],
        'title' => $of['title'],
        'min_order_amount' => $of['min_order_amount'] > 0 ? (float)$of['min_order_amount'] : null,
        'bogo_item_id' => $of['bogo_item_id'] ? (int)$of['bogo_item_id'] : null,
        'bogo_item_price' => (float)($of['bogo_item_price'] ?? 0),
        'free_item_id' => $of['free_item_id'] ? (int)$of['free_item_id'] : null
    ];
}

$stmtTopTier = $pdo->prepare("SELECT * FROM reward_tiers WHERE tenant_id = ? AND is_active = 1 ORDER BY min_order_amount ASC");
$stmtTopTier->execute([$tenantId]);
foreach ($stmtTopTier->fetchAll() as $tr) {
    $discStr = $tr['discount_type'] === 'flat' ? '₹' . number_format($tr['discount_value'], 2) : $tr['discount_value'] . '%';
    $offers[] = [
        'type' => 'auto_reward',
        'title' => 'Spend ₹' . number_format($tr['min_order_amount'], 2) . ', get ' . $discStr . ' off your next order!',
        'min_order_amount' => (float)$tr['min_order_amount']
    ];
}

// 8. Promo Strip Items
$promoStripItems = [];
$stmtPromoBogo = $pdo->prepare("SELECT o.*, p.name as bogo_item_name 
                                FROM offers o 
                                LEFT JOIN products p ON o.bogo_item_id = p.id 
                                WHERE o.tenant_id = ? AND o.type = 'bogo' AND o.is_active = 1 
                                  AND (o.valid_until IS NULL OR o.valid_until >= CURRENT_DATE) 
                                LIMIT 1");
$stmtPromoBogo->execute([$tenantId]);
$promoBogo = $stmtPromoBogo->fetch(PDO::FETCH_ASSOC);
if ($promoBogo) {
    $bogoItemName = $promoBogo['bogo_item_name'] ?: $promoBogo['title'];
    $promoStripItems[] = "🎉 Buy 1 Get 1 Free: " . htmlspecialchars($bogoItemName);
}

$stmtPromoTier = $pdo->prepare("SELECT * FROM reward_tiers WHERE tenant_id = ? AND is_active = 1 ORDER BY min_order_amount ASC LIMIT 1");
$stmtPromoTier->execute([$tenantId]);
$promoTier = $stmtPromoTier->fetch(PDO::FETCH_ASSOC);
if ($promoTier) {
    $discStr = $promoTier['discount_type'] === 'flat' ? '₹' . number_format($promoTier['discount_value'], 2) : $promoTier['discount_value'] . '%';
    $promoStripItems[] = "🏆 Spend ₹" . number_format($promoTier['min_order_amount'], 2) . ", get " . $discStr . " off your next order!";
}

$stmtPromoCoupons = $pdo->prepare("SELECT * FROM coupons WHERE tenant_id = ? AND is_active = 1 
                                   AND (valid_until IS NULL OR valid_until >= CURRENT_DATE) 
                                   ORDER BY id DESC LIMIT 2");
$stmtPromoCoupons->execute([$tenantId]);
$promoCoupons = $stmtPromoCoupons->fetchAll(PDO::FETCH_ASSOC);
foreach ($promoCoupons as $pc) {
    $discStr = $pc['discount_type'] === 'flat' ? '₹' . number_format($pc['discount_value'], 2) : $pc['discount_value'] . '%';
    $minStr = $pc['min_order_amount'] > 0 ? " (Min order ₹" . number_format($pc['min_order_amount'], 0) . ")" : "";
    $promoStripItems[] = "🎟️ Use code " . htmlspecialchars($pc['code']) . " for " . $discStr . " OFF" . $minStr;
}

$stmtPromoFree = $pdo->prepare("SELECT o.*, p.name as free_item_name 
                                FROM offers o 
                                LEFT JOIN products p ON o.free_item_id = p.id 
                                WHERE o.tenant_id = ? AND o.type = 'free_item' AND o.is_active = 1 
                                  AND (o.valid_until IS NULL OR o.valid_until >= CURRENT_DATE) 
                                LIMIT 1");
$stmtPromoFree->execute([$tenantId]);
$promoFree = $stmtPromoFree->fetch(PDO::FETCH_ASSOC);
if ($promoFree) {
    $freeItemName = $promoFree['free_item_name'] ?: $promoFree['title'];
    $promoStripItems[] = "🎁 Free " . htmlspecialchars($freeItemName) . " on orders over ₹" . number_format($promoFree['min_order_amount'], 2);
}

$stmtPromoOffers = $pdo->prepare("SELECT * FROM offers WHERE tenant_id = ? AND is_active = 1 
                                  AND type NOT IN ('bogo', 'free_item') 
                                  AND (valid_until IS NULL OR valid_until >= CURRENT_DATE) 
                                  ORDER BY id DESC LIMIT 2");
$stmtPromoOffers->execute([$tenantId]);
$promoOffers = $stmtPromoOffers->fetchAll(PDO::FETCH_ASSOC);
foreach ($promoOffers as $po) {
    if (!empty($po['code'])) {
        $discStr = $po['discount_type'] === 'flat' ? '₹' . number_format($po['discount_value'], 2) : $po['discount_value'] . '%';
        $minStr = $po['min_order_amount'] > 0 ? " (Min order ₹" . number_format($po['min_order_amount'], 0) . ")" : "";
        $promoStripItems[] = "🎉 " . htmlspecialchars($po['title'] ?: "Use code " . $po['code'] . " for " . $discStr . " OFF" . $minStr);
    } elseif (!empty($po['title'])) {
        $promoStripItems[] = "🎉 " . htmlspecialchars($po['title']);
    }
}

if (empty($promoStripItems)) {
    $promoStripItems[] = "🎉 Welcome to " . htmlspecialchars($tenant['name']);
    $promoStripItems[] = "🚚 Fast delivery in " . htmlspecialchars($tenant['city'] ?: 'Guwahati');
}

// 9. Banners
$banners = [];
if (!empty($tenant['banner_images'])) {
    $decoded = json_decode($tenant['banner_images'], true);
    if (is_array($decoded)) $banners = $decoded;
}
$slideCount = 1 + count($banners) + (!empty($promoBogo) ? 1 : 0) + (!empty($promoTier) ? 1 : 0);

// 10. Search Placeholders
$searchPlaceholders = [
    "Search for Joha rice, Purabi milk, Assam tea…",
    "Search fresh local fruits & vegetables…",
    "Search daily dairy, bread & farm eggs…",
    "Search spices, mustard oil & pulses…",
    "Search snacks, biscuits & beverages…"
];
if (!empty($tenant['search_placeholders'])) {
    $decodedPlaceholders = json_decode($tenant['search_placeholders'], true);
    if (is_array($decodedPlaceholders) && !empty($decodedPlaceholders)) {
        $cleanPlaceholders = array_values(array_filter(array_map('trim', $decodedPlaceholders)));
        if (!empty($cleanPlaceholders)) {
            $searchPlaceholders = $cleanPlaceholders;
        }
    }
}
$firstPlaceholder = !empty($searchPlaceholders[0]) ? $searchPlaceholders[0] : 'Search for products…';

// 11. Footer links
$footerLinks = $pdo->query("SELECT * FROM footer_links WHERE tenant_id = {$tenantId} AND active = 1 ORDER BY sort_order ASC, id ASC")->fetchAll();

