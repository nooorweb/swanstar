<?php
include __DIR__ . '/config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/room_moderation_helpers.php';
require_once __DIR__ . '/room_chat_image_helper.php';
require_once __DIR__ . '/mastermind_helpers.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

/**
 * SEND MESSAGE API
 * Text JSON, image JSON (media_url), or multipart image upload.
 */

$contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');
$isMultipart = stripos($contentType, 'multipart/form-data') !== false;
$input = [];

if ($isMultipart) {
    $input = $_POST;
} else {
    $raw = file_get_contents('php://input');
    $decoded = json_decode((string) $raw, true);
    $input = is_array($decoded) ? $decoded : $_POST;
}

$user_id = isset($input['user_id']) ? (int) $input['user_id'] : 0;
$room_id = isset($input['room_id']) ? (int) $input['room_id'] : 0;
$message = trim((string) ($input['message'] ?? $input['caption'] ?? ''));
$message_type = strtolower(trim((string) ($input['message_type'] ?? 'text')));
if ($message_type === '' || $message_type === 'send_message') {
    $message_type = 'text';
}
$media_url = trim((string) (
    $input['media_url']
    ?? $input['attachment_url']
    ?? $input['image_url']
    ?? ''
));
$clientIsMastermind = !empty($input['is_mastermind']) ? 1 : 0;

if (function_exists('unique_id_resolve_user_id') && $user_id > 0) {
    $resolved = unique_id_resolve_user_id($conn, $user_id);
    if ($resolved > 0) {
        $user_id = $resolved;
    }
}

// Multipart image upload path (fallback to dedicated upload API)
if ($isMultipart && isset($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    $message_type = 'image';
}

if ($user_id <= 0 || $room_id <= 0) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Missing required fields: user_id, room_id',
    ]);
    exit;
}

if ($message_type !== 'image' && $message === '') {
    echo json_encode([
        'status' => 'error',
        'message' => 'Missing required fields: user_id, room_id, message',
    ]);
    exit;
}

if (strlen($message) > 1000) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Message too long. Maximum 1000 characters allowed.',
    ]);
    exit;
}

try {
    $check_stmt = $conn->prepare("
        SELECT rp.id
        FROM room_participants rp
        LEFT JOIN user_bans ub ON (
            ub.user_id = rp.user_id AND
            ub.room_id = rp.room_id AND
            ub.banned_until > NOW()
        )
        WHERE rp.user_id = ? AND rp.room_id = ? AND ub.id IS NULL
    ");
    $check_stmt->bind_param('ii', $user_id, $room_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();

    if ($check_result->num_rows === 0) {
        // Soft-allow if participant row missing but room exists (WS clients often skip join HTTP)
        $roomExists = $conn->prepare('SELECT id FROM rooms WHERE id = ? LIMIT 1');
        $roomExists->bind_param('i', $room_id);
        $roomExists->execute();
        $roomOk = $roomExists->get_result()->num_rows > 0;
        $roomExists->close();
        if (!$roomOk) {
            echo json_encode([
                'status' => 'error',
                'message' => 'You are not in this room or you are banned',
            ]);
            exit;
        }
    }
    $check_stmt->close();

    $muteCheck = room_chat_mute_blocks($conn, $room_id, $user_id);
    if (!$muteCheck['ok']) {
        echo json_encode(['status' => 'error', 'message' => $muteCheck['message']]);
        exit;
    }

    if ($message_type !== 'image' && function_exists('isRoomChatClearControlMessage') && isRoomChatClearControlMessage($message)) {
        if (!isRoomCreatorOrAdmin($conn, $room_id, $user_id)) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Only room owner or room admin can clear chat',
            ]);
            exit;
        }
        clearRoomChat($conn, $room_id, $user_id);
        exit;
    }

    if ($message_type === 'image') {
        $levelCheck = room_chat_can_send_image($conn, $user_id);
        if (!$levelCheck['ok']) {
            echo json_encode(['status' => 'error', 'message' => $levelCheck['message']]);
            exit;
        }

        if ($isMultipart && isset($_FILES['image'])) {
            $upload = room_chat_upload_image_file($_FILES['image'], $room_id);
            if (!$upload['ok']) {
                echo json_encode(['status' => 'error', 'message' => $upload['message'] ?? 'Upload failed']);
                exit;
            }
            $media_url = $upload['media_url'];
        } else {
            $media_url = room_chat_normalize_media_url($media_url);
            if ($media_url === '') {
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Valid public https media_url is required for image messages',
                ]);
                exit;
            }
        }
    } else {
        $media_url = null;
        $message_type = 'text';
    }

    $messageId = room_chat_insert_message(
        $conn,
        $room_id,
        $user_id,
        $message,
        $message_type,
        $media_url
    );

    if (!$messageId) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Failed to send message',
        ]);
        exit;
    }

    $userPublic = room_chat_fetch_user_public($conn, $user_id);
    $payload = room_chat_format_message_row([
        'id' => $messageId,
        'message_id' => $messageId,
        'room_id' => $room_id,
        'user_id' => $userPublic['user_id'] ?? $user_id,
        'username' => $userPublic['username'],
        'user_name' => $userPublic['user_name'],
        'profile_url' => $userPublic['profile_url'],
        'message' => $message,
        'message_type' => $message_type,
        'media_url' => $media_url,
        'is_mastermind' => $userPublic['is_mastermind'] ?? $clientIsMastermind,
        'created_at' => date('Y-m-d H:i:s'),
    ], $conn);

    room_chat_broadcast_to_room($room_id, $payload);

    echo json_encode([
        'status' => 'success',
        'message' => 'Message sent successfully',
        'data' => $payload,
    ]);
} catch (Exception $e) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Database error: ' . $e->getMessage(),
    ]);
}
