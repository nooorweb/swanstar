<?php
/**
 * Shared user/room search for HTTP search_api.php and WS search.
 */
if (!function_exists('app_search_normalize_term')) {
    function app_search_normalize_term($term): string
    {
        $term = trim((string) $term);
        if ($term === '') {
            return '';
        }
        if (function_exists('unique_id_normalize')) {
            return unique_id_normalize($term);
        }
        return $term;
    }
}

if (!function_exists('app_search_users')) {
    /**
     * @return array{results:array,total:int}
     */
    function app_search_users(mysqli $conn, string $searchTerm, int $currentUserId = 0, int $limit = 20, int $offset = 0): array
    {
        $searchTerm = app_search_normalize_term($searchTerm);
        if ($searchTerm === '') {
            return ['results' => [], 'total' => 0];
        }
        $limit = max(1, min(50, $limit));
        $offset = max(0, $offset);
        $like = '%' . $searchTerm . '%';
        $resolvedId = 0;
        if (function_exists('app_resolve_complete_user_id')) {
            $resolvedId = app_resolve_complete_user_id($conn, $searchTerm);
        } elseif (function_exists('unique_id_resolve_user_id')) {
            $resolvedId = (int) unique_id_resolve_user_id($conn, $searchTerm);
        }

        // Complete user ID (including your own) always wins — Search Users tab.
        if ($resolvedId > 0 && $offset === 0) {
            $exact = app_fetch_user_row_for_search($conn, $resolvedId);
            if ($exact) {
                return ['results' => [$exact], 'total' => 1];
            }
        }

        $stmt = $conn->prepare("
            SELECT u.id, u.unique_user_id, u.username, u.name, u.profile_url, u.country, u.gender, u.created_at,
                   COALESCE(uc.gold_coins, 0) AS gold_coins,
                   COALESCE(uc.diamond_coins, 0) AS diamond_coins
            FROM users u
            LEFT JOIN user_coins uc ON u.id = uc.user_id
            WHERE (
                u.username LIKE ?
                OR u.name LIKE ?
                OR CAST(u.unique_user_id AS CHAR) LIKE ?
                OR CAST(u.id AS CHAR) = ?
                OR (? > 0 AND u.id = ?)
            )
            AND (u.id != ? OR (? > 0 AND u.id = ?))
            ORDER BY u.id DESC
            LIMIT ? OFFSET ?
        ");
        if (!$stmt) {
            return ['results' => [], 'total' => 0];
        }
        $stmt->bind_param(
            'ssssiiiiiii',
            $like,
            $like,
            $like,
            $searchTerm,
            $resolvedId,
            $resolvedId,
            $currentUserId,
            $resolvedId,
            $resolvedId,
            $limit,
            $offset
        );
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        while ($row = $res->fetch_assoc()) {
            if (!empty($row['profile_url']) && function_exists('mobile_absolutize_url')) {
                @require_once __DIR__ . '/mobile_api_compat_helper.php';
                $row['profile_url'] = mobile_absolutize_url((string) $row['profile_url']);
            }
            $rows[] = $row;
        }
        $stmt->close();
        return ['results' => $rows, 'total' => count($rows)];
    }
}

if (!function_exists('app_search_rooms')) {
    /**
     * Search by room id, room_code, or name.
     * @return array{results:array,total:int}
     */
    function app_search_rooms(mysqli $conn, string $searchTerm, int $viewerUserId = 0, int $limit = 20, int $offset = 0): array
    {
        $searchTerm = trim($searchTerm);
        if ($searchTerm === '') {
            return ['results' => [], 'total' => 0];
        }
        $limit = max(1, min(50, $limit));
        $offset = max(0, $offset);

        // Complete user ID → that user's current/owned room (not room id/name).
        $viewerCountry = null;
        if (function_exists('room_resolve_search_viewer_country')) {
            require_once __DIR__ . '/room_country_helper.php';
            $viewerCountry = room_resolve_search_viewer_country($conn);
        } elseif ($viewerUserId > 0 && function_exists('room_lookup_user_country')) {
            require_once __DIR__ . '/room_country_helper.php';
            $viewerCountry = room_lookup_user_country($conn, $viewerUserId);
        }
        $byUser = app_search_user_rooms($conn, $searchTerm, $viewerCountry);
        if ($byUser['user'] !== null) {
            $rooms = $byUser['rooms'];
            if ($offset > 0) {
                $rooms = array_slice($rooms, $offset);
            }
            $rooms = array_slice($rooms, 0, $limit);
            return ['results' => $rooms, 'total' => count($byUser['rooms'])];
        }

        $like = '%' . $searchTerm . '%';
        $roomIdExact = ctype_digit($searchTerm) ? (int) $searchTerm : 0;

        if (!function_exists('room_list_active_where_sql')) {
            require_once __DIR__ . '/room_country_helper.php';
        }
        $activeWhere = room_list_active_where_sql('r');
        $roomIdExact = ctype_digit($searchTerm) ? (int) $searchTerm : 0;

        // Exact id/code always match; name search limited to active rooms.
        $sql = "
            SELECT r.id, r.room_code, r.name, r.room_name, r.topic, r.room_profile, r.creator_id,
                   COALESCE(r.max_mic_seats, 10) AS mic_count,
                   u.name AS creator_name, u.country
            FROM rooms r
            LEFT JOIN users u ON r.creator_id = u.id
            WHERE (
                CAST(r.id AS CHAR) = ?
                OR (? > 0 AND r.id = ?)
                OR r.room_code = ?
                OR r.room_code LIKE ?
                OR (
                  {$activeWhere}
                  AND (r.name LIKE ? OR r.room_name LIKE ?)
                )
              )
            ORDER BY
              CASE
                WHEN CAST(r.id AS CHAR) = ? OR (? > 0 AND r.id = ?) OR r.room_code = ? THEN 0
                ELSE 1
              END,
              r.id DESC
            LIMIT ? OFFSET ?
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return ['results' => [], 'total' => 0];
        }
        $codeExact = $searchTerm;
        $stmt->bind_param(
            'siisssssiisii',
            $searchTerm,
            $roomIdExact,
            $roomIdExact,
            $codeExact,
            $like,
            $like,
            $like,
            $searchTerm,
            $roomIdExact,
            $roomIdExact,
            $codeExact,
            $limit,
            $offset
        );
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        $viewerCountry = null;
        if ($viewerUserId > 0 && function_exists('room_lookup_user_country')) {
            require_once __DIR__ . '/room_country_helper.php';
            $viewerCountry = room_lookup_user_country($conn, $viewerUserId);
        } elseif (function_exists('room_resolve_search_viewer_country')) {
            require_once __DIR__ . '/room_country_helper.php';
            $viewerCountry = room_resolve_search_viewer_country($conn);
        }
        $enforce = function_exists('room_country_join_enforced') && room_country_join_enforced();
        while ($row = $res->fetch_assoc()) {
            if ($enforce && $viewerCountry) {
                $roomCountry = (string) ($row['country'] ?? '');
                if (!room_is_global_country($roomCountry) && !room_same_country($viewerCountry, $roomCountry)) {
                    continue;
                }
            }
            if (!empty($row['room_profile']) && strpos($row['room_profile'], 'http') !== 0) {
                $host = $_SERVER['HTTP_HOST'] ?? 'swanstarvoice.online';
                $row['room_profile'] = 'https://' . $host . '/' . ltrim($row['room_profile'], '/');
            }
            $row['mic_count'] = ((int) ($row['mic_count'] ?? 0) > 0) ? (int) $row['mic_count'] : 10;
            $row['total_seats'] = $row['mic_count'];
            if (function_exists('room_attach_country_fields')) {
                $row = room_attach_country_fields($row);
            }
            $rows[] = $row;
        }
        $stmt->close();
        return ['results' => $rows, 'total' => count($rows)];
    }
}

