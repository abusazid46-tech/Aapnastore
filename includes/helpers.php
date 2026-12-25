<?php
/**
 * Utility helpers: currency, GST calculations, UPI QR, WhatsApp deep links
 */

function format_money($amount, $symbol = '₹') {
    return $symbol . number_format((float)$amount, 2, '.', ',');
}

function generate_order_code($prefix = 'AP') {
    // AP + YYMMDD + 4 random uppercase hex characters (e.g. AP2610257B4A)
    return $prefix . date('ymd') . strtoupper(bin2hex(random_bytes(2)));
}

function haversine_km(float $lat1, float $lng1, float $lat2, float $lng2): float {
    $earthRadiusKm = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) * sin($dLat / 2)
       + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
       * sin($dLng / 2) * sin($dLng / 2);
    $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));
    return round($earthRadiusKm * $c, 2);
}

/**
 * Dispatches FCM push notifications to registered device_tokens (non-blocking).
 */
function send_push_notification(PDO $pdo, string $actorType, int $actorId, string $title, string $body, array $data = []): int {
    $fcmKey = defined('FCM_SERVER_KEY') ? FCM_SERVER_KEY : '';
    $stmt = $pdo->prepare("SELECT token FROM device_tokens WHERE actor_type = ? AND actor_id = ?");
    $stmt->execute([$actorType, $actorId]);
    $tokens = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if (empty($tokens) || $fcmKey === '' || !function_exists('curl_init')) {
        return 0;
    }
    $sent = 0;
    foreach ($tokens as $tok) {
        $payload = json_encode([
            'to' => $tok,
            'notification' => ['title' => $title, 'body' => $body, 'sound' => 'default'],
            'data' => $data,
            'priority' => 'high',
        ]);
        $ch = curl_init('https://fcm.googleapis.com/fcm/send');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: key=' . $fcmKey,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 3,
        ]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code >= 200 && $code < 300) {
            $sent++;
        }
    }
    return $sent;
}

function calculate_gst($subtotal, $rate = 5, $mode = 'inclusive') {
    if ($mode === 'off' || $mode === 'none' || $rate <= 0) {
        return ['cgst' => 0.0, 'sgst' => 0.0, 'total_gst' => 0.0, 'taxable' => round((float)$subtotal, 2)];
    }
    if ($mode === 'inclusive') {
        $taxable = $subtotal / (1 + ($rate / 100));
        $totalTax = $subtotal - $taxable;
        $halfTax = round($totalTax / 2, 2);
        return [
            'cgst' => $halfTax,
            'sgst' => $halfTax,
            'total_gst' => round($halfTax * 2, 2),
            'taxable' => round($taxable, 2)
        ];
    } else { // exclusive
        $totalTax = round($subtotal * ($rate / 100), 2);
        $halfTax = round($totalTax / 2, 2);
        return [
            'cgst' => $halfTax,
            'sgst' => $halfTax,
            'total_gst' => round($halfTax * 2, 2),
            'taxable' => round((float)$subtotal, 2)
        ];
    }
}

function generate_upi_link($vpa, $payeeName, $amount, $orderCode) {
    if (empty($vpa)) return '';
    $cleanVpa = trim($vpa);
    $encodedName = rawurlencode($payeeName);
    $cleanAmount = number_format((float)$amount, 2, '.', '');
    $note = rawurlencode("Order " . $orderCode);
    return "upi://pay?pa={$cleanVpa}&pn={$encodedName}&tr={$orderCode}&am={$cleanAmount}&cu=INR&tn={$note}";
}

function generate_whatsapp_link($phone, $message) {
    $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
    if (!str_starts_with($cleanPhone, '91') && strlen($cleanPhone) === 10) {
        $cleanPhone = '91' . $cleanPhone;
    }
    return "https://wa.me/{$cleanPhone}?text=" . rawurlencode($message);
}

/**
 * Automatically seeds 100% of store modules for newly provisioned stores:
 * Banners, Logo, Delivery Slots, Delivery Areas, Delivery Agents/Riders, 
 * Couriers, Category Groups with Images, Subcategories, Ready-to-Sell Catalog,
 * Home Curated Sections, Starter Offers, and Policy Footer Pages.
 */
function seed_tenant_store_full(PDO $pdo, int $tenantId, string $ownerPhone = '9854011223', string $storeName = 'Store') {
    // 1. Branding, Logo, and Promo Slider Banners (Beltola Daily Store Standard)
    try {
        $defaultBanners = json_encode([
            '/uploads/demo_banner_1.jpg',
            '/uploads/demo_banner_2.jpg',
            '/uploads/demo_banner_3.jpg',
            '/uploads/demo_banner_4.jpg'
        ]);
        $defaultLogo = '/uploads/demo_logo.jpg';
        $defaultTagline = 'Fresh groceries & daily essentials in 15–30 mins';
        $defaultHeading = 'Fresh Farm Produce & Assam Daily Essentials';
        $defaultSubtext = 'Direct from local Assam farms & mills to your doorstep in 15–30 minutes.';
        $defaultTimeTag = '15-30 Mins';

        $t = $pdo->query("SELECT logo_url, banner_images, tagline, banner_heading, banner_subtext, delivery_time_tag FROM tenants WHERE id = {$tenantId}")->fetch(PDO::FETCH_ASSOC);
        $updates = [];
        $params = [];
        if (empty($t['logo_url']) || $t['logo_url'] === '/uploads/logo_1793787263_d7de3631.webp') {
            $updates[] = "logo_url = ?";
            $params[] = $defaultLogo;
        }
        if (empty($t['banner_images']) || $t['banner_images'] === '[]' || str_contains($t['banner_images'] ?? '', 'banner_1793787263')) {
            $updates[] = "banner_images = ?";
            $params[] = $defaultBanners;
        }
        if (empty($t['tagline']) || $t['tagline'] === 'Everyday Groceries, Delivered Fast.') {
            $updates[] = "tagline = ?";
            $params[] = $defaultTagline;
        }
        if (empty($t['banner_heading']) || $t['banner_heading'] === 'Superfast Groceries & Essentials') {
            $updates[] = "banner_heading = ?";
            $params[] = $defaultHeading;
        }
        if (empty($t['banner_subtext']) || $t['banner_subtext'] === 'Order right from WhatsApp with direct payment.') {
            $updates[] = "banner_subtext = ?";
            $params[] = $defaultSubtext;
        }
        if (empty($t['delivery_time_tag'])) {
            $updates[] = "delivery_time_tag = ?";
            $params[] = $defaultTimeTag;
        }
        if (!empty($updates)) {
            $params[] = $tenantId;
            $pdo->prepare("UPDATE tenants SET " . implode(', ', $updates) . " WHERE id = ?")->execute($params);
        }
    } catch (Exception $e) {}

    // Check if we can clone directly from Beltola Daily Store (tenant 1)
    $sourceTenantId = 1;
    $hasSource = (int)$pdo->query("SELECT COUNT(*) FROM tenants WHERE id = {$sourceTenantId}")->fetchColumn();
    if ($hasSource > 0 && $sourceTenantId !== $tenantId) {
        clone_store_from_tenant($pdo, $sourceTenantId, $tenantId, $ownerPhone);
        return;
    }

    // Fallback: Hardcoded Beltola Catalog Stack (if tenant 1 is absent)
    seed_beltola_catalog_stack_raw($pdo, $tenantId, $ownerPhone);
}

