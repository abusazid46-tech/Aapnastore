<?php
/**
 * Database connection & schema initializer (SQLite + MySQL InnoDB utf8mb4 parity)
 */
require_once __DIR__ . '/../config.php';

function is_mysql(PDO $pdo): bool {
    return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
}

function get_db(): PDO {
    static $pdo = null;
    static $lastFile = null;

    if ($pdo !== null && (DB_DRIVER !== 'sqlite' || $lastFile === DB_FILE)) {
        return $pdo;
    }

    if (DB_DRIVER === 'sqlite') {
        $dir = dirname(DB_FILE);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $pdo = new PDO('sqlite:' . DB_FILE);
        $lastFile = DB_FILE;
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA foreign_keys = ON;');
        $pdo->exec('PRAGMA busy_timeout = 5000;');
        $pdo->exec('PRAGMA journal_mode = WAL;');
        $pdo->exec('PRAGMA synchronous = NORMAL;');

        $ver = (int)$pdo->query('PRAGMA user_version')->fetchColumn();
        if ($ver < 3) {
            init_schema($pdo);
            $pdo->exec('PRAGMA user_version = 3');
        }
    } else {
        $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4";
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");

        $schemaVer = 0;
        try {
            $schemaVer = (int)$pdo->query("SELECT version_num FROM schema_meta WHERE id = 1 LIMIT 1")->fetchColumn();
        } catch (Throwable $e) {
            $schemaVer = 0;
        }
        if ($schemaVer < 3) {
            init_schema($pdo);
            $pdo->exec("CREATE TABLE IF NOT EXISTS schema_meta (id TINYINT UNSIGNED PRIMARY KEY, version_num INT NOT NULL, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $pdo->exec("INSERT INTO schema_meta (id, version_num) VALUES (1, 3) ON DUPLICATE KEY UPDATE version_num = 3, updated_at = CURRENT_TIMESTAMP");
        }
    }

    return $pdo;
}

function db_column_exists(PDO $pdo, string $table, string $column): bool {
    if (is_mysql($pdo)) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
        $stmt->execute([$table, $column]);
        return (int)$stmt->fetchColumn() > 0;
    }
    $cols = $pdo->query("PRAGMA table_info(\"{$table}\")")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($cols as $c) {
        if (strcasecmp($c['name'], $column) === 0) {
            return true;
        }
    }
    return false;
}

function db_ensure_column(PDO $pdo, string $table, string $column, string $sqliteDef, ?string $mysqlDef = null): void {
    if (db_column_exists($pdo, $table, $column)) {
        return;
    }
    $def = is_mysql($pdo) ? ($mysqlDef ?? $sqliteDef) : $sqliteDef;
    $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$def}");
}

function db_ensure_index(PDO $pdo, string $table, string $indexName, string $columnsSql, bool $unique = false): void {
    if (is_mysql($pdo)) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?");
        $stmt->execute([$table, $indexName]);
        if ((int)$stmt->fetchColumn() > 0) {
            return;
        }
        $prefix = $unique ? 'CREATE UNIQUE INDEX' : 'CREATE INDEX';
        $pdo->exec("{$prefix} `{$indexName}` ON `{$table}` ({$columnsSql})");
    } else {
        $prefix = $unique ? 'CREATE UNIQUE INDEX IF NOT EXISTS' : 'CREATE INDEX IF NOT EXISTS';
        $pdo->exec("{$prefix} `{$indexName}` ON `{$table}` ({$columnsSql})");
    }
}

