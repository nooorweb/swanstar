<?php
/**
 * CUSTOM ROOM THEMES API - PUBLIC ENDPOINT FOR MOBILE APP
 * Handles user theme uploads, purchases, and room theme selection
 * 
 * BASE URL: https://swanstarvoice.online/custom_room_themes_api.php
 * 
 * ============================================
 * POST ENDPOINTS - PARAMETERS
 * ============================================
 * 
 * 1. upload_custom_theme (POST - form-data)
 *    - action: "upload_custom_theme" (string, required)
 *    - user_id: User ID uploading the theme (integer, required)
 *    - room_id: Room this custom theme belongs to (integer, required)
 *    - theme_name: Name of the theme (string, required)
 *    - description: Description of the theme (string, optional)
 *    - theme_image: Image file - JPG/PNG/GIF, max 10MB (file, required)
 *    Debit: 15,000 gold coins at upload. Admin approval does NOT convert to admin_official.
 * 
 * 2. purchase_theme (POST - form-data or x-www-form-urlencoded)
 *    - action: "purchase_theme" (string, required)
 *    - user_id, theme_id, room_id (integers, required)
 *    Debit point for paid admin catalog. Idempotent per (user_id, room_id, theme_id):
 *    already owned → no second charge, still applies, message "Already purchased".
 * 
 * 3. select_room_theme (POST - form-data or x-www-form-urlencoded)
 *    - action: "select_room_theme" (string, required)
 *    - user_id: Room owner or room admin (integer, required)
 *    - room_id: Room ID where theme will be applied (integer, required)
 *    - purchase_id: Purchase ID from get_my_purchases (optional if theme_id sent)
 *    - theme_id: Admin catalog theme (optional if purchase_id sent)
 *
 * 6. apply_room_theme (POST) — same as select_room_theme (theme_id or purchase_id)
 *    APPLY ONLY. Never deducts coins.
 * 7. clear_room_theme (POST)
 *    - user_id, room_id — removes room theme; room falls back to admin global default
 * 
 * 4. get_my_themes (POST - form-data or x-www-form-urlencoded)
 *    - action: "get_my_themes" (string, required)
 *    - user_id: User ID (integer, required)
 * 
 * 5. get_my_purchases (POST - form-data or x-www-form-urlencoded)
 *    - action: "get_my_purchases" (string, required)
 *    - user_id: User ID (integer, required)
 * 
 * ============================================
 * GET ENDPOINTS - PARAMETERS
 * ============================================
 * 
 * 1. get_available_themes (GET)
 *    - action: "get_available_themes" (string, required)
 *    - user_id: marks purchased_by_user + purchase_id (integer, optional)
 *    - room_id: include that room's custom themes only (integer, optional)
 *    - search: Search term for theme name/description (string, optional)
 *    Returns global admin catalog + custom themes for room_id only (never another room's custom).
 * 
 * 2. get_room_theme (GET)
 *    - action: "get_room_theme" (string, required)
 *    - room_id: Room ID (integer, required)
 * 
 * 3. get_theme_details (GET)
 *    - action: "get_theme_details" (string, required)
 *    - theme_id: Theme ID (integer, required)
 * 
 * 4. get_user_upload_status (GET)
 *    - action: "get_user_upload_status" (string, required)
 *    - user_id: User ID (integer, required)
 */

// Enable error reporting for debugging (disable in production)
error_reporting(E_ALL);
ini_set('display_errors', 0); // Don't display errors, but log them
ini_set('log_errors', 1);

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

require_once __DIR__ . '/room_theme_resolve_helper.php';
require_once __DIR__ . '/user_exchange_helper.php';

// Set error handler to return JSON errors
set_error_handler(function($severity, $message, $file, $line) {
    if (error_reporting() & $severity) {
        http_response_code(500);
        echo json_encode([
            "status" => "error",
            "message" => "Server error: " . $message . " in " . $file . " on line " . $line
        ]);
        exit;
    }
});

// Set exception handler
set_exception_handler(function($exception) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Exception: " . $exception->getMessage() . " in " . $exception->getFile() . " on line " . $exception->getLine()
    ]);
    exit;
});

try {
    include 'config.php';
    
    // Check database connection
    if (!isset($conn) || !$conn || $conn->connect_error) {
        throw new Exception("Database connection failed: " . (isset($conn) ? $conn->connect_error : "Connection not established"));
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Configuration error: " . $e->getMessage()
    ]);
    exit;
}

// Handle OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'POST') {
        handlePostRequest();
    } elseif ($method === 'GET') {
        handleGetRequest();
    } else {
        http_response_code(405);
        echo json_encode([
            "status" => "error",
            "message" => "Method not allowed. Use POST or GET."
        ]);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Unexpected error: " . $e->getMessage()
    ]);
}

