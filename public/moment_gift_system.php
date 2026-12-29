<?php
/**
 * MOMENT & GIFT SYSTEM API
 * Complete system for moments, gifts, withdrawals, and user interactions
 * Endpoint: moment_gift_system.php
 * Method: POST
 * 
 */

include 'config.php';
require_once __DIR__ . '/diamond_return_helper.php';
require_once __DIR__ . '/user_exchange_helper.php';
require_once __DIR__ . '/mobile_api_compat_helper.php';
require_once __DIR__ . '/shaheen_public_url.php';
require_once __DIR__ . '/api_cache_helper.php';
require_once __DIR__ . '/db_connection_helper.php';
require_once __DIR__ . '/wallet_auth_helper.php';
$conn = ensure_db_connection();
header('Content-Type: application/json');

// ✅ Input validation (form POST + JSON body for Flutter)
$rawInput = file_get_contents('php://input');
$jsonBody = [];
if ($rawInput !== false && trim($rawInput) !== '') {
    $decoded = json_decode($rawInput, true);
    if (is_array($decoded)) {
        $jsonBody = $decoded;
        foreach ($decoded as $k => $v) {
            if (!isset($_POST[$k])) {
                $_POST[$k] = $v;
            }
        }
    }
}
$action = $_POST['action'] ?? ($jsonBody['action'] ?? ($_GET['action'] ?? ''));
$feedAliases = [
    'get_feed' => 'get_posts',
    'feed' => 'get_posts',
    'get_following_feed' => 'get_following_posts',
];
if (isset($feedAliases[$action])) {
    $action = $feedAliases[$action];
    $_POST['action'] = $action;
}
$moment_actions = [
    'create_post', 'get_posts', 'like_post', 'comment_post',
    'follow_user', 'unfollow_user', 'get_following_posts',
];
if (in_array($action, $moment_actions, true)) {
    if ((empty($_POST['user_id']) || $_POST['user_id'] === '0') && !empty($_POST['unique_user_id'])) {
        $_POST['user_id'] = $_POST['unique_user_id'];
    }
    if (function_exists('unique_id_rewrite_request_user_refs') && $conn instanceof mysqli) {
        unique_id_rewrite_request_user_refs($conn);
    }
}
$user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;
$target_user_id = isset($_POST['target_user_id']) ? intval($_POST['target_user_id']) : 0;
$post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
$gift_id = isset($_POST['gift_id']) ? intval($_POST['gift_id']) : 0;
$room_id = isset($_POST['room_id']) ? intval($_POST['room_id']) : 0;
$seat_number = isset($_POST['seat_number']) ? intval($_POST['seat_number']) : 0;

// ✅ Validate required action
if (empty($action)) {
    echo json_encode(["status" => "error", "message" => "Action parameter is required"]);
    exit;
}

// ✅ Validate action types
$valid_actions = [
    'create_post', 'get_posts', 'like_post', 'comment_post', 'follow_user', 'unfollow_user',
    'send_gift', 'get_gift_categories', 'get_user_gifts', 'apply_withdrawal', 
    'get_withdrawal_requests', 'process_withdrawal', 'get_following_posts'
];

if (!in_array($action, $valid_actions)) {
    echo json_encode(["status" => "error", "message" => "Invalid action"]);
    exit;
}

try {
    switch ($action) {
        case 'create_post':
            createPost($conn);
            break;
            
        case 'get_posts':
            getPosts($conn);
            break;
            
        case 'get_following_posts':
            getFollowingPosts($conn);
            break;
            
        case 'like_post':
            likePost($conn);
            break;
            
        case 'comment_post':
            commentPost($conn);
            break;
            
        case 'follow_user':
            followUser($conn);
            break;
            
        case 'unfollow_user':
            unfollowUser($conn);
            break;
            
        case 'send_gift':
            sendGift($conn);
            break;
            
        case 'get_gift_categories':
            getGiftCategories($conn);
            break;
            
        case 'get_user_gifts':
            getUserGifts($conn);
            break;
            
        case 'apply_withdrawal':
            applyWithdrawal($conn);
            break;
            
        case 'get_withdrawal_requests':
            getWithdrawalRequests($conn);
            break;
            
        case 'process_withdrawal':
            processWithdrawal($conn);
            break;
    }
} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => "System error: " . $e->getMessage()]);
}

function moment_resolve_user_id($conn, $userRef)
{
    if (function_exists('unique_id_resolve_user_id')) {
        return unique_id_resolve_user_id($conn, $userRef);
    }
    if (function_exists('gift_resolve_user_id')) {
        return gift_resolve_user_id($conn, $userRef);
    }
    $raw = trim((string) $userRef);
    return ctype_digit($raw) ? (int) $raw : 0;
}

