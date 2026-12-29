<?php
declare(strict_types=1);

/**
 * WaveGames partner-side visibility (global + per-game).
 * HivePlay / SUD / Fahswe are intentionally out of scope here.
 */

if (!function_exists('wavegames_visibility_ensure_schema')) {
    function wavegames_visibility_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }

        $conn->query("
            CREATE TABLE IF NOT EXISTS wavegames_settings (
                setting_key VARCHAR(64) NOT NULL PRIMARY KEY,
                setting_value VARCHAR(255) NOT NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS wavegames_game_visibility (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                game_id VARCHAR(64) NOT NULL,
                game_slug VARCHAR(128) DEFAULT NULL,
                game_name VARCHAR(255) DEFAULT NULL,
                icon_url VARCHAR(512) DEFAULT NULL,
                supports_half TINYINT(1) NOT NULL DEFAULT 1,
                is_enabled TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_wavegames_game_id (game_id),
                KEY idx_wavegames_game_slug (game_slug),
                KEY idx_wavegames_game_enabled (is_enabled)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // Idempotent bet/win ledger (WaveGames unique transactionId).
        $conn->query("
            CREATE TABLE IF NOT EXISTS wavegames_transactions (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                transaction_id VARCHAR(191) NOT NULL,
                user_id INT UNSIGNED NOT NULL,
                type TINYINT NOT NULL,
                amount DECIMAL(18,2) NOT NULL,
                balance_after INT NOT NULL,
                game_name VARCHAR(255) DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_wavegames_transaction_id (transaction_id),
                KEY idx_wavegames_tx_user (user_id),
                KEY idx_wavegames_tx_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // Seed from file config once (default OFF until admin turns ON).
        $defaultEnabled = '0';
        if (function_exists('wavegames_file_config')) {
            $defaultEnabled = !empty(wavegames_file_config()['enabled']) ? '1' : '0';
        }
        $stmt = $conn->prepare("
            INSERT IGNORE INTO wavegames_settings (setting_key, setting_value)
            VALUES ('provider_enabled', ?)
        ");
        if ($stmt) {
            $stmt->bind_param('s', $defaultEnabled);
            $stmt->execute();
            $stmt->close();
        }

        $done = true;
    }
}

if (!function_exists('wavegames_get_setting')) {
    function wavegames_get_setting(mysqli $conn, string $key): ?string
    {
        wavegames_visibility_ensure_schema($conn);
        $stmt = $conn->prepare('SELECT setting_value FROM wavegames_settings WHERE setting_key = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('s', $key);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? (string) $row['setting_value'] : null;
    }
}

if (!function_exists('wavegames_set_setting')) {
    function wavegames_set_setting(mysqli $conn, string $key, string $value): void
    {
        wavegames_visibility_ensure_schema($conn);
        $stmt = $conn->prepare('
            INSERT INTO wavegames_settings (setting_key, setting_value)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()
        ');
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('ss', $key, $value);
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('wavegames_set_provider_enabled')) {
    function wavegames_set_provider_enabled(mysqli $conn, bool $enabled): void
    {
        wavegames_set_setting($conn, 'provider_enabled', $enabled ? '1' : '0');
    }
}

if (!function_exists('wavegames_list_managed_games')) {
    function wavegames_list_managed_games(mysqli $conn): array
    {
        wavegames_visibility_ensure_schema($conn);
        $rows = [];
        $res = $conn->query('SELECT game_id, game_slug, game_name, icon_url, supports_half, is_enabled, updated_at
            FROM wavegames_game_visibility
            ORDER BY CAST(game_id AS UNSIGNED) ASC, game_id ASC');
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $rows[] = $row;
            }
        }
        return $rows;
    }
}

if (!function_exists('wavegames_set_game_enabled')) {
    function wavegames_set_game_enabled(mysqli $conn, string $gameId, bool $enabled): bool
    {
        wavegames_visibility_ensure_schema($conn);
        $gameId = trim($gameId);
        if ($gameId === '') {
            return false;
        }
        $flag = $enabled ? 1 : 0;
        $stmt = $conn->prepare('UPDATE wavegames_game_visibility SET is_enabled = ?, updated_at = NOW() WHERE game_id = ?');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('is', $flag, $gameId);
        $ok = $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();
        return $ok && $affected >= 0;
    }
}

if (!function_exists('wavegames_game_is_enabled')) {
    function wavegames_game_is_enabled(mysqli $conn, string $gameId, string $slug = ''): bool
    {
        if (!wavegames_provider_enabled($conn)) {
            return false;
        }
        wavegames_visibility_ensure_schema($conn);
        $gameId = trim($gameId);
        $slug = trim($slug);

        if ($gameId !== '') {
            $stmt = $conn->prepare('SELECT is_enabled FROM wavegames_game_visibility WHERE game_id = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('s', $gameId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    return (int) $row['is_enabled'] === 1;
                }
            }
        }

        if ($slug !== '') {
            $stmt = $conn->prepare('SELECT is_enabled FROM wavegames_game_visibility WHERE game_slug = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('s', $slug);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    return (int) $row['is_enabled'] === 1;
                }
            }
        }

        // Unknown game with no visibility row: allow only if still in allowlist catalog path.
        return true;
    }
}

if (!function_exists('wavegames_sync_catalog_games')) {
    function wavegames_sync_catalog_games(mysqli $conn, array $games): void
    {
        wavegames_visibility_ensure_schema($conn);
        $stmt = $conn->prepare('
            INSERT INTO wavegames_game_visibility
                (game_id, game_slug, game_name, icon_url, supports_half, is_enabled)
            VALUES (?, ?, ?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE
                game_slug = VALUES(game_slug),
                game_name = COALESCE(VALUES(game_name), game_name),
                icon_url = COALESCE(VALUES(icon_url), icon_url),
                supports_half = VALUES(supports_half),
                updated_at = NOW()
        ');
        if (!$stmt) {
            return;
        }

        foreach ($games as $game) {
            if (!is_array($game)) {
                continue;
            }
            $gameId = trim((string) ($game['gameId'] ?? $game['game_id'] ?? ''));
            if ($gameId === '') {
                continue;
            }
            $slug = trim((string) ($game['slug'] ?? $game['game_slug'] ?? ''));
            $name = trim((string) ($game['name'] ?? $game['game_name'] ?? ''));
            $icon = trim((string) ($game['iconUrl'] ?? $game['icon_url'] ?? ''));
            $half = !empty($game['supportsHalf']) || !empty($game['supports_half']) ? 1 : 0;
            $stmt->bind_param('ssssi', $gameId, $slug, $name, $icon, $half);
            $stmt->execute();
        }
        $stmt->close();
    }
}

if (!function_exists('wavegames_apply_db_visibility')) {
    /**
     * Filter/annotate catalog games using DB flags. Catalog/admin callers sync
     * rows; latency-sensitive session callers can request read-only filtering.
     */
    function wavegames_apply_db_visibility(
        mysqli $conn,
        array $games,
        bool $includeDisabled = false,
        bool $syncCatalog = true
    ): array
    {
        // Catalog endpoints keep the admin table current. Session launches
        // only need to read visibility flags and must not rewrite every game.
        if ($syncCatalog) {
            wavegames_sync_catalog_games($conn, $games);
        }

        if (!wavegames_provider_enabled($conn)) {
            if (!$includeDisabled) {
                return [];
            }
            $out = [];
            foreach ($games as $game) {
                if (!is_array($game)) {
                    continue;
                }
                $game['enabled'] = false;
                $out[] = $game;
            }
            return $out;
        }

        $flags = [];
        foreach (wavegames_list_managed_games($conn) as $row) {
            $flags[(string) $row['game_id']] = ((int) $row['is_enabled'] === 1);
            $slug = trim((string) ($row['game_slug'] ?? ''));
            if ($slug !== '') {
                $flags['slug:' . $slug] = ((int) $row['is_enabled'] === 1);
            }
        }

        $out = [];
        foreach ($games as $game) {
            if (!is_array($game)) {
                continue;
            }
            $gameId = (string) ($game['gameId'] ?? '');
            $slug = (string) ($game['slug'] ?? '');
            $enabled = true;
            if ($gameId !== '' && array_key_exists($gameId, $flags)) {
                $enabled = $flags[$gameId];
            } elseif ($slug !== '' && array_key_exists('slug:' . $slug, $flags)) {
                $enabled = $flags['slug:' . $slug];
            }
            $game['enabled'] = $enabled;
            if ($includeDisabled || $enabled) {
                $out[] = $game;
            }
        }
        return $out;
    }
}