if (!function_exists('app_resolve_complete_user_id')) {
    /** Resolve public / complete user ID (unique_user_id or users.id) to internal users.id. */
    function app_resolve_complete_user_id(mysqli $conn, $ref): int
    {
        $raw = app_search_normalize_term($ref);
        if ($raw === '') {
            return 0;
        }
        if (function_exists('unique_id_is_valid') && !unique_id_is_valid($raw)) {
            return 0;
        }
        if (function_exists('unique_id_resolve_user_id')) {
            return (int) unique_id_resolve_user_id($conn, $raw);
        }
        return ctype_digit($raw) ? (int) $raw : 0;
    }
}

if (!function_exists('app_fetch_user_row_for_search')) {
    function app_fetch_user_row_for_search(mysqli $conn, int $internalUserId): ?array
    {
        if ($internalUserId <= 0) {
            return null;
        }
        $stmt = $conn->prepare('
            SELECT u.id, u.unique_user_id, u.username, u.name, u.profile_url, u.country, u.gender,
                   COALESCE(uc.gold_coins, 0) AS gold_coins,
                   COALESCE(uc.diamond_coins, 0) AS diamond_coins
            FROM users u
            LEFT JOIN user_coins uc ON uc.user_id = u.id
            WHERE u.id = ?
            LIMIT 1
        ');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $internalUserId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return null;
        }
        if (!empty($row['profile_url']) && function_exists('mobile_absolutize_url')) {
            @require_once __DIR__ . '/mobile_api_compat_helper.php';
            $row['profile_url'] = mobile_absolutize_url((string) $row['profile_url']);
        }
        if (function_exists('unique_id_with_display_fields')) {
            $row = unique_id_with_display_fields($row, $conn);
        }
        $row['user_id'] = (int) ($row['unique_user_id'] ?? 0) > 0
            ? (int) $row['unique_user_id']
            : (int) $row['id'];
        return $row;
    }
}

