<?php
/**
 * Live "in-room" profile presence — track + REST + rooms-WS broadcast.
 */

if (!function_exists('user_room_presence_ensure_schema')) {
    function user_room_presence_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $conn->query("
            CREATE TABLE IF NOT EXISTS user_room_presence (
                user_id INT NOT NULL,
                current_room_id INT NULL DEFAULT NULL,
                is_in_room TINYINT(1) NOT NULL DEFAULT 0,
                is_seated TINYINT(1) NOT NULL DEFAULT 0,
                seat_number INT NULL DEFAULT NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (user_id),
                KEY idx_urp_room (current_room_id),
                KEY idx_urp_updated (updated_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

if (!function_exists('user_room_presence_ttl_seconds')) {
    function user_room_presence_ttl_seconds(): int
    {
        return 60;
    }
}

if (!function_exists('user_room_presence_resolve_user_id')) {
    function user_room_presence_resolve_user_id(mysqli $conn, $ref): int
    {
        if (function_exists('gift_resolve_user_id')) {
            require_once __DIR__ . '/diamond_return_helper.php';
            $id = gift_resolve_user_id($conn, $ref);
            if ($id > 0) {
                return $id;
            }
        }
        if (function_exists('unique_id_resolve_user_id')) {
            $id = unique_id_resolve_user_id($conn, $ref);
            if ($id > 0) {
                return $id;
            }
        }
        return ctype_digit((string) $ref) ? (int) $ref : 0;
    }
}

if (!function_exists('user_room_presence_id_candidates')) {
    /** @return array<int,int> */
    function user_room_presence_id_candidates(mysqli $conn, int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }
        if (is_file(__DIR__ . '/room_seat_switch_helper.php')) {
            require_once __DIR__ . '/room_seat_switch_helper.php';
            if (function_exists('room_seat_user_id_candidates')) {
                $ids = room_seat_user_id_candidates($conn, $userId);
                if (is_array($ids) && $ids !== []) {
                    return array_values(array_unique(array_map('intval', $ids)));
                }
            }
        }
        return [$userId];
    }
}

if (!function_exists('user_room_presence_absolutize')) {
    function user_room_presence_absolutize(?string $path): string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        if (is_file(__DIR__ . '/shaheen_public_url.php')) {
            require_once __DIR__ . '/shaheen_public_url.php';
            if (function_exists('shaheen_public_url')) {
                $abs = shaheen_public_url($path);
                if ($abs) {
                    return (string) $abs;
                }
            }
        }
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'swanstarvoice.online');
        return 'https://' . $host . '/' . ltrim(str_replace('\\', '/', $path), '/');
    }
}

if (!function_exists('user_room_presence_fetch_room')) {
    function user_room_presence_fetch_room(mysqli $conn, int $roomId): ?array
    {
        if ($roomId <= 0) {
            return null;
        }
        $stmt = $conn->prepare("
            SELECT r.id, r.name, r.room_profile, r.creator_id, r.topic, u.country
            FROM rooms r
            LEFT JOIN users u ON u.id = r.creator_id
            WHERE r.id = ? LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $roomId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return null;
        }
        $flag = '';
        $country = trim((string) ($row['country'] ?? ''));
        // Optional emoji if helper exists elsewhere
        if ($country !== '' && function_exists('room_country_to_flag')) {
            $flag = (string) room_country_to_flag($country);
        }
        $payload = [
            'room_id' => (int) $row['id'],
            'room_name' => (string) ($row['name'] ?? ''),
            'room_profile' => user_room_presence_absolutize($row['room_profile'] ?? ''),
            'creator_id' => (int) ($row['creator_id'] ?? 0),
            'topic' => (string) ($row['topic'] ?? ''),
            'country_flag' => $flag,
            'country' => $country,
        ];
        if (is_file(__DIR__ . '/room_headwear_helper.php')) {
            require_once __DIR__ . '/room_headwear_helper.php';
            $payload = room_headwear_attach_to_room($conn, $payload);
        } else {
            $payload['room_headwear'] = null;
        }
        return $payload;
    }
}

if (!function_exists('user_room_presence_build_payload')) {
    /**
     * @return array{user_id:int,is_in_room:bool,is_seated:bool,current_room:?array,seat_number:?int,updated_at:?string}
     */
    function user_room_presence_build_payload(
        mysqli $conn,
        int $userId,
        bool $isInRoom,
        bool $isSeated,
        ?int $roomId,
        ?int $seatNumber = null
    ): array {
        $room = ($isInRoom && $roomId && $roomId > 0)
            ? user_room_presence_fetch_room($conn, $roomId)
            : null;
        if ($isInRoom && $room === null) {
            $isInRoom = false;
            $isSeated = false;
            $seatNumber = null;
        }
        return [
            'user_id' => $userId,
            'is_in_room' => (bool) $isInRoom,
            'is_seated' => (bool) ($isInRoom && $isSeated),
            'current_room' => $isInRoom ? $room : null,
            'seat_number' => ($isInRoom && $seatNumber) ? (int) $seatNumber : null,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
    }
}

if (!function_exists('user_room_presence_set')) {
    /**
     * Upsert presence and broadcast when state changes.
     *
     * @return array presence payload
     */
    function user_room_presence_set(
        mysqli $conn,
        int $userId,
        ?int $roomId,
        bool $isInRoom,
        bool $isSeated = false,
        ?int $seatNumber = null,
        bool $broadcast = true
    ): array {
        user_room_presence_ensure_schema($conn);
        $userId = user_room_presence_resolve_user_id($conn, $userId);
        if ($userId <= 0) {
            return user_room_presence_build_payload($conn, 0, false, false, null, null);
        }

        if (!$isInRoom) {
            $roomId = null;
            $isSeated = false;
            $seatNumber = null;
        } else {
            $roomId = (int) $roomId;
            if ($roomId <= 0) {
                $isInRoom = false;
                $isSeated = false;
                $seatNumber = null;
                $roomId = null;
            }
        }

        $prev = null;
        $prevStmt = $conn->prepare(
            'SELECT current_room_id, is_in_room, is_seated, seat_number FROM user_room_presence WHERE user_id = ? LIMIT 1'
        );
        if ($prevStmt) {
            $prevStmt->bind_param('i', $userId);
            $prevStmt->execute();
            $prev = $prevStmt->get_result()->fetch_assoc() ?: null;
            $prevStmt->close();
        }

        $in = $isInRoom ? 1 : 0;
        $seated = $isSeated ? 1 : 0;
        $rid = $roomId ?? 0;
        $seat = $seatNumber ?? 0;
        $stmt = $conn->prepare("
            INSERT INTO user_room_presence (user_id, current_room_id, is_in_room, is_seated, seat_number, updated_at)
            VALUES (?, NULLIF(?, 0), ?, ?, NULLIF(?, 0), NOW())
            ON DUPLICATE KEY UPDATE
                current_room_id = VALUES(current_room_id),
                is_in_room = VALUES(is_in_room),
                is_seated = VALUES(is_seated),
                seat_number = VALUES(seat_number),
                updated_at = NOW()
        ");
        if ($stmt) {
            $stmt->bind_param('iiiii', $userId, $rid, $in, $seated, $seat);
            $stmt->execute();
            $stmt->close();
        }

        $payload = user_room_presence_build_payload($conn, $userId, $isInRoom, $isSeated, $roomId, $seatNumber);

        $changed = true;
        if ($prev) {
            $changed = ((int) ($prev['is_in_room'] ?? 0) !== $in)
                || ((int) ($prev['is_seated'] ?? 0) !== $seated)
                || ((int) ($prev['current_room_id'] ?? 0) !== (int) ($roomId ?? 0))
                || ((int) ($prev['seat_number'] ?? 0) !== (int) ($seatNumber ?? 0));
        }
        if ($broadcast && $changed) {
            user_room_presence_broadcast($payload);
        }
        return $payload;
    }
}

if (!function_exists('user_room_presence_clear')) {
    function user_room_presence_clear(mysqli $conn, int $userId, bool $broadcast = true): array
    {
        return user_room_presence_set($conn, $userId, null, false, false, null, $broadcast);
    }
}

if (!function_exists('user_room_presence_touch')) {
    /** Heartbeat — refresh updated_at without changing room. */
    function user_room_presence_touch(mysqli $conn, int $userId): void
    {
        user_room_presence_ensure_schema($conn);
        $userId = user_room_presence_resolve_user_id($conn, $userId);
        if ($userId <= 0) {
            return;
        }
        @$conn->query(
            'UPDATE user_room_presence SET updated_at = NOW() WHERE user_id = ' . (int) $userId . ' AND is_in_room = 1'
        );
    }
}

if (!function_exists('user_room_presence_detect_live')) {
    /**
     * Detect live room from room_participants + seats (ID-candidate aware).
     * @return array{is_in_room:bool,is_seated:bool,room_id:?int,seat_number:?int}
     */
    function user_room_presence_detect_live(mysqli $conn, int $userId): array
    {
        $ids = user_room_presence_id_candidates($conn, $userId);
        if ($ids === []) {
            return ['is_in_room' => false, 'is_seated' => false, 'room_id' => null, 'seat_number' => null];
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $sql = "
            SELECT rp.room_id
            FROM room_participants rp
            INNER JOIN rooms r ON r.id = rp.room_id
            WHERE rp.user_id IN ({$ph})
            ORDER BY rp.joined_at DESC
            LIMIT 1
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return ['is_in_room' => false, 'is_seated' => false, 'room_id' => null, 'seat_number' => null];
        }
        $types = str_repeat('i', count($ids));
        $stmt->bind_param($types, ...$ids);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            $seatOnly = $conn->prepare("
                SELECT room_id, seat_number
                FROM room_seats
                WHERE COALESCE(is_occupied, 0) <> 0 AND user_id IN ({$ph})
                ORDER BY seat_number ASC
                LIMIT 1
            ");
            if ($seatOnly) {
                $seatOnly->bind_param($types, ...$ids);
                $seatOnly->execute();
                $seatOnlyRow = $seatOnly->get_result()->fetch_assoc();
                $seatOnly->close();
                if ($seatOnlyRow) {
                    return [
                        'is_in_room' => true,
                        'is_seated' => true,
                        'room_id' => (int) $seatOnlyRow['room_id'],
                        'seat_number' => (int) $seatOnlyRow['seat_number'],
                    ];
                }
            }
            return ['is_in_room' => false, 'is_seated' => false, 'room_id' => null, 'seat_number' => null];
        }
        $roomId = (int) $row['room_id'];
        $seatNumber = null;
        $seatSql = "
            SELECT seat_number FROM room_seats
            WHERE room_id = ? AND COALESCE(is_occupied, 0) <> 0 AND user_id IN ({$ph})
            LIMIT 1
        ";
        $seatStmt = $conn->prepare($seatSql);
        if ($seatStmt) {
            $types2 = 'i' . str_repeat('i', count($ids));
            $params = array_merge([$roomId], $ids);
            $seatStmt->bind_param($types2, ...$params);
            $seatStmt->execute();
            $seatRow = $seatStmt->get_result()->fetch_assoc();
            $seatStmt->close();
            if ($seatRow) {
                $seatNumber = (int) $seatRow['seat_number'];
            }
        }
        return [
            'is_in_room' => true,
            'is_seated' => $seatNumber !== null,
            'room_id' => $roomId,
            'seat_number' => $seatNumber,
        ];
    }
}

if (!function_exists('user_room_presence_get')) {
    /**
     * REST-facing presence for a user (never owned room unless they are inside).
     */
    function user_room_presence_get(mysqli $conn, int $userId): array
    {
        user_room_presence_ensure_schema($conn);
        $userId = user_room_presence_resolve_user_id($conn, $userId);
        if ($userId <= 0) {
            return user_room_presence_build_payload($conn, 0, false, false, null, null);
        }

        $ttl = user_room_presence_ttl_seconds();
        $stmt = $conn->prepare("
            SELECT current_room_id, is_in_room, is_seated, seat_number, updated_at,
                   TIMESTAMPDIFF(SECOND, updated_at, NOW()) AS age_seconds
            FROM user_room_presence WHERE user_id = ? LIMIT 1
        ");
        $row = null;
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc() ?: null;
            $stmt->close();
        }

        $fresh = $row && (int) ($row['is_in_room'] ?? 0) === 1
            && (int) ($row['age_seconds'] ?? 9999) <= ($ttl * 2);

        if ($fresh) {
            return user_room_presence_build_payload(
                $conn,
                $userId,
                true,
                (int) ($row['is_seated'] ?? 0) === 1,
                (int) ($row['current_room_id'] ?? 0),
                isset($row['seat_number']) ? (int) $row['seat_number'] : null
            );
        }

        // Fallback / heal from live participants
        $live = user_room_presence_detect_live($conn, $userId);
        if ($live['is_in_room']) {
            return user_room_presence_set(
                $conn,
                $userId,
                $live['room_id'],
                true,
                $live['is_seated'],
                $live['seat_number'],
                false
            );
        }

        // Stale presence row — clear without broadcast flood if already empty
        if ($row && (int) ($row['is_in_room'] ?? 0) === 1) {
            return user_room_presence_clear($conn, $userId, true);
        }
        return user_room_presence_build_payload($conn, $userId, false, false, null, null);
    }
}

if (!function_exists('user_room_presence_broadcast')) {
    function user_room_presence_broadcast(array $payload): void
    {
        if (!is_file(__DIR__ . '/websocket_push_helper.php')) {
            return;
        }
        require_once __DIR__ . '/websocket_push_helper.php';
        if (!function_exists('ws_push_rooms')) {
            return;
        }
        $data = [
            'user_id' => (int) ($payload['user_id'] ?? 0),
            'is_in_room' => !empty($payload['is_in_room']),
            'is_seated' => !empty($payload['is_seated']),
            'current_room' => $payload['current_room'] ?? null,
            'seat_number' => $payload['seat_number'] ?? null,
            'updated_at' => $payload['updated_at'] ?? date('Y-m-d H:i:s'),
            'action' => 'user_presence',
        ];
        // Flutter listens: user_presence, user_current_room, profile_user_room (same handler)
        try {
            ws_push_rooms('user_presence', $data);
        } catch (Throwable $e) {
            // fail-open
        }
    }
}
