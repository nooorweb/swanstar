<?php
define('SKIP_SESSION', true);
header('Content-Type: application/json; charset=utf-8');
include 'config.php';
require_once __DIR__ . '/banner_redirect_helper.php';
require_once __DIR__ . '/home_banner_helpers.php';
require_once __DIR__ . '/api_cache_helper.php';
require_once __DIR__ . '/agency_country_helper.php';

banner_api_require_token();
home_banner_ensure_schema($conn);

if (empty($_FILES['image']['name'])) {
    echo json_encode(['status' => 'error', 'message' => 'Slider image is required']);
    exit;
}

if ($_FILES['image']['error'] !== UPLOAD_ERR_OK) {
    if ($_FILES['image']['error'] === UPLOAD_ERR_INI_SIZE) {
        echo json_encode(['status' => 'error', 'message' => 'Image exceeds maximum allowed upload size (10MB).']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Upload failed with error code: ' . $_FILES['image']['error']]);
    }
    exit;
}

if (!empty($_FILES['image']['size']) && (int) $_FILES['image']['size'] > 10 * 1024 * 1024) {
    echo json_encode(['status' => 'error', 'message' => 'Image must be 10MB or smaller.']);
    exit;
}

$country = country_visibility_normalize($_POST['country'] ?? $_POST['location'] ?? '') ?? 'Global';
// Save redirect_url exactly as the admin typed it — normalization happens only on mobile API output.
$redirect_url_raw = trim((string) ($_POST['redirect_url'] ?? ''));
$redirect_url = ($redirect_url_raw === '#') ? '' : $redirect_url_raw;

$uploadDir = banner_upload_filesystem_dir();
$fileName = time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($_FILES['image']['name']));
$targetFilePath = $uploadDir . $fileName;

if (!move_uploaded_file($_FILES['image']['tmp_name'], $targetFilePath)) {
    echo json_encode(['status' => 'error', 'message' => 'Image upload failed. Check folder permissions.']);
    exit;
}

$image_path = rtrim(banner_app_base_url(), '/') . '/admin/src/assets/banners/' . $fileName;
$imageEsc = $conn->real_escape_string($image_path);
$countryEsc = $conn->real_escape_string($country);
$redirectEsc = $conn->real_escape_string($redirect_url);

$insert = "INSERT INTO home_banners (country, image_path, redirect_url)
           VALUES ('$countryEsc', '$imageEsc', '$redirectEsc')";

if ($conn->query($insert)) {
    $id = $conn->insert_id;
    home_banner_clear_cache();
    echo json_encode([
        'status' => 'success',
        'message' => 'Slider image uploaded',
        'banner' => [
            'id' => $id,
            'country' => $country,
            'location' => $country,
            'visibility' => country_visibility_is_global($country) ? 'global' : 'country',
            'image_url' => $image_path,
            'image_path' => $image_path,
            'redirect_url' => $redirect_url,
            'link' => $redirect_url,
        ],
    ]);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Database insert failed']);
}
