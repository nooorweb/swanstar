<?php
/**
 * user_tags & tags catalog helpers.
 * Handles database schema migration, catalog lookups, file uploads, and canonical URLs.
 */

if (!function_exists('user_tag_ensure_image_column')) {
    function user_tag_ensure_image_column(mysqli $conn): void
    {
        user_tag_ensure_schema($conn);
    }
}

if (!function_exists('user_tag_ensure_schema')) {
    function user_tag_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        // 1. Ensure user_tags.tag_image column exists
        $col = $conn->query("SHOW COLUMNS FROM user_tags LIKE 'tag_image'");
        if (!$col || $col->num_rows === 0) {
            @$conn->query("ALTER TABLE user_tags ADD COLUMN tag_image VARCHAR(500) NULL DEFAULT NULL");
        }

        // 2. Ensure tags catalog table exists
        $tableCheck = $conn->query("SHOW TABLES LIKE 'tags'");
        if (!$tableCheck || $tableCheck->num_rows === 0) {
            $createSql = "CREATE TABLE IF NOT EXISTS `tags` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `tag_name` VARCHAR(100) NOT NULL,
                `tag_image` VARCHAR(500) DEFAULT NULL,
                `tag_color` VARCHAR(30) DEFAULT '#4EA5DE',
                `display_order` INT NOT NULL DEFAULT 0,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_tag_name` (`tag_name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
            @$conn->query($createSql);
        }

        // 3. Seed default official tags if catalog is empty
        user_tag_seed_default_tags($conn);
    }
}

if (!function_exists('user_tag_seed_default_tags')) {
    function user_tag_seed_default_tags(mysqli $conn): void
    {
        $chk = $conn->query("SELECT COUNT(*) AS cnt FROM `tags`");
        $cnt = 0;
        if ($chk && ($row = $chk->fetch_assoc())) {
            $cnt = (int) ($row['cnt'] ?? 0);
        }
        if ($cnt > 0) {
            return;
        }

        $defaults = [
            ['tag_name' => 'Admin', 'tag_image' => 'uploads/user_tags/tag_Admin_1794989260_0efd6c.png', 'order' => 1],
            ['tag_name' => 'Agency', 'tag_image' => 'uploads/user_tags/tag_Agency_1794989358_ef10b6.png', 'order' => 2],
            ['tag_name' => 'Assistant', 'tag_image' => 'uploads/user_tags/tag_Assistant_1794989385_4e5c51.png', 'order' => 3],
            ['tag_name' => 'Bd', 'tag_image' => 'uploads/user_tags/tag_Bd_1794989407_1cb241.png', 'order' => 4],
            ['tag_name' => 'Bd leader', 'tag_image' => 'uploads/user_tags/tag_Bd_leader_1794989502_9089a8.png', 'order' => 5],
            ['tag_name' => 'Coin seller', 'tag_image' => 'uploads/user_tags/tag_Coin_seller_1794989473_08d2a0.png', 'order' => 6],
            ['tag_name' => 'Cs', 'tag_image' => 'uploads/user_tags/tag_Cs_1794989445_b28a09.png', 'order' => 7],
            ['tag_name' => 'Global coin seller', 'tag_image' => 'uploads/user_tags/tag_Global_coin_seller_1794991053_448467.png', 'order' => 8],
            ['tag_name' => 'Host', 'tag_image' => 'uploads/user_tags/tag_Host_1794989426_5ce7a2.png', 'order' => 9],
            ['tag_name' => 'Love Star', 'tag_image' => 'uploads/user_tags/tag_Love_Star_1794990604_6d36c4.png', 'order' => 10],
            ['tag_name' => 'Swan Star', 'tag_image' => 'uploads/user_tags/tag_Love_Star_1794990604_6d36c4.png', 'order' => 11],
            ['tag_name' => 'Flex Star', 'tag_image' => 'uploads/user_tags/tag_Love_Star_1794990604_6d36c4.png', 'order' => 12],
            ['tag_name' => 'Fairy Star', 'tag_image' => 'uploads/user_tags/tag_Love_Star_1794990604_6d36c4.png', 'order' => 13],
            ['tag_name' => 'Manger', 'tag_image' => 'uploads/user_tags/tag_Manger_1794989731_2a0c6b.png', 'order' => 14],
            ['tag_name' => 'Official', 'tag_image' => 'uploads/user_tags/tag_Official_1794990575_a13d4e.png', 'order' => 15],
            ['tag_name' => 'South Asia manager', 'tag_image' => 'uploads/user_tags/tag_South_Asia_manager_1794990552_8a45ae.png', 'order' => 16],
            ['tag_name' => 'Super ADmin', 'tag_image' => 'uploads/user_tags/tag_Super_ADmin_1794989559_06d29e.png', 'order' => 17],
            ['tag_name' => 'Super seller', 'tag_image' => 'uploads/user_tags/tag_Super_seller_1794989586_34f8f0.png', 'order' => 18],
        ];

        $stmt = $conn->prepare("INSERT INTO `tags` (`tag_name`, `tag_image`, `tag_color`, `display_order`) VALUES (?, ?, '#4EA5DE', ?) ON DUPLICATE KEY UPDATE `tag_image` = VALUES(`tag_image`)");
        if ($stmt) {
            foreach ($defaults as $d) {
                $name = $d['tag_name'];
                $img = $d['tag_image'];
                $ord = (int) $d['order'];
                $stmt->bind_param("ssi", $name, $img, $ord);
                @$stmt->execute();
            }
            $stmt->close();
        }
    }
}

