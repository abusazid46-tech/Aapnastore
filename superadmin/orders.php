<?php
/**
 * Aapnastore - SuperAdmin Platform Orders & Global Customers Oversight
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/auth.php';

require_superadmin();
$pdo = get_db();

$q = trim($_GET['q'] ?? '');
$storeFilter = (int)($_GET['store_id'] ?? 0);
$statusFilter = trim($_GET['status'] ?? '');

$where = ['1=1'];
$params = [];
if ($storeFilter > 0) {
    $where[] = 'o.tenant_id = ?';
    $params[] = $storeFilter;
}
if ($statusFilter !== '') {
    $where[] = 'o.order_status = ?';
    $params[] = $statusFilter;
}
if ($q !== '') {
    $where[] = '(o.order_code LIKE ? OR o.customer_name LIKE ? OR o.customer_phone LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}

$sql = "SELECT o.*, t.name AS store_name, a.name AS rider_name, a.fleet_type AS rider_fleet
        FROM orders o
        JOIN tenants t ON o.tenant_id = t.id
        LEFT JOIN agents a ON o.assigned_agent_id = a.id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY o.id DESC LIMIT 100";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stores = $pdo->query("SELECT id, name FROM tenants ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
$customers = $pdo->query("SELECT c.*, (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id) AS order_count, (SELECT COALESCE(SUM(total_amount),0) FROM orders o WHERE o.customer_id = c.id AND o.order_status != 'cancelled') AS total_spent FROM customers c ORDER BY c.id DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Orders &amp; Customers — <?= APP_NAME ?> SuperAdmin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=Work+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
  <style>
    body { background: #0f172a; color: #f8fafc; font-family: 'Work Sans', sans-serif; margin: 0; padding: 24px; }
    .container { max-width: 1320px; margin: 0 auto; }
    .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; padding-bottom: 16px; border-bottom: 1px solid #334155; flex-wrap: wrap; gap: 12px; }
    .header h1 { font-family: 'Fraunces', serif; font-size: 1.7rem; margin: 0; }
    .nav-pills { display: flex; gap: 10px; flex-wrap: wrap; }
    .nav-pills a { color: #cbd5e1; text-decoration: none; font-size: 0.86rem; font-weight: 600; padding: 8px 13px; border-radius: 8px; background: #1e293b; border: 1px solid #334155; }
    .nav-pills a.active { background: #22c55e; color: #022c22; border-color: #22c55e; }
    .card { background: #1e293b; border: 1px solid #334155; border-radius: 12px; padding: 20px; margin-bottom: 22px; overflow-x: auto; }
    .filter-row { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 16px; }
    input, select { padding: 9px 12px; background: #0f172a; border: 1px solid #334155; border-radius: 8px; color: #fff; }
    .btn { padding: 9px 16px; border-radius: 8px; border: none; font-weight: 700; cursor: pointer; background: #38bdf8; color: #0f172a; }
    table { width: 100%; border-collapse: collapse; font-size: 0.86rem; text-align: left; }
    th { padding: 10px 12px; border-bottom: 1px solid #334155; color: #94a3b8; font-size: 0.74rem; text-transform: uppercase; }
    td { padding: 12px; border-bottom: 1px solid #334155; }
    .badge { padding: 3px 8px; border-radius: 5px; font-size: 0.72rem; font-weight: 700; text-transform: uppercase; background: #334155; color: #e2e8f0; }
  </style>
</head>
<body>
<div class="container">
  <div class="header">
    <div>
      <span style="font-size:0.75rem;font-weight:700;color:#22c55e;text-transform:uppercase;"><?= APP_NAME ?> Oversight</span>
      <h1>📦 Platform Orders &amp; Global Customers</h1>
    </div>
    <div class="nav-pills">
      <a href="/superadmin/">🏪 Vendors &amp; Commission</a>
      <a href="/superadmin/fleet.php">🛵 Platform Fleet</a>
      <a href="/superadmin/orders.php" class="active">📦 Orders &amp; Customers</a>
      <a href="/superadmin/logout.php" style="color:#f87171;">Logout ↩</a>
    </div>
  </div>

  <div class="card">
    <h3 style="margin-top:0;">Platform Orders (Latest 100)</h3>
    <form method="get" class="filter-row">
      <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Search order code, customer, phone..." style="flex:1;min-width:220px;">
      <select name="store_id">
        <option value="0">All Stores</option>
        <?php foreach ($stores as $st): ?>
          <option value="<?= (int)$st['id'] ?>" <?= $storeFilter === (int)$st['id'] ? 'selected' : '' ?>><?= htmlspecialchars($st['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="status">
        <option value="">All Statuses</option>
        <?php foreach (['new','accepted','ready','out_for_delivery','delivered','cancelled'] as $st): ?>
          <option value="<?= $st ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $st)) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn">Filter</button>
    </form>

    <table>
      <thead><tr><th>Order</th><th>Store</th><th>Customer</th><th>Total</th><th>Commission / Payout</th><th>Rider</th><th>Status</th></tr></thead>
      <tbody>
        <?php if (empty($orders)): ?>
          <tr><td colspan="7" style="text-align:center;color:#94a3b8;padding:24px;">No orders found.</td></tr>
        <?php else: foreach ($orders as $o): ?>
          <tr>
            <td style="font-family:'JetBrains Mono',monospace;">
              <a href="/order.php?code=<?= urlencode($o['order_code']) ?>" target="_blank" style="color:#38bdf8;font-weight:700;text-decoration:none;"><?= htmlspecialchars($o['order_code']) ?></a><br>
              <span style="font-size:0.74rem;color:#94a3b8;"><?= date('d M, h:i A', strtotime($o['created_at'])) ?></span>
            </td>
            <td><?= htmlspecialchars($o['store_name']) ?></td>
            <td><?= htmlspecialchars($o['customer_name']) ?><br><span style="color:#94a3b8;font-size:0.78rem;"><?= htmlspecialchars($o['customer_phone']) ?></span></td>
            <td><strong>₹<?= number_format((float)$o['total_amount'], 2) ?></strong><br><span style="font-size:0.74rem;color:#94a3b8;"><?= strtoupper($o['payment_method']) ?> · <?= ucfirst($o['payment_status']) ?></span></td>
            <td>
              <span style="color:#38bdf8;">₹<?= number_format((float)$o['commission_amount'], 2) ?> (<?= number_format((float)$o['commission_percent'], 1) ?>%)</span><br>
              <span style="font-size:0.74rem;color:#86efac;">Payout: ₹<?= number_format((float)$o['vendor_payout'], 2) ?></span>
            </td>
            <td><?= $o['rider_name'] ? htmlspecialchars($o['rider_name']) . ' (' . htmlspecialchars($o['rider_fleet'] ?? 'store') . ')' : '—' ?></td>
            <td><span class="badge"><?= htmlspecialchars(strtoupper(str_replace('_', ' ', $o['order_status']))) ?></span></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

  <div class="card">
    <h3 style="margin-top:0;">👥 Global Aapnastore Customers (<?= count($customers) ?>)</h3>
    <table>
      <thead><tr><th>ID</th><th>Name</th><th>Phone</th><th>Address</th><th>Orders</th><th>Total Spent</th><th>Joined</th></tr></thead>
      <tbody>
        <?php if (empty($customers)): ?>
          <tr><td colspan="7" style="text-align:center;color:#94a3b8;padding:24px;">No registered or ordering customers yet.</td></tr>
        <?php else: foreach ($customers as $c): ?>
          <tr>
            <td>#<?= (int)$c['id'] ?></td>
            <td><strong><?= htmlspecialchars($c['name']) ?></strong></td>
            <td style="font-family:'JetBrains Mono',monospace;"><?= htmlspecialchars($c['phone']) ?></td>
            <td><?= htmlspecialchars($c['address'] ?: '—') ?></td>
            <td><?= (int)$c['order_count'] ?></td>
            <td style="color:#86efac;font-weight:700;">₹<?= number_format((float)$c['total_spent'], 2) ?></td>
            <td style="color:#94a3b8;"><?= date('d M Y', strtotime($c['created_at'])) ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
</body>
</html>
