<?php
/**
 * Check if a user is banned/suspended from a specific room.
 * Active ban = is_active=1 and banned_until in the future (or permanent/null treated as active if is_active=1).
 */

function checkRoomBan($conn, $user_id, $room_id)
{
    $user_id = (int) $user_id;
    $room_id = (int) $room_id;
    if ($user_id <= 0 || $room_id <= 0 || !$conn) {
        return null;
    }

    try {
        $stmt = $conn->prepare("
            SELECT id, ban_duration, banned_until, ban_reason, banned_by, created_at
            FROM user_bans
            WHERE user_id = ?
              AND room_id = ?
              AND is_active = 1
              AND (banned_until IS NULL OR banned_until > NOW())
            ORDER BY banned_until DESC
            LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('ii', $user_id, $room_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if (!$result || $result->num_rows === 0) {
            $stmt->close();
            return null;
        }
        $ban = $result->fetch_assoc();
        $stmt->close();

        $message = 'You are blocked from this room.';

        return [
            'is_banned' => true,
            'code' => 'blocked',
            'action' => 'block',
            'ban_duration' => $ban['ban_duration'] ?? null,
            'banned_until' => $ban['banned_until'] ?? null,
            'ban_reason' => $ban['ban_reason'] ?? null,
            'banned_by' => isset($ban['banned_by']) ? (int) $ban['banned_by'] : null,
            'message' => $message,
        ];
    } catch (Exception $e) {
        error_log('Error checking room ban: ' . $e->getMessage());
        return null;
    }
}

function roomBanErrorPayload(array $banInfo): array
{
    return [
        'status' => 'error',
        'code' => $banInfo['code'] ?? 'blocked',
        'action' => $banInfo['action'] ?? 'block',
        'message' => $banInfo['message'] ?? 'You are blocked from this room.',
        'expires_at' => $banInfo['banned_until'] ?? null,
        'ban_info' => [
            'ban_duration' => $banInfo['ban_duration'] ?? null,
            'banned_until' => $banInfo['banned_until'] ?? null,
            'ban_reason' => $banInfo['ban_reason'] ?? null,
        ],
    ];
}
