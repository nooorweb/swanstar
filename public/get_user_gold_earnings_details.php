<?php
/**
 * GET USER GOLD COINS EARNINGS DETAILS API
 * Endpoint: get_user_gold_earnings_details.php
 * Method: GET/POST
 * 
 * Parameters:
 *   - user_id (required): User ID to get earnings for
 *   - period (optional): 'daily', 'weekly', 'monthly', or 'all' (default: 'all')
 *   - from_date (optional): Start date (YYYY-MM-DD)
 *   - to_date (optional): End date (YYYY-MM-DD)
 *   - limit (optional): Number of records to return (default: 1000)
 *   - offset (optional): Offset for pagination (default: 0)
 * 
 * Returns detailed transaction list with timestamps
 * 
 * Only includes merchant_to_user transactions (excludes lucky gift wins and other types)
 */

include 'config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

// Read and parse input
$content_type = $_SERVER['CONTENT_TYPE'] ?? '';
$raw_input = file_get_contents('php://input');
$json_input = null;

if (strpos($content_type, 'application/json') !== false || strpos($content_type, 'text/json') !== false) {
    if (!empty($raw_input)) {
        $json_input = json_decode($raw_input, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $json_input = null;
        }
    }
}

function getParam($key, $default = null) {
    global $json_input;
    if ($json_input !== null && isset($json_input[$key])) {
        return $json_input[$key];
    }
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}

// Get parameters
$user_id = getParam('user_id');
$period = getParam('period', 'all'); // daily, weekly, monthly, all
$from_date = getParam('from_date');
$to_date = getParam('to_date');
$limit = intval(getParam('limit', 1000));
$offset = intval(getParam('offset', 0));

if (empty($user_id) || !is_numeric($user_id)) {
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "message" => "Valid user_id is required"
    ]);
    exit;
}

$user_id = intval($user_id);

try {
    $transactions = [];
    $where_conditions = ["receiver_id = ?", "gold_coins_sent > 0", "transaction_type = 'merchant_to_user'"];
    $params = [$user_id];
    $param_types = "i";
    
    // Build date filter based on period
    if ($period === 'daily') {
        $where_conditions[] = "DATE(created_at) = CURDATE()";
    } elseif ($period === 'weekly') {
        $where_conditions[] = "YEARWEEK(created_at, 1) = YEARWEEK(CURDATE(), 1)";
    } elseif ($period === 'monthly') {
        $where_conditions[] = "YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE())";
    }
    
    // Custom date range
    if (!empty($from_date)) {
        $where_conditions[] = "DATE(created_at) >= ?";
        $params[] = $from_date;
        $param_types .= "s";
    }
    if (!empty($to_date)) {
        $where_conditions[] = "DATE(created_at) <= ?";
        $params[] = $to_date;
        $param_types .= "s";
    }
    
    $where_clause = implode(" AND ", $where_conditions);
    
    // Get transactions from coin_transactions
    $transactions_query = "
        SELECT 
            id,
            sender_id,
            receiver_id,
            gold_coins_sent as coins_earned,
            diamond_coins_received,
            transaction_type,
            description,
            created_at as transaction_time,
            'transaction' as source
        FROM coin_transactions
        WHERE {$where_clause}
        ORDER BY created_at DESC
        LIMIT ? OFFSET ?
    ";
    
    $params[] = $limit;
    $params[] = $offset;
    $param_types .= "ii";
    
    $stmt = $conn->prepare($transactions_query);
    if (!$stmt) {
        throw new Exception("Prepare failed: " . $conn->error);
    }
    
    $stmt->bind_param($param_types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $transactions[] = [
            'id' => $row['id'],
            'source' => 'coin_transaction',
            'coins_earned' => floatval($row['coins_earned']),
            'transaction_type' => $row['transaction_type'],
            'description' => $row['description'],
            'transaction_time' => $row['transaction_time'],
            'sender_id' => $row['sender_id'],
            'receiver_id' => $row['receiver_id']
        ];
    }
    $stmt->close();
    
    // Sort transactions by time (most recent first)
    usort($transactions, function($a, $b) {
        return strtotime($b['transaction_time']) - strtotime($a['transaction_time']);
    });
    
    // Limit results
    $transactions = array_slice($transactions, 0, $limit);
    
    // Get total count for pagination (merchant_to_user only)
    $count_where = ["receiver_id = ?", "gold_coins_sent > 0", "transaction_type = 'merchant_to_user'"];
    $count_params = [$user_id];
    $count_types = "i";
    
    if ($period === 'daily') {
        $count_where[] = "DATE(created_at) = CURDATE()";
    } elseif ($period === 'weekly') {
        $count_where[] = "YEARWEEK(created_at, 1) = YEARWEEK(CURDATE(), 1)";
    } elseif ($period === 'monthly') {
        $count_where[] = "YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE())";
    }
    
    if (!empty($from_date)) {
        $count_where[] = "DATE(created_at) >= ?";
        $count_params[] = $from_date;
        $count_types .= "s";
    }
    if (!empty($to_date)) {
        $count_where[] = "DATE(created_at) <= ?";
        $count_params[] = $to_date;
        $count_types .= "s";
    }
    
    $count_where_clause = implode(" AND ", $count_where);
    $count_query = "SELECT COUNT(*) as total FROM coin_transactions WHERE {$count_where_clause}";
    
    $count_stmt = $conn->prepare($count_query);
    $count_stmt->bind_param($count_types, ...$count_params);
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    $total_count = $count_result->fetch_assoc()['total'] ?? 0;
    $count_stmt->close();
    
    echo json_encode([
        "status" => "success",
        "user_id" => $user_id,
        "period" => $period,
        "total_count" => intval($total_count),
        "returned_count" => count($transactions),
        "transactions" => $transactions
    ], JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "An error occurred while fetching earnings details",
        "error_details" => $e->getMessage()
    ]);
}
