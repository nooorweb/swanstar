<?php
/**
 * PRIVATE RED ENVELOPE HELPER
 * 
 * Manages 1:1 private red envelopes in chatrooms:
 * - Minimum 500 gold coins
 * - Full escrow deduction on send
 * - 80% receiver payout, 20% platform fee
 * - 24-hour expiration with automated cron refund
 * - Idempotent accept/decline/expiry with row-locking
 * - In-chat message cards and audience-targeted notice rows
 * - Stringified FCM push notifications
 */

require_once __DIR__ . '/user_wallet_helper.php';
require_once __DIR__ . '/chat_realtime_helper.php';

$fcmConfig = __DIR__ . '/fcm_config.php';
if (is_file($fcmConfig)) {
    include_once $fcmConfig;
}
include_once __DIR__ . '/fcm_send_helper.php';

if (!function_exists('private_red_envelope_ensure_schema')) {
    /**
     * Idempotently ensure the private_red_envelopes table and required chat_messages columns exist.
     */
    function private_red_envelope_ensure_schema(mysqli $conn): void
    {
        static $ensured = false;
        if ($ensured) {
            return;
        }

        $createTableSql = "
            CREATE TABLE IF NOT EXISTS `private_red_envelopes` (
              `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
              `message_id` INT DEFAULT NULL,
              `chatroom_id` INT DEFAULT NULL,
              `sender_id` INT NOT NULL,
              `receiver_id` INT NOT NULL,
              `amount` BIGINT NOT NULL,
              `receiver_amount` BIGINT NOT NULL,
              `fee_amount` BIGINT NOT NULL,
              `status` ENUM('pending', 'accepted', 'declined', 'expired') NOT NULL DEFAULT 'pending',
              `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `expires_at` DATETIME NOT NULL,
              `accepted_at` DATETIME DEFAULT NULL,
              `resolved_at` DATETIME DEFAULT NULL,
              PRIMARY KEY (`id`),
              KEY `idx_sender_id` (`sender_id`),
              KEY `idx_receiver_id` (`receiver_id`),
              KEY `idx_chatroom_id` (`chatroom_id`),
              KEY `idx_message_id` (`message_id`),
              KEY `idx_status_expires_at` (`status`, `expires_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ";
        @$conn->query($createTableSql);

        // Ensure message_id column exists if table was pre-existing
        $colCheck = @$conn->query("SHOW COLUMNS FROM `private_red_envelopes` LIKE 'message_id'");
        if ($colCheck && $colCheck->num_rows === 0) {
            @$conn->query("ALTER TABLE `private_red_envelopes` ADD COLUMN `message_id` INT DEFAULT NULL AFTER `id`");
            @$conn->query("ALTER TABLE `private_red_envelopes` ADD INDEX `idx_message_id` (`message_id`)");
        }

        // Ensure chat_messages.message_type allows custom types (widen to VARCHAR(64))
        $typeCol = @$conn->query("SHOW COLUMNS FROM `chat_messages` LIKE 'message_type'");
        if ($typeCol && $row = $typeCol->fetch_assoc()) {
            $colType = strtolower((string)($row['Type'] ?? ''));
            if (strpos($colType, 'enum') !== false || strpos($colType, 'varchar') === false) {
                @$conn->query("ALTER TABLE `chat_messages` MODIFY COLUMN `message_type` VARCHAR(64) NOT NULL DEFAULT 'text'");
            }
        }

        // Ensure chat_messages.metadata column exists
        $metaCol = @$conn->query("SHOW COLUMNS FROM `chat_messages` LIKE 'metadata'");
        if ($metaCol && $metaCol->num_rows === 0) {
            @$conn->query("ALTER TABLE `chat_messages` ADD COLUMN `metadata` LONGTEXT NULL DEFAULT NULL AFTER `message`");
        }

        $ensured = true;
    }
}

if (!function_exists('private_red_envelope_get_user_info')) {
    /**
     * Resolve user display fields for chat messages and push notifications.
     */
    function private_red_envelope_get_user_info(mysqli $conn, int $userId): array
    {
        if ($userId <= 0) {
            return [
                'user_id' => 0,
                'unique_user_id' => '0',
                'new_id' => '0',
                'username' => '',
                'name' => '',
                'display_name' => 'User',
                'profile_url' => '',
            ];
        }

        $stmt = $conn->prepare('SELECT id, username, name, profile_url, unique_user_id FROM users WHERE id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                $rawName = trim((string)($row['name'] ?? ''));
                $rawUsername = trim((string)($row['username'] ?? ''));
                $displayName = $rawName !== '' ? $rawName : ($rawUsername !== '' ? $rawUsername : ('User ' . $userId));
                
                $profileUrl = (string)($row['profile_url'] ?? '');
                if ($profileUrl !== '' && strpos($profileUrl, 'http') !== 0) {
                    $profileUrl = 'https://swanstarvoice.online/' . ltrim($profileUrl, '/');
                }

                $uniqueId = (string)($row['unique_user_id'] ?? $userId);
                if (trim($uniqueId) === '') {
                    $uniqueId = (string)$userId;
                }

                return [
                    'user_id' => (int)$row['id'],
                    'unique_user_id' => $uniqueId,
                    'new_id' => $uniqueId,
                    'username' => $rawUsername,
                    'name' => $rawName,
                    'display_name' => $displayName,
                    'profile_url' => $profileUrl,
                ];
            }
        }

        return [
            'user_id' => $userId,
            'unique_user_id' => (string)$userId,
            'new_id' => (string)$userId,
            'username' => '',
            'name' => '',
            'display_name' => 'User ' . $userId,
            'profile_url' => '',
        ];
    }
}

if (!function_exists('private_red_envelope_format_chat_row')) {
    /**
     * Format a chat message row matching get_conversation_messages.php format.
     */
    function private_red_envelope_format_chat_row(
        int $messageId,
        int $chatroomId,
        int $senderId,
        int $receiverId,
        string $messageType,
        string $messageText,
        $metadata,
        string $createdAt,
        array $senderInfo,
        array $receiverInfo
    ): array {
        $metaObj = null;
        if (!empty($metadata)) {
            $metaObj = is_string($metadata) ? json_decode($metadata, true) : $metadata;
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($metaObj)) {
                $metaObj = $metadata;
            }
        }

        return [
            'message_id' => (int)$messageId,
            'id' => (int)$messageId,
            'chatroom_id' => (int)$chatroomId,
            'sender_id' => (int)$senderId,
            'receiver_id' => (int)$receiverId,
            'from_user_id' => (int)$senderId,
            'to_user_id' => (int)$receiverId,
            'message_type' => $messageType,
            'message' => $messageText,
            'metadata' => $metaObj,
            'is_read' => false,
            'delivery_status' => 'sent',
            'is_delivered' => 0,
            'delivered_at' => null,
            'read_at' => null,
            'created_at' => $createdAt,
            'sender' => [
                'user_id' => (int)$senderInfo['user_id'],
                'unique_user_id' => (string)$senderInfo['unique_user_id'],
                'new_id' => (string)$senderInfo['new_id'],
                'username' => (string)$senderInfo['username'],
                'name' => (string)$senderInfo['name'],
                'profile_url' => (string)$senderInfo['profile_url'],
            ],
            'receiver' => [
                'user_id' => (int)$receiverInfo['user_id'],
                'unique_user_id' => (string)$receiverInfo['unique_user_id'],
                'new_id' => (string)$receiverInfo['new_id'],
                'username' => (string)$receiverInfo['username'],
                'name' => (string)$receiverInfo['name'],
                'profile_url' => (string)$receiverInfo['profile_url'],
            ],
        ];
    }
}

if (!function_exists('private_red_envelope_send_push')) {
    /**
     * Send FCM push notification with stringified red_envelope payload.
     */
    function private_red_envelope_send_push(
        mysqli $conn,
        int $targetUserId,
        string $title,
        string $body,
        string $action,
        int $senderId,
        int $receiverId,
        int $chatroomId,
        int $envelopeId,
        string $senderName
    ): bool {
        if (!function_exists('send_fcm_to_user')) {
            return false;
        }

        $pushData = [
            'type' => 'red_envelope',
            'action' => (string)$action,
            'sender_id' => (string)$senderId,
            'receiver_id' => (string)$receiverId,
            'chatroom_id' => (string)$chatroomId,
            'envelope_id' => (string)$envelopeId,
            'sender_name' => (string)$senderName,
        ];

        try {
            $res = send_fcm_to_user($conn, $targetUserId, $title, $body, $pushData);
            return !empty($res['sent']) || !empty($res['success']);
        } catch (Throwable $e) {
            error_log('private_red_envelope push error: ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('private_red_envelope_send')) {
    /**
     * Action: send
     * Deducts full amount from sender's wallet immediately and holds in escrow.
     * Inserts in-chat red_envelope message and receiver-only notice message.
     */
    function private_red_envelope_send(
        mysqli $conn,
        int $senderId,
        int $receiverId,
        int $amount,
        int $chatroomId = 0
    ): array {
        private_red_envelope_ensure_schema($conn);

        if ($senderId <= 0 || $receiverId <= 0) {
            return ['ok' => false, 'code' => 'invalid_users', 'message' => 'Valid sender and receiver are required'];
        }

        if ($senderId === $receiverId) {
            return ['ok' => false, 'code' => 'same_user', 'message' => 'Cannot send a red envelope to yourself'];
        }

        if ($amount < 500) {
            return ['ok' => false, 'code' => 'min_amount', 'message' => 'Minimum send amount is 500 gold coins'];
        }

        // Ensure wallet exists before locking
        user_wallet_live_balances($conn, $senderId);

        // Resolve chatroom_id
        if ($chatroomId <= 0 && function_exists('chat_get_or_create_chatroom')) {
            $chatroomId = chat_get_or_create_chatroom($conn, $senderId, $receiverId);
        }

        $senderInfo = private_red_envelope_get_user_info($conn, $senderId);
        $receiverInfo = private_red_envelope_get_user_info($conn, $receiverId);

        $receiverAmount = (int)floor($amount * 80 / 100);
        $feeAmount = (int)($amount - $receiverAmount);
        $createdAt = date('Y-m-d H:i:s');
        $expiresAt = date('Y-m-d H:i:s', time() + 86400); // 24 hours
        $secondsRemaining = 86400;

        $conn->begin_transaction();
        try {
            // Lock sender wallet
            $sel = $conn->prepare('SELECT gold_coins FROM user_coins WHERE user_id = ? FOR UPDATE');
            $sel->bind_param('i', $senderId);
            $sel->execute();
            $walletRow = $sel->get_result()->fetch_assoc();
            $sel->close();

            $currentBalance = $walletRow ? (float)$walletRow['gold_coins'] : 0.0;
            if ($currentBalance < (float)$amount) {
                $conn->rollback();
                return ['ok' => false, 'code' => 'insufficient_balance', 'message' => 'Not enough gold coins'];
            }

            // Deduct full amount from sender
            $deduct = $conn->prepare('UPDATE user_coins SET gold_coins = gold_coins - ?, updated_at = NOW() WHERE user_id = ?');
            $deductAmount = (float)$amount;
            $deduct->bind_param('di', $deductAmount, $senderId);
            if (!$deduct->execute()) {
                throw new Exception('Failed to deduct sender wallet: ' . $deduct->error);
            }
            $deduct->close();

            // Sync legacy users.gold_coins mirror
            user_wallet_sync_users_gold_from_coins($conn, $senderId);

            // Insert into private_red_envelopes
            $insEnvelope = $conn->prepare("
                INSERT INTO private_red_envelopes 
                (chatroom_id, sender_id, receiver_id, amount, receiver_amount, fee_amount, status, created_at, expires_at)
                VALUES (?, ?, ?, ?, ?, ?, 'pending', ?, ?)
            ");
            $insEnvelope->bind_param('iiiiisss', $chatroomId, $senderId, $receiverId, $amount, $receiverAmount, $feeAmount, $createdAt, $expiresAt);
            if (!$insEnvelope->execute()) {
                throw new Exception('Failed to insert red envelope: ' . $insEnvelope->error);
            }
            $envelopeId = (int)$insEnvelope->insert_id;
            $insEnvelope->close();

            // Audit log in coin_transactions
            $txLog = $conn->prepare("
                INSERT INTO coin_transactions 
                (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description)
                VALUES (?, 0, ?, 0, 'red_envelope_send_escrow', ?)
            ");
            if ($txLog) {
                $desc = "Private red envelope #{$envelopeId} held in escrow";
                $amtFloat = (float)$amount;
                $txLog->bind_param('ids', $senderId, $amtFloat, $desc);
                @$txLog->execute();
                $txLog->close();
            }

            // Chat Message 1: Red envelope card visible to both
            $envelopeMeta = [
                'type' => 'red_envelope',
                'envelope_id' => $envelopeId,
                'sender_id' => $senderId,
                'receiver_id' => $receiverId,
                'amount' => $amount,
                'receiver_amount' => $receiverAmount,
                'fee_percent' => 20,
                'platform_fee' => $feeAmount,
                'status' => 'pending',
                'created_at' => $createdAt,
                'expires_at' => $expiresAt,
                'seconds_remaining' => $secondsRemaining,
            ];
            $metaJson1 = json_encode($envelopeMeta, JSON_UNESCAPED_UNICODE);
            $msgCardText = 'Private red envelope';

            $insMsg1 = $conn->prepare("
                INSERT INTO chat_messages (sender_id, receiver_id, chatroom_id, message_type, message, metadata, created_at)
                VALUES (?, ?, ?, 'red_envelope', ?, ?, ?)
            ");
            $insMsg1->bind_param('iiisss', $senderId, $receiverId, $chatroomId, $msgCardText, $metaJson1, $createdAt);
            if (!$insMsg1->execute()) {
                throw new Exception('Failed to insert envelope chat message: ' . $insMsg1->error);
            }
            $msg1Id = (int)$insMsg1->insert_id;
            $insMsg1->close();

            // Link message_id in private_red_envelopes
            $upMsgId = $conn->prepare('UPDATE private_red_envelopes SET message_id = ? WHERE id = ?');
            $upMsgId->bind_param('ii', $msg1Id, $envelopeId);
            $upMsgId->execute();
            $upMsgId->close();

            // Chat Message 2: Notice card for receiver only
            $noticeMeta = [
                'type' => 'red_envelope_notice',
                'envelope_id' => $envelopeId,
                'audience_user_id' => $receiverId,
            ];
            $metaJson2 = json_encode($noticeMeta, JSON_UNESCAPED_UNICODE);
            $senderDisp = $senderInfo['display_name'];
            $noticeText = "{$senderDisp} sent you a private red envelope of {$amount} gold coins. Open it to accept or decline. It expires in 24 hours.";

            $insMsg2 = $conn->prepare("
                INSERT INTO chat_messages (sender_id, receiver_id, chatroom_id, message_type, message, metadata, created_at)
                VALUES (?, ?, ?, 'red_envelope_notice', ?, ?, ?)
            ");
            $insMsg2->bind_param('iiisss', $senderId, $receiverId, $chatroomId, $noticeText, $metaJson2, $createdAt);
            if (!$insMsg2->execute()) {
                throw new Exception('Failed to insert notice chat message: ' . $insMsg2->error);
            }
            $msg2Id = (int)$insMsg2->insert_id;
            $insMsg2->close();

            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('private_red_envelope_send error: ' . $e->getMessage());
            return ['ok' => false, 'code' => 'server_error', 'message' => 'Failed to send red envelope: ' . $e->getMessage()];
        }

        // Real-time conversation bump
        if (function_exists('chat_bump_conversation')) {
            chat_bump_conversation($conn, $senderId, $receiverId, $msg1Id, true);
        }

        // Send FCM Push to receiver
        $pushSent = private_red_envelope_send_push(
            $conn,
            $receiverId,
            'Private red envelope',
            "{$senderInfo['display_name']} sent you a red envelope of {$amount} gold coins",
            'sent',
            $senderId,
            $receiverId,
            $chatroomId,
            $envelopeId,
            $senderInfo['display_name']
        );

        // Fetch updated sender balance
        $wb = user_wallet_live_balances($conn, $senderId);
        $myBalance = (int)round($wb['gold_coins']);

        // Chat row created for the caller only (Message 1; Message 2 has audience_user_id = receiver)
        $formattedMsg1 = private_red_envelope_format_chat_row(
            $msg1Id,
            $chatroomId,
            $senderId,
            $receiverId,
            'red_envelope',
            $msgCardText,
            $envelopeMeta,
            $createdAt,
            $senderInfo,
            $receiverInfo
        );

        return [
            'ok' => true,
            'push_sent' => $pushSent,
            'data' => [
                'my_balance' => $myBalance,
                'envelope' => [
                    'envelope_id' => $envelopeId,
                    'sender_id' => $senderId,
                    'receiver_id' => $receiverId,
                    'amount' => $amount,
                    'receiver_amount' => $receiverAmount,
                    'fee_percent' => 20,
                    'status' => 'pending',
                    'created_at' => $createdAt,
                    'expires_at' => $expiresAt,
                    'seconds_remaining' => $secondsRemaining,
                ],
                'messages' => [$formattedMsg1],
            ],
        ];
    }
}

if (!function_exists('private_red_envelope_accept')) {
    /**
     * Action: accept
     * Credits 80% payout to receiver, marks accepted.
     * Idempotent: a second call returns the current state and does not move coins again.
     */
    function private_red_envelope_accept(
        mysqli $conn,
        int $callerId,
        int $envelopeId,
        int $chatroomId = 0
    ): array {
        private_red_envelope_ensure_schema($conn);

        if ($callerId <= 0 || $envelopeId <= 0) {
            return ['ok' => false, 'code' => 'invalid_params', 'message' => 'Valid caller and envelope_id are required'];
        }

        $now = date('Y-m-d H:i:s');
        $conn->begin_transaction();
        try {
            // Lock envelope row FOR UPDATE
            $stmt = $conn->prepare('SELECT * FROM private_red_envelopes WHERE id = ? FOR UPDATE');
            $stmt->bind_param('i', $envelopeId);
            $stmt->execute();
            $envelope = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$envelope) {
                $conn->rollback();
                return ['ok' => false, 'code' => 'not_found', 'message' => 'Red envelope not found'];
            }

            $senderId = (int)$envelope['sender_id'];
            $receiverId = (int)$envelope['receiver_id'];
            $amount = (int)$envelope['amount'];
            $receiverAmount = (int)$envelope['receiver_amount'];
            $feeAmount = (int)$envelope['fee_amount'];
            $status = (string)$envelope['status'];
            $createdAt = (string)$envelope['created_at'];
            $expiresAt = (string)$envelope['expires_at'];
            $originalMsgId = (int)($envelope['message_id'] ?? 0);
            $envChatroomId = (int)($envelope['chatroom_id'] ?? 0) ?: $chatroomId;

            // Reject anyone except receiver
            if ($callerId !== $receiverId) {
                $conn->rollback();
                return ['ok' => false, 'code' => 'forbidden', 'message' => 'Only the recipient can accept this red envelope'];
            }

            // Idempotent check: if already accepted, return current state without moving coins
            if ($status === 'accepted') {
                $conn->commit();
                $wb = user_wallet_live_balances($conn, $callerId);
                return [
                    'ok' => true,
                    'push_sent' => false,
                    'data' => [
                        'my_balance' => (int)round($wb['gold_coins']),
                        'envelope' => [
                            'envelope_id' => $envelopeId,
                            'sender_id' => $senderId,
                            'receiver_id' => $receiverId,
                            'amount' => $amount,
                            'receiver_amount' => $receiverAmount,
                            'fee_percent' => 20,
                            'status' => 'accepted',
                            'created_at' => $createdAt,
                            'expires_at' => $expiresAt,
                            'seconds_remaining' => max(0, strtotime($expiresAt) - time()),
                        ],
                        'messages' => [],
                    ],
                ];
            }

            // Reject if status is not pending
            if ($status !== 'pending') {
                $conn->rollback();
                return ['ok' => false, 'code' => 'not_pending', 'message' => "Red envelope is already {$status}"];
            }

            // Reject if expired
            if (strtotime($expiresAt) <= time()) {
                $conn->rollback();
                return ['ok' => false, 'code' => 'expired', 'message' => 'Red envelope has expired'];
            }

            // Credit payout to receiver
            user_wallet_live_balances($conn, $receiverId);
            $credit = $conn->prepare('UPDATE user_coins SET gold_coins = gold_coins + ?, updated_at = NOW() WHERE user_id = ?');
            $creditAmt = (float)$receiverAmount;
            $credit->bind_param('di', $creditAmt, $receiverId);
            if (!$credit->execute()) {
                throw new Exception('Failed to credit receiver wallet: ' . $credit->error);
            }
            $credit->close();

            user_wallet_sync_users_gold_from_coins($conn, $receiverId);

            // Update envelope status
            $up = $conn->prepare("UPDATE private_red_envelopes SET status = 'accepted', accepted_at = NOW(), resolved_at = NOW() WHERE id = ?");
            $up->bind_param('i', $envelopeId);
            $up->execute();
            $up->close();

            // Audit log in coin_transactions: payout to receiver
            $txLog = $conn->prepare("
                INSERT INTO coin_transactions 
                (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description)
                VALUES (?, ?, ?, 0, 'red_envelope_accept', ?)
            ");
            if ($txLog) {
                $desc = "Private red envelope #{$envelopeId} accepted";
                $payoutFloat = (float)$receiverAmount;
                $txLog->bind_param('iids', $senderId, $receiverId, $payoutFloat, $desc);
                @$txLog->execute();
                $txLog->close();
            }

            // Audit log in coin_transactions: company platform fee
            $txFee = $conn->prepare("
                INSERT INTO coin_transactions 
                (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description)
                VALUES (?, 0, ?, 0, 'red_envelope_platform_fee', ?)
            ");
            if ($txFee) {
                $descFee = "Private red envelope #{$envelopeId} 20% platform fee";
                $feeFloat = (float)$feeAmount;
                $txFee->bind_param('ids', $senderId, $feeFloat, $descFee);
                @$txFee->execute();
                $txFee->close();
            }

            // Update original message card metadata.status to 'accepted'
            if ($originalMsgId > 0) {
                $selMsg = $conn->prepare('SELECT metadata FROM chat_messages WHERE id = ? LIMIT 1');
                $selMsg->bind_param('i', $originalMsgId);
                $selMsg->execute();
                $cardRow = $selMsg->get_result()->fetch_assoc();
                $selMsg->close();

                if ($cardRow && !empty($cardRow['metadata'])) {
                    $decoded = json_decode((string)$cardRow['metadata'], true);
                    if (is_array($decoded)) {
                        $decoded['status'] = 'accepted';
                        $decoded['accepted_at'] = $now;
                        $newMetaJson = json_encode($decoded, JSON_UNESCAPED_UNICODE);
                        $upMsg = $conn->prepare('UPDATE chat_messages SET metadata = ? WHERE id = ?');
                        $upMsg->bind_param('si', $newMetaJson, $originalMsgId);
                        $upMsg->execute();
                        $upMsg->close();
                    }
                }
            }

            $senderInfo = private_red_envelope_get_user_info($conn, $senderId);
            $receiverInfo = private_red_envelope_get_user_info($conn, $receiverId);
            $receiverDisp = $receiverInfo['display_name'];

            // Notice 1 (Audience: sender)
            $metaNoticeSender = [
                'type' => 'red_envelope_notice',
                'envelope_id' => $envelopeId,
                'audience_user_id' => $senderId,
            ];
            $textNoticeSender = "{$receiverDisp} accepted your red envelope. They received {$receiverAmount} gold coins.";
            $jsonNoticeSender = json_encode($metaNoticeSender, JSON_UNESCAPED_UNICODE);

            $insN1 = $conn->prepare("
                INSERT INTO chat_messages (sender_id, receiver_id, chatroom_id, message_type, message, metadata, created_at)
                VALUES (?, ?, ?, 'red_envelope_notice', ?, ?, ?)
            ");
            $insN1->bind_param('iiisss', $senderId, $receiverId, $envChatroomId, $textNoticeSender, $jsonNoticeSender, $now);
            $insN1->execute();
            $n1Id = (int)$insN1->insert_id;
            $insN1->close();

            // Notice 2 (Audience: receiver)
            $metaNoticeReceiver = [
                'type' => 'red_envelope_notice',
                'envelope_id' => $envelopeId,
                'audience_user_id' => $receiverId,
            ];
            $textNoticeReceiver = "You accepted the red envelope and received {$receiverAmount} gold coins.";
            $jsonNoticeReceiver = json_encode($metaNoticeReceiver, JSON_UNESCAPED_UNICODE);

            $insN2 = $conn->prepare("
                INSERT INTO chat_messages (sender_id, receiver_id, chatroom_id, message_type, message, metadata, created_at)
                VALUES (?, ?, ?, 'red_envelope_notice', ?, ?, ?)
            ");
            $insN2->bind_param('iiisss', $senderId, $receiverId, $envChatroomId, $textNoticeReceiver, $jsonNoticeReceiver, $now);
            $insN2->execute();
            $n2Id = (int)$insN2->insert_id;
            $insN2->close();

            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('private_red_envelope_accept error: ' . $e->getMessage());
            return ['ok' => false, 'code' => 'server_error', 'message' => 'Failed to accept red envelope: ' . $e->getMessage()];
        }

        // Real-time conversation bump
        if (function_exists('chat_bump_conversation')) {
            chat_bump_conversation($conn, $senderId, $receiverId, $n2Id, true);
        }

        // Push notifications to both
        $p1 = private_red_envelope_send_push(
            $conn,
            $senderId,
            'Private red envelope',
            "{$receiverInfo['display_name']} collected your red envelope and received {$receiverAmount} gold coins",
            'accepted',
            $senderId,
            $receiverId,
            $envChatroomId,
            $envelopeId,
            $senderInfo['display_name']
        );

        $p2 = private_red_envelope_send_push(
            $conn,
            $receiverId,
            'Private red envelope',
            "You received {$receiverAmount} gold coins from a red envelope",
            'accepted',
            $senderId,
            $receiverId,
            $envChatroomId,
            $envelopeId,
            $senderInfo['display_name']
        );
        $pushSent = ($p1 || $p2);

        // Caller (receiver) balance
        $wb = user_wallet_live_balances($conn, $callerId);
        $myBalance = (int)round($wb['gold_coins']);

        // Chat row for caller only (Notice 2 has audience_user_id = receiver)
        $formattedCallerNotice = private_red_envelope_format_chat_row(
            $n2Id,
            $envChatroomId,
            $senderId,
            $receiverId,
            'red_envelope_notice',
            $textNoticeReceiver,
            $metaNoticeReceiver,
            $now,
            $senderInfo,
            $receiverInfo
        );

        return [
            'ok' => true,
            'push_sent' => $pushSent,
            'data' => [
                'my_balance' => $myBalance,
                'envelope' => [
                    'envelope_id' => $envelopeId,
                    'sender_id' => $senderId,
                    'receiver_id' => $receiverId,
                    'amount' => $amount,
                    'receiver_amount' => $receiverAmount,
                    'fee_percent' => 20,
                    'status' => 'accepted',
                    'created_at' => $createdAt,
                    'expires_at' => $expiresAt,
                    'seconds_remaining' => max(0, strtotime($expiresAt) - time()),
                ],
                'messages' => [$formattedCallerNotice],
            ],
        ];
    }
}

if (!function_exists('private_red_envelope_decline')) {
    /**
     * Action: decline
     * Refunds 100% of amount to sender, marks declined.
     * Idempotent: a second call returns the current state and does not move coins again.
     */
    function private_red_envelope_decline(
        mysqli $conn,
        int $callerId,
        int $envelopeId,
        int $chatroomId = 0
    ): array {
        private_red_envelope_ensure_schema($conn);

        if ($callerId <= 0 || $envelopeId <= 0) {
            return ['ok' => false, 'code' => 'invalid_params', 'message' => 'Valid caller and envelope_id are required'];
        }

        $now = date('Y-m-d H:i:s');
        $conn->begin_transaction();
        try {
            // Lock envelope row FOR UPDATE
            $stmt = $conn->prepare('SELECT * FROM private_red_envelopes WHERE id = ? FOR UPDATE');
            $stmt->bind_param('i', $envelopeId);
            $stmt->execute();
            $envelope = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$envelope) {
                $conn->rollback();
                return ['ok' => false, 'code' => 'not_found', 'message' => 'Red envelope not found'];
            }

            $senderId = (int)$envelope['sender_id'];
            $receiverId = (int)$envelope['receiver_id'];
            $amount = (int)$envelope['amount'];
            $receiverAmount = (int)$envelope['receiver_amount'];
            $status = (string)$envelope['status'];
            $createdAt = (string)$envelope['created_at'];
            $expiresAt = (string)$envelope['expires_at'];
            $originalMsgId = (int)($envelope['message_id'] ?? 0);
            $envChatroomId = (int)($envelope['chatroom_id'] ?? 0) ?: $chatroomId;

            // Reject anyone except receiver
            if ($callerId !== $receiverId) {
                $conn->rollback();
                return ['ok' => false, 'code' => 'forbidden', 'message' => 'Only the recipient can decline this red envelope'];
            }

            // Idempotent check: if already declined, return current state without moving coins
            if ($status === 'declined') {
                $conn->commit();
                $wb = user_wallet_live_balances($conn, $callerId);
                return [
                    'ok' => true,
                    'push_sent' => false,
                    'data' => [
                        'my_balance' => (int)round($wb['gold_coins']),
                        'envelope' => [
                            'envelope_id' => $envelopeId,
                            'sender_id' => $senderId,
                            'receiver_id' => $receiverId,
                            'amount' => $amount,
                            'receiver_amount' => $receiverAmount,
                            'fee_percent' => 20,
                            'status' => 'declined',
                            'created_at' => $createdAt,
                            'expires_at' => $expiresAt,
                            'seconds_remaining' => max(0, strtotime($expiresAt) - time()),
                        ],
                        'messages' => [],
                    ],
                ];
            }

            // Reject if status is not pending
            if ($status !== 'pending') {
                $conn->rollback();
                return ['ok' => false, 'code' => 'not_pending', 'message' => "Red envelope is already {$status}"];
            }

            // Reject if expired
            if (strtotime($expiresAt) <= time()) {
                $conn->rollback();
                return ['ok' => false, 'code' => 'expired', 'message' => 'Red envelope has expired'];
            }

            // Refund 100% of amount to sender
            user_wallet_live_balances($conn, $senderId);
            $refund = $conn->prepare('UPDATE user_coins SET gold_coins = gold_coins + ?, updated_at = NOW() WHERE user_id = ?');
            $refundAmt = (float)$amount;
            $refund->bind_param('di', $refundAmt, $senderId);
            if (!$refund->execute()) {
                throw new Exception('Failed to refund sender wallet: ' . $refund->error);
            }
            $refund->close();

            user_wallet_sync_users_gold_from_coins($conn, $senderId);

            // Update envelope status
            $up = $conn->prepare("UPDATE private_red_envelopes SET status = 'declined', resolved_at = NOW() WHERE id = ?");
            $up->bind_param('i', $envelopeId);
            $up->execute();
            $up->close();

            // Audit log in coin_transactions: 100% refund
            $txLog = $conn->prepare("
                INSERT INTO coin_transactions 
                (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description)
                VALUES (0, ?, ?, 0, 'red_envelope_refund_decline', ?)
            ");
            if ($txLog) {
                $desc = "Private red envelope #{$envelopeId} declined and fully refunded";
                $amtFloat = (float)$amount;
                $txLog->bind_param('ids', $senderId, $amtFloat, $desc);
                @$txLog->execute();
                $txLog->close();
            }

            // Update original message card metadata.status to 'declined'
            if ($originalMsgId > 0) {
                $selMsg = $conn->prepare('SELECT metadata FROM chat_messages WHERE id = ? LIMIT 1');
                $selMsg->bind_param('i', $originalMsgId);
                $selMsg->execute();
                $cardRow = $selMsg->get_result()->fetch_assoc();
                $selMsg->close();

                if ($cardRow && !empty($cardRow['metadata'])) {
                    $decoded = json_decode((string)$cardRow['metadata'], true);
                    if (is_array($decoded)) {
                        $decoded['status'] = 'declined';
                        $decoded['declined_at'] = $now;
                        $newMetaJson = json_encode($decoded, JSON_UNESCAPED_UNICODE);
                        $upMsg = $conn->prepare('UPDATE chat_messages SET metadata = ? WHERE id = ?');
                        $upMsg->bind_param('si', $newMetaJson, $originalMsgId);
                        $upMsg->execute();
                        $upMsg->close();
                    }
                }
            }

            $senderInfo = private_red_envelope_get_user_info($conn, $senderId);
            $receiverInfo = private_red_envelope_get_user_info($conn, $receiverId);
            $receiverDisp = $receiverInfo['display_name'];
            $senderDisp = $senderInfo['display_name'];

            // Notice 1 (Audience: sender)
            $metaNoticeSender = [
                'type' => 'red_envelope_notice',
                'envelope_id' => $envelopeId,
                'audience_user_id' => $senderId,
            ];
            $textNoticeSender = "{$receiverDisp} declined your red envelope. {$amount} gold coins were refunded.";
            $jsonNoticeSender = json_encode($metaNoticeSender, JSON_UNESCAPED_UNICODE);

            $insN1 = $conn->prepare("
                INSERT INTO chat_messages (sender_id, receiver_id, chatroom_id, message_type, message, metadata, created_at)
                VALUES (?, ?, ?, 'red_envelope_notice', ?, ?, ?)
            ");
            $insN1->bind_param('iiisss', $senderId, $receiverId, $envChatroomId, $textNoticeSender, $jsonNoticeSender, $now);
            $insN1->execute();
            $n1Id = (int)$insN1->insert_id;
            $insN1->close();

            // Notice 2 (Audience: receiver)
            $metaNoticeReceiver = [
                'type' => 'red_envelope_notice',
                'envelope_id' => $envelopeId,
                'audience_user_id' => $receiverId,
            ];
            $textNoticeReceiver = "You declined the red envelope. {$amount} gold coins were returned to {$senderDisp}.";
            $jsonNoticeReceiver = json_encode($metaNoticeReceiver, JSON_UNESCAPED_UNICODE);

            $insN2 = $conn->prepare("
                INSERT INTO chat_messages (sender_id, receiver_id, chatroom_id, message_type, message, metadata, created_at)
                VALUES (?, ?, ?, 'red_envelope_notice', ?, ?, ?)
            ");
            $insN2->bind_param('iiisss', $senderId, $receiverId, $envChatroomId, $textNoticeReceiver, $jsonNoticeReceiver, $now);
            $insN2->execute();
            $n2Id = (int)$insN2->insert_id;
            $insN2->close();

            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('private_red_envelope_decline error: ' . $e->getMessage());
            return ['ok' => false, 'code' => 'server_error', 'message' => 'Failed to decline red envelope: ' . $e->getMessage()];
        }

        // Real-time conversation bump
        if (function_exists('chat_bump_conversation')) {
            chat_bump_conversation($conn, $senderId, $receiverId, $n2Id, true);
        }

        // Push notifications to both
        $p1 = private_red_envelope_send_push(
            $conn,
            $senderId,
            'Private red envelope',
            "{$receiverInfo['display_name']} declined your red envelope. {$amount} gold coins were refunded",
            'declined',
            $senderId,
            $receiverId,
            $envChatroomId,
            $envelopeId,
            $senderInfo['display_name']
        );

        $p2 = private_red_envelope_send_push(
            $conn,
            $receiverId,
            'Private red envelope',
            'You declined the red envelope. The coins were returned.',
            'declined',
            $senderId,
            $receiverId,
            $envChatroomId,
            $envelopeId,
            $senderInfo['display_name']
        );
        $pushSent = ($p1 || $p2);

        // Caller (receiver) balance
        $wb = user_wallet_live_balances($conn, $callerId);
        $myBalance = (int)round($wb['gold_coins']);

        // Chat row for caller only (Notice 2 has audience_user_id = receiver)
        $formattedCallerNotice = private_red_envelope_format_chat_row(
            $n2Id,
            $envChatroomId,
            $senderId,
            $receiverId,
            'red_envelope_notice',
            $textNoticeReceiver,
            $metaNoticeReceiver,
            $now,
            $senderInfo,
            $receiverInfo
        );

        return [
            'ok' => true,
            'push_sent' => $pushSent,
            'data' => [
                'my_balance' => $myBalance,
                'envelope' => [
                    'envelope_id' => $envelopeId,
                    'sender_id' => $senderId,
                    'receiver_id' => $receiverId,
                    'amount' => $amount,
                    'receiver_amount' => $receiverAmount,
                    'fee_percent' => 20,
                    'status' => 'declined',
                    'created_at' => $createdAt,
                    'expires_at' => $expiresAt,
                    'seconds_remaining' => max(0, strtotime($expiresAt) - time()),
                ],
                'messages' => [$formattedCallerNotice],
            ],
        ];
    }
}

if (!function_exists('private_red_envelope_expire_pending')) {
    /**
     * Expiration Cron:
     * Iterates over pending envelopes past expires_at, refunds 100% to sender,
     * updates status to expired, inserts 2 notice lines, and sends push notifications to both.
     */
    function private_red_envelope_expire_pending(mysqli $conn, int $limit = 50): array
    {
        private_red_envelope_ensure_schema($conn);

        $limit = max(1, min(200, $limit));
        $now = date('Y-m-d H:i:s');

        // Find candidate expired envelope IDs
        $stmt = $conn->prepare("
            SELECT id FROM private_red_envelopes 
            WHERE status = 'pending' AND expires_at <= NOW() 
            ORDER BY expires_at ASC 
            LIMIT ?
        ");
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Query preparation failed'];
        }
        $stmt->bind_param('i', $limit);
        $stmt->execute();
        $res = $stmt->get_result();
        $envelopeIds = [];
        while ($r = $res->fetch_assoc()) {
            $envelopeIds[] = (int)$r['id'];
        }
        $stmt->close();

        $processed = 0;
        $totalRefunded = 0;

        foreach ($envelopeIds as $envelopeId) {
            $conn->begin_transaction();
            try {
                $sel = $conn->prepare('SELECT * FROM private_red_envelopes WHERE id = ? FOR UPDATE');
                $sel->bind_param('i', $envelopeId);
                $sel->execute();
                $env = $sel->get_result()->fetch_assoc();
                $sel->close();

                if (!$env || $env['status'] !== 'pending') {
                    $conn->rollback();
                    continue;
                }

                $senderId = (int)$env['sender_id'];
                $receiverId = (int)$env['receiver_id'];
                $amount = (int)$env['amount'];
                $originalMsgId = (int)($env['message_id'] ?? 0);
                $envChatroomId = (int)($env['chatroom_id'] ?? 0);

                // Refund 100% to sender
                user_wallet_live_balances($conn, $senderId);
                $refund = $conn->prepare('UPDATE user_coins SET gold_coins = gold_coins + ?, updated_at = NOW() WHERE user_id = ?');
                $refundAmt = (float)$amount;
                $refund->bind_param('di', $refundAmt, $senderId);
                $refund->execute();
                $refund->close();

                user_wallet_sync_users_gold_from_coins($conn, $senderId);

                // Mark expired
                $up = $conn->prepare("UPDATE private_red_envelopes SET status = 'expired', resolved_at = NOW() WHERE id = ?");
                $up->bind_param('i', $envelopeId);
                $up->execute();
                $up->close();

                // Audit log in coin_transactions
                $txLog = $conn->prepare("
                    INSERT INTO coin_transactions 
                    (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description)
                    VALUES (0, ?, ?, 0, 'red_envelope_refund_expired', ?)
                ");
                if ($txLog) {
                    $desc = "Private red envelope #{$envelopeId} expired and fully refunded";
                    $amtFloat = (float)$amount;
                    $txLog->bind_param('ids', $senderId, $amtFloat, $desc);
                    @$txLog->execute();
                    $txLog->close();
                }

                // Update original card metadata.status
                if ($originalMsgId > 0) {
                    $selMsg = $conn->prepare('SELECT metadata FROM chat_messages WHERE id = ? LIMIT 1');
                    $selMsg->bind_param('i', $originalMsgId);
                    $selMsg->execute();
                    $cardRow = $selMsg->get_result()->fetch_assoc();
                    $selMsg->close();

                    if ($cardRow && !empty($cardRow['metadata'])) {
                        $decoded = json_decode((string)$cardRow['metadata'], true);
                        if (is_array($decoded)) {
                            $decoded['status'] = 'expired';
                            $decoded['expired_at'] = $now;
                            $newMetaJson = json_encode($decoded, JSON_UNESCAPED_UNICODE);
                            $upMsg = $conn->prepare('UPDATE chat_messages SET metadata = ? WHERE id = ?');
                            $upMsg->bind_param('si', $newMetaJson, $originalMsgId);
                            $upMsg->execute();
                            $upMsg->close();
                        }
                    }
                }

                $senderInfo = private_red_envelope_get_user_info($conn, $senderId);
                $receiverInfo = private_red_envelope_get_user_info($conn, $receiverId);
                $senderDisp = $senderInfo['display_name'];

                // Notice 1: Audience sender
                $metaSender = [
                    'type' => 'red_envelope_notice',
                    'envelope_id' => $envelopeId,
                    'audience_user_id' => $senderId,
                ];
                $textSender = "Your red envelope of {$amount} gold coins expired and was fully refunded.";
                $jsonSender = json_encode($metaSender, JSON_UNESCAPED_UNICODE);

                $insN1 = $conn->prepare("
                    INSERT INTO chat_messages (sender_id, receiver_id, chatroom_id, message_type, message, metadata, created_at)
                    VALUES (?, ?, ?, 'red_envelope_notice', ?, ?, ?)
                ");
                $insN1->bind_param('iiisss', $senderId, $receiverId, $envChatroomId, $textSender, $jsonSender, $now);
                $insN1->execute();
                $insN1->close();

                // Notice 2: Audience receiver
                $metaReceiver = [
                    'type' => 'red_envelope_notice',
                    'envelope_id' => $envelopeId,
                    'audience_user_id' => $receiverId,
                ];
                $textReceiver = "The red envelope from {$senderDisp} expired and was returned to them.";
                $jsonReceiver = json_encode($metaReceiver, JSON_UNESCAPED_UNICODE);

                $insN2 = $conn->prepare("
                    INSERT INTO chat_messages (sender_id, receiver_id, chatroom_id, message_type, message, metadata, created_at)
                    VALUES (?, ?, ?, 'red_envelope_notice', ?, ?, ?)
                ");
                $insN2->bind_param('iiisss', $senderId, $receiverId, $envChatroomId, $textReceiver, $jsonReceiver, $now);
                $insN2->execute();
                $insN2->close();

                $conn->commit();
                $processed++;
                $totalRefunded += $amount;

                // Push to both
                private_red_envelope_send_push(
                    $conn,
                    $senderId,
                    'Private red envelope',
                    'Your red envelope of ' . $amount . ' gold coins expired and was refunded',
                    'expired',
                    $senderId,
                    $receiverId,
                    $envChatroomId,
                    $envelopeId,
                    $senderDisp
                );

                private_red_envelope_send_push(
                    $conn,
                    $receiverId,
                    'Private red envelope',
                    "A red envelope from {$senderDisp} expired.",
                    'expired',
                    $senderId,
                    $receiverId,
                    $envChatroomId,
                    $envelopeId,
                    $senderDisp
                );
            } catch (Throwable $e) {
                $conn->rollback();
                error_log("Failed to expire envelope #{$envelopeId}: " . $e->getMessage());
            }
        }

        return [
            'ok' => true,
            'processed' => $processed,
            'total_refunded' => $totalRefunded,
        ];
    }
}

