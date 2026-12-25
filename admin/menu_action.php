<?php
/**
 * Aapnastore - Products Action Dispatcher (Exact match with CloudShop menu_action.php)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/media.php';
require_once __DIR__ . '/../includes/security.php';

$user = require_login(['admin', 'manager']);
$pdo = get_db();
$tenantId = (int)$user['tenant_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
}

$do = $_POST['do'] ?? ($_GET['do'] ?? '');

// 1. Toggle product availability (AJAX)
if ($do === 'toggle_avail' || $do === 'toggle_available') {
    header('Content-Type: application/json');
    $id = (int)($_POST['id'] ?? ($_GET['id'] ?? 0));
    $avail = !empty($_POST['available']) ? 1 : 0;
    if ($id > 0) {
        $pdo->prepare("UPDATE products SET is_available = ? WHERE id = ? AND tenant_id = ?")
            ->execute([$avail, $id, $tenantId]);
        echo json_encode(['ok' => true, 'updated' => date('d M Y, g:i A')]);
        exit;
    }
    echo json_encode(['ok' => false, 'error' => 'Invalid ID']);
    exit;
}

// 2. Delete Product
if ($do === 'delete_item') {
    $id = (int)($_POST['id'] ?? ($_GET['id'] ?? 0));
    if ($id > 0) {
        $pdo->prepare("DELETE FROM products WHERE id = ? AND tenant_id = ?")->execute([$id, $tenantId]);
    }
    $retQ = !empty($_POST['return_q']) ? '&q=' . urlencode($_POST['return_q']) : '';
    $retCat = !empty($_POST['return_cat']) ? '&cat=' . urlencode($_POST['return_cat']) : '';
    $retAvail = !empty($_POST['return_avail']) ? '&avail=' . urlencode($_POST['return_avail']) : '';
    header("Location: /admin/menu.php?deleted=1" . $retQ . $retCat . $retAvail);
    exit;
}

// 3. Add or Edit Product
if ($do === 'add_item' || $do === 'edit_item' || $do === 'update_item') {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $catId = (int)($_POST['category_id'] ?? 0);
    $desc = trim($_POST['description'] ?? '');
    $price = (float)($_POST['price'] ?? 0);
    $mrp = !empty($_POST['mrp']) ? (float)$_POST['mrp'] : 0;
    $unit = trim($_POST['unit'] ?? 'pack') ?: 'pack';
    $track = isset($_POST['track_inventory']) ? 1 : 0;
    $oos = isset($_POST['out_of_stock']) ? 1 : 0;
    $avail = isset($_POST['available']) ? 1 : 0;
    $stock = $oos ? 0 : (!empty($_POST['stock_qty']) ? (int)$_POST['stock_qty'] : ($track ? 10 : 100));
    if ($oos) {
        $track = 1;
    }
    $maxQty = !empty($_POST['max_qty_per_order']) ? (int)$_POST['max_qty_per_order'] : null;
    $videoUrl = trim($_POST['video_url'] ?? '');

    // Existing product images if editing
    $existingImages = [];
    if ($id > 0) {
        $stmtExist = $pdo->prepare("SELECT image_url, image_urls FROM products WHERE id = ? AND tenant_id = ?");
        $stmtExist->execute([$id, $tenantId]);
        $rowExist = $stmtExist->fetch();
        if ($rowExist) {
            if (!empty($rowExist['image_urls'])) {
                $decoded = json_decode($rowExist['image_urls'], true);
                if (is_array($decoded)) $existingImages = $decoded;
            }
            if (empty($existingImages) && !empty($rowExist['image_url'])) {
                $existingImages = [$rowExist['image_url']];
            }
        }
    }

    $uploadDir = __DIR__ . '/../uploads/';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

    $finalImages = [];
    for ($s = 0; $s < 3; $s++) {
        $slotFile = "slot_file_{$s}";
        $slotRemove = "slot_remove_{$s}";
        
        $newUrl = null;
        if (!empty($_FILES[$slotFile]['name']) && $_FILES[$slotFile]['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES[$slotFile]['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'])) {
                $uploaded = upload_media($_FILES[$slotFile]['tmp_name'], $_FILES[$slotFile]['name'], 'products', $tenantId);
                if ($uploaded) {
                    $newUrl = $uploaded;
                }
            }
        }

        if ($newUrl) {
            $finalImages[] = $newUrl;
        } elseif (empty($_POST[$slotRemove]) && !empty($existingImages[$s])) {
            $finalImages[] = $existingImages[$s];
        }
    }

    $primaryImage = $finalImages[0] ?? ($existingImages[0] ?? '');
    $imagesJson = json_encode(array_values($finalImages));

    if ($name && $price >= 0 && $catId > 0) {
        if ($do === 'add_item') {
            $stmt = $pdo->prepare("INSERT INTO products (
                tenant_id, category_id, name, description, price, mrp, unit, 
                track_inventory, stock_qty, is_available, max_qty_per_order, 
                image_url, image_urls, video_url
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $tenantId, $catId, $name, $desc, $price, $mrp, $unit,
                $track, $stock, $avail, $maxQty,
                $primaryImage, $imagesJson, $videoUrl
            ]);
        } else {
            $sql = "UPDATE products SET 
                category_id = ?, name = ?, description = ?, price = ?, mrp = ?, unit = ?, 
                track_inventory = ?, stock_qty = ?, is_available = ?, max_qty_per_order = ?, 
                image_url = ?, image_urls = ?, video_url = ? 
                WHERE id = ? AND tenant_id = ?";
            $pdo->prepare($sql)->execute([
                $catId, $name, $desc, $price, $mrp, $unit,
                $track, $stock, $avail, $maxQty,
                $primaryImage, $imagesJson, $videoUrl,
                $id, $tenantId
            ]);
        }
    }
    header("Location: /admin/menu.php");
    exit;
}

// 4. Category Actions
if ($do === 'add_category') {
    $name = trim($_POST['name'] ?? '');
    $groupId = !empty($_POST['group_id']) ? (int)$_POST['group_id'] : null;
    $gst = !empty($_POST['gst_rate']) ? (float)$_POST['gst_rate'] : 5.0;

    $imageUrl = '';
    $fileObj = !empty($_FILES['cat_image']['name']) ? $_FILES['cat_image'] : (!empty($_FILES['image']['name']) ? $_FILES['image'] : null);
    if ($fileObj && $fileObj['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($fileObj['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'])) {
            $uploaded = upload_media($fileObj['tmp_name'], $fileObj['name'], 'categories', $tenantId);
            if ($uploaded) {
                $imageUrl = $uploaded;
            }
        }
    }

    if ($name) {
        try { $pdo->exec("ALTER TABLE categories ADD COLUMN image_url VARCHAR(255) DEFAULT ''"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE categories ADD COLUMN gst_rate REAL DEFAULT 5.0"); } catch (Exception $e) {}
        $pdo->prepare("INSERT INTO categories (tenant_id, group_id, name, gst_rate, image_url) VALUES (?, ?, ?, ?, ?)")
            ->execute([$tenantId, $groupId, $name, $gst, $imageUrl]);
    }
    // Get tenant subdomain for redirect
    $stmtT = $pdo->prepare("SELECT subdomain FROM tenants WHERE id = ?");
    $stmtT->execute([$tenantId]);
    $tenantSubdomain = $stmtT->fetchColumn() ?: 'beltola';
    $sParam = '?store=' . urlencode($tenantSubdomain);

    $retGroup = !empty($_POST['return_group']) ? '&group=' . (int)$_POST['return_group'] : '';
    header("Location: /admin/groups.php" . $sParam . $retGroup);
    exit;
} elseif ($do === 'rename_category') {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $groupId = !empty($_POST['group_id']) ? (int)$_POST['group_id'] : null;
    $gst = !empty($_POST['gst_rate']) ? (float)$_POST['gst_rate'] : 5.0;
    $removeImage = !empty($_POST['remove_cat_image']) || !empty($_POST['remove_image']);

    $imageUrl = null;
    $fileObj = !empty($_FILES['cat_image']['name']) ? $_FILES['cat_image'] : (!empty($_FILES['image']['name']) ? $_FILES['image'] : null);
    if ($fileObj && $fileObj['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($fileObj['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'])) {
            $uploaded = upload_media($fileObj['tmp_name'], $fileObj['name'], 'categories', $tenantId);
            if ($uploaded) {
                $imageUrl = $uploaded;
            }
        }
    }

    if ($id > 0 && $name) {
        try { $pdo->exec("ALTER TABLE categories ADD COLUMN image_url VARCHAR(255) DEFAULT ''"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE categories ADD COLUMN gst_rate REAL DEFAULT 5.0"); } catch (Exception $e) {}
        if ($imageUrl !== null) {
            $pdo->prepare("UPDATE categories SET name = ?, group_id = ?, gst_rate = ?, image_url = ? WHERE id = ? AND tenant_id = ?")
                ->execute([$name, $groupId, $gst, $imageUrl, $id, $tenantId]);
        } elseif ($removeImage) {
            $pdo->prepare("UPDATE categories SET name = ?, group_id = ?, gst_rate = ?, image_url = '' WHERE id = ? AND tenant_id = ?")
                ->execute([$name, $groupId, $gst, $id, $tenantId]);
        } else {
            $pdo->prepare("UPDATE categories SET name = ?, group_id = ?, gst_rate = ? WHERE id = ? AND tenant_id = ?")
                ->execute([$name, $groupId, $gst, $id, $tenantId]);
        }
    }
    // Get tenant subdomain for redirect
    $stmtT = $pdo->prepare("SELECT subdomain FROM tenants WHERE id = ?");
    $stmtT->execute([$tenantId]);
    $tenantSubdomain = $stmtT->fetchColumn() ?: 'beltola';
    $sParam = '?store=' . urlencode($tenantSubdomain);

    $retGroup = !empty($_POST['return_group']) ? '&group=' . (int)$_POST['return_group'] : '';
    header("Location: /admin/groups.php" . $sParam . $retGroup);
    exit;
} elseif ($do === 'delete_category') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        $pdo->prepare("DELETE FROM categories WHERE id = ? AND tenant_id = ?")->execute([$id, $tenantId]);
    }
    // Get tenant subdomain for redirect
    $stmtT = $pdo->prepare("SELECT subdomain FROM tenants WHERE id = ?");
    $stmtT->execute([$tenantId]);
    $tenantSubdomain = $stmtT->fetchColumn() ?: 'beltola';
    $sParam = '?store=' . urlencode($tenantSubdomain);

    $retGroup = !empty($_POST['return_group']) ? '&group=' . (int)$_POST['return_group'] : '';
    header("Location: /admin/groups.php" . $sParam . $retGroup);
    exit;
}

// Get tenant subdomain for redirect
$stmtT = $pdo->prepare("SELECT subdomain FROM tenants WHERE id = ?");
$stmtT->execute([$tenantId]);
$tenantSubdomain = $stmtT->fetchColumn() ?: 'beltola';

header("Location: /admin/menu.php?store=" . urlencode($tenantSubdomain));
exit;
