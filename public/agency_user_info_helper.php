<?php
/**
 * Shared agency membership for login / accept / profile.
 */

if (!function_exists('agency_user_members_columns')) {
    /** @return array<string,string> lowercase => Field */
    function agency_user_members_columns(mysqli $conn): array
    {
        static $cols = null;
        if (is_array($cols)) {
            return $cols;
        }
        $cols = [];
        $res = @$conn->query('SHOW COLUMNS FROM agency_members');
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $f = (string) ($row['Field'] ?? '');
                if ($f !== '') {
                    $cols[strtolower($f)] = $f;
                }
            }
        }
        return $cols;
    }
}

if (!function_exists('agency_user_insert_member')) {
    /**
     * Insert follower into agency_members. Returns the row or null.
     */
    function agency_user_insert_member(mysqli $conn, int $agencyId, int $userId, string $role = 'member'): ?array
    {
        if ($agencyId <= 0 || $userId <= 0) {
            return null;
        }
        $existing = agency_user_get_member($conn, $agencyId, $userId);
        if ($existing) {
            if (isset(agency_user_members_columns($conn)['role'])
                && trim((string) ($existing['role'] ?? '')) === ''
            ) {
                $st = $conn->prepare('UPDATE agency_members SET role = ? WHERE agency_id = ? AND user_id = ?');
                if ($st) {
                    $st->bind_param('sii', $role, $agencyId, $userId);
                    $st->execute();
                    $st->close();
                }
                $existing = agency_user_get_member($conn, $agencyId, $userId) ?: $existing;
            }
            return $existing;
        }

        $cols = agency_user_members_columns($conn);
        $hasRole = isset($cols['role']);
        $hasJoined = isset($cols['joined_at']);
        if ($hasRole && $hasJoined) {
            $sql = 'INSERT INTO agency_members (agency_id, user_id, role, joined_at) VALUES (?, ?, ?, NOW())';
            $st = $conn->prepare($sql);
            if (!$st) {
                return null;
            }
            $st->bind_param('iis', $agencyId, $userId, $role);
        } elseif ($hasJoined) {
            $st = $conn->prepare('INSERT INTO agency_members (agency_id, user_id, joined_at) VALUES (?, ?, NOW())');
            if (!$st) {
                return null;
            }
            $st->bind_param('ii', $agencyId, $userId);
        } else {
            $st = $conn->prepare('INSERT INTO agency_members (agency_id, user_id) VALUES (?, ?)');
            if (!$st) {
                return null;
            }
            $st->bind_param('ii', $agencyId, $userId);
        }
        if (!$st->execute()) {
            $err = $st->error;
            $st->close();
            if (stripos($err, 'duplicate') !== false) {
                return agency_user_get_member($conn, $agencyId, $userId);
            }
            return null;
        }
        $st->close();
        if (!function_exists('user_tag_assign') && is_file(__DIR__ . '/user_tag_helper.php')) {
            require_once __DIR__ . '/user_tag_helper.php';
        }
        if (function_exists('user_tag_assign')) {
            user_tag_assign($conn, $userId, 'Host');
        }
        return agency_user_get_member($conn, $agencyId, $userId);
    }
}

if (!function_exists('agency_user_get_member')) {
    function agency_user_get_member(mysqli $conn, int $agencyId, int $userId): ?array
    {
        $st = $conn->prepare('SELECT * FROM agency_members WHERE agency_id = ? AND user_id = ? LIMIT 1');
        if (!$st) {
            return null;
        }
        $st->bind_param('ii', $agencyId, $userId);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
        return $row ?: null;
    }
}

if (!function_exists('agency_has_logo_column')) {
    function agency_has_logo_column(mysqli $conn): bool
    {
        static $has = null;
        if ($has !== null) {
            return $has;
        }
        $chk = @$conn->query("SHOW COLUMNS FROM agencies LIKE 'logo_url'");
        $has = $chk && $chk->num_rows > 0;
        return $has;
    }
}

if (!function_exists('agency_public_logo_url')) {
    /** Public image URL only — never an admin page. */
    function agency_public_logo_url($raw): ?string
    {
        $url = trim((string) $raw);
        if ($url === '') {
            return null;
        }
        $lower = strtolower($url);
        if (strpos($lower, '/admin/') !== false
            || strpos($lower, 'admin/src') !== false
            || strpos($lower, '/login/') !== false
        ) {
            return null;
        }
        if (!function_exists('mobile_absolutize_url') && is_file(__DIR__ . '/mobile_api_compat_helper.php')) {
            require_once __DIR__ . '/mobile_api_compat_helper.php';
        }
        if (function_exists('mobile_absolutize_url')) {
            $url = mobile_absolutize_url($url);
        }
        if ($url === '' || !preg_match('~^https?://~i', $url)) {
            return null;
        }
        return $url;
    }
}

