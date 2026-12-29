<?php
declare(strict_types=1);

/**
 * Fahswe partner-side game visibility (catalog filter + session block).
 * SUD is intentionally out of scope here.
 */

if (!function_exists('fahswe_visibility_ensure_schema')) {
    function fahswe_visibility_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }

        $conn->query("
            CREATE TABLE IF NOT EXISTS fahswe_settings (
                setting_key VARCHAR(64) NOT NULL PRIMARY KEY,
                setting_value VARCHAR(255) NOT NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS fahswe_game_visibility (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                game_slug VARCHAR(128) NOT NULL,
                game_id VARCHAR(128) DEFAULT NULL,
                game_name VARCHAR(255) DEFAULT NULL,
                is_enabled TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_fahswe_game_slug (game_slug),
                KEY idx_fahswe_game_id (game_id),
                KEY idx_fahswe_game_enabled (is_enabled)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $conn->query("
            INSERT IGNORE INTO fahswe_settings (setting_key, setting_value)
            VALUES ('provider_enabled', '1')
        ");

        $done = true;
    }
}

if (!function_exists('fahswe_get_setting')) {
    function fahswe_get_setting(mysqli $conn, string $key): ?string
    {
        fahswe_visibility_ensure_schema($conn);
        $stmt = $conn->prepare('SELECT setting_value FROM fahswe_settings WHERE setting_key = ? LIMIT 1');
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

if (!function_exists('fahswe_set_setting')) {
    function fahswe_set_setting(mysqli $conn, string $key, string $value): void
    {
        fahswe_visibility_ensure_schema($conn);
        $stmt = $conn->prepare('
            INSERT INTO fahswe_settings (setting_key, setting_value)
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

if (!function_exists('fahswe_provider_enabled')) {
    function fahswe_provider_enabled(?mysqli $conn = null): bool
    {
        $env = getenv('FAHSWE_ENABLED');
        if ($env !== false && trim((string) $env) !== '') {
            return !in_array(strtolower(trim((string) $env)), ['0', 'false', 'no', 'off'], true);
        }

        if ($conn instanceof mysqli) {
            $dbValue = fahswe_get_setting($conn, 'provider_enabled');
            if ($dbValue !== null && $dbValue !== '') {
                return !in_array(strtolower(trim($dbValue)), ['0', 'false', 'no', 'off'], true);
            }
        }

        return (bool) (fahswe_config()['fahswe_enabled'] ?? true);
    }
}

if (!function_exists('fahswe_game_extract_slug')) {
    function fahswe_game_extract_slug(array $game): string
    {
        foreach (['slug', 'gameSlug', 'game_slug', 'id'] as $key) {
            $value = trim((string) ($game[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }
}

if (!function_exists('fahswe_game_extract_id')) {
    function fahswe_game_extract_id(array $game): string
    {
        foreach (['gameId', 'game_id', 'internalId', 'internal_id'] as $key) {
            $value = trim((string) ($game[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }
}

if (!function_exists('fahswe_sync_catalog_games')) {
    function fahswe_sync_catalog_games(mysqli $conn, array $catalog): void
    {
        fahswe_visibility_ensure_schema($conn);
        $games = $catalog['games'] ?? null;
        if (!is_array($games)) {
            return;
        }

        $stmt = $conn->prepare('
            INSERT INTO fahswe_game_visibility (game_slug, game_id, game_name, is_enabled)
            VALUES (?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE
                game_id = VALUES(game_id),
                game_name = COALESCE(VALUES(game_name), game_name),
                updated_at = NOW()
        ');
        if (!$stmt) {
            return;
        }

        foreach ($games as $game) {
            if (!is_array($game)) {
                continue;
            }
            $slug = fahswe_game_extract_slug($game);
            if ($slug === '') {
                continue;
            }
            $gameId = fahswe_game_extract_id($game);
            $name = trim((string) ($game['name'] ?? $game['title'] ?? $slug));
            $stmt->bind_param('sss', $slug, $gameId, $name);
            $stmt->execute();
        }
        $stmt->close();
    }
}

if (!function_exists('fahswe_game_is_enabled')) {
    function fahswe_game_is_enabled(mysqli $conn, string $gameSlug, ?string $gameId = null): bool
    {
        if (!fahswe_provider_enabled($conn)) {
            return false;
        }

        fahswe_visibility_ensure_schema($conn);
        $gameSlug = trim($gameSlug);
        $gameId = trim((string) $gameId);

        if ($gameSlug === '' && $gameId === '') {
            return false;
        }

        if ($gameSlug !== '') {
            $stmt = $conn->prepare('SELECT is_enabled FROM fahswe_game_visibility WHERE game_slug = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('s', $gameSlug);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    return (int) $row['is_enabled'] === 1;
                }
            }
        }

        if ($gameId !== '') {
            $stmt = $conn->prepare('SELECT is_enabled FROM fahswe_game_visibility WHERE game_id = ? LIMIT 1');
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

        return true;
    }
}

if (!function_exists('fahswe_apply_visibility_to_catalog')) {
    function fahswe_apply_visibility_to_catalog(mysqli $conn, array $catalog): array
    {
        fahswe_visibility_ensure_schema($conn);

        if (!fahswe_provider_enabled($conn)) {
            if (isset($catalog['games']) && is_array($catalog['games'])) {
                $catalog['games'] = [];
            }

            return $catalog;
        }

        fahswe_sync_catalog_games($conn, $catalog);

        if (!isset($catalog['games']) || !is_array($catalog['games'])) {
            return $catalog;
        }

        $catalog['games'] = array_values(array_filter($catalog['games'], static function ($game) use ($conn) {
            if (!is_array($game)) {
                return false;
            }

            return fahswe_game_is_enabled(
                $conn,
                fahswe_game_extract_slug($game),
                fahswe_game_extract_id($game)
            );
        }));

        return $catalog;
    }
}

if (!function_exists('fahswe_list_managed_games')) {
    function fahswe_list_managed_games(mysqli $conn): array
    {
        fahswe_visibility_ensure_schema($conn);
        $res = $conn->query('
            SELECT id, game_slug, game_id, game_name, is_enabled, updated_at
            FROM fahswe_game_visibility
            ORDER BY game_name ASC, game_slug ASC
        ');

        return $res ? ($res->fetch_all(MYSQLI_ASSOC) ?: []) : [];
    }
}

if (!function_exists('fahswe_set_game_enabled')) {
    function fahswe_set_game_enabled(mysqli $conn, string $gameSlug, bool $enabled): bool
    {
        fahswe_visibility_ensure_schema($conn);
        $gameSlug = trim($gameSlug);
        if ($gameSlug === '') {
            return false;
        }

        $flag = $enabled ? 1 : 0;
        $stmt = $conn->prepare('UPDATE fahswe_game_visibility SET is_enabled = ?, updated_at = NOW() WHERE game_slug = ?');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('is', $flag, $gameSlug);
        $stmt->execute();
        $ok = $stmt->affected_rows >= 0;
        $stmt->close();

        return $ok;
    }
}
