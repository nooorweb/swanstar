<?php
/**
 * TOP 1 Room for app-open notification.
 * Priority: admin-pinned room (is_pin=1), else natural #1 by participants.
 */
if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
include __DIR__ . '/config.php';
require_once __DIR__ . '/room_country_helper.php';
require_once __DIR__ . '/user_verification_helper.php';
require_once __DIR__ . '/api_cache_helper.php';
require_once __DIR__ . '/room_headwear_helper.php';
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Cache-Control: private, max-age=20');

try {
    $cacheKey = api_cache_key('top1_room', [
        'host' => $_SERVER['HTTP_HOST'] ?? '',
        'viewer' => (int) ($_GET['user_id'] ?? $_GET['viewer_id'] ?? 0),
        'v' => '3',
    ]);
    $cached = api_cache_get($cacheKey);
    if ($cached !== null) {
        echo json_encode($cached, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (isset($conn) && $conn instanceof mysqli && function_exists('user_verification_ensure_schema')) {
        user_verification_ensure_schema($conn);
    }
    $viewer_user_id = room_resolve_viewer_user_id($conn);
    $country_filter = resolve_room_country_filter($conn);
    if ($viewer_user_id > 0 && $country_filter !== null && $country_filter !== '') {
        room_ensure_user_country($conn, $viewer_user_id, $country_filter);
    }

    $activeWhere = room_list_active_where_sql('r');
    $oneJoin = room_sql_one_per_host_join('r');
    $hostJoin = room_list_host_join_sql('r', 'u');

    $select = "
        SELECT
            r.id,
            r.room_code,
            COALESCE(NULLIF(r.room_name, ''), r.name) AS room_name,
            COALESCE(r.room_status, r.status) AS room_status,
            COALESCE(NULLIF(r.host_user_id, 0), r.creator_id) AS host_user_id,
            r.creator_id,
            r.status,
            r.room_profile,
            COALESCE(r.is_pin, 0) AS is_pin,
            u.name AS host_name,
            u.country AS country,
            COALESCE(u.is_verified, 0) AS is_verified,
            COALESCE(rp.participant_count, 0) AS participant_count
        FROM rooms r
        {$hostJoin}
        {$oneJoin}
        LEFT JOIN (
            SELECT room_id, COUNT(DISTINCT user_id) AS participant_count
            FROM room_participants
            WHERE joined_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
               OR EXISTS (
                   SELECT 1 FROM room_seats rs 
                   WHERE rs.room_id = room_participants.room_id 
                     AND (rs.user_id = room_participants.user_id) 
                     AND COALESCE(rs.is_occupied, 0) <> 0
               )
            GROUP BY room_id
        ) rp ON rp.room_id = r.id
        WHERE {$activeWhere}
    ";

    if (!empty($country_filter)) {
        $cf = room_country_list_filter_sql($viewer_user_id, (string) $country_filter);
        $sql = $select . $cf['sql'] . ' ORDER BY COALESCE(r.is_pin, 0) DESC, participant_count DESC, r.created_at DESC LIMIT 1';
        $stmt = $conn->prepare($sql);
        room_bind_country_list_filter($stmt, $cf['types'], $country_filter, $viewer_user_id, $cf['aliases']);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    } else {
        $sql = $select . ' ORDER BY COALESCE(r.is_pin, 0) DESC, participant_count DESC, r.created_at DESC LIMIT 1';
        $result = $conn->query($sql);
        $row = $result ? $result->fetch_assoc() : null;
    }

    if (!$row) {
        echo json_encode([
            'status' => 'success',
            'message' => 'No open rooms',
            'data' => null,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $row['is_verified'] = user_verification_normalize($row['is_verified'] ?? 0);
    $row = room_attach_host_key($row);
    if (!empty($row['room_profile']) && strpos((string) $row['room_profile'], 'http') !== 0) {
        $host = $_SERVER['HTTP_HOST'] ?? (strpos(__DIR__, 'oniza-voice') !== false ? 'swanstarvoice.online' : 'swanstarvoice.online');
        $row['room_profile'] = 'https://' . $host . '/' . ltrim((string) $row['room_profile'], '/');
    }

    $isPinned = (int) ($row['is_pin'] ?? 0) === 1;
    $roomId = (int) $row['id'];
    $roomName = (string) ($row['room_name'] ?? 'Room');

    $payload = [
        'status' => 'success',
        'message' => $isPinned ? 'Pinned TOP 1 room' : 'Current TOP 1 room',
        'data' => [
            'room_id' => $roomId,
            'id' => $roomId,
            'room_code' => $row['room_code'] ?? null,
            'room_name' => $roomName,
            'room_profile' => $row['room_profile'] ?? null,
            'host_user_id' => (int) ($row['host_user_id'] ?? 0),
            'host_name' => $row['host_name'] ?? null,
            'country' => $row['country'] ?? null,
            'participant_count' => (int) ($row['participant_count'] ?? 0),
            'is_pin' => $isPinned ? 1 : 0,
            'is_pinned_top1' => $isPinned,
            'is_top1' => true,
            'title' => 'TOP 1 Room',
            'body' => $isPinned
                ? ('Pinned room: ' . $roomName)
                : ('Current TOP 1: ' . $roomName),
            'join_button' => 'Join',
            'action' => 'join',
            'type' => 'top1_room',
        ],
    ];
    $headwearRoom = room_headwear_attach_to_room($conn, [
        'creator_id' => (int) ($row['creator_id'] ?? 0),
    ]);
    $payload['data']['room_headwear'] = $headwearRoom['room_headwear'] ?? null;
    $payload['data']['creator_id'] = (int) ($row['creator_id'] ?? 0);
    api_cache_set($cacheKey, $payload, 25);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Failed to load TOP 1 room: ' . $e->getMessage(),
    ]);
}
