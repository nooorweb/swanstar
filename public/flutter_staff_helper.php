<?php
/**
 * Flutter staff Centers: app user_id + Bearer (not panel admins session).
 * Roles from user_roles: Manager, Assistant Manager, Super Admin, Admin.
 */

require_once __DIR__ . '/user_role_helper.php';
require_once __DIR__ . '/super_admin_center_helper.php';

if (!function_exists('flutter_staff_bearer_ok')) {
    function flutter_staff_bearer_ok(): bool
    {
        global $API_TOKEN;
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        $auth = (string) ($headers['Authorization'] ?? $headers['authorization'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? '');
        $token = (string) ($API_TOKEN ?? '');
        return $token !== '' && ($auth === ('Bearer ' . $token) || $auth === ('Bearer' . $token));
    }
}

if (!function_exists('flutter_staff_normalize_role')) {
    function flutter_staff_normalize_role(string $name): string
    {
        // strtolower FIRST — case-sensitive [^a-z0-9] was turning "Super Admin" into "uperdmin"
        $name = strtolower(trim($name));
        return preg_replace('/[^a-z0-9]+/', '', $name) ?? '';
    }
}

if (!function_exists('flutter_staff_seed_roles')) {
    function flutter_staff_seed_roles(mysqli $conn): void
    {
        user_role_ensure_schema($conn);
        user_role_seed_default_pngs($conn);
        foreach (['Admin', 'Sub Admin', 'Super Admin', 'Manager', 'Assistant Manager', 'BD'] as $name) {
            $stmt = $conn->prepare('SELECT id FROM roles WHERE name = ? LIMIT 1');
            if (!$stmt) {
                continue;
            }
            $stmt->bind_param('s', $name);
            $stmt->execute();
            $exists = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($exists) {
                continue;
            }
            $ins = $conn->prepare('INSERT INTO roles (name) VALUES (?)');
            if ($ins) {
                $ins->bind_param('s', $name);
                $ins->execute();
                $ins->close();
            }
        }
    }
}

if (!function_exists('flutter_staff_role_keys')) {
    /** @return list<string> staff_key values: manager|super_admin|admin|assistant_manager|bd */
    function flutter_staff_role_keys(mysqli $conn, int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }
        flutter_staff_seed_roles($conn);
        $stmt = $conn->prepare('
            SELECT r.name
            FROM user_roles ur
            INNER JOIN roles r ON r.id = ur.role_id
            WHERE ur.user_id = ?
        ');
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        $keys = [];
        while ($row = $res->fetch_assoc()) {
            $n = flutter_staff_normalize_role((string) ($row['name'] ?? ''));
            if ($n === 'manager' || $n === 'generalmanager' || $n === 'mgr') {
                $keys['manager'] = true;
            } elseif ($n === 'superadmin' || strpos($n, 'superadmin') !== false) {
                $keys['super_admin'] = true;
            } elseif ($n === 'assistantmanager' || strpos($n, 'assistantmanager') !== false) {
                $keys['assistant_manager'] = true;
            } elseif ($n === 'bd' || $n === 'bdadmin' || strpos($n, 'bdadmin') !== false) {
                $keys['bd'] = true;
            } elseif (
                $n === 'admin' || $n === 'subadmin' || $n === 'subadminuser'
                || $n === 'countryhead' || $n === 'countryheadmanager'
            ) {
                // App "Admin" Center (+ common aliases)
                $keys['admin'] = true;
            }
        }
        $stmt->close();
        return array_keys($keys);
    }
}

if (!function_exists('flutter_staff_hierarchy_keys')) {
    /** @return list<string> */
    function flutter_staff_hierarchy_keys(): array
    {
        return ['manager', 'assistant_manager', 'admin', 'super_admin', 'bd'];
    }
}

if (!function_exists('flutter_staff_is_hierarchy_member')) {
    function flutter_staff_is_hierarchy_member(mysqli $conn, int $userId): bool
    {
        $keys = flutter_staff_role_keys($conn, $userId);
        return array_intersect($keys, flutter_staff_hierarchy_keys()) !== [];
    }
}

if (!function_exists('flutter_staff_is_under_user')) {
    function flutter_staff_is_under_user(mysqli $conn, int $bossId, int $targetId): bool
    {
        if ($bossId <= 0 || $targetId <= 0) {
            return false;
        }
        if ($bossId === $targetId) {
            return flutter_staff_is_hierarchy_member($conn, $targetId);
        }
        flutter_staff_ensure_assign_schema($conn);
        $stmt = $conn->prepare('SELECT user_id FROM user_roles WHERE user_id = ? AND assigned_by = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ii', $targetId, $bossId);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('flutter_staff_admin_can_send_coins_to')) {
    /**
     * Admin panel may send coins to Manager / AM / Admin / Super Admin / BD
     * or to staff working under them.
     */
    function flutter_staff_admin_can_send_coins_to(mysqli $conn, int $targetId, int $underStaffId = 0): bool
    {
        if ($targetId <= 0) {
            return false;
        }
        if ($underStaffId > 0) {
            return flutter_staff_is_under_user($conn, $underStaffId, $targetId);
        }
        if (flutter_staff_is_hierarchy_member($conn, $targetId)) {
            return true;
        }
        flutter_staff_ensure_assign_schema($conn);
        $stmt = $conn->prepare('
            SELECT ur.assigned_by
            FROM user_roles ur
            WHERE ur.user_id = ? AND ur.assigned_by IS NOT NULL AND ur.assigned_by > 0
            LIMIT 1
        ');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $targetId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $boss = (int) ($row['assigned_by'] ?? 0);
        return $boss > 0 && flutter_staff_is_hierarchy_member($conn, $boss);
    }
}

if (!function_exists('flutter_staff_primary_key')) {
    function flutter_staff_primary_key(array $keys): string
    {
        if (in_array('manager', $keys, true)) {
            return 'manager';
        }
        if (in_array('super_admin', $keys, true)) {
            return 'super_admin';
        }
        if (in_array('admin', $keys, true)) {
            return 'admin';
        }
        if (in_array('assistant_manager', $keys, true)) {
            return 'assistant_manager';
        }
        if (in_array('bd', $keys, true)) {
            return 'bd';
        }
        return '';
    }
}

if (!function_exists('flutter_staff_has_perm')) {
    function flutter_staff_has_perm(string $staffKey, string $perm): bool
    {
        $map = [
            'manager' => [
                'change_user_id', 'mall_send', 'user_management', 'ban', 'send_vip',
                'account_deletion_requests', 'agency_view', 'agency_manage', 'am_stats',
                'create_staff', 'create_admin', 'create_bd', 'create_super_admin', 'create_assistant_manager',
            ],
            'super_admin' => [
                'change_user_id', 'agency_view', 'agency_manage', 'ban', 'whatsapp', 'salary', 'invite_bd',
                'create_staff', 'create_admin', 'create_bd',
            ],
            'admin' => [
                'change_user_id', 'agency_view', 'agency_manage', 'agency_stats',
                'create_staff', 'create_bd',
            ],
            'assistant_manager' => [
                'change_user_id', 'mall_send', 'user_management', 'ban', 'send_vip',
                'account_deletion_requests', 'agency_view', 'agency_manage', 'am_stats',
                'create_staff', 'create_admin', 'create_bd', 'create_super_admin',
            ],
            'bd' => [
                'agency_view', 'agency_manage',
            ],
        ];
        $perms = $map[$staffKey] ?? [];
        return in_array($perm, $perms, true);
    }
}

if (!function_exists('flutter_staff_panel_catalog')) {
    /**
     * Features each app panel may show. A user can hold more than one role;
     * each panel only lists its own actions.
     *
     * @return array<string, list<string>>
     */
    function flutter_staff_panel_catalog(): array
    {
        return [
            'admin' => [
                'admin_center',
                'agency_create',
                'agency_view',
                'agency_diamonds',
                'change_user_id',
                'create_bd',
            ],
            'bd' => [
                'agency_create',
                'agency_view',
                'agency_diamonds',
                'agency_count',
            ],
            'host' => [
                'host_center',
                'own_diamonds',
                'host_salary',
                'official_withdraw',
            ],
        ];
    }
}

if (!function_exists('flutter_staff_panel_allows')) {
    function flutter_staff_panel_allows(string $panel, string $feature): bool
    {
        $catalog = flutter_staff_panel_catalog();
        return in_array($feature, $catalog[$panel] ?? [], true);
    }
}

if (!function_exists('flutter_staff_user_is_host')) {
    /** Host panel: users.host flag, or an agency team member (not merely an owner). */
    function flutter_staff_user_is_host(mysqli $conn, int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        $st = $conn->prepare('SELECT host FROM users WHERE id = ? LIMIT 1');
        if ($st) {
            $st->bind_param('i', $userId);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $st->close();
            if ($row && (int) ($row['host'] ?? 0) === 1) {
                return true;
            }
        }
        $mem = $conn->prepare('SELECT 1 FROM agency_members WHERE user_id = ? LIMIT 1');
        if (!$mem) {
            return false;
        }
        $mem->bind_param('i', $userId);
        $mem->execute();
        $ok = (bool) $mem->get_result()->fetch_row();
        $mem->close();
        return $ok;
    }
}

if (!function_exists('flutter_staff_user_is_bd_flag')) {
    function flutter_staff_user_is_bd_flag(mysqli $conn, int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        $st = $conn->prepare('SELECT 1 FROM bd_developers WHERE user_id = ? AND is_bd = 1 LIMIT 1');
        if (!$st) {
            return false;
        }
        $st->bind_param('i', $userId);
        $st->execute();
        $ok = (bool) $st->get_result()->fetch_row();
        $st->close();
        return $ok;
    }
}

if (!function_exists('flutter_staff_panels_for_user')) {
    /**
     * Which panels this app user may open, and the actions inside each one.
     *
     * @return array<string, array{visible:bool, features:list<string>}>
     */
    function flutter_staff_panels_for_user(mysqli $conn, int $userId): array
    {
        $keys = flutter_staff_role_keys($conn, $userId);
        $catalog = flutter_staff_panel_catalog();
        $isBd = in_array('bd', $keys, true) || flutter_staff_user_is_bd_flag($conn, $userId);
        $isAdmin = in_array('admin', $keys, true);
        $isHost = flutter_staff_user_is_host($conn, $userId);
        $visible = [
            'admin' => $isAdmin,
            'bd' => $isBd,
            'host' => $isHost,
        ];
        $panels = [];
        foreach (['admin', 'bd', 'host'] as $panel) {
            $on = !empty($visible[$panel]);
            $panels[$panel] = [
                'visible' => $on,
                'features' => $on ? $catalog[$panel] : [],
            ];
        }
        return $panels;
    }
}

if (!function_exists('flutter_staff_load_user')) {
    function flutter_staff_load_user(mysqli $conn, int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        sa_center_ensure_schema($conn);
        $ref = (string) $userId;
        $stmt = $conn->prepare('
            SELECT id, name, username, unique_user_id, profile_url, country, phone, sa_whatsapp
            FROM users
            WHERE CAST(id AS CHAR) = ? OR unique_user_id = ?
            LIMIT 1
        ');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('ss', $ref, $ref);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('flutter_staff_load_user_by_numeric_id')) {
    /** Resolve users.id only. unique_user_id is display-only. */
    function flutter_staff_load_user_by_numeric_id(mysqli $conn, int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        sa_center_ensure_schema($conn);
        $stmt = $conn->prepare('
            SELECT id, name, username, unique_user_id, profile_url, country, phone, sa_whatsapp
            FROM users
            WHERE id = ?
            LIMIT 1
        ');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('flutter_staff_find_user_by_any_id')) {
    /**
     * Resolve Flutter unique_user_id or internal users.id.
     * @param bool $preferUniqueDisplay Mall/VIP send: app types display unique first (e.g. 10).
     *                                  Ban forms keep users.id-first.
     * @return array{id:int,unique_user_id:?string,country:string}|null
     */
    function flutter_staff_find_user_by_any_id(mysqli $conn, $raw, bool $preferUniqueDisplay = false): ?array
    {
        $raw = trim((string) $raw);
        if ($raw === '' || $raw === '0') {
            return null;
        }
        try {
            $row = null;
            $loadById = static function (mysqli $conn, int $nid) use (&$row): void {
                $stmt = $conn->prepare('SELECT id, unique_user_id, country FROM users WHERE id = ? LIMIT 1');
                if ($stmt) {
                    $stmt->bind_param('i', $nid);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    $row = $res ? $res->fetch_assoc() : null;
                    $stmt->close();
                }
            };
            $loadByUnique = static function (mysqli $conn, string $uid) use (&$row): void {
                $stmt = $conn->prepare('SELECT id, unique_user_id, country FROM users WHERE unique_user_id = ? LIMIT 1');
                if ($stmt) {
                    $stmt->bind_param('s', $uid);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    $row = $res ? $res->fetch_assoc() : null;
                    $stmt->close();
                }
            };

            if ($preferUniqueDisplay) {
                // Display unique first (Send VIP / Send Car Receiver User ID).
                $loadByUnique($conn, $raw);
                if (!$row && ctype_digit($raw)) {
                    $loadById($conn, (int) $raw);
                }
            } else {
                // Numeric users.id first (Flutter ID Ban). unique_user_id is display-only fallback.
                if (ctype_digit($raw)) {
                    $loadById($conn, (int) $raw);
                }
                if (!$row) {
                    $loadByUnique($conn, $raw);
                }
            }
        } catch (Throwable $e) {
            error_log('flutter_staff_find_user_by_any_id: ' . $e->getMessage());
            return null;
        }
        if (!$row) {
            return null;
        }
        return [
            'id' => (int) $row['id'],
            'unique_user_id' => $row['unique_user_id'] ?? null,
            'country' => trim((string) ($row['country'] ?? '')),
        ];
    }
}

if (!function_exists('flutter_staff_ban_target_from_req')) {
    /**
     * @return array{ok:true,id:int,country:string}|array{ok:false,message:string}
     */
    function flutter_staff_ban_target_from_req(mysqli $conn, array $req, string $actorCountry = '', int $actorId = 0, bool $checkSelfBan = true): array
    {
        $raw = trim((string) ($req['target_user_id'] ?? $req['targetUserId'] ?? ''));
        if ($raw === '' || $raw === '0') {
            return ['ok' => false, 'message' => 'target_user_id required'];
        }
        $target = flutter_staff_find_user_by_any_id($conn, $raw);
        if (!$target) {
            return ['ok' => false, 'message' => 'User not found'];
        }
        $tid = (int) $target['id'];
        if ($checkSelfBan && $actorId > 0 && $tid === $actorId) {
            return ['ok' => false, 'message' => 'You cannot ban yourself'];
        }
        if ($actorCountry !== '' && strcasecmp($actorCountry, 'Global') !== 0) {
            $tc = trim((string) ($target['country'] ?? ''));
            if ($tc !== '' && strcasecmp($tc, 'Global') !== 0 && strcasecmp($tc, $actorCountry) !== 0) {
                return ['ok' => false, 'message' => 'Access denied for this country'];
            }
        }
        return ['ok' => true, 'id' => $tid, 'country' => (string) ($target['country'] ?? '')];
    }
}

if (!function_exists('flutter_staff_resolve_user_id')) {
    function flutter_staff_resolve_user_id(mysqli $conn, $raw): int
    {
        $row = flutter_staff_find_user_by_any_id($conn, $raw);
        return $row ? (int) $row['id'] : 0;
    }
}

if (!function_exists('flutter_staff_users_has_column')) {
    function flutter_staff_users_has_column(mysqli $conn, string $col, bool $refresh = false): bool
    {
        static $cache = [];
        if (!$refresh && array_key_exists($col, $cache)) {
            return $cache[$col];
        }
        $safe = preg_replace('/[^a-z0-9_]/i', '', $col) ?? '';
        if ($safe === '') {
            return $cache[$col] = false;
        }
        try {
            $q = $conn->query("SHOW COLUMNS FROM users LIKE '{$safe}'");
            $cache[$col] = ($q && $q->num_rows > 0);
        } catch (Throwable $e) {
            $cache[$col] = false;
        }
        return $cache[$col];
    }
}

if (!function_exists('flutter_staff_attach_account_ban')) {
    /** Align get_user_info.php with login.php ban flags (and auto-expire timed bans). */
    function flutter_staff_attach_account_ban(mysqli $conn, array &$user): void
    {
        $id = (int) ($user['id'] ?? 0);
        if ($id <= 0) {
            return;
        }
        $banned = (int) ($user['is_banned'] ?? 0) === 1;
        $expires = $user['ban_expires_at'] ?? null;
        if ($expires === null && isset($user['banned_until'])) {
            $expires = $user['banned_until'];
        }
        if ($banned && is_string($expires) && $expires !== '' && strtolower($expires) !== 'permanent') {
            try {
                if (new DateTime($expires) < new DateTime()) {
                    flutter_staff_ensure_ban_columns($conn);
                    $set = function_exists('flutter_staff_ban_clear_sql_set')
                        ? flutter_staff_ban_clear_sql_set($conn)
                        : ['is_banned = 0'];
                    if ($set !== []) {
                        $upd = $conn->prepare('UPDATE users SET ' . implode(', ', $set) . ' WHERE id = ?');
                        if ($upd) {
                            $upd->bind_param('i', $id);
                            $upd->execute();
                            $upd->close();
                        }
                    }
                    $banned = false;
                    $expires = null;
                    $user['ban_reason'] = null;
                    $user['banned_at'] = null;
                    $user['banned_by'] = null;
                    $user['ban_expires_at'] = null;
                }
            } catch (Throwable $e) {
                // keep stored values
            }
        }
        $user['is_banned'] = $banned ? 1 : 0;
        if ($banned) {
            $until = $expires;
            if ($until === null || $until === '') {
                $until = 'permanent';
            }
            $user['banned_until'] = $until;
            $user['ban_expires_at'] = ($expires === null || $expires === '') ? null : $expires;
        } else {
            $user['banned_until'] = null;
        }
    }
}

if (!function_exists('flutter_staff_ensure_ban_columns')) {
    function flutter_staff_ensure_ban_columns(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        // Do not use ADD COLUMN IF NOT EXISTS — MySQL 5.7 / some MariaDB builds throw (HTTP 500 under PHP 8.1+ mysqli).
        $wanted = [
            'is_banned' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'ban_reason' => 'VARCHAR(500) NULL',
            'ban_expires_at' => 'DATETIME NULL',
            'banned_at' => 'DATETIME NULL',
            'banned_by' => 'INT NULL',
            'banned_by_role' => 'VARCHAR(64) NULL',
            'ban_duration' => 'VARCHAR(32) NULL',
        ];
        foreach ($wanted as $col => $ddl) {
            if (flutter_staff_users_has_column($conn, $col)) {
                continue;
            }
            try {
                $conn->query("ALTER TABLE users ADD COLUMN {$col} {$ddl}");
            } catch (Throwable $e) {
                error_log('flutter_staff_ensure_ban_columns: ' . $e->getMessage());
            }
            flutter_staff_users_has_column($conn, $col, true);
        }
    }
}

if (!function_exists('flutter_staff_resolve_actor_id')) {
    /**
     * Prefer explicit actor fields; admin_id/sent_by_admin_id accepted as APP user id for Flutter Bearer.
     */
    function flutter_staff_resolve_actor_id(array $req): int
    {
        foreach ([
            'actor_user_id', 'actorUserId', 'super_admin_user_id', 'admin_user_id',
            'staff_user_id', 'sent_by_admin_id', 'admin_id',
        ] as $key) {
            $v = (int) ($req[$key] ?? 0);
            if ($v > 0) {
                return $v;
            }
        }
        // Only use user_id as actor when no separate target is present
        $uid = (int) ($req['user_id'] ?? $req['userId'] ?? 0);
        $target = (int) ($req['target_user_id'] ?? $req['targetUserId'] ?? 0);
        if ($uid > 0 && $target <= 0 && empty($req['new_unique_id']) && empty($req['item_id'])) {
            return $uid;
        }
        return $uid > 0 && $target > 0 ? $uid : ($uid > 0 ? $uid : 0);
    }
}

if (!function_exists('flutter_staff_require_actor')) {
    /**
     * @param list<string> $allowedKeys
     * @return array{user:array,staff_key:string,country:string,role_keys:array}
     */
    function flutter_staff_require_actor(mysqli $conn, array $req, array $allowedKeys, string $perm = ''): array
    {
        if (!flutter_staff_bearer_ok()) {
            http_response_code(401);
            echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
            exit;
        }
        $actorId = flutter_staff_resolve_actor_id($req);
        if ($actorId <= 0) {
            // fallback: user_id when calling center dashboards
            $actorId = (int) ($req['user_id'] ?? $req['userId'] ?? 0);
        }
        if ($actorId <= 0) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'actor_user_id (or admin_id as app user id) is required']);
            exit;
        }
        $user = flutter_staff_load_user($conn, $actorId);
        if (!$user) {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'Staff user not found']);
            exit;
        }
        $internalId = (int) $user['id'];
        $keys = flutter_staff_role_keys($conn, $internalId);
        $requestedRole = '';
        if (isset($req['actor_role']) && is_string($req['actor_role'])) {
            $requestedRole = trim((string) $req['actor_role']);
        } elseif (isset($req['staff_key']) && is_string($req['staff_key'])) {
            $requestedRole = trim((string) $req['staff_key']);
        }
        $requestedRole = strtolower($requestedRole);
        $primary = '';
        if ($requestedRole !== '' && in_array($requestedRole, $allowedKeys, true) && in_array($requestedRole, $keys, true)) {
            $primary = $requestedRole;
        }
        if ($primary === '') {
            foreach ($allowedKeys as $want) {
                if (in_array($want, $keys, true)) {
                    $primary = $want;
                    break;
                }
            }
        }
        if ($primary === '') {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Staff role required']);
            exit;
        }
        if ($perm !== '' && !flutter_staff_has_perm($primary, $perm)) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Permission denied: ' . $perm]);
            exit;
        }
        return [
            'user' => $user,
            'staff_key' => $primary,
            'country' => trim((string) ($user['country'] ?? '')),
            'role_keys' => $keys,
        ];
    }
}

if (!function_exists('flutter_staff_require_target_country')) {
    /**
     * @param int|string $targetUserId unique_user_id or internal users.id
     * @param bool $preferUniqueDisplay true for Send VIP / mall send (display ID)
     * @return int resolved internal users.id
     */
    function flutter_staff_require_target_country(
        mysqli $conn,
        string $actorCountry,
        $targetUserId,
        bool $preferUniqueDisplay = false
    ): int {
        $raw = trim((string) $targetUserId);
        if ($raw === '' || $raw === '0') {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'target_user_id required']);
            exit;
        }
        $target = flutter_staff_find_user_by_any_id($conn, $raw, $preferUniqueDisplay);
        if (!$target) {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'User not found']);
            exit;
        }
        $targetId = (int) $target['id'];
        if ($actorCountry === '' || strcasecmp($actorCountry, 'Global') === 0) {
            return $targetId;
        }
        $targetCountry = $target['country'];
        if ($targetCountry === '' || strcasecmp($targetCountry, 'Global') === 0) {
            return $targetId;
        }
        if (strcasecmp($targetCountry, $actorCountry) !== 0) {
            http_response_code(403);
            echo json_encode([
                'status' => 'error',
                'message' => 'Access denied for this country',
                'target_country' => $targetCountry,
                'actor_country' => $actorCountry,
                'resolved_user_id' => $targetId,
            ]);
            exit;
        }
        return $targetId;
    }
}

