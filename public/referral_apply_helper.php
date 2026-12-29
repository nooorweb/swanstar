<?php
/**
 * Apply a referral/invite code after signup (profile) or at register.
 * Referrer gets 1,000 gold coins — same as register.php.
 */

if (!defined('REFERRAL_REWARD_GOLD')) {
    define('REFERRAL_REWARD_GOLD', 1000.00);
}

if (!function_exists('referral_ensure_settings_schema')) {
    function referral_ensure_settings_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $conn->query("
            CREATE TABLE IF NOT EXISTS app_settings (
                setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
                setting_value TEXT NULL,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $conn->query("
            INSERT IGNORE INTO app_settings (setting_key, setting_value)
            VALUES
                ('invite_management_enabled', '1'),
                ('invite_management_disabled_message', 'Invite rewards are temporarily unavailable.')
        ");
        $done = true;
    }
}

if (!function_exists('referral_get_setting')) {
    function referral_get_setting(mysqli $conn, string $key, string $default = ''): string
    {
        referral_ensure_settings_schema($conn);
        $stmt = $conn->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1');
        if (!$stmt) {
            return $default;
        }
        $stmt->bind_param('s', $key);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row || $row['setting_value'] === null || $row['setting_value'] === '') {
            return $default;
        }
        return (string) $row['setting_value'];
    }
}

if (!function_exists('referral_set_setting')) {
    function referral_set_setting(mysqli $conn, string $key, string $value): bool
    {
        referral_ensure_settings_schema($conn);
        $stmt = $conn->prepare('
            INSERT INTO app_settings (setting_key, setting_value)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()
        ');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ss', $key, $value);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('referral_invite_enabled')) {
    /** Default ON — existing behaviour until admin turns it OFF. */
    function referral_invite_enabled(mysqli $conn): bool
    {
        $raw = strtolower(trim(referral_get_setting($conn, 'invite_management_enabled', '1')));
        return !in_array($raw, ['0', 'false', 'no', 'off'], true);
    }
}

if (!function_exists('referral_invite_disabled_message')) {
    function referral_invite_disabled_message(mysqli $conn): string
    {
        $msg = trim(referral_get_setting(
            $conn,
            'invite_management_disabled_message',
            'Invite rewards are temporarily unavailable.'
        ));
        return $msg !== '' ? $msg : 'Invite rewards are temporarily unavailable.';
    }
}

if (!function_exists('referral_normalize_code')) {
    function referral_normalize_code($raw): string
    {
        return strtoupper(trim((string) $raw));
    }
}

if (!function_exists('referral_resolve_user_id')) {
    function referral_resolve_user_id(mysqli $conn, $ref): int
    {
        if (function_exists('unique_id_resolve_user_id')) {
            return unique_id_resolve_user_id($conn, $ref);
        }
        $raw = trim((string) $ref);
        if ($raw === '' || $raw === '0') {
            return 0;
        }
        $stmt = $conn->prepare('SELECT id FROM users WHERE CAST(id AS CHAR) = ? OR unique_user_id = ? LIMIT 1');
        if (!$stmt) {
            return ctype_digit($raw) ? (int) $raw : 0;
        }
        $stmt->bind_param('ss', $raw, $raw);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? (int) $row['id'] : 0;
    }
}

if (!function_exists('referral_public_code')) {
    function referral_public_code(array $row): string
    {
        $public = trim((string) ($row['unique_user_id'] ?? ''));
        if ($public !== '') {
            return $public;
        }
        $id = (int) ($row['id'] ?? 0);
        return $id > 0 ? (string) $id : '';
    }
}

if (!function_exists('referral_match_codes')) {
    /** @return array{0:string,1:string,2:string} */
    function referral_match_codes(array $row): array
    {
        $codes = [];
        $id = (int) ($row['id'] ?? 0);
        foreach ([
            referral_public_code($row),
            trim((string) ($row['my_referral_code'] ?? '')),
            $id > 0 ? (string) $id : '',
        ] as $code) {
            $code = trim($code);
            if ($code === '' || $code === '0') {
                continue;
            }
            $key = strtoupper($code);
            if (!isset($codes[$key])) {
                $codes[$key] = $code;
            }
        }
        $list = array_values($codes);
        while (count($list) < 3) {
            $list[] = '__no_invite_code__';
        }
        return [$list[0], $list[1], $list[2]];
    }
}

if (!function_exists('referral_collect_codes')) {
    /**
     * Current user ID, the old invitation code, the numeric id, and past user IDs.
     *
     * @return list<string>
     */
    function referral_collect_codes(mysqli $conn, array $row): array
    {
        $codes = [];
        $add = static function ($raw) use (&$codes): void {
            $code = trim((string) $raw);
            if ($code === '' || $code === '0') {
                return;
            }
            $key = strtoupper($code);
            if (!isset($codes[$key])) {
                $codes[$key] = $code;
            }
        };
        $add(referral_public_code($row));
        $add($row['my_referral_code'] ?? '');
        $id = (int) ($row['id'] ?? 0);
        if ($id > 0) {
            $add((string) $id);
        }
        if ($id > 0 && function_exists('unique_id_history_ensure_schema')) {
            unique_id_history_ensure_schema($conn);
            $hist = $conn->prepare(
                'SELECT old_unique_id, new_unique_id
                 FROM unique_id_change_history
                 WHERE user_id = ? AND deleted_at IS NULL
                 ORDER BY id DESC
                 LIMIT 20'
            );
            if ($hist) {
                $hist->bind_param('i', $id);
                if ($hist->execute()) {
                    $res = $hist->get_result();
                    while ($hrow = $res->fetch_assoc()) {
                        $add($hrow['old_unique_id'] ?? '');
                        $add($hrow['new_unique_id'] ?? '');
                    }
                }
                $hist->close();
            }
        }
        $list = array_values($codes);
        return $list !== [] ? array_slice($list, 0, 24) : ['__no_invite_code__'];
    }
}

if (!function_exists('referral_friend_sql')) {
    /** Placeholders: inviter id, inviter id, then one string per code. */
    function referral_friend_sql(string $alias, int $codeCount): string
    {
        $codeCount = max(1, $codeCount);
        $placeholders = implode(',', array_fill(0, $codeCount, '?'));
        return $alias . '.id <> ? AND (
            ' . $alias . '.id IN (SELECT user_id FROM invite_binds WHERE inviter_id = ?)
            OR (
                TRIM(' . $alias . '.user_referral_code) <> \'\'
                AND UPPER(TRIM(' . $alias . '.user_referral_code)) IN (' . $placeholders . ')
            )
        )';
    }
}

if (!function_exists('referral_ensure_bind_schema')) {
    function referral_ensure_bind_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $conn->query("
            CREATE TABLE IF NOT EXISTS invite_binds (
                user_id INT NOT NULL PRIMARY KEY,
                inviter_id INT NOT NULL,
                code VARCHAR(32) NOT NULL,
                applied_at DATETIME NOT NULL,
                KEY idx_invite_binds_inviter (inviter_id, applied_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $done = true;
    }
}

if (!function_exists('referral_backfill_binds')) {
    /** Keep old invite-code friends attached to this user id even if the code string changes later. */
    function referral_backfill_binds(mysqli $conn, int $inviterId, array $codes): void
    {
        if ($inviterId <= 0 || $codes === []) {
            return;
        }
        referral_ensure_bind_schema($conn);
        $placeholders = implode(',', array_fill(0, count($codes), '?'));
        $sql = '
            INSERT IGNORE INTO invite_binds (user_id, inviter_id, code, applied_at)
            SELECT u.id, ?, SUBSTRING(UPPER(TRIM(u.user_referral_code)), 1, 32), COALESCE(u.created_at, UTC_TIMESTAMP())
            FROM users u
            WHERE u.id <> ?
              AND TRIM(u.user_referral_code) <> \'\'
              AND UPPER(TRIM(u.user_referral_code)) IN (' . $placeholders . ')
        ';
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return;
        }
        $types = 'ii' . str_repeat('s', count($codes));
        $params = [$inviterId, $inviterId];
        foreach ($codes as $code) {
            $params[] = $code;
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('referral_record_bind')) {
    function referral_record_bind(mysqli $conn, int $inviteeId, int $inviterId, string $code): void
    {
        if ($inviteeId <= 0 || $inviterId <= 0 || $inviteeId === $inviterId) {
            return;
        }
        referral_ensure_bind_schema($conn);
        $code = referral_normalize_code($code);
        $stmt = $conn->prepare('
            INSERT INTO invite_binds (user_id, inviter_id, code, applied_at)
            VALUES (?, ?, ?, UTC_TIMESTAMP())
            ON DUPLICATE KEY UPDATE user_id = user_id
        ');
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('iis', $inviteeId, $inviterId, $code);
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('referral_find_inviter')) {
    /** @return array{id:int,username:?string,name:?string,code:string,unique_id:string,profile_url:string}|null */
    function referral_find_inviter(mysqli $conn, string $code): ?array
    {
        $code = referral_normalize_code($code);
        if ($code === '') {
            return null;
        }
        $stmt = $conn->prepare(
            'SELECT id, username, name, my_referral_code, unique_user_id, profile_url
             FROM users
             WHERE UPPER(TRIM(my_referral_code)) = ?
                OR UPPER(TRIM(unique_user_id)) = ?
                OR CAST(id AS CHAR) = ?
             ORDER BY CASE
                WHEN UPPER(TRIM(unique_user_id)) = ? THEN 0
                WHEN UPPER(TRIM(my_referral_code)) = ? THEN 1
                ELSE 2
             END
             LIMIT 1'
        );
        if ($stmt) {
            $stmt->bind_param('sssss', $code, $code, $code, $code, $code);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        } else {
            $row = null;
        }
        if (!$row && function_exists('unique_id_history_ensure_schema')) {
            unique_id_history_ensure_schema($conn);
            $hist = $conn->prepare(
                'SELECT user_id FROM unique_id_change_history
                 WHERE deleted_at IS NULL
                   AND (UPPER(TRIM(old_unique_id)) = ? OR UPPER(TRIM(new_unique_id)) = ?)
                 ORDER BY id DESC
                 LIMIT 1'
            );
            if ($hist) {
                $hist->bind_param('ss', $code, $code);
                $hist->execute();
                $hrow = $hist->get_result()->fetch_assoc();
                $hist->close();
                $hid = (int) ($hrow['user_id'] ?? 0);
                if ($hid > 0) {
                    $load = $conn->prepare(
                        'SELECT id, username, name, my_referral_code, unique_user_id, profile_url
                         FROM users WHERE id = ? LIMIT 1'
                    );
                    if ($load) {
                        $load->bind_param('i', $hid);
                        $load->execute();
                        $row = $load->get_result()->fetch_assoc() ?: null;
                        $load->close();
                    }
                }
            }
        }
        if (!$row) {
            return null;
        }
        $public = referral_public_code($row);
        return [
            'id' => (int) $row['id'],
            'username' => $row['username'] ?? null,
            'name' => $row['name'] ?? null,
            'code' => $public,
            'unique_id' => $public,
            'profile_url' => (string) ($row['profile_url'] ?? ''),
        ];
    }
}

if (!function_exists('referral_credit_referrer')) {
    function referral_credit_referrer(mysqli $conn, int $referrerId): bool
    {
        if ($referrerId <= 0) {
            return false;
        }
        $coins = REFERRAL_REWARD_GOLD;
        $stmt = $conn->prepare(
            'INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
             VALUES (?, ?, 0, NOW(), NOW())
             ON DUPLICATE KEY UPDATE gold_coins = gold_coins + VALUES(gold_coins), updated_at = NOW()'
        );
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('id', $referrerId, $coins);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('referral_apply_code')) {
    /**
     * Bind invitee's user_referral_code and pay the referrer once.
     *
     * @return array{ok:bool,message:string,already?:bool,inviter?:array,coins?:float}
     */
    function referral_apply_code(mysqli $conn, int $inviteeId, string $code): array
    {
        if (!referral_invite_enabled($conn)) {
            return [
                'ok' => false,
                'code' => 'disabled',
                'message' => referral_invite_disabled_message($conn),
            ];
        }
        $code = referral_normalize_code($code);
        if ($inviteeId <= 0) {
            return ['ok' => false, 'message' => 'Valid user_id required'];
        }
        if ($code === '') {
            return ['ok' => false, 'message' => 'Invite code required'];
        }

        $inviter = referral_find_inviter($conn, $code);
        if (!$inviter) {
            return ['ok' => false, 'message' => 'Invalid invite code'];
        }
        if ((int) $inviter['id'] === $inviteeId) {
            return ['ok' => false, 'message' => 'You cannot use your own invite code'];
        }

        $me = $conn->prepare('SELECT user_referral_code FROM users WHERE id = ? LIMIT 1');
        if (!$me) {
            return ['ok' => false, 'message' => 'Failed to apply invite code'];
        }
        $me->bind_param('i', $inviteeId);
        $me->execute();
        $row = $me->get_result()->fetch_assoc();
        $me->close();
        if (!$row) {
            return ['ok' => false, 'message' => 'User not found'];
        }

        $existing = referral_normalize_code($row['user_referral_code'] ?? '');
        if ($existing !== '') {
            if ($existing === referral_normalize_code($inviter['code'])) {
                return [
                    'ok' => true,
                    'already' => true,
                    'message' => 'Invite code already applied',
                    'inviter' => $inviter,
                    'coins' => 0,
                ];
            }
            return ['ok' => false, 'message' => 'You already used an invite code'];
        }

        $stored = $inviter['code'];
        $upd = $conn->prepare('UPDATE users SET user_referral_code = ? WHERE id = ? AND (user_referral_code IS NULL OR user_referral_code = \'\')');
        if (!$upd) {
            return ['ok' => false, 'message' => 'Failed to apply invite code'];
        }
        $upd->bind_param('si', $stored, $inviteeId);
        $upd->execute();
        $affected = $upd->affected_rows;
        $upd->close();
        if ($affected <= 0) {
            return ['ok' => false, 'message' => 'You already used an invite code'];
        }

        referral_credit_referrer($conn, (int) $inviter['id']);
        referral_record_bind($conn, $inviteeId, (int) $inviter['id'], $stored);

        return [
            'ok' => true,
            'message' => 'Invite code applied',
            'inviter' => $inviter,
            'coins' => REFERRAL_REWARD_GOLD,
        ];
    }
}
