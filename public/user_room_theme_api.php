<?php
/**
 * USER ROOM THEME MANAGEMENT API
 * Handles user theme purchases and room applications
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

include 'config.php';
require_once __DIR__ . '/user_exchange_helper.php';

// Handle OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'POST') {
    handlePostRequest();
} elseif ($method === 'GET') {
    handleGetRequest();
} else {
    echo json_encode([
        "status" => "error",
        "message" => "Method not allowed"
    ]);
    http_response_code(405);
}
/**
 * API 9: Extend theme duration
 * POST: extend_theme
 * Parameters: user_id, purchase_id, duration_days
 */
function extendTheme($conn) {
    $user_id = $_POST['user_id'] ?? 0;
    $purchase_id = $_POST['purchase_id'] ?? 0;
    $duration_days = $_POST['duration_days'] ?? 7;
    
    if ($user_id <= 0 || $purchase_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "User ID and Purchase ID are required"
        ]);
        return;
    }
    user_feature_block_exit_if($conn, (int) $user_id, 'wallet');
    
    // Get purchase details
    $purchase_stmt = $conn->prepare("
        SELECT utp.*, rt.name as theme_name, rt.price_amount
        FROM user_theme_purchases utp
        JOIN room_themes rt ON utp.theme_id = rt.id
        WHERE utp.id = ? AND utp.user_id = ? AND utp.is_active = 1
    ");
    $purchase_stmt->bind_param("ii", $purchase_id, $user_id);
    $purchase_stmt->execute();
    $purchase_result = $purchase_stmt->get_result();
    
    if ($purchase_result->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Purchase not found or inactive"
        ]);
        return;
    }
    
    $purchase = $purchase_result->fetch_assoc();
    $price_per_day = $purchase['price_paid'] / $purchase['duration_days'];
    $extension_cost = $price_per_day * $duration_days;
    
    // Check user balance
    $user_stmt = $conn->prepare("
        SELECT diamond_coins 
        FROM users 
        WHERE id = ?
    ");
    $user_stmt->bind_param("i", $user_id);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();
    $user = $user_result->fetch_assoc();
    
    if ($user['diamond_coins'] < $extension_cost) {
        echo json_encode([
            "status" => "error",
            "message" => "Insufficient diamond coins for extension",
            "required" => $extension_cost,
            "available" => $user['diamond_coins']
        ]);
        return;
    }
    
    // Deduct coins
    $deduct_stmt = $conn->prepare("
        UPDATE users 
        SET diamond_coins = diamond_coins - ? 
        WHERE id = ?
    ");
    $deduct_stmt->bind_param("di", $extension_cost, $user_id);
    
    if (!$deduct_stmt->execute()) {
        echo json_encode([
            "status" => "error",
            "message" => "Failed to deduct coins"
        ]);
        return;
    }
    
    // Record transaction
    $transaction_stmt = $conn->prepare("
        INSERT INTO admin_coin_transactions 
        (admin_id, user_id, operation, gold_coins, diamond_coins, reason) 
        VALUES (NULL, ?, 'deduct', 0, ?, 'Theme Extension: {$purchase['theme_name']}')
    ");
    $transaction_stmt->bind_param("id", $user_id, $extension_cost);
    $transaction_stmt->execute();
    
    // Update purchase expiration
    $new_expires_at = date('Y-m-d H:i:s', strtotime($purchase['expires_at'] . " +$duration_days days"));
    
    $update_stmt = $conn->prepare("
        UPDATE user_theme_purchases 
        SET expires_at = ?, 
            price_paid = price_paid + ?,
            duration_days = duration_days + ?
        WHERE id = ?
    ");
    $update_stmt->bind_param("sdii", $new_expires_at, $extension_cost, $duration_days, $purchase_id);
    
    if ($update_stmt->execute()) {
        // Also update room theme application if active
        $update_room_stmt = $conn->prepare("
            UPDATE room_theme_applications 
            SET expires_at = ?
            WHERE purchase_id = ? AND is_active = 1
        ");
        $update_room_stmt->bind_param("si", $new_expires_at, $purchase_id);
        $update_room_stmt->execute();
        
        echo json_encode([
            "status" => "success",
            "message" => "Theme extended successfully",
            "data" => [
                "purchase_id" => $purchase_id,
                "theme_name" => $purchase['theme_name'],
                "extension_cost" => $extension_cost,
                "duration_added" => $duration_days,
                "new_expires_at" => $new_expires_at,
                "remaining_coins" => $user['diamond_coins'] - $extension_cost
            ]
        ]);
    } else {
        // Refund if failed
        $refund_stmt = $conn->prepare("
            UPDATE users 
            SET diamond_coins = diamond_coins + ? 
            WHERE id = ?
        ");
        $refund_stmt->bind_param("di", $extension_cost, $user_id);
        $refund_stmt->execute();
        
        echo json_encode([
            "status" => "error",
            "message" => "Failed to extend theme"
        ]);
    }
}
function handlePostRequest() {
    global $conn;
    
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'purchase_theme':
            purchaseTheme($conn);
            break;
        case 'apply_theme_to_room':
            applyThemeToRoomUser($conn);
            break;
        case 'remove_room_theme':
            removeThemeFromRoomUser($conn);
            break;
        case 'extend_theme':
            extendTheme($conn);
            break;
        default:
            echo json_encode([
                "status" => "error",
                "message" => "Invalid action"
            ]);
    }
}

function handleGetRequest() {
    global $conn;
    
    $action = $_GET['action'] ?? '';
    
    switch ($action) {
        case 'get_available_themes':
            getAvailableThemes($conn);
            break;
        case 'get_purchased_themes':
            getPurchasedThemes($conn);
            break;
        case 'get_user_rooms':
            getUserRooms($conn);
            break;
        case 'get_room_current_theme':
            getRoomCurrentTheme($conn);
            break;
        case 'get_theme_details':
            getThemeDetails($conn);
            break;
        default:
            echo json_encode([
                "status" => "error",
                "message" => "Invalid action"
            ]);
    }
}

// ====================== POST APIs ======================

/**
 * API 1: Purchase a theme
 * POST: purchase_theme
 * Parameters: user_id, theme_id, duration_days
 */
function purchaseTheme($conn) {
    $user_id = $_POST['user_id'] ?? 0;
    $theme_id = $_POST['theme_id'] ?? 0;
    $duration_days = $_POST['duration_days'] ?? 7;
    
    if ($user_id <= 0 || $theme_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "User ID and Theme ID are required"
        ]);
        return;
    }
    user_feature_block_exit_if($conn, (int) $user_id, 'wallet');
    
    // Check if theme exists and get price
    $theme_stmt = $conn->prepare("
        SELECT id, name, price_amount 
        FROM room_themes 
        WHERE id = ? AND is_active = 1
    ");
    $theme_stmt->bind_param("i", $theme_id);
    $theme_stmt->execute();
    $theme_result = $theme_stmt->get_result();
    
    if ($theme_result->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Theme not found or inactive"
        ]);
        return;
    }
    
    $theme = $theme_result->fetch_assoc();
    $price_amount = $theme['price_amount'];
    
    // Check if user already has an active purchase for this theme
    $existing_stmt = $conn->prepare("
        SELECT id 
        FROM user_theme_purchases 
        WHERE user_id = ? AND theme_id = ? AND is_active = 1 
        AND expires_at > NOW()
    ");
    $existing_stmt->bind_param("ii", $user_id, $theme_id);
    $existing_stmt->execute();
    $existing_result = $existing_stmt->get_result();
    
    if ($existing_result->num_rows > 0) {
        echo json_encode([
            "status" => "error",
            "message" => "You already have an active purchase for this theme"
        ]);
        return;
    }
    
    // Check user's diamond coins balance
    $user_stmt = $conn->prepare("
        SELECT diamond_coins 
        FROM users 
        WHERE id = ?
    ");
    $user_stmt->bind_param("i", $user_id);
    $user_stmt->execute();
    $user_result = $user_stmt->get_result();
    $user = $user_result->fetch_assoc();
    
    if ($user['diamond_coins'] < $price_amount) {
        echo json_encode([
            "status" => "error",
            "message" => "Insufficient diamond coins",
            "required" => $price_amount,
            "available" => $user['diamond_coins']
        ]);
        return;
    }
    
    // Deduct coins from user
    $deduct_stmt = $conn->prepare("
        UPDATE users 
        SET diamond_coins = diamond_coins - ? 
        WHERE id = ?
    ");
    $deduct_stmt->bind_param("di", $price_amount, $user_id);
    
    if (!$deduct_stmt->execute()) {
        echo json_encode([
            "status" => "error",
            "message" => "Failed to deduct coins"
        ]);
        return;
    }
    
    // Record transaction
    $transaction_stmt = $conn->prepare("
        INSERT INTO admin_coin_transactions 
        (admin_id, user_id, operation, gold_coins, diamond_coins, reason) 
        VALUES (NULL, ?, 'deduct', 0, ?, 'Theme Purchase: {$theme['name']}')
    ");
    $transaction_stmt->bind_param("id", $user_id, $price_amount);
    $transaction_stmt->execute();
    
    // Create purchase record
    $purchased_at = date('Y-m-d H:i:s');
    $expires_at = date('Y-m-d H:i:s', strtotime("+$duration_days days"));
    
    $purchase_stmt = $conn->prepare("
        INSERT INTO user_theme_purchases 
        (user_id, theme_id, purchased_at, expires_at, price_paid, duration_days) 
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $purchase_stmt->bind_param("iissdi", $user_id, $theme_id, $purchased_at, $expires_at, $price_amount, $duration_days);
    
    if ($purchase_stmt->execute()) {
        $purchase_id = $conn->insert_id;
        
        echo json_encode([
            "status" => "success",
            "message" => "Theme purchased successfully",
            "purchase_id" => $purchase_id,
            "data" => [
                "theme_id" => $theme_id,
                "theme_name" => $theme['name'],
                "price_paid" => $price_amount,
                "purchased_at" => $purchased_at,
                "expires_at" => $expires_at,
                "duration_days" => $duration_days,
                "remaining_coins" => $user['diamond_coins'] - $price_amount
            ]
        ]);
    } else {
        // Refund coins if purchase failed
        $refund_stmt = $conn->prepare("
            UPDATE users 
            SET diamond_coins = diamond_coins + ? 
            WHERE id = ?
        ");
        $refund_stmt->bind_param("di", $price_amount, $user_id);
        $refund_stmt->execute();
        
        echo json_encode([
            "status" => "error",
            "message" => "Failed to complete purchase"
        ]);
    }
}

/**
 * API 2: Apply theme to room
 * POST: apply_theme_to_room
 * Parameters: user_id, room_id, theme_id
 */
function applyThemeToRoomUser($conn) {
    $user_id = $_POST['user_id'] ?? 0;
    $room_id = $_POST['room_id'] ?? 0;
    $theme_id = $_POST['theme_id'] ?? 0;
    
    if ($user_id <= 0 || $room_id <= 0 || $theme_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "User ID, Room ID, and Theme ID are required"
        ]);
        return;
    }
    
    // Check if user owns the room
    $room_stmt = $conn->prepare("
        SELECT id, creator_id, name 
        FROM rooms 
        WHERE id = ?
    ");
    $room_stmt->bind_param("i", $room_id);
    $room_stmt->execute();
    $room_result = $room_stmt->get_result();
    
    if ($room_result->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Room not found"
        ]);
        return;
    }
    
    $room = $room_result->fetch_assoc();
    
    if ($room['creator_id'] != $user_id) {
        echo json_encode([
            "status" => "error",
            "message" => "You don't own this room"
        ]);
        return;
    }
    
    // Check if user has an active purchase for this theme
    $purchase_stmt = $conn->prepare("
        SELECT id, expires_at 
        FROM user_theme_purchases 
        WHERE user_id = ? AND theme_id = ? AND is_active = 1 
        AND expires_at > NOW() AND status = 'active'
        ORDER BY expires_at DESC
        LIMIT 1
    ");
    $purchase_stmt->bind_param("ii", $user_id, $theme_id);
    $purchase_stmt->execute();
    $purchase_result = $purchase_stmt->get_result();
    
    if ($purchase_result->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "You don't have an active purchase for this theme"
        ]);
        return;
    }
    
    $purchase = $purchase_result->fetch_assoc();
    $purchase_id = $purchase['id'];
    $expires_at = $purchase['expires_at'];
    
    // Deactivate any existing theme for this room
    $deactivate_stmt = $conn->prepare("
        UPDATE room_theme_applications 
        SET is_active = 0 
        WHERE room_id = ? AND is_active = 1
    ");
    $deactivate_stmt->bind_param("i", $room_id);
    $deactivate_stmt->execute();
    
    // Apply new theme to room
    $applied_at = date('Y-m-d H:i:s');
    
    $apply_stmt = $conn->prepare("
        INSERT INTO room_theme_applications 
        (room_id, theme_id, user_id, purchase_id, applied_at, expires_at) 
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $apply_stmt->bind_param("iiiiss", $room_id, $theme_id, $user_id, $purchase_id, $applied_at, $expires_at);
    
    if ($apply_stmt->execute()) {
        // Update room's theme in rooms table if you have that column
        // If you don't have a column, you can skip this part
        
        echo json_encode([
            "status" => "success",
            "message" => "Theme applied to room successfully",
            "data" => [
                "room_id" => $room_id,
                "room_name" => $room['name'],
                "theme_id" => $theme_id,
                "applied_at" => $applied_at,
                "expires_at" => $expires_at
            ]
        ]);
    } else {
        echo json_encode([
            "status" => "error",
            "message" => "Failed to apply theme to room"
        ]);
    }
}

/**
 * API 3: Remove theme from room
 * POST: remove_room_theme
 * Parameters: user_id, room_id
 */
function removeThemeFromRoomUser($conn) {
    $user_id = $_POST['user_id'] ?? 0;
    $room_id = $_POST['room_id'] ?? 0;
    
    if ($user_id <= 0 || $room_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "User ID and Room ID are required"
        ]);
        return;
    }
    
    // Check if user owns the room
    $room_stmt = $conn->prepare("
        SELECT creator_id 
        FROM rooms 
        WHERE id = ?
    ");
    $room_stmt->bind_param("i", $room_id);
    $room_stmt->execute();
    $room_result = $room_stmt->get_result();
    
    if ($room_result->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Room not found"
        ]);
        return;
    }
    
    $room = $room_result->fetch_assoc();
    
    if ($room['creator_id'] != $user_id) {
        echo json_encode([
            "status" => "error",
            "message" => "You don't own this room"
        ]);
        return;
    }
    
    // Remove theme from room
    $remove_stmt = $conn->prepare("
        UPDATE room_theme_applications 
        SET is_active = 0 
        WHERE room_id = ? AND is_active = 1
    ");
    $remove_stmt->bind_param("i", $room_id);
    
    if ($remove_stmt->execute()) {
        $affected_rows = $conn->affected_rows;
        
        echo json_encode([
            "status" => "success",
            "message" => "Theme removed from room successfully",
            "room_id" => $room_id,
            "themes_removed" => $affected_rows
        ]);
    } else {
        echo json_encode([
            "status" => "error",
            "message" => "Failed to remove theme from room"
        ]);
    }
}

// ====================== GET APIs ======================

/**
 * API 4: Get available themes for purchase
 * GET: get_available_themes
 * Parameters: None
 */
function getAvailableThemes($conn) {
    $stmt = $conn->prepare("
        SELECT 
            id, 
            name, 
            description, 
            theme_image, 
            price_duration, 
            price_amount,
            created_at
        FROM room_themes 
        WHERE is_active = 1
        ORDER BY price_amount ASC, created_at DESC
    ");
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    $themes = [];
    while ($row = $result->fetch_assoc()) {
        $themes[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "data" => $themes,
        "total" => count($themes)
    ]);
}

/**
 * API 5: Get user's purchased themes
 * GET: get_purchased_themes
 * Parameters: user_id
 */
function getPurchasedThemes($conn) {
    $user_id = $_GET['user_id'] ?? 0;
    
    if ($user_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "User ID is required"
        ]);
        return;
    }
    
    $stmt = $conn->prepare("
        SELECT 
            utp.*,
            rt.name as theme_name,
            rt.description as theme_description,
            rt.theme_image,
            DATEDIFF(utp.expires_at, NOW()) as days_remaining,
            (SELECT COUNT(*) FROM room_theme_applications rta WHERE rta.purchase_id = utp.id AND rta.is_active = 1) as is_applied
        FROM user_theme_purchases utp
        JOIN room_themes rt ON utp.theme_id = rt.id
        WHERE utp.user_id = ? 
        AND utp.is_active = 1
        AND utp.expires_at > NOW()
        ORDER BY utp.purchased_at DESC
    ");
    
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $themes = [];
    while ($row = $result->fetch_assoc()) {
        $themes[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "data" => $themes,
        "total" => count($themes)
    ]);
}

/**
 * API 6: Get user's rooms
 * GET: get_user_rooms
 * Parameters: user_id
 */
function getUserRooms($conn) {
    $user_id = $_GET['user_id'] ?? 0;
    
    if ($user_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "User ID is required"
        ]);
        return;
    }
    
    $stmt = $conn->prepare("
        SELECT 
            r.*,
            (SELECT rt.theme_image FROM room_theme_applications rta 
             JOIN room_themes rt ON rta.theme_id = rt.id 
             WHERE rta.room_id = r.id AND rta.is_active = 1 LIMIT 1) as current_theme_image
        FROM rooms r
        WHERE r.creator_id = ?
        AND r.status = 'open'
        ORDER BY r.created_at DESC
    ");
    
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $rooms = [];
    while ($row = $result->fetch_assoc()) {
        $rooms[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "data" => $rooms,
        "total" => count($rooms)
    ]);
}

/**
 * API 7: Get current theme of a room
 * GET: get_room_current_theme
 * Parameters: room_id
 */
function getRoomCurrentTheme($conn) {
    $room_id = $_GET['room_id'] ?? 0;
    
    if ($room_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Room ID is required"
        ]);
        return;
    }
    
    $stmt = $conn->prepare("
        SELECT 
            rta.*,
            rt.name as theme_name,
            rt.description as theme_description,
            rt.theme_image,
            u.username as applied_by_username,
            DATEDIFF(rta.expires_at, NOW()) as days_remaining
        FROM room_theme_applications rta
        JOIN room_themes rt ON rta.theme_id = rt.id
        JOIN users u ON rta.user_id = u.id
        WHERE rta.room_id = ? AND rta.is_active = 1
        ORDER BY rta.applied_at DESC
        LIMIT 1
    ");
    
    $stmt->bind_param("i", $room_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode([
            "status" => "success",
            "message" => "No theme applied to this room",
            "data" => null
        ]);
        return;
    }
    
    $theme = $result->fetch_assoc();
    
    echo json_encode([
        "status" => "success",
        "data" => $theme
    ]);
}

/**
 * API 8: Get theme details
 * GET: get_theme_details
 * Parameters: theme_id
 */
function getThemeDetails($conn) {
    $theme_id = $_GET['theme_id'] ?? 0;
    
    if ($theme_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Theme ID is required"
        ]);
        return;
    }
    
    $stmt = $conn->prepare("
        SELECT 
            rt.*,
            (SELECT COUNT(*) FROM user_theme_purchases utp WHERE utp.theme_id = rt.id AND utp.is_active = 1) as total_purchases,
            (SELECT COUNT(*) FROM room_theme_applications rta WHERE rta.theme_id = rt.id AND rta.is_active = 1) as active_applications
        FROM room_themes rt
        WHERE rt.id = ?
    ");
    
    $stmt->bind_param("i", $theme_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Theme not found"
        ]);
        return;
    }
    
    $theme = $result->fetch_assoc();
    
    echo json_encode([
        "status" => "success",
        "data" => $theme
    ]);
}
?>



































































