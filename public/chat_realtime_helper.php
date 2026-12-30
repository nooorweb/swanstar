<?php
/**
 * Shared 1:1 chat delivery: presence, unread, WS broadcast, FCM.
 */

if (!function_exists('unique_id_display_fields') && is_file(__DIR__ . '/unique_id_history_helpers.php')) {
    require_once __DIR__ . '/unique_id_history_helpers.php';
}

if (!function_exists('chat_iso8601')) {
    function chat_iso8601(?string $mysqlDt = null): string
    {
        try {
            if ($mysqlDt !== null && trim($mysqlDt) !== '' && $mysqlDt !== '0000-00-00 00:00:00') {
                $dt = new DateTime($mysqlDt);
            } else {
                $dt = new DateTime('now');
            }
            $dt->setTimezone(new DateTimeZone('UTC'));
            return $dt->format('Y-m-d\TH:i:s\Z');
        } catch (Throwable $e) {
            return gmdate('Y-m-d\TH:i:s\Z');
        }
    }
}

if (!function_exists('chat_public_media_url')) {
    function chat_public_media_url(?string $path): string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return '';
        }
        if (stripos($path, 'http://') === 0 || stripos($path, 'https://') === 0) {
            return $path;
        }
        $base = rtrim((string) (getenv('APP_BASE_URL') ?: 'https://swanstarvoice.online/'), '/') . '/';
        return $base . ltrim($path, '/');
    }
}

