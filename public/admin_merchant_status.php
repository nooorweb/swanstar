<?php
/**
 * ADMIN MERCHANT STATUS API
 * Allows admin to activate/deactivate merchant status for users
 * Endpoint: admin_merchant_status.php
 * Method: POST
 * Parameters: admin_id, merchant_id, merchant_status, [reason]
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
$admin_id = isset($_POST['admin_id']) ? intval($_POST['admin_id']) : 0;
$merchant_id = isset($_POST['merchant_id']) ? intval($_POST['merchant_id']) : 0;
$merchant_status = isset($_POST['merchant_status']) ? intval($_POST['merchant_status']) : 0;
$reason = $_POST['reason'] ?? '';

// Validate required fields
if ($admin_id <= 0 || $merchant_id <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Missing required fields: admin_id, merchant_id"
    ]);
    exit;
}

if (!admin_can_access_user($conn, $merchant_id)) {
    deny_admin_country_access();
}

try {
    // ✅ Verify admin privileges
    $admin_check = $conn->prepare("SELECT id FROM admins WHERE id = ? AND role = 'admin'");
    $admin_check->bind_param("i", $admin_id);
    $admin_check->execute();
    
    if ($admin_check->get_result()->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "Admin not found or insufficient privileges"
        ]);
        exit;
    }
    
    // ✅ Check if user exists
    $user_check = $conn->prepare("SELECT id, username, merchant FROM users WHERE id = ?");
    $user_check->bind_param("i", $merchant_id);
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
    $old_status = $user_data['merchant'];
    
    // ✅ Update merchant status
    $update_stmt = $conn->prepare("UPDATE users SET merchant = ? WHERE id = ?");
    $update_stmt->bind_param("ii", $merchant_status, $merchant_id);
    
    if ($update_stmt->execute()) {
        // ✅ Log the status change
        $log_stmt = $conn->prepare("
            INSERT INTO admin_logs (admin_id, action, target_user_id, old_value, new_value, created_at) 
            VALUES (?, 'merchant_status', ?, ?, ?, NOW())
        ");
        $old_value = $old_status ? 'Active' : 'Inactive';
        $new_value = $merchant_status ? 'Active' : 'Inactive';
        $log_stmt->bind_param("iiiss", $admin_id, $merchant_id, $old_value, $new_value);
        $log_stmt->execute();
        
        // ✅ Record in admin coin transactions if reason provided
        if (!empty($reason)) {
            $transaction_stmt = $conn->prepare("
                INSERT INTO admin_coin_transactions (admin_id, user_id, operation, gold_coins, diamond_coins, reason) 
                VALUES (?, ?, 'status_change', 0, 0, ?)
            ");
            $transaction_stmt->bind_param("iis", $admin_id, $merchant_id, $reason);
            $transaction_stmt->execute();
        }
        
        // ✅ Get updated user data
        $updated_user = $conn->prepare("
            SELECT u.*, COALESCE(uc.gold_coins, 0) as gold_coins, COALESCE(uc.diamond_coins, 0) as diamond_coins 
            FROM users u 
            LEFT JOIN user_coins uc ON u.id = uc.user_id 
            WHERE u.id = ?
        ");
        $updated_user->bind_param("i", $merchant_id);
        $updated_user->execute();
        $user_data = $updated_user->get_result()->fetch_assoc();
        
        echo json_encode([
            "status" => "success",
            "message" => "Merchant status updated successfully",
            "data" => [
                "merchant_id" => $merchant_id,
                "old_status" => $old_status,
                "new_status" => $merchant_status,
                "user" => $user_data,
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
