<?php
/**
 * Aapnastore uses a single unified storefront at / — redirect any legacy /store/ hits cleanly.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';

$slug = trim($_GET['store'] ?? '');
if ($slug !== '') {
    $pdo = get_db();
    $stmt = $pdo->prepare("SELECT id FROM tenants WHERE subdomain = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([$slug]);
    $id = (int)$stmt->fetchColumn();
    if ($id > 0) {
        header("Location: /?store_id={$id}", true, 302);
        exit;
    }
}
header("Location: /", true, 302);
exit;
