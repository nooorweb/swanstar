<?php
/**
 * Admin APIs — Play coin payment refund
 * Endpoint: POST https://swanstarvoice.online/admin_play_payment_refund.php
 */
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/admin_play_payment_auth.php';
require_once __DIR__ . '/google_play_purchase_helper.php';
require_once __DIR__ . '/user_wallet_helper.php';

header('Content-Type: application/json; charset=utf-8');

$admin = require_play_payment_admin($conn);

$rawInput = @file_get_contents('php://input');
$jsonInput = [];
if (is_string($rawInput) && $rawInput !== '') {
    $decoded = json_decode($rawInput, true);
    if (is_array($decoded)) {
        $jsonInput = $decoded;
    }
}
$req = array_merge($_GET, $_POST, $jsonInput);

$orderRowId = (int)($req['order_row_id'] ?? 0);
$purchaseToken = trim((string)($req['purchase_token'] ?? ''));
$playOrderId = trim((string)($req['order_id'] ?? ''));
$reason = trim((string)($req['reason'] ?? ''));
$revoke = (int)($req['revoke'] ?? 1) === 1;
$debitGold = (int)($req['debit_gold'] ?? 1) === 1;

if ($orderRowId <= 0 && $purchaseToken === '' && $playOrderId === '') {
    echo json_encode(['success' => false, 'message' => 'Missing order identifier (order_row_id, purchase_token, or order_id)']);
    exit;
}

$sql = "SELECT * FROM play_iap_orders WHERE 1=1";
$params = [];
$types = "";

if ($orderRowId > 0) {
    $sql .= " AND id = ?";
    $params[] = $orderRowId;
    $types .= "i";
} elseif ($purchaseToken !== '') {
    $sql .= " AND purchase_token = ?";
    $params[] = $purchaseToken;
    $types .= "s";
} elseif ($playOrderId !== '') {
    $sql .= " AND order_id = ?";
    $params[] = $playOrderId;
    $types .= "s";
}

$sql .= " LIMIT 1";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Database error']);
    exit;
}
$stmt->bind_param($types, ...$params);
$stmt->execute();
$orderRow = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$orderRow) {
    echo json_encode(['success' => false, 'message' => 'order not found']);
    exit;
}

$internalUserId = (int)$orderRow['user_id'];
$rowId = (int)$orderRow['id'];
$pToken = $orderRow['purchase_token'];
$pOrderId = $orderRow['order_id'];
$packageName = $orderRow['package_name'];
$productId = $orderRow['product_id'];

