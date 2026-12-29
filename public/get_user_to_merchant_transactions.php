<?php
/**
 * GET ALL USER-TO-MERCHANT DIAMOND TRANSACTIONS API
 * Retrieves all transactions where users sent diamond coins to merchants
 * Endpoint: get_user_to_merchant_transactions.php
 * Method: GET
 * Parameters: 
 *   - [user_id] - optional, filter by specific user
 *   - [merchant_id] - optional, filter by specific merchant
 *   - [start_date] - optional, filter from date (YYYY-MM-DD)
 *   - [end_date] - optional, filter to date (YYYY-MM-DD)
 *   - [limit] - optional, limit results (default: 100)
 *   - [offset] - optional, for pagination (default: 0)
 * 
 * Returns:
 * - All user-to-merchant transactions with user and merchant details
 * - Total counts and pagination info
 */

include 'config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Only allow GET method
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        "status" => "error",
        "message" => "Method not allowed. Use GET."
    ]);
    exit;
}

try {
    // Get query parameters
    $user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;
    $merchant_id = isset($_GET['merchant_id']) ? intval($_GET['merchant_id']) : 0;
    $start_date = isset($_GET['start_date']) ? $_GET['start_date'] : '';
    $end_date = isset($_GET['end_date']) ? $_GET['end_date'] : '';
    $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 100;
    $offset = isset($_GET['offset']) ? intval($_GET['offset']) : 0;
    
    // Validate limit
    if ($limit > 500) $limit = 500;
    if ($limit < 1) $limit = 100;
    
    // Build WHERE clause
    $where_conditions = ["ct.transaction_type = 'user_to_merchant'"];
    $params = [];
    $param_types = '';
    
    // User filter
    if ($user_id > 0) {
        $where_conditions[] = "ct.sender_id = ?";
        $params[] = $user_id;
        $param_types .= 'i';
    }
    
    // Merchant filter
    if ($merchant_id > 0) {
        $where_conditions[] = "ct.receiver_id = ?";
        $params[] = $merchant_id;
        $param_types .= 'i';
    }
    
    // Date range filters
    if (!empty($start_date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date)) {
        $where_conditions[] = "DATE(ct.created_at) >= ?";
        $params[] = $start_date;
        $param_types .= 's';
    }
    
    if (!empty($end_date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date)) {
        $where_conditions[] = "DATE(ct.created_at) <= ?";
        $params[] = $end_date;
        $param_types .= 's';
    }
    
    // Combine WHERE conditions
    $where_clause = 'WHERE ' . implode(' AND ', $where_conditions);
    
    // Get total count for pagination
    $count_query = "
        SELECT COUNT(*) as total_count
        FROM coin_transactions ct
        $where_clause
    ";
    
    $stmt = $conn->prepare($count_query);
    if (!empty($params)) {
        $stmt->bind_param($param_types, ...$params);
    }
    $stmt->execute();
    $count_result = $stmt->get_result();
    $total_count = $count_result->fetch_assoc()['total_count'];
    
    // Get transactions with user and merchant details
    $query = "
        SELECT 
            ct.id as transaction_id,
            ct.sender_id as user_id,
            u.username as user_username,
            u.email as user_email,
            u.country as user_country,
            u.merchant as user_is_merchant,
            ct.receiver_id as merchant_id,
            m.username as merchant_username,
            m.email as merchant_email,
            m.country as merchant_country,
            m.merchant as merchant_is_merchant,
            ct.gold_coins_sent,
            ct.diamond_coins_received as diamond_coins_sent,
            ct.transaction_type,
            ct.created_at as transaction_date
        FROM coin_transactions ct
        LEFT JOIN users u ON ct.sender_id = u.id
        LEFT JOIN users m ON ct.receiver_id = m.id
        $where_clause
        ORDER BY ct.created_at DESC
        LIMIT ? OFFSET ?
    ";
    
    // Add limit and offset to params
    $params[] = $limit;
    $params[] = $offset;
    $param_types .= 'ii';
    
    $stmt = $conn->prepare($query);
    if (!empty($params)) {
        $stmt->bind_param($param_types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    
    $transactions = [];
    $total_diamond = 0;
    $total_gold = 0;
    
    while ($row = $result->fetch_assoc()) {
        $transactions[] = $row;
        $total_diamond += floatval($row['diamond_coins_sent']);
        $total_gold += floatval($row['gold_coins_sent']);
    }
    
    // Get top users by total sent
    $top_users_query = "
        SELECT 
            ct.sender_id as user_id,
            u.username as user_username,
            COUNT(*) as transaction_count,
            SUM(ct.diamond_coins_received) as total_diamond_sent
        FROM coin_transactions ct
        LEFT JOIN users u ON ct.sender_id = u.id
        WHERE ct.transaction_type = 'user_to_merchant'
        GROUP BY ct.sender_id, u.username
        ORDER BY total_diamond_sent DESC
        LIMIT 10
    ";
    
    $top_users_result = $conn->query($top_users_query);
    $top_users = [];
    while ($row = $top_users_result->fetch_assoc()) {
        $top_users[] = $row;
    }
    
    // Get top merchants by total received
    $top_merchants_query = "
        SELECT 
            ct.receiver_id as merchant_id,
            m.username as merchant_username,
            COUNT(*) as transaction_count,
            SUM(ct.diamond_coins_received) as total_diamond_received,
            SUM(ct.gold_coins_sent) as total_gold_received
        FROM coin_transactions ct
        LEFT JOIN users m ON ct.receiver_id = m.id
        WHERE ct.transaction_type = 'user_to_merchant'
        GROUP BY ct.receiver_id, m.username
        ORDER BY total_diamond_received DESC
        LIMIT 10
    ";
    
    $top_merchants_result = $conn->query($top_merchants_query);
    $top_merchants = [];
    while ($row = $top_merchants_result->fetch_assoc()) {
        $top_merchants[] = $row;
    }
    
    // Prepare response
    $response = [
        "status" => "success",
        "message" => "User-to-merchant transactions retrieved successfully",
        "summary" => [
            "total_transactions" => $total_count,
            "total_diamond_coins_sent" => $total_diamond,
            "total_gold_coins_received" => $total_gold,
            "current_page_transactions" => count($transactions),
            "pagination" => [
                "limit" => $limit,
                "offset" => $offset,
                "has_more" => ($offset + count($transactions)) < $total_count
            ]
        ],
        "filters_applied" => [
            "user_id" => $user_id > 0 ? $user_id : null,
            "merchant_id" => $merchant_id > 0 ? $merchant_id : null,
            "start_date" => $start_date ?: null,
            "end_date" => $end_date ?: null
        ],
        "top_stats" => [
            "top_users_by_sent" => $top_users,
            "top_merchants_by_received" => $top_merchants
        ],
        "transactions" => $transactions
    ];
    
    echo json_encode($response);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>
