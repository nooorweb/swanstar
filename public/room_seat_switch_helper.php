<?php
/**
 * Shared seat switch + kick notify helpers (Oniza + all apps).
 */

if (!function_exists('room_seat_request_started')) {
    function room_seat_request_started(): float
    {
        return microtime(true);
    }
}

if (!function_exists('room_resolve_internal_id')) {
    /**
     * App header shows host unique_user_id (e.g. 18101) as room number.
     * Seat/join APIs must use rooms.id (e.g. 190) or get_seats returns empty.
     */
    function room_resolve_internal_id(mysqli $conn, int $ref): int
    {
        if ($ref <= 0) {
            return 0;
        }
        static $cache = [];
        if (isset($cache[$ref])) {
            return $cache[$ref];
        }
        $stmt = $conn->prepare('SELECT id FROM rooms WHERE id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $ref);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return $cache[$ref] = (int) $row['id'];
            }
        }
        $refStr = (string) $ref;
        $stmt = $conn->prepare('
            SELECT r.id
            FROM rooms r
            INNER JOIN users u ON u.id = r.creator_id
            WHERE u.unique_user_id = ?
            ORDER BY CASE
                WHEN r.status IN (\'open\', \'live\', \'active\', \'1\') THEN 0
                ELSE 1
            END, r.updated_at DESC, r.id DESC
            LIMIT 1
        ');
        if ($stmt) {
            $stmt->bind_param('s', $refStr);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return $cache[$ref] = (int) $row['id'];
            }
        }
        return $cache[$ref] = $ref;
    }
}

if (!function_exists('room_seat_presence_cache_key')) {
    function room_seat_presence_cache_key(string $kind, int $user_ref, int $room_id): string
    {
        if (!function_exists('api_cache_key')) {
            @require_once __DIR__ . '/api_cache_helper.php';
        }
        return api_cache_key('seat_' . $kind, ['u' => $user_ref, 'r' => $room_id]);
    }
}

if (!function_exists('room_seat_mark_disconnect_grace')) {
    /** After WS drop — block auto vacate_seat from Flutter lifecycle handlers. */
    function room_seat_mark_disconnect_grace(int $user_ref, int $room_id, int $seconds = 300): void
    {
        if ($user_ref <= 0 || $room_id <= 0) {
            return;
        }
        if (!function_exists('api_cache_set')) {
            @require_once __DIR__ . '/api_cache_helper.php';
        }
        if (function_exists('api_cache_set')) {
            api_cache_set(
                room_seat_presence_cache_key('grace', $user_ref, $room_id),
                ['at' => microtime(true)],
                max(30, $seconds)
            );
        }
    }
}

if (!function_exists('room_seat_clear_disconnect_grace')) {
    function room_seat_clear_disconnect_grace(int $user_ref, int $room_id): void
    {
        if ($user_ref <= 0 || $room_id <= 0) {
            return;
        }
        if (!function_exists('api_cache_delete')) {
            @require_once __DIR__ . '/api_cache_helper.php';
        }
        if (function_exists('api_cache_delete')) {
            api_cache_delete(room_seat_presence_cache_key('grace', $user_ref, $room_id));
        }
    }
}

if (!function_exists('room_seat_mark_reconnect_burst')) {
    /** Ignore stale vacate_seat fired right after reconnect. */
    function room_seat_mark_reconnect_burst(int $user_ref, int $room_id, int $seconds = 25): void
    {
        if ($user_ref <= 0 || $room_id <= 0) {
            return;
        }
        if (!function_exists('api_cache_set')) {
            @require_once __DIR__ . '/api_cache_helper.php';
        }
        if (function_exists('api_cache_set')) {
            api_cache_set(
                room_seat_presence_cache_key('reconn', $user_ref, $room_id),
                ['at' => microtime(true)],
                max(5, $seconds)
            );
        }
    }
}

if (!function_exists('room_seat_mark_reconnect_burst_ids')) {
    /** Mark burst for users.id and unique_user_id so vacate lookups match. */
    function room_seat_mark_reconnect_burst_ids(mysqli $conn, int $user_ref, int $room_id, int $seconds = 25): void
    {
        $ids = [$user_ref];
        if (function_exists('room_seat_user_id_candidates')) {
            $c = room_seat_user_id_candidates($conn, $user_ref);
            if (!empty($c)) {
                $ids = $c;
            }
        }
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            if ($id > 0) {
                room_seat_mark_reconnect_burst($id, $room_id, $seconds);
            }
        }
    }
}

if (!function_exists('room_seat_vacate_blocked_by_presence')) {
    /**
     * Block auto-vacate while user is in disconnect grace or just reconnected.
     * Pass force_vacate=1 / user_initiated=1 / reason=manual for intentional leave.
     */
    function room_seat_vacate_blocked_by_presence(int $user_ref, int $room_id, array $data = []): bool
    {
        if ($user_ref <= 0 || $room_id <= 0) {
            return false;
        }
        if (!empty($data['force_vacate']) || !empty($data['user_initiated'])) {
            return false;
        }
        $reason = strtolower(trim((string) ($data['reason'] ?? '')));
        if (in_array($reason, ['manual', 'user_tap', 'user_leave', 'kick', 'kicked', 'admin', 'force_remove', 'force_remove_mic', 'admin_remove', 'remove_mic'], true)) {
            return false;
        }

        if (!function_exists('api_cache_get')) {
            @require_once __DIR__ . '/api_cache_helper.php';
        }
        if (!function_exists('api_cache_get')) {
            return false;
        }

        if (api_cache_get(room_seat_presence_cache_key('grace', $user_ref, $room_id)) !== null) {
            return true;
        }
        return api_cache_get(room_seat_presence_cache_key('reconn', $user_ref, $room_id)) !== null;
    }
}

