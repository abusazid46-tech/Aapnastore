<?php
/**
 * Aapnastore - Category Groups & Subcategories Manager (Exact match with CloudShop groups.php)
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

// Ensure image_url columns exist
try { $pdo->exec("ALTER TABLE `groups` ADD COLUMN image_url VARCHAR(255) DEFAULT NULL"); } catch (Exception $e) {}
try { $pdo->exec("ALTER TABLE categories ADD COLUMN image_url VARCHAR(255) DEFAULT NULL"); } catch (Exception $e) {}
try { $pdo->exec("ALTER TABLE categories ADD COLUMN gst_rate DECIMAL(5,2) DEFAULT 5.0"); } catch (Exception $e) {}

// Active Group Filter
$currentGroupParam = $_GET['group'] ?? '';
$isUngroupedView = ($currentGroupParam === 'ungrouped' || $currentGroupParam === '-1');
$currentGroupId = !$isUngroupedView && !empty($currentGroupParam) ? (int)$currentGroupParam : 0;
$currentGroup = null;

if ($isUngroupedView) {
    $currentGroup = [
        'id' => 'ungrouped',
        'name' => 'Ungrouped / Other Categories',
        'image_url' => ''
    ];
} elseif ($currentGroupId > 0) {
    $stmtCG = $pdo->prepare("SELECT * FROM `groups` WHERE id = ? AND tenant_id = ?");
    $stmtCG->execute([$currentGroupId, $tenantId]);
    $currentGroup = $stmtCG->fetch();
}

// Check for ungrouped categories
$stmtUngrouped = $pdo->prepare("SELECT COUNT(DISTINCT c.id) as category_count, COUNT(DISTINCT p.id) as product_count 
    FROM categories c 
    LEFT JOIN products p ON p.category_id = c.id 
    WHERE c.tenant_id = ? AND (c.group_id IS NULL OR c.group_id = 0)");
$stmtUngrouped->execute([$tenantId]);
$ungroupedRow = $stmtUngrouped->fetch();
$ungroupedCatCount = (int)($ungroupedRow['category_count'] ?? 0);
$ungroupedProdCount = (int)($ungroupedRow['product_count'] ?? 0);

// Fetch all groups with counts
$sql = "SELECT g.*, 
    COUNT(DISTINCT c.id) as category_count,
    COUNT(DISTINCT p.id) as product_count
    FROM `groups` g
    LEFT JOIN categories c ON c.group_id = g.id
    LEFT JOIN products p ON p.category_id = c.id
    WHERE g.tenant_id = ?
    GROUP BY g.id
    ORDER BY g.sort_order ASC, g.id ASC";
$stmtG = $pdo->prepare($sql);
$stmtG->execute([$tenantId]);
$groups = $stmtG->fetchAll();

// If table is empty, auto-seed defaults
if (empty($groups)) {
    $defaults = [
        ['Daily Essentials & Dairy', 1],
        ['Rice, Dal & Staples', 2],
        ['Tea, Snacks & Beverages', 3],
        ['Fresh Fruits & Vegetables', 4],
        ['Personal Care & Hygiene', 5],
        ['Household & Kitchen', 6]
    ];
    foreach ($defaults as $d) {
        $pdo->prepare("INSERT INTO `groups` (tenant_id, name, sort_order) VALUES (?, ?, ?)")
            ->execute([$tenantId, $d[0], $d[1]]);
    }
    header("Location: /admin/groups.php");
    exit;
}

// Fetch categories for active group or all categories
$catParams = [$tenantId];
$catSql = "SELECT c.*, g.name as group_name, COUNT(DISTINCT p.id) as product_count 
    FROM categories c 
    LEFT JOIN `groups` g ON c.group_id = g.id 
    LEFT JOIN products p ON p.category_id = c.id 
    WHERE c.tenant_id = ?";
if ($currentGroupId > 0) {
    $catSql .= " AND c.group_id = ?";
    $catParams[] = $currentGroupId;
} elseif ($isUngroupedView) {
    $catSql .= " AND (c.group_id IS NULL OR c.group_id = 0)";
}
$catSql .= " GROUP BY c.id ORDER BY c.sort_order ASC, c.id ASC";
$stmtCats = $pdo->prepare($catSql);
$stmtCats->execute($catParams);
$categories = $stmtCats->fetchAll();

// Format JS Arrays
$groupsJs = [];
foreach ($groups as $g) {
    $groupsJs[] = [
        'id' => (int)$g['id'],
        'name' => $g['name'],
        'image' => $g['image_url'] ?: '',
        'cats' => (int)$g['category_count']
    ];
}

$catsJs = [];
foreach ($categories as $c) {
    $catsJs[] = [
        'id' => (int)$c['id'],
        'name' => $c['name'],
        'group_id' => $c['group_id'] ? (int)$c['group_id'] : null,
        'gst' => $c['gst_rate'] !== null ? (float)$c['gst_rate'] : null,
        'image' => $c['image_url'] ?: '',
        'items' => (int)$c['product_count']
    ];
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
<title><?= $currentGroup ? htmlspecialchars($currentGroup['name']) . ' — ' : '' ?>Category Groups — <?= htmlspecialchars($tenant['name']) ?></title>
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
    <a href="/admin/groups.php<?= $sParam ?>" class="active">🗂️ Category Groups</a>
    <a href="/admin/sections.php<?= $sParam ?>" class="">✨ Home Sections</a>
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
      <h2 style="font-size:1.05rem;">Category Groups</h2>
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

      <?php if ($currentGroup): ?>
        <!-- Subcategories inside active group -->
        <div class="page-head">
          <div>
            <h3><a href="/admin/groups.php" style="color:var(--maroon);text-decoration:none;">Category Groups</a> › <?= htmlspecialchars($currentGroup['name']) ?> <span class="muted">· <?= count($categories) ?></span></h3>
            <span class="muted">Categories in this group. Click a category or "Open" to view its whole products or edit settings.</span>
          </div>
          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <?php if (!$isUngroupedView): ?>
              <a href="/admin/menu.php?group=<?= $currentGroup['id'] ?>" class="btn btn-primary" title="Open whole products in this group">🛍️ Open whole products</a>
              <button type="button" class="btn btn-ghost" id="editActiveGroupBtn" data-edit-group="<?= $currentGroup['id'] ?>">✏️ Edit group</button>
            <?php else: ?>
              <a href="/admin/groups.php" class="btn btn-ghost">← All Groups</a>
            <?php endif; ?>
            <button type="button" class="btn btn-primary btn-lg" id="newCatBtn">＋ Add category</button>
          </div>
        </div>

        <div class="card">
          <div class="table-wrap">
          <table class="plist row-link">
            <thead><tr><th>Category</th><th>GST %</th><th>Products</th><th>Actions</th></tr></thead>
            <tbody>
              <?php if (empty($categories)): ?>
                <tr><td colspan="4" class="muted" style="text-align:center;padding:24px;">No categories in this group yet. Click "Add category" above.</td></tr>
              <?php else: ?>
                <?php foreach ($categories as $c): ?>
                  <tr>
                    <td class="clickable" onclick="location.href='/admin/menu.php?cat=<?= $c['id'] ?>'">
                      <div class="gname">
                        <?php if ($c['image_url']): ?>
                          <img class="thumb" src="<?= htmlspecialchars($c['image_url']) ?>" alt="">
                        <?php else: ?>
                          <div class="thumb" style="width:40px;height:40px;border-radius:8px;background:var(--paper-2);display:flex;align-items:center;justify-content:center;">📂</div>
                        <?php endif; ?>
                        <a href="/admin/menu.php?cat=<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></a> <span class="chev">›</span>
                      </div>
                    </td>
                    <td class="num"><?= $c['gst_rate'] !== null ? htmlspecialchars($c['gst_rate']) . '%' : '5%' ?></td>
                    <td class="num"><a href="/admin/menu.php?cat=<?= $c['id'] ?>" style="font-weight:600;color:var(--maroon);text-decoration:none;" title="Open whole products in this category"><?= (int)$c['product_count'] ?> products</a></td>
                    <td>
                      <div class="actions">
                        <a class="btn btn-primary btn-sm" href="/admin/menu.php?cat=<?= $c['id'] ?>" title="Open whole products">Open</a>
                        <button type="button" class="btn btn-icon btn-sm" data-edit-cat="<?= $c['id'] ?>">✏️ Edit</button>
                        <button type="button" class="btn btn-danger btn-sm" data-del-cat="<?= $c['id'] ?>" aria-label="Delete category">🗑</button>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
          </div>
        </div>

      <?php else: ?>
        <!-- Top-level Groups View -->
        <div class="page-head">
          <div>
            <h3>Category groups <span class="muted">· <?= count($groups) ?></span></h3>
            <span class="muted">A group is a top-level section (e.g. “Personal Care”). Click a group or "Open" to view whole products, or "Categories" to manage categories.</span>
          </div>
          <div style="display:flex;gap:8px;">
            <button type="button" class="btn btn-ghost btn-lg" id="newCatBtn2">＋ Add category</button>
            <button type="button" class="btn btn-primary btn-lg" id="newGroupBtn">＋ New group</button>
          </div>
        </div>

        <div class="card">
          <div class="table-wrap">
          <table class="plist row-link">
            <thead><tr><th>Group</th><th>Categories</th><th>Products</th><th>Actions</th></tr></thead>
            <tbody>
              <?php foreach ($groups as $g): ?>
                <tr>
                  <td class="clickable" onclick="location.href='/admin/menu.php?group=<?= $g['id'] ?>'">
                    <div class="gname">
                      <?php if ($g['image_url']): ?>
                        <img class="thumb" src="<?= htmlspecialchars($g['image_url']) ?>" alt="">
                      <?php else: ?>
                        <div class="thumb" style="width:40px;height:40px;border-radius:8px;background:var(--paper-2);display:flex;align-items:center;justify-content:center;">📁</div>
                      <?php endif; ?>
                      <a href="/admin/menu.php?group=<?= $g['id'] ?>" title="Open whole products in this group"><?= htmlspecialchars($g['name']) ?></a> <span class="chev">›</span>
                    </div>
                  </td>
                  <td class="num"><a href="/admin/groups.php?group=<?= $g['id'] ?>" class="btn btn-ghost btn-sm" title="View categories in this group">📂 <?= (int)$g['category_count'] ?> categories</a></td>
                  <td class="num"><a href="/admin/menu.php?group=<?= $g['id'] ?>" style="font-weight:700;color:var(--maroon);text-decoration:none;" title="Open whole products in this group"><?= (int)$g['product_count'] ?> products</a></td>
                  <td>
                    <div class="actions">
                      <a class="btn btn-primary btn-sm" href="/admin/menu.php?group=<?= $g['id'] ?>" title="Open whole products in this group">Open</a>
                      <a class="btn btn-ghost btn-sm" href="/admin/groups.php?group=<?= $g['id'] ?>" title="Manage categories in this group">Categories</a>
                      <button type="button" class="btn btn-icon btn-sm" data-edit-group="<?= $g['id'] ?>">✏️ Edit</button>
                      <button type="button" class="btn btn-danger btn-sm" data-del-group="<?= $g['id'] ?>" aria-label="Delete group <?= htmlspecialchars($g['name']) ?>">🗑</button>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
              <?php if ($ungroupedCatCount > 0): ?>
                <tr style="background:#fffbeb;">
                  <td class="clickable" onclick="location.href='/admin/groups.php?group=ungrouped'">
                    <div class="gname">
                      <div class="thumb" style="width:40px;height:40px;border-radius:8px;background:#fef3c7;display:flex;align-items:center;justify-content:center;font-size:1.2rem;">📂</div>
                      <div>
                        <a href="/admin/groups.php?group=ungrouped" style="font-weight:700;color:#b45309;" title="View ungrouped categories">Ungrouped / Other Categories</a>
                        <span class="badge" style="background:#fef3c7;color:#92400e;font-size:0.72rem;padding:2px 8px;border-radius:10px;margin-left:6px;font-weight:600;">Needs Group Assignment</span>
                      </div>
                    </div>
                  </td>
                  <td class="num"><a href="/admin/groups.php?group=ungrouped" class="btn btn-ghost btn-sm" title="View ungrouped categories">📂 <?= $ungroupedCatCount ?> categories</a></td>
                  <td class="num"><span style="font-weight:700;color:var(--maroon);"><?= $ungroupedProdCount ?> products</span></td>
                  <td>
                    <div class="actions">
                      <a class="btn btn-primary btn-sm" href="/admin/groups.php?group=ungrouped" title="Manage ungrouped categories">Manage</a>
                    </div>
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
          </div>
        </div>
      <?php endif; ?>

    </div>
  </div>
</div>

<!-- Group Modal -->
<div class="modal-backdrop" id="groupModal" style="display:none;">
  <form class="modal sm" method="post" action="/admin/groups_action.php<?= $sParam ?>" enctype="multipart/form-data">
    <input type="hidden" name="do" id="gmDo" value="add">
    <input type="hidden" name="id" id="gmId">
    <input type="hidden" name="return_group" value="<?= $currentGroupId ?>">
    <div class="modal-head">
      <h3 id="gmTitle">New group</h3>
      <button type="button" class="modal-x" id="closeGmBtn">✕</button>
    </div>
    <div class="modal-body">
      <label for="gmName">Group name *</label>
      <input type="text" id="gmName" name="name" required maxlength="120" placeholder="e.g. Rice, Dal &amp; Staples">
      <label for="gmImage">Cover image</label>
      <input type="file" id="gmImage" name="image" accept="image/png,image/jpeg,image/webp">
      <div id="gmCurrent" style="display:none;margin-top:10px;align-items:center;gap:12px;">
        <img id="gmCurrentImg" alt="" style="width:56px;height:56px;border-radius:8px;object-fit:cover;">
        <label style="margin:0;display:flex;gap:6px;align-items:center;font-weight:500;">
          <input type="checkbox" name="remove_image" style="width:auto;"> Remove current image
        </label>
      </div>
    </div>
    <div class="modal-foot">
      <button type="button" class="btn btn-ghost" id="cancelGmBtn">Cancel</button>
      <button type="submit" class="btn btn-primary" id="gmSave">Add group</button>
    </div>
  </form>
</div>

<!-- Category Modal -->
<div class="modal-backdrop" id="catModal" style="display:none;">
  <form class="modal sm" method="post" action="/admin/menu_action.php<?= $sParam ?>" enctype="multipart/form-data">
    <input type="hidden" name="do" id="cmDo" value="add_category">
    <input type="hidden" name="id" id="cmId">
    <input type="hidden" name="return_group" value="<?= $currentGroupId ?>">
    <div class="modal-head">
      <h3 id="cmTitle">Add category</h3>
      <button type="button" class="modal-x" id="closeCmBtn">✕</button>
    </div>
    <div class="modal-body">
      <label for="cmName">Category name *</label>
      <input type="text" id="cmName" name="name" required maxlength="120" placeholder="e.g. Joha Rice">
      <label for="cmGroup">Group</label>
      <select id="cmGroup" name="group_id">
        <option value="">— none / other —</option>
        <?php foreach ($groups as $g): ?>
          <option value="<?= $g['id'] ?>"><?= htmlspecialchars($g['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <label for="cmGst">GST % <span class="muted" style="font-weight:400;">(blank = default 5%)</span></label>
      <input type="number" step="0.01" min="0" max="100" id="cmGst" name="gst_rate" placeholder="5.00">
      <label for="cmImage">Image</label>
      <input type="file" id="cmImage" name="cat_image" accept="image/png,image/jpeg,image/webp">
      <div id="cmCurrent" style="display:none;margin-top:10px;align-items:center;gap:12px;">
        <img id="cmCurrentImg" alt="" style="width:56px;height:56px;border-radius:50%;object-fit:cover;">
        <label style="margin:0;display:flex;gap:6px;align-items:center;font-weight:500;">
          <input type="checkbox" name="remove_cat_image" style="width:auto;"> Remove current image
        </label>
      </div>
    </div>
    <div class="modal-foot">
      <button type="button" class="btn btn-ghost" id="cancelCmBtn">Cancel</button>
      <button type="submit" class="btn btn-primary" id="cmSave">Add category</button>
    </div>
  </form>
</div>

<!-- Delete Forms -->
<form id="delGroupForm" method="post" action="/admin/groups_action.php<?= $sParam ?>" style="display:none;">
  <input type="hidden" name="do" value="delete">
  <input type="hidden" name="id" id="dgId">
  <input type="hidden" name="return_group" value="<?= $currentGroupId ?>">
</form>
<form id="delCatForm" method="post" action="/admin/menu_action.php<?= $sParam ?>" style="display:none;">
  <input type="hidden" name="do" value="delete_category">
  <input type="hidden" name="id" id="dcId">
  <input type="hidden" name="return_group" value="<?= $currentGroupId ?>">
</form>

<nav class="bottom-nav">
  <a href="/admin/dashboard.php<?= $sParam ?>" class=""><span>📊</span>Dashboard</a>
  <a href="/admin/orders.php<?= $sParam ?>" class="">
    <span style="position:relative;">📋<span class="nav-badge" id="bottomNavOrdersBadge" style="position:absolute;top:-6px;right:-10px;<?= $countActive > 0 ? 'display:inline-flex;' : 'display:none;' ?>"><?= $countActive ?></span></span>Orders
  </a>
  <a href="/admin/bills.php<?= $sParam ?>" class=""><span>🧾</span>Bills</a>
  <a href="/admin/menu.php<?= $sParam ?>" class=""><span>🛍️</span>Products</a>
  <a href="/admin/settings.php<?= $sParam ?>" class=""><span>⚙️</span>Settings</a>
</nav>

<script>
const GROUPS = <?= json_encode($groupsJs) ?>;
const CATS = <?= json_encode($catsJs) ?>;
const CURRENT_GROUP = <?= (int)$currentGroupId ?>;
const $ = (id) => document.getElementById(id);
const on = (id, fn) => { const el = $(id); if (el) el.addEventListener('click', fn); };

function openGroup(g) {
  $('gmDo').value = g ? 'rename' : 'add';
  $('gmId').value = g ? g.id : '';
  $('gmTitle').textContent = g ? 'Edit group' : 'New group';
  $('gmSave').textContent = g ? 'Save group' : 'Add group';
  $('gmName').value = g ? g.name : '';
  $('gmImage').value = '';
  const rmCheck = document.querySelector('#groupModal [name=remove_image]');
  if (rmCheck) rmCheck.checked = false;
  $('gmCurrent').style.display = g && g.image ? 'flex' : 'none';
  if (g && g.image) $('gmCurrentImg').src = g.image;
  $('groupModal').style.display = 'flex';
}

function openCat(c) {
  $('cmDo').value = c ? 'rename_category' : 'add_category';
  $('cmId').value = c ? c.id : '';
  $('cmTitle').textContent = c ? 'Edit category' : 'Add category';
  $('cmSave').textContent = c ? 'Save category' : 'Add category';
  $('cmName').value = c ? c.name : '';
  $('cmImage').value = '';
  $('cmGroup').value = String(c ? (c.group_id || '') : (CURRENT_GROUP || ''));
  if ($('cmGst')) $('cmGst').value = c && c.gst !== null ? c.gst : '';
  const rmCheck = document.querySelector('#catModal [name=remove_cat_image]');
  if (rmCheck) rmCheck.checked = false;
  $('cmCurrent').style.display = c && c.image ? 'flex' : 'none';
  if (c && c.image) $('cmCurrentImg').src = c.image;
  $('catModal').style.display = 'flex';
}

on('newGroupBtn', () => openGroup(null));
on('newCatBtn', () => openCat(null));
on('newCatBtn2', () => openCat(null));
on('closeGmBtn', () => $('groupModal').style.display = 'none');
on('cancelGmBtn', () => $('groupModal').style.display = 'none');
on('closeCmBtn', () => $('catModal').style.display = 'none');
on('cancelCmBtn', () => $('catModal').style.display = 'none');

if ($('cmImage')) {
  $('cmImage').addEventListener('change', function() {
    if (this.files && this.files[0]) {
      const reader = new FileReader();
      reader.onload = function(evt) {
        $('cmCurrentImg').src = evt.target.result;
        $('cmCurrent').style.display = 'flex';
        const rmCheck = document.querySelector('#catModal [name=remove_cat_image]');
        if (rmCheck) rmCheck.checked = false;
      };
      reader.readAsDataURL(this.files[0]);
    }
  });
}

if ($('gmImage')) {
  $('gmImage').addEventListener('change', function() {
    if (this.files && this.files[0]) {
      const reader = new FileReader();
      reader.onload = function(evt) {
        $('gmCurrentImg').src = evt.target.result;
        $('gmCurrent').style.display = 'flex';
        const rmCheck = document.querySelector('#groupModal [name=remove_image]');
        if (rmCheck) rmCheck.checked = false;
      };
      reader.readAsDataURL(this.files[0]);
    }
  });
}

document.addEventListener('click', (e) => {
  const eg = e.target.closest('[data-edit-group]');
  const dg = e.target.closest('[data-del-group]');
  const ec = e.target.closest('[data-edit-cat]');
  const dc = e.target.closest('[data-del-cat]');
  
  if (eg) {
    const g = GROUPS.find(x => x.id === +eg.dataset.editGroup);
    if (g) openGroup(g);
  }
  if (dg) {
    const g = GROUPS.find(x => x.id === +dg.dataset.delGroup);
    if (g && confirm('Delete group “' + g.name + '”?' + (g.cats ? '\n\nIts ' + g.cats + ' categories will remain — nothing else is deleted.' : ''))) {
      $('dgId').value = g.id;
      $('delGroupForm').submit();
    }
  }
  if (ec) {
    const c = CATS.find(x => x.id === +ec.dataset.editCat);
    if (c) openCat(c);
  }
  if (dc) {
    const c = CATS.find(x => x.id === +dc.dataset.delCat);
    if (c && confirm('Delete category “' + c.name + '”?' + (c.items ? '\n\n⚠ Its ' + c.items + ' products will be affected.' : ''))) {
      $('dcId').value = c.id;
      $('delCatForm').submit();
    }
  }
});
</script>

<script>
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
