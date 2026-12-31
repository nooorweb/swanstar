<?php
/**
 * Room mic/seat count tiers: 10, 15, 20, 30 (Flutter UI + host switch).
 */

if (!function_exists('room_mic_allowed_counts')) {
    function room_mic_allowed_counts(): array
    {
        return [10, 15, 20, 30];
    }
}

if (!function_exists('room_mic_max_count')) {
    function room_mic_max_count(): int
    {
        return 30;
    }
}

if (!function_exists('room_mic_default_count')) {
    function room_mic_default_count(): int
    {
        return 10;
    }
}

if (!function_exists('room_mic_normalize_count')) {
    /** Null/0/unset counts become the 10-seat default. Stored host choices stay as-is. */
    function room_mic_normalize_count($value): int
    {
        $max = (int) $value;
        if ($max <= 0) {
            return room_mic_default_count();
        }
        return min($max, room_mic_max_count());
    }
}

if (!function_exists('room_mic_ensure_schema')) {
    function room_mic_ensure_schema(mysqli $conn): void
{
    return;
}
}

if (!function_exists('room_mic_get_options')) {
    function room_mic_get_options(mysqli $conn): array
    {
        room_mic_ensure_schema($conn);
        $res = $conn->query('SELECT mic_count, price_coins, label FROM room_mic_seat_options WHERE is_active = 1 ORDER BY sort_order ASC, mic_count ASC');
        $rows = [];
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $price = (float) $r['price_coins'];
                $count = (int) $r['mic_count'];
                $rows[] = [
                    'mic_count' => $count,
                    'seat_count' => $count,
                    'label' => $r['label'] !== '' ? $r['label'] : ($count . ' Mics'),
                    'price_coins' => $price,
                    'is_free' => $price <= 0,
                ];
            }
        }
        if ($rows === []) {
            foreach (room_mic_allowed_counts() as $c) {
                $rows[] = [
                    'mic_count' => $c,
                    'seat_count' => $c,
                    'label' => $c . ' Mics',
                    'price_coins' => 0,
                    'is_free' => true,
                ];
            }
        }
        return $rows;
    }
}

