<?php
/**
 * Aapnastore - Commission Calculation, Credit-Limit Enforcement & Settlement Ledger Engine
 * Fully compatible with both SQLite and MySQL.
 */
require_once __DIR__ . '/db.php';

/**
 * Synchronizes commission_paused based on commission_balance >= commission_limit when auto_pause_on_limit is enabled.
 */
function sync_tenant_commission_pause(PDO $pdo, int $tenantId): bool {
    $stmt = $pdo->prepare("SELECT commission_balance, commission_limit, auto_pause_on_limit FROM tenants WHERE id = ? LIMIT 1");
    $stmt->execute([$tenantId]);
    $t = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$t) {
        return false;
    }

    $autoPause = !empty($t['auto_pause_on_limit']);
    $limit = (float)($t['commission_limit'] ?? 0);
    $bal = (float)($t['commission_balance'] ?? 0);
    $shouldPause = ($autoPause && $limit > 0 && $bal >= $limit) ? 1 : 0;

    $pdo->prepare("UPDATE tenants SET commission_paused = ? WHERE id = ?")
        ->execute([$shouldPause, $tenantId]);

    return $shouldPause === 1;
}

/**
 * Checks whether a vendor store is currently accepting orders (active, open, shop hours, commission limit).
 * Returns ['ok' => bool, 'reason' => string].
 */
function is_store_accepting_orders(array $tenant): array {
    if (empty($tenant['is_active'])) {
        return ['ok' => false, 'reason' => 'This store is currently suspended or inactive.'];
    }
    if (isset($tenant['is_open']) && (int)$tenant['is_open'] === 0) {
        return ['ok' => false, 'reason' => 'This store is temporarily closed by the vendor.'];
    }
    $autoPause = !isset($tenant['auto_pause_on_limit']) || !empty($tenant['auto_pause_on_limit']);
    $limit = (float)($tenant['commission_limit'] ?? 0);
    $bal = (float)($tenant['commission_balance'] ?? 0);
    if (!empty($tenant['commission_paused']) || ($autoPause && $limit > 0 && $bal >= $limit)) {
        return ['ok' => false, 'reason' => 'Store ordering is paused pending platform commission settlement.'];
    }
    if (!empty($tenant['shop_hours_enabled']) && !empty($tenant['shop_open_time']) && !empty($tenant['shop_close_time'])) {
        $nowHm = date('H:i');
        $openHm = substr((string)$tenant['shop_open_time'], 0, 5);
        $closeHm = substr((string)$tenant['shop_close_time'], 0, 5);
        $inWindow = ($openHm <= $closeHm)
            ? ($nowHm >= $openHm && $nowHm <= $closeHm)
            : ($nowHm >= $openHm || $nowHm <= $closeHm);
        if (!$inWindow) {
            return ['ok' => false, 'reason' => "Store is closed right now. Open hours: {$openHm} – {$closeHm}."];
        }
    }
    return ['ok' => true, 'reason' => ''];
}

/**
 * Records platform commission for a delivered order (idempotent).
 */
function record_order_commission(PDO $pdo, int $orderId): array {
    $stmt = $pdo->prepare("SELECT o.*, t.commission_percent AS tenant_comm_pct, t.commission_balance AS tenant_comm_bal FROM orders o JOIN tenants t ON o.tenant_id = t.id WHERE o.id = ? LIMIT 1");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
        return ['ok' => false, 'error' => 'Order not found'];
    }

    // Check if already debited (idempotent)
    $chk = $pdo->prepare("SELECT id FROM commission_ledger WHERE order_id = ? AND type = 'debit' LIMIT 1");
    $chk->execute([$orderId]);
    if ($chk->fetchColumn()) {
        return [
            'ok' => true,
            'already_recorded' => true,
            'commission_amount' => (float)$order['commission_amount'],
            'vendor_payout' => (float)$order['vendor_payout']
        ];
    }

    $pct = ((float)$order['commission_percent'] > 0)
        ? (float)$order['commission_percent']
        : (float)($order['tenant_comm_pct'] ?? PLATFORM_COMMISSION_PERCENT);

    $subtotal = (float)$order['subtotal'];
    $discount = (float)($order['discount'] ?? 0);
    $commissionBase = round(max(0, $subtotal - $discount), 2);
    $commissionAmount = round($commissionBase * ($pct / 100.0), 2);
    $vendorPayout = round(max(0, $commissionBase - $commissionAmount), 2);

    $pdo->prepare("UPDATE orders SET commission_percent = ?, commission_amount = ?, vendor_payout = ?, commission_status = 'pending' WHERE id = ?")
        ->execute([$pct, $commissionAmount, $vendorPayout, $orderId]);

    $pdo->prepare("INSERT INTO commission_ledger (tenant_id, order_id, order_code, order_subtotal, commission_percent, commission_amount, vendor_payout, type, note) VALUES (?, ?, ?, ?, ?, ?, ?, 'debit', ?)")
        ->execute([
            (int)$order['tenant_id'],
            $orderId,
            $order['order_code'],
            $commissionBase,
            $pct,
            $commissionAmount,
            $vendorPayout,
            "Commission ({$pct}%) on order #{$order['order_code']}"
        ]);

    $newBal = round((float)($order['tenant_comm_bal'] ?? 0) + $commissionAmount, 2);
    $pdo->prepare("UPDATE tenants SET commission_balance = ? WHERE id = ?")
        ->execute([$newBal, (int)$order['tenant_id']]);

    $paused = sync_tenant_commission_pause($pdo, (int)$order['tenant_id']);

    return [
        'ok' => true,
        'commission_percent' => $pct,
        'commission_amount' => $commissionAmount,
        'vendor_payout' => $vendorPayout,
        'new_balance' => $newBal,
        'paused' => $paused
    ];
}

