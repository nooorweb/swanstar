<?php
/**
 * Diamond → Gold exchange helpers.
 * Rate: 2 diamond coins = 1 gold coin.
 */

if (!function_exists('user_exchange_json')) {
    function user_exchange_json(int $code, array $payload): void
    {
        http_response_code($code);
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('user_exchange_success')) {
    function user_exchange_success(string $message, array $data = []): void
    {
        user_exchange_json(200, ['status' => 'success', 'message' => $message, 'data' => $data]);
    }
}

if (!function_exists('user_exchange_error')) {
    function user_exchange_error(string $message, int $code = 400, array $extra = []): void
    {
        user_exchange_json($code, array_merge(['status' => 'error', 'message' => $message], $extra));
    }
}

if (!function_exists('user_exchange_rate')) {
    /** @return array{diamond:float,gold:float,label:string} */
    function user_exchange_rate(): array
    {
        return [
            'diamond' => 2.0,
            'gold' => 1.0,
            'label' => '2:1 (2 diamond = 1 gold)',
        ];
    }
}

if (!function_exists('user_exchange_gold_for_diamonds')) {
    function user_exchange_gold_for_diamonds(float $diamonds): float
    {
        return round($diamonds / 2, 2);
    }
}

if (!function_exists('user_exchange_ensure_schema')) {
    function user_exchange_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $exists = @$conn->query("SHOW TABLES LIKE 'user_exchange_block_history'");
        if ($exists && $exists->num_rows > 0) {
            $done = true;
            return;
        }

        $conn->query("
            CREATE TABLE IF NOT EXISTS user_exchange_blocks (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                is_blocked TINYINT(1) NOT NULL DEFAULT 0,
                wallet_blocked TINYINT(1) NOT NULL DEFAULT 0,
                withdraw_blocked TINYINT(1) NOT NULL DEFAULT 0,
                reason VARCHAR(255) DEFAULT NULL,
                blocked_by INT DEFAULT NULL,
                blocked_at DATETIME DEFAULT NULL,
                unblocked_by INT DEFAULT NULL,
                unblocked_at DATETIME DEFAULT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_exchange_user (user_id),
                INDEX idx_exchange_blocked (is_blocked, updated_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $extraCols = [
            'wallet_blocked' => 'TINYINT(1) NOT NULL DEFAULT 0 AFTER is_blocked',
            'withdraw_blocked' => 'TINYINT(1) NOT NULL DEFAULT 0 AFTER wallet_blocked',
        ];
        foreach ($extraCols as $col => $ddl) {
            $chk = $conn->query("SHOW COLUMNS FROM user_exchange_blocks LIKE '{$col}'");
            if ($chk && $chk->num_rows === 0) {
                @$conn->query("ALTER TABLE user_exchange_blocks ADD COLUMN {$col} {$ddl}");
            }
        }

        $conn->query("
            CREATE TABLE IF NOT EXISTS user_exchange_block_history (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                action VARCHAR(16) NOT NULL,
                reason VARCHAR(255) DEFAULT NULL,
                admin_id INT DEFAULT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_exh_user (user_id, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS diamond_gold_exchanges (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                diamond_spent DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                gold_received DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                rate_label VARCHAR(64) NOT NULL DEFAULT '2:1 (2 diamond = 1 gold)',
                diamond_before DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                gold_before DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                diamond_after DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                gold_after DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_dge_user (user_id, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $done = true;
    }
}

if (!function_exists('user_exchange_resolve_user_id')) {
    function user_exchange_resolve_user_id(mysqli $conn, $ref): int
    {
        if (function_exists('unique_id_resolve_user_id')) {
            return unique_id_resolve_user_id($conn, $ref);
        }
        $raw = trim((string) $ref);
        if ($raw === '') {
            return 0;
        }
        if (ctype_digit($raw)) {
            $id = (int) $raw;
            $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? OR unique_user_id = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('is', $id, $raw);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                return (int) ($row['id'] ?? 0);
            }
        }
        $stmt = $conn->prepare('SELECT id FROM users WHERE unique_user_id = ? LIMIT 1');
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('s', $raw);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (int) ($row['id'] ?? 0);
    }
}

if (!function_exists('user_exchange_user_row')) {
    function user_exchange_user_row(mysqli $conn, int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        $stmt = $conn->prepare(
            'SELECT id, unique_user_id, username, name, email, country, is_banned
             FROM users WHERE id = ? LIMIT 1'
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('user_exchange_balances')) {
    /** @return array{gold_coins:float,diamond_coins:float} */
    function user_exchange_balances(mysqli $conn, int $userId): array
    {
        $stmt = $conn->prepare('SELECT gold_coins, diamond_coins FROM user_coins WHERE user_id = ? LIMIT 1');
        if (!$stmt) {
            return ['gold_coins' => 0.0, 'diamond_coins' => 0.0];
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return [
            'gold_coins' => (float) ($row['gold_coins'] ?? 0),
            'diamond_coins' => (float) ($row['diamond_coins'] ?? 0),
        ];
    }
}

if (!function_exists('user_feature_block_types')) {
    /** @return array<string,string> type => column */
    function user_feature_block_types(): array
    {
        return [
            'exchange' => 'is_blocked',
            'wallet' => 'wallet_blocked',
            'withdraw' => 'withdraw_blocked',
        ];
    }
}

if (!function_exists('user_feature_block_message')) {
    function user_feature_block_message(string $type): string
    {
        if ($type === 'wallet') {
            return 'You are blocked from using wallet coins. You cannot send gifts or purchase mall items.';
        }
        if ($type === 'withdraw') {
            return 'You are blocked from withdrawing';
        }
        return 'You are blocked from exchanging diamond to gold';
    }
}

if (!function_exists('user_exchange_block_info')) {
    function user_exchange_block_info(mysqli $conn, int $userId): array
    {
        user_exchange_ensure_schema($conn);
        $empty = [
            'is_blocked' => false,
            'wallet_blocked' => false,
            'withdraw_blocked' => false,
            'reason' => null,
            'blocked_by' => null,
            'blocked_at' => null,
            'unblocked_by' => null,
            'unblocked_at' => null,
        ];
        if ($userId <= 0) {
            return $empty;
        }
        $stmt = $conn->prepare(
            'SELECT is_blocked, wallet_blocked, withdraw_blocked, reason, blocked_by, blocked_at, unblocked_by, unblocked_at
             FROM user_exchange_blocks WHERE user_id = ? LIMIT 1'
        );
        if (!$stmt) {
            return $empty;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return $empty;
        }
        return [
            'is_blocked' => (int) ($row['is_blocked'] ?? 0) === 1,
            'wallet_blocked' => (int) ($row['wallet_blocked'] ?? 0) === 1,
            'withdraw_blocked' => (int) ($row['withdraw_blocked'] ?? 0) === 1,
            'reason' => $row['reason'] ?? null,
            'blocked_by' => isset($row['blocked_by']) ? (int) $row['blocked_by'] : null,
            'blocked_at' => $row['blocked_at'] ?? null,
            'unblocked_by' => isset($row['unblocked_by']) ? (int) $row['unblocked_by'] : null,
            'unblocked_at' => $row['unblocked_at'] ?? null,
        ];
    }
}

if (!function_exists('user_feature_block_deny')) {
    /** @return array{blocked:bool,type:string,message:string,reason:?string}|null */
    function user_feature_block_deny(mysqli $conn, int $userId, string $type): ?array
    {
        $info = user_exchange_block_info($conn, $userId);
        $hit = false;
        if ($type === 'wallet' && !empty($info['wallet_blocked'])) {
            $hit = true;
        } elseif ($type === 'withdraw' && !empty($info['withdraw_blocked'])) {
            $hit = true;
        } elseif ($type === 'exchange' && (!empty($info['is_blocked']) || !empty($info['wallet_blocked']))) {
            $hit = true;
            if (!empty($info['wallet_blocked']) && empty($info['is_blocked'])) {
                $type = 'wallet';
            }
        }
        if (!$hit) {
            return null;
        }
        return [
            'blocked' => true,
            'type' => $type,
            'message' => user_feature_block_message($type),
            'reason' => $info['reason'],
        ];
    }
}

if (!function_exists('user_feature_block_exit_if')) {
    function user_feature_block_exit_if(mysqli $conn, int $userId, string $type): void
    {
        $deny = user_feature_block_deny($conn, $userId, $type);
        if ($deny === null) {
            return;
        }
        http_response_code(403);
        echo json_encode([
            'status' => 'error',
            'message' => $deny['message'],
            'data' => $deny,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('user_exchange_is_blocked')) {
    function user_exchange_is_blocked(mysqli $conn, int $userId): bool
    {
        return !empty(user_exchange_block_info($conn, $userId)['is_blocked']);
    }
}

if (!function_exists('user_exchange_attach_to_user')) {
    function user_exchange_attach_to_user(mysqli $conn, array &$user): void
    {
        $uid = (int) ($user['id'] ?? 0);
        $info = user_exchange_block_info($conn, $uid);
        $user['exchange_blocked'] = $info['is_blocked'] ? 1 : 0;
        $user['wallet_blocked'] = !empty($info['wallet_blocked']) ? 1 : 0;
        $user['withdraw_blocked'] = !empty($info['withdraw_blocked']) ? 1 : 0;
        $user['can_exchange'] = empty($info['is_blocked']) && empty($info['wallet_blocked']);
        $user['can_use_wallet'] = empty($info['wallet_blocked']);
        $user['can_withdraw'] = empty($info['withdraw_blocked']);
        $user['exchange_block_reason'] = $info['reason'];
        $user['exchange_rate'] = user_exchange_rate()['label'];
    }
}

if (!function_exists('user_exchange_log_block_action')) {
    function user_exchange_log_block_action(mysqli $conn, int $userId, string $action, int $adminId, string $reason): void
    {
        $stmt = $conn->prepare(
            'INSERT INTO user_exchange_block_history (user_id, action, reason, admin_id)
             VALUES (?, ?, ?, ?)'
        );
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('issi', $userId, $action, $reason, $adminId);
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('user_exchange_set_block')) {
    /**
     * @param string $type exchange|wallet|withdraw
     * @return array{ok:bool,message:string,data:array}
     */
    function user_exchange_set_block(mysqli $conn, int $userId, bool $block, int $adminId, string $reason, string $type = 'exchange'): array
    {
        user_exchange_ensure_schema($conn);
        $type = strtolower(trim($type));
        $cols = user_feature_block_types();
        if (!isset($cols[$type])) {
            $type = 'exchange';
        }
        $column = $cols[$type];

        $user = user_exchange_user_row($conn, $userId);
        if (!$user) {
            return ['ok' => false, 'message' => 'User not found', 'data' => []];
        }

        $current = user_exchange_block_info($conn, $userId);
        $reason = trim($reason);
        if ($reason === '') {
            $reason = $block
                ? ucfirst($type) . ' blocked by admin'
                : ucfirst($type) . ' unblocked by admin';
        }

        $flag = $block ? 1 : 0;
        $blockedBy = $block ? $adminId : (int) ($current['blocked_by'] ?? 0);
        $unblockedBy = $block ? 0 : $adminId;

        $seed = $conn->prepare(
            'INSERT INTO user_exchange_blocks (user_id, is_blocked, wallet_blocked, withdraw_blocked, reason)
             VALUES (?, 0, 0, 0, ?)
             ON DUPLICATE KEY UPDATE user_id = user_id'
        );
        if ($seed) {
            $seed->bind_param('is', $userId, $reason);
            $seed->execute();
            $seed->close();
        }

        $sql = "UPDATE user_exchange_blocks
                SET `{$column}` = ?,
                    reason = ?,
                    blocked_by = IF(? = 1, ?, blocked_by),
                    blocked_at = IF(? = 1, NOW(), blocked_at),
                    unblocked_by = IF(? = 0, ?, unblocked_by),
                    unblocked_at = IF(? = 0, NOW(), unblocked_at)
                WHERE user_id = ?";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Failed to save block status', 'data' => []];
        }
        $stmt->bind_param(
            'isiiiiiii',
            $flag,
            $reason,
            $flag,
            $blockedBy,
            $flag,
            $flag,
            $unblockedBy,
            $flag,
            $userId
        );
        $ok = $stmt->execute();
        $stmt->close();
        if (!$ok) {
            return ['ok' => false, 'message' => 'Failed to save block status', 'data' => []];
        }

        $action = ($block ? 'block_' : 'unblock_') . $type;
        user_exchange_log_block_action($conn, $userId, $action, $adminId, $reason);
        $info = user_exchange_block_info($conn, $userId);

        $labels = [
            'exchange' => ['User is blocked from diamond to gold exchange', 'User can exchange diamond to gold again'],
            'wallet' => ['User is blocked from using wallet coins', 'User can use wallet coins again'],
            'withdraw' => ['User is blocked from withdrawing', 'User can withdraw again'],
        ];
        $pair = $labels[$type] ?? $labels['exchange'];

        return [
            'ok' => true,
            'message' => $block ? $pair[0] : $pair[1],
            'data' => array_merge([
                'user_id' => (int) $user['id'],
                'unique_user_id' => $user['unique_user_id'] ?? null,
                'username' => $user['username'] ?? null,
                'name' => $user['name'] ?? null,
                'block_type' => $type,
            ], $info),
        ];
    }
}

if (!function_exists('user_exchange_status_payload')) {
    function user_exchange_status_payload(mysqli $conn, int $userId): ?array
    {
        $user = user_exchange_user_row($conn, $userId);
        if (!$user) {
            return null;
        }
        $bal = user_exchange_balances($conn, $userId);
        $block = user_exchange_block_info($conn, $userId);
        $rate = user_exchange_rate();
        return [
            'user_id' => (int) $user['id'],
            'unique_user_id' => $user['unique_user_id'] ?? null,
            'username' => $user['username'] ?? null,
            'name' => $user['name'] ?? null,
            'country' => $user['country'] ?? null,
            'gold_coins' => $bal['gold_coins'],
            'diamond_coins' => $bal['diamond_coins'],
            'exchange_rate' => $rate['label'],
            'min_diamond_coins' => 2,
            'can_exchange' => empty($block['is_blocked']) && empty($block['wallet_blocked']),
            'can_use_wallet' => empty($block['wallet_blocked']),
            'can_withdraw' => empty($block['withdraw_blocked']),
            'exchange_blocked' => !empty($block['is_blocked']),
            'wallet_blocked' => !empty($block['wallet_blocked']),
            'withdraw_blocked' => !empty($block['withdraw_blocked']),
            'exchange_block' => $block,
        ];
    }
}

if (!function_exists('user_exchange_log_coin_transaction')) {
    function user_exchange_log_coin_transaction(
        mysqli $conn,
        int $userId,
        float $diamondSpent,
        float $goldReceived
    ): void {
        $check = $conn->query("SHOW TABLES LIKE 'coin_transactions'");
        if (!$check || $check->num_rows === 0) {
            return;
        }
        $hasDesc = false;
        $cols = $conn->query('SHOW COLUMNS FROM coin_transactions LIKE \'description\'');
        if ($cols && $cols->num_rows > 0) {
            $hasDesc = true;
        }
        $desc = 'Diamond to gold exchange: ' . $diamondSpent . ' diamond → ' . $goldReceived . ' gold';
        $type = 'diamond_to_gold_exchange';
        if ($hasDesc) {
            $stmt = $conn->prepare(
                'INSERT INTO coin_transactions
                    (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            if ($stmt) {
                $zeroDiamondRecv = 0.0;
                $stmt->bind_param('iiddss', $userId, $userId, $goldReceived, $zeroDiamondRecv, $type, $desc);
                $stmt->execute();
                $stmt->close();
            }
            return;
        }
        $stmt = $conn->prepare(
            'INSERT INTO coin_transactions
                (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type)
             VALUES (?, ?, ?, ?, ?)'
        );
        if ($stmt) {
            $zeroDiamondRecv = 0.0;
            $stmt->bind_param('iidds', $userId, $userId, $goldReceived, $zeroDiamondRecv, $type);
            $stmt->execute();
            $stmt->close();
        }
    }
}

if (!function_exists('user_exchange_perform')) {
    /**
     * @return array{ok:bool,code:int,message:string,data:array}
     */
    function user_exchange_perform(mysqli $conn, int $userId, float $diamondCoins): array
    {
        user_exchange_ensure_schema($conn);

        $user = user_exchange_user_row($conn, $userId);
        if (!$user) {
            return ['ok' => false, 'code' => 404, 'message' => 'User not found', 'data' => []];
        }

        // Enforce coin-seller payment-proof diamond lock
        include_once __DIR__ . '/coin_seller_helpers.php';
        coin_seller_ensure_schema($conn);
        $lkStmt = $conn->prepare('SELECT diamonds_locked, coins_locked, withdraw_suspended, seller_status FROM users WHERE id = ? LIMIT 1');
        if ($lkStmt) {
            $lkStmt->bind_param('i', $userId);
            $lkStmt->execute();
            $lkRow = $lkStmt->get_result()->fetch_assoc();
            $lkStmt->close();
            if ($lkRow && (intval($lkRow['diamonds_locked'] ?? 0) === 1 || intval($lkRow['coins_locked'] ?? 0) === 1)) {
                return [
                    'ok' => false,
                    'code' => 403,
                    'message' => 'Your diamonds are locked and withdrawals are suspended. Contact admin to unlock.',
                    'data' => [
                        'diamonds_locked' => intval($lkRow['diamonds_locked'] ?? 0),
                        'coins_locked' => intval($lkRow['coins_locked'] ?? 0),
                        'withdraw_suspended' => intval($lkRow['withdraw_suspended'] ?? 0),
                        'seller_status' => strtolower(trim((string) ($lkRow['seller_status'] ?? 'suspended'))),
                    ],
                ];
            }
        }

        $block = user_exchange_block_info($conn, $userId);
        $deny = user_feature_block_deny($conn, $userId, 'exchange');
        if ($deny !== null) {
            return [
                'ok' => false,
                'code' => 403,
                'message' => $deny['message'],
                'data' => [
                    'exchange_blocked' => true,
                    'wallet_blocked' => !empty($block['wallet_blocked']),
                    'reason' => $deny['reason'],
                    'blocked_at' => $block['blocked_at'],
                ],
            ];
        }

        if ($diamondCoins < 2) {
            return [
                'ok' => false,
                'code' => 400,
                'message' => 'Minimum exchange amount is 2 diamond coins',
                'data' => ['min_diamond_coins' => 2],
            ];
        }

        $goldReceived = user_exchange_gold_for_diamonds($diamondCoins);
        $rate = user_exchange_rate();

        $conn->begin_transaction();
        try {
            $balStmt = $conn->prepare(
                'SELECT gold_coins, diamond_coins FROM user_coins WHERE user_id = ? FOR UPDATE'
            );
            if (!$balStmt) {
                throw new Exception('Balance query failed: ' . $conn->error);
            }
            $balStmt->bind_param('i', $userId);
            $balStmt->execute();
            $bal = $balStmt->get_result()->fetch_assoc();
            $balStmt->close();

            if (!$bal) {
                $ins = $conn->prepare(
                    'INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
                     VALUES (?, 0, 0, NOW(), NOW())'
                );
                if (!$ins) {
                    throw new Exception('Failed to create wallet: ' . $conn->error);
                }
                $ins->bind_param('i', $userId);
                $ins->execute();
                $ins->close();
                $currentDiamond = 0.0;
                $currentGold = 0.0;
            } else {
                $currentDiamond = (float) $bal['diamond_coins'];
                $currentGold = (float) $bal['gold_coins'];
            }

            if ($currentDiamond < $diamondCoins) {
                $conn->rollback();
                return [
                    'ok' => false,
                    'code' => 400,
                    'message' => 'Insufficient diamond coins balance',
                    'data' => [
                        'current_diamond_balance' => $currentDiamond,
                        'required_diamond_coins' => $diamondCoins,
                        'shortage' => round($diamondCoins - $currentDiamond, 2),
                    ],
                ];
            }

            $newDiamond = round($currentDiamond - $diamondCoins, 2);
            $newGold = round($currentGold + $goldReceived, 2);
            if ($newDiamond < 0) {
                $newDiamond = 0.0;
            }

            $upd = $conn->prepare(
                'UPDATE user_coins SET diamond_coins = ?, gold_coins = ?, updated_at = NOW() WHERE user_id = ?'
            );
            if (!$upd) {
                throw new Exception('Update failed: ' . $conn->error);
            }
            $upd->bind_param('ddi', $newDiamond, $newGold, $userId);
            if (!$upd->execute()) {
                throw new Exception('Failed to update wallet: ' . $upd->error);
            }
            $upd->close();

            $log = $conn->prepare(
                'INSERT INTO diamond_gold_exchanges
                    (user_id, diamond_spent, gold_received, rate_label,
                     diamond_before, gold_before, diamond_after, gold_after)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            if ($log) {
                $rateLabel = $rate['label'];
                $log->bind_param(
                    'iddsdddd',
                    $userId,
                    $diamondCoins,
                    $goldReceived,
                    $rateLabel,
                    $currentDiamond,
                    $currentGold,
                    $newDiamond,
                    $newGold
                );
                $log->execute();
                $exchangeId = (int) $log->insert_id;
                $log->close();
            } else {
                $exchangeId = 0;
            }

            user_exchange_log_coin_transaction($conn, $userId, $diamondCoins, $goldReceived);
            $conn->commit();

            try {
                require_once __DIR__ . '/svip_score_helper.php';
                svip_score_add(
                    $conn,
                    (int) $userId,
                    (int) floor($goldReceived),
                    'diamond_exchange',
                    (string) $exchangeId,
                    "Diamond exchange to {$goldReceived} gold"
                );
            } catch (Throwable $ignoreScore) {
                error_log('svip_score_add diamond exchange: ' . $ignoreScore->getMessage());
            }

            return [
                'ok' => true,
                'code' => 200,
                'message' => 'Exchange completed successfully',
                'data' => [
                    'exchange_id' => $exchangeId,
                    'user_id' => $userId,
                    'unique_user_id' => $user['unique_user_id'] ?? null,
                    'diamond_coins_exchanged' => $diamondCoins,
                    'gold_coins_received' => $goldReceived,
                    'exchange_rate' => $rate['label'],
                    'previous_diamond_balance' => $currentDiamond,
                    'previous_gold_balance' => $currentGold,
                    'new_diamond_balance' => $newDiamond,
                    'new_gold_balance' => $newGold,
                    'exchange_date' => date('Y-m-d H:i:s'),
                ],
            ];
        } catch (Exception $e) {
            try {
                $conn->rollback();
            } catch (Throwable $ignored) {
            }
            error_log('user_exchange_perform: ' . $e->getMessage());
            return [
                'ok' => false,
                'code' => 500,
                'message' => 'An error occurred during exchange',
                'data' => ['error_details' => $e->getMessage()],
            ];
        }
    }
}

if (!function_exists('user_exchange_history')) {
    function user_exchange_history(mysqli $conn, int $userId = 0, int $limit = 50, int $offset = 0): array
    {
        user_exchange_ensure_schema($conn);
        $limit = max(1, min(200, $limit));
        $offset = max(0, $offset);

        $where = '';
        $types = '';
        $params = [];
        if ($userId > 0) {
            $where = 'WHERE e.user_id = ?';
            $types = 'i';
            $params[] = $userId;
        }

        $countSql = 'SELECT COUNT(*) AS total FROM diamond_gold_exchanges e ' . $where;
        $countStmt = $conn->prepare($countSql);
        $total = 0;
        if ($countStmt) {
            if ($types !== '') {
                $countStmt->bind_param($types, ...$params);
            }
            $countStmt->execute();
            $total = (int) ($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
            $countStmt->close();
        }

        $sql = "
            SELECT e.id, e.user_id, e.diamond_spent, e.gold_received, e.rate_label,
                   e.diamond_before, e.gold_before, e.diamond_after, e.gold_after, e.created_at,
                   u.unique_user_id, u.username, u.name
            FROM diamond_gold_exchanges e
            LEFT JOIN users u ON u.id = e.user_id
            {$where}
            ORDER BY e.id DESC
            LIMIT ? OFFSET ?
        ";
        $stmt = $conn->prepare($sql);
        $rows = [];
        if ($stmt) {
            $bindTypes = $types . 'ii';
            $bindParams = $params;
            $bindParams[] = $limit;
            $bindParams[] = $offset;
            $stmt->bind_param($bindTypes, ...$bindParams);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $rows[] = [
                    'id' => (int) $row['id'],
                    'user_id' => (int) $row['user_id'],
                    'unique_user_id' => $row['unique_user_id'] ?? null,
                    'username' => $row['username'] ?? null,
                    'name' => $row['name'] ?? null,
                    'diamond_spent' => (float) $row['diamond_spent'],
                    'gold_received' => (float) $row['gold_received'],
                    'exchange_rate' => $row['rate_label'],
                    'diamond_before' => (float) $row['diamond_before'],
                    'gold_before' => (float) $row['gold_before'],
                    'diamond_after' => (float) $row['diamond_after'],
                    'gold_after' => (float) $row['gold_after'],
                    'created_at' => $row['created_at'],
                ];
            }
            $stmt->close();
        }

        return ['total' => $total, 'limit' => $limit, 'offset' => $offset, 'rows' => $rows];
    }
}

if (!function_exists('user_exchange_blocked_list')) {
    function user_exchange_blocked_list(mysqli $conn, string $search = '', int $limit = 50, int $offset = 0): array
    {
        user_exchange_ensure_schema($conn);
        $limit = max(1, min(200, $limit));
        $offset = max(0, $offset);
        $search = trim($search);

        $where = 'WHERE (b.is_blocked = 1 OR b.wallet_blocked = 1 OR b.withdraw_blocked = 1)';
        $types = '';
        $params = [];
        if ($search !== '') {
            $like = '%' . $search . '%';
            $where .= ' AND (u.username LIKE ? OR u.name LIKE ? OR u.unique_user_id LIKE ? OR CAST(u.id AS CHAR) LIKE ?)';
            $types = 'ssss';
            $params = [$like, $like, $like, $like];
        }

        $countSql = "
            SELECT COUNT(*) AS total
            FROM user_exchange_blocks b
            JOIN users u ON u.id = b.user_id
            {$where}
        ";
        $countStmt = $conn->prepare($countSql);
        $total = 0;
        if ($countStmt) {
            if ($types !== '') {
                $countStmt->bind_param($types, ...$params);
            }
            $countStmt->execute();
            $total = (int) ($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
            $countStmt->close();
        }

        $sql = "
            SELECT b.user_id, b.is_blocked, b.wallet_blocked, b.withdraw_blocked,
                   b.reason, b.blocked_by, b.blocked_at, b.updated_at,
                   u.unique_user_id, u.username, u.name, u.country,
                   COALESCE(uc.diamond_coins, 0) AS diamond_coins,
                   COALESCE(uc.gold_coins, 0) AS gold_coins
            FROM user_exchange_blocks b
            JOIN users u ON u.id = b.user_id
            LEFT JOIN user_coins uc ON uc.user_id = u.id
            {$where}
            ORDER BY b.blocked_at DESC, b.id DESC
            LIMIT ? OFFSET ?
        ";
        $stmt = $conn->prepare($sql);
        $rows = [];
        if ($stmt) {
            $bindTypes = $types . 'ii';
            $bindParams = $params;
            $bindParams[] = $limit;
            $bindParams[] = $offset;
            $stmt->bind_param($bindTypes, ...$bindParams);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $rows[] = [
                    'user_id' => (int) $row['user_id'],
                    'unique_user_id' => $row['unique_user_id'] ?? null,
                    'username' => $row['username'] ?? null,
                    'name' => $row['name'] ?? null,
                    'country' => $row['country'] ?? null,
                    'exchange_blocked' => (int) ($row['is_blocked'] ?? 0) === 1,
                    'wallet_blocked' => (int) ($row['wallet_blocked'] ?? 0) === 1,
                    'withdraw_blocked' => (int) ($row['withdraw_blocked'] ?? 0) === 1,
                    'reason' => $row['reason'] ?? null,
                    'blocked_by' => isset($row['blocked_by']) ? (int) $row['blocked_by'] : null,
                    'blocked_at' => $row['blocked_at'] ?? null,
                    'diamond_coins' => (float) $row['diamond_coins'],
                    'gold_coins' => (float) $row['gold_coins'],
                ];
            }
            $stmt->close();
        }

        return ['total' => $total, 'limit' => $limit, 'offset' => $offset, 'rows' => $rows];
    }
}

if (!function_exists('user_exchange_verify_admin')) {
    function user_exchange_verify_admin(mysqli $conn, int $adminId): bool
    {
        if ($adminId <= 0) {
            return false;
        }
        $stmt = $conn->prepare('SELECT role FROM admins WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $adminId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return false;
        }
        $role = strtolower((string) ($row['role'] ?? ''));
        if ($role === 'admin' || $role === 'super_admin' || $role === 'god') {
            return true;
        }
        $perm = $conn->prepare(
            "SELECT 1 FROM admin_permissions
             WHERE admin_id = ? AND permission_key IN ('user_exchange', 'wallet', 'user_management')
             LIMIT 1"
        );
        if (!$perm) {
            return $role !== '';
        }
        $perm->bind_param('i', $adminId);
        $perm->execute();
        $ok = $perm->get_result()->num_rows > 0;
        $perm->close();
        return $ok;
    }
}

if (!function_exists('user_exchange_auth_header')) {
    function user_exchange_auth_header(): string
    {
        $headers = function_exists('apache_request_headers') ? apache_request_headers() : [];
        if (!is_array($headers)) {
            $headers = [];
        }
        $token = $headers['Authorization'] ?? $headers['authorization'] ?? ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
        return trim((string) $token);
    }
}

if (!function_exists('user_exchange_extract_user_token')) {
    function user_exchange_extract_user_token(array $req = []): string
    {
        $auth = user_exchange_auth_header();
        if (preg_match('/Bearer\s+(\S+)/i', $auth, $m)) {
            return trim($m[1]);
        }
        foreach (['api_token', 'token', 'login_token', 'auth_token'] as $key) {
            $candidate = trim((string) ($req[$key] ?? ''));
            if ($candidate !== '') {
                return $candidate;
            }
        }
        return trim($auth);
    }
}

if (!function_exists('user_exchange_require_user_owner')) {
    /**
     * Ensure the caller owns userId (login api_token). Blocks impersonation by user_id alone.
     */
    function user_exchange_require_user_owner(mysqli $conn, int $userId, array $req = []): void
    {
        if ($userId <= 0) {
            user_exchange_error('Valid user_id is required', 400);
        }

        $token = user_exchange_extract_user_token($req);
        if ($token === '') {
            user_exchange_error('Authorization token missing', 401);
        }

        global $API_TOKEN;
        $staticToken = trim((string) ($API_TOKEN ?? ''));
        if ($staticToken !== '' && hash_equals($staticToken, $token)) {
            user_exchange_error('User login token required for this action', 401);
        }

        $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? AND api_token = ? LIMIT 1');
        if (!$stmt) {
            user_exchange_error('Auth check failed', 500);
        }
        $stmt->bind_param('is', $userId, $token);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            user_exchange_error('Unauthorized access', 401);
        }
    }
}