if (!function_exists('agency_current_member_count')) {
    /** Same formula as agencies list search: members + owner. */
    function agency_current_member_count(mysqli $conn, int $agencyId): int
    {
        if ($agencyId <= 0) {
            return 0;
        }
        $st = $conn->prepare('SELECT COUNT(*) AS c FROM agency_members WHERE agency_id = ?');
        if (!$st) {
            return 0;
        }
        $st->bind_param('i', $agencyId);
        $st->execute();
        $members = (int) ($st->get_result()->fetch_assoc()['c'] ?? 0);
        $st->close();
        return $members + 1;
    }
}

if (!function_exists('agency_public_block_from_row')) {
    /**
     * @param array<string,mixed> $row
     * @return array{agency_id:int,agency_code:string,agency_name:?string,logo_url:?string,member_count:int}
     */
    function agency_public_block_from_row(mysqli $conn, array $row): array
    {
        $id = (int) ($row['id'] ?? $row['agency_id'] ?? 0);
        $code = trim((string) ($row['agency_code'] ?? ''));
        if ($code === '' && $id > 0) {
            $code = (string) $id;
        }
        return [
            'agency_id' => $id,
            'agency_code' => $code,
            'agency_name' => isset($row['agency_name']) ? (string) $row['agency_name'] : null,
            'logo_url' => agency_public_logo_url($row['logo_url'] ?? null),
            'member_count' => agency_current_member_count($conn, $id),
        ];
    }
}

if (!function_exists('agency_load_owned_row')) {
    function agency_load_owned_row(mysqli $conn, int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        $cols = agency_has_logo_column($conn)
            ? 'id, agency_name, agency_code, logo_url, user_id, created_at'
            : 'id, agency_name, agency_code, user_id, created_at';
        $st = $conn->prepare("SELECT {$cols} FROM agencies WHERE user_id = ? LIMIT 1");
        if (!$st) {
            return null;
        }
        $st->bind_param('i', $userId);
        $ok = $st->execute();
        $row = $ok ? $st->get_result()->fetch_assoc() : null;
        $st->close();
        return $row ?: null;
    }
}

if (!function_exists('agency_profile_public_block')) {
    /**
     * One primary agency for a profile user (owner first, else first membership).
     * @return array{agency_id:int,agency_code:string,agency_name:?string,logo_url:?string,member_count:int}|null
     */
    function agency_profile_public_block(mysqli $conn, int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        $owned = agency_load_owned_row($conn, $userId);
        if ($owned) {
            return agency_public_block_from_row($conn, $owned);
        }
        $logoSel = agency_has_logo_column($conn) ? ', a.logo_url' : '';
        $sql = "
            SELECT a.id, a.agency_name, a.agency_code {$logoSel}
            FROM agency_members am
            INNER JOIN agencies a ON a.id = am.agency_id
            WHERE am.user_id = ?
            ORDER BY am.id ASC
            LIMIT 1
        ";
        $st = $conn->prepare($sql);
        if (!$st) {
            return null;
        }
        $st->bind_param('i', $userId);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
        return $row ? agency_public_block_from_row($conn, $row) : null;
    }
}

if (!function_exists('agency_asset_urls')) {
    /**
     * Absolute URLs for agency owner badge/tag and host tag.
     */
    function agency_asset_urls(): array
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'swanstarvoice.online';
        if ($host === 'swanstarvoice.online' || stripos($host, 'swanstarvoice.online') !== false) {
            $scheme = 'https';
        }
        $base = $scheme . '://' . $host;
        return [
            'agency_tag_url' => $base . '/assets/agency/agency_tag.svga',
            'agency_badge_url' => $base . '/assets/agency/agency_badge.svga',
            'host_tag_url' => $base . '/assets/agency/host_tag.svga',
            'host_badge_url' => $base . '/assets/agency/host_tag.svga',
        ];
    }
}

