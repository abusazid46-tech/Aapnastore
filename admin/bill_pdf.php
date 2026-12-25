<?php
/**
 * Aapnastore - Thermal / Tax Invoice PDF View (Print dialog auto-open)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

$user = require_login(['admin', 'manager', 'cashier']);
$pdo = get_db();
$tenantId = (int)$user['tenant_id'];

$code = trim($_GET['code'] ?? '');
if (!$code) {
    die("Order code missing");
}

$stmt = $pdo->prepare("SELECT * FROM orders WHERE order_code = ? AND tenant_id = ?");
$stmt->execute([$code, $tenantId]);
$order = $stmt->fetch();
if (!$order) {
    die("Order not found");
}

$stmtItems = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?");
$stmtItems->execute([$order['id']]);
$items = $stmtItems->fetchAll();

$stmtT = $pdo->prepare("SELECT * FROM tenants WHERE id = ?");
$stmtT->execute([$tenantId]);
$tenant = $stmtT->fetch();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Bill_<?= htmlspecialchars($order['order_code']) ?></title>
<style>
  body {
    font-family: 'JetBrains Mono', 'Courier New', Courier, monospace;
    font-size: 13px;
    max-width: 340px;
    margin: 20px auto;
    color: #111;
    background: #fff;
    padding: 12px;
  }
  .center { text-align: center; }
  .right { text-align: right; }
  .divider { border-top: 1px dashed #666; margin: 8px 0; }
  .divider-double { border-top: 2px dashed #111; margin: 10px 0; }
  .row { display: flex; justify-content: space-between; margin: 4px 0; gap: 8px; }
  table.items-table { width: 100%; border-collapse: collapse; margin: 6px 0; }
  table.items-table th { text-align: left; border-bottom: 1px dashed #666; padding: 4px 0; font-size: 11px; }
  table.items-table td { padding: 4px 0; font-size: 12px; vertical-align: top; }
  @media print {
    body { margin: 0; max-width: 100%; padding: 0; }
    .no-print { display: none !important; }
  }
</style>
</head>
<body onload="window.print()">
  <div class="no-print" style="margin-bottom:12px;display:flex;gap:8px;">
    <button onclick="window.print()" style="padding:6px 12px;cursor:pointer;font-weight:600;">🖨️ Print / Save as PDF</button>
    <button onclick="window.close()" style="padding:6px 12px;cursor:pointer;">✕ Close</button>
  </div>

  <div class="center">
    <h2 style="margin:0;font-size:1.15rem;font-weight:bold;"><?= htmlspecialchars($tenant['name']) ?></h2>
    <?php if (!empty($tenant['address'])): ?>
      <div style="font-size:11px;color:#555;"><?= htmlspecialchars($tenant['address']) ?></div>
    <?php endif; ?>
    <?php if (!empty($tenant['phone'])): ?>
      <div style="font-size:11px;color:#555;">Phone: <?= htmlspecialchars($tenant['phone']) ?></div>
    <?php endif; ?>
    <?php if (!empty($tenant['gst_number'])): ?>
      <div style="font-size:11px;font-weight:bold;margin-top:2px;">GSTIN: <?= htmlspecialchars($tenant['gst_number']) ?></div>
    <?php endif; ?>
    <div style="margin-top:6px;font-weight:bold;letter-spacing:1px;font-size:12px;">TAX INVOICE / CASH MEMO</div>
  </div>

  <div class="divider"></div>

  <div class="row"><span>Bill No:</span><strong><?= htmlspecialchars($order['bill_number'] ?: 'PENDING') ?></strong></div>
  <div class="row"><span>Order:</span><span style="font-weight:600;"><?= htmlspecialchars($order['order_code']) ?></span></div>
  <div class="row"><span>Date:</span><span><?= date('d M Y, h:i A', strtotime($order['created_at'])) ?></span></div>
  <div class="row">
    <span>Mode:</span>
    <span>
      <?php
        $ft = $order['fulfillment_type'] ?? 'delivery';
        echo $ft === 'pickup' ? 'Store Pickup' : ($ft === 'ship' ? 'Courier Shipping' : 'Local Delivery');
      ?>
    </span>
  </div>

  <div class="divider"></div>

  <div><strong>Customer Details:</strong></div>
  <div><?= htmlspecialchars($order['customer_name']) ?></div>
  <div>Phone: <?= htmlspecialchars($order['customer_phone']) ?></div>
  <?php if (!empty($order['delivery_address'])): ?>
    <div style="font-size:11px;color:#333;">Address: <?= htmlspecialchars($order['delivery_address']) ?></div>
  <?php endif; ?>

  <div class="divider"></div>

  <table class="items-table">
    <thead>
      <tr>
        <th style="width:55%;">Item</th>
        <th style="text-align:center;width:15%;">Qty</th>
        <th style="text-align:right;width:30%;">Amount</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($items as $it): ?>
        <tr>
          <td>
            <?= htmlspecialchars($it['product_name']) ?>
            <div style="font-size:10px;color:#666;">@ ₹<?= number_format((float)$it['unit_price'], 2) ?></div>
          </td>
          <td style="text-align:center;"><?= (int)$it['quantity'] ?></td>
          <td style="text-align:right;">₹<?= number_format((float)$it['total_price'], 2) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <div class="divider"></div>

  <div class="row"><span>Subtotal:</span><span>₹<?= number_format((float)$order['subtotal'], 2) ?></span></div>

  <?php if ((float)$order['discount'] > 0): ?>
    <div class="row" style="color:#2E6E8E;"><span>Discount:</span><span>-₹<?= number_format((float)$order['discount'], 2) ?></span></div>
  <?php endif; ?>

  <?php if ((float)$order['delivery_charge'] > 0): ?>
    <div class="row"><span>Delivery Charge:</span><span>₹<?= number_format((float)$order['delivery_charge'], 2) ?></span></div>
  <?php endif; ?>

  <?php if ((float)$order['cgst'] > 0 || (float)$order['sgst'] > 0): ?>
    <div class="row" style="font-size:11px;color:#555;"><span>CGST:</span><span>₹<?= number_format((float)$order['cgst'], 2) ?></span></div>
    <div class="row" style="font-size:11px;color:#555;"><span>SGST:</span><span>₹<?= number_format((float)$order['sgst'], 2) ?></span></div>
  <?php endif; ?>

  <div class="divider-double"></div>

  <div class="row" style="font-weight:bold;font-size:15px;">
    <span>GRAND TOTAL:</span><span>₹<?= number_format((float)$order['total_amount'], 2) ?></span>
  </div>

  <div class="divider"></div>

  <div class="row">
    <span>Payment:</span>
    <span><?= strtoupper($order['payment_method']) ?> (<?= strtoupper($order['payment_status']) ?>)</span>
  </div>

  <div class="divider"></div>
  <div class="center" style="margin-top:12px;font-size:11px;">
    Thank you for shopping with us!<br>
    Visit again: <?= htmlspecialchars($_SERVER['HTTP_HOST'] ?? 'aapnastore.in') ?>
  </div>
</body>
</html>
