<?php
/**
 * Admin APIs — Play coin payments (list)
 * Endpoint: POST https://swanstarvoice.online/admin_play_payments_list.php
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

$page = max(1, (int)($req['page'] ?? 1));
$perPage = max(1, min(50, (int)($req['per_page'] ?? 20)));
$offset = ($page - 1) * $perPage;

$where = ["1=1"];
$params = [];
$types = "";

if (!empty($req['user_id'])) {
    $where[] = "user_id = ?";
    $params[] = (int)$req['user_id'];
    $types .= "i";
}
if (!empty($req['unique_user_id'])) {
    $where[] = "display_user_id = ?";
    $params[] = (string)$req['unique_user_id'];
    $types .= "s";
}
if (!empty($req['product_id'])) {
    $where[] = "product_id = ?";
    $params[] = (string)$req['product_id'];
    $types .= "s";
}
if (!empty($req['status'])) {
    $where[] = "status = ?";
    $params[] = (string)$req['status'];
    $types .= "s";
}
if (!empty($req['date_from'])) {
    $where[] = "created_at >= ?";
    $params[] = (string)$req['date_from'] . ' 00:00:00';
    $types .= "s";
}
if (!empty($req['date_to'])) {
    $where[] = "created_at <= ?";
    $params[] = (string)$req['date_to'] . ' 23:59:59';
    $types .= "s";
}
if (!empty($req['search'])) {
    $search = "%" . trim((string)$req['search']) . "%";
    $where[] = "(order_id LIKE ? OR purchase_token LIKE ? OR display_user_id LIKE ? OR user_nickname_snapshot LIKE ?)";
    array_push($params, $search, $search, $search, $search);
    $types .= "ssss";
}

$whereClause = implode(" AND ", $where);

// Summaries
$summarySql = "SELECT 
    COUNT(*) as total_orders,
    SUM(IF(status='credited', 1, 0)) as credited_count,
    SUM(IF(status='refunded', 1, 0)) as refunded_count,
    SUM(IF(status='failed', 1, 0)) as failed_count,
    SUM(IF(status='credited', coins_credited, 0)) as gold_credited_total,
    SUM(IF(status='refunded', gold_debited, 0)) as gold_refunded_total
    FROM play_iap_orders WHERE $whereClause";

$summary = [
    'total_orders' => 0,
    'credited_count' => 0,
    'refunded_count' => 0,
    'failed_count' => 0,
    'gold_credited_total' => 0,
    'gold_refunded_total' => 0
];

$stmt = $conn->prepare($summarySql);
if ($stmt) {
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($res) {
        $summary = [
            'total_orders' => (int)$res['total_orders'],
            'credited_count' => (int)$res['credited_count'],
            'refunded_count' => (int)$res['refunded_count'],
            'failed_count' => (int)$res['failed_count'],
            'gold_credited_total' => (int)$res['gold_credited_total'],
            'gold_refunded_total' => (int)$res['gold_refunded_total']
        ];
    }
}

$totalPages = max(1, ceil($summary['total_orders'] / $perPage));

$catalog = play_iap_product_display();

$orders = [];
$listSql = "SELECT id, created_at, user_id, display_user_id, user_nickname_snapshot, product_id, 
            coins_credited, order_id, purchase_token, package_name, status, refunded_at, 
            refunded_by_admin_id, gold_debited
            FROM play_iap_orders 
            WHERE $whereClause 
            ORDER BY id DESC 
            LIMIT ? OFFSET ?";

$stmt = $conn->prepare($listSql);
if ($stmt) {
    $listParams = $params;
    $listParams[] = $perPage;
    $listParams[] = $offset;
    $listTypes = $types . "ii";
    if (!empty($listParams)) {
        $stmt->bind_param($listTypes, ...$listParams);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $pid = $row['product_id'];
        $cat = $catalog[$pid] ?? ['gold' => (int)$row['coins_credited'], 'usd' => 0, 'label' => 'Unknown Pack'];
        
        $tokenLen = strlen($row['purchase_token']);
        $maskedToken = $tokenLen > 8 ? "…" . substr($row['purchase_token'], -8) : $row['purchase_token'];

        $statusLabel = 'Unknown';
        switch ($row['status']) {
            case 'credited': $statusLabel = 'Paid'; break;
            case 'refunded': $statusLabel = 'Refunded'; break;
            case 'refund_pending': $statusLabel = 'Refund in progress'; break;
            case 'failed': $statusLabel = 'Failed'; break;
        }

        $canRefund = ($row['status'] === 'credited' && (int)$row['coins_credited'] > 0);

        $orders[] = [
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
            'purchase_token_masked' => $maskedToken,
            'package_name' => (string)$row['package_name'],
            'status' => $row['status'],
            'status_label' => $statusLabel,
            'already_credited' => ($row['status'] === 'credited' || $row['status'] === 'refunded'),
            'refunded_at' => $row['refunded_at'],
            'refunded_by_admin_id' => $row['refunded_by_admin_id'] ? (int)$row['refunded_by_admin_id'] : null,
            'can_refund' => $canRefund
        ];
    }
    $stmt->close();
}

echo json_encode([
    'success' => true,
    'summary' => $summary,
    'page' => $page,
    'per_page' => $perPage,
    'total_pages' => (int)$totalPages,
    'orders' => $orders
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
