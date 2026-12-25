<?php
/**
 * Aapnastore - SuperAdmin Master Control Console & Commission Settlements Dashboard
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/commission.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/auth.php';

require_superadmin();
$pdo = get_db();

// CSV Export for Commission & Settlements
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="aapnastore_commission_report_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Store ID', 'Store Name', 'Slug', 'City', 'Category', 'Active', 'Paused', 'Commission %', 'Commission Limit (INR)', 'Pending Due (INR)', 'Total Orders', 'GMV (INR)', 'Commission Earned (INR)', 'Settled (INR)']);

    $rows = $pdo->query("SELECT t.*,
        (SELECT COUNT(*) FROM orders o WHERE o.tenant_id = t.id) AS order_count,
        (SELECT COALESCE(SUM(total_amount), 0) FROM orders o WHERE o.tenant_id = t.id AND o.order_status != 'cancelled') AS gmv,
        (SELECT COALESCE(SUM(commission_amount), 0) FROM commission_ledger cl WHERE cl.tenant_id = t.id AND cl.type = 'debit') AS comm_earned,
        (SELECT COALESCE(SUM(ABS(commission_amount)), 0) FROM commission_ledger cl WHERE cl.tenant_id = t.id AND cl.type = 'settlement') AS comm_settled
        FROM tenants t ORDER BY t.id DESC")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $r) {
        fputcsv($out, [
            $r['id'],
            $r['name'],
            $r['subdomain'],
            $r['city'],
            $r['store_category'] ?? 'General',
            !empty($r['is_active']) ? 'Yes' : 'No',
            !empty($r['commission_paused']) ? 'Yes' : 'No',
            number_format((float)($r['commission_percent'] ?? 10), 2, '.', ''),
            number_format((float)($r['commission_limit'] ?? 5000), 2, '.', ''),
            number_format((float)($r['commission_balance'] ?? 0), 2, '.', ''),
            (int)$r['order_count'],
            number_format((float)$r['gmv'], 2, '.', ''),
            number_format((float)$r['comm_earned'], 2, '.', ''),
            number_format((float)$r['comm_settled'], 2, '.', ''),
        ]);
    }
    fclose($out);
    exit;
}

$alert = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $targetId = (int)($_POST['id'] ?? 0);

    if ($action === 'toggle_status' && $targetId > 0) {
        $pdo->prepare("UPDATE tenants SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = ?")
            ->execute([$targetId]);
        $alert = "✅ Store #{$targetId} active status updated.";
    } elseif ($action === 'toggle_auto_pause' && $targetId > 0) {
        $pdo->prepare("UPDATE tenants SET auto_pause_on_limit = CASE WHEN COALESCE(auto_pause_on_limit, 1) = 1 THEN 0 ELSE 1 END WHERE id = ?")
            ->execute([$targetId]);
        sync_tenant_commission_pause($pdo, $targetId);
        $alert = "✅ Store #{$targetId} credit-limit auto-pause setting updated.";
    } elseif ($action === 'edit_store' && $targetId > 0) {
        $name = trim($_POST['name'] ?? '');
        $subdomain = trim(preg_replace('/[^a-z0-9\-]/', '', strtolower(trim($_POST['subdomain'] ?? ''))), '-');
        $phone = normalize_phone($_POST['phone'] ?? '');
        $city = trim($_POST['city'] ?? 'Guwahati');
        $address = trim($_POST['address'] ?? '');
        $upiId = trim($_POST['upi_id'] ?? '');
        $storefrontType = trim($_POST['storefront_type'] ?? 'grocery');
        $storeCategory = trim($_POST['store_category'] ?? 'General');
        $commissionPercent = max(0, min(50, (float)($_POST['commission_percent'] ?? PLATFORM_COMMISSION_PERCENT)));
        $commissionLimit = max(0, (float)($_POST['commission_limit'] ?? DEFAULT_COMMISSION_LIMIT));
        $autoPause = isset($_POST['auto_pause_on_limit']) ? 1 : 0;
        $lat = is_numeric($_POST['lat'] ?? '') ? (float)$_POST['lat'] : 26.1445;
        $lng = is_numeric($_POST['lng'] ?? '') ? (float)$_POST['lng'] : 91.7362;
        $serviceRadiusKm = max(1, min(100, (float)($_POST['service_radius_km'] ?? 10)));

        $allowedTypes = array_keys(get_storefront_types());
        if (!in_array($storefrontType, $allowedTypes, true)) {
            $storefrontType = 'grocery';
        }

        if ($name !== '' && $subdomain !== '') {
            $stmtCheck = $pdo->prepare("SELECT id FROM tenants WHERE subdomain = ? AND id != ?");
            $stmtCheck->execute([$subdomain, $targetId]);
            if ($stmtCheck->fetch()) {
                $alert = "❌ Store slug '{$subdomain}' is already in use by another store.";
            } else {
                $stmtUp = $pdo->prepare("UPDATE tenants SET
                    name = ?, subdomain = ?, phone = ?, whatsapp_number = ?,
                    city = ?, address = ?, upi_id = ?, storefront_type = ?, store_category = ?,
                    lat = ?, lng = ?, service_radius_km = ?,
                    commission_percent = ?, commission_limit = ?, auto_pause_on_limit = ?
                    WHERE id = ?");
                $stmtUp->execute([
                    $name, $subdomain, $phone, $phone,
                    $city, $address, $upiId, $storefrontType, $storeCategory,
                    $lat, $lng, $serviceRadiusKm,
                    $commissionPercent, $commissionLimit, $autoPause, $targetId
                ]);
                sync_tenant_commission_pause($pdo, $targetId);
                $alert = "✅ Store #{$targetId} ({$name}) updated! Commission: {$commissionPercent}% (Limit: ₹" . number_format($commissionLimit) . ").";
            }
        }
    } elseif ($action === 'settle_commission' && $targetId > 0) {
        $settleAmt = (float)($_POST['amount'] ?? 0);
        $settleNote = trim($_POST['note'] ?? 'Commission settled');
        $res = settle_vendor_commission($pdo, $targetId, $settleAmt, $settleNote);
        if ($res['ok']) {
            $unpausedNote = empty($res['paused']) ? ' Store is active for orders.' : ' Store remains paused above credit limit.';
            $alert = "✅ Recorded ₹" . number_format($settleAmt, 2) . " settlement for Store #{$targetId} (New due: ₹" . number_format($res['new_balance'], 2) . ").{$unpausedNote}";
        } else {
            $alert = "❌ Settlement failed: " . ($res['error'] ?? 'Invalid amount');
        }
    } elseif ($action === 'reset_credentials' && $targetId > 0) {
        $adminPass = trim($_POST['admin_pass'] ?? '');
        $riderPass = trim($_POST['rider_pass'] ?? '');
        $resMsgs = [];

        if ($adminPass !== '') {
            $passHash = password_hash($adminPass, PASSWORD_DEFAULT);
            $stmtU = $pdo->prepare("UPDATE users SET password_hash = ? WHERE tenant_id = ? AND role = 'admin'");
            $stmtU->execute([$passHash, $targetId]);
            if ($stmtU->rowCount() === 0) {
                $pdo->prepare("INSERT INTO users (tenant_id, username, password_hash, role, display_name) VALUES (?, 'admin', ?, 'admin', 'Store Admin')")
                    ->execute([$targetId, $passHash]);
            }
            $resMsgs[] = "Store admin password updated";
        }

        if ($riderPass !== '') {
            $riderHash = password_hash($riderPass, PASSWORD_DEFAULT);
            $stmtR = $pdo->prepare("UPDATE agents SET password_hash = ? WHERE tenant_id = ?");
            $stmtR->execute([$riderHash, $targetId]);
            if ($stmtR->rowCount() === 0) {
                $pdo->prepare("INSERT INTO agents (tenant_id, fleet_type, username, password_hash, name, phone, is_active) VALUES (?, 'store', 'rider1', ?, 'Store Rider 1', '9854011223', 1)")
                    ->execute([$targetId, $riderHash]);
            }
            $resMsgs[] = "Store rider passwords updated";
        }

        $alert = "✅ " . (!empty($resMsgs) ? implode(' & ', $resMsgs) : 'No password entered') . " successfully!";
    } elseif ($action === 'delete_store' && $targetId > 1) {
        $pdo->prepare("DELETE FROM tenants WHERE id = ?")->execute([$targetId]);
        $alert = "🗑️ Store #{$targetId} and all associated records were permanently removed.";
    }
}

// Fetch stores with metrics
$sql = "SELECT t.*,
    (SELECT COUNT(*) FROM products p WHERE p.tenant_id = t.id) AS product_count,
    (SELECT COUNT(*) FROM orders o WHERE o.tenant_id = t.id) AS order_count,
    (SELECT COALESCE(SUM(total_amount), 0) FROM orders o WHERE o.tenant_id = t.id AND o.order_status != 'cancelled') AS gmv,
    (SELECT COALESCE(SUM(commission_amount), 0) FROM commission_ledger cl WHERE cl.tenant_id = t.id AND cl.type = 'debit') AS comm_earned
    FROM tenants t
    ORDER BY t.id DESC";
$stores = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

$totalStores = count($stores);
$activeStores = 0;
$pausedStores = 0;
$suspendedStores = 0;
$totalPlatformGmv = 0;
$totalPlatformOrders = 0;
$totalPlatformProducts = 0;
$totalCommissionDue = 0;
$totalCommissionEarned = (float)($pdo->query("SELECT COALESCE(SUM(commission_amount), 0) FROM commission_ledger WHERE type = 'debit'")->fetchColumn() ?: 0);
$totalCommissionReversed = (float)($pdo->query("SELECT COALESCE(SUM(ABS(commission_amount)), 0) FROM commission_ledger WHERE type = 'reversal'")->fetchColumn() ?: 0);
$netCommissionEarned = max(0.0, $totalCommissionEarned - $totalCommissionReversed);

$platformRiderCount = (int)$pdo->query("SELECT COUNT(*) FROM agents WHERE fleet_type = 'platform'")->fetchColumn();
$globalCustomerCount = (int)$pdo->query("SELECT COUNT(*) FROM customers")->fetchColumn();

foreach ($stores as &$s) {
    $totalPlatformGmv += (float)$s['gmv'];
    $totalPlatformOrders += (int)$s['order_count'];
    $totalPlatformProducts += (int)$s['product_count'];
    $totalCommissionDue += (float)($s['commission_balance'] ?? 0);

    if (empty($s['is_active'])) {
        $s['status_key'] = 'suspended';
        $suspendedStores++;
    } elseif (!empty($s['commission_paused'])) {
        $s['status_key'] = 'paused';
        $pausedStores++;
    } else {
        $s['status_key'] = 'active';
        $activeStores++;
    }
}
unset($s);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>SuperAdmin Console — <?= APP_NAME ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=Work+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
  <style>
    body { background: #0f172a; color: #f8fafc; font-family: 'Work Sans', sans-serif; margin: 0; padding: 24px; }
    .container { max-width: 1320px; margin: 0 auto; }
    .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; padding-bottom: 16px; border-bottom: 1px solid #334155; flex-wrap: wrap; gap: 12px; }
    .header h1 { font-family: 'Fraunces', serif; font-size: 1.8rem; margin: 0; color: #f8fafc; }
    .nav-pills { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
    .nav-pills a { color: #cbd5e1; text-decoration: none; font-size: 0.86rem; font-weight: 600; padding: 8px 13px; border-radius: 8px; background: #1e293b; border: 1px solid #334155; }
    .nav-pills a.active { background: #22c55e; color: #022c22; border-color: #22c55e; }

    .kpi-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 28px; }
    @media (max-width: 960px) { .kpi-grid { grid-template-columns: 1fr 1fr; } }
    @media (max-width: 540px) { .kpi-grid { grid-template-columns: 1fr; } }
    .kpi-card { background: #1e293b; border: 1px solid #334155; border-radius: 12px; padding: 20px; }
    .kpi-title { font-size: 0.78rem; font-weight: 700; text-transform: uppercase; color: #94a3b8; margin-bottom: 6px; }
    .kpi-value { font-size: 1.75rem; font-weight: 700; color: #fff; font-family: 'Fraunces', serif; }
    .kpi-sub { font-size: 0.78rem; color: #64748b; margin-top: 4px; }

    .action-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; flex-wrap: wrap; gap: 12px; }
    .action-btns { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .btn-create { display: inline-flex; align-items: center; gap: 8px; background: #22c55e; color: #022c22; padding: 10px 18px; border-radius: 8px; font-weight: 700; text-decoration: none; font-size: 0.9rem; }
    .btn-export { display: inline-flex; align-items: center; gap: 6px; background: #38bdf8; color: #0f172a; padding: 10px 16px; border-radius: 8px; font-weight: 700; text-decoration: none; font-size: 0.9rem; }
    .btn-backup { display: inline-flex; align-items: center; gap: 6px; background: #6366f1; color: #fff; padding: 10px 16px; border-radius: 8px; font-weight: 700; text-decoration: none; font-size: 0.9rem; }

    .filter-bar { background: #1e293b; border: 1px solid #334155; border-radius: 12px; padding: 14px 18px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; gap: 14px; flex-wrap: wrap; }
    .search-input-wrap { flex: 1; min-width: 260px; }
    .search-input-wrap input { width: 100%; padding: 10px 14px; background: #0f172a; border: 1px solid #334155; border-radius: 8px; color: #fff; font-size: 0.9rem; box-sizing: border-box; }
    .filter-pills { display: flex; gap: 6px; flex-wrap: wrap; }
    .tab-pill { background: #0f172a; border: 1px solid #334155; color: #94a3b8; padding: 7px 14px; border-radius: 999px; font-size: 0.82rem; font-weight: 600; cursor: pointer; }
    .tab-pill.active { background: #38bdf8; color: #0f172a; border-color: #38bdf8; font-weight: 700; }

    .stores-card { background: #1e293b; border: 1px solid #334155; border-radius: 12px; padding: 20px; overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; text-align: left; font-size: 0.88rem; }
    th { padding: 12px 14px; border-bottom: 1px solid #334155; color: #94a3b8; font-size: 0.76rem; text-transform: uppercase; font-weight: 700; }
    td { padding: 14px; border-bottom: 1px solid #334155; color: #cbd5e1; vertical-align: middle; }

    .badge { display: inline-block; padding: 4px 8px; border-radius: 6px; font-size: 0.74rem; font-weight: 700; text-transform: uppercase; border: none; cursor: pointer; }
    .badge-active { background: rgba(34, 197, 94, 0.2); color: #86efac; border: 1px solid #22c55e; }
    .badge-warning { background: rgba(245, 158, 11, 0.2); color: #fde68a; border: 1px solid #f59e0b; }
    .badge-expired { background: rgba(239, 68, 68, 0.2); color: #fca5a5; border: 1px solid #ef4444; }

    .btn-action { padding: 6px 10px; border-radius: 6px; font-size: 0.78rem; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 4px; border: none; }
    .btn-login { background: #3b82f6; color: #fff; }
    .btn-rider { background: #15803d; color: #fff; }
    .btn-view { background: #0ea5e9; color: #0f172a; }
    .btn-edit { background: #475569; color: #fff; }
    .btn-pass { background: #7c3aed; color: #fff; }
    .btn-renew { background: #eab308; color: #422006; }
    .btn-delete { background: rgba(239,68,68,0.2); color: #f87171; border: 1px solid rgba(239,68,68,0.4); }

    .alert-banner { background: rgba(34, 197, 94, 0.16); border: 1px solid #22c55e; color: #86efac; padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; }

    .modal-backdrop { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.72); z-index: 9999; align-items: center; justify-content: center; padding: 20px; }
    .modal-backdrop.open { display: flex; }
    .modal-box { background: #1e293b; border: 1px solid #334155; border-radius: 14px; width: 100%; max-width: 600px; padding: 24px; max-height: 90vh; overflow-y: auto; }
    .modal-box h2 { font-family: 'Fraunces', serif; margin: 0 0 16px 0; font-size: 1.35rem; color: #fff; }
    .modal-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
    @media(max-width: 520px) { .modal-grid { grid-template-columns: 1fr; } }
    .fg { margin-bottom: 12px; }
    .fg label { display: block; font-size: 0.76rem; font-weight: 700; text-transform: uppercase; color: #94a3b8; margin-bottom: 5px; }
    .fg input, .fg select { width: 100%; padding: 10px 12px; background: #0f172a; border: 1px solid #334155; border-radius: 8px; color: #fff; font-size: 0.92rem; box-sizing: border-box; }
    .modal-footer { display: flex; justify-content: flex-end; gap: 10px; margin-top: 20px; padding-top: 14px; border-top: 1px solid #334155; }
    .btn-modal-cancel { background: #334155; color: #cbd5e1; border: none; padding: 9px 18px; border-radius: 8px; font-weight: 600; cursor: pointer; }
    .btn-modal-save { background: #22c55e; color: #022c22; border: none; padding: 9px 20px; border-radius: 8px; font-weight: 700; cursor: pointer; }
  </style>
</head>
<body>
  <div class="container">
    <div class="header">
      <div>
        <span style="font-size:0.75rem;font-weight:700;color:#22c55e;text-transform:uppercase;"><?= APP_NAME ?> Commission SaaS (₹0 Setup Fee)</span>
        <h1>Master Control Console</h1>
      </div>
      <div class="nav-pills">
        <a href="/superadmin/" class="active">🏪 Vendors &amp; Commission</a>
        <a href="/superadmin/fleet.php">🛵 Platform Fleet (<?= $platformRiderCount ?>)</a>
        <a href="/superadmin/orders.php">📦 Orders &amp; Customers (<?= $globalCustomerCount ?>)</a>
        <a href="/" target="_blank">🛍️ Unified Storefront ↗</a>
        <a href="/superadmin/logout.php" style="color:#f87171;">Logout ↩</a>
      </div>
    </div>

    <?php if ($alert): ?>
      <div class="alert-banner"><?= $alert ?></div>
    <?php endif; ?>

    <div class="kpi-grid">
      <div class="kpi-card">
        <div class="kpi-title">Onboarded Vendors</div>
        <div class="kpi-value"><?= $totalStores ?></div>
        <div class="kpi-sub"><?= $activeStores ?> active &bull; <?= $pausedStores ?> limit-paused &bull; <?= $suspendedStores ?> suspended</div>
      </div>
      <div class="kpi-card">
        <div class="kpi-title">Platform GMV &amp; Orders</div>
        <div class="kpi-value" style="color:#86efac;">₹<?= number_format($totalPlatformGmv, 2) ?></div>
        <div class="kpi-sub"><?= number_format($totalPlatformOrders) ?> orders &bull; <?= $totalPlatformProducts ?> products</div>
      </div>
      <div class="kpi-card">
        <div class="kpi-title">Net Commission Earned</div>
        <div class="kpi-value" style="color:#38bdf8;">₹<?= number_format($netCommissionEarned, 2) ?></div>
        <div class="kpi-sub">Delivered orders minus cancellations</div>
      </div>
      <div class="kpi-card">
        <div class="kpi-title">Pending Vendor Dues</div>
        <div class="kpi-value" style="color:<?= $totalCommissionDue > 0 ? '#fde68a' : '#86efac' ?>;">₹<?= number_format($totalCommissionDue, 2) ?></div>
        <div class="kpi-sub">Payable by vendors to <?= APP_NAME ?></div>
      </div>
    </div>

    <div class="action-bar">
      <div>
        <h2 style="font-family:'Fraunces',serif;margin:0;font-size:1.3rem;">Vendor Stores &amp; Commission Ledger</h2>
      </div>
      <div class="action-btns">
        <a href="/superadmin/?export=csv" class="btn-export">📥 Export Commission CSV</a>
        <a href="/superadmin/backup.php" class="btn-backup">💾 Backup DB</a>
        <a href="/superadmin/provision.php" class="btn-create">➕ Onboard Vendor</a>
      </div>
    </div>

    <div class="filter-bar">
      <div class="search-input-wrap">
        <input type="text" id="storeSearch" placeholder="🔍 Search vendors by name, slug, category, phone, city..." oninput="filterStores()">
      </div>
      <div class="filter-pills">
        <button type="button" class="tab-pill active" data-filter="all" onclick="setFilter('all')">All (<?= $totalStores ?>)</button>
        <button type="button" class="tab-pill" data-filter="active" onclick="setFilter('active')">🟢 Active (<?= $activeStores ?>)</button>
        <button type="button" class="tab-pill" data-filter="paused" onclick="setFilter('paused')">🟡 Limit Paused (<?= $pausedStores ?>)</button>
        <button type="button" class="tab-pill" data-filter="suspended" onclick="setFilter('suspended')">🔴 Suspended (<?= $suspendedStores ?>)</button>
      </div>
    </div>

    <div class="stores-card">
      <table>
        <thead>
          <tr>
            <th>Vendor Store</th>
            <th>Category &amp; Geo</th>
            <th>Owner Contact</th>
            <th>Commission / Limit</th>
            <th>Status</th>
            <th>Catalog &amp; GMV</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($stores as $s): ?>
            <?php
              $searchPayload = strtolower($s['name'] . ' ' . $s['subdomain'] . ' ' . $s['phone'] . ' ' . ($s['city'] ?? '') . ' ' . ($s['store_category'] ?? ''));
              $due = (float)($s['commission_balance'] ?? 0);
              $lim = (float)($s['commission_limit'] ?? DEFAULT_COMMISSION_LIMIT);
            ?>
            <tr class="store-row"
                data-status="<?= $s['status_key'] ?>"
                data-search="<?= htmlspecialchars($searchPayload) ?>"
                data-store='<?= htmlspecialchars(json_encode($s), ENT_QUOTES, 'UTF-8') ?>'>
              <td>
                <div style="font-weight:700;color:#fff;font-size:0.96rem;">#<?= (int)$s['id'] ?> <?= htmlspecialchars($s['name']) ?></div>
                <div style="font-family:'JetBrains Mono',monospace;font-size:0.78rem;color:#94a3b8;margin-top:2px;">slug: <?= htmlspecialchars($s['subdomain']) ?></div>
                <div style="font-size:0.74rem;color:#64748b;">Onboarded: <?= date('d M Y', strtotime($s['created_at'] ?? 'now')) ?></div>
              </td>
              <td>
                <span style="display:inline-block;background:rgba(56,189,248,0.12);color:#38bdf8;padding:2px 8px;border-radius:4px;font-size:0.75rem;font-weight:600;border:1px solid rgba(56,189,248,0.25);">
                  <?= htmlspecialchars($s['store_category'] ?: 'General') ?>
                </span>
                <div style="font-size:0.76rem;color:#94a3b8;margin-top:4px;">
                  📍 <?= htmlspecialchars($s['city'] ?: 'Guwahati') ?> &bull; Radius <?= number_format((float)($s['service_radius_km'] ?? 10), 0) ?> km
                </div>
              </td>
              <td>
                <a href="https://wa.me/<?= preg_replace('/\D/', '', $s['phone']) ?>" target="_blank" style="color:#86efac;text-decoration:none;font-weight:600;font-size:0.86rem;">
                  💬 <?= htmlspecialchars($s['phone']) ?>
                </a>
                <div style="font-size:0.75rem;color:#94a3b8;margin-top:2px;"><?= htmlspecialchars($s['address'] ?: '') ?></div>
              </td>
              <td>
                <div style="font-weight:700;font-size:0.92rem;color:#38bdf8;"><?= number_format((float)($s['commission_percent'] ?? PLATFORM_COMMISSION_PERCENT), 1) ?>%</div>
                <div style="font-size:0.8rem;color:<?= $due >= $lim && $lim > 0 ? '#fca5a5' : ($due > 0 ? '#fde68a' : '#86efac') ?>;font-weight:600;">
                  Due: ₹<?= number_format($due, 2) ?> / ₹<?= number_format($lim, 0) ?>
                </div>
                <form method="post" style="margin-top:4px;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="toggle_auto_pause">
                  <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                  <button type="submit" style="background:none;border:none;padding:0;color:#94a3b8;font-size:0.72rem;cursor:pointer;text-decoration:underline;">
                    Auto-pause: <?= !empty($s['auto_pause_on_limit']) ? 'ON' : 'OFF' ?>
                  </button>
                </form>
              </td>
              <td>
                <form method="post" style="display:inline;" onsubmit="return confirm('Toggle active status for <?= htmlspecialchars(addslashes($s['name'])) ?>?');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="toggle_status">
                  <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                  <?php if ($s['status_key'] === 'suspended'): ?>
                    <button type="submit" class="badge badge-expired">🔴 Suspended</button>
                  <?php elseif ($s['status_key'] === 'paused'): ?>
                    <button type="submit" class="badge badge-warning">🟡 Limit Paused</button>
                  <?php else: ?>
                    <button type="submit" class="badge badge-active">🟢 Active</button>
                  <?php endif; ?>
                </form>
              </td>
              <td>
                <div style="font-weight:600;color:#fff;"><?= (int)$s['product_count'] ?> items &bull; <?= (int)$s['order_count'] ?> orders</div>
                <div style="font-size:0.78rem;color:#86efac;">₹<?= number_format((float)$s['gmv'], 2) ?> GMV</div>
                <div style="font-size:0.74rem;color:#38bdf8;">Earned: ₹<?= number_format((float)$s['comm_earned'], 2) ?></div>
              </td>
              <td>
                <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                  <a href="/?store_id=<?= (int)$s['id'] ?>" target="_blank" class="btn-action btn-view" title="View inside unified Aapnastore">🛍️ Listing</a>
                  <a href="/superadmin/impersonate.php?id=<?= (int)$s['id'] ?>" target="_blank" class="btn-action btn-login">⚡ Admin</a>
                  <a href="/agent/login.php?store=<?= urlencode($s['subdomain']) ?>" target="_blank" class="btn-action btn-rider">🛵 Rider</a>
                  <button type="button" class="btn-action btn-edit" onclick="openEditModal(<?= (int)$s['id'] ?>)">✏️ Edit</button>
                  <button type="button" class="btn-action btn-pass" onclick="openResetModal(<?= (int)$s['id'] ?>, '<?= htmlspecialchars(addslashes($s['name'])) ?>')">🔑 Pass</button>
                  <button type="button" class="btn-action btn-renew" onclick="openSettleModal(<?= (int)$s['id'] ?>, '<?= htmlspecialchars(addslashes($s['name'])) ?>', <?= $due ?>)">💰 Settle</button>
                  <?php if ((int)$s['id'] > 1): ?>
                    <form method="post" style="display:inline;" onsubmit="return confirm('⚠️ Permanently delete store <?= htmlspecialchars(addslashes($s['name'])) ?> and ALL its data?');">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete_store">
                      <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                      <button type="submit" class="btn-action btn-delete" title="Delete vendor">🗑️</button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <div id="noStoreMsg" style="display:none;text-align:center;padding:32px;color:#94a3b8;">No vendors match your search or filter.</div>
    </div>
  </div>

  <!-- Edit Store Modal -->
  <div class="modal-backdrop" id="editModal">
    <div class="modal-box">
      <h2>✏️ Edit Vendor Store</h2>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="edit_store">
        <input type="hidden" name="id" id="editId">

        <div class="modal-grid">
          <div class="fg"><label>Store Name *</label><input type="text" name="name" id="editName" required></div>
          <div class="fg"><label>Internal Slug *</label><input type="text" name="subdomain" id="editSubdomain" required></div>
        </div>
        <div class="modal-grid">
          <div class="fg"><label>Owner Phone *</label><input type="text" name="phone" id="editPhone" required></div>
          <div class="fg"><label>City</label><input type="text" name="city" id="editCity"></div>
        </div>
        <div class="fg"><label>Address</label><input type="text" name="address" id="editAddress"></div>
        <div class="modal-grid">
          <div class="fg"><label>Marketplace Category</label><input type="text" name="store_category" id="editStoreCategory"></div>
          <div class="fg"><label>UPI ID</label><input type="text" name="upi_id" id="editUpiId"></div>
        </div>
        <div class="modal-grid">
          <div class="fg">
            <label>Storefront Type</label>
            <select name="storefront_type" id="editStorefrontType">
              <?php foreach (get_storefront_types() as $stKey => $stVal): ?>
                <option value="<?= htmlspecialchars($stKey) ?>"><?= htmlspecialchars($stVal['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="fg"><label>Service Radius (km)</label><input type="number" step="0.5" min="1" name="service_radius_km" id="editRadius"></div>
        </div>
        <div class="modal-grid">
          <div class="fg"><label>Latitude</label><input type="number" step="0.000001" name="lat" id="editLat"></div>
          <div class="fg"><label>Longitude</label><input type="number" step="0.000001" name="lng" id="editLng"></div>
        </div>
        <div class="modal-grid">
          <div class="fg"><label>Commission Rate (%)</label><input type="number" step="0.5" min="0" max="50" name="commission_percent" id="editCommissionPercent" required></div>
          <div class="fg"><label>Credit Limit (₹)</label><input type="number" step="100" min="0" name="commission_limit" id="editCommissionLimit" required></div>
        </div>
        <label style="display:flex;align-items:center;gap:8px;color:#e2e8f0;font-size:0.88rem;cursor:pointer;">
          <input type="checkbox" name="auto_pause_on_limit" id="editAutoPause" value="1"> Auto-pause ordering when unpaid dues reach credit limit
        </label>

        <div class="modal-footer">
          <button type="button" class="btn-modal-cancel" onclick="closeEditModal()">Cancel</button>
          <button type="submit" class="btn-modal-save">Save Changes</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Settle Commission Modal -->
  <div class="modal-backdrop" id="settleModal">
    <div class="modal-box" style="max-width:440px;">
      <h2>💰 Record Commission Settlement</h2>
      <p style="color:#94a3b8;font-size:0.85rem;margin-top:0;" id="settleStoreLabel"></p>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="settle_commission">
        <input type="hidden" name="id" id="settleId">
        <div class="fg"><label>Amount Received (₹) *</label><input type="number" step="0.01" min="0.01" name="amount" id="settleAmount" required></div>
        <div class="fg"><label>Payment Reference / Note</label><input type="text" name="note" value="UPI / Bank settlement"></div>
        <div class="modal-footer">
          <button type="button" class="btn-modal-cancel" onclick="closeSettleModal()">Cancel</button>
          <button type="submit" class="btn-modal-save">Record Settlement</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Reset Passwords Modal -->
  <div class="modal-backdrop" id="resetModal">
    <div class="modal-box" style="max-width:460px;">
      <h2>🔑 Reset Credentials</h2>
      <p style="color:#94a3b8;font-size:0.85rem;margin-top:0;" id="resetStoreLabel"></p>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="reset_credentials">
        <input type="hidden" name="id" id="resetId">
        <div class="fg"><label>New Vendor Admin Password</label><input type="text" name="admin_pass" id="resetAdminPass" value="admin#2026"></div>
        <div class="fg"><label>New Store Rider Password</label><input type="text" name="rider_pass" id="resetRiderPass" value="123456"></div>
        <div class="modal-footer">
          <button type="button" class="btn-modal-cancel" onclick="closeResetModal()">Cancel</button>
          <button type="submit" class="btn-modal-save" style="background:#7c3aed;color:#fff;">Update Passwords</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    let currentFilter = 'all';
    function setFilter(filter) {
      currentFilter = filter;
      document.querySelectorAll('.tab-pill').forEach(btn => btn.classList.toggle('active', btn.getAttribute('data-filter') === filter));
      filterStores();
    }
    function filterStores() {
      const q = document.getElementById('storeSearch').value.toLowerCase().trim();
      let visible = 0;
      document.querySelectorAll('.store-row').forEach(row => {
        const st = row.getAttribute('data-status');
        const search = row.getAttribute('data-search') || '';
        const okFilter = (currentFilter === 'all') || (st === currentFilter);
        const okQuery = !q || search.includes(q);
        row.style.display = (okFilter && okQuery) ? '' : 'none';
        if (okFilter && okQuery) visible++;
      });
      document.getElementById('noStoreMsg').style.display = visible === 0 ? 'block' : 'none';
    }
    function openEditModal(storeId) {
      const row = document.querySelector(`.store-row [onclick="openEditModal(${storeId})"]`)?.closest('.store-row');
      if (!row) return;
      const d = JSON.parse(row.getAttribute('data-store'));
      document.getElementById('editId').value = d.id;
      document.getElementById('editName').value = d.name || '';
      document.getElementById('editSubdomain').value = d.subdomain || '';
      document.getElementById('editPhone').value = d.phone || '';
      document.getElementById('editCity').value = d.city || '';
      document.getElementById('editAddress').value = d.address || '';
      document.getElementById('editStoreCategory').value = d.store_category || 'General';
      document.getElementById('editUpiId').value = d.upi_id || '';
      document.getElementById('editStorefrontType').value = d.storefront_type || 'grocery';
      document.getElementById('editLat').value = d.lat ?? 26.1445;
      document.getElementById('editLng').value = d.lng ?? 91.7362;
      document.getElementById('editRadius').value = d.service_radius_km ?? 10;
      document.getElementById('editCommissionPercent').value = d.commission_percent ?? 10;
      document.getElementById('editCommissionLimit').value = d.commission_limit ?? 5000;
      document.getElementById('editAutoPause').checked = Number(d.auto_pause_on_limit ?? 1) === 1;
      document.getElementById('editModal').classList.add('open');
    }
    function closeEditModal() { document.getElementById('editModal').classList.remove('open'); }
    function openSettleModal(id, name, bal) {
      document.getElementById('settleId').value = id;
      document.getElementById('settleStoreLabel').textContent = 'Store: ' + name + ' (Current Due: ₹' + Number(bal).toFixed(2) + ')';
      document.getElementById('settleAmount').value = bal > 0 ? Number(bal).toFixed(2) : '';
      document.getElementById('settleModal').classList.add('open');
    }
    function closeSettleModal() { document.getElementById('settleModal').classList.remove('open'); }
    function openResetModal(id, name) {
      document.getElementById('resetId').value = id;
      document.getElementById('resetStoreLabel').textContent = 'Resetting login credentials for: ' + name;
      document.getElementById('resetModal').classList.add('open');
    }
    function closeResetModal() { document.getElementById('resetModal').classList.remove('open'); }
    window.addEventListener('click', e => { if (e.target.classList.contains('modal-backdrop')) e.target.classList.remove('open'); });
  </script>
</body>
</html>
