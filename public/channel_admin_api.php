<?php
require_once __DIR__ . '/admin/src/function.php';
require_once __DIR__ . '/channel_helper.php';

if (!isset($_SESSION['user_id'])) {
    channel_response('error', 'Admin login required', [], 401);
}

if (!check_access('channel_management') && !check_access('chat_management')) {
    channel_response('error', 'You do not have permission to manage channels', [], 403);
}

channel_ensure_schema($conn);

$currentAdminId = (int) $_SESSION['user_id'];
$action = strtolower(trim((string) channel_request_value('action', '')));
$validActions = [
    'list_channels',
    'create_channel',
    'update_channel',
    'get_channel_dashboard',
    'set_member_role',
    'remove_member',
    'toggle_channel_status',
    'delete_message',
];

if ($action === '' || !in_array($action, $validActions, true)) {
    channel_response('error', 'Invalid action', [
        'allowed_actions' => $validActions,
    ], 422);
}

function channel_admin_find_channel(mysqli $conn, int $channelId): ?array
{
    return channel_fetch_channel_dashboard($conn, $channelId, 0);
}

function channel_admin_require_channel(mysqli $conn, int $channelId): array
{
    if ($channelId <= 0) {
        channel_response('error', 'channel_id is required', [], 422);
    }

    $channel = channel_admin_find_channel($conn, $channelId);
    if (!$channel) {
        channel_response('error', 'Channel not found', [], 404);
    }

    return $channel;
}

