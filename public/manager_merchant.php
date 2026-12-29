<?php
/**
 * MERCHANT MANAGEMENT BACKEND
 * Complete merchant management system with transaction history and balance tracking
 * Endpoint: manager_merchant.php
 * Method: GET/POST
 * Parameters: action, [user_id, merchant_id, admin_id, type, limit, offset]
 * 
 */

include 'config.php';
require_once __DIR__ . '/wallet_auth_helper.php';
header('Content-Type: application/json');

// ✅ Token validation (gateway)
$headers = function_exists('apache_request_headers') ? apache_request_headers() : [];
$token = $headers['Authorization'] ?? $headers['authorization'] ?? '';

if ($token !== "Bearer $API_TOKEN" && !wallet_is_admin_session()) {
    echo json_encode(["status" => "error", "message" => "Unauthorized access"]);
    exit;
}

$action = $_REQUEST['action'] ?? '';
if (in_array(strtolower((string) $action), ['add_coins', 'add', 'credit'], true)) {
    wallet_require_admin_session();
}

$user_id = isset($_REQUEST['user_id']) ? intval($_REQUEST['user_id']) : 0;
$merchant_id = isset($_REQUEST['merchant_id']) ? intval($_REQUEST['merchant_id']) : 0;
$admin_id = isset($_REQUEST['admin_id']) ? intval($_REQUEST['admin_id']) : 0;
$type = $_REQUEST['type'] ?? 'all'; // 'all', 'sent', 'received'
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
$valid_actions = ['get_merchants', 'get_merchant_details', 'get_transactions', 'get_balance', 'add_coins', 'get_user_transactions'];
if (!in_array($action, $valid_actions)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid action. Use: get_merchants, get_merchant_details, get_transactions, get_balance, add_coins, get_user_transactions"
    ]);
    exit;
}

