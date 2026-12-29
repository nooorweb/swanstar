<?php
/**
 * JOIN FAMILY REQUEST API
 * Send a request to join an approved family.
 * Parameters: family_id, user_id
 */

include 'config.php';
require_once __DIR__ . '/family_helper.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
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

$family_id = trim((string) getParam('family_id', ''));
$user_id = (int) getParam('user_id', 0);

if ($family_id === '' || $user_id <= 0) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Missing required parameters: family_id and user_id',
    ]);
    exit;
}

try {
    $family_check = $conn->prepare("
        SELECT family_id, leader_id, approval_status
        FROM families
        WHERE family_id = ?
        LIMIT 1
    ");
    $family_check->bind_param("s", $family_id);
    $family_check->execute();
    $family_result = $family_check->get_result();
    if ($family_result->num_rows === 0) {
        throw new Exception("Family not found");
    }
    $family = $family_result->fetch_assoc();
    $family_check->close();

    if (($family['approval_status'] ?? 'pending') !== 'approved') {
        throw new Exception("Only approved families can receive join requests");
    }

    if ((int) ($family['leader_id'] ?? 0) === $user_id) {
        throw new Exception("Family creator is already part of this family");
    }

    $user_check = $conn->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
    $user_check->bind_param("i", $user_id);
    $user_check->execute();
    if ($user_check->get_result()->num_rows === 0) {
        throw new Exception("User not found");
    }
    $user_check->close();

    $member_check = $conn->prepare("SELECT id FROM family_members WHERE user_id = ?");
    $member_check->bind_param("i", $user_id);
    $member_check->execute();
    if ($member_check->get_result()->num_rows > 0) {
        throw new Exception("User is already a member of another family");
    }
    $member_check->close();

    $pending_check = $conn->prepare("SELECT id FROM family_requests WHERE user_id = ? AND family_id = ? AND status = 'pending'");
    $pending_check->bind_param("is", $user_id, $family_id);
    $pending_check->execute();
    if ($pending_check->get_result()->num_rows > 0) {
        throw new Exception("You already have a pending request for this family");
    }
    $pending_check->close();

    $any_pending = $conn->prepare("SELECT id FROM family_requests WHERE user_id = ? AND status = 'pending'");
    $any_pending->bind_param("i", $user_id);
    $any_pending->execute();
    if ($any_pending->get_result()->num_rows > 0) {
        throw new Exception("You already have a pending request. Please wait for it to be accepted or rejected first");
    }
    $any_pending->close();

    $leader_check = $conn->prepare("SELECT id FROM families WHERE leader_id = ? AND approval_status IN ('pending', 'approved')");
    $leader_check->bind_param("i", $user_id);
    $leader_check->execute();
    if ($leader_check->get_result()->num_rows > 0) {
        throw new Exception("You already lead a family. Leave or delete it first");
    }
    $leader_check->close();

    $create_request = $conn->prepare("INSERT INTO family_requests (family_id, user_id, status) VALUES (?, ?, 'pending')");
    $create_request->bind_param("si", $family_id, $user_id);
    $create_request->execute();
    $request_id = (int) $create_request->insert_id;
    $create_request->close();

    echo json_encode([
        'status' => 'success',
        'message' => 'Join request sent successfully',
        'data' => [
            'request_id' => $request_id,
            'family_id' => $family_id,
            'user_id' => $user_id,
            'status' => 'pending',
        ],
    ], JSON_PRETTY_PRINT);
} catch (Exception $e) {
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage(),
    ]);
}

$conn->close();
?>
