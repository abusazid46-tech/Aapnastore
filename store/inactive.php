<?php
/**
 * Galamaal.online - Storefront Inactive / License Renewal Required Notice
 */
$storeName = htmlspecialchars($tenant['name'] ?? 'Online Store');
$phone = htmlspecialchars($tenant['whatsapp_number'] ?? ($tenant['phone'] ?? ''));
$isExpired = !empty($tenant['license_valid_until']) && (strtotime($tenant['license_valid_until']) < strtotime('today'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $storeName ?> — Temporarily Inactive</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=Work+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    body {
      background: #0f172a;
      color: #f8fafc;
      font-family: 'Work Sans', sans-serif;
      margin: 0;
      padding: 24px;
      display: flex;
      align-items: center;
      justify-content: center;
      min-height: 100vh;
      box-sizing: border-box;
      text-align: center;
    }
    .inactive-card {
      background: #1e293b;
      border: 1px solid #334155;
      border-radius: 20px;
      padding: 40px 30px;
      max-width: 480px;
      width: 100%;
      box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
    }
    .icon {
      font-size: 3.5rem;
      margin-bottom: 16px;
    }
    h1 {
      font-family: 'Fraunces', serif;
      font-size: 1.6rem;
      margin: 0 0 12px 0;
      color: #fff;
    }
    p {
      color: #94a3b8;
      font-size: 0.95rem;
      line-height: 1.6;
      margin: 0 0 24px 0;
    }
    .btn-wa {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      background: #25d366;
      color: #fff;
      font-weight: 700;
      padding: 12px 24px;
      border-radius: 999px;
      text-decoration: none;
      font-size: 0.95rem;
      transition: transform 0.15s;
    }
    .btn-wa:hover {
      transform: translateY(-2px);
    }
    .btn-admin {
      display: block;
      margin-top: 16px;
      color: #38bdf8;
      text-decoration: none;
      font-size: 0.85rem;
    }
  </style>
</head>
<body>
  <div class="inactive-card">
    <div class="icon"><?= $isExpired ? '⏳' : '🏪' ?></div>
    <h1><?= $storeName ?></h1>
    <p>
      <?= $isExpired 
        ? 'This store is temporarily undergoing scheduled annual maintenance and license renewal. Please check back shortly.' 
        : 'This store is currently not taking orders. Please contact the store owner directly via WhatsApp for any urgent deliveries.' ?>
    </p>

    <?php if ($phone): ?>
      <a href="https://wa.me/<?= preg_replace('/[^0-9]/', '', $phone) ?>?text=<?= urlencode("Hello {$storeName}, I wanted to place an order.") ?>" class="btn-wa" target="_blank">
        💬 Contact Store on WhatsApp
      </a>
    <?php endif; ?>

    <a href="/admin/login.php?store=<?= urlencode($tenant['subdomain'] ?? '') ?>" class="btn-admin">
      Store Owner / Staff Login →
    </a>
  </div>
</body>
</html>
