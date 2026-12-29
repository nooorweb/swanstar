<?php
/**
 * GET ALL USERS WITH MERCHANT STATUS API
 * Retrieves all users with their merchant status information
 * Endpoint: get_all_users_with_merchant.php
 * Method: GET
 * Parameters: [search, country, merchant_status]
 * 
 */

include 'config.php';
include_once __DIR__ . '/coin_seller_helpers.php';
if (function_exists('coin_seller_ensure_schema') && isset($conn) && $conn instanceof mysqli) {
    coin_seller_ensure_schema($conn);
}
header('Content-Type: application/json');

// ✅ Token validation
$headers = apache_request_headers();
$token = $headers['Authorization'] ?? '';

if ($token !== "Bearer $API_TOKEN") {
    echo json_encode(["status" => "error", "message" => "Unauthorized access"]);
    exit;
}

try {
    // ✅ Get query parameters
    $search = $_GET['search'] ?? '';
    $country = $_GET['country'] ?? '';
    $merchant_status = $_GET['merchant_status'] ?? '';
    $admin_country_filter = admin_country_filter();
    if ($admin_country_filter !== null) {
        $country = $admin_country_filter;
    }
    
    // ✅ Build query with filters
    $query = "
        SELECT 
            u.id, u.google_id, u.username, u.name, u.email, u.phone, u.country, 
            u.gender, u.dob, u.host, u.merchant, u.merchant_coins, u.created_at,
            COALESCE(u.seller_type, 'normal') AS seller_type,
            COALESCE(u.seller_status, 'active') AS seller_status,
            u.seller_whatsapp,
            u.seller_whatsapp AS whatsapp,
            COALESCE(uc.gold_coins, 0) as gold_coins,
            COALESCE(uc.diamond_coins, 0) as diamond_coins,
            (SELECT COUNT(*) FROM rooms WHERE creator_id = u.id) as hosted_rooms,
            (SELECT COUNT(*) FROM room_participants WHERE user_id = u.id) as total_rooms,
            u.created_at as registration_date
        FROM users u
        LEFT JOIN user_coins uc ON u.id = uc.user_id
        WHERE 1=1
    ";
    
    $params = [];
    $types = "";
    
    // Add search filter (ID, public ID, name, email, phone)
    if (!empty($search)) {
        $searchTerm = "%$search%";
        $searchParts = [
            'CAST(u.id AS CHAR) LIKE ?',
            'CAST(u.unique_user_id AS CHAR) LIKE ?',
            'u.name LIKE ?',
            'u.username LIKE ?',
            'u.email LIKE ?',
            'u.phone LIKE ?',
        ];
        foreach ($searchParts as $_) {
            $params[] = $searchTerm;
            $types .= 's';
        }
        if (ctype_digit($search)) {
            $searchParts[] = 'u.id = ?';
            $searchParts[] = 'u.unique_user_id = ?';
            $searchInt = (int) $search;
            $params[] = $searchInt;
            $params[] = $searchInt;
            $types .= 'ii';
        }
        $query .= ' AND (' . implode(' OR ', $searchParts) . ')';
    }
    
    // Add country filter
    if (!empty($country)) {
        $query .= " AND u.country = ?";
        $params[] = $country;
        $types .= "s";
    }
    
    // Add merchant status filter
    if ($merchant_status !== '') {
        $query .= " AND u.merchant = ?";
        $params[] = intval($merchant_status);
        $types .= "i";
        if (intval($merchant_status) === 1) {
            $query .= " AND COALESCE(u.seller_status, 'active') = 'active'";
        }
    }

    // Add seller_type filter
    $seller_type_filter = $_GET['seller_type'] ?? '';
    if (!empty($seller_type_filter) && in_array(strtolower($seller_type_filter), ['normal', 'super', 'global', 'merchant'], true)) {
        $query .= " AND u.merchant = 1 AND u.seller_type = ?";
        $params[] = strtolower($seller_type_filter);
        $types .= "s";
    }
    
    $query .= " ORDER BY u.created_at DESC";
    
    // ✅ Execute query
    $stmt = $conn->prepare($query);
    
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    $users = [];
    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
    }
    
    // ✅ Get statistics
    $stats_query = "
        SELECT 
            COUNT(*) as total_users,
            SUM(merchant = 1) as total_merchants,
            SUM(merchant = 0) as total_non_merchants
        FROM users
    ";
    
    if ($admin_country_filter !== null) {
        $stats_query .= " WHERE country = ?";
        $stats_stmt = $conn->prepare($stats_query);
        $stats_stmt->bind_param("s", $admin_country_filter);
        $stats_stmt->execute();
        $stats = $stats_stmt->get_result()->fetch_assoc();
    } else {
        $stats_result = $conn->query($stats_query);
        $stats = $stats_result->fetch_assoc();
    }
    
    echo json_encode([
        "status" => "success",
        "message" => "Users retrieved successfully",
        "statistics" => $stats,
        "total_users" => count($users),
        "users" => $users
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>
