<?php

if (!function_exists('unique_user_id_ensure_varchar')) {
    function unique_user_id_ensure_varchar(mysqli $conn): void
{
    return;
}
}

if (!function_exists('unique_id_normalize')) {
    function unique_id_normalize($raw): string
    {
        // JSON/Dart sometimes send numeric ids as float (77.0) or "77.0"
        if (is_int($raw) || is_float($raw)) {
            if (is_finite((float) $raw) && floor((float) $raw) == (float) $raw) {
                return (string) (int) $raw;
            }
        }
        $s = trim((string) $raw);
        $s = preg_replace('/\s+/u', ' ', $s) ?? '';
        $s = trim($s);
        // Coerce "77.0" / "77.00" → "77" so ctype_digit + PK lookup works
        if ($s !== '' && preg_match('/^\d+\.0+$/', $s)) {
            $s = (string) (int) $s;
        }
        return $s;
    }
}

if (!function_exists('unique_id_is_valid')) {
    /** abc, 123, Mr Dark, 张伟 — block HTML/SQL chars only */
    function unique_id_is_valid(string $id): bool
    {
        if ($id === '') {
            return false;
        }
        $len = function_exists('mb_strlen') ? mb_strlen($id, 'UTF-8') : strlen($id);
        if ($len < 1 || $len > 32) {
            return false;
        }
        if (preg_match('/[\x00-\x1F\x7F<>"\'\\\\\/;`%]/u', $id)) {
            return false;
        }
        return true;
    }
}

if (!function_exists('unique_id_is_valid_change')) {
    /** Change API: allow 1-12 ASCII letters, digits, or a combination of both. */
    function unique_id_is_valid_change(string $id): bool
    {
        return preg_match('/^[A-Za-z0-9]{1,12}$/D', $id) === 1;
    }
}

if (!function_exists('unique_id_find_owner')) {
    /**
     * Find which user currently owns a display unique id (live row, account id, or history resolve).
     *
     * @return array{user_id:int,reason:string}|null
     */
    function unique_id_find_owner(mysqli $conn, string $candidate, int $excludeUserId = 0): ?array
    {
        $candidate = unique_id_normalize($candidate);
        if ($candidate === '' || !unique_id_is_valid($candidate)) {
            return null;
        }

        $stmt = $conn->prepare('SELECT id FROM users WHERE unique_user_id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('s', $candidate);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $uid = (int) ($row['id'] ?? 0);
            if ($uid > 0 && $uid !== $excludeUserId) {
                return ['user_id' => $uid, 'reason' => 'assigned'];
            }
        }

        if (ctype_digit($candidate)) {
            $nid = (int) $candidate;
            if ($nid > 0 && $nid !== $excludeUserId) {
                $pk = $conn->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
                if ($pk) {
                    $pk->bind_param('i', $nid);
                    $pk->execute();
                    $prow = $pk->get_result()->fetch_assoc();
                    $pk->close();
                    if ($prow) {
                        return ['user_id' => (int) $prow['id'], 'reason' => 'account_id'];
                    }
                }
            }
        }

        // Active history reservation in unique_id_change_history (deleted_at IS NULL)
        unique_id_history_ensure_schema($conn);
        $hstmt = $conn->prepare(
            'SELECT h.user_id 
             FROM unique_id_change_history h
             WHERE h.deleted_at IS NULL
               AND h.user_id != ?
               AND (h.new_unique_id = ? OR h.old_unique_id = ?)
             ORDER BY h.id DESC
             LIMIT 1'
        );
        if ($hstmt) {
            $hstmt->bind_param('iss', $excludeUserId, $candidate, $candidate);
            $hstmt->execute();
            $hrow = $hstmt->get_result()->fetch_assoc();
            $hstmt->close();
            $huid = (int) ($hrow['user_id'] ?? 0);
            if ($huid > 0 && $huid !== $excludeUserId) {
                return ['user_id' => $huid, 'reason' => 'history'];
            }
        }

        return null;
    }
}

