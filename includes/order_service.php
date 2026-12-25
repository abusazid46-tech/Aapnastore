<?php
/**
 * Aapnastore - Authoritative Order, Stock, Coupon, Razorpay & Lifecycle Service
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/commission.php';
require_once __DIR__ . '/security.php';

/**
 * Validates a coupon code against a vendor store & server-computed subtotal.
 */
function validate_store_coupon(PDO $pdo, int $tenantId, string $code, float $subtotal): array {
    $code = strtoupper(trim($code));
    if ($code === '') {
        return ['ok' => false, 'error' => 'Please enter a coupon code.', 'discount' => 0.0];
    }
    if ($subtotal <= 0) {
        return ['ok' => false, 'error' => 'Add items to your cart first.', 'discount' => 0.0];
    }

    $stmt = $pdo->prepare("SELECT * FROM coupons WHERE tenant_id = ? AND UPPER(code) = ? LIMIT 1");
    $stmt->execute([$tenantId, $code]);
    $coupon = $stmt->fetch(PDO::FETCH_ASSOC);

    // Fallback to offers table where type = 'coupon'
    if (!$coupon) {
        $stmtO = $pdo->prepare("SELECT id, tenant_id, code, discount_type, discount_value, min_order_amount, valid_from, valid_until, is_active FROM offers WHERE tenant_id = ? AND UPPER(code) = ? AND type = 'coupon' LIMIT 1");
        $stmtO->execute([$tenantId, $code]);
        $coupon = $stmtO->fetch(PDO::FETCH_ASSOC);
        if ($coupon) {
            $coupon['usage_limit'] = null;
        }
    }

    if (!$coupon) {
        return ['ok' => false, 'error' => "Coupon '{$code}' not found for this store.", 'discount' => 0.0];
    }
    if (empty($coupon['is_active'])) {
        return ['ok' => false, 'error' => "Coupon '{$code}' is currently inactive.", 'discount' => 0.0];
    }

    $today = date('Y-m-d');
    if (!empty($coupon['valid_from']) && $today < $coupon['valid_from']) {
        return ['ok' => false, 'error' => "Coupon '{$code}' is not active yet.", 'discount' => 0.0];
    }
    if (!empty($coupon['valid_until']) && $today > $coupon['valid_until']) {
        return ['ok' => false, 'error' => "Coupon '{$code}' has expired.", 'discount' => 0.0];
    }

    if (!empty($coupon['usage_limit']) && (int)$coupon['usage_limit'] > 0) {
        $stmtUsed = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE tenant_id = ? AND UPPER(coupon_code) = ? AND order_status != 'cancelled'");
        $stmtUsed->execute([$tenantId, $code]);
        if ((int)$stmtUsed->fetchColumn() >= (int)$coupon['usage_limit']) {
            return ['ok' => false, 'error' => "Coupon '{$code}' has reached its usage limit.", 'discount' => 0.0];
        }
    }

    $minOrder = (float)($coupon['min_order_amount'] ?? 0);
    if ($minOrder > 0 && $subtotal < $minOrder) {
        return [
            'ok' => false,
            'error' => 'Minimum order of ₹' . number_format($minOrder, 2) . ' required for this coupon.',
            'discount' => 0.0
        ];
    }

    $discType = $coupon['discount_type'] ?? 'flat';
    $discVal = (float)$coupon['discount_value'];
    $discount = ($discType === 'percent')
        ? round(($subtotal * $discVal) / 100.0, 2)
        : round(min($discVal, $subtotal), 2);
    $discount = max(0.0, min($discount, $subtotal));

    return [
        'ok' => true,
        'coupon_code' => $code,
        'discount_type' => $discType,
        'discount_value' => $discVal,
        'discount' => $discount,
        'message' => "Coupon '{$code}' applied! Saved ₹" . number_format($discount, 2)
    ];
}

/**
 * Resolves the delivery fee for a store order on the server.
 */
