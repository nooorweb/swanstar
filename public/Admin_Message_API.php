<?php
/**
 * ADMIN MESSAGE API
 * Allows super admin to send messages/announcements to all users
 * Endpoint: Admin_Message_API.php
 * Method: POST
 * Parameters: action, [message_id, message_type, title, content, image, country, is_global]
 * 
 */

// ✅ Start session and include config
session_start();
include 'config.php';
include_once __DIR__ . '/coin_seller_helpers.php';

$fcm_config = __DIR__ . '/fcm_config.php';
if (is_file($fcm_config)) {
    include_once $fcm_config;
}
include_once __DIR__ . '/fcm_send_helper.php';

header('Content-Type: application/json');

// Do NOT error_log every request — under admin polling this floods nginx error.log
// and burns disk I/O, starving game callbacks (HivePlay/SUD).

// ✅ Input validation
$action = $_POST['action'] ?? '';
$message_id = isset($_POST['message_id']) ? intval($_POST['message_id']) : null;
$message_type = $_POST['message_type'] ?? '';
$title = $_POST['title'] ?? '';
$content = $_POST['content'] ?? '';
$country = $_POST['country'] ?? 'global';
$is_global = isset($_POST['is_global']) ? intval($_POST['is_global']) : 1;

// ✅ Validate required action
if (empty($action)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Action parameter is required"
    ]);
    exit;
}

// ✅ Validate action types
$valid_actions = ['send', 'get', 'delete', 'get_all'];
if (!in_array($action, $valid_actions)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid action. Use: send, get, delete, get_all"
    ]);
    exit;
}

// ✅ Validate message types for send action
$valid_message_types = ['system', 'event', 'application'];
if ($action === 'send' && !in_array($message_type, $valid_message_types)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid message type. Use: system, event, application"
    ]);
    exit;
}

