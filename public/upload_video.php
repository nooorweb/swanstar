<?php
/**
 * Video upload API for Sukoon mobile app (moments / posts).
 * Accepts multipart field: video, image, media, or file.
 */
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

require_once __DIR__ . '/shaheen_public_url.php';

$targetDir = __DIR__ . '/uploads/posts/';
if (!is_dir($targetDir)) {
    mkdir($targetDir, 0755, true);
}

$fileKey = null;
foreach (['video', 'image', 'media', 'file'] as $key) {
    if (!empty($_FILES[$key]['name']) && ($_FILES[$key]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        $fileKey = $key;
        break;
    }
}

if ($fileKey === null) {
    echo json_encode(['status' => 'error', 'message' => 'No video provided']);
    exit;
}

$ext = strtolower(pathinfo($_FILES[$fileKey]['name'], PATHINFO_EXTENSION));
$allowed = ['mp4', 'mov', 'avi', 'mkv', 'webm', 'm4v', '3gp'];
if (!in_array($ext, $allowed, true)) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid video format']);
    exit;
}

$fileName = 'video_' . time() . '_' . uniqid() . '.' . $ext;
$targetFilePath = $targetDir . $fileName;

if (!move_uploaded_file($_FILES[$fileKey]['tmp_name'], $targetFilePath)) {
    echo json_encode(['status' => 'error', 'message' => 'Video upload failed']);
    exit;
}

$relative = 'uploads/posts/' . $fileName;
$videoURL = shaheen_public_url($relative);

echo json_encode([
    'status' => 'success',
    'message' => 'Video uploaded successfully',
    'video_path' => $videoURL,
    'media_url' => $videoURL,
    'media_type' => 'video',
]);
