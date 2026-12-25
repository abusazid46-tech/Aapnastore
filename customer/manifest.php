<?php
/**
 * Galamaal.online - Customer PWA Manifest
 */
header('Content-Type: application/manifest+json; charset=utf-8');
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';

$pdo = get_db();
$subdomain = $_GET['store'] ?? 'beltola';
$stmt = $pdo->prepare("SELECT name, subdomain FROM tenants WHERE subdomain = ? OR id = 1 LIMIT 1");
$stmt->execute([$subdomain]);
$tenant = $stmt->fetch() ?: ['name' => 'Galamaal.online', 'subdomain' => 'beltola'];

$manifest = [
    "name" => $tenant['name'] . " — My Account",
    "short_name" => "My Account",
    "start_url" => "/customer/index.php?store=" . urlencode($tenant['subdomain']),
    "scope" => "/customer/",
    "display" => "standalone",
    "background_color" => "#F8EEDD",
    "theme_color" => "#0C9C2E",
    "icons" => [
        [
            "src" => "/icons/icon-192.png",
            "sizes" => "192x192",
            "type" => "image/png"
        ],
        [
            "src" => "/icons/icon-512.png",
            "sizes" => "512x512",
            "type" => "image/png"
        ]
    ]
];

echo json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
