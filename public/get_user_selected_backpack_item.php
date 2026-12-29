<?php
include 'config.php';

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST");

// Get token from headers (if using authentication)
$headers = apache_request_headers();
$token = isset($headers['Authorization']) ? $headers['Authorization'] : '';

// If you want to keep it open (no auth), comment out this check
// if ($token !== "Bearer $API_TOKEN") {
//     echo json_encode(["status" => "error", "message" => "Unauthorized access"]);
//     exit;
// }

// Get input from GET or POST
$user_id = $_GET['user_id'] ?? $_POST['user_id'] ?? 0;

if ($user_id <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Valid User ID is required",
        "example_usage" => "GET: /api/get_user_selected_backpack_item.php?user_id=100423"
    ]);
    exit;
}

try {
    // Get current timestamp for reference
    $current_time = date('Y-m-d H:i:s');
    
    // 1. Get user's currently selected backpack item
    $selected_sql = "
        SELECT 
            bpp.id as backpack_id,
            bpp.user_id,
            bpp.image_url,
            bpp.is_selected,
            bpp.created_at as added_to_backpack_at,
            bpp.updated_at as last_updated_at,
            
            -- Calculate days since added
            DATEDIFF(?, bpp.created_at) as days_since_added,
            
            -- User info
            u.name as user_name,
            u.email,
            u.country,
            u.gender,
            u.profile_url as current_profile_url,
            
            -- Check if backpack image matches current profile
            CASE 
                WHEN u.profile_url = bpp.image_url THEN 'matches_profile'
                ELSE 'different_from_profile'
            END as profile_match_status
        FROM backpack_profile_pictures bpp
        LEFT JOIN users u ON bpp.user_id = u.id
        WHERE bpp.user_id = ? 
        AND bpp.is_selected = 1
        LIMIT 1
    ";
    
    $selected_stmt = $conn->prepare($selected_sql);
    $selected_stmt->bind_param("si", $current_time, $user_id);
    $selected_stmt->execute();
    $selected_result = $selected_stmt->get_result();
    
    $response = [
        "status" => "success",
        "timestamp" => $current_time,
        "user_id" => $user_id,
        "data" => []
    ];
    
    if ($selected_result->num_rows > 0) {
        $selected_item = $selected_result->fetch_assoc();
        
        // Fix image URL if needed
        if (!empty($selected_item['image_url']) && !preg_match("~^(?:f|ht)tps?://~i", $selected_item['image_url'])) {
            $selected_item['image_url'] = "https://swanstarvoice.online/" . $selected_item['image_url'];
        }
        
        // 2. Also get the total count of items in user's backpack
        $count_sql = "SELECT COUNT(*) as total_items FROM backpack_profile_pictures WHERE user_id = ?";
        $count_stmt = $conn->prepare($count_sql);
        $count_stmt->bind_param("i", $user_id);
        $count_stmt->execute();
        $count_result = $count_stmt->get_result();
        $count_row = $count_result->fetch_assoc();
        
        // 3. Get user's other backpack items (for context)
        $other_sql = "
            SELECT id, image_url, created_at 
            FROM backpack_profile_pictures 
            WHERE user_id = ? AND is_selected = 0
            ORDER BY created_at DESC
            LIMIT 5
        ";
        $other_stmt = $conn->prepare($other_sql);
        $other_stmt->bind_param("i", $user_id);
        $other_stmt->execute();
        $other_result = $other_stmt->get_result();
        
        $other_items = [];
        while ($row = $other_result->fetch_assoc()) {
            if (!empty($row['image_url']) && !preg_match("~^(?:f|ht)tps?://~i", $row['image_url'])) {
                $row['image_url'] = "https://swanstarvoice.online/" . $row['image_url'];
            }
            $other_items[] = $row;
        }
        
        // Build complete response
        $response['data'] = [
            "selected_item" => [
                "backpack_id" => $selected_item['backpack_id'],
                "image_url" => $selected_item['image_url'],
                "is_selected" => (bool)$selected_item['is_selected'],
                "added_to_backpack_at" => $selected_item['added_to_backpack_at'],
                "last_updated_at" => $selected_item['last_updated_at'],
                "days_since_added" => $selected_item['days_since_added'],
                "profile_match_status" => $selected_item['profile_match_status']
            ],
            "user_info" => [
                "user_id" => $user_id,
                "name" => $selected_item['user_name'],
                "email" => $selected_item['email'],
                "country" => $selected_item['country'],
                "gender" => $selected_item['gender'],
                "current_profile_url" => $selected_item['current_profile_url']
            ],
            "backpack_stats" => [
                "total_items" => $count_row['total_items'],
                "selected_item_id" => $selected_item['backpack_id'],
                "has_selected_item" => true,
                "selection_age_days" => $selected_item['days_since_added']
            ],
            "other_backpack_items" => [
                "count" => count($other_items),
                "items" => $other_items
            ]
        ];
        
        $response['message'] = "Selected backpack item found";
        
    } else {
        // No selected item found
        $response['data'] = [
            "selected_item" => null,
            "message" => "No selected backpack item found for this user",
            "has_selected_item" => false
        ];
        
        // Still get user info
        $user_sql = "SELECT name, email, country, gender, profile_url FROM users WHERE id = ?";
        $user_stmt = $conn->prepare($user_sql);
        $user_stmt->bind_param("i", $user_id);
        $user_stmt->execute();
        $user_result = $user_stmt->get_result();
        
        if ($user_result->num_rows > 0) {
            $user = $user_result->fetch_assoc();
            $response['data']['user_info'] = [
                "user_id" => $user_id,
                "name" => $user['name'],
                "email" => $user['email'],
                "country" => $user['country'],
                "gender" => $user['gender'],
                "current_profile_url" => $user['profile_url']
            ];
        }
        
        // Get backpack count
        $count_sql = "SELECT COUNT(*) as total_items FROM backpack_profile_pictures WHERE user_id = ?";
        $count_stmt = $conn->prepare($count_sql);
        $count_stmt->bind_param("i", $user_id);
        $count_stmt->execute();
        $count_result = $count_stmt->get_result();
        $count_row = $count_result->fetch_assoc();
        
        $response['data']['backpack_stats'] = [
            "total_items" => $count_row['total_items'],
            "has_selected_item" => false
        ];
        
        $response['message'] = "User has no selected backpack item";
    }
    
    echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Database error: " . $e->getMessage(),
        "timestamp" => date('Y-m-d H:i:s')
    ]);
}
?>