function calculate_delivery_fee(PDO $pdo, array $tenant, string $orderType, float $subtotal, string $deliveryAreaName = '', ?int $areaId = null): array {
    $tenantId = (int)$tenant['id'];
    if ($orderType === 'pickup') {
        return ['fee' => 0.0, 'area_id' => null, 'area_name' => ''];
    }
    if ($orderType === 'ship' || $orderType === 'ecom') {
        return [
            'fee' => round((float)($tenant['ecom_courier_charge'] ?? 60), 2),
            'area_id' => null,
            'area_name' => $deliveryAreaName
        ];
    }

    $freeAbove = (float)($tenant['free_delivery_above'] ?? 0);
    $defaultFee = (float)($tenant['default_delivery_fee'] ?? 0);
    $areaRow = null;

    if ($areaId !== null && $areaId > 0) {
        $stmtA = $pdo->prepare("SELECT id, name, delivery_charge, charge_type FROM delivery_areas WHERE tenant_id = ? AND id = ? AND is_active = 1 LIMIT 1");
        $stmtA->execute([$tenantId, $areaId]);
        $areaRow = $stmtA->fetch(PDO::FETCH_ASSOC);
    } elseif ($deliveryAreaName !== '') {
        $stmtA = $pdo->prepare("SELECT id, name, delivery_charge, charge_type FROM delivery_areas WHERE tenant_id = ? AND LOWER(name) = LOWER(?) AND is_active = 1 LIMIT 1");
        $stmtA->execute([$tenantId, $deliveryAreaName]);
        $areaRow = $stmtA->fetch(PDO::FETCH_ASSOC);
    }

    if ($areaRow) {
        $cType = !empty($areaRow['charge_type']) ? $areaRow['charge_type'] : 'fixed';
        $fee = ($cType === 'fixed')
            ? (float)$areaRow['delivery_charge']
            : (($freeAbove <= 0 || $subtotal < $freeAbove) ? $defaultFee : 0.0);
        return [
            'fee' => round(max(0.0, $fee), 2),
            'area_id' => (int)$areaRow['id'],
            'area_name' => $areaRow['name']
        ];
    }

    $fee = ($freeAbove <= 0 || $subtotal < $freeAbove) ? $defaultFee : 0.0;
    return ['fee' => round(max(0.0, $fee), 2), 'area_id' => null, 'area_name' => $deliveryAreaName];
}

/**
 * Creates a single-store order atomically with full server-side price, stock, coupon, GST, and commission calculation.
 */