if (!function_exists('flutter_staff_parse_ban_days')) {
    /** @return array{0:int,1:string} days (0=permanent), reason label */
    function flutter_staff_parse_ban_days(array $req): array
    {
        $raw = $req['ban_duration'] ?? $req['duration'] ?? 3;
        if (is_numeric($raw)) {
            $days = (int) $raw;
            return [$days < 0 ? 0 : $days, $days > 0 ? "{$days} days" : 'permanent'];
        }
        $s = strtolower(trim((string) $raw));
        $s = str_replace([' ', '_'], '', $s);
        if (in_array($s, ['permanent', 'perm', 'forever', '0days', '0'], true)) {
            return [0, 'permanent'];
        }
        if ($s === 'custom' || $s === 'customdays') {
            $days = max(1, (int) ($req['custom_days'] ?? $req['customDays'] ?? 1));
            return [$days, "{$days} days"];
        }
        if (preg_match('/^(\d+)days?$/', $s, $m)) {
            return [(int) $m[1], $m[1] . ' days'];
        }
        if (preg_match('/^(\d+)$/', $s, $m)) {
            return [(int) $m[1], $m[1] . ' days'];
        }
        return [3, '3 days'];
    }
}

if (!function_exists('flutter_staff_ban_duration_token')) {
    /** App tokens: 3days | 7days | 30days | permanent | custom */
    function flutter_staff_ban_duration_token(array $req, int $days): string
    {
        $s = strtolower(str_replace([' ', '_'], '', trim((string) ($req['ban_duration'] ?? $req['duration'] ?? ''))));
        if (in_array($s, ['3days', '7days', '30days', 'permanent', 'custom'], true)) {
            return $s;
        }
        if ($days <= 0) {
            return 'permanent';
        }
        if (in_array($days, [3, 7, 30], true)) {
            return $days . 'days';
        }
        return 'custom';
    }
}

