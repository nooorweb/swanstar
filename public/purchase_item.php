<?php
/**
 * PURCHASE ITEM API
 * Paid buy and free claim. Price and duration are resolved on the server.
 */

include 'config.php';
require_once __DIR__ . '/diamond_return_helper.php';
require_once __DIR__ . '/mall_history_helpers.php';
require_once __DIR__ . '/user_exchange_helper.php';
require_once __DIR__ . '/room_headwear_helper.php';

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");

mall_schema_ensure($conn);

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = [];
}

$user_id = $input['user_id'] ?? $_POST['user_id'] ?? 0;
$item_id = $input['item_id'] ?? $_POST['item_id'] ?? 0;
$days    = $input['days'] ?? $_POST['days'] ?? 7;

$user_id = intval($user_id);
$item_id = intval($item_id);
$days = intval($days);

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

$conn->begin_transaction();

try {
    $user_stmt = $conn->prepare(
        "SELECT gold_coins FROM user_coins WHERE user_id = ? FOR UPDATE"
    );
    $user_stmt->bind_param("i", $user_id);
    $user_stmt->execute();
    $user_res = $user_stmt->get_result();

    $item_stmt = $conn->prepare("SELECT * FROM mall_items WHERE id = ? FOR UPDATE");
    $item_stmt->bind_param("i", $item_id);
    $item_stmt->execute();
    $item_res = $item_stmt->get_result();

    if ($item_res->num_rows === 0) {
        throw new Exception("Item not found");
    }

    $item_data = $item_res->fetch_assoc();
    if (($item_data['status'] ?? '') !== 'active' || (int) ($item_data['is_visible'] ?? 1) !== 1) {
        throw new Exception("This item is not available");
    }

    if ($days <= 0) {
        if (mall_item_has_tiers($item_data)) {
            $days = mall_price_is_set($item_data['price_7_days'] ?? null) ? 7 : 30;
        } else {
            $days = (int) ($item_data['validity_days'] ?? 0);
        }
    }

    $resolved = mall_resolve_purchase($item_data, $days);
    if (!$resolved['ok']) {
        throw new Exception($resolved['message'] ?: 'This duration is not available for this item');
    }
    $days = (int) $resolved['days'];
    $cost = (float) $resolved['cost'];
    $isFree = !empty($resolved['free']);

    if ($user_res->num_rows === 0) {
        if (!$isFree) {
            throw new Exception("User wallet not found");
        }
        $createWallet = $conn->prepare("INSERT INTO user_coins (user_id, gold_coins, diamond_coins) VALUES (?, 0, 0)");
        $createWallet->bind_param("i", $user_id);
        $createWallet->execute();
        $current_balance = 0.0;
    } else {
        $user_data = $user_res->fetch_assoc();
        $current_balance = floatval($user_data['gold_coins']);
    }

    $owned = mall_owned_valid_backpack($conn, $user_id, $item_id);
    if ($isFree && $owned) {
        throw new Exception("You already have this item");
    }

    if ($current_balance < $cost) {
        throw new Exception("Insufficient coins");
    }

    $new_balance = $current_balance - $cost;
    if ($cost > 0) {
        $update_user = $conn->prepare(
            "UPDATE user_coins SET gold_coins = ? WHERE user_id = ?"
        );
        $update_user->bind_param("di", $new_balance, $user_id);
        if (!$update_user->execute()) {
            throw new Exception("Failed to update user balance.");
        }
    }

    $expiry_date = date('Y-m-d H:i:s', strtotime("+$days days"));
    $category = (string) ($item_data['category'] ?? '');

    if ($owned) {
        $backpack_id = (int) $owned['id'];
        $upd = $conn->prepare("UPDATE backpack SET expires_at = ?, purchased_days = ?, item_category = ? WHERE id = ? AND user_id = ?");
        $upd->bind_param("sisii", $expiry_date, $days, $category, $backpack_id, $user_id);
        if (!$upd->execute()) {
            throw new Exception("Failed to add item to backpack.");
        }
    } else {
        $insert_backpack = $conn->prepare("
            INSERT INTO backpack (user_id, item_id, item_category, purchased_days, expires_at) 
            VALUES (?, ?, ?, ?, ?)
        ");
        $insert_backpack->bind_param(
            "iisis",
            $user_id,
            $item_data['id'],
            $category,
            $days,
            $expiry_date
        );
        if (!$insert_backpack->execute()) {
            throw new Exception("Failed to add item to backpack.");
        }
        $backpack_id = (int) $conn->insert_id;
    }

    if (mall_is_room_headwear($category)) {
        $equip = room_headwear_equip_backpack($conn, $user_id, $backpack_id);
        if (empty($equip['ok'])) {
            throw new Exception($equip['message'] ?? 'Failed to equip item.');
        }
    }

    mall_history_log($conn, [
        'source_type' => 'user_purchase',
        'user_id' => $user_id,
        'item_id' => $item_data['id'],
        'backpack_id' => $backpack_id,
        'days' => $days,
        'price_paid' => $cost,
        'expires_at' => $expiry_date,
    ]);

    $conn->commit();

    echo json_encode([
        "status" => "success",
        "message" => "Item purchased",
        "data" => [
            "new_balance" => $new_balance,
            "item_name" => $item_data['item_name'],
            "expires_at" => mall_iso_expires($expiry_date),
            "backpack_id" => $backpack_id,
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
