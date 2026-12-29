<?php
/**
 * ADMIN MESSAGE HISTORY API
 * Handles message history and country data
 */

include 'config.php';
include_once __DIR__ . '/coin_seller_helpers.php';
header('Content-Type: application/json');

// ✅ Input validation
$action = $_REQUEST['action'] ?? '';

// ✅ Validate required action
if (empty($action)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Action parameter is required"
    ]);
    exit;
}

// ✅ Validate action types
$valid_actions = ['get_all', 'get_countries'];
if (!in_array($action, $valid_actions)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid action. Use: get_all, get_countries"
    ]);
    exit;
}

try {
    switch ($action) {
        case 'get_all':
            // ✅ Get all messages with statistics
            // Hide private Assistant notices (coin seller credit, etc.) from Admin history feed.
            $limit = isset($_REQUEST['limit']) ? intval($_REQUEST['limit']) : 50;
            $offset = isset($_REQUEST['offset']) ? intval($_REQUEST['offset']) : 0;

            $privateTypes = coin_seller_private_message_types();
            $typePlaceholders = implode(',', array_fill(0, count($privateTypes), '?'));

            $query = "
                SELECT 
                    am.*,
                    COALESCE(am.content, am.message) AS content,
                    COUNT(um.id) as total_recipients,
                    SUM(um.is_read) as read_count
                FROM admin_messages am
                LEFT JOIN user_messages um ON am.id = um.message_id
                WHERE am.message_type NOT IN ($typePlaceholders)
                  AND COALESCE(am.target_type, 'all') <> 'user'
                  AND COALESCE(am.content, am.message, '') NOT LIKE '%coins by Coin seller%'
                  AND COALESCE(am.content, am.message, '') NOT LIKE '%coins by Coin Seller%'
                GROUP BY am.id 
                ORDER BY am.created_at DESC 
                LIMIT ? OFFSET ?
            ";

            $params = array_merge($privateTypes, [$limit, $offset]);
            $types = str_repeat('s', count($privateTypes)) . 'ii';

            $stmt = $conn->prepare($query);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();

            $messages = [];
            while ($row = $result->fetch_assoc()) {
                $messages[] = $row;
            }

            echo json_encode([
                "status" => "success",
                "message" => "Messages retrieved successfully",
                "data" => [
                    "total_messages" => count($messages),
                    "messages" => $messages
                ]
            ]);
            break;

        case 'get_countries':
            // ✅ Get distinct countries from users
            $countries_result = $conn->query("
                SELECT DISTINCT country 
                FROM users 
                WHERE country IS NOT NULL AND country != '' 
                ORDER BY country
            ");
            
            $countries = [];
            while ($row = $countries_result->fetch_assoc()) {
                $countries[] = $row['country'];
            }
            
            echo json_encode([
                "status" => "success",
                "message" => "Countries retrieved successfully",
                "data" => [
                    "countries" => $countries
                ]
            ]);
            break;
    }
    
} catch (Exception $e) {
    error_log("Admin Message History Error: " . $e->getMessage());
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>