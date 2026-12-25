<?php
/**
 * Aapnastore - Security, CSRF, Phone Normalization, CORS, Rate Limiting & API Envelope
 */
require_once __DIR__ . '/db.php';

function ensure_session_started(): void {
    if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

function csrf_token(): string {
    ensure_session_started();
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function verify_csrf(?string $token = null): bool {
    ensure_session_started();
    $sessionToken = $_SESSION['_csrf_token'] ?? '';
    if ($sessionToken === '') {
        return false;
    }
    $provided = $token ?? ($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    return is_string($provided) && $provided !== '' && hash_equals($sessionToken, $provided);
}

function require_csrf(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }
    if (!verify_csrf()) {
        http_response_code(403);
        if (!empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json')) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['ok' => false, 'data' => null, 'error' => 'Invalid or missing CSRF token']);
        } else {
            echo 'Invalid or expired security token (CSRF). Please go back, refresh the page, and try again.';
        }
        exit;
    }
}

/**
 * Normalizes Indian phone numbers to 10-digit canonical format when possible.
 */
function normalize_phone(string $phone): string {
    $digits = preg_replace('/[^0-9]/', '', $phone);
    if (strlen($digits) > 10 && str_starts_with($digits, '91')) {
        $digits = substr($digits, -10);
    } elseif (strlen($digits) > 10 && str_starts_with($digits, '0')) {
        $digits = substr($digits, -10);
    }
    return $digits;
}

function is_valid_phone(string $phone): bool {
    $digits = normalize_phone($phone);
    return strlen($digits) >= 10 && strlen($digits) <= 15;
}

function api_cors_headers(): void {
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=UTF-8');
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
        header('X-Content-Type-Options: nosniff');
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

function api_ok($data = null, int $status = 200): void {
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
    }
    echo json_encode([
        'ok' => true,
        'data' => $data,
        'error' => null,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function api_error(string $message, int $status = 400, $data = null): void {
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
    }
    echo json_encode([
        'ok' => false,
        'data' => $data,
        'error' => $message,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function api_json_body(): array {
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return $_POST ?: [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : ($_POST ?: []);
}

function api_bearer_token(): string {
    $hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if (preg_match('/Bearer\s+(\S+)/i', $hdr, $m)) {
        return trim($m[1]);
    }
    return trim((string)($_REQUEST['token'] ?? ''));
}

function api_rate_limit(PDO $pdo, string $scope, int $maxHits = 120, int $windowSec = 60): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $bucket = substr($scope . ':' . $ip, 0, 128);
    $now = time();

    try {
        $stmt = $pdo->prepare("SELECT id, hits, window_start FROM rate_limits WHERE bucket_key = ? LIMIT 1");
        $stmt->execute([$bucket]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            $pdo->prepare("INSERT INTO rate_limits (bucket_key, hits, window_start) VALUES (?, 1, ?)")
                ->execute([$bucket, $now]);
            return;
        }

        if (($now - (int)$row['window_start']) >= $windowSec) {
            $pdo->prepare("UPDATE rate_limits SET hits = 1, window_start = ? WHERE id = ?")
                ->execute([$now, (int)$row['id']]);
            return;
        }

        $newHits = (int)$row['hits'] + 1;
        if ($newHits > $maxHits) {
            api_error('Too many requests. Please slow down.', 429);
        }
        $pdo->prepare("UPDATE rate_limits SET hits = ? WHERE id = ?")
            ->execute([$newHits, (int)$row['id']]);
    } catch (Throwable $e) {
        // Do not hard-fail requests if rate_limits table encounters transient lock
    }
}
