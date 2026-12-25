<?php
/**
 * Galamaal.online - Policy & Custom CMS Page View
 * 1:1 Match with CloudShop /cloudshop/page.php
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/tenant.php';
require_once __DIR__ . '/includes/helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$tenant = resolve_tenant();
if (!$tenant && !empty($_SESSION['active_store'])) {
    $pdo = get_db();
    $stmtT = $pdo->prepare("SELECT * FROM tenants WHERE subdomain = ? LIMIT 1");
    $stmtT->execute([$_SESSION['active_store']]);
    $tenant = $stmtT->fetch();
}
if (!$tenant) {
    $pdo = get_db();
    $tenant = $pdo->query("SELECT * FROM tenants WHERE id = 1 LIMIT 1")->fetch();
}
check_custom_domain_redirect($tenant);

// Check if tenant has a theme override for CMS page view
$customPageTheme = get_tenant_theme_file($tenant, 'page.php');
if ($customPageTheme) {
    require $customPageTheme;
    exit;
}
$tenantId = (int)$tenant['id'];
$pdo = get_db();

$slug = trim($_GET['p'] ?? $_GET['slug'] ?? '');
if (!$slug) {
    header("Location: /");
    exit;
}

$isAdmin = !empty($_SESSION['galamaal_user']);
if ($isAdmin) {
    $stmt = $pdo->prepare("SELECT * FROM footer_links WHERE tenant_id = ? AND (slug = ? OR id = ?) LIMIT 1");
} else {
    $stmt = $pdo->prepare("SELECT * FROM footer_links WHERE tenant_id = ? AND (slug = ? OR id = ?) AND active = 1 LIMIT 1");
}
$stmt->execute([$tenantId, $slug, (int)$slug]);
$page = $stmt->fetch();

if (!$page) {
    http_response_code(404);
    die("Page not found.");
}

// Replace template placeholders
$rawContent = $page['content'];
$replacements = [
    '{{site_name}}' => $tenant['name'],
    '{{phone}}' => $tenant['phone'],
    '{{whatsapp}}' => $tenant['whatsapp_number'],
    '{{address}}' => $tenant['address'] ?? ($tenant['city'] . ', ' . $tenant['state']),
    '{{address_line}}' => !empty($tenant['address']) ? (', ' . $tenant['address']) : '',
    '{{city}}' => $tenant['city'] ?? '',
    '{{state}}' => $tenant['state'] ?? '',
    '{{updated}}' => date('d M Y')
];
$bodyText = str_replace(array_keys($replacements), array_values($replacements), $rawContent);

// Simple markdown converter (headings, lists, bold, links)
function render_markdown($text) {
    $lines = explode("\n", $text);
    $html = '';
    $inList = false;

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if (str_starts_with($trimmed, '### ')) {
            if ($inList) { $html .= "</ul>\n"; $inList = false; }
            $html .= '<h3 style="font-family:var(--font-display);font-size:1.15rem;margin:18px 0 8px;color:var(--text-main);">' . htmlspecialchars(substr($trimmed, 4)) . "</h3>\n";
        } elseif (str_starts_with($trimmed, '## ')) {
            if ($inList) { $html .= "</ul>\n"; $inList = false; }
            $html .= '<h2 style="font-family:var(--font-display);font-size:1.35rem;margin:24px 0 10px;color:var(--text-main);">' . htmlspecialchars(substr($trimmed, 3)) . "</h2>\n";
        } elseif (str_starts_with($trimmed, '# ')) {
            if ($inList) { $html .= "</ul>\n"; $inList = false; }
            $html .= '<h1 style="font-family:var(--font-display);font-size:1.6rem;margin:24px 0 12px;color:var(--text-main);">' . htmlspecialchars(substr($trimmed, 2)) . "</h1>\n";
        } elseif (str_starts_with($trimmed, '- ') || str_starts_with($trimmed, '* ')) {
            if (!$inList) { $html .= "<ul style=\"margin:8px 0 16px 20px;line-height:1.6;\">\n"; $inList = true; }
            $item = substr($trimmed, 2);
            $item = htmlspecialchars($item);
            $item = preg_replace('/\*\*(.*?)\*\*/', '<strong>$1</strong>', $item);
            $item = preg_replace('/\[(.*?)\]\((.*?)\)/', '<a href="$2" target="_blank" rel="noopener">$1</a>', $item);
            $html .= "<li>" . $item . "</li>\n";
        } elseif ($trimmed === '') {
            if ($inList) { $html .= "</ul>\n"; $inList = false; }
            $html .= "<br>\n";
        } else {
            if ($inList) { $html .= "</ul>\n"; $inList = false; }
            $p = htmlspecialchars($trimmed);
            $p = preg_replace('/\*\*(.*?)\*\*/', '<strong>$1</strong>', $p);
            $p = preg_replace('/\[(.*?)\]\((.*?)\)/', '<a href="$2" target="_blank" rel="noopener">$1</a>', $p);
            $html .= '<p style="margin:8px 0;line-height:1.6;color:var(--text-muted);">' . $p . "</p>\n";
        }
    }
    if ($inList) { $html .= "</ul>\n"; }
    return $html;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($page['title']) ?> — <?= htmlspecialchars($tenant['name']) ?></title>
