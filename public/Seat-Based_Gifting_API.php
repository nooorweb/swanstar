<?php
/**
 * SEAT-BASED GIFTING API
 * Handles gift sending between seated users only
 * Endpoint: send_gift.php
 * Method: POST
 * Parameters: sender_id, receiver_id, room_id, gift_value
 * 
 */

include 'config.php';
require_once __DIR__ . '/diamond_return_helper.php';
require_once __DIR__ . '/room_seat_switch_helper.php';
require_once __DIR__ . '/user_exchange_helper.php';
require_once __DIR__ . '/wallet_auth_helper.php';
header('Content-Type: application/json');

echo json_encode([
    "status" => "error", 
    "message" => "Gift API is temporarily disabled for maintenance."
]);
exit;

// ✅ Input validation
$sender_id = isset($_POST['sender_id']) ? intval($_POST['sender_id']) : 0;
$receiver_id = isset($_POST['receiver_id']) ? intval($_POST['receiver_id']) : 0;
$room_id = isset($_POST['room_id']) ? intval($_POST['room_id']) : 0;
$gift_value = isset($_POST['gift_value']) ? floatval($_POST['gift_value']) : 0;

// Validate required fields
if ($sender_id <= 0 || $receiver_id <= 0 || $room_id <= 0 || $gift_value <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Missing required fields: sender_id, receiver_id, room_id, gift_value"
    ]);
    exit;
}

user_feature_block_exit_if($conn, $sender_id, 'wallet');
wallet_require_user_owner($conn, $sender_id, $_POST);

