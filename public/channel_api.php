<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/channel_helper.php';

channel_ensure_schema($conn);

$action = strtolower(trim((string) channel_request_value('action', '')));
$validActions = [
    'list_channels',
    'get_my_channels',
    'get_channel',
    'join_channel',
    'leave_channel',
    'get_members',
    'get_messages',
    'send_message',
    'mark_seen',
];

if ($action === '' || !in_array($action, $validActions, true)) {
    channel_response('error', 'Invalid action', [
        'allowed_actions' => $validActions,
    ], 422);
}

$currentUser = channel_require_api_user($conn);
$currentUserId = (int) $currentUser['id'];

function channel_api_find_channel(mysqli $conn, int $channelId, int $viewerUserId): ?array
{
    foreach (channel_fetch_channels($conn, $viewerUserId) as $channel) {
        if ((int) $channel['id'] === $channelId) {
            return $channel;
        }
    }

    return null;
}

function channel_api_require_member(mysqli $conn, int $channelId, int $userId): string
{
    $role = channel_member_role($conn, $channelId, $userId);
    if ($role === null) {
        channel_response('error', 'Join this channel first', [], 403);
    }

    return $role;
}

function channel_api_find_upload_field(): ?string
{
    foreach (['file', 'media', 'voice_file', 'audio'] as $fieldName) {
        if (isset($_FILES[$fieldName]) && (int) $_FILES[$fieldName]['error'] === UPLOAD_ERR_OK) {
            return $fieldName;
        }
    }

    return null;
}

