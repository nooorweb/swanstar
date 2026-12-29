<?php
/**
 * Room-wide mic/seat lock helpers (persist + WS broadcast + system chat).
 */

if (!function_exists('room_seat_lock_ensure_schema')) {
    function room_seat_lock_ensure_schema(mysqli $conn): void
    {
        if (!function_exists('room_seats_ensure_columns')) {
            require_once __DIR__ . '/room_seats_schema.php';
        }
        room_seats_ensure_columns($conn);
        static $done = false;
        if ($done) {
            return;
        }
        $col = $conn->query("SHOW COLUMNS FROM room_seats LIKE 'locked_by_user_id'");
        if ($col && $col->num_rows === 0) {
            @$conn->query(
                'ALTER TABLE room_seats ADD COLUMN locked_by_user_id INT NULL DEFAULT NULL AFTER is_reserved'
            );
        }
        $done = true;
    }
}

if (!function_exists('room_seat_row_is_locked')) {
    function room_seat_row_is_locked(array $row): bool
    {
        return !empty($row['is_locked']) || !empty($row['is_reserved']);
    }
}

if (!function_exists('room_seat_attach_lock_fields')) {
    function room_seat_attach_lock_fields(array &$seat, ?mysqli $conn = null): void
    {
        $locked = room_seat_row_is_locked($seat);
        $seat['is_locked'] = $locked ? 1 : 0;
        $seat['is_reserved'] = $locked ? 1 : 0;
        $internalLocker = (int) ($seat['locked_by_user_id'] ?? 0);
        if ($internalLocker > 0 && $conn instanceof mysqli && function_exists('room_seat_app_user_id')) {
            if (!function_exists('room_seat_app_user_id')) {
                require_once __DIR__ . '/room_seat_switch_helper.php';
            }
            $unique = 0;
            $st = $conn->prepare('SELECT unique_user_id FROM users WHERE id = ? LIMIT 1');
            if ($st) {
                $st->bind_param('i', $internalLocker);
                $st->execute();
                $ur = $st->get_result()->fetch_assoc();
                $st->close();
                $unique = $ur['unique_user_id'] ?? 0;
            }
            $seat['locked_by_user_id'] = room_seat_app_user_id($internalLocker, $unique, $internalLocker);
        } elseif ($internalLocker <= 0) {
            $seat['locked_by_user_id'] = null;
        }
    }
}

if (!function_exists('room_seat_lock_actor_app_id')) {
    function room_seat_lock_actor_app_id(mysqli $conn, int $internalUserId): int
    {
        if ($internalUserId <= 0) {
            return 0;
        }
        if (!function_exists('room_seat_app_user_id')) {
            require_once __DIR__ . '/room_seat_switch_helper.php';
        }
        $unique = 0;
        $st = $conn->prepare('SELECT unique_user_id FROM users WHERE id = ? LIMIT 1');
        if ($st) {
            $st->bind_param('i', $internalUserId);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $st->close();
            $unique = $row['unique_user_id'] ?? 0;
        }
        return room_seat_app_user_id($internalUserId, $unique, $internalUserId);
    }
}

if (!function_exists('room_seat_lock_actor_label')) {
    function room_seat_lock_actor_label(mysqli $conn, int $room_id, int $internalUserId): string
    {
        if (function_exists('isRoomCreator') && isRoomCreator($conn, $room_id, $internalUserId)) {
            return 'the host';
        }
        $name = 'Admin';
        $st = $conn->prepare('SELECT username, name FROM users WHERE id = ? LIMIT 1');
        if ($st) {
            $st->bind_param('i', $internalUserId);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $st->close();
            if ($row) {
                $name = trim((string) ($row['username'] ?? $row['name'] ?? 'Admin'));
            }
        }
        return $name !== '' ? $name : 'Admin';
    }
}

