<?php
/**
 * Aapnastore - SuperAdmin Platform Rider Fleet Management
 * Shared Aapnastore riders (fleet_type = 'platform', tenant_id = NULL) can deliver for any store.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/auth.php';

require_superadmin();
$pdo = get_db();

$alert = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add_rider') {
        $name = trim($_POST['name'] ?? '');
        $phone = normalize_phone($_POST['phone'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $comm = max(0, (float)($_POST['commission_per_order'] ?? 30));

        if ($name === '' || !is_valid_phone($phone) || $username === '' || strlen($password) < 6) {
            $alert = "❌ Provide name, valid 10-digit phone, username, and password (min 6 chars).";
        } else {
            $chk = $pdo->prepare("SELECT id FROM agents WHERE fleet_type = 'platform' AND (username = ? OR phone = ?) LIMIT 1");
            $chk->execute([$username, $phone]);
            if ($chk->fetchColumn()) {
                $alert = "❌ A platform rider with that username or phone already exists.";
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $pdo->prepare("INSERT INTO agents (tenant_id, fleet_type, name, phone, username, password_hash, is_active, is_available, commission_per_order) VALUES (NULL, 'platform', ?, ?, ?, ?, 1, 1, ?)")
                    ->execute([$name, $phone, $username, $hash, $comm]);
                $alert = "✅ Platform rider '{$name}' (@{$username}) onboarded!";
            }
        }
    } elseif ($action === 'toggle_active') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE agents SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = ? AND fleet_type = 'platform'")
            ->execute([$id]);
        $alert = "✅ Rider status updated.";
    } elseif ($action === 'toggle_available') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE agents SET is_available = CASE WHEN is_available = 1 THEN 0 ELSE 1 END WHERE id = ? AND fleet_type = 'platform'")
            ->execute([$id]);
        $alert = "✅ Rider availability updated.";
    } elseif ($action === 'assign_order') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $riderId = (int)($_POST['rider_id'] ?? 0);
        if ($orderId > 0 && $riderId > 0) {
            $pdo->prepare("UPDATE orders SET assigned_agent_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
                ->execute([$riderId, $orderId]);
            $alert = "✅ Assigned Order #{$orderId} to Platform Rider #{$riderId}.";
        }
    }
}

$riders = $pdo->query("SELECT a.*, (SELECT COUNT(*) FROM orders o WHERE o.assigned_agent_id = a.id AND o.order_status IN ('accepted','ready','out_for_delivery')) AS active_orders, (SELECT COUNT(*) FROM orders o WHERE o.assigned_agent_id = a.id AND o.order_status = 'delivered') AS completed_orders FROM agents a WHERE a.fleet_type = 'platform' ORDER BY a.id DESC")->fetchAll(PDO::FETCH_ASSOC);

$unassignedOrders = $pdo->query("SELECT o.id, o.order_code, o.customer_name, o.delivery_address, o.delivery_area, o.total_amount, o.order_status, t.name AS store_name, t.city AS store_city FROM orders o JOIN tenants t ON o.tenant_id = t.id WHERE o.fulfillment_type = 'delivery' AND o.assigned_agent_id IS NULL AND o.order_status IN ('new','accepted','ready') ORDER BY o.id DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Platform Rider Fleet — <?= APP_NAME ?> SuperAdmin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=Work+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
  <style>
    body { background: #0f172a; color: #f8fafc; font-family: 'Work Sans', sans-serif; margin: 0; padding: 24px; }
    .container { max-width: 1280px; margin: 0 auto; }
    .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; padding-bottom: 16px; border-bottom: 1px solid #334155; flex-wrap: wrap; gap: 12px; }
    .header h1 { font-family: 'Fraunces', serif; font-size: 1.7rem; margin: 0; }
    .nav-pills { display: flex; gap: 10px; flex-wrap: wrap; }
    .nav-pills a { color: #cbd5e1; text-decoration: none; font-size: 0.86rem; font-weight: 600; padding: 8px 13px; border-radius: 8px; background: #1e293b; border: 1px solid #334155; }
    .nav-pills a.active { background: #22c55e; color: #022c22; border-color: #22c55e; }
    .card { background: #1e293b; border: 1px solid #334155; border-radius: 12px; padding: 20px; margin-bottom: 22px; overflow-x: auto; }
    .form-grid { display: grid; grid-template-columns: repeat(5, 1fr); gap: 12px; }
    @media (max-width: 820px) { .form-grid { grid-template-columns: 1fr 1fr; } }
    label { display: block; font-size: 0.74rem; font-weight: 700; text-transform: uppercase; color: #94a3b8; margin-bottom: 4px; }
    input, select { width: 100%; padding: 9px 11px; background: #0f172a; border: 1px solid #334155; border-radius: 8px; color: #fff; box-sizing: border-box; }
    .btn { padding: 9px 16px; border-radius: 8px; border: none; font-weight: 700; cursor: pointer; font-size: 0.86rem; }
    .btn-green { background: #22c55e; color: #022c22; }
    .btn-blue { background: #3b82f6; color: #fff; }
    .badge { padding: 4px 8px; border-radius: 6px; font-size: 0.74rem; font-weight: 700; border: none; cursor: pointer; }
    .b-on { background: rgba(34,197,94,0.2); color: #86efac; border: 1px solid #22c55e; }
    .b-off { background: rgba(239,68,68,0.2); color: #fca5a5; border: 1px solid #ef4444; }
    table { width: 100%; border-collapse: collapse; font-size: 0.88rem; text-align: left; }
    th { padding: 10px 12px; border-bottom: 1px solid #334155; color: #94a3b8; font-size: 0.75rem; text-transform: uppercase; }
    td { padding: 12px; border-bottom: 1px solid #334155; }
    .alert { background: rgba(34,197,94,0.16); border: 1px solid #22c55e; color: #86efac; padding: 12px 16px; border-radius: 8px; margin-bottom: 18px; }
  </style>
</head>
<body>
<div class="container">
  <div class="header">
    <div>
      <span style="font-size:0.75rem;font-weight:700;color:#22c55e;text-transform:uppercase;"><?= APP_NAME ?> Logistics</span>
      <h1>🛵 Shared Platform Rider Fleet</h1>
    </div>
    <div class="nav-pills">
      <a href="/superadmin/">🏪 Vendors &amp; Commission</a>
      <a href="/superadmin/fleet.php" class="active">🛵 Platform Fleet</a>
      <a href="/superadmin/orders.php">📦 Orders &amp; Customers</a>
      <a href="/agent/login.php" target="_blank">Rider Login ↗</a>
      <a href="/superadmin/logout.php" style="color:#f87171;">Logout ↩</a>
    </div>
  </div>

  <?php if ($alert): ?><div class="alert"><?= htmlspecialchars($alert) ?></div><?php endif; ?>

  <div class="card">
    <h3 style="margin-top:0;">➕ Onboard Shared Platform Rider</h3>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_rider">
      <div class="form-grid">
        <div><label>Rider Name *</label><input type="text" name="name" required placeholder="e.g. Arjun Kalita"></div>
        <div><label>Phone (10-digit) *</label><input type="text" name="phone" required placeholder="9854011223"></div>
        <div><label>Username *</label><input type="text" name="username" required placeholder="fleet_arjun"></div>
        <div><label>Password *</label><input type="password" name="password" required minlength="6" placeholder="min 6 chars"></div>
        <div><label>Per-Order Fee (₹)</label><input type="number" step="1" min="0" name="commission_per_order" value="30"></div>
      </div>
      <button type="submit" class="btn btn-green" style="margin-top:12px;">Onboard Platform Rider</button>
    </form>
  </div>

  <div class="card">
    <h3 style="margin-top:0;">Active Platform Riders (<?= count($riders) ?>)</h3>
    <table>
      <thead>
        <tr><th>ID &amp; Name</th><th>Username / Phone</th><th>Status</th><th>Availability</th><th>Active / Done</th><th>Earnings</th><th>GPS</th></tr>
      </thead>
      <tbody>
        <?php if (empty($riders)): ?>
          <tr><td colspan="7" style="text-align:center;color:#94a3b8;padding:24px;">No platform fleet riders onboarded yet.</td></tr>
        <?php else: foreach ($riders as $r): ?>
          <tr>
            <td><strong>#<?= (int)$r['id'] ?> <?= htmlspecialchars($r['name']) ?></strong></td>
            <td style="font-family:'JetBrains Mono',monospace;">@<?= htmlspecialchars($r['username']) ?> &bull; <?= htmlspecialchars($r['phone']) ?></td>
            <td>
              <form method="post" style="display:inline;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="toggle_active">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button type="submit" class="badge <?= !empty($r['is_active']) ? 'b-on' : 'b-off' ?>"><?= !empty($r['is_active']) ? 'Active' : 'Inactive' ?></button>
              </form>
            </td>
            <td>
              <form method="post" style="display:inline;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="toggle_available">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button type="submit" class="badge <?= !empty($r['is_available']) ? 'b-on' : 'b-off' ?>"><?= !empty($r['is_available']) ? '🟢 Available' : '⚪ Busy' ?></button>
              </form>
            </td>
            <td><?= (int)$r['active_orders'] ?> active &bull; <?= (int)$r['completed_orders'] ?> delivered</td>
            <td>₹<?= number_format((float)$r['total_earned'], 2) ?> (₹<?= number_format((float)$r['commission_per_order'], 0) ?>/order)</td>
            <td><?= (!empty($r['current_lat']) && !empty($r['current_lng'])) ? round((float)$r['current_lat'], 4) . ', ' . round((float)$r['current_lng'], 4) : '—' ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

  <div class="card">
    <h3 style="margin-top:0;">📦 Unassigned Delivery Orders (Quick Assign to Platform Fleet)</h3>
    <table>
      <thead><tr><th>Order</th><th>Store</th><th>Customer &amp; Address</th><th>Amount</th><th>Status</th><th>Assign Platform Rider</th></tr></thead>
      <tbody>
        <?php if (empty($unassignedOrders)): ?>
          <tr><td colspan="6" style="text-align:center;color:#94a3b8;padding:24px;">All active delivery orders are assigned.</td></tr>
        <?php else: foreach ($unassignedOrders as $o): ?>
          <tr>
            <td style="font-family:'JetBrains Mono',monospace;"><strong><?= htmlspecialchars($o['order_code']) ?></strong></td>
            <td><?= htmlspecialchars($o['store_name']) ?></td>
            <td><?= htmlspecialchars($o['customer_name']) ?><br><span style="color:#94a3b8;font-size:0.8rem;"><?= htmlspecialchars($o['delivery_address']) ?></span></td>
            <td>₹<?= number_format((float)$o['total_amount'], 2) ?></td>
            <td><?= htmlspecialchars(strtoupper($o['order_status'])) ?></td>
            <td>
              <form method="post" style="display:flex;gap:8px;align-items:center;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="assign_order">
                <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                <select name="rider_id" required style="min-width:160px;">
                  <option value="">Select platform rider...</option>
                  <?php foreach ($riders as $r): if (empty($r['is_active'])) continue; ?>
                    <option value="<?= (int)$r['id'] ?>"><?= htmlspecialchars($r['name']) ?> (<?= !empty($r['is_available']) ? 'Online' : 'Busy' ?>)</option>
                  <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-blue">Assign</button>
              </form>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
</body>
</html>