<link rel="manifest" href="<?= htmlspecialchars(store_url('/manifest.php', $tenant['subdomain'] ?? '')) ?>">
<meta name="theme-color" content="#1b4332">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="<?= htmlspecialchars($tenant['name'] ?? 'Galamaal') ?>">
<link rel="apple-touch-icon" href="<?= htmlspecialchars(store_url('/icon.php?size=192', $tenant['subdomain'] ?? '')) ?>">
<link rel="icon" type="image/png" href="<?= htmlspecialchars(store_url('/icon.php?size=192', $tenant['subdomain'] ?? '')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=Work+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/style.css">
<?= render_tenant_theme_head($tenant) ?>
<style>
  .policy-wrap {
    max-width: 760px;
    margin: 40px auto 80px;
    padding: 32px 24px;
    background: #fff;
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-sm);
    border: 1px solid var(--border);
  }
  .policy-header {
    border-bottom: 1px solid var(--border);
    padding-bottom: 16px;
    margin-bottom: 24px;
  }
  .policy-title {
    font-family: var(--font-display);
    font-size: 2rem;
    font-weight: 700;
    color: var(--primary);
    margin-bottom: 8px;
  }
  .back-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    color: var(--primary);
    text-decoration: none;
    font-weight: 600;
    font-size: 0.9rem;
    margin-bottom: 20px;
  }
</style>
</head>
<body style="background:var(--bg-light);" class="<?= !empty($tenant['subdomain']) ? 'theme-' . htmlspecialchars($tenant['subdomain']) : '' ?>">

<header>
  <div class="wrap header-inner">
    <a href="<?= store_url('/', $tenant['subdomain']) ?>" class="brand" style="text-decoration:none;">
      <?= render_tenant_header_logo($tenant) ?>
      <?= render_tenant_header_brand($tenant, $tenant['tagline'] ?: 'Daily essentials, delivered fast') ?>
    </a>
  </div>
</header>

<main class="wrap">
  <div class="policy-wrap">
    <a href="<?= store_url('/', $tenant['subdomain']) ?>" class="back-btn">← Back to shop</a>
    <div class="policy-header">
      <h1 class="policy-title"><?= htmlspecialchars($page['title']) ?></h1>
    </div>
    <div class="policy-body">
      <?= render_markdown($bodyText) ?>
    </div>
  </div>
</main>

<footer>
  <div class="wrap" style="text-align:center;padding:30px 20px;font-size:0.85rem;color:var(--text-muted);">
    <p>© <?= date('Y') ?> <?= htmlspecialchars($tenant['name']) ?> · Powered by Galamaal.online</p>
  </div>
</footer>
</body>
</html>
