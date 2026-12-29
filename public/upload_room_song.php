<?php
// Endpoint: upload_room_song.php
// Allows room admin to upload an MP4 song for playback in a room

header('Content-Type: application/json');

$targetDir = __DIR__ . '/../swanstarvoice.online/uploads/room_songs/';
if (!file_exists($targetDir)) {
    mkdir($targetDir, 0777, true);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

if (!isset($_POST['room_id']) || !isset($_POST['admin_id'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing room_id or admin_id']);
    exit;
}

$roomId = intval($_POST['room_id']);
$adminId = intval($_POST['admin_id']);

// TODO: Check if adminId is admin of roomId (reuse isRoomAdmin logic)
include 'websocket_config.php';
$stmt = $conn->prepare("SELECT is_admin FROM room_participants WHERE user_id = ? AND room_id = ? LIMIT 1");
$stmt->bind_param("ii", $adminId, $roomId);
$stmt->execute();
$result = $stmt->get_result();
if (!($row = $result->fetch_assoc()) || empty($row['is_admin'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Only room admin can upload songs']);
    exit;
}

if (!isset($_FILES['song']) || $_FILES['song']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['error' => 'No file uploaded or upload error']);
    exit;
}

$file = $_FILES['song'];
$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
if ($ext !== 'mp4') {
    http_response_code(400);
    echo json_encode(['error' => 'Only MP4 files allowed']);
    exit;
}

$filename = 'room_' . $roomId . '_admin_' . $adminId . '_' . time() . '.mp4';
$targetFile = $targetDir . $filename;
if (!move_uploaded_file($file['tmp_name'], $targetFile)) {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to save file']);
    exit;
}

// Generate public URL
$publicUrl = '/swanstarvoice.online/uploads/room_songs/' . $filename;

echo json_encode(['success' => true, 'url' => $publicUrl]);
