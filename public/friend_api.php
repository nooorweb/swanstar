<?php
/**
 * Friend Module API
 * Endpoint: POST /friend_api.php
 *
 * Actions: status, send_request, cancel_request, respond_request,
 *          list_friends, list_incoming, list_outgoing, unfriend
 */
include __DIR__ . '/config.php';
require_once __DIR__ . '/friend_helpers.php';
if (is_file(__DIR__ . '/unique_id_history_helpers.php')) {
    require_once __DIR__ . '/unique_id_history_helpers.php';
}

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$raw = file_get_contents('php://input');
$json = [];
if ($raw !== false && trim($raw) !== '') {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $json = $decoded;
    }
}
$data = array_merge($_GET, $_POST, $json);

function friend_api_param(array $src, array $keys, $default = '')
{
    foreach ($keys as $k) {
        if (!array_key_exists($k, $src) || is_array($src[$k])) {
            continue;
        }
        $val = trim((string) $src[$k]);
        if ($val !== '') {
            return $val;
        }
    }
    return $default;
}

function friend_api_resolve_user(mysqli $conn, $ref): int
{
    $ref = trim((string) $ref);
    if ($ref === '' || $ref === '0') {
        return 0;
    }
    if (function_exists('unique_id_resolve_user_id')) {
        $id = (int) unique_id_resolve_user_id($conn, $ref);
        if ($id > 0) {
            return $id;
        }
    }
    return (int) $ref;
}

function friend_api_json(array $payload, int $http = 200): void
{
    http_response_code($http);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

friend_ensure_schema($conn);

$action = strtolower(str_replace(['-', ' '], '_', friend_api_param($data, ['action', 'type', 'cmd'])));
$userId = friend_api_resolve_user($conn, friend_api_param($data, ['user_id', 'userId', 'uid', 'me']));
$targetUserId = friend_api_resolve_user($conn, friend_api_param($data, [
    'target_user_id', 'targetUserId', 'other_user_id', 'to_user_id', 'friend_user_id',
]));
$requestId = (int) friend_api_param($data, ['request_id', 'requestId', 'id'], '0');
$fromUserId = friend_api_resolve_user($conn, friend_api_param($data, ['from_user_id', 'fromUserId', 'sender_id']));
$acceptRaw = friend_api_param($data, ['accept', 'accepted', 'approve'], '');
$accept = filter_var($acceptRaw !== '' ? $acceptRaw : false, FILTER_VALIDATE_BOOLEAN);

if ($action === '') {
    friend_api_json(['status' => 'error', 'message' => 'action is required'], 400);
}
if ($userId <= 0) {
    friend_api_json(['status' => 'error', 'message' => 'user_id is required'], 400);
}

try {
    switch ($action) {
        case 'status':
            if ($targetUserId <= 0) {
                friend_api_json(['status' => 'error', 'message' => 'target_user_id is required'], 400);
            }
            $rel = friend_relation_status($conn, $userId, $targetUserId);
            friend_api_json([
                'status' => 'success',
                'message' => 'ok',
                'data' => $rel,
            ]);
            break;

        case 'send_request':
        case 'add_friend':
        case 'request':
            if ($targetUserId <= 0) {
                friend_api_json(['status' => 'error', 'message' => 'target_user_id is required'], 400);
            }
            $result = friend_send_request($conn, $userId, $targetUserId);
            friend_api_json([
                'status' => $result['ok'] ? 'success' : 'error',
                'message' => $result['message'],
                'data' => $result['data'] ?? new stdClass(),
            ], $result['ok'] ? 200 : 400);
            break;

        case 'cancel_request':
        case 'cancel':
            $result = friend_cancel_request($conn, $userId, $requestId, $targetUserId);
            friend_api_json([
                'status' => $result['ok'] ? 'success' : 'error',
                'message' => $result['message'],
                'data' => $result['data'] ?? new stdClass(),
            ], $result['ok'] ? 200 : 400);
            break;

        case 'respond_request':
        case 'respond':
        case 'accept_request':
        case 'reject_request':
            if ($action === 'accept_request') {
                $accept = true;
            } elseif ($action === 'reject_request') {
                $accept = false;
            }
            if ($requestId <= 0 && $fromUserId > 0) {
                $pending = friend_find_pending($conn, $fromUserId, $userId);
                if ($pending) {
                    $requestId = (int) $pending['id'];
                }
            }
            if ($requestId <= 0) {
                friend_api_json(['status' => 'error', 'message' => 'request_id is required'], 400);
            }
            $result = friend_respond_request($conn, $userId, $requestId, $accept, $fromUserId);
            friend_api_json([
                'status' => $result['ok'] ? 'success' : 'error',
                'message' => $result['message'],
                'data' => $result['data'] ?? new stdClass(),
            ], $result['ok'] ? 200 : 400);
            break;

        case 'list_friends':
        case 'friends':
            $friends = friend_list_friends($conn, $userId);
            friend_api_json([
                'status' => 'success',
                'message' => 'ok',
                'data' => ['friends' => $friends],
            ]);
            break;

        case 'list_incoming':
        case 'incoming':
        case 'pending_incoming':
            $requests = friend_list_incoming($conn, $userId);
            friend_api_json([
                'status' => 'success',
                'message' => 'ok',
                'data' => ['requests' => $requests],
            ]);
            break;

        case 'list_outgoing':
        case 'outgoing':
        case 'pending_outgoing':
            $requests = friend_list_outgoing($conn, $userId);
            friend_api_json([
                'status' => 'success',
                'message' => 'ok',
                'data' => ['requests' => $requests],
            ]);
            break;

        case 'unfriend':
        case 'remove_friend':
        case 'delete_friend':
            if ($targetUserId <= 0) {
                friend_api_json(['status' => 'error', 'message' => 'target_user_id is required'], 400);
            }
            $result = friend_unfriend($conn, $userId, $targetUserId);
            friend_api_json([
                'status' => $result['ok'] ? 'success' : 'error',
                'message' => $result['message'],
                'data' => $result['data'] ?? new stdClass(),
            ], $result['ok'] ? 200 : 400);
            break;

        default:
            friend_api_json([
                'status' => 'error',
                'message' => 'Invalid action. Use: status, send_request, cancel_request, respond_request, list_friends, list_incoming, list_outgoing, unfriend',
            ], 400);
    }
} catch (Throwable $e) {
    error_log('friend_api: ' . $e->getMessage());
    friend_api_json(['status' => 'error', 'message' => 'Server error'], 500);
}