if (!function_exists('unique_id_availability_check')) {
    /**
     * @return array{ok:bool,message:string,unchanged?:bool,conflict_user_id?:int}
     */
    function unique_id_availability_check(mysqli $conn, string $newUniqueId, int $forUserId): array
    {
        $newUniqueId = unique_id_normalize($newUniqueId);
        if ($forUserId <= 0) {
            return ['ok' => false, 'message' => 'Invalid user'];
        }
        if ($newUniqueId === '' || !unique_id_is_valid($newUniqueId)) {
            return ['ok' => false, 'message' => 'Invalid unique ID'];
        }

        $curStmt = $conn->prepare('SELECT unique_user_id FROM users WHERE id = ? LIMIT 1');
        if ($curStmt) {
            $curStmt->bind_param('i', $forUserId);
            $curStmt->execute();
            $curRow = $curStmt->get_result()->fetch_assoc();
            $curStmt->close();
            $current = unique_id_normalize((string) ($curRow['unique_user_id'] ?? ''));
            if ($current !== '' && strcasecmp($current, $newUniqueId) === 0) {
                return [
                    'ok' => false,
                    'message' => "Duplicate unique ID not allowed: This user is already assigned unique ID {$newUniqueId}.",
                    'already_assigned' => true,
                    'unchanged' => true,
                ];
            }
        }

        $owner = unique_id_find_owner($conn, $newUniqueId, $forUserId);
        if ($owner !== null) {
            $uid = (int) $owner['user_id'];
            $reason = (string) ($owner['reason'] ?? 'assigned');
            // A numeric vanity ID must not collide with another account's database key.
            if ($reason === 'account_id') {
                return [
                    'ok' => false,
                    'message' => "Duplicate unique ID not allowed: ID {$newUniqueId} is already in use as another user's permanent database ID (User #{$uid}).",
                    'conflict_user_id' => $uid,
                    'already_assigned' => true,
                ];
            }

            $otherUserDesc = "User #{$uid}";
            $uStmt = $conn->prepare('SELECT name, username FROM users WHERE id = ? LIMIT 1');
            if ($uStmt) {
                $uStmt->bind_param('i', $uid);
                $uStmt->execute();
                $uRow = $uStmt->get_result()->fetch_assoc();
                $uStmt->close();
                if ($uRow) {
                    $uName = trim((string)($uRow['name'] ?? $uRow['username'] ?? ''));
                    if ($uName !== '') {
                        $otherUserDesc = "User #{$uid} ({$uName})";
                    }
                }
            }

            // History reservation — ID was previously used and is reserved
            if ($reason === 'history') {
                return [
                    'ok' => false,
                    'message' => "Duplicate unique ID not allowed: Unique ID {$newUniqueId} is currently reserved in history for {$otherUserDesc}. To reassign, remove it via Delete Unique ID first.",
                    'conflict_user_id' => $uid,
                    'already_assigned' => true,
                ];
            }

            // Live unique — already assigned to another user.
            $message = "Duplicate unique ID not allowed: Unique ID {$newUniqueId} is already assigned to {$otherUserDesc}.";

            return [
                'ok' => false,
                'message' => $message,
                'conflict_user_id' => $uid,
                'already_assigned' => true,
            ];
        }

        return ['ok' => true, 'message' => 'Available'];
    }
}