if (!function_exists('room_seat_save_system_chat_message')) {
    function room_seat_save_system_chat_message(mysqli $conn, int $room_id, int $actor_internal_id, string $message): ?int
    {
        if ($room_id <= 0 || $message === '') {
            return null;
        }
        $stmt = $conn->prepare(
            'INSERT INTO room_messages (room_id, user_id, message, created_at) VALUES (?, ?, ?, NOW())'
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('iis', $room_id, $actor_internal_id, $message);
        if (!$stmt->execute()) {
            $stmt->close();
            return null;
        }
        $id = (int) $stmt->insert_id;
        $stmt->close();
        return $id > 0 ? $id : null;
    }
}

if (!function_exists('room_seat_broadcast_lock_event')) {
    function room_seat_broadcast_lock_event(
        mysqli $conn,
        int $room_id,
        int $seat_number,
        bool $is_locked,
        int $actor_internal_id,
        string $systemMessage
    ): void {
        $lockedByAppId = room_seat_lock_actor_app_id($conn, $actor_internal_id);
        $payload = [
            'room_id' => $room_id,
            'seat_number' => $seat_number,
            'is_locked' => $is_locked,
            'locked_by_user_id' => $is_locked ? $lockedByAppId : null,
        ];
        $event = $is_locked ? 'seat:locked' : 'seat:unlocked';

        try {
            if (!function_exists('ws_push_seats')) {
                require_once __DIR__ . '/websocket_push_helper.php';
            }
            if (function_exists('ws_push_seats')) {
                ws_push_seats($event, $payload, $room_id);
            }
            if (!function_exists('room_seat_notify_seats_refresh')) {
                require_once __DIR__ . '/room_seat_switch_helper.php';
            }
            if (function_exists('room_seat_notify_seats_refresh')) {
                room_seat_notify_seats_refresh($room_id);
            }
            $messageId = room_seat_save_system_chat_message($conn, $room_id, $actor_internal_id, $systemMessage);
            if (function_exists('ws_push_seats')) {
                ws_push_seats('system:message', [
                    'room_id' => $room_id,
                    'message' => $systemMessage,
                    'message_text' => $systemMessage,
                    'message_id' => $messageId,
                    'is_system' => true,
                    'timestamp' => date('Y-m-d H:i:s'),
                    'created_at' => date('Y-m-d H:i:s'),
                ], $room_id);
            }
        } catch (Throwable $e) {
            error_log('room_seat_broadcast_lock_event: ' . $e->getMessage());
        }
    }
}

if (!function_exists('room_seat_lock_seat')) {
    /**
     * @return array{ok:bool,message?:string,data?:array}
     */
    function room_seat_lock_seat(mysqli $conn, int $room_id, int $seat_number, int $actor_internal_id): array
    {
        room_seat_lock_ensure_schema($conn);
        if (!function_exists('isRoomCreatorOrAdmin')) {
            require_once __DIR__ . '/room_moderation_helpers.php';
        }
        if (!isRoomCreatorOrAdmin($conn, $room_id, $actor_internal_id)) {
            return ['ok' => false, 'message' => 'Only room owner or room admin can lock a seat'];
        }

        $stmt = $conn->prepare('
            SELECT id, is_occupied, is_reserved, user_id
            FROM room_seats
            WHERE room_id = ? AND seat_number = ?
            LIMIT 1
        ');
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Database error'];
        }
        $stmt->bind_param('ii', $room_id, $seat_number);
        $stmt->execute();
        $seat = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$seat) {
            return ['ok' => false, 'message' => 'Seat not found. Initialize room seats first.'];
        }
        if (!empty($seat['is_occupied'])) {
            return ['ok' => false, 'message' => 'Cannot lock an occupied seat. Vacate the seat first.'];
        }
        if (!empty($seat['is_reserved'])) {
            return [
                'ok' => true,
                'message' => 'Seat is already locked',
                'data' => [
                    'room_id' => $room_id,
                    'seat_number' => $seat_number,
                    'is_locked' => true,
                    'locked_by_user_id' => room_seat_lock_actor_app_id($conn, $actor_internal_id),
                ],
            ];
        }

        $up = $conn->prepare('
            UPDATE room_seats
            SET is_reserved = 1, locked_by_user_id = ?, updated_at = NOW()
            WHERE room_id = ? AND seat_number = ?
        ');
        if (!$up) {
            return ['ok' => false, 'message' => 'Failed to lock seat'];
        }
        $up->bind_param('iii', $actor_internal_id, $room_id, $seat_number);
        $up->execute();
        $up->close();

        $label = room_seat_lock_actor_label($conn, $room_id, $actor_internal_id);
        $systemMessage = 'Seat ' . $seat_number . ' was locked by ' . $label;
        room_seat_broadcast_lock_event($conn, $room_id, $seat_number, true, $actor_internal_id, $systemMessage);

        return [
            'ok' => true,
            'message' => 'Seat locked. No one can take this mic until it is unlocked.',
            'data' => [
                'room_id' => $room_id,
                'seat_number' => $seat_number,
                'is_locked' => true,
                'locked_by_user_id' => room_seat_lock_actor_app_id($conn, $actor_internal_id),
            ],
        ];
    }
}

if (!function_exists('room_seat_unlock_seat')) {
    /**
     * @return array{ok:bool,message?:string,data?:array}
     */
    function room_seat_unlock_seat(mysqli $conn, int $room_id, int $seat_number, int $actor_internal_id): array
    {
        room_seat_lock_ensure_schema($conn);
        if (!function_exists('isRoomCreatorOrAdmin')) {
            require_once __DIR__ . '/room_moderation_helpers.php';
        }
        if (!isRoomCreatorOrAdmin($conn, $room_id, $actor_internal_id)) {
            return ['ok' => false, 'message' => 'Only room owner or room admin can unlock a seat'];
        }

        $stmt = $conn->prepare('
            SELECT id, is_occupied, is_reserved
            FROM room_seats
            WHERE room_id = ? AND seat_number = ?
            LIMIT 1
        ');
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Database error'];
        }
        $stmt->bind_param('ii', $room_id, $seat_number);
        $stmt->execute();
        $seat = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$seat) {
            return ['ok' => false, 'message' => 'Seat not found'];
        }

        $up = $conn->prepare('
            UPDATE room_seats
            SET is_reserved = 0, locked_by_user_id = NULL, updated_at = NOW()
            WHERE room_id = ? AND seat_number = ?
        ');
        if (!$up) {
            return ['ok' => false, 'message' => 'Failed to unlock seat'];
        }
        $up->bind_param('ii', $room_id, $seat_number);
        $up->execute();
        $up->close();

        $systemMessage = 'Seat ' . $seat_number . ' was unlocked';
        room_seat_broadcast_lock_event($conn, $room_id, $seat_number, false, $actor_internal_id, $systemMessage);

        return [
            'ok' => true,
            'message' => 'Seat unlocked. Users can take this mic again.',
            'data' => [
                'room_id' => $room_id,
                'seat_number' => $seat_number,
                'is_locked' => false,
                'locked_by_user_id' => null,
            ],
        ];
    }
}
