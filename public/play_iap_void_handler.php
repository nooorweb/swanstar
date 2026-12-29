<?php
/**
 * Shared handler: Google Play voided/refunded IAP → reverse coins + permanent ban.
 */
declare(strict_types=1);

require_once __DIR__ . '/google_play_purchase_helper.php';
require_once __DIR__ . '/user_wallet_helper.php';
require_once __DIR__ . '/user_ban_history_helper.php';

if (!function_exists('play_iap_product_catalog')) {
    /** @return array<string,int> */
    function play_iap_product_catalog(): array
    {
        return [
            'coins_usd_099' => 650000,
            'coins_usd_499' => 3276000,
            'coins_usd_999' => 6559000,
        ];
    }
}

if (!function_exists('ensure_play_iap_void_schema')) {
    function ensure_play_iap_void_schema(mysqli $conn): void
    {
        ensure_play_iap_orders_table($conn);

        $cols = [
            'display_user_id' => 'VARCHAR(64) NULL',
            'user_nickname_snapshot' => 'VARCHAR(191) NULL',
            'refunded_at' => 'DATETIME NULL',
            'refunded_by_admin_id' => 'INT NULL',
            'refund_reason' => 'VARCHAR(500) NULL',
            'gold_debited' => 'INT NOT NULL DEFAULT 0',
            'gold_shortfall' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'play_refund_response' => 'LONGTEXT NULL',
            'voided_source' => 'INT NULL',
            'voided_reason' => 'INT NULL',
            'voided_at' => 'DATETIME NULL',
        ];
        foreach ($cols as $name => $ddl) {
            $chk = $conn->query("SHOW COLUMNS FROM play_iap_orders LIKE '" . $conn->real_escape_string($name) . "'");
            if ($chk && $chk->num_rows === 0) {
                @$conn->query("ALTER TABLE play_iap_orders ADD COLUMN {$name} {$ddl}");
            }
        }

        $conn->query("
            CREATE TABLE IF NOT EXISTS play_iap_void_sync (
                package_name VARCHAR(128) NOT NULL PRIMARY KEY,
                last_voided_time_ms BIGINT NOT NULL DEFAULT 0,
                last_run_at DATETIME NULL,
                last_result LONGTEXT NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

if (!function_exists('play_iap_find_order_for_void')) {
    /** @return array<string,mixed>|null */
    function play_iap_find_order_for_void(mysqli $conn, string $purchaseToken, string $orderId = ''): ?array
    {
        $purchaseToken = trim($purchaseToken);
        $orderId = trim($orderId);

        if ($purchaseToken !== '') {
            $stmt = $conn->prepare('SELECT * FROM play_iap_orders WHERE purchase_token = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('s', $purchaseToken);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    return $row;
                }
            }
        }

        if ($orderId !== '') {
            $stmt = $conn->prepare('SELECT * FROM play_iap_orders WHERE order_id = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('s', $orderId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    return $row;
                }
            }
        }

        return null;
    }
}

if (!function_exists('play_iap_ban_user_for_void')) {
    /**
     * Permanent account ban + device/IP fallback.
     *
     * @return array{account_ban:array,device_ban:array,ip_bans:array}
     */
    function play_iap_ban_user_for_void(mysqli $conn, int $userId, string $reason, int $adminId = 0): array
    {
        $out = [
            'account_ban' => ['ok' => false],
            'device_ban' => ['success' => false, 'message' => 'skipped'],
            'ip_bans' => [],
        ];
        if ($userId <= 0) {
            $out['account_ban'] = ['ok' => false, 'message' => 'invalid user'];
            return $out;
        }

        $bannedUntil = date('Y-m-d H:i:s', strtotime('+10 years'));
        $banDuration = 'permanent';
        $banType = 'account_ban';

        $check = $conn->prepare('SELECT id, is_banned FROM users WHERE id = ? LIMIT 1');
        if (!$check) {
            $out['account_ban'] = ['ok' => false, 'message' => 'db error'];
            return $out;
        }
        $check->bind_param('i', $userId);
        $check->execute();
        $user = $check->get_result()->fetch_assoc();
        $check->close();
        if (!$user) {
            $out['account_ban'] = ['ok' => false, 'message' => 'user not found'];
            return $out;
        }

        if ((int) ($user['is_banned'] ?? 0) === 1) {
            $out['account_ban'] = ['ok' => true, 'already_banned' => true];
        } else {
            $upd = $conn->prepare('
                UPDATE users
                SET is_banned = 1,
                    ban_reason = ?,
                    banned_by = ?,
                    banned_at = NOW(),
                    ban_expires_at = ?,
                    total_bans = total_bans + 1
                WHERE id = ?
            ');
            if ($upd) {
                $upd->bind_param('sisi', $reason, $adminId, $bannedUntil, $userId);
                $upd->execute();
                $upd->close();
            }

            ban_history_ensure_schema($conn);
            $hist = $conn->prepare('
                INSERT INTO user_ban_history
                (user_id, banned_by, ban_type, ban_duration, ban_expires_at, ban_reason, is_active, created_at)
                VALUES (?, ?, ?, ?, ?, ?, 1, NOW())
            ');
            if ($hist) {
                $hist->bind_param('iissss', $userId, $adminId, $banType, $banDuration, $bannedUntil, $reason);
                $hist->execute();
                $hist->close();
            }

            try {
                if (!function_exists('sukoon_eject_user_from_live_rooms')) {
                    require_once __DIR__ . '/account_ban_room_helper.php';
                }
                if (function_exists('sukoon_eject_user_from_live_rooms')) {
                    sukoon_eject_user_from_live_rooms($conn, $userId, [
                        'reason' => 'account_ban',
                        'message' => 'Your account has been banned',
                    ]);
                }
            } catch (Throwable $e) {
                // non-fatal
            }

            $out['account_ban'] = [
                'ok' => true,
                'already_banned' => false,
                'ban_expires_at' => $bannedUntil,
            ];
        }

        try {
            require_once __DIR__ . '/ip_ban_helper.php';
            $out['device_ban'] = ipban_ban_latest_device_for_user(
                $conn,
                $userId,
                'Play IAP void ban #' . $userId . ': ' . $reason,
                $adminId > 0 ? $adminId : null,
                null
            );

            if (empty($out['device_ban']['success'])) {
                $ipStmt = $conn->prepare("
                    SELECT DISTINCT ip_address
                    FROM user_login_ips
                    WHERE user_id = ?
                      AND ip_address IS NOT NULL AND ip_address != ''
                    ORDER BY id DESC
                    LIMIT 5
                ");
                if ($ipStmt) {
                    $ipStmt->bind_param('i', $userId);
                    $ipStmt->execute();
                    $ipRes = $ipStmt->get_result();
                    while ($ipRow = $ipRes->fetch_assoc()) {
                        $ip = trim((string) ($ipRow['ip_address'] ?? ''));
                        if ($ip === '') {
                            continue;
                        }
                        $out['ip_bans'][$ip] = ipban_add(
                            $conn,
                            'ip',
                            $ip,
                            'Play IAP void ban user #' . $userId . ' (no device_id)',
                            $adminId > 0 ? $adminId : null,
                            null
                        );
                    }
                    $ipStmt->close();
                }
            }
        } catch (Throwable $e) {
            $out['device_ban'] = ['success' => false, 'message' => $e->getMessage(), 'device_id' => null];
        }

        return $out;
    }
}

if (!function_exists('play_iap_handle_voided_order')) {
    /**
     * Reverse credited coins (if needed) and permanently ban the buyer.
     *
     * @param array<string,mixed> $orderRow
     * @param array<string,mixed> $voidMeta
     * @return array<string,mixed>
     */
    function play_iap_handle_voided_order(
        mysqli $conn,
        array $orderRow,
        array $voidMeta = [],
        int $adminId = 0,
        bool $banUser = true
    ): array {
        ensure_play_iap_void_schema($conn);

        $rowId = (int) ($orderRow['id'] ?? 0);
        $userId = (int) ($orderRow['user_id'] ?? 0);
        $productId = (string) ($orderRow['product_id'] ?? '');
        $status = (string) ($orderRow['status'] ?? '');
        $orderId = (string) ($orderRow['order_id'] ?? '');
        $purchaseToken = (string) ($orderRow['purchase_token'] ?? '');

        $catalog = play_iap_product_catalog();
        $goldToDeduct = (int) ($catalog[$productId] ?? (int) ($orderRow['coins_credited'] ?? 0));

        $result = [
            'ok' => false,
            'order_row_id' => $rowId,
            'user_id' => $userId,
            'order_id' => $orderId,
            'purchase_token' => $purchaseToken,
            'product_id' => $productId,
            'already_refunded' => false,
            'gold_debited' => 0,
            'gold_shortfall' => false,
            'ban' => null,
        ];

        if ($rowId <= 0 || $userId <= 0) {
            $result['message'] = 'invalid order row';
            return $result;
        }

        $reason = 'Google Play voided/refunded IAP auto-reverse'
            . ($orderId !== '' ? ' (' . $orderId . ')' : '');
        $voidSource = isset($voidMeta['voidedSource']) ? (int) $voidMeta['voidedSource'] : 0;
        $voidReasonCode = isset($voidMeta['voidedReason']) ? (int) $voidMeta['voidedReason'] : 0;
        $voidedAt = date('Y-m-d H:i:s');
        if (!empty($voidMeta['voidedTimeMillis'])) {
            $ms = (int) $voidMeta['voidedTimeMillis'];
            if ($ms > 0) {
                $voidedAt = date('Y-m-d H:i:s', (int) floor($ms / 1000));
            }
        }
        $playRespJson = json_encode($voidMeta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';

        if ($status === 'refunded') {
            $result['already_refunded'] = true;
            $result['gold_debited'] = (int) ($orderRow['gold_debited'] ?? 0);

            $metaUpd = $conn->prepare("
                UPDATE play_iap_orders
                SET voided_source = ?,
                    voided_reason = ?,
                    voided_at = COALESCE(voided_at, ?),
                    play_refund_response = ?,
                    updated_at = NOW()
                WHERE id = ?
            ");
            if ($metaUpd) {
                $metaUpd->bind_param('iissi', $voidSource, $voidReasonCode, $voidedAt, $playRespJson, $rowId);
                $metaUpd->execute();
                $metaUpd->close();
            }
        } else {
            try {
                $conn->begin_transaction();

                $lockStmt = $conn->prepare('SELECT gold_coins FROM user_coins WHERE user_id = ? FOR UPDATE');
                $lockStmt->bind_param('i', $userId);
                $lockStmt->execute();
                $coinRow = $lockStmt->get_result()->fetch_assoc();
                $lockStmt->close();

                $currentGold = $coinRow ? (float) $coinRow['gold_coins'] : 0.0;
                $actualDeducted = 0;
                $goldShortfall = false;
                $newGold = $currentGold;

                if ($status === 'credited' && $goldToDeduct > 0) {
                    if ($currentGold >= $goldToDeduct) {
                        $actualDeducted = $goldToDeduct;
                        $newGold = $currentGold - $goldToDeduct;
                    } else {
                        $actualDeducted = (int) floor($currentGold);
                        $newGold = 0.0;
                        $goldShortfall = true;
                    }

                    $updStmt = $conn->prepare('UPDATE user_coins SET gold_coins = ?, updated_at = NOW() WHERE user_id = ?');
                    $updStmt->bind_param('di', $newGold, $userId);
                    $updStmt->execute();
                    $updStmt->close();
                    user_wallet_sync_users_gold($conn, $userId, $newGold);

                    $desc = sprintf('Refund Play Purchase (%s): -%d gold [voided auto]', $productId, $actualDeducted);
                    $txStmt = $conn->prepare('
                        INSERT INTO coin_transactions
                        (sender_id, receiver_id, gold_coins_sent, transaction_type, description, created_at)
                        VALUES (?, ?, ?, "admin_refund", ?, NOW())
                    ');
                    if ($txStmt) {
                        $txAmt = (float) $actualDeducted;
                        $txStmt->bind_param('iids', $userId, $userId, $txAmt, $desc);
                        $txStmt->execute();
                        $txStmt->close();
                    }
                }

                $shortfallInt = $goldShortfall ? 1 : 0;
                $updOrder = $conn->prepare("
                    UPDATE play_iap_orders
                    SET status = 'refunded',
                        refunded_at = NOW(),
                        refunded_by_admin_id = ?,
                        refund_reason = ?,
                        gold_debited = ?,
                        gold_shortfall = ?,
                        play_refund_response = ?,
                        voided_source = ?,
                        voided_reason = ?,
                        voided_at = ?,
                        updated_at = NOW()
                    WHERE id = ?
                      AND status <> 'refunded'
                ");
                // types: i s i i s i i s i
                $updOrder->bind_param(
                    'isiisiisi',
                    $adminId,
                    $reason,
                    $actualDeducted,
                    $shortfallInt,
                    $playRespJson,
                    $voidSource,
                    $voidReasonCode,
                    $voidedAt,
                    $rowId
                );
                $updOrder->execute();
                $updOrder->close();

                $conn->commit();

                $result['gold_debited'] = $actualDeducted;
                $result['gold_shortfall'] = $goldShortfall;
                $result['gold_after'] = $newGold;
            } catch (Throwable $e) {
                if (!empty($conn->in_transaction)) {
                    @$conn->rollback();
                }
                $result['message'] = 'debit failed: ' . $e->getMessage();
                return $result;
            }
        }

        if ($banUser) {
            $result['ban'] = play_iap_ban_user_for_void($conn, $userId, $reason, $adminId);
        }

        $result['ok'] = true;
        $result['message'] = !empty($result['already_refunded'])
            ? 'already refunded; ban ensured'
            : 'void handled';
        return $result;
    }
}