if (!function_exists('unique_id_resolve_user_id')) {
    /**
     * Map display unique_user_id (abc / 8888) or users.id → internal users.id.
     * Order (strict — do not change without care):
     *  1) exact unique_user_id
     *  2) unique_id_change_history (old unique first) — so 123→agha still resolves
     *  3) users.id (digit-only fallback)
     */
    function unique_id_resolve_user_id(mysqli $conn, $ref): int
    {
        static $memo = [];
        $raw = unique_id_normalize($ref);
        if ($raw === '' || !unique_id_is_valid($raw)) {
            return 0;
        }
        // Only memoize successful resolves — never cache 0 (transient DB / no-db flakes
        // were locking "user not found" for the life of the gifts WS process).
        if (isset($memo[$raw]) && (int) $memo[$raw] > 0) {
            return (int) $memo[$raw];
        }

        $byUniqueId = 0;
        $stmt = $conn->prepare(
            'SELECT id, unique_user_id FROM users
             WHERE unique_user_id COLLATE utf8mb4_unicode_ci = CONVERT(? USING utf8mb4) COLLATE utf8mb4_unicode_ci
             LIMIT 1'
        );
        if (!$stmt) {
            $stmt = $conn->prepare('SELECT id, unique_user_id FROM users WHERE unique_user_id = ? LIMIT 1');
        }
        if ($stmt) {
            $stmt->bind_param('s', $raw);
            if ($stmt->execute()) {
                $row = $stmt->get_result()->fetch_assoc();
                if ($row) {
                    $byUniqueId = (int) $row['id'];
                }
            }
            $stmt->close();
        }

        $byPkId = 0;
        if (ctype_digit($raw)) {
            $nid = (int) $raw;
            if ($nid > 0) {
                $stmt = $conn->prepare('SELECT id, unique_user_id FROM users WHERE id = ? LIMIT 1');
                if ($stmt) {
                    $stmt->bind_param('i', $nid);
                    $stmt->execute();
                    $row = $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                    if ($row) {
                        $byPkId = (int) $row['id'];
                    }
                }
            }
        }

        // The current vanity owner always takes priority over numeric PK fallback.
        if ($byUniqueId > 0) {
            return $memo[$raw] = $byUniqueId;
        }

        // History BEFORE bare users.id — old unique "123" must not become users.id=123
        unique_id_history_ensure_schema($conn);
        $hist = $conn->prepare(
            'SELECT h.user_id
             FROM unique_id_change_history h
             INNER JOIN users u ON u.id = h.user_id
             WHERE h.deleted_at IS NULL
               AND (h.old_unique_id = ? OR h.new_unique_id = ?)
             ORDER BY
               CASE
                 WHEN u.unique_user_id = ? THEN 0
                 WHEN h.old_unique_id = ? THEN 1
                 WHEN h.new_unique_id = ? THEN 2
                 ELSE 3
               END ASC,
               h.id DESC
             LIMIT 1'
        );
        if ($hist) {
            $hist->bind_param('sssss', $raw, $raw, $raw, $raw, $raw);
            if ($hist->execute()) {
                $hrow = $hist->get_result()->fetch_assoc();
                $hist->close();
                $hid = (int) ($hrow['user_id'] ?? 0);
                if ($hid > 0) {
                    return $memo[$raw] = $hid;
                }
            } else {
                $hist->close();
            }
        } else {
            $hist = $conn->prepare(
                'SELECT user_id FROM unique_id_change_history
                 WHERE deleted_at IS NULL AND (old_unique_id = ? OR new_unique_id = ?)
                 ORDER BY id DESC LIMIT 1'
            );
            if ($hist) {
                $hist->bind_param('ss', $raw, $raw);
                if ($hist->execute()) {
                    $hrow = $hist->get_result()->fetch_assoc();
                    $hid = (int) ($hrow['user_id'] ?? 0);
                    $hist->close();
                    if ($hid > 0) {
                        return $memo[$raw] = $hid;
                    }
                } else {
                    $hist->close();
                }
            }
        }

        if ($byPkId > 0) {
            return $memo[$raw] = $byPkId;
        }

        return 0;
    }
}

if (!function_exists('login_password_from_form')) {
    /** Form field value with @ kept as typed. %40 is only the transport encoding of @. */
    function login_password_from_form(string $raw): ?string
    {
        if ($raw === '' || !preg_match('/(?:^|[&])password=([^&]*)/', $raw, $m)) {
            return null;
        }
        return rawurldecode(str_replace('+', ' ', $m[1]));
    }
}