/**
 * Deep clones complete store modules from source store (Beltola) to new store
 */
function clone_store_from_tenant(PDO $pdo, int $sourceTenantId, int $targetTenantId, string $ownerPhone = '9854011223') {
    // 1. Delivery Slots
    try {
        $slotCount = (int)$pdo->query("SELECT COUNT(*) FROM delivery_slots WHERE tenant_id = {$targetTenantId}")->fetchColumn();
        if ($slotCount === 0) {
            $slots = $pdo->query("SELECT label, start_time, end_time, is_active FROM delivery_slots WHERE tenant_id = {$sourceTenantId}")->fetchAll(PDO::FETCH_ASSOC);
            $stmt = $pdo->prepare("INSERT INTO delivery_slots (tenant_id, label, start_time, end_time, is_active) VALUES (?, ?, ?, ?, ?)");
            foreach ($slots as $s) {
                $stmt->execute([$targetTenantId, $s['label'], $s['start_time'], $s['end_time'], $s['is_active']]);
            }
        }
    } catch (Exception $e) {}

    // 2. Delivery Areas
    try {
        $areaCount = (int)$pdo->query("SELECT COUNT(*) FROM delivery_areas WHERE tenant_id = {$targetTenantId}")->fetchColumn();
        if ($areaCount === 0) {
            $areas = $pdo->query("SELECT name, delivery_charge, charge_type, is_active FROM delivery_areas WHERE tenant_id = {$sourceTenantId}")->fetchAll(PDO::FETCH_ASSOC);
            $stmt = $pdo->prepare("INSERT INTO delivery_areas (tenant_id, name, delivery_charge, charge_type, is_active) VALUES (?, ?, ?, ?, ?)");
            foreach ($areas as $a) {
                $stmt->execute([$targetTenantId, $a['name'], $a['delivery_charge'], $a['charge_type'] ?? 'fixed', $a['is_active'] ?? 1]);
            }
        }
    } catch (Exception $e) {}

    // 3. Footer Links / Policies
    try {
        $pageCount = (int)$pdo->query("SELECT COUNT(*) FROM footer_links WHERE tenant_id = {$targetTenantId}")->fetchColumn();
        if ($pageCount === 0) {
            $pages = $pdo->query("SELECT title, slug, content, active, sort_order FROM footer_links WHERE tenant_id = {$sourceTenantId}")->fetchAll(PDO::FETCH_ASSOC);
            $stmt = $pdo->prepare("INSERT INTO footer_links (tenant_id, title, slug, content, active, sort_order) VALUES (?, ?, ?, ?, ?, ?)");
            foreach ($pages as $p) {
                $stmt->execute([$targetTenantId, $p['title'], $p['slug'], $p['content'], $p['active'], $p['sort_order']]);
            }
        }
    } catch (Exception $e) {}

    // 4. Riders & Couriers
    try {
        $riderCount = (int)$pdo->query("SELECT COUNT(*) FROM agents WHERE tenant_id = {$targetTenantId}")->fetchColumn();
        if ($riderCount === 0) {
            $riderHash = password_hash('123456', PASSWORD_DEFAULT);
            $cleanPhone = preg_replace('/[^0-9]/', '', $ownerPhone) ?: '9854011223';
            $pdo->prepare("INSERT INTO agents (tenant_id, name, phone, username, password_hash, is_available, commission_per_order) VALUES
                (?, 'Delivery Rider 1 (rider1)', ?, 'rider1', ?, 1, 30),
                (?, 'Delivery Rider 2 (rider2)', ?, 'rider2', ?, 1, 30)")
                ->execute([$targetTenantId, $cleanPhone, $riderHash, $targetTenantId, $cleanPhone, $riderHash]);
        }
    } catch (Exception $e) {}

    try {
        $courierCount = (int)$pdo->query("SELECT COUNT(*) FROM couriers WHERE tenant_id = {$targetTenantId}")->fetchColumn();
        if ($courierCount === 0) {
            $pdo->prepare("INSERT INTO couriers (tenant_id, name, phone, tracking_url_template, is_active) VALUES
                (?, 'BlueDart Express', '18602331234', 'https://www.bluedart.com/tracking?awb={tracking_number}', 1),
                (?, 'DTDC Courier', '08033004444', 'https://www.dtdc.in/tracking?awb={tracking_number}', 1),
                (?, 'Delhivery Surface', '01246719500', 'https://www.delhivery.com/track/package/{tracking_number}', 1)")
                ->execute([$targetTenantId, $targetTenantId, $targetTenantId]);
        }
    } catch (Exception $e) {}

    // 5. Offers
    try {
        $offerCount = (int)$pdo->query("SELECT COUNT(*) FROM offers WHERE tenant_id = {$targetTenantId}")->fetchColumn();
        if ($offerCount === 0) {
            $offers = $pdo->query("SELECT code, title, type, discount_type, discount_value, min_order_amount, valid_until, is_active FROM offers WHERE tenant_id = {$sourceTenantId}")->fetchAll(PDO::FETCH_ASSOC);
            if (!empty($offers)) {
                $stmt = $pdo->prepare("INSERT INTO offers (tenant_id, code, title, type, discount_type, discount_value, min_order_amount, valid_until, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                foreach ($offers as $o) {
                    $stmt->execute([$targetTenantId, $o['code'], $o['title'], $o['type'], $o['discount_type'], $o['discount_value'], $o['min_order_amount'], $o['valid_until'] ?? '2028-12-31', $o['is_active']]);
                }
            } else {
                $pdo->prepare("INSERT INTO offers (tenant_id, code, title, type, discount_type, discount_value, min_order_amount, valid_until, is_active) VALUES
                    (?, 'FIRST100', 'Spend ₹1,000 get ₹100 Off', 'coupon', 'flat', 100, 1000, '2028-12-31', 1),
                    (?, 'WELCOME50', 'Flat ₹50 OFF on orders over ₹299', 'coupon', 'flat', 50, 299, '2028-12-31', 1)")
                    ->execute([$targetTenantId, $targetTenantId]);
            }
        }
    } catch (Exception $e) {}

    // 6. Deep Clone Catalog: Groups -> Categories -> Products -> Home Sections
    $prodCount = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE tenant_id = {$targetTenantId}")->fetchColumn();
    if ($prodCount === 0) {
        $groupMap = []; // old_id => new_id
        $groups = $pdo->query("SELECT * FROM `groups` WHERE tenant_id = {$sourceTenantId} ORDER BY sort_order ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
        $stmtG = $pdo->prepare("INSERT INTO `groups` (tenant_id, name, image_url, sort_order) VALUES (?, ?, ?, ?)");
        foreach ($groups as $g) {
            $stmtG->execute([$targetTenantId, $g['name'], $g['image_url'], $g['sort_order']]);
            $groupMap[$g['id']] = (int)$pdo->lastInsertId();
        }

        $catMap = []; // old_id => new_id
        $categories = $pdo->query("SELECT * FROM categories WHERE tenant_id = {$sourceTenantId} ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        $stmtC = $pdo->prepare("INSERT INTO categories (tenant_id, group_id, name, gst_rate, image_url) VALUES (?, ?, ?, ?, ?)");
        foreach ($categories as $c) {
            $newGid = $groupMap[$c['group_id']] ?? null;
            $stmtC->execute([$targetTenantId, $newGid, $c['name'], $c['gst_rate'], $c['image_url'] ?? null]);
            $catMap[$c['id']] = (int)$pdo->lastInsertId();
        }

        $prodMap = []; // old_id => new_id
        $products = $pdo->query("SELECT * FROM products WHERE tenant_id = {$sourceTenantId} ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        $stmtP = $pdo->prepare("INSERT INTO products (tenant_id, category_id, name, description, price, mrp, unit, image_url, is_available, track_inventory, stock_qty) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($products as $pr) {
            $newCid = $catMap[$pr['category_id']] ?? null;
            $stmtP->execute([
                $targetTenantId, $newCid, $pr['name'], $pr['description'],
                $pr['price'], $pr['mrp'], $pr['unit'], $pr['image_url'],
                $pr['is_available'] ?? 1, $pr['track_inventory'] ?? 1, $pr['stock_qty'] ?? 50
            ]);
            $prodMap[$pr['id']] = (int)$pdo->lastInsertId();
        }

        // Home Sections mapping
        $sections = $pdo->query("SELECT * FROM home_sections WHERE tenant_id = {$sourceTenantId} ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        $stmtS = $pdo->prepare("INSERT INTO home_sections (tenant_id, title, icon, is_active, product_ids) VALUES (?, ?, ?, ?, ?)");
        foreach ($sections as $sec) {
            $oldIds = array_filter(explode(',', $sec['product_ids'] ?? ''));
            $newIds = [];
            foreach ($oldIds as $oid) {
                if (isset($prodMap[trim($oid)])) {
                    $newIds[] = $prodMap[trim($oid)];
                }
            }
            $stmtS->execute([$targetTenantId, $sec['title'], $sec['icon'], $sec['is_active'], implode(',', $newIds)]);
        }
    }
}

/**
 * Hardcoded Beltola Catalog Stack (fallback)
 */
function seed_beltola_catalog_stack_raw(PDO $pdo, int $tenantId, string $ownerPhone = '9854011223') {
    // Delivery Slots
    try {
        $pdo->prepare("INSERT INTO delivery_slots (tenant_id, label, start_time, end_time, is_active) VALUES
            (?, 'Morning (Purabi Milk & Veggies)', '07:00:00', '10:00:00', 1),
            (?, 'Afternoon Slot', '12:00:00', '15:00:00', 1),
            (?, 'Evening (Dinner Essentials)', '17:00:00', '20:30:00', 1)")
            ->execute([$tenantId, $tenantId, $tenantId]);
    } catch (Exception $e) {}

    // Delivery Areas
    try {
        $pdo->prepare("INSERT INTO delivery_areas (tenant_id, name, delivery_charge, charge_type, is_active) VALUES
            (?, 'Beltola & Basistha Chariali', 20, 'fixed', 1),
            (?, 'Six Mile, VIP Road & Khanapara', 25, 'fixed', 1),
            (?, 'GS Road, Christian Basti & Dispur', 35, 'fixed', 1),
            (?, 'Zoo Road, Chandmari & Uzan Bazar', 40, 'fixed', 1),
            (?, 'Jalukbari, Maligaon & Panbazar', 50, 'fixed', 1),
            (?, 'Kahilipara, Guwahati', 35, 'fixed', 1)")
            ->execute([$tenantId, $tenantId, $tenantId, $tenantId, $tenantId, $tenantId]);
    } catch (Exception $e) {}

    // Groups
    $pdo->prepare("INSERT INTO `groups` (tenant_id, name, image_url, sort_order) VALUES
        (?, 'Staples & Local Assam Rice', '/uploads/demo_cat_rice.jpg', 1),
        (?, 'Daily Dairy & Water', '/uploads/demo_cat_dairy.jpg', 2),
        (?, 'Assam Specialty & Organic', '/uploads/demo_cat_tea.jpg', 3),
        (?, 'Spices & Masala (Assam Ginger & Bhut Jolokia)', '/uploads/demo_cat_oil.jpg', 4)")
        ->execute([$tenantId, $tenantId, $tenantId, $tenantId]);

    // Categories
    $gRice = $pdo->query("SELECT id FROM `groups` WHERE tenant_id = {$tenantId} AND sort_order = 1")->fetchColumn();
    $gDairy = $pdo->query("SELECT id FROM `groups` WHERE tenant_id = {$tenantId} AND sort_order = 2")->fetchColumn();
    $gSpecial = $pdo->query("SELECT id FROM `groups` WHERE tenant_id = {$tenantId} AND sort_order = 3")->fetchColumn();

    $pdo->prepare("INSERT INTO categories (tenant_id, group_id, name, gst_rate, image_url) VALUES
        (?, ?, 'Rice & Grains', 5.0, '/uploads/demo_cat_rice.jpg'),
        (?, ?, 'Spices & Cold-pressed Oils', 5.0, '/uploads/demo_cat_oil.jpg'),
        (?, ?, 'Purabi Milk & Dairy', 5.0, '/uploads/demo_cat_dairy.jpg'),
        (?, ?, '20L Drinking Water', 5.0, '/uploads/demo_prod_water.jpg'),
        (?, ?, 'Assam CTC Tea', 5.0, '/uploads/demo_cat_tea.jpg'),
        (?, ?, 'Pickles & Local Chillies', 5.0, '/uploads/demo_cat_pickle.jpg'),
        (?, ?, 'Farm Fresh Duck Eggs', 5.0, '/uploads/demo_cat_eggs.jpg')")
        ->execute([
            $tenantId, $gRice,
            $tenantId, $gRice,
            $tenantId, $gDairy,
            $tenantId, $gDairy,
            $tenantId, $gSpecial,
            $tenantId, $gSpecial,
            $tenantId, $gSpecial
        ]);

    $cRice = $pdo->query("SELECT id FROM categories WHERE tenant_id = {$tenantId} AND name = 'Rice & Grains'")->fetchColumn();
    $cOil = $pdo->query("SELECT id FROM categories WHERE tenant_id = {$tenantId} AND name = 'Spices & Cold-pressed Oils'")->fetchColumn();
    $cMilk = $pdo->query("SELECT id FROM categories WHERE tenant_id = {$tenantId} AND name = 'Purabi Milk & Dairy'")->fetchColumn();
    $cWater = $pdo->query("SELECT id FROM categories WHERE tenant_id = {$tenantId} AND name = '20L Drinking Water'")->fetchColumn();
    $cTea = $pdo->query("SELECT id FROM categories WHERE tenant_id = {$tenantId} AND name = 'Assam CTC Tea'")->fetchColumn();
    $cPickle = $pdo->query("SELECT id FROM categories WHERE tenant_id = {$tenantId} AND name = 'Pickles & Local Chillies'")->fetchColumn();
    $cEggs = $pdo->query("SELECT id FROM categories WHERE tenant_id = {$tenantId} AND name = 'Farm Fresh Duck Eggs'")->fetchColumn();

    // 9 Products
    $products = [
        [$cRice, 'Aromatic Bhogali Joha Rice (1 kg)', 'Traditional aromatic short-grain indigenous Joha rice from Assam.', 140, 160, 'kg', '/uploads/demo_cat_rice.jpg'],
        [$cRice, 'Assam Aijong Premium Rice (5 kg)', 'Fluffy non-sticky everyday dining rice.', 310, 350, 'pack', '/uploads/demo_cat_rice.jpg'],
        [$cOil, 'Pure Kacchi Ghani Mustard Oil (1 Litre)', 'Traditional sharp pungency cold-pressed mustard oil.', 155, 175, 'litre', '/uploads/demo_cat_oil.jpg'],
        [$cMilk, 'Purabi Full Cream Fresh Milk (500 ml)', 'Fresh daily pasteurized full-cream milk pouch from WAMUL Purabi Dairy.', 33, 33, 'pack', '/uploads/demo_cat_dairy.jpg'],
        [$cMilk, 'Purabi Fresh Paneer (200 gm)', 'Soft, pure cow milk paneer made daily in Guwahati.', 95, 105, 'pack', '/uploads/demo_cat_dairy.jpg'],
        [$cWater, '20 Litre Packaged Drinking Water Jar', 'Reverse osmosis sterilized 20L bubble top jar with handle.', 60, 70, 'pack', '/uploads/demo_prod_water.jpg'],
        [$cTea, 'Upper Assam Golden BOP CTC Tea (500 gm)', 'Rich malty brisk liquor with golden infusion from Dibrugarh tea estates.', 280, 320, 'pack', '/uploads/demo_cat_tea.jpg'],
        [$cPickle, 'King Chilli (Bhut Jolokia) Bamboo Pickle (200g)', 'Smoky fiery spicy Naga chilli pickle made with local bamboo shoot.', 175, 199, 'pack', '/uploads/demo_cat_pickle.jpg'],
        [$cEggs, 'Assam Village Duck Eggs (Pack of 6)', 'Rich orange yolk local free-range duck eggs.', 70, 90, 'pack', '/uploads/demo_cat_eggs.jpg']
    ];

    $stmtP = $pdo->prepare("INSERT INTO products (tenant_id, category_id, name, description, price, mrp, unit, image_url, is_available, track_inventory, stock_qty) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, 1, 50)");
    $pIds = [];
    foreach ($products as $pr) {
        $stmtP->execute([$tenantId, $pr[0], $pr[1], $pr[2], $pr[3], $pr[4], $pr[5], $pr[6]]);
        $pIds[] = (int)$pdo->lastInsertId();
    }

    // Home sections
    if (count($pIds) >= 9) {
        $pdo->prepare("INSERT INTO home_sections (tenant_id, title, icon, is_active, product_ids) VALUES
            (?, 'Featured', '⭐', 1, ?),
            (?, 'Deal of the Day', '⚡', 1, ?),
            (?, 'Assam Agro Specials (Joha & Tea)', '🌾', 0, ?),
            (?, 'New Arrivals', '🆕', 0, ?)")
            ->execute([
                $tenantId, implode(',', [$pIds[1], $pIds[3], $pIds[6], $pIds[8]]),
                $tenantId, implode(',', [$pIds[2], $pIds[5]]),
                $tenantId, implode(',', [$pIds[0], $pIds[6]]),
                $tenantId, (string)$pIds[0]
            ]);
    }

    // Offers
    $pdo->prepare("INSERT INTO offers (tenant_id, code, title, type, discount_type, discount_value, min_order_amount, valid_until, is_active) VALUES
        (?, 'FIRST100', 'Spend ₹1,000 get ₹100 Off', 'coupon', 'flat', 100, 1000, '2028-12-31', 1),
        (?, 'WELCOME50', 'Flat ₹50 OFF on orders over ₹299', 'coupon', 'flat', 50, 299, '2028-12-31', 1)")
        ->execute([$tenantId, $tenantId]);
}

/**
 * Industry-Specific Storefront Presets & Dynamic Trust Badges
 */
function get_storefront_types() {
    return [
        'mobile_repair' => [
            'label' => 'Mobile Shop, Smartphone Repair & Accessories',
            'badges' => [
                [
                    'icon' => '🔧',
                    'title' => '100% Genuine Parts & Warranty',
                    'desc' => 'Certified high-grade displays, original batteries & authentic IC components with warranty.'
                ],
                [
                    'icon' => '⚡',
                    'title' => 'Express Doorstep Repair & Dispatch',
                    'desc' => 'Instant screen replacement, on-spot battery fixes & rapid delivery in {delivery_time}.'
                ],
                [
                    'icon' => '🛡️',
                    'title' => 'Direct Shop Rates & No Hidden Fees',
                    'desc' => 'Transparent repair rates with free diagnosis & 0% markup. Pay after testing via UPI or Cash.'
                ]
            ]
        ],
        'food_delivery' => [
            'label' => 'Food Delivery, Cloud Kitchen & Restaurant',
            'badges' => [
                [
                    'icon' => '🍲',
                    'title' => 'Freshly Cooked & Hygienic',
                    'desc' => 'Prepared fresh on-order adhering to strict kitchen hygiene & food safety standards.'
                ],
                [
                    'icon' => '⚡',
                    'title' => 'Piping Hot Fast Delivery',
                    'desc' => 'Delivered hot directly from the kitchen to your table in {delivery_time}.'
                ],
                [
                    'icon' => '🛡️',
                    'title' => 'Exact Dine-in / Menu Rates',
                    'desc' => 'Original menu pricing with 0% extra aggregator commissions or inflated charges.'
                ]
            ]
        ],
        'grocery' => [
            'label' => 'Groceries, Supermarket & Farm Fresh',
            'badges' => [
                [
                    'icon' => '🌿',
                    'title' => '100% Fresh & Authentic',
                    'desc' => 'Direct sourcing from verified local Assam farms & genuine brand suppliers.'
                ],
                [
                    'icon' => '⚡',
                    'title' => 'Express Local Delivery',
                    'desc' => 'Dispatched rapidly from your neighborhood store to your door in {delivery_time}.'
                ],
                [
                    'icon' => '🛡️',
                    'title' => '0% Platform Markups',
                    'desc' => 'Direct shop rates with zero hidden fees. Pay via UPI QR, card, or Cash on Delivery.'
                ]
            ]
        ],
        'pharmacy' => [
            'label' => 'Pharmacy, Medical & Healthcare',
            'badges' => [
                [
                    'icon' => '💊',
                    'title' => '100% Genuine Medicines',
                    'desc' => 'Dispensed directly by licensed registered local pharmacists & certified distributors.'
                ],
                [
                    'icon' => '⚡',
                    'title' => 'Express Medical Dispatch',
                    'desc' => 'Priority emergency doorstep delivery from your neighborhood chemist in {delivery_time}.'
                ],
                [
                    'icon' => '🛡️',
                    'title' => 'Zero Prescription Markups',
                    'desc' => 'Direct counter MRP and pharmacy discount rates with authentic GST tax invoice.'
                ]
            ]
        ],
        'bakery' => [
            'label' => 'Bakery, Cakes & Confectionery',
            'badges' => [
                [
                    'icon' => '🎂',
                    'title' => 'Baked Fresh Daily',
                    'desc' => 'Freshly prepared on-order with 100% pure ingredients and zero artificial preservatives.'
                ],
                [
                    'icon' => '⚡',
                    'title' => 'Same-Day Hand Delivery',
                    'desc' => 'Carefully hand-delivered from local ovens to your celebration in {delivery_time}.'
                ],
                [
                    'icon' => '🛡️',
                    'title' => 'Honest Counter Prices',
                    'desc' => 'Direct bakery counter rates with zero hidden charges or aggregator markups.'
                ]
            ]
        ],
        'restaurant' => [
            'label' => 'Restaurant, Cafe & Cloud Kitchen',
            'badges' => [
                [
                    'icon' => '🍲',
                    'title' => 'Freshly Cooked & Hygienic',
                    'desc' => 'Prepared fresh on-order adhering to strict kitchen hygiene & food safety standards.'
                ],
                [
                    'icon' => '⚡',
                    'title' => 'Piping Hot Fast Delivery',
                    'desc' => 'Delivered hot directly from the kitchen to your table in {delivery_time}.'
                ],
                [
                    'icon' => '🛡️',
                    'title' => 'Exact Dine-in / Menu Rates',
                    'desc' => 'Original menu pricing with 0% extra aggregator commissions or inflated charges.'
                ]
            ]
        ],
        'fashion' => [
            'label' => 'Fashion, Handloom & Apparel',
            'badges' => [
                [
                    'icon' => '🧵',
                    'title' => 'Authentic Quality & Fabrics',
                    'desc' => 'Genuine verified craftsmanship, traditional handloom weaves & brand apparel.'
                ],
                [
                    'icon' => '⚡',
                    'title' => 'Fast Doorstep Handover',
                    'desc' => 'Rapid neighborhood store delivery in {delivery_time} or scheduled courier pickup.'
                ],
                [
                    'icon' => '🛡️',
                    'title' => 'Direct Boutique Pricing',
                    'desc' => 'Original store tag prices with seamless, hassle-free doorstep exchange support.'
                ]
            ]
        ],
        'electronics' => [
            'label' => 'Electronics, Mobile & IT Gadgets',
            'badges' => [
                [
                    'icon' => '🔌',
                    'title' => '100% Original with Warranty',
                    'desc' => 'Brand sealed products with official manufacturer guarantee & authentic GST bill.'
                ],
                [
                    'icon' => '⚡',
                    'title' => 'Fast & Secure Dispatch',
                    'desc' => 'Dispatched safely from your verified local tech shop in {delivery_time}.'
                ],
                [
                    'icon' => '🛡️',
                    'title' => 'Guaranteed Store Rates',
                    'desc' => 'Transparent offline store pricing with zero online intermediary markups.'
                ]
            ]
        ],
        'meat' => [
            'label' => 'Meat, Fish & Poultry',
            'badges' => [
                [
                    'icon' => '🥩',
                    'title' => '100% Fresh & Clean Cut',
                    'desc' => 'Fresh local catch & farm poultry, cleaned and vacuum-packed under cold hygienic conditions.'
                ],
                [
                    'icon' => '⚡',
                    'title' => 'Insulated Fast Delivery',
                    'desc' => 'Dispatched fresh in temperature-controlled bags to your door in {delivery_time}.'
                ],
                [
                    'icon' => '🛡️',
                    'title' => 'Daily Market Rates',
                    'desc' => 'Exact morning bazaar weighing & pricing with zero hidden handling fees.'
                ]
            ]
        ],
        'organic' => [
            'label' => 'Organic, Ayurvedic & Wellness',
            'badges' => [
                [
                    'icon' => '🌱',
                    'title' => '100% Pure & Certified Organic',
                    'desc' => 'Naturally cultivated herbal, wellness & chemical-free traditional indigenous items.'
                ],
                [
                    'icon' => '⚡',
                    'title' => 'Express Local Dispatch',
                    'desc' => 'Dispatched rapidly from your wellness neighborhood center in {delivery_time}.'
                ],
                [
                    'icon' => '🛡️',
                    'title' => 'Direct Farm / Mill Pricing',
                    'desc' => 'Honest producer rates without intermediary markups or adulteration.'
                ]
            ]
        ],
        'general' => [
            'label' => 'General Retail & Variety Store',
            'badges' => [
                [
                    'icon' => '✨',
                    'title' => '100% Authentic Quality',
                    'desc' => 'Carefully selected genuine products sourced directly from trusted distributors.'
                ],
                [
                    'icon' => '⚡',
                    'title' => 'Express Local Delivery',
                    'desc' => 'Dispatched rapidly from your neighborhood store to your door in {delivery_time}.'
                ],
                [
                    'icon' => '🛡️',
                    'title' => '0% Platform Markups',
                    'desc' => 'Direct counter rates with transparent pricing and zero hidden fees.'
                ]
            ]
        ]
    ];
}

/**
 * Resolves the 3 active trust badges for a tenant.
 */
function get_tenant_trust_badges($tenant) {
    $deliveryTime = !empty($tenant['delivery_time_tag']) ? $tenant['delivery_time_tag'] : '15–30 mins';

    // 1. Check if store owner defined custom trust badges JSON
    if (!empty($tenant['trust_badges'])) {
        $custom = json_decode($tenant['trust_badges'], true);
        if (is_array($custom) && count($custom) === 3) {
            $badges = [];
            foreach ($custom as $b) {
                $badges[] = [
                    'icon' => !empty($b['icon']) ? $b['icon'] : '✨',
                    'title' => !empty($b['title']) ? $b['title'] : 'Quality Assured',
                    'desc' => str_replace('{delivery_time}', $deliveryTime, !empty($b['desc']) ? $b['desc'] : '')
                ];
            }
            return $badges;
        }
    }

    // 2. Fallback to Storefront Type Preset
    $types = get_storefront_types();
    $sType = !empty($tenant['storefront_type']) ? $tenant['storefront_type'] : 'grocery';
    if (!isset($types[$sType])) {
        $sType = 'grocery';
    }

    $presetBadges = $types[$sType]['badges'];
    $resolved = [];
    foreach ($presetBadges as $pb) {
        $resolved[] = [
            'icon' => $pb['icon'],
            'title' => $pb['title'],
            'desc' => str_replace('{delivery_time}', $deliveryTime, $pb['desc'])
        ];
    }
    return $resolved;
}

/**
 * Renders the Trust & Quality Badges section HTML.
 */
function render_trust_badges($tenant) {
    $badges = get_tenant_trust_badges($tenant);
    ob_start();
    ?>
    <section class="trust-badges-wrap wrap">
      <div class="trust-badges-grid">
        <?php foreach ($badges as $badge): ?>
          <div class="trust-badge-card">
            <div class="trust-badge-icon"><?= htmlspecialchars($badge['icon'] ?? '✨') ?></div>
            <div class="trust-badge-content">
              <h4><?= htmlspecialchars($badge['title'] ?? '') ?></h4>
              <p><?= htmlspecialchars($badge['desc'] ?? '') ?></p>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
    <?php
    return ob_get_clean();
}

/**
 * Renders the Canonical Cart Drawer template across all storefront pages.
 */
function render_cart_drawer($tenant, $deliveryAreasList = []) {
    ob_start();
    ?>
    <!-- Cart Drawer -->
    <div class="overlay" id="overlay"></div>
    <aside class="drawer" id="drawer">
      <div class="drawer-head">
        <h3>Your Cart</h3>
        <button class="close-btn" id="closeCartBtn">✕</button>
      </div>
      <div class="drawer-body">
        <div class="order-type-toggle" id="orderTypeToggle">
          <button type="button" id="btnDelivery" class="order-type-btn active" data-type="delivery">🛵 Delivery</button>
          <button type="button" id="btnPickup" class="order-type-btn" data-type="pickup">🥡 Pickup</button>
          <button type="button" id="btnEcom" class="order-type-btn" data-type="ecom">📦 Ship</button>
        </div>

        <div id="cartLines"></div>
        <div class="empty-cart" id="emptyCart">Your cart is empty. Add a few items from the shop to get started.</div>

        <div id="detailsForm" style="display:none;">
          <div class="field-group">
            <label>Your name</label>
            <input type="text" id="custName" placeholder="e.g. Rahul Sharma">
          </div>
          <div class="field-group">
            <label>Phone number</label>
            <div class="phone-input">
              <span class="phone-prefix">+91</span>
              <input type="tel" id="custPhone" inputmode="numeric" maxlength="10" placeholder="98765 43210" oninput="this.value=this.value.replace(/\D/g,'').slice(0,10)">
            </div>
          </div>

          <div id="deliveryFields">
            <div class="field-group" style="margin-top:0;">
              <label>Delivery area <?= !empty($tenant['city']) ? 'in ' . htmlspecialchars($tenant['city']) : '' ?></label>
              <select id="deliveryArea" required>
                <option value="">— select your area —</option>
                <?php
                $currSym = $tenant['currency_symbol'] ?: '₹';
                $defDelFee = (float)($tenant['default_delivery_fee'] ?? 0);
                foreach ($deliveryAreasList as $da):
                  $daType = !empty($da['charge_type']) ? $da['charge_type'] : (!empty($da['chargeType']) ? $da['chargeType'] : 'fixed');
                  $daCharge = (float)($da['delivery_charge'] ?? $da['charge'] ?? 0);
                  if ($daType === 'standard') {
                      $daLabel = $defDelFee > 0 ? 'Standard — ' . $currSym . number_format($defDelFee, 0) : 'Standard';
                  } else {
                      $daLabel = $daCharge > 0 ? $currSym . number_format($daCharge, 0) : 'Free';
                  }
                ?>
                  <option value="<?= htmlspecialchars($da['name']) ?>" data-charge="<?= $daCharge ?>" data-charge-type="<?= htmlspecialchars($daType) ?>">
                    <?= htmlspecialchars($da['name']) ?> (<?= htmlspecialchars($daLabel) ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field-group">
              <label>Delivery address</label>
              <textarea id="custAddress" rows="2" placeholder="Flat / House No., Apartment / Building, Street, Landmark"></textarea>
              <button type="button" class="loc-btn" id="locBtn">📍 Share current location for maps directions</button>
              <div class="loc-status" id="locStatus"></div>
            </div>
          </div>

          <div id="pickupFields" style="display:none;">
            <div class="field-group">
              <label>Preferred pickup time</label>
              <select id="pickupTime">
                <option value="">As soon as possible</option>
                <option>10:00 AM</option><option>12:30 PM</option><option>4:00 PM</option><option>7:30 PM</option>
              </select>
            </div>
          </div>

          <div id="ecomFields" style="display:none;">
            <div class="field-group" style="margin-top:0;">
              <label>Shipping address (with PIN Code)</label>
              <textarea id="ecomAddress" rows="3" placeholder="Full postal address with PIN Code and state"></textarea>
            </div>
          </div>

          <div class="field-group">
            <label>Order note (optional)</label>
            <textarea id="custNote" rows="2" placeholder="Special delivery instructions, landmark, etc."></textarea>
          </div>

          <div class="field-group coupon-field-group">
            <label>Have a coupon or offer code?</label>
            <div class="coupon-input-wrap">
              <input type="text" id="couponInput" placeholder="e.g. FIRST100" style="text-transform:uppercase;">
              <button type="button" id="applyCouponBtn" class="btn btn-ghost btn-sm">Apply</button>
            </div>
            <div id="couponMsg" class="coupon-msg"></div>
          </div>

          <div class="totals" id="totalsBlock" style="display:none;">
            <div class="totals-row"><span>Subtotal</span><span class="val" id="tSubtotal">₹0</span></div>
            <div class="totals-row" id="tDiscountRow" style="display:none;"><span id="tDiscountLabel">Discount</span><span class="val disc" id="tDiscount">-₹0</span></div>
            <div class="totals-row" id="tGstRow" style="display:none;"><span>GST</span><span class="val" id="tGst">₹0</span></div>
            <div class="totals-row" id="tDeliveryRow"><span>Delivery fee</span><span class="val" id="tDelivery">₹0</span></div>
            <div class="totals-row grand"><span>Total to pay</span><span class="val" id="tGrand">₹0</span></div>
          </div>

          <div class="form-error" id="formError"></div>
        </div>
      </div>

      <div class="drawer-foot" id="drawerFoot" style="display:none;">
        <button class="wa-order-btn checkout-btn" id="sendWaBtn">
          <span>Proceed to Order</span>
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>
        </button>
      </div>
    </aside>
    <?php
    return ob_get_clean();
}

/**
 * Renders the Canonical Floating Quick-Cart Bar template across all storefront pages.
 */
function render_sticky_cart_bar() {
    ob_start();
    ?>
    <!-- Modern Floating Quick-Cart Bar (Phase B) -->
    <div class="sticky-bar" id="stickyBar">
      <div class="sb-progress-wrap" id="sbProgressWrap" style="display:none;">
        <div class="sb-progress-bar" id="sbProgressBar"></div>
        <span class="sb-progress-text" id="sbProgressText">🚚 Free Delivery Progress</span>
      </div>
      <div class="sb-main-bar" id="stickyOpenBtn">
        <div class="sb-left">
          <div class="sb-badge"><span id="sbCount">0</span> ITEMS</div>
          <div class="sb-price-block">
            <strong class="mono" id="sbTotal">₹0</strong>
            <span class="sb-sub-label">plus delivery / taxes</span>
          </div>
        </div>
        <div class="sb-right">
          <span class="sb-cta-btn">
            <span>View Cart</span>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>
          </span>
        </div>
      </div>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * Renders the Canonical PWA App Install Banner & Client Handler across all storefront pages.
 */
function render_pwa_banner($tenant) {
    $logo = !empty($tenant['logo_url']) ? $tenant['logo_url'] : '/uploads/demo_logo.jpg';
    $name = !empty($tenant['name']) ? $tenant['name'] : APP_NAME;
    $speed = !empty($tenant['delivery_time_tag']) ? $tenant['delivery_time_tag'] : '15–30 min';
    ob_start();
    ?>
    <!-- Modern PWA App Banner -->
    <div id="pwaInstallBanner" class="pwa-app-banner" style="display:none;">
      <div class="pab-left">
        <img src="<?= htmlspecialchars($logo) ?>" alt="<?= htmlspecialchars($name) ?>" class="pab-logo">
        <div class="pab-text">
          <div class="pab-title"><?= htmlspecialchars($name) ?> App</div>
          <div class="pab-subtitle">Fast <?= htmlspecialchars($speed) ?> delivery</div>
        </div>
      </div>
      <div class="pab-actions">
        <button type="button" id="pwaInstallBtn" class="pab-btn">Install</button>
        <button type="button" id="pwaCloseBanner" class="pab-close" aria-label="Close">✕</button>
      </div>
    </div>
    <script>
    (function(){
      var banner = document.getElementById('pwaInstallBanner');
      var installBtn = document.getElementById('pwaInstallBtn');
      var closeBtn = document.getElementById('pwaCloseBanner');
      if(!banner) return;

      if('serviceWorker' in navigator){
        navigator.serviceWorker.register('/sw.js').catch(function(){});
      }

      var isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
      if(isStandalone) return;

      var isDismissed = false;
      try {
        isDismissed = sessionStorage.getItem('pwa_banner_dismissed') === '1';
      } catch(e){}

      function showBanner(){
        if(!isDismissed && !isStandalone){
          banner.style.display = 'flex';
        }
      }

      var deferredPrompt = null;
      window.addEventListener('beforeinstallprompt', function(e){
        e.preventDefault();
        deferredPrompt = e;
        showBanner();
      });

      window.addEventListener('appinstalled', function(){
        banner.style.display = 'none';
        deferredPrompt = null;
      });

      // Show banner after short delay across all devices (desktop + mobile)
      setTimeout(showBanner, 1200);

      if(installBtn){
        installBtn.addEventListener('click', function(){
          if(deferredPrompt){
            deferredPrompt.prompt();
            deferredPrompt.userChoice.then(function(choice){
              if(choice.outcome === 'accepted'){
                banner.style.display = 'none';
              }
              deferredPrompt = null;
            });
          } else if(/iphone|ipad|ipod/i.test(navigator.userAgent)){
            alert('To install this app on iOS:\n1. Tap the Share button at the bottom of Safari\n2. Scroll down and tap “Add to Home Screen”.');
          } else {
            alert('To install this app on your device:\nOpen your browser menu (⋮ or ⋯) and click “Install App” or “Add to Home screen”.');
          }
        });
      }

      if(closeBtn){
        closeBtn.addEventListener('click', function(){
          banner.style.display = 'none';
          try { sessionStorage.setItem('pwa_banner_dismissed', '1'); } catch(e){}
          isDismissed = true;
        });
      }
    })();
    </script>
    <?php
    return ob_get_clean();
}

/**
 * Renders the Canonical Mobile Bottom Navigation bar across all storefront pages.
 */
function render_bottom_nav($tenant, $activeTab = 'home') {
    $subdomain = $tenant['subdomain'] ?? '';
    $homeActive = $activeTab === 'home' ? ' active' : '';
    $catActive = $activeTab === 'categories' ? ' active' : '';
    $accActive = $activeTab === 'account' ? ' active' : '';
    $offActive = $activeTab === 'offers' ? ' active' : '';

    $accountUrl = !empty($_SESSION['aapnastore_customer'])
        ? '/customer/index.php'
        : '/customer/login.php';

    ob_start();
    ?>
    <!-- Mobile Bottom Navigation -->
    <nav class="mobile-bottom-nav">
      <a href="<?= $subdomain ? '/?store_id=' . (int)($tenant['id'] ?? 0) : '/' ?>" class="<?= $homeActive ?>"><span>🏠</span>Home</a>
      <a href="/?tab=categories" class="<?= $catActive ?>"><span>🗂️</span>Categories</a>
      <a href="<?= htmlspecialchars($accountUrl) ?>" class="<?= $accActive ?>"><span>👤</span>Account</a>
      <a href="/order.php" class="<?= $offActive ?>"><span>📦</span>Track</a>
    </nav>
    <?php
    return ob_get_clean();
}


