<?php
/**
 * Aapnastore - Delivery Rider Login (Store Riders & Platform Fleet)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/tenant.php';
require_once __DIR__ . '/../includes/security.php';

$pdo = get_db();
$tenant = resolve_tenant();

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $fleetMode = trim($_POST['fleet_mode'] ?? ($tenant ? 'store' : 'platform'));

    $cleanPhone = normalize_phone($username);
    $p10 = strlen($cleanPhone) >= 10 ? substr($cleanPhone, -10) : '';

    $agent = null;
    if ($fleetMode === 'platform' || !$tenant) {
        if ($p10 !== '') {
            $stmt = $pdo->prepare("SELECT * FROM agents WHERE fleet_type = 'platform' AND (username = ? OR phone = ? OR phone LIKE ?) LIMIT 1");
            $stmt->execute([$username, $cleanPhone, "%$p10"]);
        } else {
            $stmt = $pdo->prepare("SELECT * FROM agents WHERE fleet_type = 'platform' AND username = ? LIMIT 1");
            $stmt->execute([$username]);
        }
        $agent = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // Fallback to store rider if store context exists
    if (!$agent && $tenant) {
        if ($p10 !== '') {
            $stmt = $pdo->prepare("SELECT * FROM agents WHERE tenant_id = ? AND (username = ? OR phone = ? OR phone LIKE ?) LIMIT 1");
            $stmt->execute([(int)$tenant['id'], $username, $cleanPhone, "%$p10"]);
        } else {
            $stmt = $pdo->prepare("SELECT * FROM agents WHERE tenant_id = ? AND username = ? LIMIT 1");
            $stmt->execute([(int)$tenant['id'], $username]);
        }
        $agent = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if ($agent && password_verify($password, $agent['password_hash'])) {
        if (empty($agent['is_active'])) {
            $error = "Your rider account is inactive. Please contact admin.";
        } else {
            if (PHP_SAPI !== 'cli') {
                session_regenerate_id(true);
            }
            $_SESSION['galamaal_agent'] = [
                'id' => (int)$agent['id'],
                'tenant_id' => $agent['tenant_id'] ? (int)$agent['tenant_id'] : null,
                'fleet_type' => $agent['fleet_type'] ?? 'store',
                'name' => $agent['name'],
                'phone' => $agent['phone'],
            ];
            $storeParam = ($tenant && ($agent['fleet_type'] ?? 'store') !== 'platform')
                ? '?store=' . urlencode($tenant['subdomain'])
                : '';
            if ($tenant && ($agent['fleet_type'] ?? 'store') !== 'platform') {
                $_SESSION['active_store'] = $tenant['subdomain'];
            }
            header("Location: /agent/index.php" . $storeParam);
            exit;
        }
    } else {
        $error = "Invalid rider username/phone or password.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
  <title>Rider Login — <?= htmlspecialchars($tenant['name'] ?? APP_NAME . ' Fleet') ?></title>
  <link rel="stylesheet" href="/assets/css/style.css">
  <style>
    .rider-login-wrap { min-height: 100vh; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 20px; background: #081c15; }
    .rider-card { width: 100%; max-width: 390px; background: #fff; border-radius: 20px; padding: 32px 24px; box-shadow: 0 20px 40px rgba(0,0,0,0.4); text-align: center; }
    .fg { margin-bottom: 16px; text-align: left; }
    .fg label { display: block; font-size: 0.8rem; font-weight: 700; color: #475569; margin-bottom: 6px; text-transform: uppercase; }
    .fg input, .fg select { width: 100%; padding: 12px; border: 1.5px solid #cbd5e1; border-radius: 10px; font-size: 1rem; box-sizing: border-box; }
    .btn-submit { width: 100%; padding: 14px; background: #0C9C2E; color: #fff; border: none; border-radius: 12px; font-weight: 700; font-size: 1.05rem; cursor: pointer; margin-top: 8px; }
  </style>
</head>
<body class="rider-login-wrap">
  <div class="rider-card">
    <div style="font-size:2.6rem;margin-bottom:8px;">🛵</div>
    <h2 style="color:#087A2E;margin:0 0 4px;"><?= APP_NAME ?> Rider Portal</h2>
    <p style="font-size:0.85rem;color:#64748b;margin-bottom:22px;">
      <?= $tenant ? htmlspecialchars($tenant['name']) : 'Platform Fleet & Store Riders' ?>
    </p>

    <?php if ($error): ?>
      <div style="background:#fee2e2;color:#b91c1c;padding:10px;border-radius:8px;font-size:0.85rem;margin-bottom:16px;">
        <?= htmlspecialchars($error) ?>
      </div>
    <?php endif; ?>

    <form method="POST">
      <?= csrf_field() ?>
      <?php if ($tenant): ?>
        <div class="fg">
          <label>Login As</label>
          <select name="fleet_mode">
            <option value="store">Store Rider (<?= htmlspecialchars($tenant['name']) ?>)</option>
            <option value="platform"><?= APP_NAME ?> Platform Fleet Rider</option>
          </select>
        </div>
      <?php else: ?>
        <input type="hidden" name="fleet_mode" value="platform">
      <?php endif; ?>
      <div class="fg">
        <label>Username / Mobile Number</label>
        <input type="text" name="username" placeholder="e.g. rider1 or 9854011223" required autofocus>
      </div>
      <div class="fg">
        <label>Password</label>
        <input type="password" name="password" placeholder="Enter password" required>
      </div>
      <button type="submit" class="btn-submit">Log in to Deliveries</button>
    </form>
  </div>
</body>
</html>