if (!function_exists('login_typed_password')) {
    /**
     * Password exactly as submitted. JSON keeps @. Form body and query string
     * are read raw so a leading @ is not dropped before password_verify.
     */
    function login_typed_password(array $fallback, ?string $rawBody = null): string
    {
        if ($rawBody === null) {
            $read = file_get_contents('php://input');
            $rawBody = is_string($read) ? $read : '';
        }

        $trim = ltrim($rawBody);
        if ($trim !== '' && ($trim[0] === '{' || $trim[0] === '[')) {
            $json = json_decode($rawBody, true);
            if (is_array($json) && array_key_exists('password', $json) && is_string($json['password'])) {
                return $json['password'];
            }
        }

        $fromBody = login_password_from_form($rawBody);
        if ($fromBody !== null) {
            return $fromBody;
        }

        $fromQuery = login_password_from_form((string) ($_SERVER['QUERY_STRING'] ?? ''));
        if ($fromQuery !== null) {
            return $fromQuery;
        }

        $password = $fallback['password'] ?? '';
        return is_string($password) ? $password : '';
    }
}

if (!function_exists('unique_id_resolve_from_req')) {
    /** Resolve user from common Flutter/admin field names. */
    function unique_id_resolve_from_req(mysqli $conn, array $req, array $keys = []): int
    {
        if ($keys === []) {
            $keys = ['user_id', 'userId', 'unique_user_id', 'uniqueUserId', 'unique_id', 'uniqueId'];
        }
        foreach ($keys as $k) {
            if (!isset($req[$k]) || $req[$k] === '' || $req[$k] === null) {
                continue;
            }
            $id = unique_id_resolve_user_id($conn, $req[$k]);
            if ($id > 0) {
                return $id;
            }
        }
        return 0;
    }
}

if (!function_exists('unique_id_from_req')) {
    function unique_id_from_req(mysqli $conn, $input, string $key)
    {
        $raw = '';
        if (is_array($input) && isset($input[$key]) && $input[$key] !== '' && $input[$key] !== null) {
            $raw = $input[$key];
        } elseif (isset($_POST[$key]) && $_POST[$key] !== '' && $_POST[$key] !== null) {
            $raw = $_POST[$key];
        } elseif (isset($_GET[$key]) && $_GET[$key] !== '' && $_GET[$key] !== null) {
            $raw = $_GET[$key];
        } elseif (isset($_REQUEST[$key]) && $_REQUEST[$key] !== '' && $_REQUEST[$key] !== null) {
            $raw = $_REQUEST[$key];
        }
        return unique_id_resolve_user_id($conn, $raw);
    }
}

if (!function_exists('unique_id_rewrite_request_user_refs')) {
    /**
     * Rewrite non-numeric request user refs (agha / names) → internal users.id.
     * Numeric refs left intact for unique-first resolve.
     */
    function unique_id_rewrite_request_user_refs(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        $keys = [
            'user_id', 'sender_id', 'receiver_id', 'target_user_id', 'targetUserId',
            'from_user_id', 'to_user_id', 'viewer_id', 'blocked_user_id',
            'following_id', 'follower_id', 'creator_id', 'host_id', 'owner_id',
            'invite_user_id', 'bd_user_id', 'actor_user_id', 'actorUserId',
            'super_admin_user_id', 'admin_user_id', 'staff_user_id',
        ];

        $rewriteBag = static function (&$bag) use ($conn, $keys): void {
            if (!is_array($bag)) {
                return;
            }
            foreach ($keys as $k) {
                if (!isset($bag[$k])) {
                    continue;
                }
                $raw = unique_id_normalize($bag[$k]);
                if ($raw === '') {
                    continue;
                }
                // Only rewrite non-numeric (agha / names). Numeric unique IDs stay as-is
                // so unique-first resolve keeps working; avoids agha→PK→wrong unique clash.
                if (ctype_digit($raw)) {
                    continue;
                }
                $id = unique_id_resolve_user_id($conn, $raw);
                if ($id > 0) {
                    $bag[$k] = (string) $id;
                }
            }
        };

        $rewriteBag($_GET);
        $rewriteBag($_POST);
        $rewriteBag($_REQUEST);

        $ct = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? ''));
        if (strpos($ct, 'multipart/') !== false) {
            return;
        }

        $rawBody = @file_get_contents('php://input');
        if (!is_string($rawBody) || $rawBody === '') {
            return;
        }
        $trim = ltrim($rawBody);
        if ($trim === '' || ($trim[0] !== '{' && $trim[0] !== '[')) {
            return;
        }
        $json = json_decode($rawBody, true);
        if (!is_array($json)) {
            return;
        }
        foreach ($keys as $k) {
            if (!isset($json[$k])) {
                continue;
            }
            $raw = unique_id_normalize($json[$k]);
            if ($raw === '' || ctype_digit($raw)) {
                continue;
            }
            $id = unique_id_resolve_user_id($conn, $raw);
            if ($id > 0) {
                $_POST[$k] = (string) $id;
                $_REQUEST[$k] = (string) $id;
                $_GET[$k] = (string) $id;
            }
        }
    }
}

