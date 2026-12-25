<?php
/**
 * Aapnastore - Footer Policy Links CMS Console
 * 1:1 Match with CloudShop /cloudshop/admin/footer_links.php
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

$user = require_login(['admin', 'manager']);
$pdo = get_db();
$tenantId = (int)$user['tenant_id'];

// Tenant settings
$stmtT = $pdo->prepare("SELECT * FROM tenants WHERE id = ?");
$stmtT->execute([$tenantId]);
$tenant = $stmtT->fetch();
$sParam = '?store=' . urlencode($tenant['subdomain'] ?? 'beltola');

$stmt = $pdo->prepare("SELECT * FROM footer_links WHERE tenant_id = ? ORDER BY sort_order ASC, id ASC");
$stmt->execute([$tenantId]);
$links = $stmt->fetchAll();

// Counts for badges
$stmtActiveCount = $pdo->query("SELECT COUNT(*) FROM orders WHERE tenant_id = {$tenantId} AND order_status IN ('new', 'accepted', 'ready', 'out_for_delivery')");
$countActive = (int)$stmtActiveCount->fetchColumn();
$stmtClaimsCount = $pdo->prepare("SELECT COUNT(*) FROM agent_claims WHERE tenant_id = ? AND status = 'pending'");
$stmtClaimsCount->execute([$tenantId]);
$countClaims = (int)$stmtClaimsCount->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Footer Links — <?= htmlspecialchars($tenant['name'] ?? 'Aapnastore Admin') ?></title>
<meta name="theme-color" content="#4A141C">
<link rel="apple-touch-icon" href="/assets/icons/apple-touch-icon.png">
<link rel="icon" href="/favicon.ico">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=Work+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/admin/assets/admin.css">
</head>
<body>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="brand">🏪 <?= htmlspecialchars($tenant['name'] ?? 'Aapnastore') ?></div>
    <a href="/admin/dashboard.php<?= $sParam ?>" class="">📊 Dashboard</a>
    <a href="/admin/orders.php<?= $sParam ?>" class="">📋 Orders <span class="nav-badge" id="sidebarOrdersBadge" style="<?= $countActive > 0 ? 'display:inline-flex;' : 'display:none;' ?>"><?= $countActive ?></span></a>
    <a href="/admin/bills.php<?= $sParam ?>" class="">🧾 All Bills</a>
    <a href="/admin/menu.php<?= $sParam ?>" class="">🛍️ Products</a>
    <a href="/admin/groups.php<?= $sParam ?>" class="">🗂️ Category Groups</a>
    <a href="/admin/sections.php<?= $sParam ?>" class="">✨ Home Sections</a>
    <a href="/admin/footer_links.php<?= $sParam ?>" class="active">🔗 Footer Links</a>
    <a href="/admin/agents.php<?= $sParam ?>" class="">🛵 Delivery Agents</a>
    <a href="/admin/agent_claims.php<?= $sParam ?>" class="">💰 Agent Payouts <span class="nav-badge" id="sidebarClaimsBadge" style="<?= $countClaims > 0 ? 'display:inline-flex;' : 'display:none;' ?>"><?= $countClaims ?></span></a>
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
      <h2 style="font-size:1.05rem;">Footer Links</h2>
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
        <span class="muted"><?= htmlspecialchars($user['username']) ?> · <?= ucfirst($user['role'] ?? 'Admin') ?></span>
      </div>
    </div>

    <div class="content">

      <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
          <p class="muted" style="margin:0;flex:1;min-width:240px;">Links shown at the bottom of your website. A link opens either an <strong>external URL</strong> or a <strong>page on your site</strong> (leave the URL empty and write the content). In the content use <span class="mono">## Heading</span>, <span class="mono">- bullet</span> and <span class="mono">**bold**</span>; <span class="mono">{{site_name}}</span>, <span class="mono">{{phone}}</span>, <span class="mono">{{whatsapp}}</span>, <span class="mono">{{address}}</span> are filled in automatically.</p>
          <button class="btn btn-primary" type="button" id="flAddBtn">+ Add link</button>
        </div>
      </div>

      <div class="card" style="padding:0;">
        <div class="table-wrap">
          <table>
            <thead><tr><th>#</th><th>Title</th><th>Opens</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
              <?php if (empty($links)): ?>
                <tr><td colspan="5" class="muted" style="text-align:center;padding:30px;">No footer links added yet.</td></tr>
              <?php else: ?>
                <?php foreach ($links as $idx => $link): ?>
                  <tr>
                    <td class="mono"><?= $idx + 1 ?></td>
                    <td><strong><?= htmlspecialchars($link['title']) ?></strong></td>
                    <td class="muted">
                      <?php if (!empty($link['url'])): ?>
                        🔗 <a href="<?= htmlspecialchars($link['url']) ?>" target="_blank"><?= htmlspecialchars($link['url']) ?></a>
                      <?php else: ?>
                        📄 Page on site (<?= strlen($link['content'] ?? '') ?> chars)
                      <?php endif; ?>
                    </td>
                    <td>
                      <?php if ($link['active']): ?>
                        <span style="color:#3E6650;font-weight:600;">Shown</span>
                      <?php else: ?>
                        <span class="muted">Hidden</span>
                      <?php endif; ?>
                    </td>
                    <td class="actions">
                      <button type="button" class="btn btn-ghost btn-sm js-fl-edit" data-link="<?= htmlspecialchars(json_encode($link), ENT_QUOTES, 'UTF-8') ?>">✏️ Edit</button>
                      <?php if (empty($link['url'])): ?>
                        <a class="btn btn-ghost btn-sm" target="_blank" href="<?= store_url('/page.php?p=' . urlencode($link['slug'] ?: $link['id']), $tenant['subdomain'] ?? 'beltola') ?>">View</a>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

    </div>
  </div>
</div>

<!-- Modal for Add / Edit Link -->
<div class="modal-backdrop" id="flModal">
  <div class="modal">
    <div class="modal-head">
      <h3 id="flModalTitle">Edit link</h3>
      <button type="button" class="modal-x" id="flClose" aria-label="Close">✕</button>
    </div>
    <form method="post" action="/admin/footer_links_action.php<?= $sParam ?>" style="display:flex;flex-direction:column;min-height:0;">
      <div style="padding:16px 22px;overflow-y:auto;">
        <input type="hidden" name="do" id="flDo" value="update">
        <input type="hidden" name="id" id="flId">
        <div class="form-row">
          <div><label>Title</label><input type="text" name="title" id="flTitle" required maxlength="80"></div>
          <div><label>External URL <span class="muted">(empty = page on site)</span></label><input type="text" name="url" id="flUrl" placeholder="https://…"></div>
        </div>
        <label>Page content (Markdown supported)</label>
        <textarea name="content" id="flContent" rows="14" style="font-size:.85rem;width:100%;font-family:monospace;padding:10px;"></textarea>
        <div style="display:flex;gap:18px;align-items:center;flex-wrap:wrap;margin-top:10px;">
          <label style="font-weight:400;display:flex;gap:6px;align-items:center;margin:0;">
            <input type="checkbox" name="active" id="flActive" style="width:auto;" value="1">Show on site
          </label>
          <label style="font-weight:400;display:flex;gap:6px;align-items:center;margin:0;">
            Order <input type="number" name="sort_order" id="flSort" style="width:80px;">
          </label>
        </div>
      </div>
      <div style="display:flex;gap:10px;justify-content:space-between;padding:14px 22px;border-top:1px solid var(--steel);flex-wrap:wrap;">
        <button type="submit" class="btn btn-danger btn-sm" id="flDelete" name="do" value="delete" onclick="document.getElementById('flDo').value='delete'; return confirm('Delete this link?')">Delete</button>
        <div style="display:flex;gap:10px;">
          <button type="button" class="btn btn-ghost" id="flCancel">Cancel</button>
          <button type="submit" class="btn btn-primary">Save</button>
        </div>
      </div>
    </form>
  </div>
</div>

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
(function(){
  var m=document.getElementById('flModal'), $=function(i){return document.getElementById(i);};
  function open(d){
    var isNew=!d;
    d=d||{id:'',title:'',url:'',content:'',active:1,sort_order:6};
    $('flModalTitle').textContent=isNew?'Add link':'Edit link';
    $('flDo').value=isNew?'add':'update';
    $('flId').value=d.id; $('flTitle').value=d.title; $('flUrl').value=d.url; $('flContent').value=d.content;
    $('flActive').checked=!!d.active; $('flSort').value=d.sort_order;
    $('flDelete').style.display=isNew?'none':'';
    m.classList.add('open');
  }
  function close(){ m.classList.remove('open'); }
  document.querySelectorAll('.js-fl-edit').forEach(function(b){ b.addEventListener('click',function(){ open(JSON.parse(b.dataset.link)); }); });
  $('flAddBtn').onclick=function(){ open(null); };
  $('flClose').onclick=close; $('flCancel').onclick=close;
  m.addEventListener('click',function(e){ if(e.target===m) close(); });
  document.addEventListener('keydown',function(e){ if(e.key==='Escape') close(); });
})();
</script>
<script>
  window.NOTIFY_CONFIG = {
    mode: 'admin',
    countsUrl: "/admin/order_counts.php",
    notificationsUrl: "/admin/notifications_ajax.php",
    billUrl: "/admin/bill.php",
    soundUrl: "/assets/sounds/new_order.wav",
    initialNew: <?= $countActive ?>
  };
</script>
<script src="/admin/assets/admin.js?v=3"></script>
</body>
</html>
