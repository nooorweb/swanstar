<?php
/**
 * Merchant Coins Management API
 * Allows adding coins to users from admin panel
 * Endpoint: manager_merchant.php?action=add_coins
 * Method: POST
 * Parameters: user_id, coin_type, amount, [reason]
 */

include 'config.php';
require_once __DIR__ . '/wallet_auth_helper.php';
header('Content-Type: application/json');

wallet_require_admin_session();

// ✅ Get action parameter
$action = $_GET['action'] ?? $_POST['action'] ?? '';

// ✅ Add Coins Action
if ($action === 'add_coins') {
    handleAddCoins();
    exit;
}

// ✅ Get User Balance Action
if ($action === 'get_balance') {
    handleGetBalance();
    exit;
}

// ✅ Default response
echo json_encode([
    "status" => "error", 
    "message" => "Invalid action. Available actions: add_coins, get_balance"
]);

// Function to handle adding coins
function handleAddCoins() {
    global $conn;
    
    // ✅ Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) {
        $input = $_POST;
    }

    // ✅ Input validation
    $user_id = isset($input['user_id']) ? intval($input['user_id']) : 0;
    $coin_type = $input['coin_type'] ?? '';
    $amount = isset($input['amount']) ? floatval($input['amount']) : 0;
    $reason = $input['reason'] ?? 'No reason provided';

    if ($user_id <= 0 || empty($coin_type) || $amount <= 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "Missing required fields: user_id, coin_type, amount"
        ]);
        exit;
    }

    // ✅ Validate coin type
    if (!in_array($coin_type, ['gold', 'diamond'])) {
        echo json_encode([
            "status" => "error", 
            "message" => "Invalid coin type. Use: gold, diamond"
        ]);
        exit;
    }

    try {
        // ✅ Check if user exists
        $user_check = $conn->prepare("SELECT id, name, username, email, merchant_coins FROM users WHERE id = ?");
        $user_check->bind_param("i", $user_id);
        $user_check->execute();
        $user_result = $user_check->get_result();
        
        if ($user_result->num_rows === 0) {
            echo json_encode([
                "status" => "error", 
                "message" => "User not found"
            ]);
            exit;
        }
        
        $user_data = $user_result->fetch_assoc();
        $current_coins = $user_data['merchant_coins'] ?? 0;
        $new_coins = $current_coins + $amount;
        
        // ✅ Update merchant coins
        $update_stmt = $conn->prepare("UPDATE users SET merchant_coins = ? WHERE id = ?");
        $update_stmt->bind_param("ii", $new_coins, $user_id);
        
        if ($update_stmt->execute()) {
            // ✅ Log transaction
            $log_stmt = $conn->prepare("INSERT INTO admin_coin_transactions (admin_id, user_id, operation, gold_coins, diamond_coins, reason) 
                                       VALUES (?, ?, 'add', ?, ?, ?)");
            
            $gold_coins = $coin_type === 'gold' ? $amount : 0;
            $diamond_coins = $coin_type === 'diamond' ? $amount : 0;
            $admin_id = 1; // Default admin
            
            $log_stmt->bind_param("iiids", $admin_id, $user_id, $gold_coins, $diamond_coins, $reason);
            $log_stmt->execute();
            
            // ✅ Get updated user data
            $updated_user = $conn->prepare("
                SELECT u.*, 
                       COALESCE(uc.gold_coins, 0) as gold_coins, 
                       COALESCE(uc.diamond_coins, 0) as diamond_coins
                FROM users u 
                LEFT JOIN user_coins uc ON u.id = uc.user_id 
                WHERE u.id = ?
            ");
            $updated_user->bind_param("i", $user_id);
            $updated_user->execute();
            $updated_data = $updated_user->get_result()->fetch_assoc();
            
            echo json_encode([
                "status" => "success",
                "message" => "Coins added successfully",
                "data" => [
                    "user_id" => $user_id,
                    "coin_type" => $coin_type,
                    "amount_added" => $amount,
                    "old_balance" => $current_coins,
                    "new_balance" => $new_coins,
                    "user" => $updated_data,
                    "reason" => $reason,
                    "updated_at" => date("Y-m-d H:i:s")
                ]
            ]);
        } else {
            echo json_encode([
                "status" => "error", 
                "message" => "Failed to update coins"
            ]);
        }
        
    } catch (Exception $e) {
        echo json_encode([
            "status" => "error", 
            "message" => "Database error: " . $e->getMessage()
        ]);
    }
}

// Function to get user balance
function handleGetBalance() {
    global $conn;
    
    $user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;
    
    if ($user_id <= 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "User ID is required"
        ]);
        exit;
    }
    
    try {
        $stmt = $conn->prepare("
            SELECT 
                u.*,
                COALESCE(uc.gold_coins, 0) as gold_coins,
                COALESCE(uc.diamond_coins, 0) as diamond_coins,
                (SELECT COUNT(*) FROM rooms WHERE creator_id = u.id) as total_rooms,
                (SELECT COUNT(*) FROM rooms WHERE creator_id = u.id AND status = 'open') as active_rooms
            FROM users u
            LEFT JOIN user_coins uc ON u.id = uc.user_id
            WHERE u.id = ?
        ");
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
        
        $user_data = $result->fetch_assoc();
        
        echo json_encode([
            "status" => "success",
            "message" => "Balance retrieved successfully",
            "data" => $user_data
        ]);
        
    } catch (Exception $e) {
        echo json_encode([
            "status" => "error", 
            "message" => "Database error: " . $e->getMessage()
        ]);
    }
}
?>