if (!function_exists('flutter_staff_apply_ban')) {
    /**
     * Same account-ban flags as login.php / suspend: is_banned, ban_reason, ban_expires_at.
     * Permanent → NULL expiry (not a far-future date). banned_by = staff users.id, banned_by_role = staff key.
     *
     * @return array{ok:bool,http?:int,message:string,banned_until?:string|null,ban_expires_at?:string|null,ban_duration?:string}
     */
    function flutter_staff_apply_ban(
        mysqli $conn,
        int $targetId,
        int $days,
        string $reason,
        int $bannedBy = 0,
        string $durationToken = '',
        string $bannedByRole = ''
    ): array {
        if ($targetId <= 0) {
            return ['ok' => false, 'http' => 200, 'message' => 'target_user_id required'];
        }
        require_once __DIR__ . '/anti_ban_helper.php';
        assertUserNotAntiBanProtected($conn, $targetId);
        try {
            flutter_staff_ensure_ban_columns($conn);
            $chk = $conn->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
            if (!$chk) {
                return ['ok' => false, 'http' => 200, 'message' => 'Ban failed'];
            }
            $chk->bind_param('i', $targetId);
            $chk->execute();
            $exists = (bool) $chk->get_result()->fetch_assoc();
            $chk->close();
            if (!$exists) {
                return ['ok' => false, 'http' => 200, 'message' => 'User not found'];
            }

            $timed = $days > 0;
            $banUntil = $timed ? date('Y-m-d H:i:s', strtotime("+{$days} days")) : null;
            if ($durationToken === '') {
                $durationToken = $timed ? ($days . 'days') : 'permanent';
            }

            if (!flutter_staff_users_has_column($conn, 'is_banned')) {
                return ['ok' => false, 'http' => 200, 'message' => 'Ban failed'];
            }
            $set = ['is_banned = 1'];
            $types = '';
            $params = [];
            if (flutter_staff_users_has_column($conn, 'ban_expires_at')) {
                if ($timed) {
                    $set[] = 'ban_expires_at = ?';
                    $types .= 's';
                    $params[] = $banUntil;
                } else {
                    $set[] = 'ban_expires_at = NULL';
                }
            }
            if (flutter_staff_users_has_column($conn, 'banned_until')) {
                if ($timed) {
                    $set[] = 'banned_until = ?';
                    $types .= 's';
                    $params[] = $banUntil;
                } else {
                    $set[] = 'banned_until = NULL';
                }
            }
            if (flutter_staff_users_has_column($conn, 'ban_reason')) {
                $set[] = 'ban_reason = ?';
                $types .= 's';
                $params[] = $reason;
            }
            if (flutter_staff_users_has_column($conn, 'ban_duration')) {
                $set[] = 'ban_duration = ?';
                $types .= 's';
                $params[] = $durationToken;
            }
            if (flutter_staff_users_has_column($conn, 'banned_at')) {
                $set[] = 'banned_at = NOW()';
            }
            if ($bannedBy > 0 && flutter_staff_users_has_column($conn, 'banned_by')) {
                $set[] = 'banned_by = ?';
                $types .= 'i';
                $params[] = $bannedBy;
            }
            $bannedByRole = strtolower(trim($bannedByRole));
            if ($bannedByRole !== '' && flutter_staff_users_has_column($conn, 'banned_by_role')) {
                $set[] = 'banned_by_role = ?';
                $types .= 's';
                $params[] = $bannedByRole;
            }
            if (flutter_staff_users_has_column($conn, 'total_bans')) {
                $set[] = 'total_bans = IFNULL(total_bans, 0) + 1';
            }
            $types .= 'i';
            $params[] = $targetId;

            $sql = 'UPDATE users SET ' . implode(', ', $set) . ' WHERE id = ? AND anti_ban = 0';
            $upd = $conn->prepare($sql);
            if (!$upd) {
                return ['ok' => false, 'http' => 200, 'message' => 'Ban failed'];
            }
            $upd->bind_param($types, ...$params);
            $upd->execute();
            if ($upd->affected_rows === 0) {
                assertUserNotAntiBanProtected($conn, $targetId);
            }
            $upd->close();

            $untilOut = $timed ? $banUntil : 'permanent';
            return [
                'ok' => true,
                'banned_until' => $untilOut,
                'ban_expires_at' => $banUntil,
                'ban_duration' => $durationToken,
                'message' => $timed ? "User banned for {$days} days." : 'User permanently banned.',
            ];
        } catch (Throwable $e) {
            error_log('flutter_staff_apply_ban: ' . $e->getMessage());
            return ['ok' => false, 'http' => 200, 'message' => 'Ban failed'];
        }
    }
}

if (!function_exists('flutter_staff_ban_clear_sql_set')) {
    /** @return list<string> */
    function flutter_staff_ban_clear_sql_set(mysqli $conn): array
    {
        $set = [];
        if (flutter_staff_users_has_column($conn, 'is_banned')) {
            $set[] = 'is_banned = 0';
        }
        if (flutter_staff_users_has_column($conn, 'banned_until')) {
            $set[] = 'banned_until = NULL';
        }
        if (flutter_staff_users_has_column($conn, 'ban_expires_at')) {
            $set[] = 'ban_expires_at = NULL';
        }
        if (flutter_staff_users_has_column($conn, 'ban_reason')) {
            $set[] = 'ban_reason = NULL';
        }
        if (flutter_staff_users_has_column($conn, 'ban_duration')) {
            $set[] = 'ban_duration = NULL';
        }
        if (flutter_staff_users_has_column($conn, 'banned_by')) {
            $set[] = 'banned_by = NULL';
        }
        if (flutter_staff_users_has_column($conn, 'banned_by_role')) {
            $set[] = 'banned_by_role = NULL';
        }
        if (flutter_staff_users_has_column($conn, 'banned_at')) {
            $set[] = 'banned_at = NULL';
        }
        if (flutter_staff_users_has_column($conn, 'last_unban_at')) {
            $set[] = 'last_unban_at = NOW()';
        }
        return $set;
    }
}

if (!function_exists('flutter_staff_expire_due_bans')) {
    function flutter_staff_expire_due_bans(mysqli $conn, int $bannedBy = 0): void
    {
        flutter_staff_ensure_ban_columns($conn);
        if (!flutter_staff_users_has_column($conn, 'is_banned') || !flutter_staff_users_has_column($conn, 'ban_expires_at')) {
            return;
        }
        $set = flutter_staff_ban_clear_sql_set($conn);
        if ($set === []) {
            return;
        }
        $sql = 'UPDATE users SET ' . implode(', ', $set)
            . ' WHERE is_banned = 1 AND ban_expires_at IS NOT NULL AND ban_expires_at < NOW()';
        if ($bannedBy > 0 && flutter_staff_users_has_column($conn, 'banned_by')) {
            $sql .= ' AND banned_by = ' . (int) $bannedBy;
        }
        try {
            $conn->query($sql);
        } catch (Throwable $e) {
            error_log('flutter_staff_expire_due_bans: ' . $e->getMessage());
        }
    }
}

