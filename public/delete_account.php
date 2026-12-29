<?php
include 'config.php';
header('Content-Type: application/json');

// Input validation
$token = $_POST['token'] ?? '';
$password = $_POST['password'] ?? ''; // For password verification if needed
$google_id = $_POST['google_id'] ?? '';

if (empty($token)) {
    echo json_encode(["status" => "error", "message" => "Token is required"]);
    exit;
}

// Start transaction for atomic operations
$conn->begin_transaction();

try {
    // Get user details
    $stmt = $conn->prepare("SELECT id, password, google_id FROM users WHERE api_token = ?");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        throw new Exception("Invalid token");
    }

    $user = $result->fetch_assoc();
    $user_id = $user['id'];

    // For Google users, verify Google ID if provided
    if (!empty($user['google_id']) && !empty($google_id)) {
        if ($user['google_id'] !== $google_id) {
            throw new Exception("Google ID verification failed");
        }
    }
    // For normal users, verify password if provided
    else if (!empty($user['password']) && !empty($password)) {
        if (!password_verify($password, $user['password'])) {
            throw new Exception("Password verification failed");
        }
    }

    // Delete user data from all related tables (in order to maintain referential integrity)
    
    // 1. Delete from user_coins
    $delete_coins = $conn->prepare("DELETE FROM user_coins WHERE user_id = ?");
    $delete_coins->bind_param("i", $user_id);
    $delete_coins->execute();
    
    // 2. Delete from user_messages
    $delete_messages = $conn->prepare("DELETE FROM user_messages WHERE user_id = ?");
    $delete_messages->bind_param("i", $user_id);
    $delete_messages->execute();
    
    // 3. Delete from room_participants
    $delete_participants = $conn->prepare("DELETE FROM room_participants WHERE user_id = ?");
    $delete_participants->bind_param("i", $user_id);
    $delete_participants->execute();
    
    // 4. Delete from room_messages
    $delete_room_messages = $conn->prepare("DELETE FROM room_messages WHERE user_id = ?");
    $delete_room_messages->bind_param("i", $user_id);
    $delete_room_messages->execute();
    
    // 5. Delete from chat_messages
    $delete_chat_messages = $conn->prepare("DELETE FROM chat_messages WHERE sender_id = ?");
    $delete_chat_messages->bind_param("i", $user_id);
    $delete_chat_messages->execute();
    
    // 6. Delete from chatrooms
    $delete_chatrooms = $conn->prepare("DELETE FROM chatrooms WHERE user1_id = ? OR user2_id = ?");
    $delete_chatrooms->bind_param("ii", $user_id, $user_id);
    $delete_chatrooms->execute();
    
    // 7. Delete from agencies (if user owns any)
    $delete_agencies = $conn->prepare("DELETE FROM agencies WHERE user_id = ?");
    $delete_agencies->bind_param("i", $user_id);
    $delete_agencies->execute();
    
    // 8. Delete from agency_members
    $delete_agency_members = $conn->prepare("DELETE FROM agency_members WHERE user_id = ?");
    $delete_agency_members->bind_param("i", $user_id);
    $delete_agency_members->execute();
    
    // 9. Delete from admin_coin_transactions
    $delete_admin_transactions = $conn->prepare("DELETE FROM admin_coin_transactions WHERE user_id = ?");
    $delete_admin_transactions->bind_param("i", $user_id);
    $delete_admin_transactions->execute();
    
    // 10. Delete from coin_transactions
    $delete_coin_transactions = $conn->prepare("DELETE FROM coin_transactions WHERE sender_id = ? OR receiver_id = ?");
    $delete_coin_transactions->bind_param("ii", $user_id, $user_id);
    $delete_coin_transactions->execute();
    
    // 11. Delete from user_bans
    $delete_user_bans = $conn->prepare("DELETE FROM user_bans WHERE user_id = ? OR banned_by = ?");
    $delete_user_bans->bind_param("ii", $user_id, $user_id);
    $delete_user_bans->execute();
    
    // 12. Delete from device_accounts
    $delete_device_accounts = $conn->prepare("DELETE FROM device_accounts WHERE user_id = ?");
    if ($delete_device_accounts) {
        $delete_device_accounts->bind_param("i", $user_id);
        $delete_device_accounts->execute();
        $delete_device_accounts->close();
    }
    
    // 13. Finally delete the user
    $delete_user = $conn->prepare("DELETE FROM users WHERE id = ?");
    $delete_user->bind_param("i", $user_id);
    $delete_user->execute();

    // Commit transaction
    $conn->commit();

    echo json_encode([
        "status" => "success",
        "message" => "Account deleted successfully"
    ]);

} catch (Exception $e) {
    // Rollback transaction on error
    $conn->rollback();
    
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}
?>