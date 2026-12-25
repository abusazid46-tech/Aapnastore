<?php
/**
 * Aapnastore - Orders Command Desk (Exact match with CloudShop orders.php)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_login(['admin', 'manager', 'cashier']);
$pdo = get_db();
$tenantId = $user['tenant_id'];

// Fetch tenant
$stmtT = $pdo->prepare("SELECT * FROM tenants WHERE id = ?");
$stmtT->execute([$tenantId]);
// Action delegation if passed to index.php
if (!empty($_REQUEST['action'])) {
    require __DIR__ . '/order_action.php';
    exit;
}

// Filter Status & Search
$statusFilter = $_GET['status'] ?? 'active';
$searchQuery = trim($_GET['q'] ?? '');

$sql = "SELECT o.*, a.name as agent_name 
        FROM orders o 
        LEFT JOIN agents a ON o.assigned_agent_id = a.id 
        WHERE o.tenant_id = ?";
$params = [$tenantId];

if ($statusFilter === 'active') {
    $sql .= " AND o.order_status IN ('new', 'accepted', 'ready', 'out_for_delivery')";
} elseif ($statusFilter !== 'all') {
    $sql .= " AND o.order_status = ?";
    $params[] = $statusFilter;
}

if (!empty($searchQuery)) {
    $sql .= " AND (o.order_code LIKE ? OR o.customer_name LIKE ? OR o.customer_phone LIKE ?)";
    $params[] = "%{$searchQuery}%";
    $params[] = "%{$searchQuery}%";
    $params[] = "%{$searchQuery}%";
}
$sql .= " ORDER BY o.id DESC LIMIT 100";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

// Fetch agents for assignment dropdown
$agents = $pdo->prepare("SELECT id, name, phone, is_available FROM agents WHERE tenant_id = ? ORDER BY name ASC");
$agents->execute([$tenantId]);
$agentList = $agents->fetchAll();

// Counts for Tabs & Badges
$counts = $pdo->prepare("SELECT order_status, COUNT(*) as cnt FROM orders WHERE tenant_id = ? GROUP BY order_status");
$counts->execute([$tenantId]);
$statusCounts = $counts->fetchAll(PDO::FETCH_KEY_PAIR);
$totalActive = ($statusCounts['new'] ?? 0) + ($statusCounts['accepted'] ?? 0) + ($statusCounts['ready'] ?? 0) + ($statusCounts['out_for_delivery'] ?? 0);

// Status badge styling helper
function get_badge_bg($st) {
    switch ($st) {
        case 'new': return '#B5402A';
        case 'accepted': return '#D9A02C';
        case 'ready': return '#6E1F2B';
        case 'out_for_delivery': return '#2E6E8E';
        case 'delivered': return '#3E6650';
        case 'cancelled': return '#5B4F45';
        default: return '#5B4F45';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Orders — <?= htmlspecialchars($tenant['name']) ?></title>
<meta name="theme-color" content="#4A141C">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=Work+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/admin/assets/admin.css">
</head>
<body>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="brand">🛒 <?= htmlspecialchars($tenant['name']) ?></div>
    <a href="/admin/dashboard.php" class="">📊 Dashboard</a>
    <a href="/admin/orders.php" class="active">📋 Orders <span class="nav-badge" id="sidebarOrdersBadge" style="<?= $totalActive > 0 ? 'display:inline-flex;' : 'display:none;' ?>"><?= $totalActive ?></span></a>
    <a href="/admin/bills.php" class="">🧾 All Bills</a>
    <a href="/admin/menu.php" class="">🛍️ Products</a>
    <a href="/admin/groups.php" class="">🗂️ Category Groups</a>
    <a href="/admin/sections.php" class="">✨ Home Sections</a>
    <a href="/admin/agents.php" class="">🛵 Delivery Agents</a>
    <a href="/admin/agent_claims.php" class="">💰 Agent Payouts <span class="nav-badge" style="display:inline-flex;">1</span></a>
    <a href="/admin/fixed_customers.php" class="">🏷️ Fixed Customers</a>
    <a href="/admin/couriers.php" class="">📦 Couriers</a>
    <a href="/admin/offers.php" class="">🎁 Offers &amp; Coupons</a>
    <a href="/admin/users.php" class="">👤 Users &amp; Sessions</a>
    <a href="/admin/settings.php" class="">⚙️ Settings</a>
    <div class="logout"><a href="/admin/logout.php">↩ Log out</a></div>
  </aside>
  
  <div class="main">
    <div class="topbar">
      <button class="menu-toggle" onclick="document.getElementById('sidebar').classList.toggle('open')">☰</button>
      <h2 style="font-size:1.05rem;">Orders</h2>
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
      <div class="tabs">
        <a href="?status=active&q=<?= urlencode($searchQuery) ?>" class="<?= $statusFilter === 'active' ? 'active' : '' ?>">Active</a>
        <a href="?status=new&q=<?= urlencode($searchQuery) ?>" class="<?= $statusFilter === 'new' ? 'active' : '' ?>">
          New<?php if (!empty($statusCounts['new'])): ?><span class="tab-badge" id="tabcount-new"><?= $statusCounts['new'] ?></span><?php endif; ?>
        </a>
        <a href="?status=accepted&q=<?= urlencode($searchQuery) ?>" class="<?= $statusFilter === 'accepted' ? 'active' : '' ?>">
          Accepted<?php if (!empty($statusCounts['accepted'])): ?><span class="tab-badge" id="tabcount-accepted"><?= $statusCounts['accepted'] ?></span><?php endif; ?>
        </a>
        <a href="?status=ready&q=<?= urlencode($searchQuery) ?>" class="<?= $statusFilter === 'ready' ? 'active' : '' ?>">
          Ready<?php if (!empty($statusCounts['ready'])): ?><span class="tab-badge" id="tabcount-ready"><?= $statusCounts['ready'] ?></span><?php endif; ?>
        </a>
        <a href="?status=out_for_delivery&q=<?= urlencode($searchQuery) ?>" class="<?= $statusFilter === 'out_for_delivery' ? 'active' : '' ?>">
          Out for Delivery<?php if (!empty($statusCounts['out_for_delivery'])): ?><span class="tab-badge" id="tabcount-out_for_delivery"><?= $statusCounts['out_for_delivery'] ?></span><?php endif; ?>
        </a>
        <a href="?status=delivered&q=<?= urlencode($searchQuery) ?>" class="<?= $statusFilter === 'delivered' ? 'active' : '' ?>">Delivered</a>
        <a href="?status=cancelled&q=<?= urlencode($searchQuery) ?>" class="<?= $statusFilter === 'cancelled' ? 'active' : '' ?>">Cancelled</a>
        <a href="?status=all&q=<?= urlencode($searchQuery) ?>" class="<?= $statusFilter === 'all' ? 'active' : '' ?>">All</a>
      </div>

      <form method="get" class="filter-bar">
        <input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter) ?>">
        <div class="fg">
          <label>Search order / name / phone</label>
          <input type="text" name="q" value="<?= htmlspecialchars($searchQuery) ?>" placeholder="e.g. GM or Pranab">
        </div>
        <button class="btn btn-primary" type="submit">Filter</button>
      </form>

      <div class="card" style="padding:0;">
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Order</th>
                <th>Customer</th>
                <th>Type</th>
                <th>Total</th>
                <th>Payment</th>
                <th>Agent</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($orders)): ?>
                <tr><td colspan="8" class="muted" style="text-align:center;padding:30px;">No orders found.</td></tr>
              <?php else: ?>
                <?php foreach ($orders as $ord): ?>
                  <tr>
                    <td>
                      <a href="/admin/bill.php?code=<?= urlencode($ord['order_code']) ?>" target="_blank" class="mono"><?= htmlspecialchars($ord['order_code']) ?></a><br>
                      <span class="muted"><?= date('d M, g:i A', strtotime($ord['created_at'])) ?></span>
                    </td>
                    <td>
                      <?= htmlspecialchars($ord['customer_name'] ?: 'Customer') ?>
                      <form method="get" action="/admin/order_action.php" style="display:flex;gap:4px;align-items:center;margin-top:4px;">
                        <input type="hidden" name="id" value="<?= $ord['id'] ?>">
                        <input type="hidden" name="action" value="update_phone">
                        <input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter) ?>">
                        <input type="hidden" name="q" value="<?= htmlspecialchars($searchQuery) ?>">
                        <input type="text" name="phone" value="<?= htmlspecialchars($ord['customer_phone']) ?>" style="width:110px;padding:4px 6px;font-size:.76rem;" title="Customer phone — edit if wrong">
                        <button class="btn btn-ghost btn-sm" type="submit" title="Save phone number">✓</button>
                      </form>
                    </td>
                    <td>
                      <?= ($ord['fulfillment_type'] ?? 'delivery') === 'delivery' ? '🛵 Delivery' : '🛍️ Pickup' ?><br>
                      <span class="muted" style="font-size:.72rem;">📍 <?= htmlspecialchars($ord['delivery_address'] ?: 'Counter') ?></span>
                    </td>
                    <td class="mono">₹<?= number_format($ord['total_amount'], 2) ?></td>
                    <td>
                      <form method="get" action="/admin/order_action.php">
                        <input type="hidden" name="id" value="<?= $ord['id'] ?>">
                        <input type="hidden" name="action" value="set_payment_method">
                        <input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter) ?>">
                        <input type="hidden" name="q" value="<?= htmlspecialchars($searchQuery) ?>">
                        <select name="payment_method" onchange="this.form.submit()" style="padding:4px 6px;font-size:.76rem;">
                          <option value="cash" <?= ($ord['payment_method'] ?? 'cash') === 'cash' ? 'selected' : '' ?>>Cash</option>
                          <option value="online" <?= in_array($ord['payment_method'] ?? '', ['online', 'upi']) ? 'selected' : '' ?>>Online (UPI)</option>
                        </select>
                      </form>
                      <form method="get" action="/admin/order_action.php" style="margin-top:4px;">
                        <input type="hidden" name="id" value="<?= $ord['id'] ?>">
                        <input type="hidden" name="action" value="set_payment_status">
                        <input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter) ?>">
                        <input type="hidden" name="q" value="<?= htmlspecialchars($searchQuery) ?>">
                        <select name="payment_status" onchange="this.form.submit()" style="padding:4px 6px;font-size:.76rem;background:<?= $ord['payment_status'] === 'paid' ? '#d3f9d8' : '#fbe9e6' ?>;">
                          <option value="unpaid" <?= ($ord['payment_status'] ?? 'unpaid') === 'unpaid' ? 'selected' : '' ?>>Unpaid</option>
                          <option value="pending_payment" <?= ($ord['payment_status'] ?? '') === 'pending_payment' ? 'selected' : '' ?>>Pending Payment</option>
                          <option value="paid" <?= ($ord['payment_status'] ?? '') === 'paid' ? 'selected' : '' ?>>Paid</option>
                        </select>
                      </form>
                    </td>
                    <td>
                      <form method="get" action="/admin/order_action.php" style="display:flex;gap:4px;">
                        <input type="hidden" name="id" value="<?= $ord['id'] ?>">
                        <input type="hidden" name="action" value="assign_agent">
                        <input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter) ?>">
                        <input type="hidden" name="q" value="<?= htmlspecialchars($searchQuery) ?>">
                        <select name="agent_id" onchange="this.form.submit()" style="padding:5px 6px;font-size:.78rem;">
                          <option value="">— none —</option>
                          <?php foreach ($agentList as $ag): ?>
                            <option value="<?= $ag['id'] ?>" <?= $ord['assigned_agent_id'] == $ag['id'] ? 'selected' : '' ?>>
                              <?= htmlspecialchars($ag['name']) ?>
                            </option>
                          <?php endforeach; ?>
                        </select>
                      </form>
                    </td>
                    <td>
                      <span class="badge" style="background:<?= get_badge_bg($ord['order_status']) ?>;">
                        <?= htmlspecialchars(ucwords(str_replace('_', ' ', $ord['order_status']))) ?>
                      </span>
                    </td>
                    <td class="actions">
                      <div style="display:flex;gap:4px;flex-wrap:wrap;">
                        <?php if ($ord['order_status'] === 'new'): ?>
                          <a class="btn btn-primary btn-sm" href="/admin/order_action.php?id=<?= $ord['id'] ?>&action=accepted&status=<?= urlencode($statusFilter) ?>&q=<?= urlencode($searchQuery) ?>">Accept</a>
                          <a class="btn btn-danger btn-sm" href="/admin/order_action.php?id=<?= $ord['id'] ?>&action=cancelled&status=<?= urlencode($statusFilter) ?>&q=<?= urlencode($searchQuery) ?>" onclick="return confirm('Cancel this order?')">Cancel</a>
                        <?php elseif ($ord['order_status'] === 'accepted'): ?>
                          <a class="btn btn-primary btn-sm" href="/admin/order_action.php?id=<?= $ord['id'] ?>&action=ready&status=<?= urlencode($statusFilter) ?>&q=<?= urlencode($searchQuery) ?>">Mark Ready</a>
                          <a class="btn btn-danger btn-sm" href="/admin/order_action.php?id=<?= $ord['id'] ?>&action=cancelled&status=<?= urlencode($statusFilter) ?>&q=<?= urlencode($searchQuery) ?>" onclick="return confirm('Cancel this order?')">Cancel</a>
                        <?php elseif ($ord['order_status'] === 'ready'): ?>
                          <a class="btn btn-primary btn-sm" href="/admin/order_action.php?id=<?= $ord['id'] ?>&action=out_for_delivery&status=<?= urlencode($statusFilter) ?>&q=<?= urlencode($searchQuery) ?>">Out for Delivery</a>
                          <a class="btn btn-danger btn-sm" href="/admin/order_action.php?id=<?= $ord['id'] ?>&action=cancelled&status=<?= urlencode($statusFilter) ?>&q=<?= urlencode($searchQuery) ?>" onclick="return confirm('Cancel this order?')">Cancel</a>
                        <?php elseif ($ord['order_status'] === 'out_for_delivery'): ?>
                          <a class="btn btn-primary btn-sm" href="/admin/order_action.php?id=<?= $ord['id'] ?>&action=delivered&status=<?= urlencode($statusFilter) ?>&q=<?= urlencode($searchQuery) ?>">Mark Delivered</a>
                          <a class="btn btn-danger btn-sm" href="/admin/order_action.php?id=<?= $ord['id'] ?>&action=cancelled&status=<?= urlencode($statusFilter) ?>&q=<?= urlencode($searchQuery) ?>" onclick="return confirm('Cancel this order?')">Cancel</a>
                        <?php endif; ?>
                        <a class="btn btn-wa btn-sm" href="/admin/notify.php?id=<?= $ord['id'] ?>&kind=status" target="_blank">Notify customer</a>
                        <a class="btn btn-ghost btn-sm" href="/admin/attach_customer.php?order_id=<?= $ord['id'] ?>&status=<?= urlencode($statusFilter) ?>">+ Fixed customer</a>
                      </div>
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
  <a href="/admin/orders.php" class="active">
    <span style="position:relative;">📋<span class="nav-badge" id="bottomNavOrdersBadge" style="position:absolute;top:-6px;right:-10px;<?= $totalActive > 0 ? 'display:inline-flex;' : 'display:none;' ?>"><?= $totalActive ?></span></span>Orders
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
    initialNew: <?= (int)($statusCounts['new'] ?? 0) ?>
  };
</script>
<script src="/admin/assets/admin.js?v=3"></script>
</body>
</html>