if (!function_exists('flutter_staff_apply_unban')) {
    /**
     * @return array{ok:bool,http?:int,message:string}
     */
    function flutter_staff_apply_unban(mysqli $conn, int $targetId, int $actorId = 0, string $actorRole = ''): array
    {
        if ($targetId <= 0) {
            return ['ok' => false, 'http' => 200, 'message' => 'target_user_id required'];
        }
        try {
            flutter_staff_ensure_ban_columns($conn);
            $hasRoleCol = flutter_staff_users_has_column($conn, 'banned_by_role');
            $selectSql = $hasRoleCol
                ? 'SELECT id, is_banned, banned_by, banned_by_role FROM users WHERE id = ? LIMIT 1'
                : 'SELECT id, is_banned, banned_by FROM users WHERE id = ? LIMIT 1';
            $chk = $conn->prepare($selectSql);
            if (!$chk) {
                return ['ok' => false, 'http' => 200, 'message' => 'Unban failed'];
            }
            $chk->bind_param('i', $targetId);
            $chk->execute();
            $row = $chk->get_result()->fetch_assoc();
            $chk->close();
            if (!$row) {
                return ['ok' => false, 'http' => 200, 'message' => 'User not found'];
            }
            if ($actorId > 0) {
                $owner = (int) ($row['banned_by'] ?? 0);
                if ($owner !== $actorId) {
                    return ['ok' => false, 'http' => 200, 'message' => 'You can only unban users you banned'];
                }
            }
            $actorRole = strtolower(trim($actorRole));
            if ($actorRole !== '' && $hasRoleCol) {
                $banRole = strtolower(trim((string) ($row['banned_by_role'] ?? '')));
                if ($banRole !== '' && $banRole !== $actorRole) {
                    return ['ok' => false, 'http' => 200, 'message' => 'You can only unban users you banned'];
                }
            }

            $set = flutter_staff_ban_clear_sql_set($conn);
            if ($set === []) {
                return ['ok' => false, 'http' => 200, 'message' => 'Unban failed'];
            }
            $upd = $conn->prepare('UPDATE users SET ' . implode(', ', $set) . ' WHERE id = ?');
            if (!$upd) {
                return ['ok' => false, 'http' => 200, 'message' => 'Unban failed'];
            }
            $upd->bind_param('i', $targetId);
            $upd->execute();
            $upd->close();
            return ['ok' => true, 'message' => 'User unbanned successfully.'];
        } catch (Throwable $e) {
            error_log('flutter_staff_apply_unban: ' . $e->getMessage());
            return ['ok' => false, 'http' => 200, 'message' => 'Unban failed'];
        }
    }
}

if (!function_exists('flutter_staff_banned_list')) {
    /**
     * Users this staff banned (banned_by + banned_by_role). Not the full catalog.
     *
     * @return array{total:int,users:list<array<string,mixed>>}
     */
    function flutter_staff_banned_list(
        mysqli $conn,
        int $actorId,
        int $limit = 50,
        int $offset = 0,
        string $actorRole = ''
    ): array {
        flutter_staff_ensure_ban_columns($conn);
        flutter_staff_expire_due_bans($conn, $actorId);
        $limit = max(1, min(200, $limit));
        $offset = max(0, $offset);
        $empty = ['total' => 0, 'users' => []];
        if ($actorId <= 0 || !flutter_staff_users_has_column($conn, 'banned_by')) {
            return $empty;
        }

        $actorRole = strtolower(trim($actorRole));
        $hasRoleCol = flutter_staff_users_has_column($conn, 'banned_by_role');
        $roleFilter = '';
        if ($actorRole !== '' && $hasRoleCol) {
            $roleFilter = ' AND u.banned_by_role = ?';
        }

        $active = 'u.is_banned = 1 AND u.banned_by = ?' . $roleFilter
            . ' AND (u.ban_expires_at IS NULL OR u.ban_expires_at > NOW())';
        $cnt = $conn->prepare("SELECT COUNT(*) AS c FROM users u WHERE {$active}");
        if (!$cnt) {
            return $empty;
        }
        if ($actorRole !== '' && $hasRoleCol) {
            $cnt->bind_param('is', $actorId, $actorRole);
        } else {
            $cnt->bind_param('i', $actorId);
        }
        $cnt->execute();
        $total = (int) (($cnt->get_result()->fetch_assoc()['c'] ?? 0));
        $cnt->close();

        $hasUntil = flutter_staff_users_has_column($conn, 'banned_until');
        $hasDur = flutter_staff_users_has_column($conn, 'ban_duration');
        $untilExpr = $hasUntil ? 'u.banned_until' : 'NULL';
        $durExpr = $hasDur ? 'u.ban_duration' : 'NULL';
        $roleSelect = $hasRoleCol ? 'u.banned_by_role' : 'NULL AS banned_by_role';
        $sql = "SELECT u.id, u.unique_user_id, u.name, u.profile_url, {$durExpr} AS ban_duration,
                u.ban_expires_at, {$untilExpr} AS banned_until_col, u.ban_reason, u.banned_at, u.banned_by, {$roleSelect}
            FROM users u
            WHERE {$active}
            ORDER BY u.banned_at DESC, u.id DESC
            LIMIT ? OFFSET ?";
        $st = $conn->prepare($sql);
        if (!$st) {
            return ['total' => $total, 'users' => []];
        }
        if ($actorRole !== '' && $hasRoleCol) {
            $st->bind_param('isii', $actorId, $actorRole, $limit, $offset);
        } else {
            $st->bind_param('iii', $actorId, $limit, $offset);
        }
        $st->execute();
        $res = $st->get_result();
        $users = [];
        while ($row = $res->fetch_assoc()) {
            $expires = $row['ban_expires_at'] ?? null;
            $untilCol = $row['banned_until_col'] ?? null;
            $until = $expires ?: $untilCol;
            $dur = trim((string) ($row['ban_duration'] ?? ''));
            if ($dur === '') {
                $dur = ($until === null || $until === '') ? 'permanent' : 'custom';
            }
            $profile = (string) ($row['profile_url'] ?? '');
            if ($profile !== '' && function_exists('mobile_absolutize_url')) {
                $profile = mobile_absolutize_url($profile);
            }
            $users[] = [
                'user_id' => (int) $row['id'],
                'unique_user_id' => $row['unique_user_id'] ?? '',
                'name' => $row['name'] ?? '',
                'profile_url' => $profile,
                'ban_duration' => $dur,
                'banned_until' => ($until === null || $until === '') ? 'permanent' : $until,
                'ban_reason' => $row['ban_reason'] ?? '',
                'banned_at' => $row['banned_at'] ?? null,
                'banned_by_admin_id' => (int) ($row['banned_by'] ?? $actorId),
                'banned_by_role' => (string) ($row['banned_by_role'] ?? ''),
            ];
        }
        $st->close();
        return ['total' => $total, 'users' => $users];
    }
}

if (!function_exists('flutter_staff_role_label')) {
    function flutter_staff_role_label(string $key): string
    {
        $map = [
            'manager' => 'Manager',
            'super_admin' => 'Super Admin',
            'admin' => 'Admin',
            'assistant_manager' => 'Assistant Manager',
            'bd' => 'BD',
        ];
        return $map[$key] ?? $key;
    }
}

if (!function_exists('flutter_staff_assignable_roles')) {
    /** @return list<string> staff keys this actor may assign */
    function flutter_staff_assignable_roles(string $actorKey): array
    {
        $map = [
            'bd' => [],
            'admin' => ['bd'],
            'super_admin' => ['admin', 'bd'],
            'assistant_manager' => ['super_admin', 'admin', 'bd'],
            'manager' => ['assistant_manager', 'super_admin', 'admin', 'bd'],
        ];
        return $map[$actorKey] ?? [];
    }
}

if (!function_exists('flutter_staff_can_assign_role')) {
    function flutter_staff_can_assign_role(string $actorKey, string $targetKey): bool
    {
        return in_array($targetKey, flutter_staff_assignable_roles($actorKey), true);
    }
}

if (!function_exists('flutter_staff_same_country')) {
    function flutter_staff_same_country(string $actorCountry, string $targetCountry): bool
    {
        $a = trim($actorCountry);
        $t = trim($targetCountry);
        if ($a === '' || strcasecmp($a, 'Global') === 0) {
            return false;
        }
        if ($t === '' || strcasecmp($t, 'Global') === 0) {
            return false;
        }
        return strcasecmp($a, $t) === 0;
    }
}

if (!function_exists('flutter_staff_is_country_manager')) {
    /** Manager is the only Flutter hat with country-wide list/work scope. */
    function flutter_staff_is_country_manager(string $staffKey): bool
    {
        return strtolower(trim($staffKey)) === 'manager';
    }
}

if (!function_exists('flutter_staff_normalize_scope_country')) {
    /**
     * Exact country for Manager country-wide queries.
     * Empty / Global / all → '' (fail closed; never world dump).
     */
    function flutter_staff_normalize_scope_country(string $country): string
    {
        $c = trim($country);
        if ($c === '' || strcasecmp($c, 'Global') === 0 || strcasecmp($c, 'all') === 0) {
            return '';
        }
        if (function_exists('agency_country_normalize')) {
            $n = agency_country_normalize($c);
            if ($n === '' || strcasecmp($n, 'Global') === 0) {
                return '';
            }
            return $n;
        }
        if (function_exists('country_visibility_normalize')) {
            $n = country_visibility_normalize($c);
            if ($n === null || $n === '' || strcasecmp((string) $n, 'Global') === 0) {
                return '';
            }
            return (string) $n;
        }
        return $c;
    }
}

if (!function_exists('flutter_staff_country_agency_ids')) {
    /**
     * All agency ids with exact agencies.country match (no Global/NULL widening).
     * @return list<int>
     */
    function flutter_staff_country_agency_ids(mysqli $conn, string $country): array
    {
        $c = flutter_staff_normalize_scope_country($country);
        if ($c === '') {
            return [];
        }
        $st = $conn->prepare('SELECT id FROM agencies WHERE country = ? ORDER BY id DESC LIMIT 5000');
        if (!$st) {
            return [];
        }
        $st->bind_param('s', $c);
        $st->execute();
        $res = $st->get_result();
        $ids = [];
        while ($row = $res->fetch_assoc()) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        $st->close();
        return $ids;
    }
}

