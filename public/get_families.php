<?php
include 'config.php';
require_once __DIR__ . '/family_helper.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

$content_type = $_SERVER['CONTENT_TYPE'] ?? '';
$raw_input = file_get_contents('php://input');
$json_input = null;

if (strpos($content_type, 'application/json') !== false || strpos($content_type, 'text/json') !== false) {
    if (!empty($raw_input)) {
        $json_input = json_decode($raw_input, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $json_input = null;
        }
    }
}

function getParam($key, $default = null)
{
    global $json_input;
    if ($json_input !== null && isset($json_input[$key])) {
        return $json_input[$key];
    }
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}

family_ensure_schema($conn);

$familyId = trim((string) getParam('family_id', ''));
$search = trim((string) getParam('search', ''));
$userId = (int) getParam('user_id', 0);
$page = max(1, (int) getParam('page', 1));
$limit = max(1, min(50, (int) getParam('limit', 20)));
$offset = ($page - 1) * $limit;

try {
    if ($familyId !== '') {
        $stmt = $conn->prepare("
            SELECT
                f.*,
                u.username AS leader_username,
                u.name AS leader_name,
                u.profile_url AS leader_profile_url
            FROM families f
            LEFT JOIN users u ON u.id = f.leader_id
            WHERE f.family_id = ? AND f.approval_status = 'approved'
            LIMIT 1
        ");
        $stmt->bind_param('s', $familyId);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows === 0) {
            throw new Exception('Family not found');
        }
        $family = $result->fetch_assoc();
        $stmt->close();

        $membersStmt = $conn->prepare("
            SELECT
                fm.role,
                fm.joined_at,
                u.id,
                u.username,
                u.name,
                u.profile_url,
                u.country
            FROM family_members fm
            JOIN users u ON u.id = fm.user_id
            WHERE fm.family_id = ?
            ORDER BY CASE fm.role WHEN 'leader' THEN 0 ELSE 1 END, fm.joined_at ASC
        ");
        $membersStmt->bind_param('s', $familyId);
        $membersStmt->execute();
        $membersResult = $membersStmt->get_result();
        $members = [];
        while ($row = $membersResult->fetch_assoc()) {
            $members[] = [
                'user_id' => (int) ($row['id'] ?? 0),
                'username' => (string) ($row['username'] ?? ''),
                'name' => (string) ($row['name'] ?? ''),
                'profile_url' => (string) ($row['profile_url'] ?? ''),
                'country' => (string) ($row['country'] ?? ''),
                'role' => (string) ($row['role'] ?? 'member'),
                'joined_at' => $row['joined_at'] ?? null,
            ];
        }
        $membersStmt->close();

        echo json_encode([
            'status' => 'success',
            'message' => 'Family retrieved successfully',
            'data' => [
                'family' => family_build_response($conn, $family, $userId > 0 ? $userId : null),
                'members' => $members,
            ],
        ], JSON_PRETTY_PRINT);
        $conn->close();
        exit;
    }

    $where = ["f.approval_status = 'approved'"];
    $types = '';
    $params = [];

    if ($search !== '') {
        $where[] = "(f.name LIKE ? OR f.family_id LIKE ? OR u.username LIKE ? OR u.name LIKE ?)";
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like);
        $types .= 'ssss';
    }

    $whereSql = 'WHERE ' . implode(' AND ', $where);

    $countSql = "
        SELECT COUNT(*) AS total
        FROM families f
        LEFT JOIN users u ON u.id = f.leader_id
        {$whereSql}
    ";
    $countStmt = $conn->prepare($countSql);
    if ($types !== '') {
        $countStmt->bind_param($types, ...$params);
    }
    $countStmt->execute();
    $total = (int) (($countStmt->get_result()->fetch_assoc()['total'] ?? 0));
    $countStmt->close();

    $sql = "
        SELECT
            f.*,
            u.username AS leader_username,
            u.name AS leader_name,
            u.profile_url AS leader_profile_url,
            COALESCE(s.total_sending, 0.00) AS total_sending_sort
        FROM families f
        LEFT JOIN users u ON u.id = f.leader_id
        LEFT JOIN family_sending_stats s ON s.family_id = f.family_id
        {$whereSql}
        ORDER BY total_sending_sort DESC, f.created_at DESC
        LIMIT ? OFFSET ?
    ";

    $stmt = $conn->prepare($sql);
    $bindTypes = $types . 'ii';
    $bindParams = $params;
    $bindParams[] = $limit;
    $bindParams[] = $offset;
    $stmt->bind_param($bindTypes, ...$bindParams);
    $stmt->execute();
    $result = $stmt->get_result();

    $families = [];
    while ($row = $result->fetch_assoc()) {
        $families[] = family_build_response($conn, $row, $userId > 0 ? $userId : null);
    }
    $stmt->close();

    echo json_encode([
        'status' => 'success',
        'message' => 'Families retrieved successfully',
        'data' => [
            'families' => $families,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'returned' => count($families),
                'has_more' => ($offset + count($families)) < $total,
            ],
        ],
    ], JSON_PRETTY_PRINT);
} catch (Exception $e) {
    http_response_code(404);
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage(),
    ]);
}

$conn->close();
?>
