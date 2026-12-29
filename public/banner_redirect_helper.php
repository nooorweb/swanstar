<?php
/**
 * Normalize banner redirect URLs to working mobile WebView targets.
 */
if (!function_exists('banner_upload_filesystem_dir')) {
    function banner_upload_filesystem_dir(): string
    {
        $dir = rtrim(__DIR__, '/\\') . '/admin/src/assets/banners/';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return $dir;
    }
}

if (!function_exists('banner_api_send_cors_headers')) {
    function banner_api_send_cors_headers(): void
    {
        $origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
        $allowed = [
            'https://swanstarvoice.online',
            'https://www.swanstarvoice.online',
            'https://foorparty.online',
            'https://www.foorparty.online',
            'https://chuchuparty.online',
            'https://www.chuchuparty.online',
            'https://drozlychat.com',
            'https://www.drozlychat.com',
            'https://onizavoice.online',
            'https://www.onizavoice.online',
        ];


        if ($origin !== '' && in_array($origin, $allowed, true)) {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Vary: Origin');
            header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
            header('Access-Control-Allow-Headers: Authorization, Content-Type, X-Requested-With');
            header('Access-Control-Max-Age: 86400');
        }

        if (strcasecmp((string) ($_SERVER['REQUEST_METHOD'] ?? ''), 'OPTIONS') === 0) {
            http_response_code(204);
            exit;
        }
    }
}

if (!function_exists('banner_maybe_load_drozly_helper')) {
    function banner_maybe_load_drozly_helper(): void
    {
        if (!function_exists('drozly_api_base_url') && is_file(__DIR__ . '/drozly_brand_helper.php')) {
            require_once __DIR__ . '/drozly_brand_helper.php';
        }
    }
}

