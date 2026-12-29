<?php
/**
 * MOMENTS MANAGEMENT API
 * Admin panel for managing user posts (Moments)
 * Endpoint: moments_management.php
 * Method: POST
 * Parameters: action, [moment_id, ...other fields]
 * 
 */

include 'config.php';
header('Content-Type: application/json');

// ✅ Input validation
$action = $_POST['action'] ?? '';
$admin_id = isset($_POST['admin_id']) ? intval($_POST['admin_id']) : 0;

// ✅ Validate required action and admin_id
if (empty($action) || $admin_id <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Missing required fields: action and admin_id"
    ]);
    exit;
}

// ✅ Validate action types
$valid_actions = [
    'get_all_moments', 'approve_moment', 'reject_moment', 'delete_moment', 
    'feature_moment', 'get_moment_comments', 'create_moment', 'get_moment'
];
if (!in_array($action, $valid_actions)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid action. Use: get_all_moments, approve_moment, reject_moment, delete_moment, feature_moment, get_moment_comments, create_moment, get_moment"
    ]);
    exit;
}

// ✅ Verify admin privileges
$admin_check = $conn->query("SELECT id FROM admins WHERE id = $admin_id AND role = 'admin'");
if ($admin_check->num_rows === 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Admin not found or insufficient privileges"
    ]);
    exit;
}

/**
 * Handle media upload for moments
 */
function handleMomentMediaUpload($file_key, $upload_dir) {
    if (!isset($_FILES[$file_key]) || $_FILES[$file_key]['error'] !== UPLOAD_ERR_OK) {
        return '';
    }
    
    $file = $_FILES[$file_key];
    $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    $allowed_image_extensions = ['jpg', 'jpeg', 'png', 'gif'];
    $allowed_video_extensions = ['mp4', 'mov', 'avi', 'mkv'];
    
    if (in_array($file_extension, $allowed_image_extensions) || in_array($file_extension, $allowed_video_extensions)) {
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        $filename = uniqid() . '_' . time() . '.' . $file_extension;
        $target_path = $upload_dir . $filename;
        
        if (move_uploaded_file($file['tmp_name'], $target_path)) {
            return $target_path;
        }
    }
    
    return '';
}

