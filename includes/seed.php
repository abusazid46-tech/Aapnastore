<?php
/**
 * Database Seed Script for Guwahati & Assam Demo Stores
 */
require_once __DIR__ . '/db.php';

function run_seed() {
    $pdo = get_db();

    // Check if tenants exist
    $stmt = $pdo->query("SELECT COUNT(*) FROM tenants");
    if ($stmt->fetchColumn() > 0) {
        return; // already seeded
    }

    // 1. Create Demo Store in Beltola, Guwahati
    $stmt = $pdo->prepare("INSERT INTO tenants (
        subdomain, name, tagline, phone, whatsapp_number, address, city, state, upi_id, 
        currency_symbol, delivery_enabled, pickup_enabled, min_order_amount, free_delivery_above, 
        default_delivery_fee, gst_mode, gst_percent, subscriptions_enabled, banner_heading, banner_subtext
    ) VALUES (
        'beltola', 'Beltola Fresh & Organic', 'Guwahati’s Trusted Neighborhood Essentials & Groceries',
        '919876543210', '919876543210', 'Near Beltola Tiniali, Bongaon Road, Guwahati, Assam 781028',
        'Guwahati', 'Assam', 'beltolafresh@okaxis', '₹', 1, 1, 150, 800, 25, 'inclusive', 5, 1,
        'Fresh Guwahati Groceries at Wholesale Rates', 'Delivered in 45 minutes or booked on daily subscription.'
    )");
    $stmt->execute();
    $tenantId = $pdo->lastInsertId();

    // 2. Admin & Staff accounts
    $passHash = password_hash('admin#2026', PASSWORD_BCRYPT);
    $pdo->prepare("INSERT INTO users (tenant_id, username, password_hash, role, display_name) 
                   VALUES (?, 'admin', ?, 'admin', 'Store Manager')")->execute([$tenantId, $passHash]);

    $cashierHash = password_hash('cashier123', PASSWORD_BCRYPT);
    $pdo->prepare("INSERT INTO users (tenant_id, username, password_hash, role, display_name) 
                   VALUES (?, 'cashier', ?, 'cashier', 'Beltola Counter 1')")->execute([$tenantId, $cashierHash]);

    // 3. Delivery Agents / Riders in Guwahati
    $riderHash = password_hash('123456', PASSWORD_BCRYPT);
    $pdo->prepare("INSERT INTO agents (tenant_id, name, phone, username, password_hash, is_available, commission_per_order) 
                   VALUES (?, 'Bikram Das', '9854011223', 'rider1', ?, 1, 30)")->execute([$tenantId, $riderHash]);
    $pdo->prepare("INSERT INTO agents (tenant_id, name, phone, username, password_hash, is_available, commission_per_order) 
                   VALUES (?, 'Rahul Barman', '9854022334', 'rider2', ?, 1, 30)")->execute([$tenantId, $riderHash]);

    // 4. Delivery Areas (Guwahati Zones)
    $areas = [
        ['Beltola & Basistha Chariali', 20],
        ['Six Mile, VIP Road & Khanapara', 25],
        ['GS Road, Christian Basti & Dispur', 35],
        ['Zoo Road, Chandmari & Uzan Bazar', 40],
        ['Jalukbari, Maligaon & Panbazar', 50]
    ];
    foreach ($areas as $a) {
        $pdo->prepare("INSERT INTO delivery_areas (tenant_id, name, delivery_charge) VALUES (?, ?, ?)")
            ->execute([$tenantId, $a[0], $a[1]]);
    }

    // 5. Delivery Slots
    $slots = [
        ['Morning (Purabi Milk & Veggies)', '07:00:00', '10:00:00'],
        ['Afternoon Slot', '12:00:00', '15:00:00'],
        ['Evening (Dinner Essentials)', '17:00:00', '20:30:00']
    ];
    foreach ($slots as $s) {
        $pdo->prepare("INSERT INTO delivery_slots (tenant_id, label, start_time, end_time) VALUES (?, ?, ?, ?)")
            ->execute([$tenantId, $s[0], $s[1], $s[2]]);
    }

    // 6. Groups & Categories
    $groups = [
        'Staples & Local Assam Rice' => ['Rice & Grains', 'Spices & Cold-pressed Oils'],
        'Daily Dairy & Water' => ['Purabi Milk & Dairy', '20L Drinking Water'],
        'Assam Specialty & Organic' => ['Assam CTC Tea', 'Pickles & Local Chillies', 'Farm Fresh Duck Eggs']
    ];

    $catMap = [];
    $gOrder = 1;
    foreach ($groups as $gName => $catNames) {
        $stmtG = $pdo->prepare("INSERT INTO `groups` (tenant_id, name, sort_order) VALUES (?, ?, ?)");
        $stmtG->execute([$tenantId, $gName, $gOrder++]);
        $gId = $pdo->lastInsertId();

        $cOrder = 1;
        foreach ($catNames as $cName) {
            $stmtC = $pdo->prepare("INSERT INTO categories (tenant_id, group_id, name, sort_order) VALUES (?, ?, ?, ?)");
            $stmtC->execute([$tenantId, $gId, $cName, $cOrder++]);
            $catMap[$cName] = $pdo->lastInsertId();
        }
    }

    // 7. Products
    $products = [
        // Staples
        [$catMap['Rice & Grains'], 'Aromatic Bhogali Joha Rice (1 kg)', 'Traditional aromatic short-grain indigenous Joha rice from Assam.', 140, 160, 'kg', 1, 50, 0],
        [$catMap['Rice & Grains'], 'Assam Aijong Premium Rice (5 kg)', 'Fluffy non-sticky everyday dining rice.', 310, 350, 'pack', 1, 40, 0],
        [$catMap['Spices & Cold-pressed Oils'], 'Pure Kacchi Ghani Mustard Oil (1 Litre)', 'Traditional sharp pungency cold-pressed mustard oil.', 155, 175, 'litre', 1, 30, 0],
        
        // Daily Dairy & Water (Subscribable!)
        [$catMap['Purabi Milk & Dairy'], 'Purabi Full Cream Fresh Milk (500 ml)', 'Fresh daily pasteurized full-cream milk pouch from WAMUL Purabi Dairy.', 33, 33, 'pack', 1, 100, 1],
        [$catMap['Purabi Milk & Dairy'], 'Purabi Fresh Paneer (200 gm)', 'Soft, pure cow milk paneer made daily in Guwahati.', 95, 105, 'pack', 1, 25, 0],
        [$catMap['20L Drinking Water'], '20 Litre Packaged Drinking Water Jar', 'Reverse osmosis sterilized 20L bubble top jar with handle.', 60, 70, 'pack', 1, 80, 1],

        // Assam Specialty
        [$catMap['Assam CTC Tea'], 'Upper Assam Golden BOP CTC Tea (500 gm)', 'Rich malty brisk liquor with golden infusion from Dibrugarh tea estates.', 280, 320, 'pack', 1, 50, 0],
        [$catMap['Pickles & Local Chillies'], 'King Chilli (Bhut Jolokia) Bamboo Pickle (200g)', 'Smoky fiery spicy Naga chilli pickle made with local bamboo shoot.', 175, 199, 'pack', 1, 20, 0],
        [$catMap['Farm Fresh Duck Eggs'], 'Assam Village Duck Eggs (Pack of 6)', 'Rich orange yolk local free-range duck eggs.', 80, 90, 'pack', 1, 30, 0]
    ];

    foreach ($products as $p) {
        $pdo->prepare("INSERT INTO products (
            tenant_id, category_id, name, description, price, mrp, unit, is_available, stock_qty, is_subscribable
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")->execute([
            $tenantId, $p[0], $p[1], $p[2], $p[3], $p[4], $p[5], $p[6], $p[7], $p[8]
        ]);
    }

    // 8. Offers & Discounts
    $pdo->prepare("INSERT INTO offers (tenant_id, code, title, type, discount_type, discount_value, min_order_amount) 
                   VALUES (?, 'BIHU10', 'Bihu Special ₹50 Flat Off', 'coupon', 'flat', 50, 500)")->execute([$tenantId]);
    $pdo->prepare("INSERT INTO offers (tenant_id, code, title, type, discount_type, discount_value, min_order_amount) 
                   VALUES (?, 'FIRST100', 'Spend ₹1,000 get ₹100 Off', 'auto_reward', 'flat', 100, 1000)")->execute([$tenantId]);

    // 9. Regular Khata Customers
    $pdo->prepare("INSERT INTO customers (tenant_id, name, phone, whatsapp, address, apartment_block, balance_due, is_fixed_subscriber) 
                   VALUES (?, 'Pranab Saikia', '9864012345', '9864012345', 'Flat 4B, Silver Oak Heights, Beltola', 'Tower 2', 450.00, 1)")
        ->execute([$tenantId]);
}

run_seed();