if (!function_exists('banner_app_base_url')) {
    function banner_app_base_url(): string
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if (strpos($host, 'drozlychat') !== false || strpos($host, 'oniza') !== false || strpos($host, 'onizavoice') !== false) {
            banner_maybe_load_drozly_helper();
            if (function_exists('drozly_api_base_url')) {
                return drozly_api_base_url();
            }
        }
        if (strpos($host, 'sukoon') !== false) {
            return 'https://swanstarvoice.online';
        }
        if (strpos($host, 'shaheen') !== false) {
            return 'https://swanstarvoice.online';
        }
        if (strpos($host, 'foorparty') !== false) {
            return 'https://foorparty.online';
        }
        if (strpos(__DIR__, 'foorparty-voice') !== false) {
            return 'https://foorparty.online';
        }
        $app = strtolower((string) (getenv('APP_CODE') ?: ''));
        if ($app === 'oniza') {
            banner_maybe_load_drozly_helper();
            if (function_exists('drozly_api_base_url')) {
                return drozly_api_base_url();
            }
        }
        if (strpos(__DIR__, 'oniza-voice') !== false) {
            banner_maybe_load_drozly_helper();
            if (function_exists('drozly_api_base_url')) {
                return drozly_api_base_url();
            }
        }
        return 'https://swanstarvoice.online';
    }

    function banner_payment_page_url(string $base): string
    {
        return rtrim($base, '/') . '/api-h5/?p=payment-method';
    }

    function banner_recharge_page_url(string $base): string
    {
        return rtrim($base, '/') . '/api-h5/?p=recharge';
    }

    function banner_url_targets_recharge(string $value): bool
    {
        $value = strtolower(trim($value));
        if ($value === '') {
            return false;
        }

        return (bool) preg_match('~(?:^|[?&#/])(?:recharge(?:-benefits)?|recharge_benefits)(?:[/?&#]|$)~', $value);
    }

    function banner_url_targets_payment(string $value): bool
    {
        $value = strtolower(trim($value));
        if ($value === '') {
            return false;
        }

        return (bool) preg_match('~(?:^|[?&#/])(?:payment(?:-method)?|payment_method)(?:[/?&#]|$)~', $value);
    }

    function banner_apply_user_id_placeholder(string $url, $userId = null): string
    {
        $userStr = trim((string) ($userId ?? ''));
        $isValidUser = ($userStr !== '' && !preg_match('~^\{.*\}$~', $userStr) && strcasecmp($userStr, 'null') !== 0 && strcasecmp($userStr, 'undefined') !== 0);
        if ($isValidUser) {
            $patterns = ['{user_id}', '{userid}', '{uid}', '{userId}', '{id}', '{vanity}', '%7Buser_id%7D', '%7Buserid%7D', '%7Buid%7D', '%7BuserId%7D', '%7Bid%7D', '%7Bvanity%7D'];
            return str_ireplace($patterns, rawurlencode($userStr), $url);
        }
        return $url;
    }

    function normalize_banner_redirect_url(?string $url, ?string $base = null, int $depth = 0, $userId = null): string
    {
        if ($depth > 8) {
            return rtrim($base ?? banner_app_base_url(), '/') . '/dashboard/';
        }

        banner_maybe_load_drozly_helper();
        $base = rtrim($base ?? banner_app_base_url(), '/');
        $url = trim((string) $url);

        if (strlen($url) > 4096) {
            return $base . '/dashboard/';
        }

        if ($url === '' || $url === '#') {
            return '';
        }

        // 1. Custom application schemes (whatsapp://, tg://, swanstar://, mailto:, tel:, sms:, intent:, etc.)
        if (preg_match('~^[a-zA-Z][a-zA-Z0-9+.-]*://~', $url) && !preg_match('~^https?://~i', $url)) {
            return banner_apply_user_id_placeholder($url, $userId);
        }
        if (preg_match('~^(mailto|tel|sms|intent):~i', $url)) {
            return banner_apply_user_id_placeholder($url, $userId);
        }

        // 2. Recharge Legend event page (standalone event, keep query parameters)
        if (stripos($url, 'recharge_legend') !== false) {
            $query = '';
            if (preg_match('~\?([^#]*)~', $url, $qm) && $qm[1] !== '') {
                $query = '?' . $qm[1];
            }
            $target = $base . '/recharge_legend.php' . $query;
            return banner_apply_user_id_placeholder($target, $userId);
        }

        // 2b. Cumulative Recharge event page (standalone event, keep query parameters including user_id)
        if (stripos($url, 'cumulative_recharge') !== false) {
            $query = '';
            if (preg_match('~\?([^#]*)~', $url, $qm) && $qm[1] !== '') {
                $query = '?' . $qm[1];
            }
            $fragment = '';
            if (preg_match('~#([^?]*)~', $url, $fm) && $fm[1] !== '') {
                $fragment = '#' . $fm[1];
            }
            $target = $base . '/cumulative_recharge.php' . $query . $fragment;
            return banner_apply_user_id_placeholder($target, $userId);
        }

        // 2c. Game King event page (standalone event, keep query parameters including user_id)
        if (stripos($url, 'game_king') !== false) {
            $query = '';
            if (preg_match('~\?([^#]*)~', $url, $qm) && $qm[1] !== '') {
                $query = '?' . $qm[1];
            }
            $fragment = '';
            if (preg_match('~#([^?]*)~', $url, $fm) && $fm[1] !== '') {
                $fragment = '#' . $fm[1];
            }
            $target = $base . '/game_king.php' . $query . $fragment;
            return banner_apply_user_id_placeholder($target, $userId);
        }

        // 2d. Weekly Stars Reward event page (standalone event, keep query parameters including user_id)
        if (stripos($url, 'weekly_stars_reward') !== false) {
            $query = '';
            if (preg_match('~\?([^#]*)~', $url, $qm) && $qm[1] !== '') {
                $query = '?' . $qm[1];
            }
            $fragment = '';
            if (preg_match('~#([^?]*)~', $url, $fm) && $fm[1] !== '') {
                $fragment = '#' . $fm[1];
            }
            $target = $base . '/weekly_stars_reward.php' . $query . $fragment;
            return banner_apply_user_id_placeholder($target, $userId);
        }

        // 2e. Coins Seller page (country list for the opening user)
        if (stripos($url, 'coins_seller') !== false) {
            $query = '';
            if (preg_match('~\?([^#]*)~', $url, $qm) && $qm[1] !== '') {
                $query = '?' . $qm[1];
            }
            $fragment = '';
            if (preg_match('~#([^?]*)~', $url, $fm) && $fm[1] !== '') {
                $fragment = '#' . $fm[1];
            }
            $target = $base . '/coins_seller.php' . $query . $fragment;
            return banner_apply_user_id_placeholder($target, $userId);
        }

        // 2f. Agency PK / Agency Activity event page (keep query parameters including user_id)
        if (preg_match('~(?:^|[/#])agency[_-]?(?:pk|activity)(?:\.php)?(?:[/?#]|$)~i', $url)) {
            $query = '';
            if (preg_match('~\?([^#]*)~', $url, $qm) && $qm[1] !== '') {
                $query = '?' . $qm[1];
            }
            $fragment = '';
            if (preg_match('~#([^?]*)~', $url, $fm) && $fm[1] !== '') {
                $fragment = '#' . $fm[1];
            }
            $target = $base . '/agency_pk.php' . $query . $fragment;
            $resolved = banner_apply_user_id_placeholder($target, $userId);
            $userStr = trim((string) ($userId ?? ''));
            $isValidUser = ($userStr !== '' && $userStr !== '0' && !preg_match('~^\{.*\}$~', $userStr) && strcasecmp($userStr, 'null') !== 0 && strcasecmp($userStr, 'undefined') !== 0);
            if ($isValidUser && !preg_match('~(?:^|[?&])(?:user_id|userid|userId|uid|id|vanity|unique_user_id)=~', $query)) {
                $sep = $query === '' ? '?' : '&';
                $resolved = $base . '/agency_pk.php' . $query . $sep . 'user_id=' . rawurlencode($userStr) . $fragment;
            }
            return $resolved;
        }

        // 3. Hash routes (#/...)
        if (str_starts_with($url, '#/')) {
            $hash = strtolower($url);
            if (banner_url_targets_payment($url)) {
                return banner_payment_page_url($base);
            }
            if (banner_url_targets_recharge($url)) {
                return banner_recharge_page_url($base);
            }
            if (preg_match('~^#/(privacy|child-safety|delete-account)~', $hash)) {
                return $base . '/api-h5/' . $url;
            }
            return $base . '/dashboard/' . $url;
        }

        // 4. Relative paths starting with '/'
        if (str_starts_with($url, '/')) {
            if (banner_url_targets_payment($url)) {
                return banner_payment_page_url($base);
            }
            if (banner_url_targets_recharge($url)) {
                return banner_recharge_page_url($base);
            }
            return $base . $url;
        }

        // 5. If URL has no scheme: check if it's a domain/host or a relative slug
        if (!preg_match('~^https?://~i', $url)) {
            // e.g. www.google.com, wa.me/123, google.com/search, etc.
            if (preg_match('~^(?:[a-zA-Z0-9-]+\.)+[a-zA-Z]{2,}(?:/.*)?$~i', $url)) {
                $url = 'https://' . $url;
            } else {
                if (banner_url_targets_payment($url)) {
                    return banner_payment_page_url($base);
                }
                if (banner_url_targets_recharge($url)) {
                    return banner_recharge_page_url($base);
                }
                return $base . '/dashboard/' . ltrim($url, '/');
            }
        }

        // 6. Parsed full HTTP/HTTPS URL
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');
        $fragment = (string) ($parts['fragment'] ?? '');
        $query = isset($parts['query']) ? ('?' . $parts['query']) : '';

        $baseHost = strtolower((string) (parse_url($base, PHP_URL_HOST) ?? 'swanstarvoice.online'));

        // Legacy sister domains to rewrite to the current base domain
        $legacySisterHosts = [
            'sukoonstar.online', 'www.sukoonstar.online', 'api.sukoonstar.online',
            'shaheenstar.online', 'www.shaheenstar.online', 'api.shaheenstar.online', 'api.shaheenapp.com',
            'drozlychat.online', 'www.drozlychat.online', 'api.drozlychat.online', 'drozlychat.com', 'www.drozlychat.com',
            'onizavoice.online', 'www.onizavoice.online', 'api.onizavoice.online', 'api.onizaapp.com',
            'foorparty.online', 'www.foorparty.online',
            'swanstarvoice.online',
        ];

        $isInternal = ($host === $baseHost || str_ends_with($host, '.' . $baseHost));
        $isLegacySister = in_array($host, $legacySisterHosts, true);

        // 7. If it's an EXTERNAL website/link (e.g. google.com, whatsapp.com, wa.me, t.me, forms.gle, youtube.com, etc.)
        // KEEP IT INTACT as the client entered it!
        if (!$isInternal && !$isLegacySister) {
            return banner_apply_user_id_placeholder($url, $userId);
        }

        // 8. If internal or legacy sister domain
        if (banner_url_targets_payment($path . $query . $fragment)) {
            return banner_payment_page_url($base);
        }
        if (banner_url_targets_recharge($path . $query . $fragment)) {
            return banner_recharge_page_url($base);
        }

        if ($fragment !== '') {
            $fragLower = strtolower($fragment);
            if (preg_match('~^(?:#/)?(privacy|child-safety|delete-account)~', $fragLower)) {
                $fragFormatted = str_starts_with($fragment, '#') ? $fragment : ('#' . $fragment);
                return $base . '/api-h5/' . $fragFormatted;
            }
        }

        if ($path !== '' && $path !== '/') {
            return banner_apply_user_id_placeholder($base . $path . $query . ($fragment !== '' ? ('#' . $fragment) : ''), $userId);
        }

        return '';
    }

    function normalize_banner_image_url(?string $imagePath, ?string $base = null): string
    {
        $base = rtrim($base ?? banner_app_base_url(), '/');
        $imagePath = trim((string) $imagePath);
        if ($imagePath === '') {
            return '';
        }

        $pathPart = $imagePath;
        if (preg_match('~^https?://~i', $imagePath)) {
            $pathPart = (string) (parse_url($imagePath, PHP_URL_PATH) ?? '');
        }

        $pathPart = str_replace('\\', '/', $pathPart);
        $filename = basename($pathPart);
        if ($filename === '' || $filename === '.' || $filename === '..') {
            return '';
        }

        $localDir = __DIR__ . '/admin/src/assets/banners/';
        $decodedName = rawurldecode($filename);
        $diskName = $filename;
        if (is_file($localDir . $decodedName)) {
            $diskName = $decodedName;
        } elseif (!is_file($localDir . $filename)) {
            return '';
        }

        return $base . '/admin/src/assets/banners/' . rawurlencode($diskName);
    }

    function normalize_banner_audio_url(?string $audioPath, ?string $base = null): string
    {
        $base = rtrim($base ?? banner_app_base_url(), '/');
        $audioPath = trim((string) $audioPath);
        if ($audioPath === '') {
            return '';
        }

        // If it's already an external HTTP/HTTPS URL not on our domain
        if (preg_match('~^https?://~i', $audioPath)) {
            $parts = parse_url($audioPath);
            $host = strtolower((string) ($parts['host'] ?? ''));
            $baseHost = strtolower((string) (parse_url($base, PHP_URL_HOST) ?? ''));
            if ($host !== '' && $host !== $baseHost && !str_ends_with($host, '.' . $baseHost)) {
                return $audioPath;
            }
        }

        $pathPart = $audioPath;
        if (preg_match('~^https?://~i', $audioPath)) {
            $pathPart = (string) (parse_url($audioPath, PHP_URL_PATH) ?? '');
        }

        $pathPart = str_replace('\\', '/', $pathPart);
        $filename = basename($pathPart);
        if ($filename === '' || $filename === '.' || $filename === '..') {
            return '';
        }

        $localDir = __DIR__ . '/admin/src/assets/banners/';
        $decodedName = rawurldecode($filename);
        $diskName = $filename;
        if (is_file($localDir . $decodedName)) {
            $diskName = $decodedName;
        } elseif (!is_file($localDir . $filename)) {
            // Check relative to public directory (e.g. assets/recharge/...)
            $relPublic = __DIR__ . '/' . ltrim($pathPart, '/');
            if (is_file($relPublic)) {
                return $base . '/' . ltrim($pathPart, '/');
            }
            if (preg_match('~^https?://~i', $audioPath)) {
                return $audioPath;
            }
            return '';
        }

        return $base . '/admin/src/assets/banners/' . rawurlencode($diskName);
    }

    function normalize_banner_row(array $row, ?string $base = null, $userId = null): array
    {
        $base = $base ?? banner_app_base_url();
        if (isset($row['image_path'])) {
            $fixed = normalize_banner_image_url($row['image_path'], $base);
            if ($fixed !== '') {
                $row['image_path'] = $fixed;
            }
        }
        if (isset($row['audio_path'])) {
            $rawAudio = trim((string) $row['audio_path']);
            $row['audio_path'] = $rawAudio === '' ? '' : normalize_banner_audio_url($rawAudio, $base);
        }
        if (isset($row['redirect_url'])) {
            $rawRedirect = trim((string) $row['redirect_url']);
            $row['redirect_url'] = $rawRedirect === '' || $rawRedirect === '#'
                ? ''
                : normalize_banner_redirect_url($rawRedirect, $base, 0, $userId);
        }
        if (!function_exists('country_visibility_attach_location')) {
            require_once __DIR__ . '/country_visibility_helper.php';
        }
        $row = country_visibility_attach_location($row, 'country');
        return $row;
    }

    function banner_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }

        $conn->query("
            CREATE TABLE IF NOT EXISTS `banners` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `country` VARCHAR(100) DEFAULT NULL,
                `image_path` TEXT DEFAULT NULL,
                `audio_path` TEXT DEFAULT NULL,
                `redirect_url` TEXT DEFAULT NULL,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $colCheck = $conn->query("SHOW COLUMNS FROM `banners` LIKE 'audio_path'");
        if ($colCheck instanceof mysqli_result && $colCheck->num_rows === 0) {
            @$conn->query("ALTER TABLE `banners` ADD COLUMN `audio_path` TEXT NULL DEFAULT NULL AFTER `image_path`");
        }

        $done = true;
    }

    function cumulative_recharge_resolve_banner_music(mysqli $conn, ?string $userCountry = null, int $bannerId = 0, string $pageKey = 'cumulative_recharge'): string
    {
        banner_ensure_schema($conn);
        $base = banner_app_base_url();
        $pageKey = trim($pageKey);
        if ($pageKey === '') {
            $pageKey = 'cumulative_recharge';
        }
        $needles = [$pageKey];
        if ($pageKey === 'cumulative_recharge') {
            $needles[] = 'cumulative-recharge';
        }
        $redirectLikes = [];
        foreach ($needles as $needle) {
            $redirectLikes[] = "redirect_url LIKE '%" . $conn->real_escape_string($needle) . "%'";
        }
        $redirectWhere = '(' . implode(' OR ', $redirectLikes) . ')';

        // 1. Explicit banner ID passed in URL
        if ($bannerId > 0) {
            $stmt = $conn->prepare("SELECT audio_path FROM banners WHERE id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param('i', $bannerId);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res && ($row = $res->fetch_assoc())) {
                    $raw = trim((string) ($row['audio_path'] ?? ''));
                    if ($raw !== '') {
                        $stmt->close();
                        return normalize_banner_audio_url($raw, $base);
                    }
                }
                $stmt->close();
            }
        }

        // 2. Country-specific banner linking to cumulative recharge with audio
        $country = trim((string) $userCountry);
        if ($country !== '' && strcasecmp($country, 'global') !== 0 && strcasecmp($country, 'all') !== 0) {
            $stmt = $conn->prepare("
                SELECT audio_path 
                FROM banners 
                WHERE $redirectWhere
                  AND audio_path IS NOT NULL AND audio_path != ''
                  AND country = ?
                ORDER BY id DESC LIMIT 1
            ");
            if ($stmt) {
                $stmt->bind_param('s', $country);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res && ($row = $res->fetch_assoc())) {
                    $raw = trim((string) ($row['audio_path'] ?? ''));
                    if ($raw !== '') {
                        $stmt->close();
                        return normalize_banner_audio_url($raw, $base);
                    }
                }
                $stmt->close();
            }
        }

        // 3. Global / General banner linking to cumulative recharge with audio
        $stmt = $conn->prepare("
            SELECT audio_path 
            FROM banners 
            WHERE $redirectWhere
              AND audio_path IS NOT NULL AND audio_path != ''
            ORDER BY 
              CASE 
                WHEN country = 'Global' OR country = '' OR country IS NULL THEN 1 
                ELSE 2 
              END, 
              id DESC 
            LIMIT 1
        ");
        if ($stmt) {
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res && ($row = $res->fetch_assoc())) {
                $raw = trim((string) ($row['audio_path'] ?? ''));
                if ($raw !== '') {
                    $stmt->close();
                    return normalize_banner_audio_url($raw, $base);
                }
            }
            $stmt->close();
        }

        // 4. Fallback: check home_banners table if present and has audio_path
        $hbCheck = $conn->query("SHOW TABLES LIKE 'home_banners'");
        if ($hbCheck instanceof mysqli_result && $hbCheck->num_rows > 0) {
            $colCheck = $conn->query("SHOW COLUMNS FROM home_banners LIKE 'audio_path'");
            if ($colCheck instanceof mysqli_result && $colCheck->num_rows > 0) {
                $hbRes = $conn->query("
                    SELECT audio_path 
                    FROM home_banners 
                    WHERE $redirectWhere
                      AND audio_path IS NOT NULL AND audio_path != ''
                    ORDER BY id DESC LIMIT 1
                ");
                if ($hbRes && ($row = $hbRes->fetch_assoc())) {
                    $raw = trim((string) ($row['audio_path'] ?? ''));
                    if ($raw !== '') {
                        return normalize_banner_audio_url($raw, $base);
                    }
                }
            }
        }

        return '';
    }
}