if (!function_exists('room_mic_get_room_max_seats')) {
    function room_mic_get_room_max_seats(mysqli $conn, int $room_id): int
    {
        room_mic_ensure_schema($conn);
        if ($room_id <= 0) {
            return room_mic_default_count();
        }
        $stmt = $conn->prepare('SELECT max_mic_seats FROM rooms WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return room_mic_default_count();
        }
        $stmt->bind_param('i', $room_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return room_mic_normalize_count($row['max_mic_seats'] ?? 0);
    }
}

if (!function_exists('room_mic_is_room_host')) {
    function room_mic_is_room_host(mysqli $conn, int $room_id, int $user_id): bool
    {
        if ($room_id <= 0 || $user_id <= 0) {
            return false;
        }
        $stmt = $conn->prepare('SELECT creator_id FROM rooms WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $room_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row && (int) $row['creator_id'] === $user_id;
    }
}

if (!function_exists('room_mic_find_option_price')) {
    function room_mic_find_option_price(mysqli $conn, int $micCount): ?array
    {
        $opts = room_mic_get_options($conn);
        foreach ($opts as $o) {
            if ((int) $o['mic_count'] === $micCount) {
                return $o;
            }
        }
        return null;
    }
}

if (!function_exists('room_mic_resize_seats')) {
    function room_mic_resize_seats(mysqli $conn, int $room_id, int $newCount): array
    {
        $newCount = max(1, min(room_mic_max_count(), $newCount));
        $vacated = [];

        $vacStmt = $conn->prepare('
            SELECT seat_number, user_id FROM room_seats
            WHERE room_id = ? AND seat_number > ? AND is_occupied = 1
        ');
        if ($vacStmt) {
            $vacStmt->bind_param('ii', $room_id, $newCount);
            $vacStmt->execute();
            $res = $vacStmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $vacated[] = [
                    'seat_number' => (int) $r['seat_number'],
                    'user_id' => (int) $r['user_id'],
                ];
            }
            $vacStmt->close();
        }

        $conn->query("
            UPDATE room_seats
            SET user_id = NULL, is_occupied = 0, is_reserved = 0, receiving_value = 0, occupied_at = NULL, updated_at = NOW()
            WHERE room_id = {$room_id} AND seat_number > {$newCount}
        ");

        $del = $conn->prepare('DELETE FROM room_seats WHERE room_id = ? AND seat_number > ?');
        if ($del) {
            $del->bind_param('ii', $room_id, $newCount);
            $del->execute();
            $del->close();
        }

        $ins = $conn->prepare('
            INSERT IGNORE INTO room_seats (room_id, seat_number, is_occupied, is_reserved)
            VALUES (?, ?, 0, 0)
        ');
        if ($ins) {
            for ($i = 1; $i <= $newCount; $i++) {
                $ins->bind_param('ii', $room_id, $i);
                $ins->execute();
            }
            $ins->close();
        }

        $up = $conn->prepare('UPDATE rooms SET max_mic_seats = ? WHERE id = ?');
        if ($up) {
            $up->bind_param('ii', $newCount, $room_id);
            $up->execute();
            $up->close();
        }

        if (!function_exists('api_cache_room_seat_bust')) {
            @require_once __DIR__ . '/api_cache_helper.php';
        }
        if (function_exists('api_cache_room_seat_bust')) {
            api_cache_room_seat_bust($room_id);
        }

        return [
            'mic_count' => $newCount,
            'vacated_seats' => $vacated,
        ];
    }
}

if (!function_exists('room_mic_migrate_legacy_default_rooms')) {
    /**
     * One-shot: old default was 20 and switch_mic_count was never logged,
     * so remaining 20-seat rooms are treated as unswitched defaults.
     * Host choices of 15/30 stay. After this, a stored 20 is a host switch.
     */
    function room_mic_migrate_legacy_default_rooms(mysqli $conn): array
    {
        $migrated = [];
        $hasHostSet = false;
        $col = $conn->query("SHOW COLUMNS FROM rooms LIKE 'mic_count_host_set'");
        if ($col && $col->num_rows > 0) {
            $hasHostSet = true;
        }
        $sql = $hasHostSet
            ? 'SELECT id, max_mic_seats, mic_count_host_set FROM rooms'
            : 'SELECT id, max_mic_seats FROM rooms';
        $res = $conn->query($sql);
        if (!$res) {
            return $migrated;
        }
        $default = room_mic_default_count();
        while ($row = $res->fetch_assoc()) {
            $roomId = (int) ($row['id'] ?? 0);
            $stored = (int) ($row['max_mic_seats'] ?? 0);
            $hostSet = $hasHostSet && (int) ($row['mic_count_host_set'] ?? 0) === 1;
            if ($roomId <= 0) {
                continue;
            }
            $needsDefault = (!$hostSet && ($stored <= 0 || $stored === 20));
            if (!$needsDefault) {
                $keep = $stored > 0 ? $stored : $default;
                $extra = $conn->query('SELECT 1 FROM room_seats WHERE room_id = ' . $roomId . ' AND seat_number > ' . (int) $keep . ' LIMIT 1');
                if (!$extra || $extra->num_rows === 0) {
                    continue;
                }
            }
            $target = $needsDefault ? $default : room_mic_normalize_count($stored);
            $previous = $stored > 0 ? $stored : 20;
            $resize = room_mic_resize_seats($conn, $roomId, $target);
            room_mic_broadcast_switch($conn, $roomId, $target, $previous, $resize['vacated_seats']);
            $migrated[] = [
                'room_id' => $roomId,
                'from' => $previous,
                'to' => $target,
                'vacated_seats' => $resize['vacated_seats'],
            ];
        }
        return $migrated;
    }
}

if (!function_exists('room_mic_ensure_seat_rows')) {
    /** Ensure room_seats has rows 1..max_mic_seats (never return partial lists). */
    function room_mic_ensure_seat_rows(mysqli $conn, int $room_id): int
    {
        room_mic_ensure_schema($conn);
        if (!function_exists('room_seats_ensure_columns')) {
            require_once __DIR__ . '/room_seats_schema.php';
        }
        room_seats_ensure_columns($conn);
        $max = room_mic_get_room_max_seats($conn, $room_id);
        if ($room_id <= 0 || $max <= 0) {
            return max(1, $max);
        }
        $ins = $conn->prepare('
            INSERT IGNORE INTO room_seats (room_id, seat_number, is_occupied, is_reserved, receiving_value, created_at, updated_at)
            VALUES (?, ?, 0, 0, 0, NOW(), NOW())
        ');
        if ($ins) {
            for ($i = 1; $i <= $max; $i++) {
                $ins->bind_param('ii', $room_id, $i);
                $ins->execute();
            }
            $ins->close();
        }
        return $max;
    }
}

if (!function_exists('room_mic_empty_seat_row')) {
    function room_mic_empty_seat_row(int $roomId, int $seatNumber): array
    {
        return [
            'id' => null,
            'room_id' => $roomId,
            'seat_number' => $seatNumber,
            'user_id' => null,
            'unique_user_id' => null,
            'is_occupied' => false,
            'is_reserved' => false,
            'is_seat_muted' => 0,
            'seat_muted' => false,
            'reserved_until' => null,
            'receiving_value' => 0.0,
            'occupied_at' => null,
            'created_at' => null,
            'updated_at' => null,
            'username' => null,
            'user_name' => null,
            'profile_url' => null,
        ];
    }
}

if (!function_exists('room_mic_build_seats_snapshot')) {
    function room_mic_build_seats_snapshot(mysqli $conn, int $roomId): array
    {
        room_mic_ensure_schema($conn);
        if (!function_exists('room_seats_ensure_columns')) {
            require_once __DIR__ . '/room_seats_schema.php';
        }
        room_seats_ensure_columns($conn);
        if (!function_exists('user_verification_ensure_schema')) {
            require_once __DIR__ . '/user_verification_helper.php';
        }
        user_verification_ensure_schema($conn);
        $max = room_mic_ensure_seat_rows($conn, $roomId);
        $bySeat = [];
        $stmt = $conn->prepare('
            SELECT
                rs.id,
                rs.room_id,
                rs.seat_number,
                rs.is_occupied,
                rs.is_reserved,
                rs.is_seat_muted,
                rs.locked_by_user_id,
                rs.reserved_until,
                rs.user_id,
                rs.occupied_at,
                COALESCE(rs.receiving_value, 0) AS receiving_value,
                rs.created_at,
                rs.updated_at,
                COALESCE(u.id, u2.id) AS internal_user_id,
                COALESCE(u.unique_user_id, u2.unique_user_id) AS unique_user_id,
                COALESCE(u.username, u2.username) AS username,
                COALESCE(u.name, u2.name) AS user_name,
                COALESCE(u.profile_url, u2.profile_url) AS profile_url,
                COALESCE(u.is_verified, u2.is_verified, 0) AS is_verified
            FROM room_seats rs
            LEFT JOIN users u ON u.id = rs.user_id
            LEFT JOIN users u2 ON u.id IS NULL AND u2.unique_user_id = CAST(rs.user_id AS CHAR)
            WHERE rs.room_id = ?
            ORDER BY rs.seat_number ASC
        ');
        if (!$stmt) {
            if (!function_exists('room_seat_mute_ensure_schema')) {
                require_once __DIR__ . '/room_seat_mute_helper.php';
            }
            room_seat_mute_ensure_schema($conn);
            $stmt = $conn->prepare('
                SELECT
                    rs.id,
                    rs.room_id,
                    rs.seat_number,
                    rs.is_occupied,
                    rs.is_reserved,
                    rs.is_seat_muted,
                    rs.locked_by_user_id,
                    rs.reserved_until,
                    rs.user_id,
                    rs.occupied_at,
                    COALESCE(rs.receiving_value, 0) AS receiving_value,
                    rs.created_at,
                    rs.updated_at,
                    COALESCE(u.id, u2.id) AS internal_user_id,
                    COALESCE(u.unique_user_id, u2.unique_user_id) AS unique_user_id,
                    COALESCE(u.username, u2.username) AS username,
                    COALESCE(u.name, u2.name) AS user_name,
                    COALESCE(u.profile_url, u2.profile_url) AS profile_url,
                    COALESCE(u.is_verified, u2.is_verified, 0) AS is_verified
                FROM room_seats rs
                LEFT JOIN users u ON u.id = rs.user_id
                LEFT JOIN users u2 ON u.id IS NULL AND u2.unique_user_id = CAST(rs.user_id AS CHAR)
                WHERE rs.room_id = ?
                ORDER BY rs.seat_number ASC
            ');
        }
        if ($stmt) {
            $stmt->bind_param('i', $roomId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $seatNum = (int) ($row['seat_number'] ?? 0);
                if ($seatNum >= 1 && $seatNum <= $max) {
                    $bySeat[$seatNum] = $row;
                }
            }
            $stmt->close();
        }

        if (!function_exists('room_seat_contract_ids')) {
            require_once __DIR__ . '/room_seat_switch_helper.php';
        }
        if (!function_exists('roomSeatRoleContext')) {
            require_once __DIR__ . '/room_moderation_helpers.php';
        }
        if (!function_exists('user_verification_normalize')) {
            @require_once __DIR__ . '/user_verification_helper.php';
        }
        $roleCtx = roomSeatRoleContext($conn, $roomId);

        $seats = [];
        $occupied = 0;
        $available = 0;
        for ($i = 1; $i <= $max; $i++) {
            if (isset($bySeat[$i])) {
                $row = $bySeat[$i];
                $isOccupied = (int) ($row['is_occupied'] ?? 0) === 1 && !empty($row['user_id']);
                $internalId = (int) ($row['internal_user_id'] ?? $row['user_id'] ?? 0);
                $ids = $isOccupied
                    ? room_seat_contract_ids($internalId, $row['unique_user_id'] ?? 0, (int) $row['user_id'])
                    : ['user_id' => null, 'unique_user_id' => null];
                $username = $isOccupied ? ($row['username'] ?? null) : null;
                $userName = $isOccupied ? ($row['user_name'] ?? $username) : null;
                $profileUrl = $isOccupied ? ($row['profile_url'] ?? null) : null;
                if (!empty($profileUrl)) {
                    if (!function_exists('mobile_absolutize_url')) {
                        @require_once __DIR__ . '/mobile_api_compat_helper.php';
                    }
                    if (function_exists('mobile_absolutize_url')) {
                        $profileUrl = mobile_absolutize_url($profileUrl);
                    }
                }
                $isVerified = 0;
                if ($isOccupied && function_exists('user_verification_normalize')) {
                    $isVerified = user_verification_normalize($row['is_verified'] ?? 0);
                } elseif ($isOccupied) {
                    $isVerified = (int) ($row['is_verified'] ?? 0) ? 1 : 0;
                }
                $seat = [
                    'id' => $row['id'] ?? null,
                    'room_id' => $roomId,
                    'seat_number' => $i,
                    'user_id' => $ids['user_id'],
                    'unique_user_id' => $ids['unique_user_id'],
                    'is_occupied' => $isOccupied,
                    'is_reserved' => (int) ($row['is_reserved'] ?? 0) === 1,
                    'reserved_until' => $row['reserved_until'] ?? null,
                    'locked_by_user_id' => isset($row['locked_by_user_id']) ? (int) $row['locked_by_user_id'] : null,
                    'receiving_value' => (float) ($row['receiving_value'] ?? 0),
                    'occupied_at' => $row['occupied_at'] ?? null,
                    'created_at' => $row['created_at'] ?? null,
                    'updated_at' => $row['updated_at'] ?? null,
                    'username' => $username,
                    'name' => $userName,
                    'user_name' => $userName,
                    'profile_url' => $profileUrl,
                    'is_verified' => $isVerified,
                ];
                if (!function_exists('room_seat_attach_mute_fields')) {
                    require_once __DIR__ . '/room_seat_mute_helper.php';
                }
                room_seat_attach_mute_fields($seat);
                if ($isOccupied) {
                    roomSeatAttachRoleFields($conn, $roomId, $seat, $internalId, true, $roleCtx);
                    $seat['user_info'] = [
                        'user_id' => $ids['user_id'],
                        'unique_user_id' => $ids['unique_user_id'],
                        'username' => $username,
                        'name' => $userName,
                        'profile_url' => $profileUrl,
                        'is_verified' => $isVerified,
                        'is_admin' => $seat['is_admin'] ?? 0,
                        'is_owner' => $seat['is_owner'] ?? 0,
                        'role' => $seat['role'] ?? 'member',
                    ];
                    $occupied++;
                } else {
                    roomSeatAttachRoleFields($conn, $roomId, $seat, 0, false, $roleCtx);
                    $available++;
                }
                if (function_exists('room_seat_attach_lock_fields')) {
                    require_once __DIR__ . '/room_seat_lock_helper.php';
                    room_seat_attach_lock_fields($seat, $conn);
                }
            } else {
                $seat = room_mic_empty_seat_row($roomId, $i);
                roomSeatAttachRoleFields($conn, $roomId, $seat, 0, false, $roleCtx);
                if (function_exists('room_seat_attach_lock_fields')) {
                    require_once __DIR__ . '/room_seat_lock_helper.php';
                    room_seat_attach_lock_fields($seat, $conn);
                }
                $available++;
            }
            $seats[] = $seat;
        }

        return [
            'room_id' => $roomId,
            'mic_count' => $max,
            'total_seats' => $max,
            'occupied_seats' => $occupied,
            'available_seats' => $available,
            'admin_user_ids' => $roleCtx['admin_user_ids'] ?? [],
            'seats_complete' => count($seats) === $max,
            'seats' => $seats,
        ];
    }
}

if (!function_exists('room_mic_broadcast_switch')) {
    /**
     * Instant room sync: mic_count_changed + seats:update (+ seat:vacated per removed seat).
     */
    function room_mic_broadcast_switch(
        mysqli $conn,
        int $roomId,
        int $micCount,
        int $previousMicCount,
        array $vacatedSeats
    ): void {
        if ($roomId <= 0 || !is_file(__DIR__ . '/websocket_push_helper.php')) {
            return;
        }
        require_once __DIR__ . '/websocket_push_helper.php';

        $clearSeats = $micCount < $previousMicCount || count($vacatedSeats) > 0;
        $micPayload = [
            'room_id' => $roomId,
            'mic_count' => $micCount,
            'seat_count' => $micCount,
            'previous_mic_count' => $previousMicCount,
            'clear_seats' => $clearSeats,
        ];

        if (function_exists('ws_push_seats')) {
            ws_push_seats('mic_count_changed', $micPayload, $roomId);
        }
        if (function_exists('ws_push_rooms')) {
            ws_push_rooms('mic_count_changed', $micPayload);
        }

        if (function_exists('ws_push_seats')) {
            foreach ($vacatedSeats as $vac) {
                ws_push_seats('seat:vacated', [
                    'room_id' => $roomId,
                    'seat_number' => (int) ($vac['seat_number'] ?? 0),
                    'user_id' => (int) ($vac['user_id'] ?? 0),
                    'reason' => 'mic_count_reduced',
                ], $roomId);
            }
            $seatsPayload = room_mic_build_seats_snapshot($conn, $roomId);
            ws_push_seats('seats:update', $seatsPayload, $roomId);
            ws_push_rooms('seats:update', $seatsPayload);
        }
    }
}

if (!function_exists('room_mic_json')) {
    function room_mic_json(int $code, array $payload): void
    {
        http_response_code($code);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('room_mic_request_data')) {
    function room_mic_request_data(): array
    {
        $raw = file_get_contents('php://input');
        $json = [];
        if ($raw !== false && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $json = $decoded;
            }
        }
        return array_merge($_GET, $_POST, $json);
    }
}