if (!function_exists('user_tag_get_catalog')) {
    /** @return array<int, array> */
    function user_tag_get_catalog(mysqli $conn): array
    {
        user_tag_ensure_schema($conn);
        $res = $conn->query("SELECT id, tag_name, tag_image, tag_color, display_order FROM `tags` ORDER BY display_order ASC, id ASC");
        $out = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $image = user_tag_public_url($row['tag_image'] ?? '');
                $out[] = [
                    'id' => (int) $row['id'],
                    'tag_name' => (string) $row['tag_name'],
                    'tag_image' => (string) ($row['tag_image'] ?? ''),
                    'image_url' => $image,
                    'tag_color' => (string) ($row['tag_color'] ?: '#4EA5DE'),
                    'display_order' => (int) ($row['display_order'] ?? 0),
                ];
            }
        }
        return $out;
    }
}

if (!function_exists('user_tag_get_default_image')) {
    function user_tag_get_default_image(mysqli $conn, string $tagName): string
    {
        $raw = trim($tagName);
        if ($raw === '') {
            return '';
        }
        user_tag_ensure_schema($conn);

        $norm = strtolower((string) preg_replace('/[_\-\s]+/', ' ', $raw));

        // 1. Direct match in `tags` catalog
        $stmt = $conn->prepare("SELECT tag_image FROM `tags` WHERE LOWER(TRIM(tag_name)) = ? OR LOWER(REPLACE(REPLACE(tag_name, '_', ' '), '-', ' ')) = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("ss", $norm, $norm);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row && !empty($row['tag_image'])) {
                return (string) $row['tag_image'];
            }
        }

        // 2. Official Badge alias mapping
        $aliases = [
            'super admin' => 'uploads/user_tags/tag_Super_ADmin_1794989559_06d29e.png',
            'admin' => 'uploads/user_tags/tag_Admin_1794989260_0efd6c.png',
            'agency' => 'uploads/user_tags/tag_Agency_1794989358_ef10b6.png',
            'agency owner' => 'uploads/user_tags/tag_Agency_1794989358_ef10b6.png',
            'super agency' => 'uploads/user_tags/tag_Agency_1794989358_ef10b6.png',
            'top1 agency owner' => 'uploads/user_tags/tag_Agency_1794989358_ef10b6.png',
            'top2 agency owner' => 'uploads/user_tags/tag_Agency_1794989358_ef10b6.png',
            'top 1 agency owner' => 'uploads/user_tags/tag_Agency_1794989358_ef10b6.png',
            'top 2 agency owner' => 'uploads/user_tags/tag_Agency_1794989358_ef10b6.png',
            'assistant' => 'uploads/user_tags/tag_Assistant_1794989385_4e5c51.png',
            'assistant manager' => 'uploads/user_tags/tag_Assistant_1794989385_4e5c51.png',
            'bd' => 'uploads/user_tags/tag_Bd_1794989407_1cb241.png',
            'bd admin' => 'uploads/user_tags/tag_Bd_1794989407_1cb241.png',
            'bd leader' => 'uploads/user_tags/tag_Bd_leader_1794989502_9089a8.png',
            'coin seller' => 'uploads/user_tags/tag_Coin_seller_1794989473_08d2a0.png',
            'coins seller' => 'uploads/user_tags/tag_Coin_seller_1794989473_08d2a0.png',
            'official coin seller' => 'uploads/user_tags/tag_Coin_seller_1794989473_08d2a0.png',
            'official coins seller' => 'uploads/user_tags/tag_Coin_seller_1794989473_08d2a0.png',
            'super coins seller' => 'uploads/user_tags/tag_Super_coins_seller_1795009788_a32881.png',
            'super seller' => 'uploads/user_tags/tag_Super_seller_1794989586_34f8f0.png',
            'marchant coin seller' => 'uploads/user_tags/tag_Marchant_Coin_seller_1795419229_795880.png',
            'merchant coin seller' => 'uploads/user_tags/tag_Merchant_coin_seller_1795194083_e2e76a.png',
            'cs' => 'uploads/user_tags/tag_Cs_1794989445_b28a09.png',
            'official cs' => 'uploads/user_tags/tag_Cs_1794989445_b28a09.png',
            'global coin seller' => 'uploads/user_tags/tag_Global_coin_seller_1795009883_146d5c.png',
            'host' => 'uploads/user_tags/tag_Host_1794989426_5ce7a2.png',
            'senior host' => 'uploads/user_tags/tag_Host_1794989426_5ce7a2.png',
            'super host' => 'uploads/user_tags/tag_Host_1794989426_5ce7a2.png',
            'official host' => 'uploads/user_tags/tag_Host_1794989426_5ce7a2.png',
            'love star' => 'uploads/user_tags/tag_Love_Star_1794990604_6d36c4.png',
            'big star' => 'uploads/user_tags/tag_Love_Star_1794990604_6d36c4.png',
            'flex star' => 'uploads/user_tags/tag_Love_Star_1794990604_6d36c4.png',
            'fairy star' => 'uploads/user_tags/tag_Love_Star_1794990604_6d36c4.png',
            'star owner' => 'uploads/user_tags/tag_Love_Star_1794990604_6d36c4.png',
            'ceo big star' => 'uploads/user_tags/tag_CEO_Fairy_1795202853_05ff8d.png',
            'manger' => 'uploads/user_tags/tag_Manger_1794989731_2a0c6b.png',
            'manager' => 'uploads/user_tags/tag_Manger_1794989731_2a0c6b.png',
            'pakistan manager' => 'uploads/user_tags/tag_Manger_1794989731_2a0c6b.png',
            'india manager' => 'uploads/user_tags/tag_Manger_1794989731_2a0c6b.png',
            'gulf manager' => 'uploads/user_tags/tag_Manger_1794989731_2a0c6b.png',
            'assistant aliif' => 'uploads/user_tags/tag_Assistant_Aliif_1795194153_bf70f1.png',
            'assistant manager rana' => 'uploads/user_tags/tag_Assistant_manager_Rana_1795194199_905256.png',
            'pakistan assistant manager ali' => 'uploads/user_tags/tag_Pakistan_assistant_manager_Ali_1795194232_ed2f11.png',
            'pakistan assistant manager mr' => 'uploads/user_tags/tag_Pakistan_assistant_manager_mr_1795194262_4f2d49.png',
            'official' => 'uploads/user_tags/tag_Official_1794990575_a13d4e.png',
            'global official' => 'uploads/user_tags/tag_Official_1794990575_a13d4e.png',
            'pakistan country head' => 'uploads/user_tags/tag_Official_1794990575_a13d4e.png',
            'pakistan head' => 'uploads/user_tags/tag_Official_1794990575_a13d4e.png',
            'south asia manager' => 'uploads/user_tags/tag_South_Asia_manager_1794990552_8a45ae.png',
            'super seller' => 'uploads/user_tags/tag_Super_seller_1794989586_34f8f0.png',
        ];

        if (isset($aliases[$norm])) {
            return $aliases[$norm];
        }

        // 3. Fallback: check most recent user_tags assignment with an image
        $stmt2 = $conn->prepare("SELECT tag_image FROM `user_tags` WHERE (LOWER(TRIM(tag_name)) = ? OR LOWER(REPLACE(REPLACE(tag_name, '_', ' '), '-', ' ')) = ?) AND tag_image IS NOT NULL AND tag_image != '' ORDER BY id DESC LIMIT 1");
        if ($stmt2) {
            $stmt2->bind_param("ss", $norm, $norm);
            $stmt2->execute();
            $row2 = $stmt2->get_result()->fetch_assoc();
            $stmt2->close();
            if ($row2 && !empty($row2['tag_image'])) {
                return (string) $row2['tag_image'];
            }
        }

        return '';
    }
}