function moment_post_source($conn, $postId)
{
    $stmt = $conn->prepare('SELECT id FROM user_posts WHERE id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('i', $postId);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $stmt->close();
            return 'user_posts';
        }
        $stmt->close();
    }

    $stmt = $conn->prepare('SELECT id FROM moments WHERE id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('i', $postId);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $stmt->close();
            return 'moments';
        }
        $stmt->close();
    }

    return null;
}

function moment_posts_upload_dir(): string
{
    static $dir = null;
    if ($dir === null) {
        $dir = rtrim(__DIR__, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'posts' . DIRECTORY_SEPARATOR;
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }
    return $dir;
}

function moment_media_file_exists(string $media): bool
{
    $media = trim($media);
    if ($media === '') {
        return false;
    }
    if (preg_match('/^https?:\/\//i', $media)) {
        return true;
    }
    $local = __DIR__ . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($media, '/'));
    return is_file($local);
}

function moment_format_post_row(array $row)
{
    $media = trim((string) ($row['media_url'] ?? $row['image_path'] ?? ''));
    if ($media !== '' && !moment_media_file_exists($media)) {
        $media = '';
        $row['media_url'] = '';
        $row['image_path'] = '';
    }
    $mediaAbs = $media !== '' ? shaheen_public_url($media) : '';
    $profileAbs = shaheen_public_url($row['profile_url'] ?? '');

    $row['profile_url'] = $profileAbs;
    $row['media_url'] = $mediaAbs;
    $row['image_path'] = $mediaAbs;
    $row['like_count'] = (int) ($row['like_count'] ?? $row['likes_count'] ?? 0);
    $row['comment_count'] = (int) ($row['comment_count'] ?? $row['comments_count'] ?? 0);
    $row['is_liked'] = (int) ($row['is_liked'] ?? 0);
    $row['is_following'] = (int) ($row['is_following'] ?? 0);
    if (!isset($row['username']) || $row['username'] === '') {
        $row['username'] = $row['name'] ?? '';
    }
    $row['user_name'] = $row['name'] ?? $row['username'] ?? '';
    $row['unique_user_id'] = (string) ($row['unique_user_id'] ?? '');
    $row['status'] = $row['status'] ?? 'approved';
    $row['post_type'] = $row['post_type'] ?? ($row['media_type'] ?? 'text');

    return $row;
}

function moment_fetch_user_posts($conn, $viewerId, $limit, $offset, $followingOnly = false)
{
    $viewerId = moment_resolve_user_id($conn, $viewerId);
    $posts = [];

    $followClause = $followingOnly
        ? ' AND EXISTS (
            SELECT 1 FROM user_follows uf
            WHERE uf.follower_id = ? AND uf.following_id = COALESCE(u.id, u2.id)
        )'
        : '';

    $query = "
        SELECT p.id, p.user_id, p.caption, p.media_url, p.media_type, p.visibility,
               p.is_active, p.created_at,
               COALESCE(u.username, u2.username, '') AS username,
               COALESCE(u.name, u2.name, '') AS name,
               COALESCE(u.profile_url, u2.profile_url, '') AS profile_url,
               COALESCE(NULLIF(u.unique_user_id, ''), NULLIF(u2.unique_user_id, ''), '') AS unique_user_id,
               COALESCE(pl.like_count, 0) AS like_count,
               COALESCE(pc.comment_count, 0) AS comment_count,
               IF(vl.id IS NULL, 0, 1) AS is_liked,
               IF(uf.id IS NULL, 0, 1) AS is_following
        FROM user_posts p
        LEFT JOIN users u ON u.id = p.user_id
        LEFT JOIN users u2 ON CAST(u2.unique_user_id AS CHAR) = CAST(p.user_id AS CHAR)
        LEFT JOIN (
            SELECT post_id, COUNT(*) AS like_count FROM post_likes GROUP BY post_id
        ) pl ON pl.post_id = p.id
        LEFT JOIN (
            SELECT post_id, COUNT(*) AS comment_count FROM post_comments GROUP BY post_id
        ) pc ON pc.post_id = p.id
        LEFT JOIN post_likes vl ON vl.post_id = p.id AND vl.user_id = ?
        LEFT JOIN user_follows uf ON uf.follower_id = ? AND uf.following_id = COALESCE(u.id, u2.id)
        WHERE p.is_active = 1 AND p.visibility = 'public'
          AND (u.id IS NOT NULL OR u2.id IS NOT NULL)
        {$followClause}
        ORDER BY p.created_at DESC
        LIMIT ? OFFSET ?
    ";

    $stmt = $conn->prepare($query);
    if (!$stmt) {
        return $posts;
    }

    if ($followingOnly) {
        $stmt->bind_param('iiiii', $viewerId, $viewerId, $viewerId, $limit, $offset);
    } else {
        $stmt->bind_param('iiii', $viewerId, $viewerId, $limit, $offset);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $posts[] = moment_format_post_row($row);
    }
    $stmt->close();

    return $posts;
}

