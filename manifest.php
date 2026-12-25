<?php
/**
 * Aapnastore - Single Unified Marketplace PWA Manifest (no per-store PWAs)
 */
header('Content-Type: application/manifest+json; charset=utf-8');
require_once __DIR__ . '/config.php';

echo json_encode([
    'id' => '/',
    'name' => APP_NAME . ' — Hyperlocal Multi-Vendor Marketplace',
    'short_name' => APP_NAME,
    'description' => 'Order groceries, food, pharmacy & essentials from local stores on Aapnastore.',
    'start_url' => '/',
    'scope' => '/',
    'display' => 'standalone',
    'orientation' => 'portrait',
    'background_color' => '#ffffff',
    'theme_color' => '#087A2E',
    'icons' => [
        ['src' => '/assets/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => '/assets/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
    ],
], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
