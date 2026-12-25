<?php
/**
 * Aapnastore - Vendor Store Onboarding Wizard
 * Provisions Vendor Admin (/admin/) & Rider Panel (/agent/) ONLY — no per-store websites/PWAs.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/auth.php';

require_superadmin();
$pdo = get_db();

$successData = null;
$error = '';

$storeCategories = [
    'Grocery & Staples',
    'Fruits & Vegetables',
    'Restaurant & Cloud Kitchen',
    'Pharmacy & Wellness',
    'Bakery & Cafe',
    'Meat & Fresh Fish',
    'Electronics & Gadgets',
    'Fashion & Boutique',
    'General',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $storeName = trim($_POST['store_name'] ?? '');
    $subdomain = strtolower(trim($_POST['subdomain'] ?? ''));
    $subdomain = trim(preg_replace('/[^a-z0-9\-]/', '', $subdomain), '-');
    $city = trim($_POST['city'] ?? 'Guwahati');
    $address = trim($_POST['address'] ?? ($city . ', Assam'));

    $ownerName = trim($_POST['owner_name'] ?? '');
    $ownerPhone = normalize_phone($_POST['owner_phone'] ?? '');
    $storefrontType = trim($_POST['storefront_type'] ?? 'grocery');
    $allowedTypes = array_keys(get_storefront_types());
    if (!in_array($storefrontType, $allowedTypes, true)) {
        $storefrontType = 'grocery';
    }
    $storeCategory = trim($_POST['store_category'] ?? 'General');
    $adminUser = trim($_POST['admin_user'] ?? 'admin');
    $adminPass = trim($_POST['admin_pass'] ?? 'admin#2026');
    $commissionPercent = max(0, min(50, (float)($_POST['commission_percent'] ?? PLATFORM_COMMISSION_PERCENT)));
    $commissionLimit = max(0, (float)($_POST['commission_limit'] ?? DEFAULT_COMMISSION_LIMIT));
    $autoPause = isset($_POST['auto_pause_on_limit']) ? 1 : 0;
    $lat = is_numeric($_POST['lat'] ?? '') ? (float)$_POST['lat'] : 26.1445;
    $lng = is_numeric($_POST['lng'] ?? '') ? (float)$_POST['lng'] : 91.7362;
    $serviceRadiusKm = max(1, min(100, (float)($_POST['service_radius_km'] ?? 10)));
    $seedCatalog = !empty($_POST['seed_catalog']);

    if ($storeName === '' || $subdomain === '' || !is_valid_phone($ownerPhone)) {
        $error = "Please provide Store Name, Store Slug, and a valid 10-digit Owner Phone.";
    } else {
        $stmtCheck = $pdo->prepare("SELECT id FROM tenants WHERE subdomain = ? LIMIT 1");
        $stmtCheck->execute([$subdomain]);
        if ($stmtCheck->fetch()) {
            $error = "Store slug '{$subdomain}' is already taken. Please choose another slug.";
        } else {
            $defaultBanners = json_encode([
                '/uploads/demo_banner_1.jpg',
                '/uploads/demo_banner_2.jpg',
            ]);
            $defaultLogo = '/uploads/demo_logo.jpg';
            $defaultTagline = 'Fresh groceries & daily essentials in 15–30 mins';
            $defaultTimeTag = '15-30 Mins';

            $stmtT = $pdo->prepare("INSERT INTO tenants (
                subdomain, custom_domain, name, tagline, phone, whatsapp_number,
                address, city, state, currency_symbol, logo_url, banner_images,
                delivery_time_tag, is_active, is_open, license_valid_until, license_key,
                storefront_type, store_category, lat, lng, service_radius_km,
                commission_percent, commission_limit, auto_pause_on_limit, commission_paused
            ) VALUES (?, NULL, ?, ?, ?, ?, ?, ?, 'Assam', '₹', ?, ?, ?, 1, 1, '2099-12-31', '', ?, ?, ?, ?, ?, ?, ?, ?, 0)");
            $stmtT->execute([
                $subdomain, $storeName, $defaultTagline, $ownerPhone, $ownerPhone,
                $address, $city ?: 'Guwahati',
                $defaultLogo, $defaultBanners, $defaultTimeTag,
                $storefrontType, $storeCategory, $lat, $lng, $serviceRadiusKm,
                $commissionPercent, $commissionLimit, $autoPause
            ]);
            $newTenantId = (int)$pdo->lastInsertId();

            // Admin Staff User
            $passHash = password_hash($adminPass, PASSWORD_DEFAULT);
            $pdo->prepare("INSERT INTO users (tenant_id, username, password_hash, role, display_name) VALUES (?, ?, ?, 'admin', ?)")
                ->execute([$newTenantId, $adminUser, $passHash, $ownerName ?: 'Store Owner']);

            if ($seedCatalog) {
                seed_tenant_store_full($pdo, $newTenantId, $ownerPhone, $storeName);
            } else {
                // Seed minimal default delivery area, slot & starter rider without demo products
                $riderHash = password_hash('123456', PASSWORD_DEFAULT);
                $pdo->prepare("INSERT INTO agents (tenant_id, fleet_type, name, phone, username, password_hash, is_active, is_available, commission_per_order) VALUES (?, 'store', 'Store Rider 1', ?, 'rider1', ?, 1, 1, 25)")
                    ->execute([$newTenantId, $ownerPhone, $riderHash]);
                $pdo->prepare("INSERT INTO delivery_areas (tenant_id, name, delivery_charge, charge_type, is_active) VALUES (?, ?, 30, 'standard', 1)")
                    ->execute([$newTenantId, ($city ?: 'Guwahati') . ' Central']);
                $pdo->prepare("INSERT INTO `groups` (tenant_id, name, sort_order) VALUES (?, 'General', 1)")
                    ->execute([$newTenantId]);
                $gId = (int)$pdo->lastInsertId();
                $pdo->prepare("INSERT INTO categories (tenant_id, group_id, name, gst_rate, sort_order) VALUES (?, ?, 'All Products', 5, 1)")
                    ->execute([$newTenantId, $gId]);
            }

            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $currHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $storeUrl = "{$scheme}://{$currHost}/?store_id={$newTenantId}";
            $adminUrl = "{$scheme}://{$currHost}/admin/login.php?store={$subdomain}";
            $riderUrl = "{$scheme}://{$currHost}/agent/login.php?store={$subdomain}";

            $waMsg = "🎉 *Welcome to Aapnastore! Your Vendor Portal is LIVE!*\n\n"
                   . "🏪 *Store:* {$storeName}\n"
                   . "🛍️ *Unified Aapnastore Listing:* {$storeUrl}\n"
                   . "💸 *Commission:* {$commissionPercent}% per delivered order (₹0 Setup Fee)\n\n"
                   . "🔐 *Vendor Admin Panel:* {$adminUrl}\n"
                   . "👤 *Username:* {$adminUser}\n"
                   . "🔑 *Password:* {$adminPass}\n\n"
                   . "🛵 *Rider Panel:* {$riderUrl}\n"
                   . "👤 *Rider Username:* rider1\n"
                   . "🔑 *Rider Password:* 123456";

            $successData = [
                'tenant_id' => $newTenantId,
                'store_name' => $storeName,
                'subdomain' => $subdomain,
                'store_url' => $storeUrl,
                'admin_url' => $adminUrl,
                'rider_url' => $riderUrl,
                'admin_user' => $adminUser,
                'admin_pass' => $adminPass,
                'commission_percent' => $commissionPercent,
                'commission_limit' => $commissionLimit,
                'wa_msg' => $waMsg,
                'owner_phone' => $ownerPhone,
            ];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Onboard Vendor — <?= APP_NAME ?> SuperAdmin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=Work+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
  <style>
    body { background: #0f172a; color: #f8fafc; font-family: 'Work Sans', sans-serif; margin: 0; padding: 24px; }
    .container { max-width: 820px; margin: 0 auto; }
    .header-nav { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; padding-bottom: 16px; border-bottom: 1px solid #334155; flex-wrap: wrap; gap: 10px; }
    .header-nav a { color: #38bdf8; text-decoration: none; font-weight: 600; }
    .card { background: #1e293b; border: 1px solid #334155; border-radius: 12px; padding: 28px; }
    .card h2 { margin-top: 0; font-family: 'Fraunces', serif; color: #f8fafc; }
    label { display: block; font-size: 0.78rem; font-weight: 700; text-transform: uppercase; color: #cbd5e1; margin-bottom: 6px; }
    .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
    .form-grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 16px; }
    @media (max-width: 640px) { .form-grid, .form-grid-3 { grid-template-columns: 1fr; } }
    input[type=text], input[type=number], input[type=password], select { width: 100%; padding: 11px 14px; background: #0f172a; border: 1px solid #334155; border-radius: 6px; color: #fff; font-size: 0.94rem; box-sizing: border-box; margin-bottom: 16px; }
    .btn-deploy { background: #22c55e; color: #022c22; font-size: 1.02rem; padding: 14px; border: none; border-radius: 8px; font-weight: 700; width: 100%; cursor: pointer; margin-top: 8px; }
    .btn-deploy:hover { background: #16a34a; color: #fff; }
    .alert-err { background: rgba(239, 68, 68, 0.2); border: 1px solid #ef4444; color: #fca5a5; padding: 12px; border-radius: 6px; margin-bottom: 16px; }
    .success-modal { background: #022c22; border: 2px solid #22c55e; border-radius: 12px; padding: 24px; margin-bottom: 24px; }
    .success-modal h2 { color: #86efac; margin-top: 0; }
    .credential-box { background: #0f172a; border-radius: 8px; padding: 16px; font-family: 'JetBrains Mono', monospace; font-size: 0.88rem; line-height: 1.7; color: #e2e8f0; margin-bottom: 16px; }
    .btn-wa { display: inline-flex; align-items: center; gap: 8px; background: #25d366; color: #fff; padding: 10px 18px; border-radius: 6px; text-decoration: none; font-weight: 700; font-size: 0.92rem; }
    .btn-open { display: inline-flex; align-items: center; gap: 6px; background: #38bdf8; color: #0f172a; padding: 10px 18px; border-radius: 6px; text-decoration: none; font-weight: 700; margin-left: 10px; }
    .template-box { background: rgba(56, 189, 248, 0.08); border: 1px dashed #38bdf8; border-radius: 10px; padding: 14px; margin-bottom: 22px; }
    .template-pills { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 8px; }
    .btn-pill { background: #0f172a; border: 1px solid #334155; color: #f1f5f9; padding: 8px 14px; border-radius: 999px; font-size: 0.82rem; font-weight: 600; cursor: pointer; }
    .btn-pill:hover { background: #38bdf8; border-color: #38bdf8; color: #0f172a; }
    .check-panel { margin: 6px 0 14px 0; background: #0f172a; padding: 12px 16px; border-radius: 8px; border: 1px solid #334155; display: flex; align-items: center; gap: 10px; }
  </style>
</head>
<body>
  <div class="container">
    <div class="header-nav">
      <div><a href="/superadmin/">← Back to Master Dashboard</a></div>
      <div style="display:flex;gap:16px;">
        <a href="/superadmin/fleet.php">🛵 Platform Fleet</a>
        <a href="/superadmin/orders.php">📦 All Orders</a>
        <a href="/superadmin/logout.php" style="color:#f87171;">Logout</a>
      </div>
    </div>

    <?php if ($successData): ?>
      <div class="success-modal">
        <h2>🎉 Vendor Store Onboarded on <?= APP_NAME ?>!</h2>
        <p>Vendor Admin Panel &amp; Rider Panel are active. Store is listed in the unified <?= APP_NAME ?> storefront (₹0 setup fee, commission-based).</p>
        <div class="credential-box">
          <div>🏪 <strong>Store:</strong> <?= htmlspecialchars($successData['store_name']) ?> (#<?= (int)$successData['tenant_id'] ?>)</div>
          <div>🛍️ <strong>Aapnastore Listing:</strong> <a href="<?= htmlspecialchars($successData['store_url']) ?>" target="_blank" style="color:#38bdf8;"><?= htmlspecialchars($successData['store_url']) ?></a></div>
          <div>🔐 <strong>Vendor Admin Portal:</strong> <a href="<?= htmlspecialchars($successData['admin_url']) ?>" target="_blank" style="color:#38bdf8;"><?= htmlspecialchars($successData['admin_url']) ?></a></div>
          <div>🛵 <strong>Rider Panel:</strong> <a href="<?= htmlspecialchars($successData['rider_url']) ?>" target="_blank" style="color:#38bdf8;"><?= htmlspecialchars($successData['rider_url']) ?></a></div>
          <div>👤 <strong>Username:</strong> <?= htmlspecialchars($successData['admin_user']) ?> &nbsp;|&nbsp; 🔑 <strong>Password:</strong> <?= htmlspecialchars($successData['admin_pass']) ?></div>
          <div>💸 <strong>Commission Rate:</strong> <?= number_format($successData['commission_percent'], 1) ?>% per order (Credit Limit: ₹<?= number_format($successData['commission_limit']) ?>)</div>
        </div>
        <div>
          <a class="btn-wa" href="https://wa.me/<?= preg_replace('/[^0-9]/', '', $successData['owner_phone']) ?>?text=<?= urlencode($successData['wa_msg']) ?>" target="_blank">💬 Send Details on WhatsApp</a>
          <a class="btn-open" href="/superadmin/impersonate.php?id=<?= (int)$successData['tenant_id'] ?>" target="_blank">🚀 Open Vendor Admin →</a>
        </div>
      </div>
    <?php endif; ?>

    <div class="card">
      <h2>🚀 Onboard New Vendor Store</h2>
      <p style="color:#94a3b8;margin-top:0;margin-bottom:20px;">Creates Vendor Admin Panel (<code>/admin/</code>) &amp; Rider Panel (<code>/agent/</code>) and lists the store inside the single unified <?= APP_NAME ?> marketplace.</p>

      <div class="template-box">
        <label style="color:#38bdf8;margin:0;">⚡ 1-Click Quick-Fill Presets:</label>
        <div class="template-pills">
          <button type="button" class="btn-pill" onclick="applyTemplate('grocery')">🛒 Grocery &amp; Mart</button>
          <button type="button" class="btn-pill" onclick="applyTemplate('organic')">🥦 Fresh Organics</button>
          <button type="button" class="btn-pill" onclick="applyTemplate('restaurant')">🍛 Cloud Kitchen</button>
          <button type="button" class="btn-pill" onclick="applyTemplate('pharmacy')">💊 Pharmacy</button>
          <button type="button" class="btn-pill" onclick="applyTemplate('bakery')">🥖 Bakery</button>
          <button type="button" class="btn-pill" onclick="applyTemplate('meat')">🥩 Meat &amp; Fish</button>
          <button type="button" class="btn-pill" onclick="applyTemplate('electronics')">📱 Electronics</button>
          <button type="button" class="btn-pill" onclick="applyTemplate('fashion')">👗 Fashion</button>
        </div>
      </div>

      <?php if ($error): ?>
        <div class="alert-err"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>

      <form method="post" id="provisionForm">
        <?= csrf_field() ?>
        <div class="form-grid">
          <div>
            <label>Store Name *</label>
            <input type="text" name="store_name" id="storeName" required placeholder="e.g. Guwahati Fresh Mart" value="<?= htmlspecialchars($_POST['store_name'] ?? '') ?>" oninput="autoSlug()">
          </div>
          <div>
            <label>Internal Store Slug *</label>
            <input type="text" name="subdomain" id="subdomain" required placeholder="e.g. guwahati-fresh" value="<?= htmlspecialchars($_POST['subdomain'] ?? '') ?>">
          </div>
        </div>

        <div class="form-grid">
          <div>
            <label>Storefront Type *</label>
            <select name="storefront_type" id="storefrontType">
              <?php foreach (get_storefront_types() as $stKey => $stVal): ?>
                <option value="<?= htmlspecialchars($stKey) ?>" <?= ($stKey === ($_POST['storefront_type'] ?? 'grocery')) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($stVal['label']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label>Marketplace Category *</label>
            <select name="store_category" id="storeCategory">
              <?php foreach ($storeCategories as $cat): ?>
                <option value="<?= htmlspecialchars($cat) ?>" <?= ($cat === ($_POST['store_category'] ?? 'Grocery & Staples')) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($cat) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="form-grid">
          <div>
            <label>City *</label>
            <input type="text" name="city" id="storeCity" placeholder="e.g. Guwahati" value="<?= htmlspecialchars($_POST['city'] ?? 'Guwahati') ?>">
          </div>
          <div>
            <label>Store Address</label>
            <input type="text" name="address" id="storeAddress" placeholder="e.g. Beltola Tiniali, Guwahati" value="<?= htmlspecialchars($_POST['address'] ?? '') ?>">
          </div>
        </div>

        <div class="form-grid-3">
          <div>
            <label>Latitude (Geo-Discovery)</label>
            <input type="number" step="0.000001" name="lat" value="<?= htmlspecialchars($_POST['lat'] ?? '26.1445') ?>">
          </div>
          <div>
            <label>Longitude (Geo-Discovery)</label>
            <input type="number" step="0.000001" name="lng" value="<?= htmlspecialchars($_POST['lng'] ?? '91.7362') ?>">
          </div>
          <div>
            <label>Service Radius (km)</label>
            <input type="number" step="0.5" min="1" max="100" name="service_radius_km" value="<?= htmlspecialchars($_POST['service_radius_km'] ?? '10') ?>">
          </div>
        </div>

        <div class="form-grid">
          <div>
            <label>Owner Full Name</label>
            <input type="text" name="owner_name" id="ownerName" placeholder="e.g. Rajesh Sharma" value="<?= htmlspecialchars($_POST['owner_name'] ?? '') ?>">
          </div>
          <div>
            <label>Owner Phone / WhatsApp *</label>
            <input type="text" name="owner_phone" id="ownerPhone" required placeholder="10-digit mobile e.g. 9854012345" value="<?= htmlspecialchars($_POST['owner_phone'] ?? '') ?>">
          </div>
        </div>

        <div class="form-grid">
          <div>
            <label>Admin Username</label>
            <input type="text" name="admin_user" value="<?= htmlspecialchars($_POST['admin_user'] ?? 'admin') ?>" required>
          </div>
          <div>
            <label>Admin Password</label>
            <input type="text" name="admin_pass" value="<?= htmlspecialchars($_POST['admin_pass'] ?? 'admin#2026') ?>" required>
          </div>
        </div>

        <div class="form-grid">
          <div>
            <label>Platform Commission (%) *</label>
            <input type="number" step="0.5" min="0" max="50" name="commission_percent" value="<?= htmlspecialchars($_POST['commission_percent'] ?? PLATFORM_COMMISSION_PERCENT) ?>" required>
          </div>
          <div>
            <label>Unpaid Commission Credit Limit (₹)</label>
            <input type="number" step="100" min="0" name="commission_limit" value="<?= htmlspecialchars($_POST['commission_limit'] ?? DEFAULT_COMMISSION_LIMIT) ?>">
          </div>
        </div>

        <div class="check-panel">
          <input type="checkbox" name="auto_pause_on_limit" id="autoPause" value="1" <?= !isset($_POST['store_name']) || !empty($_POST['auto_pause_on_limit']) ? 'checked' : '' ?> style="width:18px;height:18px;margin:0;cursor:pointer;">
          <label for="autoPause" style="margin:0;cursor:pointer;color:#f8fafc;font-size:0.9rem;text-transform:none;font-weight:500;">
            🛡️ <strong>Auto-pause store ordering</strong> when unpaid commission dues reach the credit limit
          </label>
        </div>

        <div class="check-panel">
          <input type="checkbox" name="seed_catalog" id="seedCatalog" value="1" <?= !isset($_POST['store_name']) || !empty($_POST['seed_catalog']) ? 'checked' : '' ?> style="width:18px;height:18px;margin:0;cursor:pointer;">
          <label for="seedCatalog" style="margin:0;cursor:pointer;color:#f8fafc;font-size:0.9rem;text-transform:none;font-weight:500;">
            📦 <strong>Pre-load Starter Catalog</strong> (popular categories, products, areas &amp; riders)
          </label>
        </div>

        <button type="submit" class="btn-deploy">⚡ Onboard Vendor (Admin + Rider Panel)</button>
      </form>
    </div>
  </div>

  <script>
    function autoSlug() {
      const name = document.getElementById('storeName').value;
      const slug = name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').substring(0, 32);
      document.getElementById('subdomain').value = slug;
    }
    function applyTemplate(type) {
      const rand = Math.floor(100 + Math.random() * 900);
      const map = {
        grocery: ['Daily Fresh Mart ' + rand, 'Rajesh Sharma', '98540' + rand + '11', 'grocery', 'Grocery & Staples'],
        organic: ['Green Valley Organics ' + rand, 'Pranab Das', '98540' + rand + '22', 'organic', 'Fruits & Vegetables'],
        restaurant: ['Red Chilly Kitchen ' + rand, 'Anupam Sen', '98540' + rand + '33', 'restaurant', 'Restaurant & Cloud Kitchen'],
        pharmacy: ['MedCare Wellness ' + rand, 'Bhaben Kalita', '98540' + rand + '44', 'pharmacy', 'Pharmacy & Wellness'],
        bakery: ['Cinnamon & Crust Bakery ' + rand, 'Nitu Baruah', '98540' + rand + '55', 'bakery', 'Bakery & Cafe'],
        meat: ['Prime Cuts & Fish ' + rand, 'Deepak Roy', '98540' + rand + '66', 'meat', 'Meat & Fresh Fish'],
        electronics: ['FastTrack Tech ' + rand, 'Vikram Jain', '98540' + rand + '77', 'electronics', 'Electronics & Gadgets'],
        fashion: ['Silk & Thread Boutique ' + rand, 'Rupali Saikia', '98540' + rand + '88', 'fashion', 'Fashion & Boutique']
      };
      const row = map[type];
      if (!row) return;
      document.getElementById('storeName').value = row[0];
      document.getElementById('ownerName').value = row[1];
      document.getElementById('ownerPhone').value = row[2];
      document.getElementById('storefrontType').value = row[3];
      document.getElementById('storeCategory').value = row[4];
      autoSlug();
    }
  </script>
</body>
</html>
