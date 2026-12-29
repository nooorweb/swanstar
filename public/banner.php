<?php
define('SKIP_SESSION', true);
header('Content-Type: application/json; charset=utf-8');
include_once __DIR__ . '/config.php';
require_once __DIR__ . '/banner_redirect_helper.php';
require_once __DIR__ . '/api_cache_helper.php';

banner_api_require_token();
// ✅ Input fields
$country = $_POST['country'] ?? '';
$image_path = $_POST['image_path'] ?? '';
// Save redirect_url exactly as the admin typed it — normalization happens only on mobile API output.
$redirect_url_raw = trim((string) ($_POST['redirect_url'] ?? ''));
$redirect_url = ($redirect_url_raw === '#') ? '' : $redirect_url_raw;
$audio_path = trim((string) ($_POST['audio_path'] ?? ''));

if (!empty($_FILES['audio']['name'])) {
    if ($_FILES['audio']['error'] === UPLOAD_ERR_OK) {
        $allowedExts = ['mp3', 'wav', 'ogg', 'm4a', 'aac', 'mpeg'];
        $ext = strtolower(pathinfo($_FILES['audio']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, $allowedExts, true)) {
            $uploadDir = banner_upload_filesystem_dir();
            $safeAudioName = 'audio_' . time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($_FILES['audio']['name']));
            $targetAudioPath = $uploadDir . $safeAudioName;
            if (@move_uploaded_file($_FILES['audio']['tmp_name'], $targetAudioPath)) {
                $audio_path = rtrim(banner_app_base_url(), '/') . '/admin/src/assets/banners/' . $safeAudioName;
            }
        }
    }
}

if (!$country || !$image_path) {
    echo json_encode(["status" => "error", "message" => "Missing required fields"]);
    exit;
}

if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
    if ($_FILES['image']['error'] === UPLOAD_ERR_INI_SIZE) {
        echo json_encode(['status' => 'error', 'message' => 'Image exceeds maximum allowed upload size (10MB).']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Image upload failed with error code: ' . $_FILES['image']['error']]);
    }
    exit;
}

if (!empty($_FILES['image']['size']) && (int) $_FILES['image']['size'] > 10 * 1024 * 1024) {
    echo json_encode(['status' => 'error', 'message' => 'Image must be 10MB or smaller.']);
    exit;
}

banner_ensure_schema($conn);

$countryEsc = $conn->real_escape_string($country);
$imageEsc = $conn->real_escape_string($image_path);
$redirectEsc = $conn->real_escape_string($redirect_url);
$audioSql = ($audio_path !== '') ? ("'" . $conn->real_escape_string($audio_path) . "'") : "NULL";

// ✅ No record found → insert new
$insert = "INSERT INTO banners (country, image_path, audio_path, redirect_url)
           VALUES ('$countryEsc', '$imageEsc', $audioSql, '$redirectEsc')";
if ($conn->query($insert)) {
    $id = $conn->insert_id;
    banner_api_clear_cache();
    $newBanner = [
        "id" => $id,
        "country" => $country,
        "image_path" => $image_path,
        "audio_path" => $audio_path,
        "redirect_url" => $redirect_url
    ];
    echo json_encode(["status" => "success", "message" => "New banner added successfully", "banner" => $newBanner]);
} else {
    echo json_encode(["status" => "error", "message" => "Insert failed"]);
}

























