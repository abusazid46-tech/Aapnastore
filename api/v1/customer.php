<?php
/**
 * Aapnastore API v1 - Global Customer Auth, Profile, Addresses & Push Token
 */
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/security.php';

api_cors_headers();
$pdo = get_db();
api_rate_limit($pdo, 'v1_customer', 120, 60);

$action = trim($_REQUEST['action'] ?? '');

function auth_customer_v1(PDO $pdo): array {
    $token = api_bearer_token();
    if ($token === '') {
        api_error('Missing customer Bearer token', 401);
    }
    $stmt = $pdo->prepare("SELECT * FROM customers WHERE api_token = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([$token]);
    $cust = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$cust) {
        api_error('Invalid or expired customer token', 401);
    }
    return $cust;
}

function format_customer_v1(array $c): array {
    return [
        'id' => (int)$c['id'],
        'name' => $c['name'],
        'phone' => $c['phone'],
        'email' => $c['email'] ?? null,
        'address' => $c['address'] ?? '',
    ];
}

if ($action === 'register' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = api_json_body();
    $name = trim((string)($data['name'] ?? ''));
    $phone = normalize_phone((string)($data['phone'] ?? ''));
    $email = trim((string)($data['email'] ?? ''));
    $password = (string)($data['password'] ?? '');
    $address = trim((string)($data['address'] ?? ''));

    if ($name === '' || !is_valid_phone($phone) || strlen($password) < 6) {
        api_error('Name, valid 10-digit phone, and password (min 6 chars) are required', 422);
    }

    $stmt = $pdo->prepare("SELECT * FROM customers WHERE phone = ? LIMIT 1");
    $stmt->execute([$phone]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($existing && !empty($existing['password_hash'])) {
        api_error('Phone number already registered', 409);
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $token = bin2hex(random_bytes(24));

    if ($existing) {
        $cid = (int)$existing['id'];
        $pdo->prepare("UPDATE customers SET name = ?, email = ?, password_hash = ?, address = ?, api_token = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([$name, $email ?: null, $hash, $address, $token, $cid]);
    } else {
        $pdo->prepare("INSERT INTO customers (name, phone, email, whatsapp, address, password_hash, api_token, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)")
            ->execute([$name, $phone, $email ?: null, $phone, $address, $hash, $token]);
        $cid = (int)$pdo->lastInsertId();
    }

    if ($address !== '') {
        $pdo->prepare("INSERT INTO customer_addresses (customer_id, label, recipient_name, phone, address_line, is_default) VALUES (?, 'Home', ?, ?, ?, 1)")
            ->execute([$cid, $name, $phone, $address]);
    }

    $stmtC = $pdo->prepare("SELECT * FROM customers WHERE id = ? LIMIT 1");
    $stmtC->execute([$cid]);
    $cust = $stmtC->fetch(PDO::FETCH_ASSOC);

    api_ok(['token' => $token, 'customer' => format_customer_v1($cust)], 201);
}

if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = api_json_body();
    $phone = normalize_phone((string)($data['phone'] ?? ''));
    $password = (string)($data['password'] ?? '');
    if (!is_valid_phone($phone) || $password === '') {
        api_error('Phone and password are required', 400);
    }

    $stmt = $pdo->prepare("SELECT * FROM customers WHERE phone = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([$phone]);
    $cust = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$cust || empty($cust['password_hash']) || !password_verify($password, $cust['password_hash'])) {
        api_error('Invalid phone or password', 401);
    }

    $token = bin2hex(random_bytes(24));
    $pdo->prepare("UPDATE customers SET api_token = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([$token, (int)$cust['id']]);

    api_ok(['token' => $token, 'customer' => format_customer_v1($cust)]);
}

if ($action === 'request_otp' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = api_json_body();
    $phone = normalize_phone((string)($data['phone'] ?? ''));
    if (!is_valid_phone($phone)) {
        api_error('Valid 10-digit phone is required', 422);
    }

    $otp = (string)random_int(100000, 999999);
    $expires = date('Y-m-d H:i:s', time() + 600);
    $stmt = $pdo->prepare("SELECT id FROM customers WHERE phone = ? LIMIT 1");
    $stmt->execute([$phone]);
    $cid = $stmt->fetchColumn();
    if (!$cid) {
        $pdo->prepare("INSERT INTO customers (name, phone, whatsapp, otp_code, otp_expires_at, is_active) VALUES (?, ?, ?, ?, ?, 1)")
            ->execute(['Aapnastore Shopper', $phone, $phone, $otp, $expires]);
    } else {
        $pdo->prepare("UPDATE customers SET otp_code = ?, otp_expires_at = ? WHERE id = ?")
            ->execute([$otp, $expires, $cid]);
    }

    api_ok([
        'phone' => $phone,
        'expires_in_seconds' => 600,
        'message' => 'OTP generated successfully',
        'dev_otp' => APP_DEBUG ? $otp : null,
    ]);
}

if ($action === 'verify_otp' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = api_json_body();
    $phone = normalize_phone((string)($data['phone'] ?? ''));
    $otp = trim((string)($data['otp'] ?? ''));
    if (!is_valid_phone($phone) || $otp === '') {
        api_error('Phone and OTP are required', 400);
    }

    $stmt = $pdo->prepare("SELECT * FROM customers WHERE phone = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([$phone]);
    $cust = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$cust || empty($cust['otp_code']) || !hash_equals((string)$cust['otp_code'], $otp) || strtotime((string)$cust['otp_expires_at']) < time()) {
        api_error('Invalid or expired OTP', 401);
    }

    $token = bin2hex(random_bytes(24));
    $pdo->prepare("UPDATE customers SET otp_code = NULL, otp_expires_at = NULL, api_token = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([$token, (int)$cust['id']]);

    api_ok(['token' => $token, 'customer' => format_customer_v1($cust)]);
}

if ($action === 'profile') {
    $cust = auth_customer_v1($pdo);
    $stmtAddr = $pdo->prepare("SELECT * FROM customer_addresses WHERE customer_id = ? ORDER BY is_default DESC, id DESC");
    $stmtAddr->execute([(int)$cust['id']]);
    api_ok([
        'customer' => format_customer_v1($cust),
        'addresses' => $stmtAddr->fetchAll(PDO::FETCH_ASSOC),
    ]);
}

if ($action === 'update_profile' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $cust = auth_customer_v1($pdo);
    $data = api_json_body();
    $name = trim((string)($data['name'] ?? $cust['name']));
    $email = trim((string)($data['email'] ?? ($cust['email'] ?? '')));
    if ($name === '') {
        api_error('Name cannot be empty', 422);
    }
    $pdo->prepare("UPDATE customers SET name = ?, email = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([$name, $email ?: null, (int)$cust['id']]);
    $cust['name'] = $name;
    $cust['email'] = $email ?: null;
    api_ok(['customer' => format_customer_v1($cust)]);
}

if ($action === 'addresses') {
    $cust = auth_customer_v1($pdo);
    $stmtAddr = $pdo->prepare("SELECT * FROM customer_addresses WHERE customer_id = ? ORDER BY is_default DESC, id DESC");
    $stmtAddr->execute([(int)$cust['id']]);
    api_ok(['addresses' => $stmtAddr->fetchAll(PDO::FETCH_ASSOC)]);
}

if ($action === 'add_address' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $cust = auth_customer_v1($pdo);
    $data = api_json_body();
    $line = trim((string)($data['address_line'] ?? ''));
    if ($line === '') {
        api_error('address_line is required', 422);
    }
    $label = trim((string)($data['label'] ?? 'Home'));
    $recipient = trim((string)($data['recipient_name'] ?? $cust['name']));
    $phone = normalize_phone((string)($data['phone'] ?? $cust['phone']));
    $area = trim((string)($data['area_name'] ?? ''));
    $landmark = trim((string)($data['landmark'] ?? ''));
    $city = trim((string)($data['city'] ?? 'Guwahati'));
    $pincode = trim((string)($data['pincode'] ?? ''));
    $lat = isset($data['lat']) && is_numeric($data['lat']) ? (float)$data['lat'] : null;
    $lng = isset($data['lng']) && is_numeric($data['lng']) ? (float)$data['lng'] : null;
    $isDef = !empty($data['is_default']) ? 1 : 0;

    if ($isDef) {
        $pdo->prepare("UPDATE customer_addresses SET is_default = 0 WHERE customer_id = ?")->execute([(int)$cust['id']]);
    }
    $pdo->prepare("INSERT INTO customer_addresses (customer_id, label, recipient_name, phone, address_line, area_name, landmark, city, pincode, lat, lng, is_default) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
        ->execute([(int)$cust['id'], $label, $recipient, $phone, $line, $area, $landmark, $city, $pincode, $lat, $lng, $isDef]);
    $addrId = (int)$pdo->lastInsertId();
    $stmtOne = $pdo->prepare("SELECT * FROM customer_addresses WHERE id = ? LIMIT 1");
    $stmtOne->execute([$addrId]);
    api_ok(['address' => $stmtOne->fetch(PDO::FETCH_ASSOC)], 201);
}

if ($action === 'delete_address' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $cust = auth_customer_v1($pdo);
    $data = api_json_body();
    $addrId = (int)($data['address_id'] ?? 0);
    $stmt = $pdo->prepare("DELETE FROM customer_addresses WHERE id = ? AND customer_id = ?");
    $stmt->execute([$addrId, (int)$cust['id']]);
    if ($stmt->rowCount() < 1) {
        api_error('Address not found', 404);
    }
    api_ok(['deleted' => true]);
}

if ($action === 'register_device' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $cust = auth_customer_v1($pdo);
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
        $pdo->prepare("UPDATE device_tokens SET actor_type = 'customer', actor_id = ?, platform = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([(int)$cust['id'], $platform, $existingId]);
    } else {
        $pdo->prepare("INSERT INTO device_tokens (actor_type, actor_id, tenant_id, platform, token) VALUES ('customer', ?, NULL, ?, ?)")
            ->execute([(int)$cust['id'], $platform, $tok]);
    }
    api_ok(['registered' => true]);
}

api_error('Invalid customer action', 400);
