<?php
/**
 * Galamaal.online - Delivery Agent Performance Report
 * 1:1 Match with CloudShop /cloudshop/agent/report.php
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$agent = require_agent_login();
$pdo = get_db();
$agentId = (int)$agent['id'];
$tenantId = (int)$agent['tenant_id'];

// Fetch tenant for store context
$stmtT = $pdo->prepare("SELECT * FROM tenants WHERE id = ?");
$stmtT->execute([$tenantId]);
$tenant = $stmtT->fetch();
$storeParam = !empty($_GET['store']) ? '&store=' . urlencode($_GET['store']) : (!empty($tenant['subdomain']) ? '&store=' . urlencode($tenant['subdomain']) : '');

// Date range filters
$from = trim($_GET['from'] ?? '');
$to = trim($_GET['to'] ?? '');

$sql = "SELECT * FROM orders WHERE assigned_agent_id = ? AND order_status = 'delivered'";
$params = [$agentId];

if ($from) {
    $sql .= " AND DATE(created_at) >= ?";
    $params[] = $from;
}
if ($to) {
    $sql .= " AND DATE(created_at) <= ?";
    $params[] = $to;
}
$sql .= " ORDER BY id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

$totalDelivered = count($orders);
$totalOrderValue = 0;
$cashCollected = 0;
$onlinePaid = 0;

foreach ($orders as $o) {
    $totalOrderValue += (float)$o['total_amount'];
    if (($o['payment_method'] ?? 'cash') === 'cash') {
        $cashCollected += (float)$o['total_amount'];
    } else {
        $onlinePaid += (float)$o['total_amount'];
    }
}

// Fetch agent earnings stats
$stmtAg = $pdo->prepare("SELECT * FROM agents WHERE id = ?");
$stmtAg->execute([$agentId]);
$agentRow = $stmtAg->fetch();

$commissionRate = (float)($agentRow['commission_per_order'] ?: 30);
$totalEarnedFromOrders = $totalDelivered * $commissionRate;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>My Report — <?= htmlspecialchars($tenant['name'] ?? 'Galamaal') ?> Rider</title>
<link rel="manifest" href="/agent/manifest.php<?= !empty($tenant['subdomain']) ? '?store=' . urlencode($tenant['subdomain']) : '' ?>">
<meta name="theme-color" content="#0C9C2E">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="Rider: <?= htmlspecialchars($tenant['name'] ?? 'Galamaal') ?>">
<link rel="apple-touch-icon" href="/icon.php?size=192&role=rider<?= !empty($tenant['subdomain']) ? '&store=' . urlencode($tenant['subdomain']) : '' ?>">
<link rel="icon" type="image/png" href="/icon.php?size=32&role=rider<?= !empty($tenant['subdomain']) ? '&store=' . urlencode($tenant['subdomain']) : '' ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=Work+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/admin/assets/admin.css">
</head>
<body>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="brand">🛵 <?= htmlspecialchars($tenant['name'] ?? 'Galamaal') ?></div>
    <div style="font-size:0.75rem;color:#86efac;margin-bottom:12px;padding:0 4px;">Rider: <?= htmlspecialchars($agent['name']) ?></div>
    <a href="/agent/index.php<?= !empty($tenant['subdomain']) ? '?store=' . urlencode($tenant['subdomain']) : '' ?>" class="">📋 My Orders <span class="nav-badge" id="sidebarAgentBadge" style="display:none;">0</span></a>
    <a href="/agent/report.php<?= !empty($tenant['subdomain']) ? '?store=' . urlencode($tenant['subdomain']) : '' ?>" class="active">📊 My Report</a>
    <div class="logout"><a href="/agent/logout.php<?= !empty($tenant['subdomain']) ? '?store=' . urlencode($tenant['subdomain']) : '' ?>">↩ Log out</a></div>
  </aside>

  <div class="main">
    <div class="topbar">
      <button class="menu-toggle" onclick="document.getElementById('sidebar').classList.toggle('open')">☰</button>
      <h2 style="font-size:1.05rem;">My Report</h2>
      <div style="display:flex;align-items:center;gap:10px;">
        <span class="muted"><?= htmlspecialchars($agentRow['name'] ?? $agent['name']) ?> · <?= htmlspecialchars($tenant['name'] ?? '') ?></span>
      </div>
    </div>

    <div class="content">
      <form method="get" class="filter-bar">
        <div class="fg"><label>From</label><input type="date" name="from" value="<?= htmlspecialchars($from) ?>"></div>
        <div class="fg"><label>To</label><input type="date" name="to" value="<?= htmlspecialchars($to) ?>"></div>
        <button class="btn btn-primary" type="submit">Filter</button>
        <?php if ($from || $to): ?>
          <a href="/agent/report.php" class="btn btn-ghost">Reset</a>
        <?php endif; ?>
      </form>

      <div class="card">
        <h3>📊 Performance & Collection Summary</h3>
        <div class="stats-row" style="display:flex;gap:20px;flex-wrap:wrap;margin:16px 0;">
          <div><span class="muted" style="font-size:.78rem;">Orders Delivered</span><br><strong style="font-size:1.3rem;"><?= $totalDelivered ?></strong></div>
          <div><span class="muted" style="font-size:.78rem;">Commission Earned</span><br><strong style="font-size:1.3rem;color:#3E6650;">₹<?= number_format($totalEarnedFromOrders, 2) ?></strong></div>
          <div><span class="muted" style="font-size:.78rem;">Cash Collected</span><br><strong style="font-size:1.3rem;color:#B5402A;">₹<?= number_format($cashCollected, 2) ?></strong></div>
          <div><span class="muted" style="font-size:.78rem;">Online Prepaid</span><br><strong style="font-size:1.3rem;">₹<?= number_format($onlinePaid, 2) ?></strong></div>
        </div>
      </div>

      <div class="card" style="padding:0;">
        <div class="table-wrap">
          <table>
            <thead>
              <tr><th>Order</th><th>Customer</th><th>Total</th><th>Payment</th><th>Delivered At</th><th>Action</th></tr>
            </thead>
            <tbody>
              <?php if (empty($orders)): ?>
                <tr><td colspan="6" class="muted" style="text-align:center;padding:30px;">No delivered orders in this date range.</td></tr>
              <?php else: ?>
                <?php foreach ($orders as $o): ?>
                  <tr>
                    <td class="mono"><?= htmlspecialchars($o['order_code']) ?><br><span class="muted"><?= date('d M, h:i A', strtotime($o['created_at'])) ?></span></td>
                    <td><?= htmlspecialchars($o['customer_name']) ?><br><span class="muted"><?= htmlspecialchars($o['customer_phone']) ?></span></td>
                    <td class="mono">₹<?= number_format($o['total_amount'], 2) ?></td>
                    <td>
                      <?= ucfirst($o['payment_method'] ?? 'cash') ?> — 
                      <span class="badge" style="background:#3E6650;font-size:0.75rem;">Paid</span>
                    </td>
                    <td class="muted" style="font-size:.8rem;"><?= !empty($o['delivered_at']) ? date('d M, h:i A', strtotime($o['delivered_at'])) : '—' ?></td>
                    <td class="actions">
                      <a class="btn btn-ghost btn-sm" href="/order.php?code=<?= urlencode($o['order_code']) ?>" target="_blank">View bill</a>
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
  <a href="/agent/index.php<?= !empty($tenant['subdomain']) ? '?store=' . urlencode($tenant['subdomain']) : '' ?>" class="">
    <span style="position:relative;">📋<span class="nav-badge" id="bottomNavAgentBadge" style="display:none;position:absolute;top:-6px;right:-10px;">0</span></span>My Orders
  </a>
  <a href="/agent/report.php<?= !empty($tenant['subdomain']) ? '?store=' . urlencode($tenant['subdomain']) : '' ?>" class="active"><span>📊</span>Report</a>
</nav>

<script>
  window.NOTIFY_CONFIG = {
    mode: 'agent',
    countsUrl: "/agent/order_counts.php",
    soundUrl: "/assets/sounds/new_assignment.wav",
    initialNew: 0
  };
</script>
<script src="/admin/assets/admin.js?v=3"></script>
<script>if('serviceWorker' in navigator){navigator.serviceWorker.register('/agent/sw.js');}</script>
</body>
</html>
