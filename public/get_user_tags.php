<?php
/**
 * GET USER TAGS (MOBILE APP)
 * Input: user_id
 * Output: List of tags
 */

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}

include 'config.php';
require_once __DIR__ . '/user_tag_helper.php';
if (is_file(__DIR__ . '/mobile_api_compat_helper.php')) {
    require_once __DIR__ . '/mobile_api_compat_helper.php';
}

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");

// Capture Input
$rawInput = file_get_contents('php://input');
$input = is_string($rawInput) && $rawInput !== '' ? json_decode($rawInput, true) : [];
if (!is_array($input)) {
    $input = [];
}
$rawUser = $input['user_id'] ?? $_POST['user_id'] ?? $_GET['user_id'] ?? $input['userId'] ?? $_POST['userId'] ?? $_GET['userId'] ?? 0;
$user_id = function_exists('user_tag_resolve_user_id') ? user_tag_resolve_user_id($conn, $rawUser) : (int) $rawUser;

if ($user_id <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Valid User ID is required",
        "tags" => []
    ]);
    exit;
}

try {
    user_tag_ensure_schema($conn);
    $stmt = $conn->prepare("SELECT tag_name, tag_image FROM user_tags WHERE user_id = ? ORDER BY id DESC");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $tags = [];
    $tagItems = [];
    while ($row = $result->fetch_assoc()) {
        $name = (string) ($row['tag_name'] ?? '');
        $rawImg = trim((string) ($row['tag_image'] ?? ''));
        if ($rawImg === '' && function_exists('user_tag_get_default_image')) {
            $rawImg = user_tag_get_default_image($conn, $name);
        }
        $img = user_tag_public_url($rawImg);
        $tags[] = $name;
        $tagItems[] = [
            'tag_name' => $name,
            'image_url' => $img,
            'tag_image' => $img,
        ];
    }

    echo json_encode([
        "status" => "success",
        "message" => "Tags retrieved",
        "data" => [
            "user_id" => $user_id,
            "count" => count($tags),
            "tags" => $tags,
            "tag_items" => $tagItems
        ]
    ]);

} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => $e->getMessage(),
        "tags" => []
    ]);
}
?>






