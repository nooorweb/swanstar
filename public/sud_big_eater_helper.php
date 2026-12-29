<?php
declare(strict_types=1);

/**
 * sud_big_eater_helper.php - Core helper for Big Eater (mg_id: 1641330097642704898)
 * Handles:
 *  - Atomic food tap bet hold & instant refund on SUD reject
 *  - Order change notifications (EXECUTE_SUCCESS / EXECUTE_FAIL once-only refund)
 *  - SUD HMAC Authorization generation (Sud-Auth)
 *  - Big Eater Game Service lifecycle (game_create, delete-game, chip updating)
 */

require_once __DIR__ . '/sud_game_visibility_helper.php';

const SUD_BIG_EATER_MG_ID = '1641330097642704898';

/**
 * Ensure table sud_big_eater_bets exists
 */
function sud_be_ensure_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }

    $conn->query("
        CREATE TABLE IF NOT EXISTS sud_big_eater_bets (
            id INT AUTO_INCREMENT PRIMARY KEY,
            out_order_id VARCHAR(64) NOT NULL UNIQUE,
            sud_order_id VARCHAR(128) NULL,
            user_id INT NOT NULL,
            uid VARCHAR(64) NOT NULL,
            mg_id VARCHAR(64) NOT NULL DEFAULT '1641330097642704898',
            room_id VARCHAR(128) NOT NULL,
            cmd VARCHAR(64) NOT NULL DEFAULT 'add_score',
            value BIGINT NOT NULL,
            payload JSON NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'DEDUCTED',
            deducted_balance BIGINT NOT NULL,
            refund_balance BIGINT NULL,
            refunded_at DATETIME NULL,
            created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_user_id (user_id),
            INDEX idx_out_order_id (out_order_id),
            INDEX idx_status (status),
            INDEX idx_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $done = true;
}

/**
 * Resolve SUD credentials
 */
function sud_be_get_credentials(mysqli $conn): array
{
    $appId = '2108123775193014272';
    $appSecret = '7y599jet2kcomr6sch8483re6isfxp9z';

    if (function_exists('sud_get_setting')) {
        $dbAppId = sud_get_setting($conn, 'app_id');
        if (is_string($dbAppId) && $dbAppId !== '' && $dbAppId !== '2060271097863938048') {
            $appId = $dbAppId;
        }
        $dbSecret = sud_get_setting($conn, 'app_secret');
        if (is_string($dbSecret) && $dbSecret !== '') {
            $appSecret = $dbSecret;
        }
    } elseif (defined('SUD_APP_ID') && SUD_APP_ID) {
        $appId = SUD_APP_ID;
        if (defined('SUD_SECRET_KEY') && SUD_SECRET_KEY) {
            $appSecret = SUD_SECRET_KEY;
        }
    }

    return [$appId, $appSecret];
}

/**
 * Call SUD server API with proper Sud-Auth header
 */
function sud_be_call_sud_api(mysqli $conn, string $url, array $bodyArray, int $timeoutSeconds = 2): array
{
    [$appId, $appSecret] = sud_be_get_credentials($conn);

    $bodyStr = json_encode($bodyArray, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $timestamp = (string)(time() * 1000);
    $nonce = bin2hex(random_bytes(8));
    $signContent = "{$appId}\n{$timestamp}\n{$nonce}\n{$bodyStr}\n";
    $signature = hash_hmac('sha1', $signContent, $appSecret);

    $authHeader = sprintf(
        'Sud-Auth app_id="%s",timestamp="%s",nonce="%s",signature="%s"',
        $appId,
        $timestamp,
        $nonce,
        $signature
    );

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $bodyStr,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json;charset=utf-8',
            'Authorization: ' . $authHeader,
        ],
        CURLOPT_CONNECTTIMEOUT => $timeoutSeconds,
        CURLOPT_TIMEOUT => $timeoutSeconds,
    ]);

    $responseStr = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    $parsed = null;
    if (is_string($responseStr) && $responseStr !== '') {
        $parsed = json_decode($responseStr, true);
    }

    return [
        'http_code' => $httpCode,
        'curl_error' => $curlErr,
        'raw_response' => $responseStr,
        'parsed' => is_array($parsed) ? $parsed : null,
        'ret_code' => is_array($parsed) ? ($parsed['ret_code'] ?? -1) : -1,
        'ret_msg' => is_array($parsed) ? ($parsed['ret_msg'] ?? ($curlErr ?: 'network_error')) : ($curlErr ?: 'network_error'),
    ];
}