if (!function_exists('app_format_room_search_item')) {
    function app_format_room_search_item(mysqli $conn, array $room, string $roomSource = 'owned'): array
    {
        if (!function_exists('room_effects_attach_to_payload')) {
            @require_once __DIR__ . '/room_effects_helpers.php';
        }
        if (!function_exists('attachRoomChatMuteToPayload')) {
            @require_once __DIR__ . '/room_moderation_helpers.php';
        }
        if (!function_exists('room_attach_host_key')) {
            @require_once __DIR__ . '/room_country_helper.php';
        }

        $roomId = (int) ($room['id'] ?? $room['room_id'] ?? 0);
        $profile = (string) ($room['room_profile'] ?? '');
        if ($profile !== '' && strpos($profile, 'http') !== 0) {
            if (function_exists('mobile_absolutize_url')) {
                @require_once __DIR__ . '/mobile_api_compat_helper.php';
                $profile = mobile_absolutize_url($profile);
            } else {
                $host = $_SERVER['HTTP_HOST'] ?? 'swanstarvoice.online';
                $profile = 'https://' . $host . '/' . ltrim($profile, '/');
            }
        }

        $item = [
            'id' => $roomId,
            'room_id' => $roomId,
            'room_code' => (string) ($room['room_code'] ?? ''),
            'name' => (string) ($room['name'] ?? $room['room_name'] ?? ''),
            'room_name' => (string) ($room['room_name'] ?? $room['name'] ?? ''),
            'topic' => (string) ($room['topic'] ?? ''),
            'room_profile' => $profile,
            'creator_id' => (int) ($room['creator_id'] ?? $room['created_by'] ?? 0),
            'creator_name' => $room['creator_name'] ?? null,
            'creator_username' => $room['creator_username'] ?? null,
            'participant_count' => (int) ($room['participant_count'] ?? 0),
            'mic_count' => ((int) ($room['max_mic_seats'] ?? $room['mic_count'] ?? 0) > 0) ? (int) ($room['max_mic_seats'] ?? $room['mic_count']) : 10,
            'total_seats' => ((int) ($room['max_mic_seats'] ?? $room['mic_count'] ?? 0) > 0) ? (int) ($room['max_mic_seats'] ?? $room['mic_count']) : 10,
            'is_private' => (int) ($room['is_private'] ?? 0),
            'has_password' => !empty($room['password']),
            'status' => (string) ($room['status'] ?? 'open'),
            'country' => $room['country'] ?? null,
            'country_flag' => function_exists('room_country_to_flag')
                ? room_country_to_flag($room['country'] ?? '')
                : '',
            'created_at' => $room['created_at'] ?? null,
            'updated_at' => $room['updated_at'] ?? null,
            'room_source' => $roomSource,
        ];
        $item = room_effects_attach_to_payload($item, $conn, $roomId);
        if (function_exists('attachRoomChatMuteToPayload')) {
            $item = attachRoomChatMuteToPayload($item, $conn, $roomId);
        }
        require_once __DIR__ . '/room_headwear_helper.php';
        $item = room_headwear_attach_to_room($conn, $item);
        return room_attach_host_key($item);
    }
}

