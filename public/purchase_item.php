<?php
/**
 * PURCHASE ITEM API
 * Fixed: Now targeting the 'user_coins' table instead of 'users' table
 */

include 'config.php';
require_once __DIR__ . '/diamond_return_helper.php';
require_once __DIR__ . '/mall_history_helpers.php';
require_once __DIR__ . '/user_exchange_helper.php';

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");

// 1. Capture Input
$input = json_decode(file_get_contents('php://input'), true);

$user_id = $input['user_id'] ?? $_POST['user_id'] ?? 0;
$item_id = $input['item_id'] ?? $_POST['item_id'] ?? 0;
$days    = $input['days'] ?? $_POST['days'] ?? 7; 

$user_id = intval($user_id);
$item_id = intval($item_id);
$days = intval($days);

// Validate Basic Input
if ($user_id <= 0 || $item_id <= 0) {
    echo json_encode(["status" => "error", "message" => "Invalid User ID or Item ID"]);
    exit;
}

$user_id = gift_resolve_user_id($conn, $user_id);
if ($user_id <= 0) {
    echo json_encode(["status" => "error", "message" => "User not found"]);
    exit;
}

user_feature_block_exit_if($conn, $user_id, 'wallet');

// Validate Duration
if ($days != 7 && $days != 30) {
    echo json_encode(["status" => "error", "message" => "Invalid duration. Choose 7 or 30 days."]);
    exit;
}

$conn->begin_transaction();

try {
    // 3. Get User's Current Balance
    // FIX: Select from 'user_coins' table where user_id matches
$user_stmt = $conn->prepare(
    "SELECT gold_coins FROM user_coins WHERE user_id = ? FOR UPDATE"
);
    $user_stmt->bind_param("i", $user_id);
    $user_stmt->execute();
    $user_res = $user_stmt->get_result();

    if ($user_res->num_rows === 0) {
        // Optional: If user has no record in user_coins, you might want to create one or fail
        throw new Exception("User wallet not found");
    }

    $user_data = $user_res->fetch_assoc();
$current_balance = floatval($user_data['gold_coins']);

    // 4. Get Item Price & Info
    $item_stmt = $conn->prepare("SELECT * FROM mall_items WHERE id = ?");
    $item_stmt->bind_param("i", $item_id);
    $item_stmt->execute();
    $item_res = $item_stmt->get_result();

    if ($item_res->num_rows === 0) {
        throw new Exception("Item not found");
    }

    $item_data = $item_res->fetch_assoc();
    
    // Determine Cost
    $cost = 0;
    if ($days == 7) {
        $cost = floatval($item_data['price_7_days']);
    } elseif ($days == 30) {
        $cost = floatval($item_data['price_30_days']);
    }

    // A 0-coin duration stays in the shop but cannot be bought.
    if ($cost <= 0) {
        throw new Exception("This item cannot be purchased.");
    }

    // 5. Check if User can afford it
    if ($current_balance < $cost) {
        throw new Exception("Insufficient Balance. You need $cost but have $current_balance.");
    }

    // 6. DEDUCT BALANCE FROM USER
    $new_balance = $current_balance - $cost;
    
    // FIX: Update 'user_coins' table
$update_user = $conn->prepare(
    "UPDATE user_coins SET gold_coins = ? WHERE user_id = ?"
);
    $update_user->bind_param("di", $new_balance, $user_id);
    
    if (!$update_user->execute()) {
        throw new Exception("Failed to update user balance.");
    }

    // 7. ADD TO BACKPACK
    $expiry_date = date('Y-m-d H:i:s', strtotime("+$days days"));
    
    $insert_backpack = $conn->prepare("
        INSERT INTO backpack (user_id, item_id, item_category, purchased_days, expires_at) 
        VALUES (?, ?, ?, ?, ?)
    ");
    
    $insert_backpack->bind_param("iisss", 
        $user_id, 
        $item_data['id'], 
        $item_data['category'], 
        $days, 
        $expiry_date
    );

    if (!$insert_backpack->execute()) {
        throw new Exception("Failed to add item to backpack.");
    }

    $backpack_id = (int) $conn->insert_id;
    mall_history_log($conn, [
        'source_type' => 'user_purchase',
        'user_id' => $user_id,
        'item_id' => $item_data['id'],
        'backpack_id' => $backpack_id,
        'days' => $days,
        'price_paid' => $cost,
        'expires_at' => $expiry_date,
    ]);

    // 8. Commit Transaction
    $conn->commit();

    echo json_encode([
        "status" => "success",
        "message" => "Purchase successful!",
        "data" => [
            "new_balance" => $new_balance,
            "item_name" => $item_data['item_name'],
            "expires_at" => $expiry_date
        ]
    ]);

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}
?>








