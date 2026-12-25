<?php
/**
 * Galamaal.online - Category Group View (Standard Platform View)
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/tenant.php';
require_once __DIR__ . '/includes/helpers.php';

$tenant = resolve_tenant();
if (!$tenant) {
    $pdo = get_db();
    $tenant = $pdo->query("SELECT * FROM tenants WHERE id = 1 LIMIT 1")->fetch();
}
check_custom_domain_redirect($tenant);

// Check if tenant has a theme override for group view (e.g. dns365)
$customGroupTheme = get_tenant_theme_file($tenant, 'group.php');
if ($customGroupTheme) {
    require $customGroupTheme;
    exit;
}
$pdo = get_db();
$tenantId = (int)$tenant['id'];

// Resolve Active Group
$groupId = !empty($_GET['id']) ? (int)$_GET['id'] : 0;
$group = null;
if ($groupId > 0) {
    $stmtG = $pdo->prepare("SELECT * FROM `groups` WHERE id = ? AND tenant_id = ?");
    $stmtG->execute([$groupId, $tenantId]);
    $group = $stmtG->fetch();
}
if (!$group) {
    if (!empty($_GET['cat'])) {
        $stmtFind = $pdo->prepare("SELECT group_id FROM categories WHERE id = ? AND tenant_id = ?");
        $stmtFind->execute([(int)$_GET['cat'], $tenantId]);
        $foundGid = (int)$stmtFind->fetchColumn();
        if ($foundGid > 0) {
            $stmtG = $pdo->prepare("SELECT * FROM `groups` WHERE id = ? AND tenant_id = ?");
            $stmtG->execute([$foundGid, $tenantId]);
            $group = $stmtG->fetch();
        }
    }
}
if (!$group) {
    $group = $pdo->query("SELECT * FROM `groups` WHERE tenant_id = {$tenantId} ORDER BY sort_order ASC, id ASC LIMIT 1")->fetch();
}
if (!$group) {
    header("Location: " . store_url('/', $tenant['subdomain']));
    exit;
}
$groupId = (int)$group['id'];

// Fetch Categories in this Group
$stmtC = $pdo->prepare("SELECT * FROM categories WHERE group_id = ? AND tenant_id = ? ORDER BY sort_order ASC, id ASC");
$stmtC->execute([$groupId, $tenantId]);
$categories = $stmtC->fetchAll();

// Fetch Products belonging to this Group's categories
$catIds = array_column($categories, 'id');
$products = [];
if (!empty($catIds)) {
    $inClause = implode(',', array_map('intval', $catIds));
    $stmtP = $pdo->prepare("SELECT p.*, c.name as category_name, c.sort_order as cat_sort 
                            FROM products p 
                            LEFT JOIN categories c ON p.category_id = c.id 
                            WHERE p.category_id IN ({$inClause}) AND p.tenant_id = ? AND p.is_available = 1 
                            ORDER BY c.sort_order ASC, p.sort_order ASC, p.id ASC");
    $stmtP->execute([$tenantId]);
    $products = $stmtP->fetchAll();
}

// Group products by category_id
$prodsByCat = [];
$menuItems = [];
foreach ($products as $p) {
    $prodsByCat[$p['category_id']][] = $p;
    $menuItems[] = [
        'id' => (int)$p['id'],
        'name' => $p['name'],
        'price' => (float)$p['price'],
        'mrp' => (float)($p['mrp'] ?? 0),
        'image' => $p['image_url'] ?: '',
        'stock' => (int)$p['stock_qty'],
        'category' => $p['category_name'] ?: '',
        'group_id' => $groupId,
        'subscribable' => !empty($p['is_subscribable'])
    ];
}

// Fetch delivery areas & footer links
$areas = $pdo->query("SELECT name, delivery_charge as charge, charge_type as chargeType FROM delivery_areas WHERE tenant_id = {$tenantId} AND is_active = 1")->fetchAll();
$deliveryAreasList = $pdo->query("SELECT * FROM delivery_areas WHERE tenant_id = {$tenantId} AND is_active = 1")->fetchAll();
$footerLinks = $pdo->query("SELECT * FROM footer_links WHERE tenant_id = {$tenantId} AND active = 1 ORDER BY sort_order ASC, id ASC")->fetchAll();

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

// Dynamic offers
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

$promoStripItems = [];
$stmtPromoBogo = $pdo->prepare("SELECT o.*, p.name as bogo_item_name FROM offers o LEFT JOIN products p ON o.bogo_item_id = p.id WHERE o.tenant_id = ? AND o.type = 'bogo' AND o.is_active = 1 AND (o.valid_until IS NULL OR o.valid_until >= CURRENT_DATE) LIMIT 1");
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
    $promoStripItems[] = "🏆 Spend ₹" . number_format($promoTier['min_order_amount'], 2) . ", get " . $discStr . " off!";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($group['name']) ?> — <?= htmlspecialchars($tenant['name']) ?></title>
<link rel="manifest" href="<?= store_url('/manifest.php', $tenant['subdomain']) ?>">
<meta name="theme-color" content="#0C9C2E">
<link rel="apple-touch-icon" href="<?= htmlspecialchars(store_url('/icon.php?size=192', $tenant['subdomain'] ?? '')) ?>">
<link rel="icon" type="image/png" href="<?= htmlspecialchars(store_url('/icon.php?size=192', $tenant['subdomain'] ?? '')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,500;0,9..144,600;0,9..144,700;0,9..144,900;1,9..144,600&family=Work+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/style.css?v=3.1">
<?= render_tenant_theme_head($tenant) ?>
</head>
<body class="has-mobile-nav has-cat-filter <?= !empty($tenant['subdomain']) ? 'theme-' . htmlspecialchars($tenant['subdomain']) : '' ?>">

<header>
  <div class="header-inner wrap">
    <a href="<?= store_url('/', $tenant['subdomain']) ?>" class="brand" style="text-decoration:none;">
      <?= render_tenant_header_logo($tenant) ?>
      <?= render_tenant_header_brand($tenant, $group['name']) ?>
    </a>
    <div class="header-actions">
      <button class="cart-pill" id="openCartBtn">🛒 Cart <span class="cart-count" id="headerCount">0</span></button>
    </div>
  </div>
  <div class="wrap search-bar-wrap">
    <div class="search-bar">
      <span class="search-icon">🔍</span>
      <input type="text" id="siteSearchInput" placeholder="Search in <?= htmlspecialchars($group['name']) ?>…" autocomplete="off">
      <button type="button" id="siteSearchClear" class="search-clear" style="display:none;" aria-label="Clear search">✕</button>
    </div>
    <a href="<?= store_url('/categories.php', $tenant['subdomain']) ?>" class="all-categories-link">📁 All categories</a>
  </div>
</header>

<section class="wrap group-banner">
  <?php if (!empty($group['image_url'])): ?>
    <img src="<?= htmlspecialchars($group['image_url']) ?>" alt="" class="group-banner-img">
  <?php else: ?>
    <div class="group-banner-img group-banner-img-placeholder">📁</div>
  <?php endif; ?>
  <div>
    <div class="eyebrow">Category group</div>
    <h1><?= htmlspecialchars($group['name']) ?></h1>
    <p class="muted"><?= count($categories) ?> categories · <?= count($products) ?> items</p>
  </div>
</section>

<?php if (!empty($promoStripItems)): ?>
<div class="promo-strip">
  <div class="promo-strip-track">
    <?php for ($loop = 0; $loop < 2; $loop++): ?>
      <?php foreach ($promoStripItems as $psi): ?>
        <span class="promo-pill"><?= $psi ?></span>
      <?php endforeach; ?>
      <a href="/offers.php?store=<?= urlencode($tenant['subdomain']) ?>" class="promo-pill" style="text-decoration:none;font-weight:700;">See all offers →</a>
    <?php endfor; ?>
  </div>
</div>
<?php endif; ?>

<!-- Standard Platform Horizontal Category Filter Bar -->
<nav class="category-filter-bar" id="categoryFilterBar">
  <button type="button" class="cat-scroll-arrow left" id="catScrollLeft" aria-label="Scroll categories left">‹</button>
  <div class="cat-chip-row" id="catChipRow">
    <button type="button" class="cat-chip active" data-cat="all">
      <span class="cat-chip-icon cat-chip-icon-all">🛒</span>
      <span class="cat-chip-label">All</span>
    </button>
    <?php foreach ($categories as $c): ?>
      <button type="button" class="cat-chip" data-cat="cat-<?= $c['id'] ?>">
        <span class="cat-chip-icon">
          <?php if (!empty($c['image_url'])): ?>
            <img src="<?= htmlspecialchars($c['image_url']) ?>" alt="">
          <?php else: ?>
            <span class="cat-chip-emoji">📂</span>
          <?php endif; ?>
        </span>
        <span class="cat-chip-label"><?= htmlspecialchars($c['name']) ?></span>
      </button>
    <?php endforeach; ?>
  </div>
  <button type="button" class="cat-scroll-arrow right" id="catScrollRight" aria-label="Scroll categories right">›</button>
</nav>

<section class="section wrap" id="menu">
  <div id="menuContainer">
    <?php if (empty($products)): ?>
      <div style="text-align:center;padding:60px 0;">
        <div style="font-size:3rem;margin-bottom:12px;">🛍️</div>
        <h3>No products in this group yet</h3>
        <p class="muted">Check out our other categories or visit the home page.</p>
        <a href="<?= store_url('/categories.php', $tenant['subdomain']) ?>" class="btn btn-primary" style="margin-top:14px;display:inline-block;">Browse All Categories</a>
      </div>
    <?php else: ?>
      <?php foreach ($categories as $c): ?>
        <?php 
          $catProducts = $prodsByCat[$c['id']] ?? [];
          if (empty($catProducts)) continue;
        ?>
        <div class="menu-category" id="cat-<?= $c['id'] ?>" data-cat-id="cat-<?= $c['id'] ?>">
          <div class="cat-title">
            <h3><?= htmlspecialchars($c['name']) ?></h3>
            <span class="cat-count"><?= count($catProducts) ?> item<?= count($catProducts) == 1 ? '' : 's' ?></span>
          </div>
          <div class="menu-grid">
            <?php foreach ($catProducts as $p): ?>
              <?php 
                $discountPct = ($p['mrp'] && $p['mrp'] > $p['price']) ? round(($p['mrp'] - $p['price']) / $p['mrp'] * 100) : 0;
              ?>
              <div class="item-card" data-name="<?= strtolower(htmlspecialchars($p['name'])) ?>">
                <div class="item-img" onclick="openProductPopup('<?= $p['id'] ?>')">
                  <?php if (!empty($p['image_url'])): ?>
                    <img src="<?= htmlspecialchars($p['image_url']) ?>" alt="<?= htmlspecialchars($p['name']) ?>" loading="lazy" style="width:100%;height:100%;object-fit:cover;">
                  <?php else: ?>
                    <div class="item-img-placeholder">🛍️</div>
                  <?php endif; ?>
                  <?php if ($discountPct > 0): ?>
                    <span class="discount-badge"><?= $discountPct ?>% OFF</span>
                  <?php endif; ?>
                </div>
                <div class="item-body">
                  <div class="item-name" onclick="openProductPopup('<?= $p['id'] ?>')"><?= htmlspecialchars($p['name']) ?></div>
                  <?php if (!empty($p['is_subscribable'])): ?>
                    <div class="stock-note" style="color:#0C9C2E;font-weight:700;">🔄 Daily Subscribable</div>
                  <?php endif; ?>
                  <div class="item-bottom">
                    <span class="item-price">
                      <?= format_money($p['price'], $tenant['currency_symbol']) ?>
                      <?php if ($p['mrp'] > $p['price']): ?>
                        <span class="item-mrp"><?= format_money($p['mrp'], $tenant['currency_symbol']) ?></span>
                      <?php endif; ?>
                    </span>
                  </div>
                  <div class="item-ctrl" data-item-id="<?= $p['id'] ?>"></div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</section>

<!-- Product Popup Modal -->
<div class="overlay popup-overlay" id="productOverlay" onclick="closeProductPopup()"></div>
<div class="product-modal product-popup" id="productModal">
  <button class="close-btn pm-close popup-close" id="closeProductModal" onclick="closeProductPopup()" aria-label="Close">✕</button>
  <div class="pm-img popup-media" id="pmImg"></div>
  <div class="pm-body popup-info">
    <div class="pm-name popup-title" id="pmName"></div>
    <div class="pm-stock" id="pmStock"></div>
    <div class="pm-price popup-price-row" id="pmPrice"></div>
    <div class="pm-desc popup-desc" id="pmDesc"></div>
    <div class="pm-ctrl popup-ctrl" id="pmCtrl"></div>
  </div>
</div>

<!-- Canonical Cart Drawer -->
<?= render_cart_drawer($tenant, $deliveryAreasList) ?>

<?= render_sticky_cart_bar() ?>

<!-- Mobile Bottom Navigation -->
<?= render_bottom_nav($tenant, 'categories') ?>

<?= render_pwa_banner($tenant) ?>

<script>
  window.TENANT_SUBDOMAIN = <?= json_encode($tenant['subdomain'] ?? '') ?>;
  window.KITCHEN = <?= json_encode($kitchenConfig) ?>;
  window.MENU_ITEMS = <?= json_encode($menuItems) ?>;
  window.OFFERS = <?= json_encode($offers) ?>;
</script>
<script src="/assets/app.js?v=3.6"></script>

<script>
/* ---- Category filter bar navigation & horizontal scroll ---- */
(function(){
  const bar = document.getElementById('categoryFilterBar');
  if(!bar) return;
  const row = document.getElementById('catChipRow');
  const btnL = document.getElementById('catScrollLeft');
  const btnR = document.getElementById('catScrollRight');
  const header = document.querySelector('header');

  if(row && btnL && btnR){
    btnL.onclick = () => row.scrollBy({ left: -200, behavior: 'smooth' });
    btnR.onclick = () => row.scrollBy({ left: 200, behavior: 'smooth' });
  }

  const chips = bar.querySelectorAll('.cat-chip');
  const sections = Array.from(document.querySelectorAll('.menu-category[data-cat-id]'));

  function activateChip(target, scroll){
    const chip = bar.querySelector('.cat-chip[data-cat="' + target + '"]');
    if(!chip && target !== 'all') return;
    chips.forEach(c => c.classList.remove('active'));
    if(chip){
      chip.classList.add('active');
      try { chip.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' }); } catch(e){}
    }
    
    sections.forEach(sec => {
      sec.style.display = (target === 'all' || sec.dataset.catId === target) ? '' : 'none';
    });
    
    if(target !== 'all' && scroll !== false){
      const el = document.getElementById(target);
      if(el){
        const offset = (header ? header.offsetHeight : 0) + (bar ? bar.offsetHeight : 0) + 12;
        const top = el.getBoundingClientRect().top + window.pageYOffset - offset;
        window.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
      }
    }
  }
  window.activateCategoryChip = activateChip;

  chips.forEach(chip => {
    chip.addEventListener('click', () => activateChip(chip.dataset.cat, true));
  });

  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      if (typeof closeProductPopup === 'function') closeProductPopup();
      if (typeof closeDrawer === 'function') closeDrawer();
    }
  });
})();

/* ---- Open category from URL ?cat=ID or hash #cat-ID ---- */
(function(){
  function checkUrlCat(){
    const params = new URLSearchParams(window.location.search);
    const catParam = params.get('cat');
    const hash = window.location.hash ? window.location.hash.replace('#', '') : '';
    const targetCat = catParam ? ('cat-' + catParam) : (hash.startsWith('cat-') ? hash : null);
    if(targetCat && window.activateCategoryChip){
      window.activateCategoryChip(targetCat, true);
    }
  }
  if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', checkUrlCat);
  } else {
    checkUrlCat();
  }
  window.addEventListener('hashchange', checkUrlCat);
})();
</script>
</body>
</html>
