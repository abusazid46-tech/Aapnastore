<?php
/**
 * Aapnastore - Agent Payout Claims Desk (Exact match with CloudShop agent_claims.php)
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

// Ensure claims table exists
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS agent_claims (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tenant_id INTEGER NOT NULL,
        agent_id INTEGER NOT NULL,
        amount DECIMAL(10,2) NOT NULL,
        status VARCHAR(32) DEFAULT 'pending',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        processed_at DATETIME DEFAULT NULL
    )");
} catch (Exception $e) {}

// Handle GET direct actions (e.g. action=pay or action=reject)
if (!empty($_GET['action']) && !empty($_GET['id'])) {
    $actClaimId = (int)$_GET['id'];
    $act = $_GET['action'];
    $stmtC = $pdo->prepare("SELECT * FROM agent_claims WHERE id = ? AND tenant_id = ?");
    $stmtC->execute([$actClaimId, $tenantId]);
    $claim = $stmtC->fetch();
    if ($claim && $claim['status'] === 'pending') {
        if ($act === 'pay' || $act === 'mark_paid') {
            $pdo->prepare("UPDATE agent_claims SET status = 'paid', processed_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$actClaimId]);
            $pdo->prepare("UPDATE agents SET paid_out = paid_out + ? WHERE id = ?")->execute([$claim['amount'], $claim['agent_id']]);
        } elseif ($act === 'reject') {
            $pdo->prepare("UPDATE agent_claims SET status = 'rejected', processed_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$actClaimId]);
        }
    }
    header("Location: /admin/agent_claims.php");
    exit;
}

// Filter status
$statusFilter = $_GET['status'] ?? '';

try {
    $pdo->exec("ALTER TABLE orders ADD COLUMN delivery_charge REAL DEFAULT 0");
} catch (Exception $e) {}
try {
    $pdo->exec("ALTER TABLE orders ADD COLUMN delivery_fee REAL DEFAULT 0");
} catch (Exception $e) {}

// Agent balances calculation
$agents = $pdo->prepare("SELECT a.*, 
    COALESCE(SUM(CASE WHEN o.order_status = 'delivered' THEN (CASE WHEN COALESCE(o.delivery_charge, 0) > 30 THEN o.delivery_charge ELSE 30 END) ELSE 0 END), 0) as total_earned,
    COALESCE(a.paid_out, 0) as total_paid
    FROM agents a 
    LEFT JOIN orders o ON o.assigned_agent_id = a.id
    WHERE a.tenant_id = ? 
    GROUP BY a.id 
    ORDER BY a.name ASC");
$agents->execute([$tenantId]);
$agentBalances = $agents->fetchAll();

// Claims query
$params = [$tenantId];
$sqlClaims = "SELECT c.*, a.name as agent_name, a.phone as agent_phone 
              FROM agent_claims c 
              JOIN agents a ON c.agent_id = a.id 
              WHERE c.tenant_id = ?";
if ($statusFilter !== '') {
    $sqlClaims .= " AND c.status = ?";
    $params[] = $statusFilter;
}
$sqlClaims .= " ORDER BY c.id DESC";
$stmtClaims = $pdo->prepare($sqlClaims);
$stmtClaims->execute($params);
$claims = $stmtClaims->fetchAll();

// Pending count for sidebar badge
$stmtPending = $pdo->prepare("SELECT COUNT(*) FROM agent_claims WHERE tenant_id = ? AND status = 'pending'");
$stmtPending->execute([$tenantId]);
$pendingCount = (int)$stmtPending->fetchColumn();

// Active orders count for badge
$stmtActiveCount = $pdo->query("SELECT COUNT(*) FROM orders WHERE tenant_id = {$tenantId} AND order_status IN ('new', 'accepted', 'ready', 'out_for_delivery')");
$countActive = (int)$stmtActiveCount->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Agent Payouts — <?= htmlspecialchars($tenant['name']) ?></title>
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
    <a href="/admin/orders.php" class="">📋 Orders <span class="nav-badge" id="sidebarOrdersBadge" style="<?= $countActive > 0 ? 'display:inline-flex;' : 'display:none;' ?>"><?= $countActive ?></span></a>
    <a href="/admin/bills.php" class="">🧾 All Bills</a>
    <a href="/admin/menu.php" class="">🛍️ Products</a>
    <a href="/admin/groups.php" class="">🗂️ Category Groups</a>
    <a href="/admin/sections.php" class="">✨ Home Sections</a>
    <a href="/admin/footer_links.php" class="">🔗 Footer Links</a>
    <a href="/admin/agents.php" class="">🛵 Delivery Agents</a>
    <a href="/admin/agent_claims.php" class="active">💰 Agent Payouts <span class="nav-badge" id="sidebarClaimsBadge" style="<?= $pendingCount > 0 ? 'display:inline-flex;' : 'display:none;' ?>"><?= $pendingCount ?></span></a>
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
      <h2 style="font-size:1.05rem;">Agent Payouts</h2>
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
        <h3>Agent balances</h3>
        <p class="muted">Total earned = sum of what the agent earned per delivered order (the order's delivery charge, or the admin-set minimum payout per delivery — whichever is higher). Available = earned minus what's already paid or has a pending claim against it.</p>
        <div class="table-wrap">
        <table>
          <thead><tr><th>Agent</th><th>Total earned</th><th>Paid out</th><th>Pending claims</th><th>Available</th></tr></thead>
          <tbody>
            <?php foreach ($agentBalances as $ab): ?>
              <?php 
                $earned = (float)$ab['total_earned'];
                $paid = (float)$ab['total_paid'];
                $pending = 0.0;
                $stmtP = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM agent_claims WHERE agent_id = ? AND status = 'pending'");
                $stmtP->execute([$ab['id']]);
                $pending = (float)$stmtP->fetchColumn();
                $avail = max(0, $earned - $paid - $pending);
              ?>
              <tr>
                <td><?= htmlspecialchars($ab['name']) ?></td>
                <td>₹<?= number_format($earned, 2) ?></td>
                <td>₹<?= number_format($paid, 2) ?></td>
                <td>₹<?= number_format($pending, 2) ?></td>
                <td><strong>₹<?= number_format($avail, 2) ?></strong></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        </div>
      </div>

      <div class="card">
        <h3>Payout claims</h3>
        <div class="filter-row" style="margin-bottom:12px;display:flex;gap:6px;">
          <a class="btn btn-ghost btn-sm <?= $statusFilter === '' ? 'active' : '' ?>" href="?">All</a>
          <a class="btn btn-ghost btn-sm <?= $statusFilter === 'pending' ? 'active' : '' ?>" href="?status=pending">Pending</a>
          <a class="btn btn-ghost btn-sm <?= $statusFilter === 'paid' ? 'active' : '' ?>" href="?status=paid">Paid</a>
          <a class="btn btn-ghost btn-sm <?= $statusFilter === 'rejected' ? 'active' : '' ?>" href="?status=rejected">Rejected</a>
        </div>
        <div class="table-wrap">
        <table>
          <thead><tr><th>Agent</th><th>Amount</th><th>Requested</th><th>Status</th><th>Actions</th></tr></thead>
          <tbody>
            <?php if (empty($claims)): ?>
              <tr><td colspan="5" class="muted" style="text-align:center;padding:24px;">No payout claims found.</td></tr>
            <?php else: ?>
              <?php foreach ($claims as $cl): ?>
                <tr>
                  <td><?= htmlspecialchars($cl['agent_name']) ?><br><span class="muted" style="font-size:.75rem;"><?= htmlspecialchars($cl['agent_phone']) ?></span></td>
                  <td class="mono">₹<?= number_format((float)$cl['amount'], 2) ?></td>
                  <td class="muted" style="font-size:.8rem;"><?= date('d M Y, g:i A', strtotime($cl['requested_at'] ?? $cl['created_at'] ?? 'now')) ?></td>
                  <td>
                    <?php if ($cl['status'] === 'pending'): ?>
                      <span class="badge" style="background:#B08A2E;">Pending</span>
                    <?php elseif ($cl['status'] === 'paid'): ?>
                      <span class="badge" style="background:#3E6650;">Paid</span>
                      <?php if ($cl['processed_at']): ?>
                        <br><span class="muted" style="font-size:.72rem;"><?= date('d M, g:i A', strtotime($cl['processed_at'])) ?></span>
                      <?php endif; ?>
                    <?php else: ?>
                      <span class="badge" style="background:#5B4F45;">Rejected</span>
                    <?php endif; ?>
                  </td>
                  <td class="actions">
                    <?php if ($cl['status'] === 'pending'): ?>
                      <form method="post" action="/admin/agent_claims_action.php" style="display:inline;">
                        <input type="hidden" name="id" value="<?= $cl['id'] ?>">
                        <input type="hidden" name="do" value="mark_paid">
                        <button class="btn btn-primary btn-sm" type="submit" onclick="return confirm('Mark this claim as paid? Only do this after you have actually paid the agent.')">Mark Paid</button>
                      </form>
                      <form method="post" action="/admin/agent_claims_action.php" style="display:inline;">
                        <input type="hidden" name="id" value="<?= $cl['id'] ?>">
                        <input type="hidden" name="do" value="reject">
                        <button class="btn btn-danger btn-sm" type="submit" onclick="return confirm('Reject this claim? The amount will return to the agent\'s available balance.')">Reject</button>
                      </form>
                    <?php else: ?>
                      <span class="muted">—</span>
                    <?php endif; ?>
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