try {
    switch ($action) {
        case 'get_merchants':
            // ✅ Get all merchants with statistics
            $search = $_REQUEST['search'] ?? '';
            $country = $_REQUEST['country'] ?? '';
            $viewer_user_id = intval($_REQUEST['viewer_user_id'] ?? $_REQUEST['user_id'] ?? 0);
            $api_token = trim($_REQUEST['api_token'] ?? '');
            $admin_country_filter = admin_country_filter();

            // Auto-detect country from viewer_user_id
            if (empty($country) && $viewer_user_id > 0) {
                $viewer_stmt = $conn->prepare("SELECT country FROM users WHERE id = ?");
                $viewer_stmt->bind_param("i", $viewer_user_id);
                $viewer_stmt->execute();
                $viewer = $viewer_stmt->get_result()->fetch_assoc();
                $viewer_stmt->close();
                if (!empty($viewer['country'])) {
                    $country = $viewer['country'];
                }
            }

            // Alternative: identify via api_token
            if (empty($country) && !empty($api_token)) {
                $token_stmt = $conn->prepare("SELECT country FROM users WHERE api_token = ?");
                $token_stmt->bind_param("s", $api_token);
                $token_stmt->execute();
                $token_user = $token_stmt->get_result()->fetch_assoc();
                $token_stmt->close();
                if (!empty($token_user['country'])) {
                    $country = $token_user['country'];
                }
            }

            // Admin country filter overrides
            if ($admin_country_filter !== null) {
                $country = $admin_country_filter;
            }

            $query = "
                SELECT 
                    u.id,
                    u.unique_user_id,
                    u.username,
                    u.name,
                    u.email,
                    u.phone,
                    u.country,
                    u.gender,
                    u.created_at,
                    u.merchant,
                    u.merchant_coins,
                    COALESCE(uc.gold_coins, 0) as gold_coins,
                    COALESCE(uc.diamond_coins, 0) as diamond_coins,
                    (SELECT COUNT(*) FROM coin_transactions WHERE sender_id = u.id) as total_sent_transactions,
                    (SELECT COUNT(*) FROM coin_transactions WHERE receiver_id = u.id) as total_received_transactions,
                    (SELECT SUM(gold_coins_sent) FROM coin_transactions WHERE sender_id = u.id) as total_gold_sent,
                    (SELECT SUM(diamond_coins_received) FROM coin_transactions WHERE receiver_id = u.id) as total_diamond_received
                FROM users u
                LEFT JOIN user_coins uc ON u.id = uc.user_id
                WHERE u.merchant = 1
            ";
            
            $params = [];
            $types = "";
            $count_query = "SELECT COUNT(*) as total FROM users u WHERE u.merchant = 1";
            
            if (!empty($search)) {
                $search_condition = " AND (u.name LIKE ? OR u.username LIKE ? OR u.email LIKE ? OR CAST(u.id AS CHAR) = ? OR u.unique_user_id = ?)";
                $query .= $search_condition;
                $count_query .= $search_condition;
                $search_term = "%$search%";
                $params[] = $search_term;
                $params[] = $search_term;
                $params[] = $search_term;
                $params[] = $search;
                $params[] = $search;
                $types .= "sssss";
            }
            
            if (!empty($country)) {
                $query .= " AND u.country = ?";
                $count_query .= " AND u.country = ?";
                $params[] = $country;
                $types .= "s";
            }
            
            $query .= " ORDER BY u.created_at DESC";
            
            // Get total count for pagination
            $count_stmt = $conn->prepare($count_query);
            if ($types !== '') {
                $count_stmt->bind_param($types, ...$params);
            }
            $count_stmt->execute();
            $count_result = $count_stmt->get_result();
            $total_count = $count_result->fetch_assoc()['total'];
            $count_stmt->close();
            
            // Add pagination
            $query .= " LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
            $types .= "ii";
            
            $stmt = $conn->prepare($query);
            if (!empty($params)) {
                $stmt->bind_param($types, ...$params);
            }
            $stmt->execute();
            $result = $stmt->get_result();
            
            $merchants = [];
            $total_gold = 0;
            $total_diamond = 0;
            
            while ($row = $result->fetch_assoc()) {
                $merchants[] = $row;
                $total_gold += $row['gold_coins'];
                $total_diamond += $row['diamond_coins'];
            }
            
            // Get statistics
            $stats_query = "
                SELECT 
                    COUNT(*) as total_merchants,
                    SUM(merchant_coins) as total_merchant_coins,
                    (SELECT COUNT(*) FROM users WHERE merchant = 0) as total_non_merchants
                FROM users 
                WHERE merchant = 1
            ";
            $stats_result = $conn->query($stats_query);
            $statistics = $stats_result->fetch_assoc();
            
            echo json_encode([
                "status" => "success",
                "message" => "Merchants retrieved successfully",
                "data" => [
                    "total_merchants" => $total_count,
                    "current_page" => floor($offset / $limit) + 1,
                    "total_pages" => ceil($total_count / $limit),
                    "total_gold_coins" => $total_gold,
                    "total_diamond_coins" => $total_diamond,
                    "statistics" => $statistics,
                    "merchants" => $merchants
                ]
            ]);
            break;

        case 'get_merchant_details':
            // ✅ Get detailed merchant information
            if ($merchant_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Valid merchant_id is required"
                ]);
                exit;
            }
            
            $query = "
                SELECT 
                    u.*,
                    COALESCE(uc.gold_coins, 0) as gold_coins,
                    COALESCE(uc.diamond_coins, 0) as diamond_coins,
                    (SELECT COUNT(*) FROM rooms WHERE creator_id = u.id) as total_rooms_created,
                    (SELECT COUNT(*) FROM room_participants WHERE user_id = u.id) as total_rooms_joined,
                    (SELECT COUNT(*) FROM coin_transactions WHERE sender_id = u.id) as total_sent_transactions,
                    (SELECT COUNT(*) FROM coin_transactions WHERE receiver_id = u.id) as total_received_transactions,
                    (SELECT SUM(gold_coins_sent) FROM coin_transactions WHERE sender_id = u.id) as total_gold_sent,
                    (SELECT SUM(diamond_coins_received) FROM coin_transactions WHERE receiver_id = u.id) as total_diamond_received
                FROM users u
                LEFT JOIN user_coins uc ON u.id = uc.user_id
                WHERE u.id = ? AND u.merchant = 1
            ";
            
            $stmt = $conn->prepare($query);
            $stmt->bind_param("i", $merchant_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Merchant not found"
                ]);
                exit;
            }
            
            $merchant_data = $result->fetch_assoc();
            
            // Get recent transactions
            $transactions_query = "
                SELECT 
                    ct.*,
                    sender.username as sender_username,
                    receiver.username as receiver_username,
                    r.name as room_name
                FROM coin_transactions ct
                LEFT JOIN users sender ON ct.sender_id = sender.id
                LEFT JOIN users receiver ON ct.receiver_id = receiver.id
                LEFT JOIN rooms r ON ct.room_id = r.id
                WHERE ct.sender_id = ? OR ct.receiver_id = ?
                ORDER BY ct.created_at DESC
                LIMIT 10
            ";
            $transactions_stmt = $conn->prepare($transactions_query);
            $transactions_stmt->bind_param("ii", $merchant_id, $merchant_id);
            $transactions_stmt->execute();
            $transactions_result = $transactions_stmt->get_result();
            
            $recent_transactions = [];
            while ($row = $transactions_result->fetch_assoc()) {
                $recent_transactions[] = $row;
            }
            
            $merchant_data['recent_transactions'] = $recent_transactions;
            
            echo json_encode([
                "status" => "success",
                "message" => "Merchant details retrieved successfully",
                "data" => $merchant_data
            ]);
            break;

        case 'get_transactions':
            // ✅ Get all transactions with filters
            $transaction_type = $_REQUEST['transaction_type'] ?? '';
            $start_date = $_REQUEST['start_date'] ?? '';
            $end_date = $_REQUEST['end_date'] ?? '';
            $min_amount = isset($_REQUEST['min_amount']) ? floatval($_REQUEST['min_amount']) : 0;
            $max_amount = isset($_REQUEST['max_amount']) ? floatval($_REQUEST['max_amount']) : 0;
            
            $query = "
                SELECT 
                    ct.*,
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
            
            // Get total count
            $count_query = "SELECT COUNT(*) as total FROM coin_transactions WHERE 1=1";
            if (!empty($transaction_type)) $count_query .= " AND transaction_type = '$transaction_type'";
            if (!empty($start_date)) $count_query .= " AND DATE(created_at) >= '$start_date'";
            if (!empty($end_date)) $count_query .= " AND DATE(created_at) <= '$end_date'";
            
            $count_result = $conn->query($count_query);
            $total_count = $count_result->fetch_assoc()['total'];
            
            // Get statistics
            $stats_query = "
                SELECT 
                    COUNT(*) as total_transactions,
                    SUM(gold_coins_sent) as total_gold_sent,
                    SUM(diamond_coins_received) as total_diamond_received,
                    COUNT(DISTINCT sender_id) as unique_senders,
                    COUNT(DISTINCT receiver_id) as unique_receivers
                FROM coin_transactions
                WHERE 1=1
            ";
            if (!empty($transaction_type)) $stats_query .= " AND transaction_type = '$transaction_type'";
            if (!empty($start_date)) $stats_query .= " AND DATE(created_at) >= '$start_date'";
            if (!empty($end_date)) $stats_query .= " AND DATE(created_at) <= '$end_date'";
            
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

        case 'get_balance':
            // ✅ Get user/merchant balance
            if ($user_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Valid user_id is required"
                ]);
                exit;
            }
            
            $query = "
                SELECT 
                    u.id,
                    u.username,
                    u.name,
                    u.email,
                    u.merchant,
                    u.merchant_coins,
                    COALESCE(uc.gold_coins, 0) as gold_coins,
                    COALESCE(uc.diamond_coins, 0) as diamond_coins,
                    uc.created_at as coins_created,
                    uc.updated_at as coins_updated
                FROM users u
                LEFT JOIN user_coins uc ON u.id = uc.user_id
                WHERE u.id = ?
            ";
            
            $stmt = $conn->prepare($query);
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "User not found"
                ]);
                exit;
            }
            
            $balance_data = $result->fetch_assoc();
            
            // Get transaction summary
            $summary_query = "
                SELECT 
                    COUNT(*) as total_transactions,
                    SUM(CASE WHEN sender_id = ? THEN gold_coins_sent ELSE 0 END) as total_gold_sent,
                    SUM(CASE WHEN receiver_id = ? THEN diamond_coins_received ELSE 0 END) as total_diamond_received,
                    COUNT(CASE WHEN sender_id = ? THEN 1 END) as sent_count,
                    COUNT(CASE WHEN receiver_id = ? THEN 1 END) as received_count
                FROM coin_transactions 
                WHERE sender_id = ? OR receiver_id = ?
            ";
            $summary_stmt = $conn->prepare($summary_query);
            $summary_stmt->bind_param("iiiiii", $user_id, $user_id, $user_id, $user_id, $user_id, $user_id);
            $summary_stmt->execute();
            $summary_result = $summary_stmt->get_result();
            $transaction_summary = $summary_result->fetch_assoc();
            
            $balance_data['transaction_summary'] = $transaction_summary;
            
            echo json_encode([
                "status" => "success",
                "message" => "Balance retrieved successfully",
                "data" => $balance_data
            ]);
            break;
            
