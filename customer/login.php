<?php
/**
 * Aapnastore - Global Customer Login & Registration (Works across all vendors)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/helpers.php';

$pdo = get_db();

if (!empty($_SESSION['aapnastore_customer']['id'])) {
    header('Location: /customer/index.php');
    exit;
}

$error = '';
$success = '';
$otpPreview = '';
$tab = $_GET['tab'] ?? 'login';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $form = $_POST['form'] ?? 'login';

    if ($form === 'login') {
        $phone = normalize_phone($_POST['phone'] ?? '');
        $password = $_POST['password'] ?? '';
        if (!is_valid_phone($phone) || $password === '') {
            $error = 'Enter your 10-digit mobile number and password.';
        } else {
            $stmt = $pdo->prepare("SELECT * FROM customers WHERE phone = ? AND is_active = 1 LIMIT 1");
            $stmt->execute([$phone]);
            $cust = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($cust && !empty($cust['password_hash']) && password_verify($password, $cust['password_hash'])) {
                if (PHP_SAPI !== 'cli') {
                    session_regenerate_id(true);
                }
                $_SESSION['aapnastore_customer'] = [
                    'id' => (int)$cust['id'],
                    'name' => $cust['name'],
                    'phone' => $cust['phone'],
                    'email' => $cust['email'] ?? '',
                ];
                $next = (!empty($_GET['redirect']) && str_starts_with($_GET['redirect'], '/')) ? $_GET['redirect'] : '/customer/index.php';
                header("Location: {$next}");
                exit;
            }
            $error = 'Invalid mobile number or password.';
        }
    } elseif ($form === 'request_otp') {
        $tab = 'otp';
        $phone = normalize_phone($_POST['phone'] ?? '');
        if (!is_valid_phone($phone)) {
            $error = 'Enter a valid 10-digit mobile number.';
        } else {
            $otp = (string)random_int(100000, 999999);
            $expires = date('Y-m-d H:i:s', time() + 600);
            $stmt = $pdo->prepare("SELECT id FROM customers WHERE phone = ? LIMIT 1");
            $stmt->execute([$phone]);
            $cid = $stmt->fetchColumn();
            if (!$cid) {
                $pdo->prepare("INSERT INTO customers (name, phone, whatsapp, otp_code, otp_expires_at, is_active) VALUES (?, ?, ?, ?, ?, 1)")
                    ->execute(['Aapnastore Shopper', $phone, $phone, $otp, $expires]);
            } else {
                $pdo->prepare("UPDATE customers SET otp_code = ?, otp_expires_at = ? WHERE id = ?")
                    ->execute([$otp, $expires, $cid]);
            }
            $success = "OTP sent to +91 {$phone} (valid for 10 mins).";
            $otpPreview = $otp; // Ready for SMS gateway integration
            $_SESSION['_otp_phone'] = $phone;
        }
    } elseif ($form === 'verify_otp') {
        $tab = 'otp';
        $phone = normalize_phone($_POST['phone'] ?? ($_SESSION['_otp_phone'] ?? ''));
        $otp = trim($_POST['otp'] ?? '');
        if (!is_valid_phone($phone) || $otp === '') {
            $error = 'Enter your mobile number and 6-digit OTP.';
        } else {
            $stmt = $pdo->prepare("SELECT * FROM customers WHERE phone = ? AND is_active = 1 LIMIT 1");
            $stmt->execute([$phone]);
            $cust = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($cust && !empty($cust['otp_code']) && hash_equals((string)$cust['otp_code'], $otp) && strtotime((string)$cust['otp_expires_at']) >= time()) {
                $pdo->prepare("UPDATE customers SET otp_code = NULL, otp_expires_at = NULL WHERE id = ?")->execute([$cust['id']]);
                if (PHP_SAPI !== 'cli') {
                    session_regenerate_id(true);
                }
                $_SESSION['aapnastore_customer'] = [
                    'id' => (int)$cust['id'],
                    'name' => $cust['name'],
                    'phone' => $cust['phone'],
                    'email' => $cust['email'] ?? '',
                ];
                header('Location: /customer/index.php');
                exit;
            }
            $error = 'Invalid or expired OTP.';
        }
    } elseif ($form === 'register') {
        $tab = 'register';
        $name = trim($_POST['name'] ?? '');
        $phone = normalize_phone($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $address = trim($_POST['address'] ?? '');
        if ($name === '' || !is_valid_phone($phone) || strlen($password) < 6) {
            $error = 'Provide full name, valid 10-digit phone, and password (min 6 characters).';
        } else {
            $stmt = $pdo->prepare("SELECT id, password_hash FROM customers WHERE phone = ? LIMIT 1");
            $stmt->execute([$phone]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);
            $hash = password_hash($password, PASSWORD_DEFAULT);
            if ($existing && !empty($existing['password_hash'])) {
                $error = 'An account with this mobile number already exists. Please log in.';
            } else {
                if ($existing) {
                    $cid = (int)$existing['id'];
                    $pdo->prepare("UPDATE customers SET name = ?, email = ?, password_hash = ?, address = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
                        ->execute([$name, $email ?: null, $hash, $address, $cid]);
                } else {
                    $pdo->prepare("INSERT INTO customers (name, phone, email, whatsapp, address, password_hash, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)")
                        ->execute([$name, $phone, $email ?: null, $phone, $address, $hash]);
                    $cid = (int)$pdo->lastInsertId();
                }
                if ($address !== '') {
                    $pdo->prepare("INSERT INTO customer_addresses (customer_id, label, recipient_name, phone, address_line, is_default) VALUES (?, 'Home', ?, ?, ?, 1)")
                        ->execute([$cid, $name, $phone, $address]);
                }
                if (PHP_SAPI !== 'cli') {
                    session_regenerate_id(true);
                }
                $_SESSION['aapnastore_customer'] = [
                    'id' => $cid,
                    'name' => $name,
                    'phone' => $phone,
                    'email' => $email,
                ];
                header('Location: /customer/index.php');
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Customer Account — <?= APP_NAME ?></title>
  <style>
    body { margin:0; font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif; background:#f8fafc; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:20px; }
    .card { width:100%; max-width:420px; background:#fff; border:1px solid #e2e8f0; border-radius:18px; padding:28px; box-shadow:0 12px 32px rgba(15,23,42,0.08); }
    .brand { display:flex; align-items:center; gap:10px; margin-bottom:16px; text-decoration:none; color:#087A2E; font-weight:900; font-size:1.3rem; }
    .tabs { display:flex; gap:6px; background:#f1f5f9; padding:4px; border-radius:10px; margin-bottom:18px; }
    .tabs button { flex:1; border:none; background:none; padding:9px 8px; border-radius:8px; font-weight:700; font-size:0.85rem; color:#475569; cursor:pointer; }
    .tabs button.active { background:#0C9C2E; color:#fff; }
    .fg { margin-bottom:12px; }
    .fg label { display:block; font-size:0.78rem; font-weight:700; color:#475569; margin-bottom:5px; text-transform:uppercase; }
    .fg input, .fg textarea { width:100%; padding:10px 12px; border:1px solid #cbd5e1; border-radius:8px; font-size:0.94rem; box-sizing:border-box; }
    .btn { width:100%; padding:12px; border:none; border-radius:10px; background:#0C9C2E; color:#fff; font-weight:800; font-size:0.98rem; cursor:pointer; margin-top:6px; }
    .btn:hover { background:#087A2E; }
    .err { background:#fee2e2; color:#991b1b; padding:10px 12px; border-radius:8px; font-size:0.85rem; margin-bottom:12px; font-weight:600; }
    .ok { background:#dcfce7; color:#166534; padding:10px 12px; border-radius:8px; font-size:0.85rem; margin-bottom:12px; font-weight:600; }
  </style>
</head>
<body>
  <div class="card">
    <a href="/" class="brand">🛍️ <?= APP_NAME ?> <span style="font-size:0.78rem;color:#64748b;font-weight:600;">One Account · All Stores</span></a>

    <div class="tabs">
      <button type="button" class="<?= $tab === 'login' ? 'active' : '' ?>" onclick="switchTab('login')">Password Login</button>
      <button type="button" class="<?= $tab === 'otp' ? 'active' : '' ?>" onclick="switchTab('otp')">OTP Login</button>
      <button type="button" class="<?= $tab === 'register' ? 'active' : '' ?>" onclick="switchTab('register')">Register</button>
    </div>

    <?php if ($error): ?><div class="err"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if ($success): ?>
      <div class="ok">
        <?= htmlspecialchars($success) ?>
        <?php if ($otpPreview): ?><div style="margin-top:4px;font-family:monospace;">OTP Code: <strong><?= htmlspecialchars($otpPreview) ?></strong></div><?php endif; ?>
      </div>
    <?php endif; ?>

    <form method="post" id="form-login" style="display:<?= $tab === 'login' ? 'block' : 'none' ?>;">
      <?= csrf_field() ?>
      <input type="hidden" name="form" value="login">
      <div class="fg"><label>Mobile Number</label><input type="tel" name="phone" maxlength="10" required placeholder="10-digit mobile"></div>
      <div class="fg"><label>Password</label><input type="password" name="password" required placeholder="Your password"></div>
      <button type="submit" class="btn">Log in to <?= APP_NAME ?></button>
    </form>

    <div id="form-otp" style="display:<?= $tab === 'otp' ? 'block' : 'none' ?>;">
      <form method="post" style="margin-bottom:14px;">
        <?= csrf_field() ?>
        <input type="hidden" name="form" value="request_otp">
        <div class="fg"><label>Mobile Number</label><input type="tel" name="phone" maxlength="10" value="<?= htmlspecialchars($_SESSION['_otp_phone'] ?? '') ?>" required placeholder="10-digit mobile"></div>
        <button type="submit" class="btn" style="background:#0f172a;">Send 6-Digit OTP</button>
      </form>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="form" value="verify_otp">
        <input type="hidden" name="phone" value="<?= htmlspecialchars($_SESSION['_otp_phone'] ?? '') ?>">
        <div class="fg"><label>Enter OTP</label><input type="text" name="otp" maxlength="6" required placeholder="6-digit OTP"></div>
        <button type="submit" class="btn">Verify &amp; Log In</button>
      </form>
    </div>

    <form method="post" id="form-register" style="display:<?= $tab === 'register' ? 'block' : 'none' ?>;">
      <?= csrf_field() ?>
      <input type="hidden" name="form" value="register">
      <div class="fg"><label>Full Name *</label><input type="text" name="name" required placeholder="e.g. Rahul Sharma"></div>
      <div class="fg"><label>Mobile Number *</label><input type="tel" name="phone" maxlength="10" required placeholder="10-digit mobile"></div>
      <div class="fg"><label>Email (Optional)</label><input type="email" name="email" placeholder="you@example.com"></div>
      <div class="fg"><label>Password (min 6 chars) *</label><input type="password" name="password" minlength="6" required placeholder="Create password"></div>
      <div class="fg"><label>Default Delivery Address</label><textarea name="address" rows="2" placeholder="House/Flat, Street, Area"></textarea></div>
      <button type="submit" class="btn">Create Global Account</button>
    </form>

    <div style="text-align:center;margin-top:18px;">
      <a href="/" style="color:#087A2E;font-weight:700;text-decoration:none;font-size:0.88rem;">← Back to <?= APP_NAME ?> Marketplace</a>
    </div>
  </div>

  <script>
    function switchTab(t) {
      ['login', 'otp', 'register'].forEach(k => {
        document.getElementById('form-' + k).style.display = (k === t) ? 'block' : 'none';
      });
      document.querySelectorAll('.tabs button').forEach((btn, idx) => {
        btn.classList.toggle('active', ['login', 'otp', 'register'][idx] === t);
      });
    }
  </script>
</body>
</html>