/**
 * Get current user gold balance
 */
function sud_be_get_user_gold(mysqli $conn, int $userId): int
{
    $stmt = $conn->prepare('SELECT COALESCE(uc.gold_coins, u.gold_coins, 0) as score
                            FROM users u
                            LEFT JOIN user_coins uc ON uc.user_id = u.id
                            WHERE u.id = ? LIMIT 1');
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $res ? (int) ($res['score'] ?? 0) : 0;
}

/**
 * Ensure user coins row exists
 */
if (!function_exists('ensureUserCoinsRow')) {
    function ensureUserCoinsRow($conn, $userId)
    {
        $userId = (int) $userId;
        if ($userId <= 0) {
            return;
        }
        try {
            $chk = $conn->prepare('SELECT user_id, gold_coins FROM user_coins WHERE user_id = ? LIMIT 1');
            if ($chk) {
                $chk->bind_param('i', $userId);
                if ($chk->execute()) {
                    $row = $chk->get_result()->fetch_assoc();
                    $chk->close();
                    if ($row) {
                        return;
                    }
                } else {
                    $chk->close();
                }
            }
            $seed = 0;
            $u = $conn->prepare('SELECT gold_coins FROM users WHERE id = ? LIMIT 1');
            if ($u) {
                $u->bind_param('i', $userId);
                if ($u->execute()) {
                    $urow = $u->get_result()->fetch_assoc();
                    if ($urow) {
                        $seed = (int) ($urow['gold_coins'] ?? 0);
                    }
                }
                $u->close();
            }
            $ins = $conn->prepare(
                'INSERT IGNORE INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
                 VALUES (?, ?, 0, NOW(), NOW())'
            );
            if ($ins) {
                $ins->bind_param('ii', $userId, $seed);
                $ins->execute();
                $ins->close();
            }
        } catch (Throwable $e) {
        }
    }
}

/**
 * Resolve user_id by uid / unique_user_id
 */
if (!function_exists('findUserIdByUid')) {
    function findUserIdByUid($uid, $conn)
    {
        if (function_exists('unique_id_resolve_user_id')) {
            $id = unique_id_resolve_user_id($conn, $uid);
            return $id > 0 ? $id : null;
        }

        $uidParam = (string) $uid;
        $stmt = $conn->prepare('SELECT id FROM users WHERE unique_user_id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('s', $uidParam);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return (int) $row['id'];
            }
        }

        if (ctype_digit($uidParam)) {
            $nid = (int) $uidParam;
            $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('i', $nid);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    return (int) $row['id'];
                }
            }
        }

        return null;
    }
}

/**
 * 1. Process food tap bet hold
 * POST https://swanstarvoice.online/sud_big_eater_bet.php
 */
