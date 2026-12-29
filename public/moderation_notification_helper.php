<?php
/**
 * MODERATION NOTIFICATION HELPER
 * Dispatches automated violation notices to users when profile pictures (User DP)
 * or room pictures (Room DP) are banned by administration.
 * Integrates with assistant_send_notice for in-app delivery + FCM push + WebSockets.
 */
declare(strict_types=1);

require_once __DIR__ . '/assistant_helper.php';

if (!function_exists('moderation_notify_user_dp_banned')) {
    /**
     * Notify a user that their profile picture has been banned.
     *
     * @param mysqli $conn
     * @param int $userId
     * @param string $reason
     * @param int $banId
     * @return array
     */
    function moderation_notify_user_dp_banned(mysqli $conn, int $userId, string $reason, int $banId = 0): array
    {
        if ($userId <= 0) {
            return ['ok' => false, 'error' => 'Invalid user ID'];
        }

        $reason = trim($reason);
        if ($reason === '') {
            $reason = 'Violation of community terms and safety standards';
        }

        $title = 'Profile Picture Violation Notice';
        $content = "Dear user, your profile picture has been removed and blocked by system administration for violating our community terms and guidelines. Reason: {$reason}. Please update your profile with a picture that complies with our community standards.";

        $metadata = [
            'action' => 'profile_dp_banned',
            'type' => 'moderation_ban',
            'ban_type' => 'user_profile_image',
            'ban_id' => $banId,
            'reason' => $reason,
            'timestamp' => date('Y-m-d H:i:s'),
        ];

        return assistant_send_notice($conn, $userId, $title, $content, 'system', $metadata);
    }
}

if (!function_exists('moderation_notify_room_dp_banned')) {
    /**
     * Notify a room creator/owner that their room picture has been banned.
     *
     * @param mysqli $conn
     * @param int $creatorId
     * @param int $roomId
     * @param string $roomName
     * @param string $reason
     * @param int $banId
     * @return array
     */
    function moderation_notify_room_dp_banned(mysqli $conn, int $creatorId, int $roomId, string $roomName, string $reason, int $banId = 0): array
    {
        if ($creatorId <= 0) {
            return ['ok' => false, 'error' => 'Invalid creator user ID'];
        }

        $reason = trim($reason);
        if ($reason === '') {
            $reason = 'Violation of community terms and safety standards';
        }

        $roomName = trim($roomName);
        if ($roomName === '') {
            $roomName = 'Room #' . $roomId;
        }

        $title = 'Room Picture Violation Notice';
        $content = "Dear user, the picture for your room \"{$roomName}\" (Room ID: {$roomId}) has been removed and blocked by system administration for violating our community terms and guidelines. Reason: {$reason}. The default Swan Star logo will be shown, and room picture changes are disabled until an administrator lifts this ban. After the ban is lifted, please upload a picture that complies with our community standards.";

        $metadata = [
            'action' => 'room_dp_banned',
            'type' => 'moderation_ban',
            'ban_type' => 'room_profile_image',
            'room_id' => $roomId,
            'room_name' => $roomName,
            'ban_id' => $banId,
            'reason' => $reason,
            'timestamp' => date('Y-m-d H:i:s'),
        ];

        return assistant_send_notice($conn, $creatorId, $title, $content, 'system', $metadata);
    }
}