if (!function_exists('app_fetch_room_row_by_id')) {
    function app_fetch_room_row_by_id(mysqli $conn, int $roomId): ?array
    {
        if ($roomId <= 0) {
            return null;
        }
        $stmt = $conn->prepare('
            SELECT r.*, u.name AS creator_name, u.username AS creator_username, u.country,
                   COUNT(DISTINCT rp.user_id) AS participant_count
            FROM rooms r
            LEFT JOIN users u ON u.id = r.creator_id
            LEFT JOIN room_participants rp ON rp.room_id = r.id AND (
                rp.joined_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
                OR EXISTS (
                    SELECT 1 FROM room_seats rs 
                    WHERE rs.room_id = rp.room_id 
                      AND rs.user_id = rp.user_id 
                      AND COALESCE(rs.is_occupied, 0) <> 0
                )
            )
            WHERE r.id = ?
            GROUP BY r.id
            LIMIT 1
        ');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $roomId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('app_fetch_user_owned_room_row')) {
    function app_fetch_user_owned_room_row(mysqli $conn, int $internalUserId): ?array
    {
        if ($internalUserId <= 0) {
            return null;
        }
        if (!function_exists('room_list_active_where_sql')) {
            require_once __DIR__ . '/room_country_helper.php';
        }
        $activeWhere = room_list_active_where_sql('r');
        $stmt = $conn->prepare("
            SELECT r.*, u.name AS creator_name, u.username AS creator_username, u.country,
                   COUNT(DISTINCT rp.user_id) AS participant_count
            FROM rooms r
            LEFT JOIN users u ON u.id = r.creator_id
            LEFT JOIN room_participants rp ON rp.room_id = r.id AND (
                rp.joined_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
                OR EXISTS (
                    SELECT 1 FROM room_seats rs 
                    WHERE rs.room_id = rp.room_id 
                      AND rs.user_id = rp.user_id 
                      AND COALESCE(rs.is_occupied, 0) <> 0
                )
            )
            WHERE (r.creator_id = ? OR r.host_user_id = ?)
            GROUP BY r.id
            ORDER BY (CASE WHEN {$activeWhere} THEN 0 ELSE 1 END), r.created_at DESC
            LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('ii', $internalUserId, $internalUserId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('app_search_user_rooms')) {
    /**
     * Lookup by complete public user ID.
     *
     * @return array{user:?array,rooms:array,is_in_room:bool,search_user_id:string}
     */
    function app_search_user_rooms(mysqli $conn, $userRef, ?string $viewerCountry = null): array
    {
        $searchUserId = app_search_normalize_term($userRef);
        $internalUserId = app_resolve_complete_user_id($conn, $userRef);
        if ($internalUserId <= 0) {
            return [
                'user' => null,
                'rooms' => [],
                'is_in_room' => false,
                'search_user_id' => $searchUserId,
            ];
        }

        if (!function_exists('user_room_presence_get')) {
            require_once __DIR__ . '/user_room_presence_helper.php';
        }
        if (!function_exists('room_same_country')) {
            require_once __DIR__ . '/room_country_helper.php';
        }

        $user = app_fetch_user_row_for_search($conn, $internalUserId);
        if ($user === null) {
            return [
                'user' => null,
                'rooms' => [],
                'is_in_room' => false,
                'search_user_id' => $searchUserId,
            ];
        }

        // Same-country only: mismatch looks like "user not found" (no profile leak).
        // Always enforce when helper is present (fail closed); Oniza opts out via room_country_join_enforced().
        if ((!function_exists('room_country_join_enforced') || room_country_join_enforced())
            && $viewerCountry !== null && trim((string) $viewerCountry) !== '') {
            $targetCountry = (string) ($user['country'] ?? '');
            if (!room_same_country($viewerCountry, $targetCountry)) {
                return [
                    'user' => null,
                    'rooms' => [],
                    'is_in_room' => false,
                    'search_user_id' => $searchUserId,
                ];
            }
        }

        if (function_exists('room_attach_country_fields')) {
            $user = room_attach_country_fields($user);
        }

        $rooms = [];
        $seenRoomIds = [];
        $presence = [
            'is_in_room' => false,
            'current_room' => null,
        ];
        try {
            $presence = user_room_presence_get($conn, $internalUserId);
        } catch (Throwable $e) {
            if (function_exists('user_room_presence_detect_live')) {
                $live = user_room_presence_detect_live($conn, $internalUserId);
                $presence = [
                    'is_in_room' => !empty($live['is_in_room']),
                    'current_room' => !empty($live['room_id'])
                        ? ['room_id' => (int) $live['room_id']]
                        : null,
                ];
            }
        }
        $isInRoom = !empty($presence['is_in_room']);
        $currentRoomId = (int) ($presence['current_room']['room_id'] ?? 0);

        if ($isInRoom && $currentRoomId > 0) {
            $currentRow = app_fetch_room_row_by_id($conn, $currentRoomId);
            if ($currentRow) {
                $rooms[] = app_format_room_search_item($conn, $currentRow, 'current');
                $seenRoomIds[$currentRoomId] = true;
            }
        }

        $ownedRow = app_fetch_user_owned_room_row($conn, $internalUserId);
        $ownedRoomId = (int) ($ownedRow['id'] ?? 0);
        if ($ownedRow && $ownedRoomId > 0 && !isset($seenRoomIds[$ownedRoomId])) {
            $rooms[] = app_format_room_search_item($conn, $ownedRow, 'owned');
        }

        return [
            'user' => $user,
            'rooms' => $rooms,
            'is_in_room' => $isInRoom,
            'search_user_id' => $searchUserId,
        ];
    }
}
