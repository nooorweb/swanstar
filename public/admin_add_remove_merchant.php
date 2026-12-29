<?php
/**
 * ADD/REMOVE MERCHANT API (NO ADMIN VERSION)
 * Allows any authorized request to add or remove merchant status for any user
 * Endpoint: add_remove_merchant.php
 * Method: POST
 * Parameters: user_id, action, [reason]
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

// ✅ Get JSON input
$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    $input = $_POST;
}

// ✅ Input validation
$user_id = isset($input['user_id']) ? intval($input['user_id']) : 0;
$action = $input['action'] ?? '';
$reason = $input['reason'] ?? '';

if ($user_id <= 0 || empty($action)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Missing required fields: user_id, action"
    ]);
    exit;
}

// ✅ Validate action
if (!in_array($action, ['add', 'remove'])) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid action. Use: add, remove"
    ]);
    exit;
}

if (!admin_can_access_user($conn, $user_id)) {
    deny_admin_country_access();
}

try {
    // ✅ Check if user exists
    $user_check = $conn->prepare("SELECT id, username, name, email, merchant FROM users WHERE id = ?");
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
    $current_status = intval($user_data['merchant'] ?? 0);
    $current_seller_type = strtolower(trim((string)($user_data['seller_type'] ?? 'normal')));
    $new_status = ($action === 'add') ? 1 : 0;
    
    // Requested seller type (default to 'merchant' when adding)
    $requested_seller_type = isset($input['seller_type']) ? strtolower(trim((string)$input['seller_type'])) : '';
    if (!in_array($requested_seller_type, ['normal', 'super', 'global', 'merchant'], true)) {
        $requested_seller_type = ($current_seller_type !== '' && $current_seller_type !== 'normal') ? $current_seller_type : 'merchant';
    }

    // Check if redundant (already has same merchant status and same seller type)
    if ($current_status === $new_status && $action === 'remove') {
        echo json_encode([
            "status" => "error", 
            "message" => "User is already not a merchant"
        ]);
        exit;
    }

    if ($current_status === 1 && $action === 'add' && $current_seller_type === $requested_seller_type) {
        echo json_encode([
            "status" => "error", 
            "message" => "User is already a active " . ucfirst($requested_seller_type) . " coin seller"
        ]);
        exit;
    }
    
    // Update merchant status and seller_type
    if ($new_status === 1) {
        $update_stmt = $conn->prepare("UPDATE users SET merchant = 1, seller_type = ?, seller_status = 'active' WHERE id = ?");
        $update_stmt->bind_param("si", $requested_seller_type, $user_id);
    } else {
        $existing_stock = floatval($user_data['merchant_coins'] ?? 0);
        if ($existing_stock > 0) {
            $admin_id = intval($_SESSION['user_id'] ?? 0);
            $tx = $conn->prepare("
                INSERT INTO coin_transactions (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type)
                VALUES (?, ?, ?, ?, 'admin_seller_delete_stock_clear')
            ");
            if ($tx) {
                $tx->bind_param('iidd', $user_id, $admin_id, $existing_stock, $existing_stock);
                $tx->execute();
                $tx->close();
            }
        }
        $update_stmt = $conn->prepare("UPDATE users SET merchant = 0, seller_status = 'suspended', merchant_coins = 0 WHERE id = ?");
        $update_stmt->bind_param("i", $user_id);
    }
    
    if ($update_stmt->execute()) {
        // Fetch updated user info
        $updated_user = $conn->prepare("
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
        $updated_user->bind_param("i", $user_id);
        $updated_user->execute();
        $user_data = $updated_user->get_result()->fetch_assoc();
        
        $msg = $new_status ? "User activated as " . ucfirst($requested_seller_type) . " Coin Seller successfully" : "Merchant status removed successfully";
        echo json_encode([
            "status" => "success",
            "message" => $msg,
            "data" => [
                "user_id" => $user_id,
                "action" => $action,
                "old_status" => $current_status,
                "new_status" => $new_status,
                "seller_type" => $requested_seller_type,
                "user" => $user_data,
                "reason" => $reason,
                "updated_at" => date("Y-m-d H:i:s")
            ]
        ]);
    } else {
        echo json_encode([
            "status" => "error", 
            "message" => "Failed to update merchant status"
        ]);
    }
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>










