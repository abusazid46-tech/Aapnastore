<?php
/**
 * Aapnastore - Delivery Agents Management (Pixel Match with CloudShop agents.php)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_login(['admin', 'manager']);
$pdo = get_db();
$tenantId = $user['tenant_id'];

// Tenant settings
$stmtT = $pdo->prepare("SELECT * FROM tenants WHERE id = ?");
$stmtT->execute([$tenantId]);
$tenant = $stmtT->fetch();

$stmtActiveCount = $pdo->query("SELECT COUNT(*) FROM orders WHERE tenant_id = {$tenantId} AND order_status IN ('new', 'accepted', 'ready', 'out_for_delivery')");
$countActive = (int)$stmtActiveCount->fetchColumn();
$stmtClaimsCount = $pdo->prepare("SELECT COUNT(*) FROM agent_claims WHERE tenant_id = ? AND status = 'pending'");
$stmtClaimsCount->execute([$tenantId]);
$countClaims = (int)$stmtClaimsCount->fetchColumn();

$stmtAgents = $pdo->prepare("SELECT * FROM agents WHERE tenant_id = ? ORDER BY id ASC");
$stmtAgents->execute([$tenantId]);
$agents = $stmtAgents->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Delivery Agents — <?= htmlspecialchars($tenant['name']) ?></title>
<meta name="theme-color" content="#4A141C">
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
    <a href="/admin/orders.php<?= $sParam ?>" class="">📋 Orders <span class="nav-badge" id="sidebarOrdersBadge" style="<?= $countActive > 0 ? 'display:inline-flex;' : 'display:none;' ?>"><?= $countActive ?></span></a>
    <a href="/admin/bills.php<?= $sParam ?>" class="">🧾 All Bills</a>
    <a href="/admin/menu.php<?= $sParam ?>" class="">🛍️ Products</a>
    <a href="/admin/groups.php<?= $sParam ?>" class="">🗂️ Category Groups</a>
    <a href="/admin/sections.php<?= $sParam ?>" class="">✨ Home Sections</a>
    <a href="/admin/footer_links.php<?= $sParam ?>" class="">🔗 Footer Links</a>
    <a href="/admin/agents.php<?= $sParam ?>" class="active">🛵 Delivery Agents</a>
    <a href="/admin/agent_claims.php<?= $sParam ?>" class="">💰 Agent Payouts <span class="nav-badge" id="sidebarClaimsBadge" style="<?= $countClaims > 0 ? 'display:inline-flex;' : 'display:none;' ?>"><?= $countClaims ?></span></a>
    <a href="/admin/fixed_customers.php<?= $sParam ?>" class="">🏷️ Fixed Customers</a>
    <a href="/admin/couriers.php<?= $sParam ?>" class="">📦 Couriers</a>
    <a href="/admin/offers.php<?= $sParam ?>" class="">🎁 Offers &amp; Coupons</a>
    <a href="/admin/users.php<?= $sParam ?>" class="">👤 Users &amp; Sessions</a>
    <a href="/admin/settings.php<?= $sParam ?>" class="">⚙️ Settings</a>
    <div class="logout"><a href="/admin/logout.php<?= $sParam ?>">↩ Log out</a></div>
  </aside>

  <div class="main">
    <div class="topbar">
      <button class="menu-toggle" onclick="document.getElementById('sidebar').classList.toggle('open')">☰</button>
      <h2 style="font-size:1.05rem;">Delivery Agents</h2>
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

      <div class="card">
        <h3>Add delivery agent</h3>
        <p class="muted" style="margin-top:-6px;">Agents mark themselves Available / Unavailable from their own panel — only <strong>Active + Available</strong> agents show up in the assign-agent dropdown on Orders.</p>
        <form method="post" action="/admin/agents_action.php" class="form-row" style="margin-top:10px;">
          <input type="hidden" name="do" value="add">
          <div><label>Name</label><input type="text" name="name" required placeholder="e.g. Bikram Das"></div>
          <div><label>WhatsApp number (with country code)</label><input type="text" name="whatsapp" placeholder="919876543210" required></div>
          <div><label>Login username</label><input type="text" name="username" placeholder="a3" required></div>
          <div><label>Login password</label><input type="password" name="password" required minlength="6"></div>
          <div style="grid-column:1/-1;"><button class="btn btn-primary" type="submit">Add agent</button></div>
        </form>
      </div>

      <div class="card" style="padding:0;">
        <div class="table-wrap">
        <table>
          <thead><tr><th>Name</th><th>WhatsApp</th><th>Username</th><th>Login</th><th>Availability</th><th>Actions</th></tr></thead>
          <tbody>
            <?php if (empty($agents)): ?>
              <tr><td colspan="6" class="muted" style="text-align:center;padding:24px;">No agents registered.</td></tr>
            <?php else: ?>
              <?php foreach ($agents as $ag): ?>
                <tr>
                  <td><?= htmlspecialchars($ag['name']) ?></td>
                  <td><?= htmlspecialchars($ag['phone']) ?></td>
                  <td class="mono"><?= htmlspecialchars($ag['username']) ?></td>
                  <td>
                    <?php if (($ag['is_active'] ?? 1) == 1): ?>
                      <a href="/admin/agents_action.php?do=toggle&id=<?= $ag['id'] ?>" class="badge" style="background:#3E6650;text-decoration:none;">Active</a>
                    <?php else: ?>
                      <a href="/admin/agents_action.php?do=toggle&id=<?= $ag['id'] ?>" class="badge" style="background:#B5402A;text-decoration:none;">Inactive</a>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if (!empty($ag['is_available'])): ?>
                      <span class="badge" style="background:#3E6650;">🟢 Available</span>
                    <?php else: ?>
                      <span class="badge" style="background:#5B4F45;">⚪ Busy / Off</span>
                    <?php endif; ?>
                  </td>
                  <td class="actions">
                    <a class="btn btn-ghost btn-sm" href="/admin/dashboard.php?agent_id=<?= $ag['id'] ?>">View report</a>
                    <a class="btn btn-danger btn-sm" href="/admin/agents_action.php?do=delete&id=<?= $ag['id'] ?>" onclick="return confirm('Remove this agent?')">Delete</a>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
        </div>
      </div>

    </div>
  </div>
</div>

<nav class="bottom-nav">
  <a href="/admin/dashboard.php" class=""><span>📊</span>Dashboard</a>
  <a href="/admin/orders.php" class="">
    <span style="position:relative;">📋<span class="nav-badge" id="bottomNavOrdersBadge" style="position:absolute;top:-6px;right:-10px;<?= $countActive > 0 ? 'display:inline-flex;' : 'display:none;' ?>"><?= $countActive ?></span></span>Orders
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
  initialNew: <?= $countActive ?>
};
</script>
<script src="/admin/assets/admin.js?v=3"></script>
</body>
</html>
