<?php
/**
 * Galamaal.online - Offers & Deals
 * 1:1 Pixel-Perfect Replica of CloudShop offers.php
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

// Check if tenant has a theme override for offers view
$customOffersTheme = get_tenant_theme_file($tenant, 'offers.php');
if ($customOffersTheme) {
    require $customOffersTheme;
    exit;
}
$pdo = get_db();
$tenantId = (int)$tenant['id'];
$storeParam = urlencode($tenant['subdomain'] ?? '');

// 1. Fetch Active Offers (BOGO & Free Item)
$stmtActiveOffers = $pdo->prepare("SELECT o.*, p1.name as bogo_item_name, p1.price as bogo_item_price, p2.name as free_item_name, p2.price as free_item_price 
                                   FROM offers o 
                                   LEFT JOIN products p1 ON o.bogo_item_id = p1.id 
                                   LEFT JOIN products p2 ON o.free_item_id = p2.id 
                                   WHERE o.tenant_id = ? AND o.is_active = 1 
                                     AND (o.valid_until IS NULL OR o.valid_until >= CURRENT_DATE) 
                                   ORDER BY o.id DESC");
$stmtActiveOffers->execute([$tenantId]);
$activeOffersList = $stmtActiveOffers->fetchAll(PDO::FETCH_ASSOC);

// 2. Fetch Active Reward Tiers
$stmtActiveTiers = $pdo->prepare("SELECT * FROM reward_tiers WHERE tenant_id = ? AND is_active = 1 ORDER BY min_order_amount ASC");
$stmtActiveTiers->execute([$tenantId]);
$activeTiersList = $stmtActiveTiers->fetchAll(PDO::FETCH_ASSOC);

// 3. Fetch Active Coupons
$stmtActiveCoupons = $pdo->prepare("SELECT * FROM coupons WHERE tenant_id = ? AND is_active = 1 
                                    AND (valid_until IS NULL OR valid_until >= CURRENT_DATE) 
                                    ORDER BY id DESC");
$stmtActiveCoupons->execute([$tenantId]);
$activeCouponsList = $stmtActiveCoupons->fetchAll(PDO::FETCH_ASSOC);

// 4. BOGO Products
$bogoItemIds = [];
foreach ($activeOffersList as $of) {
    if ($of['type'] === 'bogo' && !empty($of['bogo_item_id'])) {
        $bogoItemIds[] = (int)$of['bogo_item_id'];
    }
}
$bogoProducts = [];
if (!empty($bogoItemIds)) {
    $inClause = implode(',', array_unique($bogoItemIds));
    $bogoProducts = $pdo->query("SELECT p.*, c.name as category_name 
                                 FROM products p 
                                 LEFT JOIN categories c ON p.category_id = c.id 
                                 WHERE p.id IN ($inClause) AND p.tenant_id = {$tenantId} AND p.is_available = 1")->fetchAll(PDO::FETCH_ASSOC);
}

// 5. Discounted Products (mrp > price)
$discountedProducts = $pdo->query("SELECT p.*, c.name as category_name, ROUND(((p.mrp - p.price) / p.mrp) * 100) as discount_pct 
                                   FROM products p 
                                   LEFT JOIN categories c ON p.category_id = c.id 
                                   WHERE p.tenant_id = {$tenantId} AND p.mrp > p.price AND p.is_available = 1 
                                   ORDER BY discount_pct DESC")->fetchAll(PDO::FETCH_ASSOC);

// 6. Fetch All Products for Cart & Modal state
$allProducts = $pdo->query("SELECT p.*, c.name as category_name, c.group_id as group_id 
                            FROM products p 
                            LEFT JOIN categories c ON p.category_id = c.id 
                            WHERE p.tenant_id = {$tenantId} AND p.is_available = 1 
                            ORDER BY p.sort_order ASC, p.id DESC")->fetchAll(PDO::FETCH_ASSOC);

$menuItems = [];
foreach ($allProducts as $p) {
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

// 7. Dynamic OFFERS for Cart Engine
$offers = [];
foreach ($activeOffersList as $of) {
    $offers[] = [
        'type' => $of['type'],
        'title' => $of['title'],
        'min_order_amount' => $of['min_order_amount'] > 0 ? (float)$of['min_order_amount'] : null,
        'bogo_item_id' => $of['bogo_item_id'] ? (int)$of['bogo_item_id'] : null,
        'bogo_item_price' => (float)($of['bogo_item_price'] ?? 0),
        'free_item_id' => $of['free_item_id'] ? (int)$of['free_item_id'] : null,
        'free_item_name' => $of['free_item_name'] ?? null
    ];
}
foreach ($activeTiersList as $tr) {
    $discStr = $tr['discount_type'] === 'flat' ? '₹' . number_format($tr['discount_value'], 2) : $tr['discount_value'] . '%';
    $offers[] = [
        'type' => 'auto_reward',
        'title' => 'Spend ₹' . number_format($tr['min_order_amount'], 2) . ', get ' . $discStr . ' off your next order!',
        'min_order_amount' => (float)$tr['min_order_amount']
    ];
}

// Delivery areas
$areas = $pdo->query("SELECT name, delivery_charge as charge, charge_type as chargeType FROM delivery_areas WHERE tenant_id = {$tenantId} AND is_active = 1")->fetchAll(PDO::FETCH_ASSOC);
$deliveryAreasList = $pdo->query("SELECT * FROM delivery_areas WHERE tenant_id = {$tenantId} AND is_active = 1")->fetchAll(PDO::FETCH_ASSOC);

// Policy footer links
$footerLinks = $pdo->query("SELECT * FROM footer_links WHERE tenant_id = {$tenantId} AND active = 1 ORDER BY sort_order ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);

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
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Offers &amp; Deals — <?= htmlspecialchars($tenant['name']) ?></title>
<link rel="manifest" href="<?= htmlspecialchars(store_url('/manifest.php', $tenant['subdomain'] ?? '')) ?>">
<meta name="theme-color" content="#0C9C2E">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="<?= htmlspecialchars($tenant['name'] ?? 'Galamaal') ?>">
<link rel="apple-touch-icon" href="<?= htmlspecialchars(store_url('/icon.php?size=192', $tenant['subdomain'] ?? '')) ?>">
<link rel="icon" type="image/png" href="<?= htmlspecialchars(store_url('/icon.php?size=192', $tenant['subdomain'] ?? '')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,500;0,9..144,600;0,9..144,700;0,9..144,900;1,9..144,600&family=Work+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/style.css?v=3.1">
<?= render_tenant_theme_head($tenant) ?>
</head>
<body class="has-mobile-nav <?= !empty($tenant['subdomain']) ? 'theme-' . htmlspecialchars($tenant['subdomain']) : '' ?>">

<header>
  <div class="header-inner wrap">
    <a href="/?store=<?= $storeParam ?>" class="brand" style="text-decoration:none;">
      <?= render_tenant_header_logo($tenant) ?>
      <?= render_tenant_header_brand($tenant, 'Offers & deals') ?>
    </a>
    <div class="header-actions">
      <?php if (!empty($_SESSION['galamaal_customer'])): ?>
        <a href="/customer/index.php?store=<?= $storeParam ?>" class="btn btn-ghost btn-sm header-login-btn" style="font-size:.82rem;font-weight:600;padding:6px 10px;text-decoration:none;">👤 <?= htmlspecialchars(explode(' ', $_SESSION['galamaal_customer']['name'])[0]) ?></a>
      <?php else: ?>
        <a href="/customer/login.php?store=<?= $storeParam ?>" class="btn btn-ghost btn-sm header-login-btn" style="font-size:.82rem;font-weight:600;padding:6px 10px;text-decoration:none;">👤 Log in</a>
      <?php endif; ?>
      <button class="cart-pill" id="openCartBtn">🛒 Cart <span class="cart-count" id="headerCount">0</span></button>
    </div>
  </div>
  <div class="wrap search-bar-wrap">
    <div class="search-bar">
      <span class="search-icon">🔍</span>
      <input type="text" id="siteSearchInput" placeholder="Search offers…" autocomplete="off">
      <button type="button" id="siteSearchClear" class="search-clear" style="display:none;" aria-label="Clear search">✕</button>
    </div>
    <a href="/categories.php?store=<?= $storeParam ?>" class="all-categories-link">📁 All categories</a>
  </div>
</header>

<section class="wrap offers-hero">
  <div class="eyebrow">Save more</div>
  <h1>🎁 Offers &amp; Deals</h1>
  <p class="muted">Live offers, coupon codes and discounted products — all in one place.</p>
</section>

<!-- Active Offers Block -->
<?php if (!empty($activeOffersList) || !empty($activeTiersList)): ?>
<section class="wrap offers-block">
  <h2 class="offers-h">Active offers</h2>
  <div class="offer-cards">
    <?php foreach ($activeOffersList as $of): ?>
      <?php if ($of['type'] === 'bogo'): ?>
        <div class="offer-card oc-bogo">
          <div class="oc-icon">🎉</div>
          <div class="oc-body">
            <span class="oc-tag">Buy 1 Get 1 Free</span>
            <div class="oc-title"><?= htmlspecialchars(strtoupper($of['title'])) ?></div>
            <div class="oc-desc">
              Add two of <strong><?= htmlspecialchars($of['bogo_item_name'] ?: 'Selected item') ?></strong> 
              <?php if ($of['bogo_item_price']): ?>(₹<?= number_format($of['bogo_item_price'], 2) ?> each)<?php endif; ?> 
              and the second one is free. Applied automatically.
            </div>
          </div>
        </div>
      <?php elseif ($of['type'] === 'free_item'): ?>
        <div class="offer-card oc-free">
          <div class="oc-icon">🎁</div>
          <div class="oc-body">
            <span class="oc-tag">Free item</span>
            <div class="oc-title"><?= htmlspecialchars(strtoupper($of['title'])) ?></div>
            <div class="oc-desc">
              Get free <strong><?= htmlspecialchars($of['free_item_name'] ?: 'Gift') ?></strong> on orders over ₹<?= number_format($of['min_order_amount'], 2) ?>. Applied automatically.
            </div>
          </div>
        </div>
      <?php endif; ?>
    <?php endforeach; ?>

    <?php foreach ($activeTiersList as $tr): ?>
      <div class="offer-card oc-reward">
        <div class="oc-icon">🏆</div>
        <div class="oc-body">
          <span class="oc-tag">Reward</span>
          <div class="oc-title">
            Spend ₹<?= number_format($tr['min_order_amount'], 2) ?> → get <?= $tr['discount_type'] === 'flat' ? '₹' . number_format($tr['discount_value'], 2) : $tr['discount_value'] . '%' ?> off your next order
          </div>
          <div class="oc-desc">A one-time coupon is credited automatically after a paid order, valid for <?= (int)$tr['validity_days'] ?> days.</div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<!-- Coupon Codes Block -->
<?php if (!empty($activeCouponsList)): ?>
<section class="wrap offers-block">
  <h2 class="offers-h">Coupon codes</h2>
  <div class="coupon-cards">
    <?php foreach ($activeCouponsList as $cp): ?>
      <div class="coupon-card">
        <div class="cc-val">
          <?= $cp['discount_type'] === 'flat' ? '₹' . number_format($cp['discount_value'], 2) : $cp['discount_value'] . '%' ?><br>OFF
        </div>
        <div class="cc-main">
          <div class="cc-code"><?= htmlspecialchars($cp['code']) ?></div>
          <div class="cc-desc">
            <?= $cp['min_order_amount'] > 0 ? 'Minimum order ₹' . number_format($cp['min_order_amount'], 2) : 'No minimum order' ?>
          </div>
          <?php if (!empty($cp['valid_until'])): ?>
            <div class="cc-note muted" style="font-size:.72rem;">Valid until <?= htmlspecialchars($cp['valid_until']) ?></div>
          <?php endif; ?>
        </div>
        <button type="button" class="cc-copy" data-code="<?= htmlspecialchars($cp['code']) ?>">Copy</button>
      </div>
    <?php endforeach; ?>
  </div>
  <p class="muted" style="margin-top:8px;">Copy a code, then paste it in the “Coupon code” box in your cart.</p>
</section>
<?php endif; ?>

<!-- Product Grid: BOGO & Discounted Products -->
<section class="section wrap" id="menu">
  <div id="menuContainer">
    <?php if (!empty($bogoProducts)): ?>
      <div class="menu-category">
        <div class="cat-title">
          <h3>🎉 Buy 1 Get 1 Free</h3>
          <span class="cat-count"><?= count($bogoProducts) ?> <?= count($bogoProducts) === 1 ? 'item' : 'items' ?></span>
        </div>
        <div class="menu-grid">
          <?php foreach ($bogoProducts as $p): ?>
            <?php 
              $prodImages = !empty($p['image_urls']) ? json_decode($p['image_urls'], true) : [];
              $primaryImg = $prodImages[0] ?? $p['image_url'];
            ?>
            <div class="item-card" data-name="<?= strtolower(htmlspecialchars($p['name'])) ?>">
              <div class="item-img" onclick="openProductPopup('<?= $p['id'] ?>')">
                <?php if (!empty($primaryImg)): ?>
                  <img src="<?= htmlspecialchars($primaryImg) ?>" alt="<?= htmlspecialchars($p['name']) ?>" loading="lazy">
                <?php else: ?>
                  <div class="item-img-placeholder">🛍️</div>
                <?php endif; ?>
              </div>
              <div class="item-body">
                <span class="bogo-badge">🎉 Buy 1 Get 1 Free</span>
                <div class="item-name" onclick="openProductPopup('<?= $p['id'] ?>')"><?= htmlspecialchars($p['name']) ?></div>
                <?php if ((bool)$p['track_inventory'] && (int)$p['stock_qty'] <= 5 && (int)$p['stock_qty'] > 0): ?>
                  <div class="stock-note">Only <?= $p['stock_qty'] ?> left</div>
                <?php endif; ?>
                <div class="item-bottom">
                  <span class="item-price">₹<?= number_format($p['price'], 2) ?></span>
                </div>
                <div class="item-ctrl" data-item-id="<?= $p['id'] ?>"></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <?php if (!empty($discountedProducts)): ?>
      <div class="menu-category">
        <div class="cat-title">
          <h3>🏷️ Discounted products</h3>
          <span class="cat-count"><?= count($discountedProducts) ?> <?= count($discountedProducts) === 1 ? 'item' : 'items' ?></span>
        </div>
        <div class="menu-grid">
          <?php foreach ($discountedProducts as $p): ?>
            <?php 
              $prodImages = !empty($p['image_urls']) ? json_decode($p['image_urls'], true) : [];
              $primaryImg = $prodImages[0] ?? $p['image_url'];
              $saveAmount = $p['mrp'] - $p['price'];
            ?>
            <div class="item-card" data-name="<?= strtolower(htmlspecialchars($p['name'])) ?>">
              <div class="item-img" onclick="openProductPopup('<?= $p['id'] ?>')">
                <?php if (!empty($primaryImg)): ?>
                  <img src="<?= htmlspecialchars($primaryImg) ?>" alt="<?= htmlspecialchars($p['name']) ?>" loading="lazy">
                <?php else: ?>
                  <div class="item-img-placeholder">🛍️</div>
                <?php endif; ?>
                <span class="discount-badge"><?= $p['discount_pct'] ?>% OFF</span>
              </div>
              <div class="item-body">
                <div class="item-name" onclick="openProductPopup('<?= $p['id'] ?>')"><?= htmlspecialchars($p['name']) ?></div>
                <div class="item-bottom">
                  <span class="item-price">
                    ₹<?= number_format($p['price'], 2) ?><span class="item-mrp">₹<?= number_format($p['mrp'], 2) ?></span>
                  </span>
                  <span class="save-tag">Save ₹<?= number_format($saveAmount, 2) ?></span>
                </div>
                <div class="item-ctrl" data-item-id="<?= $p['id'] ?>"></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>

<!-- Dynamic Local Trust & Quality Badges (Configurable per Storefront Type) -->
<?= render_trust_badges($tenant) ?>

<!-- Footer -->
<footer>
  <div class="wrap footer-content">
    <div class="footer-col">
      <h5><?= htmlspecialchars($tenant['name']) ?></h5>
      <?php if (!empty($tenant['gst_number'])): ?>
        <p>GST: <?= htmlspecialchars($tenant['gst_number']) ?></p>
      <?php endif; ?>
      <p><?= htmlspecialchars($tenant['address'] ?? '') ?></p>
    </div>
    <div class="footer-col">
      <h5>Order</h5>
      <p><a href="https://wa.me/<?= preg_replace('/[^0-9]/', '', $tenant['whatsapp_number']) ?>?text=Hi%2C%20I%20have%20a%20question%20about%20my%20order." target="_blank">Message us on WhatsApp</a></p>
      <?php if (!empty($tenant['phone'])): ?>
        <p><a href="tel:<?= htmlspecialchars($tenant['phone']) ?>">Call: <?= htmlspecialchars($tenant['phone']) ?></a></p>
      <?php endif; ?>
      <?php foreach ($footerLinks as $fl): ?>
        <p><a href="/page.php?p=<?= urlencode($fl['slug']) ?>&store=<?= $storeParam ?>"><?= htmlspecialchars($fl['title']) ?></a></p>
      <?php endforeach; ?>
    </div>
  </div>
</footer>

<!-- Product Detail Popup Modal -->
<div class="modal-backdrop" id="productModal" style="display:none;" onclick="if(event.target===this)closeProductPopup()">
  <div class="modal-card">
    <button class="modal-close" onclick="closeProductPopup()" aria-label="Close">✕</button>
    <div id="modalProductContent"></div>
  </div>
</div>

<!-- Canonical Cart Drawer -->
<?= render_cart_drawer($tenant, $deliveryAreasList) ?>

<?= render_sticky_cart_bar() ?>

<!-- Mobile Bottom Navigation with Offers Active -->
<?= render_bottom_nav($tenant, 'offers') ?>

<?= render_pwa_banner($tenant) ?>

<script>
window.TENANT_SUBDOMAIN = <?= json_encode($tenant['subdomain'] ?? '') ?>;
window.KITCHEN = <?= json_encode($kitchenConfig, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
window.KITCHEN_CONFIG = window.KITCHEN;
window.MENU_ITEMS = <?= json_encode($menuItems, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
window.OFFERS = <?= json_encode($offers, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="/assets/app.js?v=3.6"></script>
<script>
if ('serviceWorker' in navigator) { 
  navigator.serviceWorker.register('/sw.js').catch(function(){}); 
}

/* ---- Copy coupon code ---- */
document.addEventListener('click', function(e){
  const b = e.target.closest('.cc-copy'); if(!b) return;
  const code = b.dataset.code;
  const done = () => { 
    const o = b.textContent; 
    b.textContent = 'Copied ✓'; 
    b.classList.add('done'); 
    setTimeout(() => { b.textContent = o; b.classList.remove('done'); }, 1600); 
  };
  if(navigator.clipboard && navigator.clipboard.writeText){ 
    navigator.clipboard.writeText(code).then(done, () => { window.prompt('Copy this code:', code); }); 
  } else { 
    window.prompt('Copy this code:', code); 
  }
});

/* ---- Search within offered products ---- */
(function(){
  const input = document.getElementById('siteSearchInput'), clearBtn = document.getElementById('siteSearchClear');
  if(!input) return;
  const secs = Array.from(document.querySelectorAll('.menu-category'));
  function run(){
    const q = input.value.trim().toLowerCase();
    if(clearBtn) clearBtn.style.display = q ? 'flex' : 'none';
    secs.forEach(sec => {
      let any = false;
      sec.querySelectorAll('.item-card').forEach(c => { 
        const m = !q || (c.dataset.name || '').includes(q); 
        c.style.display = m ? '' : 'none'; 
        if(m) any = true; 
      });
      sec.style.display = any ? '' : 'none';
    });
  }
  input.addEventListener('input', run);
  if(clearBtn) clearBtn.addEventListener('click', () => { input.value = ''; run(); input.focus(); });
})();

</script>
</body>
</html>
