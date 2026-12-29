<?php
declare(strict_types=1);

function hiveplay_absolutize_url(?string $path): string
{
    $path = trim((string) $path);
    if ($path === '') {
        return 'https://swanstarvoice.online/uploads/default_avatar.png';
    }
    if (preg_match('/^https?:\/\//i', $path)) {
        return $path;
    }
    return 'https://swanstarvoice.online/' . ltrim($path, '/');
}

function hiveplay_find_user_id(mysqli $conn, string $externalUserId): ?int
{
    $externalUserId = trim($externalUserId);
    if ($externalUserId === '') {
        return null;
    }

    // Hot path: HivePlay launch uid is usually the numeric PK — skip heavy unique_id history first.
    if (preg_match('/^[1-9][0-9]*$/', $externalUserId)) {
        $asInt = (int) $externalUserId;
        if ((string) $asInt === $externalUserId) {
            $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('i', $asInt);
                if ($stmt->execute()) {
                    $row = $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                    if ($row) {
                        return (int) $row['id'];
                    }
                } else {
                    $stmt->close();
                }
            }
        }
    }

    if (!function_exists('unique_id_resolve_user_id')) {
        $helper = dirname(__DIR__, 2) . '/public/unique_id_history_helpers.php';
        if (is_readable($helper)) {
            require_once $helper;
        }
    }
    if (function_exists('unique_id_resolve_user_id')) {
        $id = unique_id_resolve_user_id($conn, $externalUserId);
        return $id > 0 ? $id : null;
    }

    $stmt = $conn->prepare('SELECT id FROM users WHERE unique_user_id = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $externalUserId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ? (int) $row['id'] : null;
}

function hiveplay_bust_wallet_caches(int $userId): void
{
    $helper = dirname(__DIR__, 2) . '/public/api_cache_helper.php';
    if (!is_readable($helper)) {
        return;
    }
    require_once $helper;
    if (!function_exists('api_cache_delete') || !function_exists('api_cache_key')) {
        return;
    }

    $hosts = [
        'swanstarvoice.online',
        'swanstarvoice.online',
        'www.swanstarvoice.online',
        'www.swanstarvoice.online',
        strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')),
    ];
    $orig = $_SERVER['HTTP_HOST'] ?? null;
    $coinKey = api_cache_key('user_coins', ['u' => $userId]);
    $infoNs = 'user_info:' . $userId . ':';

    foreach (array_unique(array_filter($hosts)) as $host) {
        $_SERVER['HTTP_HOST'] = $host;
        api_cache_delete($coinKey);
        if (function_exists('api_cache_bust_prefix')) {
            api_cache_bust_prefix($infoNs);
        }
    }

    if ($orig !== null && $orig !== '') {
        $_SERVER['HTTP_HOST'] = $orig;
    } else {
        unset($_SERVER['HTTP_HOST']);
    }
}

function hiveplay_ensure_user_coins_row(mysqli $conn, int $userId): bool
{
    if ($userId <= 0) {
        return false;
    }

    // Fast path: existing wallet row — never touch `users` (avoids deadlocks under bet load).
    try {
        $chk = $conn->prepare('SELECT user_id FROM user_coins WHERE user_id = ? LIMIT 1');
        if ($chk) {
            $chk->bind_param('i', $userId);
            if ($chk->execute()) {
                $exists = (bool) $chk->get_result()->fetch_assoc();
                $chk->close();
                if ($exists) {
                    return true;
                }
            } else {
                $chk->close();
            }
        }
    } catch (Throwable $e) {
        // Fall through to insert / retry.
    }

    // Insert without SELECT FROM users — concurrent FOR UPDATE on users/user_coins caused deadlocks.
    for ($attempt = 0; $attempt < 3; $attempt++) {
        try {
            $ins = $conn->prepare(
                'INSERT IGNORE INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
                 VALUES (?, 0, 0, NOW(), NOW())'
            );
            if (!$ins) {
                return false;
            }
            $ins->bind_param('i', $userId);
            $ok = $ins->execute();
            $ins->close();
            if ($ok) {
                return true;
            }
        } catch (Throwable $e) {
            $msg = $e->getMessage();
            $isDeadlock = (stripos($msg, 'Deadlock') !== false)
                || (stripos($msg, 'try restarting transaction') !== false)
                || ((int) $e->getCode() === 1213);
            if (!$isDeadlock || $attempt >= 2) {
                hiveplay_log('ensure_user_coins_failed', [
                    'user_id' => $userId,
                    'error' => $msg,
                    'attempt' => $attempt + 1,
                ]);
                // Last resort: row may already exist after racing insert.
                try {
                    $chk2 = $conn->prepare('SELECT user_id FROM user_coins WHERE user_id = ? LIMIT 1');
                    if ($chk2) {
                        $chk2->bind_param('i', $userId);
                        $chk2->execute();
                        $row = $chk2->get_result()->fetch_assoc();
                        $chk2->close();
                        if ($row) {
                            return true;
                        }
                    }
                } catch (Throwable $ignored) {
                }
                return false;
            }
            usleep(20000 * ($attempt + 1));
        }
    }
    return false;
}

function hiveplay_format_gold_decimal($value): ?string
{
    if ($value === null || $value === '' || !is_numeric($value)) {
        return null;
    }
    $asFloat = (float) $value;
    if (!is_finite($asFloat) || $asFloat < 0) {
        return null;
    }
    return number_format($asFloat, 2, '.', '');
}

function hiveplay_write_user_coins_gold(mysqli $conn, int $userId, string $gold): bool
{
    // affected_rows can be 0 when value is unchanged — that is still success.
    $stmt = $conn->prepare('UPDATE user_coins SET gold_coins = ?, updated_at = NOW() WHERE user_id = ?');
    if ($stmt) {
        $stmt->bind_param('si', $gold, $userId);
        $ok = $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();
        if ($ok && $affected >= 0) {
            if ($affected > 0) {
                return true;
            }
            // Row missing or value unchanged — verify / upsert.
            $check = $conn->prepare('SELECT user_id FROM user_coins WHERE user_id = ? LIMIT 1');
            if ($check) {
                $check->bind_param('i', $userId);
                $check->execute();
                $exists = (bool) $check->get_result()->fetch_assoc();
                $check->close();
                if ($exists) {
                    return true;
                }
            }
        }
    }

    $ins = $conn->prepare('INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
        VALUES (?, ?, 0, NOW(), NOW())
        ON DUPLICATE KEY UPDATE gold_coins = VALUES(gold_coins), updated_at = NOW()');
    if (!$ins) {
        return false;
    }
    $ins->bind_param('is', $userId, $gold);
    $ok = $ins->execute();
    $ins->close();
    return (bool) $ok;
}

function hiveplay_write_users_gold(mysqli $conn, int $userId, string $gold): void
{
    $stmt = $conn->prepare('UPDATE users SET gold_coins = ?, updated_at = NOW() WHERE id = ?');
    if (!$stmt) {
        $stmt = $conn->prepare('UPDATE users SET gold_coins = ? WHERE id = ?');
    }
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('si', $gold, $userId);
    try {
        $stmt->execute();
    } catch (Throwable $e) {
        // Never fail settlement because users mirror write deadlocked.
        hiveplay_log('write_users_gold_skipped', ['user_id' => $userId, 'error' => $e->getMessage()]);
    }
    $stmt->close();
}

function hiveplay_get_canonical_gold_coins(mysqli $conn, int $userId, bool $forUpdate = false): ?string
{
    if (!hiveplay_ensure_user_coins_row($conn, $userId)) {
        return null;
    }

    // Only lock user_coins — never FOR UPDATE users (deadlocks with bets/gifts).
    $sql = 'SELECT gold_coins FROM user_coins WHERE user_id = ? LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '');
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $userId);
    try {
        if (!$stmt->execute()) {
            $stmt->close();
            return null;
        }
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    } catch (Throwable $e) {
        $stmt->close();
        hiveplay_log('canonical_gold_lock_failed', ['user_id' => $userId, 'error' => $e->getMessage()]);
        return null;
    }

    $walletGold = hiveplay_format_gold_decimal($row['gold_coins'] ?? null);

    // Read users without lock (best-effort seed/sync only).
    $usersGold = null;
    try {
        $stmt2 = $conn->prepare('SELECT gold_coins FROM users WHERE id = ? LIMIT 1');
        if ($stmt2) {
            $stmt2->bind_param('i', $userId);
            if ($stmt2->execute()) {
                $row2 = $stmt2->get_result()->fetch_assoc();
                $usersGold = hiveplay_format_gold_decimal($row2['gold_coins'] ?? null);
            }
            $stmt2->close();
        }
    } catch (Throwable $e) {
        // Ignore — wallet row is authoritative.
    }

    $walletVal = $walletGold !== null ? (float) $walletGold : 0.0;
    $usersVal = $usersGold !== null ? (float) $usersGold : 0.0;

    // user_coins stays as it is after a bet, including zero.
    // Never copy a stale users.gold_coins back into the wallet.

    if ($walletGold === null && $usersGold === null) {
        return null;
    }
    if ($walletGold === null) {
        return $usersGold;
    }
    if ($usersGold !== null && abs($usersVal - $walletVal) > 0.009) {
        hiveplay_write_users_gold($conn, $userId, $walletGold);
    }

    return $walletGold;
}