try {
    switch ($action) {
        case 'send':
            // ✅ Send message to all users
            if (empty($title) || empty($content) || empty($message_type)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Title, content and message_type are required"
                ]);
                exit;
            }

            // ✅ Handle image upload for system and event messages
            $image_path = '';
            if (in_array($message_type, ['system', 'event']) && 
                isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                
                // Fix upload directory path - use absolute path
                $upload_dir = __DIR__ . '/uploads/messages/';
                
                // Create directory if it doesn't exist
                if (!is_dir($upload_dir)) {
                    if (!mkdir($upload_dir, 0755, true)) {
                        error_log("Failed to create directory: $upload_dir");
                        echo json_encode([
                            "status" => "error", 
                            "message" => "Failed to create upload directory"
                        ]);
                        exit;
                    }
                }

                // Check if directory is writable
                if (!is_writable($upload_dir)) {
                    error_log("Upload directory not writable: $upload_dir");
                    echo json_encode([
                        "status" => "error", 
                        "message" => "Upload directory is not writable"
                    ]);
                    exit;
                }

                // Validate file type
                $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/jpg'];
                $file_type = $_FILES['image']['type'];
                
                if (!in_array($file_type, $allowed_types)) {
                    echo json_encode([
                        "status" => "error", 
                        "message" => "Invalid file type. Only JPG, PNG, GIF are allowed"
                    ]);
                    exit;
                }

                // Validate file size (2MB max)
                if ($_FILES['image']['size'] > 2 * 1024 * 1024) {
                    echo json_encode([
                        "status" => "error", 
                        "message" => "File too large. Maximum size is 2MB"
                    ]);
                    exit;
                }

                $file_extension = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
                $filename = 'message_' . time() . '_' . uniqid() . '.' . $file_extension;
                $target_path = $upload_dir . $filename;
                
                if (move_uploaded_file($_FILES['image']['tmp_name'], $target_path)) {
                    // Store relative path for database
                    $image_path = 'uploads/messages/' . $filename;
                    error_log("Image uploaded successfully: $image_path");
                } else {
                    error_log("Failed to move uploaded file: " . $_FILES['image']['error']);
                    echo json_encode([
                        "status" => "error", 
                        "message" => "Failed to upload image. Error: " . $_FILES['image']['error']
                    ]);
                    exit;
                }
            } else if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
                // If there was an upload error other than "no file"
                $upload_errors = [
                    UPLOAD_ERR_INI_SIZE => 'File too large (server limit)',
                    UPLOAD_ERR_FORM_SIZE => 'File too large (form limit)',
                    UPLOAD_ERR_PARTIAL => 'File upload was incomplete',
                    UPLOAD_ERR_NO_TMP_DIR => 'No temporary directory',
                    UPLOAD_ERR_CANT_WRITE => 'Cannot write to disk',
                    UPLOAD_ERR_EXTENSION => 'File upload stopped by extension'
                ];
                
                $error_msg = $upload_errors[$_FILES['image']['error']] ?? 'Unknown upload error';
                echo json_encode([
                    "status" => "error", 
                    "message" => "Upload failed: " . $error_msg
                ]);
                exit;
            }

            // ✅ Insert message into database
            $insert_stmt = $conn->prepare("
                INSERT INTO admin_messages (message_type, title, content, message, image_path, country, is_global, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $insert_stmt->bind_param("ssssssi", $message_type, $title, $content, $content, $image_path, $country, $is_global);
            
            if ($insert_stmt->execute()) {
                $new_message_id = $insert_stmt->insert_id;
                
                // Fast bulk distribute into user_messages (avoid per-user INSERT + FCM blocking the admin UI)
                $users_affected = 0;
                if ($is_global == 1) {
                    $bulk = $conn->prepare("
                        INSERT IGNORE INTO user_messages (user_id, message_id, is_read, created_at)
                        SELECT id, ?, 0, NOW() FROM users
                    ");
                    $bulk->bind_param("i", $new_message_id);
                } else {
                    $bulk = $conn->prepare("
                        INSERT IGNORE INTO user_messages (user_id, message_id, is_read, created_at)
                        SELECT id, ?, 0, NOW() FROM users WHERE country = ?
                    ");
                    $bulk->bind_param("is", $new_message_id, $country);
                }
                if ($bulk && $bulk->execute()) {
                    $users_affected = $bulk->affected_rows;
                } else {
                    error_log("Admin_Message_API bulk distribute failed: " . $conn->error);
                }
                if ($bulk) {
                    $bulk->close();
                }

                // Respond immediately so admin UI never hangs on FCM
                $get_message = $conn->prepare("SELECT * FROM admin_messages WHERE id = ?");
                $get_message->bind_param("i", $new_message_id);
                $get_message->execute();
                $message_data = $get_message->get_result()->fetch_assoc();
                $get_message->close();

                echo json_encode([
                    "status" => "success",
                    "message" => "Message sent successfully to $users_affected users",
                    "data" => $message_data
                ]);

                // Optional FCM after response is flushed (non-blocking for browser)
                if (function_exists('fastcgi_finish_request')) {
                    @fastcgi_finish_request();
                } else {
                    @ob_flush();
                    @flush();
                }

                if (function_exists('send_fcm_to_user')) {
                    $fcm_users = [];
                    if ($is_global == 1) {
                        $fr = $conn->query("SELECT id FROM users");
                    } else {
                        $fs = $conn->prepare("SELECT id FROM users WHERE country = ?");
                        $fs->bind_param("s", $country);
                        $fs->execute();
                        $fr = $fs->get_result();
                    }
                    if ($fr) {
                        while ($u = $fr->fetch_assoc()) {
                            $fcm_users[] = (int)$u['id'];
                        }
                    }
                    $body = strlen($content) > 120 ? substr($content, 0, 117) . '...' : $content;
                    foreach ($fcm_users as $uid) {
                        try {
                            if (function_exists('fcm_notify_assistant')) {
                                fcm_notify_assistant($conn, $uid, $title !== '' ? $title : 'Swan Star Assistant', $body, [
                                    'type' => 'admin',
                                    'message_type' => 'admin',
                                    'message_id' => (string) $new_message_id,
                                    'sender_id' => '0',
                                    'sender_name' => 'Admin',
                                    'chatroom_id' => (string) $new_message_id,
                                ]);
                            } else {
                                send_fcm_to_user($conn, $uid, $title, $body, [
                                    'type' => 'admin',
                                    'sender_id' => '0',
                                    'sender_name' => 'Admin',
                                    'chatroom_id' => (string) $new_message_id,
                                    'title' => $title,
                                    'body' => $body,
                                ]);
                            }
                        } catch (Throwable $t) {
                            error_log("Admin message FCM failed for user $uid: " . $t->getMessage());
                        }
                    }
                }
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to send message: " . $conn->error
                ]);
            }
            break;

        case 'get':
            // ✅ Get specific message
            if (empty($message_id)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Message ID is required"
                ]);
                exit;
            }

            $get_stmt = $conn->prepare("SELECT * FROM admin_messages WHERE id = ?");
            $get_stmt->bind_param("i", $message_id);
            $get_stmt->execute();
            $result = $get_stmt->get_result();
            
            if ($result->num_rows > 0) {
                $message_data = $result->fetch_assoc();
                
                // ✅ Get delivery statistics
                $stats_stmt = $conn->prepare("
                    SELECT 
                        COUNT(*) as total_recipients,
                        SUM(is_read) as read_count
                    FROM user_messages 
                    WHERE message_id = ?
                ");
                $stats_stmt->bind_param("i", $message_id);
                $stats_stmt->execute();
                $stats_result = $stats_stmt->get_result();
                $stats = $stats_result->fetch_assoc();
                
                $message_data['delivery_stats'] = $stats;
                
                echo json_encode([
                    "status" => "success",
                    "message" => "Message retrieved successfully",
                    "data" => $message_data
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Message not found"
                ]);
            }
            break;

        case 'delete':
            // ✅ Delete message
            if (empty($message_id)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Message ID is required for deletion"
                ]);
                exit;
            }

            // ✅ Delete from user_messages first (foreign key constraint)
            $delete_user_msgs = $conn->prepare("DELETE FROM user_messages WHERE message_id = ?");
            $delete_user_msgs->bind_param("i", $message_id);
            $delete_user_msgs->execute();
            
            // ✅ Delete from admin_messages
            $delete_stmt = $conn->prepare("DELETE FROM admin_messages WHERE id = ?");
            $delete_stmt->bind_param("i", $message_id);
            
            if ($delete_stmt->execute()) {
                echo json_encode([
                    "status" => "success",
                    "message" => "Message deleted successfully"
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to delete message: " . $conn->error
                ]);
            }
            break;

        case 'get_all':
            // ✅ Get all messages with statistics
            // Hide private Assistant notices (coin seller credit, etc.) from Swan Star Admin feed.
            $type_filter = $_POST['type_filter'] ?? '';
            $limit = isset($_POST['limit']) ? intval($_POST['limit']) : 50;
            $offset = isset($_POST['offset']) ? intval($_POST['offset']) : 0;
            if ($limit < 1) {
                $limit = 50;
            }
            if ($limit > 100) {
                $limit = 100;
            }
            if ($offset < 0) {
                $offset = 0;
            }

            // Short cache — admin UI polls aggressively; uncached SELECTs steal FPM/DB from games.
            $cacheKey = 'admin_msg_get_all_' . md5($type_filter . '|' . $limit . '|' . $offset);
            $cacheFile = sys_get_temp_dir() . '/' . $cacheKey . '.json';
            if (is_file($cacheFile) && (time() - (int) filemtime($cacheFile)) < 15) {
                $cached = @file_get_contents($cacheFile);
                if (is_string($cached) && $cached !== '') {
                    echo $cached;
                    break;
                }
            }

            $privateTypes = coin_seller_private_message_types();
            $typePlaceholders = implode(',', array_fill(0, count($privateTypes), '?'));

            $query = "
                SELECT 
                    am.*,
                    0 as total_recipients,
                    0 as read_count
                FROM admin_messages am
                WHERE am.message_type NOT IN ($typePlaceholders)
                  AND COALESCE(am.target_type, 'all') <> 'user'
                  AND COALESCE(am.content, am.message, '') NOT LIKE '%coins by Coin seller%'
                  AND COALESCE(am.content, am.message, '') NOT LIKE '%coins by Coin Seller%'
            ";

            $params = $privateTypes;
            $types = str_repeat('s', count($privateTypes));

            if (!empty($type_filter)) {
                $query .= " AND am.message_type = ?";
                $params[] = $type_filter;
                $types .= "s";
            }

            $query .= " ORDER BY am.created_at DESC LIMIT ? OFFSET ?";
            $params[] = $limit;
            $params[] = $offset;
            $types .= "ii";

            $get_all_stmt = $conn->prepare($query);

            if (!empty($params)) {
                $get_all_stmt->bind_param($types, ...$params);
            }

            $get_all_stmt->execute();
            $result = $get_all_stmt->get_result();

            $messages = [];
            while ($row = $result->fetch_assoc()) {
                $messages[] = $row;
            }

            $payload = json_encode([
                "status" => "success",
                "message" => "Messages retrieved successfully",
                "data" => [
                    "total_messages" => count($messages),
                    "messages" => $messages
                ]
            ]);
            @file_put_contents($cacheFile, $payload);
            echo $payload;
            break;
    }
    
} catch (Exception $e) {
    error_log("Admin_Message_API Error: " . $e->getMessage());
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}

// ✅ Close connection
$conn->close();
?>