/**
 * Reverses/waives commission if an order is cancelled after recording.
 */
function waive_order_commission(PDO $pdo, int $orderId, string $reason = 'Order cancelled'): void {
    $stmt = $pdo->prepare("SELECT o.id, o.tenant_id, o.order_code, o.subtotal, o.discount, o.commission_percent, o.commission_amount, o.commission_status, t.commission_balance AS tenant_comm_bal FROM orders o JOIN tenants t ON o.tenant_id = t.id WHERE o.id = ? LIMIT 1");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$order || $order['commission_status'] === 'waived') {
        return;
    }

    $chk = $pdo->prepare("SELECT id FROM commission_ledger WHERE order_id = ? AND type = 'debit' LIMIT 1");
    $chk->execute([$orderId]);
    if ($chk->fetchColumn()) {
        $chkRev = $pdo->prepare("SELECT id FROM commission_ledger WHERE order_id = ? AND type = 'reversal' LIMIT 1");
        $chkRev->execute([$orderId]);
        if (!$chkRev->fetchColumn()) {
            $amt = (float)$order['commission_amount'];
            $base = round(max(0, (float)$order['subtotal'] - (float)($order['discount'] ?? 0)), 2);
            $pdo->prepare("INSERT INTO commission_ledger (tenant_id, order_id, order_code, order_subtotal, commission_percent, commission_amount, vendor_payout, type, note) VALUES (?, ?, ?, ?, ?, ?, ?, 'reversal', ?)")
                ->execute([
                    (int)$order['tenant_id'],
                    $orderId,
                    $order['order_code'],
                    $base,
                    (float)$order['commission_percent'],
                    -$amt,
                    0,
                    $reason
                ]);
            $newBal = round(max(0.0, (float)($order['tenant_comm_bal'] ?? 0) - $amt), 2);
            $pdo->prepare("UPDATE tenants SET commission_balance = ? WHERE id = ?")
                ->execute([$newBal, (int)$order['tenant_id']]);
            sync_tenant_commission_pause($pdo, (int)$order['tenant_id']);
        }
    }

    $pdo->prepare("UPDATE orders SET commission_status = 'waived' WHERE id = ?")->execute([$orderId]);
}

/**
 * Records a commission settlement payment from vendor to Aapnastore.
 */
function settle_vendor_commission(PDO $pdo, int $tenantId, float $amount, string $note = 'Commission settled'): array {
    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'Settlement amount must be greater than 0'];
    }

    $stmtT = $pdo->prepare("SELECT commission_balance FROM tenants WHERE id = ? LIMIT 1");
    $stmtT->execute([$tenantId]);
    $row = $stmtT->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return ['ok' => false, 'error' => 'Store not found'];
    }

    $amount = round($amount, 2);
    $curBal = (float)($row['commission_balance'] ?? 0);
    $newBal = round(max(0.0, $curBal - $amount), 2);

    $pdo->prepare("INSERT INTO commission_ledger (tenant_id, order_id, order_code, order_subtotal, commission_percent, commission_amount, vendor_payout, type, note) VALUES (?, NULL, '', 0, 0, ?, 0, 'settlement', ?)")
        ->execute([$tenantId, -$amount, $note ?: 'Commission settlement received']);

    $pdo->prepare("UPDATE tenants SET commission_balance = ? WHERE id = ?")
        ->execute([$newBal, $tenantId]);

    if ($newBal <= 0.01) {
        $pdo->prepare("UPDATE orders SET commission_status = 'settled' WHERE tenant_id = ? AND commission_status = 'pending'")
            ->execute([$tenantId]);
    }

    $paused = sync_tenant_commission_pause($pdo, $tenantId);

    return ['ok' => true, 'new_balance' => $newBal, 'paused' => $paused];
}
