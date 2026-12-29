<?php
/**
 * GET ALL HOST-TO-MERCHANT TRANSACTIONS API
 * Retrieves all transactions where hosts/agency owners sent coins to merchants
 * Endpoint: get_host_to_merchant_transactions.php
 * Method: GET
 * Parameters: 
 *   - [host_id] - optional, filter by specific host
 *   - [merchant_id] - optional, filter by specific merchant
 *   - [start_date] - optional, filter from date (YYYY-MM-DD)
 *   - [end_date] - optional, filter to date (YYYY-MM-DD)
 *   - [limit] - optional, limit results (default: 100)
 *   - [offset] - optional, for pagination (default: 0)
 * 
 * Returns:
 * - All transactions with host and merchant details
 * - Total counts and pagination info
 */

include 'config.php';
header('Content-Type: application/json');

// ✅ Token validation
$headers = apache_request_headers();
$token = $headers['Authorization'] ?? '';

if ($token !== "Bearer $API_TOKEN") {
    echo json_encode(["status" => "error", "message" => "Unauthorized access"]);
    exit;
}

try {
    // Get query parameters
    $host_id = isset($_GET['host_id']) ? intval($_GET['host_id']) : 0;
    $merchant_id = isset($_GET['merchant_id']) ? intval($_GET['merchant_id']) : 0;
    $start_date = isset($_GET['start_date']) ? $_GET['start_date'] : '';
    $end_date = isset($_GET['end_date']) ? $_GET['end_date'] : '';
    $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 100;
    $offset = isset($_GET['offset']) ? intval($_GET['offset']) : 0;
    
    // Validate limit
    if ($limit > 500) $limit = 500;
    if ($limit < 1) $limit = 100;
    
    // Build WHERE clause
    $where_conditions = [];
    $params = [];
    $param_types = '';
    
    // Host filter
    if ($host_id > 0) {
        $where_conditions[] = "act.admin_id = ?";
        $params[] = $host_id;
        $param_types .= 'i';
    }
    
    // Merchant filter
    if ($merchant_id > 0) {
        $where_conditions[] = "act.user_id = ?";
        $params[] = $merchant_id;
        $param_types .= 'i';
    }
    
    // Date range filters
    if (!empty($start_date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date)) {
        $where_conditions[] = "DATE(act.created_at) >= ?";
        $params[] = $start_date;
        $param_types .= 's';
    }
    
    if (!empty($end_date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date)) {
        $where_conditions[] = "DATE(act.created_at) <= ?";
        $params[] = $end_date;
        $param_types .= 's';
    }
    
    // Only get host-to-merchant transactions (where admin_id is not NULL and is not system admin)
    $where_conditions[] = "act.admin_id IS NOT NULL AND act.admin_id != 0";
    
    // Combine WHERE conditions
    $where_clause = '';
    if (!empty($where_conditions)) {
        $where_clause = 'WHERE ' . implode(' AND ', $where_conditions);
    }
    
    // Get total count for pagination
    $count_query = "
        SELECT COUNT(*) as total_count
        FROM admin_coin_transactions act
        $where_clause
    ";
    
    $stmt = $conn->prepare($count_query);
    if (!empty($params)) {
        $stmt->bind_param($param_types, ...$params);
    }
    $stmt->execute();
    $count_result = $stmt->get_result();
    $total_count = $count_result->fetch_assoc()['total_count'];
    
    // Get transactions with host and merchant details
    $query = "
        SELECT 
            act.id as transaction_id,
            act.admin_id as host_id,
            h.username as host_username,
            h.host as is_host,
            act.user_id as merchant_id,
            m.username as merchant_username,
            m.merchant as is_merchant,
            act.operation,
            act.gold_coins,
            act.diamond_coins,
            act.reason,
            act.created_at as transaction_date,
            -- Check if also recorded in coin_transactions
            (
                SELECT COUNT(*) 
                FROM coin_transactions ct 
                WHERE ct.sender_id = act.admin_id 
                AND ct.receiver_id = act.user_id 
                AND DATE(ct.created_at) = DATE(act.created_at)
                AND ct.gold_coins_sent = act.gold_coins
                LIMIT 1
            ) as also_in_coin_transactions,
            -- Agency info if host owns an agency
            ag.agency_name,
            ag.agency_code
        FROM admin_coin_transactions act
        LEFT JOIN users h ON act.admin_id = h.id
        LEFT JOIN users m ON act.user_id = m.id
        LEFT JOIN agencies ag ON act.admin_id = ag.user_id
        $where_clause
        ORDER BY act.created_at DESC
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
    $total_gold = 0;
    $total_diamond = 0;
    
    while ($row = $result->fetch_assoc()) {
        $transactions[] = $row;
        $total_gold += floatval($row['gold_coins']);
        $total_diamond += floatval($row['diamond_coins']);
    }
    
    // Get top hosts by total sent
    $top_hosts_query = "
        SELECT 
            act.admin_id as host_id,
            h.username as host_username,
            COUNT(*) as transaction_count,
            SUM(act.gold_coins) as total_gold_sent,
            SUM(act.diamond_coins) as total_diamond_sent
        FROM admin_coin_transactions act
        LEFT JOIN users h ON act.admin_id = h.id
        WHERE act.admin_id IS NOT NULL AND act.admin_id != 0
        GROUP BY act.admin_id, h.username
        ORDER BY total_gold_sent + total_diamond_sent DESC
        LIMIT 10
    ";
    
    $top_hosts_result = $conn->query($top_hosts_query);
    $top_hosts = [];
    while ($row = $top_hosts_result->fetch_assoc()) {
        $top_hosts[] = $row;
    }
    
    // Get top merchants by total received
    $top_merchants_query = "
        SELECT 
            act.user_id as merchant_id,
            m.username as merchant_username,
            COUNT(*) as transaction_count,
            SUM(act.gold_coins) as total_gold_received,
            SUM(act.diamond_coins) as total_diamond_received
        FROM admin_coin_transactions act
        LEFT JOIN users m ON act.user_id = m.id
        WHERE act.admin_id IS NOT NULL AND act.admin_id != 0
        GROUP BY act.user_id, m.username
        ORDER BY total_gold_received + total_diamond_received DESC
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
        "message" => "Host-to-merchant transactions retrieved successfully",
        "summary" => [
            "total_transactions" => $total_count,
            "total_gold_coins_sent" => $total_gold,
            "total_diamond_coins_sent" => $total_diamond,
            "current_page_transactions" => count($transactions),
            "pagination" => [
                "limit" => $limit,
                "offset" => $offset,
                "has_more" => ($offset + count($transactions)) < $total_count
            ]
        ],
        "filters_applied" => [
            "host_id" => $host_id > 0 ? $host_id : null,
            "merchant_id" => $merchant_id > 0 ? $merchant_id : null,
            "start_date" => $start_date ?: null,
            "end_date" => $end_date ?: null
        ],
        "top_stats" => [
            "top_hosts_by_sent" => $top_hosts,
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