function sud_be_process_bet(mysqli $conn, array $input): array
{
    $uid = trim((string)($input['uid'] ?? ''));
    $fromUid = trim((string)($input['from_uid'] ?? $uid));
    $toUid = trim((string)($input['to_uid'] ?? $uid));
    $mgId = trim((string)($input['mg_id'] ?? SUD_BIG_EATER_MG_ID));
    $roomId = trim((string)($input['room_id'] ?? ''));
    $cmd = trim((string)($input['cmd'] ?? 'add_score'));
    $value = (int)($input['value'] ?? 0);
    $outOrderId = trim((string)($input['out_order_id'] ?? ''));
    $payload = $input['payload'] ?? null;

    if ($uid === '' || $outOrderId === '' || $roomId === '') {
        return [
            'ret_code' => 1,
            'ret_msg' => 'Missing required parameters (uid, room_id, out_order_id)',
        ];
    }

    if ($value <= 0) {
        return [
            'ret_code' => 1,
            'ret_msg' => 'Invalid bet value: must be positive',
        ];
    }

    // Resolve user_id
    $userId = findUserIdByUid($uid, $conn);
    if (!$userId) {
        return [
            'ret_code' => 1,
            'ret_msg' => 'User not found for uid: ' . $uid,
        ];
    }
    $userId = (int) $userId;

    ensureUserCoinsRow($conn, $userId);

    // ==========================================
    // STEP 1: Idempotency & Balance Check in Txn
    // ==========================================
    $conn->begin_transaction();
    try {
        // Idempotency: Check if out_order_id already applied
        $dupStmt = $conn->prepare('SELECT id, status, deducted_balance, refund_balance, refunded_at
                                  FROM sud_big_eater_bets
                                  WHERE out_order_id = ? LIMIT 1 FOR UPDATE');
        if (!$dupStmt) {
            throw new RuntimeException('prepare_dup_failed');
        }
        $dupStmt->bind_param('s', $outOrderId);
        $dupStmt->execute();
        $dupRow = $dupStmt->get_result()->fetch_assoc();
        $dupStmt->close();

        if ($dupRow) {
            $conn->commit();
            $currentGold = sud_be_get_user_gold($conn, $userId);
            if ($dupRow['refunded_at'] !== null || str_starts_with((string)$dupRow['status'], 'REFUNDED')) {
                return [
                    'ret_code' => 1,
                    'ret_msg' => 'Order already rejected and refunded',
                    'data' => ['score' => $currentGold],
                ];
            }
            return [
                'ret_code' => 0,
                'ret_msg' => 'success',
                'sdk_error_code' => 0,
                'data' => [
                    'score' => $currentGold,
                    'currency_balance' => $currentGold,
                ],
            ];
        }

        // Lock user wallet row
        $lockStmt = $conn->prepare('SELECT gold_coins FROM user_coins WHERE user_id = ? LIMIT 1 FOR UPDATE');
        if (!$lockStmt) {
            throw new RuntimeException('prepare_wallet_lock_failed');
        }
        $lockStmt->bind_param('i', $userId);
        $lockStmt->execute();
        $walletRow = $lockStmt->get_result()->fetch_assoc();
        $lockStmt->close();

        $currentGold = (int) ($walletRow['gold_coins'] ?? 0);

        // Insufficient balance check
        if ($currentGold < $value) {
            $conn->rollback();
            return [
                'ret_code' => 9000,
                'ret_msg' => 'insufficient balance',
                'sdk_error_code' => 9000,
                'data' => [
                    'score' => $currentGold,
                    'currency_balance' => $currentGold,
                ],
            ];
        }

        // Deduct value from user_coins
        $debitStmt = $conn->prepare('UPDATE user_coins SET gold_coins = gold_coins - ?, updated_at = NOW()
                                     WHERE user_id = ? AND gold_coins >= ?');
        if (!$debitStmt) {
            throw new RuntimeException('prepare_debit_failed');
        }
        $debitStmt->bind_param('iii', $value, $userId, $value);
        $debitStmt->execute();
        if ($debitStmt->affected_rows <= 0) {
            $debitStmt->close();
            $conn->rollback();
            return [
                'ret_code' => 9000,
                'ret_msg' => 'insufficient balance',
                'sdk_error_code' => 9000,
                'data' => [
                    'score' => $currentGold,
                    'currency_balance' => $currentGold,
                ],
            ];
        }
        $debitStmt->close();

        $newBalance = $currentGold - $value;

        // Mirror deduction to users table
        $mirrorStmt = $conn->prepare('UPDATE users SET gold_coins = gold_coins - ?, updated_at = NOW() WHERE id = ?');
        if ($mirrorStmt) {
            $mirrorStmt->bind_param('ii', $value, $userId);
            $mirrorStmt->execute();
            $mirrorStmt->close();
        }

        // Record bet hold in sud_big_eater_bets
        $payloadJson = ($payload !== null) ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null;
        $insBetStmt = $conn->prepare('
            INSERT INTO sud_big_eater_bets
            (out_order_id, user_id, uid, mg_id, room_id, cmd, value, payload, status, deducted_balance, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, "DEDUCTED", ?, NOW())
        ');
        if (!$insBetStmt) {
            throw new RuntimeException('prepare_bet_record_failed');
        }
        $insBetStmt->bind_param('sissssisi', $outOrderId, $userId, $uid, $mgId, $roomId, $cmd, $value, $payloadJson, $newBalance);
        $insBetStmt->execute();
        $insBetStmt->close();

        // Record ledger entry in game_transactions
        $insTxStmt = $conn->prepare('
            INSERT INTO game_transactions
            (order_id, user_id, game_id, round_id, coins_change, type, new_balance, created_at)
            VALUES (?, ?, ?, ?, ?, "consume", ?, NOW())
        ');
        if ($insTxStmt) {
            $insTxStmt->bind_param('sissii', $outOrderId, $userId, $mgId, $roomId, $value, $newBalance);
            $insTxStmt->execute();
            $insTxStmt->close();
        }

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        return [
            'ret_code' => 1,
            'ret_msg' => 'Transaction failed: ' . $e->getMessage(),
        ];
    }

    // ==========================================
    // STEP 2: Call SUD Create Order
    // ==========================================
    $createOrderUrl = sud_get_gateway_base_url($conn) . '/create_order';
    $sudBody = [
        'out_order_id' => $outOrderId,
        'mg_id' => $mgId,
        'room_id' => $roomId,
        'cmd' => $cmd,
        'from_uid' => $fromUid,
        'to_uid' => $toUid,
        'value' => (int) $value,
        'payload' => $payload,
    ];

    $sudResult = sud_be_call_sud_api($conn, $createOrderUrl, $sudBody, 2);

    // ==========================================
    // STEP 3: Handle SUD Result (Accept or Reject)
    // ==========================================
    if ($sudResult['ret_code'] === 0) {
        // SUD accepted! Leave deduction in place
        $sudOrderId = $sudResult['parsed']['data']['order_id'] ?? null;
        $upd = $conn->prepare('UPDATE sud_big_eater_bets SET status = "SUCCESS", sud_order_id = ? WHERE out_order_id = ?');
        if ($upd) {
            $upd->bind_param('ss', $sudOrderId, $outOrderId);
            $upd->execute();
            $upd->close();
        }

        return [
            'ret_code' => 0,
            'ret_msg' => 'success',
            'sdk_error_code' => 0,
            'data' => [
                'score' => $newBalance,
                'currency_balance' => $newBalance,
            ],
        ];
    }

    // SUD rejected! Immediate atomic refund
    $conn->begin_transaction();
    try {
        $refStmt = $conn->prepare('UPDATE user_coins SET gold_coins = gold_coins + ?, updated_at = NOW() WHERE user_id = ?');
        if ($refStmt) {
            $refStmt->bind_param('ii', $value, $userId);
            $refStmt->execute();
            $refStmt->close();
        }

        $refMirror = $conn->prepare('UPDATE users SET gold_coins = gold_coins + ?, updated_at = NOW() WHERE id = ?');
        if ($refMirror) {
            $refMirror->bind_param('ii', $value, $userId);
            $refMirror->execute();
            $refMirror->close();
        }

        $restoredGold = sud_be_get_user_gold($conn, $userId);

        $updBet = $conn->prepare('UPDATE sud_big_eater_bets
                                  SET status = "REFUNDED_CREATE_FAILED", refund_balance = ?, refunded_at = NOW()
                                  WHERE out_order_id = ?');
        if ($updBet) {
            $updBet->bind_param('is', $restoredGold, $outOrderId);
            $updBet->execute();
            $updBet->close();
        }

        $refundOrderId = 'refund_' . $outOrderId;
        $insTxRef = $conn->prepare('
            INSERT INTO game_transactions
            (order_id, user_id, game_id, round_id, coins_change, type, new_balance, created_at)
            VALUES (?, ?, ?, ?, ?, "refund", ?, NOW())
        ');
        if ($insTxRef) {
            $insTxRef->bind_param('sissii', $refundOrderId, $userId, $mgId, $roomId, $value, $restoredGold);
            $insTxRef->execute();
            $insTxRef->close();
        }

        $conn->commit();

        return [
            'ret_code' => 1,
            'ret_msg' => 'SUD rejected order: ' . ($sudResult['ret_msg'] ?: 'rejected'),
            'sdk_error_code' => (int)($sudResult['ret_code'] ?: 1),
            'data' => [
                'score' => $restoredGold,
                'currency_balance' => $restoredGold,
            ],
        ];
    } catch (Throwable $e) {
        $conn->rollback();
        return [
            'ret_code' => 1,
            'ret_msg' => 'SUD rejected order and refund error: ' . $e->getMessage(),
            'sdk_error_code' => 1,
            'data' => [
                'score' => sud_be_get_user_gold($conn, $userId),
                'currency_balance' => sud_be_get_user_gold($conn, $userId),
            ],
        ];
    }
}

/**
 * 2. Handle order result webhook from SUD
 * Event: sud.mg.merchant.order.changed
 */
function sud_be_handle_order_changed(mysqli $conn, array $payload): array
{
    sud_be_ensure_schema($conn);

    // Support top-level or data-nested structures
    $outOrderId = (string) (
        $payload['out_order_id']
        ?? $payload['data']['out_order_id']
        ?? ''
    );
    $status = strtoupper((string) (
        $payload['status']
        ?? $payload['data']['status']
        ?? ''
    ));
    $sudOrderId = (string) (
        $payload['order_id']
        ?? $payload['data']['order_id']
        ?? ''
    );

    if ($outOrderId === '') {
        return ['ret_code' => 0, 'ret_msg' => 'SUCCESS'];
    }

    if ($status === 'EXECUTE_SUCCESS') {
        // Leave deduction in place
        $upd = $conn->prepare('UPDATE sud_big_eater_bets
                               SET status = "EXECUTE_SUCCESS", sud_order_id = COALESCE(NULLIF(?, ""), sud_order_id)
                               WHERE out_order_id = ? AND refunded_at IS NULL');
        if ($upd) {
            $upd->bind_param('ss', $sudOrderId, $outOrderId);
            $upd->execute();
            $upd->close();
        }
        return ['ret_code' => 0, 'ret_msg' => 'SUCCESS'];
    }

    if ($status === 'EXECUTE_FAIL') {
        // Refund value for that out_order_id ONCE
        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare('SELECT id, user_id, value, status, refunded_at, room_id, mg_id
                                    FROM sud_big_eater_bets
                                    WHERE out_order_id = ? LIMIT 1 FOR UPDATE');
            if (!$stmt) {
                $conn->rollback();
                return ['ret_code' => 0, 'ret_msg' => 'SUCCESS'];
            }
            $stmt->bind_param('s', $outOrderId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$row) {
                // Not found
                $conn->rollback();
                return ['ret_code' => 0, 'ret_msg' => 'SUCCESS'];
            }

            // Once-only refund check
            if ($row['refunded_at'] !== null || str_starts_with((string)$row['status'], 'REFUNDED')) {
                // Already refunded!
                $conn->rollback();
                return ['ret_code' => 0, 'ret_msg' => 'SUCCESS'];
            }

            $userId = (int) $row['user_id'];
            $value = (int) $row['value'];
            $mgId = (string) $row['mg_id'];
            $roomId = (string) $row['room_id'];

            // Credit wallet
            $refCoins = $conn->prepare('UPDATE user_coins SET gold_coins = gold_coins + ?, updated_at = NOW() WHERE user_id = ?');
            if ($refCoins) {
                $refCoins->bind_param('ii', $value, $userId);
                $refCoins->execute();
                $refCoins->close();
            }

            $refUsers = $conn->prepare('UPDATE users SET gold_coins = gold_coins + ?, updated_at = NOW() WHERE id = ?');
            if ($refUsers) {
                $refUsers->bind_param('ii', $value, $userId);
                $refUsers->execute();
                $refUsers->close();
            }

            $restoredGold = sud_be_get_user_gold($conn, $userId);

            $updBet = $conn->prepare('UPDATE sud_big_eater_bets
                                      SET status = "REFUNDED_EXECUTE_FAIL", refund_balance = ?, refunded_at = NOW()
                                      WHERE out_order_id = ?');
            if ($updBet) {
                $updBet->bind_param('is', $restoredGold, $outOrderId);
                $updBet->execute();
                $updBet->close();
            }

            $refundOrderId = 'refund_fail_' . $outOrderId;
            $insTx = $conn->prepare('
                INSERT INTO game_transactions
                (order_id, user_id, game_id, round_id, coins_change, type, new_balance, created_at)
                VALUES (?, ?, ?, ?, ?, "refund", ?, NOW())
            ');
            if ($insTx) {
                $insTx->bind_param('sissii', $refundOrderId, $userId, $mgId, $roomId, $value, $restoredGold);
                $insTx->execute();
                $insTx->close();
            }

            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
        }

        return ['ret_code' => 0, 'ret_msg' => 'SUCCESS'];
    }

    return ['ret_code' => 0, 'ret_msg' => 'SUCCESS'];
}

/**
 * 4. Game Service: Push game_create
 */
function sud_be_game_create(mysqli $conn, ?array $chips = null, ?string $roomId = null): array
{
    $url = sud_get_gateway_base_url($conn) . '/push_event';
    $chipsToUse = $chips ?: [100, 500, 1000, 5000];
    [$appId] = sud_be_get_credentials($conn);

    $body = [
        'event' => 'game_create',
        'mg_id' => SUD_BIG_EATER_MG_ID,
        'app_id' => $appId,
        'timestamp' => (string)(time() * 1000),
        'data' => [
            'room_id' => $roomId ?: '0',
            'chips' => $chipsToUse,
        ],
    ];

    $result = sud_be_call_sud_api($conn, $url, $body);

    $modeId = trim((string)(
        $result['parsed']['data']['mode_id']
        ?? $result['parsed']['data']['mode']
        ?? $result['parsed']['mode_id']
        ?? ''
    ));
    $retCode = (int) ($result['ret_code'] ?? -1);
    $httpCode = (int) ($result['http_code'] ?? 0);
    // ret_code 0 = created, 101013 = game already created & running
    $providerOk = ($retCode === 0 || $retCode === 101013)
        && $httpCode >= 200
        && $httpCode < 300;

    if ($modeId === '' && $providerOk) {
        $savedModeId = function_exists('sud_get_setting') ? (string)(sud_get_setting($conn, 'big_eater_mode_id') ?: '') : '';
        $modeId = $savedModeId !== '' ? $savedModeId : ('mode_be_' . time());
    }
    $success = $providerOk;

    if ($success && function_exists('sud_set_setting')) {
        sud_set_setting($conn, 'big_eater_mode_id', $modeId);
        sud_set_setting($conn, 'big_eater_chips', json_encode($chipsToUse));
        sud_set_setting($conn, 'big_eater_service_status', 'running');
    }

    return [
        'success' => $success,
        'mode_id' => $modeId,
        'chips' => $chipsToUse,
        'message' => $success
            ? ($retCode === 101013 ? 'Game service already running' : 'Game service started')
            : (string) ($result['ret_msg'] ?? 'SUD game_create failed'),
        'sud_result' => $result,
    ];
}

/**
 * 4. Game Service: Push delete-game
 */
function sud_be_game_delete(mysqli $conn, ?string $modeId = null, ?string $roomId = null): array
{
    $url = sud_get_gateway_base_url($conn) . '/push_event';
    [$appId] = sud_be_get_credentials($conn);

    if ($modeId === null && function_exists('sud_get_setting')) {
        $modeId = sud_get_setting($conn, 'big_eater_mode_id');
    }

    $body = [
        'event' => 'delete-game',
        'mg_id' => SUD_BIG_EATER_MG_ID,
        'app_id' => $appId,
        'timestamp' => (string)(time() * 1000),
        'data' => [
            'mode_id' => (string)$modeId,
            'room_id' => $roomId ?: '0',
        ],
    ];

    $result = sud_be_call_sud_api($conn, $url, $body);

    $retCode = (int) ($result['ret_code'] ?? -1);
    $httpCode = (int) ($result['http_code'] ?? 0);
    // ret_code 0 = deleted, 100000 = mode already not found/stopped
    $success = ($retCode === 0 || $retCode === 100000)
        && $httpCode >= 200
        && $httpCode < 300;

    if ($success && function_exists('sud_set_setting')) {
        sud_set_setting($conn, 'big_eater_mode_id', '');
        sud_set_setting($conn, 'big_eater_service_status', 'stopped');
    }

    return [
        'success' => $success,
        'mode_id' => $modeId,
        'sud_result' => $result,
    ];
}

/**
 * 4. Game Service: Change chips (delete first, then create again)
 */
function sud_be_change_chips(mysqli $conn, array $newChips, ?string $roomId = null): array
{
    // Step 1: Delete
    $del = sud_be_game_delete($conn, null, $roomId);
    if (empty($del['success'])) {
        return [
            'delete_result' => $del,
            'create_result' => null,
            'mode_id' => null,
            'chips' => $newChips,
        ];
    }

    // Step 2: Create
    $create = sud_be_game_create($conn, $newChips, $roomId);

    return [
        'delete_result' => $del,
        'create_result' => $create,
        'mode_id' => $create['mode_id'],
        'chips' => $newChips,
    ];
}

/**
 * Get current Big Eater service status
 */
function sud_be_get_service_status(mysqli $conn): array
{
    $modeId = '';
    $chips = [100, 500, 1000, 5000];
    $status = 'stopped';

    if (function_exists('sud_get_setting')) {
        $modeId = (string) (sud_get_setting($conn, 'big_eater_mode_id') ?? '');
        $chipsStr = sud_get_setting($conn, 'big_eater_chips');
        if ($chipsStr) {
            $parsedChips = json_decode($chipsStr, true);
            if (is_array($parsedChips)) {
                $chips = $parsedChips;
            }
        }
        $status = (string) (sud_get_setting($conn, 'big_eater_service_status') ?? ($modeId !== '' ? 'running' : 'stopped'));
    }

    return [
        'mg_id' => SUD_BIG_EATER_MG_ID,
        'mode_id' => $modeId,
        'chips' => $chips,
        'status' => $status,
    ];
}