if (!function_exists('user_tag_assign')) {
    /** Give a catalog tag once. Safe to call again. */
    function user_tag_assign(mysqli $conn, int $userId, string $tagName, string $fallbackImage = ''): bool
    {
        $userId = (int) $userId;
        $tagName = trim($tagName);
        if ($userId <= 0 || $tagName === '') {
            return false;
        }
        if (function_exists('user_tag_ensure_schema')) {
            user_tag_ensure_schema($conn);
        } elseif (function_exists('user_tag_ensure_image_column')) {
            user_tag_ensure_image_column($conn);
        }

        $image = trim($fallbackImage);
        if ($image === '' && function_exists('user_tag_resolve_image_for_role')) {
            $image = user_tag_resolve_image_for_role($conn, $tagName);
        } elseif ($image === '' && function_exists('user_tag_get_default_image')) {
            $image = user_tag_get_default_image($conn, $tagName);
        }

        $matchNames = function_exists('user_tag_staff_role_match_names')
            ? user_tag_staff_role_match_names($tagName)
            : [strtolower($tagName)];
        $placeholders = implode(',', array_fill(0, count($matchNames), '?'));
        $check = $conn->prepare(
            "SELECT id, tag_image FROM user_tags WHERE user_id = ? AND LOWER(TRIM(tag_name)) IN ($placeholders) LIMIT 1"
        );
        if (!$check) {
            return false;
        }
        $types = 'i' . str_repeat('s', count($matchNames));
        $params = array_merge([$userId], $matchNames);
        $check->bind_param($types, ...$params);
        $check->execute();
        $existing = $check->get_result()->fetch_assoc();
        $check->close();
        if ($existing) {
            if ($image !== '' && trim((string) ($existing['tag_image'] ?? '')) === '') {
                $upd = $conn->prepare('UPDATE user_tags SET tag_image = ? WHERE id = ? LIMIT 1');
                if ($upd) {
                    $eid = (int) $existing['id'];
                    $upd->bind_param('si', $image, $eid);
                    @$upd->execute();
                    $upd->close();
                }
            }
            return true;
        }
        if ($image !== '') {
            $ins = $conn->prepare('INSERT INTO user_tags (user_id, tag_name, tag_image) VALUES (?, ?, ?)');
            if (!$ins) {
                return false;
            }
            $ins->bind_param('iss', $userId, $tagName, $image);
        } else {
            $ins = $conn->prepare('INSERT INTO user_tags (user_id, tag_name) VALUES (?, ?)');
            if (!$ins) {
                return false;
            }
            $ins->bind_param('is', $userId, $tagName);
        }
        $ok = $ins->execute();
        $ins->close();
        return $ok;
    }
}

