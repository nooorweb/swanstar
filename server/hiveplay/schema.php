<?php
declare(strict_types=1);

function hiveplay_ensure_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }

    // Fast path: if schema already exists, return immediately.
    // Avoids DDL metadata locks on every token/session/callback request.
    try {
        $check = @$conn->query('SELECT 1 FROM hiveplay_tokens LIMIT 1');
        if ($check !== false) {
            $check->close();
            $done = true;
            return;
        }
    } catch (Throwable $e) {
        // Table missing, proceed to create
    }

    $conn->query("CREATE TABLE IF NOT EXISTS hiveplay_config (
        id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
        app_id VARCHAR(64) NOT NULL DEFAULT '',
        app_key VARCHAR(128) NOT NULL DEFAULT '',
        env VARCHAR(16) NOT NULL DEFAULT 'prod',
        api_base_url VARCHAR(255) NOT NULL DEFAULT 'https://api2023.duolepoker.com',
        enabled TINYINT(1) NOT NULL DEFAULT 1,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS hiveplay_games (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        engame_id VARCHAR(64) NOT NULL,
        third_party_id VARCHAR(64) DEFAULT NULL,
        name VARCHAR(255) DEFAULT NULL,
        icon VARCHAR(512) DEFAULT NULL,
        start_url VARCHAR(512) DEFAULT NULL,
        vertical_game_url VARCHAR(512) DEFAULT NULL,
        screen_width VARCHAR(32) DEFAULT NULL,
        screen_height VARCHAR(32) DEFAULT NULL,
        safe_height VARCHAR(32) DEFAULT NULL,
        screen VARCHAR(32) DEFAULT NULL,
        version VARCHAR(32) DEFAULT NULL,
        enabled TINYINT(1) NOT NULL DEFAULT 1,
        sort_order INT NOT NULL DEFAULT 0,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_hiveplay_engame_id (engame_id),
        KEY idx_hiveplay_third_party_id (third_party_id),
        KEY idx_hiveplay_game_enabled (enabled)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS hiveplay_tokens (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        code VARCHAR(128) NOT NULL,
        ss_token VARCHAR(128) DEFAULT NULL,
        game_id VARCHAR(64) DEFAULT NULL,
        room_id VARCHAR(128) DEFAULT NULL,
        expire_date BIGINT NOT NULL DEFAULT 0,
        code_expire_date BIGINT NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_hiveplay_code (code),
        KEY idx_hiveplay_ss_token (ss_token),
        KEY idx_hiveplay_token_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS hiveplay_transactions (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        order_id VARCHAR(191) NOT NULL,
        user_id INT NOT NULL,
        game_id VARCHAR(64) DEFAULT NULL,
        currency_diff BIGINT NOT NULL DEFAULT 0,
        diff_msg VARCHAR(64) DEFAULT NULL,
        room_id VARCHAR(128) DEFAULT NULL,
        game_round_id VARCHAR(128) DEFAULT NULL,
        balance_after BIGINT NOT NULL DEFAULT 0,
        payload JSON NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_hiveplay_order_id (order_id),
        KEY idx_hiveplay_tx_user (user_id),
        KEY idx_hiveplay_tx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS hiveplay_order_claims (
        order_id VARCHAR(191) NOT NULL,
        user_id INT NOT NULL,
        currency_diff BIGINT NOT NULL DEFAULT 0,
        balance_after BIGINT NOT NULL,
        client_balance INT NOT NULL,
        game_id VARCHAR(64) DEFAULT NULL,
        room_id VARCHAR(128) DEFAULT NULL,
        game_round_id VARCHAR(128) DEFAULT NULL,
        diff_msg VARCHAR(64) DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (order_id),
        KEY idx_hp_claims_user (user_id),
        KEY idx_hp_claims_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS hiveplay_transactions_archive LIKE hiveplay_transactions");

    $file = hiveplay_file_config();
    $appId = (string) ($file['app_id'] ?? '100210');
    $appKey = (string) ($file['app_key'] ?? '');
    $env = hiveplay_normalize_env((string) ($file['env'] ?? 'prod'));
    $apiBase = rtrim((string) ($file['api_base'] ?? 'https://api2023.duolepoker.com'), '/');
    $enabled = !empty($file['enabled']) ? 1 : 0;

    $stmt = $conn->prepare('INSERT IGNORE INTO hiveplay_config
        (id, app_id, app_key, env, api_base_url, enabled)
        VALUES (1, ?, ?, ?, ?, ?)');
    if ($stmt) {
        $stmt->bind_param('ssssi', $appId, $appKey, $env, $apiBase, $enabled);
        $stmt->execute();
        $stmt->close();
    }

    $col = $conn->query("SHOW COLUMNS FROM hiveplay_games LIKE 'vertical_game_url'");
    if ($col && $col->num_rows === 0) {
        $conn->query("ALTER TABLE hiveplay_games ADD COLUMN vertical_game_url VARCHAR(512) DEFAULT NULL AFTER start_url");
    }

    // Whale balances (> int32) need a session-scoped client balance for H5 games.
    $col = $conn->query("SHOW COLUMNS FROM hiveplay_tokens LIKE 'client_balance'");
    if ($col && $col->num_rows === 0) {
        try {
            $conn->query('ALTER TABLE hiveplay_tokens ADD COLUMN client_balance BIGINT NULL DEFAULT NULL');
        } catch (Throwable $e) {
            hiveplay_log('schema_alter_client_balance', ['error' => $e->getMessage()]);
        }
    }
    $col = $conn->query("SHOW COLUMNS FROM hiveplay_tokens LIKE 'wallet_base'");
    if ($col && $col->num_rows === 0) {
        try {
            $conn->query('ALTER TABLE hiveplay_tokens ADD COLUMN wallet_base BIGINT NULL DEFAULT NULL');
        } catch (Throwable $e) {
            hiveplay_log('schema_alter_wallet_base', ['error' => $e->getMessage()]);
        }
    }
    $col = $conn->query("SHOW COLUMNS FROM hiveplay_transactions LIKE 'client_balance_after'");
    if ($col && $col->num_rows === 0) {
        try {
            $conn->query('ALTER TABLE hiveplay_transactions ADD COLUMN client_balance_after BIGINT NULL DEFAULT NULL');
        } catch (Throwable $e) {
            hiveplay_log('schema_alter_client_balance_after', ['error' => $e->getMessage()]);
        }
    }

    // Oniza DB only: replace leftover Sukoon/default merchant row. Sukoon path skips this.
    if (function_exists('hiveplay_is_oniza') && hiveplay_is_oniza() && $appId !== '' && $appKey !== '') {
        $upd = $conn->prepare(
            'UPDATE hiveplay_config
             SET app_id = ?, app_key = ?, env = ?, api_base_url = ?, enabled = 1, updated_at = NOW()
             WHERE id = 1 AND (app_id <> ? OR app_key <> ?)'
        );
        if ($upd) {
            $upd->bind_param('ssssss', $appId, $appKey, $env, $apiBase, $appId, $appKey);
            $upd->execute();
            $upd->close();
        }
    }

    $done = true;
}

function hiveplay_load_config_row(mysqli $conn): ?array
{
    $res = $conn->query('SELECT app_id, app_key, env, api_base_url, enabled, updated_at FROM hiveplay_config WHERE id = 1 LIMIT 1');
    if (!$res) {
        return null;
    }
    $row = $res->fetch_assoc();
    return is_array($row) ? $row : null;
}

function hiveplay_save_config(mysqli $conn, array $fields): void
{
    hiveplay_ensure_schema($conn);
    $current = hiveplay_load_config_row($conn) ?: [];
    $appId = trim((string) ($fields['app_id'] ?? $current['app_id'] ?? ''));
    $appKey = trim((string) ($fields['app_key'] ?? ''));
    if ($appKey === '') {
        $appKey = (string) ($current['app_key'] ?? '');
    }
    $env = hiveplay_normalize_env((string) ($fields['env'] ?? $current['env'] ?? 'prod'));
    $apiBase = rtrim(trim((string) ($fields['api_base'] ?? $current['api_base_url'] ?? 'https://api2023.duolepoker.com')), '/');
    $enabled = array_key_exists('enabled', $fields)
        ? ((int) $fields['enabled'] === 1 ? 1 : 0)
        : (int) ($current['enabled'] ?? 1);

    $stmt = $conn->prepare('INSERT INTO hiveplay_config (id, app_id, app_key, env, api_base_url, enabled)
        VALUES (1, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            app_id = VALUES(app_id),
            app_key = VALUES(app_key),
            env = VALUES(env),
            api_base_url = VALUES(api_base_url),
            enabled = VALUES(enabled),
            updated_at = NOW()');
    if (!$stmt) {
        throw new RuntimeException('Failed to save HivePlay config');
    }
    $stmt->bind_param('ssssi', $appId, $appKey, $env, $apiBase, $enabled);
    if (!$stmt->execute()) {
        $stmt->close();
        throw new RuntimeException('Failed to save HivePlay config');
    }
    $stmt->close();
}

function hiveplay_provider_enabled(?mysqli $conn = null): bool
{
    $env = getenv('HIVEPLAY_ENABLED');
    if ($env !== false && trim((string) $env) !== '') {
        return !in_array(strtolower(trim((string) $env)), ['0', 'false', 'no', 'off'], true);
    }

    if ($conn instanceof mysqli) {
        hiveplay_ensure_schema($conn);
        $row = hiveplay_load_config_row($conn);
        if (is_array($row) && array_key_exists('enabled', $row)) {
            return (int) $row['enabled'] === 1;
        }
    }

    return (bool) (hiveplay_file_config()['enabled'] ?? true);
}

function hiveplay_game_is_enabled(mysqli $conn, string $engameId, ?string $thirdPartyId = null): bool
{
    if (!hiveplay_provider_enabled($conn)) {
        return false;
    }

    hiveplay_ensure_schema($conn);
    $engameId = trim($engameId);
    $thirdPartyId = trim((string) $thirdPartyId);

    if ($engameId !== '') {
        $stmt = $conn->prepare('SELECT enabled FROM hiveplay_games WHERE engame_id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('s', $engameId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return (int) $row['enabled'] === 1;
            }
        }
    }

    if ($thirdPartyId !== '') {
        $stmt = $conn->prepare('SELECT enabled FROM hiveplay_games WHERE third_party_id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('s', $thirdPartyId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return (int) $row['enabled'] === 1;
            }
        }
    }

    return true;
}

function hiveplay_set_game_enabled(mysqli $conn, string $engameId, bool $enabled): bool
{
    hiveplay_ensure_schema($conn);
    $engameId = trim($engameId);
    if ($engameId === '') {
        return false;
    }
    $flag = $enabled ? 1 : 0;
    $stmt = $conn->prepare('UPDATE hiveplay_games SET enabled = ?, updated_at = NOW() WHERE engame_id = ?');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('is', $flag, $engameId);
    $stmt->execute();
    $ok = $stmt->affected_rows >= 0;
    $stmt->close();
    return $ok;
}

function hiveplay_list_managed_games(mysqli $conn): array
{
    hiveplay_ensure_schema($conn);
    $res = $conn->query('
        SELECT id, engame_id, third_party_id, name, icon, start_url, vertical_game_url,
               screen_width, screen_height, safe_height, screen, version, enabled, sort_order, updated_at
        FROM hiveplay_games
        ORDER BY sort_order ASC, name ASC, engame_id ASC
    ');
    return $res ? ($res->fetch_all(MYSQLI_ASSOC) ?: []) : [];
}

function hiveplay_find_game(mysqli $conn, string $engameId, string $thirdPartyId = ''): ?array
{
    hiveplay_ensure_schema($conn);
    $engameId = trim($engameId);
    $thirdPartyId = trim($thirdPartyId);

    if ($engameId !== '') {
        $stmt = $conn->prepare('SELECT * FROM hiveplay_games WHERE engame_id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('s', $engameId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return $row;
            }
        }
    }

    if ($thirdPartyId !== '') {
        $stmt = $conn->prepare('SELECT * FROM hiveplay_games WHERE third_party_id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('s', $thirdPartyId);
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

function hiveplay_upsert_games(mysqli $conn, array $games): void
{
    hiveplay_ensure_schema($conn);
    $stmt = $conn->prepare('
        INSERT INTO hiveplay_games
            (engame_id, third_party_id, name, icon, start_url, vertical_game_url, screen_width, screen_height, safe_height, screen, version, enabled, sort_order)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)
        ON DUPLICATE KEY UPDATE
            third_party_id = VALUES(third_party_id),
            name = VALUES(name),
            icon = VALUES(icon),
            start_url = VALUES(start_url),
            vertical_game_url = VALUES(vertical_game_url),
            screen_width = VALUES(screen_width),
            screen_height = VALUES(screen_height),
            safe_height = VALUES(safe_height),
            screen = VALUES(screen),
            version = VALUES(version),
            sort_order = VALUES(sort_order),
            updated_at = NOW()
    ');
    if (!$stmt) {
        return;
    }

    foreach ($games as $index => $game) {
        if (!is_array($game)) {
            continue;
        }
        $engameId = trim((string) ($game['engameId'] ?? $game['gameId'] ?? ''));
        if ($engameId === '') {
            continue;
        }
        $thirdPartyId = trim((string) ($game['thirdPartyId'] ?? ''));
        $name = trim((string) ($game['name'] ?? $game['gameName'] ?? $engameId));
        $icon = trim((string) ($game['iconUrl'] ?? $game['gameIcon'] ?? ''));
        $startUrl = trim((string) ($game['startUrl'] ?? ''));
        $vertUrl = trim((string) ($game['verticalGameUrl'] ?? $game['vertical_game_url'] ?? ''));
        $sw = trim((string) ($game['screenWidth'] ?? ''));
        $sh = trim((string) ($game['screenHeight'] ?? ''));
        $safe = trim((string) ($game['safeHeight'] ?? ''));
        $screen = trim((string) ($game['screen'] ?? ''));
        $version = trim((string) ($game['version'] ?? ''));
        $sort = (int) $index;
        $stmt->bind_param(
            'sssssssssssi',
            $engameId,
            $thirdPartyId,
            $name,
            $icon,
            $startUrl,
            $vertUrl,
            $sw,
            $sh,
            $safe,
            $screen,
            $version,
            $sort
        );
        $stmt->execute();
    }
    $stmt->close();
}

function hiveplay_list_transactions(mysqli $conn, int $limit = 100): array
{
    hiveplay_ensure_schema($conn);
    $limit = max(1, min(500, $limit));
    $res = $conn->query('
        SELECT order_id, user_id, game_id, currency_diff, diff_msg, room_id, game_round_id, balance_after, created_at
        FROM hiveplay_transactions
        ORDER BY id DESC
        LIMIT ' . $limit
    );
    return $res ? ($res->fetch_all(MYSQLI_ASSOC) ?: []) : [];
}
