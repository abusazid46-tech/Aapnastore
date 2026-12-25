<?php
/**
 * Aapnastore - 1:1 Pure CloudShop Replica Orders Console
 * Matches /cloudshop/admin/orders.php structure, tabs, tables, and live order pipeline
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_login(['admin', 'manager', 'cashier']);
$pdo = get_db();
$tenantId = (int)$user['tenant_id'];

// Fetch tenant details
$stmtT = $pdo->prepare("SELECT * FROM tenants WHERE id = ?");
$stmtT->execute([$tenantId]);
$tenant = $stmtT->fetch();

// Current filter and search query
$statusFilter = $_GET['status'] ?? 'active';
$q = trim($_GET['q'] ?? '');

// Fetch dynamic counts for badges
function get_order_count($pdo, $tenantId, $statusCondition) {
    $stmt = $pdo->query("SELECT COUNT(*) FROM orders WHERE tenant_id = {$tenantId} AND {$statusCondition}");
    return (int)$stmt->fetchColumn();
}

$countNew = get_order_count($pdo, $tenantId, "order_status = 'new'");
$countAccepted = get_order_count($pdo, $tenantId, "order_status = 'accepted'");
$countReady = get_order_count($pdo, $tenantId, "order_status = 'ready'");
$countOutForDelivery = get_order_count($pdo, $tenantId, "order_status = 'out_for_delivery'");
$countActive = $countNew + $countAccepted + $countReady + $countOutForDelivery;

$stmtClaimsCount = $pdo->query("SELECT COUNT(*) FROM agent_claims WHERE tenant_id = {$tenantId} AND status = 'pending'");
$countPendingClaims = (int)$stmtClaimsCount->fetchColumn();

// Fetch couriers list
$couriersList = $pdo->query("SELECT * FROM couriers WHERE tenant_id = {$tenantId} AND is_active = 1 ORDER BY name ASC")->fetchAll();


// Build query for orders table
$sql = "SELECT o.*, a.name as agent_name, a.phone as agent_phone 
        FROM orders o 
        LEFT JOIN agents a ON a.id = o.assigned_agent_id 
        WHERE o.tenant_id = ?";
$params = [$tenantId];

if ($statusFilter === 'active') {
    $sql .= " AND o.order_status IN ('new', 'accepted', 'ready', 'out_for_delivery')";
} elseif ($statusFilter === 'new') {
    $sql .= " AND o.order_status = 'new'";
} elseif ($statusFilter === 'accepted') {
    $sql .= " AND o.order_status = 'accepted'";
} elseif ($statusFilter === 'ready') {
    $sql .= " AND o.order_status = 'ready'";
} elseif ($statusFilter === 'out_for_delivery') {
    $sql .= " AND o.order_status = 'out_for_delivery'";
} elseif ($statusFilter === 'delivered') {
    $sql .= " AND o.order_status = 'delivered'";
} elseif ($statusFilter === 'cancelled') {
    $sql .= " AND o.order_status = 'cancelled'";
} // 'all' requires no additional status filter

if ($q !== '') {
    $sql .= " AND (o.order_code LIKE ? OR o.customer_name LIKE ? OR o.customer_phone LIKE ?)";
    $likeQ = '%' . $q . '%';
    $params[] = $likeQ;
    $params[] = $likeQ;
    $params[] = $likeQ;
}

$sql .= " ORDER BY o.id DESC LIMIT 150";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

// Fetch active and available agents (store riders + shared Aapnastore platform fleet)
$stmtAg = $pdo->prepare("SELECT * FROM agents WHERE is_active = 1 AND ((tenant_id = ? AND (is_available = 1 OR id IN (SELECT assigned_agent_id FROM orders WHERE tenant_id = ? AND assigned_agent_id IS NOT NULL))) OR fleet_type = 'platform') ORDER BY fleet_type DESC, name ASC");
$stmtAg->execute([$tenantId, $tenantId]);
$agents = $stmtAg->fetchAll();
// Fetch active couriers for ship orders
$couriers = $pdo->query("SELECT * FROM couriers WHERE tenant_id = {$tenantId} AND is_active = 1 ORDER BY name ASC")->fetchAll();
$storeParam = !empty($_GET['store']) ? '&store=' . urlencode($_GET['store']) : '';
$storeField = !empty($_GET['store']) ? '<input type="hidden" name="store" value="' . htmlspecialchars($_GET['store']) . '">' : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Orders — <?= htmlspecialchars($tenant['name'] ?? 'Aapnastore Admin') ?></title>
<meta name="theme-color" content="#087A2E">
<link rel="apple-touch-icon" href="/assets/icons/apple-touch-icon.png">
<link rel="icon" href="/favicon.ico">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=Work+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/admin/assets/admin.css">
</head>
<body>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="brand">🏪 <?= htmlspecialchars($tenant['name'] ?? 'Aapnastore') ?></div>
    <?php $sParam = '?store=' . urlencode($tenant['subdomain'] ?? ''); ?>
    <a href="/admin/dashboard.php<?= $sParam ?>" class="">📊 Dashboard</a>
    <a href="/admin/orders.php<?= $sParam ?>" class="active">📋 Orders <span class="nav-badge" id="sidebarOrdersBadge" style="<?= $countActive > 0 ? 'display:inline-flex;' : 'display:none;' ?>"><?= $countActive ?></span></a>
    <a href="/admin/bills.php<?= $sParam ?>" class="">🧾 All Bills</a>
    <a href="/admin/menu.php<?= $sParam ?>" class="">🛍️ Products</a>
    <a href="/admin/groups.php<?= $sParam ?>" class="">🗂️ Category Groups</a>
    <a href="/admin/sections.php<?= $sParam ?>" class="">✨ Home Sections</a>
    <a href="/admin/footer_links.php<?= $sParam ?>" class="">🔗 Footer Links</a>
    <a href="/admin/agents.php<?= $sParam ?>" class="">🛵 Delivery Agents</a>
    <a href="/admin/agent_claims.php<?= $sParam ?>" class="">💰 Agent Payouts</a>
    <a href="/admin/commission.php<?= $sParam ?>" class="">💸 Commission</a>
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
      <h2 style="font-size:1.05rem;">Orders</h2>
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
        <span class="muted"><?= htmlspecialchars($user['username']) ?> · <?= ucfirst($user['role'] ?? 'Admin') ?></span>
      </div>
    </div>

    <div class="content">

      <!-- Pipeline Tabs with Real-time Counters -->
      <div class="tabs">
        <a href="?status=active&q=<?= urlencode($q) ?>" class="<?= $statusFilter === 'active' ? 'active' : '' ?>">
          Active
        </a>
        <a href="?status=new&q=<?= urlencode($q) ?>" class="<?= $statusFilter === 'new' ? 'active' : '' ?>">
          New<span class="tab-badge" id="tabcount-new" style="<?= $countNew > 0 ? '' : 'display:none;' ?>"><?= $countNew ?></span>
        </a>
        <a href="?status=accepted&q=<?= urlencode($q) ?>" class="<?= $statusFilter === 'accepted' ? 'active' : '' ?>">
          Accepted<span class="tab-badge" id="tabcount-accepted" style="<?= $countAccepted > 0 ? '' : 'display:none;' ?>"><?= $countAccepted ?></span>
        </a>
        <a href="?status=ready&q=<?= urlencode($q) ?>" class="<?= $statusFilter === 'ready' ? 'active' : '' ?>">
          Ready<span class="tab-badge" id="tabcount-ready" style="<?= $countReady > 0 ? '' : 'display:none;' ?>"><?= $countReady ?></span>
        </a>
        <a href="?status=out_for_delivery&q=<?= urlencode($q) ?>" class="<?= $statusFilter === 'out_for_delivery' ? 'active' : '' ?>">
          Out for Delivery<span class="tab-badge" id="tabcount-out_for_delivery" style="<?= $countOutForDelivery > 0 ? '' : 'display:none;' ?>"><?= $countOutForDelivery ?></span>
        </a>
        <a href="?status=delivered&q=<?= urlencode($q) ?>" class="<?= $statusFilter === 'delivered' ? 'active' : '' ?>">
          Delivered
        </a>
        <a href="?status=cancelled&q=<?= urlencode($q) ?>" class="<?= $statusFilter === 'cancelled' ? 'active' : '' ?>">
          Cancelled
        </a>
        <a href="?status=all&q=<?= urlencode($q) ?>" class="<?= $statusFilter === 'all' ? 'active' : '' ?>">
          All
        </a>
      </div>

      <!-- Search & Filter Form -->
      <form method="get" class="filter-bar">
        <input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter) ?>">
        <div class="fg">
          <label>Search order / name / phone</label>
          <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="e.g. CK261025 or Bikram">
        </div>
        <button class="btn btn-primary" type="submit">Filter</button>
        <?php if ($q): ?>
          <a href="?status=<?= urlencode($statusFilter) ?>" class="btn btn-ghost">Clear</a>
        <?php endif; ?>
      </form>

      <!-- Orders Data Table -->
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
                <tr><td colspan="8" class="muted" style="text-align:center;padding:40px;">No orders found in this view.</td></tr>
              <?php else: ?>
                <?php foreach ($orders as $o): ?>
                  <tr>
                    <td>
                      <a href="/admin/bill.php?code=<?= urlencode($o['order_code']) ?>" target="_blank" class="mono"><?= htmlspecialchars($o['order_code']) ?></a><br>
                      <span class="muted"><?= date('d M, g:i A', strtotime($o['created_at'])) ?></span>
                    </td>
                    <td>
                      <?= htmlspecialchars($o['customer_name'] ?? 'Guest Customer') ?>
                      <form method="get" action="/admin/order_action.php" style="display:flex;gap:4px;align-items:center;margin-top:4px;">
                        <input type="hidden" name="id" value="<?= $o['id'] ?>">
                        <input type="hidden" name="action" value="update_phone">
                        <input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter) ?>">
                        <input type="hidden" name="q" value="<?= htmlspecialchars($q) ?>">
                        <?= $storeField ?>
                        <input type="text" name="phone" value="<?= htmlspecialchars($o['customer_phone'] ?? '') ?>" style="width:110px;padding:4px 6px;font-size:.76rem;" title="Customer phone — edit if wrong">
                        <button class="btn btn-ghost btn-sm" type="submit" title="Save phone number">✓</button>
                      </form>
                    </td>
                    <td>
                      <?php
                        $fulfillment = $o['fulfillment_type'] ?? 'delivery';
                        if ($fulfillment === 'pickup') {
                            echo '🥡 Pickup';
                        } elseif ($fulfillment === 'ship') {
                            echo '📦 Ship (Courier)';
                        } else {
                            echo '🛵 Delivery';
                        }
                      ?>
                      <?php if (!empty($o['delivery_area'])): ?>
                        <br><span class="muted" style="font-size:.72rem;">📍 <?= htmlspecialchars($o['delivery_area']) ?></span>
                      <?php endif; ?>
                    </td>
                    <td class="mono">
                      ₹<?= number_format($o['total_amount'], 2) ?>
                      <?php if (!empty($o['commission_amount'])): ?>
                        <br><span class="muted" style="font-size:.72rem;">Net: ₹<?= number_format((float)$o['vendor_payout'], 2) ?> (-₹<?= number_format((float)$o['commission_amount'], 2) ?>)</span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <form method="get" action="/admin/order_action.php">
                        <input type="hidden" name="id" value="<?= $o['id'] ?>">
                        <input type="hidden" name="action" value="set_payment_method">
                        <input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter) ?>">
                        <input type="hidden" name="q" value="<?= htmlspecialchars($q) ?>">
                        <?= $storeField ?>
                        <select name="payment_method" onchange="this.form.submit()" style="padding:4px 6px;font-size:.76rem;">
                          <option value="cash" <?= ($o['payment_method'] ?? 'cash') === 'cash' ? 'selected' : '' ?>>Cash</option>
                          <option value="online" <?= ($o['payment_method'] ?? '') === 'online' ? 'selected' : '' ?>>Online (UPI)</option>
                        </select>
                      </form>
                      <form method="get" action="/admin/order_action.php" style="margin-top:4px;">
                        <input type="hidden" name="id" value="<?= $o['id'] ?>">
                        <input type="hidden" name="action" value="set_payment_status">
                        <input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter) ?>">
                        <input type="hidden" name="q" value="<?= htmlspecialchars($q) ?>">
                        <?= $storeField ?>
                        <?php
                          $pStat = $o['payment_status'] ?? 'pending';
                          $bgPay = ($pStat === 'paid') ? '#e6f4ea' : '#fbe9e6';
                        ?>
                        <select name="payment_status" onchange="this.form.submit()" style="padding:4px 6px;font-size:.76rem;background:<?= $bgPay ?>;">
                          <option value="unpaid" <?= ($pStat === 'unpaid' || $pStat === 'pending') ? 'selected' : '' ?>>Unpaid</option>
                          <option value="pending_payment" <?= $pStat === 'pending_payment' ? 'selected' : '' ?>>Pending Payment</option>
                          <option value="paid" <?= $pStat === 'paid' ? 'selected' : '' ?>>Paid</option>
                        </select>
                      </form>
                    </td>
                    <td>
                      <?php if (($o['fulfillment_type'] ?? '') === 'ship'): ?>
                        <form method="get" action="/admin/order_action.php" style="display:flex;flex-direction:column;gap:3px;">
                          <input type="hidden" name="id" value="<?= $o['id'] ?>">
                          <input type="hidden" name="action" value="assign_courier">
                          <input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter) ?>">
                          <input type="hidden" name="q" value="<?= htmlspecialchars($q) ?>">
                          <?= $storeField ?>
                          <select name="courier_id" onchange="this.form.submit()" style="padding:4px 6px;font-size:.76rem;">
                            <option value="">— pick courier —</option>
                            <?php foreach ($couriers as $cr): ?>
                              <option value="<?= $cr['id'] ?>" <?= ((int)($o['courier_id'] ?? 0) === (int)$cr['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cr['name']) ?>
                              </option>
                            <?php endforeach; ?>
                          </select>
                          <div style="display:flex;gap:2px;">
                            <input type="text" name="tracking_number" value="<?= htmlspecialchars($o['tracking_number'] ?? '') ?>" placeholder="AWB #" style="width:78px;padding:2px 4px;font-size:.72rem;">
                            <button class="btn btn-ghost btn-sm" type="submit" style="padding:2px 5px;font-size:.72rem;" title="Save tracking number">✓</button>
                          </div>
                        </form>
                      <?php else: ?>
                        <form method="get" action="/admin/order_action.php" style="display:flex;gap:4px;">
                          <input type="hidden" name="id" value="<?= $o['id'] ?>">
                          <input type="hidden" name="action" value="assign_agent">
                          <input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter) ?>">
                          <input type="hidden" name="q" value="<?= htmlspecialchars($q) ?>">
                          <?= $storeField ?>
                          <select name="agent_id" onchange="this.form.submit()" style="padding:5px 6px;font-size:.78rem;">
                            <option value="">— none —</option>
                            <?php foreach ($agents as $ag): ?>
                              <option value="<?= $ag['id'] ?>" <?= ((int)$o['assigned_agent_id'] === (int)$ag['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($ag['name']) ?><?= (($ag['fleet_type'] ?? 'store') === 'platform') ? ' [Aapnastore Fleet]' : '' ?>
                              </option>
                            <?php endforeach; ?>
                          </select>
                        </form>
                      <?php endif; ?>
                    </td>
                    <td>
                      <?php
                        $st = $o['order_status'];
                        $bg = '#6B7280';
                        $lbl = ucfirst($st);
                        if ($st === 'new') { $bg = '#2563EB'; $lbl = 'New'; }
                        elseif ($st === 'accepted') { $bg = '#D9A02C'; $lbl = 'Accepted'; }
                        elseif ($st === 'ready') { $bg = '#3E6650'; $lbl = 'Ready'; }
                        elseif ($st === 'out_for_delivery') { $bg = '#8B5CF6'; $lbl = 'Out for Delivery'; }
                        elseif ($st === 'delivered') { $bg = '#3E6650'; $lbl = 'Delivered'; }
                        elseif ($st === 'cancelled') { $bg = '#B5402A'; $lbl = 'Cancelled'; }
                      ?>
                      <span class="badge" style="background:<?= $bg ?>;"><?= $lbl ?></span>
                    </td>
                    <td class="actions">
                      <?php if ($st === 'new'): ?>
                        <a class="btn btn-primary btn-sm" href="/admin/order_action.php?id=<?= $o['id'] ?>&action=accepted&status=<?= urlencode($statusFilter) ?>&q=<?= urlencode($q) ?><?= $storeParam ?>">Accept</a>
                      <?php elseif ($st === 'accepted'): ?>
                        <a class="btn btn-primary btn-sm" href="/admin/order_action.php?id=<?= $o['id'] ?>&action=ready&status=<?= urlencode($statusFilter) ?>&q=<?= urlencode($q) ?><?= $storeParam ?>">Mark Ready</a>
                      <?php elseif ($st === 'ready'): ?>
                        <a class="btn btn-primary btn-sm" href="/admin/order_action.php?id=<?= $o['id'] ?>&action=out_for_delivery&status=<?= urlencode($statusFilter) ?>&q=<?= urlencode($q) ?><?= $storeParam ?>">Out for Delivery</a>
                      <?php elseif ($st === 'out_for_delivery'): ?>
                        <a class="btn btn-primary btn-sm" style="background:#3E6650;" href="/admin/order_action.php?id=<?= $o['id'] ?>&action=delivered&status=<?= urlencode($statusFilter) ?>&q=<?= urlencode($q) ?><?= $storeParam ?>">Mark Delivered</a>
                      <?php endif; ?>

                      <?php if (!in_array($st, ['delivered', 'cancelled'])): ?>
                        <a class="btn btn-danger btn-sm" href="/admin/order_action.php?id=<?= $o['id'] ?>&action=cancelled&status=<?= urlencode($statusFilter) ?>&q=<?= urlencode($q) ?><?= $storeParam ?>" onclick="return confirm('Cancel this order?')">Cancel</a>
                      <?php endif; ?>

                      <a class="btn btn-wa btn-sm" href="/admin/notify.php?id=<?= $o['id'] ?>&kind=status<?= $storeParam ?>" target="_blank">Notify customer</a>

                      <?php if (!empty($o['assigned_agent_id'])): ?>
                        <a class="btn btn-wa btn-sm" href="/admin/notify.php?id=<?= $o['id'] ?>&kind=agent<?= $storeParam ?>" target="_blank">Share with agent</a>
                      <?php endif; ?>

                      <a class="btn btn-ghost btn-sm" href="/admin/attach_customer.php?order_id=<?= $o['id'] ?><?= $storeParam ?>">+ Fixed customer</a>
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

<!-- Mobile Sticky Bottom Navigation -->
<nav class="bottom-nav">
  <a href="/admin/dashboard.php" class=""><span>📊</span>Dashboard</a>
  <a href="/admin/orders.php" class="active">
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
    initialNew: <?= $countNew ?>
  };
</script>
<script src="/admin/assets/admin.js?v=3"></script>
</body>
</html>