// Check if already refunded
if ($orderRow['status'] === 'refunded') {
    $liveBal = user_wallet_live_balances($conn, $internalUserId);
    echo json_encode([
        'success' => true,
        'already_refunded' => true,
        'gold_coins' => (float)$liveBal['gold_coins'],
        'message' => 'already refunded'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Check catalog. New Swan Star packs use the catalog. Older rows deduct what was credited.
$catalog = play_iap_product_catalog();
if (isset($catalog[$productId])) {
    $goldToDeduct = (int) $catalog[$productId];
} else {
    $goldToDeduct = (int) ($orderRow['coins_credited'] ?? 0);
}
if ($goldToDeduct <= 0) {
    echo json_encode(['success' => false, 'message' => 'Unknown product catalog item. Cannot calculate gold to deduct.']);
    exit;
}

// 1. Call Google Play Developer API
$playRefunded = false;
$playResponseData = [];
$playErrorMsg = '';
$isAlreadyRefundedInPlay = false;

if ($pOrderId !== '') {
    $refundRes = refund_google_play_order($packageName, $pOrderId, $revoke);
    if ($refundRes['ok']) {
        $playRefunded = true;
        $playResponseData = $refundRes['data'] ?? [];
    } else {
        if (!empty($refundRes['already_refunded'])) {
            $playRefunded = true;
            $isAlreadyRefundedInPlay = true;
        } else {
            $playErrorMsg = $refundRes['message'] ?? 'Unknown Play Error';
        }
    }
} else {
    $playErrorMsg = 'No Google Play order_id found. Cannot refund via Developer API without order_id.';
}

if (!$playRefunded && !$isAlreadyRefundedInPlay) {
    echo json_encode(['success' => false, 'message' => 'Play refund failed: ' . $playErrorMsg]);
    exit;
}

// 2. Wallet Deductions
$actualDeducted = 0;
$goldShortfall = false;
$newGold = 0;

if ($debitGold) {
    try {
        $conn->begin_transaction();

        $lockStmt = $conn->prepare('SELECT gold_coins FROM user_coins WHERE user_id = ? FOR UPDATE');
        $lockStmt->bind_param('i', $internalUserId);
        $lockStmt->execute();
        $coinRow = $lockStmt->get_result()->fetch_assoc();
        $lockStmt->close();

        $currentGold = $coinRow ? (float)$coinRow['gold_coins'] : 0.0;

        if ($currentGold >= $goldToDeduct) {
            $actualDeducted = $goldToDeduct;
            $newGold = $currentGold - $goldToDeduct;
        } else {
            $actualDeducted = $currentGold;
            $newGold = 0.0;
            $goldShortfall = true;
        }

        $updStmt = $conn->prepare('UPDATE user_coins SET gold_coins = ?, updated_at = NOW() WHERE user_id = ?');
        $updStmt->bind_param('di', $newGold, $internalUserId);
        $updStmt->execute();
        $updStmt->close();

        user_wallet_sync_users_gold($conn, $internalUserId, $newGold);

        // Record negative transaction for refund
        $desc = sprintf('Refund Play Purchase (%s): -%d gold', $productId, $actualDeducted);
        $txStmt = $conn->prepare('
            INSERT INTO coin_transactions (sender_id, receiver_id, gold_coins_sent, transaction_type, description, created_at)
            VALUES (?, ?, ?, "admin_refund", ?, NOW())
        ');
        if ($txStmt) {
            $txStmt->bind_param('iids', $internalUserId, $internalUserId, $actualDeducted, $desc);
            $txStmt->execute();
            $txStmt->close();
        }

        $conn->commit();
    } catch (Throwable $e) {
        if ($conn->in_transaction) {
            $conn->rollback();
        }
        echo json_encode(['success' => false, 'message' => 'Database error during gold deduction: ' . $e->getMessage()]);
        exit;
    }
} else {
    // We are not debiting gold, so newGold is just current balance
    $liveBal = user_wallet_live_balances($conn, $internalUserId);
    $newGold = (float)$liveBal['gold_coins'];
}

// 3. Update play_iap_orders
$adminId = (int)$admin['id'];
$shortfallInt = $goldShortfall ? 1 : 0;
$playRespJson = json_encode($playResponseData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

$updOrder = $conn->prepare("UPDATE play_iap_orders SET status = 'refunded', refunded_at = NOW(), refunded_by_admin_id = ?, refund_reason = ?, gold_debited = ?, gold_shortfall = ?, play_refund_response = ?, updated_at = NOW() WHERE id = ?");
if ($updOrder) {
    $updOrder->bind_param("isiisi", $adminId, $reason, $actualDeducted, $shortfallInt, $playRespJson, $rowId);
    $updOrder->execute();
    $updOrder->close();
}

// 4. Audit
$auditPayload = json_encode([
    'method' => 'admin_play_payment_refund',
    'debit_gold' => $debitGold,
    'revoke' => $revoke,
    'play_refunded' => $playRefunded,
    'actual_deducted' => $actualDeducted,
    'gold_shortfall' => $goldShortfall,
    'reason' => $reason,
    'ip' => $_SERVER['REMOTE_ADDR'] ?? ''
], JSON_UNESCAPED_UNICODE);
$auditStmt = $conn->prepare("INSERT INTO admin_play_payment_audit (admin_user_id, action, order_row_id, purchase_token, payload) VALUES (?, 'refund', ?, ?, ?)");
if ($auditStmt) {
    $auditStmt->bind_param("iiss", $adminId, $rowId, $pToken, $auditPayload);
    $auditStmt->execute();
    $auditStmt->close();
}

echo json_encode([
    'success' => true,
    'already_refunded' => false,
    'play_refunded' => $playRefunded,
    'gold_debited' => $actualDeducted,
    'gold_shortfall' => $goldShortfall,
    'gold_coins' => $newGold,
    'status' => 'refunded',
    'status_label' => 'Refunded',
    'message' => 'Refund complete'
], JSON_UNESCAPED_UNICODE);
