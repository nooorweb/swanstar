<?php
/** Shared Anti-Ban policy. The web owner session is the only writer. */

function antiBanMessage(): string
{
    return 'This user has Anti-Ban. They cannot be kicked or banned from any room, and staff roles cannot ban their account. The main web admin can ban their account without removing Anti-Ban. Only the main web admin can change Anti-Ban.';
}

function antiBanErrorPayload(): array
{
    return ['status' => 'error', 'code' => 'anti_ban_protected',
        'ban_protected' => 1, 'anti_ban' => 1, 'message' => antiBanMessage()];
}

function antiBanSendJson(int $http, array $payload): void
{
    http_response_code($http);
    if (!headers_sent()) {
        header('Content-Type: application/json');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function isUserAntiBanProtected(mysqli $conn, int $userId): bool
{
    if ($userId <= 0) {
        return false;
    }
    // Never cache: removal/enabling must take effect on the next moderation request.
    $stmt = $conn->prepare('SELECT anti_ban FROM users WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int) ($row['anti_ban'] ?? 0) === 1;
}

function assertUserNotAntiBanProtected(mysqli $conn, int $userId): void
{
    if (isUserAntiBanProtected($conn, $userId)) {
        antiBanSendJson(403, antiBanErrorPayload());
    }
}

function antiBanMainWebAdminId(mysqli $conn, int $requestedAdminId = 0): int
{
    $id = (int) ($_SESSION['user_id'] ?? 0);
    $lastActivity = (int) ($_SESSION['admin_last_activity'] ?? 0);
    if ($id <= 0 || ($_SESSION['role'] ?? '') !== 'admin'
        || $lastActivity <= 0 || time() - $lastActivity > 600
        || ($requestedAdminId > 0 && $requestedAdminId !== $id)) {
        return 0;
    }
    // Recheck current DB privileges; a stale or forged role is insufficient.
    $stmt = $conn->prepare("SELECT id FROM admins WHERE id = ? AND role = 'admin' AND is_active = 1 LIMIT 1");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $allowed = (bool) $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $allowed ? $id : 0;
}

function antiBanRequireMainWebAdmin(mysqli $conn, int $requestedAdminId = 0): int
{
    $id = antiBanMainWebAdminId($conn, $requestedAdminId);
    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $foreignOrigin = $origin !== '' && strcasecmp((string) parse_url($origin, PHP_URL_HOST), explode(':', $host)[0]) !== 0;
    if ($id <= 0 || $foreignOrigin || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') {
        antiBanSendJson(403, ['status' => 'error', 'code' => 'forbidden',
            'message' => 'Only the main web admin can change Anti-Ban.']);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        antiBanSendJson(405, ['status' => 'error', 'message' => 'POST required']);
    }
    $_SESSION['admin_last_activity'] = time();
    return $id;
}

/** Locks the same user row as the setter to serialize room removals with enabling. */
function antiBanLockModerationTarget(mysqli $conn, int $userId): void
{
    $stmt = $conn->prepare('SELECT anti_ban FROM users WHERE id = ? FOR UPDATE');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ((int) ($row['anti_ban'] ?? 0) === 1) {
        $conn->rollback();
        antiBanSendJson(403, antiBanErrorPayload());
    }
}

function antiBanSetProtection(mysqli $conn, int $userId, int $enabled, int $requestedAdminId = 0): array
{
    $adminId = antiBanRequireMainWebAdmin($conn, $requestedAdminId);
    if ($userId <= 0) {
        antiBanSendJson(400, ['status' => 'error', 'message' => 'target_user_id is required']);
    }
    $enabled = $enabled ? 1 : 0;
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare('SELECT id, anti_ban, anti_ban_set_by, anti_ban_set_at FROM users WHERE id = ? FOR UPDATE');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $before = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$before) {
            $conn->rollback();
            antiBanSendJson(404, ['status' => 'error', 'message' => 'User not found']);
        }
        if ($enabled) {
            $stmt = $conn->prepare('UPDATE users SET anti_ban = 1, anti_ban_set_by = ?, anti_ban_set_at = NOW(), room_kick_ban_protected = 1, room_kick_ban_protected_by = ?, room_kick_ban_protected_at = NOW() WHERE id = ?');
            $stmt->bind_param('iii', $adminId, $adminId, $userId);
        } else {
            $stmt = $conn->prepare('UPDATE users SET anti_ban = 0, anti_ban_set_by = NULL, anti_ban_set_at = NULL, room_kick_ban_protected = 0, room_kick_ban_protected_by = NULL, room_kick_ban_protected_at = NULL WHERE id = ?');
            $stmt->bind_param('i', $userId);
        }
        $stmt->execute();
        $stmt->close();
        if ($enabled) {
            // Expire both ban stores, including readers that only inspect the expiry.
            foreach (['DELETE FROM room_kickouts WHERE user_id = ?',
                'UPDATE user_bans SET is_active = 0, banned_until = NOW(), unbanned_at = NOW(), unbanned_by = ' . $adminId . ' WHERE user_id = ?',
                'UPDATE room_blocked_users SET is_active = 0, expires_at = NOW() WHERE user_id = ?'] as $sql) {
                $stmt = $conn->prepare($sql);
                $stmt->bind_param('i', $userId);
                $stmt->execute();
                $stmt->close();
            }
        }
        $action = $enabled ? 'set_anti_ban' : 'remove_anti_ban';
        $old = json_encode($before);
        $new = json_encode(['anti_ban' => $enabled, 'set_by' => $enabled ? $adminId : null]);
        $stmt = $conn->prepare('INSERT INTO admin_logs (admin_id, action, target_user_id, old_value, new_value) VALUES (?, ?, ?, ?, ?)');
        $stmt->bind_param('isiss', $adminId, $action, $userId, $old, $new);
        $stmt->execute();
        $stmt->close();
        $stmt = $conn->prepare('SELECT anti_ban_set_by, anti_ban_set_at FROM users WHERE id = ?');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $metadata = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $conn->commit();
        return array_merge(['status' => 'success', 'anti_ban' => $enabled,
            'ban_protected' => $enabled, 'room_kick_ban_protected' => $enabled], $metadata);
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('Anti-Ban update failed: ' . $e->getMessage());
        antiBanSendJson(500, ['status' => 'error', 'message' => 'Could not update Anti-Ban.']);
    }
}

/** Socket callers must reject before changing seats, broadcasting, or disconnecting. */
function antiBanSocketRejection(mysqli $conn, string $event, array $payload): ?array
{
    if (!in_array($event, ['user:kicked', 'user:banned', 'user:blocked', 'kick_user', 'ban_user', 'block_user'], true)) {
        return null;
    }
    $id = (int) ($payload['target_user_id'] ?? $payload['user_id'] ?? 0);
    if (!isUserAntiBanProtected($conn, $id)) {
        return null;
    }
    // An enforced account ban must still eject the user; never trust payload bypass flags.
    $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? AND is_banned = 1 AND (ban_expires_at IS NULL OR ban_expires_at > NOW()) LIMIT 1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $banned = (bool) $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $banned ? null : antiBanErrorPayload();
}
