<?php
/**
 * Galamaal.online - CloudShop Multi-Store Licensing Engine
 * 
 * Provides tamper-proof HMAC-SHA256 license generation and verification
 * identical to LinkCloudly CloudShop (domain | expiry | 24-char signature).
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/db.php';

// Master Secret Salt for signing license keys (Keep confidential)
if (!defined('LICENSE_SECRET_SALT')) {
    define('LICENSE_SECRET_SALT', 'CloudShop_SaaS_Master_Salt_#2026!');
}

/**
 * Clean and normalize domain name for uniform matching
 * e.g. "https://store.galamaal.online:8000/shop" -> "store.galamaal.online"
 */
function normalize_license_domain($domain) {
    $clean = strtolower(trim((string)$domain));
    $clean = preg_replace('#^https?://#i', '', $clean);
    $clean = preg_replace('#:[0-9]+$#', '', $clean); // strip port
    $clean = explode('/', $clean)[0]; // strip path
    $clean = preg_replace('/^www\./i', '', $clean);
    return trim($clean);
}

/**
 * Generate a Cryptographic License Key for a specific domain and expiry date
 *
 * @param string $domain The store domain or subdomain (e.g. "beltola.galamaal.online")
 * @param string $validUntil Expiration date formatted as "YYYY-MM-DD"
 * @return string Base64-encoded signed license key
 */
function generate_license_key($domain, $validUntil) {
    $normDomain = normalize_license_domain($domain);
    $validDate = date('Y-m-d', strtotime($validUntil));
    
    // Create payload
    $payload = "{$normDomain}|{$validDate}";
    
    // Generate 24-character HMAC-SHA256 signature
    $signature = substr(hash_hmac('sha256', $payload, LICENSE_SECRET_SALT), 0, 24);
    
    $fullKeyString = "{$payload}|{$signature}";
    return base64_encode($fullKeyString);
}

/**
 * Verify a Cryptographic License Key
 *
 * @param string $licenseKey Base64 encoded key
 * @param string|null $expectedDomain Optional host to check domain lock against
 * @return array Verification details [valid, domain, valid_until, days_remaining, status, error]
 */
function verify_license_key($licenseKey, $expectedDomain = null) {
    $raw = base64_decode(trim((string)$licenseKey), true);
    if ($raw === false) {
        return [
            'valid' => false,
            'status' => 'invalid_format',
            'error' => 'License key is not a valid Base64 string.'
        ];
    }

    $parts = explode('|', $raw);
    if (count($parts) < 3) {
        return [
            'valid' => false,
            'status' => 'invalid_format',
            'error' => 'License key structure is malformed.'
        ];
    }

    $keyDomain = normalize_license_domain($parts[0]);
    $validUntil = trim($parts[1]);
    $signature = trim($parts[2]);

    // 1. Check Cryptographic Signature
    $expectedSignature = substr(hash_hmac('sha256', "{$keyDomain}|{$validUntil}", LICENSE_SECRET_SALT), 0, 24);
    if (!hash_equals($expectedSignature, $signature)) {
        return [
            'valid' => false,
            'domain' => $keyDomain,
            'valid_until' => $validUntil,
            'status' => 'invalid_signature',
            'error' => 'Cryptographic signature mismatch. Key may have been altered.'
        ];
    }

    // 2. Check Domain Binding if requested
    if (!empty($expectedDomain)) {
        $normExpected = normalize_license_domain($expectedDomain);
        
        // Allow localhost / local dev testing or exact match or subdomain match
        $isLocal = in_array($normExpected, ['localhost', '127.0.0.1', '::1']);
        $domainMatches = ($normExpected === $keyDomain) 
            || str_ends_with($normExpected, '.' . $keyDomain)
            || str_ends_with($keyDomain, '.' . $normExpected)
            || $isLocal;

        if (!$domainMatches) {
            return [
                'valid' => false,
                'domain' => $keyDomain,
                'valid_until' => $validUntil,
                'status' => 'domain_mismatch',
                'error' => "License is registered for '{$keyDomain}', but accessed from '{$normExpected}'."
            ];
        }
    }

    // 3. Check Expiration Date
    $today = new DateTime('today');
    $expiryDate = DateTime::createFromFormat('Y-m-d', $validUntil);
    if (!$expiryDate) {
        return [
            'valid' => false,
            'status' => 'invalid_date',
            'error' => 'Invalid expiration date format in license key.'
        ];
    }

    $diff = (int)$today->diff($expiryDate)->format("%r%a"); // positive if future, negative if past
    $isExpired = $diff < 0;

    $status = 'active';
    if ($isExpired) {
        $status = 'expired';
    } elseif ($diff <= 30) {
        $status = 'expiring_soon';
    }

    return [
        'valid' => !$isExpired,
        'domain' => $keyDomain,
        'valid_until' => $validUntil,
        'days_remaining' => $diff,
        'status' => $status,
        'error' => $isExpired ? "License expired {$diff} days ago on {$validUntil}." : null
    ];
}

/**
 * Renew tenant license for N years
 *
 * @param int $tenantId Tenant ID
 * @param int $years Number of years to extend
 * @return array [success, new_valid_until, new_license_key]
 */
function renew_tenant_license($tenantId, $years = 1) {
    $pdo = get_db();
    $stmt = $pdo->prepare("SELECT * FROM tenants WHERE id = ?");
    $stmt->execute([(int)$tenantId]);
    $tenant = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$tenant) {
        return ['success' => false, 'error' => 'Tenant not found'];
    }

    // Calculate new expiration date
    $currentExpiry = !empty($tenant['license_valid_until']) ? $tenant['license_valid_until'] : date('Y-m-d');
    $baseDate = (strtotime($currentExpiry) > time()) ? strtotime($currentExpiry) : time();
    $newValidUntil = date('Y-m-d', strtotime("+{$years} year", $baseDate));

    // Determine domain identifier
    $domain = !empty($tenant['custom_domain']) ? $tenant['custom_domain'] : ($tenant['subdomain'] . '.' . BASE_DOMAIN);
    $newKey = generate_license_key($domain, $newValidUntil);

    $stmtUp = $pdo->prepare("UPDATE tenants SET license_valid_until = ?, license_key = ?, is_active = 1 WHERE id = ?");
    $stmtUp->execute([$newValidUntil, $newKey, $tenantId]);

    return [
        'success' => true,
        'tenant_id' => $tenantId,
        'domain' => $domain,
        'valid_until' => $newValidUntil,
        'license_key' => $newKey
    ];
}
