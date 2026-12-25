<?php
/**
 * Aapnastore - Single Unified Multi-Vendor Marketplace Storefront
 * Vendors do NOT have separate storefronts; all active stores are browsed & ordered here.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/commission.php';
require_once __DIR__ . '/includes/security.php';

$pdo = get_db();
$selectedStoreId = (int)($_GET['store_id'] ?? 0);
$q = trim($_GET['q'] ?? '');
$cityFilter = trim($_GET['city'] ?? '');
$categoryFilter = trim($_GET['cat'] ?? '');
$userLat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float)$_GET['lat'] : null;
$userLng = isset($_GET['lng']) && is_numeric($_GET['lng']) ? (float)$_GET['lng'] : null;

$custSession = $_SESSION['aapnastore_customer'] ?? null;
$savedAddresses = [];
if (!empty($custSession['id'])) {
    $stmtAddr = $pdo->prepare("SELECT * FROM customer_addresses WHERE customer_id = ? ORDER BY is_default DESC, id DESC");
    $stmtAddr->execute([(int)$custSession['id']]);
    $savedAddresses = $stmtAddr->fetchAll(PDO::FETCH_ASSOC);
}

// Fetch all active stores
$stores = $pdo->query("SELECT t.*, (SELECT COUNT(*) FROM products p WHERE p.tenant_id = t.id AND p.is_available = 1) AS product_count
                       FROM tenants t
                       WHERE t.is_active = 1
                       ORDER BY t.id DESC")->fetchAll(PDO::FETCH_ASSOC);

// Distinct cities & categories for filters
$cities = [];
$storeCategories = [];
foreach ($stores as &$st) {
    if (!empty($st['city'])) {
        $cities[$st['city']] = true;
    }
    $sc = $st['store_category'] ?: 'General';
    $storeCategories[$sc] = true;
    $acceptInfo = is_store_accepting_orders($st);
    $st['_accepting'] = $acceptInfo['ok'];
    $st['_status_reason'] = $acceptInfo['reason'];
    if ($userLat !== null && $userLng !== null && !empty($st['lat']) && !empty($st['lng'])) {
        $st['_distance_km'] = haversine_km($userLat, $userLng, (float)$st['lat'], (float)$st['lng']);
    } else {
        $st['_distance_km'] = null;
    }
}
unset($st);

// Filter stores for marketplace home view
$filteredStores = array_values(array_filter($stores, function ($st) use ($q, $cityFilter, $categoryFilter, $userLat, $userLng) {
    if ($cityFilter !== '' && strcasecmp((string)$st['city'], $cityFilter) !== 0) {
        return false;
    }
    if ($categoryFilter !== '' && strcasecmp((string)($st['store_category'] ?: 'General'), $categoryFilter) !== 0) {
        return false;
    }
    if ($userLat !== null && $userLng !== null && $st['_distance_km'] !== null) {
        $rad = (float)($st['service_radius_km'] ?? 15);
        if ($rad > 0 && $st['_distance_km'] > $rad) {
            return false;
        }
    }
    if ($q !== '') {
        $hay = strtolower($st['name'] . ' ' . $st['tagline'] . ' ' . $st['city'] . ' ' . ($st['store_category'] ?? ''));
        if (!str_contains($hay, strtolower($q))) {
            return false;
        }
    }
    return true;
}));

if ($userLat !== null && $userLng !== null) {
    usort($filteredStores, fn($a, $b) => ($a['_distance_km'] ?? 9999) <=> ($b['_distance_km'] ?? 9999));
}

// Global product search when $q is given on home view
$matchingProducts = [];
if ($selectedStoreId === 0 && $q !== '') {
    $stmtSearch = $pdo->prepare("SELECT p.id, p.tenant_id, p.name, p.price, p.mrp, p.unit, p.image_url, t.name AS store_name, t.city AS store_city
                                 FROM products p
                                 JOIN tenants t ON p.tenant_id = t.id
                                 WHERE t.is_active = 1 AND p.is_available = 1 AND (p.name LIKE ? OR p.description LIKE ?)
                                 ORDER BY p.id DESC LIMIT 24");
    $like = '%' . $q . '%';
    $stmtSearch->execute([$like, $like]);
    $matchingProducts = $stmtSearch->fetchAll(PDO::FETCH_ASSOC);
}

$activeStore = null;
$storeCategoriesList = [];
$storeProducts = [];
$storeAreas = [];
$storeSlots = [];
$storeCoupons = [];
$storeOffers = [];

if ($selectedStoreId > 0) {
    foreach ($stores as $st) {
        if ((int)$st['id'] === $selectedStoreId) {
            $activeStore = $st;
            break;
        }
    }
    if ($activeStore) {
        $stmtCats = $pdo->prepare("SELECT c.* FROM categories c WHERE c.tenant_id = ? ORDER BY c.sort_order ASC, c.id ASC");
        $stmtCats->execute([$selectedStoreId]);
        $storeCategoriesList = $stmtCats->fetchAll(PDO::FETCH_ASSOC);

        $stmtProds = $pdo->prepare("SELECT p.*, c.name AS category_name FROM products p LEFT JOIN categories c ON p.category_id = c.id WHERE p.tenant_id = ? AND p.is_available = 1 ORDER BY p.sort_order ASC, p.id DESC");
        $stmtProds->execute([$selectedStoreId]);
        $storeProducts = $stmtProds->fetchAll(PDO::FETCH_ASSOC);

        $stmtAreas = $pdo->prepare("SELECT * FROM delivery_areas WHERE tenant_id = ? AND is_active = 1 ORDER BY id ASC");
        $stmtAreas->execute([$selectedStoreId]);
        $storeAreas = $stmtAreas->fetchAll(PDO::FETCH_ASSOC);

        $stmtSlots = $pdo->prepare("SELECT * FROM delivery_slots WHERE tenant_id = ? AND is_active = 1 ORDER BY id ASC");
        $stmtSlots->execute([$selectedStoreId]);
        $storeSlots = $stmtSlots->fetchAll(PDO::FETCH_ASSOC);

        $stmtCoupons = $pdo->prepare("SELECT code, discount_type, discount_value, min_order_amount FROM coupons WHERE tenant_id = ? AND is_active = 1 AND (valid_until IS NULL OR valid_until >= CURRENT_DATE) ORDER BY id DESC LIMIT 4");
        $stmtCoupons->execute([$selectedStoreId]);
        $storeCoupons = $stmtCoupons->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $activeStore ? htmlspecialchars($activeStore['name']) . ' — ' : '' ?><?= APP_NAME ?> Marketplace</title>
  <link rel="manifest" href="/manifest.php">
  <meta name="theme-color" content="#087A2E">
  <style>
    :root { --brand:#0C9C2E; --brand-dark:#087A2E; --accent:#FFD000; --bg:#f8fafc; --card:#ffffff; --text:#0f172a; --muted:#64748b; --border:#e2e8f0; }
    * { box-sizing:border-box; }
    body { margin:0; font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif; background:var(--bg); color:var(--text); }
    header { background:var(--brand-dark); color:#fff; padding:12px 18px; position:sticky; top:0; z-index:40; box-shadow:0 4px 14px rgba(0,0,0,0.12); }
    .wrap { max-width:1200px; margin:0 auto; }
    .head-row { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; }
    .brand { font-size:1.3rem; font-weight:900; color:#fff; text-decoration:none; display:flex; align-items:center; gap:8px; }
    .brand span { color:var(--accent); font-size:0.76rem; font-weight:700; }
    .nav-links { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
    .nav-links a, .nav-links button { color:#fff; text-decoration:none; font-size:0.82rem; font-weight:600; padding:7px 11px; border-radius:8px; background:rgba(255,255,255,0.13); border:none; cursor:pointer; }
    .nav-links .cart-btn { background:var(--accent); color:#111; font-weight:800; }

    .hero { background:linear-gradient(135deg,#087A2E,#16a34a); color:#fff; padding:26px 22px; border-radius:18px; margin:16px auto; }
    .hero h1 { margin:0 0 8px; font-size:1.75rem; }
    .hero p { margin:0 0 16px; opacity:0.92; max-width:700px; }
    .search-bar { display:flex; gap:8px; flex-wrap:wrap; background:rgba(255,255,255,0.14); padding:10px; border-radius:12px; }
    .search-bar input, .search-bar select { padding:10px 12px; border-radius:8px; border:none; font-size:0.92rem; }
    .search-bar input { flex:1; min-width:200px; }

    .cat-pills { display:flex; gap:8px; flex-wrap:wrap; margin:14px 0; }
    .pill { padding:7px 14px; border-radius:999px; background:#fff; border:1px solid var(--border); color:var(--text); text-decoration:none; font-size:0.84rem; font-weight:600; cursor:pointer; }
    .pill.active { background:var(--brand-dark); color:#fff; border-color:var(--brand-dark); }

    .grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(240px,1fr)); gap:16px; margin:16px 0 36px; }
    .card { background:var(--card); border:1px solid var(--border); border-radius:14px; overflow:hidden; display:flex; flex-direction:column; box-shadow:0 2px 8px rgba(0,0,0,0.04); position:relative; }
    .card img { width:100%; height:158px; object-fit:cover; background:#f1f5f9; cursor:pointer; }
    .card-body { padding:14px; flex:1; display:flex; flex-direction:column; gap:6px; }
    .card-title { font-weight:800; font-size:1rem; cursor:pointer; }
    .card-meta { font-size:0.8rem; color:var(--muted); }
    .badge-off { position:absolute; top:10px; left:10px; background:#dc2626; color:#fff; font-size:0.72rem; font-weight:800; padding:3px 8px; border-radius:999px; }
    .badge-status { display:inline-block; padding:2px 8px; border-radius:999px; font-size:0.72rem; font-weight:700; }
    .b-open { background:#dcfce7; color:#166534; }
    .b-closed { background:#fee2e2; color:#991b1b; }

    .btn { display:inline-flex; align-items:center; justify-content:center; gap:6px; background:var(--brand); color:#fff; border:none; border-radius:8px; padding:9px 14px; font-weight:700; text-decoration:none; cursor:pointer; font-size:0.88rem; }
    .btn:hover { background:var(--brand-dark); }
    .btn:disabled { background:#cbd5e1; color:#64748b; cursor:not-allowed; }
    .btn-ghost { background:#f1f5f9; color:#0f172a; }
    .price-row { display:flex; align-items:center; gap:8px; margin-top:auto; padding-top:4px; }
    .price { font-weight:900; font-size:1.05rem; color:var(--brand-dark); }
    .mrp { text-decoration:line-through; color:var(--muted); font-size:0.84rem; }
    .stepper { display:flex; align-items:center; justify-content:space-between; border:1px solid var(--brand); border-radius:8px; overflow:hidden; margin-top:8px; }
    .stepper button { background:var(--brand); color:#fff; border:none; padding:8px 14px; font-weight:900; cursor:pointer; font-size:1rem; }
    .stepper span { font-weight:800; padding:0 10px; }

    .store-banner { background:#fff; border:1px solid var(--border); border-radius:16px; padding:18px; margin:16px 0; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:14px; }
    .promo-strip { display:flex; gap:8px; flex-wrap:wrap; margin-bottom:14px; }
    .promo-chip { background:#fef3c7; border:1px dashed #d97706; color:#92400e; padding:5px 12px; border-radius:999px; font-size:0.8rem; font-weight:700; cursor:pointer; }

    .modal { display:none; position:fixed; inset:0; background:rgba(0,0,0,0.58); z-index:60; align-items:center; justify-content:center; padding:16px; }
    .modal.open { display:flex; }
    .modal-box { background:#fff; width:100%; max-width:480px; border-radius:16px; padding:20px; max-height:90vh; overflow-y:auto; }
    .fg { margin-bottom:11px; }
    .fg label { display:block; font-size:0.78rem; font-weight:700; margin-bottom:4px; color:var(--muted); text-transform:uppercase; }
    .fg input, .fg select, .fg textarea { width:100%; padding:9px 11px; border:1px solid var(--border); border-radius:8px; font-size:0.92rem; }
    .tot-row { display:flex; justify-content:space-between; padding:4px 0; font-size:0.9rem; }
    .tot-grand { border-top:1px solid var(--border); margin-top:6px; padding-top:8px; font-weight:900; font-size:1.05rem; }
  </style>
</head>
<body>
<header>
  <div class="wrap head-row">
    <a href="/" class="brand">🛍️ <?= APP_NAME ?> <span>Web · Android · iOS</span></a>
    <div class="nav-links">
      <a href="/order.php">📦 Track Order</a>
      <?php if ($custSession): ?>
        <a href="/customer/index.php">👤 <?= htmlspecialchars(explode(' ', $custSession['name'])[0]) ?></a>
      <?php else: ?>
        <a href="/customer/login.php">👤 Login / Register</a>
      <?php endif; ?>
      <a href="/admin/login.php">Vendor Admin</a>
      <a href="/agent/login.php">Rider Login</a>
      <a href="/superadmin/">SuperAdmin</a>
      <button type="button" class="cart-btn" onclick="openCart()">🛒 Cart (<span id="cartCount">0</span>)</button>
    </div>
  </div>
</header>

<main class="wrap" style="padding:0 16px 40px;">
  <?php if (!$activeStore): ?>
    <section class="hero">
      <h1>Shop Local Stores in One Unified App</h1>
      <p>Fresh groceries, meals, pharmacy &amp; daily essentials from trusted local vendors — zero markup, fast local &amp; platform-fleet delivery.</p>
      <form method="get" class="search-bar" id="homeSearchForm">
        <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Search stores or products (e.g. Joha rice, Paneer, Mart)...">
        <select name="city">
          <option value="">All Cities</option>
          <?php foreach (array_keys($cities) as $cName): ?>
            <option value="<?= htmlspecialchars($cName) ?>" <?= strcasecmp($cityFilter, $cName) === 0 ? 'selected' : '' ?>><?= htmlspecialchars($cName) ?></option>
          <?php endforeach; ?>
        </select>
        <input type="hidden" name="lat" id="gpsLat" value="<?= $userLat !== null ? htmlspecialchars((string)$userLat) : '' ?>">
        <input type="hidden" name="lng" id="gpsLng" value="<?= $userLng !== null ? htmlspecialchars((string)$userLng) : '' ?>">
        <button type="button" class="btn" style="background:#0f172a;" onclick="useMyLocation()">📍 Near Me</button>
        <button type="submit" class="btn" style="background:var(--accent);color:#111;">Search</button>
      </form>
    </section>

    <div class="cat-pills">
      <a href="/<?= $q !== '' ? '?q=' . urlencode($q) : '' ?>" class="pill <?= $categoryFilter === '' ? 'active' : '' ?>">All Categories</a>
      <?php foreach (array_keys($storeCategories) as $sc): ?>
        <a href="/?cat=<?= urlencode($sc) ?><?= $cityFilter ? '&city=' . urlencode($cityFilter) : '' ?>" class="pill <?= strcasecmp($categoryFilter, $sc) === 0 ? 'active' : '' ?>"><?= htmlspecialchars($sc) ?></a>
      <?php endforeach; ?>
    </div>

    <?php if (!empty($matchingProducts)): ?>
      <h2>Matching Products (<?= count($matchingProducts) ?>)</h2>
      <div class="grid">
        <?php foreach ($matchingProducts as $mp): ?>
          <div class="card">
            <img src="<?= htmlspecialchars($mp['image_url'] ?: '/uploads/demo_logo.jpg') ?>" alt="<?= htmlspecialchars($mp['name']) ?>">
            <div class="card-body">
              <div class="card-meta">🏪 <?= htmlspecialchars($mp['store_name']) ?> &bull; <?= htmlspecialchars($mp['store_city']) ?></div>
              <div class="card-title"><?= htmlspecialchars($mp['name']) ?></div>
              <div class="price-row"><span class="price">₹<?= number_format((float)$mp['price'], 2) ?></span></div>
              <a href="/?store_id=<?= (int)$mp['tenant_id'] ?>" class="btn" style="margin-top:8px;">Open Store →</a>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <h2 style="margin:12px 0;">Nearby &amp; Active Stores (<?= count($filteredStores) ?>)</h2>
    <?php if (empty($filteredStores)): ?>
      <div class="card" style="padding:28px;text-align:center;">
        <h3>No matching stores found</h3>
        <p class="card-meta">Try clearing your filters or onboard a store in <a href="/superadmin/provision.php">SuperAdmin → Onboard Vendor</a>.</p>
      </div>
    <?php else: ?>
      <div class="grid">
        <?php foreach ($filteredStores as $st): ?>
          <div class="card">
            <img src="<?= htmlspecialchars($st['logo_url'] ?: '/uploads/demo_logo.jpg') ?>" alt="<?= htmlspecialchars($st['name']) ?>" onclick="location.href='/?store_id=<?= (int)$st['id'] ?>'">
            <div class="card-body">
              <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">
                <span class="card-meta"><?= htmlspecialchars($st['store_category'] ?: 'General') ?></span>
                <span class="badge-status <?= $st['_accepting'] ? 'b-open' : 'b-closed' ?>">
                  <?= $st['_accepting'] ? 'Open' : 'Paused/Closed' ?>
                </span>
              </div>
              <div class="card-title" onclick="location.href='/?store_id=<?= (int)$st['id'] ?>'"><?= htmlspecialchars($st['name']) ?></div>
              <div class="card-meta">
                📍 <?= htmlspecialchars($st['city']) ?>
                <?php if ($st['_distance_km'] !== null): ?> &bull; <strong><?= number_format($st['_distance_km'], 1) ?> km</strong><?php endif; ?>
                &bull; ⚡ <?= htmlspecialchars($st['delivery_time_tag'] ?: '15-30 Mins') ?>
              </div>
              <div class="card-meta"><?= (int)$st['product_count'] ?> products &bull; Delivery ₹<?= number_format((float)$st['default_delivery_fee'], 0) ?></div>
              <a href="/?store_id=<?= (int)$st['id'] ?>" class="btn" style="margin-top:auto;">Browse Store →</a>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

  <?php else: ?>
    <div style="margin:16px 0 8px;">
      <a href="/" style="color:var(--brand-dark);font-weight:700;text-decoration:none;">← Back to All Stores</a>
    </div>

    <div class="store-banner">
      <div style="display:flex;align-items:center;gap:14px;">
        <img src="<?= htmlspecialchars($activeStore['logo_url'] ?: '/uploads/demo_logo.jpg') ?>" alt="" style="width:64px;height:64px;border-radius:12px;object-fit:cover;border:1px solid var(--border);">
        <div>
          <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <h1 style="margin:0;font-size:1.5rem;"><?= htmlspecialchars($activeStore['name']) ?></h1>
            <span class="badge-status <?= $activeStore['_accepting'] ? 'b-open' : 'b-closed' ?>">
              <?= $activeStore['_accepting'] ? '🟢 Accepting Orders' : '🔴 Closed / Paused' ?>
            </span>
          </div>
          <div class="card-meta" style="margin-top:4px;">
            📍 <?= htmlspecialchars($activeStore['city']) ?> &bull; ⚡ <?= htmlspecialchars($activeStore['delivery_time_tag'] ?: '15-30 Mins') ?>
            &bull; Delivery ₹<?= number_format((float)$activeStore['default_delivery_fee'], 0) ?>
            <?php if ((float)$activeStore['free_delivery_above'] > 0): ?>
              (Free above ₹<?= number_format((float)$activeStore['free_delivery_above'], 0) ?>)
            <?php endif; ?>
            <?php if ((float)$activeStore['min_order_amount'] > 0): ?>
              &bull; Min ₹<?= number_format((float)$activeStore['min_order_amount'], 0) ?>
            <?php endif; ?>
          </div>
          <?php if (!$activeStore['_accepting']): ?>
            <div style="color:#dc2626;font-size:0.84rem;font-weight:700;margin-top:4px;"><?= htmlspecialchars($activeStore['_status_reason']) ?></div>
          <?php endif; ?>
        </div>
      </div>
      <div style="min-width:240px;">
        <input type="search" id="storeSearch" placeholder="🔍 Search in this store..." oninput="filterStoreProducts()" style="width:100%;padding:10px 12px;border:1px solid var(--border);border-radius:10px;">
      </div>
    </div>

    <?php if (!empty($storeCoupons)): ?>
      <div class="promo-strip">
        <?php foreach ($storeCoupons as $cp): ?>
          <span class="promo-chip" onclick="copyCoupon('<?= htmlspecialchars($cp['code']) ?>')" title="Click to apply in cart">
            🎟️ <?= htmlspecialchars($cp['code']) ?>: <?= $cp['discount_type'] === 'percent' ? $cp['discount_value'] . '% OFF' : '₹' . number_format((float)$cp['discount_value'], 0) . ' OFF' ?>
            <?= $cp['min_order_amount'] > 0 ? ' (Min ₹' . number_format((float)$cp['min_order_amount'], 0) . ')' : '' ?>
          </span>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if (!empty($storeCategoriesList)): ?>
      <div class="cat-pills" id="storeCatPills">
        <button type="button" class="pill active" onclick="setCatFilter(0, this)">All (<?= count($storeProducts) ?>)</button>
        <?php foreach ($storeCategoriesList as $sc): ?>
          <button type="button" class="pill" onclick="setCatFilter(<?= (int)$sc['id'] ?>, this)"><?= htmlspecialchars($sc['name']) ?></button>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <div class="grid" id="storeProductGrid">
      <?php foreach ($storeProducts as $p):
        $oos = !empty($p['track_inventory']) && (int)$p['stock_qty'] <= 0;
        $discPct = (!empty($p['mrp']) && $p['mrp'] > $p['price']) ? (int)round(($p['mrp'] - $p['price']) / $p['mrp'] * 100) : 0;
        $imgs = [];
        if (!empty($p['image_urls'])) {
            $d = json_decode($p['image_urls'], true);
            if (is_array($d)) $imgs = $d;
        }
        if (empty($imgs)) $imgs = [$p['image_url'] ?: '/uploads/demo_logo.jpg'];
        $pData = [
            'id' => (int)$p['id'],
            'name' => $p['name'],
            'description' => $p['description'] ?? '',
            'price' => (float)$p['price'],
            'mrp' => (float)($p['mrp'] ?? 0),
            'unit' => $p['unit'] ?: 'pack',
            'category' => $p['category_name'] ?: 'General',
            'images' => $imgs,
            'track_inventory' => !empty($p['track_inventory']),
            'stock_qty' => (int)$p['stock_qty'],
            'oos' => $oos,
        ];
      ?>
        <div class="card prod-card" data-cat-id="<?= (int)$p['category_id'] ?>" data-name="<?= strtolower(htmlspecialchars($p['name'] . ' ' . ($p['category_name'] ?? ''))) ?>">
          <?php if ($discPct > 0): ?><span class="badge-off"><?= $discPct ?>% OFF</span><?php endif; ?>
          <img src="<?= htmlspecialchars($imgs[0]) ?>" alt="<?= htmlspecialchars($p['name']) ?>" onclick='openQuickView(<?= json_encode($pData, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
          <div class="card-body">
            <div class="card-meta"><?= htmlspecialchars($p['category_name'] ?: 'General') ?> &bull; <?= htmlspecialchars($p['unit'] ?: 'pack') ?></div>
            <div class="card-title" onclick='openQuickView(<?= json_encode($pData, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'><?= htmlspecialchars($p['name']) ?></div>
            <?php if ($oos): ?>
              <div style="color:#dc2626;font-size:0.78rem;font-weight:700;">Out of stock</div>
            <?php elseif (!empty($p['track_inventory']) && (int)$p['stock_qty'] <= 5): ?>
              <div style="color:#d97706;font-size:0.78rem;font-weight:700;">Only <?= (int)$p['stock_qty'] ?> left</div>
            <?php endif; ?>
            <div class="price-row">
              <span class="price">₹<?= number_format((float)$p['price'], 2) ?></span>
              <?php if (!empty($p['mrp']) && $p['mrp'] > $p['price']): ?>
                <span class="mrp">₹<?= number_format((float)$p['mrp'], 2) ?></span>
              <?php endif; ?>
            </div>
            <div class="prod-ctrl" data-prod-id="<?= (int)$p['id'] ?>" data-prod-name="<?= htmlspecialchars($p['name']) ?>" data-prod-price="<?= (float)$p['price'] ?>" data-oos="<?= $oos ? '1' : '0' ?>"></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>

<!-- Product Quick-View Modal -->
<div class="modal" id="quickViewModal">
  <div class="modal-box">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
      <strong id="qvCat" style="font-size:0.8rem;color:var(--muted);text-transform:uppercase;"></strong>
      <button type="button" onclick="closeQuickView()" style="border:none;background:none;font-size:1.2rem;cursor:pointer;">✕</button>
    </div>
    <img id="qvImg" src="" alt="" style="width:100%;height:220px;object-fit:cover;border-radius:12px;background:#f1f5f9;">
    <div id="qvThumbs" style="display:flex;gap:8px;margin-top:8px;"></div>
    <h3 id="qvName" style="margin:12px 0 4px;"></h3>
    <div id="qvPrice" style="font-size:1.15rem;font-weight:900;color:var(--brand-dark);"></div>
    <p id="qvDesc" style="color:var(--muted);font-size:0.88rem;line-height:1.5;"></p>
    <div id="qvAction"></div>
  </div>
</div>

<!-- Checkout & Cart Modal -->
<div class="modal" id="cartModal">
  <div class="modal-box">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
      <h3 style="margin:0;">🛒 Checkout — <span id="cartStoreTitle">Cart</span></h3>
      <button type="button" onclick="closeCart()" style="border:none;background:none;font-size:1.2rem;cursor:pointer;">✕</button>
    </div>
    <div id="cartLines" style="margin-bottom:12px;"></div>

    <div id="checkoutFields">
      <div class="fg">
        <label>Fulfillment</label>
        <select id="cType" onchange="recalcTotals()">
          <option value="delivery">🛵 Delivery</option>
          <option value="pickup">🥡 Store Pickup</option>
        </select>
      </div>
      <?php if (!empty($savedAddresses)): ?>
        <div class="fg">
          <label>Saved Address</label>
          <select id="cSavedAddr" onchange="pickSavedAddress(this)">
            <option value="">— Enter manually or pick saved —</option>
            <?php foreach ($savedAddresses as $sa): ?>
              <option value="<?= htmlspecialchars($sa['address_line']) ?>" data-area="<?= htmlspecialchars($sa['area_name']) ?>" data-pin="<?= htmlspecialchars($sa['pincode']) ?>">
                <?= htmlspecialchars($sa['label'] . ': ' . $sa['address_line']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>
      <div class="fg"><label>Your Name *</label><input type="text" id="cName" value="<?= htmlspecialchars($custSession['name'] ?? '') ?>" required></div>
      <div class="fg"><label>Mobile Number (10 digits) *</label><input type="tel" id="cPhone" maxlength="10" value="<?= htmlspecialchars($custSession['phone'] ?? '') ?>" required></div>
      <div id="delivBlock">
        <?php if (!empty($storeAreas)): ?>
          <div class="fg">
            <label>Delivery Area</label>
            <select id="cArea" onchange="recalcTotals()">
              <option value="" data-type="standard" data-charge="0">— Standard Area —</option>
              <?php foreach ($storeAreas as $ar): ?>
                <option value="<?= htmlspecialchars($ar['name']) ?>" data-type="<?= htmlspecialchars($ar['charge_type'] ?? 'fixed') ?>" data-charge="<?= (float)$ar['delivery_charge'] ?>">
                  <?= htmlspecialchars($ar['name']) ?> (<?= ($ar['charge_type'] ?? 'fixed') === 'fixed' ? '₹' . number_format((float)$ar['delivery_charge'], 0) : 'Standard' ?>)
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
        <?php if (!empty($storeSlots)): ?>
          <div class="fg">
            <label>Delivery Time Slot</label>
            <select id="cSlot">
              <option value="">As soon as possible</option>
              <?php foreach ($storeSlots as $sl): ?>
                <option value="<?= (int)$sl['id'] ?>"><?= htmlspecialchars($sl['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
        <div class="fg"><label>Delivery Address *</label><textarea id="cAddr" rows="2" required><?= !empty($savedAddresses[0]) ? htmlspecialchars($savedAddresses[0]['address_line']) : '' ?></textarea></div>
      </div>

      <div class="fg">
        <label>Promo / Coupon Code</label>
        <div style="display:flex;gap:8px;">
          <input type="text" id="cCoupon" placeholder="Enter coupon code" style="text-transform:uppercase;">
          <button type="button" class="btn btn-ghost" onclick="applyCoupon()">Apply</button>
        </div>
        <div id="couponMsg" style="font-size:0.8rem;margin-top:4px;font-weight:700;"></div>
      </div>

      <div class="fg">
        <label>Payment Method</label>
        <select id="cPayment">
          <option value="cash">💵 Cash on Delivery (COD)</option>
          <option value="upi">📱 UPI Payment</option>
          <?php if (!empty($activeStore['razorpay_active']) || PLATFORM_RAZORPAY_KEY_ID !== ''): ?>
            <option value="razorpay">💳 Razorpay Online</option>
          <?php endif; ?>
        </select>
      </div>

      <div id="totalsBox" style="background:#f8fafc;border:1px solid var(--border);border-radius:10px;padding:12px;margin-bottom:12px;"></div>
      <button type="button" class="btn" style="width:100%;" id="placeOrderBtn" onclick="submitOrder()">Place Order</button>
      <div id="orderMsg" style="margin-top:10px;font-size:0.88rem;font-weight:700;"></div>
    </div>
  </div>
</div>

<script>
const ACTIVE_STORE = <?= $activeStore ? json_encode([
    'id' => (int)$activeStore['id'],
    'name' => $activeStore['name'],
    'accepting' => (bool)$activeStore['_accepting'],
    'default_delivery_fee' => (float)$activeStore['default_delivery_fee'],
    'free_delivery_above' => (float)$activeStore['free_delivery_above'],
    'gst_mode' => $activeStore['gst_mode'] ?: 'inclusive',
    'gst_percent' => (float)($activeStore['gst_percent'] ?? 5),
]) : 'null' ?>;
const CART_KEY = 'aapnastore_cart_v2';
let appliedCoupon = { code: '', discount: 0 };
let activeCatId = 0;

function loadCart() {
  try { return JSON.parse(localStorage.getItem(CART_KEY) || '{"store_id":0,"store_name":"","items":{}}'); }
  catch (e) { return { store_id: 0, store_name: '', items: {} }; }
}
let cart = loadCart();

function saveCart() {
  localStorage.setItem(CART_KEY, JSON.stringify(cart));
  updateBadge();
  renderControls();
}
function updateBadge() {
  const c = Object.values(cart.items || {}).reduce((s, it) => s + it.qty, 0);
  document.getElementById('cartCount').textContent = c;
}

function addItemToCart(id, name, price) {
  if (!ACTIVE_STORE) return;
  if (!ACTIVE_STORE.accepting) { alert('This store is currently closed or paused.'); return; }
  const countExisting = Object.keys(cart.items || {}).length;
  if (cart.store_id && cart.store_id !== ACTIVE_STORE.id && countExisting > 0) {
    if (!confirm(`Your cart currently has items from "${cart.store_name || 'another store'}". Clear cart and add from "${ACTIVE_STORE.name}"?`)) {
      return;
    }
    cart = { store_id: ACTIVE_STORE.id, store_name: ACTIVE_STORE.name, items: {} };
    appliedCoupon = { code: '', discount: 0 };
  }
  cart.store_id = ACTIVE_STORE.id;
  cart.store_name = ACTIVE_STORE.name;
  if (!cart.items[id]) cart.items[id] = { id, name, price, qty: 0 };
  cart.items[id].qty++;
  saveCart();
}
function changeQty(id, delta) {
  if (!cart.items[id]) return;
  cart.items[id].qty += delta;
  if (cart.items[id].qty <= 0) delete cart.items[id];
  saveCart();
  if (document.getElementById('cartModal').classList.contains('open')) openCart();
}

function renderControls() {
  document.querySelectorAll('.prod-ctrl').forEach(el => {
    const id = Number(el.dataset.prodId);
    const name = el.dataset.prodName;
    const price = Number(el.dataset.prodPrice);
    const oos = el.dataset.oos === '1';
    const qty = (ACTIVE_STORE && cart.store_id === ACTIVE_STORE.id && cart.items[id]) ? cart.items[id].qty : 0;
    if (oos) {
      el.innerHTML = `<button type="button" class="btn" style="width:100%;margin-top:8px;" disabled>Out of Stock</button>`;
    } else if (qty > 0) {
      el.innerHTML = `<div class="stepper"><button type="button" onclick="changeQty(${id}, -1)">−</button><span>${qty}</span><button type="button" onclick="changeQty(${id}, 1)">+</button></div>`;
    } else {
      el.innerHTML = `<button type="button" class="btn" style="width:100%;margin-top:8px;" onclick='addItemToCart(${id}, ${JSON.stringify(name)}, ${price})'>+ Add to Cart</button>`;
    }
  });
}

function setCatFilter(catId, btn) {
  activeCatId = catId;
  document.querySelectorAll('#storeCatPills .pill').forEach(p => p.classList.remove('active'));
  if (btn) btn.classList.add('active');
  filterStoreProducts();
}
function filterStoreProducts() {
  const q = (document.getElementById('storeSearch')?.value || '').toLowerCase().trim();
  document.querySelectorAll('.prod-card').forEach(card => {
    const cid = Number(card.dataset.catId || 0);
    const name = card.dataset.name || '';
    const ok = (activeCatId === 0 || cid === activeCatId) && (!q || name.includes(q));
    card.style.display = ok ? '' : 'none';
  });
}

function openQuickView(p) {
  document.getElementById('qvCat').textContent = p.category + ' · ' + p.unit;
  document.getElementById('qvImg').src = p.images[0] || '/uploads/demo_logo.jpg';
  document.getElementById('qvName').textContent = p.name;
  document.getElementById('qvPrice').innerHTML = `₹${p.price.toFixed(2)}` + (p.mrp > p.price ? ` <span class="mrp">₹${p.mrp.toFixed(2)}</span>` : '');
  document.getElementById('qvDesc').textContent = p.description || 'Fresh quality product from ' + (ACTIVE_STORE ? ACTIVE_STORE.name : 'Aapnastore');
  document.getElementById('qvThumbs').innerHTML = (p.images.length > 1)
    ? p.images.map(u => `<img src="${u}" onclick="document.getElementById('qvImg').src='${u}'" style="width:48px;height:48px;object-fit:cover;border-radius:8px;cursor:pointer;border:1px solid #cbd5e1;">`).join('')
    : '';
  document.getElementById('qvAction').innerHTML = p.oos
    ? `<button type="button" class="btn" style="width:100%;" disabled>Out of Stock</button>`
    : `<button type="button" class="btn" style="width:100%;" onclick='addItemToCart(${p.id}, ${JSON.stringify(p.name)}, ${p.price}); closeQuickView();'>+ Add to Cart</button>`;
  document.getElementById('quickViewModal').classList.add('open');
}
function closeQuickView() { document.getElementById('quickViewModal').classList.remove('open'); }

function openCart() {
  const lines = Object.values(cart.items || {});
  document.getElementById('cartStoreTitle').textContent = cart.store_name || 'Your Cart';
  const box = document.getElementById('cartLines');
  const fields = document.getElementById('checkoutFields');
  if (!lines.length) {
    box.innerHTML = '<p style="color:#64748b;">Your cart is empty.</p>';
    fields.style.display = 'none';
  } else {
    fields.style.display = 'block';
    box.innerHTML = lines.map(it => `<div style="display:flex;justify-content:space-between;align-items:center;padding:6px 0;border-bottom:1px solid #eee;">
      <span>${it.name} × ${it.qty}</span>
      <div style="display:flex;align-items:center;gap:8px;">
        <strong>₹${(it.price * it.qty).toFixed(2)}</strong>
        <button type="button" class="btn-ghost" style="border:none;border-radius:6px;padding:2px 8px;cursor:pointer;" onclick="changeQty(${it.id}, -1)">−</button>
        <button type="button" class="btn-ghost" style="border:none;border-radius:6px;padding:2px 8px;cursor:pointer;" onclick="changeQty(${it.id}, 1)">+</button>
      </div>
    </div>`).join('');
    recalcTotals();
  }
  document.getElementById('cartModal').classList.add('open');
}
function closeCart() { document.getElementById('cartModal').classList.remove('open'); }

function recalcTotals() {
  const lines = Object.values(cart.items || {});
  const sub = lines.reduce((s, it) => s + it.price * it.qty, 0);
  const type = document.getElementById('cType')?.value || 'delivery';
  const delivBlock = document.getElementById('delivBlock');
  if (delivBlock) delivBlock.style.display = (type === 'delivery') ? 'block' : 'none';

  let delivFee = 0;
  if (type === 'delivery' && ACTIVE_STORE) {
    const areaSel = document.getElementById('cArea');
    const opt = areaSel ? areaSel.options[areaSel.selectedIndex] : null;
    const cType = opt ? opt.dataset.type : 'standard';
    const areaCharge = opt ? Number(opt.dataset.charge || 0) : 0;
    if (cType === 'fixed') delivFee = areaCharge;
    else delivFee = (ACTIVE_STORE.free_delivery_above <= 0 || sub < ACTIVE_STORE.free_delivery_above) ? ACTIVE_STORE.default_delivery_fee : 0;
  }

  const disc = Math.min(appliedCoupon.discount || 0, sub);
  const netSub = Math.max(0, sub - disc);
  let gstAmt = 0;
  let gstLabel = 'GST (Inclusive)';
  if (ACTIVE_STORE && ACTIVE_STORE.gst_mode === 'exclusive') {
    gstAmt = Math.round(netSub * (ACTIVE_STORE.gst_percent / 100) * 100) / 100;
    gstLabel = `GST (${ACTIVE_STORE.gst_percent}%)`;
  } else if (ACTIVE_STORE && (ACTIVE_STORE.gst_mode === 'off' || ACTIVE_STORE.gst_mode === 'none')) {
    gstLabel = 'GST (N/A)';
  }
  const grand = netSub + delivFee + gstAmt;

  document.getElementById('totalsBox').innerHTML = `
    <div class="tot-row"><span>Items Subtotal</span><span>₹${sub.toFixed(2)}</span></div>
    ${disc > 0 ? `<div class="tot-row" style="color:#0C9C2E;"><span>Coupon (${appliedCoupon.code})</span><span>-₹${disc.toFixed(2)}</span></div>` : ''}
    <div class="tot-row"><span>Delivery Fee</span><span>${delivFee === 0 ? 'FREE' : '₹' + delivFee.toFixed(2)}</span></div>
    <div class="tot-row"><span>${gstLabel}</span><span>${gstAmt > 0 ? '₹' + gstAmt.toFixed(2) : 'Included'}</span></div>
    <div class="tot-row tot-grand"><span>Total Payable</span><span>₹${grand.toFixed(2)}</span></div>
  `;
}

function copyCoupon(code) {
  const inp = document.getElementById('cCoupon');
  if (inp) inp.value = code;
  openCart();
  applyCoupon();
}

async function applyCoupon() {
  const code = (document.getElementById('cCoupon')?.value || '').trim().toUpperCase();
  const msg = document.getElementById('couponMsg');
  const items = Object.values(cart.items || {}).map(i => ({ id: i.id, qty: i.qty }));
  if (!code || !cart.store_id || !items.length) return;
  const res = await fetch('/apply_coupon.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ store_id: cart.store_id, coupon_code: code, items })
  });
  const d = await res.json();
  if (d.coupon_valid) {
    appliedCoupon = { code: d.coupon_code, discount: Number(d.coupon_discount || 0) };
    msg.style.color = '#0C9C2E';
    msg.textContent = d.coupon_message;
  } else {
    appliedCoupon = { code: '', discount: 0 };
    msg.style.color = '#dc2626';
    msg.textContent = d.coupon_message || 'Invalid coupon';
  }
  recalcTotals();
}

function pickSavedAddress(sel) {
  const opt = sel.options[sel.selectedIndex];
  if (opt && opt.value) {
    document.getElementById('cAddr').value = opt.value;
    if (opt.dataset.area && document.getElementById('cArea')) {
      for (const o of document.getElementById('cArea').options) {
        if (o.value.toLowerCase() === opt.dataset.area.toLowerCase()) { o.selected = true; break; }
      }
      recalcTotals();
    }
  }
}

async function submitOrder() {
  const items = Object.values(cart.items || {}).map(i => ({ id: i.id, qty: i.qty }));
  if (!items.length || !cart.store_id) return;
  const msg = document.getElementById('orderMsg');
  const btn = document.getElementById('placeOrderBtn');
  btn.disabled = true;
  msg.textContent = '';

  const res = await fetch('/api/v1/place_order.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      store_id: cart.store_id,
      customer_name: document.getElementById('cName').value.trim(),
      customer_phone: document.getElementById('cPhone').value.trim(),
      delivery_address: document.getElementById('cAddr').value.trim(),
      delivery_area: document.getElementById('cArea') ? document.getElementById('cArea').value : '',
      slot_id: document.getElementById('cSlot') ? document.getElementById('cSlot').value : null,
      order_type: document.getElementById('cType').value,
      payment_method: document.getElementById('cPayment').value,
      coupon_code: appliedCoupon.code || document.getElementById('cCoupon').value.trim(),
      items
    })
  });
  const payload = await res.json();
  btn.disabled = false;
  if (payload.ok) {
    const od = payload.data || payload;
    cart = { store_id: 0, store_name: '', items: {} };
    appliedCoupon = { code: '', discount: 0 };
    saveCart();
    msg.style.color = '#0C9C2E';
    msg.innerHTML = `✅ Order <strong>#${od.order_code}</strong> placed! Total: ₹${Number(od.total_amount).toFixed(2)} (OTP: ${od.delivery_otp})<br><a href="/order.php?code=${encodeURIComponent(od.order_code)}" class="btn" style="margin-top:8px;">Track Order Live →</a>`;
  } else {
    msg.style.color = '#dc2626';
    msg.textContent = payload.error || 'Could not place order';
  }
}

function useMyLocation() {
  if (!navigator.geolocation) { alert('Geolocation not supported by your browser.'); return; }
  navigator.geolocation.getCurrentPosition(pos => {
    document.getElementById('gpsLat').value = pos.coords.latitude.toFixed(6);
    document.getElementById('gpsLng').value = pos.coords.longitude.toFixed(6);
    document.getElementById('homeSearchForm').submit();
  }, () => alert('Could not access GPS location.'));
}

updateBadge();
renderControls();
</script>
</body>
</html>
