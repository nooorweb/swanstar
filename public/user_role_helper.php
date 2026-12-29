<?php
/**
 * App user roles + PNG banners for Flutter.
 */

if (!function_exists('user_role_origin')) {
    function user_role_origin(): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? '';
        return ($host !== '') ? ($scheme . '://' . $host) : '';
    }
}

if (!function_exists('user_role_abs_url')) {
    function user_role_abs_url(?string $path): ?string
    {
        $path = trim(str_replace('\\', '/', (string) $path));
        if ($path === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        $base = user_role_origin();
        if ($base === '') {
            return $path;
        }
        return $base . '/' . ltrim($path, '/');
    }
}

if (!function_exists('user_role_ensure_schema')) {
    function user_role_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $conn->query("
            CREATE TABLE IF NOT EXISTS roles (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $conn->query("
            CREATE TABLE IF NOT EXISTS role_assets (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                role_id INT UNSIGNED NOT NULL,
                asset_type VARCHAR(32) NOT NULL,
                asset_url VARCHAR(512) NOT NULL,
                INDEX idx_role_type (role_id, asset_type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $conn->query("
            CREATE TABLE IF NOT EXISTS user_roles (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                user_id BIGINT UNSIGNED NOT NULL,
                role_id INT UNSIGNED NOT NULL,
                UNIQUE KEY uniq_user_role (user_id, role_id),
                INDEX idx_user_roles_user (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

if (!function_exists('user_role_pick_png')) {
    function user_role_pick_png(array $row): ?string
    {
        // 1. If explicit png_url exists, return it
        $png = trim((string) ($row['png_url'] ?? ''));
        if ($png !== '') {
            return $png;
        }
        // 2. For tag UI, prefer tag_url (the horizontal tag asset) before circular badge_url
        foreach (['tag_url', 'badge_url', 'frame_url'] as $key) {
            $v = trim((string) ($row[$key] ?? ''));
            if ($v !== '') {
                return $v;
            }
        }
        return null;
    }
}

if (!function_exists('user_role_format_row')) {
    function user_role_format_row(array $row): array
    {
        $png = user_role_pick_png($row);
        $name = (string) ($row['name'] ?? '');
        $id = (int) ($row['role_id'] ?? $row['id'] ?? 0);
        $pngAbs = user_role_abs_url($row['png_url'] ?? null);
        $badgeAbs = user_role_abs_url($row['badge_url'] ?? null);
        $frameAbs = user_role_abs_url($row['frame_url'] ?? null);
        $tagAbs = user_role_abs_url($row['tag_url'] ?? null);
        $assets = [];
        foreach (['png' => $pngAbs, 'badge' => $badgeAbs, 'frame' => $frameAbs, 'tag' => $tagAbs] as $type => $url) {
            if ($url) {
                $assets[] = ['asset_type' => $type, 'asset_url' => $url];
            }
        }
        // role_png should strictly be a PNG or null, matching Android app specs
        $rolePng = $pngAbs;
        if (!$rolePng && $png && preg_match('~\.png(\?.*)?$~i', $png)) {
            $rolePng = user_role_abs_url($png);
        }
        // role_image_url provides the preferred image: png ribbon first, then horizontal tag, then badge
        $roleImage = $pngAbs ?: ($tagAbs ?: ($badgeAbs ?: user_role_abs_url($png)));
        return [
            'id' => $id,
            'role_id' => $id,
            'name' => $name,
            'role_name' => $name,
            'png_url' => $pngAbs,
            'badge_url' => $badgeAbs,
            'frame_url' => $frameAbs,
            'tag_url' => $tagAbs,
            'role_image_url' => $roleImage,
            'role_png' => $rolePng,
            'assets' => $assets,
        ];
    }
}

if (!function_exists('user_role_asset_select_sql')) {
    function user_role_asset_select_sql(string $roleAlias = 'r'): string
    {
        return "
            (SELECT asset_url FROM role_assets WHERE role_id = {$roleAlias}.id AND asset_type = 'png' LIMIT 1) AS png_url,
            (SELECT asset_url FROM role_assets WHERE role_id = {$roleAlias}.id AND asset_type = 'badge' LIMIT 1) AS badge_url,
            (SELECT asset_url FROM role_assets WHERE role_id = {$roleAlias}.id AND asset_type = 'frame' LIMIT 1) AS frame_url,
            (SELECT asset_url FROM role_assets WHERE role_id = {$roleAlias}.id AND asset_type = 'tag' LIMIT 1) AS tag_url
        ";
    }
}

if (!function_exists('user_role_fetch_for_user')) {
    function user_role_fetch_for_user(mysqli $conn, int $userId): array
    {
        user_role_ensure_schema($conn);
        if ($userId <= 0) {
            return [];
        }
        $sql = "
            SELECT ur.role_id, r.id, r.name, " . user_role_asset_select_sql('r') . "
            FROM user_roles ur
            INNER JOIN roles r ON r.id = ur.role_id
            WHERE ur.user_id = ?
            ORDER BY ur.id DESC
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        $out = [];
        while ($row = $res->fetch_assoc()) {
            $out[] = user_role_format_row($row);
        }
        $stmt->close();
        return $out;
    }
}

if (!function_exists('user_role_attach_to_user')) {
    function user_role_attach_to_user(mysqli $conn, array &$user): void
    {
        $uid = (int) ($user['id'] ?? 0);
        $roles = user_role_fetch_for_user($conn, $uid);
        $user['roles'] = $roles;
        $primary = $roles[0] ?? null;
        $user['role_name'] = $primary['name'] ?? null;
        $user['role_image_url'] = $primary['role_image_url'] ?? null;
        $user['role_png'] = $primary['role_png'] ?? null;
        $user['assigned_roles'] = $roles ? implode(', ', array_column($roles, 'name')) : '-';
    }
}

if (!function_exists('user_role_fields_for_user')) {
    function user_role_fields_for_user(mysqli $conn, int $userId): array
    {
        $tmp = ['id' => $userId];
        user_role_attach_to_user($conn, $tmp);
        return [
            'roles' => $tmp['roles'],
            'role_name' => $tmp['role_name'],
            'role_image_url' => $tmp['role_image_url'],
            'role_png' => $tmp['role_png'],
        ];
    }
}

if (!function_exists('user_role_seed_default_pngs')) {
    function user_role_seed_default_pngs(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        user_role_ensure_schema($conn);
        $map = [
            'Super Admin' => 'uploads/roles/role_super_admin.png',
            'Country Head' => 'uploads/roles/role_country_head.png',
            'Country Head Manager' => 'uploads/roles/role_country_head_manager.png',
            'Manager' => 'uploads/roles/role_manager.png',
            'Assistant Manager' => 'uploads/roles/role_assistant_manager.png',
        ];
        $base = __DIR__;
        foreach ($map as $name => $rel) {
            $full = $base . '/' . $rel;
            if (!is_file($full)) {
                continue;
            }
            $stmt = $conn->prepare('SELECT id FROM roles WHERE name = ? LIMIT 1');
            $stmt->bind_param('s', $name);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                $rid = (int) $row['id'];
            } else {
                $ins = $conn->prepare('INSERT INTO roles (name) VALUES (?)');
                $ins->bind_param('s', $name);
                $ins->execute();
                $rid = (int) $ins->insert_id;
                $ins->close();
            }
            if ($rid <= 0) {
                continue;
            }
            foreach (['png', 'badge'] as $type) {
                $chk = $conn->prepare('SELECT id FROM role_assets WHERE role_id = ? AND asset_type = ? LIMIT 1');
                $chk->bind_param('is', $rid, $type);
                $chk->execute();
                $exists = $chk->get_result()->fetch_assoc();
                $chk->close();
                if ($exists) {
                    continue;
                }
                $insA = $conn->prepare('INSERT INTO role_assets (role_id, asset_type, asset_url) VALUES (?, ?, ?)');
                $insA->bind_param('iss', $rid, $type, $rel);
                $insA->execute();
                $insA->close();
            }
        }
    }
}
