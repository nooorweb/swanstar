<?php
include 'config.php';
require_once __DIR__ . '/shaheen_public_url.php';

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET");

// Get token from headers
$headers = apache_request_headers();
$token = $headers['Authorization'] ?? '';

if ($token !== "Bearer $API_TOKEN") {
    echo json_encode(["status" => "error", "message" => "Unauthorized access"]);
    exit;
}

// Optional filters
$country = $_GET['country'] ?? '';
$limit = $_GET['limit'] ?? 100;
$offset = $_GET['offset'] ?? 0;

try {
    // Build query with optional country filter
    if ($country) {
        $sql = "
            SELECT 
                u.id,
                u.google_id,
                u.name,
                u.email,
                u.phone,
                u.country,
                u.gender,
                u.created_at,
                u.merchant,
                u.profile_url,
                b.image_url as backpack_selected_image,
                b.id as backpack_item_id,
                b.created_at as backpack_selected_date
            FROM users u
            LEFT JOIN backpack_profile_pictures b ON u.id = b.user_id AND b.is_selected = 1
            WHERE u.country = ?
            ORDER BY u.id DESC
            LIMIT ? OFFSET ?
        ";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sii", $country, $limit, $offset);
    } else {
        $sql = "
            SELECT 
                u.id,
                u.google_id,
                u.name,
                u.email,
                u.phone,
                u.country,
                u.gender,
                u.created_at,
                u.merchant,
                u.profile_url,
                b.image_url as backpack_selected_image,
                b.id as backpack_item_id,
                b.created_at as backpack_selected_date
            FROM users u
            LEFT JOIN backpack_profile_pictures b ON u.id = b.user_id AND b.is_selected = 1
            ORDER BY u.id DESC
            LIMIT ? OFFSET ?
        ";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $limit, $offset);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    $users = [];
    while ($row = $result->fetch_assoc()) {
        // Fix image URLs if needed
        if (!empty($row['backpack_selected_image'])) {
            $row['backpack_selected_image'] = shaheen_public_url($row['backpack_selected_image']);
        }
        
        // Add backpack info
        $row['has_backpack_selection'] = !empty($row['backpack_item_id']);
        
        // Count total backpack items
        $count_sql = "SELECT COUNT(*) as total_items FROM backpack_profile_pictures WHERE user_id = ?";
        $count_stmt = $conn->prepare($count_sql);
        $count_stmt->bind_param("i", $row['id']);
        $count_stmt->execute();
        $count_result = $count_stmt->get_result();
        $count_row = $count_result->fetch_assoc();
        $row['total_backpack_items'] = $count_row['total_items'];
        
        $users[] = $row;
    }
    
    // Get total count for pagination
    $count_sql = $country ? "SELECT COUNT(*) as total FROM users WHERE country = ?" : "SELECT COUNT(*) as total FROM users";
    $count_stmt = $conn->prepare($count_sql);
    if ($country) {
        $count_stmt->bind_param("s", $country);
    }
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    $total_row = $count_result->fetch_assoc();
    $total_users = $total_row['total'];
    
    echo json_encode([
        "status" => "success",
        "data" => [
            "users" => $users,
            "pagination" => [
                "total" => $total_users,
                "limit" => (int)$limit,
                "offset" => (int)$offset,
                "has_more" => ($offset + count($users)) < $total_users
            ]
        ]
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>










