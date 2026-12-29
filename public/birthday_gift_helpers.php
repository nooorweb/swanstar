<?php
/**
 * Birthday gift campaign: schema, eligibility, grant (mall / VIP / badge).
 */

if (!function_exists('birthday_gift_ensure_schema')) {
    function birthday_gift_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        try {

        $conn->query("
            CREATE TABLE IF NOT EXISTS birthday_gift_campaigns (
                id INT NOT NULL AUTO_INCREMENT,
                name VARCHAR(120) NOT NULL DEFAULT 'Birthday Gift',
                title VARCHAR(255) NOT NULL DEFAULT 'Come and claim your birthday gift now!',
                greeting_template TEXT NULL,
                body_template TEXT NULL,
                signoff VARCHAR(255) NULL DEFAULT 'Best regards',
                signoff_name VARCHAR(120) NULL DEFAULT NULL,
                logo_url VARCHAR(500) NULL DEFAULT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                window_days_before INT NOT NULL DEFAULT 0,
                window_days_after INT NOT NULL DEFAULT 0,
                claim_once_per_year TINYINT(1) NOT NULL DEFAULT 1,
                created_by_admin INT NULL DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_bgc_active (is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $typeCol = @$conn->query("SHOW COLUMNS FROM birthday_gift_campaigns LIKE 'campaign_type'");
        if (!$typeCol || $typeCol->num_rows === 0) {
            @$conn->query("ALTER TABLE birthday_gift_campaigns ADD COLUMN campaign_type VARCHAR(32) NOT NULL DEFAULT 'birthday' AFTER name");
            @$conn->query('ALTER TABLE birthday_gift_campaigns ADD KEY idx_bgc_type_active (campaign_type, is_active)');
        }

        $conn->query("
            CREATE TABLE IF NOT EXISTS birthday_gift_rewards (
                id INT NOT NULL AUTO_INCREMENT,
                campaign_id INT NOT NULL,
                reward_type VARCHAR(32) NOT NULL,
                label VARCHAR(120) NOT NULL DEFAULT '',
                display_value VARCHAR(64) NULL DEFAULT NULL,
                image_url VARCHAR(500) NULL DEFAULT NULL,
                mall_item_id INT NULL DEFAULT NULL,
                badge_id INT NULL DEFAULT NULL,
                vip_level INT NULL DEFAULT NULL,
                duration_days INT NOT NULL DEFAULT 7,
                sort_order INT NOT NULL DEFAULT 0,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_bgr_campaign (campaign_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS birthday_gift_claims (
                id BIGINT NOT NULL AUTO_INCREMENT,
                campaign_id INT NOT NULL,
                user_id INT NOT NULL,
                claim_year SMALLINT NOT NULL,
                claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                grant_json LONGTEXT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_bg_claim (campaign_id, user_id, claim_year),
                KEY idx_bg_claim_user (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // Birthday window needs users.dob. Add it if the live users table is older.
        try {
            $col = @$conn->query("SHOW COLUMNS FROM users LIKE 'dob'");
            if (!$col || $col->num_rows === 0) {
                @$conn->query('ALTER TABLE users ADD COLUMN dob DATE DEFAULT NULL');
            }
        } catch (Throwable $e) {
            // continue without dob; lookup will treat user as not in window
        }
        birthday_gift_ensure_welcome_campaign($conn);
        } catch (Throwable $e) {
            error_log('birthday_gift_ensure_schema: ' . $e->getMessage());
        }
    }
}

if (!function_exists('birthday_gift_welcome_copy')) {
    function birthday_gift_welcome_copy(): array
    {
        $body = "Welcome to Swan Star! We’re happy to have you with us. 😊\n\n"
            . "As soon as any new user joins the app, our team will warmly welcome them and guide them about the application, rooms, features, events, and available activities.\n\n"
            . "If you have any questions or need any help, please feel free to contact our Customer Support (CS) Team at any time.\n\n"
            . "✨ Enjoy your time on Swan Star!\n"
            . "🎤 Meet new people • 🎁 Enjoy events • 💬 Make friends • 🎉 Have fun\n\n"
            . "Welcome once again to Swan Star! ❤️";
        return [
            'name' => 'Welcome Gift',
            'title' => '🎉 Welcome to Swan Star! 🎉',
            'greeting_template' => 'Dear User, ❤️',
            'body_template' => $body,
            'signoff' => 'Swan Star',
            'signoff_name' => 'Swan Star',
        ];
    }
}

if (!function_exists('birthday_gift_ensure_welcome_campaign')) {
    function birthday_gift_ensure_welcome_campaign(mysqli $conn): void
    {
        static $seeded = false;
        if ($seeded) {
            return;
        }
        $seeded = true;
        $copy = birthday_gift_welcome_copy();
        $row = null;
        $res = @$conn->query("SELECT id FROM birthday_gift_campaigns WHERE campaign_type = 'welcome' ORDER BY id ASC LIMIT 1");
        if ($res) {
            $row = $res->fetch_assoc();
        }
        if ($row) {
            $id = (int) $row['id'];
        } else {
            $st = $conn->prepare(
                "INSERT INTO birthday_gift_campaigns
                 (name, campaign_type, title, greeting_template, body_template, signoff, signoff_name,
                  is_active, window_days_before, window_days_after, claim_once_per_year)
                 VALUES (?, 'welcome', ?, ?, ?, ?, ?, 1, 0, 0, 1)"
            );
            if (!$st) {
                return;
            }
            $st->bind_param(
                'ssssss',
                $copy['name'],
                $copy['title'],
                $copy['greeting_template'],
                $copy['body_template'],
                $copy['signoff'],
                $copy['signoff_name']
            );
            if (!$st->execute()) {
                $st->close();
                return;
            }
            $id = (int) $st->insert_id;
            $st->close();
        }
        if ($id <= 0) {
            return;
        }
        $vip = @$conn->query(
            'SELECT id FROM birthday_gift_rewards WHERE campaign_id = ' . (int) $id
            . " AND reward_type = 'vip' LIMIT 1"
        );
        if ($vip && $vip->num_rows > 0) {
            return;
        }
        @$conn->query(
            'INSERT INTO birthday_gift_rewards
             (campaign_id, reward_type, label, display_value, vip_level, duration_days, sort_order, is_active)
             VALUES (' . (int) $id . ", 'vip', 'VIP1', 'Free VIP', 1, 3, 0, 1)"
        );
    }
}

if (!function_exists('birthday_gift_user_columns')) {
    /**
     * @return array<string,string> lowercase => actual Field name
     */
    function birthday_gift_user_columns(mysqli $conn): array
    {
        static $cols = null;
        if (is_array($cols)) {
            return $cols;
        }
        $cols = [];
        try {
            $res = @$conn->query('SHOW COLUMNS FROM users');
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $field = (string) ($row['Field'] ?? '');
                    if ($field !== '') {
                        $cols[strtolower($field)] = $field;
                    }
                }
            }
        } catch (Throwable $e) {
            $cols = [];
        }
        return $cols;
    }
}

if (!function_exists('birthday_gift_load_user')) {
    function birthday_gift_load_user(mysqli $conn, int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        $have = birthday_gift_user_columns($conn);
        $wanted = ['id', 'unique_user_id', 'name', 'username', 'dob', 'profile_url', 'profile_picture', 'created_at'];
        $select = [];
        foreach ($wanted as $c) {
            if (isset($have[strtolower($c)])) {
                $select[] = '`' . $have[strtolower($c)] . '`';
            }
        }
        if ($select === []) {
            $select = ['id'];
        }
        $sql = 'SELECT ' . implode(', ', $select) . ' FROM users WHERE id = ? LIMIT 1';
        try {
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                return null;
            }
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        } catch (Throwable $e) {
            return null;
        }
        if (!$user) {
            return null;
        }
        if (!isset($user['profile_picture']) || $user['profile_picture'] === '' || $user['profile_picture'] === null) {
            $user['profile_picture'] = (string) ($user['profile_url'] ?? '');
        }
        if (!isset($user['profile_url']) || $user['profile_url'] === '' || $user['profile_url'] === null) {
            $user['profile_url'] = (string) ($user['profile_picture'] ?? '');
        }
        if (!array_key_exists('dob', $user)) {
            $user['dob'] = null;
        }
        return $user;
    }
}

if (!function_exists('birthday_gift_active_campaign')) {
    function birthday_gift_active_campaign(mysqli $conn, string $type = 'birthday'): ?array
    {
        birthday_gift_ensure_schema($conn);
        $type = strtolower(trim($type));
        if ($type === '') {
            $type = 'birthday';
        }
        $stmt = $conn->prepare(
            'SELECT * FROM birthday_gift_campaigns WHERE is_active = 1 AND campaign_type = ? ORDER BY id DESC LIMIT 1'
        );
        if ($stmt) {
            $stmt->bind_param('s', $type);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return $row;
            }
        }
        if ($type !== 'birthday') {
            return null;
        }
        $res = $conn->query(
            "SELECT * FROM birthday_gift_campaigns WHERE is_active = 1 AND (campaign_type = 'birthday' OR campaign_type IS NULL OR campaign_type = '') ORDER BY id DESC LIMIT 1"
        );
        if (!$res) {
            return null;
        }
        $row = $res->fetch_assoc();
        return $row ?: null;
    }
}

if (!function_exists('birthday_gift_is_new_user')) {
    function birthday_gift_is_new_user(array $user, int $days = 14): bool
    {
        $created = trim((string) ($user['created_at'] ?? ''));
        if ($created === '' || $created === '0000-00-00 00:00:00') {
            return true;
        }
        $ts = strtotime($created);
        if ($ts === false) {
            return false;
        }
        return $ts >= strtotime('-' . max(1, $days) . ' days');
    }
}

if (!function_exists('birthday_gift_is_in_window')) {
    function birthday_gift_is_in_window(?string $dob, int $daysBefore = 0, int $daysAfter = 0): bool
    {
        $dob = trim((string) $dob);
        if ($dob === '' || $dob === '0000-00-00') {
            return false;
        }
        $ts = strtotime($dob);
        if ($ts === false) {
            return false;
        }
        $month = (int) date('n', $ts);
        $day = (int) date('j', $ts);
        $year = (int) date('Y');
        // Handle Feb 29 on non-leap years → Feb 28
        if ($month === 2 && $day === 29 && !checkdate(2, 29, $year)) {
            $day = 28;
        }
        $bday = strtotime(sprintf('%04d-%02d-%02d', $year, $month, $day));
        if ($bday === false) {
            return false;
        }
        $today = strtotime(date('Y-m-d'));
        $start = strtotime('-' . max(0, $daysBefore) . ' days', $bday);
        $end = strtotime('+' . max(0, $daysAfter) . ' days', $bday);
        return $today >= $start && $today <= $end;
    }
}

if (!function_exists('birthday_gift_has_claimed')) {
    function birthday_gift_has_claimed(mysqli $conn, int $campaignId, int $userId, int $year): bool
    {
        $stmt = $conn->prepare(
            'SELECT id FROM birthday_gift_claims WHERE campaign_id = ? AND user_id = ? AND claim_year = ? LIMIT 1'
        );
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('iii', $campaignId, $userId, $year);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return !empty($row);
    }
}

if (!function_exists('birthday_gift_apply_template')) {
    function birthday_gift_apply_template(string $tpl, array $user): string
    {
        $name = trim((string) ($user['name'] ?? $user['username'] ?? 'Friend'));
        $id = (string) ($user['unique_user_id'] ?? $user['id'] ?? '');
        $map = [
            '{name}' => $name,
            '{user_name}' => $name,
            '{id}' => $id,
            '{user_id}' => $id,
        ];
        return strtr($tpl, $map);
    }
}

if (!function_exists('birthday_gift_load_rewards')) {
    function birthday_gift_load_rewards(mysqli $conn, int $campaignId, bool $activeOnly = true): array
    {
        $sql = "
            SELECT r.*
            FROM birthday_gift_rewards r
            WHERE r.campaign_id = ?
        ";
        if ($activeOnly) {
            $sql .= ' AND r.is_active = 1';
        }
        $sql .= ' ORDER BY r.sort_order ASC, r.id ASC';

        $rows = [];
        try {
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                return [];
            }
            $stmt->bind_param('i', $campaignId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $rows[] = $row;
            }
            $stmt->close();
        } catch (Throwable $e) {
            return [];
        }

        $mallById = [];
        $badgeById = [];
        $mallIds = [];
        $badgeIds = [];
        foreach ($rows as $row) {
            $mid = (int) ($row['mall_item_id'] ?? 0);
            $bid = (int) ($row['badge_id'] ?? 0);
            if ($mid > 0) {
                $mallIds[$mid] = $mid;
            }
            if ($bid > 0) {
                $badgeIds[$bid] = $bid;
            }
        }
        if ($mallIds !== []) {
            try {
                $ph = implode(',', array_fill(0, count($mallIds), '?'));
                $ids = array_values($mallIds);
                $st = $conn->prepare("SELECT * FROM mall_items WHERE id IN ($ph)");
                if ($st) {
                    $st->bind_param(str_repeat('i', count($ids)), ...$ids);
                    $st->execute();
                    $mr = $st->get_result();
                    while ($m = $mr->fetch_assoc()) {
                        $mallById[(int) $m['id']] = $m;
                    }
                    $st->close();
                }
            } catch (Throwable $e) {
                $mallById = [];
            }
        }
        if ($badgeIds !== []) {
            try {
                $ph = implode(',', array_fill(0, count($badgeIds), '?'));
                $ids = array_values($badgeIds);
                $st = $conn->prepare("SELECT * FROM admin_badges WHERE id IN ($ph)");
                if ($st) {
                    $st->bind_param(str_repeat('i', count($ids)), ...$ids);
                    $st->execute();
                    $br = $st->get_result();
                    while ($b = $br->fetch_assoc()) {
                        $badgeById[(int) $b['id']] = $b;
                    }
                    $st->close();
                }
            } catch (Throwable $e) {
                $badgeById = [];
            }
        }

        $out = [];
        foreach ($rows as $row) {
            $mid = (int) ($row['mall_item_id'] ?? 0);
            $bid = (int) ($row['badge_id'] ?? 0);
            if ($mid > 0 && isset($mallById[$mid])) {
                $m = $mallById[$mid];
                $row['mall_item_name'] = $m['item_name'] ?? $m['name'] ?? null;
                $row['mall_category'] = $m['category'] ?? null;
                $row['mall_image_url'] = $m['image_url'] ?? null;
                $row['mall_svga_url'] = $m['svga_url'] ?? null;
            }
            if ($bid > 0 && isset($badgeById[$bid])) {
                $b = $badgeById[$bid];
                $row['badge_name'] = $b['name'] ?? null;
                $row['badge_image_url'] = $b['badge_url'] ?? $b['image_url'] ?? null;
            }
            $out[] = birthday_gift_format_reward($row);
        }
        return $out;
    }
}

if (!function_exists('birthday_gift_format_reward')) {
    function birthday_gift_format_reward(array $row): array
    {
        $type = strtolower(trim((string) ($row['reward_type'] ?? '')));
        $label = trim((string) ($row['label'] ?? ''));
        $image = trim((string) ($row['image_url'] ?? ''));
        if ($image === '') {
            if ($type === 'mall_item') {
                $image = (string) ($row['mall_image_url'] ?? '');
            } elseif ($type === 'badge') {
                $image = (string) ($row['badge_image_url'] ?? '');
            }
        }
        if ($label === '') {
            if ($type === 'mall_item') {
                $label = (string) ($row['mall_item_name'] ?? 'Item');
            } elseif ($type === 'vip') {
                $label = 'VIP' . (int) ($row['vip_level'] ?? 0);
            } elseif ($type === 'badge') {
                $label = (string) ($row['badge_name'] ?? 'Badge');
            }
        }
        $days = (int) ($row['duration_days'] ?? 7);
        return [
            'reward_id' => (int) ($row['id'] ?? 0),
            'reward_type' => $type,
            'label' => $label,
            'label_with_days' => $label . '*' . $days . ' days',
            'display_value' => (string) ($row['display_value'] ?? ''),
            'image_url' => $image,
            'svga_url' => (string) ($row['mall_svga_url'] ?? ''),
            'mall_item_id' => (int) ($row['mall_item_id'] ?? 0) ?: null,
            'mall_category' => (string) ($row['mall_category'] ?? ''),
            'badge_id' => (int) ($row['badge_id'] ?? 0) ?: null,
            'vip_level' => (int) ($row['vip_level'] ?? 0) ?: null,
            'duration_days' => $days,
            'sort_order' => (int) ($row['sort_order'] ?? 0),
            'is_active' => (int) ($row['is_active'] ?? 1),
        ];
    }
}

if (!function_exists('birthday_gift_build_payload')) {
    function birthday_gift_build_payload(mysqli $conn, array $campaign, array $user, array $rewards): array
    {
        $name = trim((string) ($user['name'] ?? $user['username'] ?? 'Friend'));
        $greetingTpl = trim((string) ($campaign['greeting_template'] ?? ''));
        if ($greetingTpl === '') {
            $greetingTpl = 'Dear {name}, Happy Birthday!';
        }
        $bodyTpl = trim((string) ($campaign['body_template'] ?? ''));
        if ($bodyTpl === '') {
            $bodyTpl = 'Wishing you a year ahead filled with joy, good health, and all the success you deserve. Come and claim your birthday gift now!';
        }
        $signoff = trim((string) ($campaign['signoff'] ?? 'Best regards'));
        $signoffName = trim((string) ($campaign['signoff_name'] ?? ''));

        $kind = strtolower(trim((string) ($campaign['campaign_type'] ?? 'birthday')));
        if ($kind === '') {
            $kind = 'birthday';
        }
        return [
            'show' => true,
            'campaign_id' => (int) $campaign['id'],
            'campaign_type' => $kind,
            'popup_type' => $kind,
            'title' => (string) ($campaign['title'] ?? 'Come and claim your birthday gift now!'),
            'greeting' => birthday_gift_apply_template($greetingTpl, $user),
            'body' => birthday_gift_apply_template($bodyTpl, $user),
            'signoff' => $signoff,
            'signoff_name' => $signoffName,
            'logo_url' => (string) ($campaign['logo_url'] ?? ''),
            'user' => [
                'user_id' => (int) ($user['id'] ?? 0),
                'unique_user_id' => (string) ($user['unique_user_id'] ?? ''),
                'name' => $name,
                'profile_picture' => (string) ($user['profile_picture'] ?? $user['profile_url'] ?? ''),
            ],
            'rewards' => $rewards,
            'claim_action' => 'claim',
            'already_claimed' => false,
        ];
    }
}

if (!function_exists('birthday_gift_get_pending_for_user')) {
    /**
     * @return array{show:bool,reason?:string,data?:array}
     */
    function birthday_gift_get_pending_for_user(mysqli $conn, int $userId): array
    {
        try {
            birthday_gift_ensure_schema($conn);
            if ($userId <= 0) {
                return ['show' => false, 'reason' => 'invalid_user'];
            }

            $user = birthday_gift_load_user($conn, $userId);
            if (!$user) {
                return ['show' => false, 'reason' => 'user_not_found'];
            }

            $welcome = birthday_gift_active_campaign($conn, 'welcome');
            if ($welcome && birthday_gift_is_new_user($user, 14)) {
                $welcomeId = (int) $welcome['id'];
                if (!birthday_gift_has_claimed($conn, $welcomeId, $userId, 0)) {
                    $rewards = birthday_gift_load_rewards($conn, $welcomeId, true);
                    if (!empty($rewards)) {
                        return [
                            'show' => true,
                            'popup_type' => 'welcome',
                            'data' => birthday_gift_build_payload($conn, $welcome, $user, $rewards),
                        ];
                    }
                }
            }

            $campaign = birthday_gift_active_campaign($conn, 'birthday');
            if (!$campaign) {
                return ['show' => false, 'reason' => 'no_active_campaign'];
            }

            $before = (int) ($campaign['window_days_before'] ?? 0);
            $after = (int) ($campaign['window_days_after'] ?? 0);
            if (!birthday_gift_is_in_window($user['dob'] ?? null, $before, $after)) {
                return ['show' => false, 'reason' => 'not_birthday_window'];
            }

            $year = (int) date('Y');
            if (!empty($campaign['claim_once_per_year'])
                && birthday_gift_has_claimed($conn, (int) $campaign['id'], $userId, $year)
            ) {
                return ['show' => false, 'reason' => 'already_claimed'];
            }

            $rewards = birthday_gift_load_rewards($conn, (int) $campaign['id'], true);
            if (empty($rewards)) {
                return ['show' => false, 'reason' => 'no_rewards'];
            }

            return [
                'show' => true,
                'popup_type' => 'birthday',
                'data' => birthday_gift_build_payload($conn, $campaign, $user, $rewards),
            ];
        } catch (Throwable $e) {
            error_log('birthday_gift_get_pending_for_user: ' . $e->getMessage());
            return ['show' => false, 'reason' => 'db_error'];
        }
    }
}

if (!function_exists('birthday_gift_grant_mall_item')) {
    function birthday_gift_grant_mall_item(mysqli $conn, int $userId, int $itemId, int $days): array
    {
        $days = max(1, $days);
        $itemStmt = $conn->prepare('SELECT * FROM mall_items WHERE id = ? LIMIT 1');
        if (!$itemStmt) {
            throw new RuntimeException('Mall item lookup failed');
        }
        $itemStmt->bind_param('i', $itemId);
        $itemStmt->execute();
        $item = $itemStmt->get_result()->fetch_assoc();
        $itemStmt->close();
        if (!$item) {
            throw new RuntimeException('Mall item not found: ' . $itemId);
        }
        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . $days . ' days'));
        $category = (string) ($item['category'] ?? 'general');
        $ins = $conn->prepare(
            'INSERT INTO backpack (user_id, item_id, item_category, purchased_days, expires_at) VALUES (?, ?, ?, ?, ?)'
        );
        if (!$ins) {
            throw new RuntimeException('Backpack insert failed');
        }
        $ins->bind_param('iisss', $userId, $itemId, $category, $days, $expiresAt);
        if (!$ins->execute()) {
            throw new RuntimeException('Failed to add backpack item');
        }
        $backpackId = (int) $ins->insert_id;
        $ins->close();

        if (is_file(__DIR__ . '/mall_history_helpers.php')) {
            require_once __DIR__ . '/mall_history_helpers.php';
            if (function_exists('mall_history_log')) {
                mall_history_log($conn, [
                    'source_type' => 'admin_send',
                    'user_id' => $userId,
                    'item_id' => $itemId,
                    'backpack_id' => $backpackId,
                    'sent_by_admin_id' => 0,
                    'days' => $days,
                    'expires_at' => $expiresAt,
                ]);
            }
        }

        return [
            'backpack_id' => $backpackId,
            'item_id' => $itemId,
            'category' => $category,
            'expires_at' => $expiresAt,
            'days' => $days,
        ];
    }
}

if (!function_exists('birthday_gift_grant_vip')) {
    function birthday_gift_grant_vip(mysqli $conn, int $userId, int $vipLevel, int $days, string $note = 'birthday_gift'): array
    {
        $vipLevel = max(1, min(10, $vipLevel));
        $days = max(1, $days);
        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . $days . ' days'));
        $note = trim($note) !== '' ? $note : 'birthday_gift';

        @$conn->query('UPDATE user_vips SET is_active = 0 WHERE user_id = ' . (int) $userId . ' AND is_active = 1');

        $find = $conn->prepare('SELECT id FROM user_vips WHERE user_id = ? ORDER BY id DESC LIMIT 1');
        if ($find) {
            $find->bind_param('i', $userId);
            $find->execute();
            $row = $find->get_result()->fetch_assoc();
            $find->close();
            $existingId = $row ? (int) $row['id'] : 0;
            if ($existingId > 0) {
                $st = $conn->prepare(
                    'UPDATE user_vips SET vip_level = ?, starts_at = NOW(), expires_at = ?, is_active = 1, granted_by_admin = 0, grant_note = ? WHERE id = ?'
                );
                if ($st) {
                    $st->bind_param('issi', $vipLevel, $expiresAt, $note, $existingId);
                    $st->execute();
                    $st->close();
                    return ['vip_level' => $vipLevel, 'expires_at' => $expiresAt, 'days' => $days];
                }
            }
        }

        $ins = $conn->prepare(
            'INSERT INTO user_vips (user_id, vip_level, starts_at, expires_at, is_active, granted_by_admin, grant_note)
             VALUES (?, ?, NOW(), ?, 1, 0, ?)'
        );
        if (!$ins) {
            throw new RuntimeException('VIP grant failed');
        }
        $ins->bind_param('iiss', $userId, $vipLevel, $expiresAt, $note);
        if (!$ins->execute()) {
            throw new RuntimeException('VIP insert failed');
        }
        $ins->close();
        return ['vip_level' => $vipLevel, 'expires_at' => $expiresAt, 'days' => $days];
    }
}

