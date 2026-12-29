<?php
/**
 * PK Room Mode API
 *
 * POST /pk_mode_api.php
 * Single-room: start_pk | stop_pk | get_pk_status | get_pk_ranking | list_active_pks
 * 2-room invite: enable_pk | disable_pk | set_pk_enabled | list_pk_opponents
 *                invite_pk | accept_pk | reject_pk
 *
 * Ranking = sender coins only (receiver never counted).
 */

include __DIR__ . '/config.php';
require_once __DIR__ . '/pk_mode_helpers.php';
if (is_file(__DIR__ . '/unique_id_history_helpers.php')) {
    require_once __DIR__ . '/unique_id_history_helpers.php';
}
if (is_file(__DIR__ . '/room_moderation_helpers.php')) {
    require_once __DIR__ . '/room_moderation_helpers.php';
}

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    exit(0);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && empty($_GET['action'])) {
    echo json_encode([
        'API_Title' => 'PK Room Mode API',
        'Status' => 'LIVE',
        'Base_URL' => 'https://swanstarvoice.online/pk_mode_api.php',
        'Method' => 'POST (JSON or form)',
        'Rules' => [
            'Durations from admin (default 5/10/15 min)',
            'Enable PK per room before invite list',
            'Invite → wait (~30s) → accept; timer starts only after accept',
            '2-room combined session after accept',
            'Ranking = sender coins only',
            'Special/Game/Random PK = coming soon',
        ],
        'Actions' => [
            'enable_pk' => ['user_id', 'room_id'],
            'disable_pk' => ['user_id', 'room_id'],
            'set_pk_enabled' => ['user_id', 'room_id', 'enabled'],
            'list_pk_opponents' => ['user_id', 'room_id', 'country?'],
            'invite_pk' => ['user_id', 'room_id', 'target_user_id', 'target_room_id', 'duration_seconds?'],
            'accept_pk' => ['user_id', 'room_id', 'session_id|invite_id'],
            'reject_pk' => ['user_id', 'room_id', 'session_id|invite_id'],
            'start_pk' => ['user_id', 'room_id', 'duration_seconds?'],
            'stop_pk' => ['user_id', 'room_id'],
            'get_pk_status' => ['room_id', 'user_id?'],
            'get_pk_ranking' => ['room_id', 'session_id?', 'limit?'],
            'list_active_pks' => ['limit?'],
        ],
        'Socket_Events' => [
            'pk:started', 'pk:updated', 'pk:ended', 'pk:status',
            'pk:invite', 'pk:accepted', 'pk:rejected', 'pk:invite_timeout',
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

$raw = file_get_contents('php://input');
$input = json_decode($raw ?: '', true);
if (!is_array($input)) {
    $input = [];
}
$input = array_merge($_GET, $_POST, $input);

$action = trim((string) ($input['action'] ?? ''));
$resolve = static function ($v) use ($conn) {
    if (function_exists('unique_id_resolve_user_id')) {
        return unique_id_resolve_user_id($conn, $v ?? 0);
    }
    return (int) ($v ?? 0);
};

$userId = $resolve($input['user_id'] ?? $input['actor_id'] ?? 0);
$roomId = (int) ($input['room_id'] ?? 0);
$sessionId = (int) ($input['session_id'] ?? $input['invite_id'] ?? 0);
$duration = isset($input['duration_seconds']) ? (int) $input['duration_seconds'] : null;
$limit = (int) ($input['limit'] ?? 50);
$targetUserId = $resolve($input['target_user_id'] ?? 0);
$targetRoomId = (int) ($input['target_room_id'] ?? 0);
$country = isset($input['country']) ? trim((string) $input['country']) : null;
$enabledRaw = $input['enabled'] ?? null;

function pk_api_out(bool $ok, string $message, $data = null, int $http = 200): void
{
    http_response_code($http);
    $out = [
        'status' => $ok ? 'success' : 'error',
        'message' => $message,
    ];
    if ($data !== null) {
        $out['data'] = $data;
    }
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    if (!$conn || $conn->connect_error) {
        pk_api_out(false, 'Database connection failed', null, 500);
    }
    pk_mode_ensure_tables($conn);

    switch ($action) {
        case 'enable_pk':
        case 'disable_pk':
        case 'set_pk_enabled':
            $enabled = $action === 'enable_pk' ? true
                : ($action === 'disable_pk' ? false
                : filter_var($enabledRaw, FILTER_VALIDATE_BOOLEAN));
            $res = pk_mode_set_enabled($conn, $roomId, $userId, (bool) $enabled);
            pk_api_out(
                !empty($res['ok']),
                (string) ($res['message'] ?? ''),
                $res['data'] ?? null,
                (int) ($res['http'] ?? (!empty($res['ok']) ? 200 : 400))
            );
            break;

        case 'list_pk_opponents':
        case 'list_pk_enabled':
            $res = pk_mode_list_opponents($conn, $roomId, $userId, $country);
            pk_api_out(
                !empty($res['ok']),
                (string) ($res['message'] ?? ''),
                $res['data'] ?? null,
                (int) ($res['http'] ?? (!empty($res['ok']) ? 200 : 400))
            );
            break;

        case 'invite_pk':
            $res = pk_mode_invite($conn, $roomId, $userId, $targetUserId, $targetRoomId, $duration);
            pk_api_out(
                !empty($res['ok']),
                (string) ($res['message'] ?? ''),
                $res['data'] ?? null,
                (int) ($res['http'] ?? (!empty($res['ok']) ? 200 : 400))
            );
            break;

        case 'accept_pk':
            $res = pk_mode_accept($conn, $roomId, $userId, $sessionId);
            pk_api_out(
                !empty($res['ok']),
                (string) ($res['message'] ?? ''),
                $res['data'] ?? null,
                (int) ($res['http'] ?? (!empty($res['ok']) ? 200 : 400))
            );
            break;

        case 'reject_pk':
            $res = pk_mode_reject($conn, $roomId, $userId, $sessionId);
            pk_api_out(
                !empty($res['ok']),
                (string) ($res['message'] ?? ''),
                $res['data'] ?? null,
                (int) ($res['http'] ?? (!empty($res['ok']) ? 200 : 400))
            );
            break;

        case 'start_pk':
            $res = pk_mode_start($conn, $roomId, $userId, $duration);
            pk_api_out(
                !empty($res['ok']),
                (string) ($res['message'] ?? ''),
                $res['data'] ?? null,
                (int) ($res['http'] ?? (!empty($res['ok']) ? 200 : 400))
            );
            break;

        case 'stop_pk':
            $res = pk_mode_stop($conn, $roomId, $userId);
            pk_api_out(
                !empty($res['ok']),
                (string) ($res['message'] ?? ''),
                $res['data'] ?? null,
                (int) ($res['http'] ?? (!empty($res['ok']) ? 200 : 400))
            );
            break;

        case 'get_pk_status':
            if ($roomId <= 0) {
                pk_api_out(false, 'room_id is required', null, 400);
            }
            $res = pk_mode_status($conn, $roomId);
            pk_api_out(true, (string) $res['message'], $res['data']);
            break;

        case 'get_pk_ranking':
            if ($roomId <= 0 && $sessionId <= 0) {
                pk_api_out(false, 'room_id or session_id is required', null, 400);
            }
            if ($sessionId <= 0) {
                $st = pk_mode_status($conn, $roomId);
                $sessionId = (int) ($st['data']['session_id'] ?? 0);
                if ($sessionId <= 0) {
                    pk_api_out(true, 'No PK session', [
                        'pk_active' => false,
                        'top3' => [],
                        'ranking' => [],
                        'winner' => null,
                    ]);
                }
                pk_api_out(true, 'Ranking', $st['data']);
            }
            $session = pk_mode_fetch_session($conn, $sessionId);
            if (!$session) {
                pk_api_out(false, 'Session not found', null, 404);
            }
            $session = pk_mode_finalize_if_expired($conn, $session);
            pk_api_out(true, 'Ranking', pk_mode_session_payload($conn, $session, true, $limit > 0 ? $limit : 50));
            break;

        case 'list_active_pks':
            @$conn->query("
                UPDATE room_pk_sessions
                SET status = 'ended', ended_at = NOW(), end_reason = 'timer'
                WHERE status = 'active' AND ends_at <= NOW()
            ");
            $lim = max(1, min(200, $limit > 0 ? $limit : 50));
            $res = $conn->query("
                SELECT id, room_id, opponent_room_id, started_by, started_at, ends_at, duration_seconds
                FROM room_pk_sessions
                WHERE status = 'active'
                ORDER BY started_at DESC
                LIMIT {$lim}
            ");
            $list = [];
            $now = time();
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $endsTs = strtotime((string) $row['ends_at']) ?: 0;
                    $list[] = [
                        'session_id' => (int) $row['id'],
                        'room_id' => (int) $row['room_id'],
                        'opponent_room_id' => isset($row['opponent_room_id']) ? (int) $row['opponent_room_id'] : null,
                        'pk_active' => true,
                        'badge' => 'PK',
                        'badge_label' => 'PK Active',
                        'started_by' => (int) $row['started_by'],
                        'started_at' => (string) $row['started_at'],
                        'ends_at' => (string) $row['ends_at'],
                        'remaining_seconds' => max(0, $endsTs - $now),
                        'duration_seconds' => (int) $row['duration_seconds'],
                    ];
                }
            }
            pk_api_out(true, 'Active PKs', ['rooms' => $list, 'count' => count($list)]);
            break;

        default:
            pk_api_out(false, 'Invalid action. Use: enable_pk, disable_pk, set_pk_enabled, list_pk_opponents, invite_pk, accept_pk, reject_pk, start_pk, stop_pk, get_pk_status, get_pk_ranking, list_active_pks', null, 400);
    }
} catch (Throwable $e) {
    pk_api_out(false, 'PK API error: ' . $e->getMessage(), null, 500);
}
