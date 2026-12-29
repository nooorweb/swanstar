<?php
/**
 * USER THEME MANAGEMENT API
 * Handles user theme viewing, purchase requests, and user-specific operations
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

include 'config.php';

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

function handlePostRequest() {
    global $conn;
    
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'request_theme_purchase':
            requestThemePurchase($conn);
            break;
        case 'cancel_purchase_request':
            cancelPurchaseRequest($conn);
            break;
        case 'get_user_purchase_history':
            getUserPurchaseHistory($conn);
            break;
        default:
            echo json_encode([
                "status" => "error",
                "message" => "Invalid action. Available: request_theme_purchase, cancel_purchase_request, get_user_purchase_history"
            ]);
    }
}

function handleGetRequest() {
    global $conn;
    
    $action = $_GET['action'] ?? '';
    
    switch ($action) {
        case 'get_all_themes':
            getAllThemesForUser($conn);
            break;
        case 'get_theme_details':
            getThemeDetails($conn);
            break;
        case 'get_room_themes':
            getRoomThemesForUser($conn);
            break;
        case 'get_my_rooms':
            getMyRooms($conn);
            break;
        case 'get_user_requests':
            getUserRequests($conn);
            break;
        default:
            echo json_encode([
                "status" => "error",
                "message" => "Invalid action. Available: get_all_themes, get_theme_details, get_room_themes, get_my_rooms, get_user_requests"
            ]);
    }
}

// Function to get all themes for user (only active ones)
function getAllThemesForUser($conn) {
    $search = $_GET['search'] ?? '';
    $page = $_GET['page'] ?? 1;
    $limit = $_GET['limit'] ?? 20;
    $offset = ($page - 1) * $limit;
    
    $search_like = "%$search%";
    
    $query = "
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
        AND (name LIKE ? OR description LIKE ?)
        ORDER BY created_at DESC
        LIMIT ? OFFSET ?
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ssii", $search_like, $search_like, $limit, $offset);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $themes = [];
    while ($row = $result->fetch_assoc()) {
        $row['theme_image'] = 'https://swanstarvoice.online/' . $row['theme_image'];
        $themes[] = $row;
    }
    
    // Get total count
    $count_query = "
        SELECT COUNT(*) as total 
        FROM room_themes 
        WHERE is_active = 1 
        AND (name LIKE ? OR description LIKE ?)
    ";
    
    $count_stmt = $conn->prepare($count_query);
    $count_stmt->bind_param("ss", $search_like, $search_like);
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    $total_data = $count_result->fetch_assoc();
    
    echo json_encode([
        "status" => "success",
        "data" => $themes,
        "total" => $total_data['total'],
        "page" => (int)$page,
        "limit" => (int)$limit,
        "total_pages" => ceil($total_data['total'] / $limit)
    ]);
}

// Function to get theme details
function getThemeDetails($conn) {
    $theme_id = $_GET['theme_id'] ?? 0;
    
    if ($theme_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Theme ID is required"
        ]);
        return;
    }
    
    $query = "
        SELECT 
            rt.*,
            a.username as created_by_name,
            (SELECT COUNT(*) FROM room_theme_applications rta WHERE rta.theme_id = rt.id AND rta.is_active = 1) as active_applications
        FROM room_themes rt
        LEFT JOIN admins a ON rt.created_by = a.id
        WHERE rt.id = ? AND rt.is_active = 1
    ";
    
    $stmt = $conn->prepare($query);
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
    $theme['theme_image'] = 'https://swanstarvoice.online/' . $theme['theme_image'];
    
    // Calculate prices for different durations
    $theme['prices'] = [
        '7_days' => $theme['price_amount'],
        '30_days' => $theme['price_amount'] * 4, // Example calculation
        '90_days' => $theme['price_amount'] * 12,
        '365_days' => $theme['price_amount'] * 50
    ];
    
    echo json_encode([
        "status" => "success",
        "data" => $theme
    ]);
}

// Function to get rooms owned by user
function getMyRooms($conn) {
    $user_id = $_GET['user_id'] ?? 0;
    
    if ($user_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "User ID is required"
        ]);
        return;
    }
    
    $query = "
        SELECT 
            r.id,
            r.room_code,
            r.name as room_name,
            r.topic,
            r.created_at,
            rt.name as current_theme_name,
            rt.theme_image as current_theme_image,
            rta.expires_at as theme_expires_at,
            DATEDIFF(rta.expires_at, NOW()) as theme_days_remaining
        FROM rooms r
        LEFT JOIN room_theme_applications rta ON r.id = rta.room_id AND rta.is_active = 1
        LEFT JOIN room_themes rt ON rta.theme_id = rt.id
        WHERE r.creator_id = ?
        ORDER BY r.created_at DESC
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $rooms = [];
    while ($row = $result->fetch_assoc()) {
        if ($row['current_theme_image']) {
            $row['current_theme_image'] = 'https://swanstarvoice.online/' . $row['current_theme_image'];
        }
        $rooms[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "data" => $rooms,
        "total" => count($rooms)
    ]);
}

// Function to request theme purchase
function requestThemePurchase($conn) {
    $room_id = $_POST['room_id'] ?? 0;
    $theme_id = $_POST['theme_id'] ?? 0;
    $user_id = $_POST['user_id'] ?? 0;
    $duration_days = $_POST['duration_days'] ?? 7;
    $total_amount = $_POST['total_amount'] ?? 0;
    $payment_method = $_POST['payment_method'] ?? '';
    $transaction_id = $_POST['transaction_id'] ?? '';
    
    if ($room_id <= 0 || $theme_id <= 0 || $user_id <= 0 || $total_amount <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Room ID, Theme ID, User ID, and Total Amount are required"
        ]);
        return;
    }
    
    // Check if room exists and belongs to user
    $room_check = $conn->prepare("SELECT id, name FROM rooms WHERE id = ? AND creator_id = ?");
    $room_check->bind_param("ii", $room_id, $user_id);
    $room_check->execute();
    $room_result = $room_check->get_result();
    
    if ($room_result->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Room not found or you don't have permission"
        ]);
        return;
    }
    
    // Check if theme exists and is active
    $theme_check = $conn->prepare("SELECT id, name, price_amount FROM room_themes WHERE id = ? AND is_active = 1");
    $theme_check->bind_param("i", $theme_id);
    $theme_check->execute();
    $theme_result = $theme_check->get_result();
    
    if ($theme_result->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Theme not found or inactive"
        ]);
        return;
    }
    
    // Check if user already has a pending request for this room
    $pending_check = $conn->prepare("
        SELECT id FROM room_theme_requests 
        WHERE room_id = ? AND user_id = ? AND status = 'pending'
    ");
    $pending_check->bind_param("ii", $room_id, $user_id);
    $pending_check->execute();
    $pending_result = $pending_check->get_result();
    
    if ($pending_result->num_rows > 0) {
        echo json_encode([
            "status" => "error",
            "message" => "You already have a pending request for this room"
        ]);
        return;
    }
    
    // Handle screenshot upload
    $screenshot_path = null;
    if (isset($_FILES['screenshot']) && $_FILES['screenshot']['error'] === 0) {
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'];
        $file_name = $_FILES['screenshot']['name'];
        $file_tmp = $_FILES['screenshot']['tmp_name'];
        $file_size = $_FILES['screenshot']['size'];
        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        
        if (!in_array($file_ext, $allowed_extensions)) {
            echo json_encode([
                "status" => "error",
                "message" => "Only JPG, JPEG, PNG, GIF, WebP, and PDF files are allowed"
            ]);
            return;
        }
        
        if ($file_size > 5 * 1024 * 1024) { // 5MB limit
            echo json_encode([
                "status" => "error",
                "message" => "File size must be less than 5MB"
            ]);
            return;
        }
        
        $upload_dir = 'uploads/theme_payments/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        $unique_name = time() . '_' . uniqid() . '.' . $file_ext;
        $upload_path = $upload_dir . $unique_name;
        
        if (move_uploaded_file($file_tmp, $upload_path)) {
            $screenshot_path = 'uploads/theme_payments/' . $unique_name;
        } else {
            echo json_encode([
                "status" => "error",
                "message" => "Failed to upload screenshot"
            ]);
            return;
        }
    }
    
    try {
        $stmt = $conn->prepare("
            INSERT INTO room_theme_requests 
            (room_id, theme_id, user_id, duration_days, total_amount, payment_method, transaction_id, screenshot_path, status) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')
        ");
        
        $stmt->bind_param("iiidsdss", $room_id, $theme_id, $user_id, $duration_days, $total_amount, $payment_method, $transaction_id, $screenshot_path);
        
        if ($stmt->execute()) {
            $request_id = $conn->insert_id;
            
            echo json_encode([
                "status" => "success",
                "message" => "Purchase request submitted successfully. Please wait for admin approval.",
                "request_id" => $request_id,
                "data" => [
                    "room_id" => $room_id,
                    "theme_id" => $theme_id,
                    "duration_days" => $duration_days,
                    "total_amount" => $total_amount,
                    "status" => "pending"
                ]
            ]);
        } else {
            echo json_encode([
                "status" => "error",
                "message" => "Failed to submit purchase request"
            ]);
        }
    } catch (Exception $e) {
        echo json_encode([
            "status" => "error",
            "message" => "Database error: " . $e->getMessage()
        ]);
    }
}

// Function to get user's purchase requests
function getUserRequests($conn) {
    $user_id = $_GET['user_id'] ?? 0;
    $status = $_GET['status'] ?? '';
    
    if ($user_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "User ID is required"
        ]);
        return;
    }
    
    $where_clause = "WHERE rtr.user_id = ?";
    $params = [$user_id];
    $types = "i";
    
    if (!empty($status) && in_array($status, ['pending', 'approved', 'rejected'])) {
        $where_clause .= " AND rtr.status = ?";
        $params[] = $status;
        $types .= "s";
    }
    
    $query = "
        SELECT 
            rtr.*,
            r.name as room_name,
            r.room_code,
            rt.name as theme_name,
            rt.theme_image,
            a.username as admin_name,
            rtr.requested_at,
            rtr.processed_at
        FROM room_theme_requests rtr
        JOIN rooms r ON rtr.room_id = r.id
        JOIN room_themes rt ON rtr.theme_id = rt.id
        LEFT JOIN admins a ON rtr.admin_id = a.id
        $where_clause
        ORDER BY rtr.requested_at DESC
    ";
    
    $stmt = $conn->prepare($query);
    
    // Bind parameters dynamically
    if (count($params) === 1) {
        $stmt->bind_param($types, $params[0]);
    } elseif (count($params) === 2) {
        $stmt->bind_param($types, $params[0], $params[1]);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    $requests = [];
    while ($row = $result->fetch_assoc()) {
        if ($row['theme_image']) {
            $row['theme_image'] = 'https://swanstarvoice.online/' . $row['theme_image'];
        }
        if ($row['screenshot_path']) {
            $row['screenshot_path'] = 'https://swanstarvoice.online/' . $row['screenshot_path'];
        }
        $requests[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "data" => $requests,
        "total" => count($requests)
    ]);
}

// Function to cancel purchase request
function cancelPurchaseRequest($conn) {
    $request_id = $_POST['request_id'] ?? 0;
    $user_id = $_POST['user_id'] ?? 0;
    
    if ($request_id <= 0 || $user_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Request ID and User ID are required"
        ]);
        return;
    }
    
    // Check if request belongs to user and is pending
    $check_stmt = $conn->prepare("
        SELECT id FROM room_theme_requests 
        WHERE id = ? AND user_id = ? AND status = 'pending'
    ");
    $check_stmt->bind_param("ii", $request_id, $user_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Request not found, not pending, or not yours"
        ]);
        return;
    }
    
    try {
        $stmt = $conn->prepare("DELETE FROM room_theme_requests WHERE id = ?");
        $stmt->bind_param("i", $request_id);
        
        if ($stmt->execute()) {
            echo json_encode([
                "status" => "success",
                "message" => "Purchase request cancelled successfully",
                "request_id" => $request_id
            ]);
        } else {
            echo json_encode([
                "status" => "error",
                "message" => "Failed to cancel request"
            ]);
        }
    } catch (Exception $e) {
        echo json_encode([
            "status" => "error",
            "message" => "Database error: " . $e->getMessage()
        ]);
    }
}

// Function to get user's purchase history
function getUserPurchaseHistory($conn) {
    $user_id = $_POST['user_id'] ?? 0;
    
    if ($user_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "User ID is required"
        ]);
        return;
    }
    
    $query = "
        SELECT 
            rtr.*,
            r.name as room_name,
            r.room_code,
            rt.name as theme_name,
            rt.theme_image,
            a.username as admin_name
        FROM room_theme_requests rtr
        JOIN rooms r ON rtr.room_id = r.id
        JOIN room_themes rt ON rtr.theme_id = rt.id
        LEFT JOIN admins a ON rtr.admin_id = a.id
        WHERE rtr.user_id = ? AND rtr.status IN ('approved', 'rejected')
        ORDER BY rtr.processed_at DESC
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $history = [];
    while ($row = $result->fetch_assoc()) {
        if ($row['theme_image']) {
            $row['theme_image'] = 'https://swanstarvoice.online/' . $row['theme_image'];
        }
        $history[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "data" => $history,
        "total" => count($history)
    ]);
}

// Function to get room themes for user
function getRoomThemesForUser($conn) {
    $room_id = $_GET['room_id'] ?? 0;
    
    if ($room_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Room ID is required"
        ]);
        return;
    }
    
    // Get current active theme
    $current_query = "
        SELECT 
            rta.*,
            rt.name as theme_name,
            rt.description as theme_description,
            rt.theme_image,
            a.username as applied_by_name
        FROM room_theme_applications rta
        JOIN room_themes rt ON rta.theme_id = rt.id
        LEFT JOIN admins a ON rta.applied_by = a.id
        WHERE rta.room_id = ? AND rta.is_active = 1
        ORDER BY rta.applied_at DESC
        LIMIT 1
    ";
    
    $current_stmt = $conn->prepare($current_query);
    $current_stmt->bind_param("i", $room_id);
    $current_stmt->execute();
    $current_result = $current_stmt->get_result();
    
    $current_theme = $current_result->fetch_assoc();
    if ($current_theme && $current_theme['theme_image']) {
        $current_theme['theme_image'] = 'https://swanstarvoice.online/' . $current_theme['theme_image'];
    }
    
    // Get theme history for this room
    $history_query = "
        SELECT 
            rta.*,
            rt.name as theme_name,
            rt.theme_image,
            a.username as applied_by_name
        FROM room_theme_applications rta
        JOIN room_themes rt ON rta.theme_id = rt.id
        LEFT JOIN admins a ON rta.applied_by = a.id
        WHERE rta.room_id = ?
        ORDER BY rta.applied_at DESC
    ";
    
    $history_stmt = $conn->prepare($history_query);
    $history_stmt->bind_param("i", $room_id);
    $history_stmt->execute();
    $history_result = $history_stmt->get_result();
    
    $history = [];
    while ($row = $history_result->fetch_assoc()) {
        if ($row['theme_image']) {
            $row['theme_image'] = 'https://swanstarvoice.online/' . $row['theme_image'];
        }
        $history[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "current_theme" => $current_theme,
        "theme_history" => $history,
        "history_count" => count($history)
    ]);
}
?>








