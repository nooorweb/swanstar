<?php
/**
 * Shared home-screen banner helpers (mobile slider + admin).
 */
if (!function_exists('home_banner_ensure_schema')) {
    function home_banner_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $conn->query("
            CREATE TABLE IF NOT EXISTS home_banners (
                id INT AUTO_INCREMENT PRIMARY KEY,
                country VARCHAR(100) NULL,
                image_path TEXT NULL,
                redirect_url TEXT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_country (country)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // Ensure redirect_url column exists if table was created previously without it
        $checkCol = $conn->query("SHOW COLUMNS FROM home_banners LIKE 'redirect_url'");
        if ($checkCol && $checkCol->num_rows === 0) {
            @$conn->query("ALTER TABLE home_banners ADD COLUMN redirect_url TEXT NULL AFTER image_path");
        }

        $done = true;
    }
}

if (!function_exists('home_banner_normalize_country_filter')) {
    function home_banner_normalize_country_filter(?string $country): ?string
    {
        $country = trim((string) $country);
        if ($country === '' || strcasecmp($country, 'all') === 0) {
            return null;
        }
        return $country;
    }
}

if (!function_exists('home_banner_fetch_rows')) {
    /**
     * @return array<int, array<string, mixed>>
     */
    function home_banner_fetch_rows(mysqli $conn, ?string $countryFilter = null, $userId = null): array
    {
        home_banner_ensure_schema($conn);
        require_once __DIR__ . '/banner_redirect_helper.php';
        require_once __DIR__ . '/country_visibility_helper.php';

        $base = banner_app_base_url();
        $rows = [];

        if ($countryFilter !== null && $countryFilter !== '') {
            $stmt = $conn->prepare("
                SELECT id, country, image_path, redirect_url, created_at
                FROM home_banners
                WHERE country = ? OR country = 'Global' OR country IS NULL OR country = ''
                ORDER BY id DESC
            ");
            if ($stmt) {
                $stmt->bind_param('s', $countryFilter);
                $stmt->execute();
                $result = $stmt->get_result();
            } else {
                $result = false;
            }
        } else {
            $result = $conn->query("
                SELECT id, country, image_path, redirect_url, created_at
                FROM home_banners
                ORDER BY id DESC
            ");
        }

        if (!$result) {
            return [];
        }

        while ($row = $result->fetch_assoc()) {
            $row = normalize_banner_row($row, $base, $userId);
            $image = trim((string) ($row['image_path'] ?? ''));
            if ($image === '') {
                continue;
            }

            $redirect = trim((string) ($row['redirect_url'] ?? ''));
            $row = country_visibility_attach_location($row, 'country');
            $rows[] = [
                'id' => (int) ($row['id'] ?? 0),
                'country' => (string) ($row['country'] ?? 'Global'),
                'location' => (string) ($row['location'] ?? 'Global'),
                'visibility' => (string) ($row['visibility'] ?? 'global'),
                'image_url' => $image,
                'image_path' => $image,
                'redirect_url' => $redirect,
                'link' => $redirect,
                'created_at' => $row['created_at'] ?? null,
            ];
        }

        if (isset($stmt) && $stmt instanceof mysqli_stmt) {
            $stmt->close();
        }

        // Fallback: use app banners table when home slider table is empty
        if (count($rows) === 0) {
            $rows = home_banner_fetch_from_app_banners($conn, $countryFilter, $userId);
        }

        return $rows;
    }
}

if (!function_exists('home_banner_fetch_from_app_banners')) {
    /**
     * Legacy fallback — read from `banners` when `home_banners` has no rows.
     *
     * @return array<int, array<string, mixed>>
     */
    function home_banner_fetch_from_app_banners(mysqli $conn, ?string $countryFilter = null, $userId = null): array
    {
        require_once __DIR__ . '/banner_redirect_helper.php';
        require_once __DIR__ . '/country_visibility_helper.php';

        $base = banner_app_base_url();
        $rows = [];

        if ($countryFilter !== null && $countryFilter !== '') {
            $stmt = $conn->prepare("
                SELECT id, country, image_path, redirect_url, created_at
                FROM banners
                WHERE country = ? OR country = 'Global' OR country IS NULL OR country = ''
                ORDER BY id DESC
            ");
            if ($stmt) {
                $stmt->bind_param('s', $countryFilter);
                $stmt->execute();
                $result = $stmt->get_result();
            } else {
                $result = false;
            }
        } else {
            $result = $conn->query("
                SELECT id, country, image_path, redirect_url, created_at
                FROM banners
                ORDER BY id DESC
            ");
            $stmt = null;
        }

        if (!$result) {
            return [];
        }

        while ($row = $result->fetch_assoc()) {
            $row = normalize_banner_row($row, $base, $userId);
            $image = trim((string) ($row['image_path'] ?? ''));
            if ($image === '') {
                continue;
            }

            $redirect = trim((string) ($row['redirect_url'] ?? ''));
            $row = country_visibility_attach_location($row, 'country');
            $rows[] = [
                'id' => (int) ($row['id'] ?? 0),
                'country' => (string) ($row['country'] ?? 'Global'),
                'location' => (string) ($row['location'] ?? 'Global'),
                'visibility' => (string) ($row['visibility'] ?? 'global'),
                'image_url' => $image,
                'image_path' => $image,
                'redirect_url' => $redirect,
                'link' => $redirect,
                'created_at' => $row['created_at'] ?? null,
            ];
        }

        if (isset($stmt) && $stmt instanceof mysqli_stmt) {
            $stmt->close();
        }

        return $rows;
    }
}

if (!function_exists('home_banner_build_payload')) {
    function home_banner_build_payload(array $banners, string $message = 'Home banners loaded'): array
    {
        $images = array_values(array_map(static function (array $b): string {
            return (string) ($b['image_url'] ?? '');
        }, $banners));

        return [
            'status' => 'success',
            'message' => $message,
            'total' => count($banners),
            'banners' => $banners,
            'data' => [
                'banners' => $banners,
                'images' => $images,
                'slider' => $images,
            ],
        ];
    }
}

if (!function_exists('home_banner_clear_cache')) {
    function home_banner_clear_cache(): void
    {
        if (function_exists('banner_api_clear_cache')) {
            banner_api_clear_cache();
        }
        if (!function_exists('api_cache_bust_prefix')) {
            require_once __DIR__ . '/api_cache_helper.php';
        }
        if (function_exists('api_cache_bust_prefix')) {
            api_cache_bust_prefix('home_banners:');
        }
    }
}
