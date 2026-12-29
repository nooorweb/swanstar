<?php
/**
 * Simple User Coin Summary API
 * Returns:
 * 1. Where coins are used (Gifts, Games, Lucky Spins, User Transfers)
 * 2. Coins added by Coin Seller
 * 3. Coins added by Admin
 * Shows data in both Diamond and Gold.
 */

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
include __DIR__ . '/config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$rawUserRef = trim($_GET['user_id'] ?? $_POST['user_id'] ?? '');

$user_id = 0;
if (function_exists('unique_id_resolve_user_id')) {
    $user_id = unique_id_resolve_user_id($conn, $rawUserRef);
} else {
    // Basic fallback if helper not present
    $stmt = $conn->prepare("SELECT id FROM users WHERE id = ? OR unique_user_id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("ss", $rawUserRef, $rawUserRef);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) $user_id = (int)$row['id'];
    }
}

if ($user_id <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'User not found or invalid user_id']);
    exit;
}

$from_date = trim($_GET['from_date'] ?? $_POST['from_date'] ?? '');
$to_date = trim($_GET['to_date'] ?? $_POST['to_date'] ?? '');
$date_sql = "";
$params = [$user_id];
$types = "i";

if ($from_date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from_date)) {
    $date_sql .= " AND created_at >= ?";
    $types .= "s";
    $params[] = $from_date . " 00:00:00";
}
if ($to_date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to_date)) {
    $date_sql .= " AND created_at <= ?";
    $types .= "s";
    $params[] = $to_date . " 23:59:59";
}

// Helper to run query and get single value sum
function get_sum($conn, $sql, $types, $params, $col = 'total') {
    $stmt = $conn->prepare($sql);
    if (!$stmt) return 0.0;
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (float)($row[$col] ?? 0);
}

// Helper to run query and get multiple sums
function get_sums($conn, $sql, $types, $params) {
    $stmt = $conn->prepare($sql);
    if (!$stmt) return [];
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: [];
}

// 1. Where coins are used (Gold Spent)
$used_gifts = get_sum($conn, "SELECT SUM(gift_price * GREATEST(COALESCE(quantity, 1), 1)) AS total FROM gift_transactions WHERE sender_id = ? $date_sql", $types, $params);
$used_games = get_sum($conn, "SELECT SUM(ABS(coins_change)) AS total FROM game_transactions WHERE user_id = ? AND coins_change < 0 $date_sql", $types, $params);
$used_lucky = get_sum($conn, "SELECT SUM(gift_price) AS total FROM lucky_gift_spins WHERE sender_id = ? " . str_replace("created_at", "spin_date", $date_sql), $types, $params);
$used_user_transfers = get_sum($conn, "SELECT SUM(gold_coins_sent) AS total FROM coin_transactions WHERE sender_id = ? AND transaction_type = 'user_to_user' $date_sql", $types, $params);

// 2. Added by Coin Seller (Gold & Diamond)
$seller_added = get_sums($conn, "SELECT SUM(gold_coins_sent) as gold, SUM(diamond_coins_received) as diamond FROM coin_transactions WHERE receiver_id = ? AND transaction_type = 'merchant_to_user' $date_sql", $types, $params);
$seller_gold = (float)($seller_added['gold'] ?? 0);
$seller_diamond = (float)($seller_added['diamond'] ?? 0);

// 3. Added by Admin (Gold & Diamond)
$admin_gold = 0.0;
$admin_diamond = 0.0;
$has_admin_table = $conn->query("SHOW TABLES LIKE 'admin_coin_transactions'")->num_rows > 0;
if ($has_admin_table) {
    $admin_sums = get_sums($conn, "SELECT SUM(gold_coins) as gold, SUM(diamond_coins) as diamond FROM admin_coin_transactions WHERE user_id = ? AND (operation IN ('add', 'credit') OR action IN ('add', 'credit')) $date_sql", $types, $params);
    $admin_gold += (float)($admin_sums['gold'] ?? 0);
    $admin_diamond += (float)($admin_sums['diamond'] ?? 0);
}
// Admin can also use coin_transactions (admin_to_user / admin_to_merchant)
$admin_tx_sums = get_sums($conn, "SELECT SUM(gold_coins_sent) as gold, SUM(diamond_coins_received) as diamond FROM coin_transactions WHERE receiver_id = ? AND transaction_type LIKE '%admin%' $date_sql", $types, $params);
$admin_gold += (float)($admin_tx_sums['gold'] ?? 0);
$admin_diamond += (float)($admin_tx_sums['diamond'] ?? 0);

// Fetch current balances
$bal = get_sums($conn, "SELECT gold_coins, diamond_coins FROM user_coins WHERE user_id = ? LIMIT 1", "i", [$user_id]);

echo json_encode([
    'status' => 'success',
    'data' => [
        'user_id' => $user_id,
        'current_balance' => [
            'gold' => (float)($bal['gold_coins'] ?? 0),
            'diamond' => (float)($bal['diamond_coins'] ?? 0),
        ],
        'used_coins_gold' => [
            'gifts' => $used_gifts,
            'games' => $used_games,
            'lucky_spins' => $used_lucky,
            'transfers_to_users' => $used_user_transfers,
            'total_used_gold' => $used_gifts + $used_games + $used_lucky + $used_user_transfers
        ],
        'added_coins' => [
            'by_coin_seller' => [
                'gold' => $seller_gold,
                'diamond' => $seller_diamond
            ],
            'by_admin' => [
                'gold' => $admin_gold,
                'diamond' => $admin_diamond
            ]
        ]
    ]
]);
