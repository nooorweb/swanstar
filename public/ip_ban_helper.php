<?php
/**
 * IP / MAC / DEVICE BAN HELPER
 *
 * Record login IP/MAC/device_id and check bans on login + register.
 *
 * Tables (auto-created / migrated):
 *   - user_login_ips   → login IP / MAC / device_id / platform
 *   - ip_mac_bans      → ban_type: ip | mac | device
 */

// Ensure config / DB are available (may be included from inside a function).
if (!isset($conn) || !($conn instanceof mysqli)) {
    global $conn;
}
if (!isset($conn) || !($conn instanceof mysqli)) {
    require_once __DIR__ . '/config.php';
}
if (!isset($conn) || !($conn instanceof mysqli)) {
    global $conn;
}

// ─── 1. ENSURE TABLES EXIST ───────────────────────────────────────
function ipban_ensure_tables($conn) {
    static $ready = false;
    if ($ready || is_file('/tmp/swanstar-ipban-schema.ok')) {
        $ready = true;
        return;
    }

    // Table: user_login_ips — records each login's IP + MAC + device
    $conn->query("
        CREATE TABLE IF NOT EXISTS user_login_ips (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            ip_address VARCHAR(45) NOT NULL COMMENT 'IPv4 or IPv6',
            mac_address VARCHAR(17) DEFAULT NULL COMMENT 'Client-reported MAC (usually empty)',
            device_name VARCHAR(200) DEFAULT NULL COMMENT 'Human-readable device name',
            device_id VARCHAR(128) DEFAULT NULL COMMENT 'Stable app device id (SSAID / IDFV)',
            device_platform VARCHAR(16) DEFAULT NULL COMMENT 'android | ios',
            user_agent TEXT DEFAULT NULL,
            logged_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_user (user_id),
            INDEX idx_ip (ip_address),
            INDEX idx_mac (mac_address),
            INDEX idx_device_id (device_id),
            INDEX idx_logged (logged_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // Add device_name column if upgrading from older schema
    $col = $conn->query("SHOW COLUMNS FROM user_login_ips LIKE 'device_name'");
    if ($col && $col->num_rows === 0) {
        $conn->query("ALTER TABLE user_login_ips ADD COLUMN device_name VARCHAR(200) DEFAULT NULL COMMENT 'Human-readable device name' AFTER mac_address");
    }

    $col = $conn->query("SHOW COLUMNS FROM user_login_ips LIKE 'device_id'");
    if ($col && $col->num_rows === 0) {
        @$conn->query("ALTER TABLE user_login_ips ADD COLUMN device_id VARCHAR(128) DEFAULT NULL COMMENT 'Stable app device id (SSAID / IDFV)' AFTER device_name");
        @$conn->query("ALTER TABLE user_login_ips ADD INDEX idx_device_id (device_id)");
    }
    $col = $conn->query("SHOW COLUMNS FROM user_login_ips LIKE 'device_platform'");
    if ($col && $col->num_rows === 0) {
        @$conn->query("ALTER TABLE user_login_ips ADD COLUMN device_platform VARCHAR(16) DEFAULT NULL COMMENT 'android | ios' AFTER device_id");
    }

    // Older schema used created_at instead of logged_at
    $col = $conn->query("SHOW COLUMNS FROM user_login_ips LIKE 'logged_at'");
    if ($col && $col->num_rows === 0) {
        $hasCreated = $conn->query("SHOW COLUMNS FROM user_login_ips LIKE 'created_at'");
        if ($hasCreated && $hasCreated->num_rows > 0) {
            @$conn->query("ALTER TABLE user_login_ips CHANGE COLUMN created_at logged_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");
        } else {
            @$conn->query("ALTER TABLE user_login_ips ADD COLUMN logged_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");
        }
        @$conn->query("ALTER TABLE user_login_ips ADD INDEX idx_logged (logged_at)");
    }

    // Table: ip_mac_bans — the ban list
    // NOTE: Do NOT unique on (ban_type, ban_value, is_active). That only allowed one
    // inactive row per value, so unban/re-ban hit Duplicate entry '...-0'.
    $conn->query("
        CREATE TABLE IF NOT EXISTS ip_mac_bans (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ban_type ENUM('ip', 'mac', 'device') NOT NULL COMMENT 'What we are banning',
            ban_value VARCHAR(128) NOT NULL COMMENT 'IP / MAC / device_id',
            ban_reason VARCHAR(500) DEFAULT NULL,
            banned_by INT DEFAULT NULL COMMENT 'admin user_id who created the ban',
            banned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            ban_expires_at DATETIME DEFAULT NULL COMMENT 'NULL = permanent',
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            INDEX idx_active (is_active),
            INDEX idx_value (ban_value),
            INDEX idx_type_value_active (ban_type, ban_value, is_active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // Migrate older schema (ip_address/mac_address) to ban_type/ban_value
    $col = $conn->query("SHOW COLUMNS FROM ip_mac_bans LIKE 'ban_type'");
    if ($col && $col->num_rows === 0) {
        @$conn->query("ALTER TABLE ip_mac_bans
            ADD COLUMN ban_type ENUM('ip','mac','device') NULL COMMENT 'What we are banning' AFTER id,
            ADD COLUMN ban_value VARCHAR(128) NULL COMMENT 'IP / MAC / device_id' AFTER ban_type,
            ADD COLUMN ban_reason VARCHAR(500) DEFAULT NULL AFTER ban_value,
            ADD COLUMN banned_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP AFTER banned_by,
            ADD COLUMN ban_expires_at DATETIME DEFAULT NULL AFTER banned_at
        ");
        // Copy legacy columns if present
        $hasIp = $conn->query("SHOW COLUMNS FROM ip_mac_bans LIKE 'ip_address'");
        if ($hasIp && $hasIp->num_rows > 0) {
            @$conn->query("UPDATE ip_mac_bans SET ban_type='ip', ban_value=ip_address WHERE ip_address IS NOT NULL AND ip_address != '' AND (ban_value IS NULL OR ban_value='')");
            @$conn->query("UPDATE ip_mac_bans SET ban_reason=reason WHERE ban_reason IS NULL AND reason IS NOT NULL");
        }
        $hasMac = $conn->query("SHOW COLUMNS FROM ip_mac_bans LIKE 'mac_address'");
        if ($hasMac && $hasMac->num_rows > 0) {
            @$conn->query("UPDATE ip_mac_bans SET ban_type='mac', ban_value=mac_address WHERE mac_address IS NOT NULL AND mac_address != '' AND (ban_value IS NULL OR ban_value='') AND ban_type IS NULL");
        }
        @$conn->query("UPDATE ip_mac_bans SET ban_type='ip', ban_value=CONCAT('unknown-', id) WHERE ban_type IS NULL OR ban_value IS NULL OR ban_value=''");
        @$conn->query("ALTER TABLE ip_mac_bans
            MODIFY ban_type ENUM('ip','mac','device') NOT NULL,
            MODIFY ban_value VARCHAR(128) NOT NULL
        ");
        @$conn->query("ALTER TABLE ip_mac_bans ADD INDEX idx_active (is_active)");
        @$conn->query("ALTER TABLE ip_mac_bans ADD INDEX idx_value (ban_value)");
        @$conn->query("ALTER TABLE ip_mac_bans ADD INDEX idx_type_value_active (ban_type, ban_value, is_active)");
    } else {
        // Existing installs: allow device bans + longer values
        $typeCol = $conn->query("SHOW COLUMNS FROM ip_mac_bans LIKE 'ban_type'");
        $typeRow = ($typeCol && $typeCol->num_rows > 0) ? $typeCol->fetch_assoc() : null;
        $typeDef = strtolower((string) ($typeRow['Type'] ?? ''));
        if ($typeDef !== '' && strpos($typeDef, 'device') === false) {
            @$conn->query("ALTER TABLE ip_mac_bans MODIFY ban_type ENUM('ip','mac','device') NOT NULL COMMENT 'What we are banning'");
        }
        $valCol = $conn->query("SHOW COLUMNS FROM ip_mac_bans LIKE 'ban_value'");
        $valRow = ($valCol && $valCol->num_rows > 0) ? $valCol->fetch_assoc() : null;
        $valDef = strtolower((string) ($valRow['Type'] ?? ''));
        if ($valDef !== '' && (strpos($valDef, 'varchar(45)') !== false || strpos($valDef, 'varchar(64)') !== false)) {
            @$conn->query("ALTER TABLE ip_mac_bans MODIFY ban_value VARCHAR(128) NOT NULL COMMENT 'IP / MAC / device_id'");
        }
    }

    // Drop broken unique (ban_type, ban_value, is_active) — blocks unban when an
    // older inactive row already exists (Duplicate entry '...-0').
    $uk = @$conn->query("SHOW INDEX FROM ip_mac_bans WHERE Key_name = 'uk_active_ban'");
    if ($uk && $uk->num_rows > 0) {
        $ukCols = [];
        while ($ukRow = $uk->fetch_assoc()) {
            $ukCols[] = strtolower((string) ($ukRow['Column_name'] ?? ''));
        }
        if (in_array('is_active', $ukCols, true)) {
            @$conn->query('ALTER TABLE ip_mac_bans DROP INDEX uk_active_ban');
        }
    }
    $idxTva = @$conn->query("SHOW INDEX FROM ip_mac_bans WHERE Key_name = 'idx_type_value_active'");
    if (!$idxTva || $idxTva->num_rows === 0) {
        @$conn->query('ALTER TABLE ip_mac_bans ADD INDEX idx_type_value_active (ban_type, ban_value, is_active)');
    }
    $ready = true;
    @touch('/tmp/swanstar-ipban-schema.ok');
}

// Auto-run on include only when we have a live DB connection.
// (require_once from inside a function must not emit warnings into JSON APIs.)
if (isset($conn) && $conn instanceof mysqli) {
    ipban_ensure_tables($conn);
}

// ─── 2. PARSE DEVICE NAME FROM USER-AGENT ──────────────────────────
/**
 * Extract a human-readable device name from the User-Agent string.
 * Handles Android, iOS, Windows, macOS, and Linux.
 *
 * @param string|null $ua  Raw User-Agent header
 * @return string  e.g. "Samsung Galaxy S23 (Android 13)" or "iPhone 14 Pro (iOS 17)"
 */
function parse_device_name($ua) {
    if (empty($ua)) return 'Unknown';

    $ua = trim((string) $ua);

    // ── Android ──────────────────────────────────────────
    if (stripos($ua, 'Android') !== false) {
        preg_match('/Android\s([\d\.]+)/i', $ua, $androidVer);
        $osVer = isset($androidVer[1]) ? 'Android ' . $androidVer[1] : 'Android';

        $model = '';

        if (preg_match('/;\s*([^;)]+)\s*Build\/[A-Z0-9]+/i', $ua, $m)) {
            $model = trim($m[1]);
        }
        if ($model === '' && preg_match('/\[([^\[\]]+)\]\s*$/', $ua, $m)) {
            $model = trim($m[1]);
        }
        if ($model === '' && preg_match('/;\s*([^;)]+)\)/', $ua, $m)) {
            $candidate = trim($m[1]);
            if (!preg_match('/^(Linux|U|WIFI|Android|K|L|dart:io)\b/i', $candidate)) {
                $model = $candidate;
            }
        }

        if ($model !== '') {
            return $model . ' (' . $osVer . ')';
        }
        return 'Android Device (' . $osVer . ')';
    }

    // ── iOS (iPhone / iPad) ──────────────────────────────
    if (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false) {
        preg_match('/OS\s([\d_]+)/', $ua, $iosVer);
        $osVer = isset($iosVer[1]) ? 'iOS ' . str_replace('_', '.', $iosVer[1]) : 'iOS';
        if (stripos($ua, 'iPad') !== false) {
            return 'iPad (' . $osVer . ')';
        }
        return 'iPhone (' . $osVer . ')';
    }

    // ── Windows ──────────────────────────────────────────
    if (stripos($ua, 'Windows NT') !== false) {
        preg_match('/Windows NT\s([\d\.]+)/i', $ua, $winVer);
        $nt = $winVer[1] ?? '';
        $winMap = ['10.0' => '10/11', '6.3' => '8.1', '6.2' => '8', '6.1' => '7'];
        $ver = isset($winMap[$nt]) ? $winMap[$nt] : $nt;
        return 'Windows PC (' . $ver . ')';
    }

    // ── macOS ────────────────────────────────────────────
    if (stripos($ua, 'Mac OS X') !== false || stripos($ua, 'Macintosh') !== false) {
        preg_match('/Mac OS X\s([\d_]+)/i', $ua, $macVer);
        $ver = isset($macVer[1]) ? str_replace('_', '.', $macVer[1]) : '';
        return 'Mac (' . ($ver ? 'macOS ' . $ver : 'macOS') . ')';
    }

    if (stripos($ua, 'Linux') !== false && stripos($ua, 'Android') === false) {
        return 'Linux Device';
    }

    if (stripos($ua, 'okhttp') !== false || stripos($ua, 'Dalvik') !== false) {
        return 'Android App';
    }
    if (stripos($ua, 'CFNetwork') !== false || stripos($ua, 'Darwin') !== false) {
        return 'iOS App';
    }

    $trimmed = trim($ua);
    if (strlen($trimmed) > 80) {
        $trimmed = substr($trimmed, 0, 77) . '...';
    }
    return $trimmed !== '' ? $trimmed : 'Unknown';
}

if (!function_exists('ipban_is_generic_device_name')) {
    function ipban_is_generic_device_name(?string $name): bool
    {
        $n = strtolower(trim((string) $name));
        if ($n === '') {
            return true;
        }
        $generic = [
            'flutter app', 'flutter', 'dart', 'unknown', 'android app', 'ios app',
            'okhttp', 'dalvik', 'linux device', 'mozilla/5.0', 'android device',
            'android (flutter)', 'mobile', 'phone',
        ];
        foreach ($generic as $g) {
            if ($n === $g || str_starts_with($n, $g . '/') || str_starts_with($n, 'dart/')) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('ipban_looks_like_mac_address')) {
    /** True only for classic MAC forms (aa:bb:cc:dd:ee:ff / aa-bb-...). */
    function ipban_looks_like_mac_address(?string $value): bool
    {
        $v = strtoupper(trim((string) $value));
        if ($v === '') {
            return false;
        }
        return (bool) preg_match('/^([0-9A-F]{2}[:-]){5}[0-9A-F]{2}$/', $v);
    }
}

if (!function_exists('ipban_looks_like_android_build_id')) {
    /**
     * Flutter apps often wrongly send Build.ID as mac_address
     * e.g. QP1A.190711.020 / TP1A.220624.014
     */
    function ipban_looks_like_android_build_id(?string $value): bool
    {
        $v = trim((string) $value);
        if ($v === '' || ipban_looks_like_mac_address($v)) {
            return false;
        }
        // Android build IDs: LETTERS+DIGITS . YYMMDD . patch
        if (preg_match('/^[A-Z]{2,5}[0-9A-Z]*\.\d{6}\.\d{3}([A-Z0-9._-]*)?$/i', $v)) {
            return true;
        }
        // Longer fingerprints sometimes truncated
        if (preg_match('/^[A-Z0-9]{3,}\.\d{5,}\./i', $v) && strlen($v) <= 48) {
            return true;
        }
        return false;
    }
}

if (!function_exists('ipban_client_device_name')) {
    /** Device model sent by the app (Flutter UA has no model). */
    function ipban_client_device_name($req = null): string
    {
        if (!is_array($req)) {
            $req = array_merge($_GET, $_POST);
        }
        $headers = [];
        if (function_exists('getallheaders')) {
            $headers = getallheaders() ?: [];
        } elseif (function_exists('apache_request_headers')) {
            $headers = apache_request_headers() ?: [];
        }
        $headerMap = [];
        foreach ($headers as $k => $v) {
            $headerMap[strtolower((string) $k)] = trim((string) $v);
        }
        foreach ($_SERVER as $k => $v) {
            if (str_starts_with((string) $k, 'HTTP_')) {
                $hk = strtolower(str_replace('_', '-', substr((string) $k, 5)));
                if (!isset($headerMap[$hk]) && is_scalar($v)) {
                    $headerMap[$hk] = trim((string) $v);
                }
            }
        }

        $pick = static function (array $keys) use ($req, $headerMap): string {
            foreach ($keys as $key) {
                if (isset($req[$key]) && trim((string) $req[$key]) !== '') {
                    return trim((string) $req[$key]);
                }
                $hk = strtolower(str_replace('_', '-', (string) $key));
                if (!empty($headerMap[$hk])) {
                    return $headerMap[$hk];
                }
                $xk = 'x-' . $hk;
                if (!empty($headerMap[$xk])) {
                    return $headerMap[$xk];
                }
            }
            return '';
        };

        $model = $pick([
            'device_name', 'device_model', 'phone_model', 'model',
            'device', 'device_info', 'phone_name', 'hardware_model',
            'deviceModel', 'deviceName', 'phoneModel',
        ]);
        $brand = $pick(['device_brand', 'brand', 'manufacturer', 'deviceBrand']);
        $os = $pick(['os_version', 'os', 'platform', 'device_os', 'android_version', 'ios_version']);

        // Ignore hardcoded placeholders from older app builds.
        if (ipban_is_generic_device_name($model)) {
            $model = '';
        }
        if (ipban_is_generic_device_name($brand)) {
            $brand = '';
        }

        $parts = [];
        if ($brand !== '' && ($model === '' || stripos($model, $brand) === false)) {
            $parts[] = $brand;
        }
        if ($model !== '') {
            $parts[] = $model;
        }
        $name = trim(implode(' ', $parts));
        if ($os !== '' && $name !== '' && stripos($name, $os) === false) {
            $name .= ' (' . $os . ')';
        } elseif ($os !== '' && $name === '' && !ipban_is_generic_device_name($os)) {
            $name = $os;
        }
        return $name;
    }
}

if (!function_exists('ipban_normalize_device_id')) {
    /** Stable device key from app (SSAID / IDFV). Reject empty / Build.ID / placeholders. */
    function ipban_normalize_device_id(?string $raw): string
    {
        $v = trim((string) $raw);
        if ($v === '' || strlen($v) < 8 || strlen($v) > 128) {
            return '';
        }
        $lower = strtolower($v);
        $bad = ['unknown', 'null', 'undefined', '0', 'n/a', 'na', 'none', 'test', 'emulator'];
        if (in_array($lower, $bad, true)) {
            return '';
        }
        if (function_exists('ipban_looks_like_android_build_id') && ipban_looks_like_android_build_id($v)) {
            return '';
        }
        if (function_exists('ipban_looks_like_mac_address') && ipban_looks_like_mac_address($v)) {
            return '';
        }
        if (!preg_match('/^[A-Za-z0-9._:-]+$/', $v)) {
            return '';
        }
        return $v;
    }
}

if (!function_exists('ipban_normalize_device_platform')) {
    function ipban_normalize_device_platform(?string $raw): string
    {
        $p = strtolower(trim((string) $raw));
        if ($p === 'android' || $p === 'ios') {
            return $p;
        }
        if (in_array($p, ['iphone', 'ipad', 'apple'], true)) {
            return 'ios';
        }
        return '';
    }
}

if (!function_exists('ipban_client_device_id')) {
    /** Read device_id from body/query/headers (aliases: android_id, ios_vendor_id). */
    function ipban_client_device_id($req = null): string
    {
        if (!is_array($req)) {
            $req = array_merge($_GET, $_POST);
        }
        $headers = [];
        if (function_exists('getallheaders')) {
            $headers = getallheaders() ?: [];
        }
        $headerMap = [];
        foreach ($headers as $k => $v) {
            $headerMap[strtolower((string) $k)] = trim((string) $v);
        }
        foreach ($_SERVER as $k => $v) {
            if (str_starts_with((string) $k, 'HTTP_') && is_scalar($v)) {
                $hk = strtolower(str_replace('_', '-', substr((string) $k, 5)));
                if (!isset($headerMap[$hk])) {
                    $headerMap[$hk] = trim((string) $v);
                }
            }
        }
        $keys = [
            'device_id', 'deviceId', 'android_id', 'androidId',
            'ios_vendor_id', 'iosVendorId', 'identifier_for_vendor', 'idfv',
        ];
        foreach ($keys as $key) {
            if (!empty($req[$key]) && trim((string) $req[$key]) !== '') {
                $n = ipban_normalize_device_id((string) $req[$key]);
                if ($n !== '') {
                    return $n;
                }
            }
            $hk = strtolower(str_replace('_', '-', $key));
            if (!empty($headerMap[$hk])) {
                $n = ipban_normalize_device_id($headerMap[$hk]);
                if ($n !== '') {
                    return $n;
                }
            }
            $xk = 'x-' . $hk;
            if (!empty($headerMap[$xk])) {
                $n = ipban_normalize_device_id($headerMap[$xk]);
                if ($n !== '') {
                    return $n;
                }
            }
        }
        return '';
    }
}

if (!function_exists('ipban_client_device_platform')) {
    function ipban_client_device_platform($req = null): string
    {
        if (!is_array($req)) {
            $req = array_merge($_GET, $_POST);
        }
        foreach (['device_platform', 'devicePlatform', 'platform', 'os'] as $key) {
            if (!empty($req[$key])) {
                $p = ipban_normalize_device_platform((string) $req[$key]);
                if ($p !== '') {
                    return $p;
                }
            }
        }
        return '';
    }
}

if (!function_exists('ipban_deny_payload')) {
    /** JSON-friendly deny payload for login/register. */
    function ipban_deny_payload(array $bans): array
    {
        $types = array_values(array_unique(array_column($bans, 'ban_type')));
        $msg = 'Access denied. Your ' . implode(' and ', $types) . ' is banned. Please contact admin.';
        if (in_array('device', $types, true)) {
            $msg = 'Access denied. This device is banned. Please contact admin.';
        }
        return [
            'status' => 'banned',
            'message' => $msg,
            'ban_type' => in_array('device', $types, true) ? 'device_ban' : 'ip_mac_ban',
            'ban_details' => ['bans' => $bans],
        ];
    }
}

if (!function_exists('ipban_resolve_device_name')) {
    /**
     * @param string|null $buildHint  Optional Android Build.ID wrongly sent as mac_address
     */
    function ipban_resolve_device_name(?string $userAgent, ?string $clientName = null, ?string $buildHint = null): string
    {
        $client = trim((string) $clientName);
        if ($client !== '' && !ipban_is_generic_device_name($client)) {
            return substr($client, 0, 190);
        }

        $parsed = parse_device_name($userAgent);
        if (!ipban_is_generic_device_name($parsed) && !str_starts_with(strtolower($parsed), 'dart/')) {
            return substr($parsed, 0, 190);
        }

        $build = trim((string) $buildHint);
        if ($build !== '' && ipban_looks_like_android_build_id($build)) {
            return substr('Android · build ' . $build, 0, 190);
        }

        $ua = strtolower(trim((string) $userAgent));
        if (str_contains($ua, 'dart') || str_contains($ua, 'flutter')) {
            return 'Android (Flutter — device model not sent by app)';
        }

        if ($client !== '' && !ipban_is_generic_device_name($client)) {
            return substr($client, 0, 190);
        }
        if ($parsed !== '' && !str_starts_with(strtolower($parsed), 'dart/')) {
            return substr($parsed, 0, 190);
        }
        return 'Unknown';
    }
}

// ─── 3. RECORD LOGIN IP & MAC ─────────────────────────────────────
/**
 * Record the user's IP, MAC, device_id, and device name at login/register.
 *
 * @param mysqli $conn
 * @param int    $user_id
 * @param string $ip_address
 * @param string|null $mac_address
 * @param string|null $user_agent
 * @param string|null $client_device_name
 * @param string|null $device_id
 * @param string|null $device_platform
 * @return bool
 */
function ipban_record_login($conn, $user_id, $ip_address, $mac_address = null, $user_agent = null, $client_device_name = null, $device_id = null, $device_platform = null) {
    ipban_ensure_tables($conn);
    if ($client_device_name === null || trim((string) $client_device_name) === '') {
        $client_device_name = ipban_client_device_name();
    }
    $buildHint = null;
    $mac = $mac_address !== null ? trim((string) $mac_address) : '';
    if ($mac !== '' && function_exists('ipban_looks_like_android_build_id') && ipban_looks_like_android_build_id($mac)) {
        $buildHint = $mac;
        $mac = ''; // do not store Build.ID as MAC
    }
    if ($mac !== '' && function_exists('ipban_looks_like_mac_address') && !ipban_looks_like_mac_address($mac)) {
        $mac = '';
    }
    $device_name = ipban_resolve_device_name($user_agent, $client_device_name, $buildHint);
    $devId = ipban_normalize_device_id($device_id !== null && $device_id !== '' ? (string) $device_id : ipban_client_device_id());
    $devPlat = ipban_normalize_device_platform($device_platform !== null && $device_platform !== '' ? (string) $device_platform : ipban_client_device_platform());
    if ($devPlat === '' && $devId !== '') {
        $ua = strtolower((string) $user_agent);
        if (str_contains($ua, 'android') || str_contains($ua, 'okhttp') || str_contains($ua, 'dalvik')) {
            $devPlat = 'android';
        } elseif (str_contains($ua, 'iphone') || str_contains($ua, 'ipad') || str_contains($ua, 'cfnetwork') || str_contains($ua, 'darwin')) {
            $devPlat = 'ios';
        }
    }

    static $hasDeviceCols = null;
    if ($hasDeviceCols === null) {
        $col = @$conn->query("SHOW COLUMNS FROM user_login_ips LIKE 'device_id'");
        $hasDeviceCols = $col && $col->num_rows > 0;
    }
    if ($hasDeviceCols) {
        $stmt = $conn->prepare("
            INSERT INTO user_login_ips (user_id, ip_address, mac_address, device_name, device_id, device_platform, user_agent, logged_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        if (!$stmt) {
            return false;
        }
        $macStore = $mac !== '' ? $mac : null;
        $devIdStore = $devId !== '' ? $devId : null;
        $devPlatStore = $devPlat !== '' ? $devPlat : null;
        $stmt->bind_param("issssss", $user_id, $ip_address, $macStore, $device_name, $devIdStore, $devPlatStore, $user_agent);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }

    $stmt = $conn->prepare("
        INSERT INTO user_login_ips (user_id, ip_address, mac_address, device_name, user_agent, logged_at)
        VALUES (?, ?, ?, ?, ?, NOW())
    ");
    if (!$stmt) {
        return false;
    }
    $macStore = $mac !== '' ? $mac : null;
    $stmt->bind_param("issss", $user_id, $ip_address, $macStore, $device_name, $user_agent);
    $result = $stmt->execute();
    $stmt->close();
    return $result;
}

// ─── 3. CHECK IF IP / MAC / DEVICE IS BANNED ──────────────────────
/**
 * @return array|null  Banned rows, or null if clean
 */
function ipban_check($conn, $ip_address, $mac_address = null, $device_id = null) {
    ipban_ensure_tables($conn);
    $bans = [];

    $checkOne = static function (mysqli $conn, string $type, string $value) use (&$bans): void {
        if ($value === '') {
            return;
        }
        $stmt = $conn->prepare("
            SELECT id, ban_type, ban_value, ban_reason, banned_by, banned_at, ban_expires_at
            FROM ip_mac_bans
            WHERE ban_type = ? AND ban_value = ? AND is_active = 1
            LIMIT 1
        ");
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('ss', $type, $value);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            if ($row['ban_expires_at'] !== null && strtotime($row['ban_expires_at']) < time()) {
                ipban_deactivate_ban_row($conn, (int) $row['id'], (string) $row['ban_type'], (string) $row['ban_value']);
                ipban_clear_enforcement_caches($conn, (string) $row['ban_type'], (string) $row['ban_value']);
                continue;
            }
            $bans[] = $row;
        }
        $stmt->close();
    };

    $checkOne($conn, 'ip', trim((string) $ip_address));

    $mac = trim((string) ($mac_address ?? ''));
    if ($mac !== '' && function_exists('ipban_looks_like_mac_address') && ipban_looks_like_mac_address($mac)) {
        $clean = preg_replace('/[^a-fA-F0-9]/', '', $mac);
        if (strlen($clean) === 12) {
            $mac = strtolower(implode(':', str_split($clean, 2)));
        }
        $checkOne($conn, 'mac', $mac);
    }

    $devId = ipban_normalize_device_id($device_id !== null && trim((string) $device_id) !== ''
        ? (string) $device_id
        : '');
    if ($devId === '' && $device_id === null) {
        // caller may omit; still allow empty
        $devId = '';
    }
    if ($devId !== '') {
        $checkOne($conn, 'device', $devId);
    }

    return empty($bans) ? null : $bans;
}

// ─── 4. ADD A BAN ─────────────────────────────────────────────────
/**
 * @param string $type  'ip' | 'mac' | 'device'
 */
function ipban_add($conn, $type, $value, $reason = null, $banned_by = null, $expires_at = null) {
    ipban_ensure_tables($conn);
    if (!in_array($type, ['ip', 'mac', 'device'], true)) {
        return ['success' => false, 'message' => 'Invalid ban type. Use "ip", "mac", or "device".', 'id' => null];
    }

    $value = trim((string) $value);
    if ($value === '') {
        return ['success' => false, 'message' => 'Ban value cannot be empty.', 'id' => null];
    }

    if ($type === 'ip') {
        if (!filter_var($value, FILTER_VALIDATE_IP)) {
            return ['success' => false, 'message' => 'Invalid IP address format.', 'id' => null];
        }
    } elseif ($type === 'mac') {
        $clean = preg_replace('/[^a-fA-F0-9]/', '', $value);
        if (strlen($clean) !== 12 || !ctype_xdigit($clean)) {
            return ['success' => false, 'message' => 'Invalid MAC address format. Expected 12 hex digits.', 'id' => null];
        }
        $value = strtolower(implode(':', str_split($clean, 2)));
    } else {
        $value = ipban_normalize_device_id($value);
        if ($value === '') {
            return ['success' => false, 'message' => 'Invalid device_id. Need stable app id (8–128 chars), not MAC/Build.ID.', 'id' => null];
        }
    }

    // Check if already actively banned
    $check = $conn->prepare("SELECT id FROM ip_mac_bans WHERE ban_type = ? AND ban_value = ? AND is_active = 1 LIMIT 1");
    if ($check) {
        $check->bind_param("ss", $type, $value);
        $check->execute();
        $check->store_result();
        if ($check->num_rows > 0) {
            $check->close();
            return ['success' => false, 'message' => "This $type is already banned.", 'id' => null];
        }
        $check->close();
    }

    $stmt = $conn->prepare("
        INSERT INTO ip_mac_bans (ban_type, ban_value, ban_reason, banned_by, ban_expires_at, is_active, banned_at)
        VALUES (?, ?, ?, ?, ?, 1, NOW())
    ");
    if (!$stmt) {
        return ['success' => false, 'message' => 'Database error: ' . $conn->error, 'id' => null];
    }

    $stmt->bind_param("sssis", $type, $value, $reason, $banned_by, $expires_at);
    if ($stmt->execute()) {
        $id = $stmt->insert_id;
        $stmt->close();
        return ['success' => true, 'message' => "Successfully banned $type: $value", 'id' => $id];
    }
    $stmt->close();
    return ['success' => false, 'message' => 'Failed to insert ban: ' . $conn->error, 'id' => null];
}

/**
 * Ban the latest known device_id for a user (account ban helper).
 */
function ipban_ban_latest_device_for_user($conn, int $userId, ?string $reason = null, ?int $bannedBy = null, ?string $expiresAt = null): array
{
    ipban_ensure_tables($conn);
    $userId = (int) $userId;
    if ($userId <= 0) {
        return ['success' => false, 'message' => 'Invalid user', 'id' => null, 'device_id' => null];
    }
    $ids = [$userId];
    $uq = $conn->prepare('SELECT unique_user_id FROM users WHERE id = ? LIMIT 1');
    if ($uq) {
        $uq->bind_param('i', $userId);
        $uq->execute();
        $row = $uq->get_result()->fetch_assoc();
        $uq->close();
        $unique = (int) ($row['unique_user_id'] ?? 0);
        if ($unique > 0) {
            $ids[] = $unique;
        }
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('i', count($ids));
    $sql = "
        SELECT device_id, device_platform
        FROM user_login_ips
        WHERE user_id IN ($placeholders)
          AND device_id IS NOT NULL AND device_id != ''
        ORDER BY id DESC
        LIMIT 1
    ";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return ['success' => false, 'message' => 'No device_id column/query failed', 'id' => null, 'device_id' => null];
    }
    $stmt->bind_param($types, ...$ids);
    $stmt->execute();
    $login = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $deviceId = ipban_normalize_device_id($login['device_id'] ?? '');
    if ($deviceId === '') {
        return ['success' => false, 'message' => 'No device_id on file for this user (app must send device_id on login).', 'id' => null, 'device_id' => null];
    }
    $reason = $reason !== null && trim($reason) !== ''
        ? $reason
        : ('Device ban for user #' . $userId);
    $result = ipban_add($conn, 'device', $deviceId, $reason, $bannedBy, $expiresAt);
    $result['device_id'] = $deviceId;
    $result['device_platform'] = $login['device_platform'] ?? null;
    return $result;
}

/**
 * Deactivate one ban row without hitting uk_active_ban conflicts on old schemas.
 * Clears prior inactive rows for the same type/value, then soft-deactivates.
 */
function ipban_deactivate_ban_row($conn, int $banId, string $banType = '', string $banValue = ''): bool
{
    $banId = (int) $banId;
    if ($banId <= 0) {
        return false;
    }

    if ($banType === '' || $banValue === '') {
        try {
            $sel = $conn->prepare('SELECT ban_type, ban_value FROM ip_mac_bans WHERE id = ? LIMIT 1');
            if ($sel) {
                $sel->bind_param('i', $banId);
                $sel->execute();
                $row = $sel->get_result()->fetch_assoc();
                $sel->close();
                if ($row) {
                    $banType = (string) ($row['ban_type'] ?? '');
                    $banValue = (string) ($row['ban_value'] ?? '');
                }
            }
        } catch (Throwable $e) {
            // ignore lookup failures; hard-delete fallback still runs
        }
    }

    // Remove older inactive copies so SET is_active=0 cannot collide with uk_active_ban.
    if ($banType !== '' && $banValue !== '') {
        try {
            $del = $conn->prepare('DELETE FROM ip_mac_bans WHERE ban_type = ? AND ban_value = ? AND is_active = 0 AND id != ?');
            if ($del) {
                $del->bind_param('ssi', $banType, $banValue, $banId);
                $del->execute();
                $del->close();
            }
        } catch (Throwable $e) {
            // continue — try soft/hard deactivate anyway
        }
    }

    try {
        $stmt = $conn->prepare('UPDATE ip_mac_bans SET is_active = 0 WHERE id = ? AND is_active = 1');
        if ($stmt) {
            $stmt->bind_param('i', $banId);
            $stmt->execute();
            $affected = $stmt->affected_rows;
            $stmt->close();
            if ($affected > 0) {
                return true;
            }
        }
    } catch (Throwable $e) {
        // Duplicate inactive unique key on old schema — fall through to hard delete
    }

    try {
        $hard = $conn->prepare('DELETE FROM ip_mac_bans WHERE id = ?');
        if ($hard) {
            $hard->bind_param('i', $banId);
            $hard->execute();
            $affected = $hard->affected_rows;
            $hard->close();
            return $affected > 0;
        }
    } catch (Throwable $e) {
        return false;
    }

    return false;
}

/**
 * Clear mid-session ban caches after IP/MAC/device ban changes.
 * Without this, check_ban / APIs can keep returning banned for ~45s after unban.
 */
function ipban_clear_enforcement_caches($conn, string $banType, string $banValue): void
{
    $banType = trim($banType);
    $banValue = trim($banValue);
    if ($banValue === '') {
        return;
    }

    if (!function_exists('ban_enforce_cache_forget_device') && is_file(__DIR__ . '/ban_enforcement_helper.php')) {
        require_once __DIR__ . '/ban_enforcement_helper.php';
    }
    if (!function_exists('ban_enforce_cache_forget_device')) {
        return;
    }

    if ($banType === 'device') {
        $dev = function_exists('ipban_normalize_device_id')
            ? ipban_normalize_device_id($banValue)
            : $banValue;
        if ($dev === '') {
            $dev = $banValue;
        }
        ban_enforce_cache_forget_device($dev);

        // Also clear per-user ban_status probe caches for accounts on this device.
        $userIds = [];
        if (function_exists('ban_enforce_ensure_session_device_column')
            && ban_enforce_ensure_session_device_column($conn)) {
            $stmt = $conn->prepare('SELECT id FROM users WHERE last_device_id = ?');
            if ($stmt) {
                $stmt->bind_param('s', $dev);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $userIds[] = (int) $row['id'];
                }
                $stmt->close();
            }
        }
        $stmt = $conn->prepare(
            "SELECT DISTINCT user_id FROM user_login_ips
             WHERE device_id = ? AND user_id > 0"
        );
        if ($stmt) {
            $stmt->bind_param('s', $dev);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $userIds[] = (int) $row['user_id'];
            }
            $stmt->close();
        }
        $userIds = array_values(array_unique(array_filter($userIds)));
        foreach ($userIds as $uid) {
            if (function_exists('ban_enforce_cache_forget_user')) {
                ban_enforce_cache_forget_user($uid);
            }
            if (function_exists('api_cache_key') && function_exists('api_cache_delete')) {
                // Common check_ban probe keys (empty device + this device, no session token).
                foreach (['', $dev] as $devKey) {
                    api_cache_delete(api_cache_key('ban_status_v3', [
                        'user' => $uid,
                        'dev' => $devKey,
                        'tok' => '',
                        'host' => $_SERVER['HTTP_HOST'] ?? '',
                    ]));
                }
            }
        }
        return;
    }

    // IP / MAC — only device bans feed ban_enforce device cache; still drop related probe keys if helper exists.
    if (function_exists('api_cache_bust_prefix')) {
        api_cache_bust_prefix('ban_status_v3');
    }
}

/**
 * Deactivate all active device bans for devices linked to a user
 * (last_device_id + user_login_ips.device_id).
 *
 * @return array{success:bool,removed:int,device_ids:string[],message:string}
 */
function ipban_unban_devices_for_user($conn, int $userId): array
{
    ipban_ensure_tables($conn);
    $userId = (int) $userId;
    if ($userId <= 0) {
        return ['success' => false, 'removed' => 0, 'device_ids' => [], 'message' => 'Invalid user'];
    }

    $ids = [$userId];
    $uq = $conn->prepare('SELECT unique_user_id, last_device_id FROM users WHERE id = ? LIMIT 1');
    $lastDevice = '';
    if ($uq) {
        $uq->bind_param('i', $userId);
        $uq->execute();
        $row = $uq->get_result()->fetch_assoc();
        $uq->close();
        $unique = (int) ($row['unique_user_id'] ?? 0);
        if ($unique > 0) {
            $ids[] = $unique;
        }
        $lastDevice = ipban_normalize_device_id($row['last_device_id'] ?? '');
    }

    $deviceIds = [];
    if ($lastDevice !== '') {
        $deviceIds[$lastDevice] = true;
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('i', count($ids));
    $stmt = $conn->prepare(
        "SELECT DISTINCT device_id FROM user_login_ips
         WHERE user_id IN ($placeholders)
           AND device_id IS NOT NULL AND device_id != ''"
    );
    if ($stmt) {
        $stmt->bind_param($types, ...$ids);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $d = ipban_normalize_device_id($row['device_id'] ?? '');
            if ($d !== '') {
                $deviceIds[$d] = true;
            }
        }
        $stmt->close();
    }

    $removed = 0;
    $cleared = [];
    foreach (array_keys($deviceIds) as $dev) {
        $find = $conn->prepare(
            "SELECT id FROM ip_mac_bans
             WHERE ban_type = 'device' AND ban_value = ? AND is_active = 1"
        );
        if (!$find) {
            continue;
        }
        $find->bind_param('s', $dev);
        $find->execute();
        $res = $find->get_result();
        while ($ban = $res->fetch_assoc()) {
            if (ipban_deactivate_ban_row($conn, (int) $ban['id'], 'device', $dev)) {
                $removed++;
                $cleared[$dev] = true;
                ipban_clear_enforcement_caches($conn, 'device', $dev);
            }
        }
        $find->close();
        // Even if no active row, drop stale "banned" cache for this device.
        ipban_clear_enforcement_caches($conn, 'device', $dev);
    }

    if (function_exists('ban_enforce_cache_forget_user')) {
        ban_enforce_cache_forget_user($userId);
    }

    return [
        'success' => true,
        'removed' => $removed,
        'device_ids' => array_keys($cleared),
        'message' => $removed > 0
            ? "Removed $removed device ban(s)"
            : 'No active device bans found for this user (caches cleared)',
    ];
}

// ─── 5. REMOVE A BAN ──────────────────────────────────────────────
/**
 * Remove (deactivate) an IP/MAC ban by its ID.
 *
 * @param mysqli $conn
 * @param int $ban_id
 * @return array
 */
function ipban_remove($conn, $ban_id) {
    ipban_ensure_tables($conn);
    $ban_id = (int) $ban_id;
    if ($ban_id <= 0) {
        return ['success' => false, 'message' => 'Invalid ban id.'];
    }

    $banType = '';
    $banValue = '';
    $sel = $conn->prepare('SELECT ban_type, ban_value FROM ip_mac_bans WHERE id = ? LIMIT 1');
    if ($sel) {
        $sel->bind_param('i', $ban_id);
        $sel->execute();
        $row = $sel->get_result()->fetch_assoc();
        $sel->close();
        if ($row) {
            $banType = (string) ($row['ban_type'] ?? '');
            $banValue = (string) ($row['ban_value'] ?? '');
        }
    }

    if (ipban_deactivate_ban_row($conn, $ban_id, $banType, $banValue)) {
        if ($banType !== '' && $banValue !== '') {
            ipban_clear_enforcement_caches($conn, $banType, $banValue);
        }
        return ['success' => true, 'message' => 'Ban removed successfully.'];
    }
    return ['success' => false, 'message' => 'No active ban found with that ID.'];
}

// ─── 6. LIST ALL ACTIVE BANS ──────────────────────────────────────
/**
 * Get a list of all active IP/MAC bans, with optional pagination.
 *
 * @param mysqli $conn
 * @param string|null $type   'ip', 'mac', or null for both
 * @param int $limit
 * @param int $offset
 * @return array
 */
function ipban_list($conn, $type = null, $limit = 50, $offset = 0) {
    $where = "WHERE b.is_active = 1";
    $params = [];
    $types = "";

    if ($type !== null && in_array($type, ['ip', 'mac', 'device'], true)) {
        $where .= " AND b.ban_type = ?";
        $params[] = $type;
        $types .= "s";
    }

    // Count (no join — alias b is only on the fetch query)
    $countWhere = str_replace('b.', '', $where);
    $count_sql = "SELECT COUNT(*) as total FROM ip_mac_bans $countWhere";
    $count_stmt = $conn->prepare($count_sql);
    if ($types !== '') {
        $count_stmt->bind_param($types, ...$params);
    }
    $count_stmt->execute();
    $total = $count_stmt->get_result()->fetch_assoc()['total'];
    $count_stmt->close();

    // Fetch
    $params[] = $limit;
    $params[] = $offset;
    $types .= "ii";

    $sql = "SELECT b.*, a.username as banned_by_name
            FROM ip_mac_bans b
            LEFT JOIN admins a ON b.banned_by = a.id
            $where
            ORDER BY b.banned_at DESC
            LIMIT ? OFFSET ?";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('ipban_list prepare failed: ' . $conn->error);
    }
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    $bans = [];
    while ($row = $result->fetch_assoc()) {
        $bans[] = $row;
    }
    $stmt->close();

    return [
        'total' => $total,
        'limit' => $limit,
        'offset' => $offset,
        'bans' => $bans
    ];
}

// ─── 7. GET LOGIN HISTORY FOR A USER ──────────────────────────────
/**
 * Get the login IP/MAC history for a specific user.
 *
 * @param mysqli $conn
 * @param int $user_id
 * @param int $limit
 * @return array
 */
function ipban_get_user_login_history($conn, $user_id, $limit = 50) {
    ipban_ensure_tables($conn);
    $stmt = $conn->prepare("
        SELECT ip_address, mac_address, device_name, device_id, device_platform, user_agent, logged_at
        FROM user_login_ips
        WHERE user_id = ?
        ORDER BY logged_at DESC
        LIMIT ?
    ");
    if (!$stmt) {
        $stmt = $conn->prepare("
            SELECT ip_address, mac_address, device_name, user_agent, logged_at
            FROM user_login_ips
            WHERE user_id = ?
            ORDER BY logged_at DESC
            LIMIT ?
        ");
    }
    $stmt->bind_param("ii", $user_id, $limit);
    $stmt->execute();
    $result = $stmt->get_result();

    $history = [];
    while ($row = $result->fetch_assoc()) {
        $history[] = $row;
    }
    $stmt->close();
    return $history;
}

function ipban_active_ban_sets($conn): array
{
    $banned_ips = [];
    $banned_macs = [];
    $banned_devices = [];
    $bans_result = @$conn->query('SELECT ban_type, ban_value FROM ip_mac_bans WHERE is_active = 1');
    if ($bans_result) {
        while ($ban = $bans_result->fetch_assoc()) {
            $value = trim((string) ($ban['ban_value'] ?? ''));
            if ($value === '') {
                continue;
            }
            $t = (string) ($ban['ban_type'] ?? '');
            if ($t === 'mac') {
                $banned_macs[$value] = true;
            } elseif ($t === 'device') {
                $banned_devices[$value] = true;
            } else {
                $banned_ips[$value] = true;
            }
        }
    }
    return [$banned_ips, $banned_macs, $banned_devices];
}

function ipban_latest_login_for_user_ids($conn, array $ids): ?array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static function ($id) {
        return $id > 0;
    })));
    if ($ids === []) {
        return null;
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('i', count($ids));
    $sql = "
        SELECT ip_address, mac_address, device_name, device_id, device_platform, user_agent, logged_at, user_id
        FROM user_login_ips
        WHERE user_id IN ($placeholders)
        ORDER BY id DESC
        LIMIT 1
    ";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $sql = "
            SELECT ip_address, mac_address, device_name, user_agent, logged_at, user_id
            FROM user_login_ips
            WHERE user_id IN ($placeholders)
            ORDER BY id DESC
            LIMIT 1
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return null;
        }
    }
    $stmt->bind_param($types, ...$ids);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function ipban_map_user_row(array $user, ?array $login, array $banned_ips, array $banned_macs, array $banned_devices = []): array
{
    $ip = $login['ip_address'] ?? null;
    $mac = $login['mac_address'] ?? null;

    // Prefer session last_device_id (same as check_ban / ban_enforce), then latest login.
    $sessionDevice = ipban_normalize_device_id((string) ($user['last_device_id'] ?? ''));
    $loginDevice = isset($login['device_id']) ? ipban_normalize_device_id((string) $login['device_id']) : '';
    $deviceId = $sessionDevice !== '' ? $sessionDevice : $loginDevice;
    if ($deviceId === '') {
        $deviceId = null;
    }

    $ip_banned = !empty($ip) && isset($banned_ips[$ip]);
    $mac_banned = !empty($mac) && isset($banned_macs[$mac]);
    $device_banned = false;
    if ($sessionDevice !== '' && isset($banned_devices[$sessionDevice])) {
        $device_banned = true;
    } elseif ($loginDevice !== '' && isset($banned_devices[$loginDevice])) {
        $device_banned = true;
        // Surface the banned device id so Unban targets the correct value.
        $deviceId = $loginDevice;
    } elseif (!empty($deviceId) && isset($banned_devices[$deviceId])) {
        $device_banned = true;
    }

    $ua = $login['user_agent'] ?? '';
    $device = $login['device_name'] ?? '';
    $buildHint = (is_string($mac) && function_exists('ipban_looks_like_android_build_id') && ipban_looks_like_android_build_id($mac))
        ? $mac
        : null;
    if (function_exists('ipban_resolve_device_name')) {
        $device = ipban_resolve_device_name($ua, $device, $buildHint);
    }

    return [
        'user_id' => (int) ($user['id'] ?? $user['user_id'] ?? 0),
        'unique_user_id' => (string) ($user['unique_user_id'] ?? ''),
        'username' => $user['username'] ?? '',
        'email' => $user['email'] ?? '',
        'country' => $user['country'] ?? '',
        'account_banned' => (int) ($user['account_banned'] ?? $user['is_banned'] ?? 0),
        'ip_address' => $ip,
        'mac_address' => $mac,
        'device_id' => $deviceId,
        'last_device_id' => $sessionDevice !== '' ? $sessionDevice : null,
        'login_device_id' => $loginDevice !== '' ? $loginDevice : null,
        'device_platform' => $login['device_platform'] ?? null,
        'device_name' => $device,
        'user_agent' => $ua,
        'last_login' => $login['logged_at'] ?? null,
        'ip_banned' => $ip_banned,
        'mac_banned' => $mac_banned,
        'device_banned' => $device_banned,
    ];
}

/**
 * Admin users table: latest login IP/MAC without a correlated subquery
 * (that query timed out and returned HTML, which broke the page JSON parse).
 */
function ipban_list_users_latest_ips($conn, string $search = '', bool $only_banned_ip = false, int $limit = 50, int $offset = 0): array
{
    ipban_ensure_tables($conn);
    $limit = max(1, min(200, $limit));
    $offset = max(0, $offset);
    $search = trim($search);
    [$banned_ips, $banned_macs, $banned_devices] = ipban_active_ban_sets($conn);

    $usersById = [];
    $fetchUsersByIds = static function (array $ids) use ($conn, &$usersById): void {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static function ($id) {
            return $id > 0;
        })));
        if ($ids === []) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));
        $sql = "
            SELECT id, unique_user_id, username, email, country, is_banned AS account_banned, last_device_id
            FROM users
            WHERE id IN ($placeholders)
               OR unique_user_id IN ($placeholders)
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            $sql = "
                SELECT id, unique_user_id, username, email, country, is_banned AS account_banned
                FROM users
                WHERE id IN ($placeholders)
            ";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                return;
            }
            $stmt->bind_param($types, ...$ids);
        } else {
            $all = array_merge($ids, $ids);
            $stmt->bind_param($types . $types, ...$all);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $usersById[(int) $row['id']] = $row;
            $unique = (int) ($row['unique_user_id'] ?? 0);
            if ($unique > 0) {
                $usersById[$unique] = $row;
            }
        }
        $stmt->close();
    };

    $rows = [];

    if ($search !== '' && ctype_digit($search)) {
        $uid = (int) $search;
        $stmt = $conn->prepare('
            SELECT id, unique_user_id, username, email, country, is_banned AS account_banned, last_device_id
            FROM users
            WHERE id = ? OR unique_user_id = ?
            LIMIT 20
        ');
        if (!$stmt) {
            $stmt = $conn->prepare('
                SELECT id, unique_user_id, username, email, country, is_banned AS account_banned
                FROM users
                WHERE id = ?
                LIMIT 20
            ');
            if ($stmt) {
                $stmt->bind_param('i', $uid);
            }
        } else {
            $stmt->bind_param('is', $uid, $search);
        }
        $found = [];
        if ($stmt) {
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $found[] = $row;
            }
            $stmt->close();
        }
        foreach ($found as $user) {
            $loginIds = [(int) $user['id'], (int) ($user['unique_user_id'] ?? 0)];
            $login = ipban_latest_login_for_user_ids($conn, $loginIds);
            $mapped = ipban_map_user_row($user, $login, $banned_ips, $banned_macs, $banned_devices);
            if ($only_banned_ip && !$mapped['ip_banned'] && !$mapped['mac_banned'] && !$mapped['device_banned']) {
                continue;
            }
            $rows[] = $mapped;
        }
        return [
            'total' => count($rows),
            'limit' => $limit,
            'offset' => $offset,
            'users' => $rows,
        ];
    }

    if ($search !== '') {
        $like = '%' . $search . '%';
        $matchedUserIds = [];

        $userStmt = $conn->prepare('
            SELECT id, unique_user_id, username, email, country, is_banned AS account_banned, last_device_id
            FROM users
            WHERE username LIKE ? OR email LIKE ?
            LIMIT 50
        ');
        if ($userStmt) {
            $userStmt->bind_param('ss', $like, $like);
            $userStmt->execute();
            $res = $userStmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $usersById[(int) $row['id']] = $row;
                $matchedUserIds[] = (int) $row['id'];
                $unique = (int) ($row['unique_user_id'] ?? 0);
                if ($unique > 0) {
                    $matchedUserIds[] = $unique;
                    $usersById[$unique] = $row;
                }
            }
            $userStmt->close();
        }

        $lipStmt = $conn->prepare('
            SELECT user_id, ip_address, mac_address, device_name, device_id, device_platform, user_agent, logged_at
            FROM user_login_ips
            WHERE ip_address LIKE ? OR mac_address LIKE ? OR device_id LIKE ?
            ORDER BY id DESC
            LIMIT 200
        ');
        $loginByUser = [];
        if ($lipStmt) {
            $lipStmt->bind_param('sss', $like, $like, $like);
            $lipStmt->execute();
            $res = $lipStmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $lid = (int) $row['user_id'];
                if ($lid > 0 && !isset($loginByUser[$lid])) {
                    $loginByUser[$lid] = $row;
                    $matchedUserIds[] = $lid;
                }
            }
            $lipStmt->close();
        }

        $fetchUsersByIds($matchedUserIds);

        $seen = [];
        foreach ($usersById as $user) {
            $uid = (int) $user['id'];
            if (isset($seen[$uid])) {
                continue;
            }
            $seen[$uid] = true;
            $loginIds = [$uid, (int) ($user['unique_user_id'] ?? 0)];
            $login = null;
            foreach ($loginIds as $lid) {
                if ($lid > 0 && isset($loginByUser[$lid])) {
                    $login = $loginByUser[$lid];
                    break;
                }
            }
            if ($login === null) {
                $login = ipban_latest_login_for_user_ids($conn, $loginIds);
            }
            $mapped = ipban_map_user_row($user, $login, $banned_ips, $banned_macs, $banned_devices);
            if ($only_banned_ip && !$mapped['ip_banned'] && !$mapped['mac_banned'] && !$mapped['device_banned']) {
                continue;
            }
            $rows[] = $mapped;
        }

        return [
            'total' => count($rows),
            'limit' => $limit,
            'offset' => $offset,
            'users' => array_slice($rows, 0, $limit),
        ];
    }

    if ($only_banned_ip && ($banned_ips !== [] || $banned_macs !== [] || $banned_devices !== [])) {
        $values = array_merge(array_keys($banned_ips), array_keys($banned_macs), array_keys($banned_devices));
        $values = array_slice($values, 0, 100);
        $placeholders = implode(',', array_fill(0, count($values), '?'));
        $types = str_repeat('s', count($values));
        $sql = "
            SELECT user_id, ip_address, mac_address, device_name, device_id, device_platform, user_agent, logged_at
            FROM user_login_ips
            WHERE ip_address IN ($placeholders) OR mac_address IN ($placeholders) OR device_id IN ($placeholders)
            ORDER BY id DESC
            LIMIT 400
        ";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $all = array_merge($values, $values, $values);
            $stmt->bind_param($types . $types . $types, ...$all);
            $stmt->execute();
            $res = $stmt->get_result();
            $loginByUser = [];
            $ids = [];
            while ($row = $res->fetch_assoc()) {
                $lid = (int) $row['user_id'];
                if ($lid > 0 && !isset($loginByUser[$lid])) {
                    $loginByUser[$lid] = $row;
                    $ids[] = $lid;
                }
            }
            $stmt->close();
            $fetchUsersByIds($ids);
            $seen = [];
            foreach ($loginByUser as $lid => $login) {
                $user = $usersById[$lid] ?? null;
                if (!$user) {
                    continue;
                }
                $uid = (int) $user['id'];
                if (isset($seen[$uid])) {
                    continue;
                }
                $seen[$uid] = true;
                $mapped = ipban_map_user_row($user, $login, $banned_ips, $banned_macs, $banned_devices);
                if (!$mapped['ip_banned'] && !$mapped['mac_banned'] && !$mapped['device_banned']) {
                    continue;
                }
                $rows[] = $mapped;
                if (count($rows) >= $limit) {
                    break;
                }
            }

            // Also include users whose session last_device_id is banned
            // (may differ from latest login row shown in user_login_ips).
            if (count($rows) < $limit && $banned_devices !== []) {
                $devs = array_keys($banned_devices);
                $devs = array_slice($devs, 0, 100);
                $ph = implode(',', array_fill(0, count($devs), '?'));
                $t = str_repeat('s', count($devs));
                $lst = $conn->prepare(
                    "SELECT id, unique_user_id, username, email, country, is_banned AS account_banned, last_device_id
                     FROM users WHERE last_device_id IN ($ph) LIMIT 200"
                );
                if ($lst) {
                    $lst->bind_param($t, ...$devs);
                    $lst->execute();
                    $res = $lst->get_result();
                    while ($user = $res->fetch_assoc()) {
                        $uid = (int) $user['id'];
                        if (isset($seen[$uid])) {
                            continue;
                        }
                        $seen[$uid] = true;
                        $login = ipban_latest_login_for_user_ids($conn, [$uid, (int) ($user['unique_user_id'] ?? 0)]);
                        $mapped = ipban_map_user_row($user, $login, $banned_ips, $banned_macs, $banned_devices);
                        if (!$mapped['device_banned'] && !$mapped['ip_banned'] && !$mapped['mac_banned']) {
                            continue;
                        }
                        $rows[] = $mapped;
                        if (count($rows) >= $limit) {
                            break;
                        }
                    }
                    $lst->close();
                }
            }
        }
        return [
            'total' => count($rows),
            'limit' => $limit,
            'offset' => $offset,
            'users' => $rows,
        ];
    }

    $scanLimit = max($limit * 8, 400);
    $stmt = $conn->prepare('
        SELECT user_id, ip_address, mac_address, device_name, device_id, device_platform, user_agent, logged_at
        FROM user_login_ips
        ORDER BY id DESC
        LIMIT ?
    ');
    if (!$stmt) {
        return ['total' => 0, 'limit' => $limit, 'offset' => $offset, 'users' => []];
    }
    $stmt->bind_param('i', $scanLimit);
    $stmt->execute();
    $res = $stmt->get_result();
    $logins = [];
    $ids = [];
    while ($row = $res->fetch_assoc()) {
        $lid = (int) $row['user_id'];
        if ($lid <= 0 || isset($logins[$lid])) {
            continue;
        }
        $logins[$lid] = $row;
        $ids[] = $lid;
    }
    $stmt->close();

    $fetchUsersByIds($ids);
    $seen = [];
    foreach ($logins as $lid => $login) {
        $user = $usersById[$lid] ?? null;
        if (!$user) {
            continue;
        }
        $uid = (int) $user['id'];
        if (isset($seen[$uid])) {
            continue;
        }
        $seen[$uid] = true;
        $mapped = ipban_map_user_row($user, $login, $banned_ips, $banned_macs, $banned_devices);
        $rows[] = $mapped;
        if (count($rows) >= $limit) {
            break;
        }
    }

    return [
        'total' => count($rows),
        'limit' => $limit,
        'offset' => $offset,
        'users' => $rows,
    ];
}