if (!function_exists('unique_id_history_ensure_schema')) {
    function unique_id_history_ensure_schema(mysqli $conn): void
{
    return;
}
}

if (!function_exists('unique_id_history_log')) {
    function unique_id_history_log(mysqli $conn, array $data): int
    {
        unique_id_history_ensure_schema($conn);

        $userId = (int) ($data['user_id'] ?? 0);
        $oldUniqueId = (string) ($data['old_unique_id'] ?? '');
        $newUniqueId = (string) ($data['new_unique_id'] ?? '');
        $adminId = isset($data['changed_by_admin_id']) ? (int) $data['changed_by_admin_id'] : null;

        if ($userId <= 0) {
            return 0;
        }
        if ($newUniqueId === '' && $oldUniqueId === '') {
            return 0;
        }

        $stmt = $conn->prepare(
            'INSERT INTO unique_id_change_history
            (user_id, old_unique_id, new_unique_id, changed_by_admin_id)
            VALUES (?, ?, ?, ?)'
        );
        if (!$stmt) {
            return 0;
        }

        $stmt->bind_param('issi', $userId, $oldUniqueId, $newUniqueId, $adminId);
        if (!$stmt->execute()) {
            return 0;
        }

        return (int) $conn->insert_id;
    }
}

if (!function_exists('unique_id_history_backfill')) {
    function unique_id_history_backfill(mysqli $conn): array
    {
        unique_id_history_ensure_schema($conn);

        $sql = "INSERT INTO unique_id_change_history
            (user_id, old_unique_id, new_unique_id, changed_by_admin_id, created_at)
            SELECT
                al.target_user_id,
                al.old_value,
                al.new_value,
                al.admin_id,
                al.created_at
            FROM admin_logs al
            WHERE al.action = 'change_user_id'
              AND al.target_user_id IS NOT NULL
              AND al.target_user_id > 0
              AND al.new_value IS NOT NULL
              AND al.new_value != ''
              AND NOT (
                  al.old_value REGEXP '^[0-9]+$'
                  AND al.new_value REGEXP '^[0-9]+$'
                  AND CAST(al.new_value AS UNSIGNED) = al.target_user_id
              )
              AND NOT EXISTS (
                  SELECT 1
                  FROM unique_id_change_history h
                  WHERE h.user_id = al.target_user_id
                    AND h.old_unique_id <=> al.old_value
                    AND h.new_unique_id <=> al.new_value
                    AND ABS(TIMESTAMPDIFF(SECOND, h.created_at, al.created_at)) < 3
              )";

        if (!$conn->query($sql)) {
            return ['status' => 'error', 'message' => $conn->error, 'inserted' => 0];
        }

        return [
            'status' => 'success',
            'inserted' => (int) $conn->affected_rows,
        ];
    }
}

if (!function_exists('unique_id_history_list')) {
    function unique_id_history_list(mysqli $conn, int $page = 1, int $limit = 50): array
    {
        unique_id_history_ensure_schema($conn);

        $page = max(1, $page);
        $limit = max(1, min(200, $limit));
        $offset = ($page - 1) * $limit;

        $countRes = $conn->query(
            'SELECT COUNT(*) AS total FROM unique_id_change_history WHERE deleted_at IS NULL'
        );
        $total = (int) ($countRes->fetch_assoc()['total'] ?? 0);

        $stmt = $conn->prepare(
            "SELECT h.*,
                    u.name AS user_name,
                    a.username AS admin_username
             FROM unique_id_change_history h
             LEFT JOIN users u ON u.id = h.user_id
             LEFT JOIN admins a ON a.id = h.changed_by_admin_id
             WHERE h.deleted_at IS NULL
             ORDER BY h.id DESC
             LIMIT ? OFFSET ?"
        );
        $stmt->bind_param('ii', $limit, $offset);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        return [
            'items' => $rows,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'pages' => $limit > 0 ? (int) ceil($total / $limit) : 0,
        ];
    }
}

