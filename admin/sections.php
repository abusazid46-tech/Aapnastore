<?php
/**
 * Aapnastore - Home Sections Shelf Manager (Exact match with CloudShop sections.php)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_login(['admin', 'manager']);
$pdo = get_db();
$tenantId = $user['tenant_id'];

// Tenant settings
$stmtT = $pdo->prepare("SELECT * FROM tenants WHERE id = ?");
$stmtT->execute([$tenantId]);
$tenant = $stmtT->fetch();

try { $pdo->exec("ALTER TABLE home_sections ADD COLUMN product_ids TEXT DEFAULT ''"); } catch (Exception $e) {}

// Fetch home sections
$stmtS = $pdo->prepare("SELECT * FROM home_sections WHERE tenant_id = ? ORDER BY id ASC");
$stmtS->execute([$tenantId]);
$sections = $stmtS->fetchAll();

// Auto-seed if empty
if (empty($sections)) {
    $defaults = [
        ['🆕', 'New Arrivals'],
        ['🔥', (!empty($tenant['city']) ? $tenant['city'] . ' Bestsellers' : 'Top Bestsellers')],
        ['🌾', 'Featured Specials'],
        ['⚡', 'Deal of the Day']
    ];
    foreach ($defaults as $d) {
        $pdo->prepare("INSERT INTO home_sections (tenant_id, icon, title, is_active, product_ids) VALUES (?, ?, ?, 1, '')")
            ->execute([$tenantId, $d[0], $d[1]]);
    }
    header("Location: /admin/sections.php");
    exit;
}

// Fetch all available products
$stmtP = $pdo->prepare("SELECT id, name, price FROM products WHERE tenant_id = ? AND is_available = 1 ORDER BY name ASC");
$stmtP->execute([$tenantId]);
$allProducts = $stmtP->fetchAll();

$allItemsJs = [];
$productsById = [];
foreach ($allProducts as $p) {
    $allItemsJs[] = ['id' => (int)$p['id'], 'name' => $p['name']];
    $productsById[$p['id']] = $p;
}

// Dynamic badge counts
$stmtActiveCount = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE tenant_id = ? AND order_status IN ('new', 'accepted', 'ready', 'out_for_delivery')");
$stmtActiveCount->execute([$tenantId]);
$countActive = (int)$stmtActiveCount->fetchColumn();

$stmtClaimsCount = $pdo->prepare("SELECT COUNT(*) FROM agent_claims WHERE tenant_id = ? AND status = 'pending'");
$stmtClaimsCount->execute([$tenantId]);
$countClaims = (int)$stmtClaimsCount->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Home Sections — <?= htmlspecialchars($tenant['name']) ?></title>
<meta name="theme-color" content="#4A141C">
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
    <a href="/admin/orders.php<?= $sParam ?>" class="">📋 Orders <span class="nav-badge" id="sidebarOrdersBadge" style="<?= $countActive > 0 ? 'display:inline-flex;' : 'display:none;' ?>"><?= $countActive ?></span></a>
    <a href="/admin/bills.php<?= $sParam ?>" class="">🧾 All Bills</a>
    <a href="/admin/menu.php<?= $sParam ?>" class="">🛍️ Products</a>
    <a href="/admin/groups.php<?= $sParam ?>" class="">🗂️ Category Groups</a>
    <a href="/admin/sections.php<?= $sParam ?>" class="active">✨ Home Sections</a>
    <a href="/admin/footer_links.php<?= $sParam ?>" class="">🔗 Footer Links</a>
    <a href="/admin/agents.php<?= $sParam ?>" class="">🛵 Delivery Agents</a>
    <a href="/admin/agent_claims.php<?= $sParam ?>" class="">💰 Agent Payouts <span class="nav-badge" style="<?= $countClaims > 0 ? 'display:inline-flex;' : 'display:none;' ?>"><?= $countClaims ?></span></a>
    <a href="/admin/fixed_customers.php<?= $sParam ?>" class="">🏷️ Fixed Customers</a>
    <a href="/admin/couriers.php<?= $sParam ?>" class="">📦 Couriers</a>
    <a href="/admin/offers.php<?= $sParam ?>" class="">🎁 Offers &amp; Coupons</a>
    <a href="/admin/users.php<?= $sParam ?>" class="">👤 Users &amp; Sessions</a>
    <a href="/admin/settings.php<?= $sParam ?>" class="">⚙️ Settings</a>
    <div class="logout"><a href="/admin/logout.php<?= $sParam ?>">↩ Log out</a></div>
  </aside>

  <div class="main">
    <div class="topbar">
      <button class="menu-toggle" onclick="document.getElementById('sidebar').classList.toggle('open')">☰</button>
      <h2 style="font-size:1.05rem;">Home Sections</h2>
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
          These show up as horizontally-scrolling shelves on your homepage (New Arrivals, Featured, Combos, Best Selling, etc).
          A section only appears on the site once you've added at least one available item to it.
        </p>
      </div>

      <div class="card">
        <h3>Add a custom section</h3>
        <form method="post" action="/admin/sections_action.php" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;margin-top:10px;">
          <input type="hidden" name="do" value="add_section">
          <div style="flex:1;min-width:200px;"><label>Section title</label><input type="text" name="title" required placeholder="e.g. Monsoon Picks"></div>
          <div><label>Icon (emoji)</label><input type="text" name="icon" placeholder="🌧️" style="width:80px;text-align:center;"></div>
          <button class="btn btn-primary" type="submit">Add section</button>
        </form>
      </div>

      <?php foreach ($sections as $sec): ?>
        <?php 
          $secIds = array_filter(array_map('trim', explode(',', $sec['product_ids'] ?? '')));
        ?>
        <div class="card">
          <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;flex-wrap:wrap;">
            <form method="post" action="/admin/sections_action.php" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;flex:1;min-width:280px;">
              <input type="hidden" name="do" value="update_section">
              <input type="hidden" name="id" value="<?= $sec['id'] ?>">
              <input type="text" name="icon" value="<?= htmlspecialchars($sec['icon']) ?>" style="width:56px;text-align:center;font-size:1.1rem;">
              <input type="text" name="title" value="<?= htmlspecialchars($sec['title']) ?>" style="font-family:'Fraunces',serif;font-size:1.05rem;font-weight:600;color:var(--maroon-dark);min-width:180px;flex:1;">
              <label style="font-size:.8rem;font-weight:400;display:flex;gap:5px;align-items:center;">
                <input type="checkbox" name="active" <?= $sec['is_active'] ? 'checked' : '' ?>>Show on site
              </label>
              <button class="btn btn-ghost btn-sm" type="submit">Save</button>
            </form>
            <form method="post" action="/admin/sections_action.php" onsubmit="return confirm('Delete this section?')">
              <input type="hidden" name="do" value="delete_section">
              <input type="hidden" name="id" value="<?= $sec['id'] ?>">
              <button class="btn btn-danger btn-sm" type="submit">Delete section</button>
            </form>
          </div>

          <p class="muted" style="margin:12px 0 6px;">Type an item name and press <strong>Enter</strong> (or pick a suggestion) to add it to <strong><?= htmlspecialchars($sec['title']) ?></strong>.</p>

          <form method="post" action="/admin/sections_action.php" class="tag-picker" data-section="<?= $sec['id'] ?>">
            <input type="hidden" name="do" value="set_items">
            <input type="hidden" name="section_id" value="<?= $sec['id'] ?>">
            <div class="tag-picker-chips" id="chips-<?= $sec['id'] ?>">
              <?php foreach ($secIds as $sid): ?>
                <?php if (isset($productsById[$sid])): ?>
                  <span class="tag-chip" data-id="<?= $sid ?>">
                    <?= htmlspecialchars($productsById[$sid]['name']) ?>
                    <button type="button" class="tag-chip-remove" aria-label="Remove">✕</button>
                    <input type="hidden" name="item_ids[]" value="<?= $sid ?>">
                  </span>
                <?php endif; ?>
              <?php endforeach; ?>
            </div>
            <div class="tag-picker-input-row">
              <input type="text" class="tag-picker-input" placeholder="Search an item and press Enter…" autocomplete="off" list="allItemsList">
              <button class="btn btn-primary btn-sm" type="submit">Save items</button>
            </div>
          </form>
        </div>
      <?php endforeach; ?>

      <datalist id="allItemsList">
        <?php foreach ($allProducts as $p): ?>
          <option value="<?= htmlspecialchars($p['name']) ?>"></option>
        <?php endforeach; ?>
      </datalist>

    </div>
  </div>
</div>

<nav class="bottom-nav">
  <a href="/admin/dashboard.php" class=""><span>📊</span>Dashboard</a>
  <a href="/admin/orders.php" class="">
    <span style="position:relative;">📋<span class="nav-badge" id="bottomNavOrdersBadge" style="position:absolute;top:-6px;right:-10px;<?= $countActive > 0 ? 'display:inline-flex;' : 'display:none;' ?>"><?= $countActive ?></span></span>Orders
  </a>
  <a href="/admin/bills.php" class=""><span>🧾</span>Bills</a>
  <a href="/admin/menu.php" class=""><span>🛍️</span>Products</a>
  <a href="/admin/settings.php" class=""><span>⚙️</span>Settings</a>
</nav>

<script>
const ALL_ITEMS = <?= json_encode($allItemsJs) ?>;

document.querySelectorAll('.tag-picker').forEach(form => {
  const chipsWrap = form.querySelector('.tag-picker-chips');
  const input = form.querySelector('.tag-picker-input');

  function existingIds(){
    return Array.from(chipsWrap.querySelectorAll('.tag-chip')).map(c => c.dataset.id);
  }

  function addChip(item){
    if(existingIds().includes(String(item.id))) return;
    const chip = document.createElement('span');
    chip.className = 'tag-chip';
    chip.dataset.id = item.id;
    chip.innerHTML = item.name + ' <button type="button" class="tag-chip-remove" aria-label="Remove">✕</button>' +
      '<input type="hidden" name="item_ids[]" value="' + item.id + '">';
    chip.querySelector('.tag-chip-remove').addEventListener('click', () => chip.remove());
    chipsWrap.appendChild(chip);
  }

  chipsWrap.querySelectorAll('.tag-chip-remove').forEach(btn => {
    btn.addEventListener('click', () => btn.closest('.tag-chip').remove());
  });

  function findMatch(name){
    const q = name.trim().toLowerCase();
    if(!q) return null;
    return ALL_ITEMS.find(it => it.name.toLowerCase() === q) ||
           ALL_ITEMS.find(it => it.name.toLowerCase().includes(q));
  }

  input.addEventListener('keydown', function(e){
    if(e.key === 'Enter'){
      e.preventDefault();
      const match = findMatch(input.value);
      if(match){ addChip(match); input.value = ''; }
    }
  });
  input.addEventListener('change', function(){
    const match = findMatch(input.value);
    if(match){ addChip(match); input.value = ''; }
  });
});

window.NOTIFY_CONFIG = {
  mode: 'admin',
  countsUrl: "/admin/order_counts.php",
  notificationsUrl: "/admin/notifications_ajax.php",
  billUrl: "/admin/bill.php",
  soundUrl: "/assets/sounds/new_order.wav",
  initialNew: 0
};
</script>
<script src="/admin/assets/admin.js?v=3"></script>
</body>
</html>