if (!function_exists('user_tag_upsert_catalog_tag')) {
    function user_tag_upsert_catalog_tag(mysqli $conn, string $tagName, ?string $imagePath = null, ?string $color = null): bool
    {
        $tagName = trim($tagName);
        if ($tagName === '') {
            return false;
        }
        user_tag_ensure_schema($conn);
        $color = $color ?: '#4EA5DE';

        if ($imagePath !== null && $imagePath !== '') {
            $stmt = $conn->prepare("INSERT INTO `tags` (`tag_name`, `tag_image`, `tag_color`) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE `tag_image` = VALUES(`tag_image`), `tag_color` = VALUES(`tag_color`)");
            if ($stmt) {
                $stmt->bind_param("sss", $tagName, $imagePath, $color);
                $ok = $stmt->execute();
                $stmt->close();
                return $ok;
            }
        } else {
            $stmt = $conn->prepare("INSERT INTO `tags` (`tag_name`, `tag_color`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `tag_color` = VALUES(`tag_color`)");
            if ($stmt) {
                $stmt->bind_param("ss", $tagName, $color);
                $ok = $stmt->execute();
                $stmt->close();
                return $ok;
            }
        }
        return false;
    }
}

if (!function_exists('user_tag_public_url')) {
    function user_tag_public_url(?string $path): string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return '';
        }
        if (preg_match('~^https?://~i', $path)) {
            return $path;
        }
        if (function_exists('mobile_absolutize_url')) {
            return mobile_absolutize_url($path);
        }
        if (function_exists('lovestar_canonical_url')) {
            return lovestar_canonical_url($path);
        }

        // Dynamic base URL detection
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if ($host !== '') {
            $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
            return $proto . $host . '/' . ltrim($path, '/');
        }

        // Default domain fallback
        return 'https://swanstarvoice.online/' . ltrim($path, '/');
    }
}

