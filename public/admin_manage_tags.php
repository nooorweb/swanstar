<?php
/**
 * TAG CATALOG MANAGEMENT API
 * Allows listing, creating, updating images, and deleting tags in the catalog.
 */

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}

$configPath = __DIR__ . '/config.php';
if (is_file($configPath)) {
    require_once $configPath;
} elseif (is_file(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
} elseif (is_file(__DIR__ . '/config.example.php')) {
    require_once __DIR__ . '/config.example.php';
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    if (is_file(__DIR__ . '/db_connection_helper.php')) {
        require_once __DIR__ . '/db_connection_helper.php';
        if (function_exists('db_connect')) {
            $conn = db_connect(null);
        }
    }
}

require_once __DIR__ . '/user_tag_helper.php';
if (is_file(__DIR__ . '/mobile_api_compat_helper.php')) {
    require_once __DIR__ . '/mobile_api_compat_helper.php';
}

header('Content-Type: application/json; charset=utf-8');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

try {
    user_tag_ensure_schema($conn);

    $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');
    $input = [];
    if (stripos($contentType, 'multipart/') === false) {
        $raw = file_get_contents('php://input');
        $decoded = json_decode($raw ?: '', true);
        if (is_array($decoded)) {
            $input = $decoded;
        }
    }

    $action = $_GET['action'] ?? $input['action'] ?? $_POST['action'] ?? 'get_catalog';

    switch ($action) {
        case 'get_catalog':
        case 'list':
            $catalog = user_tag_get_catalog($conn);
            echo json_encode([
                'status' => 'success',
                'tags' => $catalog,
                'count' => count($catalog)
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            break;

        case 'save_tag':
        case 'upsert':
            $tagName = trim((string) ($input['tag_name'] ?? $_POST['tag_name'] ?? ''));
            $tagColor = trim((string) ($input['tag_color'] ?? $_POST['tag_color'] ?? '#4EA5DE'));
            $syncExisting = !empty($input['sync_user_tags']) || !empty($_POST['sync_user_tags']);

            if ($tagName === '') {
                throw new Exception('Tag name is required');
            }

            // Check if file was uploaded
            $uploadedFile = $_FILES['tag_image'] ?? $_FILES['image'] ?? $_FILES['file'] ?? null;
            $imagePath = '';
            if ($uploadedFile && ($uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $imagePath = user_tag_save_upload($tagName, $uploadedFile);
            }

            if ($imagePath === '') {
                // If not uploading, check if an existing image path was passed
                $imagePath = trim((string) ($input['existing_image'] ?? $_POST['existing_image'] ?? ''));
            }

            $ok = user_tag_upsert_catalog_tag($conn, $tagName, $imagePath !== '' ? $imagePath : null, $tagColor);
            if (!$ok) {
                throw new Exception('Failed to save tag to catalog');
            }

            // If an image was updated, optionally update all existing user_tags matching this tag_name
            $syncedCount = 0;
            if ($imagePath !== '' && $syncExisting) {
                $syncStmt = $conn->prepare("UPDATE `user_tags` SET `tag_image` = ? WHERE LOWER(TRIM(`tag_name`)) = LOWER(TRIM(?))");
                if ($syncStmt) {
                    $syncStmt->bind_param("ss", $imagePath, $tagName);
                    $syncStmt->execute();
                    $syncedCount = $syncStmt->affected_rows;
                    $syncStmt->close();
                }
            }

            $updatedTag = null;
            $cat = user_tag_get_catalog($conn);
            foreach ($cat as $c) {
                if (strcasecmp($c['tag_name'], $tagName) === 0) {
                    $updatedTag = $c;
                    break;
                }
            }

            echo json_encode([
                'status' => 'success',
                'message' => 'Tag saved successfully',
                'tag' => $updatedTag,
                'synced_users_count' => $syncedCount
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            break;

        case 'delete_tag':
            $tagId = (int) ($input['id'] ?? $_POST['id'] ?? $_GET['id'] ?? 0);
            $tagName = trim((string) ($input['tag_name'] ?? $_POST['tag_name'] ?? $_GET['tag_name'] ?? ''));

            if ($tagId <= 0 && $tagName === '') {
                throw new Exception('Tag ID or Name is required');
            }

            if ($tagId > 0) {
                $stmt = $conn->prepare("DELETE FROM `tags` WHERE `id` = ?");
                $stmt->bind_param("i", $tagId);
            } else {
                $stmt = $conn->prepare("DELETE FROM `tags` WHERE LOWER(TRIM(`tag_name`)) = LOWER(TRIM(?))");
                $stmt->bind_param("s", $tagName);
            }

            if ($stmt && $stmt->execute()) {
                $stmt->close();
                echo json_encode(['status' => 'success', 'message' => 'Tag deleted from catalog']);
            } else {
                throw new Exception('Failed to delete tag');
            }
            break;

        default:
            throw new Exception("Invalid action: {$action}");
    }

} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
