<?php
/**
 * Aapnastore API v1 - Rider App Endpoint (Store & Platform Fleet, Android & iOS)
 * Actions: login, availability, orders, accept_pool_order, update_status, location, earnings, claim_payout, register_device
 */
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/order_service.php';
require_once __DIR__ . '/../../includes/security.php';

api_cors_headers();
$pdo = get_db();
api_rate_limit($pdo, 'v1_rider', 180, 60);

$action = trim($_REQUEST['action'] ?? '');

function auth_rider_v1(PDO $pdo): array {
    $token = api_bearer_token();
    if ($token === '') {
        api_error('Missing rider token', 401);
    }
    $stmt = $pdo->prepare("SELECT * FROM agents WHERE api_token = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([$token]);
    $agent = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$agent) {
        api_error('Invalid or inactive rider token', 401);
    }
    return $agent;
}

if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = api_json_body();
    $username = trim((string)($data['username'] ?? ''));
    $password = (string)($data['password'] ?? '');
    $storeSlug = trim((string)($data['store'] ?? ''));
    $fleetType = trim((string)($data['fleet_type'] ?? ''));

    if ($username === '' || $password === '') {
        api_error('Username/phone and password are required', 400);
    }

    $cleanPhone = normalize_phone($username);
    $sql = "SELECT a.*, t.name AS store_name, t.subdomain AS store_slug
            FROM agents a
            LEFT JOIN tenants t ON a.tenant_id = t.id
            WHERE (a.username = ? OR a.phone = ? OR a.phone = ?) AND a.is_active = 1";
    $params = [$username, $username, $cleanPhone ?: $username];

    if ($storeSlug !== '') {
        $sql .= " AND t.subdomain = ?";
        $params[] = $storeSlug;
    } elseif ($fleetType === 'platform') {
        $sql .= " AND a.fleet_type = 'platform'";
    }
    $sql .= " ORDER BY a.id ASC LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $agent = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$agent || !password_verify($password, $agent['password_hash'])) {
        api_error('Invalid rider credentials', 401);
    }

    $token = bin2hex(random_bytes(24));
    $pdo->prepare("UPDATE agents SET api_token = ? WHERE id = ?")->execute([$token, (int)$agent['id']]);

    api_ok([
        'token' => $token,
        'rider' => [
            'id' => (int)$agent['id'],
            'name' => $agent['name'],
            'phone' => $agent['phone'],
            'tenant_id' => $agent['tenant_id'] ? (int)$agent['tenant_id'] : null,
            'store_name' => $agent['store_name'] ?? (APP_NAME . ' Platform Fleet'),
            'fleet_type' => $agent['fleet_type'] ?? 'store',
            'is_available' => (bool)$agent['is_available'],
        ],
    ]);
}

if ($action === 'availability' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $agent = auth_rider_v1($pdo);
    $data = api_json_body();
    if (!array_key_exists('available', $data)) {
        api_error('available boolean is required', 400);
    }
    $avail = !empty($data['available']) ? 1 : 0;
    $pdo->prepare("UPDATE agents SET is_available = ? WHERE id = ?")->execute([$avail, (int)$agent['id']]);
    api_ok(['available' => (bool)$avail]);
}

