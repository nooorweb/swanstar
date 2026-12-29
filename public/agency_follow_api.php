<?php
/**
 * Agency follow + join invite.
 *
 * POST/GET agency_follow_api.php  JSON or form
 *   follow / unfollow
 *   get_followers  owner_id | user_id, agency_id optional
 *   invite         owner_id, user_id (follower) | target_user_id
 *   get_invites    owner user_id, agency_id optional (status list)
 *   accept / decline  follower user_id + request_id
 */
include __DIR__ . '/config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/agency_follow_helpers.php';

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

function agency_follow_api_param(array $keys, $default = '')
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

$action = strtolower(str_replace(['-', ' '], '_', agency_follow_api_param(['action', 'type', 'cmd'])));
$map = [
    'follow_agency' => 'follow',
    'unfollow_agency' => 'unfollow',
    'invites' => 'get_invites',
    'list_invites' => 'get_invites',
    'get_invite' => 'get_invites',
    'followers' => 'get_followers',
    'list_followers' => 'get_followers',
    'send_invite' => 'invite',
    'invite_user' => 'invite',
    'agree' => 'accept',
    'join' => 'accept',
    'approve' => 'accept',
    'reject' => 'decline',
];
$action = $map[$action] ?? $action;

$userId = agency_follow_resolve_user($conn, agency_follow_api_param([
    'user_id', 'userId', 'uid', 'unique_user_id',
]));
$agencyId = agency_follow_resolve_agency($conn, agency_follow_api_param([
    'agency_id', 'agencyId', 'agency_code', 'agencyCode', 'id',
]));
$requestId = (int) agency_follow_api_param(['request_id', 'requestId', 'invite_id', 'inviteId'], '0');
$ownerId = agency_follow_resolve_user($conn, agency_follow_api_param([
    'owner_id', 'ownerId', 'owner_user_id',
]));
$followerId = agency_follow_resolve_user($conn, agency_follow_api_param([
    'target_user_id', 'follower_id', 'invite_user_id', 'follow_user_id', 'to_user_id',
]));

agency_follow_ensure_schema($conn);

if ($action === '') {
    echo json_encode(['status' => 'error', 'message' => 'Action parameter is required']);
    exit;
}

