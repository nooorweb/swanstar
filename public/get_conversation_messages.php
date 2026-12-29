<?php
/**
 * GET CONVERSATION MESSAGES API
 * Get messages between two users (single conversation)
 * 
 * Parameters:
 *   - user_id: Current user ID (required)
 *   - other_user_id: Other user ID in the conversation (required)
 *   - limit: Number of messages to retrieve (default: 50, max: 100)
 *   - offset: Pagination offset (default: 0)
 *   - before_message_id: Get messages before this message ID (optional, for pagination)
 */

include 'config.php';
if (is_file(__DIR__ . '/unique_id_history_helpers.php')) {
    require_once __DIR__ . '/unique_id_history_helpers.php';
}
if (is_file(__DIR__ . '/cp_gift_flow_helper.php')) {
    require_once __DIR__ . '/cp_gift_flow_helper.php';
}
if (is_file(__DIR__ . '/chat_realtime_helper.php')) {
    require_once __DIR__ . '/chat_realtime_helper.php';
}
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

// Read and parse input
$content_type = $_SERVER['CONTENT_TYPE'] ?? '';
$raw_input = file_get_contents('php://input');
$json_input = null;

if (strpos($content_type, 'application/json') !== false || strpos($content_type, 'text/json') !== false) {
    if (!empty($raw_input)) {
        $json_input = json_decode($raw_input, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $json_input = null;
        }
    }
}

function getParam($key, $default = null) {
    global $json_input;
    if ($json_input !== null && isset($json_input[$key])) {
        return $json_input[$key];
    }
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}

$user_id = getParam('user_id');
$other_user_id = getParam('other_user_id');
$limit = getParam('limit', 50);
$offset = getParam('offset', 0);
$before_message_id = getParam('before_message_id');

// Validate parameters
if (empty($user_id) || empty($other_user_id)) {
    echo json_encode([
        "status" => "error",
        "message" => "Missing required parameters: user_id and other_user_id"
    ]);
    exit;
}

$user_id = intval($user_id);
$other_user_id = intval($other_user_id);
$limit = intval($limit);
$offset = intval($offset);

// Ensure limit has a valid value (default to 50 if 0 or negative)
if ($limit <= 0) {
    $limit = 50;
}
if ($limit > 100) {
    $limit = 100;
}

// Ensure offset is not negative
if ($offset < 0) {
    $offset = 0;
}

if ($user_id === $other_user_id) {
    echo json_encode([
        "status" => "error",
        "message" => "user_id and other_user_id cannot be the same"
    ]);
    exit;
}

