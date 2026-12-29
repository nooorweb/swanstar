<?php
/**
 * SEND COINS API
 * Allows users to send gold coins to other users (converted to diamond coins for receiver)
 * Endpoint: send_coins.php
 * Method: POST
 * Parameters: sender_id, receiver_id, amount, [room_id, seat_number]
 * 
 */

include 'config.php';
require_once 'wealth_level_helper.php';
require_once __DIR__ . '/user_exchange_helper.php';
require_once __DIR__ . '/wallet_auth_helper.php';
header('Content-Type: application/json');

// ✅ Input validation
$sender_id = isset($_POST['sender_id']) ? intval($_POST['sender_id']) : 0;
$receiver_id = isset($_POST['receiver_id']) ? intval($_POST['receiver_id']) : 0;
$amount = isset($_POST['amount']) ? floatval($_POST['amount']) : 0;
$room_id = isset($_POST['room_id']) ? intval($_POST['room_id']) : null;
$seat_number = isset($_POST['seat_number']) ? intval($_POST['seat_number']) : null;

// Validate required fields
if ($sender_id <= 0 || $receiver_id <= 0 || $amount <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Missing required fields: sender_id, receiver_id, amount"
    ]);
    exit;
}

wallet_require_user_owner($conn, $sender_id, $_POST);

// Check if sender and receiver are the same
if ($sender_id === $receiver_id) {
    echo json_encode([
        "status" => "error", 
        "message" => "Cannot send coins to yourself"
    ]);
    exit;
}

user_feature_block_exit_if($conn, $sender_id, 'wallet');

try {
    // ✅ Start transaction
    $conn->begin_transaction();
    
    // ✅ Check if sender has sufficient gold coins
    $sender_coins_stmt = $conn->prepare("
        SELECT gold_coins FROM user_coins WHERE user_id = ? FOR UPDATE
    ");
    $sender_coins_stmt->bind_param("i", $sender_id);
    $sender_coins_stmt->execute();
    $sender_coins_result = $sender_coins_stmt->get_result();
    
    if ($sender_coins_result->num_rows === 0) {
        $conn->rollback();
        echo json_encode([
            "status" => "error", 
            "message" => "Sender coins account not found"
        ]);
        exit;
    }
    
    $sender_coins = $sender_coins_result->fetch_assoc();
    if ($sender_coins['gold_coins'] < $amount) {
        $conn->rollback();
        echo json_encode([
            "status" => "error", 
            "message" => "Insufficient gold coins balance"
        ]);
        exit;
    }
    
    // ✅ Check if receiver exists and get/create coins account
    $receiver_check = $conn->prepare("SELECT id FROM users WHERE id = ?");
    $receiver_check->bind_param("i", $receiver_id);
    $receiver_check->execute();
    
    if ($receiver_check->get_result()->num_rows === 0) {
        $conn->rollback();
        echo json_encode([
            "status" => "error", 
            "message" => "Receiver user not found"
        ]);
        exit;
    }
    
    $receiver_coins_stmt = $conn->prepare("
        SELECT * FROM user_coins WHERE user_id = ? FOR UPDATE
    ");
    $receiver_coins_stmt->bind_param("i", $receiver_id);
    $receiver_coins_stmt->execute();
    $receiver_coins_result = $receiver_coins_stmt->get_result();
    
    if ($receiver_coins_result->num_rows === 0) {
        // Create receiver coins account
        $create_receiver = $conn->prepare("
            INSERT INTO user_coins (user_id, gold_coins, diamond_coins) 
            VALUES (?, 0.00, 0.00)
        ");
        $create_receiver->bind_param("i", $receiver_id);
        $create_receiver->execute();
    }
    
    // ✅ Update sender's gold coins (deduct)
    $update_sender = $conn->prepare("
        UPDATE user_coins 
        SET gold_coins = gold_coins - ?, updated_at = NOW() 
        WHERE user_id = ?
    ");
    $update_sender->bind_param("di", $amount, $sender_id);
    $update_sender->execute();
    
    // ✅ Update receiver's diamond coins (add)
    $update_receiver = $conn->prepare("
        UPDATE user_coins 
        SET diamond_coins = diamond_coins + ?, updated_at = NOW() 
        WHERE user_id = ?
    ");
    $update_receiver->bind_param("di", $amount, $receiver_id);
    $update_receiver->execute();
    
    // ✅ Record transaction
    $transaction_stmt = $conn->prepare("
        INSERT INTO coin_transactions 
        (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, room_id, seat_number) 
        VALUES (?, ?, ?, ?, 'user_to_user', ?, ?)
    ");
    $transaction_stmt->bind_param("iiddii", $sender_id, $receiver_id, $amount, $amount, $room_id, $seat_number);
    $transaction_stmt->execute();
    
    $transaction_id = $transaction_stmt->insert_id;
    
    // ✅ Update sender's wealth level (gold coins were sent)
    try {
        $levelUpdate = updateUserWealthLevel($conn, $sender_id);
        if ($levelUpdate['level_changed']) {
            error_log("User $sender_id leveled up! Level {$levelUpdate['old_level']} → {$levelUpdate['new_level']}");
        }
    } catch (Exception $e) {
        // Log error but don't fail the transaction
        error_log("Failed to update wealth level: " . $e->getMessage());
    }
    
    // ✅ Commit transaction
    $conn->commit();
    
    // ✅ Get updated balances
    $updated_sender = $conn->prepare("SELECT * FROM user_coins WHERE user_id = ?");
    $updated_sender->bind_param("i", $sender_id);
    $updated_sender->execute();
    $sender_balance = $updated_sender->get_result()->fetch_assoc();
    
    $updated_receiver = $conn->prepare("SELECT * FROM user_coins WHERE user_id = ?");
    $updated_receiver->bind_param("i", $receiver_id);
    $updated_receiver->execute();
    $receiver_balance = $updated_receiver->get_result()->fetch_assoc();
    
    echo json_encode([
        "status" => "success",
        "message" => "Coins sent successfully",
        "data" => [
            "transaction_id" => $transaction_id,
            "sender_id" => $sender_id,
            "receiver_id" => $receiver_id,
            "gold_coins_sent" => $amount,
            "diamond_coins_received" => $amount,
            "sender_balance" => $sender_balance,
            "receiver_balance" => $receiver_balance,
            "room_id" => $room_id,
            "seat_number" => $seat_number,
            "timestamp" => date("Y-m-d H:i:s")
        ]
    ]);
    
    // ✅ WebSocket broadcast would happen here in real implementation
    // This would notify both users about the coin transfer
    
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode([
        "status" => "error", 
        "message" => "Transaction failed: " . $e->getMessage()
    ]);
}
?>

<!-- 
HOW TO CALL THIS API:

POST Request:
POST http://yourserver.com/send_coins.php
Content-Type: application/x-www-form-urlencoded

sender_id=123&receiver_id=456&amount=50.00&room_id=789&seat_number=5

RESPONSE:
{
    "status": "success",
    "message": "Coins sent successfully",
    "data": {
        "transaction_id": 1,
        "sender_id": 123,
        "receiver_id": 456,
        "gold_coins_sent": "50.00",
        "diamond_coins_received": "50.00",
        "sender_balance": {
            "user_id": 123,
            "gold_coins": "100.50",
            "diamond_coins": "25.25"
        },
        "receiver_balance": {
            "user_id": 456,
            "gold_coins": "0.00",
            "diamond_coins": "50.00"
        },
        "room_id": 789,
        "seat_number": 5,
        "timestamp": "2025-01-20 15:30:45"
    }
}
-->