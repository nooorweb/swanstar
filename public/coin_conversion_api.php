<?php
/**
 * GOLD TO DIAMOND CONVERSION API
 * Conversion Rate: 2 Gold Coins = 1 Diamond Coin
 * @author Swan Star
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Database configuration
$host = 'localhost';
$username = getenv('DB_USER') ?: 'swanstar';
$password = '';
$dbname = 'swanstar_api';

// Create connection
try {
    $conn = new mysqli($host, $username, $password, $dbname);
    
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => "Database connection failed"]);
    exit();
}

// Get request method and action
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? $_POST['action'] ?? '';

// Log requests
file_put_contents('coin_conversion.log', date('Y-m-d H:i:s') . " - Method: $method, Action: $action, Data: " . json_encode($_POST) . "\n", FILE_APPEND);

// Conversion rate constant
define('CONVERSION_RATE', 2); // 2 Gold = 1 Diamond

try {
    switch ($action) {
        // User APIs
        case 'get_user_balances':
            getUserBalances($conn);
            break;
        case 'convert_gold_to_diamond':
            convertGoldToDiamond($conn);
            break;
        case 'get_conversion_history':
            getConversionHistory($conn);
            break;
        case 'get_conversion_rate':
            getConversionRate($conn);
            break;
            
        // Admin APIs
        case 'get_all_conversions':
            getAllConversions($conn);
            break;
        case 'update_conversion_rate':
            updateConversionRate($conn);
            break;
        case 'get_conversion_stats':
            getConversionStats($conn);
            break;
            
        default:
            echo json_encode(["status" => "error", "message" => "Invalid action. Available actions: get_user_balances, convert_gold_to_diamond, get_conversion_history, get_conversion_rate, get_all_conversions, update_conversion_rate, get_conversion_stats"]);
    }
} catch (Exception $e) {
    error_log("Coin Conversion Error: " . $e->getMessage());
    echo json_encode(["status" => "error", "message" => "System error: " . $e->getMessage()]);
}

/**
 * ✅ USER: Get user's current gold and diamond balances
 */
function getUserBalances($conn) {
    $user_id = intval($_GET['user_id'] ?? $_POST['user_id'] ?? 0);
    
    if ($user_id <= 0) {
        echo json_encode(["status" => "error", "message" => "User ID is required"]);
        return;
    }
    
    $stmt = $conn->prepare("
        SELECT 
            u.id as user_id,
            u.name,
            u.username,
            u.unique_user_id,
            COALESCE(uc.gold_coins, 0) as gold_coins,
            COALESCE(uc.diamond_coins, 0) as diamond_coins
        FROM users u
        LEFT JOIN user_coins uc ON u.id = uc.user_id
        WHERE u.id = ?
    ");
    
    if (!$stmt) {
        echo json_encode(["status" => "error", "message" => "Database error: " . $conn->error]);
        return;
    }
    
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode(["status" => "error", "message" => "User not found"]);
        return;
    }
    
    $user_data = $result->fetch_assoc();
    
    echo json_encode([
        "status" => "success",
        "data" => [
            "user_id" => $user_data['user_id'],
            "name" => $user_data['name'],
            "username" => $user_data['username'],
            "unique_id" => $user_data['unique_user_id'],
            "gold_coins" => floatval($user_data['gold_coins']),
            "diamond_coins" => floatval($user_data['diamond_coins']),
            "conversion_rate" => CONVERSION_RATE,
            "conversion_info" => CONVERSION_RATE . " Gold Coins = 1 Diamond Coin"
        ]
    ]);
}

/**
 * ✅ USER: Convert Gold Coins to Diamond Coins
 */
