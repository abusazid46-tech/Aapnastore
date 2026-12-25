<?php
/**
 * Aapnastore - Commission-Based Multi-Vendor Marketplace & SaaS Configuration
 */

$reqHost = strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]);
$isHostingerProd = ($reqHost === 'apnastore.jajaborai.cloud' || $reqHost === 'www.apnastore.jajaborai.cloud');

if (!getenv('AAPNASTORE_DB_DRIVER') && file_exists(__DIR__ . '/config.production.php')) {
    require_once __DIR__ . '/config.production.php';
}

if (!defined('APP_NAME')) define('APP_NAME', 'Aapnastore');
if (!defined('APP_VERSION')) define('APP_VERSION', '2.0.0');
if (!defined('BASE_DOMAIN')) define('BASE_DOMAIN', getenv('AAPNASTORE_BASE_DOMAIN') ?: ($isHostingerProd ? 'apnastore.jajaborai.cloud' : 'aapnastore.in'));
if (!defined('APP_DEBUG')) define('APP_DEBUG', (getenv('AAPNASTORE_DEBUG') ?: '0') === '1');
if (!defined('APP_SECRET')) define('APP_SECRET', getenv('AAPNASTORE_APP_SECRET') ?: 'Aapnastore_Prod_HMAC_9f4c82b1e7d3a509_2026!');

// Database driver: 'sqlite' locally, or 'mysql' for Hostinger / production
if (!defined('DB_DRIVER')) define('DB_DRIVER', getenv('AAPNASTORE_DB_DRIVER') ?: ($isHostingerProd ? 'mysql' : 'sqlite'));
if (!defined('DB_FILE')) define('DB_FILE', getenv('AAPNASTORE_DB_FILE') ?: (__DIR__ . '/data/aapnastore.sqlite'));

// Hostinger MySQL Settings (apnastore.jajaborai.cloud)
if (!defined('DB_HOST')) define('DB_HOST', getenv('AAPNASTORE_DB_HOST') ?: ($isHostingerProd ? 'localhost' : '127.0.0.1'));
if (!defined('DB_NAME')) define('DB_NAME', getenv('AAPNASTORE_DB_NAME') ?: ($isHostingerProd ? 'u967105144_apnastore' : 'aapnastore_db'));
if (!defined('DB_USER')) define('DB_USER', getenv('AAPNASTORE_DB_USER') ?: ($isHostingerProd ? 'u967105144_apnastore' : 'root'));
if (!defined('DB_PASS')) define('DB_PASS', getenv('AAPNASTORE_DB_PASS') ?: ($isHostingerProd ? 'Jajabor@786' : ''));
if (!defined('DB_PORT')) define('DB_PORT', (int)(getenv('AAPNASTORE_DB_PORT') ?: 3306));

// Session & Revenue Model (Commission-Based SaaS — Zero Setup / Zero Yearly Fee)
if (!defined('SESSION_LIFETIME')) define('SESSION_LIFETIME', 86400 * 30);
if (!defined('PLATFORM_COMMISSION_PERCENT')) define('PLATFORM_COMMISSION_PERCENT', 10);
if (!defined('DEFAULT_COMMISSION_LIMIT')) define('DEFAULT_COMMISSION_LIMIT', 5000);
if (!defined('YEARLY_SUBSCRIPTION_PRICE')) define('YEARLY_SUBSCRIPTION_PRICE', 0);
if (!defined('LICENSE_SETUP_FEE')) define('LICENSE_SETUP_FEE', 0);
if (!defined('SUPERADMIN_USER')) define('SUPERADMIN_USER', getenv('AAPNASTORE_SUPERADMIN_USER') ?: 'master');
if (!defined('SUPERADMIN_PASS')) define('SUPERADMIN_PASS', getenv('AAPNASTORE_SUPERADMIN_PASS') ?: 'master#2026');

// Platform-level Razorpay & Push Notification Credentials (Optional)
if (!defined('PLATFORM_RAZORPAY_KEY_ID')) define('PLATFORM_RAZORPAY_KEY_ID', getenv('RAZORPAY_KEY_ID') ?: '');
if (!defined('PLATFORM_RAZORPAY_KEY_SECRET')) define('PLATFORM_RAZORPAY_KEY_SECRET', getenv('RAZORPAY_KEY_SECRET') ?: '');
if (!defined('FCM_SERVER_KEY')) define('FCM_SERVER_KEY', getenv('FCM_SERVER_KEY') ?: '');

// Cloudinary Media Pipeline (Optional CDN)
if (!defined('CLOUDINARY_CLOUD_NAME')) define('CLOUDINARY_CLOUD_NAME', getenv('CLOUDINARY_CLOUD_NAME') ?: '');
if (!defined('CLOUDINARY_API_KEY')) define('CLOUDINARY_API_KEY', getenv('CLOUDINARY_API_KEY') ?: '');
if (!defined('CLOUDINARY_API_SECRET')) define('CLOUDINARY_API_SECRET', getenv('CLOUDINARY_API_SECRET') ?: '');

// Timezone
date_default_timezone_set('Asia/Kolkata');

// Error reporting (log cleanly; only display in debug mode)
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'path' => '/',
        'secure' => $isSecure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
