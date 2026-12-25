<?php
/**
 * Aapnastore - Global Customer Account Dashboard (Profile, Saved Addresses, Multi-Store Order History)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';

$pdo = get_db();

if (empty($_SESSION['aapnastore_customer']['id'])) {
    header('Location: /customer/login.php');
    exit;
}

$customerId = (int)$_SESSION['aapnastore_customer']['id'];
$stmtC = $pdo->prepare("SELECT * FROM customers WHERE id = ? AND is_active = 1 LIMIT 1");
$stmtC->execute([$customerId]);
$customer = $stmtC->fetch(PDO::FETCH_ASSOC);

if (!$customer) {
    unset($_SESSION['aapnastore_customer']);
    header('Location: /customer/login.php');
    exit;
}

$alert = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add_address') {
        $label = trim($_POST['label'] ?? 'Home');
        $recipient = trim($_POST['recipient_name'] ?? $customer['name']);
        $phone = normalize_phone($_POST['phone'] ?? $customer['phone']);
        $line = trim($_POST['address_line'] ?? '');
        $area = trim($_POST['area_name'] ?? '');
        $landmark = trim($_POST['landmark'] ?? '');
        $city = trim($_POST['city'] ?? 'Guwahati');
        $pincode = trim($_POST['pincode'] ?? '');
        $isDef = isset($_POST['is_default']) ? 1 : 0;

        if ($line !== '') {
            if ($isDef) {
                $pdo->prepare("UPDATE customer_addresses SET is_default = 0 WHERE customer_id = ?")->execute([$customerId]);
            }
            $pdo->prepare("INSERT INTO customer_addresses (customer_id, label, recipient_name, phone, address_line, area_name, landmark, city, pincode, is_default) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$customerId, $label, $recipient, $phone, $line, $area, $landmark, $city, $pincode, $isDef]);
            $alert = '✅ Address saved.';
        }
    } elseif ($action === 'delete_address') {
        $addrId = (int)($_POST['address_id'] ?? 0);
        $pdo->prepare("DELETE FROM customer_addresses WHERE id = ? AND customer_id = ?")->execute([$addrId, $customerId]);
        $alert = '🗑️ Address removed.';
    } elseif ($action === 'set_default_address') {
        $addrId = (int)($_POST['address_id'] ?? 0);
        $pdo->prepare("UPDATE customer_addresses SET is_default = 0 WHERE customer_id = ?")->execute([$customerId]);
        $pdo->prepare("UPDATE customer_addresses SET is_default = 1 WHERE id = ? AND customer_id = ?")->execute([$addrId, $customerId]);
        $alert = '✅ Default address updated.';
    }
}

$stmtAddr = $pdo->prepare("SELECT * FROM customer_addresses WHERE customer_id = ? ORDER BY is_default DESC, id DESC");
$stmtAddr->execute([$customerId]);
$addresses = $stmtAddr->fetchAll(PDO::FETCH_ASSOC);

$p10 = substr(normalize_phone($customer['phone']), -10);
$stmtOrd = $pdo->prepare("SELECT o.*, t.name AS store_name FROM orders o JOIN tenants t ON o.tenant_id = t.id WHERE o.customer_id = ? OR o.customer_phone LIKE ? ORDER BY o.id DESC LIMIT 40");
$stmtOrd->execute([$customerId, "%{$p10}"]);
$orders = $stmtOrd->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Account — <?= APP_NAME ?></title>
  <style>
    body { margin:0; font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif; background:#f8fafc; color:#0f172a; }
    header { background:#087A2E; color:#fff; padding:14px 20px; }
    .wrap { max-width:980px; margin:0 auto; padding:20px 16px 60px; }
    .head-row { max-width:980px; margin:0 auto; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; }
    .head-row a { color:#fff; text-decoration:none; font-weight:700; background:rgba(255,255,255,0.14); padding:7px 12px; border-radius:8px; font-size:0.86rem; }
    .card { background:#fff; border:1px solid #e2e8f0; border-radius:14px; padding:20px; margin-bottom:20px; }
    .grid-2 { display:grid; grid-template-columns:1fr 1fr; gap:16px; }
    @media (max-width:720px) { .grid-2 { grid-template-columns:1fr; } }
    .fg { margin-bottom:10px; }
    .fg label { display:block; font-size:0.75rem; font-weight:700; color:#64748b; text-transform:uppercase; margin-bottom:4px; }
    .fg input, .fg select { width:100%; padding:9px 11px; border:1px solid #cbd5e1; border-radius:8px; box-sizing:border-box; }
    .btn { background:#0C9C2E; color:#fff; border:none; padding:9px 14px; border-radius:8px; font-weight:700; cursor:pointer; text-decoration:none; display:inline-block; font-size:0.86rem; }
    .btn-ghost { background:#f1f5f9; color:#334155; }
    .btn-red { background:#fee2e2; color:#991b1b; }
    table { width:100%; border-collapse:collapse; font-size:0.88rem; }
    th, td { padding:10px 12px; border-bottom:1px solid #f1f5f9; text-align:left; }
    th { font-size:0.74rem; text-transform:uppercase; color:#64748b; }
    .badge { padding:3px 8px; border-radius:999px; font-size:0.74rem; font-weight:700; background:#dcfce7; color:#166534; }
    .addr-box { border:1px solid #e2e8f0; border-radius:10px; padding:12px; display:flex; justify-content:space-between; align-items:flex-start; gap:10px; margin-bottom:10px; }
  </style>
</head>
<body>
<header>
  <div class="head-row">
    <a href="/" style="background:none;padding:0;font-size:1.25rem;">🛍️ <?= APP_NAME ?></a>
    <div style="display:flex;gap:8px;">
      <a href="/">Browse Stores</a>
      <a href="/customer/logout.php">Log out</a>
    </div>
  </div>
</header>

<div class="wrap">
  <?php if ($alert): ?><div style="background:#dcfce7;color:#166534;padding:10px 14px;border-radius:8px;margin-bottom:14px;font-weight:700;"><?= htmlspecialchars($alert) ?></div><?php endif; ?>

  <div class="card">
    <h2 style="margin:0 0 6px;">👤 <?= htmlspecialchars($customer['name']) ?></h2>
    <div style="color:#64748b;font-size:0.9rem;">Mobile: <strong>+91 <?= htmlspecialchars($customer['phone']) ?></strong> <?= !empty($customer['email']) ? '· ' . htmlspecialchars($customer['email']) : '' ?></div>
  </div>

  <div class="grid-2">
    <div class="card">
      <h3 style="margin-top:0;">📍 Saved Addresses (<?= count($addresses) ?>)</h3>
      <?php if (empty($addresses)): ?>
        <p style="color:#64748b;font-size:0.88rem;">No saved addresses yet. Add one for 1-tap checkout across all stores.</p>
      <?php else: foreach ($addresses as $ad): ?>
        <div class="addr-box">
          <div>
            <strong><?= htmlspecialchars($ad['label']) ?></strong>
            <?php if (!empty($ad['is_default'])): ?><span class="badge">Default</span><?php endif; ?>
            <div style="font-size:0.86rem;margin-top:4px;"><?= htmlspecialchars($ad['address_line']) ?></div>
            <div style="font-size:0.78rem;color:#64748b;">
              <?= htmlspecialchars(implode(', ', array_filter([$ad['area_name'], $ad['city'], $ad['pincode']]))) ?>
            </div>
          </div>
          <div style="display:flex;gap:6px;">
            <?php if (empty($ad['is_default'])): ?>
              <form method="post" style="margin:0;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="set_default_address">
                <input type="hidden" name="address_id" value="<?= (int)$ad['id'] ?>">
                <button type="submit" class="btn btn-ghost">Default</button>
              </form>
            <?php endif; ?>
            <form method="post" style="margin:0;">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete_address">
              <input type="hidden" name="address_id" value="<?= (int)$ad['id'] ?>">
              <button type="submit" class="btn btn-red">✕</button>
            </form>
          </div>
        </div>
      <?php endforeach; endif; ?>
    </div>

    <div class="card">
      <h3 style="margin-top:0;">➕ Add Delivery Address</h3>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_address">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
          <div class="fg"><label>Label</label><select name="label"><option>Home</option><option>Work</option><option>Other</option></select></div>
          <div class="fg"><label>City</label><input type="text" name="city" value="Guwahati"></div>
        </div>
        <div class="fg"><label>Full Address *</label><input type="text" name="address_line" required placeholder="Flat / House No., Building, Street"></div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
          <div class="fg"><label>Area / Locality</label><input type="text" name="area_name" placeholder="e.g. Beltola"></div>
          <div class="fg"><label>PIN Code</label><input type="text" name="pincode" maxlength="6" placeholder="781028"></div>
        </div>
        <label style="display:flex;align-items:center;gap:6px;font-size:0.85rem;margin-bottom:12px;">
          <input type="checkbox" name="is_default" value="1" checked> Set as default address
        </label>
        <button type="submit" class="btn">Save Address</button>
      </form>
    </div>
  </div>

  <div class="card">
    <h3 style="margin-top:0;">📦 My Orders Across All Stores (<?= count($orders) ?>)</h3>
    <div style="overflow-x:auto;">
      <table>
        <thead><tr><th>Order</th><th>Store</th><th>Date</th><th>Total</th><th>Status</th><th>Track</th></tr></thead>
        <tbody>
          <?php if (empty($orders)): ?>
            <tr><td colspan="6" style="text-align:center;color:#64748b;padding:24px;">No orders yet. <a href="/" style="color:#087A2E;font-weight:700;">Explore stores →</a></td></tr>
          <?php else: foreach ($orders as $o): ?>
            <tr>
              <td style="font-family:monospace;font-weight:700;"><?= htmlspecialchars($o['order_code']) ?></td>
              <td><a href="/?store_id=<?= (int)$o['tenant_id'] ?>" style="color:#087A2E;font-weight:600;text-decoration:none;"><?= htmlspecialchars($o['store_name']) ?></a></td>
              <td><?= date('d M Y, h:i A', strtotime($o['created_at'])) ?></td>
              <td><strong>₹<?= number_format((float)$o['total_amount'], 2) ?></strong></td>
              <td><span class="badge"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $o['order_status']))) ?></span></td>
              <td><a href="/order.php?code=<?= urlencode($o['order_code']) ?>" class="btn btn-ghost">Live Track →</a></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
</body>
</html>
