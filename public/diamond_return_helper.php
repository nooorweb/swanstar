<?php
/**
 * Diamond received from gifts → wallet gold_coins bonus.
 * Swan Star (swanstar_api) and Shaheen: 10% | Oniza: 15% | FoorParty / others: 5%
 */

if (!function_exists('get_diamond_return_gold_rate')) {
    function get_diamond_return_gold_rate(?mysqli $conn = null): float
    {
        if (defined('DIAMOND_RETURN_GOLD_RATE')) {
            return (float) DIAMOND_RETURN_GOLD_RATE;
        }

        $rate = 0.05;
        $dbConn = $conn;
        if (!$dbConn instanceof mysqli && isset($GLOBALS['conn']) && $GLOBALS['conn'] instanceof mysqli) {
            $dbConn = $GLOBALS['conn'];
        }

        if ($dbConn instanceof mysqli) {
            $dbRes = $dbConn->query('SELECT DATABASE()');
            if ($dbRes && ($row = $dbRes->fetch_row())) {
                $dbName = strtolower((string) ($row[0] ?? ''));
                if (strpos($dbName, 'oniza') !== false) {
                    $rate = 0.15;
                } elseif (strpos($dbName, 'shaheen') !== false || strpos($dbName, 'swanstar') !== false) {
                    $rate = 0.10;
                }
            }
        }

        return $rate;
    }
}

if (!function_exists('get_diamond_return_gold_rate_label')) {
    function get_diamond_return_gold_rate_label(?mysqli $conn = null): string
    {
        return (string) round(get_diamond_return_gold_rate($conn) * 100) . '%';
    }
}

if (!function_exists('gift_resolve_user_id')) {
    /** Map users.id or unique_user_id (including abc) to internal users.id for wallet updates. */
    function gift_resolve_user_id(mysqli $conn, $userRef): int
    {
        if (function_exists('unique_id_resolve_user_id')) {
            return unique_id_resolve_user_id($conn, $userRef);
        }
        $raw = trim((string) $userRef);
        if ($raw === '') {
            return 0;
        }
        // gift_resolve fallback when unique helpers missing: unique → id (no history)
        $stmt = $conn->prepare('SELECT id FROM users WHERE unique_user_id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('s', $raw);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return (int) $row['id'];
            }
        }
        if (ctype_digit($raw)) {
            $nid = (int) $raw;
            if ($nid > 0) {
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
        }
        return 0;
    }
}

if (!function_exists('chat_user_refs')) {
    /**
     * All numeric identity refs for a user (internal id, live unique, history uniques).
     * Used so 1:1 rooms stored under an old unique_user_id still match get-or-create.
     */
    function chat_user_refs(mysqli $conn, int $userRef): array
    {
        $internal = gift_resolve_user_id($conn, $userRef);
        if ($internal <= 0) {
            return [];
        }

        $refs = [$internal];
        $stmt = $conn->prepare('SELECT unique_user_id FROM users WHERE id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $internal);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $uniqueRaw = trim((string) ($row['unique_user_id'] ?? ''));
            if ($uniqueRaw !== '' && ctype_digit($uniqueRaw)) {
                $unique = (int) $uniqueRaw;
                if ($unique > 0 && $unique !== $internal) {
                    $refs[] = $unique;
                }
            }
        }

        // Former display uniques (numeric) still present on legacy chatrooms rows.
        if (is_file(__DIR__ . '/unique_id_history_helpers.php')) {
            require_once __DIR__ . '/unique_id_history_helpers.php';
            if (function_exists('unique_id_history_ensure_schema')) {
                unique_id_history_ensure_schema($conn);
            }
            $hist = @$conn->prepare(
                'SELECT old_unique_id, new_unique_id FROM unique_id_change_history
                 WHERE user_id = ? AND deleted_at IS NULL'
            );
            if ($hist) {
                $hist->bind_param('i', $internal);
                if ($hist->execute()) {
                    $hres = $hist->get_result();
                    while ($hrow = $hres->fetch_assoc()) {
                        foreach (['old_unique_id', 'new_unique_id'] as $col) {
                            $raw = trim((string) ($hrow[$col] ?? ''));
                            if ($raw !== '' && ctype_digit($raw)) {
                                $n = (int) $raw;
                                if ($n > 0) {
                                    $refs[] = $n;
                                }
                            }
                        }
                    }
                }
                $hist->close();
            }
        }

        $refs = array_values(array_unique(array_filter(array_map('intval', $refs), static function ($v) {
            return $v > 0;
        })));

        return $refs;
    }
}

if (!function_exists('apply_diamond_return_gold_bonus')) {
    function apply_diamond_return_gold_bonus(mysqli $conn, int $receiver_id, float $diamonds_received, string $source = 'gift'): float
    {
        $receiver_id = gift_resolve_user_id($conn, $receiver_id);
        if ($receiver_id <= 0 || $diamonds_received <= 0) {
            return 0.0;
        }

        $rate = get_diamond_return_gold_rate($conn);
        $bonus = round($diamonds_received * $rate, 2);
        if ($bonus <= 0) {
            return 0.0;
        }

        $check = $conn->prepare('SELECT user_id FROM user_coins WHERE user_id = ? LIMIT 1');
        if ($check) {
            $check->bind_param('i', $receiver_id);
            $check->execute();
            $res = $check->get_result();
            if (!$res || $res->num_rows === 0) {
                $ins = $conn->prepare('INSERT INTO user_coins (user_id, gold_coins, diamond_coins) VALUES (?, 0.00, 0.00)');
                if ($ins) {
                    $ins->bind_param('i', $receiver_id);
                    $ins->execute();
                    $ins->close();
                }
            }
            $check->close();
        }

        $upd = $conn->prepare('
            UPDATE user_coins
            SET gold_coins = gold_coins + ?, updated_at = NOW()
            WHERE user_id = ?
        ');
        if (!$upd) {
            return 0.0;
        }
        $upd->bind_param('di', $bonus, $receiver_id);
        if (!$upd->execute()) {
            $upd->close();
            return 0.0;
        }
        $upd->close();

        // Keep legacy users.gold_coins aligned so Mine/profile never misses the gold backup.
        if (function_exists('user_wallet_live_balances') && function_exists('user_wallet_sync_users_gold')) {
            $live = user_wallet_live_balances($conn, $receiver_id);
            user_wallet_sync_users_gold($conn, $receiver_id, (float) $live['gold_coins']);
        } else {
            $sync = $conn->prepare(
                'UPDATE users u
                 INNER JOIN user_coins uc ON uc.user_id = u.id
                 SET u.gold_coins = uc.gold_coins
                 WHERE u.id = ?'
            );
            if ($sync) {
                $sync->bind_param('i', $receiver_id);
                $sync->execute();
                $sync->close();
            }
        }

        // Never DDL inside an open gift transaction — CREATE TABLE implicit-commits
        // the sender deduct and breaks rollback. Only log when the table already exists.
        static $bonusTableExists = null;
        if ($bonusTableExists === null) {
            $exists = @$conn->query("SHOW TABLES LIKE 'diamond_return_bonuses'");
            $bonusTableExists = ($exists && $exists->num_rows > 0);
        }
        if ($bonusTableExists) {
            $log = $conn->prepare('
                INSERT INTO diamond_return_bonuses (user_id, diamonds_received, gold_bonus, source)
                VALUES (?, ?, ?, ?)
            ');
            if ($log) {
                $log->bind_param('idds', $receiver_id, $diamonds_received, $bonus, $source);
                $log->execute();
                $log->close();
            }
        }

        return $bonus;
    }
}