function init_schema(PDO $pdo): void {
    $mysql = is_mysql($pdo);
    $pk = $mysql ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $fkInt = $mysql ? 'INT UNSIGNED' : 'INTEGER';
    $bool = $mysql ? 'TINYINT(1)' : 'INTEGER';
    $dec = $mysql ? 'DECIMAL(12,2)' : 'REAL';
    $dbl = $mysql ? 'DOUBLE' : 'REAL';
    $tblEnd = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

    // 1. Tenants (Stores)
    $pdo->exec("CREATE TABLE IF NOT EXISTS tenants (
        id {$pk},
        subdomain VARCHAR(64) UNIQUE NOT NULL,
        custom_domain VARCHAR(128) UNIQUE NULL,
        name VARCHAR(128) NOT NULL,
        tagline VARCHAR(255) DEFAULT '',
        phone VARCHAR(20) NOT NULL,
        whatsapp_number VARCHAR(20) NOT NULL,
        address TEXT,
        city VARCHAR(64) DEFAULT 'Guwahati',
        state VARCHAR(64) DEFAULT 'Assam',
        upi_id VARCHAR(64) DEFAULT '',
        currency_symbol VARCHAR(8) DEFAULT '₹',
        delivery_enabled {$bool} DEFAULT 1,
        pickup_enabled {$bool} DEFAULT 1,
        min_order_amount {$dec} DEFAULT 0,
        free_delivery_above {$dec} DEFAULT 1000,
        default_delivery_fee {$dec} DEFAULT 30,
        gst_mode VARCHAR(16) DEFAULT 'inclusive',
        gst_percent {$dec} DEFAULT 5,
        subscriptions_enabled {$bool} DEFAULT 1,
        banner_heading VARCHAR(255) DEFAULT 'Everyday Groceries, Delivered Fast.',
        banner_subtext VARCHAR(255) DEFAULT 'Order from local stores on Aapnastore.',
        catalog_eyebrow VARCHAR(128) DEFAULT '',
        delivery_time_tag VARCHAR(64) DEFAULT '15-30 Mins',
        search_placeholders TEXT,
        storefront_type VARCHAR(64) DEFAULT 'grocery',
        trust_badges TEXT,
        store_category VARCHAR(64) DEFAULT 'General',
        lat {$dbl} DEFAULT 26.1445,
        lng {$dbl} DEFAULT 91.7362,
        service_radius_km {$dec} DEFAULT 10,
        is_open {$bool} DEFAULT 1,
        commission_percent {$dec} DEFAULT 10,
        commission_balance {$dec} DEFAULT 0,
        commission_limit {$dec} DEFAULT 5000,
        auto_pause_on_limit {$bool} DEFAULT 1,
        commission_paused {$bool} DEFAULT 0,
        is_active {$bool} DEFAULT 1,
        license_valid_until DATE DEFAULT '2099-12-31',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ){$tblEnd}");

    // 2. Vendor Staff / Users
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id {$pk},
        tenant_id {$fkInt} NOT NULL,
        username VARCHAR(64) NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        role VARCHAR(32) DEFAULT 'user',
        display_name VARCHAR(128) DEFAULT '',
        is_active {$bool} DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
        UNIQUE(tenant_id, username)
    ){$tblEnd}");

    // 3. Category Groups
    $pdo->exec("CREATE TABLE IF NOT EXISTS `groups` (
        id {$pk},
        tenant_id {$fkInt} NOT NULL,
        name VARCHAR(128) NOT NULL,
        image_url VARCHAR(255) DEFAULT '',
        sort_order INT DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
    ){$tblEnd}");

    // 4. Categories
    $pdo->exec("CREATE TABLE IF NOT EXISTS categories (
        id {$pk},
        tenant_id {$fkInt} NOT NULL,
        group_id {$fkInt} NULL,
        name VARCHAR(128) NOT NULL,
        image_url VARCHAR(255) DEFAULT '',
        gst_rate {$dec} DEFAULT 5,
        sort_order INT DEFAULT 0,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
        FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE SET NULL
    ){$tblEnd}");

    // 5. Products
    $pdo->exec("CREATE TABLE IF NOT EXISTS products (
        id {$pk},
        tenant_id {$fkInt} NOT NULL,
        category_id {$fkInt} NOT NULL,
        name VARCHAR(191) NOT NULL,
        description TEXT,
        price {$dec} NOT NULL,
        mrp {$dec} DEFAULT 0,
        unit VARCHAR(32) DEFAULT 'pack',
        image_url VARCHAR(255) DEFAULT '',
        image_urls TEXT,
        video_url VARCHAR(255) DEFAULT '',
        is_available {$bool} DEFAULT 1,
        track_inventory {$bool} DEFAULT 0,
        stock_qty INT DEFAULT 100,
        max_qty_per_order INT DEFAULT 10,
        is_subscribable {$bool} DEFAULT 0,
        sort_order INT DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
        FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
    ){$tblEnd}");

    // 6. Delivery Areas
    $pdo->exec("CREATE TABLE IF NOT EXISTS delivery_areas (
        id {$pk},
        tenant_id {$fkInt} NOT NULL,
        name VARCHAR(128) NOT NULL,
        delivery_charge {$dec} DEFAULT 30,
        charge_type VARCHAR(16) DEFAULT 'fixed',
        is_active {$bool} DEFAULT 1,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
    ){$tblEnd}");

    // 7. Delivery Slots
    $pdo->exec("CREATE TABLE IF NOT EXISTS delivery_slots (
        id {$pk},
        tenant_id {$fkInt} NOT NULL,
        label VARCHAR(64) NOT NULL,
        start_time VARCHAR(16) DEFAULT '',
        end_time VARCHAR(16) DEFAULT '',
        is_active {$bool} DEFAULT 1,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
    ){$tblEnd}");

    // 8. Delivery Agents (Store + Platform Fleet riders; tenant_id NULL for platform riders)
    $pdo->exec("CREATE TABLE IF NOT EXISTS agents (
        id {$pk},
        tenant_id {$fkInt} NULL,
        fleet_type VARCHAR(16) DEFAULT 'store',
        name VARCHAR(128) NOT NULL,
        phone VARCHAR(20) NOT NULL,
        username VARCHAR(64) NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        api_token VARCHAR(128) DEFAULT NULL,
        is_active {$bool} DEFAULT 1,
        is_available {$bool} DEFAULT 1,
        current_lat {$dbl} DEFAULT 0,
        current_lng {$dbl} DEFAULT 0,
        location_updated_at DATETIME NULL,
        commission_per_order {$dec} DEFAULT 25,
        total_earned {$dec} DEFAULT 0,
        paid_out {$dec} DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
        UNIQUE(tenant_id, username)
    ){$tblEnd}");

    // 9. Agent Payout Claims
    $pdo->exec("CREATE TABLE IF NOT EXISTS agent_claims (
        id {$pk},
        tenant_id {$fkInt} NULL,
        agent_id {$fkInt} NOT NULL,
        amount {$dec} NOT NULL,
        status VARCHAR(16) DEFAULT 'pending',
        notes TEXT,
        requested_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        processed_at DATETIME NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
        FOREIGN KEY (agent_id) REFERENCES agents(id) ON DELETE CASCADE
    ){$tblEnd}");

    // 10. Global Customers (One customer account across all Aapnastore vendors)
    $pdo->exec("CREATE TABLE IF NOT EXISTS customers (
        id {$pk},
        tenant_id {$fkInt} NULL,
        name VARCHAR(128) NOT NULL,
        phone VARCHAR(20) UNIQUE NOT NULL,
        email VARCHAR(128) DEFAULT NULL,
        whatsapp VARCHAR(20) DEFAULT '',
        address TEXT,
        apartment_block VARCHAR(64) DEFAULT '',
        balance_due {$dec} DEFAULT 0,
        is_fixed_subscriber {$bool} DEFAULT 0,
        password_hash VARCHAR(255) DEFAULT NULL,
        api_token VARCHAR(128) DEFAULT NULL,
        otp_code VARCHAR(12) DEFAULT NULL,
        otp_expires_at DATETIME NULL,
        is_active {$bool} DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE SET NULL
    ){$tblEnd}");

    // 10b. Global Customer Saved Addresses
    $pdo->exec("CREATE TABLE IF NOT EXISTS customer_addresses (
        id {$pk},
        customer_id {$fkInt} NOT NULL,
        label VARCHAR(32) DEFAULT 'Home',
        recipient_name VARCHAR(128) DEFAULT '',
        phone VARCHAR(20) DEFAULT '',
        address_line TEXT NOT NULL,
        area_name VARCHAR(128) DEFAULT '',
        landmark VARCHAR(128) DEFAULT '',
        city VARCHAR(64) DEFAULT 'Guwahati',
        pincode VARCHAR(16) DEFAULT '',
        lat {$dbl} DEFAULT NULL,
        lng {$dbl} DEFAULT NULL,
        is_default {$bool} DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
    ){$tblEnd}");

    // 11. Subscriptions
    $pdo->exec("CREATE TABLE IF NOT EXISTS subscriptions (
        id {$pk},
        tenant_id {$fkInt} NOT NULL,
        customer_id {$fkInt} NOT NULL,
        product_id {$fkInt} NOT NULL,
        quantity INT DEFAULT 1,
        frequency VARCHAR(16) DEFAULT 'daily',
        slot_id {$fkInt} NULL,
        start_date DATE NOT NULL,
        end_date DATE NULL,
        is_active {$bool} DEFAULT 1,
        paused_until DATE NULL,
        notes TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
        FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
        FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
    ){$tblEnd}");

    // 12. Offers
    $pdo->exec("CREATE TABLE IF NOT EXISTS offers (
        id {$pk},
        tenant_id {$fkInt} NOT NULL,
        code VARCHAR(32) DEFAULT '',
        title VARCHAR(128) NOT NULL,
        type VARCHAR(32) NOT NULL,
        discount_type VARCHAR(16) DEFAULT 'flat',
        discount_value {$dec} DEFAULT 0,
        min_order_amount {$dec} DEFAULT 0,
        bogo_item_id {$fkInt} NULL,
        free_item_id {$fkInt} NULL,
        valid_from DATE DEFAULT NULL,
        valid_until DATE DEFAULT NULL,
        is_active {$bool} DEFAULT 1,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
    ){$tblEnd}");

    // 13. Orders
    $pdo->exec("CREATE TABLE IF NOT EXISTS orders (
        id {$pk},
        tenant_id {$fkInt} NOT NULL,
        order_code VARCHAR(32) UNIQUE NOT NULL,
        bill_number VARCHAR(32) DEFAULT NULL,
        customer_id {$fkInt} NULL,
        customer_name VARCHAR(128) NOT NULL,
        customer_phone VARCHAR(20) NOT NULL,
        delivery_address TEXT NOT NULL,
        area_id {$fkInt} NULL,
        delivery_area VARCHAR(128) DEFAULT '',
        slot_id {$fkInt} NULL,
        fulfillment_type VARCHAR(16) DEFAULT 'delivery',
        subtotal {$dec} NOT NULL,
        delivery_charge {$dec} DEFAULT 0,
        discount {$dec} DEFAULT 0,
        cgst {$dec} DEFAULT 0,
        sgst {$dec} DEFAULT 0,
        total_amount {$dec} NOT NULL,
        payment_method VARCHAR(16) DEFAULT 'cash',
        payment_status VARCHAR(24) DEFAULT 'unpaid',
        order_status VARCHAR(24) DEFAULT 'new',
        assigned_agent_id {$fkInt} NULL,
        courier_id {$fkInt} NULL,
        tracking_number VARCHAR(128) DEFAULT NULL,
        coupon_code VARCHAR(64) DEFAULT NULL,
        delivery_otp VARCHAR(8) DEFAULT NULL,
        razorpay_order_id VARCHAR(64) DEFAULT NULL,
        razorpay_payment_id VARCHAR(64) DEFAULT NULL,
        razorpay_signature VARCHAR(128) DEFAULT NULL,
        stock_deducted {$bool} DEFAULT 0,
        commission_percent {$dec} DEFAULT 0,
        commission_amount {$dec} DEFAULT 0,
        vendor_payout {$dec} DEFAULT 0,
        commission_status VARCHAR(24) DEFAULT 'pending',
        notes TEXT,
        lat {$dbl} DEFAULT NULL,
        lng {$dbl} DEFAULT NULL,
        pincode VARCHAR(16) DEFAULT NULL,
        delivered_at DATETIME DEFAULT NULL,
        cancelled_at DATETIME DEFAULT NULL,
        cancel_reason TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
        FOREIGN KEY (assigned_agent_id) REFERENCES agents(id) ON DELETE SET NULL
    ){$tblEnd}");

    // 14. Order Items
    $pdo->exec("CREATE TABLE IF NOT EXISTS order_items (
        id {$pk},
        order_id {$fkInt} NOT NULL,
        product_id {$fkInt} NULL,
        product_name VARCHAR(191) NOT NULL,
        quantity INT NOT NULL,
        unit_price {$dec} NOT NULL,
        total_price {$dec} NOT NULL,
        FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
    ){$tblEnd}");

    // 15. Bills
    $pdo->exec("CREATE TABLE IF NOT EXISTS bills (
        id {$pk},
        tenant_id {$fkInt} NOT NULL,
        bill_number VARCHAR(32) UNIQUE NOT NULL,
        order_id {$fkInt} UNIQUE NOT NULL,
        is_finalized {$bool} DEFAULT 1,
        bill_date DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
        FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
    ){$tblEnd}");

    // 16. Sessions
    $pdo->exec("CREATE TABLE IF NOT EXISTS sessions (
        id {$pk},
        tenant_id {$fkInt} NOT NULL,
        user_id {$fkInt} NOT NULL,
        session_id VARCHAR(128) NOT NULL,
        session_token VARCHAR(128) DEFAULT '',
        ip_address VARCHAR(64) DEFAULT '',
        user_agent TEXT,
        logged_in_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        last_seen_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        is_revoked {$bool} DEFAULT 0,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ){$tblEnd}");

    // 17. Category Groups (legacy table kept if queried)
    $pdo->exec("CREATE TABLE IF NOT EXISTS category_groups (
        id {$pk},
        tenant_id {$fkInt} NOT NULL,
        name VARCHAR(128) NOT NULL,
        sort_order INT DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
    ){$tblEnd}");

    // 18. Home Sections
    $pdo->exec("CREATE TABLE IF NOT EXISTS home_sections (
        id {$pk},
        tenant_id {$fkInt} NOT NULL,
        title VARCHAR(128) NOT NULL,
        icon VARCHAR(16) DEFAULT '✨',
        product_ids TEXT,
        is_active {$bool} DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
    ){$tblEnd}");

    // 19. Couriers
    $pdo->exec("CREATE TABLE IF NOT EXISTS couriers (
        id {$pk},
        tenant_id {$fkInt} NOT NULL,
        name VARCHAR(128) NOT NULL,
        phone VARCHAR(32) DEFAULT '',
        tracking_url_template TEXT,
        is_active {$bool} DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
    ){$tblEnd}");

    // 20. Reward Tiers
    $pdo->exec("CREATE TABLE IF NOT EXISTS reward_tiers (
        id {$pk},
        tenant_id {$fkInt} NOT NULL,
        min_order_amount {$dec} NOT NULL,
        discount_type VARCHAR(16) DEFAULT 'flat',
        discount_value {$dec} NOT NULL,
        validity_days INT DEFAULT 30,
        is_active {$bool} DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
    ){$tblEnd}");

    // 21. Coupons
    $pdo->exec("CREATE TABLE IF NOT EXISTS coupons (
        id {$pk},
        tenant_id {$fkInt} NOT NULL,
        code VARCHAR(64) NOT NULL,
        discount_type VARCHAR(16) DEFAULT 'percent',
        discount_value {$dec} NOT NULL,
        min_order_amount {$dec} DEFAULT 0,
        usage_limit INT NULL,
        valid_from DATE DEFAULT NULL,
        valid_until DATE DEFAULT NULL,
        is_active {$bool} DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
    ){$tblEnd}");

    // 22. Footer Links
    $pdo->exec("CREATE TABLE IF NOT EXISTS footer_links (
        id {$pk},
        tenant_id {$fkInt} NOT NULL,
        title VARCHAR(128) NOT NULL,
        slug VARCHAR(128) DEFAULT '',
        url VARCHAR(255) DEFAULT '',
        content TEXT,
        active {$bool} DEFAULT 1,
        sort_order INT DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
    ){$tblEnd}");

    // 23. Fixed Customers (Vendor-level Khata Accounts)
    $pdo->exec("CREATE TABLE IF NOT EXISTS fixed_customers (
        id {$pk},
        tenant_id {$fkInt} NOT NULL,
        name VARCHAR(128) NOT NULL,
        phone VARCHAR(32) NOT NULL,
        whatsapp VARCHAR(32) DEFAULT NULL,
        address TEXT,
        password_hash VARCHAR(255) DEFAULT NULL,
        status VARCHAR(32) DEFAULT 'approved',
        is_active {$bool} DEFAULT 1,
        requested_plan VARCHAR(64) DEFAULT NULL,
        credit_limit {$dec} DEFAULT 5000.00,
        balance {$dec} DEFAULT 0.00,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
    ){$tblEnd}");

    // 24. Fixed Customer Ledger
    $pdo->exec("CREATE TABLE IF NOT EXISTS fixed_customer_ledger (
        id {$pk},
        tenant_id {$fkInt} NOT NULL,
        fixed_customer_id {$fkInt} NOT NULL,
        type VARCHAR(32) NOT NULL,
        amount {$dec} NOT NULL,
        note TEXT,
        entry_date DATE NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
        FOREIGN KEY (fixed_customer_id) REFERENCES fixed_customers(id) ON DELETE CASCADE
    ){$tblEnd}");

    // 25. Notifications
    $pdo->exec("CREATE TABLE IF NOT EXISTS notifications (
        id {$pk},
        tenant_id {$fkInt} NOT NULL,
        type VARCHAR(32) DEFAULT 'new_order',
        order_id {$fkInt} NULL,
        order_code VARCHAR(64) NULL,
        message TEXT NOT NULL,
        is_read {$bool} DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
    ){$tblEnd}");

    // 26. Commission Ledger
    $pdo->exec("CREATE TABLE IF NOT EXISTS commission_ledger (
        id {$pk},
        tenant_id {$fkInt} NOT NULL,
        order_id {$fkInt} NULL,
        order_code VARCHAR(64) DEFAULT '',
        order_subtotal {$dec} DEFAULT 0,
        commission_percent {$dec} DEFAULT 0,
        commission_amount {$dec} NOT NULL,
        vendor_payout {$dec} DEFAULT 0,
        type VARCHAR(24) NOT NULL,
        note TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
    ){$tblEnd}");

    // 27. Device Push Tokens (FCM / APNs for Customer, Rider & Vendor apps)
    $pdo->exec("CREATE TABLE IF NOT EXISTS device_tokens (
        id {$pk},
        actor_type VARCHAR(16) NOT NULL,
        actor_id {$fkInt} NOT NULL,
        tenant_id {$fkInt} NULL,
        platform VARCHAR(16) DEFAULT 'android',
        token VARCHAR(255) UNIQUE NOT NULL,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ){$tblEnd}");

    // 28. API Rate Limits
    $pdo->exec("CREATE TABLE IF NOT EXISTS rate_limits (
        id {$pk},
        bucket_key VARCHAR(128) UNIQUE NOT NULL,
        hits INT DEFAULT 1,
        window_start INT NOT NULL
    ){$tblEnd}");

    // Upgrade existing SQLite databases safely (v2 -> v3)
    if (!$mysql) {
        migrate_sqlite_v3($pdo);
    }

    // Ensure missing columns on existing installations (safe on both SQLite and MySQL)
    $tenantCols = [
        ['logo_url', "VARCHAR(255) DEFAULT ''"],
        ['banner_images', "TEXT"],
        ['order_prefix', "VARCHAR(16) DEFAULT 'AP'"],
        ['bill_prefix', "VARCHAR(16) DEFAULT 'AP'"],
        ['accept_cash', "{$bool} DEFAULT 1"],
        ['accept_online', "{$bool} DEFAULT 1"],
        ['mode_delivery_enabled', "{$bool} DEFAULT 1"],
        ['mode_pickup_enabled', "{$bool} DEFAULT 1"],
        ['mode_ecom_enabled', "{$bool} DEFAULT 1"],
        ['ecom_courier_charge', "{$dec} DEFAULT 60"],
        ['payment_gateway', "VARCHAR(32) DEFAULT 'none'"],
        ['razorpay_active', "{$bool} DEFAULT 0"],
        ['razorpay_key_id', "VARCHAR(128) DEFAULT ''"],
        ['razorpay_key_secret', "VARCHAR(128) DEFAULT ''"],
        ['shop_hours_enabled', "{$bool} DEFAULT 0"],
        ['shop_open_time', "VARCHAR(16) DEFAULT '07:30'"],
        ['shop_close_time', "VARCHAR(16) DEFAULT '19:30'"],
        ['live_tracking_enabled', "{$bool} DEFAULT 1"],
        ['whatsapp_api_token', "TEXT"],
        ['whatsapp_api_phone_id', "VARCHAR(64) DEFAULT ''"],
        ['agent_min_payout', "{$dec} DEFAULT 0"],
        ['agent_claim_min', "{$dec} DEFAULT 0"],
        ['license_key', "TEXT"],
        ['catalog_eyebrow', "VARCHAR(128) DEFAULT ''"],
        ['delivery_time_tag', "VARCHAR(64) DEFAULT '15-30 Mins'"],
        ['search_placeholders', "TEXT"],
        ['storefront_type', "VARCHAR(64) DEFAULT 'grocery'"],
        ['trust_badges', "TEXT"],
        ['store_category', "VARCHAR(64) DEFAULT 'General'"],
        ['lat', "{$dbl} DEFAULT 26.1445"],
        ['lng', "{$dbl} DEFAULT 91.7362"],
        ['service_radius_km', "{$dec} DEFAULT 10"],
        ['is_open', "{$bool} DEFAULT 1"],
        ['commission_percent', "{$dec} DEFAULT 10"],
        ['commission_balance', "{$dec} DEFAULT 0"],
        ['commission_limit', "{$dec} DEFAULT 5000"],
        ['auto_pause_on_limit', "{$bool} DEFAULT 1"],
        ['commission_paused', "{$bool} DEFAULT 0"],
    ];
    foreach ($tenantCols as [$col, $def]) {
        db_ensure_column($pdo, 'tenants', $col, $def);
    }

    $orderCols = [
        ['bill_number', 'VARCHAR(32) DEFAULT NULL'],
        ['courier_id', "{$fkInt} DEFAULT NULL"],
        ['tracking_number', 'VARCHAR(128) DEFAULT NULL'],
        ['lat', "{$dbl} DEFAULT NULL"],
        ['lng', "{$dbl} DEFAULT NULL"],
        ['pincode', 'VARCHAR(16) DEFAULT NULL'],
        ['delivered_at', 'DATETIME DEFAULT NULL'],
        ['coupon_code', 'VARCHAR(64) DEFAULT NULL'],
        ['delivery_area', "VARCHAR(128) DEFAULT ''"],
        ['delivery_otp', 'VARCHAR(8) DEFAULT NULL'],
        ['razorpay_order_id', 'VARCHAR(64) DEFAULT NULL'],
        ['razorpay_payment_id', 'VARCHAR(64) DEFAULT NULL'],
        ['razorpay_signature', 'VARCHAR(128) DEFAULT NULL'],
        ['stock_deducted', "{$bool} DEFAULT 0"],
        ['cancelled_at', 'DATETIME DEFAULT NULL'],
        ['cancel_reason', 'TEXT'],
        ['updated_at', 'DATETIME DEFAULT NULL'],
        ['commission_percent', "{$dec} DEFAULT 0"],
        ['commission_amount', "{$dec} DEFAULT 0"],
        ['vendor_payout', "{$dec} DEFAULT 0"],
        ['commission_status', "VARCHAR(24) DEFAULT 'pending'"],
    ];
    foreach ($orderCols as [$col, $def]) {
        db_ensure_column($pdo, 'orders', $col, $def);
    }

    db_ensure_column($pdo, 'products', 'image_urls', 'TEXT');
    db_ensure_column($pdo, 'home_sections', 'product_ids', 'TEXT');
    db_ensure_column($pdo, 'offers', 'valid_from', 'DATE DEFAULT NULL');
    db_ensure_column($pdo, 'coupons', 'valid_from', 'DATE DEFAULT NULL');
    db_ensure_column($pdo, 'coupons', 'valid_until', 'DATE DEFAULT NULL');
    db_ensure_column($pdo, 'agents', 'is_active', "{$bool} DEFAULT 1");
    db_ensure_column($pdo, 'agents', 'fleet_type', "VARCHAR(16) DEFAULT 'store'");
    db_ensure_column($pdo, 'agents', 'api_token', 'VARCHAR(128) DEFAULT NULL');
    db_ensure_column($pdo, 'agent_claims', 'created_at', 'DATETIME DEFAULT NULL');
    db_ensure_column($pdo, 'agent_claims', 'requested_at', 'DATETIME DEFAULT NULL');
    db_ensure_column($pdo, 'customers', 'email', 'VARCHAR(128) DEFAULT NULL');
    db_ensure_column($pdo, 'customers', 'password_hash', 'VARCHAR(255) DEFAULT NULL');
    db_ensure_column($pdo, 'customers', 'api_token', 'VARCHAR(128) DEFAULT NULL');
    db_ensure_column($pdo, 'customers', 'otp_code', 'VARCHAR(12) DEFAULT NULL');
    db_ensure_column($pdo, 'customers', 'otp_expires_at', 'DATETIME DEFAULT NULL');
    db_ensure_column($pdo, 'customers', 'is_active', "{$bool} DEFAULT 1");
    db_ensure_column($pdo, 'customers', 'updated_at', 'DATETIME DEFAULT NULL');
    db_ensure_column($pdo, 'fixed_customers', 'password_hash', 'VARCHAR(255) DEFAULT NULL');
    db_ensure_column($pdo, 'fixed_customers', 'requested_plan', 'VARCHAR(64) DEFAULT NULL');
    db_ensure_column($pdo, 'sessions', 'session_id', "VARCHAR(128) DEFAULT ''");
    db_ensure_column($pdo, 'sessions', 'session_token', "VARCHAR(128) DEFAULT ''");
    db_ensure_column($pdo, 'sessions', 'logged_in_at', 'DATETIME DEFAULT NULL');
    db_ensure_column($pdo, 'sessions', 'last_seen_at', 'DATETIME DEFAULT NULL');
    db_ensure_column($pdo, 'sessions', 'is_revoked', "{$bool} DEFAULT 0");

    // Required Indexes across core tables
    db_ensure_index($pdo, 'tenants', 'idx_tenants_active_geo', 'is_active, is_open, lat, lng');
    db_ensure_index($pdo, 'products', 'idx_products_tenant', 'tenant_id, is_available');
    db_ensure_index($pdo, 'categories', 'idx_categories_tenant', 'tenant_id');
    db_ensure_index($pdo, 'groups', 'idx_groups_tenant', 'tenant_id');
    db_ensure_index($pdo, 'orders', 'idx_orders_tenant_status', 'tenant_id, order_status');
    db_ensure_index($pdo, 'orders', 'idx_orders_code', 'order_code');
    db_ensure_index($pdo, 'orders', 'idx_orders_phone', 'customer_phone');
    db_ensure_index($pdo, 'orders', 'idx_orders_agent', 'assigned_agent_id');
    db_ensure_index($pdo, 'agents', 'idx_agents_tenant', 'tenant_id');
    db_ensure_index($pdo, 'agents', 'idx_agents_token', 'api_token');
    db_ensure_index($pdo, 'agents', 'idx_agents_fleet', 'fleet_type, is_active, is_available');
    db_ensure_index($pdo, 'customers', 'idx_customers_phone', 'phone', true);
    db_ensure_index($pdo, 'customers', 'idx_customers_token', 'api_token');
    db_ensure_index($pdo, 'customer_addresses', 'idx_cust_addr_customer', 'customer_id');
    db_ensure_index($pdo, 'commission_ledger', 'idx_comm_ledger_tenant', 'tenant_id, created_at');
    db_ensure_index($pdo, 'commission_ledger', 'idx_comm_ledger_order', 'order_id');
    db_ensure_index($pdo, 'device_tokens', 'idx_device_tokens_actor', 'actor_type, actor_id');
    db_ensure_index($pdo, 'notifications', 'idx_notif_tenant_read', 'tenant_id, is_read');
    db_ensure_index($pdo, 'sessions', 'idx_sessions_tenant', 'tenant_id');
    db_ensure_index($pdo, 'sessions', 'idx_sessions_user', 'user_id');
    db_ensure_index($pdo, 'sessions', 'idx_sessions_token', 'session_id');
}

