<?php
/**
 * Aapnastore - All Bills Tax & Accounting Report (Print / PDF Export)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_login(['admin', 'manager', 'cashier']);
$pdo = get_db();
$tenantId = (int)$user['tenant_id'];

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

// Aggregate stats
$stmtAgg = $pdo->prepare("SELECT COUNT(*) as cnt, 
                                 COALESCE(SUM(subtotal), 0) as subtotal_sum, 
                                 COALESCE(SUM(delivery_charge), 0) as delivery_sum, 
                                 COALESCE(SUM(discount), 0) as discount_sum, 
                                 COALESCE(SUM(total_amount), 0) as total_val 
                          FROM orders o WHERE $whereClause");
$stmtAgg->execute($params);
$agg = $stmtAgg->fetch();
$billsFound = (int)($agg['cnt'] ?? 0);
$totalSubtotal = (float)($agg['subtotal_sum'] ?? 0);
$totalDelivery = (float)($agg['delivery_sum'] ?? 0);
$totalDiscount = (float)($agg['discount_sum'] ?? 0);
$totalValue = (float)($agg['total_val'] ?? 0);

// Fetch matching orders
$stmtBills = $pdo->prepare("SELECT o.*, a.name as rider_name 
    FROM orders o 
    LEFT JOIN agents a ON o.assigned_agent_id = a.id 
    WHERE $whereClause 
    ORDER BY o.id DESC");
$stmtBills->execute($params);
$bills = $stmtBills->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Bills_Report_<?= date('Y-m-d') ?> — <?= htmlspecialchars($tenant['name']) ?></title>
<style>
  body {
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
    color: #1a1a1a;
    background: #fff;
    margin: 20px;
    font-size: 12px;
  }
  .header {
    border-bottom: 2px solid #2B2118;
    padding-bottom: 12px;
    margin-bottom: 16px;
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
  }
  .header h1 { margin: 0 0 4px 0; font-size: 20px; color: #2B2118; }
  .header .meta { font-size: 11px; color: #555; }
  .kpi-row {
    display: flex;
    gap: 16px;
    margin-bottom: 16px;
    background: #fdfaf6;
    border: 1px solid #eadfc9;
    padding: 12px;
    border-radius: 6px;
  }
  .kpi { flex: 1; }
  .kpi .num { font-size: 16px; font-weight: bold; color: #4A141C; }
  .kpi .label { font-size: 11px; color: #777; text-transform: uppercase; margin-top: 2px; }
  table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 10px;
  }
  th {
    background: #f3efe6;
    text-align: left;
    padding: 8px 6px;
    font-size: 11px;
    border-bottom: 1px solid #ccc;
  }
  td {
    padding: 7px 6px;
    border-bottom: 1px solid #eee;
    font-size: 11.5px;
    vertical-align: top;
  }
  .mono { font-family: 'JetBrains Mono', Courier, monospace; font-size: 11px; }
  .text-right { text-align: right; }
  .no-print { margin-bottom: 16px; display: flex; gap: 8px; }
  .no-print button {
    padding: 8px 16px;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
    background: #4A141C;
    color: #fff;
    border: none;
    border-radius: 4px;
  }
  @media print {
    body { margin: 0; }
    .no-print { display: none !important; }
  }
</style>
</head>
<body onload="window.print()">
  <div class="no-print">
    <button onclick="window.print()">🖨️ Print / Save as PDF</button>
    <button onclick="window.close()" style="background:#6c757d;">✕ Close</button>
  </div>

  <div class="header">
    <div>
      <h1><?= htmlspecialchars($tenant['name']) ?> — Invoices &amp; Tax Report</h1>
      <div class="meta">
        Generated: <?= date('d M Y, h:i A') ?> · By: <?= htmlspecialchars($user['username']) ?> (<?= htmlspecialchars($user['role']) ?>)<br>
        <?php if (!empty($tenant['gst_number'])): ?>GSTIN: <?= htmlspecialchars($tenant['gst_number']) ?> · <?php endif; ?>
        Store Phone: <?= htmlspecialchars($tenant['phone'] ?? '') ?>
      </div>
    </div>
    <div style="text-align:right;">
      <div style="font-weight:bold;font-size:13px;">FILTER SCOPE:</div>
      <div class="meta">
        <?= $from ? "From: $from" : "From: All-time" ?> · <?= $to ? "To: $to" : "To: Today" ?><br>
        <?= $paymentStatus ? "Payment: " . ucfirst($paymentStatus) : "Payment: All" ?> · 
        <?= $orderType ? "Type: " . ucfirst($orderType) : "Type: All" ?>
      </div>
    </div>
  </div>

  <div class="kpi-row">
    <div class="kpi">
      <div class="num"><?= $billsFound ?></div>
      <div class="label">Invoices Found</div>
    </div>
    <div class="kpi">
      <div class="num">₹<?= number_format($totalSubtotal, 2) ?></div>
      <div class="label">Gross Subtotal</div>
    </div>
    <div class="kpi">
      <div class="num">₹<?= number_format($totalDelivery, 2) ?></div>
      <div class="label">Delivery Charges</div>
    </div>
    <div class="kpi">
      <div class="num">₹<?= number_format($totalDiscount, 2) ?></div>
      <div class="label">Total Discounts</div>
    </div>
    <div class="kpi">
      <div class="num">₹<?= number_format($totalValue, 2) ?></div>
      <div class="label">Net Total Revenue</div>
    </div>
  </div>

  <table>
    <thead>
      <tr>
        <th style="width:13%;">Bill No</th>
        <th style="width:13%;">Order Code</th>
        <th style="width:14%;">Date</th>
        <th style="width:20%;">Customer</th>
        <th style="width:10%;">Mode</th>
        <th style="width:12%;">Payment</th>
        <th style="width:8%;text-align:right;">Subtotal</th>
        <th style="width:10%;text-align:right;">Total</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($bills)): ?>
        <tr><td colspan="8" style="text-align:center;padding:20px;color:#888;">No bills matched the selected filter.</td></tr>
      <?php else: ?>
        <?php foreach ($bills as $b): ?>
          <tr>
            <td class="mono"><strong><?= htmlspecialchars($b['bill_number'] ?: '—') ?></strong></td>
            <td class="mono"><?= htmlspecialchars($b['order_code']) ?></td>
            <td><?= date('d M Y, h:i A', strtotime($b['created_at'])) ?></td>
            <td>
              <?= htmlspecialchars($b['customer_name']) ?><br>
              <span style="font-size:10px;color:#666;"><?= htmlspecialchars($b['customer_phone']) ?></span>
            </td>
            <td>
              <?php
                $ft = $b['fulfillment_type'] ?? 'delivery';
                echo $ft === 'pickup' ? 'Pickup' : ($ft === 'ship' ? 'Courier' : 'Delivery');
              ?>
            </td>
            <td>
              <?= ucfirst($b['payment_method']) ?><br>
              <span style="font-size:10px;font-weight:600;color:<?= $b['payment_status'] === 'paid' ? '#1b5e20' : '#b71c1c' ?>;">
                <?= ucfirst($b['payment_status']) ?>
              </span>
            </td>
            <td class="mono text-right">₹<?= number_format((float)$b['subtotal'], 2) ?></td>
            <td class="mono text-right"><strong>₹<?= number_format((float)$b['total_amount'], 2) ?></strong></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <div style="margin-top:20px;border-top:1px dashed #aaa;padding-top:10px;font-size:10px;color:#777;text-align:center;">
    Aapnastore Cloud Invoicing Platform · Verified Merchant System
  </div>
</body>
</html>
