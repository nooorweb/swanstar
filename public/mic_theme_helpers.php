<?php

if (!function_exists('mic_theme_ensure_tables')) {
    function mic_theme_ensure_tables(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $conn->query("
            CREATE TABLE IF NOT EXISTS mic_themes (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                name VARCHAR(120) NOT NULL,
                price_per_day DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                theme_file VARCHAR(500) NOT NULL,
                preview_file VARCHAR(500) DEFAULT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_by_admin INT UNSIGNED DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_mic_themes_active (is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $conn->query("
            CREATE TABLE IF NOT EXISTS mic_theme_purchases (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                theme_id INT UNSIGNED NOT NULL,
                days_purchased INT UNSIGNED NOT NULL DEFAULT 1,
                coins_paid DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                purchased_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                expires_at DATETIME NOT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                PRIMARY KEY (id),
                KEY idx_mic_purchase_user (user_id, is_active, expires_at),
                KEY idx_mic_purchase_theme (theme_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $conn->query("
            CREATE TABLE IF NOT EXISTS mic_theme_user_active (
                user_id INT UNSIGNED NOT NULL PRIMARY KEY,
                purchase_id BIGINT UNSIGNED NOT NULL,
                theme_id INT UNSIGNED NOT NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $conn->query("
            CREATE TABLE IF NOT EXISTS mic_theme_duration_prices (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                theme_id INT UNSIGNED NOT NULL,
                days INT UNSIGNED NOT NULL COMMENT '1=1 day access, 2=2 days, etc.',
                price_coins DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uniq_theme_days (theme_id, days),
                KEY idx_duration_theme (theme_id, is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $done = true;
    }
}

if (!function_exists('mic_theme_json')) {
    function mic_theme_json(int $code, array $payload): void
    {
        http_response_code($code);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('mic_theme_request_data')) {
    function mic_theme_request_data(): array
    {
        $raw = file_get_contents('php://input');
        $json = [];
        if ($raw !== false && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $json = $decoded;
            }
        }
        return array_merge($_GET, $_POST, $json);
    }
}

if (!function_exists('mic_theme_public_url')) {
    function mic_theme_public_url(?string $path): ?string
    {
        if ($path === null || trim($path) === '') {
            return null;
        }
        if (is_file(__DIR__ . '/shaheen_public_url.php')) {
            require_once __DIR__ . '/shaheen_public_url.php';
            if (function_exists('shaheen_public_url')) {
                return shaheen_public_url($path);
            }
        }
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? '';
        return ($host !== '') ? ($scheme . '://' . $host . '/' . ltrim($path, '/')) : $path;
    }
}

if (!function_exists('mic_theme_resolve_user_id')) {
    function mic_theme_resolve_user_id(mysqli $conn, int $userRef): int
    {
        if ($userRef <= 0) {
            return 0;
        }
        if (is_file(__DIR__ . '/diamond_return_helper.php')) {
            require_once __DIR__ . '/diamond_return_helper.php';
            if (function_exists('gift_resolve_user_id')) {
                $resolved = gift_resolve_user_id($conn, $userRef);
                if ($resolved > 0) {
                    return $resolved;
                }
            }
        }
        return $userRef;
    }
}

if (!function_exists('mic_theme_calc_expiry')) {
    /** New purchase: 1 day = until end of today; N days stack on calendar days. */
    function mic_theme_calc_expiry(?string $currentExpiresAt, int $days): string
    {
        $days = max(1, min(365, $days));
        $now = time();
        if ($currentExpiresAt && strtotime($currentExpiresAt) > $now) {
            $baseDate = date('Y-m-d', strtotime($currentExpiresAt));
            $endDate = date('Y-m-d', strtotime($baseDate . ' +' . $days . ' days'));
        } else {
            $endDate = date('Y-m-d', strtotime('+' . ($days - 1) . ' days', $now));
        }
        return $endDate . ' 23:59:59';
    }
}

if (!function_exists('mic_theme_key_from_row')) {
    function mic_theme_key_from_row(array $row): string
    {
        $file = trim((string) ($row['theme_file'] ?? ''));
        if ($file !== '' && !preg_match('#^uploads/#i', $file)) {
            return $file;
        }
        $name = strtolower(trim((string) ($row['name'] ?? 'mic_theme')));
        $key = preg_replace('/[^a-z0-9]+/', '_', $name);
        return trim($key, '_') ?: 'mic_theme';
    }
}

if (!function_exists('mic_theme_format_row')) {
    function mic_theme_format_row(array $row, array $durationPrices = []): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'theme_key' => mic_theme_key_from_row($row),
            'price_per_day' => (float) $row['price_per_day'],
            'theme_file' => $row['theme_file'],
            'theme_url' => mic_theme_public_url($row['theme_file']),
            'preview_file' => $row['preview_file'] ?? null,
            'preview_url' => mic_theme_public_url($row['preview_file'] ?? null),
            'is_active' => (int) ($row['is_active'] ?? 1),
            'created_at' => $row['created_at'] ?? null,
            'duration_prices' => $durationPrices,
        ];
    }
}

if (!function_exists('mic_theme_get_duration_prices')) {
    function mic_theme_get_duration_prices(mysqli $conn, int $themeId, bool $activeOnly = true): array
    {
        if ($themeId <= 0) {
            return [];
        }
        $sql = 'SELECT id, theme_id, days, price_coins, is_active FROM mic_theme_duration_prices WHERE theme_id = ?';
        if ($activeOnly) {
            $sql .= ' AND is_active = 1';
        }
        $sql .= ' ORDER BY days ASC';
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('i', $themeId);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        while ($r = $res->fetch_assoc()) {
            $days = (int) $r['days'];
            $rows[] = [
                'id' => (int) $r['id'],
                'theme_id' => (int) $r['theme_id'],
                'days' => $days,
                'price_coins' => (float) $r['price_coins'],
                'label' => $days === 1 ? '1 Day' : ($days . ' Days'),
                'is_active' => (int) $r['is_active'],
            ];
        }
        $stmt->close();
        return $rows;
    }
}

if (!function_exists('mic_theme_find_duration_price')) {
    function mic_theme_find_duration_price(mysqli $conn, int $themeId, int $days): ?array
    {
        $stmt = $conn->prepare('SELECT id, days, price_coins FROM mic_theme_duration_prices WHERE theme_id = ? AND days = ? AND is_active = 1 LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('ii', $themeId, $days);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('mic_theme_verify_admin')) {
    function mic_theme_verify_admin(mysqli $conn, int $adminId): bool
    {
        if ($adminId <= 0) {
            return false;
        }
        $stmt = $conn->prepare('SELECT id FROM admins WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $adminId);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ok;
    }
}
