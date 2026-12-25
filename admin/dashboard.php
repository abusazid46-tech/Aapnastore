<?php
/**
 * Aapnastore Vendor Admin - Dashboard
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/commission.php';

$user = require_login(['admin', 'manager']);
$pdo = get_db();
$tenantId = (int)$user['tenant_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'toggle_open') {
    require_csrf();
    $pdo->prepare("UPDATE tenants SET is_open = CASE WHEN COALESCE(is_open, 1) = 1 THEN 0 ELSE 1 END WHERE id = ?")
        ->execute([$tenantId]);
    header("Location: /admin/dashboard.php?store=" . urlencode($_SESSION['active_store'] ?? ''));
    exit;
}

$stmtT = $pdo->prepare("SELECT * FROM tenants WHERE id = ?");
$stmtT->execute([$tenantId]);
$tenant = $stmtT->fetch();

$stmtActiveCount = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE tenant_id = ? AND order_status IN ('new', 'accepted', 'ready', 'out_for_delivery')");
$stmtActiveCount->execute([$tenantId]);
$countActiveOrders = (int)$stmtActiveCount->fetchColumn();

$stmtNewCount = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE tenant_id = ? AND order_status = 'new'");
$stmtNewCount->execute([$tenantId]);
$countNewOrders = (int)$stmtNewCount->fetchColumn();

$stmtClaimsCount = $pdo->prepare("SELECT COUNT(*) FROM agent_claims WHERE tenant_id = ? AND status = 'pending'");
$stmtClaimsCount->execute([$tenantId]);
$countPendingClaims = (int)$stmtClaimsCount->fetchColumn();

$fromDate = trim($_GET['from'] ?? '');
$toDate = trim($_GET['to'] ?? '');
$agentId = trim($_GET['agent_id'] ?? '');

$where = "WHERE o.tenant_id = ?";
$params = [$tenantId];

if ($fromDate !== '') {
    $where .= " AND o.created_at >= ?";
    $params[] = $fromDate . ' 00:00:00';
}
if ($toDate !== '') {
    $where .= " AND o.created_at <= ?";
    $params[] = $toDate . ' 23:59:59';
}
if ($agentId !== '') {
    $where .= " AND o.assigned_agent_id = ?";
    $params[] = (int)$agentId;
}

$sqlStats = "SELECT
    COUNT(*) as total_orders,
    SUM(CASE WHEN o.order_status = 'delivered' THEN 1 ELSE 0 END) as delivered_orders,
    COALESCE(SUM(CASE WHEN o.order_status != 'cancelled' THEN o.total_amount ELSE 0 END), 0) as total_val
    FROM orders o {$where}";
$stmtStats = $pdo->prepare($sqlStats);
$stmtStats->execute($params);
$kpi = $stmtStats->fetch();

$totalOrders = (int)($kpi['total_orders'] ?? 0);
$deliveredOrders = (int)($kpi['delivered_orders'] ?? 0);
$totalValue = (float)($kpi['total_val'] ?? 0);

$stmtAgents = $pdo->prepare("SELECT id, name FROM agents WHERE tenant_id = ? OR fleet_type = 'platform' ORDER BY name ASC");
$stmtAgents->execute([$tenantId]);
$agents = $stmtAgents->fetchAll();

$sqlByAgent = "SELECT
    COALESCE(a.name, '— unassigned —') as agent_name,
    COUNT(o.id) as orders_count,
    COALESCE(SUM(o.total_amount), 0) as orders_value
    FROM orders o
    LEFT JOIN agents a ON o.assigned_agent_id = a.id
    {$where}
    GROUP BY a.name
    ORDER BY orders_count DESC";
$stmtByAgent = $pdo->prepare($sqlByAgent);
$stmtByAgent->execute($params);
$agentBreakdown = $stmtByAgent->fetchAll();

$sqlOrders = "SELECT o.*, a.name as rider_name
    FROM orders o
    LEFT JOIN agents a ON o.assigned_agent_id = a.id
    {$where}
    ORDER BY o.id DESC LIMIT 50";
$stmtOrders = $pdo->prepare($sqlOrders);
$stmtOrders->execute($params);
$orders = $stmtOrders->fetchAll();

function get_status_badge_style($status) {
    return match ($status) {
        'new' => 'background:#2563EB;',
        'accepted' => 'background:#D9A02C;',
        'ready' => 'background:#3E6650;',
        'out_for_delivery' => 'background:#7C3AED;',
        'delivered' => 'background:#0C9C2E;',
        'cancelled' => 'background:#B5402A;',
        default => 'background:#5B4F45;',
    };
}

$commBal = (float)($tenant['commission_balance'] ?? 0);
$commLimit = (float)($tenant['commission_limit'] ?? DEFAULT_COMMISSION_LIMIT);
$isPaused = !empty($tenant['commission_paused']);
$isOpen = !isset($tenant['is_open']) || !empty($tenant['is_open']);
$sParam = '?store=' . urlencode($tenant['subdomain']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard — <?= htmlspecialchars($tenant['name']) ?></title>
<meta name="theme-color" content="#087A2E">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=Work+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/admin/assets/admin.css">
</head>
<body>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="brand">🏪 <?= htmlspecialchars($tenant['name']) ?></div>
    <a href="/admin/dashboard.php<?= $sParam ?>" class="active">📊 Dashboard</a>
    <a href="/admin/orders.php<?= $sParam ?>">📋 Orders <span class="nav-badge" id="sidebarOrdersBadge" style="<?= $countActiveOrders > 0 ? 'display:inline-flex;' : 'display:none;' ?>"><?= $countActiveOrders ?></span></a>
    <a href="/admin/bills.php<?= $sParam ?>">🧾 All Bills</a>
    <a href="/admin/menu.php<?= $sParam ?>">🛍️ Products</a>
    <a href="/admin/groups.php<?= $sParam ?>">🗂️ Category Groups</a>
    <a href="/admin/sections.php<?= $sParam ?>">✨ Home Sections</a>
    <a href="/admin/footer_links.php<?= $sParam ?>">🔗 Footer Links</a>
    <a href="/admin/agents.php<?= $sParam ?>">🛵 Delivery Agents</a>
    <a href="/admin/agent_claims.php<?= $sParam ?>">💰 Agent Payouts <span class="nav-badge" id="sidebarClaimsBadge" style="<?= $countPendingClaims > 0 ? 'display:inline-flex;' : 'display:none;' ?>"><?= $countPendingClaims ?></span></a>
    <a href="/admin/commission.php<?= $sParam ?>">💸 Commission</a>
    <a href="/admin/fixed_customers.php<?= $sParam ?>">🏷️ Fixed Customers</a>
    <a href="/admin/couriers.php<?= $sParam ?>">📦 Couriers</a>
    <a href="/admin/offers.php<?= $sParam ?>">🎁 Offers &amp; Coupons</a>
    <a href="/admin/users.php<?= $sParam ?>">👤 Users &amp; Sessions</a>
    <a href="/admin/settings.php<?= $sParam ?>">⚙️ Settings</a>
    <div class="logout"><a href="/admin/logout.php<?= $sParam ?>">↩ Log out</a></div>
  </aside>
  <div class="main">
    <div class="topbar">
      <button class="menu-toggle" onclick="document.getElementById('sidebar').classList.toggle('open')">☰</button>
      <h2 style="font-size:1.05rem;">Dashboard</h2>
      <div style="display:flex;align-items:center;gap:10px;">
        <form method="post" style="margin:0;">
          <?= csrf_field() ?>
          <input type="hidden" name="do" value="toggle_open">
          <button type="submit" class="btn btn-sm" style="background:<?= $isOpen ? '#dcfce7' : '#fee2e2' ?>;color:<?= $isOpen ? '#166534' : '#991b1b' ?>;border:1px solid <?= $isOpen ? '#86efac' : '#fca5a5' ?>;font-weight:700;">
            <?= $isOpen ? '🟢 Shop Open' : '🔴 Shop Closed' ?>
          </button>
        </form>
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

      <?php if ($isPaused || ($commLimit > 0 && $commBal >= $commLimit)): ?>
        <div style="background:#fef2f2;border:1px solid #ef4444;color:#991b1b;padding:12px 16px;border-radius:10px;margin-bottom:16px;font-weight:600;">
          ⚠️ Ordering is paused because unpaid commission dues (₹<?= number_format($commBal, 2) ?>) reached your credit limit (₹<?= number_format($commLimit, 2) ?>). Settle dues with Aapnastore to resume orders. <a href="/admin/commission.php<?= $sParam ?>" style="color:#991b1b;text-decoration:underline;">View Ledger →</a>
        </div>
      <?php endif; ?>

      <form method="get" class="filter-bar">
        <input type="hidden" name="store" value="<?= htmlspecialchars($tenant['subdomain']) ?>">
        <div class="fg"><label>From</label><input type="date" name="from" value="<?= htmlspecialchars($fromDate) ?>"></div>
        <div class="fg"><label>To</label><input type="date" name="to" value="<?= htmlspecialchars($toDate) ?>"></div>
        <div class="fg"><label>Agent</label>
          <select name="agent_id">
            <option value="">All</option>
            <?php foreach ($agents as $ag): ?>
              <option value="<?= (int)$ag['id'] ?>" <?= $agentId == $ag['id'] ? 'selected' : '' ?>><?= htmlspecialchars($ag['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <button class="btn btn-primary" type="submit">Filter</button>
        <?php if ($fromDate || $toDate || $agentId !== ''): ?>
          <a href="/admin/dashboard.php<?= $sParam ?>" class="btn btn-ghost">Reset</a>
        <?php endif; ?>
      </form>

      <div class="stat-grid">
        <div class="stat-card"><div class="num"><?= $totalOrders ?></div><div class="label">Orders</div></div>
        <div class="stat-card"><div class="num"><?= $deliveredOrders ?></div><div class="label">Delivered</div></div>
        <div class="stat-card"><div class="num">₹<?= number_format($totalValue, 2) ?></div><div class="label">Gross Sales</div></div>
        <div class="stat-card"><div class="num" style="color:<?= $commBal > 0 ? '#d97706' : '#0C9C2E' ?>;">₹<?= number_format($commBal, 2) ?></div><div class="label">Commission Due</div></div>
      </div>

      <div class="card">
        <h3>By delivery agent</h3>
        <div class="table-wrap">
        <table>
          <thead><tr><th>Agent</th><th>Orders</th><th>Value</th></tr></thead>
          <tbody>
            <?php if (empty($agentBreakdown)): ?>
              <tr><td colspan="3" class="muted">No orders in selected range.</td></tr>
            <?php else: ?>
              <?php foreach ($agentBreakdown as $row): ?>
                <tr>
                  <td><?= htmlspecialchars($row['agent_name']) ?></td>
                  <td><?= (int)$row['orders_count'] ?></td>
                  <td class="mono">₹<?= number_format((float)$row['orders_value'], 2) ?></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
        </div>
      </div>

      <div class="card" style="padding:0;">
        <div class="table-wrap">
        <table>
          <thead><tr><th>Order</th><th>Date</th><th>Customer</th><th>Agent</th><th>Total</th><th>Status</th></tr></thead>
          <tbody>
            <?php if (empty($orders)): ?>
              <tr><td colspan="6" class="muted" style="padding:20px;text-align:center;">No orders match criteria.</td></tr>
            <?php else: ?>
              <?php foreach ($orders as $ord): ?>
                <tr>
                  <td class="mono"><a href="/admin/bill.php?code=<?= urlencode($ord['order_code']) ?>" target="_blank" style="color:var(--maroon);font-weight:600;"><?= htmlspecialchars($ord['order_code']) ?></a></td>
                  <td><?= date('d M, g:i A', strtotime($ord['created_at'])) ?></td>
                  <td><?= htmlspecialchars($ord['customer_name']) ?></td>
                  <td><?= htmlspecialchars($ord['rider_name'] ?? '—') ?></td>
                  <td class="mono">₹<?= number_format((float)$ord['total_amount'], 2) ?></td>
                  <td><span class="badge" style="<?= get_status_badge_style($ord['order_status']) ?>"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $ord['order_status']))) ?></span></td>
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
  <a href="/admin/dashboard.php<?= $sParam ?>" class="active"><span>📊</span>Dashboard</a>
  <a href="/admin/orders.php<?= $sParam ?>">
    <span style="position:relative;">📋<span class="nav-badge" id="bottomNavOrdersBadge" style="position:absolute;top:-6px;right:-10px;<?= $countActiveOrders > 0 ? 'display:inline-flex;' : 'display:none;' ?>"><?= $countActiveOrders ?></span></span>Orders
  </a>
  <a href="/admin/commission.php<?= $sParam ?>"><span>💸</span>Commission</a>
  <a href="/admin/menu.php<?= $sParam ?>"><span>🛍️</span>Products</a>
  <a href="/admin/settings.php<?= $sParam ?>"><span>⚙️</span>Settings</a>
</nav>

<script>
  window.NOTIFY_CONFIG = {
    mode: 'admin',
    countsUrl: "/admin/order_counts.php",
    notificationsUrl: "/admin/notifications_ajax.php",
    billUrl: "/admin/bill.php",
    soundUrl: "/assets/sounds/new_order.wav",
    initialNew: <?= $countNewOrders ?>
  };
</script>
<script src="/admin/assets/admin.js?v=3"></script>
</body>
</html>
