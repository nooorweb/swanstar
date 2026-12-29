<?php
/**
 * Upload room chat image (multipart).
 * POST /Upload_Room_Chat_Image_API.php
 *
 * Fields: user_id, room_id, message_type=image, image (file), message|caption (optional)
 */

include __DIR__ . '/config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/room_chat_image_helper.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'POST required']);
    exit;
}

$userId = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;
$roomId = isset($_POST['room_id']) ? (int) $_POST['room_id'] : 0;
$messageType = strtolower(trim((string) ($_POST['message_type'] ?? 'image')));
$caption = trim((string) ($_POST['message'] ?? $_POST['caption'] ?? ''));

if (function_exists('unique_id_resolve_user_id') && $userId > 0) {
    $resolved = unique_id_resolve_user_id($conn, $userId);
    if ($resolved > 0) {
        $userId = $resolved;
    }
}

if ($userId <= 0 || $roomId <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'user_id and room_id are required']);
    exit;
}

if ($messageType !== '' && $messageType !== 'image') {
    echo json_encode(['status' => 'error', 'message' => 'message_type must be image']);
    exit;
}

$levelCheck = room_chat_can_send_image($conn, $userId);
if (!$levelCheck['ok']) {
    echo json_encode(['status' => 'error', 'message' => $levelCheck['message']]);
    exit;
}

$muteCheck = room_chat_mute_blocks($conn, $roomId, $userId);
if (!$muteCheck['ok']) {
    echo json_encode(['status' => 'error', 'message' => $muteCheck['message']]);
    exit;
}

if (!isset($_FILES['image'])) {
    echo json_encode(['status' => 'error', 'message' => 'image file is required']);
    exit;
}

$upload = room_chat_upload_image_file($_FILES['image'], $roomId);
if (!$upload['ok']) {
    echo json_encode(['status' => 'error', 'message' => $upload['message'] ?? 'Upload failed']);
    exit;
}

echo json_encode([
    'status' => 'success',
    'data' => [
        'media_url' => $upload['media_url'],
        'attachment_url' => $upload['media_url'],
        'image_url' => $upload['media_url'],
        'message_type' => 'image',
        'room_id' => $roomId,
        'user_id' => $userId,
        'message' => $caption,
        'caption' => $caption,
        'sending_level' => (int) ($levelCheck['level'] ?? 0),
    ],
]);
