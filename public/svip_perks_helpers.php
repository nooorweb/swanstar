<?php
require_once __DIR__ . '/svip_score_helper.php';

function svip_perks_ensure_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }

    $conn->query("
        CREATE TABLE IF NOT EXISTS svip_perks (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            svip_level TINYINT UNSIGNED NOT NULL,
            perk_key VARCHAR(80) NOT NULL,
            title VARCHAR(120) NOT NULL,
            file_path VARCHAR(512) DEFAULT NULL,
            file_type VARCHAR(40) DEFAULT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_svip_perk (svip_level, perk_key),
            INDEX idx_svip_perk_level (svip_level, is_active, sort_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    svip_perks_seed_defaults($conn);
    $done = true;
}

function svip_perks_default_catalog(): array
{
    return [
        ['room_tags', 'Room Tags', 1],
        ['special_profile_page', 'Special Profile page', 2],
        ['exclusive_entry', 'Exclusive entry', 3],
        ['exclusive_decoration', 'Exclusive decoration', 4],
        ['exclusive_name_color', 'Exclusive name Color', 5],
        ['exclusive_mounts', 'Exclusive mounts', 6],
        ['svip_emojis', 'SVIP Emojis', 7],
        ['room_name_color', 'Room name color', 8],
        ['home_page_frame', 'Home page frame', 9],
        ['cover_decoration', 'Cover decoration', 10],
        ['room_frame', 'Room frame', 11],
        ['moments_background', 'Moments background', 12],
        ['special_broadcast', 'Special Broadcast', 13],
        ['exclusive_medal', 'Exclusive Medal', 14],
        ['exclusive_icon', 'Exclusive icon', 15],
        ['exclusive_headwear', 'Exclusive headwear', 16],
    ];
}

function svip_perks_seed_defaults(mysqli $conn): void
{
    $stmt = $conn->prepare("
        INSERT INTO svip_perks (svip_level, perk_key, title, sort_order, is_active)
        VALUES (?, ?, ?, ?, 1)
        ON DUPLICATE KEY UPDATE title = VALUES(title), sort_order = VALUES(sort_order)
    ");

    foreach (svip_perks_default_catalog() as $perk) {
        for ($level = 1; $level <= 8; $level++) {
            $stmt->bind_param('issi', $level, $perk[0], $perk[1], $perk[2]);
            $stmt->execute();
        }
    }
    $stmt->close();
}

function svip_perks_absolute_url(string $path): string
{
    if ($path === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'swanstarvoice.online';
    return $scheme . '://' . $host . '/' . ltrim(str_replace('\\', '/', $path), '/');
}

function svip_perks_format_row(array $row): array
{
    $path = (string) ($row['file_path'] ?? '');
    return [
        'id' => (int) ($row['id'] ?? 0),
        'svip_level' => (int) ($row['svip_level'] ?? 0),
        'perk_key' => (string) ($row['perk_key'] ?? ''),
        'title' => (string) ($row['title'] ?? ''),
        'file_path' => $path,
        'file_url' => svip_perks_absolute_url($path),
        'file_type' => (string) ($row['file_type'] ?? ''),
        'sort_order' => (int) ($row['sort_order'] ?? 0),
        'is_active' => (int) ($row['is_active'] ?? 1) === 1,
    ];
}

function svip_perks_fetch_level(mysqli $conn, int $svipLevel, bool $activeOnly = true): array
{
    svip_perks_ensure_schema($conn);
    if ($svipLevel < 1 || $svipLevel > 8) {
        return [];
    }

    if ($activeOnly) {
        $st = $conn->prepare("
            SELECT id, svip_level, perk_key, title, file_path, file_type, sort_order, is_active
            FROM svip_perks
            WHERE svip_level = ? AND is_active = 1
            ORDER BY sort_order ASC, id ASC
        ");
    } else {
        $st = $conn->prepare("
            SELECT id, svip_level, perk_key, title, file_path, file_type, sort_order, is_active
            FROM svip_perks
            WHERE svip_level = ?
            ORDER BY sort_order ASC, id ASC
        ");
    }
    $st->bind_param('i', $svipLevel);
    $st->execute();
    $res = $st->get_result();
    $rows = [];
    while ($row = $res->fetch_assoc()) {
        $rows[] = svip_perks_format_row($row);
    }
    $st->close();
    return $rows;
}

function svip_perks_fetch_media(mysqli $conn, int $svipLevel): array
{
    $st = $conn->prepare("
        SELECT id, svip_level, media_type, media_url, title
        FROM svip_media_assets
        WHERE svip_level = ? AND is_active = 1
        ORDER BY id DESC
    ");
    $st->bind_param('i', $svipLevel);
    $st->execute();
    $res = $st->get_result();
    $rows = [];
    while ($row = $res->fetch_assoc()) {
        $url = (string) ($row['media_url'] ?? '');
        $rows[] = [
            'id' => (int) ($row['id'] ?? 0),
            'svip_level' => (int) ($row['svip_level'] ?? 0),
            'media_type' => (string) ($row['media_type'] ?? ''),
            'media_url' => $url,
            'media_full_url' => svip_perks_absolute_url($url),
            'title' => (string) ($row['title'] ?? ''),
        ];
    }
    $st->close();
    return $rows;
}

function svip_perks_level_from_exp(mysqli $conn, int $exp): int
{
    $q = $conn->query("
        SELECT svip_level
        FROM svip_levels_config
        WHERE is_active = 1 AND min_exp <= {$exp} AND max_exp >= {$exp}
        ORDER BY svip_level DESC
        LIMIT 1
    ");
    if ($q && $row = $q->fetch_assoc()) {
        return (int) $row['svip_level'];
    }
    return 0;
}

function svip_perks_format_level_config(array $cfg): array
{
    $makeUrl = static function ($path) {
        return svip_perks_absolute_url((string) $path);
    };

    return [
        'svip_level' => (int) ($cfg['svip_level'] ?? 0),
        'points_required' => (int) ($cfg['points_required'] ?? (int) round((float) ($cfg['price'] ?? 0))),
        'price' => (float) ($cfg['price'] ?? 0),
        'daily_coins' => (int) ($cfg['daily_coins'] ?? 0),
        'duration_days' => (int) ($cfg['duration_days'] ?? 30),
        'min_exp' => (int) ($cfg['min_exp'] ?? 0),
        'max_exp' => (int) ($cfg['max_exp'] ?? 0),
        'is_active' => (int) ($cfg['is_active'] ?? 1) === 1,
        'profile_frame' => $cfg['profile_frame'] ?? null,
        'profile_card_style' => $cfg['profile_card_style'] ?? null,
        'vehicle_effect' => $cfg['vehicle_effect'] ?? null,
        'chat_bubble' => $cfg['chat_bubble'] ?? null,
        'svip_badge' => $cfg['svip_badge'] ?? null,
        'profile_frame_url' => $makeUrl((string) ($cfg['profile_frame'] ?? '')),
        'profile_card_style_url' => $makeUrl((string) ($cfg['profile_card_style'] ?? '')),
        'vehicle_effect_url' => $makeUrl((string) ($cfg['vehicle_effect'] ?? '')),
        'chat_bubble_url' => $makeUrl((string) ($cfg['chat_bubble'] ?? '')),
        'svip_badge_url' => $makeUrl((string) ($cfg['svip_badge'] ?? '')),
    ];
}

function svip_perks_build_page(mysqli $conn, int $svipLevel, int $userId = 0): array
{
    svip_perks_ensure_schema($conn);

    if ($svipLevel < 1 || $svipLevel > 8) {
        return ['error' => 'Valid svip_level (1-8) is required'];
    }

    $stmt = $conn->prepare('SELECT * FROM svip_levels_config WHERE svip_level = ? LIMIT 1');
    $stmt->bind_param('i', $svipLevel);
    $stmt->execute();
    $cfg = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$cfg) {
        return ['error' => 'SVIP level not found'];
    }

    $payload = [
        'svip_level' => $svipLevel,
        'level' => svip_perks_format_level_config($cfg),
        'top_ads' => svip_perks_fetch_media($conn, $svipLevel),
        'perks' => svip_perks_fetch_level($conn, $svipLevel, true),
        'legacy_features' => [
            'profile_frame_url' => svip_perks_absolute_url((string) ($cfg['profile_frame'] ?? '')),
            'profile_card_style_url' => svip_perks_absolute_url((string) ($cfg['profile_card_style'] ?? '')),
            'vehicle_effect_url' => svip_perks_absolute_url((string) ($cfg['vehicle_effect'] ?? '')),
            'chat_bubble_url' => svip_perks_absolute_url((string) ($cfg['chat_bubble'] ?? '')),
            'svip_badge_url' => svip_perks_absolute_url((string) ($cfg['svip_badge'] ?? '')),
        ],
        'note' => '1 gold coin = 1 EXP. Duration default 30 days on purchase.',
    ];

    if ($userId > 0) {
        $exp = 0;
        $bal = $conn->prepare('SELECT gold_coins FROM user_coins WHERE user_id = ? LIMIT 1');
        $bal->bind_param('i', $userId);
        $bal->execute();
        $balRow = $bal->get_result()->fetch_assoc();
        $bal->close();
        if ($balRow) {
            $exp = (int) floor((float) ($balRow['gold_coins'] ?? 0));
        } else {
            $u = $conn->prepare('SELECT gold_coins FROM users WHERE id = ? LIMIT 1');
            $u->bind_param('i', $userId);
            $u->execute();
            $uRow = $u->get_result()->fetch_assoc();
            $u->close();
            $exp = (int) floor((float) ($uRow['gold_coins'] ?? 0));
        }

        $expLevel = svip_perks_level_from_exp($conn, $exp);
        $active = null;
        require_once __DIR__ . '/cosmetic_expiry_helper.php';
        $ast = $conn->prepare("
            SELECT svip_level, starts_at, expires_at
            FROM user_svips
            WHERE user_id = ? AND is_active = 1 AND " . cosmetic_expiry_still_valid_sql('expires_at') . "
            ORDER BY expires_at DESC
            LIMIT 1
        ");
        $ast->bind_param('i', $userId);
        $ast->execute();
        $active = $ast->get_result()->fetch_assoc();
        $ast->close();

        $payload['user'] = [
            'user_id' => $userId,
            'score' => get_user_svip_score($conn, $userId),
            'exp' => $exp,
            'coins' => $exp,
            'exp_level' => $expLevel,
            'has_active_svip' => $active !== null,
            'active_svip_level' => $active ? (int) $active['svip_level'] : 0,
            'starts_at' => $active['starts_at'] ?? null,
            'expires_at' => $active['expires_at'] ?? null,
            'viewing_level' => $svipLevel,
            'meets_viewing_level' => $expLevel >= $svipLevel,
        ];
    }

    return $payload;
}

function svip_perks_upload_file(int $svipLevel, string $perkKey): ?array
{
    if (!isset($_FILES['perk_file']) || $_FILES['perk_file']['error'] !== UPLOAD_ERR_OK) {
        return null;
    }

    $original = (string) $_FILES['perk_file']['name'];
    $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'svga', 'mp4', 'webm', 'json'];
    if ($ext !== '' && !in_array($ext, $allowed, true)) {
        return null;
    }

    $dir = "uploads/svip_perks/svip{$svipLevel}/";
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $safeKey = preg_replace('/[^a-z0-9_\-]/', '_', strtolower($perkKey));
    $safe = $safeKey . '_' . time() . '_' . uniqid() . '.' . $ext;
    $target = $dir . $safe;
    if (!move_uploaded_file($_FILES['perk_file']['tmp_name'], $target)) {
        return null;
    }

    return [
        'file_path' => $target,
        'file_type' => $ext,
    ];
}
