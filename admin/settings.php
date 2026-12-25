<?php
/**
 * Aapnastore - Admin Settings
 * 1:1 Pixel-Perfect Replica of CloudShop settings.php
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/media.php';
require_once __DIR__ . '/../includes/security.php';

$user = require_login(['admin']);
$pdo = get_db();
$tenantId = (int)$user['tenant_id'];

$msg = '';

// Handle Settings Form Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $do = $_POST['do'] ?? '';

    if ($do === 'features') {
        $subsEnabled = isset($_POST['subscriptions_enabled']) ? 1 : 0;
        $isOpen = isset($_POST['is_open']) ? 1 : 0;
        $pdo->prepare("UPDATE tenants SET subscriptions_enabled = ?, is_open = ? WHERE id = ?")->execute([$subsEnabled, $isOpen, $tenantId]);
        $msg = "Store status & features updated successfully.";
    } elseif ($do === 'main' || empty($do)) {
        // Main branding, store, geo, delivery, payments, and hours settings form
        $siteName = trim($_POST['site_name'] ?? '');
        $tagline = trim($_POST['tagline'] ?? '');
        $city = trim($_POST['city'] ?? 'Guwahati');
        $storeCategory = trim($_POST['store_category'] ?? 'General');
        $lat = is_numeric($_POST['lat'] ?? '') ? (float)$_POST['lat'] : 26.1445;
        $lng = is_numeric($_POST['lng'] ?? '') ? (float)$_POST['lng'] : 91.7362;
        $serviceRadiusKm = max(1, min(100, (float)($_POST['service_radius_km'] ?? 10)));
        $isOpen = isset($_POST['is_open']) ? 1 : 0;
        $catalogEyebrow = trim($_POST['catalog_eyebrow'] ?? '');
        $searchPlaceholdersRaw = trim($_POST['search_placeholders'] ?? '');
        $searchLines = array_values(array_filter(array_map('trim', explode("\n", str_replace("\r", "", $searchPlaceholdersRaw)))));
        $searchPlaceholdersJson = !empty($searchLines) ? json_encode($searchLines, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
        $phone = trim($_POST['phone'] ?? '');
        $whatsappNumber = trim($_POST['whatsapp_number'] ?? '');
        $deliveryTimeTag = trim($_POST['delivery_time_tag'] ?? '15-30 Mins');
        $storefrontType = trim($_POST['storefront_type'] ?? 'grocery');

        $trustBadgesJson = '';
        if (!empty($_POST['badge_title']) && is_array($_POST['badge_title'])) {
            $customBadges = [];
            for ($i = 0; $i < 3; $i++) {
                $bIcon = trim($_POST['badge_icon'][$i] ?? '✨');
                $bTitle = trim($_POST['badge_title'][$i] ?? '');
                $bDesc = trim($_POST['badge_desc'][$i] ?? '');
                if ($bTitle !== '') {
                    $customBadges[] = [
                        'icon' => $bIcon,
                        'title' => $bTitle,
                        'desc' => $bDesc
                    ];
                }
            }
            if (count($customBadges) === 3) {
                $trustBadgesJson = json_encode($customBadges, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }

        $address = trim($_POST['address'] ?? '');
        $bannerHeading = trim($_POST['banner_heading'] ?? '');
        $bannerSubtext = trim($_POST['banner_subtext'] ?? '');
        $orderPrefix = strtoupper(trim($_POST['order_prefix'] ?? 'CK'));
        $billPrefix = strtoupper(trim($_POST['bill_prefix'] ?? 'CR'));
        $gstMode = $_POST['gst_mode'] ?? 'inclusive';
        $gstPercent = (float)($_POST['gst_percent'] ?? 5);
        $deliveryFee = (float)($_POST['delivery_fee'] ?? 30);
        $freeDeliveryAbove = (float)($_POST['free_delivery_above'] ?? 500);
        $minOrderAmount = (float)($_POST['min_order_amount'] ?? 0);
        $currencySymbol = trim($_POST['currency_symbol'] ?? '₹');
        $upiId = trim($_POST['upi_id'] ?? '');
        
        $acceptCash = isset($_POST['accept_cash']) ? 1 : 0;
        $acceptOnline = isset($_POST['accept_online']) ? 1 : 0;
        $modeDelivery = isset($_POST['mode_delivery_enabled']) ? 1 : 0;
        $modePickup = isset($_POST['mode_pickup_enabled']) ? 1 : 0;
        $modeEcom = isset($_POST['mode_ecom_enabled']) ? 1 : 0;
        $ecomCourierCharge = (float)($_POST['ecom_courier_charge'] ?? 60);

        $paymentGateway = $_POST['payment_gateway'] ?? 'none';
        $razorpayActive = isset($_POST['razorpay_active']) ? 1 : 0;
        $razorpayKeyId = trim($_POST['razorpay_key_id'] ?? '');
        $razorpayKeySecret = trim($_POST['razorpay_key_secret'] ?? '');

        $shopHoursEnabled = isset($_POST['shop_hours_enabled']) ? 1 : 0;
        $shopOpenTime = trim($_POST['shop_open_time'] ?? '07:30');
        $shopCloseTime = trim($_POST['shop_close_time'] ?? '19:30');

        $liveTrackingEnabled = isset($_POST['live_tracking_enabled']) ? 1 : 0;
        $whatsappApiToken = trim($_POST['whatsapp_api_token'] ?? '');
        $whatsappApiPhoneId = trim($_POST['whatsapp_api_phone_id'] ?? '');

        $agentMinPayout = (float)($_POST['agent_min_payout'] ?? 0);
        $agentClaimMin = (float)($_POST['agent_claim_min'] ?? 0);

        $stmtCurr = $pdo->prepare("SELECT * FROM tenants WHERE id = ?");
        $stmtCurr->execute([$tenantId]);
        $currentTenant = $stmtCurr->fetch(PDO::FETCH_ASSOC);

        $logoUrl = $currentTenant['logo_url'] ?? '';
        if (!empty($_POST['remove_logo'])) {
            $logoUrl = '';
        }
        if (!empty($_FILES['logo']['name']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
            $uploadedLogo = upload_media($_FILES['logo']['tmp_name'], $_FILES['logo']['name'], 'logos', $tenantId);
            if ($uploadedLogo) {
                $logoUrl = $uploadedLogo;
            }
        }

        // Manage Banner Images Slider
        $bannerImages = [];
        if (!empty($currentTenant['banner_images'])) {
            $decoded = json_decode($currentTenant['banner_images'], true);
            if (is_array($decoded)) $bannerImages = $decoded;
        }

        // Remove marked banners
        if (!empty($_POST['remove_banner']) && is_array($_POST['remove_banner'])) {
            $removes = $_POST['remove_banner'];
            $bannerImages = array_values(array_filter($bannerImages, function($b) use ($removes) {
                return !in_array(basename($b), $removes) && !in_array($b, $removes);
            }));
        }

        // Upload new banner(s) if under limit of 5
        if (!empty($_FILES['banner']['name'])) {
            if (is_array($_FILES['banner']['name'])) {
                foreach ($_FILES['banner']['name'] as $idx => $bName) {
                    if (count($bannerImages) >= 5) break;
                    if (!empty($bName) && ($_FILES['banner']['error'][$idx] ?? 1) === UPLOAD_ERR_OK) {
                        $uploadedBanner = upload_media($_FILES['banner']['tmp_name'][$idx], $bName, 'banners', $tenantId);
                        if ($uploadedBanner) {
                            $bannerImages[] = $uploadedBanner;
                        }
                    }
                }
            } elseif (($_FILES['banner']['error'] ?? 1) === UPLOAD_ERR_OK) {
                if (count($bannerImages) < 5) {
                    $uploadedBanner = upload_media($_FILES['banner']['tmp_name'], $_FILES['banner']['name'], 'banners', $tenantId);
                    if ($uploadedBanner) {
                        $bannerImages[] = $uploadedBanner;
                    }
                }
            }
        }
        $bannerImagesJson = json_encode($bannerImages, JSON_UNESCAPED_SLASHES);

        if ($siteName) {
            $stmt = $pdo->prepare("UPDATE tenants SET 
                name = ?, logo_url = ?, tagline = ?, city = ?, store_category = ?, lat = ?, lng = ?, service_radius_km = ?, is_open = ?,
                catalog_eyebrow = ?, search_placeholders = ?, delivery_time_tag = ?, phone = ?, whatsapp_number = ?, address = ?,
                banner_heading = ?, banner_subtext = ?, banner_images = ?,
                storefront_type = ?, trust_badges = ?,
                order_prefix = ?, bill_prefix = ?,
                gst_mode = ?, gst_percent = ?,
                default_delivery_fee = ?, free_delivery_above = ?, min_order_amount = ?,
                currency_symbol = ?, upi_id = ?,
                accept_cash = ?, accept_online = ?,
                mode_delivery_enabled = ?, mode_pickup_enabled = ?, mode_ecom_enabled = ?, ecom_courier_charge = ?,
                payment_gateway = ?, razorpay_active = ?, razorpay_key_id = ?, razorpay_key_secret = ?,
                shop_hours_enabled = ?, shop_open_time = ?, shop_close_time = ?,
                live_tracking_enabled = ?,
                whatsapp_api_token = ?, whatsapp_api_phone_id = ?,
                agent_min_payout = ?, agent_claim_min = ?
                WHERE id = ?");
            $stmt->execute([
                $siteName, $logoUrl, $tagline, $city, $storeCategory, $lat, $lng, $serviceRadiusKm, $isOpen,
                $catalogEyebrow, $searchPlaceholdersJson, $deliveryTimeTag, $phone, $whatsappNumber, $address,
                $bannerHeading, $bannerSubtext, $bannerImagesJson,
                $storefrontType, $trustBadgesJson,
                $orderPrefix, $billPrefix,
                $gstMode, $gstPercent,
                $deliveryFee, $freeDeliveryAbove, $minOrderAmount,
                $currencySymbol, $upiId,
                $acceptCash, $acceptOnline,
                $modeDelivery, $modePickup, $modeEcom, $ecomCourierCharge,
                $paymentGateway, $razorpayActive, $razorpayKeyId, $razorpayKeySecret,
                $shopHoursEnabled, $shopOpenTime, $shopCloseTime,
                $liveTrackingEnabled,
                $whatsappApiToken, $whatsappApiPhoneId,
                $agentMinPayout, $agentClaimMin,
                $tenantId
            ]);
            $msg = "Settings saved successfully.";
        }
    }
}

// Fetch refreshed tenant settings
$stmtT = $pdo->prepare("SELECT * FROM tenants WHERE id = ?");
$stmtT->execute([$tenantId]);
$tenant = $stmtT->fetch(PDO::FETCH_ASSOC);

// Parse banner images
$banners = [];
if (!empty($tenant['banner_images'])) {
    $decoded = json_decode($tenant['banner_images'], true);
    if (is_array($decoded)) $banners = $decoded;
}

// Parse searchbar animated placeholders
$searchPlaceholdersVal = '';
if (!empty($tenant['search_placeholders'])) {
    $decodedPlaceholders = json_decode($tenant['search_placeholders'], true);
    if (is_array($decodedPlaceholders)) {
        $searchPlaceholdersVal = implode("\n", $decodedPlaceholders);
    } else {
        $searchPlaceholdersVal = $tenant['search_placeholders'];
    }
}

// Fetch delivery areas
$stmtAreas = $pdo->prepare("SELECT * FROM delivery_areas WHERE tenant_id = ? ORDER BY id ASC");
$stmtAreas->execute([$tenantId]);
$areas = $stmtAreas->fetchAll(PDO::FETCH_ASSOC);

// Fetch delivery slots
$stmtSlots = $pdo->prepare("SELECT * FROM delivery_slots WHERE tenant_id = ? ORDER BY id ASC");
$stmtSlots->execute([$tenantId]);
$slots = $stmtSlots->fetchAll(PDO::FETCH_ASSOC);

// Sidebar counts
$stmtOrdersCount = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE tenant_id = ? AND order_status IN ('new', 'accepted', 'ready', 'out_for_delivery')");
$stmtOrdersCount->execute([$tenantId]);
$countActiveOrders = (int)$stmtOrdersCount->fetchColumn();

$stmtClaimsCount = $pdo->prepare("SELECT COUNT(*) FROM agent_claims WHERE tenant_id = ? AND status = 'pending'");
$stmtClaimsCount->execute([$tenantId]);
$countPendingClaims = (int)$stmtClaimsCount->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Settings — <?= htmlspecialchars($tenant['name']) ?></title>
<meta name="theme-color" content="#087A2E">
<link rel="icon" href="/favicon.ico">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=Work+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/admin/assets/admin.css">
</head>
<body>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="brand">🛒 <?= htmlspecialchars($tenant['name']) ?></div>
    <?php $sParam = '?store=' . urlencode($tenant['subdomain']); ?>
    <a href="/admin/dashboard.php<?= $sParam ?>" class="">📊 Dashboard</a>
    <a href="/admin/orders.php<?= $sParam ?>" class="">📋 Orders <span class="nav-badge" id="sidebarOrdersBadge" style="display:<?= $countActiveOrders > 0 ? 'inline-flex' : 'none' ?>;"><?= $countActiveOrders ?></span></a>
    <a href="/admin/bills.php<?= $sParam ?>" class="">🧾 All Bills</a>
    <a href="/admin/menu.php<?= $sParam ?>" class="">🛍️ Products</a>
    <a href="/admin/groups.php<?= $sParam ?>" class="">🗂️ Category Groups</a>
    <a href="/admin/sections.php<?= $sParam ?>" class="">✨ Home Sections</a>
    <a href="/admin/footer_links.php<?= $sParam ?>" class="">🔗 Footer Links</a>
    <a href="/admin/agents.php<?= $sParam ?>" class="">🛵 Delivery Agents</a>
    <a href="/admin/agent_claims.php<?= $sParam ?>" class="">💰 Agent Payouts <span class="nav-badge" style="display:<?= $countPendingClaims > 0 ? 'inline-flex' : 'none' ?>;"><?= $countPendingClaims ?></span></a>
    <a href="/admin/commission.php<?= $sParam ?>" class="">💸 Commission</a>
    <a href="/admin/fixed_customers.php<?= $sParam ?>" class="">🏷️ Fixed Customers</a>
    <a href="/admin/couriers.php<?= $sParam ?>" class="">📦 Couriers</a>
    <a href="/admin/offers.php<?= $sParam ?>" class="">🎁 Offers &amp; Coupons</a>
    <a href="/admin/users.php<?= $sParam ?>" class="">👤 Users &amp; Sessions</a>
    <a href="/admin/settings.php<?= $sParam ?>" class="active">⚙️ Settings</a>
    <div class="logout"><a href="/admin/logout.php<?= $sParam ?>">↩ Log out</a></div>
  </aside>

  <div class="main">
    <div class="topbar">
      <button class="menu-toggle" onclick="document.getElementById('sidebar').classList.toggle('open')">☰</button>
      <h2 style="font-size:1.05rem;">Settings</h2>
      <div style="display:flex;align-items:center;gap:10px;">
        <a href="/?store_id=<?= $tenantId ?>" target="_blank" rel="noopener" class="view-site-link" title="Preview listing inside unified Aapnastore marketplace">🛍️<span> View on Aapnastore ↗</span></a>
        <button class="sound-toggle" id="soundToggle" title="Toggle new-order sound alerts">🔊</button>
        <div class="notif-wrap">
          <button class="notif-bell" id="notifBell" title="Notifications" aria-label="Notifications">
            🔔<span class="notif-badge" id="notifBadge" style="display:none;">0</span>
          </button>
          <div class="notif-panel" id="notifPanel">
            <div class="notif-panel-head">
              <span>Notifications</span>
              <button type="button" id="notifMarkAll">Mark all read</button>
            </div>
            <div class="notif-panel-list" id="notifList">
              <div class="notif-empty">Loading…</div>
            </div>
          </div>
        </div>
        <span class="muted"><?= htmlspecialchars($user['username']) ?> · <?= htmlspecialchars(ucfirst($user['role'])) ?></span>
      </div>
    </div>

    <div class="content">

      <?php if ($msg): ?>
        <div class="alert-ok" style="background:#3E6650;color:#fff;padding:10px 14px;border-radius:8px;margin-bottom:16px;"><?= htmlspecialchars($msg) ?></div>
      <?php endif; ?>

      <!-- 1. Store Status & Features Card -->
      <div class="card" style="max-width:620px;">
        <h3>🟢 Store Status &amp; Features</h3>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="do" value="features">
          <div class="opt-row" style="margin-top:6px;">
            <label style="align-items:flex-start;">
              <span class="switch" style="margin-top:2px;">
                <input type="checkbox" name="is_open" value="1" <?= (!isset($tenant['is_open']) || !empty($tenant['is_open'])) ? 'checked' : '' ?>>
                <span></span>
              </span>
              <span><strong>Shop Open (Accepting Orders on Aapnastore)</strong><br>
              <span class="muted">Turn off to temporarily pause incoming orders while keeping your store visible on Aapnastore.</span></span>
            </label>
          </div>
          <div class="opt-row" style="margin-top:12px;">
            <label style="align-items:flex-start;">
              <span class="switch" style="margin-top:2px;">
                <input type="checkbox" name="subscriptions_enabled" value="1" <?= (!empty($tenant['subscriptions_enabled'])) ? 'checked' : '' ?>>
                <span></span>
              </span>
              <span><strong>Subscriptions (daily / monthly deliveries)</strong><br>
              <span class="muted">Turn off to run the store without recurring milk/water subscriptions.</span></span>
            </label>
          </div>
          <button class="btn btn-primary btn-sm" type="submit" style="margin-top:14px;">Save Status &amp; Features</button>
        </form>
      </div>

      <!-- 2. Main Settings Form -->
      <form method="post" enctype="multipart/form-data" id="mainSettingsForm">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="main">
        <input type="hidden" name="is_open" value="<?= (!isset($tenant['is_open']) || !empty($tenant['is_open'])) ? '1' : '0' ?>">
        
        <div class="card">
          <h3>Branding</h3>
          <div class="form-row">
            <div><label>Shop / site name</label><input type="text" name="site_name" value="<?= htmlspecialchars($tenant['name']) ?>" required></div>
            <div><label>Logo</label>
              <?php if (!empty($tenant['logo_url'])): ?>
                <div style="display:flex;align-items:center;gap:12px;margin-bottom:8px;">
                  <img src="<?= htmlspecialchars($tenant['logo_url']) ?>" style="width:48px;height:48px;border-radius:8px;object-fit:cover;border:1px solid var(--steel);">
                  <label style="font-size:.78rem;font-weight:normal;margin:0;display:inline-flex;align-items:center;gap:5px;cursor:pointer;"><input type="checkbox" name="remove_logo" value="1" style="width:auto;"> Remove logo</label>
                </div>
              <?php endif; ?>
              <input type="file" name="logo" accept="image/*">
              <small style="color:var(--muted);font-size:0.75rem;display:block;margin-top:4px;">Used as your store header logo, mobile PWA home screen icon, favicon &amp; app splash screen.</small>
            </div>
          </div>
          <label>Tagline <span class="muted">(shown under the site name in the header)</span></label>
          <input type="text" name="tagline" value="<?= htmlspecialchars($tenant['tagline'] ?? '') ?>" placeholder="Daily essentials, delivered fast">
          <div class="form-row">
            <div>
              <label>Store City</label>
              <input type="text" name="city" value="<?= htmlspecialchars($tenant['city'] ?? 'Guwahati') ?>" placeholder="e.g. Guwahati">
              <small class="muted" style="display:block;margin-top:4px;">Used across delivery badges, checkout delivery area, and store location.</small>
            </div>
            <div>
              <label>Category Section Eyebrow / Tag</label>
              <input type="text" name="catalog_eyebrow" value="<?= htmlspecialchars($tenant['catalog_eyebrow'] ?? '') ?>" placeholder="e.g. Fresh in <?= htmlspecialchars(!empty($tenant['city']) ? $tenant['city'] : 'Guwahati') ?>">
              <small class="muted" style="display:block;margin-top:4px;">Heading above category groups on homepage. Defaults to "Fresh in &lt;City&gt;".</small>
            </div>
          </div>
          <div style="margin-top:14px;margin-bottom:14px;">
            <label>🔍 Search Bar Animated Text <span class="muted">(Typewriter animation phrases, one per line)</span></label>
            <textarea name="search_placeholders" rows="4" style="width:100%;font-family:inherit;padding:10px 12px;border:1px solid var(--steel);border-radius:8px;box-sizing:border-box;" placeholder="Search for Joha rice, Purabi milk, Assam tea…&#10;Search fresh local fruits &amp; vegetables…&#10;Search daily dairy, bread &amp; farm eggs…&#10;Search spices, mustard oil &amp; pulses…&#10;Search snacks, biscuits &amp; beverages…"><?= htmlspecialchars($searchPlaceholdersVal) ?></textarea>
            <small class="muted" style="display:block;margin-top:4px;">These phrases rotate smoothly with a typewriter animation in the homepage search bar. Enter each phrase on a new line. Leave blank to use default grocery phrases.</small>
          </div>
          <div class="form-row">
            <div><label>Delivery speed badge <span class="muted">(e.g. 15-30 Mins, Same Day)</span></label><input type="text" name="delivery_time_tag" value="<?= htmlspecialchars($tenant['delivery_time_tag'] ?? '15-30 Mins') ?>" placeholder="15-30 Mins"></div>
            <div><label>Phone</label><input type="text" name="phone" value="<?= htmlspecialchars($tenant['phone'] ?? '') ?>"></div>
          </div>
          <div class="form-row">
            <div><label>WhatsApp number (with country code, digits only)</label><input type="text" name="whatsapp_number" value="<?= htmlspecialchars($tenant['whatsapp_number'] ?? '') ?>" placeholder="919876543210"></div>
          </div>
          <label>Shop address</label>
          <textarea name="address" rows="2"><?= htmlspecialchars($tenant['address'] ?? '') ?></textarea>
        </div>

        <div class="card">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
            <h3 style="margin:0;">🌿 Storefront Type & Quality Trust Badges</h3>
            <span class="badge" style="background:#e0f2fe;color:#0369a1;font-weight:600;padding:4px 10px;border-radius:12px;font-size:0.75rem;">Dynamic Storefront</span>
          </div>
          <p class="muted" style="margin-top:0;">These 3 badges appear on your homepage, category groups, and offers to reassure shoppers. Select your business type to auto-fill industry-tailored badges, or edit the icons and text directly.</p>
          
          <div style="margin-bottom:16px;">
            <label>Storefront Business Category</label>
            <select name="storefront_type" id="storefrontTypeSelect" onchange="applyStorefrontPreset(this.value)" style="width:100%;padding:10px 12px;border:1px solid var(--steel);border-radius:8px;font-family:inherit;font-size:0.95rem;background:#fff;cursor:pointer;">
              <?php foreach (get_storefront_types() as $stKey => $stVal): ?>
                <option value="<?= $stKey ?>" <?= ($tenant['storefront_type'] ?? 'grocery') === $stKey ? 'selected' : '' ?>>
                  <?= htmlspecialchars($stVal['label']) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <small class="muted" style="display:block;margin-top:4px;">Selecting a storefront type auto-populates relevant trust badges for your industry.</small>
          </div>

          <div style="display:flex;flex-direction:column;gap:12px;">
            <?php 
              $activeBadges = get_tenant_trust_badges($tenant);
              for ($bIdx = 0; $bIdx < 3; $bIdx++): 
                $badgeItem = $activeBadges[$bIdx] ?? ['icon' => '✨', 'title' => '', 'desc' => ''];
            ?>
              <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:12px 14px;">
                <div style="display:flex;gap:10px;align-items:center;margin-bottom:8px;">
                  <div style="width:55px;">
                    <label style="font-size:0.75rem;margin-bottom:2px;display:block;">Icon</label>
                    <input type="text" name="badge_icon[]" id="badge_icon_<?= $bIdx ?>" value="<?= htmlspecialchars($badgeItem['icon']) ?>" style="text-align:center;font-size:1.15rem;padding:6px;width:100%;box-sizing:border-box;">
                  </div>
                  <div style="flex:1;">
                    <label style="font-size:0.75rem;margin-bottom:2px;display:block;">Badge <?= $bIdx + 1 ?> Headline</label>
                    <input type="text" name="badge_title[]" id="badge_title_<?= $bIdx ?>" value="<?= htmlspecialchars($badgeItem['title']) ?>" style="width:100%;font-weight:600;box-sizing:border-box;">
                  </div>
                </div>
                <div>
                  <label style="font-size:0.75rem;margin-bottom:2px;display:block;">Description / Subtext <span class="muted">(use <code>{delivery_time}</code> for automatic delivery speed tag)</span></label>
                  <input type="text" name="badge_desc[]" id="badge_desc_<?= $bIdx ?>" value="<?= htmlspecialchars($badgeItem['desc']) ?>" style="width:100%;box-sizing:border-box;">
                </div>
              </div>
            <?php endfor; ?>
          </div>

          <div style="margin-top:12px;display:flex;justify-content:flex-end;">
            <button type="button" onclick="resetToPresetBadges()" style="font-size:0.8rem;padding:6px 14px;background:#f1f5f9;border:1px solid #cbd5e1;border-radius:6px;cursor:pointer;font-weight:600;color:#334155;">
              🔄 Reset to Selected Storefront Preset
            </button>
          </div>
        </div>

        <div class="card">
          <h3>🛍️ Aapnastore Listing &amp; Geo-Discovery</h3>
          <p class="muted">Your store appears inside the single unified <?= APP_NAME ?> marketplace (Web, Android &amp; iOS) — no separate storefront setup needed.</p>
          <div class="form-row">
            <div>
              <label>Store Category</label>
              <input type="text" name="store_category" value="<?= htmlspecialchars($tenant['store_category'] ?? 'General') ?>" placeholder="e.g. Grocery &amp; Staples">
            </div>
            <div>
              <label>Service Radius (km)</label>
              <input type="number" step="0.5" min="1" max="100" name="service_radius_km" value="<?= htmlspecialchars($tenant['service_radius_km'] ?? 10) ?>">
            </div>
          </div>
          <div class="form-row">
            <div>
              <label>Store Latitude</label>
              <input type="number" step="0.000001" name="lat" value="<?= htmlspecialchars($tenant['lat'] ?? 26.1445) ?>">
            </div>
            <div>
              <label>Store Longitude</label>
              <input type="number" step="0.000001" name="lng" value="<?= htmlspecialchars($tenant['lng'] ?? 91.7362) ?>">
            </div>
          </div>
          <div style="padding:10px;background:var(--cream);border-radius:8px;font-size:0.85rem;border:1px solid var(--steel);">
            <strong>Direct Listing Link:</strong> <a href="/?store_id=<?= $tenantId ?>" target="_blank" style="color:#087A2E;font-weight:700;">/?store_id=<?= $tenantId ?> ↗</a>
          </div>
        </div>

        <div class="card">
          <h3>Home page banner</h3>
          <p class="muted" style="margin-top:-6px;">The big headline and text customers see at the top of the site.</p>
          <label>Banner heading</label>
          <input type="text" name="banner_heading" value="<?= htmlspecialchars($tenant['banner_heading'] ?? '') ?>" placeholder="Everyday essentials, delivered to your door.">
          <label style="margin-top:10px;">Banner subtext</label>
          <textarea name="banner_subtext" rows="3" placeholder="Order in two taps, straight through WhatsApp."><?= htmlspecialchars($tenant['banner_subtext'] ?? '') ?></textarea>

          <label style="margin-top:14px;">Banner images <span class="muted">(max 5 — shown in the home slider; landscape, e.g. 1200×400)</span></label>
          <?php if (!empty($banners)): ?>
            <div style="display:flex;gap:12px;flex-wrap:wrap;margin:8px 0;">
              <?php foreach ($banners as $b): ?>
                <label style="display:block;width:150px;font-size:.78rem;">
                  <img src="<?= htmlspecialchars($b) ?>" alt="" style="width:150px;height:56px;object-fit:cover;border-radius:8px;border:1px solid var(--steel);display:block;margin-bottom:4px;">
                  <input type="checkbox" name="remove_banner[]" value="<?= htmlspecialchars(basename($b)) ?>" style="width:auto;"> Remove
                </label>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <?php if (count($banners) >= 5): ?>
            <div class="muted" style="font-size:.78rem;">Limit of 5 reached — tick “Remove” on one to upload a new one.</div>
          <?php else: ?>
            <input type="file" name="banner[]" accept="image/*" multiple style="margin-top:6px;">
          <?php endif; ?>
        </div>

        <div class="card">
          <h3>Order &amp; bill numbering</h3>
          <div class="form-row">
            <div>
              <label>Order code prefix <span class="muted">(default CK)</span></label>
              <input type="text" name="order_prefix" maxlength="6" value="<?= htmlspecialchars($tenant['order_prefix'] ?? 'CK') ?>" placeholder="CK" style="text-transform:uppercase;">
              <div class="muted" style="font-size:.78rem;">New orders look like <span class="mono"><?= htmlspecialchars($tenant['order_prefix'] ?? 'CK') ?>261030AB12</span>. Existing orders keep their codes.</div>
            </div>
            <div>
              <label>Finalized bill prefix <span class="muted">(default CR)</span></label>
              <input type="text" name="bill_prefix" maxlength="6" value="<?= htmlspecialchars($tenant['bill_prefix'] ?? 'CR') ?>" placeholder="CR" style="text-transform:uppercase;">
              <div class="muted" style="font-size:.78rem;">Finalized bills: <span class="mono"><?= htmlspecialchars($tenant['bill_prefix'] ?? 'CR') ?>26/27 00001</span>. Series restarts automatically every 1 April.</div>
            </div>
          </div>
        </div>

        <div class="card">
          <h3>GST</h3>
          <div class="form-row">
            <div>
              <label>GST mode</label>
              <select name="gst_mode">
                <option value="none" <?= ($tenant['gst_mode'] ?? '') === 'none' || ($tenant['gst_mode'] ?? '') === 'off' ? 'selected' : '' ?>>No GST</option>
                <option value="inclusive" <?= ($tenant['gst_mode'] ?? 'inclusive') === 'inclusive' ? 'selected' : '' ?>>Inclusive (prices already include GST)</option>
                <option value="exclusive" <?= ($tenant['gst_mode'] ?? '') === 'exclusive' ? 'selected' : '' ?>>Exclusive (GST added on top)</option>
              </select>
            </div>
            <div>
              <label>Default GST % (split evenly as CGST + SGST on the bill)</label>
              <input type="number" step="0.01" name="gst_percent" value="<?= htmlspecialchars($tenant['gst_percent'] ?? 5) ?>">
              <p class="muted" style="margin-top:4px;">Used for any category that doesn't have its own rate. Set a different rate per category from <a href="/admin/menu.php">Products →</a>.</p>
            </div>
          </div>
        </div>

        <div class="card">
          <h3>Delivery &amp; Payment</h3>
          <p class="muted" style="margin-top:-6px;">This fee and threshold are used when no delivery area is selected/configured, and for any area marked "Standard" below.</p>
          <div class="form-row">
            <div><label>Delivery fee</label><input type="number" step="0.01" name="delivery_fee" value="<?= htmlspecialchars($tenant['default_delivery_fee'] ?? 30) ?>"></div>
            <div><label>Free delivery above (0 = never free)</label><input type="number" step="0.01" name="free_delivery_above" value="<?= htmlspecialchars($tenant['free_delivery_above'] ?? 500) ?>"></div>
          </div>
          <div class="form-row">
            <div>
              <label>Minimum order amount (optional)</label>
              <input type="number" step="0.01" min="0" name="min_order_amount" value="<?= htmlspecialchars($tenant['min_order_amount'] ?? 0) ?>" placeholder="0 = no minimum">
              <p class="muted" style="margin-top:4px;">Leave 0 for no minimum. If set, customers can't place an order below this item total (before discounts and delivery) — the cart tells them how much more to add. Applies to every order type.</p>
            </div>
            <div></div>
          </div>
          <div class="form-row">
            <div><label>Currency symbol</label><input type="text" name="currency_symbol" value="<?= htmlspecialchars($tenant['currency_symbol'] ?? '₹') ?>" style="width:80px;"></div>
            <div><label>UPI ID (leave blank to hide QR)</label><input type="text" name="upi_id" value="<?= htmlspecialchars($tenant['upi_id'] ?? '') ?>" placeholder="yourname@upi"></div>
          </div>
          <div class="checkbox-row"><input type="checkbox" name="accept_cash" id="ac" <?= (!isset($tenant['accept_cash']) || !empty($tenant['accept_cash'])) ? 'checked' : '' ?>><label for="ac" style="margin:0;">Accept cash</label></div>
          <div class="checkbox-row"><input type="checkbox" name="accept_online" id="ao" <?= (!isset($tenant['accept_online']) || !empty($tenant['accept_online'])) ? 'checked' : '' ?>><label for="ao" style="margin:0;">Accept online (UPI QR)</label></div>
        </div>

        <div class="card">
          <h3>Order modes</h3>
          <p class="muted" style="margin-top:-6px;">Turn on only the modes this shop actually needs — customers only see enabled modes at checkout.</p>
          <div class="checkbox-row"><input type="checkbox" name="mode_delivery_enabled" id="mde" <?= (!isset($tenant['mode_delivery_enabled']) || !empty($tenant['mode_delivery_enabled'])) ? 'checked' : '' ?>><label for="mde" style="margin:0;">🛵 Delivery</label></div>
          <div class="checkbox-row"><input type="checkbox" name="mode_pickup_enabled" id="mpe" <?= (!isset($tenant['mode_pickup_enabled']) || !empty($tenant['mode_pickup_enabled'])) ? 'checked' : '' ?>><label for="mpe" style="margin:0;">🥡 Pickup</label></div>
          <div class="checkbox-row"><input type="checkbox" name="mode_ecom_enabled" id="mee" <?= (!empty($tenant['mode_ecom_enabled'])) ? 'checked' : '' ?>><label for="mee" style="margin:0;">📦 Ecom (ship by courier)</label></div>
          <div style="max-width:320px;margin-top:10px;">
            <label for="ecc">📦 Courier charge for ship orders</label>
            <input type="number" step="0.01" min="0" name="ecom_courier_charge" id="ecc" value="<?= htmlspecialchars($tenant['ecom_courier_charge'] ?? 60) ?>" placeholder="0 = free shipping">
            <p class="muted" style="margin-top:4px;">Flat amount added to every Ecom (ship by courier) order as the delivery fee — shown in the cart and on the bill. 0 = free shipping.</p>
          </div>
          <p class="muted" style="margin-top:8px;">When Ecom is on, add your courier companies from <a href="/admin/couriers.php">Couriers →</a>.</p>
        </div>

        <div class="card">
          <h3>Payment gateway</h3>
          <p class="muted" style="margin-top:-6px;">Lets customers pay online anytime — including for Cash on Delivery orders — via a "Pay Now" link on their order page.</p>
          <div class="form-row">
            <div>
              <label>Gateway</label>
              <select name="payment_gateway">
                <option value="none" <?= ($tenant['payment_gateway'] ?? 'none') === 'none' ? 'selected' : '' ?>>None</option>
                <option value="razorpay" <?= ($tenant['payment_gateway'] ?? '') === 'razorpay' ? 'selected' : '' ?>>Razorpay</option>
              </select>
            </div>
            <div style="align-self:center;">
              <div class="checkbox-row" style="margin-top:22px;">
                <input type="checkbox" name="razorpay_active" id="rza" <?= !empty($tenant['razorpay_active']) ? 'checked' : '' ?>>
                <label for="rza" style="margin:0;">Active — show "Pay Now" to customers</label>
              </div>
            </div>
          </div>
          <div class="form-row">
            <div><label>Razorpay Key ID</label><input type="text" name="razorpay_key_id" value="<?= htmlspecialchars($tenant['razorpay_key_id'] ?? '') ?>" placeholder="rzp_live_xxxxxxxx"></div>
            <div><label>Razorpay Key Secret</label><input type="password" name="razorpay_key_secret" value="<?= htmlspecialchars($tenant['razorpay_key_secret'] ?? '') ?>" autocomplete="off"></div>
          </div>
          <p class="muted">Get these from your Razorpay dashboard → Settings → API Keys.</p>
        </div>

        <div class="card">
          <h3>Shop hours</h3>
          <p class="muted" style="margin-top:-6px;">Optional. When on, the site stays browsable outside these hours but ordering is disabled with a message showing when you reopen.</p>
          <div class="checkbox-row">
            <input type="checkbox" name="shop_hours_enabled" id="she" <?= !empty($tenant['shop_hours_enabled']) ? 'checked' : '' ?>>
            <label for="she" style="margin:0;">Enable shop hours</label>
          </div>
          <div class="form-row">
            <div><label>Opens at</label><input type="time" name="shop_open_time" value="<?= htmlspecialchars($tenant['shop_open_time'] ?? '07:30') ?>"></div>
            <div><label>Closes at</label><input type="time" name="shop_close_time" value="<?= htmlspecialchars($tenant['shop_close_time'] ?? '19:30') ?>"></div>
          </div>
        </div>

        <div class="card">
          <h3>Live delivery tracking</h3>
          <p class="muted" style="margin-top:-6px;">When on, an assigned delivery agent's live location is shown to the customer on their order page while the order is out for delivery.</p>
          <div class="checkbox-row">
            <input type="checkbox" name="live_tracking_enabled" id="lte" <?= (!isset($tenant['live_tracking_enabled']) || !empty($tenant['live_tracking_enabled'])) ? 'checked' : '' ?>>
            <label for="lte" style="margin:0;">Enable live agent tracking</label>
          </div>
        </div>

        <div class="card">
          <h3>WhatsApp auto-send (optional)</h3>
          <p class="muted">Leave blank to use free click-to-send WhatsApp links (default, no setup needed). Fill these in only if you have a Meta WhatsApp Cloud API account and want status updates sent automatically without a click.</p>
          <div class="form-row">
            <div><label>Cloud API access token</label><input type="text" name="whatsapp_api_token" value="<?= htmlspecialchars($tenant['whatsapp_api_token'] ?? '') ?>"></div>
            <div><label>Phone number ID</label><input type="text" name="whatsapp_api_phone_id" value="<?= htmlspecialchars($tenant['whatsapp_api_phone_id'] ?? '') ?>"></div>
          </div>
        </div>

        <button class="btn btn-primary" type="submit">Save settings</button>
      </form>

      <!-- 4. Delivery Areas & Charges -->
      <div class="card">
        <h3>Delivery Areas &amp; Charges</h3>
        <p class="muted">Add the localities you deliver to. Each area can be either:</p>
        <p class="muted" style="margin-top:-8px;">• <strong>Fixed</strong> — always charges its own set amount, on its own, regardless of order value (does not combine with, or get waived by, "Free delivery above").<br>
        • <strong>Standard</strong> — follows the general Delivery fee / Free delivery above rule above (charge below the threshold, free above it) — use this for areas you don't want a special fixed rate for.</p>
        <p class="muted">If you add at least one area, customers must pick one at checkout. Leave the list empty to allow any address with no restriction (using the general rule for everyone).</p>
        <form method="post" action="/admin/delivery_areas_action.php" style="display:flex;gap:10px;align-items:flex-end;margin-top:10px;flex-wrap:wrap;">
          <input type="hidden" name="do" value="add">
          <div style="flex:1;min-width:200px;"><label>Area name</label><input type="text" name="name" placeholder="e.g. Sector 5, Solan" required></div>
          <div style="width:170px;"><label>Charge type</label>
            <select name="charge_type" class="area-charge-type-input" onchange="this.closest('form').querySelector('.area-charge-amount').disabled = (this.value==='standard');">
              <option value="fixed">Fixed amount</option>
              <option value="standard">Standard (order-value based)</option>
            </select>
          </div>
          <div style="width:160px;"><label>Fixed charge</label><input type="number" step="0.01" min="0" name="delivery_charge" placeholder="0.00" class="area-charge-amount"></div>
          <button class="btn btn-primary" type="submit">Add area</button>
        </form>
        <div class="table-wrap" style="margin-top:14px;">
        <table>
          <thead><tr><th>Area</th><th>Charge type</th><th>Fixed charge</th><th>Active</th><th>Actions</th></tr></thead>
          <tbody>
            <?php foreach ($areas as $a): ?>
              <tr>
                <td><?= htmlspecialchars($a['name']) ?></td>
                <td>
                  <form method="post" action="/admin/delivery_areas_action.php" style="display:flex;gap:6px;align-items:center;">
                    <input type="hidden" name="do" value="update"><input type="hidden" name="id" value="<?= $a['id'] ?>">
                    <select name="charge_type" class="area-charge-type-input" style="padding:5px 6px;font-size:.82rem;" onchange="this.closest('form').querySelector('.area-charge-amount').disabled = (this.value==='standard');">
                      <option value="fixed" <?= ($a['charge_type'] ?? 'fixed') === 'fixed' ? 'selected' : '' ?>>Fixed</option>
                      <option value="standard" <?= ($a['charge_type'] ?? '') === 'standard' ? 'selected' : '' ?>>Standard</option>
                    </select>
                    <input type="number" step="0.01" min="0" name="delivery_charge" value="<?= htmlspecialchars($a['delivery_charge']) ?>" style="width:90px;padding:5px 6px;font-size:.82rem;" class="area-charge-amount" <?= ($a['charge_type'] ?? '') === 'standard' ? 'disabled' : '' ?>>
                    <button class="btn btn-ghost btn-sm" type="submit">Save</button>
                  </form>
                </td>
                <td class="muted" style="font-size:.78rem;">
                  <?= ($a['charge_type'] ?? 'fixed') === 'fixed' ? '₹' . number_format($a['delivery_charge'], 2) . ' always' : 'Uses Delivery fee / Free delivery above' ?>
                </td>
                <td>
                  <?php if (!empty($a['is_active'])): ?>
                    <a href="/admin/delivery_areas_action.php?do=toggle&id=<?= $a['id'] ?>" class="badge" style="background:#3E6650;text-decoration:none;">Active</a>
                  <?php else: ?>
                    <a href="/admin/delivery_areas_action.php?do=toggle&id=<?= $a['id'] ?>" class="badge" style="background:#B5402A;text-decoration:none;">Inactive</a>
                  <?php endif; ?>
                </td>
                <td class="actions"><a class="btn btn-danger btn-sm" href="/admin/delivery_areas_action.php?do=delete&id=<?= $a['id'] ?>" onclick="return confirm('Delete this area?')">Delete</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        </div>
      </div>

      <!-- 5. Delivery Time Slots -->
      <div class="card">
        <h3>Delivery Time Slots</h3>
        <p class="muted">Add delivery time windows customers can choose at checkout (e.g. "9:00 AM – 11:00 AM", "2:00 PM – 5:00 PM"). Leave empty to hide this option and not ask customers for a preferred window.</p>
        <form method="post" action="/admin/delivery_slots_action.php" style="display:flex;gap:10px;align-items:flex-end;margin-top:10px;flex-wrap:wrap;">
          <input type="hidden" name="do" value="add">
          <div style="flex:1;min-width:200px;"><label>Slot label</label><input type="text" name="label" placeholder="e.g. 9:00 AM - 11:00 AM" required></div>
          <div style="width:140px;"><label>Start time <span class="muted">(optional)</span></label><input type="time" name="start_time"></div>
          <div style="width:140px;"><label>End time <span class="muted">(optional)</span></label><input type="time" name="end_time"></div>
          <button class="btn btn-primary" type="submit">Add slot</button>
        </form>
        <div class="table-wrap" style="margin-top:14px;">
        <table>
          <thead><tr><th>Slot</th><th>Window</th><th>Active</th><th>Actions</th></tr></thead>
          <tbody>
            <?php if (empty($slots)): ?>
              <tr><td colspan="4" class="muted" style="text-align:center;padding:16px;">No slots added — customers won't be asked for a delivery time.</td></tr>
            <?php else: ?>
              <?php foreach ($slots as $sl): ?>
                <tr>
                  <td><?= htmlspecialchars($sl['label']) ?></td>
                  <td class="muted" style="font-size:.78rem;">
                    <?= (!empty($sl['start_time']) && !empty($sl['end_time'])) ? htmlspecialchars($sl['start_time'] . ' – ' . $sl['end_time']) : 'Anytime in slot' ?>
                  </td>
                  <td>
                    <?php if (!empty($sl['is_active'])): ?>
                      <a href="/admin/delivery_slots_action.php?do=toggle&id=<?= $sl['id'] ?>" class="badge" style="background:#3E6650;text-decoration:none;">Active</a>
                    <?php else: ?>
                      <a href="/admin/delivery_slots_action.php?do=toggle&id=<?= $sl['id'] ?>" class="badge" style="background:#B5402A;text-decoration:none;">Inactive</a>
                    <?php endif; ?>
                  </td>
                  <td class="actions">
                    <a class="btn btn-danger btn-sm" href="/admin/delivery_slots_action.php?do=delete&id=<?= $sl['id'] ?>" onclick="return confirm('Delete this slot?')">Delete</a>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
        </div>
      </div>

      <!-- 6. Agent Payouts -->
      <div class="card">
        <h3>Agent Payouts</h3>
        <p class="muted">Agents earn on every order they mark Delivered, and can request a payout from their panel once their balance is ready. Process requests from <a href="/admin/agent_claims.php">Agent Payouts</a>.</p>
        <div class="form-row">
          <div><label>Minimum payout per delivery</label><input type="number" step="0.01" min="0" name="agent_min_payout" value="<?= htmlspecialchars($tenant['agent_min_payout'] ?? 0) ?>" form="mainSettingsForm"></div>
          <div><label>Minimum balance to claim</label><input type="number" step="0.01" min="0" name="agent_claim_min" value="<?= htmlspecialchars($tenant['agent_claim_min'] ?? 0) ?>" form="mainSettingsForm"></div>
        </div>
        <p class="muted" style="margin-top:-6px;">"Minimum payout per delivery" is a floor on what an agent earns per order, not an extra amount on top: for a free-delivery order, or one where the area's delivery charge is lower than this, the agent gets this minimum instead; for an order where the delivery charge is higher, the agent still gets the full (higher) actual charge. Set to 0 to always pay agents exactly what the customer was charged for delivery.</p>
        <button class="btn btn-primary btn-sm" type="submit" form="mainSettingsForm">Save</button>
      </div>

    </div>
  </div>
</div>

<nav class="bottom-nav">
  <a href="/admin/dashboard.php" class=""><span>📊</span>Dashboard</a>
  <a href="/admin/orders.php" class="">
    <span style="position:relative;">📋<span class="nav-badge" id="bottomNavOrdersBadge" style="position:absolute;top:-6px;right:-10px;display:<?= $countActiveOrders > 0 ? 'inline-flex' : 'none' ?>;"><?= $countActiveOrders ?></span></span>Orders
  </a>
  <a href="/admin/bills.php" class=""><span>🧾</span>Bills</a>
  <a href="/admin/menu.php" class=""><span>🛍️</span>Products</a>
  <a href="/admin/settings.php" class="active"><span>⚙️</span>Settings</a>
</nav>

<script>
window.NOTIFY_CONFIG = {
  mode: 'admin',
  countsUrl: "/admin/order_counts.php",
  notificationsUrl: "/admin/notifications_ajax.php",
  billUrl: "/admin/bill.php",
  soundUrl: "/assets/sounds/new_order.wav",
  initialNew: <?= $countActiveOrders ?>
};

const STOREFRONT_PRESETS = <?= json_encode(get_storefront_types(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

function applyStorefrontPreset(type) {
  if (!STOREFRONT_PRESETS[type]) return;
  const badges = STOREFRONT_PRESETS[type].badges;
  for (let i = 0; i < 3; i++) {
    if (badges[i]) {
      const elIcon = document.getElementById('badge_icon_' + i);
      const elTitle = document.getElementById('badge_title_' + i);
      const elDesc = document.getElementById('badge_desc_' + i);
      if (elIcon) elIcon.value = badges[i].icon;
      if (elTitle) elTitle.value = badges[i].title;
      if (elDesc) elDesc.value = badges[i].desc;
    }
  }
}

function resetToPresetBadges() {
  const sel = document.getElementById('storefrontTypeSelect');
  if (sel) applyStorefrontPreset(sel.value);
}
</script>
<script src="/admin/assets/admin.js?v=3"></script>
</body>
</html>
