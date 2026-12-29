<?php
/**
 * GET CHAT MESSAGES API (Admin)
 * Get messages for a specific conversation (admin view)
 * 
 * Parameters:
 *   - conversation_id: Conversation ID (required)
 *   - limit: Number of messages to retrieve (default: 100, max: 500)
 *   - offset: Pagination offset (default: 0)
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

$conversation_id = isset($_GET['conversation_id']) ? intval($_GET['conversation_id']) : 0;
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 100;
$offset = isset($_GET['offset']) ? intval($_GET['offset']) : 0;

// Validate parameters
if ($conversation_id <= 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Valid conversation_id is required"
    ]);
    exit;
}

// Validate limit
if ($limit <= 0) $limit = 100;
if ($limit > 500) $limit = 500;
if ($offset < 0) $offset = 0;

try {
    // Get conversation details first
    $conv_query = $conn->prepare("
        SELECT 
            c.id,
            c.user1_id,
            c.user2_id,
            u1.username as user1_username,
            u1.name as user1_name,
            u1.email as user1_email,
            u1.profile_url as user1_profile_url,
            u2.username as user2_username,
            u2.name as user2_name,
            u2.email as user2_email,
            u2.profile_url as user2_profile_url
        FROM chat_conversations c
        LEFT JOIN users u1 ON c.user1_id = u1.id
        LEFT JOIN users u2 ON c.user2_id = u2.id
        WHERE c.id = ?
    ");
    
    $conv_query->bind_param("i", $conversation_id);
    $conv_query->execute();
    $conv_result = $conv_query->get_result();
    
    if ($conv_result->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Conversation not found"
        ]);
        exit;
    }
    
    $conversation = $conv_result->fetch_assoc();
    $user1_id = (int)$conversation['user1_id'];
    $user2_id = (int)$conversation['user2_id'];
    
    // Get messages for this conversation
    $query = "
        SELECT 
            m.id as message_id,
            m.sender_id,
            m.receiver_id,
            m.message_type,
            m.message,
            m.media_url,
            m.media_duration,
            m.file_size,
            m.is_read,
            m.is_deleted,
            m.created_at,
            -- Get sender info
            s.username as sender_username,
            s.name as sender_name,
            s.profile_url as sender_profile_url,
            -- Get receiver info
            r.username as receiver_username,
            r.name as receiver_name,
            r.profile_url as receiver_profile_url
        FROM chat_messages m
        LEFT JOIN users s ON m.sender_id = s.id
        LEFT JOIN users r ON m.receiver_id = r.id
        WHERE ((m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?))
        AND m.is_deleted = 0
        ORDER BY m.created_at DESC
        LIMIT ? OFFSET ?
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iiiiii", $user1_id, $user2_id, $user2_id, $user1_id, $limit, $offset);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $messages = [];
    while ($row = $result->fetch_assoc()) {
        // Format media URL if exists
        $media_url = null;
        if (!empty($row['media_url'])) {
            $media_url = strpos($row['media_url'], 'http') === 0 ? $row['media_url'] : 'https://swanstarvoice.online/' . $row['media_url'];
        }
        
        // Format profile URLs
        $sender_profile = $row['sender_profile_url'];
        if (!empty($sender_profile) && strpos($sender_profile, 'http') !== 0) {
            $sender_profile = 'https://swanstarvoice.online/' . $sender_profile;
        }
        
        $receiver_profile = $row['receiver_profile_url'];
        if (!empty($receiver_profile) && strpos($receiver_profile, 'http') !== 0) {
            $receiver_profile = 'https://swanstarvoice.online/' . $receiver_profile;
        }
        
        $message_data = [
            "message_id" => (int)$row['message_id'],
            "sender_id" => (int)$row['sender_id'],
            "receiver_id" => (int)$row['receiver_id'],
            "message_type" => $row['message_type'],
            "is_read" => (bool)$row['is_read'],
            "is_deleted" => (bool)$row['is_deleted'],
            "created_at" => $row['created_at'],
            "sender" => [
                "user_id" => (int)$row['sender_id'],
                "username" => $row['sender_username'] ?? 'N/A',
                "name" => $row['sender_name'] ?? 'N/A',
                "profile_url" => $sender_profile
            ],
            "receiver" => [
                "user_id" => (int)$row['receiver_id'],
                "username" => $row['receiver_username'] ?? 'N/A',
                "name" => $row['receiver_name'] ?? 'N/A',
                "profile_url" => $receiver_profile
            ]
        ];
        
        // Add type-specific data
        if ($row['message_type'] === 'text') {
            $message_data['message'] = $row['message'] ?? '';
        } elseif ($row['message_type'] === 'image' || $row['message_type'] === 'voice') {
            $message_data['media_url'] = $media_url;
            $message_data['file_size'] = $row['file_size'] ? (int)$row['file_size'] : null;
            if ($row['message_type'] === 'voice') {
                $message_data['media_duration'] = $row['media_duration'] ? (int)$row['media_duration'] : null;
            }
        }
        
        $messages[] = $message_data;
    }
    
    // Reverse to show oldest first
    $messages = array_reverse($messages);
    
    // Get total count
    $count_query = $conn->prepare("
        SELECT COUNT(*) as total
        FROM chat_messages
        WHERE ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?))
        AND is_deleted = 0
    ");
    
    $count_query->bind_param("iiii", $user1_id, $user2_id, $user2_id, $user1_id);
    $count_query->execute();
    $count_result = $count_query->get_result();
    $total_count = $count_result->fetch_assoc()['total'];
    
    // Format conversation user profiles
    $user1_profile = $conversation['user1_profile_url'];
    if (!empty($user1_profile) && strpos($user1_profile, 'http') !== 0) {
        $user1_profile = 'https://swanstarvoice.online/' . $user1_profile;
    }
    
    $user2_profile = $conversation['user2_profile_url'];
    if (!empty($user2_profile) && strpos($user2_profile, 'http') !== 0) {
        $user2_profile = 'https://swanstarvoice.online/' . $user2_profile;
    }
    
    echo json_encode([
        "status" => "success",
        "message" => "Messages retrieved successfully",
        "data" => [
            "conversation" => [
                "conversation_id" => (int)$conversation_id,
                "user1" => [
                    "user_id" => $user1_id,
                    "username" => $conversation['user1_username'] ?? 'N/A',
                    "name" => $conversation['user1_name'] ?? 'N/A',
                    "email" => $conversation['user1_email'] ?? 'N/A',
                    "profile_url" => $user1_profile
                ],
                "user2" => [
                    "user_id" => $user2_id,
                    "username" => $conversation['user2_username'] ?? 'N/A',
                    "name" => $conversation['user2_name'] ?? 'N/A',
                    "email" => $conversation['user2_email'] ?? 'N/A',
                    "profile_url" => $user2_profile
                ]
            ],
            "messages" => $messages,
            "pagination" => [
                "total" => (int)$total_count,
                "limit" => $limit,
                "offset" => $offset,
                "returned" => count($messages),
                "has_more" => ($offset + count($messages)) < $total_count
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
