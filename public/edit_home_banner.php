<?php
header('Content-Type: application/json; charset=utf-8');
include_once __DIR__ . '/config.php';
require_once __DIR__ . '/banner_redirect_helper.php';
require_once __DIR__ . '/api_cache_helper.php';

banner_api_require_token();

$id = $_POST['id'] ?? '';
$country = trim((string) ($_POST['country'] ?? ''));
// Save redirect_url exactly as the admin typed it — do NOT normalize here.
// normalize_banner_redirect_url() is for mobile-app output only (get_user_banners.php etc.)
// Normalizing on save causes valid URLs to be silently wiped or rewritten.
$redirect_url = trim((string) ($_POST['redirect_url'] ?? ''));
if ($redirect_url === '#') {
    $redirect_url = '';
}

if (!$id || $country === '') {
    echo json_encode(['status' => 'error', 'message' => 'Missing required fields']);
    exit;
}

$id = (int) $id;
$check = $conn->query("SELECT * FROM banners WHERE id = '$id'");
if (!$check || $check->num_rows === 0) {
    echo json_encode(['status' => 'error', 'message' => 'Banner not found']);
    exit;
}

$row = $check->fetch_assoc();
$image_path = $row['image_path'];
$audio_path = $row['audio_path'] ?? '';
$remove_audio = !empty($_POST['remove_audio']);

if (!empty($_FILES['image']['name'])) {
    if ($_FILES['image']['error'] !== UPLOAD_ERR_OK) {
        if ($_FILES['image']['error'] === UPLOAD_ERR_INI_SIZE) {
            echo json_encode(['status' => 'error', 'message' => 'Image exceeds maximum allowed upload size (10MB).']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Image upload failed with error code: ' . $_FILES['image']['error']]);
        }
        exit;
    }

    if ((int) ($_FILES['image']['size'] ?? 0) > 10 * 1024 * 1024) {
        echo json_encode(['status' => 'error', 'message' => 'Image must be 10MB or smaller.']);
        exit;
    }

    $uploadDir = banner_upload_filesystem_dir();
    $fileName = time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($_FILES['image']['name']));
    $targetFilePath = $uploadDir . $fileName;

    if (!move_uploaded_file($_FILES['image']['tmp_name'], $targetFilePath)) {
        echo json_encode(['status' => 'error', 'message' => 'Image upload failed']);
        exit;
    }

    $image_path = rtrim(banner_app_base_url(), '/') . '/admin/src/assets/banners/' . $fileName;
}

if ($remove_audio) {
    $audio_path = '';
} elseif (!empty($_FILES['audio']['name'])) {
    if ($_FILES['audio']['error'] !== UPLOAD_ERR_OK) {
        if ($_FILES['audio']['error'] === UPLOAD_ERR_INI_SIZE) {
            echo json_encode(['status' => 'error', 'message' => 'Audio exceeds maximum allowed upload size.']);
            exit;
        }
    } elseif ((int) ($_FILES['audio']['size'] ?? 0) > 25 * 1024 * 1024) {
        echo json_encode(['status' => 'error', 'message' => 'Audio file must be 25MB or smaller.']);
        exit;
    } else {
        $allowedAudioExt = ['mp3', 'wav', 'ogg', 'm4a', 'aac', 'mpeg'];
        $ext = strtolower(pathinfo($_FILES['audio']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedAudioExt, true)) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid audio format. Allowed: MP3, WAV, OGG, M4A, AAC.']);
            exit;
        }
        $uploadDir = banner_upload_filesystem_dir();
        $safeAudioName = 'audio_' . time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($_FILES['audio']['name']));
        $targetAudioPath = $uploadDir . $safeAudioName;
        if (!move_uploaded_file($_FILES['audio']['tmp_name'], $targetAudioPath)) {
            echo json_encode(['status' => 'error', 'message' => 'Audio upload failed. Check folder permissions.']);
            exit;
        }
        $audio_path = rtrim(banner_app_base_url(), '/') . '/admin/src/assets/banners/' . $safeAudioName;
    }
} elseif (isset($_POST['audio_path'])) {
    $audio_path = trim((string) $_POST['audio_path']);
}

banner_ensure_schema($conn);

$countryEsc = $conn->real_escape_string($country);
$imageEsc = $conn->real_escape_string($image_path);
$redirectEsc = $conn->real_escape_string($redirect_url);
$audioSql = ($audio_path !== '') ? ("'" . $conn->real_escape_string($audio_path) . "'") : "NULL";

$update = $conn->query("
    UPDATE banners
    SET country = '$countryEsc',
        image_path = '$imageEsc',
        audio_path = $audioSql,
        redirect_url = '$redirectEsc'
    WHERE id = '$id'
");

if ($update) {
    banner_api_clear_cache();
    echo json_encode([
        'status' => 'success',
        'message' => 'Banner updated successfully',
        'banner' => [
            'id' => $id,
            'country' => $country,
            'image_path' => $image_path,
            'audio_path' => $audio_path,
            'redirect_url' => $redirect_url,
        ],
    ]);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Failed to update banner']);
}
