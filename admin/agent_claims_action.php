<?php
/**
 * Aapnastore - Agent Claims Action Dispatcher (Exact match with CloudShop agent_claims_action.php)
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

$user = require_login(['admin', 'manager']);
$pdo = get_db();
$tenantId = (int)$user['tenant_id'];

$claimId = (int)($_POST['id'] ?? ($_GET['id'] ?? 0));
$do = $_POST['do'] ?? ($_GET['do'] ?? '');

if ($claimId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM agent_claims WHERE id = ? AND tenant_id = ?");
    $stmt->execute([$claimId, $tenantId]);
    $claim = $stmt->fetch();

    if ($claim && $claim['status'] === 'pending') {
        if ($do === 'mark_paid' || $do === 'pay') {
            $pdo->prepare("UPDATE agent_claims SET status = 'paid', processed_at = CURRENT_TIMESTAMP WHERE id = ?")
                ->execute([$claimId]);
            $pdo->prepare("UPDATE agents SET paid_out = paid_out + ? WHERE id = ?")
                ->execute([$claim['amount'], $claim['agent_id']]);
        } elseif ($do === 'reject') {
            $pdo->prepare("UPDATE agent_claims SET status = 'rejected', processed_at = CURRENT_TIMESTAMP WHERE id = ?")
                ->execute([$claimId]);
        }
    }
}

if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    header('Content-Type: application/json');
    echo json_encode(['ok' => true]);
    exit;
}

header("Location: /admin/agent_claims.php");
exit;