function convertGoldToDiamond($conn) {
    logMessage("Starting gold to diamond conversion");
    
    $user_id = intval($_POST['user_id'] ?? 0);
    $gold_amount = floatval($_POST['gold_amount'] ?? 0);
    
    // Validate inputs
    if ($user_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Invalid user ID"]);
        return;
    }

    require_once __DIR__ . '/wallet_auth_helper.php';
    wallet_require_user_owner($conn, $user_id, $_POST);
    
    if ($gold_amount <= 0) {
        echo json_encode(["status" => "error", "message" => "Gold amount must be greater than 0"]);
        return;
    }
    
    // Check minimum conversion amount
    if ($gold_amount < CONVERSION_RATE) {
        echo json_encode(["status" => "error", "message" => "Minimum conversion amount is " . CONVERSION_RATE . " gold coins"]);
        return;
    }

    $helper = __DIR__ . '/user_exchange_helper.php';
    if (is_file($helper)) {
        require_once $helper;
        user_feature_block_exit_if($conn, $user_id, 'wallet');
    }
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Get user's current balances with FOR UPDATE lock
        $stmt = $conn->prepare("
            SELECT 
                uc.gold_coins,
                uc.diamond_coins,
                u.name,
                u.username
            FROM user_coins uc
            JOIN users u ON uc.user_id = u.id
            WHERE uc.user_id = ?
            FOR UPDATE
        ");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            // Create coin record if it doesn't exist
            $create_stmt = $conn->prepare("INSERT INTO user_coins (user_id, gold_coins, diamond_coins) VALUES (?, 0, 0)");
            $create_stmt->bind_param("i", $user_id);
            $create_stmt->execute();
            
            $current_gold = 0;
            $current_diamond = 0;
        } else {
            $user_data = $result->fetch_assoc();
            $current_gold = floatval($user_data['gold_coins'] ?? 0);
            $current_diamond = floatval($user_data['diamond_coins'] ?? 0);
        }
        
        // Check if user has enough gold coins
        if ($current_gold < $gold_amount) {
            throw new Exception("Insufficient gold coins. Available: " . $current_gold . ", Requested: " . $gold_amount);
        }
        
        // Calculate diamond coins to receive
        $diamond_received = floor($gold_amount / CONVERSION_RATE); // Use floor to avoid fractions
        
        // Calculate remaining gold after conversion
        $gold_used = $diamond_received * CONVERSION_RATE;
        $remaining_gold = $current_gold - $gold_used;
        $new_diamond = $current_diamond + $diamond_received;
        
        // Update user's coin balances
        $update_stmt = $conn->prepare("
            UPDATE user_coins 
            SET gold_coins = ?, 
                diamond_coins = ?, 
                updated_at = NOW() 
            WHERE user_id = ?
        ");
        $update_stmt->bind_param("ddi", $remaining_gold, $new_diamond, $user_id);
        
        if (!$update_stmt->execute()) {
            throw new Exception("Failed to update user balances");
        }
        
        // Record the conversion transaction
        $transaction_stmt = $conn->prepare("
            INSERT INTO coin_conversions (
                user_id, 
                gold_amount, 
                diamond_received, 
                conversion_rate, 
                gold_balance_before, 
                gold_balance_after,
                diamond_balance_before,
                diamond_balance_after,
                status,
                created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'completed', NOW())
        ");
        $transaction_stmt->bind_param(
            "iddddddd", 
            $user_id, 
            $gold_used, 
            $diamond_received, 
            CONVERSION_RATE,
            $current_gold,
            $remaining_gold,
            $current_diamond,
            $new_diamond
        );
        
        if (!$transaction_stmt->execute()) {
            throw new Exception("Failed to record conversion transaction");
        }
        
        $conversion_id = $transaction_stmt->insert_id;
        
        // Commit transaction
        $conn->commit();
        
        logMessage("Conversion successful: User $user_id converted $gold_used gold to $diamond_received diamonds");
        
        echo json_encode([
            "status" => "success",
            "message" => "Conversion completed successfully",
            "data" => [
                "conversion_id" => $conversion_id,
                "user_id" => $user_id,
                "gold_converted" => $gold_used,
                "diamond_received" => $diamond_received,
                "conversion_rate" => CONVERSION_RATE,
                "gold_balance_before" => $current_gold,
                "gold_balance_after" => $remaining_gold,
                "diamond_balance_before" => $current_diamond,
                "diamond_balance_after" => $new_diamond,
                "remaining_gold" => $gold_amount - $gold_used, // Any leftover gold that wasn't converted
                "timestamp" => date('Y-m-d H:i:s')
            ]
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
        logMessage("Conversion failed: " . $e->getMessage());
        echo json_encode(["status" => "error", "message" => "Conversion failed: " . $e->getMessage()]);
    }
}

/**
 * ✅ USER: Get user's conversion history
 */
function getConversionHistory($conn) {
    $user_id = intval($_GET['user_id'] ?? $_POST['user_id'] ?? 0);
    $limit = intval($_GET['limit'] ?? 50);
    $offset = intval($_GET['offset'] ?? 0);
    
    if ($user_id <= 0) {
        echo json_encode(["status" => "error", "message" => "User ID is required"]);
        return;
    }
    
    // Validate limit
    if ($limit > 100) $limit = 100;
    if ($limit < 1) $limit = 20;
    
    $stmt = $conn->prepare("
        SELECT 
            cc.*,
            u.name,
            u.username
        FROM coin_conversions cc
        JOIN users u ON cc.user_id = u.id
        WHERE cc.user_id = ?
        ORDER BY cc.created_at DESC
        LIMIT ? OFFSET ?
    ");
    
    $stmt->bind_param("iii", $user_id, $limit, $offset);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $conversions = [];
    while ($row = $result->fetch_assoc()) {
        $conversions[] = [
            "conversion_id" => $row['id'],
            "gold_amount" => floatval($row['gold_amount']),
            "diamond_received" => floatval($row['diamond_received']),
            "conversion_rate" => floatval($row['conversion_rate']),
            "gold_before" => floatval($row['gold_balance_before']),
            "gold_after" => floatval($row['gold_balance_after']),
            "diamond_before" => floatval($row['diamond_balance_before']),
            "diamond_after" => floatval($row['diamond_balance_after']),
            "status" => $row['status'],
            "created_at" => $row['created_at']
        ];
    }
    
    // Get total count
    $count_stmt = $conn->prepare("SELECT COUNT(*) as total FROM coin_conversions WHERE user_id = ?");
    $count_stmt->bind_param("i", $user_id);
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    $total = $count_result->fetch_assoc()['total'];
    
    echo json_encode([
        "status" => "success",
        "data" => [
            "conversions" => $conversions,
            "pagination" => [
                "total" => $total,
                "limit" => $limit,
                "offset" => $offset,
                "has_more" => ($offset + count($conversions)) < $total
            ]
        ]
    ]);
}

/**
 * ✅ Get current conversion rate
 */
function getConversionRate($conn) {
    echo json_encode([
        "status" => "success",
        "data" => [
            "conversion_rate" => CONVERSION_RATE,
            "description" => CONVERSION_RATE . " Gold Coins = 1 Diamond Coin",
            "minimum_conversion" => CONVERSION_RATE,
            "last_updated" => date('Y-m-d H:i:s')
        ]
    ]);
}

/**
 * ✅ ADMIN: Get all conversion transactions
 */
function getAllConversions($conn) {
    // Check admin authentication (you can implement your own admin auth)
    $admin_id = intval($_GET['admin_id'] ?? $_POST['admin_id'] ?? 0);
    
    if ($admin_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Admin authentication required"]);
        return;
    }
    
    $limit = intval($_GET['limit'] ?? 100);
    $offset = intval($_GET['offset'] ?? 0);
    $user_id_filter = intval($_GET['user_id'] ?? 0);
    $status_filter = $_GET['status'] ?? '';
    
    // Build query
    $query = "
        SELECT 
            cc.*,
            u.name as user_name,
            u.username,
            u.unique_user_id
        FROM coin_conversions cc
        JOIN users u ON cc.user_id = u.id
        WHERE 1=1
    ";
    
    $params = [];
    $types = "";
    
    if ($user_id_filter > 0) {
        $query .= " AND cc.user_id = ?";
        $params[] = $user_id_filter;
        $types .= "i";
    }
    
    if (!empty($status_filter)) {
        $query .= " AND cc.status = ?";
        $params[] = $status_filter;
        $types .= "s";
    }
    
    $query .= " ORDER BY cc.created_at DESC LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    $types .= "ii";
    
    $stmt = $conn->prepare($query);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    
    $conversions = [];
    while ($row = $result->fetch_assoc()) {
        $conversions[] = $row;
    }
    
    // Get total count
    $count_query = "SELECT COUNT(*) as total FROM coin_conversions WHERE 1=1";
    if ($user_id_filter > 0) {
        $count_query .= " AND user_id = $user_id_filter";
    }
    if (!empty($status_filter)) {
        $count_query .= " AND status = '$status_filter'";
    }
    
    $count_result = $conn->query($count_query);
    $total = $count_result->fetch_assoc()['total'];
    
    echo json_encode([
        "status" => "success",
        "data" => [
            "conversions" => $conversions,
            "pagination" => [
                "total" => $total,
                "limit" => $limit,
                "offset" => $offset,
                "has_more" => ($offset + count($conversions)) < $total
            ]
        ]
    ]);
}

/**
 * ✅ ADMIN: Update conversion rate (if needed in future)
 */
function updateConversionRate($conn) {
    // Note: Currently using constant. If you want dynamic rates, store in database
    echo json_encode([
        "status" => "info",
        "message" => "Conversion rate is currently fixed at " . CONVERSION_RATE . ":1. Contact system administrator to modify."
    ]);
}

/**
 * ✅ Get conversion statistics
 */
function getConversionStats($conn) {
    // Today's conversions
    $today_stmt = $conn->prepare("
        SELECT 
            COUNT(*) as count,
            COALESCE(SUM(gold_amount), 0) as total_gold_converted,
            COALESCE(SUM(diamond_received), 0) as total_diamond_issued
        FROM coin_conversions 
        WHERE DATE(created_at) = CURDATE()
    ");
    $today_stmt->execute();
    $today_result = $today_stmt->get_result();
    $today_data = $today_result->fetch_assoc();
    
    // This week's conversions
    $week_stmt = $conn->prepare("
        SELECT 
            COUNT(*) as count,
            COALESCE(SUM(gold_amount), 0) as total_gold_converted,
            COALESCE(SUM(diamond_received), 0) as total_diamond_issued
        FROM coin_conversions 
        WHERE YEARWEEK(created_at) = YEARWEEK(CURDATE())
    ");
    $week_stmt->execute();
    $week_result = $week_stmt->get_result();
    $week_data = $week_result->fetch_assoc();
    
    // This month's conversions
    $month_stmt = $conn->prepare("
        SELECT 
            COUNT(*) as count,
            COALESCE(SUM(gold_amount), 0) as total_gold_converted,
            COALESCE(SUM(diamond_received), 0) as total_diamond_issued
        FROM coin_conversions 
        WHERE YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE())
    ");
    $month_stmt->execute();
    $month_result = $month_stmt->get_result();
    $month_data = $month_result->fetch_assoc();
    
    // All-time conversions
    $all_time_stmt = $conn->prepare("
        SELECT 
            COUNT(*) as count,
            COALESCE(SUM(gold_amount), 0) as total_gold_converted,
            COALESCE(SUM(diamond_received), 0) as total_diamond_issued
        FROM coin_conversions
    ");
    $all_time_stmt->execute();
    $all_time_result = $all_time_stmt->get_result();
    $all_time_data = $all_time_result->fetch_assoc();
    
    echo json_encode([
        "status" => "success",
        "data" => [
            "today" => $today_data,
            "this_week" => $week_data,
            "this_month" => $month_data,
            "all_time" => $all_time_data,
            "conversion_rate" => CONVERSION_RATE
        ]
    ]);
}

/**
 * ✅ Helper function for logging
 */
function logMessage($message) {
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents('coin_conversion.log', "[$timestamp] $message\n", FILE_APPEND);
}

// Close connection
$conn->close();
?>

























