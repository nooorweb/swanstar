<?php
/**
 * Upload room DJ music for URL streaming (not mixed into LiveKit).
 *
 * POST /upload_room_music.php
 * Authorization: Bearer <API_TOKEN>
 * Content-Type: multipart/form-data
 *
 * Fields:
 *   action   = upload_room_music
 *   room_id  = int
 *   user_id  = int
 *   audio    = file  (field name MUST be "audio")
 */

define('SKIP_SESSION', true);
include __DIR__ . '/config.php';
require_once __DIR__ . '/api_auth_helper.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/room_music_session_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'POST required']);
    exit;
}

global $API_TOKEN;
api_require_token((string) ($API_TOKEN ?? ''));

$action = trim((string) ($_POST['action'] ?? 'upload_room_music'));
if ($action !== '' && $action !== 'upload_room_music') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
    exit;
}

$roomId = (int) ($_POST['room_id'] ?? 0);
$userId = (int) ($_POST['user_id'] ?? 0);

if (function_exists('unique_id_resolve_user_id') && $userId > 0) {
    $resolved = unique_id_resolve_user_id($conn, $userId);
    if ($resolved > 0) {
        $userId = $resolved;
    }
}

if ($roomId <= 0 || $userId <= 0) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'room_id and user_id are required']);
    exit;
}

if (!room_music_session_user_in_room($conn, $roomId, $userId)) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Only a user currently in the room can upload music']);
    exit;
}

$fileField = null;
foreach (['audio', 'file', 'music'] as $candidate) {
    if (isset($_FILES[$candidate]) && is_array($_FILES[$candidate])) {
        $fileField = $candidate;
        break;
    }
}
if ($fileField === null) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'audio file is required (field name must be "audio")']);
    exit;
}

$upload = room_music_session_store_upload($_FILES[$fileField], $roomId);
if (empty($upload['ok'])) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => $upload['message'] ?? 'Upload failed']);
    exit;
}

$audioUrl = (string) ($upload['audio_url'] ?? '');
echo json_encode([
    'status' => 'success',
    'audio_url' => $audioUrl,
    'url' => $audioUrl,
    'media_url' => $audioUrl,
    'room_id' => $roomId,
    'user_id' => $userId,
]);
