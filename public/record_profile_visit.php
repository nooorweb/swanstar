<?php
include 'config.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
$rawInput = file_get_contents('php://input');
$jsonInput = null;

if (strpos($contentType, 'application/json') !== false || strpos($contentType, 'text/json') !== false) {
    if ($rawInput !== '') {
        $decoded = json_decode($rawInput, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $jsonInput = $decoded;
        }
    }
}

function visitParam(string $key, $default = null) {
    global $jsonInput;
    if ($jsonInput !== null && array_key_exists($key, $jsonInput)) {
        return $jsonInput[$key];
    }
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}

function visitResponse(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload);
    exit;
}

function resolveVisitUserId(mysqli $conn, int $userId): ?int
{
    if ($userId <= 0) {
        return null;
    }

    $stmt = $conn->prepare("SELECT id FROM users WHERE id = ? OR unique_user_id = ? LIMIT 1");
    $stmt->bind_param('ii', $userId, $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ? (int) $row['id'] : null;
}

function ensureProfileVisitorsSchema(mysqli $conn): void
{
    return;
}

$profileUserId = (int) visitParam('profile_user_id', visitParam('user_id', 0));
$visitorUserId = (int) visitParam('visitor_user_id', visitParam('visitor_id', visitParam('viewer_user_id', 0)));

if ($profileUserId <= 0 || $visitorUserId <= 0) {
    visitResponse(400, [
        'status' => 'error',
        'message' => 'profile_user_id and visitor_user_id are required',
    ]);
}

if ($profileUserId === $visitorUserId) {
    visitResponse(200, [
        'status' => 'success',
        'message' => 'Self visits are ignored',
        'data' => [
            'profile_user_id' => $profileUserId,
            'visitor_user_id' => $visitorUserId,
            'recorded' => false,
        ],
    ]);
}

try {
    ensureProfileVisitorsSchema($conn);

    $requestedProfileUserId = $profileUserId;
    $requestedVisitorUserId = $visitorUserId;
    $profileUserId = resolveVisitUserId($conn, $requestedProfileUserId);
    $visitorUserId = resolveVisitUserId($conn, $requestedVisitorUserId);

    if (!$profileUserId) {
        visitResponse(404, [
            'status' => 'error',
            'message' => 'Profile user not found',
        ]);
    }

    if (!$visitorUserId) {
        visitResponse(404, [
            'status' => 'error',
            'message' => 'Visitor user not found',
        ]);
    }

    if ($profileUserId === $visitorUserId) {
        visitResponse(200, [
            'status' => 'success',
            'message' => 'Self visits are ignored',
            'data' => [
                'profile_user_id' => $profileUserId,
                'visitor_user_id' => $visitorUserId,
                'requested_profile_user_id' => $requestedProfileUserId,
                'requested_visitor_user_id' => $requestedVisitorUserId,
                'recorded' => false,
            ],
        ]);
    }

    $visitStmt = $conn->prepare("
        INSERT INTO profile_visitors (profile_user_id, visitor_user_id, first_visited_at, updated_at)
        VALUES (?, ?, NOW(), NOW())
        ON DUPLICATE KEY UPDATE updated_at = NOW()
    ");
    $visitStmt->bind_param('ii', $profileUserId, $visitorUserId);

    if (!$visitStmt->execute()) {
        $error = $visitStmt->error;
        $visitStmt->close();
        visitResponse(500, [
            'status' => 'error',
            'message' => 'Failed to record profile visit',
            'error' => $error,
        ]);
    }
    $visitStmt->close();

    $countStmt = $conn->prepare("
        SELECT COUNT(*) AS total_visitors
        FROM profile_visitors
        WHERE profile_user_id = ?
    ");
    $countStmt->bind_param('i', $profileUserId);
    $countStmt->execute();
    $countRow = $countStmt->get_result()->fetch_assoc();
    $countStmt->close();

    visitResponse(200, [
        'status' => 'success',
        'message' => 'Profile visit recorded successfully',
        'data' => [
            'profile_user_id' => $profileUserId,
            'visitor_user_id' => $visitorUserId,
            'requested_profile_user_id' => $requestedProfileUserId,
            'requested_visitor_user_id' => $requestedVisitorUserId,
            'recorded' => true,
            'visitor_count' => (int) ($countRow['total_visitors'] ?? 0),
            'total_visitors' => (int) ($countRow['total_visitors'] ?? 0),
        ],
    ]);
} catch (Exception $e) {
    visitResponse(500, [
        'status' => 'error',
        'message' => 'Failed to process profile visit',
        'error' => $e->getMessage(),
    ]);
}
