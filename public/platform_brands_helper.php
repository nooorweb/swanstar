<?php
/**
 * Multi-app brand DB access — Sukoon, Drozly/Oniza, Kingstar.
 */
declare(strict_types=1);

if (!function_exists('platform_brands_catalog')) {
    /**
     * @return array<string,array{key:string,label:string,host:string,config_paths:array<int,string>}>
     */
    function platform_brands_catalog(): array
    {
        $public = __DIR__;
        return [
            'swanstar' => [
                'key' => 'swanstar',
                'label' => 'Swan Star',
                'host' => 'swanstarvoice.online',
                'config_paths' => [
                    $public . '/config.php',
                    '/var/www/swanstar/public/config.php',
                ],
            ],
        ];
    }
}

if (!function_exists('platform_parse_php_db_vars')) {
    /**
     * @return array{host?:string,user?:string,pass?:string,db?:string}
     */
    function platform_parse_php_db_vars(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }
        $code = (string) file_get_contents($file);
        $out = [];
        foreach (['host', 'user', 'pass', 'db'] as $key) {
            if (preg_match('/\$' . $key . '\s*=\s*([\'"])(.*?)\1/s', $code, $m)) {
                $out[$key] = $m[2];
            }
        }
        return $out;
    }
}

if (!function_exists('platform_brand_db_credentials')) {
    /**
     * @return array{host:string,user:string,pass:string,db:string}|null
     */
    function platform_brand_db_credentials(string $brand): ?array
    {
        $catalog = platform_brands_catalog();
        if (!isset($catalog[$brand])) {
            return null;
        }

        $vars = [];
        foreach ($catalog[$brand]['config_paths'] as $path) {
            if (!is_file($path)) {
                continue;
            }
            $vars = array_merge($vars, platform_parse_php_db_vars($path));
            $local = dirname($path) . '/config.local.php';
            if (is_file($local)) {
                $vars = array_merge($vars, platform_parse_php_db_vars($local));
            }
            if (!empty($vars['db'])) {
                break;
            }
        }

        if (empty($vars['db']) || empty($vars['host'])) {
            return null;
        }

        return [
            'host' => (string) $vars['host'],
            'user' => (string) ($vars['user'] ?? ''),
            'pass' => (string) ($vars['pass'] ?? ''),
            'db' => (string) $vars['db'],
        ];
    }
}

if (!function_exists('platform_brand_connect')) {
    function platform_brand_connect(string $brand): ?mysqli
    {
        static $pool = [];
        if (isset($pool[$brand]) && $pool[$brand] instanceof mysqli) {
            return $pool[$brand];
        }

        $cfg = platform_brand_db_credentials($brand);
        if ($cfg === null) {
            return null;
        }

        if (!function_exists('db_connect')) {
            require_once __DIR__ . '/db_connection_helper.php';
        }

        try {
            $pool[$brand] = db_connect($cfg['host'], $cfg['user'], $cfg['pass'], $cfg['db']);
            return $pool[$brand];
        } catch (Throwable $e) {
            error_log('platform_brand_connect(' . $brand . '): ' . $e->getMessage());
            return null;
        }
    }
}

if (!function_exists('platform_brand_status')) {
    /**
     * @return array{key:string,label:string,host:string,connected:bool,db?:string,error?:string}
     */
    function platform_brand_status(string $brand): array
    {
        $catalog = platform_brands_catalog()[$brand] ?? null;
        if ($catalog === null) {
            return ['key' => $brand, 'label' => $brand, 'host' => '', 'connected' => false, 'error' => 'Unknown brand'];
        }

        $cfg = platform_brand_db_credentials($brand);
        if ($cfg === null) {
            return [
                'key' => $catalog['key'],
                'label' => $catalog['label'],
                'host' => $catalog['host'],
                'connected' => false,
                'error' => 'Config not found',
            ];
        }

        $conn = platform_brand_connect($brand);
        if (!$conn instanceof mysqli) {
            return [
                'key' => $catalog['key'],
                'label' => $catalog['label'],
                'host' => $catalog['host'],
                'connected' => false,
                'db' => $cfg['db'],
                'error' => 'DB connection failed',
            ];
        }

        return [
            'key' => $catalog['key'],
            'label' => $catalog['label'],
            'host' => $catalog['host'],
            'connected' => true,
            'db' => $cfg['db'],
        ];
    }
}

if (!function_exists('platform_brand_list_admins')) {
    /**
     * @return array<int,array<string,mixed>>
     */
    function platform_brand_list_admins(mysqli $conn): array
    {
        $hasActive = false;
        $col = @$conn->query("SHOW COLUMNS FROM admins LIKE 'is_active'");
        if ($col && $col->num_rows > 0) {
            $hasActive = true;
        }

        $sql = $hasActive
            ? 'SELECT id, username, role, country, is_active, created_at FROM admins ORDER BY id ASC'
            : 'SELECT id, username, role, country, 1 AS is_active, created_at FROM admins ORDER BY id ASC';

        $res = $conn->query($sql);
        if (!$res) {
            return [];
        }

        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $rows[] = [
                'id' => (int) $row['id'],
                'username' => (string) ($row['username'] ?? ''),
                'role' => (string) ($row['role'] ?? ''),
                'country' => (string) ($row['country'] ?? ''),
                'is_active' => (int) ($row['is_active'] ?? 1),
                'created_at' => (string) ($row['created_at'] ?? ''),
            ];
        }
        return $rows;
    }
}

if (!function_exists('platform_brand_change_admin_password')) {
    /**
     * @return array{ok:bool,message:string}
     */
    function platform_brand_change_admin_password(mysqli $conn, int $adminId, string $newPassword): array
    {
        if ($adminId <= 0) {
            return ['ok' => false, 'message' => 'Invalid admin id'];
        }
        if (strlen($newPassword) < 8) {
            return ['ok' => false, 'message' => 'Password must be at least 8 characters'];
        }

        $stmt = $conn->prepare('SELECT id, username FROM admins WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Database error'];
        }
        $stmt->bind_param('i', $adminId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            return ['ok' => false, 'message' => 'Admin not found'];
        }

        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        $hasUpdated = false;
        $col = @$conn->query("SHOW COLUMNS FROM admins LIKE 'updated_at'");
        if ($col && $col->num_rows > 0) {
            $hasUpdated = true;
        }
        $sql = $hasUpdated
            ? 'UPDATE admins SET password = ?, updated_at = NOW() WHERE id = ?'
            : 'UPDATE admins SET password = ? WHERE id = ?';
        $upd = $conn->prepare($sql);
        if (!$upd) {
            return ['ok' => false, 'message' => 'Failed to prepare update'];
        }
        $upd->bind_param('si', $hash, $adminId);
        $ok = $upd->execute();
        $upd->close();

        if (!$ok) {
            return ['ok' => false, 'message' => 'Failed to update password'];
        }

        return [
            'ok' => true,
            'message' => 'Password updated for ' . ($row['username'] ?? ('admin #' . $adminId)),
        ];
    }
}
