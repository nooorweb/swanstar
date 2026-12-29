<?php
$configPath = __DIR__ . '/config.php';
if (is_file($configPath)) {
    require_once $configPath;
} elseif (is_file(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
} elseif (is_file(__DIR__ . '/config.example.php')) {
    require_once __DIR__ . '/config.example.php';
}
require_once __DIR__ . '/account_status_mail.php';
require_once __DIR__ . '/user_tag_helper.php';
if (is_file(__DIR__ . '/mobile_api_compat_helper.php')) {
    require_once __DIR__ . '/mobile_api_compat_helper.php';
}

header('Content-Type: application/json; charset=utf-8');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

$contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');
$input = [];
if (stripos($contentType, 'multipart/') === false) {
    $raw = file_get_contents('php://input');
    $decoded = json_decode($raw ?: '', true);
    if (is_array($decoded)) {
        $input = $decoded;
    }
}

$user_id = user_tag_resolve_user_id($conn, $input['user_id'] ?? $_POST['user_id'] ?? 0);
$tags = $input['tags'] ?? $_POST['tags'] ?? [];
$oneName = trim((string) ($input['tag_name'] ?? $_POST['tag_name'] ?? ''));
if ($oneName !== '') {
    if (!is_array($tags)) {
        $tags = [];
    }
    $tags[] = $oneName;
}
if (is_string($tags)) {
    $decoded = json_decode($tags, true);
    if (is_array($decoded)) {
        $tags = $decoded;
    } elseif (strpos($tags, ',') !== false) {
        $tags = array_values(array_filter(array_map('trim', explode(',', $tags))));
    } else {
        $tags = [trim($tags)];
    }
}

if ($user_id <= 0 || empty($tags) || !is_array($tags)) {
    echo json_encode(["status" => "error", "message" => "User ID and Tags are required"]);
    exit;
}

try {
    user_tag_ensure_schema($conn);
    $hasImageCol = true;

    $check_user = $conn->prepare("SELECT id, unique_user_id, email FROM users WHERE id = ? LIMIT 1");
    $check_user->bind_param("i", $user_id);
    $check_user->execute();
    $user_row = $check_user->get_result()->fetch_assoc();
    if (!$user_row) {
        throw new Exception("User not found");
    }

    $imageFiles = user_tag_files_by_name();
    $sharedFile = $imageFiles['__all__'] ?? null;
    if (!$sharedFile && isset($_FILES['tag_image_all']) && is_array($_FILES['tag_image_all'])) {
        $sharedFile = $_FILES['tag_image_all'];
    }

    $tagImagePaths = $input['tag_images'] ?? $_POST['tag_images'] ?? [];
    if (is_string($tagImagePaths)) {
        $decImg = json_decode($tagImagePaths, true);
        if (is_array($decImg)) {
            $tagImagePaths = $decImg;
        }
    }

    $inserted_count = 0;
    $updated_count = 0;
    $added_tags = [];
    $failed = [];

    $check_dup = $conn->prepare("SELECT id, tag_image FROM user_tags WHERE user_id = ? AND tag_name = ? LIMIT 1");
    $insertWithImage = $conn->prepare("INSERT INTO user_tags (user_id, tag_name, tag_image) VALUES (?, ?, ?)");
    $insertPlain = $conn->prepare("INSERT INTO user_tags (user_id, tag_name) VALUES (?, ?)");
    $updateImage = $conn->prepare("UPDATE user_tags SET tag_image = ? WHERE user_id = ? AND tag_name = ?");

    foreach ($tags as $tag_name) {
        $tag_name = trim((string) $tag_name);
        if ($tag_name === '') {
            continue;
        }

        $file = $imageFiles[$tag_name] ?? $sharedFile;
        $imagePath = $file ? user_tag_save_upload($tag_name, $file) : '';
        if ($imagePath === '' && !empty($tagImagePaths[$tag_name])) {
            $imagePath = trim((string) $tagImagePaths[$tag_name]);
        }
        if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE && $imagePath === '') {
            $failed[] = $tag_name . ': image upload failed';
        }

        // Auto-resolve image from catalog if no file was uploaded
        if ($imagePath === '') {
            $imagePath = user_tag_get_default_image($conn, $tag_name);
        } else {
            // New custom image uploaded: persist to catalog for future uses
            user_tag_upsert_catalog_tag($conn, $tag_name, $imagePath);
        }

        $check_dup->bind_param("is", $user_id, $tag_name);
        $check_dup->execute();
        $existing = $check_dup->get_result()->fetch_assoc();

        if ($existing) {
            $existingImg = trim((string) ($existing['tag_image'] ?? ''));
            // Update if a new image was uploaded OR if the existing assignment has no image but catalog has one
            if ($imagePath !== '' && ($file || $existingImg === '')) {
                if ($updateImage) {
                    $updateImage->bind_param("sis", $imagePath, $user_id, $tag_name);
                    if ($updateImage->execute()) {
                        $updated_count++;
                        $added_tags[] = $tag_name;
                    } else {
                        $failed[] = $tag_name . ': could not update image';
                    }
                }
            } else {
                $added_tags[] = $tag_name;
            }
            continue;
        }

        $ok = false;
        if ($insertWithImage && $imagePath !== '') {
            $insertWithImage->bind_param("iss", $user_id, $tag_name, $imagePath);
            $ok = $insertWithImage->execute();
        }
        if (!$ok && $insertPlain) {
            $insertPlain->bind_param("is", $user_id, $tag_name);
            $ok = $insertPlain->execute();
        }
        if ($ok) {
            $inserted_count++;
            $added_tags[] = $tag_name;
        } else {
            $err = $conn->error;
            $failed[] = $tag_name . ($err ? ': ' . $err : ': save failed');
        }
    }

    $mail_result = ['ok' => false, 'message' => 'not_attempted'];
    if ($inserted_count > 0) {
        try {
            $publicId = (string) ($user_row['unique_user_id'] ?: $user_row['id']);
            $mail_result = sukoon_send_tag_added_email(
                (string) ($user_row['email'] ?? ''),
                $publicId,
                $added_tags
            );
        } catch (Throwable $mail_error) {
            $mail_result = ['ok' => false, 'message' => $mail_error->getMessage()];
        }
    }

    $okTotal = $inserted_count + $updated_count;
    if ($okTotal === 0 && $failed) {
        echo json_encode([
            'status' => 'error',
            'message' => implode('; ', $failed),
            'failed' => $failed,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $message = $inserted_count . ' tag(s) added';
    if ($updated_count) {
        $message .= ', ' . $updated_count . ' image(s) updated';
    }
    if ($failed) {
        $message .= '. ' . implode('; ', $failed);
    }

    echo json_encode([
        "status" => "success",
        "message" => $message,
        "email_sent" => !empty($mail_result['ok']),
        "added_tags" => $added_tags,
        "failed" => $failed,
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => "Database error: " . $e->getMessage()]);
}