/**
 * Safely migrates legacy SQLite v2 tables where agents.tenant_id was NOT NULL
 * or customers had UNIQUE(tenant_id, phone) instead of global UNIQUE(phone).
 */
function migrate_sqlite_v3(PDO $pdo): void {
    $pdo->exec('PRAGMA foreign_keys = OFF;');
    try {
        // Check if agents.tenant_id is NOT NULL
        $agentCols = $pdo->query('PRAGMA table_info("agents")')->fetchAll(PDO::FETCH_ASSOC);
        $agentsNeedsRebuild = false;
        foreach ($agentCols as $ac) {
            if ($ac['name'] === 'tenant_id' && (int)$ac['notnull'] === 1) {
                $agentsNeedsRebuild = true;
                break;
            }
        }
        if ($agentsNeedsRebuild) {
            $pdo->exec("CREATE TABLE agents_v3 (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                tenant_id INTEGER NULL,
                fleet_type VARCHAR(16) DEFAULT 'store',
                name VARCHAR(128) NOT NULL,
                phone VARCHAR(20) NOT NULL,
                username VARCHAR(64) NOT NULL,
                password_hash VARCHAR(255) NOT NULL,
                api_token VARCHAR(128) DEFAULT NULL,
                is_active INTEGER DEFAULT 1,
                is_available INTEGER DEFAULT 1,
                current_lat REAL DEFAULT 0,
                current_lng REAL DEFAULT 0,
                location_updated_at DATETIME NULL,
                commission_per_order REAL DEFAULT 25,
                total_earned REAL DEFAULT 0,
                paid_out REAL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
                UNIQUE(tenant_id, username)
            )");
            $pdo->exec("INSERT INTO agents_v3 (id, tenant_id, fleet_type, name, phone, username, password_hash, api_token, is_active, is_available, current_lat, current_lng, location_updated_at, commission_per_order, total_earned, paid_out, created_at)
                SELECT id, tenant_id, COALESCE(fleet_type, 'store'), name, phone, username, password_hash, api_token, COALESCE(is_active, 1), COALESCE(is_available, 1), COALESCE(current_lat, 0), COALESCE(current_lng, 0), location_updated_at, COALESCE(commission_per_order, 25), COALESCE(total_earned, 0), COALESCE(paid_out, 0), created_at FROM agents");
            $pdo->exec("DROP TABLE agents");
            $pdo->exec("ALTER TABLE agents_v3 RENAME TO agents");
        }

        // Check if customers.tenant_id is NOT NULL (legacy per-tenant constraint)
        $custCols = $pdo->query('PRAGMA table_info("customers")')->fetchAll(PDO::FETCH_ASSOC);
        $custNeedsRebuild = false;
        foreach ($custCols as $cc) {
            if ($cc['name'] === 'tenant_id' && (int)$cc['notnull'] === 1) {
                $custNeedsRebuild = true;
                break;
            }
        }
        if ($custNeedsRebuild) {
            $pdo->exec("CREATE TABLE customers_v3 (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                tenant_id INTEGER NULL,
                name VARCHAR(128) NOT NULL,
                phone VARCHAR(20) UNIQUE NOT NULL,
                email VARCHAR(128) DEFAULT NULL,
                whatsapp VARCHAR(20) DEFAULT '',
                address TEXT,
                apartment_block VARCHAR(64) DEFAULT '',
                balance_due REAL DEFAULT 0,
                is_fixed_subscriber INTEGER DEFAULT 0,
                password_hash VARCHAR(255) DEFAULT NULL,
                api_token VARCHAR(128) DEFAULT NULL,
                otp_code VARCHAR(12) DEFAULT NULL,
                otp_expires_at DATETIME NULL,
                is_active INTEGER DEFAULT 1,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE SET NULL
            )");
            // Deduplicate existing customers by phone cleanly in PHP
            $rows = $pdo->query("SELECT * FROM customers ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            $seen = [];
            $stmtIns = $pdo->prepare("INSERT INTO customers_v3 (id, tenant_id, name, phone, whatsapp, address, apartment_block, balance_due, is_fixed_subscriber, password_hash, api_token, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            foreach ($rows as $r) {
                $ph = preg_replace('/[^0-9]/', '', (string)$r['phone']);
                if (strlen($ph) > 10) {
                    $ph = substr($ph, -10);
                }
                if ($ph === '' || isset($seen[$ph])) {
                    continue;
                }
                $seen[$ph] = true;
                $stmtIns->execute([
                    $r['id'], $r['tenant_id'], $r['name'], $ph, $r['whatsapp'] ?? $ph,
                    $r['address'] ?? '', $r['apartment_block'] ?? '', $r['balance_due'] ?? 0,
                    $r['is_fixed_subscriber'] ?? 0, $r['password_hash'] ?? null, $r['api_token'] ?? null,
                    $r['created_at'] ?? date('Y-m-d H:i:s')
                ]);
            }
            $pdo->exec("DROP TABLE customers");
            $pdo->exec("ALTER TABLE customers_v3 RENAME TO customers");
        }
    } finally {
        $pdo->exec('PRAGMA foreign_keys = ON;');
    }
}
