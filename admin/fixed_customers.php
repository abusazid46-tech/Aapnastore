<?php
/**
 * Aapnastore - Fixed Customers Management
 * 1:1 Pixel & Functional Replica of CloudShop fixed_customers.php
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_login(['admin', 'manager', 'cashier']);
$pdo = get_db();
$tenantId = $user['tenant_id'];

// Tenant settings
$stmtT = $pdo->prepare("SELECT * FROM tenants WHERE id = ?");
$stmtT->execute([$tenantId]);
$tenant = $stmtT->fetch();

// Dynamic order count
$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE tenant_id = ? AND order_status IN ('new', 'accepted', 'ready', 'out_for_delivery')");
$stmtCount->execute([$tenantId]);
$countActiveOrders = (int)$stmtCount->fetchColumn();

// Dynamic pending claims count
$stmtClaims = $pdo->prepare("SELECT COUNT(*) FROM agent_claims WHERE tenant_id = ? AND status = 'pending'");
$stmtClaims->execute([$tenantId]);
$countPendingClaims = (int)$stmtClaims->fetchColumn();

// Seed initial samples if empty
$chkCount = $pdo->prepare("SELECT COUNT(*) FROM fixed_customers WHERE tenant_id = ?");
$chkCount->execute([$tenantId]);
if ((int)$chkCount->fetchColumn() === 0) {
    $pdo->prepare("INSERT INTO fixed_customers (tenant_id, name, phone, whatsapp, address, status, is_active, password_hash) VALUES (?, 'Pranab Jyoti', '919854011223', '919854011223', 'Beltola, Guwahati', 'approved', 1, ?)")
        ->execute([$tenantId, password_hash('123456', PASSWORD_DEFAULT)]);
    $pdo->prepare("INSERT INTO fixed_customers (tenant_id, name, phone, whatsapp, address, status, is_active, requested_plan) VALUES (?, 'Himanta Sharma', '919435012345', '919435012345', 'Dispur, Guwahati', 'pending', 0, 'Monthly Milk Plan')")
        ->execute([$tenantId]);
}

// Fetch pending and approved
$stmtPending = $pdo->prepare("SELECT * FROM fixed_customers WHERE tenant_id = ? AND status = 'pending' ORDER BY id DESC");
$stmtPending->execute([$tenantId]);
$pending = $stmtPending->fetchAll();

$stmtApproved = $pdo->prepare("SELECT * FROM fixed_customers WHERE tenant_id = ? AND status != 'pending' ORDER BY id DESC");
$stmtApproved->execute([$tenantId]);
$approved = $stmtApproved->fetchAll();

// Detail view
$viewId = !empty($_GET['view']) ? (int)$_GET['view'] : 0;
$viewCust = null;
$customerOrders = [];
$customerLedger = [];

if ($viewId > 0) {
    $stmtV = $pdo->prepare("SELECT * FROM fixed_customers WHERE id = ? AND tenant_id = ?");
    $stmtV->execute([$viewId, $tenantId]);
    $viewCust = $stmtV->fetch();

    if ($viewCust) {
        $p10 = substr(preg_replace('/[^0-9]/', '', $viewCust['phone']), -10);
        $pRaw = $viewCust['phone'];
        $pWa = $viewCust['whatsapp'] ?: $viewCust['phone'];

        // Recent orders
        $stmtOrd = $pdo->prepare("SELECT * FROM orders WHERE tenant_id = ? AND (customer_phone = ? OR customer_phone = ? OR customer_phone LIKE ?) ORDER BY id DESC LIMIT 20");
        $stmtOrd->execute([$tenantId, $pRaw, $p10, "%$p10"]);
        $customerOrders = $stmtOrd->fetchAll();

        // Ledger entries
        $stmtLed = $pdo->prepare("SELECT * FROM fixed_customer_ledger WHERE fixed_customer_id = ? AND tenant_id = ? ORDER BY entry_date DESC, id DESC");
        $stmtLed->execute([$viewCust['id'], $tenantId]);
        $customerLedger = $stmtLed->fetchAll();
    }
}

// Flash messages
$flashMsg = $_SESSION['flash_msg'] ?? null;
$flashPass = $_SESSION['flash_pass'] ?? null;
$flashId = $_SESSION['flash_id'] ?? null;
unset($_SESSION['flash_msg'], $_SESSION['flash_pass'], $_SESSION['flash_id']);

$storeSubdomain = htmlspecialchars($tenant['subdomain'] ?? 'beltola');
$host = $_SERVER['HTTP_HOST'] ?? 'localhost:8000';
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$customerLoginUrl = "$protocol://$host/customer/login.php?store=$storeSubdomain";
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Fixed Customers — <?= htmlspecialchars($tenant['name']) ?></title>
<meta name="theme-color" content="#4A141C">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=Work+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/admin/assets/admin.css">
<style>
.stat-card{background:var(--paper-2);padding:14px 20px;border-radius:12px;display:inline-block;border:1px solid var(--steel);}
.stat-card .num{font-family:'Fraunces',serif;font-size:1.6rem;font-weight:700;}
.stat-card .label{font-size:.78rem;font-weight:600;color:var(--charcoal-soft);text-transform:uppercase;letter-spacing:.04em;margin-top:2px;}
.btn-green{background:#3E6650;color:#fff;border:none;}
.btn-green:hover{background:#325441;color:#fff;}
</style>
</head>
<body>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="brand">🛒 <?= htmlspecialchars($tenant['name']) ?></div>
    <a href="/admin/dashboard.php" class="">📊 Dashboard</a>
    <a href="/admin/orders.php" class="">📋 Orders <span class="nav-badge" id="sidebarOrdersBadge" style="display:<?= $countActiveOrders > 0 ? 'inline-flex' : 'none' ?>;"><?= $countActiveOrders ?></span></a>
    <a href="/admin/bills.php" class="">🧾 All Bills</a>
    <a href="/admin/menu.php" class="">🛍️ Products</a>
    <a href="/admin/groups.php" class="">🗂️ Category Groups</a>
    <a href="/admin/sections.php" class="">✨ Home Sections</a>
    <a href="/admin/footer_links.php" class="">🔗 Footer Links</a>
    <a href="/admin/agents.php" class="">🛵 Delivery Agents</a>
    <a href="/admin/agent_claims.php" class="">💰 Agent Payouts <span class="nav-badge" id="sidebarClaimsBadge" style="display:<?= $countPendingClaims > 0 ? 'inline-flex' : 'none' ?>;"><?= $countPendingClaims ?></span></a>
    <a href="/admin/fixed_customers.php" class="active">🏷️ Fixed Customers</a>
    <a href="/admin/couriers.php" class="">📦 Couriers</a>
    <a href="/admin/offers.php" class="">🎁 Offers &amp; Coupons</a>
    <a href="/admin/users.php" class="">👤 Users &amp; Sessions</a>
    <a href="/admin/settings.php" class="">⚙️ Settings</a>
    <div class="logout"><a href="/admin/logout.php">↩ Log out</a></div>
  </aside>

  <div class="main">
    <div class="topbar">
      <button class="menu-toggle" onclick="document.getElementById('sidebar').classList.toggle('open')">☰</button>
      <h2 style="font-size:1.05rem;">Fixed Customers</h2>
      <div style="display:flex;align-items:center;gap:10px;">
        <a href="/?store_id=<?= (int)$tenantId ?>" target="_blank" rel="noopener" class="view-site-link" title="Preview listing inside unified Aapnastore marketplace">🛍️<span> View on Aapnastore ↗</span></a>
        <button class="sound-toggle" id="soundToggle" title="Toggle new-order sound alerts">🔊</button>
        <div class="notif-wrap">
          <button class="notif-bell" id="notifBell" title="Notifications" aria-label="Notifications">
            🔔<span class="notif-badge" id="notifBadge" style="display:none;">0</span>
          </button>
          <div class="notif-panel" id="notifPanel">
            <div class="notif-panel-head">
              <span>Notifications</span>
              <button type="button" id="notifMarkAll">Mark all read</button>
            </div>
            <div class="notif-panel-list" id="notifList">
              <div class="notif-empty">Loading…</div>
            </div>
          </div>
        </div>
        <span class="muted"><?= htmlspecialchars($user['username']) ?> · <?= htmlspecialchars(ucfirst($user['role'])) ?></span>
      </div>
    </div>

    <div class="content">

      <?php if ($flashMsg): ?>
        <div class="card" style="background:#e7f3ea;border:1px solid #3E6650;color:#225533;padding:12px 16px;border-radius:10px;margin-bottom:14px;font-weight:600;">
          <?= htmlspecialchars($flashMsg) ?>
        </div>
      <?php endif; ?>

      <?php if ($flashPass && $viewCust): ?>
        <?php
          $waPhone = preg_replace('/[^0-9]/', '', $viewCust['whatsapp'] ?: $viewCust['phone']);
          $msgText = "Hi " . $viewCust['name'] . ", your login account for " . $tenant['name'] . " is ready!\n\nWebsite: " . $customerLoginUrl . "\nUsername: " . substr($waPhone, -10) . "\nPassword: " . $flashPass . "\n\nYou can now place orders on account and view your statement.";
        ?>
        <div class="card" style="border:1.5px solid var(--gold);background:#fff9ee;margin-bottom:14px;">
          <h3 style="color:var(--maroon);margin-bottom:6px;">🎉 Login account ready</h3>
          <p>Username: <strong class="mono"><?= htmlspecialchars(substr($waPhone, -10)) ?></strong> | Password: <strong class="mono" style="font-size:1.1rem;color:var(--maroon);"><?= htmlspecialchars($flashPass) ?></strong></p>
          <div style="margin-top:10px;">
            <a class="btn btn-wa btn-sm" href="https://wa.me/<?= $waPhone ?>?text=<?= urlencode($msgText) ?>" target="_blank">📲 Send credentials to customer via WhatsApp</a>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($viewCust): ?>
        <!-- Customer Detail / Khata Ledger View -->
        <a href="/admin/fixed_customers.php" class="muted">&larr; All fixed customers</a>
        
        <div class="card" style="margin-top:14px;">
          <div style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:10px;">
            <div>
              <h3><?= htmlspecialchars($viewCust['name']) ?></h3>
              <p class="muted"><?= htmlspecialchars($viewCust['phone']) ?> · <?= htmlspecialchars($viewCust['address'] ?: 'No address specified') ?></p>
            </div>
            <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
              <?php
                $bal = (float)$viewCust['balance'];
                $waPhone = preg_replace('/[^0-9]/', '', $viewCust['whatsapp'] ?: $viewCust['phone']);
                if ($bal == 0) {
                    $waShareText = "Hi " . $viewCust['name'] . ", this is " . $tenant['name'] . ".\nYour account is fully settled. Thank you!";
                } elseif ($bal > 0) {
                    $waShareText = "Hi " . $viewCust['name'] . ", this is " . $tenant['name'] . ".\nYour current balance due is ₹" . number_format($bal, 2) . ". Kindly clear the dues at your convenience. Thank you!";
                } else {
                    $waShareText = "Hi " . $viewCust['name'] . ", this is " . $tenant['name'] . ".\nYou have an advance credit of ₹" . number_format(abs($bal), 2) . " with us. Thank you!";
                }
              ?>
              <div class="stat-card" style="text-align:center;">
                <?php if ($bal == 0): ?>
                  <div class="num" style="color:#3E6650;">₹0.00</div>
                  <div class="label">Settled / advance</div>
                <?php elseif ($bal > 0): ?>
                  <div class="num" style="color:var(--maroon);">₹<?= number_format($bal, 2) ?></div>
                  <div class="label">Due</div>
                <?php else: ?>
                  <div class="num" style="color:#3E6650;">₹<?= number_format(abs($bal), 2) ?></div>
                  <div class="label">Advance</div>
                <?php endif; ?>
              </div>
              <a class="btn btn-wa" href="https://wa.me/<?= $waPhone ?>?text=<?= urlencode($waShareText) ?>" target="_blank">📤 Share balance</a>
            </div>
          </div>
        </div>

        <div class="card">
          <h3>Login account</h3>
          <p class="muted">Username: <span class="mono"><?= htmlspecialchars(substr($viewCust['phone'], -10)) ?></span> — customer orders at <span class="mono"><?= htmlspecialchars($customerLoginUrl) ?></span></p>
          <a class="btn btn-primary" href="/admin/fixed_customers_action.php?do=regenerate_password&id=<?= $viewCust['id'] ?>" onclick="return confirm('Generate a new password? The old one will stop working.')">🔑 Regenerate password</a>
        </div>

        <div class="card">
          <h3>Edit customer details</h3>
          <form method="post" action="/admin/fixed_customers_action.php" class="form-row" style="margin-top:10px;">
            <input type="hidden" name="do" value="update_customer">
            <input type="hidden" name="id" value="<?= $viewCust['id'] ?>">
            <div><label>Name</label><input type="text" name="name" value="<?= htmlspecialchars($viewCust['name']) ?>" required></div>
            <div><label>Phone</label><input type="text" name="phone" value="<?= htmlspecialchars($viewCust['phone']) ?>" required></div>
            <div><label>WhatsApp (if different from phone)</label><input type="text" name="whatsapp" value="<?= htmlspecialchars($viewCust['whatsapp'] ?: $viewCust['phone']) ?>" placeholder="919876543210"></div>
            <div><label>Delivery address</label><input type="text" name="address" value="<?= htmlspecialchars($viewCust['address'] ?: '') ?>"></div>
            <div style="grid-column:1/-1;"><button class="btn btn-primary" type="submit">Save</button></div>
          </form>
        </div>

        <div class="card">
          <div class="form-row">
            <form method="post" action="/admin/fixed_customers_action.php">
              <input type="hidden" name="do" value="add_charge">
              <input type="hidden" name="fixed_customer_id" value="<?= $viewCust['id'] ?>">
              <label>Add charge</label>
              <input type="number" step="0.01" name="amount" value="" required placeholder="0.00">
              <label>Note</label><input type="text" name="note" placeholder="e.g. Milk &amp; grocery weekly bill">
              <label>Date</label><input type="date" name="entry_date" value="<?= date('Y-m-d') ?>">
              <button class="btn btn-primary" style="margin-top:10px;" type="submit">Add charge</button>
            </form>
            <form method="post" action="/admin/fixed_customers_action.php">
              <input type="hidden" name="do" value="add_payment">
              <input type="hidden" name="fixed_customer_id" value="<?= $viewCust['id'] ?>">
              <label>Add payment received</label>
              <input type="number" step="0.01" name="amount" value="" required placeholder="0.00">
              <label>Note</label><input type="text" name="note" placeholder="e.g. Paid via UPI">
              <label>Date</label><input type="date" name="entry_date" value="<?= date('Y-m-d') ?>">
              <button class="btn btn-green" style="margin-top:10px;" type="submit">Add payment</button>
            </form>
          </div>
        </div>

        <div class="card">
          <h3>Recent orders</h3>
          <div class="table-wrap">
          <table>
            <thead><tr><th>Order</th><th>Date</th><th>Items total</th><th>Status</th><th>Payment</th></tr></thead>
            <tbody>
              <?php if (empty($customerOrders)): ?>
                <tr><td colspan="5" class="muted" style="text-align:center;padding:20px;">No orders yet.</td></tr>
              <?php else: ?>
                <?php foreach ($customerOrders as $ord): ?>
                  <tr>
                    <td><a href="/admin/bill.php?code=<?= urlencode($ord['order_code']) ?>" target="_blank" class="mono"><?= htmlspecialchars($ord['order_code']) ?></a></td>
                    <td><?= date('d M, h:i A', strtotime($ord['created_at'])) ?></td>
                    <td>₹<?= number_format((float)$ord['total_amount'], 2) ?></td>
                    <td><span class="badge" style="background:#3E6650;"><?= htmlspecialchars(ucfirst($ord['order_status'] ?? 'active')) ?></span></td>
                    <td><?= htmlspecialchars(ucfirst($ord['payment_method'] ?? 'Khata')) ?> (<?= htmlspecialchars(ucfirst($ord['payment_status'] ?? 'pending')) ?>)</td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
          </div>
        </div>

        <div class="card" style="padding:0;">
          <div class="table-wrap">
          <table>
            <thead><tr><th>Date</th><th>Type</th><th>Note</th><th>Amount</th><th>Actions</th></tr></thead>
            <tbody>
              <?php if (empty($customerLedger)): ?>
                <tr><td colspan="5" class="muted" style="text-align:center;padding:20px;">No entries yet.</td></tr>
              <?php else: ?>
                <?php foreach ($customerLedger as $entry): ?>
                  <tr>
                    <td><?= htmlspecialchars($entry['entry_date']) ?></td>
                    <td>
                      <?php if ($entry['type'] === 'charge'): ?>
                        <span class="badge" style="background:var(--maroon);">Charge</span>
                      <?php else: ?>
                        <span class="badge" style="background:#3E6650;">Payment</span>
                      <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars($entry['note'] ?: '—') ?></td>
                    <td class="mono" style="font-weight:600;color:<?= $entry['type'] === 'charge' ? 'var(--maroon)' : '#3E6650' ?>;">
                      <?= $entry['type'] === 'charge' ? '+' : '-' ?>₹<?= number_format((float)$entry['amount'], 2) ?>
                    </td>
                    <td class="actions">
                      <a class="btn btn-danger btn-sm" href="/admin/fixed_customers_action.php?do=delete_entry&entry_id=<?= $entry['id'] ?>&id=<?= $viewCust['id'] ?>" onclick="return confirm('Delete this ledger entry?')">Delete</a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
          </div>
        </div>

      <?php else: ?>
        <!-- Main Fixed Customers List View -->
        <?php if (!empty($pending)): ?>
          <div class="card" style="border:1.5px solid var(--gold);">
            <h3>🔔 Pending registrations (<?= count($pending) ?>)</h3>
            <div class="table-wrap" style="margin-top:10px;">
            <table>
              <thead><tr><th>Name</th><th>WhatsApp</th><th>Address</th><th>Requested plan</th><th>Actions</th></tr></thead>
              <tbody>
                <?php foreach ($pending as $p): ?>
                  <tr>
                    <td><?= htmlspecialchars($p['name']) ?></td>
                    <td><?= htmlspecialchars($p['whatsapp'] ?: $p['phone']) ?></td>
                    <td><?= htmlspecialchars($p['address'] ?: '—') ?></td>
                    <td><?= htmlspecialchars($p['requested_plan'] ?: '—') ?></td>
                    <td class="actions">
                      <a class="btn btn-primary btn-sm" href="/admin/fixed_customers_action.php?do=approve&id=<?= $p['id'] ?>">✅ Approve &amp; create login</a>
                      <a class="btn btn-danger btn-sm" href="/admin/fixed_customers_action.php?do=delete&id=<?= $p['id'] ?>" onclick="return confirm('Reject and delete this request?')">Reject</a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
            </div>
          </div>
        <?php endif; ?>

        <div class="card">
          <h3>Add fixed customer</h3>
          <form method="post" action="/admin/fixed_customers_action.php" class="form-row" style="margin-top:10px;">
            <input type="hidden" name="do" value="add">
            <div><label>Name</label><input type="text" name="name" required placeholder="e.g. Pranab Das"></div>
            <div><label>Phone</label><input type="text" name="phone" required placeholder="919854011223"></div>
            <div><label>WhatsApp (if different from phone)</label><input type="text" name="whatsapp" placeholder="919854011223"></div>
            <div><label>Delivery address</label><input type="text" name="address" placeholder="e.g. Beltola, Guwahati"></div>
            <div class="checkbox-row" style="grid-column:1/-1;display:flex;align-items:center;gap:6px;">
              <input type="checkbox" name="create_login" id="cl" checked>
              <label for="cl" style="margin:0;">Create a login account right away</label>
            </div>
            <div style="grid-column:1/-1;"><button class="btn btn-primary" type="submit">Add customer</button></div>
          </form>
        </div>

        <div class="card" style="padding:0;">
          <div class="table-wrap">
          <table>
            <thead><tr><th>Name</th><th>Phone</th><th>Login</th><th>Active</th><th>Actions</th></tr></thead>
            <tbody>
              <?php if (empty($approved)): ?>
                <tr><td colspan="5" class="muted" style="text-align:center;padding:24px;">No approved fixed customers yet.</td></tr>
              <?php else: ?>
                <?php foreach ($approved as $c): ?>
                  <tr>
                    <td><?= htmlspecialchars($c['name']) ?></td>
                    <td><?= htmlspecialchars($c['phone']) ?></td>
                    <td><span class="mono"><?= htmlspecialchars(substr($c['phone'], -10)) ?></span></td>
                    <td>
                      <?php if (($c['is_active'] ?? 1) == 1): ?>
                        <a href="/admin/fixed_customers_action.php?do=toggle&id=<?= $c['id'] ?>" class="badge" style="background:#3E6650;text-decoration:none;">Active</a>
                      <?php else: ?>
                        <a href="/admin/fixed_customers_action.php?do=toggle&id=<?= $c['id'] ?>" class="badge" style="background:#B5402A;text-decoration:none;">Inactive</a>
                      <?php endif; ?>
                    </td>
                    <td class="actions">
                      <a class="btn btn-ghost btn-sm" href="/admin/fixed_customers.php?view=<?= $c['id'] ?>">View</a>
                      <a class="btn btn-danger btn-sm" href="/admin/fixed_customers_action.php?do=delete&id=<?= $c['id'] ?>" onclick="return confirm('Delete this customer and their ledger?')">Delete</a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
          </div>
        </div>
      <?php endif; ?>

    </div>
  </div>
</div>

<nav class="bottom-nav">
  <a href="/admin/dashboard.php" class=""><span>📊</span>Dashboard</a>
  <a href="/admin/orders.php" class="">
    <span style="position:relative;">📋<span class="nav-badge" id="bottomNavOrdersBadge" style="position:absolute;top:-6px;right:-10px;display:<?= $countActiveOrders > 0 ? 'inline-flex' : 'none' ?>;"><?= $countActiveOrders ?></span></span>Orders
  </a>
  <a href="/admin/bills.php" class=""><span>🧾</span>Bills</a>
  <a href="/admin/menu.php" class=""><span>🛍️</span>Products</a>
  <a href="/admin/settings.php" class=""><span>⚙️</span>Settings</a>
</nav>

<script>
window.NOTIFY_CONFIG = {
  mode: 'admin',
  countsUrl: "/admin/order_counts.php",
  notificationsUrl: "/admin/notifications_ajax.php",
  billUrl: "/admin/bill.php",
  soundUrl: "/assets/sounds/new_order.wav",
  initialNew: <?= $countActiveOrders ?>
};
</script>
<script src="/admin/assets/admin.js?v=3"></script>
</body>
</html>
