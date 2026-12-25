<?php
/**
 * Dynamic PWA & Favicon PNG Icon Generator
 * Generates properly sized PNG icons from the tenant's uploaded logo (WebP, JPG, or PNG)
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/tenant.php';

$tenant = resolve_tenant();
if (!$tenant) {
    $pdo = get_db();
    $tenant = $pdo->query("SELECT * FROM tenants WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
}

$size = isset($_GET['size']) ? (int)$_GET['size'] : 192;
if ($size < 32) $size = 32;
if ($size > 512) $size = 512;
$role = $_GET['role'] ?? '';

$logoUrl = $tenant['logo_url'] ?? '';
$logoPath = '';

if ($logoUrl) {
    $parsedPath = parse_url($logoUrl, PHP_URL_PATH);
    $candidate = __DIR__ . '/' . ltrim($parsedPath, '/');
    if (file_exists($candidate)) {
        $logoPath = $candidate;
    }
}

// Fallback to demo logo only if tenant has absolutely no logo
if (!$logoPath || !file_exists($logoPath)) {
    $candidate = __DIR__ . '/assets/icons/icon-192.png';
    if (file_exists($candidate)) {
        $logoPath = $candidate;
    }
}

// If GD is available, generate clean PNG with exact dimensions
if ($logoPath && file_exists($logoPath) && function_exists('imagecreatetruecolor')) {
    $ext = strtolower(pathinfo($logoPath, PATHINFO_EXTENSION));
    $src = null;

    if ($ext === 'webp' && function_exists('imagecreatefromwebp')) {
        $src = @imagecreatefromwebp($logoPath);
    } elseif (($ext === 'jpg' || $ext === 'jpeg') && function_exists('imagecreatefromjpeg')) {
        $src = @imagecreatefromjpeg($logoPath);
    } elseif ($ext === 'png' && function_exists('imagecreatefrompng')) {
        $src = @imagecreatefrompng($logoPath);
    }

    if ($src) {
        $srcW = imagesx($src);
        $srcH = imagesy($src);

        $dest = imagecreatetruecolor($size, $size);
        imagealphablending($dest, false);
        imagesavealpha($dest, true);
        $transparent = imagecolorallocatealpha($dest, 255, 255, 255, 127);
        imagefilledrectangle($dest, 0, 0, $size, $size, $transparent);

        $ratio = min($size / $srcW, $size / $srcH);
        $newW = (int)round($srcW * $ratio);
        $newH = (int)round($srcH * $ratio);
        $dstX = (int)round(($size - $newW) / 2);
        $dstY = (int)round(($size - $newH) / 2);

        imagealphablending($dest, true);
        imagecopyresampled($dest, $src, $dstX, $dstY, 0, 0, $newW, $newH, $srcW, $srcH);

        if ($role === 'rider' || $role === 'agent') {
            // Draw a stylish delivery rider badge in the bottom-right corner
            $badgeR = (int)round($size * 0.25);
            $badgeCX = $size - $badgeR - (int)round($size * 0.05);
            $badgeCY = $size - $badgeR - (int)round($size * 0.05);

            $white = imagecolorallocate($dest, 255, 255, 255);
            $badgeBg = imagecolorallocate($dest, 12, 156, 46); // #0C9C2E Green

            // Outer white ring
            imagefilledellipse($dest, $badgeCX, $badgeCY, $badgeR * 2 + 6, $badgeR * 2 + 6, $white);
            // Inner green badge
            imagefilledellipse($dest, $badgeCX, $badgeCY, $badgeR * 2, $badgeR * 2, $badgeBg);

            // Draw delivery scooter geometry
            $wheelR = max(2, (int)round($badgeR * 0.25));
            $w1X = $badgeCX - (int)round($badgeR * 0.44);
            $w2X = $badgeCX + (int)round($badgeR * 0.44);
            $wY = $badgeCY + (int)round($badgeR * 0.32);

            imagefilledellipse($dest, $w1X, $wY, $wheelR * 2, $wheelR * 2, $white);
            imagefilledellipse($dest, $w2X, $wY, $wheelR * 2, $wheelR * 2, $white);
            imagefilledellipse($dest, $w1X, $wY, max(2, $wheelR - 2), max(2, $wheelR - 2), $badgeBg);
            imagefilledellipse($dest, $w2X, $wY, max(2, $wheelR - 2), max(2, $wheelR - 2), $badgeBg);

            // Frame lines
            imagesetthickness($dest, max(2, (int)round($size * 0.016)));
            imageline($dest, $w1X, $wY - 1, $badgeCX, $badgeCY - 1, $white);
            imageline($dest, $badgeCX, $badgeCY - 1, $w2X, $wY - 1, $white);
            imageline($dest, $badgeCX, $badgeCY - 1, $badgeCX + 2, $badgeCY - (int)round($badgeR * 0.42), $white);
            imageline($dest, $badgeCX - 3, $badgeCY - (int)round($badgeR * 0.42), $badgeCX + 6, $badgeCY - (int)round($badgeR * 0.42), $white);

            // Helmet
            $helmetR = max(2, (int)round($badgeR * 0.24));
            imagefilledellipse($dest, $badgeCX - 4, $badgeCY - (int)round($badgeR * 0.48), $helmetR * 2, $helmetR * 2, $white);
        }

        header('Content-Type: image/png');
        header('Cache-Control: public, max-age=86400');
        imagepng($dest);
        imagedestroy($dest);
        imagedestroy($src);
        exit;
    }
}

// If GD not available or image couldn't be parsed, passthru file
if ($logoPath && file_exists($logoPath)) {
    $ext = strtolower(pathinfo($logoPath, PATHINFO_EXTENSION));
    $mime = match ($ext) {
        'webp' => 'image/webp',
        'jpg', 'jpeg' => 'image/jpeg',
        default => 'image/png'
    };
    header("Content-Type: $mime");
    header('Cache-Control: public, max-age=86400');
    readfile($logoPath);
    exit;
}

// Fallback blank icon
$im = @imagecreatetruecolor($size, $size);
if ($im) {
    imagealphablending($im, false);
    imagesavealpha($im, true);
    $bg = imagecolorallocate($im, 74, 20, 28);
    imagefilledrectangle($im, 0, 0, $size, $size, $bg);
    imagealphablending($im, true);

    $letter = strtoupper(substr($tenant['name'] ?? 'G', 0, 1));
    $white = imagecolorallocate($im, 255, 255, 255);
    $font = 5;
    $fw = imagefontwidth($font);
    $fh = imagefontheight($font);
    imagestring($im, $font, (int)round(($size - $fw) / 2), (int)round(($size - $fh) / 2), $letter, $white);

    if ($role === 'rider' || $role === 'agent') {
        $badgeR = (int)round($size * 0.25);
        $badgeCX = $size - $badgeR - (int)round($size * 0.05);
        $badgeCY = $size - $badgeR - (int)round($size * 0.05);
        $badgeBg = imagecolorallocate($im, 12, 156, 46);
        imagefilledellipse($im, $badgeCX, $badgeCY, $badgeR * 2 + 6, $badgeR * 2 + 6, $white);
        imagefilledellipse($im, $badgeCX, $badgeCY, $badgeR * 2, $badgeR * 2, $badgeBg);
        imagestring($im, 3, $badgeCX - 8, $badgeCY - 6, "RD", $white);
    }

    header('Content-Type: image/png');
    header('Cache-Control: public, max-age=86400');
    imagepng($im);
    imagedestroy($im);
}