if (!function_exists('flutter_staff_country_staff')) {
    /**
     * Staff in country with the given staff keys (e.g. SA/Admin/AM/BD).
     * Exact users.country match; excludes Manager unless requested.
     *
     * @param list<string> $roleKeys
     * @return list<array{
     *   user_id:int,unique_user_id:string,name:string,username:string,country:string,
     *   profile_url:string,role:string,staff_key:string,assigned_by:int,assigned_by_role:string
     * }>
     */
    function flutter_staff_country_staff(mysqli $conn, string $country, array $roleKeys): array
    {
        $c = flutter_staff_normalize_scope_country($country);
        if ($c === '') {
            return [];
        }
        $keys = [];
        foreach ($roleKeys as $k) {
            $k = strtolower(trim((string) $k));
            if ($k !== '') {
                $keys[$k] = true;
            }
        }
        $keys = array_keys($keys);
        if ($keys === []) {
            return [];
        }
        flutter_staff_seed_roles($conn);
        $labels = array_map('flutter_staff_role_label', $keys);
        $placeholders = implode(',', array_fill(0, count($labels), '?'));
        $sql = "
            SELECT u.id, u.unique_user_id, u.name, u.username, u.country, u.profile_url,
                   r.name AS role_name, ur.assigned_by, ur.assigned_by_role
            FROM user_roles ur
            INNER JOIN roles r ON r.id = ur.role_id
            INNER JOIN users u ON u.id = ur.user_id
            WHERE r.name IN ($placeholders)
              AND u.country = ?
            ORDER BY r.name ASC, u.id DESC
            LIMIT 500
        ";
        $st = $conn->prepare($sql);
        if (!$st) {
            return [];
        }
        $types = str_repeat('s', count($labels)) . 's';
        $params = array_merge($labels, [$c]);
        $st->bind_param($types, ...$params);
        $st->execute();
        $res = $st->get_result();
        $out = [];
        $seen = [];
        while ($row = $res->fetch_assoc()) {
            $uid = (int) ($row['id'] ?? 0);
            $roleRaw = (string) ($row['role_name'] ?? '');
            if (function_exists('fsh_normalize_target_role')) {
                $roleKey = fsh_normalize_target_role($roleRaw);
            } else {
                $n = flutter_staff_normalize_role($roleRaw);
                if ($n === 'manager' || $n === 'generalmanager' || $n === 'mgr') {
                    $roleKey = 'manager';
                } elseif ($n === 'superadmin' || strpos($n, 'superadmin') !== false) {
                    $roleKey = 'super_admin';
                } elseif ($n === 'assistantmanager' || strpos($n, 'assistantmanager') !== false) {
                    $roleKey = 'assistant_manager';
                } elseif ($n === 'bd' || $n === 'bdadmin' || strpos($n, 'bdadmin') !== false) {
                    $roleKey = 'bd';
                } elseif (
                    $n === 'admin' || $n === 'subadmin' || $n === 'subadminuser'
                    || $n === 'countryhead' || $n === 'countryheadmanager'
                ) {
                    $roleKey = 'admin';
                } else {
                    $roleKey = '';
                }
            }
            if ($uid <= 0 || $roleKey === '' || !in_array($roleKey, $keys, true)) {
                continue;
            }
            $pack = $uid . ':' . $roleKey;
            if (isset($seen[$pack])) {
                continue;
            }
            $seen[$pack] = true;
            $out[] = [
                'user_id' => $uid,
                'unique_user_id' => (string) ($row['unique_user_id'] ?? ''),
                'name' => (string) ($row['name'] ?? ''),
                'username' => (string) ($row['username'] ?? ''),
                'country' => (string) ($row['country'] ?? ''),
                'profile_url' => (string) ($row['profile_url'] ?? ''),
                'role' => flutter_staff_role_label($roleKey),
                'staff_key' => $roleKey,
                'assigned_by' => (int) ($row['assigned_by'] ?? 0),
                'assigned_by_role' => (string) ($row['assigned_by_role'] ?? ''),
            ];
        }
        $st->close();
        return $out;
    }
}

if (!function_exists('flutter_staff_country_totals')) {
    /**
     * Country-wide work totals for Manager Center (same shape as flutter_staff_tree_totals).
     * @return array{tree_this_month_diamonds:int,tree_last_month_diamonds:int,tree_active_hosts:int,agency_ids:list<int>}
     */
    function flutter_staff_country_totals(mysqli $conn, string $country): array
    {
        $emptyResult = [
            'tree_this_month_diamonds' => 0,
            'tree_last_month_diamonds' => 0,
            'tree_active_hosts' => 0,
            'agency_ids' => [],
        ];
        $agencyIds = flutter_staff_country_agency_ids($conn, $country);
        if ($agencyIds === []) {
            return $emptyResult;
        }

        $treeThisMonth = 0.0;
        $treeLastMonth = 0.0;
        $treeActiveHosts = 0;
        foreach ($agencyIds as $aid) {
            $agStats = flutter_staff_agency_month_stats($conn, (int) $aid);
            $treeThisMonth += (float) ($agStats['this_month_agency_diamonds'] ?? 0);
            $treeLastMonth += (float) ($agStats['last_month_agency_diamonds'] ?? 0);
            $treeActiveHosts += (int) ($agStats['active_hosts'] ?? 0);
        }

        if (!function_exists('agency_salary_country_is_pakistan')) {
            require_once __DIR__ . '/agency_salary_helper.php';
        }
        // Manager Center salary is diamonds × $0.80 / 1M. Pakistan work shows as 0.
        $zeroWork = agency_salary_country_is_pakistan($country);

        return [
            'tree_this_month_diamonds' => $zeroWork ? 0 : (int) round($treeThisMonth),
            'tree_last_month_diamonds' => $zeroWork ? 0 : (int) round($treeLastMonth),
            'tree_active_hosts' => $treeActiveHosts,
            'agency_ids' => $agencyIds,
        ];
    }
}

if (!function_exists('flutter_staff_country_created_agency_ids')) {
    /**
     * Agencies in this country that a staff role created.
     * Unassigned agencies are not included.
     *
     * @return list<int>
     */
    function flutter_staff_country_created_agency_ids(mysqli $conn, string $country): array
    {
        $c = flutter_staff_normalize_scope_country($country);
        if ($c === '') {
            return [];
        }
        $st = $conn->prepare("
            SELECT id FROM agencies
            WHERE country = ?
              AND created_by_admin_id > 0
              AND TRIM(IFNULL(created_by_role, '')) <> ''
            ORDER BY id DESC
            LIMIT 5000
        ");
        if (!$st) {
            return [];
        }
        $st->bind_param('s', $c);
        $st->execute();
        $res = $st->get_result();
        $ids = [];
        while ($row = $res->fetch_assoc()) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        $st->close();
        return $ids;
    }
}

if (!function_exists('flutter_staff_country_created_totals')) {
    /**
     * Current-month work of agencies created by staff in this country.
     * Shown on the Manager. Other roles keep their own tree.
     *
     * @return array{tree_this_month_diamonds:int,tree_last_month_diamonds:int,tree_active_hosts:int,agency_ids:list<int>}
     */
    function flutter_staff_country_created_totals(mysqli $conn, string $country): array
    {
        $emptyResult = [
            'tree_this_month_diamonds' => 0,
            'tree_last_month_diamonds' => 0,
            'tree_active_hosts' => 0,
            'agency_ids' => [],
        ];
        $agencyIds = flutter_staff_country_created_agency_ids($conn, $country);
        if ($agencyIds === []) {
            return $emptyResult;
        }
        if (!function_exists('agency_month_stats_batch')) {
            require_once __DIR__ . '/agency_salary_helper.php';
        }
        $batch = agency_month_stats_batch($conn, $agencyIds, 'Asia/Karachi');
        $thisMonth = 0;
        $lastMonth = 0;
        foreach ($agencyIds as $aid) {
            $thisMonth += (int) ($batch[$aid]['this_month_agency_diamonds'] ?? 0);
            $lastMonth += (int) ($batch[$aid]['last_month_agency_diamonds'] ?? 0);
        }
        return [
            'tree_this_month_diamonds' => $thisMonth,
            'tree_last_month_diamonds' => $lastMonth,
            'tree_active_hosts' => 0,
            'agency_ids' => $agencyIds,
        ];
    }
}

if (!function_exists('flutter_staff_ensure_assign_schema')) {
    function flutter_staff_ensure_assign_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        flutter_staff_seed_roles($conn);
        $cols = [];
        $res = @$conn->query('SHOW COLUMNS FROM user_roles');
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $cols[strtolower((string) ($row['Field'] ?? ''))] = true;
            }
        }
        if (empty($cols['assigned_by'])) {
            @$conn->query('ALTER TABLE user_roles ADD COLUMN assigned_by INT NULL DEFAULT NULL');
        }
        if (empty($cols['assigned_by_role'])) {
            @$conn->query("ALTER TABLE user_roles ADD COLUMN assigned_by_role VARCHAR(64) NULL DEFAULT NULL");
        }
        if (empty($cols['assigned_at'])) {
            @$conn->query('ALTER TABLE user_roles ADD COLUMN assigned_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP');
        }
    }
}

if (!function_exists('flutter_staff_role_id_by_key')) {
    function flutter_staff_role_id_by_key(mysqli $conn, string $staffKey): int
    {
        flutter_staff_seed_roles($conn);
        $name = flutter_staff_role_label($staffKey);
        $st = $conn->prepare('SELECT id FROM roles WHERE name = ? LIMIT 1');
        if (!$st) {
            return 0;
        }
        $st->bind_param('s', $name);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
        if ($row) {
            return (int) $row['id'];
        }
        $ins = $conn->prepare('INSERT INTO roles (name) VALUES (?)');
        if (!$ins) {
            return 0;
        }
        $ins->bind_param('s', $name);
        $ins->execute();
        $id = (int) $ins->insert_id;
        $ins->close();
        return $id;
    }
}

