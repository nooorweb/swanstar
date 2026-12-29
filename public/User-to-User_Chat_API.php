<?php
/**
 * USER-TO-USER CHAT API
 * Enables direct messaging between users with real-time capabilities
 * Endpoint: user_chat.php
 * Method: POST
 * Parameters: action, [user1_id, user2_id, message, chatroom_id, message_id]
 * 
 */

include 'config.php';
require_once __DIR__ . '/diamond_return_helper.php';
require_once __DIR__ . '/chat_realtime_helper.php';
require_once __DIR__ . '/friend_helpers.php';
if (is_file(__DIR__ . '/unique_id_history_helpers.php')) {
    require_once __DIR__ . '/unique_id_history_helpers.php';
}
header('Content-Type: application/json');

$rawInput = file_get_contents('php://input');
$jsonBody = json_decode($rawInput ?: '', true);
if (is_array($jsonBody)) {
    $_POST = array_merge($_POST, $jsonBody);
}
$_POST = array_merge($_GET, $_POST);

// ✅ Input validation (accept Flutter aliases)
$action = trim((string) ($_POST['action'] ?? '')); // 'create_chatroom', 'send_message', 'get_messages', 'get_chatrooms'
$user1_raw = $_POST['user1_id'] ?? $_POST['sender_id'] ?? $_POST['user_id'] ?? $_POST['from_user_id'] ?? 0;
$user2_raw = $_POST['user2_id'] ?? $_POST['receiver_id'] ?? $_POST['to_user_id'] ?? 0;
$chatroom_id = intval($_POST['chatroom_id'] ?? $_POST['room_id'] ?? $_POST['chat_id'] ?? $_POST['chatRoomId'] ?? 0);
$message = trim((string)($_POST['message'] ?? $_POST['text'] ?? $_POST['content'] ?? $_POST['msg'] ?? ''));
$message_type = $_POST['message_type'] ?? $_POST['type'] ?? 'text'; // text, image, file
$user1_id = intval($user1_raw);
$user2_id = intval($user2_raw);

// ✅ Validate required action
if (empty($action)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Action parameter is required"
    ]);
    exit;
}

// ✅ Validate action types
$valid_actions = ['create_chatroom', 'send_message', 'get_messages', 'get_chatrooms', 'delete_message', 'delete_chatroom', 'delete_conversation', 'hide_chatroom'];
if (!in_array($action, $valid_actions)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid action. Use: create_chatroom, send_message, get_messages, get_chatrooms, delete_message, delete_chatroom"
    ]);
    exit;
}

/**
 * Get or create chatroom between two users
 */
function getOrCreateChatroom($conn, $user1_id, $user2_id) {
    return chat_get_or_create_chatroom($conn, (int) $user1_id, (int) $user2_id);
}

