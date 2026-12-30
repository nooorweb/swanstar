<?php
if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
include 'config.php';
require_once __DIR__ . '/api_cache_helper.php';
require_once __DIR__ . '/room_country_helper.php';
require_once __DIR__ . '/user_verification_helper.php';
require_once __DIR__ . '/room_weekly_level_helper.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/room_headwear_helper.php';
header('Content-Type: application/json');
header('Cache-Control: private, max-age=5');

// Sukoon: same-country rooms only. Oniza: all countries unless ?country= passed.
$requires_country = room_app_requires_country_filter();
$viewer_user_id = room_resolve_viewer_user_id($conn);
$country_filter = resolve_room_country_filter($conn);
$requested_country = $country_filter;
$country_profile_default = room_country_used_profile_default($conn);
$noCache = isset($_GET['nocache']) && ($_GET['nocache'] === '1' || $_GET['nocache'] === 'true');
if ($noCache) {
    header('Cache-Control: no-store');
}
$pageRaw = $_GET['page'] ?? $_POST['page'] ?? null;
$perPageRaw = $_GET['per_page'] ?? $_GET['perPage'] ?? $_GET['limit'] ?? $_POST['per_page'] ?? $_POST['perPage'] ?? $_POST['limit'] ?? null;
$paged = ($pageRaw !== null && $pageRaw !== '') || ($perPageRaw !== null && $perPageRaw !== '');
$page = max(1, (int) ($pageRaw ?? 1));
$perPage = (int) ($perPageRaw ?? 20);
if ($perPage <= 0) {
    $perPage = 20;
}
$perPage = min(50, $perPage);

if ($viewer_user_id > 0 && $country_filter !== null && $country_filter !== '') {
    room_ensure_user_country($conn, $viewer_user_id, $country_filter);
}

$cacheKey = api_cache_key('rooms_list', [
    'country' => $requested_country ?? '',
    'viewer' => $viewer_user_id,
    'host' => $_SERVER['HTTP_HOST'] ?? '',
    'page' => $paged ? $page : 0,
    'per_page' => $paged ? $perPage : 0,
    'v' => 'phone_card_v3',
]);

// Safe: only closes empty duplicate open rooms in DB, max once per 5 min (not on every poll).
room_maybe_cleanup_duplicate_open_rooms($conn);

