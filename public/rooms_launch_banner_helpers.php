<?php
/**
 * Rooms-tab launch popup banner helpers.
 *
 * Table: rooms_launch_banners
 * Fields: id, title, image_path, redirect_url, country, sort_order, is_active, created_at
 *
 * This is separate from:
 *   - get_user_banners.php  (small Home carousel → banners table)
 *   - get_home_banners.php  (splash slider → home_banners table)
 *
 * Cache namespace: rooms_launch_banners
 */

if (!function_exists('rooms_launch_banner_ensure_schema')) {
    function rooms_launch_banner_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        $conn->query("
            CREATE TABLE IF NOT EXISTS rooms_launch_banners (
                id           INT AUTO_INCREMENT PRIMARY KEY,
                title        VARCHAR(255)  NULL,
                image_path   TEXT          NOT NULL,
                redirect_url TEXT          NULL,
                country      VARCHAR(100)  NULL DEFAULT 'Global',
                sort_order   INT           NOT NULL DEFAULT 0,
                is_active    TINYINT(1)    NOT NULL DEFAULT 1,
                created_at   DATETIME      DEFAULT CURRENT_TIMESTAMP,
                updated_at   DATETIME      DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_active_sort (is_active, sort_order),
                INDEX idx_country     (country)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }
}

if (!function_exists('rooms_launch_banner_normalize_row')) {
    /**
     * Normalize a raw DB row into the canonical API shape.
     * Handles field aliases and resolves image / redirect URLs.
     *
     * @param  array<string,mixed> $row
     * @param  string              $base  Absolute base URL of the current app
     * @return array<string,mixed>
     */
    function rooms_launch_banner_normalize_row(array $row, string $base, $userId = null): array
    {
        require_once __DIR__ . '/banner_redirect_helper.php';
        require_once __DIR__ . '/country_visibility_helper.php';

        // --- image_url / image_path / image aliases ---
        $rawImage = trim((string) (
            $row['image_path'] ?? $row['image_url'] ?? $row['image'] ?? ''
        ));

        // If it's already an absolute URL keep it; otherwise normalise via existing helper.
        if ($rawImage !== '' && !preg_match('~^https?://~i', $rawImage)) {
            // Try relative path → absolute using base
            if (str_starts_with($rawImage, '/')) {
                $rawImage = rtrim($base, '/') . $rawImage;
            } else {
                // e.g. "uploads/banners/foo.webp" → absolute
                $rawImage = rtrim($base, '/') . '/' . ltrim($rawImage, '/');
            }
        }

        // --- redirect_url / link / web_url / h5_url aliases ---
        $rawRedirect = trim((string) (
            $row['redirect_url'] ?? $row['link'] ?? $row['web_url'] ?? $row['h5_url'] ?? ''
        ));
        $redirectUrl = '';
        if ($rawRedirect !== '' && $rawRedirect !== '#') {
            $redirectUrl = normalize_banner_redirect_url($rawRedirect, $base, 0, $userId);
        }

        // --- country / visibility ---
        $country = trim((string) ($row['country'] ?? ''));
        if ($country === '' || strcasecmp($country, 'all') === 0) {
            $country = 'Global';
        }
        $row['country'] = $country;
        $row = country_visibility_attach_location($row, 'country');

        // --- is_active default: visible when omitted ---
        $isActive = isset($row['is_active']) ? (int) $row['is_active'] : 1;

        return [
            'id'           => (string) ($row['id'] ?? 0),
            'title'        => (string) ($row['title'] ?? ''),
            'image_url'    => $rawImage,
            'image_path'   => $rawImage,          // alias
            'image'        => $rawImage,          // alias
            'redirect_url' => $redirectUrl,
            'link'         => $redirectUrl,        // alias
            'web_url'      => $redirectUrl,        // alias
            'h5_url'       => $redirectUrl,        // alias
            'country'      => $country,
            'sort_order'   => (int) ($row['sort_order'] ?? 0),
            'is_active'    => $isActive,
            'created_at'   => $row['created_at'] ?? null,
        ];
    }
}

if (!function_exists('rooms_launch_banner_fetch_rows')) {
    /**
     * Fetch rooms-tab launch banners, filtered by viewer country.
     *
     * @param  mysqli      $conn
     * @param  string|null $countryFilter     Viewer country (null = Global/unspecified)
     * @param  bool        $includeInactive   Include is_active = 0 rows (for admin view)
     * @param  bool        $showAllCountries  Return all rows regardless of country
     * @return array<int, array<string,mixed>>
     */
    function rooms_launch_banner_fetch_rows(
        mysqli $conn,
        ?string $countryFilter = null,
        bool $includeInactive = false,
        bool $showAllCountries = false,
        $userId = null
    ): array {
        rooms_launch_banner_ensure_schema($conn);

        $base = banner_app_base_url();

        $activeClause = $includeInactive ? '1=1' : 'is_active = 1';

        if ($showAllCountries) {
            $sql = "
                SELECT id, title, image_path, redirect_url, country, sort_order, is_active, created_at
                FROM rooms_launch_banners
                WHERE {$activeClause}
                ORDER BY sort_order ASC, id ASC
            ";
            $result = $conn->query($sql);
            $stmt = null;
        } elseif ($countryFilter !== null && $countryFilter !== '') {
            $sql = "
                SELECT id, title, image_path, redirect_url, country, sort_order, is_active, created_at
                FROM rooms_launch_banners
                WHERE {$activeClause}
                  AND (LOWER(country) = LOWER(?) OR LOWER(country) = 'global' OR LOWER(country) = 'all' OR country IS NULL OR country = '')
                ORDER BY sort_order ASC, id ASC
            ";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                return [];
            }
            $stmt->bind_param('s', $countryFilter);
            $stmt->execute();
            $result = $stmt->get_result();
        } else {
            // No country specified: only show banners intended for all users (Global, all, or empty)
            $sql = "
                SELECT id, title, image_path, redirect_url, country, sort_order, is_active, created_at
                FROM rooms_launch_banners
                WHERE {$activeClause}
                  AND (LOWER(country) = 'global' OR LOWER(country) = 'all' OR country IS NULL OR country = '')
                ORDER BY sort_order ASC, id ASC
            ";
            $result = $conn->query($sql);
            $stmt = null;
        }

        $rows = [];
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $normalized = rooms_launch_banner_normalize_row($row, $base, $userId);
                // Skip rows with no image — the app cannot render them
                if ($normalized['image_url'] === '') {
                    continue;
                }
                $rows[] = $normalized;
            }
        }

        if (isset($stmt) && $stmt instanceof mysqli_stmt) {
            $stmt->close();
        }

        return $rows;
    }
}

if (!function_exists('rooms_launch_banner_clear_cache')) {
    /**
     * Bust all cached rooms-launch-banner responses across all country variants.
     */
    function rooms_launch_banner_clear_cache(): void
    {
        if (!function_exists('api_cache_bust_prefix')) {
            require_once __DIR__ . '/api_cache_helper.php';
        }
        if (function_exists('api_cache_bust_prefix')) {
            api_cache_bust_prefix('rooms_launch_banners:');
        }
    }
}