if (!function_exists('unique_id_history_delete')) {
    function unique_id_history_delete(mysqli $conn, int $historyId): array
    {
        unique_id_history_ensure_schema($conn);

        if ($historyId <= 0) {
            return ['status' => 'error', 'message' => 'Invalid history ID'];
        }

        $stmt = $conn->prepare(
            'UPDATE unique_id_change_history SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL'
        );
        $stmt->bind_param('i', $historyId);
        $stmt->execute();

        if ($stmt->affected_rows === 0) {
            return ['status' => 'error', 'message' => 'History record not found or already deleted'];
        }

        return [
            'status' => 'success',
            'message' => 'History record deleted (user current ID unchanged)',
        ];
    }
}

if (!function_exists('unique_id_banner_type')) {
    /** Banner the app should show for a public/display ID. */
    function unique_id_banner_type(string $displayId): string
    {
        $displayId = unique_id_normalize($displayId);
        if ($displayId === '') {
            return 'none';
        }
        if (preg_match('/^\d+$/', $displayId)) {
            $len = strlen($displayId);
            if ($len <= 2) {
                return '12';
            }
            if ($len === 3) {
                return '3digit';
            }
            if ($len === 4) {
                return '4digit';
            }
            if ($len === 5) {
                return '5digit';
            }
            if ($len >= 6) {
                return '6digit';
            }
        }
        if (preg_match('/\p{L}/u', $displayId)) {
            return 'alphabet';
        }

        return 'none';
    }
}

if (!function_exists('unique_id_is_default_public')) {
    function unique_id_is_default_public(string $unique): bool
    {
        return $unique === '' || (bool) preg_match('/^86[0-9]{6}$/', $unique);
    }
}

if (!function_exists('unique_id_history_user_changed')) {
    function unique_id_history_user_changed(mysqli $conn, int $userId): bool
    {
        static $cache = [];
        if ($userId <= 0) {
            return false;
        }
        if (array_key_exists($userId, $cache)) {
            return $cache[$userId];
        }
        try {
            unique_id_history_ensure_schema($conn);
            $stmt = $conn->prepare(
                'SELECT 1 FROM unique_id_change_history WHERE user_id = ? AND deleted_at IS NULL LIMIT 1'
            );
            if (!$stmt) {
                return $cache[$userId] = false;
            }
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $hit = $stmt->get_result()->num_rows > 0;
            $stmt->close();
            return $cache[$userId] = $hit;
        } catch (Throwable $e) {
            return $cache[$userId] = false;
        }
    }
}

if (!function_exists('unique_id_display_fields')) {
    /**
     * Public ID fields for Mine / detailed / room profile.
     * id stays numeric users.id for APIs. unique_user_id / new_id are the display ID.
     *
     * is_id_changed = current unique is a custom display id (not the same as users.id).
     * Do NOT set from history alone — that forced Update Profile after every Google login.
     *
     * @return array{unique_user_id:string,new_id:string,is_id_changed:int,id_banner_type:string}
     */
    function unique_id_display_fields($internalId, $uniqueUserId, ?mysqli $conn = null): array
    {
        $id = (int) $internalId;
        $unique = unique_id_normalize($uniqueUserId);
        $display = $unique !== '' ? $unique : (string) $id;
        $banner = unique_id_banner_type($display);

        // Custom ID only when display unique actually differs from internal PK
        $changed = ($unique !== '' && $unique !== (string) $id && !unique_id_is_default_public($unique));

        return [
            'unique_user_id' => $display,
            'new_id' => $display,
            'is_id_changed' => $changed ? 1 : 0,
            // Banner only when ID is customized — default id=unique=123 must not open Update Profile
            'id_banner_type' => $changed ? $banner : 'none',
        ];
    }
}

