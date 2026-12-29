<?php
/**
 * REJECT FAMILY REQUEST API
 * Family leader rejects a join request.
 * Parameters: request_id, leader_id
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

$request_id = (int) getParam('request_id', 0);
$leader_id = (int) getParam('leader_id', 0);

if ($request_id <= 0 || $leader_id <= 0) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Missing required parameters: request_id and leader_id',
    ]);
    exit;
}

try {
    $conn->begin_transaction();

    $get_request = $conn->prepare("
        SELECT fr.id, fr.user_id, fr.family_id, fr.status, f.leader_id, f.approval_status
        FROM family_requests fr
        JOIN families f ON f.family_id = fr.family_id
        WHERE fr.id = ? AND fr.status = 'pending'
        LIMIT 1
    ");
    $get_request->bind_param('i', $request_id);
    $get_request->execute();
    $result = $get_request->get_result();
    if ($result->num_rows === 0) {
        throw new Exception('Request not found or already processed');
    }

    $request = $result->fetch_assoc();
    $get_request->close();

    if ((int) ($request['leader_id'] ?? 0) !== $leader_id) {
        throw new Exception('Only the family leader can reject requests');
    }

    if (($request['approval_status'] ?? 'pending') !== 'approved') {
        throw new Exception('Only approved families can reject join requests');
    }

    $reject = $conn->prepare("
        UPDATE family_requests
        SET status = 'rejected', responded_at = NOW()
        WHERE id = ?
    ");
    $reject->bind_param('i', $request_id);
    $reject->execute();
    $reject->close();

    $conn->commit();

    echo json_encode([
        'status' => 'success',
        'message' => 'Request rejected successfully',
        'data' => [
            'request_id' => $request_id,
            'family_id' => (string) ($request['family_id'] ?? ''),
            'user_id' => (int) ($request['user_id'] ?? 0),
            'status' => 'rejected',
        ],
    ], JSON_PRETTY_PRINT);
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage(),
    ]);
}

$conn->close();
?>