if (!$noCache) {
    $cached = api_cache_get($cacheKey);
    if ($cached !== null) {
        echo json_encode($cached, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// ✅ Step 4: Build query based on country filter
$country_fallback = false;

$fetchRooms = function (?string $filterCountry) use ($viewer_user_id): array {
    global $conn;
    $activeWhere = room_list_active_where_sql('r');
    $oneJoin = room_sql_one_per_host_join('r');
    $participantJoin = "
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
    ";
    if (!empty($filterCountry)) {
        $cf = room_country_list_filter_sql($viewer_user_id, (string) $filterCountry);
        $query = "SELECT r.*, u.name as creator_name, u.country as country,
                       COALESCE(u.is_verified, 0) as is_verified,
                       COALESCE(rp.participant_count, 0) as participant_count
                FROM rooms r
                JOIN users u ON r.creator_id = u.id
                {$oneJoin}
                {$participantJoin}
                WHERE {$activeWhere}{$cf['sql']}
                GROUP BY r.id
                ORDER BY COALESCE(r.is_pin, 0) DESC, participant_count DESC, r.created_at DESC";
        $stmt = $conn->prepare($query);
        room_bind_country_list_filter($stmt, $cf['types'], (string) $filterCountry, $viewer_user_id, $cf['aliases']);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $query = "SELECT r.*, u.name as creator_name, u.country as country,
                       COALESCE(u.is_verified, 0) as is_verified,
                       COALESCE(rp.participant_count, 0) as participant_count
                FROM rooms r
                JOIN users u ON r.creator_id = u.id
                {$oneJoin}
                {$participantJoin}
                WHERE {$activeWhere}
                GROUP BY r.id
                ORDER BY COALESCE(r.is_pin, 0) DESC, participant_count DESC, r.created_at DESC";
        $result = $conn->query($query);
    }

    $rooms = [];
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            if (!empty($row['room_profile'])) {
                if (strpos($row['room_profile'], 'http') !== 0) {
                    $row['room_profile'] = 'https://' . $_SERVER['HTTP_HOST'] . '/' . ltrim($row['room_profile'], '/');
                }
            }
            $row['participant_avatars'] = [];
            $row['is_verified'] = user_verification_normalize($row['is_verified'] ?? 0);
            $row = room_attach_country_fields($row);
            $rooms[] = room_attach_host_key($row);
        }
    }
    return room_dedupe_list_by_room_id($rooms);
};

$rooms = $fetchRooms($country_filter);
$rooms = room_dedupe_list_by_creator($rooms);
$rooms = room_dedupe_list_by_room_id($rooms);
$rooms = room_sort_pinned_first($rooms);
if ($viewer_user_id > 0) {
    $ownRooms = room_fetch_viewer_open_rooms($conn, $viewer_user_id);
    room_format_profile_urls($ownRooms);
    $rooms = room_merge_viewer_own_rooms($rooms, $ownRooms);
    $rooms = room_dedupe_list_by_creator($rooms);
    $rooms = room_dedupe_list_by_room_id($rooms);
    $rooms = room_sort_pinned_first($rooms);
}
// Global fallback only for apps that show all countries (not Sukoon).
if (!$requires_country && empty($rooms) && !empty($requested_country)) {
    $country_fallback = true;
    $country_filter = null;
    $rooms = $fetchRooms(null);
    $rooms = room_dedupe_list_by_creator($rooms);
    $rooms = room_dedupe_list_by_room_id($rooms);
    $rooms = room_sort_pinned_first($rooms);
    // Client filters by room.country === user.country — align for display when showing global fallback.
    foreach ($rooms as &$roomRow) {
        $roomRow['country'] = $requested_country;
    }
    unset($roomRow);
}

// If user has a Global ID, the mobile client will STILL hide rooms from other countries
// because of a hardcoded room.country == user.country check.
// We must mask the room's country to match the user's actual country so they display properly.
if ($viewer_user_id > 0 && function_exists('room_user_has_global_access')) {
    if (room_user_has_global_access($conn, $viewer_user_id)) {
        $actual_user_country = room_lookup_user_country($conn, $viewer_user_id);
        if (!empty($actual_user_country)) {
            foreach ($rooms as &$roomRow) {
                $roomRow['country'] = $actual_user_country;
            }
            unset($roomRow);
        }
    }
}

$totalRooms = count($rooms);
$lastPage = $totalRooms > 0 ? (int) ceil($totalRooms / max(1, $perPage)) : 1;
if ($paged) {
    $offset = ($page - 1) * $perPage;
    $rooms = array_values(array_slice($rooms, $offset, $perPage));
}

$roomIds = [];
foreach ($rooms as $room) {
    $roomIds[] = (int) $room['id'];
}

// Batch participant avatars (one query instead of N per room)
if (!empty($roomIds)) {
    $idList = implode(',', array_map('intval', $roomIds));
    $avatarSql = "
        SELECT rp.room_id, COALESCE(u1.profile_url, u2.profile_url) AS profile_url, rp.is_host, rp.joined_at
        FROM room_participants rp
        LEFT JOIN users u1 ON rp.user_id = u1.id
        LEFT JOIN users u2 ON u1.id IS NULL AND rp.user_id = u2.unique_user_id
        WHERE rp.room_id IN ($idList)
          AND COALESCE(u1.profile_url, u2.profile_url) IS NOT NULL 
          AND COALESCE(u1.profile_url, u2.profile_url) != ''
        ORDER BY rp.room_id, rp.is_host DESC, rp.joined_at DESC
    ";
    $avatarRes = $conn->query($avatarSql);
    $avatarsByRoom = [];
    if ($avatarRes) {
        while ($av = $avatarRes->fetch_assoc()) {
            $rid = (int) $av['room_id'];
            if (!isset($avatarsByRoom[$rid])) {
                $avatarsByRoom[$rid] = [];
            }
            if (count($avatarsByRoom[$rid]) >= 3) {
                continue;
            }
            $url = trim($av['profile_url'] ?? '');
            if ($url === '') {
                continue;
            }
            if (strpos($url, 'http') !== 0) {
                $url = 'https://' . $_SERVER['HTTP_HOST'] . '/' . ltrim($url, '/');
            }
            $avatarsByRoom[$rid][] = $url;
        }
    }
    foreach ($rooms as &$room) {
        $room['participant_avatars'] = $avatarsByRoom[(int) $room['id']] ?? [];
    }
    unset($room);
}

// PK Mode badge for room list (outside room)
if (is_file(__DIR__ . '/pk_mode_helpers.php')) {
    require_once __DIR__ . '/pk_mode_helpers.php';
    if (function_exists('pk_mode_attach_to_room_rows')) {
        pk_mode_attach_to_room_rows($conn, $rooms);
    }
}

if (function_exists('rwl_attach_list_fields')) {
    $rooms = rwl_attach_list_fields($conn, $rooms);
}
$rooms = room_list_attach_creator_cards($conn, $rooms);
$rooms = room_headwear_attach_to_rooms($conn, $rooms);

$payload = [
    "status" => "success",
    "total" => $paged ? $totalRooms : count($rooms),
    "filtered_by_country" => $requested_country,
    "country_fallback" => $country_fallback,
    "country_profile_default" => $country_profile_default,
    "country_filter_required" => false,
    "rooms" => $rooms,
];
if ($paged) {
    $payload['pagination'] = [
        'page' => $page,
        'per_page' => $perPage,
        'total' => $totalRooms,
        'last_page' => $lastPage,
        'has_more' => $page < $lastPage,
    ];
}

if (!$noCache) {
    api_cache_set($cacheKey, $payload, 5);
}

echo json_encode($payload, JSON_UNESCAPED_UNICODE);