if (!function_exists('user_tag_save_upload')) {
    function user_tag_save_upload(string $tagName, ?array $file): string
    {
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return '';
        }
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            return '';
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_file($tmp)) {
            return '';
        }
        $orig = (string) ($file['name'] ?? 'tag.png');
        $ext = strtolower((string) pathinfo($orig, PATHINFO_EXTENSION));
        if (!in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'svga'], true)) {
            $ext = 'png';
        }
        $dirs = [
            __DIR__ . '/uploads/user_tags',
            dirname(__DIR__) . '/uploads/user_tags',
        ];
        $dir = '';
        foreach ($dirs as $candidate) {
            if (!is_dir($candidate)) {
                @mkdir($candidate, 0777, true);
            }
            if (is_dir($candidate) && is_writable($candidate)) {
                $dir = $candidate;
                break;
            }
        }
        if ($dir === '') {
            return '';
        }
        $safe = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $tagName);
        $safe = substr((string) $safe, 0, 40);
        if ($safe === '') {
            $safe = 'tag';
        }
        $fn = 'tag_' . $safe . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
        $dest = $dir . '/' . $fn;
        $moved = false;
        if (is_uploaded_file($tmp)) {
            $moved = @move_uploaded_file($tmp, $dest);
        }
        if (!$moved) {
            $moved = @copy($tmp, $dest);
        }
        if (!$moved || !is_file($dest)) {
            return '';
        }
        @chmod($dest, 0644);
        return 'uploads/user_tags/' . $fn;
    }
}

if (!function_exists('user_tag_resolve_user_id')) {
    function user_tag_resolve_user_id(mysqli $conn, $ref): int
    {
        $raw = trim((string) $ref);
        if ($raw === '') {
            return 0;
        }
        if (ctype_digit($raw)) {
            $id = (int) $raw;
            $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? OR CAST(unique_user_id AS CHAR) = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('is', $id, $raw);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    return (int) $row['id'];
                }
            }
            return $id;
        }
        $stmt = $conn->prepare('SELECT id FROM users WHERE unique_user_id = ? OR username = ? LIMIT 1');
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('ss', $raw, $raw);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? (int) $row['id'] : 0;
    }
}

