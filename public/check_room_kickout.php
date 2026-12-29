<?php
/**
 * Check if a user is kicked from a specific room (temporary kickout).
 */

function checkRoomKickout($conn, $user_id, $room_id)
{
    $user_id = (int) $user_id;
    $room_id = (int) $room_id;
    if ($user_id <= 0 || $room_id <= 0 || !$conn) {
        return null;
    }

    try {
        $stmt = $conn->prepare("
            SELECT id, expires_at, kicked_at, kicked_by
            FROM room_kickouts
            WHERE room_id = ?
              AND user_id = ?
              AND expires_at > NOW()
            ORDER BY expires_at DESC
            LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('ii', $room_id, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if (!$result || $result->num_rows === 0) {
            $stmt->close();
            return null;
        }
        $kickout = $result->fetch_assoc();
        $stmt->close();

        $expires_at = strtotime($kickout['expires_at']);
        $remaining_seconds = max(0, $expires_at - time());
        $duration = '';
        $kicked_at_ts = !empty($kickout['kicked_at']) ? strtotime($kickout['kicked_at']) : false;
        if ($kicked_at_ts !== false && $expires_at > $kicked_at_ts) {
            $ban_seconds = $expires_at - $kicked_at_ts;
            if ($ban_seconds >= 86400) {
                $days = (int) floor($ban_seconds / 86400);
                $duration = $days . ' day' . ($days !== 1 ? 's' : '');
            } elseif ($ban_seconds >= 3600) {
                $hours = (int) floor($ban_seconds / 3600);
                $duration = $hours . ' hour' . ($hours !== 1 ? 's' : '');
            } elseif ($ban_seconds >= 60) {
                $mins = (int) floor($ban_seconds / 60);
                $duration = $mins . ' minute' . ($mins !== 1 ? 's' : '');
            } else {
                $duration = $ban_seconds . ' second' . ($ban_seconds !== 1 ? 's' : '');
            }
        }
        $duration_message = $duration !== '' ? $duration : 'a limited time';
        $remaining_message = $remaining_seconds . ' second' . ($remaining_seconds !== 1 ? 's' : '');
        if ($remaining_seconds >= 86400) {
            $days = floor($remaining_seconds / 86400);
            $remaining_message = $days . ' day' . ($days !== 1 ? 's' : '');
        } elseif ($remaining_seconds >= 3600) {
            $hours = floor($remaining_seconds / 3600);
            $remaining_message = $hours . ' hour' . ($hours !== 1 ? 's' : '');
        } elseif ($remaining_seconds >= 60) {
            $mins = floor($remaining_seconds / 60);
            $remaining_message = $mins . ' minute' . ($mins !== 1 ? 's' : '');
        }

        return [
            'is_kicked' => true,
            'code' => 'kicked',
            'action' => 'kick',
            'duration' => $duration,
            'duration_message' => $duration_message,
            'expires_at' => $kickout['expires_at'],
            'kicked_at' => $kickout['kicked_at'] ?? null,
            'remaining_seconds' => $remaining_seconds,
            'remaining_message' => $remaining_message,
            'message' => "You are kicked out from this room for {$duration_message}. You can join again after {$remaining_message}.",
        ];
    } catch (Exception $e) {
        error_log('Error checking room kickout: ' . $e->getMessage());
        return null;
    }
}
