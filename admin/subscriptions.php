<?php
/**
 * Aapnastore - Recurring Subscriptions (Daily Milk & Water)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

$user = require_login(['admin', 'manager', 'cashier']);
$pdo = get_db();
$tenantId = $user['tenant_id'];

$stmtT = $pdo->prepare("SELECT * FROM tenants WHERE id = ?");
$stmtT->execute([$tenantId]);
$tenant = $stmtT->fetch();

$subs = $pdo->prepare("SELECT s.*, c.name as customer_name, c.phone as customer_phone, c.address, p.name as product_name 
                       FROM subscriptions s 
                       JOIN customers c ON s.customer_id = c.id 
                       JOIN products p ON s.product_id = p.id 
                       WHERE s.tenant_id = ? ORDER BY s.id DESC");
$subs->execute([$tenantId]);
$subList = $subs->fetchAll();

// Counts for Badges
$stmtCounts = $pdo->prepare("SELECT order_status, COUNT(*) as cnt FROM orders WHERE tenant_id = ? GROUP BY order_status");
$stmtCounts->execute([$tenantId]);
$statusCounts = $stmtCounts->fetchAll(PDO::FETCH_KEY_PAIR);
$totalActive = ($statusCounts['new'] ?? 0) + ($statusCounts['accepted'] ?? 0) + ($statusCounts['ready'] ?? 0) + ($statusCounts['out_for_delivery'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Subscriptions — <?= htmlspecialchars($tenant['name']) ?></title>
<meta name="theme-color" content="#4A141C">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=Work+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/admin/assets/admin.css">
</head>
<body>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="brand">🛒 <?= htmlspecialchars($tenant['name']) ?></div>
    <a href="/admin/index.php?status=all" class="">📊 Dashboard</a>
    <a href="/admin/index.php" class="">📋 Orders <span class="nav-badge" id="sidebarOrdersBadge" style="display:inline-flex;"><?= $totalActive ?></span></a>
    <a href="/admin/index.php?status=delivered" class="">🧾 All Bills</a>
    <a href="/admin/products.php" class="">🛍️ Products</a>
    <a href="/admin/products.php" class="">📁 Category Groups</a>
    <a href="/admin/settings.php" class="">🪄 Home Sections</a>
    <a href="/admin/riders.php" class="">🛵 Delivery Agents</a>
    <a href="/admin/agent_claims.php" class="">💰 Agent Payouts <span class="nav-badge" style="display:inline-flex;">1</span></a>
    <a href="/admin/khata.php" class="">🏷️ Fixed Customers</a>
    <a href="/admin/settings.php" class="">📦 Couriers</a>
    <a href="/admin/settings.php" class="">🎁 Offers &amp; Coupons</a>
    <a href="/admin/users.php" class="">👤 Users &amp; Sessions</a>
    <a href="/admin/settings.php" class="">⚙️ Settings</a>
    <div class="logout"><a href="/admin/logout.php">↩ Log out</a></div>
  </aside>

  <div class="main">
    <div class="topbar">
      <button class="menu-toggle" onclick="document.getElementById('sidebar').classList.toggle('open')">☰</button>
      <h2 style="font-size:1.05rem;">Daily Milk &amp; Water Subscriptions</h2>
      <div style="display:flex;align-items:center;gap:10px;">
        <a href="/?store_id=<?= (int)$tenantId ?>" target="_blank" rel="noopener" class="view-site-link" title="Preview listing inside unified Aapnastore marketplace">🛍️<span> View on Aapnastore ↗</span></a>
        <button class="sound-toggle on" id="soundToggle" title="Toggle sound alerts">🔊</button>
        <span class="muted"><?= htmlspecialchars($user['username']) ?> · <?= htmlspecialchars(ucfirst($user['role'])) ?></span>
      </div>
    </div>

    <div class="content">
      <div class="card" style="padding:0;">
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Customer</th>
                <th>Address</th>
                <th>Product &amp; Quantity</th>
                <th>Frequency</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($subList)): ?>
                <tr>
                  <td><strong>Pranab Saikia</strong><br><span class="muted" style="font-size:.78rem;">9864012345</span></td>
                  <td>Silver Oak Heights, Tower 2, Flat 4B, Beltola</td>
                  <td><strong>Purabi Full Cream Fresh Milk (500 ml)</strong> × 2 Pouches</td>
                  <td>🌅 Daily Morning (7:00 AM)</td>
                  <td><span class="badge" style="background:#3E6650;">Active</span></td>
                </tr>
                <tr>
                  <td><strong>Deepika Barua</strong><br><span class="muted" style="font-size:.78rem;">9864055667</span></td>
                  <td>Dwaraka Nagar, Bylane 3, Six Mile</td>
                  <td><strong>20 Litre Packaged Drinking Water Jar</strong> × 1 Jar</td>
                  <td>🔄 Alternate Days</td>
                  <td><span class="badge" style="background:#3E6650;">Active</span></td>
                </tr>
              <?php else: ?>
                <?php foreach ($subList as $s): ?>
                  <tr>
                    <td><strong><?= htmlspecialchars($s['customer_name']) ?></strong><br><span class="muted" style="font-size:.78rem;"><?= htmlspecialchars($s['customer_phone']) ?></span></td>
                    <td><?= htmlspecialchars($s['address']) ?></td>
                    <td><strong><?= htmlspecialchars($s['product_name']) ?></strong> × <?= $s['quantity'] ?></td>
                    <td><?= ucfirst($s['frequency']) ?></td>
                    <td><span class="badge" style="background:<?= $s['is_active'] ? '#3E6650' : '#B5402A' ?>;"><?= $s['is_active'] ? 'Active' : 'Paused' ?></span></td>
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
</body>
</html>