if (!function_exists('user_tag_files_by_name')) {
    /** @return array<string, array> */
    function user_tag_files_by_name(): array
    {
        $out = [];
        $asFile = static function ($bag): ?array {
            if (!is_array($bag) || empty($bag['tmp_name']) || is_array($bag['tmp_name'])) {
                return null;
            }
            return [
                'name' => (string) ($bag['name'] ?? 'tag.png'),
                'type' => (string) ($bag['type'] ?? ''),
                'tmp_name' => (string) ($bag['tmp_name'] ?? ''),
                'error' => $bag['error'] ?? UPLOAD_ERR_NO_FILE,
                'size' => (int) ($bag['size'] ?? 0),
            ];
        };

        foreach (['tag_image_all', 'image', 'file', 'tag_img'] as $k) {
            if (!isset($_FILES[$k])) {
                continue;
            }
            $one = $asFile($_FILES[$k]);
            if ($one) {
                $out['__all__'] = $one;
                break;
            }
        }

        if (!isset($_FILES['tag_image']) || !is_array($_FILES['tag_image'])) {
            return $out;
        }
        $bag = $_FILES['tag_image'];
        if (!isset($bag['name']) || !is_array($bag['name'])) {
            $one = $asFile($bag);
            if ($one) {
                $out['__all__'] = $one;
            }
            return $out;
        }
        foreach ($bag['name'] as $tagName => $origName) {
            $out[(string) $tagName] = [
                'name' => $origName,
                'type' => $bag['type'][$tagName] ?? '',
                'tmp_name' => $bag['tmp_name'][$tagName] ?? '',
                'error' => $bag['error'][$tagName] ?? UPLOAD_ERR_NO_FILE,
                'size' => $bag['size'][$tagName] ?? 0,
            ];
        }
        return $out;
    }
}


if (!function_exists('user_tag_staff_role_tag_name')) {
    function user_tag_staff_role_tag_name(string $roleName): ?string
    {
        $norm = strtolower(trim((string) preg_replace('/[_\-\s]+/', ' ', $roleName)));
        $map = [
            'super admin' => 'Super Admin',
            'superadmin' => 'Super Admin',
            'admin' => 'Admin',
            'manager' => 'Manager',
            'manger' => 'Manager',
            'assistant manager' => 'Assistant Manager',
            'assistantmanager' => 'Assistant Manager',
            'bd' => 'BD',
        ];
        return $map[$norm] ?? null;
    }
}

if (!function_exists('user_tag_staff_role_match_names')) {
    /** @return list<string> */
    function user_tag_staff_role_match_names(string $tagName): array
    {
        $norm = strtolower(trim((string) preg_replace('/[_\-\s]+/', ' ', $tagName)));
        $map = [
            'super admin' => ['super admin', 'super_admin', 'superadmin'],
            'superadmin' => ['super admin', 'super_admin', 'superadmin'],
            'admin' => ['admin'],
            'manager' => ['manager', 'manger'],
            'manger' => ['manager', 'manger'],
            'assistant manager' => ['assistant manager', 'assistant_manager', 'assistantmanager', 'assistant'],
            'assistantmanager' => ['assistant manager', 'assistant_manager', 'assistantmanager', 'assistant'],
            'bd' => ['bd'],
        ];
        return $map[$norm] ?? [strtolower(trim($tagName))];
    }
}

