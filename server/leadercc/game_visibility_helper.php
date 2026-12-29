<?php
declare(strict_types=1);

/**
 * LeaderCC partner-side visibility (global + per-game).
 * Independent of SUD / HivePlay / WaveGames / Fahswe.
 */

if (!function_exists('leadercc_visibility_ensure_schema')) {
    function leadercc_visibility_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }

        $conn->query("
            CREATE TABLE IF NOT EXISTS leadercc_settings (
                setting_key VARCHAR(64) NOT NULL PRIMARY KEY,
                setting_value VARCHAR(255) NOT NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS leadercc_game_visibility (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                game_id VARCHAR(64) NOT NULL,
                game_name VARCHAR(255) DEFAULT NULL,
                game_title VARCHAR(255) DEFAULT NULL,
                half_url VARCHAR(512) DEFAULT NULL,
                hd_url VARCHAR(512) DEFAULT NULL,
                full_url VARCHAR(512) DEFAULT NULL,
                supports_half TINYINT(1) NOT NULL DEFAULT 1,
                is_enabled TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_leadercc_game_id (game_id),
                KEY idx_leadercc_game_enabled (is_enabled)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $defaultEnabled = '0';
        if (function_exists('leadercc_file_config')) {
            $defaultEnabled = !empty(leadercc_file_config()['enabled']) ? '1' : '0';
        }
        $stmt = $conn->prepare("
            INSERT IGNORE INTO leadercc_settings (setting_key, setting_value)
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

if (!function_exists('leadercc_get_setting')) {
    function leadercc_get_setting(mysqli $conn, string $key): ?string
    {
        leadercc_visibility_ensure_schema($conn);
        $stmt = $conn->prepare('SELECT setting_value FROM leadercc_settings WHERE setting_key = ? LIMIT 1');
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

if (!function_exists('leadercc_set_setting')) {
    function leadercc_set_setting(mysqli $conn, string $key, string $value): void
    {
        leadercc_visibility_ensure_schema($conn);
        $stmt = $conn->prepare('
            INSERT INTO leadercc_settings (setting_key, setting_value)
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

if (!function_exists('leadercc_set_provider_enabled')) {
    function leadercc_set_provider_enabled(mysqli $conn, bool $enabled): void
    {
        leadercc_set_setting($conn, 'provider_enabled', $enabled ? '1' : '0');
    }
}

if (!function_exists('leadercc_list_managed_games')) {
    function leadercc_list_managed_games(mysqli $conn): array
    {
        leadercc_visibility_ensure_schema($conn);
        $rows = [];
        $res = $conn->query(
            'SELECT game_id, game_name, game_title, half_url, hd_url, full_url, supports_half, is_enabled, updated_at
             FROM leadercc_game_visibility
             ORDER BY CAST(game_id AS UNSIGNED) ASC, game_id ASC'
        );
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $rows[] = $row;
            }
        }
        return $rows;
    }
}

if (!function_exists('leadercc_set_game_enabled')) {
    function leadercc_set_game_enabled(mysqli $conn, string $gameId, bool $enabled): bool
    {
        leadercc_visibility_ensure_schema($conn);
        $gameId = trim($gameId);
        if ($gameId === '') {
            return false;
        }
        $flag = $enabled ? 1 : 0;
        $stmt = $conn->prepare('UPDATE leadercc_game_visibility SET is_enabled = ?, updated_at = NOW() WHERE game_id = ?');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('is', $flag, $gameId);
        $ok = $stmt->execute();
        $stmt->close();
        return (bool) $ok;
    }
}

if (!function_exists('leadercc_game_is_enabled')) {
    function leadercc_game_is_enabled(mysqli $conn, string $gameId): bool
    {
        if (!leadercc_provider_enabled($conn)) {
            return false;
        }
        leadercc_visibility_ensure_schema($conn);
        $gameId = trim($gameId);
        if ($gameId === '') {
            return false;
        }
        $stmt = $conn->prepare('SELECT is_enabled FROM leadercc_game_visibility WHERE game_id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('s', $gameId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return (int) $row['is_enabled'] === 1;
            }
        }
        // Unknown game with no visibility row: allow (catalog filter handles known rows).
        return true;
    }
}

if (!function_exists('leadercc_sync_catalog_games')) {
    function leadercc_sync_catalog_games(mysqli $conn, array $games): void
    {
        leadercc_visibility_ensure_schema($conn);
        $stmt = $conn->prepare('
            INSERT INTO leadercc_game_visibility
                (game_id, game_name, game_title, half_url, hd_url, full_url, supports_half, is_enabled)
            VALUES (?, ?, ?, ?, ?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE
                game_name = COALESCE(VALUES(game_name), game_name),
                game_title = COALESCE(VALUES(game_title), game_title),
                half_url = COALESCE(VALUES(half_url), half_url),
                hd_url = COALESCE(VALUES(hd_url), hd_url),
                full_url = COALESCE(VALUES(full_url), full_url),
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
            $name = trim((string) ($game['name'] ?? ''));
            $title = trim((string) ($game['title'] ?? $name));
            $half = trim((string) ($game['half_url'] ?? ''));
            $hd = trim((string) ($game['hd_url'] ?? ''));
            $full = trim((string) ($game['full_url'] ?? ''));
            $supportsHalf = !empty($game['supportsHalf']) || $half !== '' || $hd !== '' ? 1 : 0;
            $stmt->bind_param('ssssssi', $gameId, $name, $title, $half, $hd, $full, $supportsHalf);
            $stmt->execute();
        }
        $stmt->close();
    }
}
