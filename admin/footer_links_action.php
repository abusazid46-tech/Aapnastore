<?php
/**
 * Aapnastore - Footer Policy Links Action Dispatcher
 * Matches /cloudshop/admin/footer_links_action.php
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

$user = require_login(['admin', 'manager']);
$pdo = get_db();
$tenantId = (int)$user['tenant_id'];

$do = $_POST['do'] ?? '';
$id = (int)($_POST['id'] ?? 0);
$title = trim($_POST['title'] ?? '');
$url = trim($_POST['url'] ?? '');
$content = trim($_POST['content'] ?? '');
$active = !empty($_POST['active']) ? 1 : 0;
$sortOrder = (int)($_POST['sort_order'] ?? 0);

function slugify($text) {
    $text = str_replace(['&', '@'], ['and', 'at'], $text);
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text);
    $text = preg_replace('~[^-\w]+~', '', $text);
    $text = trim($text, '-');
    $text = preg_replace('~-+~', '-', $text);
    return strtolower($text) ?: 'page';
}

if ($do === 'add' && $title) {
    $slug = slugify($title);
    $stmt = $pdo->prepare("INSERT INTO footer_links (tenant_id, title, slug, url, content, active, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$tenantId, $title, $slug, $url, $content, $active, $sortOrder]);
} elseif ($do === 'update' && $id > 0 && $title) {
    $existing = $pdo->prepare("SELECT slug FROM footer_links WHERE id = ? AND tenant_id = ?");
    $existing->execute([$id, $tenantId]);
    $currSlug = $existing->fetchColumn();
    $slug = $currSlug ?: slugify($title);
    $stmt = $pdo->prepare("UPDATE footer_links SET title = ?, slug = ?, url = ?, content = ?, active = ?, sort_order = ? WHERE id = ? AND tenant_id = ?");
    $stmt->execute([$title, $slug, $url, $content, $active, $sortOrder, $id, $tenantId]);
} elseif ($do === 'delete' && $id > 0) {
    $stmt = $pdo->prepare("DELETE FROM footer_links WHERE id = ? AND tenant_id = ?");
    $stmt->execute([$id, $tenantId]);
}

if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    header('Content-Type: application/json');
    echo json_encode(['ok' => true]);
    exit;
}

// Get tenant subdomain for redirect
$stmtT = $pdo->prepare("SELECT subdomain FROM tenants WHERE id = ?");
$stmtT->execute([$tenantId]);
$tenantSubdomain = $stmtT->fetchColumn() ?: 'beltola';

header("Location: /admin/footer_links.php?store=" . urlencode($tenantSubdomain));
exit;
