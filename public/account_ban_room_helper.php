<?php
/**
 * Account-ban gate for room join / seats.
 * Does not change occupy/switch SQL — callers reject before those helpers run.
 */

if (!function_exists('unique_id_resolve_user_id')) {
    @require_once __DIR__ . '/unique_id_history_helpers.php';
}
if (!function_exists('ban_enforce_check') && is_file(__DIR__ . '/ban_enforcement_helper.php')) {
    require_once __DIR__ . '/ban_enforcement_helper.php';
}

if (!function_exists('sukoon_live_ban_info')) {
    /**
     * @return array{user_id:int,reason:?string,expires_at:?string}|null
     */
    function sukoon_live_ban_info($conn, int $user_id): ?array
    {
        if (!$conn instanceof mysqli || $user_id <= 0) {
            return null;
        }

        $resolved = $user_id;
        if (function_exists('unique_id_resolve_user_id')) {
            $r = unique_id_resolve_user_id($conn, $user_id);
            if ($r > 0) {
                $resolved = $r;
            }
        }

        $stmt = $conn->prepare(
            'SELECT id, is_banned, ban_reason, ban_expires_at FROM users WHERE id = ? LIMIT 1'
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $resolved);
        $stmt->execute();
        $ban = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$ban) {
            return null;
        }

        $isBanned = (int) ($ban['is_banned'] ?? 0) === 1;
        if ($isBanned && !empty($ban['ban_expires_at'])) {
            $expires = strtotime((string) $ban['ban_expires_at']);
            if ($expires !== false && $expires < time()) {
                $unban = $conn->prepare(
                    'UPDATE users
                     SET is_banned = 0, ban_reason = NULL, banned_by = NULL,
                         banned_at = NULL, ban_expires_at = NULL, last_unban_at = NOW()
                     WHERE id = ?'
                );
                if ($unban) {
                    $unban->bind_param('i', $resolved);
                    $unban->execute();
                    $unban->close();
                }
                $isBanned = false;
            }
        }

        if (!$isBanned) {
            return null;
        }

        return [
            'user_id' => (int) $ban['id'],
            'reason' => $ban['ban_reason'] ?? null,
            'expires_at' => $ban['ban_expires_at'] ?? null,
        ];
    }
}

if (!function_exists('sukoon_live_ban_error_payload')) {
    function sukoon_live_ban_error_payload(?array $info = null): array
    {
        if (function_exists('ban_enforce_payload_user')) {
            return ban_enforce_payload_user(
                (int) ($info['user_id'] ?? 0),
                $info['reason'] ?? null,
                $info['expires_at'] ?? null,
                null
            );
        }
        return [
            'status' => 'banned',
            'banned' => true,
            'is_banned' => true,
            'device_banned' => false,
            'ban_type' => 'user',
            'message' => 'Your account has been banned',
            'reason' => $info['reason'] ?? 'Your account has been banned',
            'ban_expires_at' => $info['expires_at'] ?? null,
            'banned_at' => null,
            'user_id' => (int) ($info['user_id'] ?? 0),
            'ban_details' => [
                'user_id' => (int) ($info['user_id'] ?? 0),
                'ban_reason' => $info['reason'] ?? null,
                'banned_until' => $info['expires_at'] ?? null,
                'ban_expires_at' => $info['expires_at'] ?? null,
            ],
        ];
    }
}

if (!function_exists('sukoon_http_reject_if_account_banned')) {
    function sukoon_http_reject_if_account_banned($conn, int $user_id): bool
    {
        if (!function_exists('ban_enforce_exit_if_banned')
            && is_file(__DIR__ . '/ban_enforcement_helper.php')) {
            require_once __DIR__ . '/ban_enforcement_helper.php';
        }
        if (function_exists('ban_enforce_check')) {
            $payload = ban_enforce_check($conn, $user_id);
            if ($payload !== null) {
                echo json_encode($payload, JSON_UNESCAPED_UNICODE);
                return true;
            }
            return false;
        }
        $info = sukoon_live_ban_info($conn, $user_id);
        if (!$info) {
            return false;
        }
        echo json_encode(sukoon_live_ban_error_payload($info), JSON_UNESCAPED_UNICODE);
        return true;
    }
}