if (!function_exists('unique_id_attach_display_fields')) {
    function unique_id_attach_display_fields(array &$user, ?mysqli $conn = null): void
    {
        $id = (int) ($user['id'] ?? $user['user_id'] ?? 0);
        $fields = unique_id_display_fields($id, $user['unique_user_id'] ?? '', $conn);
        $user['unique_user_id'] = $fields['unique_user_id'];
        $user['new_id'] = $fields['new_id'];
        $user['is_id_changed'] = $fields['is_id_changed'];
        $user['id_banner_type'] = $fields['id_banner_type'];
    }
}

if (!function_exists('unique_id_with_display_fields')) {
    function unique_id_with_display_fields(array $user, ?mysqli $conn = null): array
    {
        unique_id_attach_display_fields($user, $conn);
        return $user;
    }
}

if (!function_exists('unique_id_has_value')) {
    function unique_id_has_value($raw): bool
    {
        return trim((string) $raw) !== '';
    }
}

if (!function_exists('unique_id_clear_one')) {
    /**
     * Remove display unique_user_id. Wallet / users.id stay. History keeps old unique.
     *
     * @return array{ok:bool,cleared:int,message:string,user?:array}
     */
    function unique_id_clear_one(mysqli $conn, int $userId, int $adminId): array
    {
        unique_user_id_ensure_varchar($conn);
        unique_id_history_ensure_schema($conn);

        $stmt = $conn->prepare(
            'SELECT id, unique_user_id, username, name, country FROM users WHERE id = ? LIMIT 1'
        );
        if (!$stmt) {
            return ['ok' => false, 'cleared' => 0, 'message' => 'DB prepare failed'];
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return ['ok' => false, 'cleared' => 0, 'message' => 'User not found'];
        }

        $old = trim((string) ($row['unique_user_id'] ?? ''));
        if ($old === '') {
            return [
                'ok' => true,
                'cleared' => 0,
            'message' => 'Unique ID already empty. User account was not changed.',
                'user' => [
                    'user_id' => (int) $row['id'],
                    'unique_user_id' => null,
                    'username' => $row['username'] ?? null,
                    'name' => $row['name'] ?? null,
                    'country' => $row['country'] ?? null,
                ],
            ];
        }

        $upd = $conn->prepare('UPDATE users SET unique_user_id = NULL WHERE id = ?');
        if (!$upd) {
            return ['ok' => false, 'cleared' => 0, 'message' => 'Failed to clear unique ID'];
        }
        $upd->bind_param('i', $userId);
        $ok = $upd->execute();
        $upd->close();
        if (!$ok) {
            return ['ok' => false, 'cleared' => 0, 'message' => 'Failed to clear unique ID'];
        }

        $still = $conn->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
        if ($still) {
            $still->bind_param('i', $userId);
            $still->execute();
            $exists = (bool) $still->get_result()->fetch_assoc();
            $still->close();
            if (!$exists) {
                return ['ok' => false, 'cleared' => 0, 'message' => 'Safety check failed: user row missing'];
            }
        }

        unique_id_history_log($conn, [
            'user_id' => $userId,
            'old_unique_id' => $old,
            'new_unique_id' => '',
            'changed_by_admin_id' => $adminId,
        ]);

        try {
            $retire = $conn->prepare('UPDATE unique_id_change_history SET deleted_at = NOW() WHERE (new_unique_id = ? OR old_unique_id = ?) AND user_id = ? AND deleted_at IS NULL');
            if ($retire) {
                $retire->bind_param('ssi', $old, $old, $userId);
                $retire->execute();
                $retire->close();
            }
        } catch (Throwable $e) {
        }

        try {
            $log = $conn->prepare(
                'INSERT INTO admin_logs (admin_id, action, target_user_id, old_value, new_value, created_at)
                 VALUES (?, ?, ?, ?, ?, NOW())'
            );
            if ($log) {
                $action = 'delete_unique_id';
                $empty = '';
                $log->bind_param('isiss', $adminId, $action, $userId, $old, $empty);
                $log->execute();
                $log->close();
            }
        } catch (Throwable $e) {
        }

        return [
            'ok' => true,
            'cleared' => 1,
            'message' => 'Unique ID removed. User account was not deleted.',
            'user' => [
                'user_id' => (int) $row['id'],
                'old_unique_id' => $old,
                'unique_user_id' => null,
                'username' => $row['username'] ?? null,
                'name' => $row['name'] ?? null,
                'country' => $row['country'] ?? null,
            ],
        ];
    }
}