try {
    switch ($action) {
        case 'get_all_moments':
            // ✅ Get all moments with filters
            $status_filter = $_POST['status_filter'] ?? '';
            $visibility_filter = $_POST['visibility_filter'] ?? '';
            $username_filter = $_POST['username_filter'] ?? '';
            $limit = isset($_POST['limit']) ? intval($_POST['limit']) : 50;
            $offset = isset($_POST['offset']) ? intval($_POST['offset']) : 0;
            
            $query = "SELECT * FROM moments WHERE 1=1";
            $params = [];
            $types = "";
            
            if (!empty($status_filter)) {
                $query .= " AND status = ?";
                $params[] = $status_filter;
                $types .= "s";
            }
            
            if (!empty($visibility_filter)) {
                $query .= " AND visibility = ?";
                $params[] = $visibility_filter;
                $types .= "s";
            }
            
            if (!empty($username_filter)) {
                $query .= " AND username LIKE ?";
                $params[] = "%$username_filter%";
                $types .= "s";
            }
            
            $query .= " ORDER BY 
                CASE 
                    WHEN status = 'featured' THEN 1
                    WHEN status = 'approved' THEN 2
                    WHEN status = 'pending' THEN 3
                    ELSE 4
                END, 
                created_at DESC 
                LIMIT ? OFFSET ?";
            
            $params[] = $limit;
            $params[] = $offset;
            $types .= "ii";
            
            $get_all_stmt = $conn->prepare($query);
            
            if (!empty($params)) {
                $get_all_stmt->bind_param($types, ...$params);
            }
            
            $get_all_stmt->execute();
            $result = $get_all_stmt->get_result();
            
            $moments = [];
            while ($row = $result->fetch_assoc()) {
                $moments[] = $row;
            }
            
            // Get total count for pagination
            $count_query = "SELECT COUNT(*) as total FROM moments WHERE 1=1";
            if (!empty($status_filter)) $count_query .= " AND status = '$status_filter'";
            if (!empty($visibility_filter)) $count_query .= " AND visibility = '$visibility_filter'";
            if (!empty($username_filter)) $count_query .= " AND username LIKE '%$username_filter%'";
            
            $count_result = $conn->query($count_query);
            $total_count = $count_result->fetch_assoc()['total'];
            
            echo json_encode([
                "status" => "success",
                "message" => "Moments retrieved successfully",
                "data" => [
                    "total_moments" => $total_count,
                    "returned_moments" => count($moments),
                    "moments" => $moments
                ]
            ]);
            break;

        case 'approve_moment':
            // ✅ Approve a moment
            $moment_id = isset($_POST['moment_id']) ? intval($_POST['moment_id']) : 0;
            
            if ($moment_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Valid moment_id is required"
                ]);
                exit;
            }
            
            $update_stmt = $conn->prepare("UPDATE moments SET status = 'approved', updated_at = NOW() WHERE id = ?");
            $update_stmt->bind_param("i", $moment_id);
            
            if ($update_stmt->execute()) {
                // Get updated moment
                $get_moment = $conn->prepare("SELECT * FROM moments WHERE id = ?");
                $get_moment->bind_param("i", $moment_id);
                $get_moment->execute();
                $moment_data = $get_moment->get_result()->fetch_assoc();
                
                echo json_encode([
                    "status" => "success",
                    "message" => "Moment approved successfully",
                    "data" => $moment_data
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to approve moment"
                ]);
            }
            break;

        case 'reject_moment':
            // ✅ Reject a moment
            $moment_id = isset($_POST['moment_id']) ? intval($_POST['moment_id']) : 0;
            $rejection_reason = $_POST['rejection_reason'] ?? '';
            
            if ($moment_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Valid moment_id is required"
                ]);
                exit;
            }
            
            $update_stmt = $conn->prepare("UPDATE moments SET status = 'rejected', updated_at = NOW() WHERE id = ?");
            $update_stmt->bind_param("i", $moment_id);
            
            if ($update_stmt->execute()) {
                // Get updated moment
                $get_moment = $conn->prepare("SELECT * FROM moments WHERE id = ?");
                $get_moment->bind_param("i", $moment_id);
                $get_moment->execute();
                $moment_data = $get_moment->get_result()->fetch_assoc();
                
                $response_data = $moment_data;
                if (!empty($rejection_reason)) {
                    $response_data['rejection_reason'] = $rejection_reason;
                }
                
                echo json_encode([
                    "status" => "success",
                    "message" => "Moment rejected successfully",
                    "data" => $response_data
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to reject moment"
                ]);
            }
            break;

        case 'delete_moment':
            // ✅ Delete a moment and its comments
            $moment_id = isset($_POST['moment_id']) ? intval($_POST['moment_id']) : 0;
            
            if ($moment_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Valid moment_id is required"
                ]);
                exit;
            }
            
            // Start transaction
            $conn->begin_transaction();
            
            try {
                // Delete comments first
                $delete_comments = $conn->prepare("DELETE FROM moment_comments WHERE moment_id = ?");
                $delete_comments->bind_param("i", $moment_id);
                $delete_comments->execute();
                
                // Delete moment
                $delete_moment = $conn->prepare("DELETE FROM moments WHERE id = ?");
                $delete_moment->bind_param("i", $moment_id);
                $delete_moment->execute();
                
                $conn->commit();
                
                echo json_encode([
                    "status" => "success",
                    "message" => "Moment and associated comments deleted successfully"
                ]);
                
            } catch (Exception $e) {
                $conn->rollback();
                throw $e;
            }
            break;

        case 'feature_moment':
            // ✅ Feature a moment (highlight on top)
            $moment_id = isset($_POST['moment_id']) ? intval($_POST['moment_id']) : 0;
            
            if ($moment_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Valid moment_id is required"
                ]);
                exit;
            }
            
            $update_stmt = $conn->prepare("UPDATE moments SET status = 'featured', updated_at = NOW() WHERE id = ?");
            $update_stmt->bind_param("i", $moment_id);
            
            if ($update_stmt->execute()) {
                // Get updated moment
                $get_moment = $conn->prepare("SELECT * FROM moments WHERE id = ?");
                $get_moment->bind_param("i", $moment_id);
                $get_moment->execute();
                $moment_data = $get_moment->get_result()->fetch_assoc();
                
                echo json_encode([
                    "status" => "success",
                    "message" => "Moment featured successfully",
                    "data" => $moment_data
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to feature moment"
                ]);
            }
            break;

        case 'get_moment_comments':
            // ✅ Get all comments for a moment
            $moment_id = isset($_POST['moment_id']) ? intval($_POST['moment_id']) : 0;
            $limit = isset($_POST['limit']) ? intval($_POST['limit']) : 50;
            $offset = isset($_POST['offset']) ? intval($_POST['offset']) : 0;
            
            if ($moment_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Valid moment_id is required"
                ]);
                exit;
            }
            
            $comments_stmt = $conn->prepare("
                SELECT * FROM moment_comments 
                WHERE moment_id = ? 
                ORDER BY created_at DESC 
                LIMIT ? OFFSET ?
            ");
            $comments_stmt->bind_param("iii", $moment_id, $limit, $offset);
            $comments_stmt->execute();
            $result = $comments_stmt->get_result();
            
            $comments = [];
            while ($row = $result->fetch_assoc()) {
                $comments[] = $row;
            }
            
            // Get total comment count
            $count_stmt = $conn->prepare("SELECT COUNT(*) as total FROM moment_comments WHERE moment_id = ?");
            $count_stmt->bind_param("i", $moment_id);
            $count_stmt->execute();
            $count_result = $count_stmt->get_result();
            $total_comments = $count_result->fetch_assoc()['total'];
            
            echo json_encode([
                "status" => "success",
                "message" => "Comments retrieved successfully",
                "data" => [
                    "moment_id" => $moment_id,
                    "total_comments" => $total_comments,
                    "returned_comments" => count($comments),
                    "comments" => $comments
                ]
            ]);
            break;

        case 'create_moment':
            // ✅ Create official admin moment/post
            $caption = $_POST['caption'] ?? '';
            $visibility = $_POST['visibility'] ?? 'all';
            $country = $_POST['country'] ?? '';
            $username = $_POST['username'] ?? 'Admin';
            
            if (empty($caption)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Caption is required"
                ]);
                exit;
            }
            
            // Validate visibility
            $valid_visibility = ['all', 'country', 'vip_only'];
            if (!in_array($visibility, $valid_visibility)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Invalid visibility. Use: all, country, vip_only"
                ]);
                exit;
            }
            
            // Handle media upload
            $media_url = handleMomentMediaUpload('media_file', 'uploads/moments/');
            $media_type = 'image'; // Default
            
            if (!empty($media_url)) {
                $file_extension = strtolower(pathinfo($media_url, PATHINFO_EXTENSION));
                $video_extensions = ['mp4', 'mov', 'avi', 'mkv'];
                if (in_array($file_extension, $video_extensions)) {
                    $media_type = 'video';
                }
            }
            
            // Create moment
            $create_stmt = $conn->prepare("
                INSERT INTO moments 
                (user_id, username, caption, media_url, media_type, status, visibility, country) 
                VALUES (?, ?, ?, ?, ?, 'approved', ?, ?)
            ");
            $create_stmt->bind_param("isssss", $admin_id, $username, $caption, $media_url, $media_type, $visibility, $country);
            
            if ($create_stmt->execute()) {
                $moment_id = $create_stmt->insert_id;
                
                // Get created moment
                $get_moment = $conn->prepare("SELECT * FROM moments WHERE id = ?");
                $get_moment->bind_param("i", $moment_id);
                $get_moment->execute();
                $moment_data = $get_moment->get_result()->fetch_assoc();
                
                echo json_encode([
                    "status" => "success",
                    "message" => "Official moment created successfully",
                    "data" => $moment_data
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to create official moment"
                ]);
            }
            break;

        case 'get_moment':
            // ✅ Get specific moment with details
            $moment_id = isset($_POST['moment_id']) ? intval($_POST['moment_id']) : 0;
            
            if ($moment_id <= 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Valid moment_id is required"
                ]);
                exit;
            }
            
            $get_stmt = $conn->prepare("SELECT * FROM moments WHERE id = ?");
            $get_stmt->bind_param("i", $moment_id);
            $get_stmt->execute();
            $result = $get_stmt->get_result();
            
            if ($result->num_rows > 0) {
                $moment_data = $result->fetch_assoc();
                
                // Get comment count
                $comment_count_stmt = $conn->prepare("SELECT COUNT(*) as comment_count FROM moment_comments WHERE moment_id = ?");
                $comment_count_stmt->bind_param("i", $moment_id);
                $comment_count_stmt->execute();
                $comment_count_result = $comment_count_stmt->get_result();
                $comment_count = $comment_count_result->fetch_assoc()['comment_count'];
                
                $moment_data['actual_comments_count'] = $comment_count;
                
                echo json_encode([
                    "status" => "success",
                    "message" => "Moment retrieved successfully",
                    "data" => $moment_data
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Moment not found"
                ]);
            }
            break;
    }
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
