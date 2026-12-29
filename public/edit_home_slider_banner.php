<?php
header('Content-Type: application/json; charset=utf-8');
include 'config.php';
require_once __DIR__ . '/banner_redirect_helper.php';
require_once __DIR__ . '/home_banner_helpers.php';
require_once __DIR__ . '/api_cache_helper.php';
require_once __DIR__ . '/country_visibility_helper.php';

banner_api_require_token();
home_banner_ensure_schema($conn);

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Valid banner ID is required']);
    exit;
}

$check = $conn->query("SELECT * FROM home_banners WHERE id = '$id'");
if (!$check || $check->num_rows === 0) {
    echo json_encode(['status' => 'error', 'message' => 'Slider banner not found']);
    exit;
}

$row = $check->fetch_assoc();
$image_path = $row['image_path'] ?? '';
$country = isset($_POST['country']) ? (country_visibility_normalize($_POST['country']) ?? 'Global') : ($row['country'] ?? 'Global');
// Save redirect_url exactly as the admin typed it — do NOT normalize here.
// normalize_banner_redirect_url() is for mobile-app output only.
// Normalizing on save silently wipes or rewrites valid URLs.
$redirect_url = trim((string) ($_POST['redirect_url'] ?? ''));
if ($redirect_url === '#') {
    $redirect_url = '';
}

// Optional image upload
if (!empty($_FILES['image']['name'])) {
    if ($_FILES['image']['error'] !== UPLOAD_ERR_OK) {
        if ($_FILES['image']['error'] === UPLOAD_ERR_INI_SIZE) {
            echo json_encode(['status' => 'error', 'message' => 'Image exceeds the maximum allowed upload size (10MB).']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Upload failed with error code: ' . $_FILES['image']['error']]);
        }
        exit;
    }

    if ((int) ($_FILES['image']['size'] ?? 0) > 10 * 1024 * 1024) {
        echo json_encode(['status' => 'error', 'message' => 'Image must be 10 MB or smaller.']);
        exit;
    }

    $uploadDir = banner_upload_filesystem_dir();
    $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($_FILES['image']['name']));
    $fileName = time() . '_' . $safeName;
    $targetFilePath = $uploadDir . $fileName;

    if (!move_uploaded_file($_FILES['image']['tmp_name'], $targetFilePath)) {
        echo json_encode(['status' => 'error', 'message' => 'Image upload failed. Check folder permissions.']);
        exit;
    }

    $image_path = rtrim(banner_app_base_url(), '/') . '/admin/src/assets/banners/' . $fileName;
}

$countryEsc = $conn->real_escape_string($country);
$imageEsc = $conn->real_escape_string($image_path);
$redirectEsc = $conn->real_escape_string($redirect_url);

$update = $conn->query("
    UPDATE home_banners
    SET country = '$countryEsc',
        image_path = '$imageEsc',
        redirect_url = '$redirectEsc'
    WHERE id = '$id'
");

if ($update) {
    home_banner_clear_cache();
    echo json_encode([
        'status' => 'success',
        'message' => 'Slider banner updated successfully',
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
    echo json_encode(['status' => 'error', 'message' => 'Failed to update slider banner in database']);
}