if (!function_exists('agency_user_info')) {
    /**
     * Same shape as login.php agency_info with agency/host SVGA badges and tags.
     *
     * @return array{has_agency:int,agency_details:?array,is_member_of_agency:int,is_member:int,member_agencies:list<array>}
     */
    function agency_user_info(mysqli $conn, int $userId): array
    {
        $assets = agency_asset_urls();
        $info = [
            'has_agency' => 0,
            'is_agency_owner' => 0,
            'agency_details' => null,
            'is_member_of_agency' => 0,
            'is_member' => 0,
            'is_host' => 0,
            'is_agency_host' => 0,
            'member_agencies' => [],
            'agency' => null,
            'agency_tag_url' => null,
            'agency_badge_url' => null,
            'host_tag_url' => null,
            'host_badge_url' => null,
        ];
        if ($userId <= 0) {
            return $info;
        }
        $owned = agency_load_owned_row($conn, $userId);
        if ($owned) {
            $block = agency_public_block_from_row($conn, $owned);
            $info['has_agency'] = 1;
            $info['is_agency_owner'] = 1;
            $info['agency_tag_url'] = $assets['agency_tag_url'];
            $info['agency_badge_url'] = $assets['agency_badge_url'];
            $info['agency_details'] = [
                'agency_id' => $block['agency_id'],
                'agency_name' => $block['agency_name'],
                'agency_code' => $block['agency_code'],
                'logo_url' => $block['logo_url'],
                'tag_url' => $assets['agency_tag_url'],
                'badge_url' => $assets['agency_badge_url'],
                'member_count' => $block['member_count'],
                'created_at' => $owned['created_at'] ?? null,
            ];
        }

        $logoSel = agency_has_logo_column($conn) ? ', a.logo_url' : '';
        $sql = "
            SELECT a.id, a.agency_name, a.agency_code, am.joined_at, am.role, am.user_id AS member_user_id {$logoSel}
            FROM agency_members am
            INNER JOIN agencies a ON a.id = am.agency_id
            WHERE am.user_id = ?
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            $stmt = $conn->prepare("
                SELECT a.id, a.agency_name, a.agency_code, am.joined_at
                FROM agency_members am
                INNER JOIN agencies a ON a.id = am.agency_id
                WHERE am.user_id = ?
            ");
        }
        if ($stmt) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $info['is_member_of_agency'] = 1;
                $info['is_member'] = 1;
                $info['is_host'] = 1;
                $info['is_agency_host'] = 1;
                $info['host_tag_url'] = $assets['host_tag_url'];
                $info['host_badge_url'] = $assets['host_badge_url'];
                $block = agency_public_block_from_row($conn, $row);
                $info['member_agencies'][] = [
                    'agency_id' => $block['agency_id'],
                    'agency_name' => $block['agency_name'],
                    'agency_code' => $block['agency_code'],
                    'logo_url' => $block['logo_url'],
                    'host_tag_url' => $assets['host_tag_url'],
                    'host_badge_url' => $assets['host_badge_url'],
                    'member_count' => $block['member_count'],
                    'joined_at' => $row['joined_at'] ?? null,
                    'role' => (string) ($row['role'] ?? 'member'),
                    'user_id' => (int) ($row['member_user_id'] ?? $userId),
                ];
            }
            $stmt->close();
        }
        $info['agency'] = $info['agency_details']
            ? [
                'agency_id' => (int) $info['agency_details']['agency_id'],
                'agency_code' => (string) $info['agency_details']['agency_code'],
                'agency_name' => $info['agency_details']['agency_name'],
                'logo_url' => $info['agency_details']['logo_url'] ?? null,
                'tag_url' => $assets['agency_tag_url'],
                'badge_url' => $assets['agency_badge_url'],
                'host_tag_url' => $info['host_tag_url'] ?? null,
                'member_count' => (int) ($info['agency_details']['member_count'] ?? 0),
            ]
            : (($info['member_agencies'][0] ?? null)
                ? [
                    'agency_id' => (int) $info['member_agencies'][0]['agency_id'],
                    'agency_code' => (string) $info['member_agencies'][0]['agency_code'],
                    'agency_name' => $info['member_agencies'][0]['agency_name'],
                    'logo_url' => $info['member_agencies'][0]['logo_url'] ?? null,
                    'tag_url' => null,
                    'badge_url' => null,
                    'host_tag_url' => $assets['host_tag_url'],
                    'member_count' => (int) ($info['member_agencies'][0]['member_count'] ?? 0),
                ]
                : null);
        return $info;
    }
}