if (!function_exists('banner_api_clear_cache')) {
    function banner_api_clear_cache(): void
    {
        banner_maybe_load_drozly_helper();
        if (!function_exists('api_cache_delete')) {
            require_once __DIR__ . '/api_cache_helper.php';
        }

        if (function_exists('api_cache_bust_prefix')) {
            api_cache_bust_prefix('user_banners');
            api_cache_bust_prefix('home_banners');
            api_cache_bust_prefix('rooms_launch_banners');
        }

        // Delete temporary JSON cache files for banners
        $tempDir = sys_get_temp_dir();
        foreach (glob($tempDir . '/swanstar_api_*.json') ?: [] as $file) {
            @unlink($file);
        }
    }
}

if (!function_exists('banner_api_read_auth_header')) {
    function banner_api_read_auth_header(): string
    {
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        if (!is_array($headers)) {
            $headers = [];
        }
        $auth = $headers['Authorization'] ?? $headers['authorization'] ?? '';
        if ($auth === '' && !empty($_SERVER['HTTP_AUTHORIZATION'])) {
            $auth = (string) $_SERVER['HTTP_AUTHORIZATION'];
        }
        if ($auth === '' && !empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            $auth = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }
        if ($auth === '') {
            $xToken = $headers['X-API-TOKEN'] ?? $headers['x-api-token'] ?? $_SERVER['HTTP_X_API_TOKEN'] ?? '';
            if ($xToken !== '') {
                $auth = 'Bearer ' . trim((string) $xToken);
            }
        }
        if ($auth === '' && !empty($_POST['api_token'])) {
            $auth = 'Bearer ' . trim((string) $_POST['api_token']);
        }
        if ($auth === '' && !empty($_GET['api_token'])) {
            $auth = 'Bearer ' . trim((string) $_GET['api_token']);
        }
        return trim($auth);
    }
}

if (!function_exists('banner_api_require_token')) {
    function banner_api_require_token(): void
    {
        banner_api_send_cors_headers();

        // Detect if POST payload exceeded PHP's post_max_size (which discards $_POST & $_FILES)
        $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST' && $contentLength > 0 && empty($_POST) && empty($_FILES)) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(413);
            }
            echo json_encode([
                'status' => 'error',
                'message' => 'The uploaded file exceeds the server upload limit. Please upload an image under 10MB.'
            ]);
            exit;
        }

        if (session_status() === PHP_SESSION_ACTIVE && (!empty($_SESSION['admin_logged_in']) || !empty($_SESSION['admin_id']) || !empty($_SESSION['user_id']))) {
            return;
        }

        global $API_TOKEN;
        $auth = banner_api_read_auth_header();
        $expected = 'Bearer ' . ($API_TOKEN ?? '');
        if ($auth !== $expected) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(401);
            }
            echo json_encode(['status' => 'error', 'message' => 'Unauthorized access']);
            exit;
        }
    }
}
