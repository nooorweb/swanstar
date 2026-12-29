<?php

if (!function_exists('user_profile_ban_ensure_schema')) {
    function user_profile_ban_ensure_schema(mysqli $conn): bool
    {
        static $ready = null;
        if ($ready === true) {
            return true;
        }

        $ready = (bool) $conn->query(
            "CREATE TABLE IF NOT EXISTS user_profile_image_bans (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                image_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                fingerprint_type VARCHAR(20) NOT NULL DEFAULT 'content_sha256',
                source_user_id INT DEFAULT NULL,
                original_path TEXT DEFAULT NULL,
                reason VARCHAR(500) NOT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                banned_by_admin_id INT NOT NULL,
                banned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                unbanned_by_admin_id INT DEFAULT NULL,
                unbanned_at DATETIME DEFAULT NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uk_user_profile_ban_sha256 (image_sha256),
                KEY idx_user_profile_bans_active (is_active, banned_at),
                KEY idx_user_profile_bans_user (source_user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );

        if ($ready) {
            $column = $conn->query("SHOW COLUMNS FROM user_profile_image_bans LIKE 'fingerprint_type'");
            if (!$column || $column->num_rows === 0) {
                $ready = (bool) $conn->query(
                    "ALTER TABLE user_profile_image_bans
                     ADD COLUMN fingerprint_type VARCHAR(20) NOT NULL DEFAULT 'content_sha256' AFTER image_sha256"
                );
            }
            if ($column) {
                $column->close();
            }
        }

        return $ready;
    }
}
if (!function_exists('user_profile_remote_fingerprint')) {
    function user_profile_remote_fingerprint(?string $url): ?string
    {
        $url = trim((string) $url);
        if (!preg_match('#^https?://#i', $url)) {
            return null;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return null;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? 'https'));
        $host = strtolower((string) $parts['host']);
        $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
        $path = (string) ($parts['path'] ?? '/');
        $query = isset($parts['query']) ? '?' . $parts['query'] : '';
        return hash('sha256', "remote_url\0{$scheme}://{$host}{$port}{$path}{$query}");
    }
}

if (!function_exists('user_profile_allowed_mimes')) {
    function user_profile_allowed_mimes(): array
    {
        return [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];
    }
}

if (!function_exists('user_profile_is_user_dp_banned')) {
    function user_profile_is_user_dp_banned(mysqli $conn, int $userId): array
    {
        if ($userId <= 0) {
            return ['is_banned' => false, 'reason' => null];
        }
        $stmt = $conn->prepare('SELECT is_profile_dp_banned, profile_dp_ban_reason, profile_dp_banned_at FROM users WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return ['is_banned' => false, 'reason' => null];
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row && !empty($row['is_profile_dp_banned'])) {
            return [
                'is_banned' => true,
                'reason' => (string) ($row['profile_dp_ban_reason'] ?? ''),
                'banned_at' => $row['profile_dp_banned_at'] ?? null,
            ];
        }
        return ['is_banned' => false, 'reason' => null];
    }
}

if (!function_exists('user_profile_inspect_file')) {
    function user_profile_inspect_file(string $path): array
    {
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            return ['ok' => false, 'message' => 'Profile picture file could not be read'];
        }

        $size = filesize($path);
        if ($size === false || $size < 1) {
            return ['ok' => false, 'message' => 'Profile picture is empty'];
        }
        if ($size > 5 * 1024 * 1024) {
            return ['ok' => false, 'message' => 'File size too large. Maximum size is 5MB'];
        }

        $imageInfo = @getimagesize($path);
        if ($imageInfo === false) {
            return ['ok' => false, 'message' => 'File is not a valid image'];
        }
        $mime = strtolower((string) ($imageInfo['mime'] ?? ''));
        $allowed = user_profile_allowed_mimes();
        if (!isset($allowed[$mime])) {
            return ['ok' => false, 'message' => 'Invalid file type. Allowed: JPG, JPEG, PNG, GIF, WEBP'];
        }

        $sha256 = hash_file('sha256', $path);
        if ($sha256 === false) {
            return ['ok' => false, 'message' => 'Profile picture hash could not be calculated'];
        }

        return [
            'ok' => true,
            'sha256' => $sha256,
            'mime' => $mime,
            'extension' => $allowed[$mime],
            'size' => (int) $size,
        ];
    }
}