try {
    // ✅ Start transaction
    $conn->begin_transaction();
    
    // ✅ Check if both users are seated (users.id or unique_user_id on seat)
    $senderSeatRow = room_seat_find_user_seat_row($conn, $room_id, $sender_id);
    $receiverSeatRow = room_seat_find_user_seat_row($conn, $room_id, $receiver_id);

    if (empty($senderSeatRow['seat_number'])) {
        $conn->rollback();
        echo json_encode([
            "status" => "error",
            "message" => "Sender is not seated in this room. Only seated users can send gifts."
        ]);
        exit;
    }

    if (empty($receiverSeatRow['seat_number'])) {
        $conn->rollback();
        echo json_encode([
            "status" => "error",
            "message" => "Receiver is not seated in this room. Only seated users can receive gifts."
        ]);
        exit;
    }

    $sender_seat = $senderSeatRow['seat_number'];
    $receiver_seat = $receiverSeatRow['seat_number'];
    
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
    if ($sender_coins['gold_coins'] < $gift_value) {
        $conn->rollback();
        echo json_encode([
            "status" => "error", 
            "message" => "Insufficient gold coins balance to send gift"
        ]);
        exit;
    }
    
    // ✅ Get or create receiver coins account
    $receiver_coins_stmt = $conn->prepare("SELECT * FROM user_coins WHERE user_id = ? FOR UPDATE");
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
    $update_sender->bind_param("di", $gift_value, $sender_id);
    $update_sender->execute();
    
    // ✅ Update receiver's diamond coins (add)
    $update_receiver = $conn->prepare("
        UPDATE user_coins 
        SET diamond_coins = diamond_coins + ?, updated_at = NOW() 
        WHERE user_id = ?
    ");
    $update_receiver->bind_param("di", $gift_value, $receiver_id);
    $update_receiver->execute();

    $gold_return_bonus = apply_diamond_return_gold_bonus($conn, $receiver_id, (float) $gift_value, 'seat_gift');
    $gold_return_rate_label = get_diamond_return_gold_rate_label($conn);
    
    // ✅ Record gift transaction
    $transaction_stmt = $conn->prepare("
        INSERT INTO coin_transactions 
        (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, room_id, seat_number) 
        VALUES (?, ?, ?, ?, 'user_to_user', ?, ?)
    ");
    $transaction_stmt->bind_param("iiddii", $sender_id, $receiver_id, $gift_value, $gift_value, $room_id, $sender_seat);
    $transaction_stmt->execute();
    
    $transaction_id = $transaction_stmt->insert_id;
    
    // ✅ Record gift event in room messages or separate gifts table
    $gift_message = $conn->prepare("
        INSERT INTO room_messages (room_id, user_id, message) 
        VALUES (?, ?, ?)
    ");
    
    // Get usernames for the message
    $get_names = $conn->prepare("
        SELECT 
            (SELECT username FROM users WHERE id = ?) as sender_name,
            (SELECT username FROM users WHERE id = ?) as receiver_name
    ");
    $get_names->bind_param("ii", $sender_id, $receiver_id);
    $get_names->execute();
    $names_result = $get_names->get_result();
    $names = $names_result->fetch_assoc();
    
    $gift_message_text = "🎁 " . $names['sender_name'] . " sent a gift worth " . $gift_value . " gold coins to " . $names['receiver_name'] . "!";
    $gift_message->bind_param("iis", $room_id, $sender_id, $gift_message_text);
    $gift_message->execute();
    
    // ✅ Seat receiving counter: add gift value to receiver's seat (coins received on seat)
    $up_receiving = $conn->prepare("UPDATE room_seats SET receiving_value = COALESCE(receiving_value, 0) + ? WHERE room_id = ? AND user_id = ?");
    if ($up_receiving) {
        $up_receiving->bind_param("dii", $gift_value, $room_id, $receiver_id);
        $up_receiving->execute();
    }
    $receiver_receiving_value = 0;
    $get_receiving = $conn->prepare("SELECT COALESCE(receiving_value, 0) AS receiving_value FROM room_seats WHERE room_id = ? AND user_id = ?");
    if ($get_receiving) {
        $get_receiving->bind_param("ii", $room_id, $receiver_id);
        $get_receiving->execute();
        $r = $get_receiving->get_result()->fetch_assoc();
        if ($r) $receiver_receiving_value = (float)$r['receiving_value'];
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
        "message" => "Gift sent successfully",
        "data" => [
            "transaction_id" => $transaction_id,
            "sender_id" => $sender_id,
            "receiver_id" => $receiver_id,
            "room_id" => $room_id,
            "sender_seat" => $sender_seat,
            "receiver_seat" => $receiver_seat,
            "gift_value" => $gift_value,
            "receiver_receiving_value" => $receiver_receiving_value,
            "sender_gold_coins_sent" => $gift_value,
            "receiver_diamond_coins_received" => $gift_value,
            "gold_return_bonus" => $gold_return_bonus,
            "gold_return_rate" => $gold_return_rate_label,
            "sender_balance" => $sender_balance,
            "receiver_balance" => $receiver_balance,
            "gift_message" => $gift_message_text,
            "timestamp" => date("Y-m-d H:i:s")
        ]
    ]);
    
    // ✅ WebSocket broadcast would happen here in real implementation
    // This would notify all room participants about the gift
    
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode([
        "status" => "error", 
        "message" => "Gift sending failed: " . $e->getMessage()
    ]);
}
?>



<!-- 
HOW TO CALL THIS API:

POST Request:
POST http://yourserver.com/send_gift.php
Content-Type: application/x-www-form-urlencoded

sender_id=123&receiver_id=456&room_id=789&gift_value=25.50

RESPONSE:
{
    "status": "success",
    "message": "Gift sent successfully",
    "data": {
        "transaction_id": 8,
        "sender_id": 123,
        "receiver_id": 456,
        "room_id": 789,
        "sender_seat": 5,
        "receiver_seat": 12,
        "gift_value": "25.50",
        "sender_gold_coins_sent": "25.50",
        "receiver_diamond_coins_received": "25.50",
        "sender_balance": {
            "user_id": 123,
            "gold_coins": "75.00",
            "diamond_coins": "25.25"
        },
        "receiver_balance": {
            "user_id": 456,
            "gold_coins": "0.00",
            "diamond_coins": "75.50"
        },
        "gift_message": "🎁 john_doe sent a gift worth 25.50 gold coins to jane_smith!",
        "timestamp": "2025-01-20 15:40:30"
    }
}
-->