try {
    switch ($action) {
        case 'follow':
            if ($userId <= 0 || $agencyId <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'user_id and agency_id required']);
                break;
            }
            $done = agency_follow_do_follow($conn, $userId, $agencyId);
            echo json_encode([
                'status' => $done['ok'] ? 'success' : 'error',
                'message' => $done['message'],
                'data' => $done['data'],
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'unfollow':
            if ($userId <= 0 || $agencyId <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'user_id and agency_id required']);
                break;
            }
            $done = agency_follow_do_unfollow($conn, $userId, $agencyId);
            echo json_encode([
                'status' => 'success',
                'message' => $done['message'],
                'data' => $done['data'],
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'get_invites':
            $ownerUserId = $ownerId > 0 ? $ownerId : $userId;
            if ($ownerUserId <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'user_id required']);
                break;
            }
            if ($agencyId <= 0) {
                $agencyId = agency_follow_owner_agency_id($conn, $ownerUserId);
            }
            if ($agencyId <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'agency_id required']);
                break;
            }
            $agency = agency_follow_load_agency($conn, $agencyId);
            if (!$agency) {
                echo json_encode(['status' => 'error', 'message' => 'Agency not found']);
                break;
            }
            if ((int) $agency['owner_user_id'] !== $ownerUserId) {
                echo json_encode(['status' => 'error', 'message' => 'Only the agency owner can view invites']);
                break;
            }
            $rows = agency_follow_list_invites($conn, $agencyId);
            echo json_encode([
                'status' => 'success',
                'message' => 'Invites loaded',
                'data' => $rows,
                'count' => count($rows),
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'get_followers':
            $ownerUserId = $ownerId > 0 ? $ownerId : $userId;
            if ($ownerUserId <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'owner_id / user_id required']);
                break;
            }
            if ($agencyId <= 0) {
                $agencyId = agency_follow_owner_agency_id($conn, $ownerUserId);
            }
            if ($agencyId <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'Agency not found for this owner']);
                break;
            }
            $agency = agency_follow_load_agency($conn, $agencyId);
            if (!$agency || (int) $agency['owner_user_id'] !== $ownerUserId) {
                echo json_encode(['status' => 'error', 'message' => 'Only the agency owner can view followers']);
                break;
            }
            $followers = agency_follow_list_owner_followers($conn, $ownerUserId, $agencyId);
            echo json_encode([
                'status' => 'success',
                'message' => 'Followers loaded',
                'data' => $followers,
                'count' => count($followers),
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'invite':
            $ownerUserId = $ownerId > 0 ? $ownerId : ($followerId > 0 ? $userId : 0);
            $inviteeId = $followerId > 0 ? $followerId : ($ownerId > 0 ? $userId : 0);
            if ($ownerUserId <= 0 || $inviteeId <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'owner_id and follower user_id required']);
                break;
            }
            $done = agency_follow_owner_send_invite($conn, $ownerUserId, $inviteeId, $agencyId);
            echo json_encode([
                'status' => $done['ok'] ? 'success' : 'error',
                'message' => $done['message'],
                'code' => $done['code'] ?? null,
                'data' => $done['data'] ?? null,
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'accept':
        case 'decline':
            if ($userId <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'user_id required']);
                break;
            }
            if ($requestId <= 0) {
                $pending = $conn->prepare("SELECT id FROM agency_follow_invites WHERE user_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 1");
                if ($pending) {
                    $pending->bind_param('i', $userId);
                    $pending->execute();
                    $pr = $pending->get_result()->fetch_assoc();
                    $pending->close();
                    $requestId = $pr ? (int) $pr['id'] : 0;
                }
            }
            if ($requestId <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'No pending invite found']);
                break;
            }
            $done = $action === 'accept'
                ? agency_follow_accept($conn, $requestId, $userId)
                : agency_follow_decline($conn, $requestId, $userId);
            echo json_encode([
                'status' => $done['ok'] ? 'success' : 'error',
                'message' => $done['message'],
                'data' => $done['data'],
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'admin_list':
        case 'admin_accept':
        case 'admin_decline':
            if (session_status() === PHP_SESSION_NONE) {
                @session_start();
            }
            $helper = __DIR__ . '/admin/src/admin_session_helper.php';
            if (is_file($helper)) {
                require_once $helper;
                if (isset($conn) && $conn instanceof mysqli && function_exists('admin_try_remember_login')) {
                    admin_try_remember_login($conn);
                }
            }
            if ((int) ($_SESSION['user_id'] ?? 0) <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'Admin login required']);
                break;
            }
            if ($action === 'admin_list') {
                $statusFilter = strtolower(trim((string) agency_follow_api_param(['status'], 'pending')));
                if (!in_array($statusFilter, ['pending', 'accepted', 'declined', 'all'], true)) {
                    $statusFilter = 'pending';
                }
                $rows = agency_follow_admin_list($conn, $statusFilter === 'all' ? '' : $statusFilter);
                echo json_encode([
                    'status' => 'success',
                    'message' => 'Follow invites loaded',
                    'data' => $rows,
                    'count' => count($rows),
                ], JSON_UNESCAPED_UNICODE);
                break;
            }
            if ($requestId <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'request_id is required']);
                break;
            }
            $invite = agency_follow_get_invite($conn, $requestId);
            if (!$invite) {
                echo json_encode(['status' => 'error', 'message' => 'Invite not found']);
                break;
            }
            $invitee = (int) ($invite['user_id'] ?? 0);
            $done = $action === 'admin_accept'
                ? agency_follow_accept($conn, $requestId, $invitee, true)
                : agency_follow_decline($conn, $requestId, $invitee, true);
            echo json_encode([
                'status' => $done['ok'] ? 'success' : 'error',
                'message' => $done['message'],
                'data' => $done['data'],
            ], JSON_UNESCAPED_UNICODE);
            break;

        default:
            echo json_encode(['status' => 'error', 'message' => 'Invalid action. Use: follow, unfollow, get_followers, invite, get_invites, accept, decline']);
            break;
    }
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => 'Server error: ' . $e->getMessage()]);
}