if (!function_exists('user_profile_local_path')) {
    function user_profile_local_path(?string $storedPath): ?string
    {
        $storedPath = trim((string) $storedPath);
        if ($storedPath === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $storedPath)) {
            $parts = parse_url($storedPath);
            $host = strtolower((string) ($parts['host'] ?? ''));
            $requestHost = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'swanstarvoice.online')));
            if (!in_array($host, array_unique(array_filter([$requestHost, 'swanstarvoice.online', 'www.swanstarvoice.online'])), true)) {
                return null;
            }
            $storedPath = (string) ($parts['path'] ?? '');
        }

        $uploadsBase = realpath(__DIR__ . '/uploads');
        $candidate = realpath(__DIR__ . '/' . ltrim(str_replace('\\', '/', $storedPath), '/'));
        if ($uploadsBase === false || $candidate === false || !is_file($candidate)) {
            return null;
        }

        $basePrefix = rtrim($uploadsBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (strncmp($candidate, $basePrefix, strlen($basePrefix)) !== 0) {
            return null;
        }

        return $candidate;
    }
}

if (!function_exists('user_profile_hash_is_banned')) {
    function user_profile_hash_is_banned(mysqli $conn, string $sha256): bool
    {
        if (!user_profile_ban_ensure_schema($conn)) {
            throw new RuntimeException('Profile picture moderation storage is unavailable');
        }
        $stmt = $conn->prepare('SELECT id FROM user_profile_image_bans WHERE image_sha256 = ? AND is_active = 1 LIMIT 1');
        if (!$stmt) {
            throw new RuntimeException('Profile picture moderation check failed');
        }
        $stmt->bind_param('s', $sha256);
        $stmt->execute();
        $isBanned = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $isBanned;
    }
}

if (!function_exists('user_profile_upload_allowed')) {
    function user_profile_upload_allowed(mysqli $conn, string $sha256): array
    {
        try {
            if (user_profile_hash_is_banned($conn, $sha256)) {
                return ['ok' => false, 'message' => 'This profile picture has been blocked by an administrator'];
            }
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
        return ['ok' => true];
    }
}

if (!function_exists('user_profile_stored_image_allowed')) {
    function user_profile_stored_image_allowed(mysqli $conn, ?string $storedPath): array
    {
        $localPath = user_profile_local_path($storedPath);
        if ($localPath === null) {
            $remoteFingerprint = user_profile_remote_fingerprint($storedPath);
            if ($remoteFingerprint !== null) {
                return user_profile_upload_allowed($conn, $remoteFingerprint);
            }
            return ['ok' => false, 'message' => 'Profile picture could not be verified'];
        }
        $inspection = user_profile_inspect_file($localPath);
        if (!$inspection['ok']) {
            return $inspection;
        }
        return user_profile_upload_allowed($conn, $inspection['sha256']);
    }
}

if (!function_exists('user_profile_reference_allowed')) {
    function user_profile_reference_allowed(mysqli $conn, ?string $storedPath): bool
    {
        $localPath = user_profile_local_path($storedPath);
        if ($localPath === null) {
            $remoteFingerprint = user_profile_remote_fingerprint($storedPath);
            return $remoteFingerprint === null || user_profile_upload_allowed($conn, $remoteFingerprint)['ok'];
        }
        $inspection = user_profile_inspect_file($localPath);
        return $inspection['ok'] && user_profile_upload_allowed($conn, $inspection['sha256'])['ok'];
    }
}

if (!function_exists('user_profile_store_upload')) {
    function user_profile_store_upload(mysqli $conn, int $userId, array $file): array
    {
        if ($userId <= 0 || !isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'message' => 'Failed to upload profile picture'];
        }
        $dpBan = user_profile_is_user_dp_banned($conn, $userId);
        if ($dpBan['is_banned']) {
            return [
                'ok' => false,
                'message' => 'Your profile picture privileges have been suspended. You cannot upload a new profile picture.'
            ];
        }
        $inspection = user_profile_inspect_file((string) ($file['tmp_name'] ?? ''));
        if (!$inspection['ok']) {
            return $inspection;
        }
        $allowed = user_profile_upload_allowed($conn, $inspection['sha256']);
        if (!$allowed['ok']) {
            return $allowed;
        }

        $uploadDirAbs = __DIR__ . '/uploads/profiles/';
        if (!is_dir($uploadDirAbs) && !@mkdir($uploadDirAbs, 0755, true) && !is_dir($uploadDirAbs)) {
            return ['ok' => false, 'message' => 'Profile picture upload directory is unavailable'];
        }
        $filename = 'profile_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $inspection['extension'];
        $absolutePath = $uploadDirAbs . $filename;
        if (!move_uploaded_file((string) $file['tmp_name'], $absolutePath)) {
            return ['ok' => false, 'message' => 'Failed to save profile picture'];
        }
        @chmod($absolutePath, 0644);

        return [
            'ok' => true,
            'path' => 'uploads/profiles/' . $filename,
            'absolute_path' => $absolutePath,
            'sha256' => $inspection['sha256'],
        ];
    }
}

