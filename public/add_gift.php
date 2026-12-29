<?php
/**
 * ADD GIFT API
 * Supports image + video (mp4/mov/avi/webm) + SVGA/SVG uploads
 * Endpoint: add_gift.php
 */

include 'config.php';
require_once __DIR__ . '/gift_category_helpers.php';
require_once __DIR__ . '/api_cache_helper.php';
header('Content-Type: application/json');

$gift_name = trim($_POST['gift_name'] ?? '');
$gift_price = isset($_POST['gift_price']) ? floatval($_POST['gift_price']) : 0;
$coin_type = $_POST['coin_type'] ?? 'gold';
$category = normalize_gift_category($_POST['category'] ?? 'normal');
if ($category === '') {
    $category = 'normal';
}
$description = $_POST['description'] ?? '';
$is_global = (int) filter_var($_POST['is_global'] ?? false, FILTER_VALIDATE_BOOLEAN);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && !empty($_SERVER['CONTENT_LENGTH'])) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Upload failed — file too large for server limits.',
        'details' => [
            'uploaded_size_in_bytes' => (int) $_SERVER['CONTENT_LENGTH'],
            'max_upload_filesize' => ini_get('upload_max_filesize'),
            'max_post_size' => ini_get('post_max_size'),
            'memory_limit' => ini_get('memory_limit'),
        ],
    ]);
    exit;
}

if ($gift_name === '' || $gift_price <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Missing required fields: gift_name, gift_price']);
    exit;
}

if (!in_array($coin_type, ['gold', 'diamond'], true)) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid coin_type. Use: gold or diamond']);
    exit;
}

if (!in_array($category, gift_valid_categories(), true)) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid category']);
    exit;
}

function gift_upload_error_message(int $code): string
{
    $map = [
        UPLOAD_ERR_INI_SIZE => 'File exceeds upload_max_filesize',
        UPLOAD_ERR_FORM_SIZE => 'File exceeds form MAX_FILE_SIZE',
        UPLOAD_ERR_PARTIAL => 'File only partially uploaded',
        UPLOAD_ERR_NO_FILE => 'No file uploaded',
        UPLOAD_ERR_NO_TMP_DIR => 'Missing temp folder',
        UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
        UPLOAD_ERR_EXTENSION => 'Upload blocked by extension',
    ];
    return $map[$code] ?? ('Upload error code ' . $code);
}

function ensure_upload_dir(string $dir): bool
{
    if (is_dir($dir)) {
        return is_writable($dir);
    }
    return @mkdir($dir, 0775, true) && is_dir($dir);
}

/**
 * Save an uploaded file and return relative path.
 */
function save_gift_upload(array $file, string $subdir, array $allowedExt, string $prefix): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE || empty($file['name'])) {
        return ['ok' => true, 'path' => '', 'ext' => ''];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'message' => gift_upload_error_message((int) $file['error'])];
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) {
        return ['ok' => false, 'message' => 'Invalid file type .' . $ext . '. Allowed: ' . implode(', ', $allowedExt)];
    }

    $upload_dir = rtrim($subdir, '/') . '/';
    if (!ensure_upload_dir($upload_dir)) {
        return ['ok' => false, 'message' => 'Upload directory not writable: ' . $upload_dir];
    }

    $filename = $prefix . '_' . time() . '_' . uniqid() . '.' . $ext;
    $target = $upload_dir . $filename;
    if (!move_uploaded_file($file['tmp_name'], $target)) {
        return ['ok' => false, 'message' => 'Failed to save uploaded file'];
    }

    @chmod($target, 0644);
    return ['ok' => true, 'path' => $target, 'ext' => $ext];
}