if (!function_exists('unique_id_clear_count')) {
    function unique_id_clear_count(mysqli $conn, ?string $country = null): int
    {
        $sql = "SELECT COUNT(*) AS total FROM users
                WHERE unique_user_id IS NOT NULL AND TRIM(unique_user_id) != ''";
        $types = '';
        $params = [];
        if ($country !== null && $country !== '') {
            $sql .= ' AND country = ?';
            $types = 's';
            $params[] = $country;
        }
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return 0;
        }
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $total = (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt->close();
        return $total;
    }
}

if (!function_exists('unique_id_clear_batch')) {
    /**
     * @return array{ok:bool,cleared:int,remaining:int,last_id:int,message:string}
     */
    function unique_id_clear_batch(mysqli $conn, ?string $country, int $adminId, int $afterId = 0, int $limit = 200): array
    {
        unique_user_id_ensure_varchar($conn);
        unique_id_history_ensure_schema($conn);

        $limit = max(1, min(500, $limit));
        $afterId = max(0, $afterId);

        $sql = "SELECT id FROM users
                WHERE unique_user_id IS NOT NULL AND TRIM(unique_user_id) != ''
                  AND id > ?";
        $types = 'i';
        $params = [$afterId];
        if ($country !== null && $country !== '') {
            $sql .= ' AND country = ?';
            $types .= 's';
            $params[] = $country;
        }
        $sql .= ' ORDER BY id ASC LIMIT ?';
        $types .= 'i';
        $params[] = $limit;

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return ['ok' => false, 'cleared' => 0, 'remaining' => 0, 'last_id' => $afterId, 'message' => 'DB prepare failed'];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $ids = [];
        while ($row = $res->fetch_assoc()) {
            $ids[] = (int) $row['id'];
        }
        $stmt->close();

        $cleared = 0;
        $lastId = $afterId;
        foreach ($ids as $uid) {
            $one = unique_id_clear_one($conn, $uid, $adminId);
            $lastId = $uid;
            if (!empty($one['ok']) && (int) ($one['cleared'] ?? 0) > 0) {
                $cleared++;
            }
        }

        $remaining = unique_id_clear_count($conn, $country);
        return [
            'ok' => true,
            'cleared' => $cleared,
            'remaining' => $remaining,
            'last_id' => $lastId,
            'batch' => count($ids),
            'message' => $cleared > 0
                ? "Removed {$cleared} unique ID(s). Remaining: {$remaining}. User accounts were not deleted."
                : ($remaining > 0 ? 'No rows in this batch' : 'No unique IDs left'),
        ];
    }
}

if (!function_exists('unique_id_clear_country_stats')) {
    function unique_id_clear_country_stats(mysqli $conn, ?string $onlyCountry = null): array
    {
        $sql = "SELECT COALESCE(NULLIF(TRIM(country), ''), '(no country)') AS country_name,
                       COUNT(*) AS total
                FROM users
                WHERE unique_user_id IS NOT NULL AND TRIM(unique_user_id) != ''";
        $types = '';
        $params = [];
        if ($onlyCountry !== null && $onlyCountry !== '') {
            $sql .= ' AND country = ?';
            $types = 's';
            $params[] = $onlyCountry;
        }
        $sql .= ' GROUP BY country_name ORDER BY total DESC, country_name ASC';
        $stmt = $conn->prepare($sql);
        $rows = [];
        if ($stmt) {
            if ($types !== '') {
                $stmt->bind_param($types, ...$params);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $rows[] = [
                    'country' => $row['country_name'],
                    'total' => (int) $row['total'],
                ];
            }
            $stmt->close();
        }
        return $rows;
    }
}