function moment_fetch_legacy_moments($conn, $viewerId, $limit, $offset, $followingOnly = false)
{
    $viewerId = moment_resolve_user_id($conn, $viewerId);
    $posts = [];

    $followJoin = $followingOnly ? 'JOIN user_follows uf ON uf.following_id = m.user_id AND uf.follower_id = ?' : '';

    $query = "
        SELECT m.*,
               COALESCE(u.username, u2.username, m.username, '') AS username,
               COALESCE(u.name, u2.name, '') AS name,
               COALESCE(u.profile_url, u2.profile_url, '') AS profile_url,
               COALESCE(NULLIF(u.unique_user_id, ''), NULLIF(u2.unique_user_id, ''), '') AS unique_user_id,
               (SELECT COUNT(*) FROM moment_likes WHERE post_id = m.id) AS like_count,
               (SELECT COUNT(*) FROM moment_comments WHERE post_id = m.id) AS comment_count,
               (SELECT COUNT(*) FROM moment_likes WHERE post_id = m.id AND user_id = ?) AS is_liked,
               (SELECT COUNT(*) FROM user_follows WHERE follower_id = ? AND following_id = m.user_id) AS is_following
        FROM moments m
        LEFT JOIN users u ON u.id = m.user_id
        LEFT JOIN users u2 ON CAST(u2.unique_user_id AS CHAR) = CAST(m.user_id AS CHAR)
        {$followJoin}
        WHERE m.status IN ('approved', 'featured')
          AND (u.id IS NOT NULL OR u2.id IS NOT NULL)
        ORDER BY m.created_at DESC
        LIMIT ? OFFSET ?
    ";

    $stmt = $conn->prepare($query);
    if (!$stmt) {
        return $posts;
    }

    if ($followingOnly) {
        $stmt->bind_param('iiiii', $viewerId, $viewerId, $viewerId, $limit, $offset);
    } else {
        $stmt->bind_param('iiii', $viewerId, $viewerId, $limit, $offset);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $posts[] = moment_format_post_row($row);
    }
    $stmt->close();

    return $posts;
}

function moment_video_extensions(): array
{
    return ['mp4', 'mov', 'avi', 'mkv', 'webm', 'm4v', '3gp'];
}

function moment_image_extensions(): array
{
    return ['jpg', 'jpeg', 'png', 'gif', 'webp'];
}

function moment_guess_media_type(string $pathOrName, string $postType = 'text'): string
{
    $ext = strtolower(pathinfo($pathOrName, PATHINFO_EXTENSION));
    if (in_array($ext, moment_video_extensions(), true) || $postType === 'video') {
        return 'video';
    }
    if (in_array($ext, moment_image_extensions(), true) || $postType === 'image') {
        return 'image';
    }

    return $postType === 'video' ? 'video' : ($postType === 'image' ? 'image' : 'text');
}

function moment_pick_upload_file(): ?array
{
    foreach (['video', 'image', 'media', 'file'] as $key) {
        if (isset($_FILES[$key]) && is_array($_FILES[$key]) && ($_FILES[$key]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            return ['key' => $key, 'file' => $_FILES[$key]];
        }
    }

    return null;
}

function moment_save_base64_media(string $base64String): ?string
{
    if (!preg_match('/^data:(\w+\/\w+);base64,/', $base64String, $type)) {
        return null;
    }

    $data = substr($base64String, strpos($base64String, ',') + 1);
    $mimeType = strtolower($type[1]);
    $extension = 'jpg';
    if (str_contains($mimeType, 'png')) {
        $extension = 'png';
    } elseif (str_contains($mimeType, 'gif')) {
        $extension = 'gif';
    } elseif (str_contains($mimeType, 'webp')) {
        $extension = 'webp';
    } elseif (str_contains($mimeType, 'video')) {
        $extension = 'mp4';
    }

    $decoded = base64_decode($data, true);
    if ($decoded === false) {
        return null;
    }

    $upload_dir = moment_posts_upload_dir();
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    $filename = 'media_' . time() . '_' . uniqid() . '.' . $extension;
    $target_path = $upload_dir . $filename;
    if (file_put_contents($target_path, $decoded) === false) {
        return null;
    }

    return 'uploads/posts/' . $filename;
}

function moment_parse_post_media(): array
{
    $media_url = '';
    $media_type = 'text';
    $post_type = $_POST['post_type'] ?? 'text';

    $upload = moment_pick_upload_file();
    if ($upload !== null) {
        $upload_dir = moment_posts_upload_dir();
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }

        $file = $upload['file'];
        $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $prefix = ($upload['key'] === 'video' || moment_guess_media_type($file['name'], $post_type) === 'video')
            ? 'video'
            : 'post';
        $filename = $prefix . '_' . time() . '_' . uniqid() . ($file_extension !== '' ? '.' . $file_extension : '');
        $target_path = $upload_dir . $filename;

        if (move_uploaded_file($file['tmp_name'], $target_path)) {
            $media_url = 'uploads/posts/' . $filename;
            $media_type = moment_guess_media_type($filename, $post_type);
        }
    }

    $inline = trim((string) ($_POST['media_url'] ?? $_POST['video_url'] ?? $_POST['image_url'] ?? $_POST['image'] ?? $_POST['video'] ?? ''));
    if ($media_url === '' && $inline !== '') {
        if (str_contains($inline, '/data/user/') || str_contains($inline, '/storage/emulated/')) {
            $inline = '';
        }
        if ($inline !== '' && preg_match('/^data:/i', $inline)) {
            $saved = moment_save_base64_media($inline);
            if ($saved) {
                $media_url = $saved;
                $media_type = moment_guess_media_type($saved, $post_type);
            }
        } elseif ($inline !== '' && preg_match('/^https?:\/\//i', $inline)) {
            // Only accept remote URL if it is already our public host file that exists,
            // or keep external CDN URLs as-is.
            if (preg_match('#https?://[^/]+/(uploads/.+)$#i', $inline, $m)) {
                if (moment_media_file_exists($m[1])) {
                    $media_url = $m[1];
                    $media_type = moment_guess_media_type($m[1], $post_type);
                }
            } else {
                $media_url = $inline;
                $media_type = moment_guess_media_type($inline, $post_type);
            }
        } elseif ($inline !== '' && !str_contains($inline, '://')) {
            $candidate = ltrim($inline, '/');
            if (moment_media_file_exists($candidate)) {
                $media_url = $candidate;
                $media_type = moment_guess_media_type($candidate, $post_type);
            }
        }
    }

    // Never persist a local upload path when the file is missing on disk.
    if ($media_url !== '' && !preg_match('/^https?:\/\//i', $media_url) && !moment_media_file_exists($media_url)) {
        $media_url = '';
        $media_type = 'text';
    }

    if ($media_url !== '' && $media_type === 'text') {
        $media_type = ($post_type === 'video') ? 'video' : 'image';
    }

    return ['media_url' => $media_url, 'media_type' => $media_type];
}