if (!function_exists('flutter_staff_assign_role')) {
    /**
     * @return array{ok:bool,http:int,message:string,already?:bool}
     */
    function flutter_staff_assign_role(mysqli $conn, int $actorId, int $targetId, string $targetKey, string $actorRole = ''): array
    {
        flutter_staff_ensure_assign_schema($conn);
        $roleId = flutter_staff_role_id_by_key($conn, $targetKey);
        if ($roleId <= 0 || $targetId <= 0) {
            return ['ok' => false, 'http' => 400, 'message' => 'Invalid role or user'];
        }
        $actorRole = strtolower(trim($actorRole));
        if (function_exists('agency_approval_staff_role_key') && $actorRole !== '') {
            $actorRole = agency_approval_staff_role_key($actorRole);
        }
        if ($actorRole === '') {
            return ['ok' => false, 'http' => 400, 'message' => 'actor_role required to assign staff under a role hat'];
        }
        $chk = $conn->prepare('SELECT id FROM user_roles WHERE user_id = ? AND role_id = ? LIMIT 1');
        $chk->bind_param('ii', $targetId, $roleId);
        $chk->execute();
        $existing = $chk->get_result()->fetch_assoc();
        $chk->close();
        if ($existing) {
            try {
                if (!function_exists('user_tag_sync_staff_role') && is_file(__DIR__ . '/user_tag_helper.php')) {
                    require_once __DIR__ . '/user_tag_helper.php';
                }
                if (function_exists('user_tag_sync_staff_role')) {
                    user_tag_sync_staff_role($conn, $targetId, flutter_staff_role_label($targetKey));
                }
            } catch (Throwable $tagErr) {
                error_log('flutter_staff_assign_role tag sync error: ' . $tagErr->getMessage());
            }
            $label = flutter_staff_role_label($targetKey);
            return ['ok' => true, 'http' => 200, 'message' => $label . ' is already assigned', 'already' => true];
        }
        $ins = $conn->prepare('INSERT INTO user_roles (user_id, role_id, assigned_by, assigned_by_role) VALUES (?, ?, ?, ?)');
        if (!$ins) {
            return ['ok' => false, 'http' => 500, 'message' => 'Failed to assign role'];
        }
        $ins->bind_param('iiis', $targetId, $roleId, $actorId, $actorRole);
        $ok = $ins->execute();
        $ins->close();
        if (!$ok) {
            return ['ok' => false, 'http' => 500, 'message' => 'Failed to assign role'];
        }
        try {
            if (!function_exists('user_tag_sync_staff_role') && is_file(__DIR__ . '/user_tag_helper.php')) {
                require_once __DIR__ . '/user_tag_helper.php';
            }
            if (function_exists('user_tag_sync_staff_role')) {
                user_tag_sync_staff_role($conn, $targetId, flutter_staff_role_label($targetKey));
            }
        } catch (Throwable $tagErr) {
            error_log('flutter_staff_assign_role tag sync error: ' . $tagErr->getMessage());
        }
        if ($actorId === $targetId) {
            flutter_staff_notify_self_assigned($conn, $targetId, $targetKey);
        }
        return ['ok' => true, 'http' => 200, 'message' => 'Role assigned'];
    }
}

if (!function_exists('flutter_staff_notify_self_assigned')) {
    /** System inbox note when a staff member assigns a new role to their own account. */
    function flutter_staff_notify_self_assigned(mysqli $conn, int $userId, string $targetKey): void
    {
        if ($userId <= 0 || $targetKey === '') {
            return;
        }
        $label = flutter_staff_role_label($targetKey);
        $helper = __DIR__ . '/assistant_helper.php';
        if (is_file($helper)) {
            require_once $helper;
        }
        if (!function_exists('assistant_send_notice')) {
            return;
        }
        try {
            $notice = assistant_send_notice(
                $conn,
                $userId,
                'Role assigned',
                'You assigned the ' . $label . ' role to your own account.',
                'system',
                [
                    'event' => 'staff_role_self',
                    'staff_key' => $targetKey,
                ]
            );
            $fcm = is_array($notice['fcm'] ?? null) ? $notice['fcm'] : [];
            if (empty($fcm['sent']) && empty($fcm['success'])) {
                $stripToken = static function (&$node) use (&$stripToken): void {
                    if (!is_array($node)) {
                        return;
                    }
                    foreach (['token', 'fcm_token', 'device_token', 'registration_token'] as $secretKey) {
                        unset($node[$secretKey]);
                    }
                    foreach ($node as &$child) {
                        if (is_array($child)) {
                            $stripToken($child);
                        }
                    }
                };
                $stripToken($fcm);
                error_log('flutter_staff_notify_self_assigned fcm user ' . $userId . ': ' . json_encode($fcm));
            }
        } catch (Throwable $e) {
            error_log('flutter_staff_notify_self_assigned: ' . $e->getMessage());
        }
    }
}

if (!function_exists('flutter_staff_removable_role_keys')) {
    /** @return list<string> roles an AM may remove from staff they assigned */
    function flutter_staff_removable_role_keys(): array
    {
        return ['super_admin', 'admin', 'bd'];
    }
}

