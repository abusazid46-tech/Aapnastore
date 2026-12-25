<?php
/**
 * Aapnastore - Couriers Management
 * 1:1 Pixel & Functional Match with CloudShop couriers.php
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

// Fetch couriers
$stmtC = $pdo->prepare("SELECT * FROM couriers WHERE tenant_id = ? ORDER BY id ASC");
$stmtC->execute([$tenantId]);
$couriers = $stmtC->fetchAll();

// Auto-seed standard courier partners if empty
if (empty($couriers)) {
    $defaults = [
        ['DTDC', '', 'https://www.dtdc.com/track-your-shipment/'],
        ['DELIVERY', '', 'https://www.delhivery.com/tracking']
    ];
    foreach ($defaults as $d) {
        $pdo->prepare("INSERT INTO couriers (tenant_id, name, phone, tracking_url_template, is_active) VALUES (?, ?, ?, ?, 1)")
            ->execute([$tenantId, $d[0], $d[1], $d[2]]);
    }
    header("Location: /admin/couriers.php");
    exit;
}

$flashMsg = $_SESSION['flash_msg'] ?? null;
unset($_SESSION['flash_msg']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Couriers — <?= htmlspecialchars($tenant['name']) ?></title>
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
    <a href="/admin/dashboard.php" class="">📊 Dashboard</a>
    <a href="/admin/orders.php" class="">📋 Orders <span class="nav-badge" id="sidebarOrdersBadge" style="display:<?= $countActiveOrders > 0 ? 'inline-flex' : 'none' ?>;"><?= $countActiveOrders ?></span></a>
    <a href="/admin/bills.php" class="">🧾 All Bills</a>
    <a href="/admin/menu.php" class="">🛍️ Products</a>
    <a href="/admin/groups.php" class="">🗂️ Category Groups</a>
    <a href="/admin/sections.php" class="">✨ Home Sections</a>
    <a href="/admin/footer_links.php" class="">🔗 Footer Links</a>
    <a href="/admin/agents.php" class="">🛵 Delivery Agents</a>
    <a href="/admin/agent_claims.php" class="">💰 Agent Payouts <span class="nav-badge" id="sidebarClaimsBadge" style="display:<?= $countPendingClaims > 0 ? 'inline-flex' : 'none' ?>;"><?= $countPendingClaims ?></span></a>
    <a href="/admin/fixed_customers.php" class="">🏷️ Fixed Customers</a>
    <a href="/admin/couriers.php" class="active">📦 Couriers</a>
    <a href="/admin/offers.php" class="">🎁 Offers &amp; Coupons</a>
    <a href="/admin/users.php" class="">👤 Users &amp; Sessions</a>
    <a href="/admin/settings.php" class="">⚙️ Settings</a>
    <div class="logout"><a href="/admin/logout.php">↩ Log out</a></div>
  </aside>

  <div class="main">
    <div class="topbar">
      <button class="menu-toggle" onclick="document.getElementById('sidebar').classList.toggle('open')">☰</button>
      <h2 style="font-size:1.05rem;">Couriers</h2>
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

      <div class="card">
        <p class="muted" style="margin:0;">
          Add the courier companies you ship with (e.g. Delhivery, India Post, a local runner). Assign one to an order from
          <a href="/admin/orders.php">Orders →</a> along with a tracking number — the customer will see the courier
          name and a tracking link on their order page.
          In the tracking URL, use <code>{tracking_number}</code> where the number should go, e.g.
          <code>https://track.example.com/?awb={tracking_number}</code>.
        </p>
        <p class="muted" style="margin:8px 0 0;">💰 The courier charge customers pay on ship orders is set in <a href="/admin/settings.php">Settings → Order modes</a> (currently <strong>₹<?= number_format((float)($tenant['ecom_courier_charge'] ?? 60.00), 2) ?></strong>).</p>
      </div>

      <div class="card">
        <h3>Add courier</h3>
        <form method="post" action="/admin/couriers_action.php" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;margin-top:10px;">
          <input type="hidden" name="do" value="add">
          <div style="flex:1;min-width:180px;"><label>Courier name</label><input type="text" name="name" required placeholder="e.g. Delhivery"></div>
          <div><label>Phone (optional)</label><input type="text" name="phone" style="width:150px;"></div>
          <div style="flex:2;min-width:260px;"><label>Tracking URL template</label><input type="text" name="tracking_url_template" placeholder="https://track.example.com/?awb={tracking_number}"></div>
          <button class="btn btn-primary" type="submit">Add courier</button>
        </form>
      </div>

      <div class="card" style="padding:0;">
        <div class="table-wrap">
        <table>
          <thead><tr><th>Name</th><th>Phone</th><th>Tracking URL template</th><th>Active</th><th>Actions</th></tr></thead>
          <tbody>
            <?php foreach ($couriers as $c): ?>
              <tr>
                <td><input form="cf<?= $c['id'] ?>" type="text" name="name" value="<?= htmlspecialchars($c['name']) ?>" style="min-width:140px;"></td>
                <td><input form="cf<?= $c['id'] ?>" type="text" name="phone" value="<?= htmlspecialchars($c['phone'] ?? '') ?>" style="width:140px;"></td>
                <td><input form="cf<?= $c['id'] ?>" type="text" name="tracking_url_template" value="<?= htmlspecialchars($c['tracking_url_template'] ?? '') ?>" style="min-width:260px;width:100%;"></td>
                <td><input form="cf<?= $c['id'] ?>" type="checkbox" name="active" <?= ($c['is_active'] ?? 1) ? 'checked' : '' ?>></td>
                <td class="actions">
                  <button form="cf<?= $c['id'] ?>" class="btn btn-primary btn-sm" type="submit">Save</button>
                  <form method="post" action="/admin/couriers_action.php" onsubmit="return confirm('Delete this courier?')" style="display:inline;">
                    <input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= $c['id'] ?>">
                    <button class="btn btn-danger btn-sm" type="submit">Delete</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        </div>
      </div>

      <?php foreach ($couriers as $c): ?>
        <form method="post" action="/admin/couriers_action.php" id="cf<?= $c['id'] ?>">
          <input type="hidden" name="do" value="update"><input type="hidden" name="id" value="<?= $c['id'] ?>">
        </form>
      <?php endforeach; ?>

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