try {
    // Check database connection
    if (!$conn || $conn->connect_error) {
        throw new Exception("Database connection failed: " . ($conn->connect_error ?? "Unknown error"));
    }
    
    // Build query with optional before_message_id filter
    $where_conditions = [
        "((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?))",
        "is_deleted = 0"
    ];
    
    $params = [$user_id, $other_user_id, $other_user_id, $user_id];
    $param_types = "iiii";

    // Swan Star Assistant must never show legacy CP invite/request cards.
    // Real CP cards stay in the 1:1 chat with the other user.
    $assistantId = (function_exists('cp_gift_assistant_user_id')) ? (int) cp_gift_assistant_user_id($conn) : 0;
    if ($assistantId > 0 && ($user_id === $assistantId || $other_user_id === $assistantId)) {
        $where_conditions[] = "message_type <> 'cp_invite'";
        $where_conditions[] = "IFNULL(message, '') NOT LIKE '%CP request%'";
        $where_conditions[] = "IFNULL(message, '') NOT LIKE '%CP invitation%'";
        $where_conditions[] = "IFNULL(message, '') NOT LIKE '%cp relationship%'";
        $where_conditions[] = "IFNULL(media_url, '') NOT LIKE '%cp_invitation%'";
        $where_conditions[] = "IFNULL(metadata, '') NOT LIKE '%cp_gift_%'";
        $where_conditions[] = "IFNULL(metadata, '') NOT LIKE '%\\\"type\\\":\\\"cp_%'";
    }
    
    if (!empty($before_message_id)) {
        $before_message_id = intval($before_message_id);
        $where_conditions[] = "id < ?";
        $params[] = $before_message_id;
        $param_types .= "i";
    }
    
    $where_clause = implode(" AND ", $where_conditions);

    $hasMetadata = true;
    $metaCol = null;
    $metadataSelect = $hasMetadata ? 'm.metadata,' : 'NULL as metadata,';
    $hasDeliveryStatus = function_exists('chat_messages_has_column') && chat_messages_has_column($conn, 'delivery_status');
    $hasDeliveredAt = function_exists('chat_messages_has_column') && chat_messages_has_column($conn, 'delivered_at');
    $hasReadAt = function_exists('chat_messages_has_column') && chat_messages_has_column($conn, 'read_at');
    $deliverySelect = $hasDeliveryStatus ? 'm.delivery_status,' : "'sent' as delivery_status,";
    $deliveredAtSelect = $hasDeliveredAt ? 'm.delivered_at,' : 'NULL as delivered_at,';
    $readAtSelect = $hasReadAt ? 'm.read_at,' : 'NULL as read_at,';
    
    // Get messages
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
            {$deliverySelect}
            {$deliveredAtSelect}
            {$readAtSelect}
            m.created_at,
            m.chatroom_id,
            {$metadataSelect}
            -- Get sender info
            s.id as sender_user_id,
            s.username as sender_username,
            s.name as sender_name,
            s.profile_url as sender_profile_url,
            s.unique_user_id as sender_unique_user_id,
            -- Get receiver info
            r.id as receiver_user_id,
            r.username as receiver_username,
            r.name as receiver_name,
            r.profile_url as receiver_profile_url,
            r.unique_user_id as receiver_unique_user_id
        FROM chat_messages m
        LEFT JOIN users s ON m.sender_id = s.id
        LEFT JOIN users r ON m.receiver_id = r.id
        WHERE $where_clause
        ORDER BY m.created_at DESC
        LIMIT ? OFFSET ?
    ";
    
    $params[] = $limit;
    $params[] = $offset;
    $param_types .= "ii";
    
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        throw new Exception("Query preparation failed: " . $conn->error);
    }
    
    $stmt->bind_param($param_types, ...$params);
    
    if (!$stmt->execute()) {
        throw new Exception("Query execution failed: " . $stmt->error);
    }
    
    $result = $stmt->get_result();
    if (!$result) {
        throw new Exception("Failed to get result set: " . $stmt->error);
    }
    
    $messages = [];
    while ($row = $result->fetch_assoc()) {
        // Format media URL if exists
        $media_url = null;
        if (!empty($row['media_url'])) {
            $media_url = strpos($row['media_url'], 'http') === 0 ? $row['media_url'] : 'https://swanstarvoice.online/' . $row['media_url'];
        }
        
        // Format sender profile URL
        $sender_profile_url = $row['sender_profile_url'];
        if (!empty($sender_profile_url) && strpos($sender_profile_url, 'http') !== 0) {
            $sender_profile_url = 'https://swanstarvoice.online/' . $sender_profile_url;
        }
        
        // Format receiver profile URL
        $receiver_profile_url = $row['receiver_profile_url'];
        if (!empty($receiver_profile_url) && strpos($receiver_profile_url, 'http') !== 0) {
            $receiver_profile_url = 'https://swanstarvoice.online/' . $receiver_profile_url;
        }
        
        $senderId = (int)$row['sender_user_id'];
        $senderRawU = trim((string)($row['sender_unique_user_id'] ?? ''));
        $senderUnique = (string)$senderId;
        if (function_exists('unique_id_display_fields')) {
            $df = unique_id_display_fields($senderId, $senderRawU, $conn);
            $senderUnique = (string)($df['unique_user_id'] ?? $senderId);
        } elseif ($senderRawU !== '') {
            $senderUnique = $senderRawU;
        }

        $receiverId = (int)$row['receiver_user_id'];
        $receiverRawU = trim((string)($row['receiver_unique_user_id'] ?? ''));
        $receiverUnique = (string)$receiverId;
        if (function_exists('unique_id_display_fields')) {
            $df = unique_id_display_fields($receiverId, $receiverRawU, $conn);
            $receiverUnique = (string)($df['unique_user_id'] ?? $receiverId);
        } elseif ($receiverRawU !== '') {
            $receiverUnique = $receiverRawU;
        }

        $message_data = [
            "message_id" => (int)$row['message_id'],
            "id" => (int)$row['message_id'],
            "chatroom_id" => (int)($row['chatroom_id'] ?? 0),
            "sender_id" => (int)$row['sender_id'],
            "receiver_id" => (int)$row['receiver_id'],
            "from_user_id" => (int)$row['sender_id'],
            "to_user_id" => (int)$row['receiver_id'],
            "message_type" => $row['message_type'],
            "message" => $row['message'] ?? '',
            "is_read" => (bool)$row['is_read'],
            "created_at" => $row['created_at'],
            "sender" => [
                "user_id" => $senderId,
                "unique_user_id" => $senderUnique,
                "new_id" => $senderUnique,
                "username" => $row['sender_username'] ?? '',
                "name" => $row['sender_name'] ?? '',
                "profile_url" => $sender_profile_url ?? ''
            ],
            "receiver" => [
                "user_id" => $receiverId,
                "unique_user_id" => $receiverUnique,
                "new_id" => $receiverUnique,
                "username" => $row['receiver_username'] ?? '',
                "name" => $row['receiver_name'] ?? '',
                "profile_url" => $receiver_profile_url ?? ''
            ]
        ];

        // Attach parsed metadata on every message
        $rawMeta = $row['metadata'] ?? null;
        $metaObj = null;
        if (!empty($rawMeta)) {
            $decoded = is_string($rawMeta) ? json_decode($rawMeta, true) : $rawMeta;
            $metaObj = (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) ? $decoded : $rawMeta;
        }
        if (is_array($metaObj) && (($row['message_type'] ?? '') === 'red_envelope' || ($metaObj['type'] ?? '') === 'red_envelope')) {
            if (!empty($metaObj['expires_at'])) {
                $metaObj['seconds_remaining'] = max(0, strtotime((string)$metaObj['expires_at']) - time());
            }
        }
        $message_data['metadata'] = $metaObj;
        if (function_exists('chat_attach_receipt_fields')) {
            $message_data = chat_attach_receipt_fields($message_data, $row);
        } else {
            $message_data['delivery_status'] = !empty($row['is_read']) ? 'read' : 'sent';
            $message_data['is_delivered'] = ($message_data['delivery_status'] !== 'sent') ? 1 : 0;
            $message_data['is_read'] = !empty($row['is_read']) ? 1 : 0;
            $message_data['delivered_at'] = $row['delivered_at'] ?? null;
            $message_data['read_at'] = $row['read_at'] ?? null;
        }
        
        // Add type-specific data
        if ($row['message_type'] === 'image' || $row['message_type'] === 'voice' || $row['message_type'] === 'cp_invite') {
            $message_data['media_url'] = $media_url;
            $message_data['file_size'] = $row['file_size'] ? (int)$row['file_size'] : null;
            if ($row['message_type'] === 'voice') {
                $message_data['media_duration'] = $row['media_duration'] ? (int)$row['media_duration'] : null;
            }
            if ($row['message_type'] === 'cp_invite' || $row['message_type'] === 'image') {
                $message_data['image_url'] = $media_url;
            }
        }

        if (is_file(__DIR__ . '/cp_gift_flow_helper.php')) {
            require_once __DIR__ . '/cp_gift_flow_helper.php';
            if (function_exists('cp_gift_enrich_api_chat_message_with_conn')) {
                $message_data = cp_gift_enrich_api_chat_message_with_conn($conn, $message_data, $row);
            } elseif (function_exists('cp_gift_enrich_api_chat_message')) {
                $message_data = cp_gift_enrich_api_chat_message($message_data, $row);
            }
            if (($message_data['message_type'] ?? '') === 'cp_invite' && isset($message_data['metadata']) && is_array($message_data['metadata'])) {
                $sId = (int) ($message_data['sender_id'] ?? $row['sender_id'] ?? 0);
                $rId = (int) ($message_data['receiver_id'] ?? $row['receiver_id'] ?? 0);
                if ($user_id > 0 && $user_id === $sId) {
                    $message_data['metadata']['can_respond'] = false;
                } elseif ($user_id > 0 && $user_id === $rId) {
                    $cStatus = (string) ($message_data['metadata']['status'] ?? 'pending');
                    $sLeft = (int) ($message_data['metadata']['seconds_remaining'] ?? 0);
                    $message_data['metadata']['can_respond'] = ($cStatus === 'pending' && $sLeft > 0);
                }
            }
        }
        
        if (is_file(__DIR__ . '/agency_follow_helpers.php')) {
            require_once __DIR__ . '/agency_follow_helpers.php';
            if (function_exists('agency_follow_enrich_chat_message_with_conn')) {
                $message_data = agency_follow_enrich_chat_message_with_conn($conn, $message_data, $row);
            }
        }
        
        $messages[] = $message_data;
    }
    
    $stmt->close();
    
    // Reverse array to show oldest first (chronological order)
    $messages = array_reverse($messages);
    
    // Get total count
    $count_query = $conn->prepare("
        SELECT COUNT(*) as total
        FROM chat_messages
        WHERE ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?))
        AND is_deleted = 0
    ");
    
    if (!$count_query) {
        throw new Exception("Count query preparation failed: " . $conn->error);
    }
    
    $count_query->bind_param("iiii", $user_id, $other_user_id, $other_user_id, $user_id);
    
    if (!$count_query->execute()) {
        throw new Exception("Count query execution failed: " . $count_query->error);
    }
    
    $count_result = $count_query->get_result();
    if (!$count_result) {
        throw new Exception("Failed to get count result set: " . $count_query->error);
    }
    
    $count_row = $count_result->fetch_assoc();
    $total_count = $count_row ? (int)$count_row['total'] : 0;
    $count_query->close();
    
    // Get conversation info
    $user1_id = min($user_id, $other_user_id);
    $user2_id = max($user_id, $other_user_id);
    
    $conv_query = $conn->prepare("
        SELECT 
            id,
            user1_unread_count,
            user2_unread_count,
            last_message_at
        FROM chat_conversations
        WHERE user1_id = ? AND user2_id = ?
    ");
    
    if (!$conv_query) {
        throw new Exception("Conversation query preparation failed: " . $conn->error);
    }
    
    $conv_query->bind_param("ii", $user1_id, $user2_id);
    
    if (!$conv_query->execute()) {
        throw new Exception("Conversation query execution failed: " . $conv_query->error);
    }
    
    $conv_result = $conv_query->get_result();
    if (!$conv_result) {
        throw new Exception("Failed to get conversation result set: " . $conv_query->error);
    }
    
    $conversation = $conv_result->fetch_assoc();
    $conv_query->close();
    
    $unread_count = 0;
    if ($conversation) {
        $unread_count = ($user_id == $user1_id) ? (int)$conversation['user1_unread_count'] : (int)$conversation['user2_unread_count'];
    }
    
    $otherResolved = function_exists('chat_resolve_user_row') ? chat_resolve_user_row($conn, $other_user_id) : null;
    $rawOtherU = is_array($otherResolved) ? trim((string)($otherResolved['unique_user_id'] ?? '')) : '';
    $otherDisplay = (string)$other_user_id;
    if (function_exists('unique_id_display_fields')) {
        $df = unique_id_display_fields($other_user_id, $rawOtherU, $conn);
        $otherDisplay = (string)($df['unique_user_id'] ?? $other_user_id);
    } elseif ($rawOtherU !== '') {
        $otherDisplay = $rawOtherU;
    }
    $otherName = is_array($otherResolved) ? (string)($otherResolved['name'] ?? $otherResolved['username'] ?? '') : '';
    $otherUsername = is_array($otherResolved) ? (string)($otherResolved['username'] ?? '') : '';
    $otherProfile = is_array($otherResolved) ? (string)($otherResolved['profile_url'] ?? '') : '';
    if (!empty($otherProfile) && strpos($otherProfile, 'http') !== 0) {
        $otherProfile = 'https://swanstarvoice.online/' . $otherProfile;
    }

    echo json_encode([
        "status" => "success",
        "message" => "Messages retrieved successfully",
        "data" => [
            "conversation" => [
                "user_id" => $user_id,
                "other_user_id" => $other_user_id,
                "unique_user_id" => $otherDisplay,
                "new_id" => $otherDisplay,
                "other_user_unique_user_id" => $otherDisplay,
                "other_user" => [
                    "user_id" => $other_user_id,
                    "unique_user_id" => $otherDisplay,
                    "new_id" => $otherDisplay,
                    "username" => $otherUsername,
                    "name" => $otherName,
                    "profile_url" => $otherProfile,
                ],
                "unread_count" => $unread_count,
                "last_message_at" => $conversation['last_message_at'] ?? null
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
    ], JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "An error occurred while retrieving messages",
        "error_details" => $e->getMessage(),
        "error_code" => $e->getCode()
    ], JSON_PRETTY_PRINT);
    
    // Log error for debugging (optional - you can remove this if you don't want logging)
    error_log("get_conversation_messages.php error: " . $e->getMessage() . " | Trace: " . $e->getTraceAsString());
} finally {
    // Ensure connection is closed
    if (isset($conn) && $conn) {
        $conn->close();
    }
}
?>
