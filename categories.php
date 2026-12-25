<?php
/**
 * Galamaal.online - All Categories Directory (Exact match with CloudShop categories.php)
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

// Check if tenant has a theme override for categories view (e.g. dns365)
$customCatTheme = get_tenant_theme_file($tenant, 'categories.php');
if ($customCatTheme) {
    require $customCatTheme;
    exit;
}
$pdo = get_db();
$tenantId = (int)$tenant['id'];

// Fetch all Groups
$stmtG = $pdo->prepare("SELECT * FROM `groups` WHERE tenant_id = ? ORDER BY sort_order ASC, id ASC");
$stmtG->execute([$tenantId]);
$groups = $stmtG->fetchAll();

// Fetch all Categories with product count
$stmtC = $pdo->prepare("SELECT c.*, COUNT(DISTINCT p.id) as product_count 
                        FROM categories c 
                        LEFT JOIN products p ON p.category_id = c.id AND p.is_available = 1 
                        WHERE c.tenant_id = ? 
                        GROUP BY c.id 
                        ORDER BY c.sort_order ASC, c.id ASC");
$stmtC->execute([$tenantId]);
$allCategories = $stmtC->fetchAll();

// Group categories by group_id
$catsByGroup = [];
foreach ($allCategories as $c) {
    $gid = (int)($c['group_id'] ?: 0);
    $catsByGroup[$gid][] = $c;
}

// Fetch active footer policy links
$footerLinks = $pdo->query("SELECT * FROM footer_links WHERE tenant_id = {$tenantId} AND active = 1 ORDER BY sort_order ASC, id ASC")->fetchAll();

// Fetch delivery areas & kitchen config for cart consistency
$areas = $pdo->query("SELECT name, delivery_charge as charge, charge_type as chargeType FROM delivery_areas WHERE tenant_id = {$tenantId} AND is_active = 1")->fetchAll();
$deliveryAreasList = $pdo->query("SELECT * FROM delivery_areas WHERE tenant_id = {$tenantId} AND is_active = 1")->fetchAll();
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
<title>Categories — <?= htmlspecialchars($tenant['name']) ?></title>
<link rel="manifest" href="<?= store_url('/manifest.php', $tenant['subdomain']) ?>">
<meta name="theme-color" content="#0C9C2E">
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
    <a href="<?= store_url('/', $tenant['subdomain']) ?>" class="brand" style="text-decoration:none;">
      <?= render_tenant_header_logo($tenant) ?>
      <?= render_tenant_header_brand($tenant, 'All categories') ?>
    </a>
    <div class="header-actions">
      <button class="cart-pill" id="openCartBtn">🛒 Cart <span class="cart-count" id="headerCount">0</span></button>
    </div>
  </div>
</header>

<section class="section wrap">
  <div class="section-head">
    <div class="eyebrow">Browse</div>
    <h2>Shop by category</h2>
  </div>

  <?php if (!empty($groups)): ?>
    <?php foreach ($groups as $g): ?>
      <?php 
        $groupCats = $catsByGroup[$g['id']] ?? [];
        if (empty($groupCats)) continue;
      ?>
      <div class="cat-page-group">
        <h3 class="cat-page-group-title"><?= htmlspecialchars($g['name']) ?></h3>
        <div class="cat-tile-grid">
          <?php foreach ($groupCats as $idx => $c): ?>
            <a href="<?= store_url('/group.php?id=' . $g['id'], $tenant['subdomain']) ?>#cat-<?= $c['id'] ?>" class="cat-tile">
              <div class="cat-tile-img tile-tint-<?= ($idx % 4) + 1 ?>">
                <?php if (!empty($c['image_url'])): ?>
                  <img src="<?= htmlspecialchars($c['image_url']) ?>" alt="">
                <?php else: ?>
                  <span class="cat-tile-img-placeholder">📂</span>
                <?php endif; ?>
              </div>
              <div class="cat-tile-name"><?= htmlspecialchars($c['name']) ?></div>
              <div class="cat-tile-count muted"><?= (int)$c['product_count'] ?> item<?= $c['product_count'] == 1 ? '' : 's' ?></div>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>

    <?php 
      $otherCats = array_filter($catsByGroup[0] ?? [], function($c) {
          return (int)($c['product_count'] ?? 0) > 0;
      });
    ?>
    <?php if (!empty($otherCats)): ?>
      <div class="cat-page-group">
        <h3 class="cat-page-group-title">Other categories</h3>
        <div class="cat-tile-grid">
          <?php foreach ($otherCats as $idx => $c): ?>
            <a href="<?= store_url('/group.php?cat=' . $c['id'], $tenant['subdomain']) ?>" class="cat-tile">
              <div class="cat-tile-img tile-tint-<?= ($idx % 4) + 1 ?>">
                <?php if (!empty($c['image_url'])): ?>
                  <img src="<?= htmlspecialchars($c['image_url']) ?>" alt="">
                <?php else: ?>
                  <span class="cat-tile-img-placeholder">📂</span>
                <?php endif; ?>
              </div>
              <div class="cat-tile-name"><?= htmlspecialchars($c['name']) ?></div>
              <div class="cat-tile-count muted"><?= (int)$c['product_count'] ?> item<?= $c['product_count'] == 1 ? '' : 's' ?></div>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

  <?php else: ?>
    <div class="cat-page-group">
      <h3 class="cat-page-group-title">All categories</h3>
      <div class="cat-tile-grid">
        <?php foreach ($allCategories as $idx => $c): ?>
          <a href="<?= store_url('/group.php?id=' . ($c['group_id'] ?: 1), $tenant['subdomain']) ?>#cat-<?= $c['id'] ?>" class="cat-tile">
            <div class="cat-tile-img tile-tint-<?= ($idx % 4) + 1 ?>">
              <?php if (!empty($c['image_url'])): ?>
                <img src="<?= htmlspecialchars($c['image_url']) ?>" alt="">
              <?php else: ?>
                <span class="cat-tile-img-placeholder">📂</span>
              <?php endif; ?>
            </div>
            <div class="cat-tile-name"><?= htmlspecialchars($c['name']) ?></div>
            <div class="cat-tile-count muted"><?= (int)$c['product_count'] ?> item<?= $c['product_count'] == 1 ? '' : 's' ?></div>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>
</section>

<!-- Canonical Cart Drawer -->
<?= render_cart_drawer($tenant, $deliveryAreasList) ?>

<footer>
  <div class="wrap footer-grid">
    <div>
      <h5><?= htmlspecialchars($tenant['name']) ?></h5>
      <?php if (!empty($tenant['gst_number'])): ?>
        <p>GST: <?= htmlspecialchars($tenant['gst_number']) ?></p>
      <?php endif; ?>
      <p><?= nl2br(htmlspecialchars($tenant['address'] ?? '')) ?></p>
      <p><?= htmlspecialchars($tenant['city'] ?? '') ?><?= !empty($tenant['state']) ? ', ' . htmlspecialchars($tenant['state']) : '' ?></p>
    </div>
    <div>
      <h5>Order</h5>
      <p><a href="https://wa.me/<?= preg_replace('/[^0-9]/', '', $tenant['whatsapp_number']) ?>?text=<?= urlencode('Hi, I have a question about my order.') ?>" target="_blank">Message us on WhatsApp</a></p>
      <?php if (!empty($tenant['phone'])): ?>
        <p><a href="tel:<?= htmlspecialchars($tenant['phone']) ?>">Call: <?= htmlspecialchars($tenant['phone']) ?></a></p>
      <?php endif; ?>
    </div>
  </div>
  <?php if (!empty($footerLinks)): ?>
    <div class="wrap"><nav class="footer-links" aria-label="Policies and support">
      <?php foreach ($footerLinks as $fl): ?>
        <a href="<?= !empty($fl['url']) ? htmlspecialchars($fl['url']) : store_url('/page.php?p=' . urlencode($fl['slug'] ?: $fl['id']), $tenant['subdomain']) ?>" <?= !empty($fl['url']) ? 'target="_blank"' : '' ?>>
          <?= htmlspecialchars($fl['title']) ?>
        </a>
      <?php endforeach; ?>
    </nav></div>
  <?php endif; ?>
</footer>

<?= render_bottom_nav($tenant, 'categories') ?>

<?= render_sticky_cart_bar() ?>
<?= render_pwa_banner($tenant) ?>

<script>
  window.TENANT_SUBDOMAIN = <?= json_encode($tenant['subdomain'] ?? '') ?>;
  window.KITCHEN = <?= json_encode($kitchenConfig) ?>;
  window.MENU_ITEMS = [];
  window.OFFERS = [];
</script>
<script src="/assets/app.js?v=3.6"></script>
</body>
</html>