if (!function_exists('birthday_gift_grant_badge')) {
    function birthday_gift_grant_badge(mysqli $conn, int $userId, int $badgeId): array
    {
        $badgeId = (int) $badgeId;
        if ($badgeId <= 0) {
            throw new RuntimeException('Invalid badge_id');
        }
        @$conn->query(
            'INSERT IGNORE INTO user_admin_badges (user_id, badge_id) VALUES ('
            . (int) $userId . ', ' . $badgeId . ')'
        );
        return ['badge_id' => $badgeId];
    }
}

if (!function_exists('birthday_gift_claim_for_user')) {
    /**
     * @return array{ok:bool,message:string,data?:array,code?:string}
     */
    function birthday_gift_claim_for_user(mysqli $conn, int $userId): array
    {
        birthday_gift_ensure_schema($conn);
        $pending = birthday_gift_get_pending_for_user($conn, $userId);
        if (empty($pending['show']) || empty($pending['data'])) {
            return [
                'ok' => false,
                'message' => 'No birthday gift available to claim',
                'code' => $pending['reason'] ?? 'not_available',
            ];
        }

        $payload = $pending['data'];
        $kind = strtolower(trim((string) ($payload['popup_type'] ?? $payload['campaign_type'] ?? 'birthday')));
        $campaignId = (int) $payload['campaign_id'];
        $year = $kind === 'welcome' ? 0 : (int) date('Y');
        $rewards = birthday_gift_load_rewards($conn, $campaignId, true);
        $vipNote = $kind === 'welcome' ? 'welcome_gift' : 'birthday_gift';

        $conn->begin_transaction();
        try {
            $lock = $conn->prepare(
                'INSERT INTO birthday_gift_claims (campaign_id, user_id, claim_year, claimed_at)
                 VALUES (?, ?, ?, NOW())'
            );
            if (!$lock) {
                throw new RuntimeException('Claim lock failed');
            }
            $lock->bind_param('iii', $campaignId, $userId, $year);
            if (!$lock->execute()) {
                throw new RuntimeException('Already claimed or claim failed');
            }
            $claimId = (int) $lock->insert_id;
            $lock->close();

            $granted = [];
            foreach ($rewards as $rw) {
                $type = $rw['reward_type'];
                if ($type === 'mall_item' && !empty($rw['mall_item_id'])) {
                    $granted[] = array_merge(
                        ['reward_type' => 'mall_item', 'reward_id' => $rw['reward_id']],
                        birthday_gift_grant_mall_item($conn, $userId, (int) $rw['mall_item_id'], (int) $rw['duration_days'])
                    );
                } elseif ($type === 'vip' && !empty($rw['vip_level'])) {
                    $granted[] = array_merge(
                        ['reward_type' => 'vip', 'reward_id' => $rw['reward_id']],
                        birthday_gift_grant_vip($conn, $userId, (int) $rw['vip_level'], (int) $rw['duration_days'], $vipNote)
                    );
                } elseif ($type === 'badge' && !empty($rw['badge_id'])) {
                    $granted[] = array_merge(
                        ['reward_type' => 'badge', 'reward_id' => $rw['reward_id']],
                        birthday_gift_grant_badge($conn, $userId, (int) $rw['badge_id'])
                    );
                }
            }

            $json = json_encode($granted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $upd = $conn->prepare('UPDATE birthday_gift_claims SET grant_json = ? WHERE id = ?');
            if ($upd) {
                $upd->bind_param('si', $json, $claimId);
                $upd->execute();
                $upd->close();
            }

            $conn->commit();
            $okMsg = $kind === 'welcome'
                ? 'Welcome gift claimed. Free VIP granted.'
                : 'Birthday gift claimed successfully';
            return [
                'ok' => true,
                'message' => $okMsg,
                'data' => [
                    'claim_id' => $claimId,
                    'campaign_id' => $campaignId,
                    'campaign_type' => $kind,
                    'popup_type' => $kind,
                    'claim_year' => $year,
                    'granted' => $granted,
                    'rewards' => $rewards,
                ],
            ];
        } catch (Throwable $e) {
            $conn->rollback();
            return ['ok' => false, 'message' => $e->getMessage(), 'code' => 'claim_failed'];
        }
    }
}