function handlePostRequest() {
    global $conn;
    
    try {
        $action = $_POST['action'] ?? '';
        
        if (empty($action)) {
            echo json_encode([
                "status" => "error",
                "message" => "Action parameter is required"
            ]);
            return;
        }
        
        switch ($action) {
            case 'upload_custom_theme':
                uploadCustomTheme($conn);
                break;
            case 'purchase_theme':
                purchaseTheme($conn);
                break;
            case 'select_room_theme':
            case 'apply_room_theme':
            case 'select_theme':
                selectRoomTheme($conn);
                break;
            case 'clear_room_theme':
            case 'remove_room_theme':
            case 'deactivate_room_theme':
                clearRoomTheme($conn);
                break;
            case 'get_my_themes':
                getMyThemes($conn);
                break;
            case 'get_my_purchases':
                getMyPurchases($conn);
                break;
            default:
                echo json_encode([
                    "status" => "error",
                    "message" => "Invalid action. Available: upload_custom_theme, purchase_theme, select_room_theme, apply_room_theme, clear_room_theme, get_my_themes, get_my_purchases"
                ]);
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            "status" => "error",
            "message" => "Request handling error: " . $e->getMessage()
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
        case 'get_room_theme':
            getRoomTheme($conn);
            break;
        case 'get_theme_details':
            getThemeDetails($conn);
            break;
        case 'get_user_upload_status':
            getUserUploadStatus($conn);
            break;
        default:
            echo json_encode([
                "status" => "error",
                "message" => "Invalid action. Available: get_available_themes, get_room_theme, get_theme_details, get_user_upload_status"
            ]);
    }
}

/**
 * Upload custom theme (user upload)
 * Price: 15,000 Gold Coins (deducted immediately)
 * Status: Pending (awaiting admin approval)
 */
function uploadCustomTheme($conn) {
    $user_id = intval($_POST['user_id'] ?? 0);
    $theme_name = trim($_POST['theme_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $room_id = intval($_POST['room_id'] ?? 0);
    
    if ($user_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Valid user_id is required"
        ]);
        return;
    }

    user_feature_block_exit_if($conn, $user_id, 'wallet');

    if ($room_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "room_id is required"
        ]);
        return;
    }
    
    if (empty($theme_name)) {
        echo json_encode([
            "status" => "error",
            "message" => "Theme name is required"
        ]);
        return;
    }
    
    // Check if user exists
    $user_check = $conn->prepare("SELECT id FROM users WHERE id = ?");
    $user_check->bind_param("i", $user_id);
    $user_check->execute();
    if ($user_check->get_result()->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "User not found"
        ]);
        return;
    }
    $user_check->close();

    room_theme_ensure_schema($conn);
    if (!room_theme_can_manage($conn, $room_id, $user_id)) {
        echo json_encode([
            "status" => "error",
            "message" => "Only the room owner or room admin can upload a theme for this room"
        ]);
        return;
    }
    
    // Check user's gold coins balance
    $coins_check = $conn->prepare("SELECT gold_coins FROM user_coins WHERE user_id = ? FOR UPDATE");
    $coins_check->bind_param("i", $user_id);
    $coins_check->execute();
    $coins_result = $coins_check->get_result();
    
    if ($coins_result->num_rows === 0) {
        // Create coins account if doesn't exist
        $create_coins = $conn->prepare("INSERT INTO user_coins (user_id, gold_coins, diamond_coins) VALUES (?, 0.00, 0.00)");
        $create_coins->bind_param("i", $user_id);
        $create_coins->execute();
        $create_coins->close();
        $user_coins = 0;
    } else {
        $coins_row = $coins_result->fetch_assoc();
        $user_coins = floatval($coins_row['gold_coins']);
    }
    $coins_check->close();
    
    $theme_price = 15000.00; // Fixed price for user custom themes
    
    if ($user_coins < $theme_price) {
        echo json_encode([
            "status" => "error",
            "message" => "Insufficient gold coins. Required: 15,000 coins"
        ]);
        return;
    }
    
    // Handle file upload
    if (!isset($_FILES['theme_image'])) {
        echo json_encode([
            "status" => "error",
            "message" => "Theme image file is required. Make sure to use multipart/form-data for file upload."
        ]);
        return;
    }
    
    $file = $_FILES['theme_image'];
    
    // Check for upload errors
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error_messages = [
            UPLOAD_ERR_INI_SIZE => "File exceeds upload_max_filesize in php.ini",
            UPLOAD_ERR_FORM_SIZE => "File exceeds MAX_FILE_SIZE in HTML form",
            UPLOAD_ERR_PARTIAL => "File was only partially uploaded",
            UPLOAD_ERR_NO_FILE => "No file was uploaded",
            UPLOAD_ERR_NO_TMP_DIR => "Missing temporary folder",
            UPLOAD_ERR_CANT_WRITE => "Failed to write file to disk",
            UPLOAD_ERR_EXTENSION => "File upload stopped by extension"
        ];
        $error_msg = $error_messages[$file['error']] ?? "Unknown upload error (code: " . $file['error'] . ")";
        echo json_encode([
            "status" => "error",
            "message" => "File upload error: " . $error_msg
        ]);
        return;
    }
    
    $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
    $max_size = 10 * 1024 * 1024; // 10MB
    
    if (!in_array($file['type'], $allowed_types)) {
        echo json_encode([
            "status" => "error",
            "message" => "Invalid file type: " . $file['type'] . ". Only JPG, PNG, GIF allowed"
        ]);
        return;
    }
    
    if ($file['size'] > $max_size) {
        echo json_encode([
            "status" => "error",
            "message" => "File size (" . round($file['size'] / 1024 / 1024, 2) . "MB) exceeds 10MB limit"
        ]);
        return;
    }
    
    // Create upload directory if it doesn't exist
    $upload_dir = __DIR__ . '/uploads/custom_themes/';
    if (!is_dir($upload_dir)) {
        if (!mkdir($upload_dir, 0777, true)) {
            echo json_encode([
                "status" => "error",
                "message" => "Failed to create upload directory: " . $upload_dir
            ]);
            return;
        }
    }
    
    // Check if directory is writable
    if (!is_writable($upload_dir)) {
        echo json_encode([
            "status" => "error",
            "message" => "Upload directory is not writable: " . $upload_dir
        ]);
        return;
    }
    
    // Generate unique filename
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, ['jpg', 'jpeg', 'png', 'gif'])) {
        echo json_encode([
            "status" => "error",
            "message" => "Invalid file extension: " . $extension
        ]);
        return;
    }
    
    $unique_name = 'theme_' . time() . '_' . uniqid() . '.' . $extension;
    $file_path = $upload_dir . $unique_name;
    $relative_path = 'uploads/custom_themes/' . $unique_name;
    
    if (!move_uploaded_file($file['tmp_name'], $file_path)) {
        echo json_encode([
            "status" => "error",
            "message" => "Failed to move uploaded file. Check directory permissions."
        ]);
        return;
    }
    
    // Start transaction
    if (!$conn->begin_transaction()) {
        // Delete uploaded file on error
        if (file_exists($file_path)) {
            unlink($file_path);
        }
        echo json_encode([
            "status" => "error",
            "message" => "Failed to start database transaction: " . $conn->error
        ]);
        return;
    }
    
    try {
        // Deduct coins
        $deduct_coins = $conn->prepare("
            UPDATE user_coins 
            SET gold_coins = gold_coins - ?, updated_at = NOW() 
            WHERE user_id = ?
        ");
        if (!$deduct_coins) {
            throw new Exception("Failed to prepare coins update: " . $conn->error);
        }
        $deduct_coins->bind_param("di", $theme_price, $user_id);
        if (!$deduct_coins->execute()) {
            throw new Exception("Failed to deduct coins: " . $deduct_coins->error);
        }
        $deduct_coins->close();
        
        // Record transaction
        $transaction_stmt = $conn->prepare("
            INSERT INTO coin_transactions 
            (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, created_at) 
            VALUES (?, 0, ?, 0, 'theme_up', NOW())
        ");
        if (!$transaction_stmt) {
            throw new Exception("Failed to prepare transaction insert: " . $conn->error);
        }
        $transaction_stmt->bind_param("id", $user_id, $theme_price);
        if (!$transaction_stmt->execute()) {
            throw new Exception("Failed to insert transaction: " . $transaction_stmt->error);
        }
        $transaction_id = $transaction_stmt->insert_id;
        $transaction_stmt->close();
        
        // Insert theme (status: pending)
        $media_type = room_theme_media_type_from_path($relative_path);
        $insert_theme = $conn->prepare("
            INSERT INTO custom_room_themes 
            (user_id, room_id, name, description, theme_image, media_type, theme_type, status, price_coins, validity_days, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, 'user_upload', 'pending', ?, 7, NOW())
        ");
        if (!$insert_theme) {
            throw new Exception("Failed to prepare theme insert: " . $conn->error);
        }
        $insert_theme->bind_param("iissssd", $user_id, $room_id, $theme_name, $description, $relative_path, $media_type, $theme_price);
        if (!$insert_theme->execute()) {
            throw new Exception("Failed to insert theme: " . $insert_theme->error);
        }
        $theme_id = $insert_theme->insert_id;
        $insert_theme->close();

        $purchase = room_theme_ensure_purchase(
            $conn,
            $user_id,
            (int) $theme_id,
            $room_id,
            'user_upload',
            (float) $theme_price,
            7,
            $transaction_id
        );
        
        if (!$conn->commit()) {
            throw new Exception("Failed to commit transaction: " . $conn->error);
        }
        
        // Get full URL for theme image
        $base_url = "https://swanstarvoice.online/";
        $theme_image_url = $base_url . $relative_path;
        
        echo json_encode([
            "status" => "success",
            "message" => "Theme uploaded successfully. Awaiting admin approval.",
            "data" => [
                "theme_id" => $theme_id,
                "theme_name" => $theme_name,
                "theme_image" => $theme_image_url,
                "room_id" => $room_id,
                "user_id" => $user_id,
                "theme_type" => "user_upload",
                "status" => "pending",
                "price_coins" => $theme_price,
                "is_free" => false,
                "purchase_id" => $purchase ? (int) $purchase['id'] : 0,
                "coins_deducted" => $theme_price,
                "transaction_id" => $transaction_id
            ]
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
        // Delete uploaded file on error
        if (isset($file_path) && file_exists($file_path)) {
            @unlink($file_path);
        }
        http_response_code(500);
        echo json_encode([
            "status" => "error",
            "message" => "Failed to process theme upload: " . $e->getMessage()
        ]);
    }
}

/**
 * Purchase theme. Debit happens HERE for paid admin catalog only.
 * Idempotent per (user_id, room_id, theme_id): already owned → no second charge, still apply.
 */
function purchaseTheme($conn) {
    $user_id = intval($_POST['user_id'] ?? 0);
    $theme_id = intval($_POST['theme_id'] ?? 0);
    $room_id = intval($_POST['room_id'] ?? 0);
    
    if ($user_id <= 0 || $theme_id <= 0 || $room_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "user_id, theme_id, and room_id are required"
        ]);
        return;
    }

    user_feature_block_exit_if($conn, $user_id, 'wallet');

    room_theme_ensure_schema($conn);
    
    $theme_stmt = $conn->prepare("
        SELECT id, name, theme_image, price_coins, validity_days, theme_type, status, is_active, user_id, room_id
        FROM custom_room_themes 
        WHERE id = ?
        LIMIT 1
    ");
    $theme_stmt->bind_param("i", $theme_id);
    $theme_stmt->execute();
    $theme = $theme_stmt->get_result()->fetch_assoc();
    $theme_stmt->close();
    
    if (!$theme) {
        echo json_encode([
            "status" => "error",
            "message" => "Theme not found or not available for purchase"
        ]);
        return;
    }
    
    if ($theme['status'] !== 'approved' || (int) $theme['is_active'] !== 1) {
        echo json_encode([
            "status" => "error",
            "message" => "Theme is not available for purchase"
        ]);
        return;
    }

    $is_custom = (($theme['theme_type'] ?? '') === 'user_upload');
    $is_official = room_theme_is_global_official($theme);
    if ($is_custom && !room_theme_is_custom_for_room($theme, $room_id, $user_id)) {
        echo json_encode([
            "status" => "error",
            "message" => "This custom theme can only be used in its own room"
        ]);
        return;
    }
    if (!$is_custom && !$is_official) {
        echo json_encode([
            "status" => "error",
            "message" => "Theme not found or not available for purchase"
        ]);
        return;
    }
    
    $room_check = $conn->prepare("SELECT id FROM rooms WHERE id = ?");
    $room_check->bind_param("i", $room_id);
    $room_check->execute();
    if ($room_check->get_result()->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Room not found"
        ]);
        return;
    }
    $room_check->close();

    $price = floatval($theme['price_coins']);
    $validity_days = max(1, intval($theme['validity_days']));
    $already = room_theme_find_purchase($conn, $user_id, $theme_id, $room_id);
    $owns_custom = $is_custom && (int) ($theme['user_id'] ?? 0) === $user_id;

    $respond_already = function ($purchase) use ($conn, $room_id, $theme_id, $theme) {
        $purchase = room_theme_touch_purchase($conn, $purchase, max(1, (int) ($theme['validity_days'] ?? 7)));
        $purchase_id = (int) ($purchase['id'] ?? 0);
        $expires_at = $purchase['expires_at'] ?? date('Y-m-d H:i:s', strtotime('+10 years'));
        if (!room_theme_apply($conn, $room_id, $theme_id, $purchase_id, $expires_at)) {
            echo json_encode([
                "status" => "error",
                "message" => "Already purchased, but failed to apply theme"
            ]);
            return;
        }
        $resolved = room_theme_resolve($conn, $room_id);
        room_theme_broadcast($room_id, $resolved);
        echo json_encode([
            "status" => "success",
            "message" => "Already purchased",
            "already_purchased" => true,
            "coins_charged" => 0,
            "data" => [
                "purchase_id" => $purchase_id,
                "theme_id" => $theme_id,
                "theme_name" => $theme['name'],
                "theme_image" => room_theme_full_url($theme['theme_image']),
                "room_id" => $room_id,
                "expires_at" => $expires_at,
                "coins_paid" => 0,
                "purchased_by_user" => true
            ]
        ]);
    };

    if ($already) {
        $respond_already($already);
        return;
    }
    if ($owns_custom) {
        $purchase = room_theme_ensure_purchase(
            $conn,
            $user_id,
            $theme_id,
            $room_id,
            'user_upload',
            $price,
            $validity_days,
            null
        );
        if (!$purchase) {
            echo json_encode([
                "status" => "error",
                "message" => "Already purchased"
            ]);
            return;
        }
        $respond_already($purchase);
        return;
    }

    if ($is_custom) {
        echo json_encode([
            "status" => "error",
            "message" => "This custom theme can only be used by the owner of that room"
        ]);
        return;
    }
    
    $conn->begin_transaction();
    
    try {
        $existing = room_theme_find_purchase($conn, $user_id, $theme_id, $room_id);
        if ($existing) {
            $conn->commit();
            $respond_already($existing);
            return;
        }

        $transaction_id = null;
        if ($price > 0) {
            $coins_check = $conn->prepare("SELECT gold_coins FROM user_coins WHERE user_id = ? FOR UPDATE");
            $coins_check->bind_param("i", $user_id);
            $coins_check->execute();
            $coins_result = $coins_check->get_result();
            if ($coins_result->num_rows === 0) {
                $create_coins = $conn->prepare("INSERT INTO user_coins (user_id, gold_coins, diamond_coins) VALUES (?, 0.00, 0.00)");
                $create_coins->bind_param("i", $user_id);
                $create_coins->execute();
                $create_coins->close();
                $user_coins = 0;
            } else {
                $user_coins = floatval($coins_result->fetch_assoc()['gold_coins']);
            }
            $coins_check->close();
            if ($user_coins < $price) {
                $conn->rollback();
                echo json_encode([
                    "status" => "error",
                    "message" => "Insufficient gold coins. Required: " . number_format($price, 0) . " coins"
                ]);
                return;
            }

            $deduct_coins = $conn->prepare("
                UPDATE user_coins 
                SET gold_coins = gold_coins - ?, updated_at = NOW() 
                WHERE user_id = ?
            ");
            $deduct_coins->bind_param("di", $price, $user_id);
            $deduct_coins->execute();
            $deduct_coins->close();
            
            $transaction_stmt = $conn->prepare("
                INSERT INTO coin_transactions 
                (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, created_at) 
                VALUES (?, 0, ?, 0, 'theme_buy', NOW())
            ");
            $transaction_stmt->bind_param("id", $user_id, $price);
            $transaction_stmt->execute();
            $transaction_id = $transaction_stmt->insert_id;
            $transaction_stmt->close();
        }

        $purchase = room_theme_ensure_purchase(
            $conn,
            $user_id,
            $theme_id,
            $room_id,
            'admin_official',
            $price,
            $validity_days,
            $transaction_id
        );
        if (!$purchase) {
            throw new Exception('Failed to record theme purchase');
        }
        $purchase_id = (int) $purchase['id'];
        $expires_at = $purchase['expires_at'];
        if (!room_theme_apply($conn, $room_id, $theme_id, $purchase_id, $expires_at)) {
            throw new Exception('Failed to apply theme');
        }
        
        $conn->commit();
        $resolved = room_theme_resolve($conn, $room_id);
        room_theme_broadcast($room_id, $resolved);
        
        echo json_encode([
            "status" => "success",
            "message" => "Theme purchased and applied successfully",
            "already_purchased" => false,
            "coins_charged" => $price,
            "data" => [
                "purchase_id" => $purchase_id,
                "theme_id" => $theme_id,
                "theme_name" => $theme['name'],
                "theme_image" => room_theme_full_url($theme['theme_image']),
                "room_id" => $room_id,
                "expires_at" => $expires_at,
                "coins_paid" => $price,
                "purchased_by_user" => true
            ]
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode([
            "status" => "error",
            "message" => "Failed to purchase theme: " . $e->getMessage()
        ]);
    }
}

/**
 * Select / apply theme for a room (owner or room admin only).
 * APPLY ONLY — never deducts coins. Paid catalog must already be purchased for this room.
 */
function selectRoomTheme($conn) {
    $user_id = intval($_POST['user_id'] ?? 0);
    $purchase_id = intval($_POST['purchase_id'] ?? 0);
    $theme_id = intval($_POST['theme_id'] ?? 0);
    $room_id = intval($_POST['room_id'] ?? 0);

    if ($user_id <= 0 || $room_id <= 0 || ($purchase_id <= 0 && $theme_id <= 0)) {
        echo json_encode([
            "status" => "error",
            "message" => "user_id, room_id, and purchase_id or theme_id are required"
        ]);
        return;
    }

    if (!room_theme_can_manage($conn, $room_id, $user_id)) {
        echo json_encode([
            "status" => "error",
            "message" => "Only the room owner or room admin can apply a theme"
        ]);
        return;
    }

    room_theme_ensure_schema($conn);
    $expires_at = date('Y-m-d H:i:s', strtotime('+10 years'));
    $theme_name = '';
    $theme_image = '';

    if ($purchase_id > 0) {
        $purchase_stmt = $conn->prepare("
            SELECT rtp.*, crt.theme_image, crt.name as theme_name, crt.theme_type, crt.room_id AS theme_room_id, crt.user_id AS theme_user_id, crt.price_coins
            FROM room_theme_purchases rtp
            JOIN custom_room_themes crt ON rtp.theme_id = crt.id
            WHERE rtp.id = ? AND rtp.user_id = ? AND rtp.is_active = 1
            AND rtp.expires_at > NOW()
        ");
        $purchase_stmt->bind_param("ii", $purchase_id, $user_id);
        $purchase_stmt->execute();
        $purchase_result = $purchase_stmt->get_result();
        if ($purchase_result->num_rows === 0) {
            echo json_encode([
                "status" => "error",
                "message" => "Purchase not found, expired, or doesn't belong to you"
            ]);
            return;
        }
        $purchase = $purchase_result->fetch_assoc();
        $purchase_stmt->close();
        if ((int) $purchase['room_id'] !== $room_id) {
            echo json_encode([
                "status" => "error",
                "message" => "This purchase belongs to another room"
            ]);
            return;
        }
        $purchase = room_theme_touch_purchase($conn, $purchase, (int) ($purchase['validity_days'] ?? 7));
        $theme_id = (int) $purchase['theme_id'];
        $expires_at = $purchase['expires_at'];
        $theme_name = $purchase['theme_name'];
        $theme_image = $purchase['theme_image'];
    } else {
        $theme_stmt = $conn->prepare("
            SELECT id, name, theme_image, price_coins, validity_days, theme_type, status, is_active, room_id, user_id
            FROM custom_room_themes
            WHERE id = ? AND status = 'approved' AND is_active = 1
            LIMIT 1
        ");
        $theme_stmt->bind_param("i", $theme_id);
        $theme_stmt->execute();
        $theme = $theme_stmt->get_result()->fetch_assoc();
        $theme_stmt->close();
        if (!$theme) {
            echo json_encode([
                "status" => "error",
                "message" => "Theme not found or not available"
            ]);
            return;
        }
        $is_custom = (($theme['theme_type'] ?? '') === 'user_upload');
        if ($is_custom && !room_theme_is_custom_for_room($theme, $room_id, $user_id)) {
            echo json_encode([
                "status" => "error",
                "message" => "This custom theme can only be used in its own room"
            ]);
            return;
        }

        if ($is_custom && (int) ($theme['room_id'] ?? 0) <= 0) {
            room_theme_bind_custom_room($conn, $theme_id, $room_id);
        }

        $owned = room_theme_find_purchase($conn, $user_id, $theme_id, $room_id);
        if (!$owned && $is_custom && (int) ($theme['user_id'] ?? 0) === $user_id) {
            $owned = room_theme_ensure_purchase(
                $conn,
                $user_id,
                $theme_id,
                $room_id,
                'user_upload',
                floatval($theme['price_coins']),
                max(1, (int) ($theme['validity_days'] ?? 7)),
                null
            );
        } elseif ($owned) {
            $owned = room_theme_touch_purchase($conn, $owned, max(1, (int) ($theme['validity_days'] ?? 7)));
        }

        if ($owned) {
            $purchase_id = (int) $owned['id'];
            $expires_at = $owned['expires_at'];
        } elseif (room_theme_is_free_flag($theme)) {
            $purchase_id = 0;
            $expires_at = date('Y-m-d H:i:s', strtotime('+10 years'));
        } elseif (room_theme_is_global_official($theme) && floatval($theme['price_coins']) > 0) {
            echo json_encode([
                "status" => "error",
                "message" => "Please purchase this paid theme before applying it"
            ]);
            return;
        } else {
            echo json_encode([
                "status" => "error",
                "message" => "Please purchase this paid theme before applying it"
            ]);
            return;
        }
        $theme_name = $theme['name'];
        $theme_image = $theme['theme_image'];
    }

    $room_check = $conn->prepare("SELECT id FROM rooms WHERE id = ?");
    $room_check->bind_param("i", $room_id);
    $room_check->execute();
    if ($room_check->get_result()->num_rows === 0) {
        echo json_encode(["status" => "error", "message" => "Room not found"]);
        return;
    }
    $room_check->close();

    $conn->begin_transaction();
    try {
        if (!room_theme_apply($conn, $room_id, $theme_id, $purchase_id, $expires_at)) {
            throw new Exception('Failed to apply theme');
        }
        $conn->commit();
        $resolved = room_theme_resolve($conn, $room_id);
        room_theme_broadcast($room_id, $resolved);
        echo json_encode([
            "status" => "success",
            "message" => "Theme applied to room successfully",
            "coins_charged" => 0,
            "data" => $resolved ?: [
                "room_id" => $room_id,
                "theme_id" => $theme_id,
                "theme_name" => $theme_name,
                "theme_image" => room_theme_full_url($theme_image),
                "expires_at" => $expires_at,
                "purchase_id" => $purchase_id
            ]
        ]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode([
            "status" => "error",
            "message" => "Failed to apply theme: " . $e->getMessage()
        ]);
    }
}

function clearRoomTheme($conn) {
    $user_id = intval($_POST['user_id'] ?? 0);
    $room_id = intval($_POST['room_id'] ?? 0);
    if ($user_id <= 0 || $room_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "user_id and room_id are required"
        ]);
        return;
    }
    if (!room_theme_can_manage($conn, $room_id, $user_id)) {
        echo json_encode([
            "status" => "error",
            "message" => "Only the room owner or room admin can remove a room theme"
        ]);
        return;
    }
    // Unset active room theme only — purchase / expires_at are untouched.
    room_theme_clear_room($conn, $room_id);
    $roomTheme = room_theme_resolve_room_only($conn, $room_id); // null after clear
    $defaultTheme = room_theme_resolve_global_default($conn);
    room_theme_broadcast($room_id, $defaultTheme);
    echo json_encode([
        "status" => "success",
        "message" => "Room theme cleared. Clients should show the default theme. Purchase is still owned until expires_at.",
        "data" => [
            "room_id" => $room_id,
            "room_theme" => null,
            "default_theme" => $defaultTheme,
        ],
        "room_theme" => null
    ]);
}

/**
 * Get current applied theme for a room.
 * After clear_room_theme: room_theme / data is null (client shows default).
 * Active apply: room-specific theme payload (not the global fallback).
 */
function getRoomTheme($conn) {
    $room_id = intval($_GET['room_id'] ?? 0);

    if ($room_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "room_id is required"
        ]);
        return;
    }

    $roomTheme = room_theme_resolve_room_only($conn, $room_id);
    $defaultTheme = room_theme_resolve_global_default($conn);
    echo json_encode([
        "status" => "success",
        "message" => $roomTheme ? "Room theme loaded" : "No room theme applied (using default)",
        "data" => $roomTheme,
        "room_theme" => $roomTheme,
        "default_theme" => $defaultTheme,
        "using_default" => $roomTheme === null
    ]);
}

/**
 * Get available themes: global admin catalog + custom themes for this room only.
 */
function getAvailableThemes($conn) {
    $search = trim($_GET['search'] ?? '');
    $user_id = intval($_GET['user_id'] ?? 0);
    $room_id = intval($_GET['room_id'] ?? 0);
    $search_like = "%$search%";
    room_theme_ensure_schema($conn);

    $query = "
        SELECT crt.*,
               (
                   SELECT rtp.id FROM room_theme_purchases rtp
                   WHERE rtp.theme_id = crt.id
                     AND rtp.user_id = ?
                     AND rtp.room_id = ?
                     AND rtp.is_active = 1
                     AND rtp.expires_at > NOW()
                   ORDER BY rtp.id DESC
                   LIMIT 1
               ) AS purchase_id,
               (
                   SELECT rtp.expires_at FROM room_theme_purchases rtp
                   WHERE rtp.theme_id = crt.id
                     AND rtp.user_id = ?
                     AND rtp.room_id = ?
                     AND rtp.is_active = 1
                     AND rtp.expires_at > NOW()
                   ORDER BY rtp.id DESC
                   LIMIT 1
               ) AS owned_expires_at,
               (
                   SELECT GREATEST(0, DATEDIFF(rtp.expires_at, NOW())) FROM room_theme_purchases rtp
                   WHERE rtp.theme_id = crt.id
                     AND rtp.user_id = ?
                     AND rtp.room_id = ?
                     AND rtp.is_active = 1
                     AND rtp.expires_at > NOW()
                   ORDER BY rtp.id DESC
                   LIMIT 1
               ) AS owned_days_remaining
        FROM custom_room_themes crt
        WHERE crt.status = 'approved' AND crt.is_active = 1
          AND (
            (
              crt.theme_type = 'admin_official'
              AND (crt.room_id IS NULL OR crt.room_id = 0)
              AND (crt.user_id IS NULL OR crt.user_id = 0)
              AND (crt.theme_image IS NULL OR crt.theme_image NOT LIKE '%custom_themes/%')
            )
            OR (? > 0 AND crt.theme_type = 'user_upload' AND crt.room_id = ?)
            OR (
              ? > 0 AND ? > 0
              AND crt.theme_type = 'user_upload'
              AND crt.user_id = ?
              AND (crt.room_id IS NULL OR crt.room_id = 0)
            )
          )
    ";
    
    $params = [$user_id, $room_id, $user_id, $room_id, $user_id, $room_id, $room_id, $room_id, $user_id, $room_id, $user_id];
    $types = "iiiiiiiiiii";
    
    if (!empty($search)) {
        $query .= " AND (crt.name LIKE ? OR crt.description LIKE ?)";
        $params[] = $search_like;
        $params[] = $search_like;
        $types .= "ss";
    }
    
    $query .= " ORDER BY crt.theme_type ASC, crt.created_at DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $themes = [];
    
    while ($row = $result->fetch_assoc()) {
        $status = isset($row['status']) ? trim((string) $row['status']) : '';
        if (strtolower($status) !== 'approved') {
            continue;
        }
        $purchase_id = isset($row['purchase_id']) && $row['purchase_id'] !== null ? (int) $row['purchase_id'] : 0;
        unset($row['purchase_id']);

        $owns_custom = (($row['theme_type'] ?? '') === 'user_upload')
            && $user_id > 0
            && (int) ($row['user_id'] ?? 0) === $user_id
            && room_theme_is_custom_for_room($row, $room_id, $user_id);

        if ($purchase_id <= 0 && $owns_custom && $room_id > 0) {
            $ensured = room_theme_ensure_purchase(
                $conn,
                $user_id,
                (int) $row['id'],
                $room_id,
                'user_upload',
                floatval($row['price_coins'] ?? 0),
                max(1, (int) ($row['validity_days'] ?? 7)),
                null
            );
            if ($ensured) {
                $purchase_id = (int) $ensured['id'];
            }
        }

        $theme = [];
        $isOfficial = room_theme_is_global_official($row);
        foreach ($row as $key => $value) {
            if ($value === null) {
                $theme[$key] = null;
            } elseif ($key === 'id') {
                $theme['theme_id'] = intval($value);
                $theme['id'] = intval($value);
            } elseif ($key === 'user_id' || $key === 'room_id') {
                $iv = intval($value);
                $theme[$key] = $iv > 0 ? $iv : ($isOfficial ? null : $iv);
            } elseif (in_array($key, ['admin_id', 'validity_days', 'is_active', 'is_global_default'], true)) {
                $theme[$key] = intval($value);
            } elseif ($key === 'price_coins') {
                $theme[$key] = floatval($value);
            } elseif ($key === 'theme_image') {
                $theme[$key] = room_theme_full_url((string) $value);
            } else {
                $theme[$key] = $value;
            }
        }
        $theme['is_free'] = room_theme_is_free_flag($row);
        $theme['purchased_by_user'] = $purchase_id > 0 || $owns_custom;
        $theme['purchase_id'] = $purchase_id > 0 ? $purchase_id : null;
        if ($purchase_id > 0) {
            $theme['expires_at'] = $row['owned_expires_at'] ?? null;
            $daysLeft = isset($row['owned_days_remaining']) ? (int) $row['owned_days_remaining'] : null;
            $theme['days_remaining'] = $daysLeft;
            $theme['remaining_days'] = $daysLeft;
        } else {
            $theme['expires_at'] = $theme['expires_at'] ?? null;
            $theme['days_remaining'] = null;
            $theme['remaining_days'] = null;
        }
        unset($theme['owned_expires_at'], $theme['owned_days_remaining']);
        $themes[] = $theme;
    }
    
    $stmt->close();
    
    echo json_encode([
        "status" => "success",
        "data" => $themes
    ]);
}

/**
 * Get theme details
 */
function getThemeDetails($conn) {
    $theme_id = intval($_GET['theme_id'] ?? 0);
    
    if ($theme_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "theme_id is required"
        ]);
        return;
    }
    
    $stmt = $conn->prepare("
        SELECT 
            id, 
            name, 
            description, 
            theme_image, 
            price_coins, 
            validity_days,
            theme_type,
            status,
            user_id,
            room_id,
            created_at
        FROM custom_room_themes 
        WHERE id = ?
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
    $stmt->close();
    
    $base_url = "https://swanstarvoice.online/";
    $theme_image_url = $base_url . $theme['theme_image'];
    
    echo json_encode([
        "status" => "success",
        "data" => [
            "theme_id" => intval($theme['id']),
            "name" => $theme['name'],
            "description" => $theme['description'],
            "theme_image" => $theme_image_url,
            "price_coins" => floatval($theme['price_coins']),
            "validity_days" => intval($theme['validity_days']),
            "theme_type" => $theme['theme_type'],
            "status" => $theme['status'],
            "user_id" => ((int) ($theme['user_id'] ?? 0) > 0) ? (int) $theme['user_id'] : null,
            "room_id" => ((int) ($theme['room_id'] ?? 0) > 0) ? (int) $theme['room_id'] : null,
            "is_free" => room_theme_is_free_flag($theme),
            "created_at" => $theme['created_at']
        ]
    ]);
}

/**
 * Get user's uploaded themes status
 */
function getUserUploadStatus($conn) {
    $user_id = intval($_GET['user_id'] ?? 0);
    
    if ($user_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "user_id is required"
        ]);
        return;
    }
    
    $stmt = $conn->prepare("
        SELECT 
            id,
            name,
            theme_image,
            status,
            admin_message,
            rejection_reason,
            created_at,
            approved_at,
            rejected_at
        FROM custom_room_themes 
        WHERE user_id = ? AND theme_type = 'user_upload'
        ORDER BY created_at DESC
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $themes = [];
    $base_url = "https://swanstarvoice.online/";
    
    while ($row = $result->fetch_assoc()) {
        $themes[] = [
            "theme_id" => intval($row['id']),
            "name" => $row['name'],
            "theme_image" => $base_url . $row['theme_image'],
            "status" => $row['status'],
            "admin_message" => $row['admin_message'],
            "rejection_reason" => $row['rejection_reason'],
            "created_at" => $row['created_at'],
            "approved_at" => $row['approved_at'],
            "rejected_at" => $row['rejected_at']
        ];
    }
    
    $stmt->close();
    
    echo json_encode([
        "status" => "success",
        "data" => $themes
    ]);
}

/**
 * Get user's purchased themes (active + not expired only).
 * After expiry the row is omitted so the app does not treat it as owned.
 */
function getMyPurchases($conn) {
    $user_id = intval($_POST['user_id'] ?? $_GET['user_id'] ?? 0);
    $room_id = intval($_POST['room_id'] ?? $_GET['room_id'] ?? 0);
    
    if ($user_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "user_id is required"
        ]);
        return;
    }
    
    $query = "
        SELECT 
            rtp.id as purchase_id,
            rtp.theme_id,
            rtp.room_id,
            rtp.coins_paid,
            rtp.validity_days,
            rtp.purchased_at,
            rtp.expires_at,
            rtp.is_active,
            crt.name as theme_name,
            crt.theme_image,
            crt.description,
            GREATEST(0, DATEDIFF(rtp.expires_at, NOW())) as days_remaining,
            r.name as room_name
        FROM room_theme_purchases rtp
        JOIN custom_room_themes crt ON rtp.theme_id = crt.id
        LEFT JOIN rooms r ON rtp.room_id = r.id
        WHERE rtp.user_id = ?
          AND rtp.is_active = 1
          AND rtp.expires_at > NOW()
    ";
    $params = [$user_id];
    $types = "i";
    if ($room_id > 0) {
        $query .= " AND rtp.room_id = ?";
        $params[] = $room_id;
        $types .= "i";
    }
    $query .= " ORDER BY rtp.purchased_at DESC";

    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $purchases = [];
    $base_url = "https://swanstarvoice.online/";
    
    while ($row = $result->fetch_assoc()) {
        $daysRemaining = max(0, intval($row['days_remaining']));
        $purchases[] = [
            "purchase_id" => intval($row['purchase_id']),
            "theme_id" => intval($row['theme_id']),
            "theme_name" => $row['theme_name'],
            "theme_image" => $base_url . ltrim((string) $row['theme_image'], '/'),
            "description" => $row['description'],
            "room_id" => intval($row['room_id']),
            "room_name" => $row['room_name'],
            "coins_paid" => floatval($row['coins_paid']),
            "validity_days" => intval($row['validity_days']),
            "purchased_at" => $row['purchased_at'],
            "expires_at" => $row['expires_at'],
            "days_remaining" => $daysRemaining,
            "remaining_days" => $daysRemaining,
            "is_active" => true,
            "is_expired" => false
        ];
    }
    
    $stmt->close();
    
    echo json_encode([
        "status" => "success",
        "data" => $purchases
    ]);
}

