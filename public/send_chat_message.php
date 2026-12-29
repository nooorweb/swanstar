<?php
/**
 * SEND CHAT MESSAGE API
 * Send text, image, or voice message via chat
 * Automatically detects message type based on input
 * Broadcasts event through WebSocket
 * 
 * Parameters:
 *   - sender_id: User ID of sender (required)
 *   - receiver_id: User ID of receiver (required)
 *   - message: Text message (for text type)
 *   - image: Image file (for image type)
 *   - voice: Voice file (for voice type)
 *   - duration: Duration in seconds (for voice type, optional)
 */

include 'config.php';

$fcm_config = __DIR__ . '/fcm_config.php';
if (is_file($fcm_config)) {
    include_once $fcm_config;
}
include_once __DIR__ . '/fcm_send_helper.php';
require_once __DIR__ . '/chat_realtime_helper.php';
require_once __DIR__ . '/friend_helpers.php';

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

// Function to send event directly to WebSocket server
function sendWebSocketEvent($event, $data) {
    try {
        // Use the broadcast endpoint
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $broadcast_url = $protocol . '://' . $host . '/chat_websocket_broadcast.php';
        
        $post_data = json_encode([
            'event' => $event,
            'data' => $data
        ]);
        
        $receiver_id = $data['receiver_id'] ?? 'unknown';
        error_log("Sending WebSocket event directly: $event to receiver: $receiver_id");
        
        $ch = curl_init($broadcast_url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Content-Length: ' . strlen($post_data)
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($http_code === 200) {
            error_log("WebSocket event sent successfully: $event");
            return true;
        } else {
            error_log("WebSocket broadcast failed: HTTP $http_code - $error - Response: $response");
            return false;
        }
    } catch (Exception $e) {
        error_log("WebSocket event failed: " . $e->getMessage());
        return false;
    }
}

// Function to handle image upload
function handleImageUpload() {
    if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'No image file provided'];
    }
    
    try {
        $upload_dir = 'uploads/chat/images/';
        
        // Maximum file size check (10MB)
        $max_file_size = 10 * 1024 * 1024;
        if ($_FILES['image']['size'] > $max_file_size) {
            throw new Exception("File too large. Maximum size is 10MB");
        }
        
        // Create directory if it doesn't exist
        if (!is_dir($upload_dir)) {
            if (!mkdir($upload_dir, 0755, true)) {
                throw new Exception("Failed to create upload directory");
            }
        }
        
        $file_extension = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        
        if (!in_array($file_extension, $allowed_extensions)) {
            throw new Exception("Invalid file type. Allowed: " . implode(', ', $allowed_extensions));
        }
        
        // Verify it's actually an image
        $check_image = getimagesize($_FILES['image']['tmp_name']);
        if ($check_image === false) {
            throw new Exception("File is not a valid image");
        }
        
        $file_name = 'chat_image_' . time() . '_' . uniqid() . '.' . $file_extension;
        $file_path = $upload_dir . $file_name;
        
        if (!move_uploaded_file($_FILES['image']['tmp_name'], $file_path)) {
            throw new Exception("Failed to upload file");
        }
        
        return [
            'success' => true,
            'file_path' => $file_path,
            'file_size' => filesize($file_path)
        ];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

// Function to handle voice upload
function handleVoiceUpload() {
    if (!isset($_FILES['voice']) || $_FILES['voice']['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'No voice file provided'];
    }
    
    try {
        $upload_dir = 'uploads/chat/voice/';
        
        // Maximum file size check (20MB for voice)
        $max_file_size = 20 * 1024 * 1024;
        if ($_FILES['voice']['size'] > $max_file_size) {
            throw new Exception("File too large. Maximum size is 20MB");
        }
        
        // Create directory if it doesn't exist
        if (!is_dir($upload_dir)) {
            if (!mkdir($upload_dir, 0755, true)) {
                throw new Exception("Failed to create upload directory");
            }
        }
        
        $file_extension = strtolower(pathinfo($_FILES['voice']['name'], PATHINFO_EXTENSION));
        $allowed_extensions = ['mp3', 'wav', 'ogg', 'm4a', 'aac', 'webm'];
        
        if (!in_array($file_extension, $allowed_extensions)) {
            throw new Exception("Invalid file type. Allowed: " . implode(', ', $allowed_extensions));
        }
        
        $file_name = 'chat_voice_' . time() . '_' . uniqid() . '.' . $file_extension;
        $file_path = $upload_dir . $file_name;
        
        if (!move_uploaded_file($_FILES['voice']['tmp_name'], $file_path)) {
            throw new Exception("Failed to upload file");
        }
        
        return [
            'success' => true,
            'file_path' => $file_path,
            'file_size' => filesize($file_path)
        ];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

$sender_id = getParam('sender_id') ?? getParam('from_user_id') ?? getParam('user_id');
$receiver_id = getParam('receiver_id') ?? getParam('to_user_id');
$message = getParam('message');
$duration = getParam('duration');
$chatroom_id = intval(getParam('chatroom_id') ?? getParam('room_id') ?? getParam('chat_id') ?? 0);

// Validate basic parameters
if (empty($sender_id) || empty($receiver_id)) {
    echo json_encode([
        "status" => "error",
        "message" => "Missing required parameters: sender_id and receiver_id"
    ]);
    exit;
}

$sender_id = intval($sender_id);
$receiver_id = intval($receiver_id);

if ($sender_id === $receiver_id) {
    echo json_encode([
        "status" => "error",
        "message" => "Cannot send message to yourself"
    ]);
    exit;
}

// Detect message type based on input
$message_type = null;
$media_url = null;
$file_size = null;
$media_duration = null;
$message_text = null;

// Check for image upload
if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
    $image_result = handleImageUpload();
    if (!$image_result['success']) {
        echo json_encode([
            "status" => "error",
            "message" => "Image upload error: " . $image_result['error']
        ]);
        exit;
    }
    $message_type = 'image';
    $media_url = $image_result['file_path'];
    $file_size = $image_result['file_size'];
}
// Check for voice upload
elseif (isset($_FILES['voice']) && $_FILES['voice']['error'] === UPLOAD_ERR_OK) {
    $voice_result = handleVoiceUpload();
    if (!$voice_result['success']) {
        echo json_encode([
            "status" => "error",
            "message" => "Voice upload error: " . $voice_result['error']
        ]);
        exit;
    }
    $message_type = 'voice';
    $media_url = $voice_result['file_path'];
    $file_size = $voice_result['file_size'];
    $media_duration = !empty($duration) ? intval($duration) : null;
}
// Check for text message
elseif (!empty($message)) {
    $message_text = trim($message);
    if (empty($message_text)) {
        echo json_encode([
            "status" => "error",
            "message" => "Message cannot be empty"
        ]);
        exit;
    }
    $message_type = 'text';
}
// No valid message type detected
else {
    echo json_encode([
        "status" => "error",
        "message" => "Please provide either a text message, image file, or voice file"
    ]);
    exit;
}

try {
    $table_check = true;
    
    $column_check = true;

    // Mutual friends required (Admin/Assistant / system peers exempt)
    if (!friend_can_send_dm($conn, $sender_id, $receiver_id)) {
        echo json_encode([
            "status" => "error",
            "message" => "You must be friends to send messages"
        ]);
        exit;
    }

    // Min level 5 for 1:1 sends (Admin/Assistant exempt)
    $levelGate = chat_can_send_dm_by_level($conn, (int) $sender_id, (int) $receiver_id);
    if (empty($levelGate['ok'])) {
        echo json_encode([
            "status" => "error",
            "message" => (string) ($levelGate['message'] ?? 'Sending level 5 required')
        ]);
        exit;
    }
    
    $conn->begin_transaction();
    
    if ($chatroom_id <= 0) {
        $chatroom_id = chat_get_or_create_chatroom($conn, $sender_id, $receiver_id);
    }
    if ($chatroom_id <= 0) {
        throw new Exception('Failed to resolve chatroom');
    }

    // Check if receiver has blocked sender
    $block_check = $conn->prepare("SELECT id FROM chat_blocked_users WHERE user_id = ? AND blocked_user_id = ?");
    $block_check->bind_param("ii", $receiver_id, $sender_id);
    $block_check->execute();
    if ($block_check->get_result()->num_rows > 0) {
        $conn->rollback();
        echo json_encode([
            "status" => "error",
            "message" => "You are blocked by this user"
        ]);
        exit;
    }
    $block_check->close();
    
    // Check if sender has blocked receiver
    $sender_block_check = $conn->prepare("SELECT id FROM chat_blocked_users WHERE user_id = ? AND blocked_user_id = ?");
    $sender_block_check->bind_param("ii", $sender_id, $receiver_id);
    $sender_block_check->execute();
    if ($sender_block_check->get_result()->num_rows > 0) {
        $conn->rollback();
        echo json_encode([
            "status" => "error",
            "message" => "You have blocked this user. Unblock them to send messages."
        ]);
        exit;
    }
    $sender_block_check->close();
    
    // Insert message based on type
    if ($message_type === 'text') {
        $insert_message = $conn->prepare("
            INSERT INTO chat_messages (sender_id, receiver_id, chatroom_id, message_type, message) 
            VALUES (?, ?, ?, 'text', ?)
        ");
        $insert_message->bind_param("iiis", $sender_id, $receiver_id, $chatroom_id, $message_text);
    } elseif ($message_type === 'image') {
        $insert_message = $conn->prepare("
            INSERT INTO chat_messages (sender_id, receiver_id, chatroom_id, message_type, media_url, file_size) 
            VALUES (?, ?, ?, 'image', ?, ?)
        ");
        $insert_message->bind_param("iiisi", $sender_id, $receiver_id, $chatroom_id, $media_url, $file_size);
    } elseif ($message_type === 'voice') {
        $insert_message = $conn->prepare("
            INSERT INTO chat_messages (sender_id, receiver_id, chatroom_id, message_type, media_url, media_duration, file_size) 
            VALUES (?, ?, ?, 'voice', ?, ?, ?)
        ");
        $insert_message->bind_param("iiisii", $sender_id, $receiver_id, $chatroom_id, $media_url, $media_duration, $file_size);
    }
    
    if (!$insert_message->execute()) {
        throw new Exception("Failed to insert message: " . $insert_message->error);
    }
    
    $message_id = $insert_message->insert_id;
    $insert_message->close();
    
    $conn->commit();

    $createdAt = date('Y-m-d H:i:s');
    $textForPayload = $message_type === 'text' ? (string) $message_text : chat_preview_text($message_type, (string) $message_text);
    $payload = [
        'id' => $message_id,
        'message_id' => $message_id,
        'chatroom_id' => $chatroom_id,
        'sender_id' => $sender_id,
        'receiver_id' => $receiver_id,
        'message' => $textForPayload,
        'created_at' => chat_iso8601($createdAt),
    ];
    try {
        $deliver = chat_after_message_saved(
            $conn,
            $message_id,
            $chatroom_id,
            $sender_id,
            $receiver_id,
            $textForPayload,
            $message_type,
            $media_url,
            $createdAt,
            true
        );
        if (!empty($deliver['payload']) && is_array($deliver['payload'])) {
            $payload = $deliver['payload'];
        }
    } catch (Throwable $e) {
        error_log('chat_after_message_saved failed: ' . $e->getMessage());
    }

    $response_data = [
        "message_id" => $message_id,
        "id" => $message_id,
        "chatroom_id" => $chatroom_id,
        "sender_id" => $sender_id,
        "receiver_id" => $receiver_id,
        "message_type" => $message_type,
        "message" => $payload['message'] ?? $textForPayload,
        "created_at" => $payload['created_at'] ?? chat_iso8601($createdAt),
        "delivery_status" => $payload['delivery_status'] ?? 'sent',
        "is_delivered" => (int) ($payload['is_delivered'] ?? 0),
        "is_read" => (int) ($payload['is_read'] ?? 0),
        "delivered_at" => $payload['delivered_at'] ?? null,
        "read_at" => $payload['read_at'] ?? null,
    ];
    
    if ($message_type === 'image' || $message_type === 'voice') {
        $response_data['media_url'] = $payload['media_url'] ?? chat_public_media_url((string) $media_url);
        $response_data['file_size'] = $file_size;
        if ($message_type === 'voice') {
            $response_data['media_duration'] = $media_duration;
        }
    }
    
    $success_messages = [
        'text' => 'Message sent successfully',
        'image' => 'Image sent successfully',
        'voice' => 'Voice message sent successfully'
    ];
    
    echo json_encode([
        "status" => "success",
        "message" => $success_messages[$message_type],
        "event" => "message:sent",
        "data" => $response_data
    ], JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    $conn->rollback();
    
    // Clean up uploaded files if transaction failed
    if ($message_type === 'image' && !empty($media_url) && file_exists($media_url)) {
        @unlink($media_url);
    } elseif ($message_type === 'voice' && !empty($media_url) && file_exists($media_url)) {
        @unlink($media_url);
    }
    
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}

$conn->close();
?>
