<?php
/**
 * Tenant Subdomain & Domain Resolver
 */
require_once __DIR__ . '/db.php';

/**
 * Resolves the actual client request host, accounting for reverse proxies (e.g. Hostinger LiteSpeed/Edge proxy, Cloudflare)
 */
function get_request_host() {
    $raw = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? ($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (str_contains($raw, ',')) {
        $raw = trim(explode(',', $raw)[0]);
    }
    return strtolower(explode(':', $raw)[0]);
}

function resolve_tenant() {
    static $tenant = null;
    if ($tenant !== null) {
        return $tenant;
    }

    $pdo = get_db();
    $hostName = get_request_host();
    $isRootPlatform = ($hostName === BASE_DOMAIN || $hostName === 'www.' . BASE_DOMAIN || $hostName === 'localhost' || $hostName === '127.0.0.1');

    $storeSlug = null;

    // 1. Check for manual override query param: ?store=xyz or ?store_id=123
    if (!empty($_GET['store_id'])) {
        $stmtSid = $pdo->prepare("SELECT subdomain FROM tenants WHERE id = ? LIMIT 1");
        $stmtSid->execute([(int)$_GET['store_id']]);
        $foundSlug = $stmtSid->fetchColumn();
        if ($foundSlug) {
            $storeSlug = $foundSlug;
            $_SESSION['active_store'] = $storeSlug;
        }
    } elseif (!empty($_GET['store'])) {
        $storeSlug = preg_replace('/[^a-zA-Z0-9_-]/', '', strtolower($_GET['store']));
        $_SESSION['active_store'] = $storeSlug;
        if (!headers_sent()) {
            setcookie('active_store', $storeSlug, time() + 86400 * 30, '/');
        }
    } elseif (!$isRootPlatform || (basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'index.php')) {
        // Only use session / cookie fallback on subdomains or internal store scripts.
        // The main platform root homepage (index.php) without ?store= ALWAYS opens the Platform Landing Page!
        if (!empty($_SESSION['active_store'])) {
            $storeSlug = $_SESSION['active_store'];
        } elseif (!empty($_COOKIE['active_store'])) {
            $storeSlug = preg_replace('/[^a-zA-Z0-9_-]/', '', strtolower($_COOKIE['active_store']));
            $_SESSION['active_store'] = $storeSlug;
        }
    }

    // 2. Check for Subdomain (e.g. beltola.galamaal.online)
    if (!$storeSlug && str_ends_with($hostName, '.' . BASE_DOMAIN)) {
        $parts = explode('.', $hostName);
        if (count($parts) >= 3) {
            $subCandidate = strtolower($parts[0]);
            if ($subCandidate !== 'www') {
                $storeSlug = $subCandidate;
                $_SESSION['active_store'] = $storeSlug;
            }
        }
    }

    // 3. Check for Custom Domain (e.g. getdel.in or www.getdel.in)
    if (!$storeSlug && $hostName !== 'localhost' && $hostName !== '127.0.0.1' && $hostName !== BASE_DOMAIN && $hostName !== 'www.' . BASE_DOMAIN) {
        $cleanHost = preg_replace('/^www\./i', '', $hostName);
        $wwwHost = 'www.' . $cleanHost;
        $stmt = $pdo->prepare("SELECT * FROM tenants WHERE (custom_domain = ? OR custom_domain = ? OR custom_domain = ?) AND is_active = 1 LIMIT 1");
        $stmt->execute([$hostName, $cleanHost, $wwwHost]);
        $tenant = $stmt->fetch();
        if ($tenant) {
            $_SESSION['active_store'] = $tenant['subdomain'];
            return $tenant;
        }
    }

    // If a subdomain was identified, lookup tenant in DB
    if ($storeSlug) {
        $stmt = $pdo->prepare("SELECT * FROM tenants WHERE subdomain = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([$storeSlug]);
        $tenant = $stmt->fetch();
        if ($tenant) {
            $_SESSION['active_store'] = $tenant['subdomain'];
            return $tenant;
        }
    }

    // Fallback if tenant_id is explicitly set in session (only for non-root-index requests)
    if ((!$isRootPlatform || (basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'index.php')) && !empty($_SESSION['tenant_id'])) {
        $stmt = $pdo->prepare("SELECT * FROM tenants WHERE id = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([(int)$_SESSION['tenant_id']]);
        $tenant = $stmt->fetch();
        if ($tenant) {
            $_SESSION['active_store'] = $tenant['subdomain'];
            return $tenant;
        }
    }

    return null;
}

function get_base_url_for_tenant($subdomain) {
    if (is_array($subdomain)) {
        $subdomain = $subdomain['subdomain'] ?? '';
    }
    return '/?store=' . urlencode($subdomain);
}

/**
 * Universal store URL builder.
 * Guarantees ?store=... is cleanly appended to any URL path on single-domain deployments,
 * but leaves clean native URLs intact on Custom Domains or dedicated Subdomains.
 */
function store_url($path, $subdomain = null) {
    if (is_array($subdomain)) {
        $subdomain = $subdomain['subdomain'] ?? '';
    }
    if (!$subdomain) {
        $subdomain = $_SESSION['active_store'] ?? ($_COOKIE['active_store'] ?? '');
    }

    $hostName = get_request_host();
    $isRootPlatform = ($hostName === BASE_DOMAIN || $hostName === 'www.' . BASE_DOMAIN || $hostName === 'localhost' || $hostName === '127.0.0.1');

    // On dedicated Custom Domains (e.g. getdel.in) or dedicated Subdomains (e.g. store.galamaal.online),
    // we do NOT need ?store= in URLs because HTTP_HOST/HTTP_X_FORWARDED_HOST uniquely identifies the tenant!
    if (!$isRootPlatform) {
        return $path ?: '/';
    }

    if (!$subdomain) {
        return $path;
    }
    
    // If path is pure root '/', return /?store=subdomain
    if ($path === '/' || $path === '') {
        return '/?store=' . urlencode($subdomain);
    }

    // If store is already in query string, return as is
    if (str_contains($path, 'store=')) {
        return $path;
    }

    $separator = str_contains($path, '?') ? '&' : '?';
    return $path . $separator . 'store=' . urlencode($subdomain);
}

/**
 * Canonical redirect to custom domain if accessed via platform domain.
 * Bypasses API endpoints, admin, and requests with ?noredirect=1.
 */
function check_custom_domain_redirect($tenant) {
    // Single unified storefront: never redirect to per-store subdomains or custom domains
    return;
}

/**
 * Resolves theme file for a tenant if custom theme directory exists.
 * Priority: themes/{subdomain}/{file} -> themes/{theme_setting}/{file}
 */
function get_tenant_theme_file($tenant, $file = 'index.php') {
    if (!$tenant) return null;
    $theme = !empty($tenant['theme']) ? $tenant['theme'] : ($tenant['subdomain'] ?? '');
    if (!$theme) return null;

    $cleanTheme = preg_replace('/[^a-zA-Z0-9_-]/', '', $theme);
    $cleanFile = preg_replace('/[^a-zA-Z0-9_\.-]/', '', $file);

    $themePath = dirname(__DIR__) . '/themes/' . $cleanTheme . '/' . $cleanFile;
    if (file_exists($themePath)) {
        return $themePath;
    }
    return null;
}

/**
 * Returns the web-accessible asset URL for a theme file
 */
function get_tenant_theme_url($tenant, $file = '') {
    if (!$tenant) return '';
    $theme = !empty($tenant['theme']) ? $tenant['theme'] : ($tenant['subdomain'] ?? '');
    if (!$theme) return '';
    $cleanTheme = preg_replace('/[^a-zA-Z0-9_-]/', '', $theme);
    $cleanFile = ltrim(preg_replace('/[^a-zA-Z0-9_\.\/-]/', '', $file), '/');
    return '/themes/' . $cleanTheme . ($cleanFile ? '/' . $cleanFile : '');
}

/**
 * Renders custom theme stylesheet link and fonts in <head> if tenant has a custom theme
 */
function render_tenant_theme_head($tenant) {
    if (!$tenant) return '';
    $themeCss = get_tenant_theme_url($tenant, 'style.css');
    if (!$themeCss) return '';
    $absFile = dirname(__DIR__) . $themeCss;
    if (!file_exists($absFile)) return '';

    $v = filemtime($absFile);
    $html = "\n<!-- Tenant Bespoke Theme Stylesheet -->\n";
    $html .= '<link rel="preconnect" href="https://fonts.googleapis.com">' . "\n";
    $html .= '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n";
    $html .= '<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700;800;900&display=swap" rel="stylesheet">' . "\n";
    $html .= '<link rel="stylesheet" href="' . htmlspecialchars($themeCss) . '?v=' . $v . '">' . "\n";
    return $html;
}

/**
 * Renders standardized header brand typography and delivery pill
 */
function render_tenant_header_brand($tenant, $tagline = null) {
    if (!$tenant) return '';
    $subdomain = $tenant['subdomain'] ?? '';
    $isDns365 = ($subdomain === 'dns365' || (!empty($tenant['theme']) && $tenant['theme'] === 'dns365'));

    if ($isDns365) {
        $brandName = !empty($tenant['name']) && $tenant['name'] !== 'DNS365' ? $tenant['name'] : '365 Daily Needs Store';
        $speed = !empty($tenant['delivery_time_tag']) ? $tenant['delivery_time_tag'] : '15-30 Mins';
        $taglineText = $tagline !== null ? $tagline : (!empty($tenant['tagline']) ? $tenant['tagline'] : 'apki har needs hamari zimmedari');

        $html = '<div class="brand-info">';
        $html .= '<div class="brand-title-wrap">';
        $html .= '<span class="brand-name-main">DNS365</span>';
        $html .= '<span class="brand-name-sub">Daily Needs Store</span>';
        $html .= '</div>';
        $html .= '<div class="brand-subline">';
        $html .= '<span class="delivery-speed-pill">';
        $html .= '<span class="speed-pulse-dot"></span>';
        $html .= '<span>⚡ <strong>' . htmlspecialchars($speed) . '</strong></span>';
        $html .= '</span>';
        if (!empty($taglineText)) {
            $html .= '<span class="brand-tag">' . htmlspecialchars($taglineText) . '</span>';
        }
        $html .= '</div>';
        $html .= '</div>';
        return $html;
    }

    // Default for all other stores (Beltola, GetDEL, etc.)
    $brandName = !empty($tenant['name']) ? $tenant['name'] : 'Online Store';
    $taglineText = $tagline !== null ? $tagline : (!empty($tenant['tagline']) ? $tenant['tagline'] : '');

    $html = '<div class="brand-info">';
    $html .= '<div class="brand-name">' . htmlspecialchars($brandName) . '</div>';
    if (!empty($taglineText)) {
        $html .= '<div class="brand-tag">' . htmlspecialchars($taglineText) . '</div>';
    }
    $html .= '</div>';
    return $html;
}

/**
 * Renders tenant header logo with proper theme fallbacks and sizing classes
 */
function render_tenant_header_logo($tenant) {
    if (!$tenant) return '';
    $subdomain = $tenant['subdomain'] ?? '';
    $isDns365 = ($subdomain === 'dns365' || (!empty($tenant['theme']) && $tenant['theme'] === 'dns365'));

    if (!empty($tenant['logo_url'])) {
        return '<img src="' . htmlspecialchars($tenant['logo_url']) . '" alt="' . htmlspecialchars($tenant['name']) . '" class="brand-logo-img">';
    }
    if ($isDns365) {
        return '<div class="dns365-brand-mark"><span class="num">365</span><span class="sub">STORE</span></div>';
    }
    return '<div class="brand-mark" style="background:#0C9C2E;border-radius:8px;display:flex;align-items:center;justify-content:center;color:#fff;font-size:1.3rem;">🛍️</div>';
}

