<?php
/**
 * Gift Transactions API
 * Shows all gift transactions from the database
 * Access via: https://yourdomain.com/gift_transactions_api.php
 */

// Set headers for JSON response
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type');

require_once __DIR__ . '/config.php';

// Handle different API endpoints
$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        handleGetRequest($conn);
        break;
    default:
        http_response_code(405);
        echo json_encode([
            'status' => 'error',
            'message' => 'Method not allowed'
        ]);
        $conn->close();
}

/**
 * Handle GET requests
 */
function handleGetRequest($conn) {
    global $conn;
    
    // Get query parameters
    $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
    $limit = isset($_GET['limit']) ? min(max(1, intval($_GET['limit'])), 100) : 50;
    $offset = ($page - 1) * $limit;
    
    $sender_id = isset($_GET['sender_id']) ? intval($_GET['sender_id']) : null;
    $receiver_id = isset($_GET['receiver_id']) ? intval($_GET['receiver_id']) : null;
    $gift_id = isset($_GET['gift_id']) ? intval($_GET['gift_id']) : null;
    $room_id = isset($_GET['room_id']) ? intval($_GET['room_id']) : null;
    $coin_type = isset($_GET['coin_type']) ? $_GET['coin_type'] : null;
    
    $start_date = isset($_GET['start_date']) ? $_GET['start_date'] : null;
    $end_date = isset($_GET['end_date']) ? $_GET['end_date'] : null;
    
    $sort_by = isset($_GET['sort_by']) ? $_GET['sort_by'] : 'gt.created_at';
    $sort_order = isset($_GET['sort_order']) && strtoupper($_GET['sort_order']) === 'ASC' ? 'ASC' : 'DESC';
    
    try {
        // Build WHERE clause
        $where_conditions = [];
        $params = [];
        $param_types = '';
        
        if ($sender_id !== null) {
            $where_conditions[] = "gt.sender_id = ?";
            $params[] = $sender_id;
            $param_types .= 'i';
        }
        
        if ($receiver_id !== null) {
            $where_conditions[] = "gt.receiver_id = ?";
            $params[] = $receiver_id;
            $param_types .= 'i';
        }
        
        if ($gift_id !== null) {
            $where_conditions[] = "gt.gift_id = ?";
            $params[] = $gift_id;
            $param_types .= 'i';
        }
        
        if ($room_id !== null) {
            $where_conditions[] = "gt.room_id = ?";
            $params[] = $room_id;
            $param_types .= 'i';
        }
        
        if ($coin_type !== null && in_array($coin_type, ['gold', 'diamond'])) {
            $where_conditions[] = "gt.coin_type = ?";
            $params[] = $coin_type;
            $param_types .= 's';
        }
        
        if ($start_date !== null) {
            $where_conditions[] = "DATE(gt.created_at) >= ?";
            $params[] = $start_date;
            $param_types .= 's';
        }
        
        if ($end_date !== null) {
            $where_conditions[] = "DATE(gt.created_at) <= ?";
            $params[] = $end_date;
            $param_types .= 's';
        }
        
        $where_clause = empty($where_conditions) ? '' : 'WHERE ' . implode(' AND ', $where_conditions);
        
        // Get total count
        $count_query = "SELECT COUNT(*) as total FROM gift_transactions gt $where_clause";
        $count_stmt = $conn->prepare($count_query);
        
        if (!empty($params)) {
            $count_stmt->bind_param($param_types, ...$params);
        }
        
        $count_stmt->execute();
        $count_result = $count_stmt->get_result();
        $total_row = $count_result->fetch_assoc();
        $total_transactions = $total_row['total'];
        $count_stmt->close();
        
        // Get transactions with details
        $query = "
            SELECT 
                gt.*,
                s.username as sender_username,
                r.username as receiver_username,
                g.gift_name,
                g.gift_image,
                rm.name as room_name
            FROM gift_transactions gt
            LEFT JOIN users s ON gt.sender_id = s.id
            LEFT JOIN users r ON gt.receiver_id = r.id
            LEFT JOIN gifts g ON gt.gift_id = g.id
            LEFT JOIN rooms rm ON gt.room_id = rm.id
            $where_clause
            ORDER BY $sort_by $sort_order
            LIMIT ? OFFSET ?
        ";
        
        $stmt = $conn->prepare($query);
        
        // Bind parameters
        $all_params = $params;
        $all_param_types = $param_types . 'ii';
        $all_params[] = $limit;
        $all_params[] = $offset;
        
        if (!empty($all_params)) {
            $stmt->bind_param($all_param_types, ...$all_params);
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        $transactions = [];
        while ($row = $result->fetch_assoc()) {
            // Format the transaction data
            $transaction = [
                'id' => (int)$row['id'],
                'transaction_id' => (int)$row['id'],
                'sender_id' => (int)$row['sender_id'],
                'sender_username' => $row['sender_username'] ?? 'Unknown',
                'receiver_id' => (int)$row['receiver_id'],
                'receiver_username' => $row['receiver_username'] ?? 'Unknown',
                'gift_id' => (int)$row['gift_id'],
                'gift_name' => $row['gift_name'] ?? 'Unknown Gift',
                'gift_image' => $row['gift_image'] ? 
                    (strpos($row['gift_image'], 'http') === 0 ? $row['gift_image'] : 'https://swanstarvoice.online/' . $row['gift_image']) : '',
                'gift_price' => (float)$row['gift_price'],
                'coin_type' => $row['coin_type'],
                'room_id' => $row['room_id'] ? (int)$row['room_id'] : null,
                'room_name' => $row['room_name'] ?? null,
                'seat_number' => $row['seat_number'] ? (int)$row['seat_number'] : null,
                'created_at' => $row['created_at'],
                'formatted_date' => date('Y-m-d H:i:s', strtotime($row['created_at'])),
                'date_only' => date('Y-m-d', strtotime($row['created_at'])),
                'time_only' => date('H:i:s', strtotime($row['created_at']))
            ];
            
            // Add message format
            $transaction['message'] = "🎁 " . $transaction['sender_username'] . 
                                      " sent a " . $transaction['gift_name'] . 
                                      " gift to " . $transaction['receiver_username'] . 
                                      "!";
            
            $transactions[] = $transaction;
        }
        
        $stmt->close();
        
        // Calculate pagination info
        $total_pages = ceil($total_transactions / $limit);
        
        // Get today's transactions count
        $today = date('Y-m-d');
        $today_stmt = $conn->prepare("
            SELECT COUNT(*) as today_count 
            FROM gift_transactions 
            WHERE DATE(created_at) = ?
        ");
        $today_stmt->bind_param("s", $today);
        $today_stmt->execute();
        $today_result = $today_stmt->get_result();
        $today_row = $today_result->fetch_assoc();
        $today_count = $today_row['today_count'];
        $today_stmt->close();
        
        // Get summary statistics
        $summary_stmt = $conn->prepare("
            SELECT 
                COUNT(*) as total_transactions,
                SUM(gift_price) as total_value,
                coin_type,
                COUNT(DISTINCT sender_id) as unique_senders,
                COUNT(DISTINCT receiver_id) as unique_receivers,
                COUNT(DISTINCT gift_id) as unique_gifts
            FROM gift_transactions
            GROUP BY coin_type
        ");
        $summary_stmt->execute();
        $summary_result = $summary_stmt->get_result();
        
        $summary = [
            'total_transactions' => $total_transactions,
            'today_transactions' => $today_count,
            'by_coin_type' => [],
            'unique_senders' => 0,
            'unique_receivers' => 0,
            'unique_gifts' => 0
        ];
        
        while ($summary_row = $summary_result->fetch_assoc()) {
            $summary['by_coin_type'][] = [
                'coin_type' => $summary_row['coin_type'],
                'count' => (int)$summary_row['total_transactions'],
                'total_value' => (float)$summary_row['total_value']
            ];
            
            $summary['unique_senders'] += (int)$summary_row['unique_senders'];
            $summary['unique_receivers'] += (int)$summary_row['unique_receivers'];
            $summary['unique_gifts'] += (int)$summary_row['unique_gifts'];
        }
        $summary_stmt->close();
        
        // Get recent transactions (last 24 hours)
        $recent_stmt = $conn->prepare("
            SELECT COUNT(*) as recent_count, SUM(gift_price) as recent_value
            FROM gift_transactions 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
        ");
        $recent_stmt->execute();
        $recent_result = $recent_stmt->get_result();
        $recent_row = $recent_result->fetch_assoc();
        $summary['last_24_hours'] = [
            'count' => (int)$recent_row['recent_count'],
            'total_value' => (float)$recent_row['recent_value']
        ];
        $recent_stmt->close();
        
        // Prepare response
        $response = [
            'status' => 'success',
            'message' => 'Gift transactions retrieved successfully',
            'data' => [
                'transactions' => $transactions,
                'pagination' => [
                    'current_page' => $page,
                    'total_pages' => $total_pages,
                    'total_transactions' => (int)$total_transactions,
                    'transactions_per_page' => $limit,
                    'has_next_page' => $page < $total_pages,
                    'has_previous_page' => $page > 1
                ],
                'filters_applied' => [
                    'sender_id' => $sender_id,
                    'receiver_id' => $receiver_id,
                    'gift_id' => $gift_id,
                    'room_id' => $room_id,
                    'coin_type' => $coin_type,
                    'start_date' => $start_date,
                    'end_date' => $end_date,
                    'sort_by' => $sort_by,
                    'sort_order' => $sort_order
                ],
                'summary' => $summary,
                'metadata' => [
                    'timestamp' => date('Y-m-d H:i:s'),
                    'server_timezone' => date_default_timezone_get(),
                    'api_version' => '1.0',
                    'total_returned' => count($transactions)
                ]
            ]
        ];
        
        echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'status' => 'error',
            'message' => 'Failed to fetch gift transactions',
            'error' => $e->getMessage()
        ]);
    }
    
    $conn->close();
}