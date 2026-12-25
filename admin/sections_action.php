<?php
/**
 * Aapnastore - Home Sections Action Dispatcher (Exact match with CloudShop sections_action.php)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

$user = require_login(['admin', 'manager']);
$pdo = get_db();
$tenantId = $user['tenant_id'];

$do = $_POST['do'] ?? ($_GET['do'] ?? '');

if ($do === 'add_section') {
    $title = trim($_POST['title'] ?? '');
    $icon = trim($_POST['icon'] ?? '✨');
    if ($title) {
        $pdo->prepare("INSERT INTO home_sections (tenant_id, title, icon, is_active) VALUES (?, ?, ?, 1)")
            ->execute([$tenantId, $title, $icon]);
    }
} elseif ($do === 'update_section') {
    $id = (int)($_POST['id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $icon = trim($_POST['icon'] ?? '✨');
    $active = isset($_POST['active']) ? 1 : 0;
    if ($id > 0 && $title) {
        $pdo->prepare("UPDATE home_sections SET title = ?, icon = ?, is_active = ? WHERE id = ? AND tenant_id = ?")
            ->execute([$title, $icon, $active, $id, $tenantId]);
    }
} elseif ($do === 'delete_section') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        $pdo->prepare("DELETE FROM home_sections WHERE id = ? AND tenant_id = ?")->execute([$id, $tenantId]);
    }
} elseif ($do === 'set_items') {
    $sectionId = (int)($_POST['section_id'] ?? 0);
    $itemIds = $_POST['item_ids'] ?? [];
    $cleanIds = array_map('intval', (array)$itemIds);
    $idsStr = implode(',', $cleanIds);
    try { $pdo->exec("ALTER TABLE home_sections ADD COLUMN product_ids TEXT DEFAULT ''"); } catch (Exception $e) {}
    if ($sectionId > 0) {
        $pdo->prepare("UPDATE home_sections SET product_ids = ? WHERE id = ? AND tenant_id = ?")
            ->execute([$idsStr, $sectionId, $tenantId]);
    }
}

header("Location: /admin/sections.php");
exit;
