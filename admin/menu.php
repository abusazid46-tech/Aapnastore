<?php
/**
 * Aapnastore - Products & Inventory Management (Pixel Match with CloudShop menu.php)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/security.php';

$user = require_login(['admin', 'manager']);
$pdo = get_db();
$tenantId = $user['tenant_id'];

$stmtT = $pdo->prepare("SELECT * FROM tenants WHERE id = ?");
$stmtT->execute([$tenantId]);
$tenant = $stmtT->fetch();

// Fetch groups & categories
$stmtGroups = $pdo->prepare("SELECT * FROM `groups` WHERE tenant_id = ? ORDER BY sort_order ASC, id ASC");
$stmtGroups->execute([$tenantId]);
$groups = $stmtGroups->fetchAll();

$stmtCats = $pdo->prepare("SELECT c.*, g.name as group_name FROM categories c LEFT JOIN `groups` g ON c.group_id = g.id WHERE c.tenant_id = ? ORDER BY c.sort_order ASC, c.id ASC");
$stmtCats->execute([$tenantId]);
$categories = $stmtCats->fetchAll();

// Group categories by group name
$catsByGroup = [];
foreach ($categories as $cat) {
    $gName = $cat['group_name'] ?: 'General';
    $catsByGroup[$gName][] = $cat;
}

// Fetch products
$sql = "SELECT p.*, c.name as category_name, c.group_id as group_id, g.name as group_name 
        FROM products p 
        LEFT JOIN categories c ON p.category_id = c.id 
        LEFT JOIN `groups` g ON c.group_id = g.id 
        WHERE p.tenant_id = ? 
        ORDER BY p.id DESC";
$stmtProds = $pdo->prepare($sql);
$stmtProds->execute([$tenantId]);
$productsDb = $stmtProds->fetchAll();

// Dynamic badge counts
$stmtActiveCount = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE tenant_id = ? AND order_status IN ('new', 'accepted', 'ready', 'out_for_delivery')");
$stmtActiveCount->execute([$tenantId]);
$countActive = (int)$stmtActiveCount->fetchColumn();

$stmtClaimsCount = $pdo->prepare("SELECT COUNT(*) FROM agent_claims WHERE tenant_id = ? AND status = 'pending'");
$stmtClaimsCount->execute([$tenantId]);
$countClaims = (int)$stmtClaimsCount->fetchColumn();

// Format PRODUCTS array for client JS
$productsJson = [];
foreach ($productsDb as $p) {
    $images = [];
    if (!empty($p['image_urls'])) {
        $decoded = json_decode($p['image_urls'], true);
        if (is_array($decoded)) $images = $decoded;
    }
    if (empty($images) && !empty($p['image_url'])) {
        $images = [$p['image_url']];
    }

    $productsJson[] = [
        'id' => (int)$p['id'],
        'category_id' => (int)$p['category_id'],
        'group_id' => (int)($p['group_id'] ?? 0),
        'category' => $p['category_name'] ?: 'Uncategorized',
        'group' => $p['group_name'] ?: 'General',
        'name' => $p['name'],
        'description' => $p['description'] ?: '',
        'price' => (float)$p['price'],
        'mrp' => !empty($p['mrp']) && $p['mrp'] > $p['price'] ? (float)$p['mrp'] : null,
        'unit' => $p['unit'] ?: 'pack',
        'available' => (int)$p['is_available'],
        'subscribable' => (int)$p['is_subscribable'],
        'track_inventory' => (int)$p['track_inventory'],
        'stock_qty' => $p['track_inventory'] ? (int)$p['stock_qty'] : null,
        'out_of_stock' => ($p['track_inventory'] && $p['stock_qty'] <= 0) ? 1 : 0,
        'max_qty' => $p['max_qty_per_order'] ? (int)$p['max_qty_per_order'] : null,
        'oos' => ($p['track_inventory'] && $p['stock_qty'] <= 0),
        'images' => $images,
        'video_url' => $p['video_url'] ?: '',
        'updated' => date('d M Y, g:i A', strtotime($p['created_at']))
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Products — <?= htmlspecialchars($tenant['name']) ?></title>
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
    <a href="/admin/menu.php<?= $sParam ?>" class="active">🛍️ Products</a>
    <a href="/admin/groups.php<?= $sParam ?>" class="">🗂️ Category Groups</a>
    <a href="/admin/sections.php<?= $sParam ?>" class="">✨ Home Sections</a>
    <a href="/admin/footer_links.php<?= $sParam ?>" class="">🔗 Footer Links</a>
    <a href="/admin/agents.php<?= $sParam ?>" class="">🛵 Delivery Agents</a>
    <a href="/admin/agent_claims.php<?= $sParam ?>" class="">💰 Agent Payouts <span class="nav-badge" style="<?= $countClaims > 0 ? 'display:inline-flex;' : 'display:none;' ?>"><?= $countClaims ?></span></a>
    <a href="/admin/commission.php<?= $sParam ?>" class="">💸 Commission</a>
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
      <h2 style="font-size:1.05rem;">Products</h2>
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

      <div class="page-head">
        <div>
          <h3>Products <span class="muted" id="countLabel"></span></h3>
          <span class="muted">Click <strong>Edit</strong> on any row for full details. Use the switch to show/hide a product in the shop instantly.
            Categories &amp; groups are managed in <a href="/admin/groups.php" style="color:var(--maroon);font-weight:600;">Category Groups →</a></span>
        </div>
        <button type="button" class="btn btn-primary btn-lg" id="newProductBtn">＋ New product</button>
      </div>

      <div class="card" style="background:var(--paper-2);padding:12px 18px;">
        <p class="muted" style="margin:0;">GST is <strong><?= htmlspecialchars(ucfirst($tenant['gst_mode'])) ?></strong> (default <?= htmlspecialchars($tenant['gst_percent']) ?>%). Set category rates in <a href="/admin/groups.php" style="color:var(--maroon);font-weight:600;">Category Groups</a>.</p>
      </div>

      <div class="card">
        <div class="toolbar">
          <input type="search" id="fSearch" class="grow" placeholder="🔍 Search products…" aria-label="Search products">
          <select id="fCat" aria-label="Filter by category or group">
            <option value="">All categories &amp; groups</option>
            <?php if (!empty($groups)): ?>
              <optgroup label="── By Category Group ──">
                <?php foreach ($groups as $g): ?>
                  <option value="g:<?= $g['id'] ?>">📁 Whole Group: <?= htmlspecialchars($g['name']) ?></option>
                <?php endforeach; ?>
              </optgroup>
            <?php endif; ?>
            <?php foreach ($catsByGroup as $gName => $cats): ?>
              <optgroup label="Categories in <?= htmlspecialchars($gName) ?>">
                <?php foreach ($cats as $c): ?>
                  <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                <?php endforeach; ?>
              </optgroup>
            <?php endforeach; ?>
          </select>
          <select id="fAvail" aria-label="Filter by availability">
            <option value="">All status</option>
            <option value="1">Available</option>
            <option value="0">Hidden</option>
            <option value="oos">Out of stock</option>
          </select>
        </div>

        <div id="filterBanner" style="display:none;margin:12px 16px 4px;padding:10px 16px;border-radius:8px;background:var(--paper-2);border-left:4px solid var(--maroon);align-items:center;justify-content:space-between;gap:12px;">
          <span id="filterBannerText" style="font-size:0.9rem;font-weight:600;"></span>
          <button type="button" id="clearFilterBtn" class="btn btn-ghost btn-sm" style="font-size:0.8rem;padding:4px 10px;white-space:nowrap;">✕ Clear filter (Show all)</button>
        </div>

        <div class="table-wrap">
          <table class="plist">
            <thead>
              <tr>
                <th>Product</th><th>Price</th><th class="hide-sm">MRP</th><th>Inventory</th><th>Available</th><th class="hide-sm">Last edit</th><th>Actions</th>
              </tr>
            </thead>
            <tbody id="plistBody"></tbody>
          </table>
        </div>
        <div class="empty-state" id="emptyState" style="display:none;">No products match.</div>
        <div class="pager" id="pager"></div>
      </div>

    </div>
  </div>
</div>

<!-- Add / Edit Modal -->
<div class="modal-backdrop" id="productModal" style="display:none;">
  <form class="modal" id="productForm" method="post" action="/admin/menu_action.php" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="do" id="pfDo" value="add_item">
    <input type="hidden" name="id" id="pfId" value="">
    <div class="modal-head">
      <h3 id="pmTitle">New product</h3>
      <button type="button" class="modal-x" id="closePmBtn">✕</button>
    </div>
    <div class="modal-body">
      <div class="sect">Basics</div>
      <label for="pfName">Product name *</label>
      <input type="text" id="pfName" name="name" required maxlength="150" placeholder="e.g. Aromatic Joha Rice (1 kg)">
      
      <label for="pfCat">Category *</label>
      <select id="pfCat" name="category_id" required>
        <?php foreach ($catsByGroup as $gName => $cats): ?>
          <optgroup label="<?= htmlspecialchars($gName) ?>">
            <?php foreach ($cats as $c): ?>
              <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
            <?php endforeach; ?>
          </optgroup>
        <?php endforeach; ?>
      </select>

      <label for="pfDesc">Description</label>
      <textarea id="pfDesc" name="description" placeholder="Shown to customers in the popup — details, weight, ingredients..."></textarea>

      <div class="sect">Pricing &amp; Unit</div>
      <div class="form-row">
        <div><label for="pfPrice">Selling price (₹) *</label><input type="number" step="0.01" min="0" id="pfPrice" name="price" required></div>
        <div><label for="pfMrp">MRP (₹)</label><input type="number" step="0.01" min="0" id="pfMrp" name="mrp"><p class="hint">Shown struck-through when higher than price.</p></div>
        <div>
          <label for="pfUnit">Unit / Variant</label>
          <select id="pfUnit" name="unit">
            <option value="pack">pack</option>
            <option value="kg">kg</option>
            <option value="gm">gm</option>
            <option value="litre">litre</option>
            <option value="ml">ml</option>
            <option value="pcs">pcs</option>
            <option value="dozen">dozen</option>
            <option value="plate">plate</option>
          </select>
        </div>
      </div>

      <div class="sect">Inventory &amp; visibility</div>
      <div class="opt-row">
        <label><input type="checkbox" name="track_inventory" id="pfTrack"> Track stock quantity</label>
        <label><input type="checkbox" name="out_of_stock" id="pfOos"> Mark out of stock</label>
        <label><input type="checkbox" name="available" id="pfAvail" checked> Available in shop</label>
      </div>
      <div id="pfQtyWrap" style="display:none;max-width:220px;margin-top:10px;">
        <label for="pfQty">Stock quantity</label><input type="number" min="0" step="1" id="pfQty" name="stock_qty" value="50">
      </div>
      <div style="max-width:260px;margin-top:10px;">
        <label for="pfMaxQty">Max quantity per order</label><input type="number" min="1" step="1" id="pfMaxQty" name="max_qty_per_order" placeholder="No limit">
      </div>

      <div class="sect">Photos <span class="muted" style="text-transform:none;letter-spacing:0;font-weight:400;">— up to 3 · JPG / PNG / WEBP · max 5 MB each</span></div>
      <div class="img-slots" id="imgSlots">
        <div class="img-slot" data-slot="0">
          <div class="ph"><b>＋</b>Main photo</div>
          <input type="file" name="slot_file_0" accept="image/png,image/jpeg,image/webp" aria-label="Photo 1">
          <input type="checkbox" name="slot_remove_0" style="display:none;">
          <span class="main-tag">MAIN</span>
          <button type="button" class="rm" title="Remove photo" aria-label="Remove photo 1">✕</button>
        </div>
        <div class="img-slot" data-slot="1">
          <div class="ph"><b>＋</b>Photo 2</div>
          <input type="file" name="slot_file_1" accept="image/png,image/jpeg,image/webp" aria-label="Photo 2">
          <input type="checkbox" name="slot_remove_1" style="display:none;">
          <span class="main-tag">MAIN</span>
          <button type="button" class="rm" title="Remove photo" aria-label="Remove photo 2">✕</button>
        </div>
        <div class="img-slot" data-slot="2">
          <div class="ph"><b>＋</b>Photo 3</div>
          <input type="file" name="slot_file_2" accept="image/png,image/jpeg,image/webp" aria-label="Photo 3">
          <input type="checkbox" name="slot_remove_2" style="display:none;">
          <span class="main-tag">MAIN</span>
          <button type="button" class="rm" title="Remove photo" aria-label="Remove photo 3">✕</button>
        </div>
      </div>

      <div class="sect">Video (optional)</div>
      <label for="pfVideo">YouTube link</label>
      <input type="url" id="pfVideo" name="video_url" placeholder="https://www.youtube.com/watch?v=...">
    </div>
    <div class="modal-foot">
      <button type="button" class="btn btn-ghost" id="cancelPmBtn">Cancel</button>
      <button type="submit" class="btn btn-primary" id="pfSave">Save product</button>
    </div>
  </form>
</div>

<form id="deleteForm" method="post" action="/admin/menu_action.php" style="display:none;">
  <?= csrf_field() ?>
  <input type="hidden" name="do" value="delete_item">
  <input type="hidden" name="id" id="delId">
</form>

<script>
const PRODUCTS = <?= json_encode($productsJson) ?>;
const CUR = "₹";
const ACTION = "/admin/menu_action.php";
const PAGE_SIZE = 40;
const $ = (id) => document.getElementById(id);
const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const fmt = (n) => CUR + Number(n).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});

let page = 1;

// Read URL parameters on page load
const urlParams = new URLSearchParams(window.location.search);
const initialCat = urlParams.get('cat');
const initialGroup = urlParams.get('group');
const initialSearch = urlParams.get('q');

if (initialGroup) {
  $('fCat').value = 'g:' + initialGroup;
} else if (initialCat) {
  $('fCat').value = initialCat;
}
if (initialSearch) {
  $('fSearch').value = initialSearch;
}

function filtered() {
  const q = $('fSearch').value.trim().toLowerCase();
  const catVal = $('fCat').value;
  const av = $('fAvail').value;
  return PRODUCTS.filter(p => {
    const matchQ = !q || (p.name + ' ' + p.category + ' ' + p.group).toLowerCase().includes(q);
    let matchCat = true;
    if (catVal.startsWith('g:')) {
      const gid = Number(catVal.substring(2));
      matchCat = (p.group_id === gid);
    } else if (catVal !== '') {
      matchCat = (String(p.category_id) === catVal);
    }
    const matchAv = (av === '' || (av === 'oos' ? p.oos : String(p.available) === av));
    return matchQ && matchCat && matchAv;
  });
}

function inventoryPill(p) {
  if (p.oos) return '<span class="pill red">Out of stock</span>';
  if (p.track_inventory) return '<span class="pill ' + ((p.stock_qty || 0) <= 5 ? 'amber' : 'green') + '">' + (p.stock_qty || 0) + ' in stock</span>';
  return '<span class="pill grey">Unlimited</span>';
}

function render() {
  const rows = filtered();
  const pages = Math.max(1, Math.ceil(rows.length / PAGE_SIZE));
  if (page > pages) page = pages;
  const slice = rows.slice((page - 1) * PAGE_SIZE, page * PAGE_SIZE);
  $('plistBody').innerHTML = slice.map(p => `
    <tr class="${p.available ? '' : 'off'}" data-id="${p.id}">
      <td><div class="pname">
        ${p.images[0] ? `<img class="thumb" src="${esc(p.images[0])}" alt="" loading="lazy">` : '<span class="thumb">🛍️</span>'}
        <div>
          <b>${esc(p.name)}</b>
          <small>${esc(p.category)} · <i>${esc(p.group)}</i></small>
          ${p.images.length > 1 ? `<span class="media-flag">🖼 ${p.images.length}</span>` : ''}
          ${p.video_url ? '<span class="media-flag">▶ video</span>' : ''}
          ${p.max_qty ? '<span class="media-flag">max ' + p.max_qty + '/order</span>' : ''}
        </div>
      </div></td>
      <td class="num">${fmt(p.price)}</td>
      <td class="num hide-sm">${p.mrp ? '<span class="mrp">' + fmt(p.mrp) + '</span>' : '—'}</td>
      <td>${inventoryPill(p)}</td>
      <td class="keep">
        <label class="switch" title="${p.available ? 'Visible in shop' : 'Hidden from shop'}">
          <input type="checkbox" data-avail="${p.id}" ${p.available ? 'checked' : ''}>
          <span></span>
        </label>
      </td>
      <td class="when hide-sm keep">${esc(p.updated)}</td>
      <td class="keep"><div class="actions">
        <button type="button" class="btn btn-icon btn-sm" data-edit="${p.id}">✏️ Edit</button>
        <button type="button" class="btn btn-danger btn-sm" data-del="${p.id}">🗑</button>
      </div></td>
    </tr>`).join('');
  $('emptyState').style.display = rows.length ? 'none' : 'block';
  $('countLabel').textContent = '· ' + rows.length + (rows.length === PRODUCTS.length ? '' : ' of ' + PRODUCTS.length);

  // Update filter banner
  const banner = $('filterBanner');
  const bText = $('filterBannerText');
  const catVal = $('fCat').value;
  const qVal = $('fSearch').value.trim();
  if (catVal) {
    banner.style.display = 'flex';
    const selText = $('fCat').options[$('fCat').selectedIndex]?.text || '';
    bText.innerHTML = `Showing whole products for: <strong>${esc(selText)}</strong> (${rows.length} product${rows.length === 1 ? '' : 's'})`;
  } else if (qVal) {
    banner.style.display = 'flex';
    bText.innerHTML = `Search results for: <strong>"${esc(qVal)}"</strong> (${rows.length} product${rows.length === 1 ? '' : 's'})`;
  } else {
    banner.style.display = 'none';
  }
}

$('clearFilterBtn').onclick = () => {
  $('fCat').value = '';
  $('fSearch').value = '';
  $('fAvail').value = '';
  if (window.history.replaceState) {
    window.history.replaceState({}, '', '/admin/menu.php');
  }
  page = 1;
  render();
};

['fSearch', 'fCat', 'fAvail'].forEach(id => $(id).addEventListener(id === 'fSearch' ? 'input' : 'change', () => { page = 1; render(); }));

// Photo slots logic
const slots = Array.from(document.querySelectorAll('.img-slot'));
function paintSlot(slot, src) {
  const old = slot.querySelector('img');
  if (old) old.remove();
  slot.classList.toggle('has', !!src);
  if (src) {
    const im = document.createElement('img');
    im.src = src;
    im.alt = '';
    slot.insertBefore(im, slot.firstChild);
  }
}
slots.forEach(slot => {
  const file = slot.querySelector('input[type=file]');
  const rm = slot.querySelector('input[type=checkbox]');
  file.addEventListener('change', () => {
    const f = file.files[0];
    if (!f) return;
    rm.checked = false;
    paintSlot(slot, URL.createObjectURL(f));
  });
  slot.querySelector('.rm').addEventListener('click', (e) => {
    e.preventDefault();
    e.stopPropagation();
    file.value = '';
    rm.checked = !!slot.dataset.existing;
    paintSlot(slot, null);
  });
});

// Modal handlers
function openProduct(p) {
  $('pmTitle').textContent = p ? 'Edit product' : 'New product';
  $('pfDo').value = p ? 'edit_item' : 'add_item';
  $('pfId').value = p ? p.id : '';
  $('pfName').value = p ? p.name : '';
  if (p && p.category_id) $('pfCat').value = p.category_id;
  $('pfDesc').value = p ? p.description : '';
  $('pfPrice').value = p ? p.price : '';
  $('pfMrp').value = p && p.mrp ? p.mrp : '';
  if ($('pfUnit')) $('pfUnit').value = p && p.unit ? p.unit : 'pack';
  $('pfTrack').checked = p ? !!p.track_inventory : false;
  $('pfOos').checked = p ? !!p.out_of_stock : false;
  $('pfAvail').checked = p ? !!p.available : true;
  $('pfQtyWrap').style.display = p && p.track_inventory ? 'block' : 'none';
  $('pfQty').value = p && p.stock_qty ? p.stock_qty : 50;
  $('pfMaxQty').value = p && p.max_qty ? p.max_qty : '';
  $('pfVideo').value = p ? p.video_url : '';

  slots.forEach((slot, i) => {
    slot.querySelector('input[type=file]').value = '';
    slot.querySelector('input[type=checkbox]').checked = false;
    const src = p && p.images && p.images[i] ? p.images[i] : null;
    slot.dataset.existing = src ? '1' : '';
    paintSlot(slot, src);
  });

  $('productModal').style.display = 'flex';
}

$('newProductBtn').onclick = () => openProduct(null);
$('closePmBtn').onclick = () => $('productModal').style.display = 'none';
$('cancelPmBtn').onclick = () => $('productModal').style.display = 'none';
$('pfTrack').onchange = (e) => $('pfQtyWrap').style.display = e.target.checked ? 'block' : 'none';

$('plistBody').addEventListener('click', (e) => {
  const ed = e.target.closest('[data-edit]');
  const del = e.target.closest('[data-del]');
  if (ed) {
    const id = +ed.dataset.edit;
    openProduct(PRODUCTS.find(x => x.id === id));
  }
  if (del) {
    const id = +del.dataset.del;
    if (confirm('Delete this product permanently?')) {
      $('delId').value = id;
      $('deleteForm').submit();
    }
  }
});

// Inline toggle
$('plistBody').addEventListener('change', async (e) => {
  const cb = e.target.closest('[data-avail]');
  if (!cb) return;
  const id = +cb.dataset.avail;
  const want = cb.checked ? 1 : 0;
  try {
    const body = new URLSearchParams({do: 'toggle_avail', id, available: want, csrf_token: <?= json_encode(csrf_token()) ?>});
    await fetch(ACTION, {method: 'POST', body});
    const p = PRODUCTS.find(x => x.id === id);
    if (p) p.available = want;
    render();
  } catch(err) {
    cb.checked = !want;
  }
});

render();
</script>
<nav class="bottom-nav">
  <a href="/admin/dashboard.php" class=""><span>📊</span>Dashboard</a>
  <a href="/admin/orders.php" class="">
    <span style="position:relative;">📋<span class="nav-badge" id="bottomNavOrdersBadge" style="position:absolute;top:-6px;right:-10px;<?= $countActive > 0 ? 'display:inline-flex;' : 'display:none;' ?>"><?= $countActive ?></span></span>Orders
  </a>
  <a href="/admin/bills.php" class=""><span>🧾</span>Bills</a>
  <a href="/admin/menu.php" class="active"><span>🛍️</span>Products</a>
  <a href="/admin/settings.php" class=""><span>⚙️</span>Settings</a>
</nav>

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