if (!function_exists('chat_ensure_presence_table')) {
    function chat_ensure_presence_table(mysqli $conn): void
    {
        static $ready = false;
        if ($ready) {
            return;
        }
        @$conn->query("
            CREATE TABLE IF NOT EXISTS chat_presence (
                user_id INT NOT NULL PRIMARY KEY,
                is_online TINYINT(1) NOT NULL DEFAULT 0,
                status VARCHAR(16) NOT NULL DEFAULT 'offline',
                open_chatroom_id INT NULL DEFAULT NULL,
                last_seen DATETIME NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $ready = true;
    }
}

if (!function_exists('chat_presence_set')) {
    /**
     * @param int|null $openChatroomId pass null to leave unchanged; 0 to clear
     */
    function chat_presence_set(
        mysqli $conn,
        int $userId,
        ?bool $isOnline = null,
        ?string $status = null,
        $openChatroomId = null
    ): void {
        if ($userId <= 0) {
            return;
        }
        chat_ensure_presence_table($conn);
        $existing = chat_presence_get($conn, $userId) ?: [
            'is_online' => 0,
            'status' => 'offline',
            'open_chatroom_id' => null,
        ];

        $online = $isOnline === null ? (int) $existing['is_online'] : ($isOnline ? 1 : 0);
        $st = $status !== null && $status !== '' ? strtolower(trim($status)) : (string) $existing['status'];
        if (!in_array($st, ['online', 'offline', 'away', 'busy'], true)) {
            $st = $online ? 'online' : 'offline';
        }
        if ($isOnline === false) {
            $st = 'offline';
            $online = 0;
        } elseif ($isOnline === true && $st === 'offline') {
            $st = 'online';
        }

        $open = $existing['open_chatroom_id'];
        if ($openChatroomId === 0 || $openChatroomId === '0') {
            $open = null;
        } elseif ($openChatroomId !== null) {
            $open = (int) $openChatroomId > 0 ? (int) $openChatroomId : null;
        }

        if ($open === null) {
            $stmt = $conn->prepare("
                INSERT INTO chat_presence (user_id, is_online, status, open_chatroom_id, last_seen, updated_at)
                VALUES (?, ?, ?, NULL, NOW(), NOW())
                ON DUPLICATE KEY UPDATE
                    is_online = VALUES(is_online),
                    status = VALUES(status),
                    open_chatroom_id = NULL,
                    last_seen = NOW(),
                    updated_at = NOW()
            ");
            if (!$stmt) {
                return;
            }
            $stmt->bind_param('iis', $userId, $online, $st);
        } else {
            $openBind = (int) $open;
            $stmt = $conn->prepare("
                INSERT INTO chat_presence (user_id, is_online, status, open_chatroom_id, last_seen, updated_at)
                VALUES (?, ?, ?, ?, NOW(), NOW())
                ON DUPLICATE KEY UPDATE
                    is_online = VALUES(is_online),
                    status = VALUES(status),
                    open_chatroom_id = VALUES(open_chatroom_id),
                    last_seen = NOW(),
                    updated_at = NOW()
            ");
            if (!$stmt) {
                return;
            }
            $stmt->bind_param('iisi', $userId, $online, $st, $openBind);
        }
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('chat_presence_get')) {
    function chat_presence_get(mysqli $conn, int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        chat_ensure_presence_table($conn);
        $stmt = $conn->prepare(
            'SELECT user_id, is_online, status, open_chatroom_id, last_seen, updated_at
             FROM chat_presence WHERE user_id = ? LIMIT 1'
        );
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

if (!function_exists('chat_presence_viewing_ttl_seconds')) {
    /**
     * open_chatroom_id is only trusted while presence is freshly touched (WS ping / open chat).
     * Stale rows (app backgrounded/killed without clear) must NOT suppress FCM.
     */
    function chat_presence_viewing_ttl_seconds(): int
    {
        return 60;
    }
}

if (!function_exists('chat_presence_map')) {
    /** @param int[] $userIds @return array<int, array{is_online:bool,status:string}> */
    function chat_presence_map(mysqli $conn, array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), static function ($id) {
            return $id > 0;
        })));
        $out = [];
        foreach ($userIds as $id) {
            $out[$id] = ['is_online' => false, 'status' => 'offline'];
        }
        if ($userIds === []) {
            return $out;
        }
        chat_ensure_presence_table($conn);
        $placeholders = implode(',', array_fill(0, count($userIds), '?'));
        $types = str_repeat('i', count($userIds));
        $stmt = $conn->prepare("SELECT user_id, is_online, status FROM chat_presence WHERE user_id IN ($placeholders)");
        if (!$stmt) {
            return $out;
        }
        $stmt->bind_param($types, ...$userIds);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $uid = (int) $row['user_id'];
            $online = ((int) $row['is_online'] === 1) && strtolower((string) $row['status']) !== 'offline';
            $out[$uid] = [
                'is_online' => $online,
                'status' => $online ? (string) ($row['status'] ?: 'online') : 'offline',
            ];
        }
        $stmt->close();
        return $out;
    }
}

if (!function_exists('chat_is_viewing_chatroom')) {
    function chat_is_viewing_chatroom(mysqli $conn, int $userId, int $chatroomId): bool
    {
        if ($userId <= 0 || $chatroomId <= 0) {
            return false;
        }
        $row = chat_presence_get($conn, $userId);
        if (!$row) {
            return false;
        }
        $online = ((int) $row['is_online'] === 1) && strtolower((string) $row['status']) !== 'offline';
        if (!$online || (int) ($row['open_chatroom_id'] ?? 0) !== $chatroomId) {
            return false;
        }

        // Require a fresh heartbeat so background/killed clients still get FCM.
        $updatedAt = trim((string) ($row['updated_at'] ?? $row['last_seen'] ?? ''));
        if ($updatedAt === '' || $updatedAt === '0000-00-00 00:00:00') {
            return false;
        }
        try {
            $age = time() - (new DateTime($updatedAt))->getTimestamp();
        } catch (Throwable $e) {
            return false;
        }
        $ttl = chat_presence_viewing_ttl_seconds();
        if ($age < 0 || $age > $ttl) {
            // Best-effort: clear stale open-chat so future checks are cheap.
            if ($age > $ttl) {
                chat_presence_set($conn, $userId, null, null, 0);
            }
            return false;
        }
        return true;
    }
}

if (!function_exists('chat_ensure_chatrooms_table')) {
    /** Ensure chatrooms exists with ordered-pair uniqueness (user1_id < user2_id convention). */
    function chat_ensure_chatrooms_table(mysqli $conn): void
    {
        static $ready = false;
        if ($ready) {
            return;
        }
        $tbl = @$conn->query("SHOW TABLES LIKE 'chatrooms'");
        if (!$tbl || $tbl->num_rows === 0) {
            @$conn->query("
                CREATE TABLE IF NOT EXISTS chatrooms (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user1_id INT NOT NULL,
                    user2_id INT NOT NULL,
                    last_activity DATETIME NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY unique_pair (user1_id, user2_id),
                    INDEX idx_user1 (user1_id),
                    INDEX idx_user2 (user2_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        } else {
            $idx = @$conn->query("SHOW INDEX FROM chatrooms WHERE Key_name = 'unique_pair'");
            if (!$idx || $idx->num_rows === 0) {
                // Best-effort: only succeeds after duplicates are merged/cleaned.
                @$conn->query('ALTER TABLE chatrooms ADD UNIQUE KEY unique_pair (user1_id, user2_id)');
            }
        }
        $ready = true;
    }
}

if (!function_exists('chat_find_all_chatrooms_between')) {
    /**
     * All chatroom rows for an unordered pair across id / unique / history refs.
     * @return list<array{id:int,user1_id:int,user2_id:int}>
     */
    function chat_find_all_chatrooms_between(mysqli $conn, int $user1Id, int $user2Id): array
    {
        $user1Id = (int) $user1Id;
        $user2Id = (int) $user2Id;
        if ($user1Id <= 0 || $user2Id <= 0 || $user1Id === $user2Id) {
            return [];
        }
        if (!function_exists('chat_user_refs')) {
            require_once __DIR__ . '/diamond_return_helper.php';
        }
        $refs1 = chat_user_refs($conn, $user1Id);
        $refs2 = chat_user_refs($conn, $user2Id);
        if ($refs1 === []) {
            $refs1 = [$user1Id];
        }
        if ($refs2 === []) {
            $refs2 = [$user2Id];
        }
        $in1 = implode(',', array_map('intval', $refs1));
        $in2 = implode(',', array_map('intval', $refs2));
        if ($in1 === '' || $in2 === '') {
            return [];
        }
        $sql = "
            SELECT id, user1_id, user2_id
            FROM chatrooms
            WHERE (user1_id IN ($in1) AND user2_id IN ($in2))
               OR (user1_id IN ($in2) AND user2_id IN ($in1))
            ORDER BY id ASC
        ";
        $res = @$conn->query($sql);
        if (!$res) {
            return [];
        }
        $out = [];
        $seen = [];
        while ($row = $res->fetch_assoc()) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0 || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $out[] = [
                'id' => $id,
                'user1_id' => (int) ($row['user1_id'] ?? 0),
                'user2_id' => (int) ($row['user2_id'] ?? 0),
            ];
        }
        return $out;
    }
}

if (!function_exists('chat_merge_chatroom_twins')) {
    /**
     * Collapse duplicate 1:1 rooms for the same peers into one canonical row.
     * Prefers the oldest room that already has messages; migrates messages/hides.
     *
     * @param list<array{id:int,user1_id?:int,user2_id?:int}|int> $rooms
     */
    function chat_merge_chatroom_twins(mysqli $conn, array $rooms, int $canonUser1 = 0, int $canonUser2 = 0): int
    {
        $ids = [];
        foreach ($rooms as $r) {
            $id = is_array($r) ? (int) ($r['id'] ?? 0) : (int) $r;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        $ids = array_values($ids);
        if ($ids === []) {
            return 0;
        }
        if (count($ids) === 1) {
            $keeper = $ids[0];
            if ($canonUser1 > 0 && $canonUser2 > 0 && $canonUser1 !== $canonUser2) {
                $lo = min($canonUser1, $canonUser2);
                $hi = max($canonUser1, $canonUser2);
                $upd = $conn->prepare('UPDATE chatrooms SET user1_id = ?, user2_id = ? WHERE id = ?');
                if ($upd) {
                    $upd->bind_param('iii', $lo, $hi, $keeper);
                    $upd->execute();
                    $upd->close();
                }
            }
            return $keeper;
        }

        $deletedClause = chat_messages_has_column($conn, 'is_deleted')
            ? ' AND COALESCE(is_deleted, 0) = 0'
            : '';
        $bestId = 0;
        $bestScore = -1;
        foreach ($ids as $id) {
            $cnt = 0;
            $q = $conn->prepare("SELECT COUNT(*) AS c FROM chat_messages WHERE chatroom_id = ? {$deletedClause}");
            if ($q) {
                $q->bind_param('i', $id);
                $q->execute();
                $cnt = (int) ($q->get_result()->fetch_assoc()['c'] ?? 0);
                $q->close();
            }
            // Prefer rooms with messages; among those, oldest id (stable canonical).
            $score = ($cnt > 0 ? 1000000000 : 0) + (1000000000 - min($id, 999999999));
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestId = $id;
            }
        }
        $keeper = $bestId > 0 ? $bestId : min($ids);
        $others = array_values(array_filter($ids, static function ($id) use ($keeper) {
            return (int) $id !== (int) $keeper;
        }));

        if ($others !== []) {
            $inOthers = implode(',', array_map('intval', $others));
            @$conn->query("UPDATE chat_messages SET chatroom_id = {$keeper} WHERE chatroom_id IN ({$inOthers})");
            chat_ensure_hides_table($conn);
            @$conn->query("
                INSERT INTO chatroom_hides (user_id, chatroom_id, hidden_at)
                SELECT user_id, {$keeper}, hidden_at FROM chatroom_hides
                WHERE chatroom_id IN ({$inOthers})
                ON DUPLICATE KEY UPDATE hidden_at = VALUES(hidden_at)
            ");
            @$conn->query("DELETE FROM chatroom_hides WHERE chatroom_id IN ({$inOthers})");
            @$conn->query("DELETE FROM chatrooms WHERE id IN ({$inOthers})");
        }

        if ($canonUser1 > 0 && $canonUser2 > 0 && $canonUser1 !== $canonUser2) {
            $lo = min($canonUser1, $canonUser2);
            $hi = max($canonUser1, $canonUser2);
            $upd = $conn->prepare('UPDATE chatrooms SET user1_id = ?, user2_id = ? WHERE id = ?');
            if ($upd) {
                $upd->bind_param('iii', $lo, $hi, $keeper);
                $upd->execute();
                $upd->close();
            }
        }
        return $keeper;
    }
}

if (!function_exists('chat_get_or_create_chatroom')) {
    function chat_get_or_create_chatroom(mysqli $conn, int $user1Id, int $user2Id): int
    {
        $user1Id = (int) $user1Id;
        $user2Id = (int) $user2Id;
        if ($user1Id <= 0 || $user2Id <= 0 || $user1Id === $user2Id) {
            return 0;
        }
        if (!function_exists('gift_resolve_user_id')) {
            require_once __DIR__ . '/diamond_return_helper.php';
        }
        $r1 = gift_resolve_user_id($conn, $user1Id);
        $r2 = gift_resolve_user_id($conn, $user2Id);
        if ($r1 > 0) {
            $user1Id = $r1;
        }
        if ($r2 > 0) {
            $user2Id = $r2;
        }
        if ($user1Id <= 0 || $user2Id <= 0 || $user1Id === $user2Id) {
            return 0;
        }

        chat_ensure_chatrooms_table($conn);

        $existing = chat_find_all_chatrooms_between($conn, $user1Id, $user2Id);
        if ($existing !== []) {
            return chat_merge_chatroom_twins($conn, $existing, $user1Id, $user2Id);
        }

        // Never create new 1:1 rooms with Swan Star Admin / Assistant (system feeds are separate).
        if (chat_is_protected_system_peer($conn, $user1Id) || chat_is_protected_system_peer($conn, $user2Id)) {
            return 0;
        }

        $lo = min($user1Id, $user2Id);
        $hi = max($user1Id, $user2Id);
        $ins = $conn->prepare('INSERT INTO chatrooms (user1_id, user2_id, last_activity, created_at) VALUES (?, ?, NOW(), NOW())');
        if (!$ins) {
            return 0;
        }
        $ins->bind_param('ii', $lo, $hi);
        if (!$ins->execute()) {
            // Race or legacy duplicate — re-select + merge.
            $ins->close();
            $existing = chat_find_all_chatrooms_between($conn, $user1Id, $user2Id);
            if ($existing !== []) {
                return chat_merge_chatroom_twins($conn, $existing, $user1Id, $user2Id);
            }
            return 0;
        }
        $id = (int) $ins->insert_id;
        $ins->close();
        // Another concurrent insert may have created a twin under alternate refs.
        $existing = chat_find_all_chatrooms_between($conn, $user1Id, $user2Id);
        if (count($existing) > 1) {
            return chat_merge_chatroom_twins($conn, $existing, $user1Id, $user2Id);
        }
        return $id;
    }
}

if (!function_exists('chat_find_existing_chatroom')) {
    /** Lookup only — never inserts. Use before open-chat; create on first send_message. */
    function chat_find_existing_chatroom(mysqli $conn, int $user1Id, int $user2Id): int
    {
        $user1Id = (int) $user1Id;
        $user2Id = (int) $user2Id;
        if ($user1Id <= 0 || $user2Id <= 0 || $user1Id === $user2Id) {
            return 0;
        }
        if (!function_exists('gift_resolve_user_id')) {
            require_once __DIR__ . '/diamond_return_helper.php';
        }
        $r1 = gift_resolve_user_id($conn, $user1Id);
        $r2 = gift_resolve_user_id($conn, $user2Id);
        if ($r1 > 0) {
            $user1Id = $r1;
        }
        if ($r2 > 0) {
            $user2Id = $r2;
        }
        $rooms = chat_find_all_chatrooms_between($conn, $user1Id, $user2Id);
        if ($rooms === []) {
            return 0;
        }
        return chat_merge_chatroom_twins($conn, $rooms, $user1Id, $user2Id);
    }
}

if (!function_exists('chat_resolve_chatroom_for_user')) {
    /**
     * Resolve a 1:1 chatroom for history / receipts without requiring friendship.
     *
     * Accepts any of:
     * - chatrooms.id
     * - chat_conversations.id (inbox sometimes returns this as chatroom_id when no room row exists)
     * - other_user_id pair (recovers after twin-merge deleted a stale id)
     *
     * When messages exist for the pair but no chatrooms row, optionally heals by
     * creating the missing room ($allowCreateWhenMessagesExist).
     *
     * @return array{
     *   ok:bool,
     *   chatroom_id:int,
     *   user1_id:int,
     *   user2_id:int,
     *   other_user_id:int,
     *   healed?:bool,
     *   message?:string
     * }
     */
    function chat_resolve_chatroom_for_user(
        mysqli $conn,
        int $userId,
        int $chatroomOrConversationId = 0,
        int $otherUserId = 0,
        bool $allowCreateWhenMessagesExist = true
    ): array {
        $empty = [
            'ok' => false,
            'chatroom_id' => 0,
            'user1_id' => 0,
            'user2_id' => 0,
            'other_user_id' => 0,
            'message' => 'Chatroom not found',
        ];
        if (!function_exists('gift_resolve_user_id')) {
            require_once __DIR__ . '/diamond_return_helper.php';
        }
        $userId = (int) gift_resolve_user_id($conn, $userId);
        if ($otherUserId > 0) {
            $otherUserId = (int) gift_resolve_user_id($conn, $otherUserId);
        }
        if ($userId <= 0) {
            $empty['message'] = 'user_id is required';
            return $empty;
        }
        if ($otherUserId === $userId) {
            $empty['message'] = 'Cannot resolve chat with yourself';
            return $empty;
        }

        $refs = function_exists('chat_user_refs') ? chat_user_refs($conn, $userId) : [$userId];
        $refInts = array_values(array_unique(array_filter(array_map('intval', $refs))));
        if ($refInts === []) {
            $refInts = [$userId];
        }

        $pickOther = static function (int $u1, int $u2) use ($refInts): int {
            if (in_array($u1, $refInts, true) && !in_array($u2, $refInts, true)) {
                return $u2;
            }
            if (in_array($u2, $refInts, true) && !in_array($u1, $refInts, true)) {
                return $u1;
            }
            return 0;
        };

        $finish = static function (int $chatroomId, int $u1, int $u2, int $other, bool $healed = false) use ($empty): array {
            if ($chatroomId <= 0 || $u1 <= 0 || $u2 <= 0) {
                return $empty;
            }
            if ($other <= 0) {
                return $empty;
            }
            return [
                'ok' => true,
                'chatroom_id' => $chatroomId,
                'user1_id' => $u1,
                'user2_id' => $u2,
                'other_user_id' => $other,
                'healed' => $healed,
            ];
        };

        // 1) Prefer chatrooms.id when the viewer is a participant.
        if ($chatroomOrConversationId > 0) {
            $chk = $conn->prepare('SELECT id, user1_id, user2_id FROM chatrooms WHERE id = ? LIMIT 1');
            if ($chk) {
                $chk->bind_param('i', $chatroomOrConversationId);
                $chk->execute();
                $room = $chk->get_result()->fetch_assoc();
                $chk->close();
                if ($room) {
                    $u1 = (int) $room['user1_id'];
                    $u2 = (int) $room['user2_id'];
                    if (in_array($u1, $refInts, true) || in_array($u2, $refInts, true)) {
                        $other = $otherUserId > 0 ? $otherUserId : $pickOther($u1, $u2);
                        if ($other <= 0) {
                            $other = $pickOther($u1, $u2);
                        }
                        $resolved = $finish((int) $room['id'], $u1, $u2, $other);
                        if (!empty($resolved['ok'])) {
                            return $resolved;
                        }
                    }
                }
            }

            // 2) Accept chat_conversations.id (inbox may expose it as chatroom_id).
            $cq = $conn->prepare('SELECT user1_id, user2_id FROM chat_conversations WHERE id = ? LIMIT 1');
            if ($cq) {
                $cq->bind_param('i', $chatroomOrConversationId);
                $cq->execute();
                $cr = $cq->get_result()->fetch_assoc();
                $cq->close();
                if ($cr) {
                    $u1 = (int) $cr['user1_id'];
                    $u2 = (int) $cr['user2_id'];
                    if (in_array($u1, $refInts, true) || in_array($u2, $refInts, true)) {
                        if ($otherUserId <= 0) {
                            $otherUserId = $pickOther($u1, $u2);
                        }
                    }
                }
            }
        }

        // 3) Pair lookup (stale/deleted twin id, or conversation-only thread).
        if ($otherUserId > 0 && $otherUserId !== $userId) {
            $chatroomId = chat_find_existing_chatroom($conn, $userId, $otherUserId);
            $healed = false;
            if ($chatroomId <= 0 && $allowCreateWhenMessagesExist
                && function_exists('chat_inbox_has_real_message')
                && chat_inbox_has_real_message($conn, 0, $userId, $otherUserId)
            ) {
                $chatroomId = (int) chat_get_or_create_chatroom($conn, $userId, $otherUserId);
                $healed = $chatroomId > 0;
            }
            if ($chatroomId > 0) {
                $st = $conn->prepare('SELECT id, user1_id, user2_id FROM chatrooms WHERE id = ? LIMIT 1');
                if ($st) {
                    $st->bind_param('i', $chatroomId);
                    $st->execute();
                    $row = $st->get_result()->fetch_assoc();
                    $st->close();
                    if ($row) {
                        $resolved = $finish(
                            (int) $row['id'],
                            (int) $row['user1_id'],
                            (int) $row['user2_id'],
                            $otherUserId,
                            $healed
                        );
                        if (!empty($resolved['ok'])) {
                            return $resolved;
                        }
                    }
                }
                // Room id known but row missing mid-flight — still return pair for receipts.
                $lo = min($userId, $otherUserId);
                $hi = max($userId, $otherUserId);
                return [
                    'ok' => true,
                    'chatroom_id' => $chatroomId,
                    'user1_id' => $lo,
                    'user2_id' => $hi,
                    'other_user_id' => $otherUserId,
                    'healed' => $healed,
                ];
            }

            // Pair has history but no room (create blocked e.g. system peer) — still ok for read paths.
            if (function_exists('chat_inbox_has_real_message')
                && chat_inbox_has_real_message($conn, 0, $userId, $otherUserId)
            ) {
                $lo = min($userId, $otherUserId);
                $hi = max($userId, $otherUserId);
                return [
                    'ok' => true,
                    'chatroom_id' => 0,
                    'user1_id' => $lo,
                    'user2_id' => $hi,
                    'other_user_id' => $otherUserId,
                    'message' => 'Conversation exists without chatroom row',
                ];
            }
        }

        return $empty;
    }
}

if (!function_exists('chat_inbox_has_real_message')) {
    /**
     * True if the pair has at least one real chat_messages row (text/media/etc).
     * Empty open-chat rooms must not appear in inbox.
     */
    function chat_inbox_has_real_message(mysqli $conn, int $chatroomId = 0, int $user1Id = 0, int $user2Id = 0): bool
    {
        $deleted = ' AND COALESCE(is_deleted, 0) = 0';
        if ($chatroomId > 0) {
            $sql = "SELECT id FROM chat_messages WHERE chatroom_id = ? {$deleted} LIMIT 1";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param('i', $chatroomId);
                $stmt->execute();
                $ok = $stmt->get_result()->num_rows > 0;
                $stmt->close();
                if ($ok) {
                    return true;
                }
            }
        }
        if ($user1Id > 0 && $user2Id > 0 && $user1Id !== $user2Id) {
            $sql = "
                SELECT id FROM chat_messages
                WHERE ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?))
                {$deleted}
                LIMIT 1
            ";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param('iiii', $user1Id, $user2Id, $user2Id, $user1Id);
                $stmt->execute();
                $ok = $stmt->get_result()->num_rows > 0;
                $stmt->close();
                return $ok;
            }
        }
        return false;
    }
}

if (!function_exists('chat_bump_conversation')) {
    function chat_bump_conversation(mysqli $conn, int $senderId, int $receiverId, int $messageId, bool $incrementUnread): void
    {
        $user1 = min($senderId, $receiverId);
        $user2 = max($senderId, $receiverId);
        if ($user1 <= 0 || $user2 <= 0 || $messageId <= 0) {
            return;
        }
        // Do not surface Admin/Assistant as inbox DM conversations.
        if (chat_is_protected_system_peer($conn, $senderId) || chat_is_protected_system_peer($conn, $receiverId)) {
            return;
        }
        $u1unread = ($senderId === $user1) ? 0 : ($incrementUnread ? 1 : 0);
        $u2unread = ($senderId === $user2) ? 0 : ($incrementUnread ? 1 : 0);

        $stmt = $conn->prepare("
            INSERT INTO chat_conversations (user1_id, user2_id, last_message_id, last_message_at, user1_unread_count, user2_unread_count)
            VALUES (?, ?, ?, NOW(), ?, ?)
            ON DUPLICATE KEY UPDATE
                last_message_id = VALUES(last_message_id),
                last_message_at = NOW(),
                user1_unread_count = IF(? = user1_id, 0, user1_unread_count + ?),
                user2_unread_count = IF(? = user2_id, 0, user2_unread_count + ?)
        ");
        if (!$stmt) {
            return;
        }
        $inc = $incrementUnread ? 1 : 0;
        $stmt->bind_param('iiiiiiiii', $user1, $user2, $messageId, $u1unread, $u2unread, $senderId, $inc, $senderId, $inc);
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('chat_receipt_fields_from_row')) {
    /**
     * Normalize delivery/read receipt fields for API/WS payloads.
     * @param array<string,mixed> $row
     * @return array{delivery_status:string,is_delivered:int,is_read:int,delivered_at:?string,read_at:?string}
     */
    function chat_receipt_fields_from_row(array $row): array
    {
        $isReadFlag = !empty($row['is_read']);
        $status = strtolower(trim((string) ($row['delivery_status'] ?? '')));
        if (!in_array($status, ['sent', 'delivered', 'read'], true)) {
            $status = $isReadFlag ? 'read' : 'sent';
        }
        // Never present a downgrade vs is_read.
        if ($isReadFlag && $status !== 'read') {
            $status = 'read';
        }
        $deliveredAt = $row['delivered_at'] ?? null;
        $readAt = $row['read_at'] ?? null;
        if ($status === 'read' && ($deliveredAt === null || $deliveredAt === '')) {
            $deliveredAt = $readAt ?: ($row['created_at'] ?? null);
        }
        return [
            'delivery_status' => $status,
            'is_delivered' => in_array($status, ['delivered', 'read'], true) ? 1 : 0,
            'is_read' => ($status === 'read' || $isReadFlag) ? 1 : 0,
            'delivered_at' => ($deliveredAt !== null && $deliveredAt !== '')
                ? chat_iso8601((string) $deliveredAt)
                : null,
            'read_at' => ($readAt !== null && $readAt !== '')
                ? chat_iso8601((string) $readAt)
                : null,
        ];
    }
}

if (!function_exists('chat_attach_receipt_fields')) {
    /**
     * @param array<string,mixed> $payload
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    function chat_attach_receipt_fields(array $payload, array $row = []): array
    {
        $source = $row !== [] ? $row : $payload;
        return array_merge($payload, chat_receipt_fields_from_row($source));
    }
}

if (!function_exists('chat_mark_messages_delivered')) {
    /**
     * Mark messages as delivered (never downgrades read).
     * @param list<int> $messageIds empty = all undelivered from other→receiver in room/pair
     * @return array{message_ids:list<int>,delivered_at:?string,chatroom_id:int,sender_id:int}
     */
    function chat_mark_messages_delivered(
        mysqli $conn,
        int $receiverId,
        int $senderId,
        int $chatroomId = 0,
        array $messageIds = []
    ): array {
        $out = [
            'message_ids' => [],
            'delivered_at' => null,
            'chatroom_id' => $chatroomId,
            'sender_id' => $senderId,
        ];
        if ($receiverId <= 0 || $senderId <= 0) {
            return $out;
        }
        if ($chatroomId <= 0) {
            $chatroomId = chat_find_existing_chatroom($conn, $receiverId, $senderId);
            $out['chatroom_id'] = $chatroomId;
        }

        $table = chat_messages_table_name($conn);
        $hasDelivery = chat_messages_has_column($conn, 'delivery_status');
        $hasDeliveredAt = chat_messages_has_column($conn, 'delivered_at');
        $hasIsRead = chat_messages_has_column($conn, 'is_read');

        $ids = [];
        foreach ($messageIds as $mid) {
            $mid = (int) $mid;
            if ($mid > 0) {
                $ids[] = $mid;
            }
        }
        $ids = array_values(array_unique($ids));

        $where = 'receiver_id = ? AND sender_id = ?';
        $params = [$receiverId, $senderId];
        $types = 'ii';
        if ($chatroomId > 0 && chat_messages_has_column($conn, 'chatroom_id')) {
            $where .= ' AND (chatroom_id = ? OR chatroom_id IS NULL OR chatroom_id = 0)';
            $params[] = $chatroomId;
            $types .= 'i';
        }
        if ($ids !== []) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $where .= " AND id IN ($placeholders)";
            foreach ($ids as $mid) {
                $params[] = $mid;
                $types .= 'i';
            }
        }
        // Only upgrade sent → delivered; never touch read.
        if ($hasDelivery) {
            $where .= " AND (delivery_status = 'sent' OR delivery_status IS NULL OR delivery_status = '')";
        } elseif ($hasIsRead) {
            $where .= ' AND (is_read = 0 OR is_read IS NULL)';
        }
        if (chat_messages_has_column($conn, 'is_deleted')) {
            $where .= ' AND (is_deleted = 0 OR is_deleted IS NULL)';
        }

        $select = $conn->prepare("SELECT id FROM `{$table}` WHERE {$where}");
        if (!$select) {
            return $out;
        }
        $select->bind_param($types, ...$params);
        $select->execute();
        $res = $select->get_result();
        $toMark = [];
        while ($row = $res->fetch_assoc()) {
            $toMark[] = (int) $row['id'];
        }
        $select->close();
        if ($toMark === []) {
            return $out;
        }

        $now = date('Y-m-d H:i:s');
        $setParts = [];
        if ($hasDelivery) {
            $setParts[] = "delivery_status = 'delivered'";
        }
        if ($hasDeliveredAt) {
            $setParts[] = 'delivered_at = COALESCE(delivered_at, ?)';
        }
        if ($setParts === []) {
            // No receipt columns — nothing durable to store; still report ids for UI sync.
            $out['message_ids'] = $toMark;
            $out['delivered_at'] = chat_iso8601($now);
            return $out;
        }

        $placeholders = implode(',', array_fill(0, count($toMark), '?'));
        $sql = "UPDATE `{$table}` SET " . implode(', ', $setParts) . " WHERE id IN ($placeholders)";
        $upd = $conn->prepare($sql);
        if (!$upd) {
            return $out;
        }
        $bindTypes = '';
        $bindVals = [];
        if ($hasDeliveredAt) {
            $bindTypes .= 's';
            $bindVals[] = $now;
        }
        $bindTypes .= str_repeat('i', count($toMark));
        foreach ($toMark as $mid) {
            $bindVals[] = $mid;
        }
        $upd->bind_param($bindTypes, ...$bindVals);
        $upd->execute();
        $upd->close();

        $out['message_ids'] = $toMark;
        $out['delivered_at'] = chat_iso8601($now);
        return $out;
    }
}

if (!function_exists('chat_mark_messages_read')) {
    /**
     * Mark messages from other→reader as read (upgrades sent/delivered → read).
     * @return array{message_ids:list<int>,read_at:?string,chatroom_id:int,sender_id:int}
     */
    function chat_mark_messages_read(
        mysqli $conn,
        int $readerId,
        int $otherUserId,
        int $chatroomId = 0
    ): array {
        $out = [
            'message_ids' => [],
            'read_at' => null,
            'chatroom_id' => $chatroomId,
            'sender_id' => $otherUserId,
        ];
        if ($readerId <= 0 || $otherUserId <= 0) {
            return $out;
        }
        if ($chatroomId <= 0) {
            $chatroomId = chat_find_existing_chatroom($conn, $readerId, $otherUserId);
            $out['chatroom_id'] = $chatroomId;
        }

        $table = chat_messages_table_name($conn);
        $hasDelivery = chat_messages_has_column($conn, 'delivery_status');
        $hasDeliveredAt = chat_messages_has_column($conn, 'delivered_at');
        $hasReadAt = chat_messages_has_column($conn, 'read_at');
        $hasIsRead = chat_messages_has_column($conn, 'is_read');

        $readerRefs = function_exists('chat_user_refs') ? chat_user_refs($conn, $readerId) : [$readerId];
        $otherRefs = function_exists('chat_user_refs') ? chat_user_refs($conn, $otherUserId) : [$otherUserId];
        $readerRefs = array_values(array_unique(array_filter(array_map('intval', $readerRefs))));
        $otherRefs = array_values(array_unique(array_filter(array_map('intval', $otherRefs))));
        if ($readerRefs === []) $readerRefs = [$readerId];
        if ($otherRefs === []) $otherRefs = [$otherUserId];
        $rIn = implode(',', $readerRefs);
        $oIn = implode(',', $otherRefs);

        if ($chatroomId > 0) {
            $where = "((receiver_id IN ({$rIn}) AND sender_id IN ({$oIn})) OR (chatroom_id = " . (int) $chatroomId . " AND receiver_id IN ({$rIn})))";
        } else {
            $where = "(receiver_id IN ({$rIn}) AND sender_id IN ({$oIn}))";
        }

        $unreadConds = [];
        if ($hasIsRead) {
            $unreadConds[] = '(is_read = 0 OR is_read IS NULL)';
        }
        if ($hasDelivery) {
            $unreadConds[] = "(delivery_status IS NULL OR delivery_status = '' OR delivery_status IN ('sent','delivered'))";
        }
        if ($unreadConds === []) {
            return $out;
        }
        $where .= ' AND (' . implode(' OR ', $unreadConds) . ')';
        if (chat_messages_has_column($conn, 'is_deleted')) {
            $where .= ' AND (is_deleted = 0 OR is_deleted IS NULL)';
        }

        $res = @$conn->query("SELECT id FROM `{$table}` WHERE {$where}");
        if (!$res) {
            return $out;
        }
        $toMark = [];
        while ($row = $res->fetch_assoc()) {
            $toMark[] = (int) $row['id'];
        }

        $now = date('Y-m-d H:i:s');
        if ($toMark !== []) {
            $setParts = [];
            if ($hasIsRead) {
                $setParts[] = 'is_read = 1';
            }
            if ($hasDelivery) {
                $setParts[] = "delivery_status = 'read'";
            }
            if ($hasReadAt) {
                $setParts[] = 'read_at = COALESCE(read_at, ?)';
            }
            if ($hasDeliveredAt) {
                $setParts[] = 'delivered_at = COALESCE(delivered_at, ?)';
            }
            if ($setParts !== []) {
                $placeholders = implode(',', array_fill(0, count($toMark), '?'));
                $sql = "UPDATE `{$table}` SET " . implode(', ', $setParts) . " WHERE id IN ($placeholders)";
                $upd = $conn->prepare($sql);
                if ($upd) {
                    $bindTypes = '';
                    $bindVals = [];
                    if ($hasReadAt) {
                        $bindTypes .= 's';
                        $bindVals[] = $now;
                    }
                    if ($hasDeliveredAt) {
                        $bindTypes .= 's';
                        $bindVals[] = $now;
                    }
                    $bindTypes .= str_repeat('i', count($toMark));
                    foreach ($toMark as $mid) {
                        $bindVals[] = $mid;
                    }
                    $upd->bind_param($bindTypes, ...$bindVals);
                    $upd->execute();
                    $upd->close();
                }
            }
            $out['message_ids'] = $toMark;
            $out['read_at'] = chat_iso8601($now);
        }

        return $out;
    }
}

if (!function_exists('chat_push_receipt_to_sender')) {
    /**
     * Notify original sender via chat WS (HTTP path). Only targets sender_id.
     * @param array<string,mixed> $data
     */
    function chat_push_receipt_to_sender(string $event, int $senderId, array $data): bool
    {
        if ($senderId <= 0 || $event === '') {
            return false;
        }
        if (!is_file(__DIR__ . '/websocket_push_helper.php')) {
            return false;
        }
        require_once __DIR__ . '/websocket_push_helper.php';
        if (!function_exists('ws_push_chat')) {
            return false;
        }
        $payload = array_merge($data, [
            'sender_id' => $senderId,
            'notify_user_id' => $senderId,
            'deliver_to_user_id' => $senderId,
        ]);
        try {
            $ok = ws_push_chat($event, $payload);
            // Aliases for older clients
            if ($event === 'message:delivered') {
                ws_push_chat('message_delivered', $payload);
            } elseif ($event === 'message:read') {
                ws_push_chat('chat:messages_read', $payload);
            }
            return $ok;
        } catch (Throwable $e) {
            error_log('chat receipt push failed: ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('chat_reset_unread')) {
    /**
     * Clear unread + mark messages read. Returns receipt info for sender notify.
     * @return array{message_ids:list<int>,read_at:?string,chatroom_id:int,sender_id:int}
     */
    function chat_reset_unread(mysqli $conn, int $userId, int $otherUserId, int $chatroomId = 0): array
    {
        $empty = [
            'message_ids' => [],
            'read_at' => null,
            'chatroom_id' => $chatroomId,
            'sender_id' => $otherUserId,
        ];
        $user1 = min($userId, $otherUserId);
        $user2 = max($userId, $otherUserId);
        if ($user1 <= 0 || $user2 <= 0) {
            return $empty;
        }
        if (function_exists('chat_ensure_conversations_last_read_columns')) {
            chat_ensure_conversations_last_read_columns($conn);
        }
        $hasLastRead = function_exists('chat_conversations_has_column')
            && chat_conversations_has_column($conn, 'user1_last_read_at')
            && chat_conversations_has_column($conn, 'user2_last_read_at');

        if ($hasLastRead) {
            $stmt = $conn->prepare("
                UPDATE chat_conversations
                SET user1_unread_count = IF(user1_id = ?, 0, user1_unread_count),
                    user2_unread_count = IF(user2_id = ?, 0, user2_unread_count),
                    user1_last_read_at = IF(user1_id = ?, NOW(), user1_last_read_at),
                    user2_last_read_at = IF(user2_id = ?, NOW(), user2_last_read_at)
                WHERE user1_id = ? AND user2_id = ?
            ");
            if ($stmt) {
                $stmt->bind_param('iiiiii', $userId, $userId, $userId, $userId, $user1, $user2);
                $stmt->execute();
                $stmt->close();
            }
        } else {
            $stmt = $conn->prepare("
                UPDATE chat_conversations
                SET user1_unread_count = IF(user1_id = ?, 0, user1_unread_count),
                    user2_unread_count = IF(user2_id = ?, 0, user2_unread_count)
                WHERE user1_id = ? AND user2_id = ?
            ");
            if ($stmt) {
                $stmt->bind_param('iiii', $userId, $userId, $user1, $user2);
                $stmt->execute();
                $stmt->close();
            }
        }

        $receipt = chat_mark_messages_read($conn, $userId, $otherUserId, $chatroomId);

        if ($chatroomId <= 0) {
            $chatroomId = (int) ($receipt['chatroom_id'] ?? 0);
            if ($chatroomId <= 0) {
                $chatroomId = chat_find_existing_chatroom($conn, $userId, $otherUserId);
            }
        }
        if ($chatroomId > 0) {
            chat_presence_set($conn, $userId, null, null, $chatroomId);
        }
        $receipt['chatroom_id'] = $chatroomId;
        return $receipt;
    }
}

if (!function_exists('chat_sender_profile')) {
    /** @return array{id:int,name:string,username:string,profile_url:string,unique_user_id:string,new_id:string} */
    function chat_sender_profile(mysqli $conn, int $senderId): array
    {
        $out = ['id' => $senderId, 'name' => '', 'username' => '', 'profile_url' => '', 'unique_user_id' => (string) $senderId, 'new_id' => (string) $senderId];
        $stmt = $conn->prepare('SELECT id, username, name, profile_url, unique_user_id FROM users WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return $out;
        }
        $stmt->bind_param('i', $senderId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return $out;
        }
        $name = trim((string) ($row['name'] ?? ''));
        $username = trim((string) ($row['username'] ?? ''));
        if ($name === '') {
            $name = $username !== '' ? $username : 'Someone';
        }
        $rawUnique = trim((string) ($row['unique_user_id'] ?? ''));
        $uniqueUserId = (string) $row['id'];
        if (function_exists('unique_id_display_fields')) {
            $df = unique_id_display_fields((int) $row['id'], $rawUnique, $conn);
            $uniqueUserId = (string) ($df['unique_user_id'] ?? $row['id']);
        } elseif ($rawUnique !== '') {
            $uniqueUserId = $rawUnique;
        }
        return [
            'id' => (int) $row['id'],
            'unique_user_id' => $uniqueUserId,
            'new_id' => $uniqueUserId,
            'name' => $name,
            'username' => $username,
            'profile_url' => chat_public_media_url((string) ($row['profile_url'] ?? '')),
        ];
    }
}

if (!function_exists('chat_preview_text')) {
    function chat_preview_text(string $messageType, ?string $message): string
    {
        $type = strtolower(trim($messageType));
        if ($type === 'image' || $type === 'photo' || $type === 'file') {
            return 'Sent a photo';
        }
        if ($type === 'voice' || $type === 'audio') {
            return 'Sent a voice message';
        }
        $text = trim((string) $message);
        if ($text === '') {
            return 'New message';
        }
        if (strlen($text) > 100) {
            return substr($text, 0, 97) . '...';
        }
        return $text;
    }
}

if (!function_exists('chat_partner_ids')) {
    /** @return int[] */
    function chat_partner_ids(mysqli $conn, int $userId): array
    {
        $ids = [];
        $q1 = $conn->prepare('SELECT user1_id, user2_id FROM chatrooms WHERE user1_id = ? OR user2_id = ?');
        if ($q1) {
            $q1->bind_param('ii', $userId, $userId);
            $q1->execute();
            $res = $q1->get_result();
            while ($row = $res->fetch_assoc()) {
                $a = (int) $row['user1_id'];
                $b = (int) $row['user2_id'];
                $other = ($a === $userId) ? $b : $a;
                if ($other > 0) {
                    $ids[$other] = true;
                }
            }
            $q1->close();
        }
        $q2 = $conn->prepare('SELECT user1_id, user2_id FROM chat_conversations WHERE user1_id = ? OR user2_id = ?');
        if ($q2) {
            $q2->bind_param('ii', $userId, $userId);
            $q2->execute();
            $res = $q2->get_result();
            while ($row = $res->fetch_assoc()) {
                $a = (int) $row['user1_id'];
                $b = (int) $row['user2_id'];
                $other = ($a === $userId) ? $b : $a;
                if ($other > 0) {
                    $ids[$other] = true;
                }
            }
            $q2->close();
        }
        return array_map('intval', array_keys($ids));
    }
}

if (!function_exists('chat_build_message_payload')) {
    function chat_build_message_payload(
        int $messageId,
        int $chatroomId,
        int $senderId,
        int $receiverId,
        string $message,
        string $createdAt,
        array $sender = [],
        string $messageType = 'text',
        ?string $mediaUrl = null
    ): array {
        $payload = [
            'id' => $messageId,
            'message_id' => $messageId,
            'chatroom_id' => $chatroomId,
            'sender_id' => $senderId,
            'receiver_id' => $receiverId,
            'from_user_id' => $senderId,
            'to_user_id' => $receiverId,
            'message' => $message,
            'message_type' => $messageType,
            'created_at' => chat_iso8601($createdAt),
            'delivery_status' => 'sent',
            'is_delivered' => 0,
            'is_read' => 0,
            'delivered_at' => null,
            'read_at' => null,
        ];
        if ($sender !== []) {
            $payload['sender_name'] = (string) ($sender['name'] ?? '');
            $payload['sender_username'] = (string) ($sender['username'] ?? '');
            $payload['sender_profile_url'] = (string) ($sender['profile_url'] ?? '');
        }
        if ($mediaUrl) {
            $payload['media_url'] = chat_public_media_url($mediaUrl);
        }
        return chat_attach_receipt_fields($payload, $payload);
    }
}

if (!function_exists('chat_fcm_sender_type')) {
    /**
     * Map system peers to FCM type expected by Flutter (chat | admin | assistant).
     */
    function chat_fcm_sender_type(mysqli $conn, array $sender): string
    {
        $senderId = (int) ($sender['id'] ?? 0);
        $username = strtolower(trim((string) ($sender['username'] ?? '')));
        $name = strtolower(trim((string) ($sender['name'] ?? '')));

        $isAssistant = (
            $username === 'sukoon_star_assistant'
            || $username === 'shaheen_star_assistant'
            || strpos($name, 'sukoon star assistant') !== false
            || strpos($name, 'shaheen star assistant') !== false
        );
        $isAdmin = (
            $username === 'sukoon_star_admin'
            || $username === 'shaheen_star_admin'
            || strpos($name, 'sukoon star admin') !== false
            || strpos($name, 'shaheen star admin') !== false
        );

        if (!$isAssistant && !$isAdmin && $senderId > 0 && function_exists('chat_system_protected_user_ids')) {
            $protected = chat_system_protected_user_ids($conn);
            if (in_array($senderId, $protected, true)) {
                // Prefer assistant when username/name unknown but peer is protected system account.
                $isAssistant = true;
            }
        }

        if ($isAdmin) {
            return 'admin';
        }
        if ($isAssistant) {
            return 'assistant';
        }
        return 'chat';
    }
}

if (!function_exists('chat_notify_fcm')) {
    function chat_notify_fcm(
        mysqli $conn,
        int $receiverId,
        array $sender,
        int $chatroomId,
        string $messageType,
        ?string $message
    ): array {
        if ($receiverId <= 0) {
            return ['success' => false, 'sent' => false, 'message' => 'Invalid receiver'];
        }
        if (chat_is_viewing_chatroom($conn, $receiverId, $chatroomId)) {
            error_log("FCM skip: user {$receiverId} is viewing chatroom {$chatroomId}");
            return ['success' => true, 'sent' => false, 'message' => 'Receiver is in this chat'];
        }

        $fcmConfig = __DIR__ . '/fcm_config.php';
        if (is_file($fcmConfig)) {
            include_once $fcmConfig;
        }
        include_once __DIR__ . '/fcm_send_helper.php';
        if (!function_exists('send_fcm_to_user')) {
            error_log('FCM skip: send_fcm_to_user missing');
            return ['success' => false, 'sent' => false, 'message' => 'FCM helper missing'];
        }

        $pushType = chat_fcm_sender_type($conn, $sender);
        $title = (string) ($sender['name'] ?? '');
        if ($title === '') {
            $title = (string) ($sender['username'] ?? 'Someone');
        }
        if ($pushType === 'assistant' && (stripos($title, 'assistant') === false)) {
            $title = 'Swan Star Assistant';
        }
        $body = chat_preview_text($messageType, $message);
        $data = [
            'type' => $pushType,
            'sender_id' => (string) ($sender['id'] ?? ''),
            'chatroom_id' => (string) $chatroomId,
            'sender_name' => $title,
            'sender_username' => (string) ($sender['username'] ?? ''),
            'title' => $title,
            'body' => $body,
        ];
        $out = send_fcm_to_user($conn, $receiverId, $title, $body, $data);
        if (empty($out['sent'])) {
            error_log('FCM chat not sent to user ' . $receiverId . ': ' . ($out['message'] ?? 'unknown'));
        }
        return $out;
    }
}

if (!function_exists('chat_broadcast_saved_message')) {
    /**
     * Push message:new to receiver (and optional message:sent to sender) via chat WS.
     */
    function chat_broadcast_saved_message(array $payload, int $senderId, int $receiverId): bool
    {
        if (!is_file(__DIR__ . '/websocket_push_helper.php')) {
            return false;
        }
        require_once __DIR__ . '/websocket_push_helper.php';
        if (!function_exists('ws_push_chat')) {
            return false;
        }
        try {
            return ws_push_chat('message:new', $payload);
        } catch (Throwable $e) {
            error_log('chat WS broadcast failed: ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('chat_after_message_saved')) {
    /**
     * Unread + WS + FCM after a chat_messages row is stored.
     * @return array{payload:array,unread_incremented:bool,fcm:array,ws:bool}
     */
    function chat_after_message_saved(
        mysqli $conn,
        int $messageId,
        int $chatroomId,
        int $senderId,
        int $receiverId,
        string $message,
        string $messageType = 'text',
        ?string $mediaUrl = null,
        ?string $createdAt = null,
        bool $broadcastWs = true
    ): array {
        if ($chatroomId <= 0) {
            $chatroomId = chat_get_or_create_chatroom($conn, $senderId, $receiverId);
        }
        $viewing = chat_is_viewing_chatroom($conn, $receiverId, $chatroomId);
        chat_bump_conversation($conn, $senderId, $receiverId, $messageId, !$viewing);

        $tbl = @$conn->query("SHOW TABLES LIKE 'chatrooms'");
        if ($tbl && $tbl->num_rows > 0 && $chatroomId > 0) {
            $up = $conn->prepare('UPDATE chatrooms SET last_activity = NOW() WHERE id = ?');
            if ($up) {
                $up->bind_param('i', $chatroomId);
                $up->execute();
                $up->close();
            }
        }

        $sender = chat_sender_profile($conn, $senderId);
        $displayMessage = $message;
        if ($displayMessage === '' && in_array(strtolower($messageType), ['image', 'photo', 'voice', 'audio', 'file'], true)) {
            $displayMessage = chat_preview_text($messageType, $message);
        }
        $payload = chat_build_message_payload(
            $messageId,
            $chatroomId,
            $senderId,
            $receiverId,
            $displayMessage,
            $createdAt ?: date('Y-m-d H:i:s'),
            $sender,
            $messageType,
            $mediaUrl
        );
        $ws = false;
        if ($broadcastWs) {
            $ws = chat_broadcast_saved_message($payload, $senderId, $receiverId);
        }
        $fcm = chat_notify_fcm($conn, $receiverId, $sender, $chatroomId, $messageType, $message);
        return [
            'payload' => $payload,
            'unread_incremented' => !$viewing,
            'fcm' => $fcm,
            'ws' => $ws,
        ];
    }
}

if (!function_exists('chat_ensure_hides_table')) {
    function chat_ensure_hides_table(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        @$conn->query("
            CREATE TABLE IF NOT EXISTS chatroom_hides (
                user_id INT NOT NULL,
                chatroom_id INT NOT NULL,
                hidden_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (user_id, chatroom_id),
                KEY idx_chatroom_hides_room (chatroom_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $done = true;
    }
}

if (!function_exists('chat_resolve_user_row')) {
    function chat_resolve_user_row(mysqli $conn, int $ref): ?array
    {
        if ($ref <= 0) {
            return null;
        }
        $stmt = $conn->prepare('SELECT id, username, name, profile_url, unique_user_id FROM users WHERE id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $ref);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return $row;
            }
        }
        $stmt = $conn->prepare('SELECT id, username, name, profile_url, unique_user_id FROM users WHERE unique_user_id = ? LIMIT 1');
        if ($stmt) {
            $uidStr = (string) $ref;
            $stmt->bind_param('s', $uidStr);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return $row;
            }
        }
        return null;
    }
}

/**
 * Inbox-only: map any id/unique/history ref → canonical users.id (one peer key).
 * Does not change other chat/gift resolve paths.
 */
if (!function_exists('chat_inbox_canonical_peer_id')) {
    function chat_inbox_canonical_peer_id(mysqli $conn, int $ref): int
    {
        $ref = (int) $ref;
        if ($ref <= 0) {
            return 0;
        }
        if (is_file(__DIR__ . '/unique_id_history_helpers.php')) {
            require_once __DIR__ . '/unique_id_history_helpers.php';
            if (function_exists('unique_id_resolve_user_id')) {
                $resolved = (int) unique_id_resolve_user_id($conn, $ref);
                if ($resolved > 0) {
                    return $resolved;
                }
            }
        }
        $row = chat_resolve_user_row($conn, $ref);
        return (int) ($row['id'] ?? 0);
    }
}

if (!function_exists('chat_system_protected_user_ids')) {
    function chat_system_protected_user_ids(mysqli $conn): array
    {
        static $cached = null;
        if (is_array($cached)) {
            return $cached;
        }
        $ids = [];
        if (is_file(__DIR__ . '/cp_gift_flow_helper.php')) {
            require_once __DIR__ . '/cp_gift_flow_helper.php';
            if (function_exists('cp_gift_assistant_user_id')) {
                $aid = (int) cp_gift_assistant_user_id($conn);
                if ($aid > 0) {
                    $ids[$aid] = true;
                }
            }
        }
        // Match by username first (same as delete_conversation), then exact/system names.
        $res = @$conn->query("
            SELECT id FROM users
            WHERE LOWER(TRIM(username)) IN (
                    'sukoon_star_assistant','sukoon_star_admin',
                    'shaheen_star_admin','shaheen_star_assistant'
                )
               OR LOWER(TRIM(name)) IN (
                    'sukoon star assistant','sukoon star admin',
                    'shaheen star admin','shaheen star assistant'
                )
               OR LOWER(TRIM(name)) LIKE 'sukoon star admin%'
               OR LOWER(TRIM(name)) LIKE 'sukoon star assistant%'
               OR LOWER(TRIM(name)) LIKE 'shaheen star admin%'
               OR LOWER(TRIM(name)) LIKE 'shaheen star assistant%'
        ");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $id = (int) ($row['id'] ?? 0);
                if ($id > 0) {
                    $ids[$id] = true;
                }
            }
        }
        // Optional role table (if present): treat system Admin/Assistant roles as protected peers.
        $roleTbl = @$conn->query("SHOW TABLES LIKE 'user_roles'");
        if ($roleTbl && $roleTbl->num_rows > 0) {
            try {
                $roleRes = $conn->query("
                    SELECT DISTINCT ur.user_id AS id
                    FROM user_roles ur
                    INNER JOIN roles r ON r.id = ur.role_id
                    WHERE LOWER(TRIM(COALESCE(r.name, ''))) IN (
                        'sukoon star assistant', 'sukoon star admin',
                        'shaheen star assistant', 'shaheen star admin',
                        'system_assistant', 'system_admin'
                    )
                ");
                if ($roleRes) {
                    while ($row = $roleRes->fetch_assoc()) {
                        $id = (int) ($row['id'] ?? 0);
                        if ($id > 0) {
                            $ids[$id] = true;
                        }
                    }
                }
            } catch (Throwable $e) {
                // Schema differs — username/name match above is enough.
            }
        }
        $cached = array_map('intval', array_keys($ids));
        return $cached;
    }
}

if (!function_exists('chat_purge_system_peer_inbox')) {
    /**
     * Hide/remove Admin+Assistant 1:1 rows from inbox for all users.
     * System notices stay in get_user_messages.php (pinned Assistant), not DM list.
     *
     * @return array{protected_ids:int[],conversations_deleted:int,chatrooms_hidden:int,cp_noise_purged:int}
     */
    function chat_purge_system_peer_inbox(mysqli $conn): array
    {
        $out = [
            'protected_ids' => [],
            'conversations_deleted' => 0,
            'chatrooms_hidden' => 0,
            'cp_noise_purged' => 0,
        ];
        $ids = chat_system_protected_user_ids($conn);
        $out['protected_ids'] = $ids;
        if ($ids === []) {
            return $out;
        }
        $inList = implode(',', array_map('intval', $ids));

        $del = @$conn->query("
            DELETE FROM chat_conversations
            WHERE user1_id IN ($inList) OR user2_id IN ($inList)
        ");
        if ($del) {
            $out['conversations_deleted'] = (int) $conn->affected_rows;
        }

        chat_ensure_hides_table($conn);
        $rooms = @$conn->query("
            SELECT id, user1_id, user2_id
            FROM chatrooms
            WHERE user1_id IN ($inList) OR user2_id IN ($inList)
        ");
        if ($rooms) {
            $ins = $conn->prepare('
                INSERT INTO chatroom_hides (user_id, chatroom_id, hidden_at)
                VALUES (?, ?, NOW())
                ON DUPLICATE KEY UPDATE hidden_at = NOW()
            ');
            while ($row = $rooms->fetch_assoc()) {
                $rid = (int) ($row['id'] ?? 0);
                $u1 = (int) ($row['user1_id'] ?? 0);
                $u2 = (int) ($row['user2_id'] ?? 0);
                if ($rid <= 0) {
                    continue;
                }
                $humanIds = [];
                if ($u1 > 0 && !in_array($u1, $ids, true)) {
                    $humanIds[] = $u1;
                }
                if ($u2 > 0 && !in_array($u2, $ids, true)) {
                    $humanIds[] = $u2;
                }
                if ($ins) {
                    foreach ($humanIds as $hid) {
                        $ins->bind_param('ii', $hid, $rid);
                        if ($ins->execute()) {
                            $out['chatrooms_hidden']++;
                        }
                    }
                }
            }
            if ($ins) {
                $ins->close();
            }
        }

        if (is_file(__DIR__ . '/cp_gift_flow_helper.php')) {
            require_once __DIR__ . '/cp_gift_flow_helper.php';
            if (function_exists('cp_gift_purge_assistant_cp_history')) {
                $out['cp_noise_purged'] = (int) cp_gift_purge_assistant_cp_history($conn);
            }
        }

        return $out;
    }
}

if (!function_exists('chat_is_protected_system_peer')) {
    function chat_is_protected_system_peer(mysqli $conn, int $otherUserId): bool
    {
        if ($otherUserId <= 0) {
            return false;
        }
        $protected = chat_system_protected_user_ids($conn);
        if (in_array($otherUserId, $protected, true)) {
            return true;
        }
        $row = chat_resolve_user_row($conn, $otherUserId);
        if (!$row) {
            return false;
        }
        $id = (int) ($row['id'] ?? 0);
        if ($id > 0 && in_array($id, $protected, true)) {
            return true;
        }
        $uname = strtolower(trim((string) ($row['username'] ?? '')));
        $name = strtolower(trim((string) ($row['name'] ?? '')));
        foreach (['sukoon_star_admin', 'shaheen_star_admin', 'sukoon_star_assistant', 'shaheen_star_assistant'] as $u) {
            if ($uname === $u) {
                return true;
            }
        }
        if (strpos($name, 'sukoon star admin') !== false || strpos($name, 'sukoon star assistant') !== false) {
            return true;
        }
        return false;
    }
}

if (!function_exists('chat_dm_min_send_level')) {
    /** Minimum max(sending_level, wealth_level) required to send 1:1 DMs. */
    function chat_dm_min_send_level(): int
    {
        return 5;
    }
}

if (!function_exists('chat_dm_effective_send_level')) {
    /**
     * Effective send level for 1:1 DM gate: max(sending_level, wealth_level).
     */
    function chat_dm_effective_send_level(mysqli $conn, int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }

        $sending = 0;
        if (is_file(__DIR__ . '/user_level_helpers.php')) {
            require_once __DIR__ . '/user_level_helpers.php';
            if (function_exists('user_level_primary_display')) {
                $sending = (int) user_level_primary_display($conn, $userId);
            }
        }

        $wealth = 0;
        $stmt = $conn->prepare('SELECT COALESCE(wealth_level, 0) AS wealth_level FROM users WHERE id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $wealth = (int) ($row['wealth_level'] ?? 0);
        }

        return max($sending, $wealth);
    }
}

if (!function_exists('chat_can_send_dm_by_level')) {
    /**
     * Gate 1:1 user DM sends by level. Admin / Swan Star Assistant sessions are exempt.
     * Receiving, listing, and opening conversations are not affected (call only on send).
     *
     * @return array{ok:bool,message?:string,level?:int,exempt?:bool}
     */
    function chat_can_send_dm_by_level(mysqli $conn, int $senderId, int $receiverId = 0): array
    {
        if ($senderId <= 0) {
            return ['ok' => false, 'message' => 'Invalid sender'];
        }

        // Admin / Assistant (and system peers) — no level restriction either direction.
        if (chat_is_protected_system_peer($conn, $senderId)
            || ($receiverId > 0 && chat_is_protected_system_peer($conn, $receiverId))) {
            return ['ok' => true, 'exempt' => true];
        }

        // Active coin seller on either side: Wallet Message has no level gate.
        if ($receiverId > 0 && is_file(__DIR__ . '/coin_seller_helpers.php')) {
            require_once __DIR__ . '/coin_seller_helpers.php';
            if (function_exists('coin_seller_dm_bypass')
                && coin_seller_dm_bypass($conn, $senderId, $receiverId)) {
                return ['ok' => true, 'exempt' => true];
            }
        }

        $level = chat_dm_effective_send_level($conn, $senderId);
        $min = chat_dm_min_send_level();
        if ($level < $min) {
            return [
                'ok' => false,
                'message' => 'Sending level ' . $min . ' required',
                'level' => $level,
            ];
        }

        return ['ok' => true, 'level' => $level];
    }
}

if (!function_exists('chat_dedupe_chatroom_rows')) {
    /**
     * One inbox row per peer. Collapses duplicate chatrooms / conversations
     * from id vs unique_user_id twin pairs.
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    function chat_dedupe_chatroom_rows(array $rows, ?mysqli $conn = null): array
    {
        $activityTs = static function (array $row): int {
            foreach (['last_activity', 'last_message_time', 'last_message_at', 'last_message_created_at'] as $k) {
                if (!empty($row[$k])) {
                    $t = strtotime((string) $row[$k]);
                    if ($t) {
                        return $t;
                    }
                }
            }
            return 0;
        };

        $previewScore = static function (array $row): int {
            $msg = trim((string) ($row['last_message'] ?? ''));
            if ($msg !== '') {
                return 2;
            }
            if (!empty($row['last_message_detail']) || !empty($row['last_message_time']) || !empty($row['last_message_at'])) {
                return 1;
            }
            return 0;
        };

        $better = static function (array $a, array $b) use ($activityTs, $previewScore): bool {
            $pa = $previewScore($a);
            $pb = $previewScore($b);
            if ($pa !== $pb) {
                return $pa > $pb;
            }
            return $activityTs($a) >= $activityTs($b);
        };

        $canon = static function (mysqli $conn, int $ref): int {
            if ($ref <= 0) {
                return 0;
            }
            if (function_exists('chat_inbox_canonical_peer_id')) {
                $c = (int) chat_inbox_canonical_peer_id($conn, $ref);
                if ($c > 0) {
                    return $c;
                }
            }
            if (function_exists('gift_resolve_user_id')) {
                $c = (int) gift_resolve_user_id($conn, $ref);
                if ($c > 0) {
                    return $c;
                }
            }
            if (function_exists('chat_user_refs')) {
                $refs = chat_user_refs($conn, $ref);
                $refs = array_values(array_filter(array_map('intval', $refs)));
                if ($refs !== []) {
                    return min($refs);
                }
            }
            return $ref;
        };

        $peerKey = static function (mysqli $conn, int $oid) use ($canon): string {
            if ($oid <= 0) {
                return '';
            }
            $oids = [$oid, $canon($conn, $oid)];
            if (function_exists('chat_user_refs')) {
                foreach (chat_user_refs($conn, $oid) as $r) {
                    $oids[] = (int) $r;
                }
            }
            $oids = array_values(array_unique(array_filter(array_map('intval', $oids))));
            if ($oids === []) {
                return 'u:' . $oid;
            }
            // Stable key across id ↔ unique_user_id
            return 'u:' . min($oids);
        };

        $byRoom = [];
        foreach ($rows as $row) {
            $rid = (int) ($row['id'] ?? $row['chatroom_id'] ?? $row['conversation_id'] ?? 0);
            if ($rid <= 0) {
                // Still keep rows without room id keyed later by peer
                $rid = 'x' . count($byRoom) . '_' . (int) ($row['other_user_id'] ?? 0);
            }
            $keyRoom = (string) $rid;
            if (!isset($byRoom[$keyRoom]) || $better($row, $byRoom[$keyRoom])) {
                $byRoom[$keyRoom] = $row;
            }
        }

        $byPeer = [];
        foreach ($byRoom as $row) {
            $oid = (int) ($row['other_user_id'] ?? $row['other_user']['user_id'] ?? 0);
            $u1 = (int) ($row['user1_id'] ?? 0);
            $u2 = (int) ($row['user2_id'] ?? 0);
            $key = '';

            if ($conn instanceof mysqli) {
                if ($oid > 0) {
                    $oid = $canon($conn, $oid);
                }
                $c1 = $u1 > 0 ? $canon($conn, $u1) : 0;
                $c2 = $u2 > 0 ? $canon($conn, $u2) : 0;
                if ($c1 > 0 && $c2 > 0 && $c1 !== $c2) {
                    $key = 'p:' . min($c1, $c2) . ':' . max($c1, $c2);
                } elseif ($oid > 0) {
                    $key = $peerKey($conn, $oid);
                }
                $row['other_user_id'] = $oid;
                if (isset($row['other_user']) && is_array($row['other_user'])) {
                    $row['other_user']['user_id'] = $oid;
                }
                if ($oid > 0) {
                    $rawU = trim((string) ($row['unique_user_id'] ?? $row['other_user']['unique_user_id'] ?? ''));
                    $displayU = (string) $oid;
                    if (function_exists('unique_id_display_fields') && $conn instanceof mysqli) {
                        $df = unique_id_display_fields($oid, $rawU, $conn);
                        $displayU = (string) ($df['unique_user_id'] ?? $oid);
                    } elseif ($rawU !== '') {
                        $displayU = $rawU;
                    }
                    $row['unique_user_id'] = $displayU;
                    $row['new_id'] = $displayU;
                    $row['other_user_unique_user_id'] = $displayU;
                    if (isset($row['other_user']) && is_array($row['other_user'])) {
                        $row['other_user']['unique_user_id'] = $displayU;
                        $row['other_user']['new_id'] = $displayU;
                    }
                }
                // Fallback: same display identity (catches unresolved id/unique twins)
                if ($key === '' || str_starts_with($key, 'r:')) {
                    $name = strtolower(trim((string) ($row['other_user_name'] ?? $row['other_user_username'] ?? '')));
                    $prof = (string) ($row['other_user_profile'] ?? $row['other_user_profile_url'] ?? '');
                    if ($prof === '' && isset($row['other_user']['profile_url'])) {
                        $prof = (string) $row['other_user']['profile_url'];
                    }
                    $profBase = strtolower(basename(parse_url($prof, PHP_URL_PATH) ?: $prof));
                    if ($name !== '' && $profBase !== '' && $profBase !== '/' && $profBase !== '.') {
                        $key = 'n:' . md5($name . '|' . $profBase);
                    }
                }
            }

            if ($key === '') {
                $key = $oid > 0 ? ('u:' . $oid) : ('r:' . (int) ($row['id'] ?? $row['chatroom_id'] ?? 0));
            }

            if (!isset($byPeer[$key]) || $better($row, $byPeer[$key])) {
                $byPeer[$key] = $row;
            }
        }

        $out = array_values($byPeer);
        usort($out, static function ($a, $b) use ($activityTs) {
            return $activityTs($b) <=> $activityTs($a);
        });
        return $out;
    }
}

if (!function_exists('chat_hide_chatroom_for_user')) {
    /** @return array{ok:bool,message:string,protected?:bool} */
    function chat_hide_chatroom_for_user(mysqli $conn, int $userId, int $chatroomId): array
    {
        chat_ensure_hides_table($conn);
        if ($userId <= 0 || $chatroomId <= 0) {
            return ['ok' => false, 'message' => 'user_id and chatroom_id are required'];
        }
        if (function_exists('gift_resolve_user_id')) {
            $userId = gift_resolve_user_id($conn, $userId);
        }
        $stmt = $conn->prepare('SELECT id, user1_id, user2_id FROM chatrooms WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Database error'];
        }
        $stmt->bind_param('i', $chatroomId);
        $stmt->execute();
        $room = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$room) {
            return ['ok' => false, 'message' => 'Chat session not found'];
        }
        $u1 = (int) $room['user1_id'];
        $u2 = (int) $room['user2_id'];
        $refs = function_exists('chat_user_refs') ? chat_user_refs($conn, $userId) : [$userId];
        $refInts = array_map('intval', $refs);
        $isMember = in_array($u1, $refInts, true) || in_array($u2, $refInts, true);
        if (!$isMember) {
            return ['ok' => false, 'message' => 'Not allowed to delete this chat'];
        }
        $otherRef = in_array($u1, $refInts, true) ? $u2 : $u1;
        $otherRow = chat_resolve_user_row($conn, $otherRef);
        $otherId = (int) ($otherRow['id'] ?? $otherRef);
        if (chat_is_protected_system_peer($conn, $otherId)) {
            return ['ok' => false, 'message' => 'Admin and Assistant chats cannot be deleted', 'protected' => true];
        }
        $ins = $conn->prepare('INSERT INTO chatroom_hides (user_id, chatroom_id, hidden_at) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE hidden_at = NOW()');
        if (!$ins) {
            return ['ok' => false, 'message' => 'Database error'];
        }
        $ins->bind_param('ii', $userId, $chatroomId);
        $ok = $ins->execute();
        $ins->close();
        return $ok
            ? ['ok' => true, 'message' => 'Chat session deleted']
            : ['ok' => false, 'message' => 'Failed to delete chat session'];
    }
}

if (!function_exists('chat_find_chatroom_id_between')) {
    function chat_find_chatroom_id_between(mysqli $conn, int $userA, int $userB): int
    {
        if ($userA <= 0 || $userB <= 0) {
            return 0;
        }
        if (!function_exists('gift_resolve_user_id')) {
            require_once __DIR__ . '/diamond_return_helper.php';
        }
        $r1 = gift_resolve_user_id($conn, $userA);
        $r2 = gift_resolve_user_id($conn, $userB);
        if ($r1 > 0) {
            $userA = $r1;
        }
        if ($r2 > 0) {
            $userB = $r2;
        }
        $rooms = chat_find_all_chatrooms_between($conn, $userA, $userB);
        if ($rooms === []) {
            return 0;
        }
        return chat_merge_chatroom_twins($conn, $rooms, $userA, $userB);
    }
}

if (!function_exists('chat_hide_conversation_for_user')) {
    /**
     * Hide 1:1 chat for this user only (by chatroom id and/or other_user_id).
     * @return array{ok:bool,message:string,protected?:bool,chatroom_id?:int}
     */
    function chat_hide_conversation_for_user(
        mysqli $conn,
        int $userId,
        int $otherUserId = 0,
        int $conversationOrChatroomId = 0
    ): array {
        chat_ensure_hides_table($conn);
        if (function_exists('gift_resolve_user_id')) {
            require_once __DIR__ . '/diamond_return_helper.php';
            $userId = gift_resolve_user_id($conn, $userId);
            if ($otherUserId > 0) {
                $otherUserId = gift_resolve_user_id($conn, $otherUserId);
            }
        }
        if ($userId <= 0) {
            return ['ok' => false, 'message' => 'user_id is required'];
        }

        $chatroomId = 0;
        if ($conversationOrChatroomId > 0) {
            // Prefer chatrooms.id; also accept chat_conversations.id → resolve pair → chatroom
            $chk = $conn->prepare('SELECT id, user1_id, user2_id FROM chatrooms WHERE id = ? LIMIT 1');
            if ($chk) {
                $chk->bind_param('i', $conversationOrChatroomId);
                $chk->execute();
                $room = $chk->get_result()->fetch_assoc();
                $chk->close();
                if ($room) {
                    $chatroomId = (int) $room['id'];
                    if ($otherUserId <= 0) {
                        $u1 = (int) $room['user1_id'];
                        $u2 = (int) $room['user2_id'];
                        $refs = function_exists('chat_user_refs') ? chat_user_refs($conn, $userId) : [$userId];
                        $refInts = array_map('intval', $refs);
                        $otherUserId = in_array($u1, $refInts, true) ? $u2 : $u1;
                        $otherRow = chat_resolve_user_row($conn, $otherUserId);
                        $otherUserId = (int) ($otherRow['id'] ?? $otherUserId);
                    }
                }
            }
            if ($chatroomId <= 0) {
                $cq = $conn->prepare('SELECT user1_id, user2_id FROM chat_conversations WHERE id = ? LIMIT 1');
                if ($cq) {
                    $cq->bind_param('i', $conversationOrChatroomId);
                    $cq->execute();
                    $cr = $cq->get_result()->fetch_assoc();
                    $cq->close();
                    if ($cr) {
                        $u1 = (int) $cr['user1_id'];
                        $u2 = (int) $cr['user2_id'];
                        $refs = function_exists('chat_user_refs') ? chat_user_refs($conn, $userId) : [$userId];
                        $refInts = array_map('intval', $refs);
                        if (!in_array($u1, $refInts, true) && !in_array($u2, $refInts, true)) {
                            return ['ok' => false, 'message' => 'Not owner of this conversation'];
                        }
                        if ($otherUserId <= 0) {
                            $otherUserId = in_array($u1, $refInts, true) ? $u2 : $u1;
                        }
                        $chatroomId = chat_find_chatroom_id_between($conn, $userId, $otherUserId);
                    }
                }
            }
        }

        if ($chatroomId <= 0 && $otherUserId > 0) {
            $chatroomId = chat_find_chatroom_id_between($conn, $userId, $otherUserId);
        }

        if ($otherUserId <= 0 && $chatroomId <= 0) {
            return ['ok' => false, 'message' => 'other_user_id or conversation_id is required'];
        }
        if ($otherUserId > 0 && chat_is_protected_system_peer($conn, $otherUserId)) {
            return ['ok' => false, 'message' => 'Admin and Assistant chats cannot be deleted', 'protected' => true];
        }
        if ($chatroomId <= 0) {
            // Do not create empty rooms just to hide — nothing to hide.
            return ['ok' => false, 'message' => 'Chat session not found'];
        }
        if ($chatroomId <= 0) {
            return ['ok' => false, 'message' => 'Chat session not found'];
        }

        $result = chat_hide_chatroom_for_user($conn, $userId, $chatroomId);
        if (!empty($result['ok'])) {
            $result['chatroom_id'] = $chatroomId;
        }
        return $result;
    }
}

if (!function_exists('chat_user_has_hidden_chatroom')) {
    function chat_user_has_hidden_chatroom(mysqli $conn, int $userId, int $chatroomId): bool
    {
        if ($userId <= 0 || $chatroomId <= 0) {
            return false;
        }
        chat_ensure_hides_table($conn);
        // A deleted inbox row only hides history up to deletion, not later messages.
        $stmt = $conn->prepare('
            SELECT 1 FROM chatroom_hides h
            WHERE h.user_id = ? AND h.chatroom_id = ?
              AND NOT EXISTS (
                  SELECT 1 FROM chat_messages m
                  WHERE m.chatroom_id = h.chatroom_id AND m.created_at > h.hidden_at
                    AND COALESCE(m.is_deleted, 0) = 0
              )
            LIMIT 1
        ');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ii', $userId, $chatroomId);
        $stmt->execute();
        $ok = $stmt->get_result()->fetch_assoc() !== null;
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('chat_messages_table_name')) {
    function chat_messages_table_name(mysqli $conn): string
    {
        static $table = null;
        if ($table !== null) {
            return $table;
        }
        $r = $conn->query("SHOW TABLES LIKE 'messages'");
        $table = ($r && $r->num_rows > 0) ? 'messages' : 'chat_messages';
        return $table;
    }
}

if (!function_exists('chat_messages_has_column')) {
    function chat_messages_has_column(mysqli $conn, string $column): bool
    {
        static $cache = [];
        $table = chat_messages_table_name($conn);
        $key = $table . '.' . $column;
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }
        $col = $conn->query(
            'SHOW COLUMNS FROM `' . $table . '` LIKE \'' . $conn->real_escape_string($column) . '\''
        );
        $cache[$key] = $col && $col->num_rows > 0;
        return $cache[$key];
    }
}

if (!function_exists('chat_conversations_has_column')) {
    function chat_conversations_has_column(mysqli $conn, string $column): bool
    {
        static $cache = [];
        $key = 'chat_conversations.' . $column;
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }
        $col = @$conn->query(
            "SHOW COLUMNS FROM `chat_conversations` LIKE '" . $conn->real_escape_string($column) . "'"
        );
        $cache[$key] = ($col && $col->num_rows > 0);
        return $cache[$key];
    }
}

if (!function_exists('chat_ensure_conversations_last_read_columns')) {
    function chat_ensure_conversations_last_read_columns(mysqli $conn): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;
        if (!chat_conversations_has_column($conn, 'user1_last_read_at')) {
            @$conn->query("ALTER TABLE `chat_conversations` ADD COLUMN `user1_last_read_at` TIMESTAMP NULL DEFAULT NULL AFTER `user2_unread_count`");
        }
        if (!chat_conversations_has_column($conn, 'user2_last_read_at')) {
            @$conn->query("ALTER TABLE `chat_conversations` ADD COLUMN `user2_last_read_at` TIMESTAMP NULL DEFAULT NULL AFTER `user1_last_read_at`");
        }
    }
}


if (!function_exists('chat_cleanup_empty_and_duplicate_sessions')) {
    /**
     * One-shot / migration: delete empty chatrooms and merge twin peer rooms + conversations.
     * @return array{empty_chatrooms_deleted:int,twin_groups_merged:int,empty_conversations_deleted:int,unique_pair_ok:bool}
     */
    function chat_cleanup_empty_and_duplicate_sessions(mysqli $conn): array
    {
        $out = [
            'empty_chatrooms_deleted' => 0,
            'twin_groups_merged' => 0,
            'empty_conversations_deleted' => 0,
            'unique_pair_ok' => false,
        ];
        chat_ensure_chatrooms_table($conn);
        $deletedClause = chat_messages_has_column($conn, 'is_deleted')
            ? ' AND COALESCE(m.is_deleted, 0) = 0'
            : '';

        // Empty rooms: no non-deleted messages on chatroom_id and none on the pair.
        $empty = @$conn->query("
            SELECT cr.id, cr.user1_id, cr.user2_id
            FROM chatrooms cr
            WHERE NOT EXISTS (
                SELECT 1 FROM chat_messages m
                WHERE m.chatroom_id = cr.id {$deletedClause}
            )
            AND NOT EXISTS (
                SELECT 1 FROM chat_messages m
                WHERE ((m.sender_id = cr.user1_id AND m.receiver_id = cr.user2_id)
                    OR (m.sender_id = cr.user2_id AND m.receiver_id = cr.user1_id))
                {$deletedClause}
            )
        ");
        if ($empty) {
            $ids = [];
            while ($row = $empty->fetch_assoc()) {
                $id = (int) ($row['id'] ?? 0);
                if ($id > 0) {
                    $ids[] = $id;
                }
            }
            if ($ids !== []) {
                $inList = implode(',', $ids);
                chat_ensure_hides_table($conn);
                @$conn->query("DELETE FROM chatroom_hides WHERE chatroom_id IN ($inList)");
                if (@$conn->query("DELETE FROM chatrooms WHERE id IN ($inList)")) {
                    $out['empty_chatrooms_deleted'] = (int) $conn->affected_rows;
                }
            }
        }

        // Merge twin rooms by canonical peer pair.
        $all = @$conn->query('SELECT id, user1_id, user2_id FROM chatrooms ORDER BY id ASC');
        if ($all) {
            $groups = [];
            while ($row = $all->fetch_assoc()) {
                $u1 = (int) ($row['user1_id'] ?? 0);
                $u2 = (int) ($row['user2_id'] ?? 0);
                $c1 = function_exists('chat_inbox_canonical_peer_id')
                    ? chat_inbox_canonical_peer_id($conn, $u1) : $u1;
                $c2 = function_exists('chat_inbox_canonical_peer_id')
                    ? chat_inbox_canonical_peer_id($conn, $u2) : $u2;
                if ($c1 <= 0) {
                    $c1 = $u1;
                }
                if ($c2 <= 0) {
                    $c2 = $u2;
                }
                if ($c1 <= 0 || $c2 <= 0 || $c1 === $c2) {
                    continue;
                }
                $key = min($c1, $c2) . ':' . max($c1, $c2);
                $groups[$key][] = [
                    'id' => (int) $row['id'],
                    'user1_id' => $u1,
                    'user2_id' => $u2,
                    'c1' => $c1,
                    'c2' => $c2,
                ];
            }
            foreach ($groups as $key => $rooms) {
                if (count($rooms) < 2) {
                    // Still normalize single room to canonical ids.
                    $r = $rooms[0];
                    chat_merge_chatroom_twins($conn, [$r], (int) $r['c1'], (int) $r['c2']);
                    continue;
                }
                $parts = explode(':', $key);
                chat_merge_chatroom_twins($conn, $rooms, (int) $parts[0], (int) $parts[1]);
                $out['twin_groups_merged']++;
            }
        }

        // Empty conversations (no last_message).
        $delConv = @$conn->query('DELETE FROM chat_conversations WHERE last_message_id IS NULL');
        if ($delConv) {
            $out['empty_conversations_deleted'] = (int) $conn->affected_rows;
        }

        // Merge twin chat_conversations rows (id vs unique / swapped order).
        $convTbl = @$conn->query("SHOW TABLES LIKE 'chat_conversations'");
        if ($convTbl && $convTbl->num_rows > 0) {
            $cres = @$conn->query('SELECT id, user1_id, user2_id, last_message_id, last_message_at, user1_unread_count, user2_unread_count FROM chat_conversations ORDER BY id ASC');
            if ($cres) {
                $cgroups = [];
                while ($crow = $cres->fetch_assoc()) {
                    $u1 = (int) ($crow['user1_id'] ?? 0);
                    $u2 = (int) ($crow['user2_id'] ?? 0);
                    $c1 = function_exists('chat_inbox_canonical_peer_id')
                        ? chat_inbox_canonical_peer_id($conn, $u1) : $u1;
                    $c2 = function_exists('chat_inbox_canonical_peer_id')
                        ? chat_inbox_canonical_peer_id($conn, $u2) : $u2;
                    if ($c1 <= 0) {
                        $c1 = $u1;
                    }
                    if ($c2 <= 0) {
                        $c2 = $u2;
                    }
                    if ($c1 <= 0 || $c2 <= 0 || $c1 === $c2) {
                        continue;
                    }
                    $ckey = min($c1, $c2) . ':' . max($c1, $c2);
                    $cgroups[$ckey][] = $crow;
                }
                foreach ($cgroups as $ckey => $rows) {
                    $parts = explode(':', $ckey);
                    $lo = (int) $parts[0];
                    $hi = (int) $parts[1];
                    if (count($rows) === 1) {
                        $only = $rows[0];
                        $oid = (int) $only['id'];
                        if ((int) $only['user1_id'] !== $lo || (int) $only['user2_id'] !== $hi) {
                            @$conn->query("UPDATE chat_conversations SET user1_id = {$lo}, user2_id = {$hi} WHERE id = {$oid}");
                        }
                        continue;
                    }
                    // Keep most recent by last_message_at / highest last_message_id
                    usort($rows, static function ($a, $b) {
                        $ta = strtotime((string) ($a['last_message_at'] ?? '')) ?: 0;
                        $tb = strtotime((string) ($b['last_message_at'] ?? '')) ?: 0;
                        if ($ta !== $tb) {
                            return $tb <=> $ta;
                        }
                        return ((int) ($b['last_message_id'] ?? 0)) <=> ((int) ($a['last_message_id'] ?? 0));
                    });
                    $keep = $rows[0];
                    $keepId = (int) $keep['id'];
                    $u1unread = 0;
                    $u2unread = 0;
                    foreach ($rows as $r) {
                        $u1unread += (int) ($r['user1_unread_count'] ?? 0);
                        $u2unread += (int) ($r['user2_unread_count'] ?? 0);
                    }
                    $lmId = (int) ($keep['last_message_id'] ?? 0);
                    $lmAt = $conn->real_escape_string((string) ($keep['last_message_at'] ?? ''));
                    @$conn->query("
                        UPDATE chat_conversations
                        SET user1_id = {$lo}, user2_id = {$hi},
                            last_message_id = " . ($lmId > 0 ? $lmId : 'NULL') . ",
                            last_message_at = " . ($lmAt !== '' ? "'{$lmAt}'" : 'NULL') . ",
                            user1_unread_count = {$u1unread},
                            user2_unread_count = {$u2unread}
                        WHERE id = {$keepId}
                    ");
                    $dropIds = [];
                    for ($i = 1; $i < count($rows); $i++) {
                        $dropIds[] = (int) $rows[$i]['id'];
                    }
                    if ($dropIds !== []) {
                        @$conn->query('DELETE FROM chat_conversations WHERE id IN (' . implode(',', $dropIds) . ')');
                        $out['twin_groups_merged']++;
                    }
                }
            }
        }

        // Retry unique index after cleanup.
        $idx = @$conn->query("SHOW INDEX FROM chatrooms WHERE Key_name = 'unique_pair'");
        if ($idx && $idx->num_rows > 0) {
            $out['unique_pair_ok'] = true;
        } else {
            $out['unique_pair_ok'] = (bool) @$conn->query(
                'ALTER TABLE chatrooms ADD UNIQUE KEY unique_pair (user1_id, user2_id)'
            );
        }

        return $out;
    }
}

if (!function_exists('chat_list_inbox_for_user')) {
    /**
     * Shared inbox for HTTP get_chatrooms + WS chatrooms:list.
     * Rules: one row per peer, only rooms with a real last_message.
     *
     * @return array{ok:bool,message?:string,user_id?:int,chatrooms?:list<array<string,mixed>>}
     */
    function chat_list_inbox_for_user(mysqli $conn, int $userRef, bool $allowRemerge = true): array
    {
        if ($userRef <= 0) {
            return ['ok' => false, 'message' => 'user_id is required'];
        }
        if (!function_exists('gift_resolve_user_id')) {
            require_once __DIR__ . '/diamond_return_helper.php';
        }
        $userId = gift_resolve_user_id($conn, $userRef);
        if ($userId <= 0) {
            return ['ok' => false, 'message' => 'User not found'];
        }
        $refs = chat_user_refs($conn, $userId);
        if ($refs === []) {
            $refs = [$userId];
        }
        $refs = array_values(array_unique(array_map('intval', $refs)));
        $refPlaceholders = implode(',', array_fill(0, count($refs), '?'));
        $refTypes = str_repeat('i', count($refs));

        chat_ensure_hides_table($conn);
        $deletedClause = chat_messages_has_column($conn, 'is_deleted')
            ? ' AND (is_deleted = 0 OR is_deleted IS NULL)'
            : '';
        $refsIn = implode(',', $refs);
        $unreadReceiver = chat_messages_has_column($conn, 'receiver_id')
            ? "AND receiver_id IN ({$refsIn})"
            : "AND sender_id NOT IN ({$refsIn})";
        $unreadRead = chat_messages_has_column($conn, 'is_read')
            ? 'AND (is_read = 0 OR is_read IS NULL)'
            : '';

        // viewer hide uses canonical user id; also match hide rows under any ref.
        $hidePlaceholders = implode(',', array_fill(0, count($refs), '?'));
        $sql = "
            SELECT cr.*
            FROM chatrooms cr
            LEFT JOIN chatroom_hides h
              ON h.chatroom_id = cr.id AND h.user_id IN ($hidePlaceholders)
              AND NOT EXISTS (
                  SELECT 1 FROM chat_messages m
                  WHERE m.chatroom_id = h.chatroom_id AND m.created_at > h.hidden_at
                    AND COALESCE(m.is_deleted, 0) = 0
              )
            WHERE (cr.user1_id IN ($refPlaceholders) OR cr.user2_id IN ($refPlaceholders))
              AND h.user_id IS NULL
            ORDER BY COALESCE(cr.last_activity, cr.created_at) DESC
        ";
        $chatroomsStmt = $conn->prepare($sql);
        if (!$chatroomsStmt) {
            return ['ok' => false, 'message' => 'Failed to load chatrooms'];
        }
        $bindVals = array_merge($refs, $refs, $refs);
        $bindTypes = $refTypes . $refTypes . $refTypes;
        $chatroomsStmt->bind_param($bindTypes, ...$bindVals);
        $chatroomsStmt->execute();
        $chatroomsResult = $chatroomsStmt->get_result();

        $chatrooms = [];
        $otherIds = [];
        $meRefs = $refs;
        while ($row = $chatroomsResult->fetch_assoc()) {
            $u1 = (int) ($row['user1_id'] ?? 0);
            $u2 = (int) ($row['user2_id'] ?? 0);
            $otherRef = in_array($u1, $meRefs, true) ? $u2 : $u1;
            $oid = function_exists('chat_inbox_canonical_peer_id')
                ? chat_inbox_canonical_peer_id($conn, $otherRef)
                : 0;
            $other = $oid > 0 ? chat_resolve_user_row($conn, $oid) : chat_resolve_user_row($conn, $otherRef);
            if (!$other) {
                continue;
            }
            $oid = (int) ($other['id'] ?? $oid);
            if (chat_is_protected_system_peer($conn, $oid)) {
                continue;
            }

            $rid = (int) ($row['id'] ?? 0);
            // Strict: only messages on this chatroom_id count (avoids empty twins inheriting pair text).
            $lastMsg = '';
            $lastAt = null;
            $msgType = 'text';
            $mediaUrl = '';
            $lastMsgId = 0;
            $lastSenderId = 0;
            $lastReceiverId = 0;
            $lastIsRead = 0;
            $lm = $conn->prepare(
                "SELECT id, sender_id, receiver_id, is_read, message, message_type, media_url, created_at FROM chat_messages
                 WHERE chatroom_id = ? {$deletedClause}
                 ORDER BY created_at DESC, id DESC LIMIT 1"
            );
            if ($lm) {
                $lm->bind_param('i', $rid);
                $lm->execute();
                $lmRow = $lm->get_result()->fetch_assoc();
                $lm->close();
                if ($lmRow) {
                    $lastMsgId = (int) ($lmRow['id'] ?? 0);
                    $lastSenderId = (int) ($lmRow['sender_id'] ?? 0);
                    $lastReceiverId = (int) ($lmRow['receiver_id'] ?? 0);
                    $lastIsRead = !empty($lmRow['is_read']) ? 1 : 0;
                    $lastMsg = (string) ($lmRow['message'] ?? '');
                    $lastAt = $lmRow['created_at'] ?? null;
                    $msgType = (string) ($lmRow['message_type'] ?? 'text');
                    $mediaUrl = (string) ($lmRow['media_url'] ?? '');
                    if ($lastMsg === '' && $mediaUrl !== '') {
                        $lastMsg = chat_preview_text($msgType, '');
                    }
                }
            }
            if (($lastAt === null || $lastAt === '') && $lastMsg === '') {
                continue;
            }
            if (!chat_inbox_has_real_message($conn, $rid, 0, 0)) {
                continue;
            }

            $otherIds[] = $oid;
            $unread = 0;
            $uc = $conn->prepare(
                "SELECT COUNT(*) AS c FROM chat_messages WHERE chatroom_id = ? {$unreadReceiver} {$unreadRead} {$deletedClause}"
            );
            if ($uc) {
                $uc->bind_param('i', $rid);
                $uc->execute();
                $ur = $uc->get_result()->fetch_assoc();
                $uc->close();
                $unread = (int) ($ur['c'] ?? 0);
            }

            $profile = (string) ($other['profile_url'] ?? '');
            $name = trim((string) ($other['name'] ?? ''));
            $username = (string) ($other['username'] ?? '');
            if ($name === '') {
                $name = $username;
            }

            $rawUnique = trim((string) ($other['unique_user_id'] ?? ''));
            $uniqueUserId = (string) $oid;
            if (function_exists('unique_id_display_fields')) {
                $df = unique_id_display_fields($oid, $rawUnique, $conn);
                $uniqueUserId = (string) ($df['unique_user_id'] ?? $oid);
            } elseif ($rawUnique !== '') {
                $uniqueUserId = $rawUnique;
            }

            $chatrooms[] = [
                'id' => $rid,
                'chatroom_id' => $rid,
                'conversation_id' => $rid,
                'user1_id' => $u1,
                'user2_id' => $u2,
                'last_activity' => $row['last_activity'] ?? null,
                'created_at' => $row['created_at'] ?? null,
                'other_user_id' => $oid,
                'unique_user_id' => $uniqueUserId,
                'new_id' => $uniqueUserId,
                'other_user_unique_user_id' => $uniqueUserId,
                'other_user_username' => $username,
                'other_user_name' => $name,
                'other_user_profile' => $profile,
                'other_user_profile_url' => $profile,
                'other_user' => [
                    'user_id' => $oid,
                    'unique_user_id' => $uniqueUserId,
                    'new_id' => $uniqueUserId,
                    'name' => $name,
                    'username' => $username,
                    'profile_url' => $profile,
                ],
                'last_message' => $lastMsg,
                'last_message_text' => $lastMsg,
                'last_message_detail' => [
                    'message_id' => $lastMsgId,
                    'sender_id' => $lastSenderId,
                    'receiver_id' => $lastReceiverId,
                    'is_read' => $lastIsRead,
                    'message_type' => $msgType,
                    'message' => $lastMsg,
                    'text' => $lastMsg,
                    'media_url' => $mediaUrl !== '' ? chat_public_media_url($mediaUrl) : null,
                    'created_at' => !empty($lastAt) ? chat_iso8601((string) $lastAt) : null,
                ],
                'last_message_time' => $lastAt,
                'unread_count' => $unread,
                'can_delete' => !chat_is_protected_system_peer($conn, $oid),
            ];
        }
        $chatroomsStmt->close();

        // Durable: merge any peer that still has 2+ room ids, then rebuild previews for keepers.
        $peerRooms = [];
        foreach ($chatrooms as $r) {
            $oid = (int) ($r['other_user_id'] ?? 0);
            $rid = (int) ($r['id'] ?? 0);
            if ($oid > 0 && $rid > 0) {
                $peerRooms[$oid][$rid] = $rid;
            }
        }
        $mergedAny = false;
        if ($allowRemerge) {
            foreach ($peerRooms as $oid => $roomIds) {
                if (count($roomIds) < 2) {
                    continue;
                }
                chat_merge_chatroom_twins($conn, array_values($roomIds), $userId, (int) $oid);
                $mergedAny = true;
            }
        }
        if ($mergedAny) {
            // Re-run once without re-merge recursion: twins are gone.
            return chat_list_inbox_for_user($conn, $userId, false);
        }

        $chatrooms = chat_dedupe_chatroom_rows($chatrooms, $conn);

        $presence = chat_presence_map($conn, $otherIds);
        foreach ($chatrooms as &$inboxRow) {
            $oid = (int) ($inboxRow['other_user_id'] ?? 0);
            $p = $presence[$oid] ?? ['is_online' => false, 'status' => 'offline'];
            $inboxRow['id'] = (int) ($inboxRow['id'] ?? 0);
            $inboxRow['chatroom_id'] = $inboxRow['id'];
            $inboxRow['conversation_id'] = (int) ($inboxRow['conversation_id'] ?? $inboxRow['id']);
            $inboxRow['other_user_id'] = $oid;
            $inboxRow['other_user_name'] = (string) ($inboxRow['other_user_name'] ?? '');
            $lmText = is_array($inboxRow['last_message'] ?? null)
                ? (string) ($inboxRow['last_message']['message'] ?? $inboxRow['last_message']['text'] ?? '')
                : (string) ($inboxRow['last_message'] ?? '');
            if ($lmText === '') {
                continue;
            }
            $isoTime = !empty($inboxRow['last_message_time'])
                ? chat_iso8601((string) $inboxRow['last_message_time'])
                : null;
            $inboxRow['last_message_time'] = $isoTime;
            $inboxRow['last_message_text'] = $lmText;
            if (isset($inboxRow['last_message_detail']) && is_array($inboxRow['last_message_detail'])) {
                $inboxRow['last_message_detail']['created_at'] = $isoTime;
                $inboxRow['last_message'] = $inboxRow['last_message_detail'];
            }
            $inboxRow['unread_count'] = (int) ($inboxRow['unread_count'] ?? 0);
            $inboxRow['is_online'] = !empty($p['is_online']);
            $inboxRow['status'] = $p['status'] ?? 'offline';
            $uidDisplay = (string) ($inboxRow['unique_user_id'] ?? $oid);
            $inboxRow['unique_user_id'] = $uidDisplay;
            $inboxRow['new_id'] = (string) ($inboxRow['new_id'] ?? $uidDisplay);
            $inboxRow['other_user_unique_user_id'] = $uidDisplay;
            if (!isset($inboxRow['other_user']) || !is_array($inboxRow['other_user'])) {
                $inboxRow['other_user'] = [
                    'user_id' => $oid,
                    'unique_user_id' => $uidDisplay,
                    'new_id' => $uidDisplay,
                    'name' => (string) ($inboxRow['other_user_name'] ?? ''),
                    'username' => (string) ($inboxRow['other_user_username'] ?? ''),
                    'profile_url' => (string) ($inboxRow['other_user_profile'] ?? ''),
                ];
            } else {
                $inboxRow['other_user']['user_id'] = $oid;
                $inboxRow['other_user']['unique_user_id'] = $uidDisplay;
                $inboxRow['other_user']['new_id'] = (string) ($inboxRow['new_id'] ?? $uidDisplay);
            }
        }
        unset($inboxRow);

        // Drop any rows that lost last_message during formatting.
        $chatrooms = array_values(array_filter($chatrooms, static function ($r) {
            $lm = $r['last_message'] ?? '';
            $txt = is_array($lm) ? trim((string) ($lm['message'] ?? $lm['text'] ?? '')) : trim((string) $lm);
            return $txt !== '';
        }));

        return [
            'ok' => true,
            'user_id' => $userId,
            'chatrooms' => $chatrooms,
        ];
    }
}
