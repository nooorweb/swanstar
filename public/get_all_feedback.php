<?php
/**
 * GET ALL FEEDBACK API (Admin)
 * Works with both legacy (subject/message) and new (category/description) schemas.
 */
include 'config.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Method not allowed. Use GET."]);
    exit;
}

$conn->query("CREATE TABLE IF NOT EXISTS feedback (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    subject VARCHAR(255) NULL,
    message TEXT NOT NULL,
    status VARCHAR(30) DEFAULT 'pending',
    admin_reply TEXT NULL,
    admin_comment TEXT NULL,
    category VARCHAR(50) NULL,
    description TEXT NULL,
    screenshot_path VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$cols = [];
$res = $conn->query("SHOW COLUMNS FROM feedback");
while ($res && ($row = $res->fetch_assoc())) {
    $cols[$row['Field']] = true;
}
foreach ([
    'category' => "ALTER TABLE feedback ADD COLUMN category VARCHAR(50) NULL",
    'description' => "ALTER TABLE feedback ADD COLUMN description TEXT NULL",
    'screenshot_path' => "ALTER TABLE feedback ADD COLUMN screenshot_path VARCHAR(255) NULL",
    'admin_comment' => "ALTER TABLE feedback ADD COLUMN admin_comment TEXT NULL",
    'subject' => "ALTER TABLE feedback ADD COLUMN subject VARCHAR(255) NULL",
    'message' => "ALTER TABLE feedback ADD COLUMN message TEXT NULL",
    'admin_reply' => "ALTER TABLE feedback ADD COLUMN admin_reply TEXT NULL",
] as $col => $sql) {
    if (!isset($cols[$col])) {
        $conn->query($sql);
        $cols[$col] = true;
    }
}

$category = isset($_GET['category']) ? trim($_GET['category']) : '';
$status = isset($_GET['status']) ? trim($_GET['status']) : '';
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 100;
$offset = isset($_GET['offset']) ? intval($_GET['offset']) : 0;
if ($limit < 1 || $limit > 500) $limit = 100;
if ($offset < 0) $offset = 0;

try {
    $categoryExpr = "COALESCE(NULLIF(f.category, ''), NULLIF(f.subject, ''), 'Others')";
    $descriptionExpr = "COALESCE(NULLIF(f.description, ''), f.message, '')";
    $commentExpr = "COALESCE(f.admin_comment, f.admin_reply)";

    $where = " WHERE 1=1";
    $params = [];
    $types = "";

    if ($category !== '') {
        $where .= " AND ($categoryExpr) = ?";
        $params[] = $category;
        $types .= "s";
    }
    if ($status !== '') {
        $where .= " AND f.status = ?";
        $params[] = $status;
        $types .= "s";
    }

    $count_sql = "SELECT COUNT(*) as total FROM feedback f LEFT JOIN users u ON f.user_id = u.id" . $where;
    $count_stmt = $conn->prepare($count_sql);
    if ($params) $count_stmt->bind_param($types, ...$params);
    $count_stmt->execute();
    $total_count = intval($count_stmt->get_result()->fetch_assoc()['total'] ?? 0);
    $count_stmt->close();

    $sql = "SELECT f.id, f.user_id,
                   $categoryExpr AS category,
                   $descriptionExpr AS description,
                   f.screenshot_path, f.status,
                   $commentExpr AS admin_comment,
                   f.created_at, f.updated_at,
                   u.username, u.email, u.country, u.profile_url
            FROM feedback f
            LEFT JOIN users u ON f.user_id = u.id
            $where
            ORDER BY f.created_at DESC
            LIMIT ? OFFSET ?";
    $params2 = $params;
    $types2 = $types . "ii";
    $params2[] = $limit;
    $params2[] = $offset;

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types2, ...$params2);
    $stmt->execute();
    $result = $stmt->get_result();

    $feedback_list = [];
    $base_url = ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    while ($row = $result->fetch_assoc()) {
        if (!empty($row['screenshot_path'])) {
            $row['screenshot_url'] = $base_url . '/' . ltrim($row['screenshot_path'], '/');
        }
        $feedback_list[] = $row;
    }
    $stmt->close();

    echo json_encode([
        "status" => "success",
        "message" => "Feedback retrieved successfully",
        "data" => [
            "total" => $total_count,
            "limit" => $limit,
            "offset" => $offset,
            "feedback" => $feedback_list
        ]
    ]);
} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Database error: " . $e->getMessage()
    ]);
}
$conn->close();
