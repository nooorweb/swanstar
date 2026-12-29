<?php
/**
 * ADMIN THEME APPROVAL API
 * Handles admin approval/rejection of theme purchase requests
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

include 'config.php';

// Handle OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'POST') {
    handlePostRequest();
} elseif ($method === 'GET') {
    handleGetRequest();
} else {
    echo json_encode([
        "status" => "error",
        "message" => "Method not allowed"
    ]);
    http_response_code(405);
}

function handlePostRequest() {
    global $conn;
    
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'approve_request':
            approvePurchaseRequest($conn);
            break;
        case 'reject_request':
            rejectPurchaseRequest($conn);
            break;
        case 'update_request_status':
            updateRequestStatus($conn);
            break;
        case 'bulk_approve':
            bulkApproveRequests($conn);
            break;
        case 'bulk_reject':
            bulkRejectRequests($conn);
            break;
        default:
            echo json_encode([
                "status" => "error",
                "message" => "Invalid action"
            ]);
    }
}

function handleGetRequest() {
    global $conn;
    
    $action = $_GET['action'] ?? '';
    
    switch ($action) {
        case 'get_pending_requests':
            getPendingRequests($conn);
            break;
        case 'get_all_requests':
            getAllRequests($conn);
            break;
        case 'get_request_details':
            getRequestDetails($conn);
            break;
        case 'get_stats':
            getApprovalStats($conn);
            break;
        default:
            echo json_encode([
                "status" => "error",
                "message" => "Invalid action"
            ]);
    }
}

// Function to get pending requests
function getPendingRequests($conn) {
    $search = $_GET['search'] ?? '';
    $page = $_GET['page'] ?? 1;
    $limit = $_GET['limit'] ?? 20;
    $offset = ($page - 1) * $limit;
    
    $search_like = "%$search%";
    
    $query = "
        SELECT 
            rtr.*,
            r.name as room_name,
            r.room_code,
            rt.name as theme_name,
            rt.theme_image,
            u.username as user_name,
            u.profile_image as user_profile,
            u.gold_coins as user_gold_coins,
            u.diamond_coins as user_diamond_coins
        FROM room_theme_requests rtr
        JOIN rooms r ON rtr.room_id = r.id
        JOIN room_themes rt ON rtr.theme_id = rt.id
        JOIN users u ON rtr.user_id = u.id
        WHERE rtr.status = 'pending'
        AND (r.name LIKE ? OR rt.name LIKE ? OR u.username LIKE ? OR r.room_code LIKE ?)
        ORDER BY rtr.requested_at DESC
        LIMIT ? OFFSET ?
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ssssii", $search_like, $search_like, $search_like, $search_like, $limit, $offset);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $requests = [];
    while ($row = $result->fetch_assoc()) {
        if ($row['theme_image']) {
            $row['theme_image'] = 'https://swanstarvoice.online/' . $row['theme_image'];
        }
        if ($row['user_profile']) {
            $row['user_profile'] = 'https://swanstarvoice.online/' . $row['user_profile'];
        }
        if ($row['screenshot_path']) {
            $row['screenshot_path'] = 'https://swanstarvoice.online/' . $row['screenshot_path'];
        }
        $requests[] = $row;
    }
    
    // Get total count
    $count_query = "
        SELECT COUNT(*) as total 
        FROM room_theme_requests rtr
        JOIN rooms r ON rtr.room_id = r.id
        JOIN room_themes rt ON rtr.theme_id = rt.id
        JOIN users u ON rtr.user_id = u.id
        WHERE rtr.status = 'pending'
        AND (r.name LIKE ? OR rt.name LIKE ? OR u.username LIKE ? OR r.room_code LIKE ?)
    ";
    
    $count_stmt = $conn->prepare($count_query);
    $count_stmt->bind_param("ssss", $search_like, $search_like, $search_like, $search_like);
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    $total_data = $count_result->fetch_assoc();
    
    echo json_encode([
        "status" => "success",
        "data" => $requests,
        "total" => $total_data['total'],
        "page" => (int)$page,
        "limit" => (int)$limit,
        "total_pages" => ceil($total_data['total'] / $limit)
    ]);
}

// Function to get all requests with filters
function getAllRequests($conn) {
    $search = $_GET['search'] ?? '';
    $status = $_GET['status'] ?? '';
    $start_date = $_GET['start_date'] ?? '';
    $end_date = $_GET['end_date'] ?? '';
    $page = $_GET['page'] ?? 1;
    $limit = $_GET['limit'] ?? 20;
    $offset = ($page - 1) * $limit;
    
    $where_conditions = ["1=1"];
    $params = [];
    $types = "";
    
    if (!empty($search)) {
        $where_conditions[] = "(r.name LIKE ? OR rt.name LIKE ? OR u.username LIKE ? OR r.room_code LIKE ?)";
        $search_like = "%$search%";
        $params = array_merge($params, [$search_like, $search_like, $search_like, $search_like]);
        $types .= "ssss";
    }
    
    if (!empty($status) && in_array($status, ['pending', 'approved', 'rejected'])) {
        $where_conditions[] = "rtr.status = ?";
        $params[] = $status;
        $types .= "s";
    }
    
    if (!empty($start_date)) {
        $where_conditions[] = "DATE(rtr.requested_at) >= ?";
        $params[] = $start_date;
        $types .= "s";
    }
    
    if (!empty($end_date)) {
        $where_conditions[] = "DATE(rtr.requested_at) <= ?";
        $params[] = $end_date;
        $types .= "s";
    }
    
    $where_clause = implode(" AND ", $where_conditions);
    
    $query = "
        SELECT 
            rtr.*,
            r.name as room_name,
            r.room_code,
            rt.name as theme_name,
            rt.theme_image,
            u.username as user_name,
            a.username as admin_name
        FROM room_theme_requests rtr
        JOIN rooms r ON rtr.room_id = r.id
        JOIN room_themes rt ON rtr.theme_id = rt.id
        JOIN users u ON rtr.user_id = u.id
        LEFT JOIN admins a ON rtr.admin_id = a.id
        WHERE $where_clause
        ORDER BY rtr.requested_at DESC
        LIMIT ? OFFSET ?
    ";
    
    $params[] = $limit;
    $params[] = $offset;
    $types .= "ii";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $requests = [];
    while ($row = $result->fetch_assoc()) {
        if ($row['theme_image']) {
            $row['theme_image'] = 'https://swanstarvoice.online/' . $row['theme_image'];
        }
        $requests[] = $row;
    }
    
    // Get total count
    $count_query = "
        SELECT COUNT(*) as total 
        FROM room_theme_requests rtr
        JOIN rooms r ON rtr.room_id = r.id
        JOIN room_themes rt ON rtr.theme_id = rt.id
        JOIN users u ON rtr.user_id = u.id
        WHERE $where_clause
    ";
    
    // Remove limit and offset for count
    array_pop($params); // Remove offset
    array_pop($params); // Remove limit
    $types = substr($types, 0, -2); // Remove 'ii'
    
    $count_stmt = $conn->prepare($count_query);
    if (!empty($params)) {
        $count_stmt->bind_param($types, ...$params);
    }
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    $total_data = $count_result->fetch_assoc();
    
    echo json_encode([
        "status" => "success",
        "data" => $requests,
        "total" => $total_data['total'],
        "page" => (int)$page,
        "limit" => (int)$limit,
        "total_pages" => ceil($total_data['total'] / $limit)
    ]);
}

// Function to get request details
function getRequestDetails($conn) {
    $request_id = $_GET['request_id'] ?? 0;
    
    if ($request_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Request ID is required"
        ]);
        return;
    }
    
    $query = "
        SELECT 
            rtr.*,
            r.name as room_name,
            r.room_code,
            r.creator_id as room_owner_id,
            rt.name as theme_name,
            rt.description as theme_description,
            rt.theme_image,
            rt.price_amount as theme_original_price,
            u.username as user_name,
            u.email as user_email,
            u.country as user_country,
            u.gold_coins as user_gold_coins,
            u.diamond_coins as user_diamond_coins,
            a.username as admin_name,
            a.email as admin_email
        FROM room_theme_requests rtr
        JOIN rooms r ON rtr.room_id = r.id
        JOIN room_themes rt ON rtr.theme_id = rt.id
        JOIN users u ON rtr.user_id = u.id
        LEFT JOIN admins a ON rtr.admin_id = a.id
        WHERE rtr.id = ?
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $request_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Request not found"
        ]);
        return;
    }
    
    $request = $result->fetch_assoc();
    if ($request['theme_image']) {
        $request['theme_image'] = 'https://swanstarvoice.online/' . $request['theme_image'];
    }
    if ($request['screenshot_path']) {
        $request['screenshot_path'] = 'https://swanstarvoice.online/' . $request['screenshot_path'];
    }
    
    echo json_encode([
        "status" => "success",
        "data" => $request
    ]);
}

// Function to approve purchase request
function approvePurchaseRequest($conn) {
    $request_id = $_POST['request_id'] ?? 0;
    $admin_id = $_POST['admin_id'] ?? 0;
    $admin_notes = $_POST['admin_notes'] ?? '';
    
    if ($request_id <= 0 || $admin_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Request ID and Admin ID are required"
        ]);
        return;
    }
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Get request details
        $request_stmt = $conn->prepare("
            SELECT * FROM room_theme_requests 
            WHERE id = ? AND status = 'pending'
            FOR UPDATE
        ");
        $request_stmt->bind_param("i", $request_id);
        $request_stmt->execute();
        $request_result = $request_stmt->get_result();
        
        if ($request_result->num_rows === 0) {
            throw new Exception("Request not found or not pending");
        }
        
        $request_data = $request_result->fetch_assoc();
        
        // Update request status
        $update_request = $conn->prepare("
            UPDATE room_theme_requests 
            SET status = 'approved', 
                admin_id = ?, 
                admin_notes = ?, 
                processed_at = NOW()
            WHERE id = ?
        ");
        $update_request->bind_param("isi", $admin_id, $admin_notes, $request_id);
        $update_request->execute();
        
        // Deactivate any existing theme for this room
        $deactivate_stmt = $conn->prepare("
            UPDATE room_theme_applications 
            SET is_active = 0 
            WHERE room_id = ? AND is_active = 1
        ");
        $deactivate_stmt->bind_param("i", $request_data['room_id']);
        $deactivate_stmt->execute();
        
        // Calculate expiry date
        $applied_at = date('Y-m-d H:i:s');
        $expires_at = date('Y-m-d H:i:s', strtotime("+{$request_data['duration_days']} days"));
        
        // Apply theme to room
        $apply_theme = $conn->prepare("
            INSERT INTO room_theme_applications 
            (room_id, theme_id, applied_by, applied_at, expires_at, price_paid, duration_days, is_active) 
            VALUES (?, ?, ?, ?, ?, ?, ?, 1)
        ");
        $apply_theme->bind_param("iiissdi", 
            $request_data['room_id'], 
            $request_data['theme_id'], 
            $admin_id,
            $applied_at,
            $expires_at,
            $request_data['total_amount'],
            $request_data['duration_days']
        );
        $apply_theme->execute();
        
        // Add transaction record
        $transaction = $conn->prepare("
            INSERT INTO admin_coin_transactions 
            (admin_id, user_id, operation, gold_coins, diamond_coins, reason) 
            VALUES (?, ?, 'deduct', 0, ?, ?)
        ");
        $reason = "Room theme purchase approved - Theme: {$request_data['theme_id']}, Room: {$request_data['room_id']}";
        $transaction->bind_param("iids", $admin_id, $request_data['user_id'], $request_data['total_amount'], $reason);
        $transaction->execute();
        
        // Add admin log
        $admin_log = $conn->prepare("
            INSERT INTO admin_logs 
            (admin_id, action, target_user_id, old_value, new_value) 
            VALUES (?, ?, ?, ?, ?)
        ");
        $action = "approve_theme_purchase";
        $old_value = "pending";
        $new_value = "approved";
        $admin_log->bind_param("sisss", $admin_id, $action, $request_data['user_id'], $old_value, $new_value);
        $admin_log->execute();
        
        // Commit transaction
        $conn->commit();
        
        echo json_encode([
            "status" => "success",
            "message" => "Purchase request approved successfully",
            "request_id" => $request_id,
            "data" => [
                "room_id" => $request_data['room_id'],
                "theme_id" => $request_data['theme_id'],
                "expires_at" => $expires_at,
                "duration_days" => $request_data['duration_days']
            ]
        ]);
        
    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollback();
        
        echo json_encode([
            "status" => "error",
            "message" => "Failed to approve request: " . $e->getMessage()
        ]);
    }
}

// Function to reject purchase request
function rejectPurchaseRequest($conn) {
    $request_id = $_POST['request_id'] ?? 0;
    $admin_id = $_POST['admin_id'] ?? 0;
    $admin_notes = $_POST['admin_notes'] ?? '';
    
    if ($request_id <= 0 || $admin_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Request ID and Admin ID are required"
        ]);
        return;
    }
    
    try {
        // Check if request exists and is pending
        $check_stmt = $conn->prepare("
            SELECT id, user_id FROM room_theme_requests 
            WHERE id = ? AND status = 'pending'
        ");
        $check_stmt->bind_param("i", $request_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows === 0) {
            throw new Exception("Request not found or not pending");
        }
        
        $request_data = $check_result->fetch_assoc();
        
        // Update request status
        $stmt = $conn->prepare("
            UPDATE room_theme_requests 
            SET status = 'rejected', 
                admin_id = ?, 
                admin_notes = ?, 
                processed_at = NOW()
            WHERE id = ?
        ");
        $stmt->bind_param("isi", $admin_id, $admin_notes, $request_id);
        
        if ($stmt->execute()) {
            // Add admin log
            $admin_log = $conn->prepare("
                INSERT INTO admin_logs 
                (admin_id, action, target_user_id, old_value, new_value) 
                VALUES (?, ?, ?, ?, ?)
            ");
            $action = "reject_theme_purchase";
            $old_value = "pending";
            $new_value = "rejected";
            $admin_log->bind_param("sisss", $admin_id, $action, $request_data['user_id'], $old_value, $new_value);
            $admin_log->execute();
            
            echo json_encode([
                "status" => "success",
                "message" => "Purchase request rejected successfully",
                "request_id" => $request_id
            ]);
        } else {
            throw new Exception("Failed to update request");
        }
        
    } catch (Exception $e) {
        echo json_encode([
            "status" => "error",
            "message" => "Failed to reject request: " . $e->getMessage()
        ]);
    }
}

// Function to update request status
function updateRequestStatus($conn) {
    $request_id = $_POST['request_id'] ?? 0;
    $admin_id = $_POST['admin_id'] ?? 0;
    $status = $_POST['status'] ?? '';
    $admin_notes = $_POST['admin_notes'] ?? '';
    
    if ($request_id <= 0 || $admin_id <= 0 || !in_array($status, ['pending', 'approved', 'rejected'])) {
        echo json_encode([
            "status" => "error",
            "message" => "Valid Request ID, Admin ID, and Status are required"
        ]);
        return;
    }
    
    try {
        $stmt = $conn->prepare("
            UPDATE room_theme_requests 
            SET status = ?, 
                admin_id = ?, 
                admin_notes = ?, 
                processed_at = NOW()
            WHERE id = ?
        ");
        $stmt->bind_param("sisi", $status, $admin_id, $admin_notes, $request_id);
        
        if ($stmt->execute()) {
            echo json_encode([
                "status" => "success",
                "message" => "Request status updated successfully",
                "request_id" => $request_id,
                "new_status" => $status
            ]);
        } else {
            throw new Exception("Failed to update request status");
        }
        
    } catch (Exception $e) {
        echo json_encode([
            "status" => "error",
            "message" => "Failed to update status: " . $e->getMessage()
        ]);
    }
}

// Function to bulk approve requests
function bulkApproveRequests($conn) {
    $request_ids = $_POST['request_ids'] ?? '';
    $admin_id = $_POST['admin_id'] ?? 0;
    $admin_notes = $_POST['admin_notes'] ?? '';
    
    if (empty($request_ids) || $admin_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Request IDs and Admin ID are required"
        ]);
        return;
    }
    
    $id_array = explode(',', $request_ids);
    $id_array = array_filter(array_map('intval', $id_array));
    
    if (empty($id_array)) {
        echo json_encode([
            "status" => "error",
            "message" => "No valid request IDs provided"
        ]);
        return;
    }
    
    $placeholders = implode(',', array_fill(0, count($id_array), '?'));
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Get all pending requests
        $get_requests = $conn->prepare("
            SELECT * FROM room_theme_requests 
            WHERE id IN ($placeholders) AND status = 'pending'
            FOR UPDATE
        ");
        $get_requests->bind_param(str_repeat('i', count($id_array)), ...$id_array);
        $get_requests->execute();
        $requests_result = $get_requests->get_result();
        
        $approved_count = 0;
        $failed_ids = [];
        
        while ($request = $requests_result->fetch_assoc()) {
            try {
                // Deactivate existing themes
                $deactivate_stmt = $conn->prepare("
                    UPDATE room_theme_applications 
                    SET is_active = 0 
                    WHERE room_id = ? AND is_active = 1
                ");
                $deactivate_stmt->bind_param("i", $request['room_id']);
                $deactivate_stmt->execute();
                
                // Calculate expiry date
                $applied_at = date('Y-m-d H:i:s');
                $expires_at = date('Y-m-d H:i:s', strtotime("+{$request['duration_days']} days"));
                
                // Apply theme
                $apply_theme = $conn->prepare("
                    INSERT INTO room_theme_applications 
                    (room_id, theme_id, applied_by, applied_at, expires_at, price_paid, duration_days, is_active) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, 1)
                ");
                $apply_theme->bind_param("iiissdi", 
                    $request['room_id'], 
                    $request['theme_id'], 
                    $admin_id,
                    $applied_at,
                    $expires_at,
                    $request['total_amount'],
                    $request['duration_days']
                );
                $apply_theme->execute();
                
                // Update request status
                $update_request = $conn->prepare("
                    UPDATE room_theme_requests 
                    SET status = 'approved', 
                        admin_id = ?, 
                        admin_notes = ?, 
                        processed_at = NOW()
                    WHERE id = ?
                ");
                $update_request->bind_param("isi", $admin_id, $admin_notes, $request['id']);
                $update_request->execute();
                
                $approved_count++;
                
            } catch (Exception $e) {
                $failed_ids[] = $request['id'];
            }
        }
        
        $conn->commit();
        
        echo json_encode([
            "status" => "success",
            "message" => "Bulk approval completed",
            "approved_count" => $approved_count,
            "failed_count" => count($failed_ids),
            "failed_ids" => $failed_ids
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
        
        echo json_encode([
            "status" => "error",
            "message" => "Bulk approval failed: " . $e->getMessage()
        ]);
    }
}

// Function to bulk reject requests
function bulkRejectRequests($conn) {
    $request_ids = $_POST['request_ids'] ?? '';
    $admin_id = $_POST['admin_id'] ?? 0;
    $admin_notes = $_POST['admin_notes'] ?? '';
    
    if (empty($request_ids) || $admin_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Request IDs and Admin ID are required"
        ]);
        return;
    }
    
    $id_array = explode(',', $request_ids);
    $id_array = array_filter(array_map('intval', $id_array));
    
    if (empty($id_array)) {
        echo json_encode([
            "status" => "error",
            "message" => "No valid request IDs provided"
        ]);
        return;
    }
    
    $placeholders = implode(',', array_fill(0, count($id_array), '?'));
    
    try {
        $stmt = $conn->prepare("
            UPDATE room_theme_requests 
            SET status = 'rejected', 
                admin_id = ?, 
                admin_notes = ?, 
                processed_at = NOW()
            WHERE id IN ($placeholders) AND status = 'pending'
        ");
        
        $params = array_merge([$admin_id, $admin_notes], $id_array);
        $stmt->bind_param(str_repeat('s', 2) . str_repeat('i', count($id_array)), ...$params);
        
        if ($stmt->execute()) {
            $affected_rows = $conn->affected_rows;
            
            echo json_encode([
                "status" => "success",
                "message" => "Bulk rejection completed",
                "rejected_count" => $affected_rows
            ]);
        } else {
            throw new Exception("Failed to bulk reject requests");
        }
        
    } catch (Exception $e) {
        echo json_encode([
            "status" => "error",
            "message" => "Bulk rejection failed: " . $e->getMessage()
        ]);
    }
}

// Function to get approval statistics
function getApprovalStats($conn) {
    $time_period = $_GET['time_period'] ?? 'today'; // today, week, month, year
    
    $date_condition = "";
    switch ($time_period) {
        case 'today':
            $date_condition = "DATE(requested_at) = CURDATE()";
            break;
        case 'week':
            $date_condition = "requested_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
            break;
        case 'month':
            $date_condition = "requested_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
            break;
        case 'year':
            $date_condition = "requested_at >= DATE_SUB(CURDATE(), INTERVAL 365 DAY)";
            break;
        default:
            $date_condition = "1=1";
    }
    
    $query = "
        SELECT 
            COUNT(*) as total_requests,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count,
            SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_count,
            SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected_count,
            SUM(CASE WHEN status = 'approved' THEN total_amount ELSE 0 END) as total_revenue,
            AVG(CASE WHEN status = 'approved' THEN total_amount ELSE NULL END) as avg_revenue_per_request
        FROM room_theme_requests
        WHERE $date_condition
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats = $result->fetch_assoc();
    
    // Get recent requests
    $recent_query = "
        SELECT 
            rtr.id,
            rtr.status,
            rtr.total_amount,
            rtr.requested_at,
            r.name as room_name,
            rt.name as theme_name,
            u.username as user_name
        FROM room_theme_requests rtr
        JOIN rooms r ON rtr.room_id = r.id
        JOIN room_themes rt ON rtr.theme_id = rt.id
        JOIN users u ON rtr.user_id = u.id
        ORDER BY rtr.requested_at DESC
        LIMIT 10
    ";
    
    $recent_stmt = $conn->prepare($recent_query);
    $recent_stmt->execute();
    $recent_result = $recent_stmt->get_result();
    
    $recent_requests = [];
    while ($row = $recent_result->fetch_assoc()) {
        $recent_requests[] = $row;
    }
    
    echo json_encode([
        "status" => "success",
        "stats" => $stats,
        "recent_requests" => $recent_requests,
        "time_period" => $time_period
    ]);
}
?>












