<?php
/**
 * TRANSACTIONS BACKEND
 * Complete transaction management system with detailed reporting
 * Endpoint: transaction.php
 * Method: GET/POST
 * Parameters: action, [user_id, type, start_date, end_date, limit, offset]
 * 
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

// ✅ Input validation
$action = $_REQUEST['action'] ?? ''; // 'get_all', 'get_user', 'get_summary', 'get_daily_stats'
$user_id = isset($_REQUEST['user_id']) ? intval($_REQUEST['user_id']) : 0;
$type = $_REQUEST['type'] ?? 'all'; // 'all', 'sent', 'received'
$start_date = $_REQUEST['start_date'] ?? '';
$end_date = $_REQUEST['end_date'] ?? '';
$limit = isset($_REQUEST['limit']) ? intval($_REQUEST['limit']) : 50;
$offset = isset($_REQUEST['offset']) ? intval($_REQUEST['offset']) : 0;

// ✅ Validate required action
if (empty($action)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Action parameter is required"
    ]);
    exit;
}

// ✅ Validate action types
$valid_actions = ['get_all', 'get_user', 'get_summary', 'get_daily_stats', 'export'];
if (!in_array($action, $valid_actions)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid action. Use: get_all, get_user, get_summary, get_daily_stats, export"
    ]);
    exit;
}

try {
    switch ($action) {
        case 'get_all':
            // ✅ Get all transactions with advanced filtering
            $transaction_type = $_REQUEST['transaction_type'] ?? '';
            $min_amount = isset($_REQUEST['min_amount']) ? floatval($_REQUEST['min_amount']) : 0;
            $max_amount = isset($_REQUEST['max_amount']) ? floatval($_REQUEST['max_amount']) : 0;
            $merchant_only = isset($_REQUEST['merchant_only']) ? intval($_REQUEST['merchant_only']) : 0;
            $room_id = isset($_REQUEST['room_id']) ? intval($_REQUEST['room_id']) : 0;
            
            $query = "
                SELECT 
                    ct.*,
                    sender.id as sender_id,
                    sender.username as sender_username,
                    sender.name as sender_name,
                    sender.merchant as sender_merchant,
                    sender.country as sender_country,
                    receiver.id as receiver_id,
                    receiver.username as receiver_username,
                    receiver.name as receiver_name,
                    receiver.merchant as receiver_merchant,
                    receiver.country as receiver_country,
                    r.name as room_name,
                    r.room_code,
                    r.creator_id as room_creator_id
                FROM coin_transactions ct
                LEFT JOIN users sender ON ct.sender_id = sender.id
                LEFT JOIN users receiver ON ct.receiver_id = receiver.id
                LEFT JOIN rooms r ON ct.room_id = r.id
                WHERE 1=1
            ";
            
            $params = [];
            $types = "";
            
            if (!empty($transaction_type)) {
                $query .= " AND ct.transaction_type = ?";
                $params[] = $transaction_type;
                $types .= "s";
            }
            
            if (!empty($start_date)) {
                $query .= " AND DATE(ct.created_at) >= ?";
                $params[] = $start_date;
                $types .= "s";
            }
            
            if (!empty($end_date)) {
                $query .= " AND DATE(ct.created_at) <= ?";
                $params[] = $end_date;
                $types .= "s";
            }
            
            if ($min_amount > 0) {
                $query .= " AND (ct.gold_coins_sent >= ? OR ct.diamond_coins_received >= ?)";
                $params[] = $min_amount;
                $params[] = $min_amount;
                $types .= "dd";
            }
            
            if ($max_amount > 0) {
                $query .= " AND (ct.gold_coins_sent <= ? OR ct.diamond_coins_received <= ?)";
                $params[] = $max_amount;
                $params[] = $max_amount;
                $types .= "dd";
            }
            
            if ($merchant_only) {
                $query .= " AND (sender.merchant = 1 OR receiver.merchant = 1)";
            }
            
            if ($room_id > 0) {
                $query .= " AND ct.room_id = ?";
                $params[] = $room_id;
                $types .= "i";
            }
            
            $query .= " ORDER BY ct.created_at DESC LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
            $types .= "ii";
            
            $stmt = $conn->prepare($query);
            if (!empty($params)) {
                $stmt->bind_param($types, ...$params);
            }
            $stmt->execute();
            $result = $stmt->get_result();
            
            $transactions = [];
            $total_gold_sent = 0;
            $total_diamond_received = 0;
            
            while ($row = $result->fetch_assoc()) {
                $transactions[] = $row;
                $total_gold_sent += $row['gold_coins_sent'];
                $total_diamond_received += $row['diamond_coins_received'];
            }
            
            // Get total count and statistics
            $count_query = "SELECT COUNT(*) as total FROM coin_transactions WHERE 1=1";
            $stats_query = "
                SELECT 
                    COUNT(*) as total_transactions,
                    SUM(gold_coins_sent) as total_gold_sent,
                    SUM(diamond_coins_received) as total_diamond_received,
                    COUNT(DISTINCT sender_id) as unique_senders,
                    COUNT(DISTINCT receiver_id) as unique_receivers,
                    AVG(gold_coins_sent) as avg_gold_sent,
                    AVG(diamond_coins_received) as avg_diamond_received
                FROM coin_transactions 
                WHERE 1=1
            ";
            
            if (!empty($transaction_type)) {
                $count_query .= " AND transaction_type = '$transaction_type'";
                $stats_query .= " AND transaction_type = '$transaction_type'";
            }
            if (!empty($start_date)) {
                $count_query .= " AND DATE(created_at) >= '$start_date'";
                $stats_query .= " AND DATE(created_at) >= '$start_date'";
            }
            if (!empty($end_date)) {
                $count_query .= " AND DATE(created_at) <= '$end_date'";
                $stats_query .= " AND DATE(created_at) <= '$end_date'";
            }
            if ($merchant_only) {
                $count_query .= " AND (sender_id IN (SELECT id FROM users WHERE merchant = 1) OR receiver_id IN (SELECT id FROM users WHERE merchant = 1))";
                $stats_query .= " AND (sender_id IN (SELECT id FROM users WHERE merchant = 1) OR receiver_id IN (SELECT id FROM users WHERE merchant = 1))";
            }
            if ($room_id > 0) {
                $count_query .= " AND room_id = $room_id";
                $stats_query .= " AND room_id = $room_id";
            }
            
            $count_result = $conn->query($count_query);
            $total_count = $count_result->fetch_assoc()['total'];
            
            $stats_result = $conn->query($stats_query);
            $statistics = $stats_result->fetch_assoc();
            
            echo json_encode([
                "status" => "success",
                "message" => "Transactions retrieved successfully",
                "data" => [
                    "total_transactions" => $total_count,
                    "current_page" => floor($offset / $limit) + 1,
                    "total_pages" => ceil($total_count / $limit),
                    "total_gold_sent" => $total_gold_sent,
                    "total_diamond_received" => $total_diamond_received,
                    "statistics" => $statistics,
                    "transactions" => $transactions
                ]
            ]);
            break;

        case 'get_user':
            // ✅ Get transactions for specific user
            if ($user_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Valid user_id is required"
                ]);
                exit;
            }
            
            $query = "
                SELECT 
                    ct.*,
                    CASE 
                        WHEN ct.sender_id = ? THEN 'sent'
                        ELSE 'received'
                    END as direction,
                    CASE 
                        WHEN ct.sender_id = ? THEN receiver.username
                        ELSE sender.username
                    END as other_party,
                    CASE 
                        WHEN ct.sender_id = ? THEN receiver.merchant
                        ELSE sender.merchant
                    END as other_party_merchant,
                    r.name as room_name,
                    r.room_code
                FROM coin_transactions ct
                LEFT JOIN users sender ON ct.sender_id = sender.id
                LEFT JOIN users receiver ON ct.receiver_id = receiver.id
                LEFT JOIN rooms r ON ct.room_id = r.id
                WHERE ct.sender_id = ? OR ct.receiver_id = ?
            ";
            
            // Add type filter
            if ($type === 'sent') {
                $query .= " AND ct.sender_id = ?";
            } elseif ($type === 'received') {
                $query .= " AND ct.receiver_id = ?";
            }
            
            $query .= " ORDER BY ct.created_at DESC LIMIT ? OFFSET ?";
            
            $stmt = $conn->prepare($query);
            
            if ($type === 'all') {
                $stmt->bind_param("iiiiii", $user_id, $user_id, $user_id, $user_id, $limit, $offset);
            } elseif ($type === 'sent') {
                $stmt->bind_param("iiiiii", $user_id, $user_id, $user_id, $user_id, $user_id, $limit, $offset);
            } else { // received
                $stmt->bind_param("iiiiii", $user_id, $user_id, $user_id, $user_id, $user_id, $limit, $offset);
            }
            
            $stmt->execute();
            $result = $stmt->get_result();
            
            $transactions = [];
            $sent_total = 0;
            $received_total = 0;
            
            while ($row = $result->fetch_assoc()) {
                $transactions[] = $row;
                
                if ($row['direction'] === 'sent') {
                    $sent_total += $row['gold_coins_sent'];
                } else {
                    $received_total += $row['diamond_coins_received'];
                }
            }
            
            // Get user info and summary
            $user_query = "
                SELECT 
                    u.id, u.username, u.name, u.email, u.merchant,
                    COALESCE(uc.gold_coins, 0) as gold_coins,
                    COALESCE(uc.diamond_coins, 0) as diamond_coins
                FROM users u
                LEFT JOIN user_coins uc ON u.id = uc.user_id
                WHERE u.id = ?
            ";
            $user_stmt = $conn->prepare($user_query);
            $user_stmt->bind_param("i", $user_id);
            $user_stmt->execute();
            $user_data = $user_stmt->get_result()->fetch_assoc();
            
            // Get transaction counts
            $count_query = "SELECT COUNT(*) as total FROM coin_transactions WHERE sender_id = ? OR receiver_id = ?";
            $count_stmt = $conn->prepare($count_query);
            $count_stmt->bind_param("ii", $user_id, $user_id);
            $count_stmt->execute();
            $total_count = $count_stmt->get_result()->fetch_assoc()['total'];
            
            echo json_encode([
                "status" => "success",
                "message" => "User transactions retrieved successfully",
                "data" => [
                    "user" => $user_data,
                    "total_transactions" => $total_count,
                    "sent_total" => $sent_total,
                    "received_total" => $received_total,
                    "current_page" => floor($offset / $limit) + 1,
                    "total_pages" => ceil($total_count / $limit),
                    "transactions" => $transactions
                ]
            ]);
            break;

        case 'get_summary':
            // ✅ Get transaction summary and analytics
            $period = $_REQUEST['period'] ?? 'today'; // today, week, month, year, custom
            
            $date_condition = "";
            switch ($period) {
                case 'today':
                    $date_condition = "DATE(created_at) = CURDATE()";
                    break;
                case 'week':
                    $date_condition = "YEARWEEK(created_at) = YEARWEEK(CURDATE())";
                    break;
                case 'month':
                    $date_condition = "YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE())";
                    break;
                case 'year':
                    $date_condition = "YEAR(created_at) = YEAR(CURDATE())";
                    break;
                case 'custom':
                    if (!empty($start_date) && !empty($end_date)) {
                        $date_condition = "DATE(created_at) BETWEEN '$start_date' AND '$end_date'";
                    }
                    break;
            }
            
            // Main summary
            $summary_query = "
                SELECT 
                    COUNT(*) as total_transactions,
                    SUM(gold_coins_sent) as total_gold_sent,
                    SUM(diamond_coins_received) as total_diamond_received,
                    COUNT(DISTINCT sender_id) as unique_senders,
                    COUNT(DISTINCT receiver_id) as unique_receivers,
                    AVG(gold_coins_sent) as avg_gold_sent,
                    AVG(diamond_coins_received) as avg_diamond_received,
                    MAX(gold_coins_sent) as max_gold_sent,
                    MAX(diamond_coins_received) as max_diamond_received
                FROM coin_transactions
                " . (!empty($date_condition) ? "WHERE $date_condition" : "") . "
            ";
            
            $summary_result = $conn->query($summary_query);
            $summary = $summary_result->fetch_assoc();
            
            // Merchant vs Non-merchant breakdown
            $merchant_breakdown_query = "
                SELECT 
                    'Merchant Senders' as category,
                    COUNT(*) as count,
                    SUM(gold_coins_sent) as total_amount
                FROM coin_transactions ct
                JOIN users u ON ct.sender_id = u.id
                WHERE u.merchant = 1
                " . (!empty($date_condition) ? "AND $date_condition" : "") . "
                
                UNION ALL
                
                SELECT 
                    'Non-Merchant Senders' as category,
                    COUNT(*) as count,
                    SUM(gold_coins_sent) as total_amount
                FROM coin_transactions ct
                JOIN users u ON ct.sender_id = u.id
                WHERE u.merchant = 0
                " . (!empty($date_condition) ? "AND $date_condition" : "") . "
                
                UNION ALL
                
                SELECT 
                    'Merchant Receivers' as category,
                    COUNT(*) as count,
                    SUM(diamond_coins_received) as total_amount
                FROM coin_transactions ct
                JOIN users u ON ct.receiver_id = u.id
                WHERE u.merchant = 1
                " . (!empty($date_condition) ? "AND $date_condition" : "") . "
                
                UNION ALL
                
                SELECT 
                    'Non-Merchant Receivers' as category,
                    COUNT(*) as count,
                    SUM(diamond_coins_received) as total_amount
                FROM coin_transactions ct
                JOIN users u ON ct.receiver_id = u.id
                WHERE u.merchant = 0
                " . (!empty($date_condition) ? "AND $date_condition" : "") . "
            ";
            
            $breakdown_result = $conn->query($merchant_breakdown_query);
            $merchant_breakdown = [];
            while ($row = $breakdown_result->fetch_assoc()) {
                $merchant_breakdown[] = $row;
            }
            
            // Top senders and receivers
            $top_senders_query = "
                SELECT 
                    u.id,
                    u.username,
                    u.name,
                    u.merchant,
                    COUNT(*) as transaction_count,
                    SUM(ct.gold_coins_sent) as total_gold_sent
                FROM coin_transactions ct
                JOIN users u ON ct.sender_id = u.id
                " . (!empty($date_condition) ? "WHERE $date_condition" : "") . "
                GROUP BY u.id, u.username, u.name, u.merchant
                ORDER BY total_gold_sent DESC
                LIMIT 10
            ";
            
            $top_receivers_query = "
                SELECT 
                    u.id,
                    u.username,
                    u.name,
                    u.merchant,
                    COUNT(*) as transaction_count,
                    SUM(ct.diamond_coins_received) as total_diamond_received
                FROM coin_transactions ct
                JOIN users u ON ct.receiver_id = u.id
                " . (!empty($date_condition) ? "WHERE $date_condition" : "") . "
                GROUP BY u.id, u.username, u.name, u.merchant
                ORDER BY total_diamond_received DESC
                LIMIT 10
            ";
            
            $top_senders_result = $conn->query($top_senders_query);
            $top_senders = [];
            while ($row = $top_senders_result->fetch_assoc()) {
                $top_senders[] = $row;
            }
            
            $top_receivers_result = $conn->query($top_receivers_query);
            $top_receivers = [];
            while ($row = $top_receivers_result->fetch_assoc()) {
                $top_receivers[] = $row;
            }
            
            echo json_encode([
                "status" => "success",
                "message" => "Transaction summary retrieved successfully",
                "data" => [
                    "period" => $period,
                    "summary" => $summary,
                    "merchant_breakdown" => $merchant_breakdown,
                    "top_senders" => $top_senders,
                    "top_receivers" => $top_receivers,
                    "date_range" => [
                        "start_date" => $start_date,
                        "end_date" => $end_date
                    ]
                ]
            ]);
            break;

        case 'get_daily_stats':
            // ✅ Get daily transaction statistics for charts
            $days = isset($_REQUEST['days']) ? intval($_REQUEST['days']) : 30;
            
            $daily_stats_query = "
                SELECT 
                    DATE(created_at) as date,
                    COUNT(*) as transaction_count,
                    SUM(gold_coins_sent) as total_gold_sent,
                    SUM(diamond_coins_received) as total_diamond_received,
                    COUNT(DISTINCT sender_id) as unique_senders,
                    COUNT(DISTINCT receiver_id) as unique_receivers
                FROM coin_transactions
                WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
                GROUP BY DATE(created_at)
                ORDER BY date DESC
            ";
            
            $daily_stmt = $conn->prepare($daily_stats_query);
            $daily_stmt->bind_param("i", $days);
            $daily_stmt->execute();
            $daily_result = $daily_stmt->get_result();
            
            $daily_stats = [];
            while ($row = $daily_result->fetch_assoc()) {
                $daily_stats[] = $row;
            }
            
            // Get hourly distribution for today
            $hourly_query = "
                SELECT 
                    HOUR(created_at) as hour,
                    COUNT(*) as transaction_count,
                    SUM(gold_coins_sent) as total_gold_sent
                FROM coin_transactions
                WHERE DATE(created_at) = CURDATE()
                GROUP BY HOUR(created_at)
                ORDER BY hour
            ";
            
            $hourly_result = $conn->query($hourly_query);
            $hourly_stats = [];
            while ($row = $hourly_result->fetch_assoc()) {
                $hourly_stats[] = $row;
            }
            
            echo json_encode([
                "status" => "success",
                "message" => "Daily statistics retrieved successfully",
                "data" => [
                    "daily_stats" => $daily_stats,
                    "hourly_stats" => $hourly_stats,
                    "days_analyzed" => $days
                ]
            ]);
            break;

        case 'export':
            // ✅ Export transactions to CSV/Excel
            $export_format = $_REQUEST['format'] ?? 'json'; // json, csv
            
            $export_query = "
                SELECT 
                    ct.id,
                    ct.transaction_type,
                    ct.gold_coins_sent,
                    ct.diamond_coins_received,
                    ct.created_at,
                    sender.username as sender_username,
                    sender.merchant as sender_merchant,
                    receiver.username as receiver_username,
                    receiver.merchant as receiver_merchant,
                    r.name as room_name,
                    r.room_code
                FROM coin_transactions ct
                LEFT JOIN users sender ON ct.sender_id = sender.id
                LEFT JOIN users receiver ON ct.receiver_id = receiver.id
                LEFT JOIN rooms r ON ct.room_id = r.id
                ORDER BY ct.created_at DESC
                LIMIT 1000
            ";
            
            $export_result = $conn->query($export_query);
            $export_data = [];
            
            while ($row = $export_result->fetch_assoc()) {
                $export_data[] = $row;
            }
            
            if ($export_format === 'csv') {
                header('Content-Type: text/csv');
                header('Content-Disposition: attachment; filename="transactions_export_' . date('Y-m-d') . '.csv"');
                
                $output = fopen('php://output', 'w');
                
                // Add CSV headers
                if (!empty($export_data)) {
                    fputcsv($output, array_keys($export_data[0]));
                }
                
                // Add data rows
                foreach ($export_data as $row) {
                    fputcsv($output, $row);
                }
                
                fclose($output);
                exit;
            } else {
                echo json_encode([
                    "status" => "success",
                    "message" => "Export data retrieved successfully",
                    "data" => $export_data,
                    "total_records" => count($export_data),
                    "export_format" => $export_format
                ]);
            }
            break;
    }
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>