function create_marketplace_order(PDO $pdo, array $payload): array {
    $storeId = (int)($payload['store_id'] ?? 0);
    if ($storeId <= 0) {
        return ['ok' => false, 'status' => 400, 'error' => 'store_id is required'];
    }

    $stmtT = $pdo->prepare("SELECT * FROM tenants WHERE id = ? LIMIT 1");
    $stmtT->execute([$storeId]);
    $tenant = $stmtT->fetch(PDO::FETCH_ASSOC);
    if (!$tenant) {
        return ['ok' => false, 'status' => 404, 'error' => 'Store not found'];
    }

    $acceptCheck = is_store_accepting_orders($tenant);
    if (!$acceptCheck['ok']) {
        return ['ok' => false, 'status' => 403, 'error' => $acceptCheck['reason']];
    }

    $customerName = trim((string)($payload['customer_name'] ?? ''));
    $rawPhone = (string)($payload['customer_phone'] ?? ($payload['phone'] ?? ''));
    $phone = normalize_phone($rawPhone);
    $address = trim((string)($payload['delivery_address'] ?? ($payload['address'] ?? '')));
    $deliveryAreaName = trim((string)($payload['delivery_area'] ?? ''));
    $areaIdInput = !empty($payload['area_id']) ? (int)$payload['area_id'] : null;
    $slotIdInput = !empty($payload['slot_id']) ? (int)$payload['slot_id'] : null;
    $orderType = trim((string)($payload['order_type'] ?? ($payload['fulfillment_type'] ?? 'delivery')));
    if (!in_array($orderType, ['delivery', 'pickup', 'ecom', 'ship'], true)) {
        $orderType = 'delivery';
    }
    $paymentMethod = trim((string)($payload['payment_method'] ?? 'cash'));
    if (!in_array($paymentMethod, ['cash', 'upi', 'online', 'razorpay', 'khata'], true)) {
        $paymentMethod = 'cash';
    }
    $couponCode = strtoupper(trim((string)($payload['coupon_code'] ?? '')));
    $note = trim((string)($payload['notes'] ?? ($payload['note'] ?? '')));
    $pincode = trim((string)($payload['pincode'] ?? ''));
    $lat = isset($payload['lat']) && $payload['lat'] !== '' ? (float)$payload['lat'] : null;
    $lng = isset($payload['lng']) && $payload['lng'] !== '' ? (float)$payload['lng'] : null;
    $itemsRaw = $payload['items'] ?? [];
    $authenticatedCustomerId = !empty($payload['customer_id']) ? (int)$payload['customer_id'] : null;

    if ($customerName === '' || !is_valid_phone($phone) || empty($itemsRaw) || !is_array($itemsRaw)) {
        return ['ok' => false, 'status' => 400, 'error' => 'Customer name, valid 10-digit phone, and items are required'];
    }
    if (in_array($orderType, ['delivery', 'ecom', 'ship'], true) && $address === '') {
        return ['ok' => false, 'status' => 400, 'error' => 'Delivery address is required'];
    }

    // Aggregate requested quantities per product_id to prevent split-line limit bypass
    $qtyByProd = [];
    foreach ($itemsRaw as $it) {
        $pid = (int)($it['id'] ?? ($it['product_id'] ?? 0));
        $qty = (int)($it['qty'] ?? ($it['quantity'] ?? 0));
        if ($pid <= 0 || $qty <= 0) {
            continue;
        }
        $qtyByProd[$pid] = ($qtyByProd[$pid] ?? 0) + $qty;
    }
    if (empty($qtyByProd)) {
        return ['ok' => false, 'status' => 400, 'error' => 'No valid items provided'];
    }

    try {
        $pdo->beginTransaction();

        $subtotal = 0.0;
        $orderLines = [];
        $anyStockDeducted = 0;

        $stmtProd = $pdo->prepare("SELECT * FROM products WHERE id = ? AND tenant_id = ? LIMIT 1");
        $stmtDecStock = $pdo->prepare("UPDATE products SET stock_qty = stock_qty - ? WHERE id = ? AND tenant_id = ? AND stock_qty >= ?");

        foreach ($qtyByProd as $pid => $qty) {
            $stmtProd->execute([$pid, $storeId]);
            $p = $stmtProd->fetch(PDO::FETCH_ASSOC);
            if (!$p || empty($p['is_available'])) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 422, 'error' => 'One or more products in your cart are unavailable'];
            }
            if (!empty($p['max_qty_per_order']) && $qty > (int)$p['max_qty_per_order']) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 422, 'error' => "Maximum {$p['max_qty_per_order']} units allowed for {$p['name']}"];
            }
            if (!empty($p['track_inventory'])) {
                $stmtDecStock->execute([$qty, $pid, $storeId, $qty]);
                if ($stmtDecStock->rowCount() < 1) {
                    $avail = (int)$p['stock_qty'];
                    $pdo->rollBack();
                    return ['ok' => false, 'status' => 409, 'error' => "Insufficient stock for {$p['name']} (only {$avail} left)"];
                }
                $anyStockDeducted = 1;
            }

            $unitPrice = round((float)$p['price'], 2);
            $lineTotal = round($unitPrice * $qty, 2);
            $subtotal = round($subtotal + $lineTotal, 2);
            $orderLines[] = [
                'id' => $pid,
                'name' => $p['name'],
                'price' => $unitPrice,
                'qty' => $qty,
                'total' => $lineTotal,
            ];
        }

        if ($tenant['min_order_amount'] > 0 && $subtotal < (float)$tenant['min_order_amount']) {
            $pdo->rollBack();
            return ['ok' => false, 'status' => 422, 'error' => "Minimum order is ₹{$tenant['min_order_amount']}"];
        }

        // Coupon validation
        $discount = 0.0;
        $appliedCoupon = null;
        if ($couponCode !== '') {
            $cRes = validate_store_coupon($pdo, $storeId, $couponCode, $subtotal);
            if (!$cRes['ok']) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 422, 'error' => $cRes['error']];
            }
            $discount = (float)$cRes['discount'];
            $appliedCoupon = $cRes['coupon_code'];
        }

        $netSubtotal = round(max(0.0, $subtotal - $discount), 2);
        $delInfo = calculate_delivery_fee($pdo, $tenant, $orderType, $subtotal, $deliveryAreaName, $areaIdInput);
        $deliveryFee = $delInfo['fee'];
        $areaId = $delInfo['area_id'];
        $resolvedAreaName = $delInfo['area_name'];

        $gstMode = $tenant['gst_mode'] ?: 'inclusive';
        $gst = calculate_gst($netSubtotal, (float)($tenant['gst_percent'] ?? 5), $gstMode);
        $totalAmount = round($netSubtotal + $deliveryFee + ($gstMode === 'exclusive' ? $gst['total_gst'] : 0.0), 2);

        $commPct = (float)($tenant['commission_percent'] ?? PLATFORM_COMMISSION_PERCENT);
        $commAmt = round($netSubtotal * ($commPct / 100.0), 2);
        $vendorPayout = round(max(0.0, $netSubtotal - $commAmt), 2);

        $prefix = !empty($tenant['order_prefix']) ? $tenant['order_prefix'] : 'AP';
        $orderCode = generate_order_code($prefix);
        $deliveryOtp = (string)random_int(1000, 9999);

        // Global customer lookup / upsert
        $custId = $authenticatedCustomerId;
        if (!$custId) {
            $stmtC = $pdo->prepare("SELECT id, name, address FROM customers WHERE phone = ? LIMIT 1");
            $stmtC->execute([$phone]);
            $custRow = $stmtC->fetch(PDO::FETCH_ASSOC);
            if ($custRow) {
                $custId = (int)$custRow['id'];
            } else {
                $pdo->prepare("INSERT INTO customers (tenant_id, name, phone, whatsapp, address) VALUES (?, ?, ?, ?, ?)")
                    ->execute([$storeId, $customerName, $phone, $phone, $address]);
                $custId = (int)$pdo->lastInsertId();
            }
        }

        $stmtOrder = $pdo->prepare("INSERT INTO orders (
            tenant_id, order_code, customer_id, customer_name, customer_phone, delivery_address,
            area_id, delivery_area, slot_id, fulfillment_type, subtotal, delivery_charge, discount,
            cgst, sgst, total_amount, payment_method, payment_status, order_status, coupon_code,
            delivery_otp, stock_deducted, notes, lat, lng, pincode,
            commission_percent, commission_amount, vendor_payout, commission_status
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'unpaid', 'new', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')");

        $stmtOrder->execute([
            $storeId, $orderCode, $custId, $customerName, $phone, $address ?: 'Pickup',
            $areaId, $resolvedAreaName, $slotIdInput, $orderType, $subtotal, $deliveryFee, $discount,
            $gst['cgst'], $gst['sgst'], $totalAmount, $paymentMethod, $appliedCoupon,
            $deliveryOtp, $anyStockDeducted, $note, $lat, $lng, $pincode ?: null,
            $commPct, $commAmt, $vendorPayout
        ]);
        $orderId = (int)$pdo->lastInsertId();

        $stmtItem = $pdo->prepare("INSERT INTO order_items (order_id, product_id, product_name, quantity, unit_price, total_price) VALUES (?, ?, ?, ?, ?, ?)");
        foreach ($orderLines as $l) {
            $stmtItem->execute([$orderId, $l['id'], $l['name'], $l['qty'], $l['price'], $l['total']]);
        }

        try {
            $notifMsg = "New Aapnastore order {$orderCode} from {$customerName} — ₹" . number_format($totalAmount, 2);
            $pdo->prepare("INSERT INTO notifications (tenant_id, type, order_id, order_code, message, is_read) VALUES (?, 'new_order', ?, ?, ?, 0)")
                ->execute([$storeId, $orderId, $orderCode, $notifMsg]);
        } catch (Throwable $e) {}

        $pdo->commit();

        // Notify vendor app devices if registered
        try {
            send_push_notification($pdo, 'vendor', $storeId, "New Order #{$orderCode}", "{$customerName} placed a ₹" . number_format($totalAmount, 2) . " order", ['order_code' => $orderCode, 'order_id' => $orderId]);
        } catch (Throwable $e) {}

        return [
            'ok' => true,
            'status' => 201,
            'order_id' => $orderId,
            'order_code' => $orderCode,
            'delivery_otp' => $deliveryOtp,
            'store_id' => $storeId,
            'store_name' => $tenant['name'],
            'subtotal' => $subtotal,
            'discount' => $discount,
            'coupon_code' => $appliedCoupon,
            'delivery_fee' => $deliveryFee,
            'cgst' => $gst['cgst'],
            'sgst' => $gst['sgst'],
            'total_amount' => $totalAmount,
            'payment_method' => $paymentMethod,
            'commission_percent' => $commPct,
            'commission_amount' => $commAmt,
            'vendor_payout' => $vendorPayout,
            'items' => $orderLines,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'status' => 500, 'error' => 'Failed to create order: ' . $e->getMessage()];
    }
}