if (!function_exists('flutter_staff_remove_role')) {
    /**
     * AM-only: remove a staff role previously assigned by this actor.
     *
     * @return array{ok:bool,http:int,message:string,staff_key?:string}
     */
    function flutter_staff_remove_role(
        mysqli $conn,
        int $actorId,
        string $actorRole,
        int $targetId,
        string $targetRoleKey = ''
    ): array {
        if ($actorRole !== 'assistant_manager') {
            return ['ok' => false, 'http' => 403, 'message' => 'Only Assistant Manager can remove roles'];
        }
        if ($targetId <= 0 || $targetId === $actorId) {
            return ['ok' => false, 'http' => 400, 'message' => 'Invalid target user'];
        }

        flutter_staff_ensure_assign_schema($conn);
        $removable = flutter_staff_removable_role_keys();
        $targetRoleKey = strtolower(trim($targetRoleKey));

        $matchAssignedByActor = static function (mysqli $conn, int $targetId, int $actorId, string $actorRole, string $roleKey): ?int {
            $roleId = flutter_staff_role_id_by_key($conn, $roleKey);
            if ($roleId <= 0) {
                return null;
            }
            $st = $conn->prepare('
                SELECT ur.id
                FROM user_roles ur
                WHERE ur.user_id = ?
                  AND ur.role_id = ?
                  AND ur.assigned_by = ?
                  AND (ur.assigned_by_role = ? OR (? = \'\' AND (ur.assigned_by_role IS NULL OR ur.assigned_by_role = \'\')))
                LIMIT 1
            ');
            if (!$st) {
                return null;
            }
            $st->bind_param('iiiss', $targetId, $roleId, $actorId, $actorRole, $actorRole);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $st->close();

            return $row ? (int) $row['id'] : null;
        };

        $deleteUserRole = static function (mysqli $conn, int $userRoleId): bool {
            $del = $conn->prepare('DELETE FROM user_roles WHERE id = ? LIMIT 1');
            if (!$del) {
                return false;
            }
            $del->bind_param('i', $userRoleId);
            $ok = $del->execute();
            $del->close();

            return $ok;
        };

        if ($targetRoleKey !== '') {
            if (!in_array($targetRoleKey, $removable, true)) {
                return ['ok' => false, 'http' => 400, 'message' => 'Invalid role to remove'];
            }
            $userRoleId = $matchAssignedByActor($conn, $targetId, $actorId, $actorRole, $targetRoleKey);
            if ($userRoleId === null) {
                return ['ok' => false, 'http' => 403, 'message' => 'You can only remove staff you assigned'];
            }
            if (!$deleteUserRole($conn, $userRoleId)) {
                return ['ok' => false, 'http' => 500, 'message' => 'Failed to remove role'];
            }
            try {
                if (!function_exists('user_tag_remove_staff_role') && is_file(__DIR__ . '/user_tag_helper.php')) {
                    require_once __DIR__ . '/user_tag_helper.php';
                }
                if (function_exists('user_tag_remove_staff_role')) {
                    user_tag_remove_staff_role($conn, $targetId, flutter_staff_role_label($targetRoleKey));
                }
            } catch (Throwable $tagErr) {
                error_log('flutter_staff_remove_role tag sync error: ' . $tagErr->getMessage());
            }

            return [
                'ok' => true,
                'http' => 200,
                'message' => 'Role removed',
                'staff_key' => $targetRoleKey,
            ];
        }

        $labels = array_map('flutter_staff_role_label', $removable);
        $placeholders = implode(',', array_fill(0, count($labels), '?'));
        $sql = "
            SELECT ur.id, r.name AS role_name
            FROM user_roles ur
            INNER JOIN roles r ON r.id = ur.role_id
            WHERE ur.user_id = ?
              AND ur.assigned_by = ?
              AND (ur.assigned_by_role = ? OR (? = '' AND (ur.assigned_by_role IS NULL OR ur.assigned_by_role = '')))
              AND r.name IN ($placeholders)
        ";
        $st = $conn->prepare($sql);
        if (!$st) {
            return ['ok' => false, 'http' => 500, 'message' => 'Failed to remove role'];
        }
        $types = 'iiss' . str_repeat('s', count($labels));
        $params = array_merge([$targetId, $actorId, $actorRole, $actorRole], $labels);
        $st->bind_param($types, ...$params);
        $st->execute();
        $res = $st->get_result();
        $candidates = [];
        while ($row = $res->fetch_assoc()) {
            $key = '';
            foreach ($removable as $rk) {
                if (strcasecmp(flutter_staff_role_label($rk), (string) ($row['role_name'] ?? '')) === 0) {
                    $key = $rk;
                    break;
                }
            }
            if ($key === '') {
                continue;
            }
            $candidates[] = [
                'id' => (int) $row['id'],
                'staff_key' => $key,
            ];
        }
        $st->close();

        if ($candidates === []) {
            return ['ok' => false, 'http' => 404, 'message' => 'User has no removable role'];
        }
        if (count($candidates) > 1) {
            return [
                'ok' => false,
                'http' => 400,
                'message' => 'role required (admin, super_admin, bd)',
            ];
        }

        $pick = $candidates[0];
        if (!$deleteUserRole($conn, $pick['id'])) {
            return ['ok' => false, 'http' => 500, 'message' => 'Failed to remove role'];
        }
        try {
            if (!function_exists('user_tag_remove_staff_role') && is_file(__DIR__ . '/user_tag_helper.php')) {
                require_once __DIR__ . '/user_tag_helper.php';
            }
            if (function_exists('user_tag_remove_staff_role')) {
                user_tag_remove_staff_role($conn, $targetId, flutter_staff_role_label($pick['staff_key']));
            }
        } catch (Throwable $tagErr) {
            error_log('flutter_staff_remove_role tag sync error: ' . $tagErr->getMessage());
        }

        return [
            'ok' => true,
            'http' => 200,
            'message' => 'Role removed',
            'staff_key' => $pick['staff_key'],
        ];
    }
}

if (!function_exists('flutter_staff_sync_bd_developer')) {
    function flutter_staff_sync_bd_developer(mysqli $conn, int $targetId, int $actorId): void
    {
        $tbl = @$conn->query("SHOW TABLES LIKE 'bd_developers'");
        if (!$tbl || $tbl->num_rows === 0) {
            return;
        }
        $chk = $conn->prepare('SELECT id FROM bd_developers WHERE user_id = ? LIMIT 1');
        if (!$chk) {
            return;
        }
        $chk->bind_param('i', $targetId);
        $chk->execute();
        $row = $chk->get_result()->fetch_assoc();
        $chk->close();
        if ($row) {
            @$conn->query('UPDATE bd_developers SET is_bd = 1, invited_by_user_id = ' . (int) $actorId . ' WHERE id = ' . (int) $row['id']);
            return;
        }
        $ins = @$conn->prepare('INSERT INTO bd_developers (user_id, is_bd, invited_by_user_id) VALUES (?, 1, ?)');
        if ($ins) {
            $ins->bind_param('ii', $targetId, $actorId);
            @$ins->execute();
            $ins->close();
        }
    }
}

if (!function_exists('flutter_staff_user_agencies')) {
    /**
     * Agencies this user created (created_by_admin_id) and/or owns (user_id).
     * @return list<array>
     */
    function flutter_staff_user_agencies(mysqli $conn, int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }
        $ref = (string) $userId;
        $sql = "
            SELECT
                a.id,
                a.agency_name,
                a.agency_code,
                a.country,
                a.user_id AS owner_id,
                a.created_by_admin_id,
                a.created_at,
                COALESCE(u.unique_user_id, '') AS owner_unique_id,
                COALESCE(u.name, u.username, '') AS owner_name
            FROM agencies a
            LEFT JOIN users u ON u.id = a.user_id OR CAST(u.unique_user_id AS CHAR) = CAST(a.user_id AS CHAR)
            WHERE a.created_by_admin_id = ?
               OR a.user_id = ?
               OR CAST(a.user_id AS CHAR) = ?
            ORDER BY a.id DESC
            LIMIT 500
        ";
        $st = $conn->prepare($sql);
        if (!$st) {
            return [];
        }
        $st->bind_param('iis', $userId, $userId, $ref);
        $st->execute();
        $res = $st->get_result();
        $out = [];
        $seen = [];
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $createdBy = (int) ($row['created_by_admin_id'] ?? 0);
            $ownerId = (int) ($row['owner_id'] ?? 0);
            $relation = [];
            if ($createdBy === $userId) {
                $relation[] = 'created';
            }
            if ($ownerId === $userId || (string) ($row['owner_id'] ?? '') === $ref) {
                $relation[] = 'owner';
            }
            $out[] = [
                'agency_id' => $id,
                'agency_name' => (string) ($row['agency_name'] ?? ''),
                'agency_code' => (string) ($row['agency_code'] ?? ''),
                'agency_unique_id' => (string) ($row['agency_code'] ?? ''),
                'country' => (string) ($row['country'] ?? ''),
                'owner_id' => $ownerId,
                'owner_unique_id' => (string) ($row['owner_unique_id'] ?? ''),
                'owner_name' => (string) ($row['owner_name'] ?? ''),
                'created_by_admin_id' => $createdBy,
                'relation' => $relation,
                'created_at' => $row['created_at'] ?? null,
            ];
        }
        $st->close();
        return $out;
    }
}

if (!function_exists('flutter_staff_hat_agencies')) {
    /**
     * Same agency set the app center sums for this user and role hat.
     * @return list<array>
     */
    function flutter_staff_hat_agencies(mysqli $conn, int $userId, string $roleKey): array
    {
        if ($userId <= 0 || trim($roleKey) === '') {
            return [];
        }
        $ids = flutter_staff_tree_agency_ids($conn, $userId, $roleKey);
        if ($ids === []) {
            return [];
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "
            SELECT
                a.id,
                a.agency_name,
                a.agency_code,
                a.country,
                a.user_id AS owner_id,
                a.created_by_admin_id,
                a.created_by_role,
                a.created_at,
                COALESCE(u.unique_user_id, '') AS owner_unique_id,
                COALESCE(u.name, u.username, '') AS owner_name
            FROM agencies a
            LEFT JOIN users u ON u.id = a.user_id OR CAST(u.unique_user_id AS CHAR) = CAST(a.user_id AS CHAR)
            WHERE a.id IN ($placeholders)
            ORDER BY a.id DESC
        ";
        $st = $conn->prepare($sql);
        if (!$st) {
            return [];
        }
        $types = str_repeat('i', count($ids));
        $st->bind_param($types, ...$ids);
        $st->execute();
        $res = $st->get_result();
        $out = [];
        $seen = [];
        while ($row = $res->fetch_assoc()) {
            $id = (int) $row['id'];
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $out[] = [
                'agency_id' => $id,
                'id' => $id,
                'agency_name' => (string) ($row['agency_name'] ?? ''),
                'agency_code' => (string) ($row['agency_code'] ?? ''),
                'agency_unique_id' => (string) ($row['agency_code'] ?? ''),
                'country' => (string) ($row['country'] ?? ''),
                'owner_id' => (int) ($row['owner_id'] ?? 0),
                'owner_unique_id' => (string) ($row['owner_unique_id'] ?? ''),
                'owner_name' => (string) ($row['owner_name'] ?? ''),
                'created_by_admin_id' => (int) ($row['created_by_admin_id'] ?? 0),
                'created_by_role' => (string) ($row['created_by_role'] ?? ''),
                'relation' => ['created'],
                'created_at' => $row['created_at'] ?? null,
            ];
        }
        $st->close();
        return $out;
    }
}

if (!function_exists('flutter_staff_enrich_agencies_list_diamonds')) {
    /**
     * Staff-list diamonds are the current calendar month (same window as the app center).
     * total_diamond_coins and period_15_days_diamond_coins both carry that month total.
     *
     * @param list<array> $agencies
     * @return list<array>
     */
    function flutter_staff_enrich_agencies_list_diamonds(mysqli $conn, array $agencies): array
    {
        if ($agencies === []) {
            return [];
        }
        require_once __DIR__ . '/agency_salary_helper.php';

        $ids = [];
        foreach ($agencies as $a) {
            $id = (int) ($a['agency_id'] ?? $a['id'] ?? 0);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        $ids = array_values($ids);
        $zeroFlags = agency_salary_flags_batch($conn, $ids);

        foreach ($agencies as &$a) {
            $aid = (int) ($a['agency_id'] ?? $a['id'] ?? 0);
            $month = flutter_staff_agency_month_stats($conn, $aid);
            $monthDiamonds = (int) ($month['this_month_agency_diamonds'] ?? 0);
            $hostZ = !empty($zeroFlags[$aid]['host_zeroed']);
            $agentZ = !empty($zeroFlags[$aid]['agent_zeroed']);
            $diamondsZ = !empty($zeroFlags[$aid]['diamonds_zeroed']);
            $a['this_month_agency_diamonds'] = agency_salary_apply_diamonds($monthDiamonds, $diamondsZ);
            $dispDiamonds = (int) $a['this_month_agency_diamonds'];
            $a['total_diamond_coins'] = (float) $dispDiamonds;
            $a['period_15_days_diamond_coins'] = (float) $dispDiamonds;
            $hostRaw = function_exists('agency_host_salary_usd')
                ? agency_host_salary_usd($dispDiamonds)
                : round($dispDiamonds * 0.60 / 1000000.0, 2);
            $agentRaw = function_exists('agency_agent_salary_usd')
                ? agency_agent_salary_usd($dispDiamonds)
                : round($dispDiamonds * 0.20 / 1000000.0, 2);
            // Host Centre dollars respect host zero; agent centre dollars respect agent zero.
            $a['this_month_agency_dollars'] = agency_salary_apply_host($hostRaw, $hostZ);
            $a['this_month_agent_dollars'] = agency_salary_apply_agent($agentRaw, $agentZ);
            $a['salary_host_zeroed'] = $hostZ;
            $a['salary_agent_zeroed'] = $agentZ;
            $a['salary_diamonds_zeroed'] = $diamondsZ;
        }
        unset($a);
        return $agencies;
    }
}

if (!function_exists('flutter_staff_agency_month_stats')) {
    /**
     * Calculate this_month_agency_diamonds, last_month_agency_diamonds, and active_hosts for a single agency.
     * Reset at 00:00:00 on the 1st of each month in the agency owner's country timezone.
     */
    function flutter_staff_agency_month_stats(mysqli $conn, int $agencyId): array
    {
        if ($agencyId <= 0) {
            return ['this_month_agency_diamonds' => 0, 'last_month_agency_diamonds' => 0, 'active_hosts' => 0];
        }

        $stmt = $conn->prepare('
            SELECT a.user_id AS owner_id, a.created_at, u.country
            FROM agencies a
            LEFT JOIN users u ON u.id = a.user_id
            WHERE a.id = ?
            LIMIT 1
        ');
        if (!$stmt) {
            return ['this_month_agency_diamonds' => 0, 'last_month_agency_diamonds' => 0, 'active_hosts' => 0];
        }
        $stmt->bind_param('i', $agencyId);
        $stmt->execute();
        $ownerRow = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$ownerRow) {
            return ['this_month_agency_diamonds' => 0, 'last_month_agency_diamonds' => 0, 'active_hosts' => 0];
        }

        // Full calendar month in Asia/Karachi, same window as the salary payout.
        if (!function_exists('agency_month_stats_batch')) {
            require_once __DIR__ . '/agency_salary_helper.php';
        }
        $batch = agency_month_stats_batch($conn, [$agencyId], 'Asia/Karachi');
        $stats = $batch[$agencyId] ?? ['this_month_agency_diamonds' => 0, 'last_month_agency_diamonds' => 0];

        $activeHostsCount = 0;
        $uids = [];
        $ownerId = (int) ($ownerRow['owner_id'] ?? 0);
        if ($ownerId > 0) {
            $uids[$ownerId] = true;
        }
        $mStmt = $conn->prepare('SELECT user_id FROM agency_members WHERE agency_id = ?');
        if ($mStmt) {
            $mStmt->bind_param('i', $agencyId);
            $mStmt->execute();
            $mRes = $mStmt->get_result();
            while ($row = $mRes->fetch_assoc()) {
                $uid = (int) ($row['user_id'] ?? 0);
                if ($uid > 0) {
                    $uids[$uid] = true;
                }
            }
            $mStmt->close();
        }
        if (function_exists('agency_member_is_active')) {
            foreach (array_keys($uids) as $uid) {
                if (agency_member_is_active($conn, (int) $uid)) {
                    $activeHostsCount++;
                }
            }
        }

        return [
            'this_month_agency_diamonds' => (int) ($stats['this_month_agency_diamonds'] ?? 0),
            'last_month_agency_diamonds' => (int) ($stats['last_month_agency_diamonds'] ?? 0),
            'active_hosts' => $activeHostsCount,
        ];
    }
}

if (!function_exists('flutter_staff_role_key_from_name')) {
    /** Normalize a roles.name / label into staff_key (manager|super_admin|admin|assistant_manager|bd). */
    function flutter_staff_role_key_from_name(string $roleRaw): string
    {
        if (function_exists('fsh_normalize_target_role')) {
            return fsh_normalize_target_role($roleRaw);
        }
        $n = flutter_staff_normalize_role($roleRaw);
        if ($n === 'manager' || $n === 'generalmanager' || $n === 'mgr') {
            return 'manager';
        }
        if ($n === 'superadmin' || strpos($n, 'superadmin') !== false) {
            return 'super_admin';
        }
        if ($n === 'assistantmanager' || strpos($n, 'assistantmanager') !== false) {
            return 'assistant_manager';
        }
        if ($n === 'bd' || $n === 'bdadmin' || strpos($n, 'bdadmin') !== false) {
            return 'bd';
        }
        if (
            $n === 'admin' || $n === 'subadmin' || $n === 'subadminuser'
            || $n === 'countryhead' || $n === 'countryheadmanager'
        ) {
            return 'admin';
        }
        return '';
    }
}

if (!function_exists('flutter_staff_tree_staff')) {
    /**
     * Recursive staff under a root hat (Manager loop):
     * staff assigned by root → staff they assigned → …
     * Only returns roles in $wantKeys (e.g. AM/SA/Admin/BD). Same country only.
     *
     * @param list<string> $wantKeys
     * @return list<array{
     *   user_id:int,unique_user_id:string,name:string,username:string,country:string,
     *   profile_url:string,role:string,staff_key:string,assigned_by:int,assigned_by_role:string
     * }>
     */
    function flutter_staff_tree_staff(
        mysqli $conn,
        int $rootActorId,
        string $rootActorRole,
        string $country,
        array $wantKeys
    ): array {
        $c = flutter_staff_normalize_scope_country($country);
        if ($rootActorId <= 0 || $c === '') {
            return [];
        }

        $want = [];
        foreach ($wantKeys as $k) {
            $k = strtolower(trim((string) $k));
            if ($k !== '' && $k !== 'manager') {
                $want[$k] = true;
            }
        }
        if ($want === []) {
            return [];
        }

        $canonicalRoot = function_exists('agency_approval_staff_role_key')
            ? agency_approval_staff_role_key($rootActorRole)
            : strtolower(trim($rootActorRole));
        if ($canonicalRoot === '') {
            return [];
        }

        $visitedStaff = [];
        $out = [];
        $seenPack = [];

        $walk = function (int $staffId, string $staffRole) use (
            &$walk,
            &$visitedStaff,
            &$out,
            &$seenPack,
            $conn,
            $c,
            $want
        ): void {
            $visitKey = $staffId . ':' . $staffRole;
            if (isset($visitedStaff[$visitKey])) {
                return;
            }
            $visitedStaff[$visitKey] = true;

            $aliases = function_exists('agency_role_aliases') ? agency_role_aliases($staffRole) : [$staffRole];
            $aliases = array_values(array_unique(array_filter($aliases)));
            if ($aliases === []) {
                $aliases = [$staffRole];
            }
            $rolePlaceholders = implode(',', array_fill(0, count($aliases), '?'));

            $sql = "
                SELECT u.id, u.unique_user_id, u.name, u.username, u.country, u.profile_url,
                       r.name AS role_name, ur.assigned_by, ur.assigned_by_role
                FROM user_roles ur
                INNER JOIN roles r ON r.id = ur.role_id
                INNER JOIN users u ON u.id = ur.user_id
                WHERE ur.assigned_by = ?
                  AND LOWER(TRIM(IFNULL(ur.assigned_by_role, ''))) IN ($rolePlaceholders)
                  AND u.country = ?
                ORDER BY r.name ASC, u.id DESC
                LIMIT 500
            ";
            $st = $conn->prepare($sql);
            if (!$st) {
                return;
            }
            $types = 'i' . str_repeat('s', count($aliases)) . 's';
            $params = array_merge([$staffId], array_map('strtolower', $aliases), [$c]);
            $st->bind_param($types, ...$params);
            $st->execute();
            $res = $st->get_result();
            $children = [];
            while ($row = $res->fetch_assoc()) {
                $uid = (int) ($row['id'] ?? 0);
                $roleKey = flutter_staff_role_key_from_name((string) ($row['role_name'] ?? ''));
                if ($uid <= 0 || $roleKey === '') {
                    continue;
                }
                $pack = $uid . ':' . $roleKey;
                if (!isset($seenPack[$pack]) && isset($want[$roleKey])) {
                    $seenPack[$pack] = true;
                    $out[] = [
                        'user_id' => $uid,
                        'unique_user_id' => (string) ($row['unique_user_id'] ?? ''),
                        'name' => (string) ($row['name'] ?? ''),
                        'username' => (string) ($row['username'] ?? ''),
                        'country' => (string) ($row['country'] ?? ''),
                        'profile_url' => (string) ($row['profile_url'] ?? ''),
                        'role' => flutter_staff_role_label($roleKey),
                        'staff_key' => $roleKey,
                        'assigned_by' => (int) ($row['assigned_by'] ?? 0),
                        'assigned_by_role' => (string) ($row['assigned_by_role'] ?? ''),
                    ];
                }
                // Keep walking under this person's own hat even if role not in wantKeys.
                if ($uid !== $staffId) {
                    $children[] = [$uid, $roleKey];
                }
            }
            $st->close();

            foreach ($children as $ch) {
                $walk($ch[0], $ch[1]);
            }
        };

        $walk($rootActorId, $canonicalRoot);
        return $out;
    }
}

if (!function_exists('flutter_staff_tree_agency_ids')) {
    /**
     * Agency ids counted as this staff member's own work.
     * The app shows only agencies this person created under that hat.
     * Manager country work is flutter_staff_country_created_totals, not this tree.
     * Commission may pass $includeAssignedStaff so Admin, Assistant Manager, and Manager
     * still include agencies created by staff they assigned. BD and Super Admin stay own-only.
     *
     * @return list<int>
     */
    function flutter_staff_tree_agency_ids(mysqli $conn, int $rootActorId, string $rootActorRole, bool $includeAssignedStaff = false): array
    {
        if ($rootActorId <= 0) {
            return [];
        }

        $canonicalRole = function_exists('agency_approval_staff_role_key')
            ? agency_approval_staff_role_key($rootActorRole)
            : strtolower(trim($rootActorRole));

        if ($canonicalRole === '') {
            return [];
        }

        $visitedStaff = [];
        $visitedAgencies = [];
        // Shown work is this person's own created agencies. BD and Super Admin never roll up a team.
        $ownOnly = !$includeAssignedStaff || in_array($canonicalRole, ['bd', 'super_admin'], true);

        $collectTree = function (int $staffId, string $staffRole) use (&$collectTree, &$visitedStaff, &$visitedAgencies, $conn, $ownOnly): void {
            $staffKey = $staffId . ':' . $staffRole;
            if (isset($visitedStaff[$staffKey])) {
                return;
            }
            $visitedStaff[$staffKey] = true;

            $aliases = function_exists('agency_role_aliases') ? agency_role_aliases($staffRole) : [$staffRole];
            $aliases = array_values(array_unique(array_filter($aliases)));
            if ($aliases === []) {
                $aliases = [$staffRole];
            }
            $placeholders = implode(',', array_fill(0, count($aliases), '?'));

            $sql = "
                SELECT a.id FROM agencies a
                WHERE a.created_by_admin_id = ?
                  AND LOWER(TRIM(IFNULL(a.created_by_role, ''))) IN ($placeholders)
            ";
            $st = $conn->prepare($sql);
            if ($st) {
                $types = 'i' . str_repeat('s', count($aliases));
                $params = array_merge([$staffId], array_map('strtolower', $aliases));
                $st->bind_param($types, ...$params);
                $st->execute();
                $res = $st->get_result();
                while ($row = $res->fetch_assoc()) {
                    $aid = (int) $row['id'];
                    if ($aid > 0) {
                        $visitedAgencies[$aid] = true;
                    }
                }
                $st->close();
            }

            if ($ownOnly) {
                return;
            }

            $sqlStaff = "
                SELECT ur.user_id, r.name AS role_name
                FROM user_roles ur
                INNER JOIN roles r ON r.id = ur.role_id
                WHERE ur.assigned_by = ?
                  AND LOWER(TRIM(IFNULL(ur.assigned_by_role, ''))) IN ($placeholders)
            ";
            $stStaff = $conn->prepare($sqlStaff);
            if ($stStaff) {
                $types = 'i' . str_repeat('s', count($aliases));
                $params = array_merge([$staffId], array_map('strtolower', $aliases));
                $stStaff->bind_param($types, ...$params);
                $stStaff->execute();
                $res = $stStaff->get_result();
                $childStaff = [];
                while ($row = $res->fetch_assoc()) {
                    $cId = (int) $row['user_id'];
                    $cNormalized = flutter_staff_role_key_from_name((string) ($row['role_name'] ?? ''));
                    if ($cId > 0 && $cId !== $staffId && $cNormalized !== '') {
                        $childStaff[] = [$cId, $cNormalized];
                    }
                }
                $stStaff->close();

                foreach ($childStaff as $cs) {
                    $collectTree($cs[0], $cs[1]);
                }
            }
        };

        $collectTree($rootActorId, $canonicalRole);
        return array_keys($visitedAgencies);
    }
}

if (!function_exists('flutter_staff_tree_totals')) {
    /**
     * This person's own created-agency work for staff dashboards.
     * Does not include agencies created by staff they assigned.
     */
    function flutter_staff_tree_totals(mysqli $conn, int $rootActorId, string $rootActorRole): array
    {
        $emptyResult = [
            'tree_this_month_diamonds' => 0,
            'tree_last_month_diamonds' => 0,
            'tree_active_hosts' => 0,
            'agency_ids' => [],
        ];

        $agencyIds = flutter_staff_tree_agency_ids($conn, $rootActorId, $rootActorRole);
        if ($agencyIds === []) {
            return $emptyResult;
        }

        $treeThisMonth = 0.0;
        $treeLastMonth = 0.0;
        $treeActiveHosts = 0;

        foreach ($agencyIds as $aid) {
            $agStats = flutter_staff_agency_month_stats($conn, (int) $aid);
            $treeThisMonth += (float) ($agStats['this_month_agency_diamonds'] ?? 0);
            $treeLastMonth += (float) ($agStats['last_month_agency_diamonds'] ?? 0);
            $treeActiveHosts += (int) ($agStats['active_hosts'] ?? 0);
        }

        return [
            'tree_this_month_diamonds' => (int) round($treeThisMonth),
            'tree_last_month_diamonds' => (int) round($treeLastMonth),
            'tree_active_hosts' => $treeActiveHosts,
            'agency_ids' => $agencyIds,
        ];
    }
}