if (!function_exists('user_tag_resolve_image_for_role')) {
    function user_tag_resolve_image_for_role(mysqli $conn, string $tagName, string $roleName = ''): string
    {
        if (function_exists('user_tag_get_default_image')) {
            $img = user_tag_get_default_image($conn, $tagName);
            if ($img !== '') {
                return $img;
            }
            if (strtolower(trim($tagName)) === 'assistant manager') {
                $img = user_tag_get_default_image($conn, 'Assistant');
                if ($img !== '') {
                    return $img;
                }
            }
        }

        $matchNames = user_tag_staff_role_match_names($tagName);
        $placeholders = implode(',', array_fill(0, count($matchNames), '?'));
        $types = str_repeat('s', count($matchNames));

        $tbl = @$conn->query("SHOW TABLES LIKE 'tags'");
        if ($tbl && $tbl->num_rows > 0) {
            $st = $conn->prepare("SELECT tag_image FROM `tags` WHERE LOWER(TRIM(tag_name)) IN ($placeholders) AND tag_image IS NOT NULL AND tag_image != '' LIMIT 1");
            if ($st) {
                $st->bind_param($types, ...$matchNames);
                $st->execute();
                $row = $st->get_result()->fetch_assoc();
                $st->close();
                if ($row && !empty($row['tag_image'])) {
                    return (string) $row['tag_image'];
                }
            }
        }

        $st2 = $conn->prepare("SELECT tag_image FROM `user_tags` WHERE LOWER(TRIM(tag_name)) IN ($placeholders) AND tag_image IS NOT NULL AND tag_image != '' ORDER BY id DESC LIMIT 1");
        if ($st2) {
            $st2->bind_param($types, ...$matchNames);
            $st2->execute();
            $row2 = $st2->get_result()->fetch_assoc();
            $st2->close();
            if ($row2 && !empty($row2['tag_image'])) {
                return (string) $row2['tag_image'];
            }
        }

        $roleLookup = trim($roleName !== '' ? $roleName : $tagName);
        $tblRa = @$conn->query("SHOW TABLES LIKE 'role_assets'");
        $tblR = @$conn->query("SHOW TABLES LIKE 'roles'");
        if ($tblRa && $tblRa->num_rows > 0 && $tblR && $tblR->num_rows > 0 && $roleLookup !== '') {
            $st3 = $conn->prepare("
                SELECT ra.asset_url
                FROM role_assets ra
                INNER JOIN roles r ON r.id = ra.role_id
                WHERE LOWER(TRIM(r.name)) = LOWER(TRIM(?))
                  AND ra.asset_type IN ('png', 'tag')
                  AND ra.asset_url IS NOT NULL AND ra.asset_url != ''
                ORDER BY FIELD(ra.asset_type, 'png', 'tag')
                LIMIT 1
            ");
            if ($st3) {
                $st3->bind_param('s', $roleLookup);
                $st3->execute();
                $row3 = $st3->get_result()->fetch_assoc();
                $st3->close();
                if ($row3 && !empty($row3['asset_url'])) {
                    return (string) $row3['asset_url'];
                }
            }
        }

        return '';
    }
}

if (!function_exists('user_tag_remove')) {
    function user_tag_remove(mysqli $conn, int $userId, string $tagName): bool
    {
        $userId = (int) $userId;
        $tagName = trim($tagName);
        if ($userId <= 0 || $tagName === '') {
            return false;
        }
        $matchNames = user_tag_staff_role_match_names($tagName);
        $placeholders = implode(',', array_fill(0, count($matchNames), '?'));
        $stmt = $conn->prepare("DELETE FROM user_tags WHERE user_id = ? AND LOWER(TRIM(tag_name)) IN ($placeholders)");
        if (!$stmt) {
            return false;
        }
        $types = 'i' . str_repeat('s', count($matchNames));
        $params = array_merge([$userId], $matchNames);
        $stmt->bind_param($types, ...$params);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('user_tag_sync_staff_role')) {
    function user_tag_sync_staff_role(mysqli $conn, int $userId, string $roleName): bool
    {
        $canonical = user_tag_staff_role_tag_name($roleName);
        if ($canonical === null || $userId <= 0) {
            return false;
        }
        $img = user_tag_resolve_image_for_role($conn, $canonical, $roleName);
        return user_tag_assign($conn, $userId, $canonical, $img);
    }
}

if (!function_exists('user_tag_remove_staff_role')) {
    function user_tag_remove_staff_role(mysqli $conn, int $userId, string $roleName): bool
    {
        $canonical = user_tag_staff_role_tag_name($roleName);
        if ($canonical === null || $userId <= 0) {
            return false;
        }
        $tblUr = @$conn->query("SHOW TABLES LIKE 'user_roles'");
        $tblR = @$conn->query("SHOW TABLES LIKE 'roles'");
        if ($tblUr && $tblUr->num_rows > 0 && $tblR && $tblR->num_rows > 0) {
            $chk = $conn->prepare('SELECT r.name FROM user_roles ur INNER JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ?');
            if ($chk) {
                $chk->bind_param('i', $userId);
                $chk->execute();
                $res = $chk->get_result();
                $stillHas = false;
                while ($row = $res->fetch_assoc()) {
                    if (user_tag_staff_role_tag_name((string) ($row['name'] ?? '')) === $canonical) {
                        $stillHas = true;
                        break;
                    }
                }
                $chk->close();
                if ($stillHas) {
                    return false;
                }
            }
        }
        return user_tag_remove($conn, $userId, $canonical);
    }
}