function hiveplay_gold_to_int(string $gold): int
{
    return (int) round((float) $gold);
}

/** Many HivePlay H5 titles (e.g. BountyRacing) use signed int32 for currency. */
function hiveplay_int32_max(): int
{
    return 2147483647;
}

/**
 * Map real wallet → int32-safe balance for the game client.
 * Real coins stay in user_coins; only the callback number is windowed.
 */
function hiveplay_client_balance_from_real(int $realBalance): int
{
    $max = hiveplay_int32_max();
    if ($realBalance <= $max) {
        return max(0, $realBalance);
    }
    // Leave ~100M headroom so wins within a session stay before+diff=after.
    return $max - 100000000;
}

/**
 * Deterministic int32 window from session seeds (no per-bet token UPDATE).
 * client = client_seed + (real_now - wallet_base)
 */
function hiveplay_client_balance_from_session(int $realNow, int $clientSeed, int $walletBase): int
{
    $max = hiveplay_int32_max();
    if ($realNow <= $max && $walletBase <= $max) {
        return max(0, $realNow);
    }
    $next = $clientSeed + ($realNow - $walletBase);
    if ($next < 0) {
        return 0;
    }
    if ($next > $max) {
        return $max;
    }
    return $next;
}

function hiveplay_advance_client_balance(int $prevClient, int $currencyDiff, int $realAfter): int
{
    $max = hiveplay_int32_max();
    if ($realAfter <= $max) {
        return max(0, $realAfter);
    }
    $next = $prevClient + $currencyDiff;
    if ($next < 0) {
        return 0;
    }
    if ($next > $max) {
        return $max;
    }
    return $next;
}

function hiveplay_token_get_client_balance(mysqli $conn, int $userId, string $ssToken): ?int
{
    $ssToken = trim($ssToken);
    if ($userId <= 0 || $ssToken === '') {
        return null;
    }
    try {
        $stmt = $conn->prepare(
            'SELECT client_balance FROM hiveplay_tokens WHERE user_id = ? AND ss_token = ? LIMIT 1'
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('is', $userId, $ssToken);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row || $row['client_balance'] === null || $row['client_balance'] === '') {
            return null;
        }
        return (int) $row['client_balance'];
    } catch (Throwable $e) {
        return null;
    }
}

/** @return array{client_balance:?int,wallet_base:?int}|null */
function hiveplay_token_get_session_window(mysqli $conn, int $userId, string $ssToken): ?array
{
    $ssToken = trim($ssToken);
    if ($userId <= 0 || $ssToken === '') {
        return null;
    }
    try {
        $stmt = $conn->prepare(
            'SELECT client_balance, wallet_base, room_id FROM hiveplay_tokens WHERE ss_token = ? AND user_id = ? LIMIT 1'
        );
        if (!$stmt) {
            // Older schema without wallet_base.
            $stmt = $conn->prepare(
                'SELECT client_balance, room_id FROM hiveplay_tokens WHERE ss_token = ? AND user_id = ? LIMIT 1'
            );
            if (!$stmt) {
                return null;
            }
            $stmt->bind_param('si', $ssToken, $userId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$row) {
                return null;
            }
            return [
                'client_balance' => ($row['client_balance'] !== null && $row['client_balance'] !== '')
                    ? (int) $row['client_balance'] : null,
                'wallet_base' => null,
                'session_room_id' => trim((string) ($row['room_id'] ?? '')),
            ];
        }
        $stmt->bind_param('si', $ssToken, $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return null;
        }
        return [
            'client_balance' => ($row['client_balance'] !== null && $row['client_balance'] !== '')
                ? (int) $row['client_balance'] : null,
            'wallet_base' => ($row['wallet_base'] !== null && $row['wallet_base'] !== '')
                ? (int) $row['wallet_base'] : null,
            'session_room_id' => trim((string) ($row['room_id'] ?? '')),
        ];
    } catch (Throwable $e) {
        return null;
    }
}

function hiveplay_token_set_client_balance(mysqli $conn, int $userId, string $ssToken, int $clientBalance): void
{
    $ssToken = trim($ssToken);
    if ($userId <= 0 || $ssToken === '') {
        return;
    }
    try {
        $stmt = $conn->prepare(
            'UPDATE hiveplay_tokens SET client_balance = ? WHERE user_id = ? AND ss_token = ?'
        );
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('iis', $clientBalance, $userId, $ssToken);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        // ignore — real wallet is source of truth
    }
}

function hiveplay_token_set_session_window(
    mysqli $conn,
    int $userId,
    string $ssToken,
    int $clientSeed,
    int $walletBase
): void {
    $ssToken = trim($ssToken);
    if ($userId <= 0 || $ssToken === '') {
        return;
    }
    try {
        $stmt = $conn->prepare(
            'UPDATE hiveplay_tokens SET client_balance = ?, wallet_base = ? WHERE user_id = ? AND ss_token = ?'
        );
        if (!$stmt) {
            hiveplay_token_set_client_balance($conn, $userId, $ssToken, $clientSeed);
            return;
        }
        $stmt->bind_param('iiis', $clientSeed, $walletBase, $userId, $ssToken);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        hiveplay_token_set_client_balance($conn, $userId, $ssToken, $clientSeed);
    }
}

function hiveplay_get_user_profile(mysqli $conn, int $userId): ?array
{
    // Enter-room hot path: one read, no wallet sync writes, never fail enter on missing coins row.
    $stmt = $conn->prepare('SELECT
            u.id,
            COALESCE(NULLIF(TRIM(u.username), ""), NULLIF(TRIM(u.name), ""), CONCAT("User", u.id)) AS display_name,
            u.profile_url AS avatar_url,
            COALESCE(uc.gold_coins, u.gold_coins, 0) AS gold_coins
        FROM users u
        LEFT JOIN user_coins uc ON uc.user_id = u.id
        WHERE u.id = ?
        LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $userId);
    try {
        if (!$stmt->execute()) {
            $stmt->close();
            return null;
        }
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    } catch (Throwable $e) {
        $stmt->close();
        hiveplay_log('get_user_profile_failed', ['user_id' => $userId, 'error' => $e->getMessage()]);
        return null;
    }
    if (!$row) {
        return null;
    }

    $gold = hiveplay_format_gold_decimal($row['gold_coins'] ?? 0) ?? '0.00';
    $goldInt = hiveplay_gold_to_int($gold);

    // Best-effort wallet seed — never block enter if this races under load.
    try {
        hiveplay_ensure_user_coins_row($conn, $userId);
    } catch (Throwable $e) {
        // ignore
    }

    return [
        'user_id' => (string) $row['id'],
        'user_name' => (string) $row['display_name'],
        'user_avatar' => hiveplay_absolutize_url($row['avatar_url'] ?? ''),
        'balance' => $goldInt,
        'currency_balance' => $goldInt,
        'gold_coins' => $gold,
    ];
}

function hiveplay_random_token(int $bytes = 16): string
{
    try {
        return bin2hex(random_bytes($bytes));
    } catch (Throwable $e) {
        return bin2hex(pack('dN', microtime(true), mt_rand()));
    }
}

