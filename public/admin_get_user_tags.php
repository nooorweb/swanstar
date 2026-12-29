<?php
$configPath = __DIR__ . '/config.php';
if (is_file($configPath)) {
    require_once $configPath;
} elseif (is_file(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
} elseif (is_file(__DIR__ . '/config.example.php')) {
    require_once __DIR__ . '/config.example.php';
}
require_once __DIR__ . '/user_tag_helper.php';
if (is_file(__DIR__ . '/mobile_api_compat_helper.php')) {
    require_once __DIR__ . '/mobile_api_compat_helper.php';
}

header('Content-Type: application/json; charset=utf-8');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$rawUserIds = $_GET['user_ids'] ?? $_POST['user_ids'] ?? null;
$isBatch = ($action === 'batch' || $action === 'all_assigned' || !empty($rawUserIds));

if (!$isBatch) {
    $user_id = user_tag_resolve_user_id($conn, $_GET['user_id'] ?? $_POST['user_id'] ?? 0);
    if ($user_id <= 0) {
        echo json_encode(["status" => "error", "message" => "User ID is required", "tags" => [], "current_tags" => []]);
        exit;
    }
}

try {
    user_tag_ensure_schema($conn);

    if ($isBatch) {
        $tagsByUser = [];
        $ids = [];
        if (!empty($rawUserIds)) {
            if (is_array($rawUserIds)) {
                $ids = array_map('intval', $rawUserIds);
            } else {
                $ids = array_filter(array_map('intval', explode(',', (string) $rawUserIds)));
            }
            $ids = array_unique(array_filter($ids, function($v) { return $v > 0; }));
        }

        if (!empty($ids)) {
            $inClause = implode(',', $ids);
            $query = "SELECT id, user_id, tag_name, tag_image FROM user_tags WHERE user_id IN ($inClause) ORDER BY id DESC";
        } else {
            // all_assigned: retrieve all active user_tags
            $query = "SELECT id, user_id, tag_name, tag_image FROM user_tags ORDER BY id DESC";
        }

        $res = $conn->query($query);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $uid = (int) $row['user_id'];
                $rawImg = trim((string) ($row['tag_image'] ?? ''));
                if ($rawImg === '') {
                    $rawImg = user_tag_get_default_image($conn, (string) ($row['tag_name'] ?? ''));
                }
                $image = user_tag_public_url($rawImg);
                $tagName = (string) ($row['tag_name'] ?? '');

                if (!isset($tagsByUser[$uid])) {
                    $tagsByUser[$uid] = [];
                }
                $tagsByUser[$uid][] = [
                    "id" => (int) $row['id'],
                    "tag_name" => $tagName,
                    "image_url" => $image,
                    "tag_image" => $image,
                    "expires_at" => null
                ];
            }
        }

        echo json_encode([
            "status" => "success",
            "batch" => true,
            "tags_by_user" => $tagsByUser,
            "count" => count($tagsByUser)
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $stmt = $conn->prepare("SELECT id, tag_name, tag_image FROM user_tags WHERE user_id = ? ORDER BY id DESC");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $simple_tags = [];
    $object_tags = [];

    while ($row = $result->fetch_assoc()) {
        $rawImg = trim((string) ($row['tag_image'] ?? ''));
        if ($rawImg === '') {
            $rawImg = user_tag_get_default_image($conn, (string) ($row['tag_name'] ?? ''));
        }
        $image = user_tag_public_url($rawImg);
        $tagName = (string) ($row['tag_name'] ?? '');

        $simple_tags[] = $tagName;
        $object_tags[] = [
            "id" => (int) $row['id'],
            "tag_name" => $tagName,
            "image_url" => $image,
            "tag_image" => $image,
            "expires_at" => null
        ];
    }

    echo json_encode([
        "status" => "success",
        "tags" => $simple_tags,
        "current_tags" => $object_tags,
        "tags_history" => []
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => $e->getMessage(), "tags" => [], "current_tags" => []]);
}

