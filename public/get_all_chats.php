<?php
/**
 * GET ALL CHATS API (Admin)
 * Retrieves all chat conversations for admin view
 * Endpoint: get_all_chats.php
 * Method: GET
 * Parameters: 
 *   - [user_id] - optional, filter by specific user
 *   - [start_date] - optional, filter from date (YYYY-MM-DD)
 *   - [end_date] - optional, filter to date (YYYY-MM-DD)
 *   - [limit] - optional, limit results (default: 100)
 *   - [offset] - optional, for pagination (default: 0)
 * 
 * Returns:
 * - All conversations with user details and last message
 */

include 'config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Only allow GET method
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        "status" => "error",
        "message" => "Method not allowed. Use GET."
    ]);
    exit;
}

try {
    // Get query parameters
    $user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;
    $start_date = isset($_GET['start_date']) ? $_GET['start_date'] : '';
    $end_date = isset($_GET['end_date']) ? $_GET['end_date'] : '';
    $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 100;
    $offset = isset($_GET['offset']) ? intval($_GET['offset']) : 0;
    
    // Validate limit
    if ($limit > 500) $limit = 500;
    if ($limit < 1) $limit = 100;
    
    // Build WHERE clause
    $where_conditions = [];
    $params = [];
    $param_types = '';
    
    // User filter
    if ($user_id > 0) {
        $where_conditions[] = "(c.user1_id = ? OR c.user2_id = ?)";
        $params[] = $user_id;
        $params[] = $user_id;
        $param_types .= 'ii';
    }
    
    // Date range filters
    if (!empty($start_date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date)) {
        $where_conditions[] = "DATE(c.last_message_at) >= ?";
        $params[] = $start_date;
        $param_types .= 's';
    }
    
    if (!empty($end_date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date)) {
        $where_conditions[] = "DATE(c.last_message_at) <= ?";
        $params[] = $end_date;
        $param_types .= 's';
    }
    
    // Combine WHERE conditions
    $where_clause = '';
    if (!empty($where_conditions)) {
        $where_clause = 'WHERE ' . implode(' AND ', $where_conditions);
    }
    
    // Get total count for pagination
    $count_query = "
        SELECT COUNT(*) as total_count
        FROM chat_conversations c
        $where_clause
    ";
    
    $count_stmt = $conn->prepare($count_query);
    if (!empty($params)) {
        $count_stmt->bind_param($param_types, ...$params);
    }
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    $total_count = $count_result->fetch_assoc()['total_count'];
    
    // Get conversations with user details
    $query = "
        SELECT 
            c.id as conversation_id,
            c.user1_id,
            u1.username as user1_username,
            u1.name as user1_name,
            u1.email as user1_email,
            u1.country as user1_country,
            u1.profile_url as user1_profile_url,
            c.user2_id,
            u2.username as user2_username,
            u2.name as user2_name,
            u2.email as user2_email,
            u2.country as user2_country,
            u2.profile_url as user2_profile_url,
            c.last_message_id,
            c.last_message_at,
            c.user1_unread_count,
            c.user2_unread_count,
            c.created_at as conversation_created_at,
            -- Last message details
            m.message_type,
            m.message,
            m.media_url,
            m.created_at as last_message_created_at
        FROM chat_conversations c
        LEFT JOIN users u1 ON c.user1_id = u1.id
        LEFT JOIN users u2 ON c.user2_id = u2.id
        LEFT JOIN chat_messages m ON c.last_message_id = m.id
        $where_clause
        ORDER BY COALESCE(c.last_message_at, c.created_at) DESC
        LIMIT ? OFFSET ?
    ";
    
    // Add limit and offset to params
    $params[] = $limit;
    $params[] = $offset;
    $param_types .= 'ii';
    
    $stmt = $conn->prepare($query);
    if (!empty($params)) {
        $stmt->bind_param($param_types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    
    $conversations = [];
    $total_messages = 0;
    
    while ($row = $result->fetch_assoc()) {
        // Format profile URLs
        $user1_profile = $row['user1_profile_url'];
        if (!empty($user1_profile) && strpos($user1_profile, 'http') !== 0) {
            $user1_profile = 'https://swanstarvoice.online/' . $user1_profile;
        }
        
        $user2_profile = $row['user2_profile_url'];
        if (!empty($user2_profile) && strpos($user2_profile, 'http') !== 0) {
            $user2_profile = 'https://swanstarvoice.online/' . $user2_profile;
        }
        
        // Format media URL if exists
        $media_url = null;
        if (!empty($row['media_url'])) {
            $media_url = strpos($row['media_url'], 'http') === 0 ? $row['media_url'] : 'https://swanstarvoice.online/' . $row['media_url'];
        }
        
        $conversation = [
            'conversation_id' => (int)$row['conversation_id'],
            'user1' => [
                'user_id' => (int)$row['user1_id'],
                'username' => $row['user1_username'] ?? 'N/A',
                'name' => $row['user1_name'] ?? 'N/A',
                'email' => $row['user1_email'] ?? 'N/A',
                'country' => $row['user1_country'] ?? 'N/A',
                'profile_url' => $user1_profile
            ],
            'user2' => [
                'user_id' => (int)$row['user2_id'],
                'username' => $row['user2_username'] ?? 'N/A',
                'name' => $row['user2_name'] ?? 'N/A',
                'email' => $row['user2_email'] ?? 'N/A',
                'country' => $row['user2_country'] ?? 'N/A',
                'profile_url' => $user2_profile
            ],
            'unread_counts' => [
                'user1_unread' => (int)$row['user1_unread_count'],
                'user2_unread' => (int)$row['user2_unread_count']
            ],
            'last_message' => null,
            'last_message_at' => $row['last_message_at'],
            'conversation_created_at' => $row['conversation_created_at']
        ];
        
        // Add last message if exists
        if (!empty($row['last_message_id'])) {
            $conversation['last_message'] = [
                'message_id' => (int)$row['last_message_id'],
                'message_type' => $row['message_type'] ?? 'text',
                'message' => $row['message'] ?? null,
                'media_url' => $media_url,
                'created_at' => $row['last_message_created_at']
            ];
        }
        
        $conversations[] = $conversation;
        $total_messages += (int)$row['user1_unread_count'] + (int)$row['user2_unread_count'];
    }
    
    // Prepare response
    $response = [
        "status" => "success",
        "message" => "Chats retrieved successfully",
        "summary" => [
            "total_conversations" => $total_count,
            "total_unread_messages" => $total_messages,
            "current_page_conversations" => count($conversations),
            "pagination" => [
                "limit" => $limit,
                "offset" => $offset,
                "has_more" => ($offset + count($conversations)) < $total_count
            ]
        ],
        "filters_applied" => [
            "user_id" => $user_id > 0 ? $user_id : null,
            "start_date" => $start_date ?: null,
            "end_date" => $end_date ?: null
        ],
        "conversations" => $conversations
    ];
    
    echo json_encode($response);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>
