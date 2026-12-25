<?php
/**
 * Galamaal.online - Dynamic Delivery Rider PWA Web App Manifest
 * Dynamically resolves tenant and adapts app name, icons, splash screen, and start_url
 */
header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/tenant.php';

$tenant = resolve_tenant();
if (!$tenant) {
    $pdo = get_db();
    $tenant = $pdo->query("SELECT * FROM tenants WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
}

$name = !empty($tenant['name']) ? $tenant['name'] : 'Galamaal';
$subdomain = $tenant['subdomain'] ?? '';
$reqHost = function_exists('get_request_host') ? get_request_host() : (explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]);
$isCustomDomain = !empty($tenant['custom_domain']) && (stripos($reqHost, $tenant['custom_domain']) !== false || stripos($_SERVER['HTTP_HOST'] ?? '', $tenant['custom_domain']) !== false);

$startUrl = ($isCustomDomain || empty($subdomain)) ? '/agent/index.php' : ('/agent/index.php?store=' . urlencode($subdomain));
$scope = '/agent/';

$storeParam = ($isCustomDomain || empty($subdomain)) ? '' : ('&store=' . urlencode($subdomain));
$icon192 = "/icon.php?size=192&role=rider" . $storeParam;
$icon512 = "/icon.php?size=512&role=rider" . $storeParam;

$icons = [
    [
        'src' => $icon192,
        'sizes' => '192x192',
        'type' => 'image/png',
        'purpose' => 'any'
    ],
    [
        'src' => $icon512,
        'sizes' => '512x512',
        'type' => 'image/png',
        'purpose' => 'any maskable'
    ]
];

if (!empty($tenant['logo_url'])) {
    $ext = strtolower(pathinfo(parse_url($tenant['logo_url'], PHP_URL_PATH) ?? '', PATHINFO_EXTENSION));
    $mimeType = match ($ext) {
        'webp' => 'image/webp',
        'png' => 'image/png',
        'jpg', 'jpeg' => 'image/jpeg',
        default => 'image/png'
    };
    $icons[] = [
        'src' => $tenant['logo_url'],
        'sizes' => '512x512',
        'type' => $mimeType,
        'purpose' => 'any'
    ];
}

echo json_encode([
    'name' => $name . ' — Rider Portal',
    'short_name' => 'Rider: ' . $name,
    'description' => 'Delivery Partner App for ' . $name . ' orders and live GPS dispatch',
    'start_url' => $startUrl,
    'scope' => $scope,
    'display' => 'standalone',
    'orientation' => 'portrait',
    'background_color' => '#081c15',
    'theme_color' => '#0C9C2E',
    'icons' => $icons
], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