function hiveplay_mint_session_code(mysqli $conn, int $userId, string $gameId, string $roomId = ''): array
{
    hiveplay_ensure_schema($conn);
    $cfg = hiveplay_config();
    $codeTtl = max(3600, (int) ($cfg['code_ttl_seconds'] ?? 86400));
    $ssTtl = max(300, (int) ($cfg['ss_token_ttl_seconds'] ?? 315360000));
    $nowMs = (int) round(microtime(true) * 1000);
    $codeExpire = $nowMs + ($codeTtl * 1000);
    $ssExpire = $nowMs + ($ssTtl * 1000);
    $nowMsStr = (string) $nowMs;
    $codeExpireStr = (string) $codeExpire;
    $ssExpireStr = (string) $ssExpire;

    // Swipe-down / WebView kill resume: reuse the latest LIVE session for same
    // user+game+room so ss_token stays stable and bets keep working.
    try {
        $resumeSql = 'SELECT id, code, ss_token, expire_date, code_expire_date FROM hiveplay_tokens
             WHERE user_id = ? AND game_id = ? AND room_id = ?
               AND ss_token IS NOT NULL AND ss_token <> ""
               AND expire_date > ?
             ORDER BY id DESC LIMIT 1';
        $resume = $conn->prepare($resumeSql);
        if ($resume) {
            $resume->bind_param('isss', $userId, $gameId, $roomId, $nowMsStr);
            if ($resume->execute()) {
                $live = $resume->get_result()->fetch_assoc();
                $resume->close();
                if ($live && !empty($live['code'])) {
                    $id = (int) $live['id'];
                    // Only refresh TTLs when code is close to expiry — avoid write on every reopen.
                    $existingCodeExpire = (int) ($live['code_expire_date'] ?? 0);
                    if ($existingCodeExpire < ($nowMs + 120000)) {
                        $ext = $conn->prepare(
                            'UPDATE hiveplay_tokens SET code_expire_date = ?, expire_date = ? WHERE id = ?'
                        );
                        if ($ext) {
                            $ext->bind_param('ssi', $codeExpireStr, $ssExpireStr, $id);
                            $ext->execute();
                            $ext->close();
                        }
                        $outCodeExpire = $codeExpire;
                        $outSsExpire = $ssExpire;
                    } else {
                        $outCodeExpire = $existingCodeExpire;
                        $outSsExpire = (int) ($live['expire_date'] ?? $ssExpire);
                    }
                    hiveplay_prune_user_tokens($conn, $userId);
                    return [
                        'code' => (string) $live['code'],
                        'expires_at' => $outCodeExpire,
                        'ss_expire_date' => $outSsExpire,
                        'resumed' => true,
                        'ss_token' => (string) $live['ss_token'],
                    ];
                }
            } else {
                $resume->close();
            }
        }
    } catch (Throwable $e) {
        // Fall through.
    }

    // Reuse a fresh unused code for the same user/game/room (spam-enter under load).
    try {
        $reuse = $conn->prepare(
            'SELECT code, code_expire_date, expire_date FROM hiveplay_tokens
             WHERE user_id = ? AND game_id = ? AND room_id = ? AND (ss_token IS NULL OR ss_token = "")
               AND code_expire_date > ?
             ORDER BY id DESC LIMIT 1'
        );
        if ($reuse) {
            $reuse->bind_param('isss', $userId, $gameId, $roomId, $nowMsStr);
            if ($reuse->execute()) {
                $existing = $reuse->get_result()->fetch_assoc();
                $reuse->close();
                if ($existing && !empty($existing['code'])) {
                    hiveplay_prune_user_tokens($conn, $userId);
                    return [
                        'code' => (string) $existing['code'],
                        'expires_at' => (int) ($existing['code_expire_date'] ?? $codeExpire),
                        'ss_expire_date' => (int) ($existing['expire_date'] ?? $ssExpire),
                    ];
                }
            } else {
                $reuse->close();
            }
        }
    } catch (Throwable $e) {
        // Fall through to mint.
    }

    $lastError = 'Failed to mint HivePlay session code';
    for ($attempt = 0; $attempt < 3; $attempt++) {
        $code = hiveplay_random_token(16);
        try {
            $stmt = $conn->prepare('INSERT INTO hiveplay_tokens
                (user_id, code, ss_token, game_id, room_id, expire_date, code_expire_date)
                VALUES (?, ?, NULL, ?, ?, ?, ?)');
            if (!$stmt) {
                throw new RuntimeException('Failed to mint HivePlay session code');
            }
            $stmt->bind_param('isssss', $userId, $code, $gameId, $roomId, $ssExpireStr, $codeExpireStr);
            if (!$stmt->execute()) {
                $err = $stmt->error ?: 'execute failed';
                $stmt->close();
                throw new RuntimeException($err);
            }
            $stmt->close();

            hiveplay_prune_user_tokens($conn, $userId);
            return [
                'code' => $code,
                'expires_at' => $codeExpire,
                'ss_expire_date' => $ssExpire,
            ];
        } catch (Throwable $e) {
            $lastError = $e->getMessage();
            $isRetryable = (stripos($lastError, 'Deadlock') !== false)
                || (stripos($lastError, 'try restarting transaction') !== false)
                || (stripos($lastError, 'Duplicate') !== false)
                || ((int) $e->getCode() === 1213);
            if (!$isRetryable || $attempt >= 2) {
                break;
            }
            usleep(15000 * ($attempt + 1));
        }
    }

    throw new RuntimeException($lastError);
}

function hiveplay_exchange_code_for_token(mysqli $conn, int $userId, string $code, string $gameId = ''): array
{
    hiveplay_ensure_schema($conn);
    $nowMs = (int) round(microtime(true) * 1000);
    $code = trim($code);
    if ($code === '') {
        return ['ok' => false, 'code' => 1003, 'message' => 'code required'];
    }

    $stmt = $conn->prepare('SELECT id, user_id, ss_token, expire_date, code_expire_date FROM hiveplay_tokens WHERE code = ? LIMIT 1');
    if (!$stmt) {
        return ['ok' => false, 'code' => 500, 'message' => 'database error'];
    }
    $stmt->bind_param('s', $code);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($row) {
        if ((int) $row['user_id'] !== $userId) {
            return ['ok' => false, 'code' => 1005, 'message' => 'invalid code'];
        }
        $existing = trim((string) ($row['ss_token'] ?? ''));
        $expire = (int) ($row['expire_date'] ?? 0);
        if ($existing !== '' && $expire > $nowMs) {
            return [
                'ok' => true,
                'ss_token' => $existing,
                'expire_date' => $expire,
            ];
        }
        $codeExpire = (int) ($row['code_expire_date'] ?? 0);
        if ($existing === '' && $codeExpire > 0 && $codeExpire < $nowMs) {
            return ['ok' => false, 'code' => 1005, 'message' => 'code expired'];
        }
        $ssToken = hiveplay_random_token(16);
        $cfg = hiveplay_config();
        $ssTtl = max(300, (int) ($cfg['ss_token_ttl_seconds'] ?? 315360000));
        $expire = $nowMs + ($ssTtl * 1000);
        $upd = $conn->prepare('UPDATE hiveplay_tokens SET ss_token = ?, expire_date = ?, game_id = COALESCE(NULLIF(?, ""), game_id) WHERE id = ?');
        if (!$upd) {
            return ['ok' => false, 'code' => 500, 'message' => 'database error'];
        }
        $id = (int) $row['id'];
        $expireStr = (string) $expire;
        $upd->bind_param('sssi', $ssToken, $expireStr, $gameId, $id);
        $upd->execute();
        $upd->close();
        return ['ok' => true, 'ss_token' => $ssToken, 'expire_date' => $expire];
    }

    // HivePlay console Debugging tool may send a code we did not mint.
    // Signature already verified, user exists — issue ss_token so 10006 unblocks.
    $ssToken = hiveplay_random_token(16);
    $cfg = hiveplay_config();
    $ssTtl = max(300, (int) ($cfg['ss_token_ttl_seconds'] ?? 315360000));
    $expire = $nowMs + ($ssTtl * 1000);
    $ins = $conn->prepare('INSERT INTO hiveplay_tokens
        (user_id, code, ss_token, game_id, expire_date, code_expire_date)
        VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            ss_token = VALUES(ss_token),
            expire_date = VALUES(expire_date),
            user_id = VALUES(user_id)');
    if (!$ins) {
        return ['ok' => false, 'code' => 500, 'message' => 'database error'];
    }
    $expireStr = (string) $expire;
    $ins->bind_param('isssss', $userId, $code, $ssToken, $gameId, $expireStr, $expireStr);
    if (!$ins->execute()) {
        $ins->close();
        return ['ok' => false, 'code' => 500, 'message' => 'failed to issue ss_token'];
    }
    $ins->close();

    return ['ok' => true, 'ss_token' => $ssToken, 'expire_date' => $expire];
}

function hiveplay_validate_ss_token(mysqli $conn, int $userId, string $ssToken, bool $allowExpired = false): bool
{
    $ssToken = trim($ssToken);
    if ($ssToken === '') {
        return false;
    }
    $nowMs = (int) round(microtime(true) * 1000);

    // Prefer non-expired token.
    $stmt = $conn->prepare('SELECT id, expire_date FROM hiveplay_tokens WHERE ss_token = ? AND user_id = ? LIMIT 1');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('si', $ssToken, $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return false;
    }

    $expire = (int) ($row['expire_date'] ?? 0);
    if ($expire > $nowMs) {
        return true;
    }

    // Mid-game bets must not die on TTL under load — renew and accept.
    if (!$allowExpired) {
        return false;
    }

    $cfg = hiveplay_config();
    $ssTtl = max(300, (int) ($cfg['ss_token_ttl_seconds'] ?? 315360000));
    $newExpire = $nowMs + ($ssTtl * 1000);
    $tokenId = (int) ($row['id'] ?? 0);
    if ($tokenId > 0) {
        try {
            $upd = $conn->prepare('UPDATE hiveplay_tokens SET expire_date = ? WHERE id = ?');
            if ($upd) {
                $newExpireStr = (string) $newExpire;
                $upd->bind_param('si', $newExpireStr, $tokenId);
                $upd->execute();
                $upd->close();
            }
        } catch (Throwable $e) {
            // Token still valid for this request even if renew write races.
        }
    }
    return true;
}

/**
 * After swipe-down WebView kill, HivePlay may call change_balance with an ss_token
 * that is missing from our table. Signature is already verified — bind once, fast.
 * Happy path is a single indexed lookup via hiveplay_validate_ss_token.
 */
function hiveplay_accept_ss_token_for_request(
    mysqli $conn,
    int $userId,
    string $ssToken,
    string $gameId = ''
): bool {
    $ssToken = trim($ssToken);
    if ($userId <= 0 || $ssToken === '') {
        return false;
    }
    if (hiveplay_validate_ss_token($conn, $userId, $ssToken, true)) {
        return true;
    }

    // Fast heal only: one INSERT of the signed token (no multi-select / alias storms).
    try {
        $cfg = hiveplay_config();
        $ssTtl = max(300, (int) ($cfg['ss_token_ttl_seconds'] ?? 315360000));
        $nowMs = (int) round(microtime(true) * 1000);
        $newExpire = (string) ($nowMs + ($ssTtl * 1000));
        $code = 'bind_' . hiveplay_random_token(8);
        $ins = $conn->prepare(
            'INSERT INTO hiveplay_tokens
                (user_id, code, ss_token, game_id, expire_date, code_expire_date)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        if ($ins) {
            $ins->bind_param('isssss', $userId, $code, $ssToken, $gameId, $newExpire, $newExpire);
            $ok = $ins->execute();
            $ins->close();
            if ($ok) {
                return true;
            }
        }
        // Duplicate ss_token race — treat as valid if row exists now.
        return hiveplay_validate_ss_token($conn, $userId, $ssToken, true);
    } catch (Throwable $e) {
        return hiveplay_validate_ss_token($conn, $userId, $ssToken, true);
    }
}

function hiveplay_existing_order_balance(mysqli $conn, string $orderId): ?int
{
    $claim = hiveplay_claim_get($conn, $orderId);
    if ($claim !== null) {
        return (int) $claim['client_balance'];
    }
    $stmt = $conn->prepare(
        'SELECT balance_after, client_balance_after FROM hiveplay_transactions WHERE order_id = ? LIMIT 1'
    );
    if (!$stmt) {
        $stmt = $conn->prepare('SELECT balance_after FROM hiveplay_transactions WHERE order_id = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('s', $orderId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return null;
        }
        $bal = (int) $row['balance_after'];
        // -1 = pending claim (in-flight bet); treat as not settled yet.
        return $bal >= 0 ? hiveplay_client_balance_from_real($bal) : null;
    }
    $stmt->bind_param('s', $orderId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return null;
    }
    $bal = (int) $row['balance_after'];
    if ($bal < 0) {
        return null;
    }
    if ($row['client_balance_after'] !== null && $row['client_balance_after'] !== '') {
        return (int) $row['client_balance_after'];
    }
    return hiveplay_client_balance_from_real($bal);
}

/** True when HivePlay diff_msg is a settle / payout / refund (not a bet). */
function hiveplay_is_settle_diff_msg(string $diffMsg): bool
{
    $m = strtolower(trim($diffMsg));
    if ($m === '') {
        return false;
    }
    return str_contains($m, 'result')
        || str_contains($m, 'settle')
        || str_contains($m, 'win')
        || str_contains($m, 'refund')
        || str_contains($m, 'cancel')
        || str_contains($m, 'return');
}

/**
 * Drop old session rows so heartbeat / token lookup stay O(1).
 * Heavy users were accumulating 400–700 rows; mass UPDATEs then
 * slowed change_balance and surfaced as client Network/System errors.
 */
function hiveplay_prune_user_tokens(mysqli $conn, int $userId, int $keepNewest = 8): void
{
    if ($userId <= 0) {
        return;
    }
    $keepNewest = max(3, min(30, $keepNewest));
    try {
        $cntStmt = $conn->prepare('SELECT COUNT(*) AS c FROM hiveplay_tokens WHERE user_id = ?');
        if (!$cntStmt) {
            return;
        }
        $cntStmt->bind_param('i', $userId);
        $cntStmt->execute();
        $count = (int) (($cntStmt->get_result()->fetch_assoc()['c'] ?? 0));
        $cntStmt->close();
        if ($count <= $keepNewest) {
            return;
        }

        $nowMs = (string) ((int) round(microtime(true) * 1000));
        // Prefer live ss_token rows, then newest ids — never drop an active session first.
        $sel = $conn->prepare(
            'SELECT id FROM hiveplay_tokens
             WHERE user_id = ?
             ORDER BY
               (ss_token IS NOT NULL AND ss_token <> \'\' AND expire_date > ?) DESC,
               id DESC
             LIMIT ?'
        );
        if (!$sel) {
            return;
        }
        $sel->bind_param('isi', $userId, $nowMs, $keepNewest);
        $sel->execute();
        $res = $sel->get_result();
        $keepIds = [];
        while ($row = $res->fetch_assoc()) {
            $keepIds[] = (int) $row['id'];
        }
        $sel->close();
        if ($keepIds === []) {
            return;
        }
        $inList = implode(',', $keepIds);
        $conn->query(
            'DELETE FROM hiveplay_tokens WHERE user_id = ' . (int) $userId
            . ' AND id NOT IN (' . $inList . ')'
        );
    } catch (Throwable $e) {
        // Prune must never block mint / bets.
    }
}

/**
 * Extend code + ss_token TTLs on every live callback so long sessions
 * (15–20+ min) do not die mid-bet and leave stakes uncredited.
 */
function hiveplay_heartbeat_session(mysqli $conn, int $userId, string $ssToken = '', string $gameId = ''): void
{
    if ($userId <= 0) {
        return;
    }
    $cfg = hiveplay_config();
    $codeTtl = max(3600, (int) ($cfg['code_ttl_seconds'] ?? 86400));
    $ssTtl = max(300, (int) ($cfg['ss_token_ttl_seconds'] ?? 315360000));
    $nowMs = (int) round(microtime(true) * 1000);
    $codeExpire = (string) ($nowMs + ($codeTtl * 1000));
    $ssExpire = (string) ($nowMs + ($ssTtl * 1000));
    $ssToken = trim($ssToken);
    $gameId = trim($gameId);

    try {
        if ($ssToken !== '') {
            $stmt = $conn->prepare(
                'UPDATE hiveplay_tokens
                 SET code_expire_date = ?, expire_date = ?
                 WHERE user_id = ? AND ss_token = ?'
            );
            if ($stmt) {
                $stmt->bind_param('ssis', $codeExpire, $ssExpire, $userId, $ssToken);
                $stmt->execute();
                if ($stmt->affected_rows > 0) {
                    $stmt->close();
                    return;
                }
                $stmt->close();
            }
        }
        // Fallback: refresh ONLY the newest row (never all historical tokens).
        if ($gameId !== '') {
            $stmt = $conn->prepare(
                'UPDATE hiveplay_tokens
                 SET code_expire_date = ?, expire_date = ?
                 WHERE id = (
                     SELECT id FROM (
                         SELECT id FROM hiveplay_tokens
                         WHERE user_id = ? AND game_id = ?
                         ORDER BY id DESC LIMIT 1
                     ) t
                 )'
            );
            if ($stmt) {
                $stmt->bind_param('ssis', $codeExpire, $ssExpire, $userId, $gameId);
                $stmt->execute();
                if ($stmt->affected_rows > 0) {
                    $stmt->close();
                    return;
                }
                $stmt->close();
            }
        }
        $stmt = $conn->prepare(
            'UPDATE hiveplay_tokens
             SET code_expire_date = ?, expire_date = ?
             WHERE id = (
                 SELECT id FROM (
                     SELECT id FROM hiveplay_tokens
                     WHERE user_id = ?
                     ORDER BY id DESC LIMIT 1
                 ) t
             )'
        );
        if ($stmt) {
            $stmt->bind_param('ssi', $codeExpire, $ssExpire, $userId);
            $stmt->execute();
            $stmt->close();
        }
    } catch (Throwable $e) {
        // Heartbeat must never fail bets / enter.
    }
}

/**
 * If the last HivePlay activity was bets and the round never settled
 * (game stream died), credit unsettled stakes back to the wallet.
 *
 * @return array{refunded:int,order_id:?string}|null
 */
function hiveplay_maybe_refund_orphan_stakes(mysqli $conn, int $userId, ?int $idleSeconds = null): ?array
{
    if ($userId <= 0) {
        return null;
    }
    $cfg = hiveplay_config();
    if ($idleSeconds === null) {
        $idleSeconds = (int) ($cfg['orphan_refund_idle_seconds'] ?? 300);
    }
    $idleSeconds = max(60, $idleSeconds);

    $last = $conn->prepare(
        'SELECT id, currency_diff, diff_msg, balance_after, game_id, room_id, created_at
         FROM hiveplay_transactions
         WHERE user_id = ?
         ORDER BY id DESC LIMIT 1'
    );
    if (!$last) {
        return null;
    }
    $last->bind_param('i', $userId);
    $last->execute();
    $lastRow = $last->get_result()->fetch_assoc();
    $last->close();
    if (!$lastRow) {
        return null;
    }
    if (hiveplay_is_settle_diff_msg((string) ($lastRow['diff_msg'] ?? ''))) {
        return null;
    }
    // Only refund when the open position ends on a bet (or other debit).
    if ((int) ($lastRow['currency_diff'] ?? 0) >= 0) {
        return null;
    }

    $lastAt = strtotime((string) ($lastRow['created_at'] ?? ''));
    if ($lastAt === false || (time() - $lastAt) < $idleSeconds) {
        return null;
    }

    $settle = $conn->prepare(
        'SELECT id FROM hiveplay_transactions
         WHERE user_id = ?
           AND (
             diff_msg LIKE "%result%" OR diff_msg LIKE "%settle%" OR diff_msg LIKE "%win%"
             OR diff_msg LIKE "%refund%" OR diff_msg LIKE "%cancel%" OR diff_msg LIKE "%return%"
             OR currency_diff > 0
           )
         ORDER BY id DESC LIMIT 1'
    );
    if (!$settle) {
        return null;
    }
    $settle->bind_param('i', $userId);
    $settle->execute();
    $settleRow = $settle->get_result()->fetch_assoc();
    $settle->close();
    $afterId = (int) ($settleRow['id'] ?? 0);

    $sumSql = 'SELECT COALESCE(SUM(currency_diff), 0) AS net_diff, COUNT(*) AS n
               FROM hiveplay_transactions
               WHERE user_id = ? AND id > ?';
    $sum = $conn->prepare($sumSql);
    if (!$sum) {
        return null;
    }
    $sum->bind_param('ii', $userId, $afterId);
    $sum->execute();
    $sumRow = $sum->get_result()->fetch_assoc();
    $sum->close();
    $netDiff = (int) ($sumRow['net_diff'] ?? 0);
    $n = (int) ($sumRow['n'] ?? 0);
    // netDiff is negative while stakes are open (bets with no result yet).
    if ($n <= 0 || $netDiff >= 0) {
        return null;
    }
    $refund = abs($netDiff);
    if ($refund <= 0) {
        return null;
    }

    // Safety: users.gold_coins is only mirrored on settles, so it stays at the
    // last settled balance while bets drain user_coins. Require that desync
    // before refunding — avoids crediting intentional end-of-round leftovers.
    $uc = $conn->prepare(
        'SELECT uc.gold_coins AS wallet_gold, u.gold_coins AS users_gold
         FROM user_coins uc
         INNER JOIN users u ON u.id = uc.user_id
         WHERE uc.user_id = ?
         LIMIT 1'
    );
    if ($uc) {
        $uc->bind_param('i', $userId);
        $uc->execute();
        $balRow = $uc->get_result()->fetch_assoc();
        $uc->close();
        $walletGold = (float) ($balRow['wallet_gold'] ?? 0);
        $usersGold = (float) ($balRow['users_gold'] ?? 0);
        $desync = $usersGold - $walletGold;
        if ($desync < max(1.0, $refund * 0.5)) {
            hiveplay_log('orphan_refund_skipped_no_desync', [
                'user_id' => $userId,
                'refund' => $refund,
                'wallet' => $walletGold,
                'users' => $usersGold,
                'desync' => $desync,
            ]);
            return null;
        }
        // Never refund more than the observed desync (prevents over-credit).
        if ($desync < $refund) {
            $refund = (int) floor($desync);
        }
    }
    if ($refund <= 0) {
        return null;
    }

    $orderId = 'hp_orphan_refund_' . $userId . '_' . (int) ($lastRow['id'] ?? 0);
    if (hiveplay_existing_order_balance($conn, $orderId) !== null) {
        return null;
    }

    $payload = [
        'user_id' => (string) $userId,
        'order_id' => $orderId,
        'ss_token' => 'orphan_refund',
        'currency_diff' => $refund,
        'diff_msg' => 'orphan_refund',
        'game_id' => (string) ($lastRow['game_id'] ?? ''),
        'room_id' => (string) ($lastRow['room_id'] ?? ''),
        'game_round_id' => 'orphan_' . (int) ($lastRow['id'] ?? 0),
    ];

    // Bypass ss_token checks — this is an internal recovery credit.
    $result = hiveplay_apply_balance_change_once(
        $conn,
        $userId,
        $orderId,
        (string) ($lastRow['game_id'] ?? ''),
        (string) ($lastRow['room_id'] ?? ''),
        (string) ($payload['game_round_id'] ?? ''),
        'orphan_refund',
        $refund,
        $payload
    );
    if (empty($result['ok'])) {
        hiveplay_log('orphan_refund_failed', [
            'user_id' => $userId,
            'refund' => $refund,
            'error' => $result['message'] ?? $result['error'] ?? 'unknown',
        ]);
        return null;
    }

    try {
        hiveplay_write_users_gold(
            $conn,
            $userId,
            number_format((int) ($result['currency_balance'] ?? 0), 2, '.', '')
        );
    } catch (Throwable $e) {
        // ignore
    }

    hiveplay_log('orphan_refund_applied', [
        'user_id' => $userId,
        'refund' => $refund,
        'order_id' => $orderId,
        'balance_after' => (int) ($result['currency_balance'] ?? 0),
        'idle_seconds' => $idleSeconds,
    ]);

    return [
        'refunded' => $refund,
        'order_id' => $orderId,
        'currency_balance' => (int) ($result['currency_balance'] ?? 0),
    ];
}


/**
 * Tiny hot table for fast idempotency (full hiveplay_transactions insert is deferred).
 * Table is created once at deploy — never run DDL on the bet hot path.
 */
function hiveplay_ensure_order_claims_table(mysqli $conn): void
{
    // Intentionally no-op on hot path. DDL under load caused claim INSERT latency spikes.
    return;
}

function hiveplay_claim_get(mysqli $conn, string $orderId): ?array
{
    $oid = $conn->real_escape_string($orderId);
    $res = $conn->query(
        "SELECT balance_after, client_balance FROM hiveplay_order_claims WHERE order_id = '{$oid}' LIMIT 1"
    );
    if (!$res) {
        hiveplay_ensure_order_claims_table($conn);
        $res = $conn->query(
            "SELECT balance_after, client_balance FROM hiveplay_order_claims WHERE order_id = '{$oid}' LIMIT 1"
        );
        if (!$res) {
            return null;
        }
    }
    $row = $res->fetch_assoc();
    return $row ?: null;
}

function hiveplay_persist_balance_ledger(mysqli $conn, array $ledger): void
{
    $orderId = (string) ($ledger['order_id'] ?? '');
    if ($orderId === '') {
        return;
    }
    $userId = (int) ($ledger['user_id'] ?? 0);
    $gameId = (string) ($ledger['game_id'] ?? '');
    $roomId = (string) ($ledger['room_id'] ?? '');
    $roundId = (string) ($ledger['round_id'] ?? '');
    $diffMsg = (string) ($ledger['diff_msg'] ?? '');
    $currencyDiff = (int) ($ledger['currency_diff'] ?? 0);
    $newInt = (int) ($ledger['balance_after'] ?? 0);
    $clientBal = (int) ($ledger['client_balance'] ?? 0);

    $oid = $conn->real_escape_string($orderId);
    $gid = $conn->real_escape_string($gameId);
    $dmsg = $conn->real_escape_string($diffMsg);
    $rid = $conn->real_escape_string($roomId);
    $rrid = $conn->real_escape_string($roundId);
    @$conn->query(
        'INSERT IGNORE INTO hiveplay_transactions
            (order_id, user_id, game_id, currency_diff, diff_msg, room_id, game_round_id, balance_after, client_balance_after)
         VALUES (
            \'' . $oid . '\',' .
            $userId . ',' .
            '\'' . $gid . '\',' .
            $currencyDiff . ',' .
            '\'' . $dmsg . '\',' .
            '\'' . $rid . '\',' .
            '\'' . $rrid . '\',' .
            $newInt . ',' .
            $clientBal .
         ')'
    );
}

function hiveplay_apply_balance_change(mysqli $conn, array $payload): array
{
    $externalUserId = trim((string) hiveplay_pick($payload, ['user_id', 'userId'], ''));
    $ssToken = trim((string) hiveplay_pick($payload, ['ss_token', 'ssToken'], ''));
    $orderId = trim((string) hiveplay_pick($payload, ['order_id', 'orderId'], ''));
    $gameId = trim((string) hiveplay_pick($payload, ['game_id', 'gameId'], ''));
    $roomId = trim((string) hiveplay_pick($payload, ['room_id', 'roomId'], ''));
    $roundId = trim((string) hiveplay_pick($payload, ['game_round_id', 'gameRoundId'], ''));
    $diffMsg = trim((string) hiveplay_pick($payload, ['diff_msg', 'diffMsg'], ''));
    $currencyDiff = hiveplay_pick($payload, ['currency_diff', 'currencyDiff'], null);

    if ($externalUserId === '' || $ssToken === '' || $orderId === '' || $currencyDiff === null || $currencyDiff === '') {
        return ['ok' => false, 'code' => 1003, 'message' => 'missing required fields'];
    }
    if (!is_numeric($currencyDiff)) {
        return ['ok' => false, 'code' => 1003, 'message' => 'invalid currency_diff'];
    }
    $currencyDiff = (int) $currencyDiff;

    // Hot path: numeric PK only (HivePlay launch uid).
    if (!preg_match('/^[1-9][0-9]*$/', $externalUserId)) {
        $userId = hiveplay_find_user_id($conn, $externalUserId);
    } else {
        $userId = (int) $externalUserId;
    }
    if (!$userId) {
        return ['ok' => false, 'code' => 1004, 'message' => 'user not found'];
    }

    // Existing game sessions must respect account bans and wallet holds; placed stakes may still settle.
    if ($currencyDiff < 0) {
        $ban = $conn->prepare('SELECT u.is_banned, COALESCE(b.wallet_blocked, 0) AS wallet_blocked FROM users u LEFT JOIN user_exchange_blocks b ON b.user_id=u.id WHERE u.id = ? LIMIT 1');
        $ban->bind_param('i', $userId);
        $ban->execute();
        $account = $ban->get_result()->fetch_assoc();
        $ban->close();
        if (!$account || (int) $account['is_banned'] !== 0 || (int) $account['wallet_blocked'] !== 0) {
            return ['ok' => false, 'code' => 1005, 'message' => 'account unavailable'];
        }
    }

    // One token read: validate + int32 session seeds. No order pre-check (unique INSERT).
    $window = hiveplay_token_get_session_window($conn, $userId, $ssToken);
    if ($window === null) {
        hiveplay_log('invalid_ss_token', [
            'user_id' => $userId,
            'game_id' => $gameId,
            'order_id' => $orderId,
        ]);
        return ['ok' => false, 'code' => 1005, 'message' => 'invalid ss_token'];
    }
    $clientSeed = $window['client_balance'];
    $walletBase = $window['wallet_base'];
    $sessionRoomId = trim((string) ($window['session_room_id'] ?? ''));

    $lastError = '';
    for ($attempt = 0; $attempt < 2; $attempt++) {
        $result = hiveplay_apply_balance_change_once(
            $conn,
            $userId,
            $orderId,
            $gameId,
            $roomId,
            $roundId,
            $diffMsg,
            $currencyDiff,
            $payload,
            $clientSeed,
            $walletBase
        );
        if (!empty($result['ok'])) {
            // No per-bet token UPDATE — client bal from session seeds + real wallet.
            return $result;
        }
        $lastError = (string) ($result['error'] ?? $result['message'] ?? '');
        $isDeadlock = !empty($result['retry'])
            || stripos($lastError, 'Deadlock') !== false
            || stripos($lastError, 'try restarting transaction') !== false
            || stripos($lastError, 'Lock wait timeout') !== false;
        if (!$isDeadlock) {
            return $result;
        }
        usleep(2000 * ($attempt + 1));
        $existing = hiveplay_existing_order_balance($conn, $orderId);
        if ($existing !== null) {
            return ['ok' => true, 'currency_balance' => $existing, 'idempotent' => true];
        }
    }

    hiveplay_log('change_balance_failed', ['error' => $lastError, 'order_id' => $orderId, 'user_id' => $userId]);
    return ['ok' => false, 'code' => 500, 'message' => 'Please try again later'];
}

function hiveplay_is_refund_diff_msg(string $diffMsg): bool
{
    $m = strtolower(trim($diffMsg));
    if ($m === '' || $m === 'orphan_refund') {
        return false;
    }
    return str_contains($m, 'refund')
        || str_contains($m, 'cancel')
        || str_contains($m, 'return');
}

/**
 * Coins already taken (and already paid back) for this round.
 * Claims cover the moment the bet response is flushed before the ledger insert.
 *
 * @return array{stake:int,paid:int,pending:bool}
 */
function hiveplay_round_stake(
    mysqli $conn,
    int $userId,
    string $gameId,
    string $roundId,
    string $orderId
): array {
    $empty = ['stake' => 0, 'paid' => 0, 'pending' => false];
    if ($userId <= 0) {
        return $empty;
    }

    // Empty round_id / mismatched result rounds (Third reserve): look back 24h.
    $seconds = max(86400, (int) game_payout_recent_stake_seconds());
    $txSql = 'SELECT
            COALESCE(SUM(CASE WHEN currency_diff < 0 THEN -currency_diff ELSE 0 END), 0) AS stake,
            COALESCE(SUM(CASE WHEN currency_diff > 0 THEN currency_diff ELSE 0 END), 0) AS paid
         FROM hiveplay_transactions
         WHERE user_id = ? AND order_id <> ?';
    if ($roundId !== '') {
        $txSql .= ' AND game_round_id = ?';
    } else {
        $txSql .= ' AND game_id = ? AND created_at >= (NOW() - INTERVAL ' . $seconds . ' SECOND)';
    }
    $stake = 0;
    $paid = 0;
    $stmt = $conn->prepare($txSql);
    if ($stmt) {
        if ($roundId !== '') {
            $stmt->bind_param('iss', $userId, $orderId, $roundId);
        } else {
            $stmt->bind_param('iss', $userId, $orderId, $gameId);
        }
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $stake = (int) ($row['stake'] ?? 0);
        $paid = (int) ($row['paid'] ?? 0);
    }
    if ($stake > 0 || $paid > 0) {
        return ['stake' => max(0, $stake), 'paid' => max(0, $paid), 'pending' => false];
    }

    $claimSql = 'SELECT
            COALESCE(SUM(CASE WHEN currency_diff < 0 AND balance_after >= 0 THEN -currency_diff ELSE 0 END), 0) AS stake,
            COALESCE(SUM(CASE WHEN currency_diff > 0 AND balance_after >= 0 THEN currency_diff ELSE 0 END), 0) AS paid,
            COALESCE(SUM(CASE WHEN currency_diff < 0 AND balance_after < 0 THEN 1 ELSE 0 END), 0) AS pending
         FROM hiveplay_order_claims
         WHERE user_id = ? AND order_id <> ?';
    if ($roundId !== '') {
        $claimSql .= ' AND game_round_id = ?';
    } else {
        $claimSql .= ' AND game_id = ? AND created_at >= (NOW() - INTERVAL ' . $seconds . ' SECOND)';
    }
    $pending = false;
    $stmt = $conn->prepare($claimSql);
    if ($stmt) {
        if ($roundId !== '') {
            $stmt->bind_param('iss', $userId, $orderId, $roundId);
        } else {
            $stmt->bind_param('iss', $userId, $orderId, $gameId);
        }
        if ($stmt->execute()) {
            $row = $stmt->get_result()->fetch_assoc();
            $stake = (int) ($row['stake'] ?? 0);
            $paid = (int) ($row['paid'] ?? 0);
            $pending = ((int) ($row['pending'] ?? 0)) > 0;
        }
        $stmt->close();
    }

    // Third reserve / some titles credit wins under a different game_round_id
    // than the bet. When the result round has no stake, use recent same-game stake.
    if ($roundId !== '' && $stake <= 0 && $paid <= 0 && !$pending && $gameId !== '') {
        return hiveplay_round_stake($conn, $userId, $gameId, '', $orderId);
    }

    return ['stake' => max(0, $stake), 'paid' => max(0, $paid), 'pending' => $pending];
}

function hiveplay_apply_balance_change_once(
    mysqli $conn,
    int $userId,
    string $orderId,
    string $gameId,
    string $roomId,
    string $roundId,
    string $diffMsg,
    int $currencyDiff,
    array $payload,
    ?int $clientSeed = null,
    ?int $walletBase = null
): array {
    static $lockWaitSet = false;
    if (!$lockWaitSet) {
        @$conn->query('SET SESSION innodb_lock_wait_timeout = 1');
        $lockWaitSet = true;
    }

    $oid = $conn->real_escape_string($orderId);
    $gid = $conn->real_escape_string($gameId);
    $dmsg = $conn->real_escape_string(substr($diffMsg, 0, 64));
    $rid = $conn->real_escape_string($roomId);
    $rrid = $conn->real_escape_string($roundId);

    // Opportunistic prune of old settled claims (1 in 100 requests) so claims table stays tiny (<500 rows).
    if (mt_rand(1, 100) === 1) {
        @$conn->query('DELETE FROM hiveplay_order_claims WHERE created_at < (NOW() - INTERVAL 2 HOUR) LIMIT 2000');
    }

    // 1) Fast claim (small PK table) = idempotency mutex. No GET_LOCK wait.
    $claimed = $conn->query(
        'INSERT INTO hiveplay_order_claims
            (order_id, user_id, currency_diff, balance_after, client_balance, game_id, room_id, game_round_id, diff_msg)
         VALUES (
            \'' . $oid . '\',' .
            (int) $userId . ',' .
            (int) $currencyDiff . ',
            -1, 0,' .
            '\'' . $gid . '\',' .
            '\'' . $rid . '\',' .
            '\'' . $rrid . '\',' .
            '\'' . $dmsg . '\')'
    );
    if (!$claimed) {
        // Same order already in flight or done — poll briefly (double-tap / HivePlay retry).
        for ($i = 0; $i < 8; $i++) {
            $row = hiveplay_claim_get($conn, $orderId);
            if ($row !== null && (int) $row['balance_after'] >= 0) {
                return ['ok' => true, 'currency_balance' => (int) $row['client_balance'], 'idempotent' => true];
            }
            usleep(8000);
        }
        // Stale pending claim (>2s) — clear so a retry can proceed.
        $conn->query(
            'DELETE FROM hiveplay_order_claims
             WHERE order_id = \'' . $oid . '\' AND balance_after < 0
               AND created_at < (NOW() - INTERVAL 2 SECOND)
             LIMIT 1'
        );
        return [
            'ok' => false,
            'code' => 500,
            'message' => 'Please try again later',
            'error' => 'order_busy',
            'retry' => true,
        ];
    }

    // A credit must match coins this round already took. Bets stay on the fast path.
    if ($currencyDiff > 0 && strtolower(trim($diffMsg)) !== 'orphan_refund') {
        $guardFile = dirname(__DIR__, 2) . '/public/game_payout_guard.php';
        if (is_file($guardFile)) {
            require_once $guardFile;
        }
        $roundStake = function_exists('game_payout_check')
            ? hiveplay_round_stake($conn, $userId, $gameId, $roundId, $orderId)
            : ['stake' => 0, 'paid' => 0, 'pending' => false];
        if (!empty($roundStake['pending']) && (int) $roundStake['stake'] <= 0) {
            $conn->query('DELETE FROM hiveplay_order_claims WHERE order_id = \'' . $oid . '\' AND balance_after < 0 LIMIT 1');
            return [
                'ok' => false,
                'code' => 500,
                'message' => 'Please try again later',
                'error' => 'stake_pending',
                'retry' => true,
            ];
        }
        $check = function_exists('game_payout_check')
            ? game_payout_check(
                (int) $roundStake['stake'],
                (int) $roundStake['paid'],
                $currencyDiff,
                hiveplay_is_refund_diff_msg($diffMsg)
            )
            : ['ok' => false];
        if (empty($check['ok'])) {
            $conn->query('DELETE FROM hiveplay_order_claims WHERE order_id = \'' . $oid . '\' AND balance_after < 0 LIMIT 1');
            $cur = $conn->query('SELECT gold_coins FROM user_coins WHERE user_id = ' . (int) $userId . ' LIMIT 1');
            $currentInt = 0;
            if ($cur && ($crow = $cur->fetch_assoc())) {
                $currentInt = (int) round((float) $crow['gold_coins']);
            }
            if ($clientSeed !== null && $walletBase !== null) {
                $clientCur = hiveplay_client_balance_from_session($currentInt, $clientSeed, $walletBase);
            } else {
                $clientCur = $clientSeed ?? hiveplay_client_balance_from_real($currentInt);
            }
            hiveplay_log('payout_exceeds_stake', [
                'user_id' => $userId,
                'game_id' => $gameId,
                'round_id' => $roundId,
                'order_id' => $orderId,
                'stake' => (int) $roundStake['stake'],
                'paid' => (int) $roundStake['paid'],
                'credit' => $currencyDiff,
                'diff_msg' => $diffMsg,
            ]);
            return [
                'ok' => false,
                'code' => 1008,
                'message' => 'payout exceeds stake',
                'data' => ['currency_balance' => $clientCur],
            ];
        }
        $allowed = (int) ($check['pay'] ?? $currencyDiff);
        if (!empty($check['clamped']) && $allowed > 0 && $allowed < $currencyDiff) {
            hiveplay_log('payout_capped', [
                'user_id' => $userId,
                'game_id' => $gameId,
                'round_id' => $roundId,
                'order_id' => $orderId,
                'stake' => (int) $roundStake['stake'],
                'paid' => (int) $roundStake['paid'],
                'credit' => $currencyDiff,
                'paid_now' => $allowed,
                'diff_msg' => $diffMsg,
            ]);
            $currencyDiff = $allowed;
            $conn->query(
                'UPDATE hiveplay_order_claims SET currency_diff = ' . (int) $currencyDiff .
                ' WHERE order_id = \'' . $oid . '\' LIMIT 1'
            );
        }
    }

    // 2) Autocommit wallet update — capture new balance via user var (one lock hold).
    $newInt = 0;
    if ($currencyDiff < 0) {
        $debit = abs($currencyDiff);
        $debitStr = sprintf('%.2F', $debit);
        $ok = $conn->query(
            'UPDATE user_coins
             SET gold_coins = (@hp_bal := gold_coins - ' . $debitStr . '), updated_at = NOW()
             WHERE user_id = ' . (int) $userId . ' AND gold_coins >= ' . $debitStr
        );
        if (!$ok || $conn->affected_rows <= 0) {
            $conn->query('DELETE FROM hiveplay_order_claims WHERE order_id = \'' . $oid . '\' AND balance_after < 0 LIMIT 1');
            $cur = $conn->query('SELECT gold_coins FROM user_coins WHERE user_id = ' . (int) $userId . ' LIMIT 1');
            $currentInt = 0;
            if ($cur && ($crow = $cur->fetch_assoc())) {
                $currentInt = (int) round((float) $crow['gold_coins']);
            }
            if ($clientSeed !== null && $walletBase !== null) {
                $clientCur = hiveplay_client_balance_from_session($currentInt, $clientSeed, $walletBase);
            } else {
                $clientCur = $clientSeed ?? hiveplay_client_balance_from_real($currentInt);
            }
            return ['ok' => false, 'code' => 1006, 'message' => 'insufficient balance', 'data' => ['currency_balance' => $clientCur]];
        }
        $vres = $conn->query('SELECT @hp_bal AS gold_coins');
        $row = $vres ? $vres->fetch_assoc() : null;
        $newInt = (int) round((float) ($row['gold_coins'] ?? 0));
    } elseif ($currencyDiff > 0) {
        $creditStr = sprintf('%.2F', $currencyDiff);
        $ok = $conn->query(
            'UPDATE user_coins
             SET gold_coins = (@hp_bal := gold_coins + ' . $creditStr . '), updated_at = NOW()
             WHERE user_id = ' . (int) $userId
        );
        if (!$ok || $conn->affected_rows <= 0) {
            $conn->query('DELETE FROM hiveplay_order_claims WHERE order_id = \'' . $oid . '\' AND balance_after < 0 LIMIT 1');
            return ['ok' => false, 'code' => 500, 'message' => 'wallet unavailable'];
        }
        $vres = $conn->query('SELECT @hp_bal AS gold_coins');
        $row = $vres ? $vres->fetch_assoc() : null;
        $newInt = (int) round((float) ($row['gold_coins'] ?? 0));
    } else {
        $sel = $conn->query('SELECT gold_coins FROM user_coins WHERE user_id = ' . (int) $userId . ' LIMIT 1');
        if (!$sel || !($walletRow = $sel->fetch_assoc())) {
            $conn->query('DELETE FROM hiveplay_order_claims WHERE order_id = \'' . $oid . '\' AND balance_after < 0 LIMIT 1');
            return ['ok' => false, 'code' => 500, 'message' => 'wallet unavailable'];
        }
        $newInt = (int) round((float) $walletRow['gold_coins']);
    }
    if ($clientSeed !== null && $walletBase !== null) {
        $clientBal = hiveplay_client_balance_from_session($newInt, $clientSeed, $walletBase);
    } else {
        $prevReal = $newInt - $currencyDiff;
        $prevClient = $clientSeed ?? hiveplay_client_balance_from_real(max(0, $prevReal));
        $clientBal = hiveplay_advance_client_balance($prevClient, $currencyDiff, $newInt);
    }

    // 3) Finalize claim (still tiny table).
    $conn->query(
        'UPDATE hiveplay_order_claims
         SET balance_after = ' . (int) $newInt . ',
             client_balance = ' . (int) $clientBal . '
         WHERE order_id = \'' . $oid . '\' LIMIT 1'
    );

    return [
        'ok' => true,
        'currency_balance' => $clientBal,
        'real_currency_balance' => $newInt,
        'idempotent' => false,
        'user_id' => $userId,
        'currency_diff' => $currencyDiff,
        'order_id' => $orderId,
        'game_id' => $gameId,
        'room_id' => $roomId,
        'voice_room_id' => $sessionRoomId,
        'round_id' => $roundId,
        'diff_msg' => $diffMsg,
        'payload' => $payload,
        'defer_side_effects' => $currencyDiff > 0,
        'defer_ledger' => true,
        'ledger' => [
            'order_id' => $orderId,
            'user_id' => $userId,
            'game_id' => $gameId,
            'room_id' => $roomId,
            'round_id' => $roundId,
            'diff_msg' => $diffMsg,
            'currency_diff' => $currencyDiff,
            'balance_after' => $newInt,
            'client_balance' => $clientBal,
        ],
    ];
}

/**
 * Best-effort side effects AFTER change_balance JSON is flushed.
 * Never run heavy work on bet (currency_diff < 0) — that made clicks feel laggy
 * and produced client Exception 600 (callback timeout) under load.
 */
function hiveplay_run_balance_side_effects(mysqli $conn, array $result): void
{
    if (empty($result['ok']) || !empty($result['idempotent'])) {
        return;
    }
    $userId = (int) ($result['user_id'] ?? 0);
    $currencyDiff = (int) ($result['currency_diff'] ?? 0);
    $orderId = (string) ($result['order_id'] ?? '');
    $gameId = (string) ($result['game_id'] ?? '');
    $roomId = (string) ($result['room_id'] ?? '');
    $voiceRoomId = trim((string) ($result['voice_room_id'] ?? ''));
    $effectiveRoomId = ($voiceRoomId !== '' && ctype_digit($voiceRoomId) && (int) $voiceRoomId > 0)
        ? $voiceRoomId
        : $roomId;
    $roundId = (string) ($result['round_id'] ?? '');
    $diffMsg = strtolower(trim((string) ($result['diff_msg'] ?? '')));
    $payload = is_array($result['payload'] ?? null) ? $result['payload'] : [];

    if ($currencyDiff <= 0) {
        return;
    }

    if ($userId > 0) {
        try {
            $realBal = (int) ($result['real_currency_balance'] ?? $result['currency_balance'] ?? 0);
            hiveplay_write_users_gold($conn, $userId, number_format($realBal, 2, '.', ''));
        } catch (Throwable $e) {
            // ignore
        }
    }

    // Skip RAG / cache bust here — those held FPM workers and caused bet 499s under load.

    try {
        $isRefundLike = preg_match('/refund|cancel|return|rollback|revert|void/', $diffMsg) === 1;
        if ($currencyDiff > 0 && !$isRefundLike) {
            if ($effectiveRoomId !== '' && ctype_digit($effectiveRoomId) && (int) $effectiveRoomId > 0) {
                try {
                    $rwlHelper = dirname(__DIR__, 2) . '/public/room_weekly_level_helper.php';
                    if (is_readable($rwlHelper)) {
                        require_once $rwlHelper;
                        if (function_exists('rwl_add_game_win')) {
                            rwl_add_game_win($conn, (int) $effectiveRoomId, 1);
                        }
                    }
                } catch (Throwable $rwlErr) {
                    // Never block or log-flood on room weekly level update.
                }
            }

            $helper = dirname(__DIR__, 2) . '/public/game_win_helper.php';
            if (is_readable($helper)) {
                require_once $helper;
            }
            if (function_exists('game_win_announce_gold_win')) {
                $gname = trim((string) hiveplay_pick($payload, ['game_name', 'gameName', 'name'], ''));
                game_win_announce_gold_win(
                    $conn,
                    $userId,
                    $gameId !== '' ? $gameId : 'hiveplay',
                    $currencyDiff,
                    $orderId,
                    $roundId !== '' ? $roundId : null,
                    $gname !== '' ? $gname : null,
                    $effectiveRoomId,
                    null,
                    'hiveplay'
                );
            }
        }
    } catch (Throwable $announceError) {
        hiveplay_log('game_win_announce_skipped', [
            'error' => $announceError->getMessage(),
            'user_id' => $userId,
        ]);
    }
}