/**
 * Restores inventory stock for cancelled orders (idempotent via stock_deducted flag).
 */
function restore_order_stock(PDO $pdo, int $orderId): void {
    $stmt = $pdo->prepare("SELECT id, tenant_id, stock_deducted FROM orders WHERE id = ? LIMIT 1");
    $stmt->execute([$orderId]);
    $ord = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$ord || empty($ord['stock_deducted'])) {
        return;
    }

    $items = $pdo->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = ? AND product_id IS NOT NULL");
    $items->execute([$orderId]);
    $stmtRest = $pdo->prepare("UPDATE products SET stock_qty = stock_qty + ? WHERE id = ? AND tenant_id = ? AND track_inventory = 1");
    foreach ($items->fetchAll(PDO::FETCH_ASSOC) as $it) {
        $stmtRest->execute([(int)$it['quantity'], (int)$it['product_id'], (int)$ord['tenant_id']]);
    }

    $pdo->prepare("UPDATE orders SET stock_deducted = 0 WHERE id = ?")->execute([$orderId]);
}

/**
 * Transitions an order through its lifecycle with stock restore & commission debit/waiver.
 */
function transition_order_status(PDO $pdo, int $orderId, string $newStatus, array $opts = []): array {
    $allowed = ['new', 'accepted', 'ready', 'out_for_delivery', 'delivered', 'cancelled'];
    if (!in_array($newStatus, $allowed, true)) {
        return ['ok' => false, 'status' => 400, 'error' => 'Invalid order status'];
    }

    $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
        return ['ok' => false, 'status' => 404, 'error' => 'Order not found'];
    }

    $curStatus = $order['order_status'];
    if ($curStatus === 'cancelled' && $newStatus !== 'cancelled') {
        return ['ok' => false, 'status' => 409, 'error' => 'Cannot transition a cancelled order'];
    }
    if ($curStatus === 'delivered' && $newStatus !== 'delivered' && $newStatus !== 'cancelled') {
        return ['ok' => false, 'status' => 409, 'error' => 'Order is already delivered'];
    }

    if ($newStatus === 'delivered' && !empty($opts['require_otp'])) {
        $providedOtp = trim((string)($opts['otp'] ?? ''));
        if ($providedOtp === '' || $providedOtp !== (string)$order['delivery_otp']) {
            return ['ok' => false, 'status' => 422, 'error' => 'Invalid delivery OTP'];
        }
    }

    $pdo->prepare("UPDATE orders SET order_status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([$newStatus, $orderId]);

    if ($newStatus === 'delivered' && $curStatus !== 'delivered') {
        $pm = in_array(($opts['payment_method'] ?? ''), ['cash', 'online', 'upi', 'razorpay'], true)
            ? $opts['payment_method']
            : $order['payment_method'];

        $pdo->prepare("UPDATE orders SET payment_status = 'paid', payment_method = ?, delivered_at = COALESCE(delivered_at, CURRENT_TIMESTAMP) WHERE id = ?")
            ->execute([$pm, $orderId]);

        if (!empty($order['assigned_agent_id'])) {
            $agId = (int)$order['assigned_agent_id'];
            $stmtAg = $pdo->prepare("SELECT commission_per_order FROM agents WHERE id = ? LIMIT 1");
            $stmtAg->execute([$agId]);
            $minComm = (float)($stmtAg->fetchColumn() ?: 30);
            $earned = max($minComm, (float)($order['delivery_charge'] ?? 0));
            $pdo->prepare("UPDATE agents SET total_earned = COALESCE(total_earned, 0) + ? WHERE id = ?")
                ->execute([$earned, $agId]);
        }

        record_order_commission($pdo, $orderId);
    } elseif ($newStatus === 'cancelled' && $curStatus !== 'cancelled') {
        $reason = trim((string)($opts['reason'] ?? 'Order cancelled'));
        $pdo->prepare("UPDATE orders SET cancelled_at = CURRENT_TIMESTAMP, cancel_reason = ? WHERE id = ?")
            ->execute([$reason, $orderId]);
        restore_order_stock($pdo, $orderId);
        waive_order_commission($pdo, $orderId, $reason);
    }

    // Push notify customer if customer_id exists
    if (!empty($order['customer_id'])) {
        try {
            $statusLabel = ucwords(str_replace('_', ' ', $newStatus));
            send_push_notification(
                $pdo,
                'customer',
                (int)$order['customer_id'],
                "Order #{$order['order_code']} — {$statusLabel}",
                "Your Aapnastore order status is now {$statusLabel}.",
                ['order_code' => $order['order_code'], 'status' => $newStatus]
            );
        } catch (Throwable $e) {}
    }

    return ['ok' => true, 'status' => 200, 'order_id' => $orderId, 'order_status' => $newStatus];
}

/**
 * Verifies Razorpay HMAC-SHA256 payment signature.
 */
function verify_razorpay_signature(string $rzpOrderId, string $rzpPaymentId, string $rzpSignature, string $secret): bool {
    if ($rzpOrderId === '' || $rzpPaymentId === '' || $rzpSignature === '' || $secret === '') {
        return false;
    }
    $expected = hash_hmac('sha256', $rzpOrderId . '|' . $rzpPaymentId, $secret);
    return hash_equals($expected, $rzpSignature);
}
