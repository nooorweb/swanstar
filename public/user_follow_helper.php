<?php
/**
 * User follow system — schema, ID resolve, profile stats.
 */

if (!function_exists('user_follow_ensure_schema')) {
    function user_follow_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $conn->query("
            CREATE TABLE IF NOT EXISTS user_follows (
                id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                follower_id INT NOT NULL,
                following_id INT NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uk_user_follows (follower_id, following_id),
                KEY idx_user_follows_following (following_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $done = true;
    }
}

if (!function_exists('user_follow_resolve_id')) {
    /** Resolve users.id from internal id or unique_user_id string. */
    function user_follow_resolve_id(mysqli $conn, $ref): ?int
    {
        $raw = trim(preg_replace('/\s+/u', ' ', (string) $ref) ?? '');
        if ($raw === '') {
            return null;
        }
        if (function_exists('unique_id_is_valid')) {
            if (!unique_id_is_valid($raw)) {
                return null;
            }
        } elseif (preg_match('/[\x00-\x1F\x7F<>"\'\\\\\/;`%]/u', $raw)) {
            return null;
        }
        if (function_exists('unique_id_resolve_user_id')) {
            $id = unique_id_resolve_user_id($conn, $raw);
            return $id > 0 ? $id : null;
        }
        $stmt = $conn->prepare('SELECT id FROM users WHERE CAST(id AS CHAR) = ? OR unique_user_id = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('ss', $raw, $raw);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? (int) $row['id'] : null;
    }
}

if (!function_exists('user_follow_counts')) {
    function user_follow_counts(mysqli $conn, int $userId): array
    {
        user_follow_ensure_schema($conn);
        $followers = 0;
        $following = 0;

        $stmt = $conn->prepare('SELECT COUNT(*) AS c FROM user_follows WHERE following_id = ?');
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $followers = (int) ($stmt->get_result()->fetch_assoc()['c'] ?? 0);
            $stmt->close();
        }

        $stmt = $conn->prepare('SELECT COUNT(*) AS c FROM user_follows WHERE follower_id = ?');
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $following = (int) ($stmt->get_result()->fetch_assoc()['c'] ?? 0);
            $stmt->close();
        }

        return [
            'followers_count' => $followers,
            'following_count' => $following,
        ];
    }
}

if (!function_exists('user_follow_is_following')) {
    function user_follow_is_following(mysqli $conn, int $followerId, int $followingId): bool
    {
        if ($followerId <= 0 || $followingId <= 0 || $followerId === $followingId) {
            return false;
        }
        user_follow_ensure_schema($conn);
        $stmt = $conn->prepare('SELECT id FROM user_follows WHERE follower_id = ? AND following_id = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ii', $followerId, $followingId);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('user_follow_attach_to_profile')) {
    /**
     * Add followers_count, following_count, and optional viewer relationship flags.
     */
    function user_follow_attach_to_profile(mysqli $conn, array &$userRow, ?int $viewerId = null): void
    {
        $profileId = (int) ($userRow['id'] ?? 0);
        if ($profileId <= 0) {
            return;
        }

        $counts = user_follow_counts($conn, $profileId);
        $userRow['followers_count'] = $counts['followers_count'];
        $userRow['following_count'] = $counts['following_count'];

        if ($viewerId !== null && $viewerId > 0 && $viewerId !== $profileId) {
            $userRow['is_following'] = user_follow_is_following($conn, $viewerId, $profileId);
            $userRow['is_followed_by'] = user_follow_is_following($conn, $profileId, $viewerId);
        } else {
            $userRow['is_following'] = false;
            $userRow['is_followed_by'] = false;
        }
    }
}

if (!function_exists('user_follow_sync_agency_invite')) {
    /**
     * If the followed user owns an agency, follower goes into owner invite list
     * and gets Accept / Reject. Safe no-op if they have no agency.
     */
    function user_follow_sync_agency_invite(mysqli $conn, int $followerId, int $ownerUserId, bool $following): void
    {
        if ($followerId <= 0 || $ownerUserId <= 0 || $followerId === $ownerUserId) {
            return;
        }
        $path = __DIR__ . '/agency_follow_helpers.php';
        if (!is_file($path)) {
            return;
        }
        try {
            require_once $path;
            if ($following) {
                if (function_exists('agency_follow_on_owner_followed')) {
                    agency_follow_on_owner_followed($conn, $followerId, $ownerUserId);
                }
            } elseif (function_exists('agency_follow_on_owner_unfollowed')) {
                agency_follow_on_owner_unfollowed($conn, $followerId, $ownerUserId);
            }
        } catch (Throwable $e) {
            error_log('agency invite sync failed: ' . $e->getMessage());
        }
    }
}

if (!function_exists('user_follow_pick_ids_from_input')) {
    /** Accept user_id/follower_id and target_user_id/following_id/follow_user_id. */
    function user_follow_pick_ids_from_input(array $input): array
    {
        $follower = $input['user_id'] ?? $input['follower_id'] ?? null;
        $following = $input['target_user_id'] ?? $input['following_id'] ?? $input['follow_user_id'] ?? null;
        return [$follower, $following];
    }
}
