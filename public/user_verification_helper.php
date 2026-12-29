<?php
/**
 * Admin verification tick (blue tick) — Sukoon / shared users table.
 */

if (!function_exists('user_verification_ensure_schema')) {
    function user_verification_ensure_schema(mysqli $conn): void
{
    return;
}
}

if (!function_exists('user_verification_normalize')) {
    function user_verification_normalize($value): int
    {
        if ($value === true || $value === 'true' || $value === '1' || $value === 1) {
            return 1;
        }
        return 0;
    }
}

if (!function_exists('user_verification_attach_to_user_array')) {
    function user_verification_attach_to_user_array(array &$user): void
    {
        $user['is_verified'] = user_verification_normalize($user['is_verified'] ?? 0);
    }
}

if (!function_exists('user_verification_resolve_user_id')) {
    function user_verification_resolve_user_id(mysqli $conn, int $userRef): int
    {
        if ($userRef <= 0) {
            return 0;
        }
        $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? OR unique_user_id = ? LIMIT 1');
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('ii', $userRef, $userRef);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (int) ($row['id'] ?? 0);
    }
}

if (!function_exists('user_verification_get')) {
    function user_verification_get(mysqli $conn, int $userRef): array
    {
        user_verification_ensure_schema($conn);
        $userId = user_verification_resolve_user_id($conn, $userRef);
        if ($userId <= 0) {
            return ['ok' => false, 'message' => 'User not found'];
        }

        $stmt = $conn->prepare('
            SELECT id, username, name, email,
                   COALESCE(is_verified, 0) AS is_verified,
                   verified_at, verified_by
            FROM users WHERE id = ? LIMIT 1
        ');
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Database error'];
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return ['ok' => false, 'message' => 'User not found'];
        }

        return [
            'ok' => true,
            'user_id' => (int) $row['id'],
            'username' => $row['username'] ?? '',
            'name' => $row['name'] ?? '',
            'email' => $row['email'] ?? '',
            'is_verified' => user_verification_normalize($row['is_verified'] ?? 0),
            'verified_at' => $row['verified_at'] ?? null,
            'verified_by' => isset($row['verified_by']) ? (int) $row['verified_by'] : null,
        ];
    }
}

if (!function_exists('user_verification_set')) {
    function user_verification_set(mysqli $conn, int $targetUserRef, int $verified, int $adminId): array
    {
        user_verification_ensure_schema($conn);
        $userId = user_verification_resolve_user_id($conn, $targetUserRef);
        if ($userId <= 0) {
            return ['ok' => false, 'message' => 'User not found'];
        }

        $flag = user_verification_normalize($verified);

        if ($flag === 1) {
            $stmt = $conn->prepare('
                UPDATE users
                SET is_verified = 1, verified_at = NOW(), verified_by = ?
                WHERE id = ?
            ');
            if (!$stmt) {
                return ['ok' => false, 'message' => 'Database error'];
            }
            $stmt->bind_param('ii', $adminId, $userId);
        } else {
            $stmt = $conn->prepare('
                UPDATE users
                SET is_verified = 0, verified_at = NULL, verified_by = NULL
                WHERE id = ?
            ');
            if (!$stmt) {
                return ['ok' => false, 'message' => 'Database error'];
            }
            $stmt->bind_param('i', $userId);
        }

        $stmt->execute();
        $ok = $stmt->affected_rows >= 0;
        $stmt->close();

        if (!$ok) {
            return ['ok' => false, 'message' => 'Failed to update verification'];
        }

        if (function_exists('api_cache_bust_prefix')) {
            @require_once __DIR__ . '/api_cache_helper.php';
            api_cache_bust_prefix('user_info:');
        }

        try {
            require_once __DIR__ . '/admin_notification_helper.php';
            if (function_exists('admin_notify_verification_changed')) {
                admin_notify_verification_changed($conn, $userId, $flag, $adminId);
            }
        } catch (Throwable $notifErr) {
            error_log('user_verification_set notification error: ' . $notifErr->getMessage());
        }

        $status = user_verification_get($conn, $userId);
        return [
            'ok' => true,
            'message' => $flag === 1 ? 'User verified successfully' : 'User unverified successfully',
            'user_id' => $userId,
            'is_verified' => $flag,
            'verified_at' => $status['verified_at'] ?? null,
            'verified_by' => $status['verified_by'] ?? null,
        ];
    }
}

if (!function_exists('user_verification_fetch_users_admin')) {
    function user_verification_fetch_users_admin(
        mysqli $conn,
        string $search = '',
        int $limit = 50,
        int $offset = 0,
        string $filter = 'all'
    ): array {
        user_verification_ensure_schema($conn);

        $limit = max(1, min(200, $limit));
        $offset = max(0, $offset);
        $search = trim($search);
        $filter = in_array($filter, ['all', 'verified', 'unverified'], true) ? $filter : 'all';

        $where = '1=1';
        $params = [];
        $types = '';

        if ($filter === 'verified') {
            $where .= ' AND COALESCE(u.is_verified, 0) = 1';
        } elseif ($filter === 'unverified') {
            $where .= ' AND COALESCE(u.is_verified, 0) = 0';
        }

        if ($search !== '') {
            if (ctype_digit($search)) {
                $where .= ' AND u.id = ?';
                $params[] = (int) $search;
                $types .= 'i';
            } else {
                $like = '%' . $search . '%';
                $where .= ' AND (u.username LIKE ? OR u.name LIKE ? OR u.email LIKE ?)';
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
                $types .= 'sss';
            }
        }

        $sql = "
            SELECT
                u.id AS user_id,
                u.username,
                u.name,
                u.email,
                u.profile_url,
                COALESCE(u.is_verified, 0) AS is_verified,
                u.verified_at,
                u.verified_by
            FROM users u
            WHERE {$where}
            ORDER BY u.is_verified DESC, u.id DESC
            LIMIT ? OFFSET ?
        ";
        $params[] = $limit;
        $params[] = $offset;
        $types .= 'ii';

        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($rows as &$row) {
            $row['is_verified'] = user_verification_normalize($row['is_verified'] ?? 0);
        }
        unset($row);

        $countParams = array_slice($params, 0, count($params) - 2);
        $countTypes = substr($types, 0, -2);
        $countSql = "SELECT COUNT(*) AS total FROM users u WHERE {$where}";
        $countStmt = $conn->prepare($countSql);
        if ($countTypes !== '') {
            $countStmt->bind_param($countTypes, ...$countParams);
        }
        $countStmt->execute();
        $total = (int) ($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
        $countStmt->close();

        return ['users' => $rows, 'total' => $total, 'limit' => $limit, 'offset' => $offset];
    }
}