// ✅ Create Post Function
function createPost($conn) {
    $user_id = moment_resolve_user_id($conn, $_POST['user_id'] ?? '');
    $caption = $_POST['caption'] ?? '';
    $post_type = $_POST['post_type'] ?? 'text';
    $game_result = $_POST['game_result'] ?? '';
    $visibility = $_POST['visibility'] ?? 'public';

    if ($user_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Valid user_id is required"]);
        return;
    }

    if ($game_result !== '' && $caption === '') {
        $caption = $game_result;
    }

    $media = moment_parse_post_media();
    $media_url = $media['media_url'];
    $media_type = $media['media_type'];

    $stmt = $conn->prepare(
        "INSERT INTO user_posts (user_id, caption, media_url, media_type, visibility, is_active, created_at)
         VALUES (?, ?, ?, ?, ?, 1, NOW())"
    );
    $stmt->bind_param('issss', $user_id, $caption, $media_url, $media_type, $visibility);

    if ($stmt->execute()) {
        $post_id = $stmt->insert_id;
        $stmt->close();

        $legacy = $conn->prepare(
            "INSERT INTO moments (user_id, caption, image_path, post_type, game_result, status, created_at)
             VALUES (?, ?, ?, ?, ?, 'approved', NOW())"
        );
        if ($legacy) {
            $legacy->bind_param('issss', $user_id, $caption, $media_url, $post_type, $game_result);
            $legacy->execute();
            $legacy->close();
        }

        api_cache_moment_feed_bust();

        $absMedia = shaheen_public_url($media_url);
        echo json_encode([
            "status" => "success",
            "message" => "Post created successfully",
            "data" => [
                "post_id" => $post_id,
                "media_url" => $absMedia,
                "image_path" => $absMedia,
            ],
        ]);
    } else {
        echo json_encode(["status" => "error", "message" => "Failed to create post"]);
    }
}

