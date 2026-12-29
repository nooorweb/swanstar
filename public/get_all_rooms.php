<?php
include 'config.php';
require_once __DIR__ . '/room_country_helper.php';
require_once __DIR__ . '/user_verification_helper.php';
require_once __DIR__ . '/api_cache_helper.php';
header('Content-Type: application/json');

/**
 * GET ALL ROOMS API — Oniza: all countries. Sukoon: viewer country only.
 */
try {
    $requires_country = room_app_requires_country_filter();
    $viewer_user_id = room_resolve_viewer_user_id($conn);
    $country_filter = resolve_room_country_filter($conn);
    $country_profile_default = room_country_used_profile_default($conn);

    if ($viewer_user_id > 0 && $country_filter !== null && $country_filter !== '') {
        room_ensure_user_country($conn, $viewer_user_id, $country_filter);
    }

    $roomsListCacheKey = api_cache_key('rooms_all', [
        'country' => $country_filter ?? '',
        'viewer' => $viewer_user_id,
        'host' => $_SERVER['HTTP_HOST'] ?? '',
    ]);
    $cachedRooms = api_cache_get($roomsListCacheKey);
    if (is_array($cachedRooms)) {
        echo json_encode($cachedRooms, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Safe listing only — no global duplicate close on every HTTP request (seat auto-drop fix).
    $activeWhere = room_list_active_where_sql('r');
    $hostJoin = room_list_host_join_sql('r', 'u');
    $oneJoin = room_sql_one_per_host_join('r');

    $baseQuery = "
        SELECT
            r.id, r.room_code,
            COALESCE(NULLIF(r.room_name, ''), r.name) AS room_name,
            COALESCE(r.room_status, r.status) AS room_status,
            COALESCE(NULLIF(r.host_user_id, 0), r.creator_id) AS host_user_id,
            r.creator_id, r.status, r.room_profile, r.is_pin,
            r.created_at, r.updated_at,
            u.name AS host_name,
            u.email AS host_email,
            u.country AS country,
            u.unique_user_id AS host_unique_id,
            COALESCE(NULLIF(CAST(u.unique_user_id AS CHAR), ''), CAST(u.id AS CHAR)) AS creator_unique_id,
            COALESCE(u.is_verified, 0) AS is_verified,
            COALESCE(rp.participant_count, 0) AS participant_count,
            COALESCE(ub.active_bans, 0) AS active_bans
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
        LEFT JOIN (
            SELECT room_id, COUNT(*) AS active_bans
            FROM user_bans
            WHERE banned_until > NOW()
            GROUP BY room_id
        ) ub ON ub.room_id = r.id
        WHERE {$activeWhere}
    ";

    if (!empty($country_filter)) {
        $cf = room_country_list_filter_sql($viewer_user_id, (string) $country_filter);
        $baseQuery .= $cf['sql'];
        $query = $baseQuery . ' ORDER BY COALESCE(r.is_pin, 0) DESC, participant_count DESC, r.created_at DESC LIMIT 100';
        $stmt = $conn->prepare($query);
        room_bind_country_list_filter($stmt, $cf['types'], $country_filter, $viewer_user_id, $cf['aliases']);
        $stmt->execute();
        $result = $stmt->get_result();
        $stmt->close();
    } else {
        $query = $baseQuery . ' ORDER BY COALESCE(r.is_pin, 0) DESC, participant_count DESC, r.created_at DESC LIMIT 100';
        $result = $conn->query($query);
    }

    if (!$result) {
        throw new Exception('Database query failed: ' . $conn->error);
    }

    $rooms = [];
    while ($row = $result->fetch_assoc()) {
        $row['is_verified'] = user_verification_normalize($row['is_verified'] ?? 0);
        if (function_exists('room_attach_country_fields')) {
            $row = room_attach_country_fields($row);
        }
        $rooms[] = room_attach_host_key($row);
    }

    $rooms = room_dedupe_list_by_creator($rooms);
    $rooms = room_dedupe_list_by_room_id($rooms);
    if (function_exists('room_sort_pinned_first')) {
        $rooms = room_sort_pinned_first($rooms);
    }
    if ($viewer_user_id > 0) {
        $ownRooms = room_fetch_viewer_open_rooms($conn, $viewer_user_id);
        $rooms = room_merge_viewer_own_rooms($rooms, $ownRooms);
        $rooms = room_dedupe_list_by_creator($rooms);
        $rooms = room_dedupe_list_by_room_id($rooms);
        if (function_exists('room_sort_pinned_first')) {
            $rooms = room_sort_pinned_first($rooms);
        }
    }

    if (is_file(__DIR__ . '/pk_mode_helpers.php')) {
        require_once __DIR__ . '/pk_mode_helpers.php';
        if (function_exists('pk_mode_attach_to_room_rows')) {
            pk_mode_attach_to_room_rows($conn, $rooms);
        }
    }

    $roomsPayload = [
        'status' => 'success',
        'message' => 'Rooms retrieved successfully',
        'filtered_by_country' => $country_filter,
        'country_profile_default' => $country_profile_default,
        'country_filter_required' => false,
        'data' => [
            'rooms' => $rooms,
            'total_rooms' => count($rooms),
        ],
    ];
    api_cache_set($roomsListCacheKey, $roomsPayload, 8);
    echo json_encode($roomsPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Exception $e) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Failed to retrieve rooms: ' . $e->getMessage(),
    ]);
}
