<?php
/**
 * Aapnastore - All Bills & Invoicing Desk (Exact match with CloudShop bills.php)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_login(['admin', 'manager', 'cashier']);
$pdo = get_db();
$tenantId = $user['tenant_id'];

// Tenant settings
$stmtT = $pdo->prepare("SELECT * FROM tenants WHERE id = ?");
$stmtT->execute([$tenantId]);
$tenant = $stmtT->fetch();

// Filter parameters
$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';
$customerName = trim($_GET['name'] ?? '');
$customerPhone = trim($_GET['phone'] ?? '');
$agentId = $_GET['agent_id'] ?? '';
$paymentStatus = $_GET['payment_status'] ?? '';
$orderType = $_GET['order_type'] ?? '';

// Build query
$where = ["o.tenant_id = ?"];
$params = [$tenantId];

if ($from) {
    $where[] = "o.created_at >= ?";
    $params[] = $from . ' 00:00:00';
}
if ($to) {
    $where[] = "o.created_at <= ?";
    $params[] = $to . ' 23:59:59';
}
if ($customerName) {
    $where[] = "o.customer_name LIKE ?";
    $params[] = '%' . $customerName . '%';
}
if ($customerPhone) {
    $where[] = "o.customer_phone LIKE ?";
    $params[] = '%' . $customerPhone . '%';
}
if ($agentId !== '') {
    $where[] = "o.assigned_agent_id = ?";
    $params[] = $agentId;
}
if ($paymentStatus !== '') {
    $where[] = "o.payment_status = ?";
    $params[] = $paymentStatus;
}
if ($orderType !== '') {
    $where[] = "o.fulfillment_type = ?";
    $params[] = $orderType;
}

$whereClause = implode(" AND ", $where);

// Dynamic badge counts
$stmtActiveCount = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE tenant_id = ? AND order_status IN ('new', 'accepted', 'ready', 'out_for_delivery')");
$stmtActiveCount->execute([$tenantId]);
$countActive = (int)$stmtActiveCount->fetchColumn();

$stmtClaimsCount = $pdo->prepare("SELECT COUNT(*) FROM agent_claims WHERE tenant_id = ? AND status = 'pending'");
$stmtClaimsCount->execute([$tenantId]);
$countClaims = (int)$stmtClaimsCount->fetchColumn();

// Aggregate stats
$stmtAgg = $pdo->prepare("SELECT COUNT(*) as cnt, COALESCE(SUM(total_amount), 0) as total_val FROM orders o WHERE $whereClause");
$stmtAgg->execute($params);
$agg = $stmtAgg->fetch();
$billsFound = (int)($agg['cnt'] ?? 0);
$totalValue = (float)($agg['total_val'] ?? 0);

// Fetch orders
$stmtBills = $pdo->prepare("SELECT o.*, a.name as rider_name 
    FROM orders o 
    LEFT JOIN agents a ON o.assigned_agent_id = a.id 
    WHERE $whereClause 
    ORDER BY o.id DESC");
$stmtBills->execute($params);
$bills = $stmtBills->fetchAll();

// Delivery Agents list
$stmtAgents = $pdo->prepare("SELECT id, name FROM agents WHERE tenant_id = ? ORDER BY name ASC");
$stmtAgents->execute([$tenantId]);
$agents = $stmtAgents->fetchAll();

// Handle Finalize Bill via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'finalize') {
    $orderCode = trim($_POST['code'] ?? '');
    // Generate bill number e.g. GM26/27 00001
    $yearNow = date('y');
    $yearNext = date('y', strtotime('+1 year'));
    $randNum = str_pad(rand(1, 99999), 5, '0', STR_PAD_LEFT);
    $billNo = "GM{$yearNow}/{$yearNext} {$randNum}";
    
    $pdo->prepare("UPDATE orders SET bill_number = ?, payment_status = 'paid' WHERE order_code = ? AND tenant_id = ?")
        ->execute([$billNo, $orderCode, $tenantId]);
    header("Location: /admin/bills.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>All Bills — <?= htmlspecialchars($tenant['name']) ?></title>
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
    <a href="/admin/bills.php<?= $sParam ?>" class="active">🧾 All Bills</a>
    <a href="/admin/menu.php<?= $sParam ?>" class="">🛍️ Products</a>
    <a href="/admin/groups.php<?= $sParam ?>" class="">🗂️ Category Groups</a>
    <a href="/admin/sections.php<?= $sParam ?>" class="">✨ Home Sections</a>
    <a href="/admin/footer_links.php<?= $sParam ?>" class="">🔗 Footer Links</a>
    <a href="/admin/agents.php<?= $sParam ?>" class="">🛵 Delivery Agents</a>
    <a href="/admin/agent_claims.php<?= $sParam ?>" class="">💰 Agent Payouts <span class="nav-badge" style="<?= $countClaims > 0 ? 'display:inline-flex;' : 'display:none;' ?>"><?= $countClaims ?></span></a>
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
      <h2 style="font-size:1.05rem;">All Bills</h2>
      <div style="display:flex;align-items:center;gap:10px;">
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

      <form method="get" class="filter-bar">
        <div class="fg"><label>From date</label><input type="date" name="from" value="<?= htmlspecialchars($from) ?>"></div>
        <div class="fg"><label>To date</label><input type="date" name="to" value="<?= htmlspecialchars($to) ?>"></div>
        <div class="fg"><label>Customer name</label><input type="text" name="name" value="<?= htmlspecialchars($customerName) ?>"></div>
        <div class="fg"><label>Phone</label><input type="text" name="phone" value="<?= htmlspecialchars($customerPhone) ?>"></div>
        <div class="fg"><label>Agent</label>
          <select name="agent_id">
            <option value="">All</option>
            <?php foreach ($agents as $ag): ?>
              <option value="<?= $ag['id'] ?>" <?= $agentId == $ag['id'] ? 'selected' : '' ?>><?= htmlspecialchars($ag['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="fg"><label>Payment</label>
          <select name="payment_status">
            <option value="">All</option>
            <option value="paid" <?= $paymentStatus === 'paid' ? 'selected' : '' ?>>Paid</option>
            <option value="pending_payment" <?= $paymentStatus === 'pending_payment' ? 'selected' : '' ?>>Pending Payment</option>
            <option value="unpaid" <?= $paymentStatus === 'unpaid' ? 'selected' : '' ?>>Unpaid</option>
          </select>
        </div>
        <div class="fg"><label>Order type</label>
          <select name="order_type">
            <option value="">All</option>
            <option value="delivery" <?= $orderType === 'delivery' ? 'selected' : '' ?>>Delivery</option>
            <option value="pickup" <?= $orderType === 'pickup' ? 'selected' : '' ?>>Pickup</option>
            <option value="ship" <?= $orderType === 'ship' ? 'selected' : '' ?>>Courier (Ship)</option>
          </select>
        </div>
        <button class="btn btn-primary" type="submit">Filter</button>
        <button class="btn btn-ghost" type="submit" formaction="/admin/bills_pdf.php">⬇️ Download PDF</button>
        <a class="btn btn-ghost" href="/admin/bills.php">Reset</a>
      </form>

      <div class="stat-grid">
        <div class="stat-card"><div class="num"><?= $billsFound ?></div><div class="label">Bills found</div></div>
        <div class="stat-card"><div class="num">₹<?= number_format($totalValue, 2) ?></div><div class="label">Total value</div></div>
      </div>

      <div class="card" style="padding:0;">
        <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Bill No.</th><th>Order</th><th>Date</th><th>Customer</th><th>Type</th><th>Agent</th><th>Total</th><th>Payment</th><th>Status</th><th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($bills)): ?>
              <tr><td colspan="10" class="muted" style="text-align:center;padding:24px;">No bills found.</td></tr>
            <?php else: ?>
              <?php foreach ($bills as $b): ?>
                <tr>
                  <td class="mono">
                    <?php if (!empty($b['bill_number'])): ?>
                      <strong><?= htmlspecialchars($b['bill_number']) ?></strong>
                    <?php else: ?>
                      <form method="post" style="display:inline;">
                        <input type="hidden" name="action" value="finalize">
                        <input type="hidden" name="code" value="<?= htmlspecialchars($b['order_code']) ?>">
                        <button type="submit" class="btn btn-primary btn-sm">✔ Finalize bill</button>
                      </form>
                    <?php endif; ?>
                  </td>
                  <td class="mono"><?= htmlspecialchars($b['order_code']) ?></td>
                  <td><?= date('d M Y, g:i A', strtotime($b['created_at'])) ?></td>
                  <td><?= htmlspecialchars($b['customer_name']) ?><br><span class="muted"><?= htmlspecialchars($b['customer_phone']) ?></span></td>
                  <td>
                    <?php
                      $ft = $b['fulfillment_type'] ?? 'delivery';
                      if ($ft === 'pickup') echo '🥡';
                      elseif ($ft === 'ship') echo '📦';
                      else echo '🛵';
                    ?>
                  </td>
                  <td><?= htmlspecialchars($b['rider_name'] ?? '—') ?></td>
                  <td class="mono">₹<?= number_format((float)$b['total_amount'], 2) ?></td>
                  <td>
                    <?= ucfirst($b['payment_method']) ?> — 
                    <?php if ($b['payment_status'] === 'paid'): ?>
                      <span style="color:#3E6650;font-weight:600;">Paid</span>
                    <?php else: ?>
                      <span style="color:#B5402A;font-weight:600;"><?= ucfirst($b['payment_status']) ?></span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php
                    $statusStyles = [
                      'new' => 'background:#B5402A;',
                      'accepted' => 'background:#D9A02C;',
                      'ready' => 'background:#6E1F2B;',
                      'out_for_delivery' => 'background:#2E6E8E;',
                      'delivered' => 'background:#3E6650;',
                      'cancelled' => 'background:#5B4F45;'
                    ];
                    $badgeStyle = $statusStyles[$b['order_status']] ?? 'background:#5B4F45;';
                    ?>
                    <span class="badge" style="<?= $badgeStyle ?>"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $b['order_status']))) ?></span>
                  </td>
                  <td class="actions">
                    <a class="btn btn-ghost btn-sm" href="/admin/bill.php?code=<?= urlencode($b['order_code']) ?>" target="_blank">View / Print</a>
                    <a class="btn btn-ghost btn-sm" href="/admin/bill_pdf.php?code=<?= urlencode($b['order_code']) ?>">⬇️ PDF</a>
                    <a class="btn btn-wa btn-sm" href="https://wa.me/<?= preg_replace('/\D/', '', $b['customer_phone']) ?>?text=<?= urlencode("Here is your bill: http://" . ($_SERVER['HTTP_HOST'] ?? 'aapnastore.in') . "/order.php?code=" . $b['order_code']) ?>" target="_blank">Share</a>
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
  <a href="/admin/bills.php" class="active"><span>🧾</span>Bills</a>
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
    initialNew: 0
  };
</script>
<script src="/admin/assets/admin.js?v=3"></script>
</body>
</html>
