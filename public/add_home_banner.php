<?php
define('SKIP_SESSION', true);
header('Content-Type: application/json; charset=utf-8');
include 'config.php';
require_once __DIR__ . '/banner_redirect_helper.php';
require_once __DIR__ . '/api_cache_helper.php';
require_once __DIR__ . '/country_visibility_helper.php';

banner_api_require_token();

$country = country_visibility_normalize($_POST['country'] ?? $_POST['location'] ?? '') ?? 'Global';
$redirect_url = normalize_banner_redirect_url($_POST['redirect_url'] ?? '');

if ($country === '' || empty($_FILES['image']['name'])) {
    echo json_encode(['status' => 'error', 'message' => 'Country and banner image are required']);
    exit;
}

$uploadDir = banner_upload_filesystem_dir();
$fileName = time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($_FILES['image']['name']));
$targetFilePath = $uploadDir . $fileName;

if (!move_uploaded_file($_FILES['image']['tmp_name'], $targetFilePath)) {
    echo json_encode(['status' => 'error', 'message' => 'Image upload failed. Check folder permissions.']);
    exit;
}

$image_path = rtrim(banner_app_base_url(), '/') . '/admin/src/assets/banners/' . $fileName;

$audio_path = trim((string) ($_POST['audio_path'] ?? ''));
if (!empty($_FILES['audio']['name']) && $_FILES['audio']['error'] === UPLOAD_ERR_OK) {
    $allowedAudioExt = ['mp3', 'wav', 'ogg', 'm4a', 'aac', 'mpeg'];
    $ext = strtolower(pathinfo($_FILES['audio']['name'], PATHINFO_EXTENSION));
    if (in_array($ext, $allowedAudioExt, true)) {
        $safeAudioName = 'audio_' . time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($_FILES['audio']['name']));
        $targetAudioPath = $uploadDir . $safeAudioName;
        if (@move_uploaded_file($_FILES['audio']['tmp_name'], $targetAudioPath)) {
            $audio_path = rtrim(banner_app_base_url(), '/') . '/admin/src/assets/banners/' . $safeAudioName;
        }
    }
}

banner_ensure_schema($conn);

$countryEsc = $conn->real_escape_string($country);
$imageEsc = $conn->real_escape_string($image_path);
$redirectEsc = $conn->real_escape_string($redirect_url);
$audioSql = ($audio_path !== '') ? ("'" . $conn->real_escape_string($audio_path) . "'") : "NULL";

$insert = "INSERT INTO banners (country, image_path, audio_path, redirect_url)
           VALUES ('$countryEsc', '$imageEsc', $audioSql, '$redirectEsc')";

if ($conn->query($insert)) {
    $id = $conn->insert_id;
    banner_api_clear_cache();
    echo json_encode([
        'status' => 'success',
        'message' => 'Banner added successfully',
        'banner' => [
            'id' => $id,
            'country' => $country,
            'location' => $country,
            'visibility' => country_visibility_is_global($country) ? 'global' : 'country',
            'image_path' => $image_path,
            'audio_path' => $audio_path,
            'redirect_url' => $redirect_url,
        ],
    ]);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Database insert failed']);
}
