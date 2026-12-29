<?php
/**
 * Owner-facing agency creation approval.
 * Staff create queues a request; the owner must approve before the agency is assigned.
 *
 * POST/GET agency_approval_api.php
 *   action = get_pending | approve | reject
 *   user_id = owner unique_user_id or users.id
 *   request_id = optional (defaults to that user's pending request)
 */
include __DIR__ . '/config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/agency_approval_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$jsonInput = json_decode((string) file_get_contents('php://input'), true);
if (is_array($jsonInput)) {
    foreach ($jsonInput as $k => $v) {
        if (!isset($_POST[$k])) {
            $_POST[$k] = is_bool($v) || is_array($v) ? $v : (string) $v;
        }
    }
}

function agency_approval_api_param(array $keys, $default = '')
{
    foreach ($keys as $k) {
        foreach ([$_POST, $_GET] as $src) {
            if (!isset($src[$k]) || is_array($src[$k])) {
                continue;
            }
            $val = trim((string) $src[$k]);
            if ($val !== '') {
                return $val;
            }
        }
    }
    return $default;
}

function agency_approval_api_resolve_user(mysqli $conn, $raw): int
{
    if (function_exists('unique_id_resolve_user_id')) {
        $id = unique_id_resolve_user_id($conn, $raw);
        if ($id > 0) {
            return $id;
        }
    }
    $raw = trim((string) $raw);
    if ($raw === '' || $raw === '0') {
        return 0;
    }
    if (ctype_digit($raw)) {
        $nid = (int) $raw;
        $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? OR CAST(unique_user_id AS CHAR) = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('is', $nid, $raw);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return (int) $row['id'];
            }
        }
        return $nid;
    }
    $stmt = $conn->prepare('SELECT id FROM users WHERE CAST(unique_user_id AS CHAR) = ? LIMIT 1');
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('s', $raw);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? (int) $row['id'] : 0;
}

$action = strtolower(str_replace(['-', ' '], '_', agency_approval_api_param(['action', 'type', 'cmd'])));
$map = [
    'approve_agency_creation' => 'approve',
    'approve_agency' => 'approve',
    'accept' => 'approve',
    'reject_agency_creation' => 'reject',
    'reject_agency' => 'reject',
    'decline' => 'reject',
    'get_pending_agency' => 'get_pending',
    'pending' => 'get_pending',
    'list' => 'get_pending',
];
$action = $map[$action] ?? $action;

$userId = agency_approval_api_resolve_user($conn, agency_approval_api_param([
    'user_id', 'userId', 'owner_id', 'owner_user_id', 'uid', 'unique_user_id',
]));
$requestId = (int) agency_approval_api_param(['request_id', 'requestId'], '0');

agency_approval_ensure_schema($conn);

if ($action === '') {
    echo json_encode(['status' => 'error', 'message' => 'Action parameter is required']);
    exit;
}

try {
    switch ($action) {
        case 'get_pending':
            if ($userId <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'user_id required']);
                break;
            }
            $pending = null;
            if ($requestId > 0) {
                $pending = agency_approval_get_request($conn, $requestId);
                if (!$pending) {
                    echo json_encode(['status' => 'error', 'message' => 'Request not found', 'data' => null]);
                    break;
                }
                if ((int) ($pending['owner_user_id'] ?? 0) !== $userId) {
                    echo json_encode(['status' => 'error', 'message' => 'Request does not belong to this owner', 'data' => null]);
                    break;
                }
            } else {
                $pending = agency_approval_find_pending($conn, $userId);
            }
            echo json_encode([
                'status' => 'success',
                'message' => $pending ? 'Pending agency approval found' : 'No pending agency approval',
                'data' => $pending ? agency_approval_format_row($pending) : null,
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'approve':
        case 'reject':
            if ($userId <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'user_id required']);
                break;
            }
            if ($requestId <= 0) {
                $pending = agency_approval_find_pending($conn, $userId);
                $requestId = $pending ? (int) $pending['id'] : 0;
            }
            if ($requestId <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'No pending agency request found']);
                break;
            }
            $done = $action === 'approve'
                ? agency_approval_approve($conn, $requestId, $userId)
                : agency_approval_reject($conn, $requestId, $userId);
            echo json_encode([
                'status' => $done['ok'] ? 'success' : 'error',
                'message' => $done['message'],
                'data' => $done['data'],
            ], JSON_UNESCAPED_UNICODE);
            break;

        default:
            echo json_encode(['status' => 'error', 'message' => 'Invalid action. Use: get_pending, approve, reject']);
            break;
    }
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => 'Server error: ' . $e->getMessage()]);
}
