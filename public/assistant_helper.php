<?php
/**
 * OFFICIAL ASSISTANT & SYSTEM NOTIFICATION HELPER
 * Writes to admin_messages + user_messages (for get_user_messages.php)
 * and dispatches FCM push notification to the user's mobile device.
 */
declare(strict_types=1);

if (!function_exists('assistant_send_notice')) {
    function assistant_send_notice(
        mysqli $conn,
        int $userId,
        string $title,
        string $content,
        string $messageType = 'system',
        array $metadata = [],
        string $imagePath = ''
    ): array {
        if ($userId <= 0 || trim($content) === '') {
            return ['ok' => false, 'error' => 'invalid user or empty content'];
        }

        $title = trim($title) !== '' ? trim($title) : 'Swan Star Assistant';
        $content = trim($content);
        $messageType = trim($messageType) !== '' ? trim($messageType) : 'system';
        $metaJson = !empty($metadata) ? json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
        $imagePath = trim($imagePath);

        try {
            $hasMeta = false;
            $metaCheck = @$conn->query("SHOW COLUMNS FROM admin_messages LIKE 'metadata'");
            if ($metaCheck && $metaCheck->num_rows > 0) {
                $hasMeta = true;
            }

            $stmt = null;
            if ($hasMeta) {
                $stmt = $conn->prepare("
                    INSERT INTO admin_messages
                        (message_type, title, content, message, image_path, country, is_global, metadata, created_at)
                    VALUES (?, ?, ?, ?, ?, '', 0, ?, NOW())
                ");
                if ($stmt) {
                    $stmt->bind_param('ssssss', $messageType, $title, $content, $content, $imagePath, $metaJson);
                }
            }

            if (!$stmt) {
                $stmt = $conn->prepare("
                    INSERT INTO admin_messages
                        (message_type, title, content, message, image_path, country, is_global, created_at)
                    VALUES (?, ?, ?, ?, ?, '', 0, NOW())
                ");
                if ($stmt) {
                    $stmt->bind_param('sssss', $messageType, $title, $content, $content, $imagePath);
                }
            }

            if (!$stmt) {
                return ['ok' => false, 'error' => $conn->error];
            }

            if (!$stmt->execute()) {
                $err = $stmt->error;
                $stmt->close();
                return ['ok' => false, 'error' => $err];
            }
            $messageId = (int) $stmt->insert_id;
            $stmt->close();

            @$conn->query(
                "UPDATE admin_messages SET message = '" . $conn->real_escape_string($content) . "',
                 target_type = 'user',
                 target_user_id = " . (int) $userId . ",
                 metadata = " . ($metaJson ? "'" . $conn->real_escape_string($metaJson) . "'" : "NULL") . "
                 WHERE id = " . (int) $messageId
            );

            $um = $conn->prepare('INSERT INTO user_messages (user_id, message_id, is_read, created_at) VALUES (?, ?, 0, NOW())');
            if ($um) {
                $um->bind_param('ii', $userId, $messageId);
                $um->execute();
                $um->close();
            }

            // Real-time WebSocket push if client is connected
            if (is_file(__DIR__ . '/realtime_events.php')) {
                require_once __DIR__ . '/realtime_events.php';
                if (function_exists('realtime_notify')) {
                    try {
                        realtime_notify('assistant_message_received', [
                            'user_id' => $userId,
                            'message_id' => $messageId,
                            'title' => $title,
                            'content' => $content,
                            'message_type' => $messageType,
                            'metadata' => $metadata,
                            'created_at' => date('Y-m-d H:i:s'),
                        ], 'chat');
                    } catch (Throwable $e) {
                        // non-fatal
                    }
                }
            }

            // FCM mobile push notification
            if (is_file(__DIR__ . '/fcm_config.php')) {
                require_once __DIR__ . '/fcm_config.php';
            }
            if (is_file(__DIR__ . '/fcm_send_helper.php')) {
                require_once __DIR__ . '/fcm_send_helper.php';
            }
            $fcm = null;
            if (function_exists('send_fcm_to_user')) {
                $fcmPayload = array_merge([
                    'type' => 'assistant',
                    'message_type' => $messageType,
                    'message_id' => (string) $messageId,
                    'sender_name' => $title,
                    'title' => $title,
                    'body' => $content,
                ], $metadata);
                try {
                    $fcm = send_fcm_to_user($conn, $userId, $title, $content, $fcmPayload);
                } catch (Throwable $e) {
                    $fcm = ['ok' => false, 'error' => $e->getMessage()];
                }
            }

            return ['ok' => true, 'message_id' => $messageId, 'fcm' => $fcm];
        } catch (Throwable $e) {
            error_log('assistant_send_notice error: ' . $e->getMessage());
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }
}