if (!function_exists('user_profile_admin_log')) {
    function user_profile_admin_log(mysqli $conn, int $adminId, string $action, int $targetUserId, $oldValue, $newValue): bool
    {
        $stmt = $conn->prepare('INSERT INTO admin_logs (admin_id, action, target_user_id, old_value, new_value, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
        if (!$stmt) {
            return false;
        }
        $oldJson = is_string($oldValue) ? $oldValue : json_encode($oldValue, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $newJson = is_string($newValue) ? $newValue : json_encode($newValue, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $stmt->bind_param('isiss', $adminId, $action, $targetUserId, $oldJson, $newJson);
        $logged = $stmt->execute();
        $stmt->close();
        return $logged;
    }
}

if (!function_exists('user_profile_ban_current')) {
    function user_profile_ban_current(mysqli $conn, int $userId, int $adminId, string $reason): array
    {
        $reason = trim($reason);
        $reasonLength = function_exists('mb_strlen') ? mb_strlen($reason) : strlen($reason);
        if ($userId <= 0) {
            return ['ok' => false, 'message' => 'A valid user is required'];
        }
        if ($reasonLength < 1 || $reasonLength > 500) {
            return ['ok' => false, 'message' => 'Ban reason is required and must not exceed 500 characters'];
        }
        if (!user_profile_ban_ensure_schema($conn)) {
            return ['ok' => false, 'message' => 'Profile picture moderation storage is unavailable'];
        }

        $sourceStmt = $conn->prepare('SELECT id, profile_url FROM users WHERE id = ? LIMIT 1');
        $sourceStmt->bind_param('i', $userId);
        $sourceStmt->execute();
        $source = $sourceStmt->get_result()->fetch_assoc();
        $sourceStmt->close();
        if (!$source) {
            return ['ok' => false, 'message' => 'User not found'];
        }
        if (empty($source['profile_url'])) {
            return ['ok' => false, 'message' => 'This user does not have a profile picture to ban'];
        }

        $sourcePath = user_profile_local_path((string) $source['profile_url']);
        $fingerprintType = 'content_sha256';
        if ($sourcePath !== null) {
            $inspection = user_profile_inspect_file($sourcePath);
            if (!$inspection['ok']) {
                return $inspection;
            }
            $sha256 = $inspection['sha256'];
        } else {
            $sha256 = user_profile_remote_fingerprint((string) $source['profile_url']);
            $fingerprintType = 'remote_url';
            if ($sha256 === null) {
                return ['ok' => false, 'message' => 'The current profile picture cannot be verified'];
            }
        }

        $affectedUserIds = [];
        $hashCache = [];
        $users = $conn->query("SELECT id, profile_url FROM users WHERE profile_url IS NOT NULL AND profile_url <> ''");
        if ($users) {
            while ($row = $users->fetch_assoc()) {
                $candidateFingerprint = null;
                if ($fingerprintType === 'content_sha256') {
                    $localPath = user_profile_local_path((string) $row['profile_url']);
                    if ($localPath === null) {
                        continue;
                    }
                    if (!array_key_exists($localPath, $hashCache)) {
                        $candidateHash = hash_file('sha256', $localPath);
                        $hashCache[$localPath] = $candidateHash === false ? null : $candidateHash;
                    }
                    $candidateFingerprint = $hashCache[$localPath];
                } else {
                    $candidateFingerprint = user_profile_remote_fingerprint((string) $row['profile_url']);
                }
                if (is_string($candidateFingerprint) && hash_equals($sha256, $candidateFingerprint)) {
                    $affectedUserIds[] = (int) $row['id'];
                }
            }
            $users->close();
        }
        if ($affectedUserIds === []) {
            $affectedUserIds[] = $userId;
        }
        $affectedUserIds = array_values(array_unique($affectedUserIds));

        try {
            $conn->begin_transaction();
            $banStmt = $conn->prepare(
                'INSERT INTO user_profile_image_bans
                    (image_sha256, fingerprint_type, source_user_id, original_path, reason, is_active, banned_by_admin_id, banned_at, unbanned_by_admin_id, unbanned_at)
                 VALUES (?, ?, ?, ?, ?, 1, ?, NOW(), NULL, NULL)
                 ON DUPLICATE KEY UPDATE fingerprint_type = VALUES(fingerprint_type), source_user_id = VALUES(source_user_id), original_path = VALUES(original_path),
                    reason = VALUES(reason), is_active = 1, banned_by_admin_id = VALUES(banned_by_admin_id),
                    banned_at = NOW(), unbanned_by_admin_id = NULL, unbanned_at = NULL'
            );
            if (!$banStmt) {
                throw new RuntimeException('Could not save the profile picture ban');
            }
            $originalPath = (string) $source['profile_url'];
            $banStmt->bind_param('ssissi', $sha256, $fingerprintType, $userId, $originalPath, $reason, $adminId);
            if (!$banStmt->execute()) {
                throw new RuntimeException('Could not save the profile picture ban');
            }
            $banId = (int) ($banStmt->insert_id ?: 0);
            $banStmt->close();
            if ($banId === 0) {
                $idStmt = $conn->prepare('SELECT id FROM user_profile_image_bans WHERE image_sha256 = ? LIMIT 1');
                $idStmt->bind_param('s', $sha256);
                $idStmt->execute();
                $banId = (int) ($idStmt->get_result()->fetch_assoc()['id'] ?? 0);
                $idStmt->close();
            }

            $appLogo = 'logo.png';
            $banUserStmt = $conn->prepare(
                'UPDATE users 
                 SET profile_url = ?,
                     is_profile_dp_banned = 1,
                     profile_dp_ban_reason = ?,
                     profile_dp_banned_at = NOW(),
                     profile_dp_banned_by = ?,
                     profile_dp_unbanned_at = NULL,
                     profile_dp_unbanned_by = NULL,
                     updated_at = NOW() 
                 WHERE id = ?'
            );
            if (!$banUserStmt) {
                throw new RuntimeException('Could not prepare statement to update banned profile status');
            }
            foreach ($affectedUserIds as $affectedUserId) {
                $banUserStmt->bind_param('ssii', $appLogo, $reason, $adminId, $affectedUserId);
                if (!$banUserStmt->execute()) {
                    throw new RuntimeException('Could not update banned user profile status');
                }
            }
            $banUserStmt->close();

            if (!user_profile_admin_log(
                $conn,
                $adminId,
                'ban_user_profile_image',
                $userId,
                ['path' => $source['profile_url']],
                ['ban_id' => $banId, 'sha256' => $sha256, 'fingerprint_type' => $fingerprintType, 'reason' => $reason, 'affected_user_ids' => $affectedUserIds]
            )) {
                throw new RuntimeException('Could not record the profile picture ban audit log');
            }
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        // Dispatch violation notice to all affected users
        require_once __DIR__ . '/moderation_notification_helper.php';
        if (function_exists('moderation_notify_user_dp_banned')) {
            foreach ($affectedUserIds as $affectedUserId) {
                try {
                    moderation_notify_user_dp_banned($conn, (int) $affectedUserId, $reason, $banId);
                } catch (Throwable $notifEx) {
                    error_log("Failed to dispatch user DP ban notice to user {$affectedUserId}: " . $notifEx->getMessage());
                }
            }
        }

        return [
            'ok' => true,
            'message' => 'User profile picture banned and removed successfully',
            'ban_id' => $banId,
            'sha256' => $sha256,
            'fingerprint_type' => $fingerprintType,
            'affected_user_ids' => $affectedUserIds,
        ];
    }
}

if (!function_exists('user_profile_unban_user')) {
    function user_profile_unban_user(mysqli $conn, int $userId, int $adminId): array
    {
        if ($userId <= 0) {
            return ['ok' => false, 'message' => 'A valid user is required'];
        }

        $checkStmt = $conn->prepare('SELECT id, is_profile_dp_banned, profile_url FROM users WHERE id = ? LIMIT 1');
        if (!$checkStmt) {
            return ['ok' => false, 'message' => 'Database error while checking user'];
        }
        $checkStmt->bind_param('i', $userId);
        $checkStmt->execute();
        $userRow = $checkStmt->get_result()->fetch_assoc();
        $checkStmt->close();

        if (!$userRow) {
            return ['ok' => false, 'message' => 'User not found'];
        }

        try {
            $conn->begin_transaction();

            $unbanStmt = $conn->prepare(
                'UPDATE users 
                 SET is_profile_dp_banned = 0,
                     profile_dp_unbanned_at = NOW(),
                     profile_dp_unbanned_by = ?,
                     updated_at = NOW() 
                 WHERE id = ?'
            );
            if (!$unbanStmt) {
                throw new RuntimeException('Could not prepare statement to unban user profile');
            }
            $unbanStmt->bind_param('ii', $adminId, $userId);
            if (!$unbanStmt->execute()) {
                throw new RuntimeException('Could not update user profile ban status');
            }
            $unbanStmt->close();

            // Deactivate any active ban records in user_profile_image_bans for this user
            if (user_profile_ban_ensure_schema($conn)) {
                $deactivateStmt = $conn->prepare(
                    'UPDATE user_profile_image_bans 
                     SET is_active = 0,
                         unbanned_by_admin_id = ?,
                         unbanned_at = NOW() 
                     WHERE source_user_id = ? AND is_active = 1'
                );
                if ($deactivateStmt) {
                    $deactivateStmt->bind_param('ii', $adminId, $userId);
                    $deactivateStmt->execute();
                    $deactivateStmt->close();
                }
            }

            user_profile_admin_log(
                $conn,
                $adminId,
                'unban_user_profile_dp',
                $userId,
                ['is_profile_dp_banned' => 1],
                ['is_profile_dp_banned' => 0]
            );

            $conn->commit();
            return ['ok' => true, 'message' => 'User profile picture ban lifted successfully'];
        } catch (Throwable $e) {
            $conn->rollback();
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }
}