if (!function_exists('room_seat_vacate_blocked_by_presence_ids')) {
    function room_seat_vacate_blocked_by_presence_ids(mysqli $conn, int $user_ref, int $room_id, array $data = []): bool
    {
        $ids = [$user_ref];
        if (function_exists('room_seat_user_id_candidates')) {
            $c = room_seat_user_id_candidates($conn, $user_ref);
            if (!empty($c)) {
                $ids = $c;
            }
        }
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            if ($id > 0 && room_seat_vacate_blocked_by_presence($id, $room_id, $data)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('room_seat_preserved_vacate_response')) {
    function room_seat_preserved_vacate_response(mysqli $conn, int $room_id, int $user_ref): array
    {
        $seat = room_seat_find_user_seat($conn, $room_id, $user_ref);
        return [
            'ok' => true,
            'seat_preserved' => true,
            'seat_number' => (int) ($seat ?? 0),
            'message' => 'Seat preserved during reconnect',
        ];
    }
}

if (!function_exists('room_seat_ensure_guard_schema')) {
    function room_seat_ensure_guard_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $conn->query("
            CREATE TABLE IF NOT EXISTS room_seat_user_guard (
                user_ref BIGINT NOT NULL,
                room_id INT NOT NULL,
                cleared_at DOUBLE NOT NULL DEFAULT 0,
                seat_revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (user_ref, room_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $done = true;
    }
}

if (!function_exists('room_seat_bump_revision')) {
    function room_seat_bump_revision(mysqli $conn, int $user_ref, int $room_id): int
    {
        room_seat_ensure_guard_schema($conn);
        $stmt = $conn->prepare('
            INSERT INTO room_seat_user_guard (user_ref, room_id, cleared_at, seat_revision)
            VALUES (?, ?, 0, 1)
            ON DUPLICATE KEY UPDATE seat_revision = seat_revision + 1
        ');
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('ii', $user_ref, $room_id);
        $stmt->execute();
        $stmt->close();
        $read = $conn->prepare('SELECT seat_revision FROM room_seat_user_guard WHERE user_ref = ? AND room_id = ? LIMIT 1');
        if (!$read) {
            return 0;
        }
        $read->bind_param('ii', $user_ref, $room_id);
        $read->execute();
        $row = $read->get_result()->fetch_assoc();
        $read->close();
        return (int) ($row['seat_revision'] ?? 0);
    }
}

if (!function_exists('room_seat_get_revision')) {
    function room_seat_get_revision(mysqli $conn, int $user_ref, int $room_id): int
    {
        room_seat_ensure_guard_schema($conn);
        $stmt = $conn->prepare('SELECT seat_revision FROM room_seat_user_guard WHERE user_ref = ? AND room_id = ? LIMIT 1');
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('ii', $user_ref, $room_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (int) ($row['seat_revision'] ?? 0);
    }
}

if (!function_exists('room_seat_mark_cleared')) {
    function room_seat_mark_cleared(mysqli $conn, int $user_ref, int $room_id): void
    {
        room_seat_ensure_guard_schema($conn);
        $at = microtime(true);
        $stmt = $conn->prepare('
            INSERT INTO room_seat_user_guard (user_ref, room_id, cleared_at, seat_revision)
            VALUES (?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE cleared_at = ?, seat_revision = seat_revision + 1
        ');
        if ($stmt) {
            $stmt->bind_param('iidi', $user_ref, $room_id, $at, $at);
            $stmt->execute();
            $stmt->close();
        }

        if (!function_exists('api_cache_set')) {
            @require_once __DIR__ . '/api_cache_helper.php';
        }
        if (function_exists('api_cache_set')) {
            api_cache_set(
                api_cache_key('seat_clr', ['u' => $user_ref, 'r' => $room_id]),
                ['at' => $at],
                60
            );
        }
    }
}

if (!function_exists('room_seat_leave_cooldown_secs')) {
    /** Block stale app occupy/switch retries right after leave (Flutter double-fire). */
    function room_seat_leave_cooldown_secs(): float
    {
        return 0.5;
    }
}

if (!function_exists('room_seat_get_cleared_at')) {
    function room_seat_get_cleared_at(mysqli $conn, int $user_ref, int $room_id): ?float
    {
        room_seat_ensure_guard_schema($conn);
        $stmt = $conn->prepare('SELECT cleared_at FROM room_seat_user_guard WHERE user_ref = ? AND room_id = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('ii', $user_ref, $room_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return null;
        }
        $at = (float) ($row['cleared_at'] ?? 0);
        return $at > 0 ? $at : null;
    }
}

if (!function_exists('room_seat_was_recently_cleared')) {
    /**
     * True when user left/vacated within cooldown window (blocks re-occupy retries).
     *
     * Scope today: per (user_ref, room_id) — ANY occupy/switch in that room is
     * suppressed, not only the seat they just left. That catches Flutter
     * double-fire on the same seat after leave, but also blocks a fast
     * "leave seat A → sit seat B" in the same room until cooldown expires.
     *
     * Tradeoff if tightened to same-seat-only (store last_cleared_seat in guard):
     *   + Normal seat-to-seat moves in one room work immediately after leave.
     *   − A stale retry targeting the exact seat just vacated could slip through
     *     and re-occupy it unless seat_revision / superseded checks still win.
     * Confirm before narrowing scope; 0.5s blanket cooldown is the lighter fix.
     */
    function room_seat_was_recently_cleared(mysqli $conn, int $user_ref, int $room_id): bool
    {
        $clearedAt = room_seat_get_cleared_at($conn, $user_ref, $room_id);
        if ($clearedAt === null) {
            if (!function_exists('api_cache_get')) {
                @require_once __DIR__ . '/api_cache_helper.php';
            }
            if (!function_exists('api_cache_get')) {
                return false;
            }
            $cached = api_cache_get(api_cache_key('seat_clr', ['u' => $user_ref, 'r' => $room_id]));
            if ($cached === null) {
                return false;
            }
            $clearedAt = is_array($cached) ? (float) ($cached['at'] ?? 0) : (float) $cached;
            if ($clearedAt <= 0) {
                return false;
            }
        }
        return (microtime(true) - $clearedAt) < room_seat_leave_cooldown_secs();
    }
}

if (!function_exists('room_seat_is_superseded')) {
    function room_seat_is_superseded(mysqli $conn, int $user_ref, int $room_id, float $started): bool
    {
        $clearedAt = room_seat_get_cleared_at($conn, $user_ref, $room_id);
        if ($clearedAt !== null && $clearedAt > $started) {
            return true;
        }

        if (!function_exists('api_cache_get')) {
            @require_once __DIR__ . '/api_cache_helper.php';
        }
        if (!function_exists('api_cache_get')) {
            return false;
        }
        $cached = api_cache_get(api_cache_key('seat_clr', ['u' => $user_ref, 'r' => $room_id]));
        if ($cached === null) {
            return false;
        }
        $at = is_array($cached) ? (float) ($cached['at'] ?? 0) : (float) $cached;
        return $at > $started;
    }
}

if (!function_exists('room_seat_user_lock_name')) {
    function room_seat_user_lock_name(int $user_ref): string
    {
        return 'ss_seat_u_' . $user_ref;
    }
}

if (!function_exists('room_seat_lock_user_id')) {
    /**
     * One lock per person. App sends either users.id or unique_user_id;
     * those must not take two different locks.
     */
    function room_seat_lock_user_id(mysqli $conn, int $user_ref): int
    {
        if ($user_ref <= 0) {
            return 0;
        }
        if (function_exists('room_seat_resolve_store_id')) {
            $canon = room_seat_resolve_store_id($conn, $user_ref);
            if ($canon > 0) {
                return $canon;
            }
        }
        return $user_ref;
    }
}

if (!function_exists('room_seat_acquire_user_lock')) {
    function room_seat_acquire_user_lock(mysqli $conn, int $user_ref, int $timeout = 1): bool
    {
        $lockId = room_seat_lock_user_id($conn, $user_ref);
        if ($lockId <= 0) {
            return false;
        }
        $name = room_seat_user_lock_name($lockId);
        $stmt = $conn->prepare('SELECT GET_LOCK(?, ?)');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('si', $name, $timeout);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_row();
        $stmt->close();
        return isset($row[0]) && (int) $row[0] === 1;
    }
}

if (!function_exists('room_seat_release_user_lock')) {
    function room_seat_release_user_lock(mysqli $conn, int $user_ref): void
    {
        $lockId = room_seat_lock_user_id($conn, $user_ref);
        if ($lockId <= 0) {
            return;
        }
        $name = room_seat_user_lock_name($lockId);
        $stmt = $conn->prepare('SELECT RELEASE_LOCK(?)');
        if ($stmt) {
            $stmt->bind_param('s', $name);
            $stmt->execute();
            $stmt->close();
        }
    }
}

if (!function_exists('mysqli_stmt_bind')) {
    /** bind_param with dynamic params (PHP mysqli requires references). */
    function mysqli_stmt_bind(mysqli_stmt $stmt, string $types, array $params): bool
    {
        $refs = [$types];
        foreach ($params as $i => $v) {
            $refs[] = $params[$i];
        }
        $bind = [];
        foreach ($refs as $k => $v) {
            $bind[$k] = &$refs[$k];
        }
        return call_user_func_array([$stmt, 'bind_param'], $bind);
    }
}

if (!function_exists('room_seat_id_belongs_to_other_user')) {
    /** True when $id is users.id of someone other than $ownerId. */
    function room_seat_id_belongs_to_other_user(mysqli $conn, int $id, int $ownerId): bool
    {
        if ($id <= 0 || $ownerId <= 0 || $id === $ownerId) {
            return false;
        }
        static $cache = [];
        $key = $ownerId . ':' . $id;
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }
        $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? AND id <> ? LIMIT 1');
        $hit = false;
        if ($stmt) {
            $stmt->bind_param('ii', $id, $ownerId);
            if ($stmt->execute()) {
                $row = $stmt->get_result()->fetch_assoc();
                $hit = !empty($row['id']);
            }
            $stmt->close();
        }
        $cache[$key] = $hit;
        return $hit;
    }
}

if (!function_exists('room_seat_user_id_candidates')) {
    /**
     * Numeric ids that may appear in room_seats.user_id for one person.
     *
     * users.id is always included. A numeric unique_user_id is included only
     * when it is not some other account's users.id — otherwise taking a mic
     * matches that other person and vacates their seat.
     *
     * @param int|string $user_ref
     * @return int[]
     */
    function room_seat_user_id_candidates(mysqli $conn, $user_ref): array
    {
        $refRaw = trim((string) $user_ref);
        if ($refRaw === '' || $refRaw === '0') {
            return [];
        }

        static $cache = [];
        if (isset($cache[$refRaw])) {
            return $cache[$refRaw];
        }

        $ownerId = 0;
        $extras = [];
        $pkRow = ctype_digit($refRaw) ? room_seat_user_by_pk($conn, (int) $refRaw) : null;
        if ($pkRow) {
            // room_seats.user_id is users.id. A numeric ref that is a real
            // primary key is that account, even if someone else uses the
            // same number as a public unique id.
            $ownerId = (int) $pkRow['id'];
            $uq = trim((string) ($pkRow['unique_user_id'] ?? ''));
            if ($uq !== '' && ctype_digit($uq)) {
                $extras[] = (int) $uq;
            }
        } else {
            $internal = 0;
            if (function_exists('unique_id_resolve_user_id')) {
                $internal = unique_id_resolve_user_id($conn, $refRaw);
            } elseif (function_exists('gift_resolve_user_id')) {
                $internal = gift_resolve_user_id($conn, $refRaw);
            } elseif (ctype_digit($refRaw)) {
                $internal = (int) $refRaw;
            }
            if (ctype_digit($refRaw)) {
                $extras[] = (int) $refRaw;
            }
            if ($internal > 0) {
                $ownerId = $internal;
                $stmt = $conn->prepare('SELECT id, unique_user_id FROM users WHERE id = ? LIMIT 1');
                if ($stmt) {
                    $stmt->bind_param('i', $internal);
                    $stmt->execute();
                    $row = $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                    if ($row) {
                        $ownerId = (int) $row['id'];
                        $uq = trim((string) ($row['unique_user_id'] ?? ''));
                        if ($uq !== '' && ctype_digit($uq)) {
                            $extras[] = (int) $uq;
                        }
                    }
                }
            }
        }

        $out = [];
        if ($ownerId > 0) {
            $out[$ownerId] = $ownerId;
        }
        foreach ($extras as $id) {
            $id = (int) $id;
            if ($id <= 0 || isset($out[$id])) {
                continue;
            }
            if ($ownerId > 0 && room_seat_id_belongs_to_other_user($conn, $id, $ownerId)) {
                continue;
            }
            $out[$id] = $id;
        }
        $cache[$refRaw] = array_values($out);
        return $cache[$refRaw];
    }
}

if (!function_exists('room_seat_find_user_seat_row')) {
    function room_seat_find_user_seat_row(mysqli $conn, int $room_id, int $user_ref): ?array
    {
        $ids = room_seat_user_id_candidates($conn, $user_ref);
        if ($room_id <= 0 || empty($ids)) {
            return null;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "
            SELECT seat_number, user_id, occupied_at, COALESCE(receiving_value, 0) AS receiving_value
            FROM room_seats
            WHERE room_id = ? AND COALESCE(is_occupied, 0) <> 0 AND user_id IN ($placeholders)
            LIMIT 1
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return null;
        }

        $types = 'i' . str_repeat('i', count($ids));
        $params = array_merge([$room_id], $ids);
        mysqli_stmt_bind($stmt, $types, $params);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $row ?: null;
    }
}

if (!function_exists('room_seat_find_user_seat')) {
    function room_seat_find_user_seat(mysqli $conn, int $room_id, int $user_ref): ?int
    {
        $row = room_seat_find_user_seat_row($conn, $room_id, $user_ref);
        return $row ? (int) $row['seat_number'] : null;
    }
}

if (!function_exists('room_seat_user_by_pk')) {
    /** @return array{id:int,unique_user_id:?string,username:?string,name:?string,profile_url:?string}|null */
    function room_seat_user_by_pk(mysqli $conn, int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        $stmt = $conn->prepare('SELECT id, unique_user_id, username, name, profile_url FROM users WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('room_seat_get_user_row')) {
    /** @param int|string $user_ref */
    function room_seat_get_user_row(mysqli $conn, $user_ref): ?array
    {
        $refRaw = trim((string) $user_ref);
        if ($refRaw !== '' && ctype_digit($refRaw)) {
            $pk = room_seat_user_by_pk($conn, (int) $refRaw);
            if ($pk) {
                return $pk;
            }
        }
        $internal = 0;
        if (function_exists('unique_id_resolve_user_id')) {
            $internal = unique_id_resolve_user_id($conn, $user_ref);
        } elseif (ctype_digit($refRaw)) {
            $internal = (int) $refRaw;
        }
        if ($internal <= 0) {
            return null;
        }
        return room_seat_user_by_pk($conn, $internal);
    }
}

if (!function_exists('room_seat_resolve_store_id')) {
    /** Canonical users.id for room_seats.user_id column. @param int|string $user_ref */
    function room_seat_resolve_store_id(mysqli $conn, $user_ref): int
    {
        $refRaw = trim((string) $user_ref);
        if ($refRaw !== '' && ctype_digit($refRaw)) {
            $pk = room_seat_user_by_pk($conn, (int) $refRaw);
            if ($pk) {
                return (int) $pk['id'];
            }
        }
        if (function_exists('unique_id_resolve_user_id')) {
            return unique_id_resolve_user_id($conn, $user_ref);
        }
        $row = room_seat_get_user_row($conn, $user_ref);
        return $row ? (int) ($row['id'] ?? 0) : 0;
    }
}

if (!function_exists('room_seat_app_user_id')) {
    /**
     * Numeric app id: unique_user_id when it is digits, else users.id.
     * @param int|string $uniqueRaw
     */
    function room_seat_app_user_id(int $internalId = 0, $uniqueRaw = 0, int $fallback = 0): int
    {
        if (is_int($uniqueRaw) || (is_string($uniqueRaw) && ctype_digit($uniqueRaw))) {
            $uniqueId = (int) $uniqueRaw;
            if ($uniqueId > 0) {
                return $uniqueId;
            }
        }
        if ($internalId > 0) {
            return $internalId;
        }
        return $fallback;
    }
}

if (!function_exists('room_seat_contract_ids')) {
    /**
     * Room WS/REST identity contract:
     *   user_id        = users.id (Zego / occupy / presence)
     *   unique_user_id = public unique id (never null when user_id is set)
     *
     * @param int|string $uniqueRaw
     * @return array{user_id:?int,unique_user_id:?int}
     */
    function room_seat_contract_ids($internalId = 0, $uniqueRaw = 0, int $fallback = 0): array
    {
        $internal = (int) $internalId;
        $unique = 0;
        if (is_int($uniqueRaw) || is_float($uniqueRaw)) {
            $unique = (int) $uniqueRaw;
        } elseif (is_string($uniqueRaw)) {
            $trim = trim($uniqueRaw);
            if ($trim !== '' && ctype_digit($trim)) {
                $unique = (int) $trim;
            }
        }
        if ($internal <= 0 && $fallback > 0) {
            $internal = $fallback;
        }
        if ($unique <= 0 && $internal > 0) {
            $unique = $internal;
        }
        if ($internal <= 0 && $unique > 0) {
            $internal = $unique;
        }
        return [
            'user_id' => $internal > 0 ? $internal : null,
            'unique_user_id' => $unique > 0 ? $unique : null,
        ];
    }
}

if (!function_exists('room_seat_identity_from_conn')) {
    function room_seat_identity_from_conn(mysqli $conn, $user_ref): array
    {
        $row = function_exists('room_seat_get_user_row') ? room_seat_get_user_row($conn, $user_ref) : null;
        if (!$row) {
            $ref = (int) $user_ref;
            return room_seat_contract_ids($ref, 0, $ref);
        }
        return room_seat_contract_ids($row['id'] ?? 0, $row['unique_user_id'] ?? 0, (int) $user_ref);
    }
}

if (!function_exists('room_seat_attach_contract_ids')) {
    function room_seat_attach_contract_ids(array $payload, mysqli $conn, $user_ref): array
    {
        $ids = room_seat_identity_from_conn($conn, $user_ref);
        $payload['user_id'] = $ids['user_id'];
        $payload['unique_user_id'] = $ids['unique_user_id'];
        return $payload;
    }
}

if (!function_exists('room_seat_vacate_user')) {
    /**
     * @return array{ok:bool,message?:string,seat_number?:int}
     */
    function room_seat_vacate_user(mysqli $conn, int $room_id, int $user_ref, ?float $reqStarted = null, bool $withLock = true): array
    {
        $reqStarted = $reqStarted ?? room_seat_request_started();
        $locked = false;
        if ($withLock) {
            if (!room_seat_acquire_user_lock($conn, $user_ref, 1)) {
                return ['ok' => false, 'message' => 'Seat action in progress, try again', 'busy' => true];
            }
            $locked = true;
        }

        try {
            $ids = room_seat_user_id_candidates($conn, $user_ref);
        if ($room_id <= 0 || empty($ids)) {
            return ['ok' => false, 'message' => 'User is not seated in this room'];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $findSql = "
            SELECT seat_number, user_id, occupied_at
            FROM room_seats
            WHERE room_id = ? AND COALESCE(is_occupied, 0) <> 0 AND user_id IN ($placeholders)
            LIMIT 1
        ";
        $find = $conn->prepare($findSql);
        if (!$find) {
            return ['ok' => false, 'message' => 'Database error'];
        }
        $findTypes = 'i' . str_repeat('i', count($ids));
        mysqli_stmt_bind($find, $findTypes, array_merge([$room_id], $ids));
        $find->execute();
        $row = $find->get_result()->fetch_assoc();
        $find->close();

        if (!$row) {
            return ['ok' => false, 'message' => 'User is not seated in this room'];
        }

        $seatNumber = (int) $row['seat_number'];
        if (!function_exists('daily_seat_flush_session')) {
            require_once __DIR__ . '/daily_seat_activity_helper.php';
        }
        daily_seat_flush_session($conn, (int) ($row['user_id'] ?? $user_ref), $row['occupied_at'] ?? null);
        $sql = "
            UPDATE room_seats
            SET user_id = NULL, is_occupied = 0, receiving_value = 0, occupied_at = NULL, updated_at = NOW()
            WHERE room_id = ? AND seat_number = ? AND user_id IN ($placeholders)
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Database error'];
        }

        $types = 'ii' . str_repeat('i', count($ids));
        $params = array_merge([$room_id, $seatNumber], $ids);
        mysqli_stmt_bind($stmt, $types, $params);
        $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();

        if ($affected <= 0) {
            return ['ok' => false, 'message' => 'User is not seated in this room'];
        }

        room_seat_mark_cleared($conn, $user_ref, $room_id);
        if (function_exists('api_cache_room_seat_bust')) {
            api_cache_room_seat_bust($room_id);
        }

        return ['ok' => true, 'seat_number' => $seatNumber];
        } finally {
            if ($locked) {
                room_seat_release_user_lock($conn, $user_ref);
            }
        }
    }
}

if (!function_exists('room_seat_vacate_other_rooms')) {
    /**
     * Clear seated state in every other room (one seat per user globally).
     *
     * @return array<int, array{room_id:int, seat_number:int}>
     */
    function room_seat_vacate_other_rooms(mysqli $conn, int $user_ref, int $except_room_id): array
    {
        $ids = room_seat_user_id_candidates($conn, $user_ref);
        if (empty($ids) || $except_room_id <= 0) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $findSql = "
            SELECT room_id, seat_number, user_id, occupied_at
            FROM room_seats
            WHERE COALESCE(is_occupied, 0) <> 0 AND room_id <> ? AND user_id IN ($placeholders)
        ";
        $find = $conn->prepare($findSql);
        if (!$find) {
            return [];
        }

        $findTypes = 'i' . str_repeat('i', count($ids));
        $findParams = array_merge([$except_room_id], $ids);
        mysqli_stmt_bind($find, $findTypes, $findParams);
        $find->execute();
        $result = $find->get_result();
        $vacated = [];
        if (!function_exists('daily_seat_flush_session')) {
            require_once __DIR__ . '/daily_seat_activity_helper.php';
        }
        while ($row = $result->fetch_assoc()) {
            daily_seat_flush_session($conn, (int) ($row['user_id'] ?? $user_ref), $row['occupied_at'] ?? null);
            $vacated[] = [
                'room_id' => (int) $row['room_id'],
                'seat_number' => (int) $row['seat_number'],
            ];
        }
        $find->close();

        if (empty($vacated)) {
            return [];
        }

        $vacateSql = "
            UPDATE room_seats
            SET user_id = NULL, is_occupied = 0, receiving_value = 0, occupied_at = NULL, updated_at = NOW()
            WHERE COALESCE(is_occupied, 0) <> 0 AND room_id <> ? AND user_id IN ($placeholders)
        ";
        $vacate = $conn->prepare($vacateSql);
        if ($vacate) {
            mysqli_stmt_bind($vacate, $findTypes, $findParams);
            $vacate->execute();
            $vacate->close();
        }

        if (!function_exists('api_cache_room_seat_bust')) {
            @require_once __DIR__ . '/api_cache_helper.php';
        }
        if (function_exists('api_cache_room_seat_bust')) {
            foreach ($vacated as $item) {
                api_cache_room_seat_bust((int) $item['room_id']);
            }
        }

        return $vacated;
    }
}

if (!function_exists('room_seat_mutation_payload')) {
    /** Full seats list for Flutter HTTP responses after occupy/vacate/switch. */
    function room_seat_mutation_payload(mysqli $conn, int $room_id, array $extra = [], ?int $user_ref = null): array
    {
        $seatPayload = room_seat_fetch_room_payload($conn, $room_id);
        if ($user_ref !== null && $user_ref > 0) {
            $extra['seat_revision'] = room_seat_get_revision($conn, $user_ref, $room_id);
        }
        return array_merge(['room_id' => $room_id], $extra, $seatPayload);
    }
}

if (!function_exists('room_seat_fetch_room_payload')) {
    /**
     * Lightweight seat list for HTTP responses / cache warm (one DB round-trip).
     *
     * @return array{mic_count:int,total_seats:int,occupied_seats:int,available_seats:int,seats:array}
     */
    function room_seat_fetch_room_payload(mysqli $conn, int $room_id): array
    {
        if (!function_exists('room_mic_ensure_schema')) {
            require_once __DIR__ . '/room_mic_seat_helpers.php';
        }
        room_mic_ensure_schema($conn);
        if (!function_exists('room_seats_ensure_columns')) {
            require_once __DIR__ . '/room_seats_schema.php';
        }
        room_seats_ensure_columns($conn);
        if (!function_exists('user_verification_normalize')) {
            require_once __DIR__ . '/user_verification_helper.php';
        }
        user_verification_ensure_schema($conn);
        if (!function_exists('roomSeatRoleContext')) {
            require_once __DIR__ . '/room_moderation_helpers.php';
        }
        $roleCtx = roomSeatRoleContext($conn, $room_id);
        $stmt = $conn->prepare("
            SELECT rs.seat_number, rs.is_occupied, rs.is_reserved, rs.is_seat_muted, rs.locked_by_user_id,
                   COALESCE(u.id, u2.id, rs.user_id) AS user_id,
                   COALESCE(u.unique_user_id, u2.unique_user_id) AS unique_user_id,
                   COALESCE(rs.receiving_value, 0) AS receiving_value,
                   COALESCE(u.username, u2.username) AS username,
                   COALESCE(u.name, u2.name) AS user_name,
                   COALESCE(u.profile_url, u2.profile_url) AS profile_url,
                   COALESCE(u.is_verified, u2.is_verified, 0) AS is_verified,
                   COALESCE(r.max_mic_seats, 10) AS max_mic_seats
            FROM room_seats rs
            LEFT JOIN users u ON u.id = rs.user_id
            LEFT JOIN users u2 ON u.id IS NULL AND u2.unique_user_id = CAST(rs.user_id AS CHAR)
            LEFT JOIN rooms r ON r.id = rs.room_id
            WHERE rs.room_id = ?
            ORDER BY rs.seat_number ASC
        ");
        if (!$stmt) {
            if (!function_exists('room_seat_mute_ensure_schema')) {
                require_once __DIR__ . '/room_seat_mute_helper.php';
            }
            room_seat_mute_ensure_schema($conn);
            $stmt = $conn->prepare("
                SELECT rs.seat_number, rs.is_occupied, rs.is_reserved, rs.is_seat_muted, rs.locked_by_user_id,
                       COALESCE(u.id, u2.id, rs.user_id) AS user_id,
                       COALESCE(u.unique_user_id, u2.unique_user_id) AS unique_user_id,
                       COALESCE(rs.receiving_value, 0) AS receiving_value,
                       COALESCE(u.username, u2.username) AS username,
                       COALESCE(u.name, u2.name) AS user_name,
                       COALESCE(u.profile_url, u2.profile_url) AS profile_url,
                       COALESCE(u.is_verified, u2.is_verified, 0) AS is_verified,
                       COALESCE(r.max_mic_seats, 10) AS max_mic_seats
                FROM room_seats rs
                LEFT JOIN users u ON u.id = rs.user_id
                LEFT JOIN users u2 ON u.id IS NULL AND u2.unique_user_id = CAST(rs.user_id AS CHAR)
                LEFT JOIN rooms r ON r.id = rs.room_id
                WHERE rs.room_id = ?
                ORDER BY rs.seat_number ASC
            ");
        }
        $seats = [];
        $occupied = 0;
        $available = 0;
        if (!function_exists('room_mic_get_room_max_seats')) {
            require_once __DIR__ . '/room_mic_seat_helpers.php';
        }
        $maxSeats = room_mic_get_room_max_seats($conn, $room_id);
        if (function_exists('room_mic_ensure_seat_rows')) {
            $maxSeats = room_mic_ensure_seat_rows($conn, $room_id);
        }
        if ($stmt) {
            $stmt->bind_param('i', $room_id);
            $stmt->execute();
            $res = $stmt->get_result();
            $raw = [];
            while ($row = $res->fetch_assoc()) {
                unset($row['max_mic_seats']);
                $raw[] = $row;
            }
            $stmt->close();
            if (!function_exists('room_mic_normalize_count')) {
                require_once __DIR__ . '/room_mic_seat_helpers.php';
            }
            $maxSeats = room_mic_normalize_count($maxSeats);
            if (!function_exists('mobile_absolutize_url')) {
                @require_once __DIR__ . '/mobile_api_compat_helper.php';
            }
            foreach ($raw as $row) {
                $seatNo = (int) ($row['seat_number'] ?? 0);
                if ($seatNo < 1 || $seatNo > $maxSeats) {
                    continue;
                }
                $isOccupied = !empty($row['is_occupied']) && !empty($row['user_id']);
                $row['seat_number'] = $seatNo;
                $row['is_occupied'] = $isOccupied ? 1 : 0;
                $row['is_reserved'] = !empty($row['is_reserved']) ? 1 : 0;
                if (!function_exists('room_seat_attach_mute_fields')) {
                    require_once __DIR__ . '/room_seat_mute_helper.php';
                }
                room_seat_attach_mute_fields($row);
                if (function_exists('room_seat_attach_lock_fields')) {
                    require_once __DIR__ . '/room_seat_lock_helper.php';
                    room_seat_attach_lock_fields($row, $conn);
                }
                $internalId = (int) ($row['user_id'] ?? 0);
                roomSeatAttachRoleFields($conn, $room_id, $row, $internalId, $isOccupied, $roleCtx);
                $ids = $isOccupied
                    ? room_seat_contract_ids($internalId, $row['unique_user_id'] ?? 0, $internalId)
                    : ['user_id' => null, 'unique_user_id' => null];
                $row['user_id'] = $ids['user_id'];
                $row['unique_user_id'] = $ids['unique_user_id'];
                $row['is_verified'] = $isOccupied ? user_verification_normalize($row['is_verified'] ?? 0) : 0;
                if (!empty($row['profile_url']) && function_exists('mobile_absolutize_url')) {
                    $row['profile_url'] = mobile_absolutize_url($row['profile_url']);
                }
                if ($isOccupied) {
                    $row['user_info'] = [
                        'user_id' => $ids['user_id'],
                        'unique_user_id' => $ids['unique_user_id'],
                        'username' => $row['username'] ?? null,
                        'name' => $row['user_name'] ?? ($row['username'] ?? null),
                        'profile_url' => $row['profile_url'] ?? null,
                        'is_verified' => $row['is_verified'],
                        'is_admin' => $row['is_admin'] ?? 0,
                        'is_owner' => $row['is_owner'] ?? 0,
                        'role' => $row['role'] ?? 'member',
                    ];
                    $occupied++;
                } else {
                    $row['username'] = null;
                    $row['user_name'] = null;
                    $row['name'] = null;
                    $row['profile_url'] = null;
                    $available++;
                }
                $seats[] = $row;
            }
        }
        if (count($seats) !== $maxSeats) {
            $bySeat = [];
            foreach ($seats as $seatRow) {
                $bySeat[(int) ($seatRow['seat_number'] ?? 0)] = $seatRow;
            }
            $seats = [];
            $occupied = 0;
            $available = 0;
            for ($i = 1; $i <= $maxSeats; $i++) {
                if (isset($bySeat[$i])) {
                    $seats[] = $bySeat[$i];
                    if (!empty($bySeat[$i]['is_occupied'])) {
                        $occupied++;
                    } else {
                        $available++;
                    }
                    continue;
                }
                $empty = [
                    'seat_number' => $i,
                    'is_occupied' => 0,
                    'is_reserved' => 0,
                    'user_id' => null,
                    'unique_user_id' => null,
                    'receiving_value' => 0,
                    'username' => null,
                    'user_name' => null,
                    'name' => null,
                    'profile_url' => null,
                    'is_verified' => 0,
                ];
                roomSeatAttachRoleFields($conn, $room_id, $empty, 0, false, $roleCtx);
                $seats[] = $empty;
                $available++;
            }
        }
        return [
            'mic_count' => $maxSeats,
            'total_seats' => $maxSeats,
            'occupied_seats' => $occupied,
            'available_seats' => $available,
            'seats_complete' => count($seats) === $maxSeats,
            'admin_user_ids' => $roleCtx['admin_user_ids'] ?? [],
            'seats' => $seats,
        ];
    }
}

if (!function_exists('api_cache_warm_seat_list')) {
    function api_cache_warm_seat_list(mysqli $conn, int $room_id): void
    {
        if (!function_exists('api_cache_key') || !function_exists('api_cache_set')) {
            @require_once __DIR__ . '/api_cache_helper.php';
        }
        if (!function_exists('room_seat_fetch_room_payload')) {
            require_once __DIR__ . '/room_seat_switch_helper.php';
        }
        $payload = [
            'status' => 'success',
            'message' => 'Seats data retrieved successfully',
            'data' => array_merge(['room_id' => $room_id], room_seat_fetch_room_payload($conn, $room_id)),
        ];
        api_cache_set(api_cache_key('seat_list', ['room' => $room_id]), $payload, 8);
    }
}

if (!function_exists('room_seat_notify_seats_refresh')) {
    function room_seat_notify_seats_refresh(int $room_id): void
    {
        if (!function_exists('ws_push_seats')) {
            @require_once __DIR__ . '/websocket_push_helper.php';
        }
        if (function_exists('ws_push_seats')) {
            ws_push_seats('seats:update', ['room_id' => $room_id], $room_id);
        }
    }
}

if (!function_exists('room_seat_notify_vacated')) {
    function room_seat_notify_vacated(int $room_id, int $user_id, int $seat_number, string $reason = 'user_left', array $extra = []): void
    {
        if (!function_exists('ws_push_seats')) {
            @require_once __DIR__ . '/websocket_push_helper.php';
        }
        if (!function_exists('ws_push_seats')) {
            return;
        }

        ws_push_seats('seat:vacated', array_merge([
            'room_id' => $room_id,
            'seat_number' => $seat_number,
            'user_id' => $user_id,
            'reason' => $reason,
        ], $extra), $room_id);
    }
}

if (!function_exists('room_seat_occupy')) {
    /**
     * Occupy or auto-switch via DB (serialized per user).
     *
     * @return array{ok:bool,message?:string,seat_number?:int,from_seat?:int,to_seat?:int,busy?:bool,superseded?:bool,already?:bool}
     */
    function room_seat_occupy(mysqli $conn, int $room_id, int $user_ref, int $seat_number, ?float $reqStarted = null, bool $withLock = true): array
    {
        $reqStarted = $reqStarted ?? room_seat_request_started();
        $locked = false;
        if ($withLock) {
            if (!room_seat_acquire_user_lock($conn, $user_ref)) {
                return ['ok' => false, 'message' => 'Seat action in progress, try again', 'busy' => true];
            }
            $locked = true;
        }

        try {
            if (room_seat_is_superseded($conn, $user_ref, $room_id, $reqStarted)) {
                return ['ok' => true, 'message' => 'Leave acknowledged', 'superseded' => true];
            }
            if (room_seat_was_recently_cleared($conn, $user_ref, $room_id)) {
                return ['ok' => true, 'message' => 'Leave acknowledged', 'superseded' => true];
            }

            $existing = room_seat_find_user_seat($conn, $room_id, $user_ref);
            if ($existing !== null) {
                if ($existing === $seat_number) {
                    if (function_exists('room_seat_mark_reconnect_burst_ids')) {
                        room_seat_mark_reconnect_burst_ids($conn, $user_ref, $room_id, 25);
                    }
                    return ['ok' => true, 'already' => true, 'seat_number' => $seat_number];
                }
                $sw = room_seat_switch($conn, $room_id, $user_ref, $seat_number, $existing, $reqStarted, false);
                if (!empty($sw['ok'])) {
                    $sw['seat_number'] = $seat_number;
                    if (function_exists('room_seat_mark_reconnect_burst_ids')) {
                        room_seat_mark_reconnect_burst_ids($conn, $user_ref, $room_id, 25);
                    }
                }
                return $sw;
            }

            if (!function_exists('room_mic_get_room_max_seats')) {
                require_once __DIR__ . '/room_mic_seat_helpers.php';
            }
            $maxSeat = room_mic_get_room_max_seats($conn, $room_id);
            if ($seat_number < 1 || $seat_number > $maxSeat) {
                return ['ok' => false, 'message' => 'Seat number must be between 1 and ' . $maxSeat];
            }

            $storeUserId = room_seat_resolve_store_id($conn, $user_ref);
            if ($storeUserId <= 0) {
                return ['ok' => false, 'message' => 'User not found'];
            }

            $seatStmt = $conn->prepare('SELECT is_occupied, is_reserved, user_id FROM room_seats WHERE room_id = ? AND seat_number = ? LIMIT 1');
            if (!$seatStmt) {
                return ['ok' => false, 'message' => 'Database error'];
            }
            $seatStmt->bind_param('ii', $room_id, $seat_number);
            $seatStmt->execute();
            $seatData = $seatStmt->get_result()->fetch_assoc();
            $seatStmt->close();
            if (!$seatData) {
                return ['ok' => false, 'message' => 'Seat not found'];
            }
            if (!empty($seatData['is_occupied'])) {
                return ['ok' => false, 'message' => 'Seat is already occupied'];
            }
            if (!empty($seatData['is_reserved'])) {
                return ['ok' => false, 'message' => 'This mic is locked', 'code' => 'seat_locked'];
            }

            room_seat_vacate_other_rooms($conn, $user_ref, $room_id);

            if (room_seat_is_superseded($conn, $user_ref, $room_id, $reqStarted)) {
                return ['ok' => true, 'message' => 'Leave acknowledged', 'superseded' => true];
            }

            $occupy = $conn->prepare('
                UPDATE room_seats
                SET user_id = ?, is_occupied = 1, receiving_value = 0, occupied_at = NOW(), updated_at = NOW()
                WHERE room_id = ? AND seat_number = ? AND COALESCE(is_occupied, 0) = 0
            ');
            if (!$occupy) {
                return ['ok' => false, 'message' => 'Database error'];
            }
            $occupy->bind_param('iii', $storeUserId, $room_id, $seat_number);
            $occupy->execute();
            if ($occupy->affected_rows <= 0) {
                $occupy->close();
                return ['ok' => false, 'message' => 'Seat is already occupied'];
            }
            $occupy->close();

            if (!function_exists('api_cache_room_seat_bust')) {
                @require_once __DIR__ . '/api_cache_helper.php';
            }
            if (function_exists('api_cache_room_seat_bust')) {
                api_cache_room_seat_bust($room_id);
            }

            room_seat_bump_revision($conn, $user_ref, $room_id);
            if (function_exists('room_seat_mark_reconnect_burst_ids')) {
                room_seat_mark_reconnect_burst_ids($conn, $user_ref, $room_id, 25);
            }

            return ['ok' => true, 'seat_number' => $seat_number, 'user_id' => $user_ref];
        } finally {
            if ($locked) {
                room_seat_release_user_lock($conn, $user_ref);
            }
        }
    }
}

if (!function_exists('room_seat_switch')) {
    /**
     * Move user from current seat to $to_seat (1-20). Atomic DB update.
     *
     * @return array{ok:bool,message?:string,from_seat?:int,to_seat?:int,user?:array,user_id?:int}
     */
    function room_seat_switch(mysqli $conn, int $room_id, int $user_ref, int $to_seat, ?int $from_seat = null, ?float $reqStarted = null, bool $withLock = true): array
    {
        if ($room_id <= 0 || $user_ref <= 0 || $to_seat < 1) {
            return ['ok' => false, 'message' => 'Invalid room_id, user_id, or seat_number'];
        }

        $reqStarted = $reqStarted ?? room_seat_request_started();
        $locked = false;
        if ($withLock) {
            if (!room_seat_acquire_user_lock($conn, $user_ref)) {
                return ['ok' => false, 'message' => 'Seat action in progress, try again', 'busy' => true];
            }
            $locked = true;
        }

        try {
            if (room_seat_is_superseded($conn, $user_ref, $room_id, $reqStarted)) {
                return ['ok' => true, 'message' => 'Leave acknowledged', 'superseded' => true];
            }
            if (room_seat_was_recently_cleared($conn, $user_ref, $room_id)) {
                return ['ok' => true, 'message' => 'Leave acknowledged', 'superseded' => true];
            }

        if (!function_exists('room_mic_get_room_max_seats')) {
            require_once __DIR__ . '/room_mic_seat_helpers.php';
        }
        $maxSeat = room_mic_get_room_max_seats($conn, $room_id);
        if ($to_seat > $maxSeat) {
            return ['ok' => false, 'message' => 'Seat number must be between 1 and ' . $maxSeat];
        }

        $seatRow = room_seat_find_user_seat_row($conn, $room_id, $user_ref);
        if (!$seatRow) {
            return ['ok' => false, 'message' => 'User is not seated in this room'];
        }

        $from_seat = (int) $seatRow['seat_number'];

        if ($from_seat === $to_seat) {
            return ['ok' => false, 'message' => 'You are already on this seat'];
        }

        if (!function_exists('daily_seat_flush_session')) {
            require_once __DIR__ . '/daily_seat_activity_helper.php';
        }
        daily_seat_flush_session($conn, (int) ($seatRow['user_id'] ?? $user_ref), $seatRow['occupied_at'] ?? null);

        $storedUserId = (int) ($seatRow['user_id'] ?? $user_ref);
        $carryReceiving = (float) ($seatRow['receiving_value'] ?? 0);
        $idCandidates = room_seat_user_id_candidates($conn, $user_ref);
        if ($storedUserId > 0 && !in_array($storedUserId, $idCandidates, true)) {
            $idCandidates[] = $storedUserId;
        }

        $targetStmt = $conn->prepare('
            SELECT seat_number, is_occupied, is_reserved, user_id
            FROM room_seats
            WHERE room_id = ? AND seat_number = ?
            LIMIT 1
        ');
        $targetStmt->bind_param('ii', $room_id, $to_seat);
        $targetStmt->execute();
        $target = $targetStmt->get_result()->fetch_assoc();
        $targetStmt->close();

        if (!$target) {
            return ['ok' => false, 'message' => 'Target seat not found'];
        }
        if (!empty($target['is_reserved']) && !in_array((int) $target['user_id'], $idCandidates, true)) {
            return ['ok' => false, 'message' => 'This mic is locked', 'code' => 'seat_locked'];
        }
        if (!empty($target['is_occupied']) && !in_array((int) $target['user_id'], $idCandidates, true)) {
            return ['ok' => false, 'message' => 'Seat is already occupied'];
        }

        $user = room_seat_get_user_row($conn, $user_ref);
        if (!$user) {
            return ['ok' => false, 'message' => 'User not found'];
        }

        $placeholders = implode(',', array_fill(0, count($idCandidates), '?'));

        $conn->begin_transaction();
        try {
            if (room_seat_is_superseded($conn, $user_ref, $room_id, $reqStarted)) {
                $conn->rollback();
                return ['ok' => true, 'message' => 'Leave acknowledged', 'superseded' => true];
            }

            $clearSql = "
                UPDATE room_seats
                SET is_occupied = 0, user_id = NULL, occupied_at = NULL, receiving_value = 0, updated_at = NOW()
                WHERE room_id = ? AND seat_number = ? AND user_id IN ($placeholders)
            ";
            $clear = $conn->prepare($clearSql);
            $types = 'ii' . str_repeat('i', count($idCandidates));
            $clearParams = array_merge([$room_id, $from_seat], $idCandidates);
            mysqli_stmt_bind($clear, $types, $clearParams);
            $clear->execute();
            if ($clear->affected_rows <= 0) {
                throw new RuntimeException('Failed to clear source seat');
            }
            $clear->close();

            $occupySql = "
                UPDATE room_seats
                SET user_id = ?, is_occupied = 1, occupied_at = NOW(), receiving_value = ?, updated_at = NOW()
                WHERE room_id = ? AND seat_number = ?
                  AND (COALESCE(is_occupied, 0) = 0 OR user_id IN ($placeholders))
            ";
            $occupy = $conn->prepare($occupySql);
            $occupyTypes = 'idii' . str_repeat('i', count($idCandidates));
            $occupyParams = array_merge([$storedUserId, $carryReceiving, $room_id, $to_seat], $idCandidates);
            mysqli_stmt_bind($occupy, $occupyTypes, $occupyParams);
            $occupy->execute();
            if ($occupy->affected_rows <= 0) {
                throw new RuntimeException('Failed to occupy target seat');
            }
            $occupy->close();

            $conn->commit();

            if (!function_exists('api_cache_room_seat_bust')) {
                @require_once __DIR__ . '/api_cache_helper.php';
            }
            if (function_exists('api_cache_room_seat_bust')) {
                api_cache_room_seat_bust($room_id);
            }

            room_seat_bump_revision($conn, $user_ref, $room_id);

            return [
                'ok' => true,
                'from_seat' => $from_seat,
                'to_seat' => $to_seat,
                'user_id' => $user_ref,
                'user' => $user,
                'receiving_value' => $carryReceiving,
            ];
        } catch (Throwable $e) {
            $conn->rollback();
            return ['ok' => false, 'message' => 'Seat switch failed: ' . $e->getMessage()];
        }
        } finally {
            if ($locked) {
                room_seat_release_user_lock($conn, $user_ref);
            }
        }
    }
}

if (!function_exists('room_seat_notify_switch')) {
    function room_seat_notify_switch(int $room_id, int $user_id, int $from_seat, int $to_seat, array $user = []): void
    {
        if (!function_exists('ws_push_seats')) {
            @require_once __DIR__ . '/websocket_push_helper.php';
        }
        if (!function_exists('ws_push_seats')) {
            return;
        }

        if (!function_exists('mobile_absolutize_url')) {
            @require_once __DIR__ . '/mobile_api_compat_helper.php';
        }
        $profile = $user['profile_url'] ?? null;
        if ($profile && function_exists('mobile_absolutize_url')) {
            $profile = mobile_absolutize_url($profile);
        }

        $uniqueId = (int) ($user['unique_user_id'] ?? 0);
        $internalId = (int) ($user['id'] ?? 0);
        $ids = room_seat_contract_ids($internalId, $uniqueId > 0 ? $uniqueId : ($user['unique_user_id'] ?? 0), $user_id);

        // One internal WS push. Worker already broadcasts seat:switched + seats:update.
        ws_push_seats('seat:switched', [
            'room_id' => $room_id,
            'user_id' => $ids['user_id'],
            'unique_user_id' => $ids['unique_user_id'],
            'username' => $user['username'] ?? '',
            'user_name' => $user['name'] ?? '',
            'profile_url' => $profile,
            'from_seat' => $from_seat,
            'to_seat' => $to_seat,
            'seat_number' => $to_seat,
            'reason' => 'switch',
        ], $room_id);
    }
}

if (!function_exists('room_seat_notify_kick')) {
    function room_seat_notify_kick(int $room_id, int $user_id, array $extra = []): void
    {
        if (function_exists('roomModerationNotifyRemoved')) {
            roomModerationNotifyRemoved($room_id, $user_id, 'kick', $extra);
            return;
        }
        if (!function_exists('ws_push_seats')) {
            @require_once __DIR__ . '/websocket_push_helper.php';
        }
        if (!function_exists('ws_push_seats')) {
            return;
        }

        $from_seat = $extra['from_seat'] ?? null;
        ws_push_seats('user:kicked', array_merge([
            'room_id' => $room_id,
            'user_id' => $user_id,
            'from_seat' => $from_seat,
            'action' => 'kick',
        ], $extra), $room_id);
    }
}
