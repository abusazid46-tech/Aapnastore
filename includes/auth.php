<?php
/**
 * Authentication and RBAC helper functions
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/tenant.php';

function current_user() {
    return $_SESSION['galamaal_user'] ?? null;
}

function get_authenticated_user() {
    return current_user();
}

function current_agent() {
    return $_SESSION['galamaal_agent'] ?? null;
}

function require_login($allowedRoles = ['admin', 'manager', 'cashier']) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $user = current_user();
    
    // If a specific store was requested in URL query, OR if accessed via dedicated tenant (custom domain or subdomain)
    $resolvedTenant = function_exists('resolve_tenant') ? resolve_tenant() : null;
    $requestedStore = !empty($_GET['store']) 
        ? strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['store'])) 
        : ($resolvedTenant['subdomain'] ?? '');
    if ($requestedStore) {
        $pdo = get_db();
        $stmtT = $pdo->prepare("SELECT id, subdomain, name FROM tenants WHERE subdomain = ? LIMIT 1");
        $stmtT->execute([$requestedStore]);
        $targetTenant = $stmtT->fetch(PDO::FETCH_ASSOC);
        
        if ($targetTenant) {
            $targetTenantId = (int)$targetTenant['id'];
            $_SESSION['active_store'] = $targetTenant['subdomain'];
            
            // If superadmin is active, automatically switch admin context to this store
            if (!empty($_SESSION['is_superadmin']) && (!$user || (int)$user['tenant_id'] !== $targetTenantId)) {
                $stmtU = $pdo->prepare("SELECT * FROM users WHERE tenant_id = ? AND role = 'admin' LIMIT 1");
                $stmtU->execute([$targetTenantId]);
                $user = $stmtU->fetch(PDO::FETCH_ASSOC);
                if (!$user) {
                    $passHash = password_hash('admin#2026', PASSWORD_DEFAULT);
                    $pdo->prepare("INSERT INTO users (tenant_id, username, password_hash, role, display_name) VALUES (?, 'admin', ?, 'admin', 'Store Admin')")
                        ->execute([$targetTenantId, $passHash]);
                    $stmtU->execute([$targetTenantId]);
                    $user = $stmtU->fetch(PDO::FETCH_ASSOC);
                }
                $_SESSION['galamaal_user'] = [
                    'id' => $user['id'],
                    'tenant_id' => $targetTenantId,
                    'username' => $user['username'],
                    'role' => $user['role'],
                    'display_name' => $user['display_name']
                ];
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['tenant_id'] = $targetTenantId;
            } elseif ($user && (int)$user['tenant_id'] !== $targetTenantId) {
                // Logged in as different merchant store, require re-authentication for this store
                unset($_SESSION['galamaal_user']);
                $user = null;
            }
        }
    }

    if (!$user) {
        $store = $_GET['store'] ?? ($_SESSION['active_store'] ?? '');
        $redirect = '/admin/login.php' . ($store ? '?store=' . urlencode($store) : '');
        header('Location: ' . $redirect);
        exit;
    }

    // Check if session has been revoked in DB
    if (!empty($user['session_row_id'])) {
        $pdo = get_db();
        $stmtCheck = $pdo->prepare("SELECT is_revoked FROM sessions WHERE id = ?");
        $stmtCheck->execute([$user['session_row_id']]);
        $row = $stmtCheck->fetch();
        if ($row && (int)$row['is_revoked'] === 1) {
            unset($_SESSION['galamaal_user']);
            session_destroy();
            $store = $_GET['store'] ?? '';
            header('Location: /admin/login.php?revoked=1' . ($store ? '&store=' . urlencode($store) : ''));
            exit;
        }
        try {
            $pdo->prepare("UPDATE sessions SET last_seen_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$user['session_row_id']]);
        } catch (Exception $e) {}
    }

    if (!in_array($user['role'], $allowedRoles)) {
        http_response_code(403);
        die("Access Denied: You do not have permission for this section.");
    }
    return $user;
}

function require_agent_login() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $agent = current_agent();
    
    // Check if store query parameter was provided, OR if accessed via dedicated tenant
    $resolvedTenant = function_exists('resolve_tenant') ? resolve_tenant() : null;
    $requestedStore = !empty($_GET['store']) 
        ? strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['store'])) 
        : ($resolvedTenant['subdomain'] ?? '');
    if ($requestedStore && (!$agent || ($agent['fleet_type'] ?? 'store') !== 'platform')) {
        $pdo = get_db();
        $stmtT = $pdo->prepare("SELECT id, subdomain FROM tenants WHERE subdomain = ? LIMIT 1");
        $stmtT->execute([$requestedStore]);
        $targetTenant = $stmtT->fetch(PDO::FETCH_ASSOC);
        if ($targetTenant) {
            $_SESSION['active_store'] = $targetTenant['subdomain'];
            if ($agent && (int)$agent['tenant_id'] !== (int)$targetTenant['id']) {
                // Agent belongs to another store, prompt login for this store
                unset($_SESSION['galamaal_agent']);
                $agent = null;
            }
        }
    }
    
    if (!$agent) {
        $store = $_GET['store'] ?? ($_SESSION['active_store'] ?? '');
        $redirect = '/agent/login.php' . ($store ? '?store=' . urlencode($store) : '');
        header('Location: ' . $redirect);
        exit;
    }
    return $agent;
}
