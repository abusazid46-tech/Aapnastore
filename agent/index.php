<?php
/**
 * Galamaal.online - 1:1 Pure CloudShop Replica Delivery Agent Panel
 * Matches /cloudshop/agent/index.php structure, styles, DOM, and scripts
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/order_service.php';
require_once __DIR__ . '/../includes/security.php';

$agent = require_agent_login();
$pdo = get_db();
$agentId = (int)$agent['id'];
$tenantId = !empty($agent['tenant_id']) ? (int)$agent['tenant_id'] : null;
$isPlatform = (($agent['fleet_type'] ?? 'store') === 'platform');

// Fetch tenant for store context (if store rider)
$tenant = null;
if ($tenantId) {
    $stmtT = $pdo->prepare("SELECT * FROM tenants WHERE id = ?");
    $stmtT->execute([$tenantId]);
    $tenant = $stmtT->fetch();
}
$storeParam = !empty($_GET['store']) ? '&store=' . urlencode($_GET['store']) : '';

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    
    if ($action === 'mark_out_for_delivery') {
        $orderId = (int)($_POST['id'] ?? 0);
        $stmtChk = $pdo->prepare("SELECT id FROM orders WHERE id = ? AND assigned_agent_id = ? LIMIT 1");
        $stmtChk->execute([$orderId, $agentId]);
        if ($stmtChk->fetchColumn()) {
            transition_order_status($pdo, $orderId, 'out_for_delivery');
        }
        header("Location: /agent/index.php?status=active" . $storeParam);
        exit;
    }
    
    if ($action === 'mark_delivered') {
        $orderId = (int)($_POST['id'] ?? 0);
        $stmtChk = $pdo->prepare("SELECT id FROM orders WHERE id = ? AND assigned_agent_id = ? LIMIT 1");
        $stmtChk->execute([$orderId, $agentId]);
        if ($stmtChk->fetchColumn()) {
            transition_order_status($pdo, $orderId, 'delivered');
        }
        header("Location: /agent/index.php?status=delivered" . $storeParam);
        exit;
    }
    
    if ($action === 'claim_payout') {
        $stmtBal = $pdo->prepare("SELECT total_earned, paid_out FROM agents WHERE id = ?");
        $stmtBal->execute([$agentId]);
        $r = $stmtBal->fetch();
        $avail = max(0, (float)($r['total_earned'] ?? 0) - (float)($r['paid_out'] ?? 0));
        
        $stmtPending = $pdo->prepare("SELECT SUM(amount) FROM agent_claims WHERE agent_id = ? AND status = 'pending'");
        $stmtPending->execute([$agentId]);
        $pendingAmount = (float)($stmtPending->fetchColumn() ?: 0);
        
        $claimable = max(0, $avail - $pendingAmount);
        if ($claimable > 0) {
            $pdo->prepare("INSERT INTO agent_claims (tenant_id, agent_id, amount, status) VALUES (?, ?, ?, 'pending')")
                ->execute([$tenantId, $agentId, $claimable]);
        }
        header("Location: /agent/index.php" . ($storeParam ? '?' . ltrim($storeParam, '&') : ''));
        exit;
    }
}

// Fetch refreshed agent details
$stmtAg = $pdo->prepare("SELECT * FROM agents WHERE id = ?");
$stmtAg->execute([$agentId]);
$agentRow = $stmtAg->fetch();

$totalEarned = (float)($agentRow['total_earned'] ?? 0);
$paidOut = (float)($agentRow['paid_out'] ?? 0);

// Fetch pending claims sum
$stmtPend = $pdo->prepare("SELECT SUM(amount) FROM agent_claims WHERE agent_id = ? AND status = 'pending'");
$stmtPend->execute([$agentId]);
$pendingClaim = (float)($stmtPend->fetchColumn() ?: 0);

$availableToClaim = max(0, $totalEarned - $paidOut - $pendingClaim);

// Fetch claim history (last 10)
$stmtClaims = $pdo->prepare("SELECT * FROM agent_claims WHERE agent_id = ? ORDER BY id DESC LIMIT 10");
$stmtClaims->execute([$agentId]);
$claimsList = $stmtClaims->fetchAll();

// Counts for tabs & badges
$stmtCountNew = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE assigned_agent_id = ? AND order_status IN ('ready', 'accepted')");
$stmtCountNew->execute([$agentId]);
$countNew = (int)$stmtCountNew->fetchColumn();

$stmtCountActive = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE assigned_agent_id = ? AND order_status = 'out_for_delivery'");
$stmtCountActive->execute([$agentId]);
$countActive = (int)$stmtCountActive->fetchColumn();

$stmtCountDelivered = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE assigned_agent_id = ? AND order_status = 'delivered'");
$stmtCountDelivered->execute([$agentId]);
$countDelivered = (int)$stmtCountDelivered->fetchColumn();

// Filter & Date range
$statusFilter = $_GET['status'] ?? 'active';
$from = trim($_GET['from'] ?? '');
$to = trim($_GET['to'] ?? '');

$sql = "SELECT o.*, t.name AS store_name, t.address AS store_address FROM orders o JOIN tenants t ON o.tenant_id = t.id WHERE o.assigned_agent_id = ?";
$params = [$agentId];

if ($statusFilter === 'new') {
    $sql .= " AND order_status IN ('ready', 'accepted')";
} elseif ($statusFilter === 'active') {
    $sql .= " AND order_status = 'out_for_delivery'";
} elseif ($statusFilter === 'delivered') {
    $sql .= " AND order_status = 'delivered'";
}

if ($from) {
    $sql .= " AND DATE(created_at) >= ?";
    $params[] = $from;
}
if ($to) {
    $sql .= " AND DATE(created_at) <= ?";
    $params[] = $to;
}
$sql .= " ORDER BY id DESC LIMIT 100";

$stmtOrders = $pdo->prepare($sql);
$stmtOrders->execute($params);
$orders = $stmtOrders->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>My Orders — <?= htmlspecialchars($tenant['name'] ?? 'Galamaal') ?> Rider</title>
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
<style>
.pwa-app-banner {
  position: fixed;
  bottom: 58px;
  left: 10px;
  right: 10px;
  z-index: 999;
  background: #ffffff;
  border: 1px solid #E5E7EB;
  border-radius: 14px;
  box-shadow: 0 8px 24px rgba(0,0,0,0.16);
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 10px 14px;
  gap: 10px;
  animation: slideUpBanner 0.25s ease-out;
}
@media (min-width: 861px) {
  .pwa-app-banner {
    bottom: 20px;
    left: auto;
    right: 20px;
    width: 360px;
  }
}
@keyframes slideUpBanner {
  from { transform: translateY(100%); }
  to { transform: translateY(0); }
}
.pab-left {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
  flex: 1;
}
.pab-logo {
  width: 42px;
  height: 42px;
  border-radius: 10px;
  object-fit: cover;
  flex: none;
  box-shadow: 0 2px 6px rgba(0,0,0,0.12);
  border: 1px solid #f0f0f0;
}
.pab-text {
  min-width: 0;
  display: flex;
  flex-direction: column;
}
.pab-title {
  font-weight: 700;
  font-size: 0.84rem;
  color: #111827;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  line-height: 1.2;
}
.pab-subtitle {
  font-size: 0.70rem;
  color: #4b5563;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  line-height: 1.2;
  margin-top: 2px;
}
.pab-actions {
  display: flex;
  align-items: center;
  gap: 8px;
  flex: none;
}
.pab-btn {
  background: #0C9C2E;
  color: #ffffff;
  border: none;
  border-radius: 999px;
  padding: 7px 15px;
  font-weight: 700;
  font-size: 0.80rem;
  cursor: pointer;
  box-shadow: 0 2px 8px rgba(12, 156, 46, 0.35);
  transition: transform 0.15s, background 0.15s;
}
.pab-btn:active {
  transform: scale(0.96);
}
.pab-close {
  background: none;
  border: none;
  color: #9CA3AF;
  font-size: 1.15rem;
  cursor: pointer;
  padding: 4px;
  line-height: 1;
  display: flex;
  align-items: center;
  justify-content: center;
}
</style>
</head>
<body>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="brand">🛵 <?= htmlspecialchars($tenant['name'] ?? 'Galamaal') ?></div>
    <div style="font-size:0.75rem;color:#86efac;margin-bottom:12px;padding:0 4px;">Rider: <?= htmlspecialchars($agent['name']) ?></div>
    <a href="/agent/index.php?store=<?= urlencode($tenant['subdomain'] ?? '') ?>" class="active">📋 My Orders <span class="nav-badge" id="sidebarAgentBadge" style="<?= ($countNew + $countActive > 0) ? '' : 'display:none;' ?>"><?= $countNew + $countActive ?></span></a>
    <a href="/agent/report.php?store=<?= urlencode($tenant['subdomain'] ?? '') ?>" class="">📊 My Report</a>
    <a href="javascript:void(0)" id="pwaSidebarInstallBtn" style="display:none;color:#86efac;font-weight:600;">📲 Install Rider App</a>
    <div class="logout"><a href="/agent/logout.php?store=<?= urlencode($tenant['subdomain'] ?? '') ?>">↩ Log out</a></div>
  </aside>

  <div class="main">
    <div class="topbar">
      <button class="menu-toggle" onclick="document.getElementById('sidebar').classList.toggle('open')">☰</button>
      <h2 style="font-size:1.05rem;">My Orders</h2>
      <div style="display:flex;align-items:center;gap:10px;">
        <button type="button" id="pwaHeaderInstallBtn" style="display:none;align-items:center;gap:4px;padding:4px 10px;font-size:0.75rem;border-radius:20px;background:#e8f5e9;border:1px solid #a5d6a7;color:#1b5e20;font-weight:600;cursor:pointer;">📲 Install App</button>
        <button class="sound-toggle" id="soundToggle" title="Toggle new-assignment sound alerts">🔔</button>
        <span class="muted"><?= htmlspecialchars($agentRow['name'] ?? $agent['name']) ?> · <?= htmlspecialchars($tenant['name'] ?? '') ?></span>
      </div>
    </div>

    <div class="content">

      <!-- Availability Card -->
      <div class="card" id="availabilityCard" style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
        <div>
          <strong><?= !empty($agentRow['is_available']) ? '🟢' : '⚪' ?> My availability</strong><br>
          <span class="muted" id="availabilityStatus">
            <?= !empty($agentRow['is_available']) ? "Available — you'll show up in the admin's assign-order list." : "Unavailable — you won't be assigned new orders." ?>
          </span>
        </div>
        <label style="display:flex;align-items:center;gap:8px;font-weight:600;">
          <input type="checkbox" id="availabilityToggle" style="width:auto;" <?= !empty($agentRow['is_available']) ? 'checked' : '' ?>>
          Available for deliveries
        </label>
      </div>

      <!-- Earnings Card -->
      <div class="card" id="earningsCard">
        <h3>💰 My delivery earnings</h3>
        <div class="stats-row" style="display:flex;gap:16px;flex-wrap:wrap;margin:10px 0;">
          <div><span class="muted" style="font-size:.78rem;">Total earned</span><br><strong>₹<?= number_format($totalEarned, 2) ?></strong></div>
          <div><span class="muted" style="font-size:.78rem;">Paid out</span><br><strong>₹<?= number_format($paidOut, 2) ?></strong></div>
          <div><span class="muted" style="font-size:.78rem;">Pending claim</span><br><strong>₹<?= number_format($pendingClaim, 2) ?></strong></div>
          <div><span class="muted" style="font-size:.78rem;">Available to claim</span><br><strong style="color:#3E6650;">₹<?= number_format($availableToClaim, 2) ?></strong></div>
        </div>

        <?php if ($availableToClaim > 0): ?>
          <form method="post" style="margin-top:10px;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="claim_payout">
            <button class="btn btn-primary btn-sm" type="submit">Request Payout Settlement (₹<?= number_format($availableToClaim, 2) ?>)</button>
          </form>
        <?php else: ?>
          <p class="muted">Nothing to claim yet — earnings show up here once you mark an order Delivered.</p>
        <?php endif; ?>

        <?php if (!empty($claimsList)): ?>
          <div class="table-wrap" style="margin-top:14px;">
            <table>
              <thead><tr><th>Requested</th><th>Amount</th><th>Status</th></tr></thead>
              <tbody>
                <?php foreach ($claimsList as $cl): ?>
                  <tr>
                    <td class="muted" style="font-size:.8rem;"><?= date('d M Y, h:i A', strtotime($cl['created_at'])) ?></td>
                    <td>₹<?= number_format($cl['amount'], 2) ?></td>
                    <td>
                      <?php if ($cl['status'] === 'approved' || $cl['status'] === 'paid'): ?>
                        <span class="badge" style="background:#3E6650;">Paid</span>
                      <?php elseif ($cl['status'] === 'rejected'): ?>
                        <span class="badge" style="background:#B5402A;">Rejected</span>
                      <?php else: ?>
                        <span class="badge" style="background:#D97706;">Pending</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <!-- Navigation Tabs -->
      <div class="tabs">
        <a href="?status=new" class="<?= $statusFilter === 'new' ? 'active' : '' ?>">
          New Assignments<?= $countNew > 0 ? ' <span class="tab-badge" id="tabcount-new">' . $countNew . '</span>' : '' ?>
        </a>
        <a href="?status=active" class="<?= $statusFilter === 'active' ? 'active' : '' ?>">
          Out for Delivery<?= $countActive > 0 ? ' <span class="tab-badge" id="tabcount-active">' . $countActive . '</span>' : '' ?>
        </a>
        <a href="?status=delivered" class="<?= $statusFilter === 'delivered' ? 'active' : '' ?>">
          Delivered
        </a>
        <a href="?status=all" class="<?= $statusFilter === 'all' ? 'active' : '' ?>">
          All
        </a>
      </div>

      <!-- Live GPS Tracking Card -->
      <div class="card" id="liveTrackCard" style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
        <div>
          <strong>📍 Live location sharing</strong><br>
          <span class="muted" id="liveTrackStatus">Off — customers on active deliveries can't see your location.</span>
        </div>
        <label style="display:flex;align-items:center;gap:8px;font-weight:600;">
          <input type="checkbox" id="liveTrackToggle" style="width:auto;">Share my location
        </label>
      </div>

      <!-- Date Filter Bar -->
      <form method="get" class="filter-bar">
        <input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter) ?>">
        <div class="fg"><label>From</label><input type="date" name="from" value="<?= htmlspecialchars($from) ?>"></div>
        <div class="fg"><label>To</label><input type="date" name="to" value="<?= htmlspecialchars($to) ?>"></div>
        <button class="btn btn-primary" type="submit">Filter</button>
      </form>

      <!-- Orders Table -->
      <div class="card" style="padding:0;">
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Order</th>
                <th>Customer</th>
                <th>Address</th>
                <th>Total</th>
                <th>Payment</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($orders)): ?>
                <tr><td colspan="7" class="muted" style="text-align:center;padding:30px;">No orders here.</td></tr>
              <?php else: ?>
                <?php foreach ($orders as $o): ?>
                  <tr>
                    <td class="mono">
                      <?= htmlspecialchars($o['order_code']) ?><br>
                      <span class="muted" style="font-size:0.75rem;">🏪 <?= htmlspecialchars($o['store_name'] ?? '') ?></span><br>
                      <span class="muted"><?= date('d M, h:i A', strtotime($o['created_at'])) ?></span>
                    </td>
                    <td>
                      <strong><?= htmlspecialchars($o['customer_name'] ?? 'Customer') ?></strong><br>
                      <span class="muted"><?= htmlspecialchars($o['customer_phone'] ?? '') ?></span>
                      <?php if (!empty($o['customer_phone'])): ?>
                        <div style="display:flex;gap:6px;margin-top:4px;">
                          <a href="tel:<?= preg_replace('/[^0-9+]/', '', $o['customer_phone']) ?>" class="btn btn-ghost btn-sm" style="padding:2px 6px;font-size:0.75rem;">📞 Call</a>
                          <a href="https://wa.me/<?= preg_replace('/[^0-9]/', '', $o['customer_phone']) ?>" target="_blank" class="btn btn-ghost btn-sm" style="padding:2px 6px;font-size:0.75rem;color:#25D366;">💬 WhatsApp</a>
                        </div>
                      <?php endif; ?>
                    </td>
                    <td>
                      <?= nl2br(htmlspecialchars($o['delivery_address'] ?? $o['customer_address'] ?? '')) ?>
                      <?php if (!empty($o['area_name']) || !empty($o['delivery_area'])): ?>
                        <br><span class="muted">📍 <?= htmlspecialchars($o['area_name'] ?? $o['delivery_area']) ?></span>
                      <?php endif; ?>
                      <?php if (!empty($o['customer_lat']) && !empty($o['customer_lng'])): ?>
                        <br><a href="https://www.google.com/maps?q=<?= htmlspecialchars($o['customer_lat']) ?>,<?= htmlspecialchars($o['customer_lng']) ?>" target="_blank" style="color:var(--primary);font-size:0.8rem;text-decoration:underline;">📍 Open map</a>
                      <?php endif; ?>
                    </td>
                    <td class="mono">₹<?= number_format($o['total_amount'], 2) ?></td>
                    <td>
                      <?= ucfirst($o['payment_method'] ?? 'cash') ?> — 
                      <?php if (($o['payment_status'] ?? 'pending') === 'paid'): ?>
                        <span class="badge" style="background:#3E6650;font-size:0.75rem;">Paid</span>
                      <?php else: ?>
                        <span class="badge" style="background:#D97706;font-size:0.75rem;">Unpaid</span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <?php
                        $st = $o['order_status'];
                        $bg = '#6B7280';
                        $lbl = ucfirst($st);
                        if ($st === 'delivered') { $bg = '#3E6650'; $lbl = 'Delivered'; }
                        elseif ($st === 'out_for_delivery') { $bg = '#2563EB'; $lbl = 'Out for Delivery'; }
                        elseif ($st === 'ready' || $st === 'accepted') { $bg = '#D97706'; $lbl = 'Ready / Assigned'; }
                      ?>
                      <span class="badge" style="background:<?= $bg ?>;"><?= $lbl ?></span>
                    </td>
                    <td class="actions">
                      <a class="btn btn-ghost btn-sm" href="/order.php?code=<?= urlencode($o['order_code']) ?>" target="_blank">View bill</a>
                      
                      <?php if ($o['order_status'] === 'ready' || $o['order_status'] === 'accepted'): ?>
                        <a class="btn btn-primary btn-sm" href="/agent/order_action.php?id=<?= $o['id'] ?>&action=out_for_delivery&status=<?= urlencode($statusFilter) ?><?= $storeParam ?>">Start delivery</a>
                      <?php elseif ($o['order_status'] === 'out_for_delivery'): ?>
                        <a class="btn btn-primary btn-sm" href="/agent/order_action.php?id=<?= $o['id'] ?>&action=delivered&payment=cash&status=<?= urlencode($statusFilter) ?><?= $storeParam ?>" onclick="return confirm('Confirm cash delivery of order #<?= htmlspecialchars($o['order_code']) ?>?');">Delivered — got Cash</a>
                        <a class="btn btn-ghost btn-sm" href="/agent/order_action.php?id=<?= $o['id'] ?>&action=delivered&payment=online&status=<?= urlencode($statusFilter) ?><?= $storeParam ?>" onclick="return confirm('Confirm online paid delivery of order #<?= htmlspecialchars($o['order_code']) ?>?');">Delivered — paid Online</a>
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

<!-- Mobile Sticky Bottom Navigation -->
<nav class="bottom-nav">
  <a href="/agent/index.php<?= !empty($tenant['subdomain']) ? '?store=' . urlencode($tenant['subdomain']) : '' ?>" class="active">
    <span style="position:relative;">📋<span class="nav-badge" id="bottomNavAgentBadge" style="<?= ($countNew + $countActive > 0) ? '' : 'display:none;' ?>;position:absolute;top:-6px;right:-10px;"><?= $countNew + $countActive ?></span></span>
    My Orders
  </a>
  <a href="/agent/report.php<?= !empty($tenant['subdomain']) ? '?store=' . urlencode($tenant['subdomain']) : '' ?>" class="">
    <span>📊</span>Report
  </a>
</nav>

<!-- Modern PWA App Banner for Rider Portal -->
<div id="pwaInstallBanner" class="pwa-app-banner" style="display:none;">
  <div class="pab-left">
    <img src="/icon.php?size=192&role=rider<?= !empty($tenant['subdomain']) ? '&store=' . urlencode($tenant['subdomain']) : '' ?>" alt="" class="pab-logo">
    <div class="pab-text">
      <div class="pab-title"><?= htmlspecialchars($tenant['name'] ?? 'Galamaal') ?> Rider App</div>
      <div class="pab-subtitle">Instant order dispatch & live GPS</div>
    </div>
  </div>
  <div class="pab-actions">
    <button type="button" id="pwaInstallBtn" class="pab-btn">Install App</button>
    <button type="button" id="pwaCloseBanner" class="pab-close" aria-label="Close">✕</button>
  </div>
</div>

<script>
  window.NOTIFY_CONFIG = {
    mode: 'agent',
    countsUrl: "/agent/order_counts.php",
    soundUrl: "/assets/sounds/new_assignment.wav",
    initialNew: <?= $countNew ?>
  };
</script>
<script src="/admin/assets/admin.js?v=3"></script>

<!-- Rider PWA Installation Handler -->
<script>
(function(){
  var banner = document.getElementById('pwaInstallBanner');
  var installBtn = document.getElementById('pwaInstallBtn');
  var headerBtn = document.getElementById('pwaHeaderInstallBtn');
  var sidebarBtn = document.getElementById('pwaSidebarInstallBtn');
  var closeBtn = document.getElementById('pwaCloseBanner');

  var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone;
  if (standalone) return;

  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/agent/sw.js').catch(function(){});
  }

  var deferredPrompt = null;
  var isDismissed = sessionStorage.getItem('rider_pwa_banner_dismissed') === '1';

  function showBanner(){
    if (!isDismissed && !standalone && banner) {
      banner.style.display = 'flex';
    }
  }

  function triggerInstallPrompt(){
    if (deferredPrompt) {
      deferredPrompt.prompt();
      deferredPrompt.userChoice.then(function(choice){
        if (choice.outcome === 'accepted') {
          if (banner) banner.style.display = 'none';
          if (headerBtn) headerBtn.style.display = 'none';
          if (sidebarBtn) sidebarBtn.style.display = 'none';
        }
        deferredPrompt = null;
      });
    } else if (/iphone|ipad|ipod/i.test(navigator.userAgent)) {
      alert('To install the Rider App on iPhone/iPad:\n1. Tap the Share button at the bottom of Safari\n2. Scroll down and tap "Add to Home Screen".');
    } else {
      alert('To install the Rider App on your device:\nOpen your browser menu (⋮) and tap "Install app" or "Add to Home screen".');
    }
  }

  window.addEventListener('beforeinstallprompt', function(e){
    e.preventDefault();
    deferredPrompt = e;
    showBanner();
    if (headerBtn) headerBtn.style.display = 'inline-flex';
    if (sidebarBtn) sidebarBtn.style.display = 'block';
  });

  window.addEventListener('appinstalled', function(){
    if (banner) banner.style.display = 'none';
    if (headerBtn) headerBtn.style.display = 'none';
    if (sidebarBtn) sidebarBtn.style.display = 'none';
    deferredPrompt = null;
  });

  if (/android|iphone|ipad|ipod/i.test(navigator.userAgent)) {
    if (headerBtn) headerBtn.style.display = 'inline-flex';
    if (sidebarBtn) sidebarBtn.style.display = 'block';
    setTimeout(showBanner, 1500);
  }

  if (installBtn) installBtn.addEventListener('click', triggerInstallPrompt);
  if (headerBtn) headerBtn.addEventListener('click', triggerInstallPrompt);
  if (sidebarBtn) sidebarBtn.addEventListener('click', triggerInstallPrompt);

  if (closeBtn) {
    closeBtn.addEventListener('click', function(){
      if (banner) banner.style.display = 'none';
      sessionStorage.setItem('rider_pwa_banner_dismissed', '1');
      isDismissed = true;
    });
  }
})();
</script>

<!-- Availability AJAX Script -->
<script>
(function(){
  const toggle = document.getElementById('availabilityToggle');
  const statusEl = document.getElementById('availabilityStatus');
  if(!toggle) return;
  toggle.addEventListener('change', function(){
    const available = toggle.checked;
    toggle.disabled = true;
    fetch('/agent/availability_action.php', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ available })
    }).then(res => res.json()).then(data => {
      if(data && data.ok){
        statusEl.textContent = data.available
          ? "Available — you'll show up in the admin's assign-order list."
          : "Unavailable — you won't be assigned new orders.";
      } else {
        toggle.checked = !available;
      }
    }).catch(() => { toggle.checked = !available; })
      .finally(() => { toggle.disabled = false; });
  });
})();
</script>

<!-- Live Location Sharing Geolocation Script -->
<script>
(function(){
  const toggle = document.getElementById('liveTrackToggle');
  const statusEl = document.getElementById('liveTrackStatus');
  if(!toggle) return;
  let watchId = null;

  function sendLocation(lat, lng){
    fetch('/agent/location_update.php', {
      method: 'POST', headers: {'Content-Type':'application/json'},
      body: JSON.stringify({ lat, lng })
    }).catch(() => {});
  }

  function start(){
    if(!('geolocation' in navigator)){
      statusEl.textContent = 'Your browser/device does not support location sharing.';
      toggle.checked = false;
      return;
    }
    watchId = navigator.geolocation.watchPosition(
      pos => { sendLocation(pos.coords.latitude, pos.coords.longitude); statusEl.textContent = 'On — sharing your live location for active deliveries.'; },
      err => { statusEl.textContent = 'Could not get your location: ' + err.message; toggle.checked = false; },
      { enableHighAccuracy: true, maximumAge: 5000, timeout: 15000 }
    );
    sessionStorage.setItem('liveTrackOn', '1');
  }
  function stop(){
    if(watchId !== null){ navigator.geolocation.clearWatch(watchId); watchId = null; }
    statusEl.textContent = 'Off — customers on active deliveries can\'t see your location.';
    sessionStorage.removeItem('liveTrackOn');
  }

  toggle.addEventListener('change', function(){ if(toggle.checked) start(); else stop(); });
  if(sessionStorage.getItem('liveTrackOn') === '1'){ toggle.checked = true; start(); }
})();
</script>
<script>if('serviceWorker' in navigator){navigator.serviceWorker.register('/agent/sw.js');}</script>
</body>
</html>