if ($action === 'orders') {
    $agent = auth_rider_v1($pdo);
    $stmt = $pdo->prepare("SELECT o.*, t.name AS store_name, t.address AS store_address, t.phone AS store_phone, t.lat AS store_lat, t.lng AS store_lng
                           FROM orders o
                           JOIN tenants t ON o.tenant_id = t.id
                           WHERE o.assigned_agent_id = ?
                           ORDER BY o.id DESC LIMIT 50");
    $stmt->execute([(int)$agent['id']]);
    $assigned = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $pool = [];
    if (($agent['fleet_type'] ?? 'store') === 'platform') {
        $pool = $pdo->query("SELECT o.*, t.name AS store_name, t.address AS store_address, t.lat AS store_lat, t.lng AS store_lng
                             FROM orders o
                             JOIN tenants t ON o.tenant_id = t.id
                             WHERE o.fulfillment_type = 'delivery' AND o.assigned_agent_id IS NULL AND o.order_status IN ('accepted', 'ready')
                             ORDER BY o.id DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
    }

    api_ok(['orders' => $assigned, 'pool_orders' => $pool]);
}

if ($action === 'accept_pool_order' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $agent = auth_rider_v1($pdo);
    if (($agent['fleet_type'] ?? 'store') !== 'platform') {
        api_error('Only platform fleet riders can accept pool orders', 403);
    }
    $data = api_json_body();
    $orderId = (int)($data['order_id'] ?? 0);
    $stmt = $pdo->prepare("UPDATE orders SET assigned_agent_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND assigned_agent_id IS NULL AND fulfillment_type = 'delivery' AND order_status IN ('accepted', 'ready')");
    $stmt->execute([(int)$agent['id'], $orderId]);
    if ($stmt->rowCount() < 1) {
        api_error('Order unavailable or already claimed by another rider', 409);
    }
    api_ok(['order_id' => $orderId, 'assigned_agent_id' => (int)$agent['id']]);
}

if ($action === 'update_status' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $agent = auth_rider_v1($pdo);
    $data = api_json_body();
    $orderId = (int)($data['order_id'] ?? 0);
    $status = trim((string)($data['status'] ?? ''));
    $paymentMethod = trim((string)($data['payment_method'] ?? ''));
    $otp = trim((string)($data['otp'] ?? ''));

    $stmtOrd = $pdo->prepare("SELECT * FROM orders WHERE id = ? AND assigned_agent_id = ? LIMIT 1");
    $stmtOrd->execute([$orderId, (int)$agent['id']]);
    $order = $stmtOrd->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
        api_error('Order not assigned to you', 404);
    }
    if (!in_array($status, ['out_for_delivery', 'delivered'], true)) {
        api_error('Unsupported rider status transition', 400);
    }

    $res = transition_order_status($pdo, $orderId, $status, [
        'payment_method' => $paymentMethod,
        'require_otp' => ($otp !== ''),
        'otp' => $otp,
    ]);
    if (!$res['ok']) {
        api_error($res['error'], (int)($res['status'] ?? 400));
    }

    api_ok(['order_id' => $orderId, 'status' => $status]);
}

if ($action === 'location' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $agent = auth_rider_v1($pdo);
    $data = api_json_body();
    if (!isset($data['lat'], $data['lng']) || !is_numeric($data['lat']) || !is_numeric($data['lng'])) {
        api_error('Valid lat and lng are required', 400);
    }
    $lat = (float)$data['lat'];
    $lng = (float)$data['lng'];
    $pdo->prepare("UPDATE agents SET current_lat = ?, current_lng = ?, location_updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([$lat, $lng, (int)$agent['id']]);
    api_ok(['lat' => $lat, 'lng' => $lng]);
}

if ($action === 'earnings') {
    $agent = auth_rider_v1($pdo);
    $totalEarned = (float)($agent['total_earned'] ?? 0);
    $paidOut = (float)($agent['paid_out'] ?? 0);

    $stmtPend = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM agent_claims WHERE agent_id = ? AND status = 'pending'");
    $stmtPend->execute([(int)$agent['id']]);
    $pendingClaim = (float)$stmtPend->fetchColumn();

    $avail = round(max(0.0, $totalEarned - $paidOut - $pendingClaim), 2);
    $stmtClaims = $pdo->prepare("SELECT * FROM agent_claims WHERE agent_id = ? ORDER BY id DESC LIMIT 20");
    $stmtClaims->execute([(int)$agent['id']]);

    api_ok([
        'total_earned' => $totalEarned,
        'paid_out' => $paidOut,
        'pending_claim' => $pendingClaim,
        'available_to_claim' => $avail,
        'claims' => $stmtClaims->fetchAll(PDO::FETCH_ASSOC),
    ]);
}

if ($action === 'claim_payout' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $agent = auth_rider_v1($pdo);
    $totalEarned = (float)($agent['total_earned'] ?? 0);
    $paidOut = (float)($agent['paid_out'] ?? 0);

    $stmtPend = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM agent_claims WHERE agent_id = ? AND status = 'pending'");
    $stmtPend->execute([(int)$agent['id']]);
    $pendingClaim = (float)$stmtPend->fetchColumn();

    $avail = round(max(0.0, $totalEarned - $paidOut - $pendingClaim), 2);
    if ($avail <= 0) {
        api_error('No earnings available to claim', 422);
    }

    $pdo->prepare("INSERT INTO agent_claims (tenant_id, agent_id, amount, status) VALUES (?, ?, ?, 'pending')")
        ->execute([$agent['tenant_id'] ?: null, (int)$agent['id'], $avail]);
    api_ok(['claim_id' => (int)$pdo->lastInsertId(), 'amount' => $avail, 'status' => 'pending'], 201);
}

if ($action === 'register_device' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $agent = auth_rider_v1($pdo);
    $data = api_json_body();
    $tok = trim((string)($data['token'] ?? ($data['fcm_token'] ?? '')));
    $platform = in_array(($data['platform'] ?? ''), ['android', 'ios', 'web'], true) ? $data['platform'] : 'android';
    if ($tok === '') {
        api_error('Device token is required', 422);
    }
    $stmtChk = $pdo->prepare("SELECT id FROM device_tokens WHERE token = ? LIMIT 1");
    $stmtChk->execute([$tok]);
    $existingId = $stmtChk->fetchColumn();
    if ($existingId) {
        $pdo->prepare("UPDATE device_tokens SET actor_type = 'rider', actor_id = ?, tenant_id = ?, platform = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([(int)$agent['id'], $agent['tenant_id'] ?: null, $platform, $existingId]);
    } else {
        $pdo->prepare("INSERT INTO device_tokens (actor_type, actor_id, tenant_id, platform, token) VALUES ('rider', ?, ?, ?, ?)")
            ->execute([(int)$agent['id'], $agent['tenant_id'] ?: null, $platform, $tok]);
    }
    api_ok(['registered' => true]);
}

api_error('Invalid rider action', 400);
