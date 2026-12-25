<?php
/**
 * Aapnastore - Groups & Categories Action Dispatcher (Exact match with CloudShop groups_action.php)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/media.php';

$user = require_login(['admin', 'manager']);
$pdo = get_db();
$tenantId = $user['tenant_id'];

$do = $_POST['do'] ?? ($_GET['do'] ?? '');

// 1. Group Actions
if ($do === 'add') {
    $name = trim($_POST['name'] ?? '');
    $imageUrl = '';
    if (!empty($_FILES['image']['name']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'])) {
            $uploaded = upload_media($_FILES['image']['tmp_name'], $_FILES['image']['name'], 'groups', $tenantId);
            if ($uploaded) {
                $imageUrl = $uploaded;
            }
        }
    }
    if ($name) {
        try { $pdo->exec("ALTER TABLE `groups` ADD COLUMN image_url VARCHAR(255) DEFAULT NULL"); } catch (Exception $e) {}
        $pdo->prepare("INSERT INTO `groups` (tenant_id, name, sort_order, image_url) VALUES (?, ?, 0, ?)")
            ->execute([$tenantId, $name, $imageUrl]);
    }
} elseif ($do === 'rename') {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $removeImage = !empty($_POST['remove_image']);
    $imageUrl = null;
    if (!empty($_FILES['image']['name']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'])) {
            $uploaded = upload_media($_FILES['image']['tmp_name'], $_FILES['image']['name'], 'groups', $tenantId);
            if ($uploaded) {
                $imageUrl = $uploaded;
            }
        }
    }
    if ($id > 0 && $name) {
        try { $pdo->exec("ALTER TABLE `groups` ADD COLUMN image_url VARCHAR(255) DEFAULT NULL"); } catch (Exception $e) {}
        if ($imageUrl !== null) {
            $pdo->prepare("UPDATE `groups` SET name = ?, image_url = ? WHERE id = ? AND tenant_id = ?")
                ->execute([$name, $imageUrl, $id, $tenantId]);
        } elseif ($removeImage) {
            $pdo->prepare("UPDATE `groups` SET name = ?, image_url = '' WHERE id = ? AND tenant_id = ?")
                ->execute([$name, $id, $tenantId]);
        } else {
            $pdo->prepare("UPDATE `groups` SET name = ? WHERE id = ? AND tenant_id = ?")
                ->execute([$name, $id, $tenantId]);
        }
    }
} elseif ($do === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        $pdo->prepare("DELETE FROM `groups` WHERE id = ? AND tenant_id = ?")->execute([$id, $tenantId]);
    }
}

// 2. Category Actions
if ($do === 'add_category') {
    $name = trim($_POST['name'] ?? '');
    $groupId = !empty($_POST['group_id']) ? (int)$_POST['group_id'] : null;
    $gst = !empty($_POST['gst_rate']) ? (float)$_POST['gst_rate'] : (!empty($_POST['gst']) ? (float)$_POST['gst'] : 5.0);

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
} elseif ($do === 'rename_category') {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $groupId = !empty($_POST['group_id']) ? (int)$_POST['group_id'] : null;
    $gst = !empty($_POST['gst_rate']) ? (float)$_POST['gst_rate'] : (!empty($_POST['gst']) ? (float)$_POST['gst'] : 5.0);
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
} elseif ($do === 'delete_category') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        $pdo->prepare("DELETE FROM categories WHERE id = ? AND tenant_id = ?")->execute([$id, $tenantId]);
    }
}

// Get tenant subdomain for redirect
$stmtT = $pdo->prepare("SELECT subdomain FROM tenants WHERE id = ?");
$stmtT->execute([$tenantId]);
$tenantSubdomain = $stmtT->fetchColumn() ?: 'beltola';
$sParam = 'store=' . urlencode($tenantSubdomain);
$retGroup = !empty($_REQUEST['return_group']) ? '&group=' . (int)$_REQUEST['return_group'] : '';

header("Location: /admin/groups.php?" . $sParam . $retGroup);
exit;