/**
 * Get user's themes (both uploaded and purchased)
 */
function getMyThemes($conn) {
    $user_id = intval($_POST['user_id'] ?? $_GET['user_id'] ?? 0);
    
    if ($user_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "user_id is required"
        ]);
        return;
    }
    
    // Get uploaded themes
    $uploaded_stmt = $conn->prepare("
        SELECT 
            id as theme_id,
            name,
            theme_image,
            status,
            created_at
        FROM custom_room_themes 
        WHERE user_id = ? AND theme_type = 'user_upload'
        ORDER BY created_at DESC
    ");
    $uploaded_stmt->bind_param("i", $user_id);
    $uploaded_stmt->execute();
    $uploaded_result = $uploaded_stmt->get_result();
    
    $uploaded = [];
    $base_url = "https://swanstarvoice.online/";
    
    while ($row = $uploaded_result->fetch_assoc()) {
        $uploaded[] = [
            "theme_id" => intval($row['theme_id']),
            "name" => $row['name'],
            "theme_image" => $base_url . $row['theme_image'],
            "status" => $row['status'],
            "created_at" => $row['created_at']
        ];
    }
    $uploaded_stmt->close();
    
    // Get purchased themes (one row per theme, ordered by latest purchase)
    $purchased_stmt = $conn->prepare("
        SELECT 
            crt.id as theme_id,
            crt.name,
            crt.theme_image,
            crt.description,
            MAX(rtp.purchased_at) as purchased_at
        FROM room_theme_purchases rtp
        JOIN custom_room_themes crt ON rtp.theme_id = crt.id
        WHERE rtp.user_id = ? AND rtp.expires_at > NOW() AND rtp.is_active = 1
        GROUP BY crt.id, crt.name, crt.theme_image, crt.description
        ORDER BY purchased_at DESC
    ");
    $purchased_stmt->bind_param("i", $user_id);
    $purchased_stmt->execute();
    $purchased_result = $purchased_stmt->get_result();
    
    $purchased = [];
    while ($row = $purchased_result->fetch_assoc()) {
        $purchased[] = [
            "theme_id" => intval($row['theme_id']),
            "name" => $row['name'],
            "theme_image" => $base_url . $row['theme_image'],
            "description" => $row['description']
        ];
    }
    $purchased_stmt->close();
    
    echo json_encode([
        "status" => "success",
        "data" => [
            "uploaded_themes" => $uploaded,
            "purchased_themes" => $purchased
        ]
    ]);
}

?>