try {
    $gift_image = '';
    $gift_video = '';
    $gift_svg = '';
    $gift_file = '';
    $file_type = '';

    // Image: normal images OR svga mistakenly placed here
    if (!empty($_FILES['image']['name'])) {
        $imgExt = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
        if (in_array($imgExt, ['svga', 'svg'], true)) {
            $saved = save_gift_upload($_FILES['image'], 'uploads/gifts/svga', ['svga', 'svg'], 'gift_anim');
            if (!$saved['ok']) {
                echo json_encode(['status' => 'error', 'message' => 'Image/SVGA: ' . $saved['message']]);
                exit;
            }
            $gift_svg = $saved['path'];
            $gift_file = $saved['path'];
            $file_type = $saved['ext'];
        } else {
            $saved = save_gift_upload($_FILES['image'], 'uploads/gifts/images', ['jpg', 'jpeg', 'png', 'gif', 'webp'], 'gift_image');
            if (!$saved['ok']) {
                echo json_encode(['status' => 'error', 'message' => 'Image: ' . $saved['message']]);
                exit;
            }
            $gift_image = $saved['path'];
        }
    }

    // Video field: videos OR svga/svg
    if (!empty($_FILES['video_file']['name'])) {
        $vExt = strtolower(pathinfo($_FILES['video_file']['name'], PATHINFO_EXTENSION));
        if (in_array($vExt, ['svga', 'svg'], true)) {
            $saved = save_gift_upload($_FILES['video_file'], 'uploads/gifts/svga', ['svga', 'svg'], 'gift_anim');
            if (!$saved['ok']) {
                echo json_encode(['status' => 'error', 'message' => 'Video/SVGA: ' . $saved['message']]);
                exit;
            }
            $gift_svg = $saved['path'];
            $gift_file = $saved['path'];
            $file_type = $saved['ext'];
        } else {
            $saved = save_gift_upload($_FILES['video_file'], 'uploads/gifts/videos', ['mp4', 'mov', 'avi', 'webm', 'mkv'], 'gift_video');
            if (!$saved['ok']) {
                echo json_encode(['status' => 'error', 'message' => 'Video: ' . $saved['message']]);
                exit;
            }
            $gift_video = $saved['path'];
            $gift_file = $saved['path'];
            $file_type = 'video';
        }
    }

    // SVG/SVGA dedicated field
    if (!empty($_FILES['svg_file']['name'])) {
        $saved = save_gift_upload($_FILES['svg_file'], 'uploads/gifts/svga', ['svg', 'svga'], 'gift_anim');
        if (!$saved['ok']) {
            echo json_encode(['status' => 'error', 'message' => 'SVGA: ' . $saved['message']]);
            exit;
        }
        $gift_svg = $saved['path'];
        $gift_file = $saved['path'];
        $file_type = $saved['ext'];
    }

    // Legacy animation_file field (mp4 or svga)
    if (!empty($_FILES['animation_file']['name'])) {
        $aExt = strtolower(pathinfo($_FILES['animation_file']['name'], PATHINFO_EXTENSION));
        if (in_array($aExt, ['svga', 'svg'], true)) {
            $saved = save_gift_upload($_FILES['animation_file'], 'uploads/gifts/svga', ['svga', 'svg'], 'gift_anim');
            if (!$saved['ok']) {
                echo json_encode(['status' => 'error', 'message' => 'Animation SVGA: ' . $saved['message']]);
                exit;
            }
            $gift_svg = $saved['path'];
            $gift_file = $saved['path'];
            $file_type = $saved['ext'];
        } else {
            $saved = save_gift_upload($_FILES['animation_file'], 'uploads/gifts/videos', ['mp4', 'mov', 'avi', 'webm', 'mkv'], 'gift_anim');
            if (!$saved['ok']) {
                echo json_encode(['status' => 'error', 'message' => 'Animation video: ' . $saved['message']]);
                exit;
            }
            $gift_video = $saved['path'];
            $gift_file = $saved['path'];
            $file_type = 'video';
        }
    }

    $check_stmt = $conn->prepare('SELECT id FROM gifts WHERE gift_name = ?');
    $check_stmt->bind_param('s', $gift_name);
    $check_stmt->execute();
    if ($check_stmt->get_result()->num_rows > 0) {
        echo json_encode(['status' => 'error', 'message' => 'A gift with this name already exists']);
        exit;
    }

    // Ensure optional columns exist
    $hasFileType = false;
    $col = @$conn->query("SHOW COLUMNS FROM gifts LIKE 'file_type'");
    if ($col && $col->num_rows > 0) {
        $hasFileType = true;
    }

    if ($hasFileType) {
        $insert_stmt = $conn->prepare('
            INSERT INTO gifts
            (gift_name, gift_price, coin_type, category, description, gift_image, gift_video, gift_svg, gift_file, file_type, is_global, is_active, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())
        ');
        $insert_stmt->bind_param(
            'sdssssssssi',
            $gift_name,
            $gift_price,
            $coin_type,
            $category,
            $description,
            $gift_image,
            $gift_video,
            $gift_svg,
            $gift_file,
            $file_type,
            $is_global
        );
    } else {
        $insert_stmt = $conn->prepare('
            INSERT INTO gifts
            (gift_name, gift_price, coin_type, category, description, gift_image, gift_video, gift_svg, gift_file, is_global, is_active, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())
        ');
        $insert_stmt->bind_param(
            'sdsssssssi',
            $gift_name,
            $gift_price,
            $coin_type,
            $category,
            $description,
            $gift_image,
            $gift_video,
            $gift_svg,
            $gift_file,
            $is_global
        );
    }

    if (!$insert_stmt->execute()) {
        echo json_encode(['status' => 'error', 'message' => 'Failed to add gift: ' . $insert_stmt->error]);
        exit;
    }

    $gift_id = $insert_stmt->insert_id;
    $get_gift = $conn->prepare('SELECT * FROM gifts WHERE id = ?');
    $get_gift->bind_param('i', $gift_id);
    $get_gift->execute();
    $gift_data = $get_gift->get_result()->fetch_assoc();

    gift_ensure_category_catalog($conn);
    api_cache_gifts_bust();

    echo json_encode([
        'status' => 'success',
        'message' => 'Gift added successfully',
        'data' => $gift_data,
        'uploads' => [
            'image' => $gift_image,
            'video' => $gift_video,
            'svg_svga' => $gift_svg,
            'file' => $gift_file,
            'file_type' => $file_type,
        ],
    ]);
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()]);
}
