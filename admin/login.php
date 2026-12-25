<?php
/**
 * Aapnastore - Vendor Admin & Staff Login
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/tenant.php';
require_once __DIR__ . '/../includes/security.php';

$pdo = get_db();
$tenant = resolve_tenant();
if (!$tenant) {
    $tenant = $pdo->query("SELECT * FROM tenants ORDER BY id ASC LIMIT 1")->fetch();
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $storeSlugInput = trim($_POST['store_slug'] ?? '');

    if ($storeSlugInput !== '') {
        $stmtT = $pdo->prepare("SELECT * FROM tenants WHERE subdomain = ? LIMIT 1");
        $stmtT->execute([$storeSlugInput]);
        $foundT = $stmtT->fetch();
        if ($foundT) {
            $tenant = $foundT;
        }
    }

    if (!$tenant) {
        $error = "No vendor store found.";
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE tenant_id = ? AND username = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([(int)$tenant['id'], $username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            if (PHP_SAPI !== 'cli') {
                session_regenerate_id(true);
            }
            $sessId = session_id() ?: bin2hex(random_bytes(16));
            $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
            $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';

            $stmtS = $pdo->prepare("INSERT INTO sessions (tenant_id, user_id, session_token, session_id, ip_address, user_agent, logged_in_at, last_seen_at, is_revoked) VALUES (?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, 0)");
            $stmtS->execute([$user['tenant_id'], $user['id'], $sessId, $sessId, $ip, $ua]);
            $sessionRowId = (int)$pdo->lastInsertId();

            $_SESSION['galamaal_user'] = [
                'id' => $user['id'],
                'tenant_id' => $user['tenant_id'],
                'username' => $user['username'],
                'role' => $user['role'],
                'display_name' => $user['display_name'],
                'session_row_id' => $sessionRowId
            ];
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['tenant_id'] = $user['tenant_id'];
            $_SESSION['active_store'] = $tenant['subdomain'];
            if (!headers_sent()) {
                setcookie('active_store', $tenant['subdomain'], time() + 86400 * 30, '/');
            }
            header("Location: /admin/dashboard.php?store=" . urlencode($tenant['subdomain']));
            exit;
        } else {
            $error = "Invalid username or password for " . htmlspecialchars($tenant['name']);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Vendor Admin Login — <?= htmlspecialchars($tenant['name'] ?? APP_NAME) ?></title>
  <link rel="stylesheet" href="/admin/assets/admin.css">
  <style>
    .login-wrap { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; background: linear-gradient(135deg, #081c15, #1b4332); }
    .login-box { width: 100%; max-width: 390px; background: #fff; border-radius: 16px; padding: 32px 28px; box-shadow: 0 20px 40px rgba(0,0,0,0.3); }
    .login-logo { font-size: 2.2rem; text-align: center; margin-bottom: 8px; }
    .login-title { font-size: 1.3rem; font-weight: 800; text-align: center; color: #087A2E; margin: 0 0 4px; }
    .login-subtitle { font-size: 0.85rem; color: #64748b; text-align: center; margin-bottom: 22px; }
    .fg { margin-bottom: 14px; }
    .fg label { display: block; font-size: 0.78rem; font-weight: 700; color: #475569; margin-bottom: 6px; text-transform: uppercase; }
    .fg input { width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 0.95rem; box-sizing: border-box; }
    .login-btn { width: 100%; padding: 12px; background: #0C9C2E; color: #fff; border: none; border-radius: 8px; font-weight: 700; font-size: 1rem; cursor: pointer; margin-top: 8px; }
    .login-btn:hover { background: #087A2E; }
    .err-msg { background: #fee2e2; color: #b91c1c; padding: 10px; border-radius: 8px; font-size: 0.84rem; margin-bottom: 16px; text-align: center; }
  </style>
</head>
<body class="login-wrap">
  <div class="login-box">
    <div class="login-logo">🏪</div>
    <h2 class="login-title">Vendor Admin Portal</h2>
    <p class="login-subtitle"><?= htmlspecialchars($tenant['name'] ?? APP_NAME) ?></p>

    <?php if ($error): ?>
      <div class="err-msg"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="store_slug" value="<?= htmlspecialchars($tenant['subdomain'] ?? '') ?>">
      <div class="fg">
        <label>Username</label>
        <input type="text" name="username" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" placeholder="admin" required autofocus>
      </div>
      <div class="fg">
        <label>Password</label>
        <input type="password" name="password" placeholder="Enter password" required>
      </div>
      <button type="submit" class="login-btn">Log in to Vendor Panel</button>
    </form>

    <div style="margin-top:20px;text-align:center;font-size:0.78rem;color:#64748b;">
      Powered by <strong><?= APP_NAME ?></strong> &bull; <a href="/" style="color:#087A2E;text-decoration:none;">Marketplace Home</a>
    </div>
  </div>
</body>
</html>