function channel_api_format_message_row(mysqli $conn, int $messageId): ?array
{
    $stmt = $conn->prepare("
        SELECT
            msg.*,
            u.username,
            COALESCE(NULLIF(u.name, ''), u.username) AS display_name,
            u.profile_url
        FROM channel_messages msg
        JOIN users u ON u.id = msg.sender_id
        WHERE msg.id = ?
        LIMIT 1
    ");
    $stmt->bind_param('i', $messageId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc() ?: null;
    $stmt->close();

    if (!$row) {
        return null;
    }

    $row['id'] = (int) $row['id'];
    $row['channel_id'] = (int) $row['channel_id'];
    $row['sender_id'] = (int) $row['sender_id'];
    $row['media_duration'] = $row['media_duration'] !== null ? (int) $row['media_duration'] : null;
    $row['file_url'] = !empty($row['file_path']) ? channel_build_absolute_url((string) $row['file_path']) : null;
    $row['profile_url'] = !empty($row['profile_url']) ? channel_build_absolute_url((string) $row['profile_url']) : null;

    return $row;
}

switch ($action) {
    case 'list_channels':
        $channels = array_values(array_filter(
            channel_fetch_channels($conn, $currentUserId),
            static fn(array $channel): bool => (int) $channel['is_active'] === 1
        ));

        channel_response('success', 'Channels fetched successfully', [
            'channels' => $channels,
            'current_user_id' => $currentUserId,
        ]);
        break;

    case 'get_my_channels':
        $channels = array_values(array_filter(
            channel_fetch_channels($conn, $currentUserId),
            static fn(array $channel): bool => !empty($channel['is_joined'])
        ));

        channel_response('success', 'Joined channels fetched successfully', [
            'channels' => $channels,
            'current_user_id' => $currentUserId,
        ]);
        break;

    case 'get_channel':
        $channelId = (int) channel_request_value('channel_id', 0);
        if ($channelId <= 0) {
            channel_response('error', 'channel_id is required', [], 422);
        }

        $channel = channel_api_find_channel($conn, $channelId, $currentUserId);
        if (!$channel) {
            channel_response('error', 'Channel not found', [], 404);
        }

        if ((int) $channel['is_active'] !== 1 && empty($channel['is_joined'])) {
            channel_response('error', 'Channel is not available', [], 403);
        }

        if (!empty($channel['is_joined'])) {
            $channel['members'] = channel_fetch_members($conn, $channelId);
            $channel['messages'] = channel_fetch_messages($conn, $channelId, 100, 0);
            channel_touch_member($conn, $channelId, $currentUserId);
        } else {
            $channel['members'] = [];
            $channel['messages'] = [];
            $channel['join_required'] = true;
        }

        channel_response('success', 'Channel fetched successfully', [
            'channel' => $channel,
            'current_user_id' => $currentUserId,
        ]);
        break;

    case 'join_channel':
        $channelId = (int) channel_request_value('channel_id', 0);
        if ($channelId <= 0) {
            channel_response('error', 'channel_id is required', [], 422);
        }

        $channel = channel_api_find_channel($conn, $channelId, $currentUserId);
        if (!$channel) {
            channel_response('error', 'Channel not found', [], 404);
        }

        if ((int) $channel['is_active'] !== 1) {
            channel_response('error', 'This channel is currently disabled', [], 403);
        }

        $role = channel_member_role($conn, $channelId, $currentUserId);
        if ($role === null) {
            channel_join_member($conn, $channelId, $currentUserId, 'member');
            channel_log_activity($conn, $channelId, 'joined_channel', $currentUserId, null, null, [
                'username' => $currentUser['username'] ?? null,
            ]);
            $role = 'member';
        } else {
            channel_touch_member($conn, $channelId, $currentUserId);
        }

        channel_response('success', 'Channel joined successfully', [
            'channel' => channel_fetch_channel_dashboard($conn, $channelId, $currentUserId),
            'member_role' => $role,
            'current_user_id' => $currentUserId,
        ]);
        break;

    case 'leave_channel':
        $channelId = (int) channel_request_value('channel_id', 0);
        if ($channelId <= 0) {
            channel_response('error', 'channel_id is required', [], 422);
        }

        $role = channel_api_require_member($conn, $channelId, $currentUserId);

        $stmt = $conn->prepare("
            UPDATE channel_members
            SET is_active = 0, last_seen_at = NOW()
            WHERE channel_id = ? AND user_id = ?
        ");
        $stmt->bind_param('ii', $channelId, $currentUserId);
        $stmt->execute();
        $stmt->close();

        channel_log_activity($conn, $channelId, 'left_channel', $currentUserId, null, null, [
            'previous_role' => $role,
        ]);

        channel_response('success', 'Channel left successfully', [
            'channel_id' => $channelId,
            'current_user_id' => $currentUserId,
        ]);
        break;

    case 'get_members':
        $channelId = (int) channel_request_value('channel_id', 0);
        if ($channelId <= 0) {
            channel_response('error', 'channel_id is required', [], 422);
        }

        $channel = channel_api_find_channel($conn, $channelId, $currentUserId);
        if (!$channel) {
            channel_response('error', 'Channel not found', [], 404);
        }

        channel_api_require_member($conn, $channelId, $currentUserId);
        channel_touch_member($conn, $channelId, $currentUserId);

        channel_response('success', 'Channel members fetched successfully', [
            'channel' => $channel,
            'members' => channel_fetch_members($conn, $channelId),
            'current_user_id' => $currentUserId,
        ]);
        break;

    case 'get_messages':
        $channelId = (int) channel_request_value('channel_id', 0);
        $limit = (int) channel_request_value('limit', 100);
        $offset = (int) channel_request_value('offset', 0);

        if ($channelId <= 0) {
            channel_response('error', 'channel_id is required', [], 422);
        }

        $limit = max(1, min($limit, 200));
        $offset = max(0, $offset);

        $channel = channel_api_find_channel($conn, $channelId, $currentUserId);
        if (!$channel) {
            channel_response('error', 'Channel not found', [], 404);
        }

        $role = channel_api_require_member($conn, $channelId, $currentUserId);
        channel_touch_member($conn, $channelId, $currentUserId);

        channel_response('success', 'Channel messages fetched successfully', [
            'channel' => $channel,
            'member_role' => $role,
            'messages' => channel_fetch_messages($conn, $channelId, $limit, $offset),
            'pagination' => [
                'limit' => $limit,
                'offset' => $offset,
            ],
            'current_user_id' => $currentUserId,
        ]);
        break;

    case 'send_message':
        $channelId = (int) channel_request_value('channel_id', 0);
        $messageType = strtolower(trim((string) channel_request_value('message_type', 'text')));
        $message = trim((string) channel_request_value('message', ''));
        $mediaDuration = (int) channel_request_value('media_duration', 0);
        $metadata = channel_request_value('metadata', null);

        if ($channelId <= 0) {
            channel_response('error', 'channel_id is required', [], 422);
        }

        if (!in_array($messageType, ['text', 'image', 'voice', 'file'], true)) {
            channel_response('error', 'Invalid message_type', [], 422);
        }

        $channel = channel_api_find_channel($conn, $channelId, $currentUserId);
        if (!$channel) {
            channel_response('error', 'Channel not found', [], 404);
        }

        if ((int) $channel['is_active'] !== 1) {
            channel_response('error', 'This channel is currently disabled', [], 403);
        }

        $role = channel_api_require_member($conn, $channelId, $currentUserId);

        $filePath = null;
        $fileUrl = null;
        $uploadField = channel_api_find_upload_field();
        if ($uploadField !== null) {
            [$filePath, $fileUrl] = channel_handle_media_upload($uploadField, $messageType);
        }

        if ($messageType === 'text' && $message === '') {
            channel_response('error', 'message is required for text messages', [], 422);
        }

        if ($messageType !== 'text' && $filePath === null && $message === '') {
            channel_response('error', 'Upload a media file or provide a caption', [], 422);
        }

        $message = function_exists('mb_substr') ? mb_substr($message, 0, 10000) : substr($message, 0, 10000);

        if (is_array($metadata)) {
            $metadata = json_encode($metadata, JSON_UNESCAPED_SLASHES);
        } elseif (!is_string($metadata) || trim($metadata) === '') {
            $metadata = null;
        }

        $durationValue = $mediaDuration > 0 ? $mediaDuration : null;

        $stmt = $conn->prepare("
            INSERT INTO channel_messages
                (channel_id, sender_id, message, message_type, file_path, media_duration, metadata_json)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param(
            'iisssis',
            $channelId,
            $currentUserId,
            $message,
            $messageType,
            $filePath,
            $durationValue,
            $metadata
        );
        $stmt->execute();
        $messageId = (int) $stmt->insert_id;
        $stmt->close();

        channel_touch_member($conn, $channelId, $currentUserId);
        channel_log_activity($conn, $channelId, 'sent_message', $currentUserId, null, null, [
            'message_id' => $messageId,
            'message_type' => $messageType,
            'member_role' => $role,
        ]);

        $messageRow = channel_api_format_message_row($conn, $messageId);
        if ($messageRow !== null && $fileUrl !== null) {
            $messageRow['file_url'] = $fileUrl;
        }

        channel_response('success', 'Message sent successfully', [
            'channel_id' => $channelId,
            'message' => $messageRow,
            'current_user_id' => $currentUserId,
        ]);
        break;

    case 'mark_seen':
        $channelId = (int) channel_request_value('channel_id', 0);
        if ($channelId <= 0) {
            channel_response('error', 'channel_id is required', [], 422);
        }

        channel_api_require_member($conn, $channelId, $currentUserId);
        channel_touch_member($conn, $channelId, $currentUserId);

        channel_response('success', 'Presence updated successfully', [
            'channel_id' => $channelId,
            'current_user_id' => $currentUserId,
        ]);
        break;
}
