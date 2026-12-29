<?php
/**
 * Seat-level admin mute helpers (persist + payload fields).
 * Independent of user mic mute (mic:on / mic:off) and seat lock (is_reserved).
 */

if (!function_exists('room_seat_mute_ensure_schema')) {
    function room_seat_mute_ensure_schema(mysqli $conn): void
    {
        if (!function_exists('room_seats_ensure_columns')) {
            require_once __DIR__ . '/room_seats_schema.php';
        }
        room_seats_ensure_columns($conn);
    }
}

if (!function_exists('room_seat_row_is_seat_muted')) {
    function room_seat_row_is_seat_muted(array $row): bool
    {
        if (array_key_exists('is_seat_muted', $row)) {
            $v = $row['is_seat_muted'];
            if (is_bool($v)) {
                return $v;
            }
            if (is_string($v)) {
                return in_array(strtolower(trim($v)), ['1', 'true', 'yes', 'on'], true);
            }
            return ((int) $v) === 1;
        }
        if (array_key_exists('seat_muted', $row)) {
            return !empty($row['seat_muted']);
        }
        return false;
    }
}

if (!function_exists('room_seat_attach_mute_fields')) {
    function room_seat_attach_mute_fields(array &$seat): void
    {
        $muted = room_seat_row_is_seat_muted($seat) ? 1 : 0;
        $seat['is_seat_muted'] = $muted;
        $seat['seat_muted'] = $muted === 1;
    }
}

if (!function_exists('room_seat_mute_parse_flag')) {
    /**
     * Normalize mute flag from action name + payload fields.
     */
    function room_seat_mute_parse_flag(string $action, array $data): int
    {
        $action = strtolower(trim($action));
        if (in_array($action, ['seat_mute:on', 'seat_mute_on', 'seat:mute'], true)) {
            return 1;
        }
        if (in_array($action, ['seat_mute:off', 'seat_mute_off', 'seat:unmute'], true)) {
            return 0;
        }

        foreach (['is_seat_muted', 'seat_muted'] as $key) {
            if (!array_key_exists($key, $data)) {
                continue;
            }
            $raw = $data[$key];
            if (is_bool($raw)) {
                return $raw ? 1 : 0;
            }
            if (is_string($raw)) {
                $normalized = strtolower(trim($raw));
                return in_array($normalized, ['1', 'true', 'yes', 'on', 'muted'], true) ? 1 : 0;
            }
            return ((int) $raw) === 1 ? 1 : 0;
        }

        return 1;
    }
}

if (!function_exists('room_seat_set_muted')) {
    /**
     * Persist seat mute for a room/seat. Does not clear on vacate/switch.
     *
     * @return array{ok:bool,message?:string,data?:array}
     */
    function room_seat_set_muted(
        mysqli $conn,
        int $room_id,
        int $seat_number,
        int $actor_internal_id,
        int $is_seat_muted
    ): array {
        room_seat_mute_ensure_schema($conn);
        $is_seat_muted = $is_seat_muted === 1 ? 1 : 0;

        if (!function_exists('isRoomCreatorOrAdmin')) {
            require_once __DIR__ . '/room_moderation_helpers.php';
        }
        if ($actor_internal_id <= 0 || !isRoomCreatorOrAdmin($conn, $room_id, $actor_internal_id)) {
            return ['ok' => false, 'message' => 'Only room owner or room admin can mute a seat'];
        }

        if ($seat_number < 1) {
            return ['ok' => false, 'message' => 'Invalid seat_number'];
        }

        // Ensure row exists so mute works on empty seats that were never inserted.
        $insert = $conn->prepare('
            INSERT INTO room_seats (room_id, seat_number, is_occupied, is_reserved, is_seat_muted, receiving_value, sending_value, created_at, updated_at)
            VALUES (?, ?, 0, 0, ?, 0, 0, NOW(), NOW())
            ON DUPLICATE KEY UPDATE
                is_seat_muted = VALUES(is_seat_muted),
                updated_at = NOW()
        ');
        if (!$insert) {
            // Fallback if column missing mid-deploy: try ensure again then retry once.
            room_seat_mute_ensure_schema($conn);
            $insert = $conn->prepare('
                INSERT INTO room_seats (room_id, seat_number, is_occupied, is_reserved, is_seat_muted, receiving_value, sending_value, created_at, updated_at)
                VALUES (?, ?, 0, 0, ?, 0, 0, NOW(), NOW())
                ON DUPLICATE KEY UPDATE
                    is_seat_muted = VALUES(is_seat_muted),
                    updated_at = NOW()
            ');
        }
        if (!$insert) {
            return ['ok' => false, 'message' => 'Database error'];
        }
        $insert->bind_param('iii', $room_id, $seat_number, $is_seat_muted);
        if (!$insert->execute()) {
            $insert->close();
            return ['ok' => false, 'message' => 'Failed to update seat mute'];
        }
        $insert->close();

        $occupantUserId = null;
        $occ = $conn->prepare('
            SELECT user_id, is_occupied
            FROM room_seats
            WHERE room_id = ? AND seat_number = ?
            LIMIT 1
        ');
        if ($occ) {
            $occ->bind_param('ii', $room_id, $seat_number);
            $occ->execute();
            $row = $occ->get_result()->fetch_assoc();
            $occ->close();
            if ($row && !empty($row['is_occupied']) && !empty($row['user_id'])) {
                $occupantUserId = (int) $row['user_id'];
            }
        }

        return [
            'ok' => true,
            'data' => [
                'room_id' => $room_id,
                'seat_number' => $seat_number,
                'is_seat_muted' => $is_seat_muted,
                'seat_muted' => $is_seat_muted === 1,
                'occupant_user_id' => $occupantUserId,
            ],
        ];
    }
}
