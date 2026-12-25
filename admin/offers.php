<?php
/**
 * Aapnastore - Offers & Coupons Management
 * 1:1 Pixel & Functional Match with CloudShop offers.php
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_login(['admin', 'manager']);
$pdo = get_db();
$tenantId = (int)$user['tenant_id'];

// Tenant settings
$stmtT = $pdo->prepare("SELECT * FROM tenants WHERE id = ?");
$stmtT->execute([$tenantId]);
$tenant = $stmtT->fetch();

// Dynamic orders count
$stmtActive = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE tenant_id = ? AND order_status IN ('new', 'accepted', 'ready', 'out_for_delivery')");
$stmtActive->execute([$tenantId]);
$countActiveOrders = (int)$stmtActive->fetchColumn();

// Dynamic claims count
$stmtClaims = $pdo->prepare("SELECT COUNT(*) FROM agent_claims WHERE tenant_id = ? AND status = 'pending'");
$stmtClaims->execute([$tenantId]);
$countPendingClaims = (int)$stmtClaims->fetchColumn();

// Fetch Reward Tiers
$stmtTiers = $pdo->prepare("SELECT * FROM reward_tiers WHERE tenant_id = ? ORDER BY min_order_amount ASC");
$stmtTiers->execute([$tenantId]);
$tiers = $stmtTiers->fetchAll();

if (empty($tiers)) {
    $pdo->prepare("INSERT INTO reward_tiers (tenant_id, min_order_amount, discount_type, discount_value, validity_days, is_active) VALUES (?, 1000, 'flat', 100, 30, 1)")
        ->execute([$tenantId]);
    header("Location: /admin/offers.php");
    exit;
}

// Fetch Coupons
$stmtCoupons = $pdo->prepare("SELECT * FROM coupons WHERE tenant_id = ? ORDER BY id DESC");
$stmtCoupons->execute([$tenantId]);
$coupons = $stmtCoupons->fetchAll();

if (empty($coupons)) {
    $pdo->prepare("INSERT INTO coupons (tenant_id, code, discount_type, discount_value, min_order_amount, usage_limit, is_active) VALUES (?, 'WELCOME-100', 'flat', 100, 0, NULL, 1)")
        ->execute([$tenantId]);
    header("Location: /admin/offers.php");
    exit;
}

// Coupon usages
$stmtUsed = $pdo->prepare("SELECT coupon_code, COUNT(*) as cnt FROM orders WHERE tenant_id = ? AND coupon_code IS NOT NULL AND coupon_code != '' GROUP BY coupon_code");
$stmtUsed->execute([$tenantId]);
$couponUsage = [];
foreach ($stmtUsed->fetchAll() as $r) {
    $couponUsage[strtoupper($r['coupon_code'])] = (int)$r['cnt'];
}

// Fetch Offers (Free items & BOGO)
$stmtOffers = $pdo->prepare("SELECT o.*, p1.name as free_item_name, p2.name as bogo_item_name 
    FROM offers o 
    LEFT JOIN products p1 ON o.free_item_id = p1.id 
    LEFT JOIN products p2 ON o.bogo_item_id = p2.id 
    WHERE o.tenant_id = ? ORDER BY o.id DESC");
$stmtOffers->execute([$tenantId]);
$offers = $stmtOffers->fetchAll();

// Fetch products for dropdowns
$stmtProds = $pdo->prepare("SELECT id, name FROM products WHERE tenant_id = ? AND is_available = 1 ORDER BY name ASC");
$stmtProds->execute([$tenantId]);
$allProducts = $stmtProds->fetchAll();

$flashMsg = $_SESSION['flash_msg'] ?? null;
unset($_SESSION['flash_msg']);

$storeHost = $_SERVER['HTTP_HOST'] ?? 'localhost:8000';
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$storeUrl = "$protocol://$storeHost/?store_id=" . (int)$tenantId;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Offers &amp; Coupons — <?= htmlspecialchars($tenant['name']) ?></title>
<meta name="theme-color" content="#4A141C">
<link rel="apple-touch-icon" href="/icons/icon-192.png">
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
    <a href="/admin/agent_claims.php<?= $sParam ?>" class="">💰 Agent Payouts <span class="nav-badge" id="sidebarClaimsBadge" style="display:<?= $countPendingClaims > 0 ? 'inline-flex' : 'none' ?>;"><?= $countPendingClaims ?></span></a>
    <a href="/admin/fixed_customers.php<?= $sParam ?>" class="">🏷️ Fixed Customers</a>
    <a href="/admin/couriers.php<?= $sParam ?>" class="">📦 Couriers</a>
    <a href="/admin/offers.php<?= $sParam ?>" class="active">🎁 Offers &amp; Coupons</a>
    <a href="/admin/users.php<?= $sParam ?>" class="">👤 Users &amp; Sessions</a>
    <a href="/admin/settings.php<?= $sParam ?>" class="">⚙️ Settings</a>
    <div class="logout"><a href="/admin/logout.php<?= $sParam ?>">↩ Log out</a></div>
  </aside>

  <div class="main">
    <div class="topbar">
      <button class="menu-toggle" onclick="document.getElementById('sidebar').classList.toggle('open')">☰</button>
      <h2 style="font-size:1.05rem;">Offers &amp; Coupons</h2>
      <div style="display:flex;align-items:center;gap:10px;">
        <a href="/?store_id=<?= (int)$tenantId ?>" target="_blank" rel="noopener" class="view-site-link" title="Preview listing inside unified Aapnastore marketplace">🛍️<span> View on Aapnastore ↗</span></a>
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

      <?php if ($flashMsg): ?>
        <div class="card" style="background:#e7f3ea;border:1px solid #3E6650;color:#225533;padding:12px 16px;border-radius:10px;margin-bottom:14px;font-weight:600;">
          <?= htmlspecialchars($flashMsg) ?>
        </div>
      <?php endif; ?>

      <!-- 1. Auto-Reward Tiers -->
      <div class="card">
        <h3>🏆 Auto-reward tiers for big orders</h3>
        <p class="muted">Set up as many tiers as you like — e.g. spend ₹1000 get ₹100 off, spend ₹2000 get ₹200 off. When an order crosses more than one tier, only the <strong>highest</strong> one applies — never stacked. The reward is a one-time coupon for the customer's next order, only issued once their payment is confirmed paid.</p>
        <form method="post" action="/admin/offers_action.php" class="form-row" style="margin-top:10px;">
          <input type="hidden" name="do" value="add_reward_tier">
          <div><label>Minimum order amount</label><input type="number" step="0.01" name="min_order_amount" required placeholder="1000.00"></div>
          <div><label>Reward type</label>
            <select name="discount_type">
              <option value="flat">Flat amount off</option>
              <option value="percent">Percent off</option>
            </select>
          </div>
          <div><label>Reward value</label><input type="number" step="0.01" name="discount_value" required placeholder="100.00"></div>
          <div><label>Valid for how many days</label><input type="number" name="validity_days" value="30"></div>
          <div style="grid-column:1/-1;"><button class="btn btn-primary" type="submit">Add tier</button></div>
        </form>
      </div>

      <div class="card" style="padding:0;">
        <div class="table-wrap">
        <table>
          <thead><tr><th>Spend at least</th><th>Reward</th><th>Valid for</th><th>Active</th><th>Actions</th></tr></thead>
          <tbody>
            <?php foreach ($tiers as $t): ?>
              <tr>
                <td class="mono">₹<?= number_format($t['min_order_amount'], 2) ?></td>
                <td><?= $t['discount_type'] === 'flat' ? '₹' . number_format($t['discount_value'], 2) . ' off' : $t['discount_value'] . '% off' ?></td>
                <td><?= (int)$t['validity_days'] ?> days</td>
                <td>
                  <?php if ($t['is_active']): ?>
                    <a href="/admin/offers_action.php?do=toggle_reward_tier&id=<?= $t['id'] ?>" class="badge" style="background:#3E6650;text-decoration:none;">Active</a>
                  <?php else: ?>
                    <a href="/admin/offers_action.php?do=toggle_reward_tier&id=<?= $t['id'] ?>" class="badge" style="background:#B5402A;text-decoration:none;">Inactive</a>
                  <?php endif; ?>
                </td>
                <td class="actions">
                  <a class="btn btn-danger btn-sm" href="/admin/offers_action.php?do=delete_reward_tier&id=<?= $t['id'] ?>" onclick="return confirm('Delete this tier?')">Delete</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        </div>
      </div>

      <!-- 2. Coupons -->
      <div class="card">
        <h3>Add coupon</h3>
        <form method="post" action="/admin/offers_action.php" class="form-row" style="margin-top:10px;">
          <input type="hidden" name="do" value="add_coupon">
          <div><label>Code</label><input type="text" name="code" placeholder="WELCOME10" required style="text-transform:uppercase;"></div>
          <div><label>Discount type</label>
            <select name="discount_type">
              <option value="percent">Percent off</option>
              <option value="flat">Flat amount off</option>
            </select>
          </div>
          <div><label>Discount value</label><input type="number" step="0.01" name="discount_value" required placeholder="10"></div>
          <div><label>Minimum order amount (optional)</label><input type="number" step="0.01" name="min_order_amount" value="0"></div>
          <div><label>Usage limit (blank = unlimited)</label><input type="number" name="usage_limit" placeholder="e.g. 100"></div>
          <div><label>Valid from (optional)</label><input type="date" name="valid_from"></div>
          <div><label>Valid until (optional)</label><input type="date" name="valid_until"></div>
          <div style="grid-column:1/-1;"><button class="btn btn-primary" type="submit">Add coupon</button></div>
        </form>
      </div>

      <div class="card" style="padding:0;">
        <div class="table-wrap">
        <table>
          <thead><tr><th>Code</th><th>Discount</th><th>Min order</th><th>Usage</th><th>Valid</th><th>Active</th><th>Actions</th></tr></thead>
          <tbody>
            <?php foreach ($coupons as $cp): ?>
              <?php
                $used = $couponUsage[strtoupper($cp['code'])] ?? 0;
                $limit = !empty($cp['usage_limit']) ? (int)$cp['usage_limit'] : '∞';
                $validText = (!empty($cp['valid_from']) || !empty($cp['valid_until'])) ?
                  (($cp['valid_from'] ?: '—') . ' – ' . ($cp['valid_until'] ?: '—')) : '— – —';
                $shareText = "🎉 Special offer from " . $tenant['name'] . "!\n\nUse code *" . $cp['code'] . "* to get " . ($cp['discount_type'] === 'flat' ? '₹' . number_format($cp['discount_value'], 2) : $cp['discount_value'] . '%') . " off your order.\n\nOrder now: " . $storeUrl;
              ?>
              <tr>
                <td class="mono" style="font-weight:700;"><?= htmlspecialchars($cp['code']) ?></td>
                <td><?= $cp['discount_type'] === 'flat' ? '₹' . number_format($cp['discount_value'], 2) : $cp['discount_value'] . '%' ?></td>
                <td><?= $cp['min_order_amount'] > 0 ? '₹' . number_format($cp['min_order_amount'], 2) : '—' ?></td>
                <td><?= $used ?> / <?= $limit ?></td>
                <td class="muted"><?= htmlspecialchars($validText) ?></td>
                <td>
                  <?php if ($cp['is_active']): ?>
                    <a href="/admin/offers_action.php?do=toggle_coupon&id=<?= $cp['id'] ?>" class="badge" style="background:#3E6650;text-decoration:none;">Active</a>
                  <?php else: ?>
                    <a href="/admin/offers_action.php?do=toggle_coupon&id=<?= $cp['id'] ?>" class="badge" style="background:#B5402A;text-decoration:none;">Inactive</a>
                  <?php endif; ?>
                </td>
                <td class="actions">
                  <a class="btn btn-wa btn-sm" href="https://wa.me/?text=<?= urlencode($shareText) ?>" target="_blank">📤 Share</a>
                  <a class="btn btn-danger btn-sm" href="/admin/offers_action.php?do=delete_coupon&id=<?= $cp['id'] ?>" onclick="return confirm('Delete this coupon?')">Delete</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        </div>
      </div>

      <!-- 3. Add Offer (Free item & BOGO) -->
      <div class="card">
        <h3>Add offer</h3>
        <form method="post" action="/admin/offers_action.php" style="margin-top:10px;">
          <input type="hidden" name="do" value="add_offer">
          <div class="form-row">
            <div><label>Offer type</label>
              <select name="type" id="offerType" onchange="document.getElementById('freeItemFields').style.display=this.value==='free_item'?'flex':'none';document.getElementById('bogoFields').style.display=this.value==='bogo'?'flex':'none';">
                <option value="free_item">Free item on minimum order</option>
                <option value="bogo">Buy 1 Get 1 Free (selected item)</option>
              </select>
            </div>
            <div><label>Title (shown to customers)</label><input type="text" name="title" placeholder="e.g. Free Assam Tea on big orders" required></div>
          </div>
          <div id="freeItemFields" class="form-row" style="display:flex;">
            <div><label>Free item</label>
              <select name="free_item_id">
                <?php foreach ($allProducts as $p): ?>
                  <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div><label>Minimum order amount</label><input type="number" step="0.01" name="min_order_amount" value="500"></div>
          </div>
          <div id="bogoFields" class="form-row" style="display:none;">
            <div><label>Eligible item (buy 1 get 1 free)</label>
              <select name="bogo_item_id">
                <?php foreach ($allProducts as $p): ?>
                  <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div></div>
          </div>
          <div class="form-row">
            <div><label>Valid from (optional)</label><input type="date" name="valid_from"></div>
            <div><label>Valid until (optional)</label><input type="date" name="valid_until"></div>
          </div>
          <button class="btn btn-primary" type="submit" style="margin-top:6px;">Add offer</button>
        </form>
      </div>

      <?php if (!empty($offers)): ?>
        <div class="card" style="padding:0;">
          <div class="table-wrap">
          <table>
            <thead><tr><th>Title</th><th>Type</th><th>Details</th><th>Valid</th><th>Active</th><th>Actions</th></tr></thead>
            <tbody>
              <?php foreach ($offers as $of): ?>
                <?php
                  $validText = (!empty($of['valid_from']) || !empty($of['valid_until'])) ?
                    (($of['valid_from'] ?: '—') . ' – ' . ($of['valid_until'] ?: '—')) : '— – —';
                ?>
                <tr>
                  <td><?= htmlspecialchars($of['title']) ?></td>
                  <td><?= $of['type'] === 'bogo' ? 'Buy 1 Get 1 Free' : 'Free item' ?></td>
                  <td>
                    <?php if ($of['type'] === 'bogo'): ?>
                      Buy 1 Get 1: <?= htmlspecialchars($of['bogo_item_name'] ?: 'Selected item') ?>
                    <?php else: ?>
                      Free <?= htmlspecialchars($of['free_item_name'] ?: 'Gift') ?> · min ₹<?= number_format($of['min_order_amount'], 2) ?>
                    <?php endif; ?>
                  </td>
                  <td class="muted"><?= htmlspecialchars($validText) ?></td>
                  <td>
                    <?php if ($of['is_active']): ?>
                      <a href="/admin/offers_action.php?do=toggle_offer&id=<?= $of['id'] ?>" class="badge" style="background:#3E6650;text-decoration:none;">Active</a>
                    <?php else: ?>
                      <a href="/admin/offers_action.php?do=toggle_offer&id=<?= $of['id'] ?>" class="badge" style="background:#B5402A;text-decoration:none;">Inactive</a>
                    <?php endif; ?>
                  </td>
                  <td class="actions">
                    <a class="btn btn-danger btn-sm" href="/admin/offers_action.php?do=delete_offer&id=<?= $of['id'] ?>" onclick="return confirm('Delete offer?')">Delete</a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          </div>
        </div>
      <?php endif; ?>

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
  <a href="/admin/settings.php" class=""><span>⚙️</span>Settings</a>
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
</script>
<script src="/admin/assets/admin.js?v=3"></script>
</body>
</html>
