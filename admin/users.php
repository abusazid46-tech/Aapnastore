<?php
/**
 * Aapnastore - Users & Sessions Management
 * 1:1 Pixel-Perfect Replica of CloudShop users.php
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_login(['admin']);
$pdo = get_db();
$tenantId = (int)$user['tenant_id'];

// Tenant settings
$stmtT = $pdo->prepare("SELECT * FROM tenants WHERE id = ?");
$stmtT->execute([$tenantId]);
$tenant = $stmtT->fetch();

try { $pdo->exec("ALTER TABLE users ADD COLUMN is_active INTEGER DEFAULT 1"); } catch (Exception $e) {}

// Ensure current session exists in sessions table
$currentSessionRowId = (int)($user['session_row_id'] ?? 0);
if ($currentSessionRowId <= 0) {
    $sessId = session_id();
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $stmtFind = $pdo->prepare("SELECT id FROM sessions WHERE tenant_id = ? AND user_id = ? AND session_id = ? AND is_revoked = 0 LIMIT 1");
    $stmtFind->execute([$tenantId, $user['id'], $sessId]);
    $existing = $stmtFind->fetch();
    if ($existing) {
        $currentSessionRowId = (int)$existing['id'];
    } else {
        $stmtInsert = $pdo->prepare("INSERT INTO sessions (tenant_id, user_id, session_token, session_id, ip_address, user_agent, logged_in_at, last_seen_at, is_revoked) VALUES (?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, 0)");
        $stmtInsert->execute([$tenantId, $user['id'], $sessId, $sessId, $ip, $ua]);
        $currentSessionRowId = (int)$pdo->lastInsertId();
    }
    $_SESSION['galamaal_user']['session_row_id'] = $currentSessionRowId;
}

// Fetch users
$stmtU = $pdo->prepare("SELECT * FROM users WHERE tenant_id = ? ORDER BY id ASC");
$stmtU->execute([$tenantId]);
$users = $stmtU->fetchAll(PDO::FETCH_ASSOC);

// Fetch active sessions in last 30 days
$stmtSessions = $pdo->prepare("SELECT s.*, u.username, u.role 
                               FROM sessions s 
                               LEFT JOIN users u ON s.user_id = u.id 
                               WHERE s.tenant_id = ? AND s.is_revoked = 0 
                                 AND s.last_seen_at >= datetime('now', '-30 days') 
                               ORDER BY s.last_seen_at DESC, s.id DESC");
$stmtSessions->execute([$tenantId]);
$activeSessions = $stmtSessions->fetchAll(PDO::FETCH_ASSOC);

// Sidebar badges
$stmtOrdersCount = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE tenant_id = ? AND order_status IN ('new', 'accepted', 'ready', 'out_for_delivery')");
$stmtOrdersCount->execute([$tenantId]);
$countActiveOrders = (int)$stmtOrdersCount->fetchColumn();

$stmtClaimsCount = $pdo->prepare("SELECT COUNT(*) FROM agent_claims WHERE tenant_id = ? AND status = 'pending'");
$stmtClaimsCount->execute([$tenantId]);
$countPendingClaims = (int)$stmtClaimsCount->fetchColumn();

function time_ago_str($datetime) {
    if (!$datetime) return '—';
    $time = is_numeric($datetime) ? (int)$datetime : strtotime($datetime);
    $diff = time() - $time;
    if ($diff < 60) return 'just now';
    if ($diff < 3600) return floor($diff / 60) . 'm ago';
    if ($diff < 86400) return floor($diff / 3600) . 'h ago';
    if ($diff < 2592000) return floor($diff / 86400) . 'd ago';
    return date('d M Y', $time);
}

function format_role_str($role) {
    switch ($role) {
        case 'admin': return 'Admin (full access)';
        case 'manager': return 'Manager (items + billing)';
        case 'user': default: return 'User (billing only)';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Users &amp; Sessions — <?= htmlspecialchars($tenant['name']) ?></title>
<meta name="theme-color" content="#4A141C">
<link rel="apple-touch-icon" href="/admin/apple-touch-icon.png">
<link rel="icon" href="/favicon.ico">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=Work+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/admin/assets/admin.css">
</head>
<body>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="brand">🛒 <?= htmlspecialchars($tenant['name']) ?></div>
    <?php $sParam = '?store=' . urlencode($tenant['subdomain']); ?>
    <a href="/admin/dashboard.php<?= $sParam ?>" class="">📊 Dashboard</a>
    <a href="/admin/orders.php<?= $sParam ?>" class="">📋 Orders <span class="nav-badge" id="sidebarOrdersBadge" style="display:<?= $countActiveOrders > 0 ? 'inline-flex' : 'none' ?>;"><?= $countActiveOrders ?></span></a>
    <a href="/admin/bills.php<?= $sParam ?>" class="">🧾 All Bills</a>
    <a href="/admin/menu.php<?= $sParam ?>" class="">🛍️ Products</a>
    <a href="/admin/groups.php<?= $sParam ?>" class="">🗂️ Category Groups</a>
    <a href="/admin/sections.php<?= $sParam ?>" class="">✨ Home Sections</a>
    <a href="/admin/footer_links.php<?= $sParam ?>" class="">🔗 Footer Links</a>
    <a href="/admin/agents.php<?= $sParam ?>" class="">🛵 Delivery Agents</a>
    <a href="/admin/agent_claims.php<?= $sParam ?>" class="">💰 Agent Payouts <span class="nav-badge" style="display:<?= $countPendingClaims > 0 ? 'inline-flex' : 'none' ?>;"><?= $countPendingClaims ?></span></a>
    <a href="/admin/fixed_customers.php<?= $sParam ?>" class="">🏷️ Fixed Customers</a>
    <a href="/admin/couriers.php<?= $sParam ?>" class="">📦 Couriers</a>
    <a href="/admin/offers.php<?= $sParam ?>" class="">🎁 Offers &amp; Coupons</a>
    <a href="/admin/users.php<?= $sParam ?>" class="active">👤 Users &amp; Sessions</a>
    <a href="/admin/settings.php<?= $sParam ?>" class="">⚙️ Settings</a>
    <div class="logout"><a href="/admin/logout.php<?= $sParam ?>">↩ Log out</a></div>
  </aside>

  <div class="main">
    <div class="topbar">
      <button class="menu-toggle" onclick="document.getElementById('sidebar').classList.toggle('open')">☰</button>
      <h2 style="font-size:1.05rem;">Users &amp; Sessions</h2>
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

      <div class="card">
        <p class="muted" style="margin:0;">
          <strong>User</strong> — billing/orders only, can't add or change items.
          <strong>Manager</strong> — billing/orders + can add and change categories, groups and items.
          <strong>Admin</strong> — full access, including Settings, Agents, Offers and this page.
        </p>
      </div>

      <div class="card">
        <h3>Add a login</h3>
        <form method="post" action="/admin/users_action.php" class="form-row" style="margin-top:10px;">
          <input type="hidden" name="do" value="add">
          <div><label>Username</label><input type="text" name="username" required placeholder="e.g. cashier1"></div>
          <div><label>Password</label><input type="password" name="password" required minlength="6" placeholder="••••••"></div>
          <div><label>Role</label>
            <select name="role">
              <option value="user">User — billing only</option>
              <option value="manager">Manager — items + billing</option>
              <option value="admin">Admin — full access</option>
            </select>
          </div>
          <div style="grid-column:1/-1;"><button class="btn btn-primary" type="submit">Add login</button></div>
        </form>
      </div>

      <div class="card" style="padding:0;">
        <div class="table-wrap">
        <table>
          <thead><tr><th>Username</th><th>Role</th><th>Active</th><th>Reset password</th><th>Actions</th></tr></thead>
          <tbody>
            <?php foreach ($users as $u): ?>
              <tr>
                <td class="mono">
                  <?= htmlspecialchars($u['username']) ?>
                  <?php if ((int)$u['id'] === (int)$user['id']): ?>
                    <span class="muted">(you)</span>
                  <?php endif; ?>
                </td>
                <td>
                  <form method="post" action="/admin/users_action.php" style="display:flex;gap:6px;align-items:center;">
                    <input type="hidden" name="do" value="update">
                    <input type="hidden" name="id" value="<?= $u['id'] ?>">
                    <select name="role" style="width:150px;">
                      <option value="user" <?= $u['role'] === 'user' ? 'selected' : '' ?>>User</option>
                      <option value="manager" <?= $u['role'] === 'manager' ? 'selected' : '' ?>>Manager</option>
                      <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                    </select>
                    <label style="font-size:.78rem;font-weight:400;display:flex;gap:5px;align-items:center;">
                      <input type="checkbox" name="active" <?= ($u['is_active'] ?? 1) == 1 ? 'checked' : '' ?> style="width:auto;">Active
                    </label>
                    <button class="btn btn-ghost btn-sm" type="submit">Save</button>
                  </form>
                </td>
                <td>
                  <?php if (($u['is_active'] ?? 1) == 1): ?>
                    <span class="badge" style="background:#3E6650;color:#fff;">Active</span>
                  <?php else: ?>
                    <span class="badge" style="background:#B5402A;color:#fff;">Inactive</span>
                  <?php endif; ?>
                </td>
                <td>
                  <form method="post" action="/admin/users_action.php" style="display:flex;gap:6px;" onsubmit="return this.password.value.length>=6 || confirm('Password must be at least 6 characters. Try again.') && false;">
                    <input type="hidden" name="do" value="reset_password">
                    <input type="hidden" name="id" value="<?= $u['id'] ?>">
                    <input type="password" name="password" placeholder="New password" minlength="6" style="width:140px;">
                    <button class="btn btn-ghost btn-sm" type="submit">Reset</button>
                  </form>
                </td>
                <td class="actions">
                  <?php if ((int)$u['id'] !== (int)$user['id']): ?>
                    <form method="post" action="/admin/users_action.php" onsubmit="return confirm('Delete this login?')" style="display:inline;">
                      <input type="hidden" name="do" value="delete">
                      <input type="hidden" name="id" value="<?= $u['id'] ?>">
                      <button class="btn btn-danger btn-sm" type="submit">Delete</button>
                    </form>
                  <?php else: ?>
                    <span class="muted">—</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        </div>
      </div>

      <!-- 🔐 Session Control Block -->
      <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
          <h3 style="margin:0;">🔐 Session control</h3>
          <form method="post" action="/admin/users_action.php" onsubmit="return confirm('Log out every other active session? You will stay logged in on this device.')">
            <input type="hidden" name="do" value="revoke_all_others">
            <button class="btn btn-ghost btn-sm" type="submit">Log out all other sessions</button>
          </form>
        </div>
        <p class="muted" style="margin:6px 0 10px;">Active logins across all devices in the last 30 days. Log out any device you don't recognise.</p>
        <div class="table-wrap">
        <table>
          <thead><tr><th>User</th><th>Role</th><th>IP address</th><th>Device</th><th>Logged in</th><th>Last seen</th><th>Actions</th></tr></thead>
          <tbody>
            <?php foreach ($activeSessions as $s): ?>
              <?php $isCurrent = ((int)$s['id'] === $currentSessionRowId); ?>
              <tr <?= $isCurrent ? 'style="background:var(--paper-2);"' : '' ?>>
                <td>
                  <?= htmlspecialchars($s['username'] ?? 'User') ?>
                  <?php if ($isCurrent): ?>
                    <span class="muted">(this device)</span>
                  <?php endif; ?>
                </td>
                <td><?= htmlspecialchars(format_role_str($s['role'] ?? 'user')) ?></td>
                <td class="mono"><?= htmlspecialchars($s['ip_address'] ?: '127.0.0.1') ?></td>
                <td style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:.78rem;" title="<?= htmlspecialchars($s['user_agent'] ?? '') ?>">
                  <?= htmlspecialchars($s['user_agent'] ?: 'Standard Browser') ?>
                </td>
                <td><?= htmlspecialchars(time_ago_str($s['logged_in_at'])) ?></td>
                <td><?= htmlspecialchars(time_ago_str($s['last_seen_at'])) ?></td>
                <td class="actions">
                  <?php if ($isCurrent): ?>
                    <span class="muted">Current</span>
                  <?php else: ?>
                    <form method="post" action="/admin/users_action.php" onsubmit="return confirm('Log out this session?')">
                      <input type="hidden" name="do" value="revoke_session">
                      <input type="hidden" name="session_row_id" value="<?= $s['id'] ?>">
                      <button class="btn btn-danger btn-sm" type="submit">Log out</button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        </div>
      </div>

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