try {
    if ($user1_raw !== '' && $user1_raw !== null && (string) $user1_raw !== '0') {
        $resolved = gift_resolve_user_id($conn, $user1_raw);
        if ($resolved > 0) {
            $user1_id = $resolved;
        }
    }
    if ($user2_raw !== '' && $user2_raw !== null && (string) $user2_raw !== '0') {
        $resolved = gift_resolve_user_id($conn, $user2_raw);
        if ($resolved > 0) {
            $user2_id = $resolved;
        }
    }

    switch ($action) {
        case 'create_chatroom':
            // ✅ Create or get existing chatroom
            if ($user1_id <= 0 || $user2_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Both user1_id and user2_id are required"
                ]);
                exit;
            }
            
            if ($user1_id === $user2_id) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Cannot create chatroom with same user"
                ]);
                exit;
            }

            if (chat_is_protected_system_peer($conn, $user1_id) || chat_is_protected_system_peer($conn, $user2_id)) {
                echo json_encode([
                    "status" => "error",
                    "message" => "Cannot create chat with Swan Star Admin or Assistant. Use system message feeds."
                ]);
                exit;
            }
            
            // Create on open-chat so clients that require room id > 0 can navigate.
            // Inbox still hides empty rooms via chat_inbox_has_real_message.
            $chatroom_id = (int) chat_get_or_create_chatroom($conn, $user1_id, $user2_id);
            if ($chatroom_id <= 0) {
                echo json_encode([
                    "status" => "error",
                    "message" => "Failed to create chatroom"
                ]);
                exit;
            }
            
            // ✅ Get chatroom details
            $chatroom_stmt = $conn->prepare("
                SELECT 
                    cr.*,
                    u1.username as user1_name,
                    u2.username as user2_name
                FROM chatrooms cr
                JOIN users u1 ON cr.user1_id = u1.id
                JOIN users u2 ON cr.user2_id = u2.id
                WHERE cr.id = ?
            ");
            $chatroom_stmt->bind_param("i", $chatroom_id);
            $chatroom_stmt->execute();
            $chatroom_data = $chatroom_stmt->get_result()->fetch_assoc();
            $chatroom_stmt->close();

            if (!$chatroom_data) {
                // Room row exists but user JOIN missed (legacy id refs) — still return usable ids.
                $chatroom_data = [
                    'id' => $chatroom_id,
                    'chatroom_id' => $chatroom_id,
                    'user1_id' => $user1_id,
                    'user2_id' => $user2_id,
                    'other_user_id' => $user2_id,
                    'deferred' => false,
                ];
            } else {
                $chatroom_data['chatroom_id'] = $chatroom_id;
                $chatroom_data['other_user_id'] = $user2_id;
                $chatroom_data['deferred'] = false;
            }

            $otherId = (int) $user2_id;
            $otherRow = function_exists('chat_resolve_user_row') ? chat_resolve_user_row($conn, $otherId) : null;
            $rawUnique = is_array($otherRow) ? trim((string)($otherRow['unique_user_id'] ?? '')) : '';
            $uniqueUserId = (string) $otherId;
            if (function_exists('unique_id_display_fields')) {
                $df = unique_id_display_fields($otherId, $rawUnique, $conn);
                $uniqueUserId = (string) ($df['unique_user_id'] ?? $otherId);
            } elseif ($rawUnique !== '') {
                $uniqueUserId = $rawUnique;
            }
            $chatroom_data['unique_user_id'] = $uniqueUserId;
            $chatroom_data['new_id'] = $uniqueUserId;
            $chatroom_data['other_user_unique_user_id'] = $uniqueUserId;
            $chatroom_data['other_user'] = [
                'user_id' => $otherId,
                'unique_user_id' => $uniqueUserId,
                'new_id' => $uniqueUserId,
                'username' => is_array($otherRow) ? (string)($otherRow['username'] ?? '') : '',
                'name' => is_array($otherRow) ? (string)($otherRow['name'] ?? '') : '',
                'profile_url' => is_array($otherRow) ? (string)($otherRow['profile_url'] ?? '') : '',
            ];
            
            echo json_encode([
                "status" => "success",
                "message" => "Chatroom created/retrieved successfully",
                "data" => $chatroom_data
            ]);
            break;

        case 'send_message':
            // ✅ Send message in chatroom
            if ($chatroom_id <= 0 && $user1_id > 0 && $user2_id > 0) {
                $chatroom_id = intval(getOrCreateChatroom($conn, $user1_id, $user2_id));
            }
            if ($chatroom_id <= 0 || empty($message) || $user1_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "chatroom_id, message, and user1_id are required"
                ]);
                exit;
            }
            
            // ✅ Verify user is part of chatroom
            $verify_stmt = $conn->prepare("
                SELECT id, user1_id, user2_id FROM chatrooms 
                WHERE id = ? AND (user1_id = ? OR user2_id = ?)
            ");
            $verify_stmt->bind_param("iii", $chatroom_id, $user1_id, $user1_id);
            $verify_stmt->execute();
            $chatroom_row = $verify_stmt->get_result()->fetch_assoc();
            
            if (!$chatroom_row) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "User not part of this chatroom"
                ]);
                exit;
            }
            $receiver_id = ((int) $chatroom_row['user1_id'] === $user1_id)
                ? (int) $chatroom_row['user2_id']
                : (int) $chatroom_row['user1_id'];

            // Mutual friends required (Admin/Assistant / system peers exempt)
            if (!friend_can_send_dm($conn, $user1_id, $receiver_id)) {
                echo json_encode([
                    "status" => "error",
                    "message" => "You must be friends to send messages"
                ]);
                exit;
            }

            // Min level 5 for 1:1 sends (Admin/Assistant exempt)
            $levelGate = chat_can_send_dm_by_level($conn, (int) $user1_id, (int) $receiver_id);
            if (empty($levelGate['ok'])) {
                echo json_encode([
                    "status" => "error",
                    "message" => (string) ($levelGate['message'] ?? 'Sending level 5 required')
                ]);
                exit;
            }
            
            // ✅ Handle file upload if message type is image or file
            $media_url = '';
            if (in_array($message_type, ['image', 'file', 'voice'], true) && 
                isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
                
                $upload_dir = 'uploads/chat/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                
                $file_extension = pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION);
                $filename = 'chat_' . time() . '_' . uniqid() . '.' . $file_extension;
                $target_path = $upload_dir . $filename;
                
                if (move_uploaded_file($_FILES['file']['tmp_name'], $target_path)) {
                    $media_url = $target_path;
                    $message = $filename; // Store filename as message for files
                }
            }
            if ($message_type === 'file') {
                $message_type = 'image';
            }
            if (!in_array($message_type, ['text', 'image', 'voice'], true)) {
                $message_type = 'text';
            }
            
            // ✅ Insert message (live schema: sender_id, receiver_id, media_url — no file_path)
            $insert_stmt = $conn->prepare("
                INSERT INTO chat_messages (sender_id, receiver_id, chatroom_id, message_type, message, media_url, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            $insert_stmt->bind_param("iiisss", $user1_id, $receiver_id, $chatroom_id, $message_type, $message, $media_url);
            
            if ($insert_stmt->execute()) {
                $message_id = $insert_stmt->insert_id;
                
                // ✅ Update chatroom last activity
                $update_chatroom = $conn->prepare("
                    UPDATE chatrooms SET last_activity = NOW() WHERE id = ?
                ");
                $update_chatroom->bind_param("i", $chatroom_id);
                $update_chatroom->execute();

                $userA = min($user1_id, $receiver_id);
                $userB = max($user1_id, $receiver_id);
                $deliver = chat_after_message_saved(
                    $conn,
                    (int) $message_id,
                    (int) $chatroom_id,
                    (int) $user1_id,
                    (int) $receiver_id,
                    (string) $message,
                    (string) $message_type,
                    $media_url !== '' ? $media_url : null,
                    date('Y-m-d H:i:s'),
                    true
                );
                
                // ✅ Get message details
                $get_message = $conn->prepare("
                    SELECT 
                        cm.*,
                        u.username as sender_name
                    FROM chat_messages cm
                    JOIN users u ON cm.sender_id = u.id
                    WHERE cm.id = ?
                ");
                $get_message->bind_param("i", $message_id);
                $get_message->execute();
                $message_data = $get_message->get_result()->fetch_assoc();
                if (is_array($message_data) && !empty($deliver['payload'])) {
                    $message_data = array_merge($message_data, $deliver['payload']);
                }
                
                echo json_encode([
                    "status" => "success",
                    "message" => "Message sent successfully",
                    "event" => "message:sent",
                    "data" => $message_data
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to send message: " . $insert_stmt->error
                ]);
            }
            break;

        case 'get_messages':
            // ✅ Get chat messages — never create a room on history fetch
            if ($chatroom_id <= 0 && $user1_id > 0 && $user2_id > 0) {
                $chatroom_id = intval(chat_find_existing_chatroom($conn, $user1_id, $user2_id));
            }
            if ($chatroom_id <= 0) {
                echo json_encode([
                    "status" => "success",
                    "message" => "No conversation yet",
                    "data" => [
                        "chatroom_id" => 0,
                        "total_messages" => 0,
                        "messages" => [],
                        "deferred" => true,
                    ]
                ]);
                exit;
            }
            
            $limit = isset($_POST['limit']) ? intval($_POST['limit']) : 50;
            $offset = isset($_POST['offset']) ? intval($_POST['offset']) : 0;

            $pair_stmt = $conn->prepare("SELECT user1_id, user2_id FROM chatrooms WHERE id = ? LIMIT 1");
            $pair_stmt->bind_param("i", $chatroom_id);
            $pair_stmt->execute();
            $pair = $pair_stmt->get_result()->fetch_assoc();
            $p1 = (int) ($pair['user1_id'] ?? 0);
            $p2 = (int) ($pair['user2_id'] ?? 0);
            
            $messages_stmt = $conn->prepare("
                SELECT 
                    cm.*,
                    u.username as sender_name
                FROM chat_messages cm
                JOIN users u ON cm.sender_id = u.id
                WHERE (cm.is_deleted = 0 OR cm.is_deleted IS NULL)
                  AND (
                    cm.chatroom_id = ?
                    OR ((cm.sender_id = ? AND cm.receiver_id = ?) OR (cm.sender_id = ? AND cm.receiver_id = ?))
                  )
                ORDER BY cm.created_at DESC
                LIMIT ? OFFSET ?
            ");
            $messages_stmt->bind_param("iiiiiii", $chatroom_id, $p1, $p2, $p2, $p1, $limit, $offset);
            $messages_stmt->execute();
            $messages_result = $messages_stmt->get_result();
            
            $messages = [];
            while ($row = $messages_result->fetch_assoc()) {
                if (isset($row['metadata']) && is_string($row['metadata']) && $row['metadata'] !== '') {
                    $decoded = json_decode($row['metadata'], true);
                    if (is_array($decoded)) {
                        $row['metadata'] = $decoded;
                    }
                }
                if (is_file(__DIR__ . '/cp_gift_flow_helper.php')) {
                    require_once __DIR__ . '/cp_gift_flow_helper.php';
                    if (function_exists('cp_gift_enrich_api_chat_message_with_conn')) {
                        $row = cp_gift_enrich_api_chat_message_with_conn($conn, $row, $row);
                    } elseif (function_exists('cp_gift_enrich_api_chat_message')) {
                        $row = cp_gift_enrich_api_chat_message($row, $row);
                    }
                }
                if (is_file(__DIR__ . '/agency_follow_helpers.php')) {
                    require_once __DIR__ . '/agency_follow_helpers.php';
                    if (function_exists('agency_follow_enrich_chat_message_with_conn')) {
                        $row = agency_follow_enrich_chat_message_with_conn($conn, $row, $row);
                    }
                }
                $messages[] = $row;
            }
            
            // ✅ Reverse to show oldest first
            $messages = array_reverse($messages);
            
            echo json_encode([
                "status" => "success",
                "message" => "Messages retrieved successfully",
                "data" => [
                    "chatroom_id" => $chatroom_id,
                    "total_messages" => count($messages),
                    "messages" => $messages
                ]
            ]);
            break;

        case 'get_chatrooms':
            // ✅ Shared inbox: one row per peer, no empty sessions
            if ($user1_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "user1_id is required"
                ]);
                exit;
            }

            $inbox = chat_list_inbox_for_user($conn, $user1_id);
            if (empty($inbox['ok'])) {
                echo json_encode([
                    "status" => "error",
                    "message" => (string) ($inbox['message'] ?? 'Failed to load chatrooms'),
                ]);
                exit;
            }
            $chatrooms = $inbox['chatrooms'] ?? [];

            echo json_encode([
                "status" => "success",
                "message" => "Chatrooms retrieved successfully",
                "data" => [
                    "user_id" => (int) ($inbox['user_id'] ?? $user1_id),
                    "unique_user_id" => $user1_raw,
                    "total_chatrooms" => count($chatrooms),
                    "chatrooms" => $chatrooms,
                    "conversations" => $chatrooms,
                ]
            ]);
            break;

        case 'delete_chatroom':
        case 'delete_conversation':
        case 'hide_chatroom':
            $delUser = isset($_POST['user_id']) ? intval($_POST['user_id']) : $user1_id;
            $delRoom = $chatroom_id > 0 ? $chatroom_id : intval($_POST['conversation_id'] ?? 0);
            if ($delUser <= 0 || $delRoom <= 0) {
                echo json_encode([
                    "status" => "error",
                    "message" => "user_id and chatroom_id are required"
                ]);
                exit;
            }
            $hide = chat_hide_chatroom_for_user($conn, $delUser, $delRoom);
            echo json_encode([
                "status" => !empty($hide['ok']) ? "success" : "error",
                "message" => $hide['message'] ?? 'Unable to delete chat',
                "data" => [
                    "chatroom_id" => $delRoom,
                    "protected" => !empty($hide['protected']),
                    "can_delete" => empty($hide['protected']),
                ],
            ]);
            break;

        case 'delete_message':
            // ✅ Delete message (soft delete)
            $message_id = isset($_POST['message_id']) ? intval($_POST['message_id']) : 0;
            $user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;
            
            if ($message_id <= 0 || $user_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "message_id and user_id are required"
                ]);
                exit;
            }
            
            // ✅ Verify user is sender of message
            $verify_stmt = $conn->prepare("
                SELECT id FROM chat_messages WHERE id = ? AND sender_id = ?
            ");
            $verify_stmt->bind_param("ii", $message_id, $user_id);
            $verify_stmt->execute();
            
            if ($verify_stmt->get_result()->num_rows === 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Message not found or user not authorized to delete"
                ]);
                exit;
            }
            
            // ✅ Soft delete message
            $delete_stmt = $conn->prepare("
                UPDATE chat_messages SET is_deleted = 1, deleted_at = NOW() WHERE id = ?
            ");
            $delete_stmt->bind_param("i", $message_id);
            
            if ($delete_stmt->execute()) {
                echo json_encode([
                    "status" => "success",
                    "message" => "Message deleted successfully"
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to delete message"
                ]);
            }
            break;
    }
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
