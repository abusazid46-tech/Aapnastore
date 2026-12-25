<?php
/**
 * Aapnastore - Super-Admin Master Login
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/security.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $user = trim($_POST['username'] ?? '');
    $pass = trim($_POST['password'] ?? '');

    if (hash_equals(SUPERADMIN_USER, $user) && hash_equals(SUPERADMIN_PASS, $pass)) {
        if (PHP_SAPI !== 'cli') {
            session_regenerate_id(true);
        }
        $_SESSION['is_superadmin'] = true;
        $_SESSION['superadmin_user'] = $user;
        $redirect = !empty($_GET['redirect']) && str_starts_with($_GET['redirect'], '/superadmin')
            ? $_GET['redirect']
            : '/superadmin/';
        header("Location: {$redirect}");
        exit;
    } else {
        $error = "Invalid master credentials.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>SuperAdmin Login — <?= APP_NAME ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=Work+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    body { background: #0f172a; color: #f8fafc; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; font-family: 'Work Sans', sans-serif; }
    .login-box { background: #1e293b; border: 1px solid #334155; border-radius: 16px; padding: 36px; width: 100%; max-width: 420px; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5); }
    .login-box h1 { font-family: 'Fraunces', serif; font-size: 1.6rem; margin: 0 0 8px 0; color: #f8fafc; }
    .login-box p { color: #94a3b8; font-size: 0.9rem; margin-top: 0; margin-bottom: 24px; }
    .form-group { margin-bottom: 16px; }
    .form-group label { display: block; font-size: 0.8rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; color: #cbd5e1; margin-bottom: 6px; }
    .form-group input { width: 100%; padding: 12px 14px; background: #0f172a; border: 1px solid #334155; border-radius: 8px; color: #fff; font-size: 0.95rem; box-sizing: border-box; }
    .form-group input:focus { outline: none; border-color: #22c55e; }
    .btn-submit { width: 100%; padding: 13px; background: #16a34a; color: #fff; border: none; border-radius: 8px; font-size: 1rem; font-weight: 700; cursor: pointer; transition: background 0.15s; margin-top: 8px; }
    .btn-submit:hover { background: #15803d; }
    .alert-error { background: rgba(239, 68, 68, 0.2); border: 1px solid #ef4444; color: #fca5a5; padding: 10px 14px; border-radius: 8px; font-size: 0.88rem; margin-bottom: 18px; }
    .badge-master { display: inline-block; background: #22c55e; color: #022c22; font-size: 0.72rem; font-weight: 800; padding: 3px 9px; border-radius: 4px; text-transform: uppercase; margin-bottom: 12px; }
  </style>
</head>
<body>
  <div class="login-box">
    <span class="badge-master"><?= APP_NAME ?> SuperAdmin</span>
    <h1>Master Control Console</h1>
    <p>Manage marketplace vendors, commission settlements, and platform delivery fleet.</p>

    <?php if ($error): ?>
      <div class="alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post">
      <?= csrf_field() ?>
      <div class="form-group">
        <label for="username">Master Username</label>
        <input type="text" id="username" name="username" required autofocus placeholder="master">
      </div>
      <div class="form-group">
        <label for="password">Master Password</label>
        <input type="password" id="password" name="password" required placeholder="••••••••">
      </div>
      <button type="submit" class="btn-submit">Enter Master Console →</button>
    </form>
  </div>
</body>
</html>
