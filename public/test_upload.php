<?php
header('Content-Type: application/json');

// Test directory creation
$upload_dir = 'uploads/room_themes/';
$absolute_path = __DIR__ . '/' . $upload_dir;

echo json_encode([
    'current_dir' => __DIR__,
    'upload_dir' => $upload_dir,
    'absolute_path' => $absolute_path,
    'directory_exists' => file_exists($absolute_path),
    'is_writable' => is_writable(dirname($absolute_path)),
    'php_upload_max_size' => ini_get('upload_max_filesize'),
    'php_post_max_size' => ini_get('post_max_size')
]);







