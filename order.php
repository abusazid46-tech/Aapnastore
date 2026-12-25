<?php
/**
 * Aapnastore - Live Order Tracking & Invoice View
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';

$code = trim($_GET['code'] ?? '');
$pdo = get_db();

$order = null;
$items = [];

if ($code !== '') {
    $stmt = $pdo->prepare("SELECT o.*, t.name AS store_name, t.subdomain AS store_subdomain, t.logo_url AS store_logo,
                                  t.phone AS store_phone, t.whatsapp_number, t.upi_id, t.currency_symbol,
                                  t.live_tracking_enabled, t.razorpay_active, t.razorpay_key_id,
                                  a.name AS agent_name, a.phone AS agent_phone, a.current_lat AS agent_lat, a.current_lng AS agent_lng,
                                  da.name AS area_name, c.name AS courier_name, c.tracking_url_template
                           FROM orders o
                           JOIN tenants t ON o.tenant_id = t.id
                           LEFT JOIN agents a ON o.assigned_agent_id = a.id
                           LEFT JOIN delivery_areas da ON o.area_id = da.id
                           LEFT JOIN couriers c ON o.courier_id = c.id
                           WHERE o.order_code = ? LIMIT 1");
    $stmt->execute([$code]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($order) {
        $stmtItems = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?");
        $stmtItems->execute([(int)$order['id']]);
        $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $order ? 'Order ' . htmlspecialchars($order['order_code']) . ' — ' : 'Track Order — ' ?><?= APP_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=Work+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/style.css">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
</head>
<body style="background:#f8fafc;">
<header style="background:#087A2E;color:#fff;padding:12px 16px;">
  <div class="header-inner wrap" style="display:flex;justify-content:space-between;align-items:center;">
    <a href="/" style="text-decoration:none;color:#fff;font-weight:900;font-size:1.25rem;">🛍️ <?= APP_NAME ?></a>
    <div style="display:flex;gap:8px;">
      <?php if ($order): ?>
        <a href="/?store_id=<?= (int)$order['tenant_id'] ?>" class="btn btn-ghost" style="padding:7px 12px;font-size:.82rem;color:#fff;border-color:rgba(255,255,255,0.35);">Visit <?= htmlspecialchars($order['store_name']) ?></a>
      <?php endif; ?>
      <a href="/" class="btn btn-ghost" style="padding:7px 12px;font-size:.82rem;color:#fff;border-color:rgba(255,255,255,0.35);">Marketplace Home</a>
    </div>
  </div>
</header>

<div class="bill-wrap" style="max-width:620px;margin:24px auto;padding:0 16px 60px;">
  <?php if (!$order): ?>
    <div class="bill-card" style="background:#fff;padding:24px;border-radius:16px;border:1px solid #e2e8f0;">
      <h2 style="margin-top:0;">📦 Track Your <?= APP_NAME ?> Order</h2>
      <?php if ($code !== ''): ?>
        <p style="color:#dc2626;font-weight:600;">No order found for code “<?= htmlspecialchars($code) ?>”.</p>
      <?php endif; ?>
      <form method="get" style="display:flex;gap:8px;">
        <input type="text" name="code" value="<?= htmlspecialchars($code) ?>" placeholder="Enter Order Code e.g. AP261210XXXX" required style="flex:1;padding:10px 12px;border:1px solid #cbd5e1;border-radius:8px;">
        <button type="submit" class="btn btn-primary">Track</button>
      </form>
    </div>
  <?php else:
    $upiLink = generate_upi_link($order['upi_id'], $order['store_name'], $order['total_amount'], $order['order_code']);
    $stepOrder = ['new' => 1, 'accepted' => 2, 'ready' => 3, 'out_for_delivery' => 4, 'delivered' => 5];
    $cur = $stepOrder[$order['order_status']] ?? 1;
    $statusBadgeText = [
        'new' => 'Order Placed',
        'accepted' => 'Accepted',
        'ready' => 'Ready to Dispatch',
        'out_for_delivery' => 'Out for Delivery',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled'
    ][$order['order_status']] ?? 'In Progress';
    $storeListingUrl = '/?store_id=' . (int)$order['tenant_id'];
  ?>
  <div class="bill-card" id="billCard">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;flex-wrap:wrap;">
      <div>
        <div style="font-size:.75rem;color:var(--charcoal-soft);"><?= htmlspecialchars($order['store_name']) ?> &bull; ORDER</div>
        <div class="mono" style="font-size:1.3rem;font-weight:700;color:#087A2E;"><?= htmlspecialchars($order['order_code']) ?></div>
        <?php if (!empty($order['bill_number'])): ?>
          <div style="font-size:.78rem;color:#3E6650;font-weight:600;margin-top:2px;">🧾 Tax Invoice: <?= htmlspecialchars($order['bill_number']) ?></div>
        <?php endif; ?>
      </div>
      <div style="text-align:right;">
        <span class="bill-status" id="statusBadge" style="background:<?= $order['order_status'] === 'cancelled' ? '#dc2626' : '#087A2E' ?>;"><?= $statusBadgeText ?></span>
        <?php if (!empty($order['delivery_otp']) && !in_array($order['order_status'], ['delivered', 'cancelled'], true)): ?>
          <div style="margin-top:6px;font-size:.78rem;background:#fef3c7;color:#92400e;padding:3px 8px;border-radius:6px;font-weight:700;">
            🔐 Delivery OTP: <span class="mono"><?= htmlspecialchars($order['delivery_otp']) ?></span>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($order['order_status'] !== 'cancelled'): ?>
      <div class="bill-steps">
        <div class="bill-step <?= $cur >= 1 ? 'done' : '' ?>"><div class="dot"></div>Order Placed</div>
        <div class="bill-step <?= $cur > 2 ? 'done' : ($cur === 2 ? 'current' : '') ?>"><div class="dot"></div>Accepted</div>
        <div class="bill-step <?= $cur > 3 ? 'done' : ($cur === 3 ? 'current' : '') ?>"><div class="dot"></div>Ready</div>
        <div class="bill-step <?= $cur > 4 ? 'done' : ($cur === 4 ? 'current' : '') ?>"><div class="dot"></div>Out for Delivery</div>
        <div class="bill-step <?= $cur === 5 ? 'done' : '' ?>"><div class="dot"></div>Delivered</div>
      </div>
    <?php else: ?>
      <div style="margin-top:12px;padding:10px 14px;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;border-radius:10px;font-size:.86rem;">
        ❌ This order was cancelled<?= !empty($order['cancel_reason']) ? ': ' . htmlspecialchars($order['cancel_reason']) : '.' ?>
      </div>
    <?php endif; ?>

    <div style="margin-top:10px;font-size:.85rem;color:var(--charcoal-soft);">
      <?php
        $fulfillment = $order['fulfillment_type'] ?? 'delivery';
        echo $fulfillment === 'pickup' ? '🥡 Store Pickup' : (($fulfillment === 'ship' || $fulfillment === 'ecom') ? '📦 Courier Shipment' : '🛵 Local Delivery');
      ?> · <?= htmlspecialchars($order['customer_name']) ?> · <?= htmlspecialchars($order['customer_phone']) ?>
      <?php if (!empty($order['delivery_address'])): ?>
        <br>📍 <?= htmlspecialchars($order['delivery_address']) ?>
        <?php if (!empty($order['pincode'])): ?> — PIN: <?= htmlspecialchars($order['pincode']) ?><?php endif; ?>
        <?php if (!empty($order['area_name']) || !empty($order['delivery_area'])): ?>
          <span class="muted">(<?= htmlspecialchars($order['area_name'] ?: $order['delivery_area']) ?>)</span>
        <?php endif; ?>
      <?php endif; ?>
    </div>

    <?php if (!empty($order['agent_name'])): ?>
      <div style="margin-top:10px;padding:10px 14px;background:#eefbf1;border:1px solid #c8e6c9;border-radius:10px;font-size:.82rem;">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
          <span>🛵 Delivery Partner: <strong><?= htmlspecialchars($order['agent_name']) ?></strong></span>
          <div style="display:flex;gap:6px;align-items:center;">
            <a href="tel:<?= htmlspecialchars($order['agent_phone']) ?>" class="btn btn-ghost btn-sm" style="padding:4px 8px;font-size:.75rem;">📞 Call</a>
          </div>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($order['order_status'] === 'out_for_delivery' && !empty($order['live_tracking_enabled'])): ?>
      <div style="margin-top:14px;">
        <div id="liveTrackMap" style="width:100%;height:220px;border-radius:12px;overflow:hidden;border:1px solid var(--steel);"></div>
        <p class="muted" style="font-size:.72rem;margin-top:6px;">Live rider location — updates automatically every 8 seconds.</p>
      </div>
    <?php endif; ?>

    <div style="margin-top:18px;">
      <?php foreach ($items as $it): ?>
        <div class="bill-line">
          <span><?= htmlspecialchars($it['product_name']) ?> × <?= (int)$it['quantity'] ?></span>
          <span class="mono">₹<?= number_format((float)$it['total_price'], 2) ?></span>
        </div>
      <?php endforeach; ?>
    </div>

    <div style="margin-top:8px;">
      <div class="bill-total-row"><span>Subtotal</span><span class="mono">₹<?= number_format((float)$order['subtotal'], 2) ?></span></div>
      <?php if ((float)$order['discount'] > 0): ?>
        <div class="bill-total-row" style="color:#0C9C2E;">
          <span>Discount <?= !empty($order['coupon_code']) ? '(' . htmlspecialchars($order['coupon_code']) . ')' : '' ?></span>
          <span class="mono">-₹<?= number_format((float)$order['discount'], 2) ?></span>
        </div>
      <?php endif; ?>
      <?php if ((float)$order['delivery_charge'] > 0): ?>
        <div class="bill-total-row"><span>Delivery Fee</span><span class="mono">₹<?= number_format((float)$order['delivery_charge'], 2) ?></span></div>
      <?php endif; ?>
      <?php if ((float)$order['cgst'] > 0): ?>
        <div class="bill-total-row"><span>CGST</span><span class="mono">₹<?= number_format((float)$order['cgst'], 2) ?></span></div>
        <div class="bill-total-row"><span>SGST</span><span class="mono">₹<?= number_format((float)$order['sgst'], 2) ?></span></div>
      <?php endif; ?>
      <div class="bill-total-row grand"><span>Total</span><span class="mono">₹<?= number_format((float)$order['total_amount'], 2) ?></span></div>
    </div>

    <div style="margin-top:10px;font-size:.82rem;color:var(--charcoal-soft);">
      Payment: <?= strtoupper(htmlspecialchars($order['payment_method'])) ?> ·
      <span style="color:<?= $order['payment_status'] === 'paid' ? '#0C9C2E' : '#B5402A' ?>;font-weight:700;">
        <?= ucfirst(htmlspecialchars($order['payment_status'])) ?>
      </span>
    </div>

    <?php if ($order['payment_status'] !== 'paid' && $order['order_status'] !== 'cancelled' && !empty($order['upi_id'])): ?>
      <div class="qr-box">
        <div id="qrcode" style="display:inline-block;"></div>
        <p style="font-size:.8rem;color:var(--charcoal-soft);margin-top:8px;">Scan to pay ₹<?= number_format((float)$order['total_amount'], 2) ?> via UPI</p>
        <a href="<?= htmlspecialchars($upiLink) ?>" class="btn btn-primary" style="margin-top:10px;width:100%;justify-content:center;box-sizing:border-box;">
          💳 Pay ₹<?= number_format((float)$order['total_amount'], 2) ?> via UPI app
        </a>
      </div>
      <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
      <script>
        new QRCode(document.getElementById('qrcode'), { text: <?= json_encode($upiLink) ?>, width: 160, height: 160 });
      </script>
    <?php endif; ?>

    <div style="margin-top:20px;display:flex;flex-direction:column;gap:10px;">
      <a href="<?= htmlspecialchars($storeListingUrl) ?>" class="btn btn-primary" style="justify-content:center;text-decoration:none;">
        🛍️ Order again from <?= htmlspecialchars($order['store_name']) ?>
      </a>
      <a href="https://wa.me/<?= preg_replace('/\D/', '', $order['whatsapp_number'] ?? '') ?>?text=<?= urlencode('Hello, regarding my Aapnastore order ' . $order['order_code']) ?>" target="_blank" class="btn btn-wa" style="justify-content:center;">
        💬 Contact Store on WhatsApp
      </a>
      <button onclick="window.print()" class="btn btn-ghost" style="width:100%;justify-content:center;">
        🖨️ Print Receipt
      </button>
    </div>
  </div>

  <script>
    async function pollStatus() {
      try {
        const res = await fetch('/order_status.php?code=<?= urlencode($order['order_code']) ?>');
        const data = await res.json();
        if (data.ok && data.status !== <?= json_encode($order['order_status']) ?>) {
          window.location.reload();
        }
      } catch (e) {}
    }
    setInterval(pollStatus, 15000);
  </script>

  <?php if ($order['order_status'] === 'out_for_delivery' && !empty($order['live_tracking_enabled'])): ?>
  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
  <script>
  (function(){
    const mapEl = document.getElementById('liveTrackMap');
    if(!mapEl || !window.L) return;
    const map = L.map('liveTrackMap');
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(map);
    let marker = null;
    let hasCentered = false;
    async function pollLocation(){
      try{
        const res = await fetch('/agent_location.php?code=<?= urlencode($order['order_code']) ?>');
        const data = await res.json();
        if(data.ok && data.lat && data.lng){
          const pos = [data.lat, data.lng];
          if(!marker) marker = L.marker(pos).addTo(map).bindPopup('Rider: ' + (data.agent_name || 'Partner'));
          else marker.setLatLng(pos);
          if(!hasCentered){ map.setView(pos, 15); hasCentered = true; }
        }
      }catch(e){}
    }
    map.setView([<?= !empty($order['agent_lat']) ? (float)$order['agent_lat'] : 26.1445 ?>, <?= !empty($order['agent_lng']) ? (float)$order['agent_lng'] : 91.7362 ?>], 13);
    pollLocation();
    setInterval(pollLocation, 8000);
  })();
  </script>
  <?php endif; ?>
  <?php endif; ?>
</div>
</body>
</html>
