<?php
/**
 * Aapnastore Vendor Admin - Commission & Payouts Ledger
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_login(['admin', 'manager']);
$pdo = get_db();
$tenantId = (int)$user['tenant_id'];

$stmtT = $pdo->prepare("SELECT * FROM tenants WHERE id = ?");
$stmtT->execute([$tenantId]);
$tenant = $stmtT->fetch();
$sParam = !empty($tenant['subdomain']) ? '?store=' . urlencode($tenant['subdomain']) : '';

$stmtActiveCount = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE tenant_id = ? AND order_status IN ('new', 'accepted', 'ready', 'out_for_delivery')");
$stmtActiveCount->execute([$tenantId]);
$countActiveOrders = (int)$stmtActiveCount->fetchColumn();

$stmtClaimsCount = $pdo->prepare("SELECT COUNT(*) FROM agent_claims WHERE tenant_id = ? AND status = 'pending'");
$stmtClaimsCount->execute([$tenantId]);
$countPendingClaims = (int)$stmtClaimsCount->fetchColumn();

$commPct = (float)($tenant['commission_percent'] ?? PLATFORM_COMMISSION_PERCENT);
$commDue = (float)($tenant['commission_balance'] ?? 0);
$commLimit = (float)($tenant['commission_limit'] ?? DEFAULT_COMMISSION_LIMIT);
$isPaused = !empty($tenant['commission_paused']) || (!empty($tenant['auto_pause_on_limit']) && $commLimit > 0 && $commDue >= $commLimit);

$stmtSales = $pdo->prepare("SELECT COALESCE(SUM(subtotal - discount), 0) FROM orders WHERE tenant_id = ? AND order_status = 'delivered'");
$stmtSales->execute([$tenantId]);
$totalSales = (float)($stmtSales->fetchColumn() ?: 0);

$stmtDebit = $pdo->prepare("SELECT COALESCE(SUM(commission_amount), 0) FROM commission_ledger WHERE tenant_id = ? AND type = 'debit'");
$stmtDebit->execute([$tenantId]);
$totalComm = (float)($stmtDebit->fetchColumn() ?: 0);

$stmtRev = $pdo->prepare("SELECT COALESCE(SUM(ABS(commission_amount)), 0) FROM commission_ledger WHERE tenant_id = ? AND type = 'reversal'");
$stmtRev->execute([$tenantId]);
$totalRev = (float)($stmtRev->fetchColumn() ?: 0);

$stmtPayout = $pdo->prepare("SELECT COALESCE(SUM(vendor_payout), 0) FROM orders WHERE tenant_id = ? AND order_status = 'delivered'");
$stmtPayout->execute([$tenantId]);
$totalNetPayout = (float)($stmtPayout->fetchColumn() ?: 0);

$stmtSettle = $pdo->prepare("SELECT COALESCE(SUM(ABS(commission_amount)), 0) FROM commission_ledger WHERE tenant_id = ? AND type = 'settlement'");
$stmtSettle->execute([$tenantId]);
$totalSettled = (float)($stmtSettle->fetchColumn() ?: 0);

$stmtLedger = $pdo->prepare("SELECT * FROM commission_ledger WHERE tenant_id = ? ORDER BY id DESC LIMIT 150");
$stmtLedger->execute([$tenantId]);
$ledger = $stmtLedger->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Commission &amp; Payouts — <?= htmlspecialchars($tenant['name'] ?? 'Aapnastore') ?></title>
  <link rel="stylesheet" href="/admin/assets/admin.css">
</head>
<body>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="brand">🏪 <?= htmlspecialchars($tenant['name'] ?? 'Aapnastore') ?></div>
    <a href="/admin/dashboard.php<?= $sParam ?>">📊 Dashboard</a>
    <a href="/admin/orders.php<?= $sParam ?>">📋 Orders <span class="nav-badge" id="sidebarOrdersBadge" style="<?= $countActiveOrders > 0 ? 'display:inline-flex;' : 'display:none;' ?>"><?= $countActiveOrders ?></span></a>
    <a href="/admin/bills.php<?= $sParam ?>">🧾 All Bills</a>
    <a href="/admin/menu.php<?= $sParam ?>">🛍️ Products</a>
    <a href="/admin/groups.php<?= $sParam ?>">🗂️ Category Groups</a>
    <a href="/admin/sections.php<?= $sParam ?>">✨ Home Sections</a>
    <a href="/admin/footer_links.php<?= $sParam ?>">🔗 Footer Links</a>
    <a href="/admin/agents.php<?= $sParam ?>">🛵 Delivery Agents</a>
    <a href="/admin/agent_claims.php<?= $sParam ?>">💰 Agent Payouts <span class="nav-badge" id="sidebarClaimsBadge" style="<?= $countPendingClaims > 0 ? 'display:inline-flex;' : 'display:none;' ?>"><?= $countPendingClaims ?></span></a>
    <a href="/admin/commission.php<?= $sParam ?>" class="active">💸 Commission</a>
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
      <h2>💸 Commission &amp; Payouts</h2>
      <div style="display:flex;align-items:center;gap:10px;">
        <a href="/?store_id=<?= $tenantId ?>" target="_blank" rel="noopener" class="view-site-link">🛍️<span> View on Aapnastore ↗</span></a>
        <span class="muted">Rate: <strong><?= number_format($commPct, 1) ?>%</strong> per delivered order</span>
      </div>
    </div>

    <div class="content">
      <?php if ($isPaused): ?>
        <div style="background:#fef2f2;border:1px solid #ef4444;color:#991b1b;padding:12px 16px;border-radius:10px;margin-bottom:16px;font-weight:600;">
          ⚠️ Your store ordering is auto-paused because your unpaid commission balance (₹<?= number_format($commDue, 2) ?>) reached the credit limit (₹<?= number_format($commLimit, 2) ?>). Contact Aapnastore SuperAdmin to settle dues and resume orders.
        </div>
      <?php endif; ?>

      <div class="stat-grid">
        <div class="stat-card"><div class="num">₹<?= number_format($totalSales, 2) ?></div><div class="label">Delivered Net Sales</div></div>
        <div class="stat-card"><div class="num" style="color:#0C9C2E;">₹<?= number_format($totalNetPayout, 2) ?></div><div class="label">Net Vendor Payout</div></div>
        <div class="stat-card"><div class="num">₹<?= number_format(max(0, $totalComm - $totalRev), 2) ?></div><div class="label">Net Commission (<?= number_format($commPct, 1) ?>%)</div></div>
        <div class="stat-card">
          <div class="num" style="color:<?= $commDue > 0 ? '#dc2626' : '#16a34a' ?>;">₹<?= number_format($commDue, 2) ?></div>
          <div class="label">Unpaid Due / Limit ₹<?= number_format($commLimit) ?></div>
        </div>
      </div>

      <div class="card">
        <h3>Commission &amp; Settlement Ledger (Total Settled: ₹<?= number_format($totalSettled, 2) ?>)</h3>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Date</th>
                <th>Type</th>
                <th>Order</th>
                <th>Order Subtotal</th>
                <th>Rate</th>
                <th>Commission</th>
                <th>Vendor Net</th>
                <th>Note</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($ledger)): ?>
                <tr><td colspan="8" class="muted" style="text-align:center;padding:24px;">No commission entries yet. Commission is debited when orders are delivered.</td></tr>
              <?php else: ?>
                <?php foreach ($ledger as $row): ?>
                  <?php
                    $t = $row['type'];
                    $badgeBg = $t === 'debit' ? '#dc2626' : ($t === 'settlement' ? '#0C9C2E' : '#2563eb');
                  ?>
                  <tr>
                    <td><?= htmlspecialchars(date('d M Y, h:i A', strtotime($row['created_at']))) ?></td>
                    <td><span class="badge" style="background:<?= $badgeBg ?>;"><?= htmlspecialchars(strtoupper($t)) ?></span></td>
                    <td class="mono">
                      <?php if (!empty($row['order_code'])): ?>
                        <a href="/admin/bill.php?code=<?= urlencode($row['order_code']) ?>" target="_blank" style="color:var(--maroon);font-weight:600;">#<?= htmlspecialchars($row['order_code']) ?></a>
                      <?php else: ?>
                        —
                      <?php endif; ?>
                    </td>
                    <td class="mono">₹<?= number_format((float)$row['order_subtotal'], 2) ?></td>
                    <td><?= $row['commission_percent'] > 0 ? number_format((float)$row['commission_percent'], 1) . '%' : '—' ?></td>
                    <td class="mono" style="font-weight:700;color:<?= $row['commission_amount'] < 0 ? '#16a34a' : '#dc2626' ?>;">
                      <?= $row['commission_amount'] < 0 ? '−₹' . number_format(abs($row['commission_amount']), 2) : '₹' . number_format($row['commission_amount'], 2) ?>
                    </td>
                    <td class="mono"><?= $row['vendor_payout'] > 0 ? '₹' . number_format((float)$row['vendor_payout'], 2) : '—' ?></td>
                    <td class="muted"><?= htmlspecialchars($row['note']) ?></td>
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