if (!function_exists('sukoon_eject_user_from_live_rooms')) {
    /**
     * Vacate seats, drop participants, push existing user:kicked (seat WS).
     *
     * @param int[] $only_room_ids empty = all rooms the user is in
     * @return int[] room ids touched
     */
    function sukoon_eject_user_from_live_rooms($conn, int $user_id, array $extra = [], array $only_room_ids = []): array
    {
        if (!$conn instanceof mysqli || $user_id <= 0) {
            return [];
        }

        require_once __DIR__ . '/room_seat_switch_helper.php';

        $ids = function_exists('room_seat_user_id_candidates')
            ? room_seat_user_id_candidates($conn, $user_id)
            : [$user_id];
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            $ids = [$user_id];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));
        $rooms = [];

        $addRooms = static function ($result) use (&$rooms): void {
            if (!$result) {
                return;
            }
            while ($row = $result->fetch_assoc()) {
                $rid = (int) ($row['room_id'] ?? 0);
                if ($rid > 0) {
                    $rooms[$rid] = $rid;
                }
            }
        };

        $pStmt = $conn->prepare(
            "SELECT DISTINCT room_id FROM room_participants WHERE user_id IN ($placeholders)"
        );
        if ($pStmt) {
            mysqli_stmt_bind($pStmt, $types, $ids);
            $pStmt->execute();
            $addRooms($pStmt->get_result());
            $pStmt->close();
        }

        $sStmt = $conn->prepare(
            "SELECT DISTINCT room_id FROM room_seats
             WHERE COALESCE(is_occupied, 0) <> 0 AND user_id IN ($placeholders)"
        );
        if ($sStmt) {
            mysqli_stmt_bind($sStmt, $types, $ids);
            $sStmt->execute();
            $addRooms($sStmt->get_result());
            $sStmt->close();
        }

        if ($only_room_ids !== []) {
            $allow = [];
            foreach ($only_room_ids as $rid) {
                $rid = (int) $rid;
                if ($rid > 0) {
                    $allow[$rid] = $rid;
                    $rooms[$rid] = $rid;
                }
            }
            $rooms = array_intersect_key($rooms, $allow);
        }

        $touched = [];
        $message = (string) ($extra['message'] ?? 'Your account has been banned');

        foreach ($rooms as $roomId) {
            $fromSeat = null;
            if (function_exists('room_seat_vacate_user')) {
                $vac = room_seat_vacate_user($conn, $roomId, $user_id, null, true);
                if (!empty($vac['ok'])) {
                    $fromSeat = (int) ($vac['seat_number'] ?? 0);
                }
            }

            $del = $conn->prepare(
                "DELETE FROM room_participants WHERE room_id = ? AND user_id IN ($placeholders)"
            );
            if ($del) {
                mysqli_stmt_bind($del, 'i' . $types, array_merge([$roomId], $ids));
                $del->execute();
                $del->close();
            }

            $upd = $conn->prepare(
                'UPDATE rooms SET participant_count = (
                    SELECT COUNT(*) FROM room_participants WHERE room_id = ?
                 ) WHERE id = ?'
            );
            if ($upd) {
                $upd->bind_param('ii', $roomId, $roomId);
                $upd->execute();
                $upd->close();
            }

            if (function_exists('room_seat_notify_kick')) {
                room_seat_notify_kick($roomId, $user_id, array_merge([
                    'from_seat' => $fromSeat,
                    'reason' => $extra['reason'] ?? 'account_ban',
                    'message' => $message,
                ], $extra));
            }

            $touched[] = $roomId;
        }

        return $touched;
    }
}
