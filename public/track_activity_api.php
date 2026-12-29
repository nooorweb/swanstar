<?php
header('Content-Type: application/json');
include 'config.php';

$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($action === 'count') {
    // Get total activity count for a specific admin
    $admin_id = intval($_POST['admin_id'] ?? $_GET['admin_id'] ?? 0);
    if ($admin_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Valid admin_id required"]);
        exit;
    }

    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM admin_logs WHERE admin_id = ?");
    $stmt->bind_param("i", $admin_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $count = (int)($row['total'] ?? 0);
    $stmt->close();

    echo json_encode(["status" => "success", "count" => $count]);
    exit;
}

if ($action === 'fetch_logs') {
    // Fetch activity logs for a specific admin with pagination & filters
    $admin_id = intval($_POST['admin_id'] ?? $_GET['admin_id'] ?? 0);
    if ($admin_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Valid admin_id required"]);
        exit;
    }

    $page = max(1, intval($_POST['page'] ?? $_GET['page'] ?? 1));
    $limit = 50;
    $offset = ($page - 1) * $limit;

    // Optional date filter
    $date_from = trim($_POST['date_from'] ?? $_GET['date_from'] ?? '');
    $date_to = trim($_POST['date_to'] ?? $_GET['date_to'] ?? '');
    $action_filter = trim($_POST['action_filter'] ?? $_GET['action_filter'] ?? '');

    // Build WHERE clause
    $where = "l.admin_id = ?";
    $types = "i";
    $params = [$admin_id];

    if (!empty($date_from)) {
        $where .= " AND DATE(l.created_at) >= ?";
        $types .= "s";
        $params[] = $date_from;
    }
    if (!empty($date_to)) {
        $where .= " AND DATE(l.created_at) <= ?";
        $types .= "s";
        $params[] = $date_to;
    }
    if (!empty($action_filter)) {
        $where .= " AND l.action = ?";
        $types .= "s";
        $params[] = $action_filter;
    }

    // Count total
    $countSql = "SELECT COUNT(*) as total FROM admin_logs l WHERE $where";
    $countStmt = $conn->prepare($countSql);
    if ($types && $countStmt) {
        $countStmt->bind_param($types, ...$params);
        $countStmt->execute();
        $countResult = $countStmt->get_result();
        $total = (int)($countResult->fetch_assoc()['total'] ?? 0);
        $countStmt->close();
    } else {
        $total = 0;
    }

    // Fetch logs with admin username
    $sql = "
        SELECT l.*, a.username as admin_username
        FROM admin_logs l
        LEFT JOIN admins a ON a.id = l.admin_id
        WHERE $where
        ORDER BY l.created_at DESC
        LIMIT $limit OFFSET $offset
    ";

    $stmt = $conn->prepare($sql);
    if ($types && $stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        $logs = [];
        while ($row = $result->fetch_assoc()) {
            $logs[] = $row;
        }
        $stmt->close();
    } else {
        $logs = [];
    }

    // Get distinct actions for filter dropdown
    $actions = [];
    $actStmt = $conn->prepare("SELECT DISTINCT action FROM admin_logs WHERE admin_id = ? ORDER BY action");
    if ($actStmt) {
        $actStmt->bind_param("i", $admin_id);
        $actStmt->execute();
        $actRes = $actStmt->get_result();
        while ($row = $actRes->fetch_assoc()) {
            $actions[] = $row['action'];
        }
        $actStmt->close();
    }

    $total_pages = ceil($total / $limit);

    echo json_encode([
        "status" => "success",
        "data" => $logs,
        "actions" => $actions,
        "pagination" => [
            "page" => $page,
            "limit" => $limit,
            "total" => $total,
            "total_pages" => $total_pages
        ]
    ]);
    exit;
}

if ($action === 'fetch_all_actions') {
    // Get all distinct action types for the filter dropdown
    $result = $conn->query("SELECT DISTINCT action FROM admin_logs ORDER BY action");
    $actions = [];
    while ($row = $result->fetch_assoc()) {
        $actions[] = $row['action'];
    }
    echo json_encode(["status" => "success", "actions" => $actions]);
    exit;
}

// Get admin info
if ($action === 'get_admin_info') {
    $admin_id = intval($_POST['admin_id'] ?? $_GET['admin_id'] ?? 0);
    if ($admin_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Valid admin_id required"]);
        exit;
    }

    $stmt = $conn->prepare("SELECT id, username, role, country, created_at FROM admins WHERE id = ? AND role = 'sub_admin'");
    $stmt->bind_param("i", $admin_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        echo json_encode(["status" => "error", "message" => "Sub-admin not found"]);
        exit;
    }

    $admin = $result->fetch_assoc();
    $stmt->close();

    // Get activity summary
    $stmt = $conn->prepare("SELECT COUNT(*) as total_actions FROM admin_logs WHERE admin_id = ?");
    $stmt->bind_param("i", $admin_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $admin['total_actions'] = (int)($res->fetch_assoc()['total_actions'] ?? 0);
    $stmt->close();

    // Get today's actions
    $stmt = $conn->prepare("SELECT COUNT(*) as today_actions FROM admin_logs WHERE admin_id = ? AND DATE(created_at) = CURDATE()");
    $stmt->bind_param("i", $admin_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $admin['today_actions'] = (int)($res->fetch_assoc()['today_actions'] ?? 0);
    $stmt->close();

    echo json_encode(["status" => "success", "admin" => $admin]);
    exit;
}

echo json_encode(["status" => "error", "message" => "Invalid action"]);