case 'add_coins':
    // ✅ FIXED: Admin add coins to merchant/user
    error_log("🟢 [add_coins] Endpoint triggered");
    
    // Get JSON input
    $json_input = file_get_contents('php://input');
    $request_data = json_decode($json_input, true);
    
    error_log("📦 [add_coins] Raw JSON input: " . $json_input);
    error_log("📦 [add_coins] Parsed data: " . print_r($request_data, true));
    
    // ✅ FIX: Get user_id from JSON instead of URL parameter
    $user_id = isset($request_data['user_id']) ? intval($request_data['user_id']) : 0;
    $coin_type = $request_data['coin_type'] ?? '';
    $amount = isset($request_data['amount']) ? floatval($request_data['amount']) : 0;
    $reason = $request_data['reason'] ?? 'No reason provided';
    
    error_log("🔍 [add_coins] Extracted values: user_id=$user_id, coin_type=$coin_type, amount=$amount, reason=$reason");
    
    // ✅ IMPROVED VALIDATION
    if ($user_id <= 0) {
        error_log("❌ [add_coins] Validation failed: Invalid user_id=$user_id");
        echo json_encode([
            "status" => "error", 
            "message" => "Valid user_id is required. Received: " . $user_id
        ]);
        exit;
    }
    
    if (empty($coin_type) || $amount <= 0) {
        error_log("❌ [add_coins] Validation failed: coin_type=$coin_type, amount=$amount");
        echo json_encode([
            "status" => "error", 
            "message" => "Valid coin_type and positive amount are required"
        ]);
        exit;
    }
    
    if (!in_array($coin_type, ['gold', 'diamond'])) {
        error_log("❌ [add_coins] Validation failed: Invalid coin_type=$coin_type");
        echo json_encode([
            "status" => "error", 
            "message" => "Invalid coin_type. Use: gold, diamond"
        ]);
        exit;
    }
    
    // Check if user exists
    $user_check = $conn->prepare("SELECT id, username FROM users WHERE id = ?");
    $user_check->bind_param("i", $user_id);
    $user_check->execute();
    $user_result = $user_check->get_result();
    
    if ($user_result->num_rows === 0) {
        error_log("❌ [add_coins] User not found: user_id=$user_id");
        echo json_encode([
            "status" => "error", 
            "message" => "User not found with ID: " . $user_id
        ]);
        exit;
    }
    
    $user_data = $user_result->fetch_assoc();
    error_log("✅ [add_coins] User found: " . $user_data['username']);
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Get or create user coins record
        $coins_check = $conn->prepare("SELECT * FROM user_coins WHERE user_id = ? FOR UPDATE");
        $coins_check->bind_param("i", $user_id);
        $coins_check->execute();
        $coins_result = $coins_check->get_result();
        
        if ($coins_result->num_rows === 0) {
            // Create coins record
            error_log("🆕 [add_coins] Creating new coins record for user_id=$user_id");
            $create_coins = $conn->prepare("
                INSERT INTO user_coins (user_id, gold_coins, diamond_coins) 
                VALUES (?, ?, ?)
            ");
            $initial_gold = ($coin_type === 'gold') ? $amount : 0;
            $initial_diamond = ($coin_type === 'diamond') ? $amount : 0;
            $create_coins->bind_param("idd", $user_id, $initial_gold, $initial_diamond);
            $create_coins->execute();
            error_log("✅ [add_coins] New coins record created");
        } else {
            // Update existing coins
            error_log("📝 [add_coins] Updating existing coins record");
            $update_query = "UPDATE user_coins SET ";
            if ($coin_type === 'gold') {
                $update_query .= "gold_coins = gold_coins + ?";
            } else {
                $update_query .= "diamond_coins = diamond_coins + ?";
            }
            $update_query .= ", updated_at = NOW() WHERE user_id = ?";
            
            $update_coins = $conn->prepare($update_query);
            $update_coins->bind_param("di", $amount, $user_id);
            $update_coins->execute();
            error_log("✅ [add_coins] Coins updated successfully");
        }
        
        // Record admin transaction
        error_log("📋 [add_coins] Recording admin transaction");
        $transaction_stmt = $conn->prepare("
            INSERT INTO admin_coin_transactions (user_id, operation, gold_coins, diamond_coins, reason) 
            VALUES (?, ?, ?, ?, ?)
        ");
        
$operation = "add"; // Just use 'add' since we're only adding coins
        $gold_coins = ($coin_type === 'gold') ? $amount : 0;
        $diamond_coins = ($coin_type === 'diamond') ? $amount : 0;
        
        $transaction_stmt->bind_param("isdds", $user_id, $operation, $gold_coins, $diamond_coins, $reason);
        $transaction_stmt->execute();
        error_log("✅ [add_coins] Admin transaction recorded");
        
        // Commit transaction
        $conn->commit();
        error_log("✅ [add_coins] Transaction committed");
        
        // Get updated balance
        $updated_balance = $conn->prepare("
            SELECT gold_coins, diamond_coins FROM user_coins WHERE user_id = ?
        ");
        $updated_balance->bind_param("i", $user_id);
        $updated_balance->execute();
        $balance_result = $updated_balance->get_result();
        $new_balance = $balance_result->fetch_assoc();
        
        error_log("💰 [add_coins] New balance - Gold: " . $new_balance['gold_coins'] . ", Diamond: " . $new_balance['diamond_coins']);
        
        echo json_encode([
            "status" => "success",
            "message" => "Successfully added $amount $coin_type coins to user " . $user_data['username'],
            "data" => [
                "user_id" => $user_id,
                "username" => $user_data['username'],
                "coin_type" => $coin_type,
                "amount_added" => $amount,
                "new_balance" => $new_balance,
                "reason" => $reason,
                "timestamp" => date("Y-m-d H:i:s")
            ]
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
        error_log("❌ [add_coins] Error: " . $e->getMessage());
        echo json_encode([
            "status" => "error", 
            "message" => "Database error: " . $e->getMessage()
        ]);
    }
    break;

        case 'get_user_transactions':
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
                WHERE ct.sender_id = ? OR ct.receiver_id = ?
                ORDER BY ct.created_at DESC
                LIMIT ? OFFSET ?
            ";
            
            $stmt = $conn->prepare($query);
            $stmt->bind_param("iiii", $user_id, $user_id, $limit, $offset);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $transactions = [];
            $sent_total = 0;
            $received_total = 0;
            
            while ($row = $result->fetch_assoc()) {
                $transactions[] = $row;
                
                if ($row['sender_id'] == $user_id) {
                    $sent_total += $row['gold_coins_sent'];
                } else {
                    $received_total += $row['diamond_coins_received'];
                }
            }
            
            // Get total count
            $count_query = "SELECT COUNT(*) as total FROM coin_transactions WHERE sender_id = ? OR receiver_id = ?";
            $count_stmt = $conn->prepare($count_query);
            $count_stmt->bind_param("ii", $user_id, $user_id);
            $count_stmt->execute();
            $count_result = $count_stmt->get_result();
            $total_count = $count_result->fetch_assoc()['total'];
            
            echo json_encode([
                "status" => "success",
                "message" => "User transactions retrieved successfully",
                "data" => [
                    "user_id" => $user_id,
                    "total_transactions" => $total_count,
                    "total_sent" => $sent_total,
                    "total_received" => $received_total,
                    "current_page" => floor($offset / $limit) + 1,
                    "total_pages" => ceil($total_count / $limit),
                    "transactions" => $transactions
                ]
            ]);
            break;
    }
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>
