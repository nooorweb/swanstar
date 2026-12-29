<?php
/**
 * GET ALL MERCHANTS API
 * Retrieves all users with merchant status and their coin balances
 * Endpoint: get_all_merchants.php
 * Method: GET
 * Parameters: [merchant_id] - optional, to get specific merchant
 * 
 */

include 'config.php';
header('Content-Type: application/json');

// ✅ Token validation
$headers = apache_request_headers();
$token = $headers['Authorization'] ?? '';

if ($token !== "Bearer $API_TOKEN") {
    echo json_encode(["status" => "error", "message" => "Unauthorized access"]);
    exit;
}

try {
    // ✅ Check if specific merchant ID is requested
    $merchant_id = isset($_REQUEST['merchant_id']) ? intval($_REQUEST['merchant_id']) : 0;
    $viewer_user_id = intval($_REQUEST['viewer_user_id'] ?? $_REQUEST['user_id'] ?? $_REQUEST['current_user_id'] ?? 0);
    $api_token = trim($_REQUEST['api_token'] ?? '');
    $country_filter = trim($_REQUEST['country'] ?? '');
    $admin_country_filter = admin_country_filter();

    // Auto-detect viewer's country from viewer_user_id
    if ($viewer_user_id > 0) {
        $viewer_stmt = $conn->prepare("SELECT country FROM users WHERE id = ?");
        $viewer_stmt->bind_param("i", $viewer_user_id);
        $viewer_stmt->execute();
        $viewer = $viewer_stmt->get_result()->fetch_assoc();
        $viewer_stmt->close();

        if (!empty($viewer['country'])) {
            $country_filter = $viewer['country'];
        }
    }

    // Alternative: identify viewer via api_token
    if (empty($country_filter) && !empty($api_token)) {
        $token_stmt = $conn->prepare("SELECT country FROM users WHERE api_token = ?");
        $token_stmt->bind_param("s", $api_token);
        $token_stmt->execute();
        $token_user = $token_stmt->get_result()->fetch_assoc();
        $token_stmt->close();

        if (!empty($token_user['country'])) {
            $country_filter = $token_user['country'];
        }
    }

    // Admin country filter overrides
    if ($admin_country_filter !== null) {
        $country_filter = $admin_country_filter;
    }

    $has_country_filter = $country_filter !== '' && strcasecmp($country_filter, 'Global') !== 0;
    
    if ($merchant_id > 0) {
        // Get specific merchant
        $query = "
            SELECT 
                u.id, u.google_id, u.username, u.name, u.email, u.phone, u.country, 
                u.gender, u.dob, u.host, u.merchant, u.merchant_coins, u.created_at,
                COALESCE(uc.gold_coins, 0) as gold_coins,
                COALESCE(uc.diamond_coins, 0) as diamond_coins,
                u.created_at as merchant_since
            FROM users u
            LEFT JOIN user_coins uc ON u.id = uc.user_id
            WHERE u.id = ? AND u.merchant = 1
        ";

        if ($has_country_filter) {
            $query .= " AND u.country = ?";
        }
        
        $stmt = $conn->prepare($query);
        if ($has_country_filter) {
            $stmt->bind_param("is", $merchant_id, $country_filter);
        } else {
            $stmt->bind_param("i", $merchant_id);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        
        $merchants = [];
        if ($result->num_rows > 0) {
            $merchants[] = $result->fetch_assoc();
        }
        
    } else {
        // Get all merchants
        $query = "
            SELECT 
                u.id, u.google_id, u.username, u.name, u.email, u.phone, u.country, 
                u.gender, u.dob, u.host, u.merchant, u.merchant_coins, u.created_at,
                COALESCE(uc.gold_coins, 0) as gold_coins,
                COALESCE(uc.diamond_coins, 0) as diamond_coins,
                u.created_at as merchant_since
            FROM users u
            LEFT JOIN user_coins uc ON u.id = uc.user_id
            WHERE u.merchant = 1
        ";

        if ($has_country_filter) {
            $query .= " AND u.country = ?";
        }

        $query .= " ORDER BY u.created_at DESC";
        
        $stmt = $conn->prepare($query);
        if ($has_country_filter) {
            $stmt->bind_param("s", $country_filter);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $merchants = [];
        while ($row = $result->fetch_assoc()) {
            $merchants[] = $row;
        }
    }
    
    echo json_encode([
        "status" => "success",
        "message" => "Merchants retrieved successfully",
        "total_merchants" => count($merchants),
        "country_filter" => $has_country_filter ? $country_filter : null,
        "merchants" => $merchants
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>