switch ($action) {
    case 'list_channels':
        channel_response('success', 'Channels fetched successfully', [
            'channels' => channel_fetch_channels($conn, 0),
        ]);
        break;

    case 'create_channel':
        $name = trim((string) channel_request_value('name', ''));
        $description = trim((string) channel_request_value('description', ''));
        $isActive = (int) channel_request_value('is_active', 1) === 1 ? 1 : 0;

        if ($name === '') {
            channel_response('error', 'Channel name is required', [], 422);
        }

        $slug = channel_generate_unique_slug($conn, $name);
        $coverImagePath = null;
        if (isset($_FILES['cover_image']) && (int) $_FILES['cover_image']['error'] === UPLOAD_ERR_OK) {
            [$coverImagePath] = channel_handle_media_upload('cover_image', 'image');
        }

        $stmt = $conn->prepare("
            INSERT INTO channels
                (name, slug, description, cover_image, visibility, is_active, created_by_admin_id)
            VALUES (?, ?, ?, ?, 'public', ?, ?)
        ");
        $stmt->bind_param('ssssii', $name, $slug, $description, $coverImagePath, $isActive, $currentAdminId);
        $stmt->execute();
        $channelId = (int) $stmt->insert_id;
        $stmt->close();

        channel_log_activity($conn, $channelId, 'channel_created', null, $currentAdminId, null, [
            'name' => $name,
            'slug' => $slug,
            'is_active' => $isActive,
        ]);

        channel_response('success', 'Channel created successfully', [
            'channel' => channel_admin_find_channel($conn, $channelId),
        ]);
        break;

    case 'update_channel':
        $channelId = (int) channel_request_value('channel_id', 0);
        $channel = channel_admin_require_channel($conn, $channelId);
        $name = trim((string) channel_request_value('name', $channel['name'] ?? ''));
        $description = trim((string) channel_request_value('description', $channel['description'] ?? ''));
        $isActive = (int) channel_request_value('is_active', $channel['is_active'] ?? 1) === 1 ? 1 : 0;

        if ($name === '') {
            channel_response('error', 'Channel name is required', [], 422);
        }

        $slug = (string) ($channel['slug'] ?? '');
        if (strcasecmp($name, (string) ($channel['name'] ?? '')) !== 0) {
            $slug = channel_generate_unique_slug($conn, $name);
        }

        $coverImagePath = $channel['cover_image'] ?? null;
        if (isset($_FILES['cover_image']) && (int) $_FILES['cover_image']['error'] === UPLOAD_ERR_OK) {
            [$coverImagePath] = channel_handle_media_upload('cover_image', 'image');
        }

        $stmt = $conn->prepare("
            UPDATE channels
            SET name = ?, slug = ?, description = ?, cover_image = ?, is_active = ?
            WHERE id = ?
        ");
        $stmt->bind_param('ssssii', $name, $slug, $description, $coverImagePath, $isActive, $channelId);
        $stmt->execute();
        $stmt->close();

        channel_log_activity($conn, $channelId, 'channel_updated', null, $currentAdminId, null, [
            'name' => $name,
            'slug' => $slug,
            'is_active' => $isActive,
        ]);

        channel_response('success', 'Channel updated successfully', [
            'channel' => channel_admin_find_channel($conn, $channelId),
        ]);
        break;

    case 'get_channel_dashboard':
        $channelId = (int) channel_request_value('channel_id', 0);
        channel_response('success', 'Channel dashboard fetched successfully', [
            'channel' => channel_admin_require_channel($conn, $channelId),
        ]);
        break;

    case 'set_member_role':
        $channelId = (int) channel_request_value('channel_id', 0);
        $userId = (int) channel_request_value('user_id', 0);
        $role = strtolower(trim((string) channel_request_value('role', 'member')));

        channel_admin_require_channel($conn, $channelId);

        if ($userId <= 0) {
            channel_response('error', 'user_id is required', [], 422);
        }

        if (!in_array($role, ['member', 'admin'], true)) {
            channel_response('error', 'Invalid role', [], 422);
        }

        $existingRole = channel_member_role($conn, $channelId, $userId);
        if ($existingRole === null) {
            channel_response('error', 'User is not an active channel member', [], 404);
        }

        $stmt = $conn->prepare("
            UPDATE channel_members
            SET role = ?, last_seen_at = NOW()
            WHERE channel_id = ? AND user_id = ? AND is_active = 1
        ");
        $stmt->bind_param('sii', $role, $channelId, $userId);
        $stmt->execute();
        $stmt->close();

        channel_log_activity($conn, $channelId, 'member_role_changed', null, $currentAdminId, $userId, [
            'previous_role' => $existingRole,
            'new_role' => $role,
        ]);

        channel_response('success', 'Member role updated successfully', [
            'channel' => channel_admin_find_channel($conn, $channelId),
        ]);
        break;

    case 'remove_member':
        $channelId = (int) channel_request_value('channel_id', 0);
        $userId = (int) channel_request_value('user_id', 0);

        channel_admin_require_channel($conn, $channelId);

        if ($userId <= 0) {
            channel_response('error', 'user_id is required', [], 422);
        }

        $existingRole = channel_member_role($conn, $channelId, $userId);
        if ($existingRole === null) {
            channel_response('error', 'User is not an active channel member', [], 404);
        }

        $stmt = $conn->prepare("
            UPDATE channel_members
            SET is_active = 0, last_seen_at = NOW()
            WHERE channel_id = ? AND user_id = ?
        ");
        $stmt->bind_param('ii', $channelId, $userId);
        $stmt->execute();
        $stmt->close();

        channel_log_activity($conn, $channelId, 'member_removed', null, $currentAdminId, $userId, [
            'previous_role' => $existingRole,
        ]);

        channel_response('success', 'Member removed successfully', [
            'channel' => channel_admin_find_channel($conn, $channelId),
        ]);
        break;

    case 'toggle_channel_status':
        $channelId = (int) channel_request_value('channel_id', 0);
        $isActive = (int) channel_request_value('is_active', 0) === 1 ? 1 : 0;

        channel_admin_require_channel($conn, $channelId);

        $stmt = $conn->prepare("
            UPDATE channels
            SET is_active = ?
            WHERE id = ?
        ");
        $stmt->bind_param('ii', $isActive, $channelId);
        $stmt->execute();
        $stmt->close();

        channel_log_activity($conn, $channelId, 'channel_status_changed', null, $currentAdminId, null, [
            'is_active' => $isActive,
        ]);

        channel_response('success', 'Channel status updated successfully', [
            'channel' => channel_admin_find_channel($conn, $channelId),
        ]);
        break;

    case 'delete_message':
        $channelId = (int) channel_request_value('channel_id', 0);
        $messageId = (int) channel_request_value('message_id', 0);

        channel_admin_require_channel($conn, $channelId);

        if ($messageId <= 0) {
            channel_response('error', 'message_id is required', [], 422);
        }

        $stmt = $conn->prepare("
            UPDATE channel_messages
            SET is_deleted = 1, deleted_at = NOW()
            WHERE id = ? AND channel_id = ?
        ");
        $stmt->bind_param('ii', $messageId, $channelId);
        $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();

        if ($affected < 1) {
            channel_response('error', 'Message not found', [], 404);
        }

        channel_log_activity($conn, $channelId, 'message_deleted', null, $currentAdminId, null, [
            'message_id' => $messageId,
        ]);

        channel_response('success', 'Message deleted successfully', [
            'channel' => channel_admin_find_channel($conn, $channelId),
        ]);
        break;
}
