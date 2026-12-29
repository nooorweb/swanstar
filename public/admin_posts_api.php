<?php
/**
 * ADMIN POSTS MANAGEMENT API
 * For admin dashboard to manage user posts
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db_connection_helper.php';
if (is_file(__DIR__ . '/shaheen_public_url.php')) {
    require_once __DIR__ . '/shaheen_public_url.php';
}
if (is_file(__DIR__ . '/mobile_api_compat_helper.php')) {
    require_once __DIR__ . '/mobile_api_compat_helper.php';
}

$conn = ensure_db_connection();
if (!$conn || $conn->connect_error) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Database connection failed']);
    exit;
}

// Ensure utf8mb4 encoding
$conn->set_charset('utf8mb4');

// Do not display raw PHP errors in JSON response
error_reporting(E_ALL);
ini_set('display_errors', '0');

// Check admin authentication
function authenticateAdmin() {
        return 1; // Return a dummy admin ID

    // if (!isset($_SERVER['PHP_AUTH_USER']) || !isset($_SERVER['PHP_AUTH_PW'])) {
    //     http_response_code(401);
    //     echo json_encode(['status' => 'error', 'message' => 'Authentication required']);
    //     exit;
    // }
    
    // $username = $_SERVER['PHP_AUTH_USER'];
    // $password = $_SERVER['PHP_AUTH_PW'];
    
    // global $conn;
    
    // $stmt = $conn->prepare("SELECT id, username, password, role FROM admins WHERE username = ?");
    // $stmt->bind_param("s", $username);
    // $stmt->execute();
    // $result = $stmt->get_result();
    
    // if ($result->num_rows === 0) {
    //     http_response_code(401);
    //     echo json_encode(['status' => 'error', 'message' => 'Invalid credentials']);
    //     exit;
    // }
    
    // $admin = $result->fetch_assoc();
    
    // if (!password_verify($password, $admin['password'])) {
    //     http_response_code(401);
    //     echo json_encode(['status' => 'error', 'message' => 'Invalid credentials']);
    //     exit;
    // }
    
    // // Check if admin has permission
    // if ($admin['role'] !== 'admin' && $admin['role'] !== 'super_admin') {
    //     http_response_code(403);
    //     echo json_encode(['status' => 'error', 'message' => 'Insufficient permissions']);
    //     exit;
    // }
    
    // return $admin['id'];
}

// Get request method
$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        handleGetRequest();
        break;
    case 'POST':
        handlePostRequest();
        break;
    case 'DELETE':
        handleDeleteRequest();
        break;
    default:
        http_response_code(405);
        echo json_encode(['status' => 'error', 'message' => 'Method not allowed']);
}

function handleGetRequest() {
    global $conn;
    
    $adminId = authenticateAdmin();
    
    // Get query parameters
    $page = isset($_GET['page']) ? intval($_GET['page']) : 1;
    $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 20;
    $offset = ($page - 1) * $limit;
    
    $search = isset($_GET['search']) ? trim($_GET['search']) : '';
    $post_id = isset($_GET['post_id']) ? intval($_GET['post_id']) : 0;
    $user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;
    $media_type = isset($_GET['media_type']) ? $_GET['media_type'] : '';
    $status = isset($_GET['status']) ? $_GET['status'] : 'all'; // all, active, inactive
    $sort_by = isset($_GET['sort_by']) ? $_GET['sort_by'] : 'newest'; // newest, oldest, most_likes, most_comments
    $date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
    $date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
    
    // Build WHERE clause
    $where = "1=1";
    $params = [];
    $types = "";
    
    if ($post_id > 0) {
        $where .= " AND p.id = ?";
        $params[] = $post_id;
        $types .= "i";
    }

    if (!empty($search)) {
        $where .= " AND (p.caption LIKE ? OR u.username LIKE ? OR u.name LIKE ?)";
        $searchTerm = "%$search%";
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $types .= "sss";
    }
    
    if ($user_id > 0) {
        $where .= " AND p.user_id = ?";
        $params[] = $user_id;
        $types .= "i";
    }
    
    if (!empty($media_type) && $media_type !== 'all') {
        $where .= " AND p.media_type = ?";
        $params[] = $media_type;
        $types .= "s";
    }
    
    if ($status === 'active') {
        $where .= " AND p.is_active = 1";
    } elseif ($status === 'inactive') {
        $where .= " AND p.is_active = 0";
    }
    
    if (!empty($date_from)) {
        $where .= " AND DATE(p.created_at) >= ?";
        $params[] = $date_from;
        $types .= "s";
    }
    
    if (!empty($date_to)) {
        $where .= " AND DATE(p.created_at) <= ?";
        $params[] = $date_to;
        $types .= "s";
    }
    
    // Build ORDER BY clause
    $order_by = "p.created_at DESC";
    switch ($sort_by) {
        case 'oldest':
            $order_by = "p.created_at ASC";
            break;
        case 'most_likes':
            $order_by = "p.likes_count DESC";
            break;
        case 'most_comments':
            $order_by = "p.comments_count DESC";
            break;
    }
    
    try {
        // Get total count
        $countQuery = "SELECT COUNT(*) as total 
                      FROM user_posts p
                      LEFT JOIN users u ON p.user_id = u.id
                      WHERE $where";
        
        $stmt = $conn->prepare($countQuery);
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $countResult = $stmt->get_result();
        $totalRow = $countResult->fetch_assoc();
        $total = $totalRow['total'] ?? 0;
        $stmt->close();
        
        // Get posts data
        $query = "SELECT p.*, u.username, u.name, u.profile_url, u.email, u.country,
                         (SELECT COUNT(*) FROM post_likes pl WHERE pl.post_id = p.id) as actual_likes,
                         (SELECT COUNT(*) FROM post_comments pc WHERE pc.post_id = p.id) as actual_comments
                  FROM user_posts p
                  LEFT JOIN users u ON p.user_id = u.id
                  WHERE $where
                  ORDER BY $order_by
                  LIMIT ? OFFSET ?";
        
        $params[] = $limit;
        $params[] = $offset;
        $types .= "ii";
        
        $stmt = $conn->prepare($query);
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        
        $posts = [];
        while ($row = $result->fetch_assoc()) {
            // Get hashtags for this post
            $hashtags = [];
            $tagStmt = $conn->prepare("SELECT hashtag FROM post_hashtags WHERE post_id = ?");
            if ($tagStmt) {
                $tagStmt->bind_param("i", $row['id']);
                $tagStmt->execute();
                $tagResult = $tagStmt->get_result();
                while ($tag = $tagResult->fetch_assoc()) {
                    $hashtags[] = $tag['hashtag'];
                }
                $tagStmt->close();
            }
            
            // Get comments preview
            $comments = [];
            $commentStmt = $conn->prepare("SELECT c.*, u.username, u.name, u.profile_url 
                                          FROM post_comments c
                                          LEFT JOIN users u ON c.user_id = u.id
                                          WHERE c.post_id = ?
                                          ORDER BY c.created_at DESC
                                          LIMIT 3");
            if ($commentStmt) {
                $commentStmt->bind_param("i", $row['id']);
                $commentStmt->execute();
                $commentResult = $commentStmt->get_result();
                while ($comment = $commentResult->fetch_assoc()) {
                    $cProfile = !empty($comment['profile_url']) ? 
                        (function_exists('shaheen_public_url') ? shaheen_public_url($comment['profile_url']) : $comment['profile_url']) : null;
                    $comments[] = [
                        'id' => $comment['id'],
                        'user_id' => $comment['user_id'],
                        'username' => $comment['username'] ?? 'User',
                        'user_name' => $comment['name'] ?? $comment['username'] ?? 'User',
                        'profile_url' => $cProfile,
                        'comment' => $comment['comment'],
                        'created_at' => $comment['created_at'],
                        'formatted_date' => date('M d, Y H:i', strtotime($comment['created_at']))
                    ];
                }
                $commentStmt->close();
            }
            
            $postProfile = !empty($row['profile_url']) ? 
                (function_exists('shaheen_public_url') ? shaheen_public_url($row['profile_url']) : $row['profile_url']) : null;
            $postMedia = !empty($row['media_url']) ? 
                (function_exists('shaheen_public_url') ? shaheen_public_url($row['media_url']) : $row['media_url']) : null;

            $mediaPreview = null;
            if ($row['media_type'] === 'image') {
                $mediaPreview = $postMedia;
            } elseif ($row['media_type'] === 'video') {
                if ($postMedia && strpos($postMedia, 'youtube.com') !== false) {
                    $mediaPreview = 'https://img.youtube.com/vi/' . getYouTubeId($postMedia) . '/0.jpg';
                } else {
                    $mediaPreview = $postMedia;
                }
            }

            $posts[] = [
                'id' => $row['id'],
                'user_id' => $row['user_id'],
                'username' => $row['username'] ?? 'User',
                'user_name' => $row['name'] ?? $row['username'] ?? 'User',
                'profile_url' => $postProfile,
                'user_email' => $row['email'],
                'user_country' => $row['country'],
                'caption' => $row['caption'],
                'media_url' => $postMedia,
                'media_type' => $row['media_type'],
                'media_preview' => $mediaPreview,
                'likes_count' => (int) ($row['actual_likes'] ?? $row['likes_count'] ?? 0),
                'comments_count' => (int) ($row['actual_comments'] ?? $row['comments_count'] ?? 0),
                'visibility' => $row['visibility'],
                'is_active' => (bool)$row['is_active'],
                'hashtags' => $hashtags,
                'comments_preview' => $comments,
                'created_at' => $row['created_at'],
                'formatted_date' => date('M d, Y H:i', strtotime($row['created_at'])),
                'time_ago' => timeAgo($row['created_at'])
            ];
        }
        
        $stmt->close();
        
        // Get statistics
        $statsQuery = "SELECT 
                        COUNT(*) as total_posts,
                        SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active_posts,
                        SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) as inactive_posts,
                        SUM(CASE WHEN media_type = 'image' THEN 1 ELSE 0 END) as image_posts,
                        SUM(CASE WHEN media_type = 'video' THEN 1 ELSE 0 END) as video_posts,
                        SUM(CASE WHEN media_type = 'text' THEN 1 ELSE 0 END) as text_posts,
                        AVG(likes_count) as avg_likes,
                        AVG(comments_count) as avg_comments
                      FROM user_posts";
        
        $statsStmt = $conn->prepare($statsQuery);
        $statsStmt->execute();
        $statsResult = $statsStmt->get_result();
        $stats = $statsResult->fetch_assoc();
        $statsStmt->close();
        
        echo json_encode([
            'status' => 'success',
            'data' => [
                'posts' => $posts,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'total' => $total,
                    'pages' => ceil($total / $limit)
                ],
                'filters' => [
                    'search' => $search,
                    'user_id' => $user_id,
                    'media_type' => $media_type,
                    'status' => $status,
                    'sort_by' => $sort_by,
                    'date_from' => $date_from,
                    'date_to' => $date_to
                ],
                'statistics' => $stats
            ]
        ]);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()]);
    }
}

function handlePostRequest() {
    global $conn;
    
    $adminId = authenticateAdmin();
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (!$data || !isset($data['action'])) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid request']);
        return;
    }
    
    $action = $data['action'];
    
    switch ($action) {
        case 'update_post_status':
            updatePostStatus($data);
            break;
        case 'bulk_update':
            bulkUpdatePosts($data);
            break;
        default:
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
    }
}

function handleDeleteRequest() {
    global $conn;
    
    $adminId = authenticateAdmin();
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (!$data || !isset($data['post_id'])) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Post ID is required']);
        return;
    }
    
    $postId = intval($data['post_id']);
    
    try {
        // Soft delete (mark as inactive)
        $stmt = $conn->prepare("UPDATE user_posts SET is_active = 0 WHERE id = ?");
        $stmt->bind_param("i", $postId);
        $stmt->execute();
        
        if ($stmt->affected_rows > 0) {
            // Log the action in admin_logs table
            $action = "post_deleted";
            $logStmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, target_user_id, old_value, new_value) 
                                      VALUES (?, ?, ?, ?, ?)");
            
            // Get post owner for logging
            $ownerStmt = $conn->prepare("SELECT user_id FROM user_posts WHERE id = ?");
            $ownerStmt->bind_param("i", $postId);
            $ownerStmt->execute();
            $ownerResult = $ownerStmt->get_result();
            $owner = $ownerResult->fetch_assoc();
            $ownerStmt->close();
            
            $userId = $owner ? $owner['user_id'] : 0;
            $logStmt->bind_param("issii", $adminId, $action, $userId, $postId, 0);
            $logStmt->execute();
            $logStmt->close();
            
            echo json_encode([
                'status' => 'success',
                'message' => 'Post deleted successfully',
                'post_id' => $postId
            ]);
        } else {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'Post not found']);
        }
        
        $stmt->close();
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Error deleting post: ' . $e->getMessage()]);
    }
}

function updatePostStatus($data) {
    global $conn;
    
    $postId = isset($data['post_id']) ? intval($data['post_id']) : 0;
    $isActive = isset($data['is_active']) ? intval($data['is_active']) : 1;
    
    if ($postId <= 0) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid post ID']);
        return;
    }
    
    try {
        $stmt = $conn->prepare("UPDATE user_posts SET is_active = ? WHERE id = ?");
        $stmt->bind_param("ii", $isActive, $postId);
        $stmt->execute();
        
        if ($stmt->affected_rows > 0) {
            $statusText = $isActive ? 'activated' : 'deactivated';
            echo json_encode([
                'status' => 'success',
                'message' => "Post $statusText successfully",
                'post_id' => $postId,
                'is_active' => $isActive
            ]);
        } else {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'Post not found']);
        }
        
        $stmt->close();
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Error updating post: ' . $e->getMessage()]);
    }
}

function bulkUpdatePosts($data) {
    global $conn;
    
    $postIds = isset($data['post_ids']) ? $data['post_ids'] : [];
    $action = isset($data['action']) ? $data['action'] : '';
    
    if (empty($postIds) || !is_array($postIds)) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'No posts selected']);
        return;
    }
    
    if (!in_array($action, ['activate', 'deactivate', 'delete'])) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid bulk action']);
        return;
    }
    
    try {
        $ids = implode(',', array_map('intval', $postIds));
        
        if ($action === 'delete') {
            $query = "UPDATE user_posts SET is_active = 0 WHERE id IN ($ids)";
            $message = "deleted";
        } elseif ($action === 'activate') {
            $query = "UPDATE user_posts SET is_active = 1 WHERE id IN ($ids)";
            $message = "activated";
        } elseif ($action === 'deactivate') {
            $query = "UPDATE user_posts SET is_active = 0 WHERE id IN ($ids)";
            $message = "deactivated";
        }
        
        $result = $conn->query($query);
        
        if ($result && $conn->affected_rows > 0) {
            echo json_encode([
                'status' => 'success',
                'message' => count($postIds) . " posts $message successfully",
                'affected_rows' => $conn->affected_rows
            ]);
        } else {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'No posts were updated']);
        }
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Error performing bulk action: ' . $e->getMessage()]);
    }
}

function getYouTubeId($url) {
    $pattern = '/(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/\s]{11})/i';
    preg_match($pattern, $url, $matches);
    return isset($matches[1]) ? $matches[1] : '';
}

function timeAgo($date) {
    $timestamp = strtotime($date);
    $currentTime = time();
    $timeDifference = $currentTime - $timestamp;
    
    $seconds = $timeDifference;
    $minutes = round($seconds / 60);
    $hours = round($seconds / 3600);
    $days = round($seconds / 86400);
    $weeks = round($seconds / 604800);
    $months = round($seconds / 2592000);
    $years = round($seconds / 31536000);
    
    if ($seconds <= 60) {
        return "Just now";
    } elseif ($minutes <= 60) {
        return $minutes . " min ago";
    } elseif ($hours <= 24) {
        return $hours . " hour" . ($hours == 1 ? "" : "s") . " ago";
    } elseif ($days <= 7) {
        return $days . " day" . ($days == 1 ? "" : "s") . " ago";
    } elseif ($weeks <= 4.3) {
        return $weeks . " week" . ($weeks == 1 ? "" : "s") . " ago";
    } elseif ($months <= 12) {
        return $months . " month" . ($months == 1 ? "" : "s") . " ago";
    } else {
        return $years . " year" . ($years == 1 ? "" : "s") . " ago";
    }
}

$conn->close();
?>






















































































































































