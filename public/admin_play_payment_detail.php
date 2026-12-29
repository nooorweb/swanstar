<?php
/**
 * Admin APIs — Play coin payment detail
 * Endpoint: POST https://swanstarvoice.online/admin_play_payment_detail.php
 */
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/admin_play_payment_auth.php';
require_once __DIR__ . '/google_play_purchase_helper.php';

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
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    echo json_encode(['success' => false, 'message' => 'order not found']);
    exit;
}

$catalog = play_iap_product_display();

$pid = $row['product_id'];
$cat = $catalog[$pid] ?? ['gold' => (int)$row['coins_credited'], 'usd' => 0, 'label' => 'Unknown Pack'];

$statusLabel = 'Unknown';
switch ($row['status']) {
    case 'credited': $statusLabel = 'Paid'; break;
    case 'refunded': $statusLabel = 'Refunded'; break;
    case 'refund_pending': $statusLabel = 'Refund in progress'; break;
    case 'failed': $statusLabel = 'Failed'; break;
}

$canRefund = ($row['status'] === 'credited' && (int)$row['coins_credited'] > 0);

$googlePayload = [];
if (!empty($row['google_payload'])) {
    $googlePayload = json_decode((string)$row['google_payload'], true) ?: [];
}

$playRefundResponse = [];
if (!empty($row['play_refund_response'])) {
    $playRefundResponse = json_decode((string)$row['play_refund_response'], true) ?: [];
}

$order = [
    'id' => (int)$row['id'],
    'created_at' => $row['created_at'],
    'user_id' => (int)$row['user_id'],
    'display_user_id' => $row['display_user_id'] ?: (string)$row['user_id'],
    'user_nickname' => (string)$row['user_nickname_snapshot'],
    'product_id' => $pid,
    'product_label' => $cat['label'],
    'gold_coins' => (int)$row['coins_credited'],
    'play_price_usd' => (float)$cat['usd'],
    'order_id' => (string)$row['order_id'],
    'purchase_token' => $row['purchase_token'], // Full token for admin
    'package_name' => (string)$row['package_name'],
    'status' => $row['status'],
    'status_label' => $statusLabel,
    'already_credited' => ($row['status'] === 'credited' || $row['status'] === 'refunded'),
    'refunded_at' => $row['refunded_at'],
    'refunded_by_admin_id' => $row['refunded_by_admin_id'] ? (int)$row['refunded_by_admin_id'] : null,
    'refund_reason' => $row['refund_reason'],
    'can_refund' => $canRefund,
    
    // Details
    'google_purchase_state' => $googlePayload['purchaseState'] ?? null,
    'refund_gold_debited' => (int)$row['gold_debited'],
    'gold_shortfall' => (int)$row['gold_shortfall'] === 1,
    'play_refund_response' => $playRefundResponse,
    'notes' => ''
];

// Log audit
$adminId = (int)$admin['id'];
$rowId = (int)$row['id'];
$pToken = $row['purchase_token'];
$auditPayload = json_encode(['method' => 'admin_play_payment_detail', 'ip' => $_SERVER['REMOTE_ADDR'] ?? '']);
$auditStmt = $conn->prepare("INSERT INTO admin_play_payment_audit (admin_user_id, action, order_row_id, purchase_token, payload) VALUES (?, 'view_detail', ?, ?, ?)");
if ($auditStmt) {
    $auditStmt->bind_param("iiss", $adminId, $rowId, $pToken, $auditPayload);
    $auditStmt->execute();
    $auditStmt->close();
}

echo json_encode([
    'success' => true,
    'order' => $order
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
