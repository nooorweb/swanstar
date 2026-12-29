<?php
if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}

include 'config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';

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

function visitorParam(string $key, $default = null) {
    global $jsonInput;
    if ($jsonInput !== null && array_key_exists($key, $jsonInput)) {
        return $jsonInput[$key];
    }
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}

function jsonResponse(int $statusCode, array $payload) {
    http_response_code($statusCode);
    echo json_encode($payload);
    exit;
}

function resolveVisitorCountUserId(mysqli $conn, $userRef): ?int
{
    if (function_exists('unique_id_resolve_user_id')) {
        $id = unique_id_resolve_user_id($conn, $userRef);
        return $id > 0 ? $id : null;
    }
    $raw = trim((string) $userRef);
    if ($raw === '' || $raw === '0') {
        return null;
    }
    $stmt = $conn->prepare("SELECT id FROM users WHERE unique_user_id = ? OR CAST(id AS CHAR) = ? LIMIT 1");
    $stmt->bind_param('ss', $raw, $raw);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ? (int) $row['id'] : null;
}

function ensureProfileVisitorCountSchema(mysqli $conn): void
{
    return;
}

$profileUserId = visitorParam('profile_user_id', '');
if ($profileUserId === '' || $profileUserId === null || $profileUserId === 0 || $profileUserId === '0') {
    $profileUserId = visitorParam('user_id', '');
}
if ($profileUserId === '' || $profileUserId === null || $profileUserId === 0 || $profileUserId === '0') {
    $profileUserId = visitorParam('unique_user_id', visitorParam('unique_id', ''));
}
$visitorLimit = max(1, min(100, (int) visitorParam('visitor_limit', 20)));

if ($profileUserId === '' || $profileUserId === null || $profileUserId === 0 || $profileUserId === '0') {
    jsonResponse(400, [
        'status' => 'error',
        'message' => 'profile_user_id is required'
    ]);
}

try {
    ensureProfileVisitorCountSchema($conn);

    $requestedProfileUserId = $profileUserId;
    $profileUserId = resolveVisitorCountUserId($conn, $requestedProfileUserId);

    if (!$profileUserId) {
        jsonResponse(404, [
            'status' => 'error',
            'message' => 'Profile user not found'
        ]);
    }

    $countStmt = $conn->prepare("
        SELECT COUNT(*) AS visitor_count
        FROM profile_visitors
        WHERE profile_user_id = ?
    ");
    $countStmt->bind_param('i', $profileUserId);
    $countStmt->execute();
    $countRow = $countStmt->get_result()->fetch_assoc();
    $countStmt->close();

    $visitorStmt = $conn->prepare("
        SELECT
            pv.visitor_user_id,
            pv.first_visited_at,
            pv.updated_at AS last_visited_at,
            u.unique_user_id,
            u.username,
            u.name,
            u.email,
            u.phone,
            u.country,
            u.gender,
            u.profile_url,
            u.vip_level,
            u.wealth_level
        FROM profile_visitors pv
        LEFT JOIN users u ON u.id = pv.visitor_user_id
        WHERE pv.profile_user_id = ?
        ORDER BY pv.updated_at DESC, pv.id DESC
        LIMIT ?
    ");
    $visitorStmt->bind_param('ii', $profileUserId, $visitorLimit);
    $visitorStmt->execute();
    $visitorResult = $visitorStmt->get_result();

    $visitors = [];
    while ($row = $visitorResult->fetch_assoc()) {
        $visitors[] = [
            'visitor_user_id' => (int) ($row['visitor_user_id'] ?? 0),
            'unique_user_id' => $row['unique_user_id'] ?? null,
            'username' => $row['username'] !== null && $row['username'] !== '' ? $row['username'] : null,
            'name' => $row['name'] !== null && $row['name'] !== '' ? $row['name'] : null,
            'email' => $row['email'] !== null && $row['email'] !== '' ? $row['email'] : null,
            'phone' => $row['phone'] !== null && $row['phone'] !== '' ? $row['phone'] : null,
            'country' => $row['country'] !== null && $row['country'] !== '' ? $row['country'] : null,
            'gender' => $row['gender'] !== null && $row['gender'] !== '' ? $row['gender'] : null,
            'profile_url' => $row['profile_url'] !== null && $row['profile_url'] !== '' ? $row['profile_url'] : null,
            'vip_level' => isset($row['vip_level']) ? (int) $row['vip_level'] : null,
            'wealth_level' => isset($row['wealth_level']) ? (int) $row['wealth_level'] : null,
            'first_visited_at' => $row['first_visited_at'] ?? null,
            'last_visited_at' => $row['last_visited_at'] ?? null
        ];
    }
    $visitorStmt->close();

    jsonResponse(200, [
        'status' => 'success',
        'message' => 'Profile visitor count fetched successfully',
        'profile_user_id' => $profileUserId,
        'requested_profile_user_id' => $requestedProfileUserId,
        'visitor_count' => (int) ($countRow['visitor_count'] ?? 0),
        'visitor_limit' => $visitorLimit,
        'visitors' => $visitors
    ]);
} catch (Throwable $e) {
    jsonResponse(500, [
        'status' => 'error',
        'message' => 'Failed to process profile visitor count',
        'error' => $e->getMessage()
    ]);
}