// ✅ Get Posts Function
function getPosts($conn) {
    $user_id = moment_resolve_user_id($conn, $_POST['user_id'] ?? ($_GET['user_id'] ?? ''));
    $limit = max(1, min(50, intval($_POST['limit'] ?? 20)));
    $offset = max(0, intval($_POST['offset'] ?? 0));
    $noCache = isset($_POST['nocache']) && ($_POST['nocache'] === '1' || $_POST['nocache'] === 'true');

    $cacheKey = api_cache_key('moment_feed', [
        'host' => $_SERVER['HTTP_HOST'] ?? '',
        'user' => $user_id,
        'limit' => $limit,
        'offset' => $offset,
        'follow' => 0,
    ]);

    if (!$noCache) {
        $cached = api_cache_get($cacheKey);
        if ($cached !== null) {
            echo json_encode($cached, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }
    }

    $posts = moment_fetch_user_posts($conn, $user_id, $limit, $offset, false);
    if (empty($posts)) {
        $posts = moment_fetch_legacy_moments($conn, $user_id, $limit, $offset, false);
    }

    $response = [
        "status" => "success",
        "data" => [
            "posts" => $posts,
            "total" => count($posts)
        ]
    ];

    if (!$noCache) {
        api_cache_set($cacheKey, $response, 90);
    }

    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

// ✅ Get Following Posts Function
function getFollowingPosts($conn) {
    $user_id = moment_resolve_user_id($conn, $_POST['user_id'] ?? '');
    $limit = max(1, min(50, intval($_POST['limit'] ?? 20)));
    $offset = max(0, intval($_POST['offset'] ?? 0));

    if ($user_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Valid user_id is required"]);
        return;
    }

    $posts = moment_fetch_user_posts($conn, $user_id, $limit, $offset, true);
    if (empty($posts)) {
        $posts = moment_fetch_legacy_moments($conn, $user_id, $limit, $offset, true);
    }

    echo json_encode([
        "status" => "success",
        "data" => [
            "posts" => $posts,
            "total" => count($posts)
        ]
    ]);
}

// ✅ Like Post Function
function likePost($conn) {
    $user_id = moment_resolve_user_id($conn, $_POST['user_id'] ?? '');
    $post_id = intval($_POST['post_id']);

    if ($user_id <= 0 || $post_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Valid user_id and post_id are required"]);
        return;
    }

    $source = moment_post_source($conn, $post_id);
    if ($source === null) {
        echo json_encode(["status" => "error", "message" => "Post not found"]);
        return;
    }

    $likesTable = $source === 'user_posts' ? 'post_likes' : 'moment_likes';
    $check_stmt = $conn->prepare("SELECT id FROM {$likesTable} WHERE user_id = ? AND post_id = ?");
    $check_stmt->bind_param("ii", $user_id, $post_id);
    $check_stmt->execute();

    if ($check_stmt->get_result()->num_rows > 0) {
        $delete_stmt = $conn->prepare("DELETE FROM {$likesTable} WHERE user_id = ? AND post_id = ?");
        $delete_stmt->bind_param("ii", $user_id, $post_id);
        $delete_stmt->execute();
        api_cache_moment_feed_bust();
        echo json_encode(["status" => "success", "message" => "Post unliked", "action" => "unlike"]);
    } else {
        if ($source === 'user_posts') {
            $insert_stmt = $conn->prepare("INSERT INTO post_likes (post_id, user_id) VALUES (?, ?)");
            $insert_stmt->bind_param("ii", $post_id, $user_id);
        } else {
            $insert_stmt = $conn->prepare("INSERT INTO moment_likes (user_id, post_id, created_at) VALUES (?, ?, NOW())");
            $insert_stmt->bind_param("ii", $user_id, $post_id);
        }
        $insert_stmt->execute();
        api_cache_moment_feed_bust();
        echo json_encode(["status" => "success", "message" => "Post liked", "action" => "like"]);
    }
}

// ✅ Comment Post Function
function commentPost($conn) {
    $user_id = moment_resolve_user_id($conn, $_POST['user_id'] ?? '');
    $post_id = intval($_POST['post_id']);
    $comment = trim($_POST['comment'] ?? '');

    if ($user_id <= 0 || $post_id <= 0 || empty($comment)) {
        echo json_encode(["status" => "error", "message" => "Valid user_id, post_id and comment are required"]);
        return;
    }

    $source = moment_post_source($conn, $post_id);
    if ($source === null) {
        echo json_encode(["status" => "error", "message" => "Post not found"]);
        return;
    }

    $commentsTable = $source === 'user_posts' ? 'post_comments' : 'moment_comments';
    if ($source === 'user_posts') {
        $parentId = 0;
        $stmt = $conn->prepare("INSERT INTO post_comments (post_id, user_id, comment, parent_comment_id) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("iisi", $post_id, $user_id, $comment, $parentId);
    } else {
        $stmt = $conn->prepare("INSERT INTO moment_comments (user_id, post_id, comment, created_at) VALUES (?, ?, ?, NOW())");
        $stmt->bind_param("iis", $user_id, $post_id, $comment);
    }

    if ($stmt->execute()) {
        api_cache_moment_feed_bust();
        echo json_encode(["status" => "success", "message" => "Comment added successfully"]);
    } else {
        echo json_encode(["status" => "error", "message" => "Failed to add comment"]);
    }
}

// ✅ Follow User Function
function followUser($conn) {
    require_once __DIR__ . '/user_follow_helper.php';
    user_follow_ensure_schema($conn);

    [$requestedFollower, $requestedFollowing] = user_follow_pick_ids_from_input($_POST);
    $follower_id = user_follow_resolve_id($conn, $requestedFollower);
    $following_id = user_follow_resolve_id($conn, $requestedFollowing);
    
    if (!$follower_id || !$following_id || $follower_id === $following_id) {
        echo json_encode(["status" => "error", "message" => "Valid user IDs are required"]);
        return;
    }
    
    if (user_follow_is_following($conn, $follower_id, $following_id)) {
        user_follow_sync_agency_invite($conn, $follower_id, $following_id, true);
        echo json_encode(["status" => "success", "message" => "Already following", "action" => "already_following", "is_following" => true]);
        return;
    }
    
    $stmt = $conn->prepare("INSERT INTO user_follows (follower_id, following_id, created_at) VALUES (?, ?, NOW())");
    $stmt->bind_param("ii", $follower_id, $following_id);
    
    if ($stmt->execute()) {
        user_follow_sync_agency_invite($conn, $follower_id, $following_id, true);
        echo json_encode(["status" => "success", "message" => "User followed successfully", "action" => "follow", "is_following" => true]);
    } else {
        echo json_encode(["status" => "error", "message" => "Failed to follow user"]);
    }
}

// ✅ Unfollow User Function
function unfollowUser($conn) {
    require_once __DIR__ . '/user_follow_helper.php';
    user_follow_ensure_schema($conn);

    [$requestedFollower, $requestedFollowing] = user_follow_pick_ids_from_input($_POST);
    $follower_id = user_follow_resolve_id($conn, $requestedFollower);
    $following_id = user_follow_resolve_id($conn, $requestedFollowing);
    
    if (!$follower_id || !$following_id) {
        echo json_encode(["status" => "error", "message" => "Valid user IDs are required"]);
        return;
    }
    
    $stmt = $conn->prepare("DELETE FROM user_follows WHERE follower_id = ? AND following_id = ?");
    $stmt->bind_param("ii", $follower_id, $following_id);
    
    if ($stmt->execute()) {
        user_follow_sync_agency_invite($conn, $follower_id, $following_id, false);
        echo json_encode(["status" => "success", "message" => "User unfollowed successfully", "action" => "unfollow", "is_following" => false]);
    } else {
        echo json_encode(["status" => "error", "message" => "Failed to unfollow user"]);
    }
}

// ✅ Send Gift Function
function sendGift($conn) {
    $sender_id = intval($_POST['user_id']);
    $receiver_id = intval($_POST['target_user_id']);
    $gift_id = intval($_POST['gift_id']);
    $room_id = intval($_POST['room_id'] ?? 0);
    $seat_number = intval($_POST['seat_number'] ?? 0);
    
    if ($sender_id <= 0 || $receiver_id <= 0 || $gift_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Valid user IDs and gift ID are required"]);
        return;
    }

    wallet_require_user_owner($conn, $sender_id, $_POST);
    user_feature_block_exit_if($conn, $sender_id, 'wallet');
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Get gift details and price
        $gift_stmt = $conn->prepare("SELECT name, price, gold_coins_cost FROM gifts WHERE id = ?");
        $gift_stmt->bind_param("i", $gift_id);
        $gift_stmt->execute();
        $gift_result = $gift_stmt->get_result();
        
        if ($gift_result->num_rows === 0) {
            throw new Exception("Gift not found");
        }
        
        $gift = $gift_result->fetch_assoc();
        $gift_price = $gift['gold_coins_cost'];
        
        // Check sender's gold coins balance
        $sender_coins_stmt = $conn->prepare("SELECT gold_coins FROM user_coins WHERE user_id = ? FOR UPDATE");
        $sender_coins_stmt->bind_param("i", $sender_id);
        $sender_coins_stmt->execute();
        $sender_coins_result = $sender_coins_stmt->get_result();
        
        if ($sender_coins_result->num_rows === 0) {
            throw new Exception("Sender coins account not found");
        }
        
        $sender_coins = $sender_coins_result->fetch_assoc();
        if ($sender_coins['gold_coins'] < $gift_price) {
            throw new Exception("Insufficient gold coins");
        }
        
        // Deduct from sender's gold coins
        $update_sender = $conn->prepare("UPDATE user_coins SET gold_coins = gold_coins - ? WHERE user_id = ?");
        $update_sender->bind_param("di", $gift_price, $sender_id);
        $update_sender->execute();
        
        // Add to receiver's diamond coins
        $receiver_coins_stmt = $conn->prepare("SELECT diamond_coins FROM user_coins WHERE user_id = ? FOR UPDATE");
        $receiver_coins_stmt->bind_param("i", $receiver_id);
        $receiver_coins_stmt->execute();
        
        if ($receiver_coins_stmt->get_result()->num_rows === 0) {
            // Create receiver coins account
            $create_receiver = $conn->prepare("INSERT INTO user_coins (user_id, diamond_coins) VALUES (?, ?)");
            $create_receiver->bind_param("id", $receiver_id, $gift_price);
            $create_receiver->execute();
        } else {
            $update_receiver = $conn->prepare("UPDATE user_coins SET diamond_coins = diamond_coins + ? WHERE user_id = ?");
            $update_receiver->bind_param("di", $gift_price, $receiver_id);
            $update_receiver->execute();
        }

        // Policy: 5% diamonds → gold coins (Shaheen)
        if (!function_exists('apply_diamond_return_gold_bonus')) {
            require_once __DIR__ . '/diamond_return_helper.php';
        }
        apply_diamond_return_gold_bonus($conn, (int)$receiver_id, (float)$gift_price, 'moment_gift');
        
        // Record gift transaction
        $gift_stmt = $conn->prepare("INSERT INTO gift_transactions (sender_id, receiver_id, gift_id, gift_price, room_id, seat_number, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
        $gift_stmt->bind_param("iiidii", $sender_id, $receiver_id, $gift_id, $gift_price, $room_id, $seat_number);
        $gift_stmt->execute();
        
        $conn->commit();
        
        try {
            require_once __DIR__ . '/realtime_events.php';
            require_once __DIR__ . '/gift_broadcast_helper.php';
            $giftNotify = gift_broadcast_enrich_payload($conn, [
                'sender_id' => $sender_id,
                'receiver_id' => $receiver_id,
                'gift_id' => $gift_id,
                'gift_name' => $gift['name'] ?? ($gift['gift_name'] ?? ''),
                'gift_image' => $gift['gift_image'] ?? ($gift['image'] ?? ''),
                'gift_price' => $gift_price,
                'quantity' => 1,
                'room_id' => $room_id,
                'seat_number' => $seat_number,
            ], (int) $sender_id, (int) $receiver_id);
            realtime_notify('gift:sent', $giftNotify, 'gifts');
        } catch (Throwable $e) {
            // ignore
        }

        echo json_encode([
            "status" => "success",
            "message" => "Gift sent successfully",
            "data" => [
                "gift_name" => $gift['name'],
                "gift_price" => $gift_price,
                "sender_id" => $sender_id,
                "receiver_id" => $receiver_id
            ]
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(["status" => "error", "message" => $e->getMessage()]);
    }
}

// ✅ Get Gift Categories Function
function getGiftCategories($conn) {
    require_once __DIR__ . '/gift_category_helpers.php';
    $categories = build_gift_categories_payload($conn);

    echo json_encode([
        "status" => "success",
        "message" => "Gift categories retrieved successfully",
        "data" => $categories
    ]);
}

// ✅ Get User Gifts Function

// ✅ Get User Gifts Function
function getUserGifts($conn) {
    $user_id = intval($_POST['user_id']);
    $limit = intval($_POST['limit'] ?? 50);
    $offset = intval($_POST['offset'] ?? 0);
    
    if ($user_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Valid user_id is required"]);
        return;
    }
    
    $query = "
        SELECT gt.*, g.name as gift_name, g.image_url, g.animation_url,
               sender.username as sender_name, receiver.username as receiver_name
        FROM gift_transactions gt
        JOIN gifts g ON gt.gift_id = g.id
        JOIN users sender ON gt.sender_id = sender.id
        JOIN users receiver ON gt.receiver_id = receiver.id
        WHERE gt.sender_id = ? OR gt.receiver_id = ?
        ORDER BY gt.created_at DESC
        LIMIT ? OFFSET ?
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iiii", $user_id, $user_id, $limit, $offset);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $gifts = [];
    while ($row = $result->fetch_assoc()) {
        $gifts[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "data" => $gifts
    ]);
}

// ✅ Apply Withdrawal Function
function applyWithdrawal($conn) {
    $user_id = intval($_POST['user_id']);
    $diamond_amount = floatval($_POST['amount']);
    $bank_name = $_POST['bank_name'] ?? '';
    $account_number = $_POST['account_number'] ?? '';
    
    if ($user_id <= 0 || $diamond_amount <= 0 || empty($bank_name) || empty($account_number)) {
        echo json_encode(["status" => "error", "message" => "All fields are required"]);
        return;
    }
    
    wallet_require_user_owner($conn, $user_id, $_POST);

    // Check user's diamond balance
    $balance_stmt = $conn->prepare("SELECT diamond_coins FROM user_coins WHERE user_id = ?");
    $balance_stmt->bind_param("i", $user_id);
    $balance_stmt->execute();
    $balance_result = $balance_stmt->get_result();
    
    if ($balance_result->num_rows === 0) {
        echo json_encode(["status" => "error", "message" => "User coins account not found"]);
        return;
    }
    
    $balance = $balance_result->fetch_assoc();
    if ($balance['diamond_coins'] < $diamond_amount) {
        echo json_encode(["status" => "error", "message" => "Insufficient diamond coins"]);
        return;
    }
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Deduct diamonds from user's balance
        $update_stmt = $conn->prepare("UPDATE user_coins SET diamond_coins = diamond_coins - ? WHERE user_id = ?");
        $update_stmt->bind_param("di", $diamond_amount, $user_id);
        $update_stmt->execute();
        
        // Create withdrawal request
        $withdrawal_stmt = $conn->prepare("INSERT INTO withdrawal_requests (user_id, diamond_amount, bank_name, account_number, status, created_at) VALUES (?, ?, ?, ?, 'pending', NOW())");
        $withdrawal_stmt->bind_param("idss", $user_id, $diamond_amount, $bank_name, $account_number);
        $withdrawal_stmt->execute();
        
        $conn->commit();
        
        echo json_encode([
            "status" => "success",
            "message" => "Withdrawal request submitted successfully",
            "data" => [
                "request_id" => $withdrawal_stmt->insert_id,
                "amount" => $diamond_amount
            ]
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(["status" => "error", "message" => "Withdrawal request failed: " . $e->getMessage()]);
    }
}

// ✅ Get Withdrawal Requests Function (Admin)
function getWithdrawalRequests($conn) {
    wallet_require_admin_session();
    $admin_id = intval($_POST['admin_id']);
    $status = $_POST['status'] ?? 'pending'; // pending, approved, rejected
    $limit = intval($_POST['limit'] ?? 50);
    $offset = intval($_POST['offset'] ?? 0);
    
    // Verify admin privileges
    $admin_check = $conn->prepare("SELECT id FROM admins WHERE id = ? AND role = 'admin'");
    $admin_check->bind_param("i", $admin_id);
    $admin_check->execute();
    
    if ($admin_check->get_result()->num_rows === 0) {
        echo json_encode(["status" => "error", "message" => "Admin access required"]);
        return;
    }
    
    $query = "
        SELECT wr.*, u.username, u.unique_user_id, uc.diamond_coins as current_balance
        FROM withdrawal_requests wr
        JOIN users u ON wr.user_id = u.id
        JOIN user_coins uc ON wr.user_id = uc.user_id
        WHERE wr.status = ?
        ORDER BY wr.created_at DESC
        LIMIT ? OFFSET ?
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("sii", $status, $limit, $offset);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $requests = [];
    while ($row = $result->fetch_assoc()) {
        $requests[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "data" => $requests
    ]);
}

// ✅ Process Withdrawal Function (Admin)
function processWithdrawal($conn) {
    wallet_require_admin_session();
    $admin_id = intval($_POST['admin_id']);
    $request_id = intval($_POST['request_id']);
    $action = $_POST['action']; // approve, reject
    $rejection_reason = $_POST['rejection_reason'] ?? '';
    
    if ($admin_id <= 0 || $request_id <= 0 || empty($action)) {
        echo json_encode(["status" => "error", "message" => "All fields are required"]);
        return;
    }
    
    // Verify admin privileges
    $admin_check = $conn->prepare("SELECT id FROM admins WHERE id = ? AND role = 'admin'");
    $admin_check->bind_param("i", $admin_id);
    $admin_check->execute();
    
    if ($admin_check->get_result()->num_rows === 0) {
        echo json_encode(["status" => "error", "message" => "Admin access required"]);
        return;
    }
    
    // Get withdrawal request details
    $request_stmt = $conn->prepare("SELECT * FROM withdrawal_requests WHERE id = ?");
    $request_stmt->bind_param("i", $request_id);
    $request_stmt->execute();
    $request_result = $request_stmt->get_result();
    
    if ($request_result->num_rows === 0) {
        echo json_encode(["status" => "error", "message" => "Withdrawal request not found"]);
        return;
    }
    
    $request = $request_result->fetch_assoc();
    
    require_once __DIR__ . '/withdrawal_coin_seller_helper.php';
    if (function_exists('withdrawal_cs_ensure_schema')) {
        withdrawal_cs_ensure_schema($conn);
    }

    // Start transaction
    $conn->begin_transaction();
    
    try {
        if ($action === 'approve') {
            // Approve withdrawal
            $update_stmt = $conn->prepare("UPDATE withdrawal_requests SET status = 'approved', processed_by = ?, processed_at = NOW() WHERE id = ?");
            $update_stmt->bind_param("ii", $admin_id, $request_id);
            $update_stmt->execute();
            
            withdrawal_insert_history_record($conn, (int) $request_id, (int) $admin_id);
            
            $message = "Withdrawal approved successfully";
            
        } elseif ($action === 'reject') {
            if (empty($rejection_reason)) {
                throw new Exception("Rejection reason is required");
            }
            
            // Reject withdrawal - return diamonds to user
            $return_stmt = $conn->prepare("UPDATE user_coins SET diamond_coins = diamond_coins + ? WHERE user_id = ?");
            $return_stmt->bind_param("di", $request['diamond_amount'], $request['user_id']);
            $return_stmt->execute();
            
            // Update request status
            $update_stmt = $conn->prepare("UPDATE withdrawal_requests SET status = 'rejected', rejection_reason = ?, processed_by = ?, processed_at = NOW() WHERE id = ?");
            $update_stmt->bind_param("sii", $rejection_reason, $admin_id, $request_id);
            $update_stmt->execute();
            
            $message = "Withdrawal rejected and coins returned";
        }
        
        $conn->commit();
        echo json_encode(["status" => "success", "message" => $message]);
        
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(["status" => "error", "message" => "Processing failed: " . $e->getMessage()]);
    }
}
