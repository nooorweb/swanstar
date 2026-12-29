<?php

if (!function_exists('room_profile_ban_ensure_schema')) {
    function room_profile_ban_ensure_schema(mysqli $conn): bool
    {
        return true;
    }
}

if (!function_exists('room_profile_is_room_dp_banned')) {
    function room_profile_is_room_dp_banned(mysqli $conn, int $roomId): array
    {
        if ($roomId <= 0) {
            return ['ok' => false, 'is_banned' => false, 'reason' => null];
        }
        if (!room_profile_ban_ensure_schema($conn)) {
            return ['ok' => false, 'is_banned' => false, 'reason' => null];
        }

        $stmt = $conn->prepare(
            'SELECT is_room_dp_banned, room_dp_ban_id, room_dp_ban_reason, room_dp_banned_at
             FROM rooms WHERE id = ? LIMIT 1'
        );
        if (!$stmt) {
            return ['ok' => false, 'is_banned' => false, 'reason' => null];
        }
        $stmt->bind_param('i', $roomId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($row && !empty($row['is_room_dp_banned'])) {
            return [
                'ok' => true,
                'is_banned' => true,
                'ban_id' => isset($row['room_dp_ban_id']) ? (int) $row['room_dp_ban_id'] : null,
                'reason' => (string) ($row['room_dp_ban_reason'] ?? ''),
                'banned_at' => $row['room_dp_banned_at'] ?? null,
            ];
        }

        return ['ok' => true, 'is_banned' => false, 'reason' => null];
    }
}

if (!function_exists('room_profile_allowed_mimes')) {
    function room_profile_allowed_mimes(): array
    {
        return [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];
    }
}

if (!function_exists('room_profile_inspect_bytes')) {
    function room_profile_inspect_bytes(string $bytes): array
    {
        $size = strlen($bytes);
        if ($size < 1) {
            return ['ok' => false, 'message' => 'Room picture is empty'];
        }
        if ($size > 5 * 1024 * 1024) {
            return ['ok' => false, 'message' => 'File size too large. Maximum size is 5MB'];
        }

        $imageInfo = @getimagesizefromstring($bytes);
        if ($imageInfo === false) {
            return ['ok' => false, 'message' => 'File is not a valid image'];
        }

        $mime = strtolower((string) ($imageInfo['mime'] ?? ''));
        $allowed = room_profile_allowed_mimes();
        if (!isset($allowed[$mime])) {
            return ['ok' => false, 'message' => 'Invalid file type. Allowed: JPG, JPEG, PNG, GIF, WEBP'];
        }

        return [
            'ok' => true,
            'sha256' => hash('sha256', $bytes),
            'mime' => $mime,
            'extension' => $allowed[$mime],
            'size' => $size,
        ];
    }
}

if (!function_exists('room_profile_inspect_file')) {
    function room_profile_inspect_file(string $path): array
    {
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            return ['ok' => false, 'message' => 'Room picture file could not be read'];
        }

        $size = filesize($path);
        if ($size === false || $size < 1) {
            return ['ok' => false, 'message' => 'Room picture is empty'];
        }
        if ($size > 5 * 1024 * 1024) {
            return ['ok' => false, 'message' => 'File size too large. Maximum size is 5MB'];
        }

        $imageInfo = @getimagesize($path);
        if ($imageInfo === false) {
            return ['ok' => false, 'message' => 'File is not a valid image'];
        }

        $mime = strtolower((string) ($imageInfo['mime'] ?? ''));
        $allowed = room_profile_allowed_mimes();
        if (!isset($allowed[$mime])) {
            return ['ok' => false, 'message' => 'Invalid file type. Allowed: JPG, JPEG, PNG, GIF, WEBP'];
        }

        $sha256 = hash_file('sha256', $path);
        if ($sha256 === false) {
            return ['ok' => false, 'message' => 'Room picture hash could not be calculated'];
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

if (!function_exists('room_profile_decode_data_uri')) {
    function room_profile_decode_data_uri(string $value): array
    {
        if (!preg_match('/^data:(image\/(?:jpeg|jpg|png|gif|webp));base64,(.+)$/is', trim($value), $matches)) {
            return ['ok' => false, 'message' => 'Remote image URLs are not allowed. Upload an image file instead'];
        }

        $bytes = base64_decode(preg_replace('/\s+/', '', $matches[2]), true);
        if ($bytes === false) {
            return ['ok' => false, 'message' => 'Invalid base64 image data'];
        }

        $inspection = room_profile_inspect_bytes($bytes);
        if (!$inspection['ok']) {
            return $inspection;
        }
        $inspection['bytes'] = $bytes;
        return $inspection;
    }
}

if (!function_exists('room_profile_hash_is_banned')) {
    function room_profile_hash_is_banned(mysqli $conn, string $sha256): bool
    {
        if (!room_profile_ban_ensure_schema($conn)) {
            throw new RuntimeException('Room picture moderation storage is unavailable');
        }
        $stmt = $conn->prepare('SELECT id FROM room_profile_image_bans WHERE image_sha256 = ? AND is_active = 1 LIMIT 1');
        if (!$stmt) {
            throw new RuntimeException('Room picture moderation check failed');
        }
        $stmt->bind_param('s', $sha256);
        $stmt->execute();
        $isBanned = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $isBanned;
    }
}

if (!function_exists('room_profile_upload_allowed')) {
    function room_profile_upload_allowed(mysqli $conn, string $sha256): array
    {
        try {
            if (room_profile_hash_is_banned($conn, $sha256)) {
                return ['ok' => false, 'message' => 'This room picture has been blocked by an administrator'];
            }
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
        return ['ok' => true];
    }
}

if (!function_exists('room_profile_local_path')) {
    function room_profile_local_path(?string $storedPath): ?string
    {
        $storedPath = trim((string) $storedPath);
        if ($storedPath === '' || preg_match('#^https?://#i', $storedPath)) {
            return null;
        }

        $base = realpath(__DIR__ . '/uploads/room_profiles');
        $candidate = realpath(__DIR__ . '/' . ltrim(str_replace('\\', '/', $storedPath), '/'));
        if ($base === false || $candidate === false) {
            return null;
        }
        $basePrefix = rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (strncmp($candidate, $basePrefix, strlen($basePrefix)) !== 0) {
            return null;
        }
        return $candidate;
    }
}

if (!function_exists('room_profile_backup_and_delete')) {
    function room_profile_backup_and_delete(?string $storedPath): bool
    {
        $absolutePath = room_profile_local_path($storedPath);
        if ($absolutePath === null || !is_file($absolutePath)) {
            return false;
        }

        $backupDir = __DIR__ . '/uploads/room_profiles/backup/';
        if (!is_dir($backupDir) && !@mkdir($backupDir, 0755, true) && !is_dir($backupDir)) {
            return false;
        }
        $backupPath = $backupDir . basename($absolutePath) . '_' . time();
        if (!@copy($absolutePath, $backupPath)) {
            return false;
        }
        return @unlink($absolutePath);
    }
}

if (!function_exists('room_profile_absolute_url')) {
    function room_profile_absolute_url(?string $path): string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        $host = preg_replace('/[^a-zA-Z0-9.:-]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'swanstarvoice.online'));
        return 'https://' . ($host ?: 'swanstarvoice.online') . '/' . ltrim($path, '/');
    }
}

if (!function_exists('room_profile_admin_log')) {
    function room_profile_admin_log(mysqli $conn, int $adminId, string $action, ?int $targetUserId, $oldValue, $newValue): bool
    {
        $stmt = $conn->prepare('INSERT INTO admin_logs (admin_id, action, target_user_id, old_value, new_value, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
        if (!$stmt) {
            return false;
        }
        $target = $targetUserId ?: null;
        $oldJson = is_string($oldValue) ? $oldValue : json_encode($oldValue, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $newJson = is_string($newValue) ? $newValue : json_encode($newValue, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $stmt->bind_param('isiss', $adminId, $action, $target, $oldJson, $newJson);
        $logged = $stmt->execute();
        $stmt->close();
        return $logged;
    }
}

if (!function_exists('room_profile_ban_current')) {
    function room_profile_ban_current(mysqli $conn, int $roomId, int $adminId, string $reason): array
    {
        $reason = trim($reason);
        $reasonLength = function_exists('mb_strlen') ? mb_strlen($reason) : strlen($reason);
        if ($roomId <= 0) {
            return ['ok' => false, 'message' => 'A valid room is required'];
        }
        if ($reasonLength < 1 || $reasonLength > 500) {
            return ['ok' => false, 'message' => 'Ban reason is required and must not exceed 500 characters'];
        }
        if (!room_profile_ban_ensure_schema($conn)) {
            return ['ok' => false, 'message' => 'Room picture moderation storage is unavailable'];
        }

        $sourceStmt = $conn->prepare('SELECT id, creator_id, room_profile FROM rooms WHERE id = ? LIMIT 1');
        $sourceStmt->bind_param('i', $roomId);
        $sourceStmt->execute();
        $source = $sourceStmt->get_result()->fetch_assoc();
        $sourceStmt->close();
        if (!$source) {
            return ['ok' => false, 'message' => 'Room not found'];
        }
        if (empty($source['room_profile'])) {
            return ['ok' => false, 'message' => 'This room does not have a picture to ban'];
        }

        $sourcePath = room_profile_local_path((string) $source['room_profile']);
        if ($sourcePath === null) {
            return ['ok' => false, 'message' => 'The current room picture is not a valid local upload'];
        }
        $inspection = room_profile_inspect_file($sourcePath);
        if (!$inspection['ok']) {
            return $inspection;
        }
        $sha256 = $inspection['sha256'];

        $affected = [];
        $pathsToDelete = [];
        $allRooms = $conn->query("SELECT id, creator_id, room_profile FROM rooms WHERE room_profile IS NOT NULL AND room_profile <> ''");
        if ($allRooms) {
            while ($row = $allRooms->fetch_assoc()) {
                $localPath = room_profile_local_path((string) $row['room_profile']);
                if ($localPath === null) {
                    continue;
                }
                $candidateHash = hash_file('sha256', $localPath);
                if ($candidateHash !== false && hash_equals($sha256, $candidateHash)) {
                    $affected[] = ['room_id' => (int) $row['id'], 'creator_id' => (int) $row['creator_id']];
                    $pathsToDelete[(string) $row['room_profile']] = true;
                }
            }
            $allRooms->close();
        }
        if ($affected === []) {
            $affected[] = ['room_id' => $roomId, 'creator_id' => (int) $source['creator_id']];
            $pathsToDelete[(string) $source['room_profile']] = true;
        }

        try {
            $conn->begin_transaction();
            $banStmt = $conn->prepare(
                'INSERT INTO room_profile_image_bans
                    (image_sha256, source_room_id, source_creator_id, original_path, reason, is_active, banned_by_admin_id, banned_at, unbanned_by_admin_id, unbanned_at)
                 VALUES (?, ?, ?, ?, ?, 1, ?, NOW(), NULL, NULL)
                 ON DUPLICATE KEY UPDATE source_room_id = VALUES(source_room_id), source_creator_id = VALUES(source_creator_id),
                    original_path = VALUES(original_path), reason = VALUES(reason), is_active = 1,
                    banned_by_admin_id = VALUES(banned_by_admin_id), banned_at = NOW(), unbanned_by_admin_id = NULL, unbanned_at = NULL'
            );
            if (!$banStmt) {
                throw new RuntimeException('Could not save the room picture ban');
            }
            $sourceCreatorId = (int) $source['creator_id'];
            $sourceOriginalPath = (string) $source['room_profile'];
            $banStmt->bind_param('siissi', $sha256, $roomId, $sourceCreatorId, $sourceOriginalPath, $reason, $adminId);
            if (!$banStmt->execute()) {
                throw new RuntimeException('Could not save the room picture ban');
            }
            $banId = (int) ($banStmt->insert_id ?: 0);
            $banStmt->close();
            if ($banId === 0) {
                $idStmt = $conn->prepare('SELECT id FROM room_profile_image_bans WHERE image_sha256 = ? LIMIT 1');
                $idStmt->bind_param('s', $sha256);
                $idStmt->execute();
                $banId = (int) ($idStmt->get_result()->fetch_assoc()['id'] ?? 0);
                $idStmt->close();
            }

            $appLogo = 'logo.png';
            $clearStmt = $conn->prepare(
                'UPDATE rooms
                 SET room_profile = ?,
                     is_room_dp_banned = 1,
                     room_dp_ban_id = ?,
                     room_dp_ban_reason = ?,
                     room_dp_banned_at = NOW(),
                     room_dp_banned_by = ?,
                     room_dp_unbanned_at = NULL,
                     room_dp_unbanned_by = NULL,
                     updated_at = NOW()
                 WHERE id = ?'
            );
            if (!$clearStmt) {
                throw new RuntimeException('Could not prepare the room picture lock');
            }
            foreach ($affected as $affectedRoom) {
                $affectedRoomId = (int) $affectedRoom['room_id'];
                $clearStmt->bind_param('sisii', $appLogo, $banId, $reason, $adminId, $affectedRoomId);
                if (!$clearStmt->execute()) {
                    throw new RuntimeException('Could not remove and lock the banned room picture');
                }
            }
            $clearStmt->close();

            if (!room_profile_admin_log(
                $conn,
                $adminId,
                'ban_room_profile',
                (int) $source['creator_id'],
                ['room_id' => $roomId, 'path' => $source['room_profile']],
                ['ban_id' => $banId, 'sha256' => $sha256, 'reason' => $reason, 'affected_room_ids' => array_column($affected, 'room_id')]
            )) {
                throw new RuntimeException('Could not record the room picture ban audit log');
            }
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            return ['ok' => false, 'message' => $e->getMessage()];
        }

        foreach (array_keys($pathsToDelete) as $storedPath) {
            room_profile_backup_and_delete($storedPath);
        }

        // Dispatch violation notices to affected room creators
        require_once __DIR__ . '/moderation_notification_helper.php';
        if (function_exists('moderation_notify_room_dp_banned')) {
            $roomNames = [];
            $roomIdsList = array_values(array_unique(array_filter(array_map('intval', array_column($affected, 'room_id')))));
            if (!empty($roomIdsList)) {
                $rPlaceholders = implode(',', array_fill(0, count($roomIdsList), '?'));
                $rStmt = $conn->prepare("SELECT id, name FROM rooms WHERE id IN ({$rPlaceholders})");
                if ($rStmt) {
                    $rStmt->bind_param(str_repeat('i', count($roomIdsList)), ...$roomIdsList);
                    $rStmt->execute();
                    $rRes = $rStmt->get_result();
                    while ($rRow = $rRes->fetch_assoc()) {
                        $roomNames[(int) $rRow['id']] = (string) ($rRow['name'] ?? '');
                    }
                    $rStmt->close();
                }
            }

            foreach ($affected as $affectedRoom) {
                $affRoomId = (int) ($affectedRoom['room_id'] ?? 0);
                $affCreatorId = (int) ($affectedRoom['creator_id'] ?? 0);
                if ($affCreatorId <= 0) {
                    continue;
                }
                $affRoomName = $roomNames[$affRoomId] ?? ('Room #' . $affRoomId);
                try {
                    moderation_notify_room_dp_banned($conn, $affCreatorId, $affRoomId, $affRoomName, $reason, $banId);
                } catch (Throwable $notifEx) {
                    error_log("Failed to dispatch room DP ban notice to creator {$affCreatorId} for room {$affRoomId}: " . $notifEx->getMessage());
                }
            }
        }

        return [
            'ok' => true,
            'message' => 'Room picture banned and removed; affected rooms are locked from uploading a new picture until this ban is lifted',
            'ban_id' => $banId,
            'sha256' => $sha256,
            'affected_room_ids' => array_values(array_map('intval', array_column($affected, 'room_id'))),
        ];
    }
}

if (!function_exists('room_profile_unban')) {
    function room_profile_unban(mysqli $conn, int $banId, int $adminId): array
    {
        if ($banId <= 0 || !room_profile_ban_ensure_schema($conn)) {
            return ['ok' => false, 'message' => 'Invalid room picture ban'];
        }
        $stmt = $conn->prepare('SELECT id, image_sha256, source_creator_id, is_active FROM room_profile_image_bans WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $banId);
        $stmt->execute();
        $ban = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$ban) {
            return ['ok' => false, 'message' => 'Room picture ban not found'];
        }
        if ((int) $ban['is_active'] !== 1) {
            $unlock = $conn->prepare(
                'UPDATE rooms
                 SET is_room_dp_banned = 0,
                     room_dp_unbanned_at = NOW(),
                     room_dp_unbanned_by = ?,
                     updated_at = NOW()
                 WHERE room_dp_ban_id = ? AND is_room_dp_banned = 1'
            );
            if ($unlock) {
                $unlock->bind_param('ii', $adminId, $banId);
                $unlock->execute();
                $unlock->close();
            }
            return ['ok' => true, 'message' => 'Room picture ban lifted and affected rooms can upload a new picture again'];
        }

        try {
            $conn->begin_transaction();
            $update = $conn->prepare('UPDATE room_profile_image_bans SET is_active = 0, unbanned_by_admin_id = ?, unbanned_at = NOW() WHERE id = ? AND is_active = 1');
            $update->bind_param('ii', $adminId, $banId);
            $update->execute();
            $changed = $update->affected_rows > 0;
            $update->close();
            if (!$changed) {
                throw new RuntimeException('Room picture could not be unbanned');
            }

            $unlock = $conn->prepare(
                'UPDATE rooms
                 SET is_room_dp_banned = 0,
                     room_dp_unbanned_at = NOW(),
                     room_dp_unbanned_by = ?,
                     updated_at = NOW()
                 WHERE room_dp_ban_id = ? AND is_room_dp_banned = 1'
            );
            if (!$unlock) {
                throw new RuntimeException('Could not prepare the room picture unlock');
            }
            $unlock->bind_param('ii', $adminId, $banId);
            if (!$unlock->execute()) {
                throw new RuntimeException('Could not unlock the affected rooms');
            }
            $unlock->close();
            if (!room_profile_admin_log(
                $conn,
                $adminId,
                'unban_room_profile',
                (int) ($ban['source_creator_id'] ?? 0),
                ['ban_id' => $banId, 'sha256' => $ban['image_sha256'], 'active' => true],
                ['ban_id' => $banId, 'sha256' => $ban['image_sha256'], 'active' => false]
            )) {
                throw new RuntimeException('Could not record the room picture unban audit log');
            }
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            return ['ok' => false, 'message' => $e->getMessage()];
        }
        return ['ok' => true, 'message' => 'Room picture ban lifted and affected rooms can upload a new picture again'];
    }
}

if (!function_exists('room_profile_unban_room')) {
    function room_profile_unban_room(mysqli $conn, int $roomId, int $adminId): array
    {
        if ($roomId <= 0 || !room_profile_ban_ensure_schema($conn)) {
            return ['ok' => false, 'message' => 'A valid room ID is required'];
        }

        $stmt = $conn->prepare('SELECT id, creator_id, is_room_dp_banned, room_dp_ban_id, room_dp_ban_reason FROM rooms WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Database error while checking room'];
        }
        $stmt->bind_param('i', $roomId);
        $stmt->execute();
        $room = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$room) {
            return ['ok' => false, 'message' => 'Room not found'];
        }

        $banId = (int) ($room['room_dp_ban_id'] ?? 0);

        if ($banId > 0) {
            $unbanResult = room_profile_unban($conn, $banId, $adminId);
            if (!empty($unbanResult['ok'])) {
                return $unbanResult;
            }
        }

        try {
            $conn->begin_transaction();

            $unlock = $conn->prepare(
                'UPDATE rooms
                 SET is_room_dp_banned = 0,
                     room_dp_unbanned_at = NOW(),
                     room_dp_unbanned_by = ?,
                     updated_at = NOW()
                 WHERE id = ?'
            );
            if (!$unlock) {
                throw new RuntimeException('Could not prepare statement to unban room picture');
            }
            $unlock->bind_param('ii', $adminId, $roomId);
            if (!$unlock->execute()) {
                throw new RuntimeException('Could not update room picture ban status');
            }
            $unlock->close();

            if ($banId > 0) {
                $deactivate = $conn->prepare(
                    'UPDATE room_profile_image_bans
                     SET is_active = 0,
                         unbanned_by_admin_id = ?,
                         unbanned_at = NOW()
                     WHERE id = ? AND is_active = 1'
                );
                if ($deactivate) {
                    $deactivate->bind_param('ii', $adminId, $banId);
                    $deactivate->execute();
                    $deactivate->close();
                }
            }

            room_profile_admin_log(
                $conn,
                $adminId,
                'unban_room_profile_dp',
                (int) ($room['creator_id'] ?? 0),
                ['room_id' => $roomId, 'ban_id' => $banId, 'is_room_dp_banned' => (int) $room['is_room_dp_banned']],
                ['room_id' => $roomId, 'ban_id' => $banId, 'is_room_dp_banned' => 0]
            );

            $conn->commit();
            return ['ok' => true, 'message' => 'Room picture ban lifted and room can upload a new picture again'];
        } catch (Throwable $e) {
            $conn->rollback();
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }
}

if (!function_exists('room_profile_list_bans')) {
    function room_profile_list_bans(mysqli $conn, int $limit = 100, int $offset = 0): array
    {
        if (!room_profile_ban_ensure_schema($conn)) {
            return [];
        }
        $limit = max(1, min(200, $limit));
        $offset = max(0, $offset);
        $sql = "SELECT b.*, u.name AS creator_name, u.username AS creator_username
                FROM room_profile_image_bans b
                LEFT JOIN users u ON u.id = b.source_creator_id
                ORDER BY b.is_active DESC, b.banned_at DESC, b.id DESC
                LIMIT {$limit} OFFSET {$offset}";
        $result = $conn->query($sql);
        $rows = [];
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $row['id'] = (int) $row['id'];
                $row['source_room_id'] = $row['source_room_id'] !== null ? (int) $row['source_room_id'] : null;
                $row['source_creator_id'] = $row['source_creator_id'] !== null ? (int) $row['source_creator_id'] : null;
                $row['banned_by_admin_id'] = (int) $row['banned_by_admin_id'];
                $row['unbanned_by_admin_id'] = $row['unbanned_by_admin_id'] !== null ? (int) $row['unbanned_by_admin_id'] : null;
                $row['is_active'] = (int) $row['is_active'];
                $rows[] = $row;
            }
            $result->close();
        }
        return $rows;
    }
}
