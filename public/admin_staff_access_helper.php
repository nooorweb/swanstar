<?php
/**
 * Shared staff-role checks for admin APIs.
 * admin = god, super_admin = country super, assistant_manager = scoped staff.
 */

if (!function_exists('admin_staff_fetch')) {
    function admin_staff_fetch(mysqli $conn, int $adminId): ?array
    {
        if ($adminId <= 0) {
            return null;
        }
        $stmt = $conn->prepare('SELECT id, username, role, country, is_active FROM admins WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $adminId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('admin_staff_role')) {
    function admin_staff_role(array $admin): string
    {
        return strtolower(trim((string) ($admin['role'] ?? '')));
    }
}

if (!function_exists('admin_staff_is_god')) {
    function admin_staff_is_god(array $admin): bool
    {
        return admin_staff_role($admin) === 'admin';
    }
}

if (!function_exists('admin_staff_is_country_super')) {
    function admin_staff_is_country_super(array $admin): bool
    {
        return admin_staff_role($admin) === 'super_admin';
    }
}

if (!function_exists('admin_staff_is_assistant_manager')) {
    function admin_staff_is_assistant_manager(array $admin): bool
    {
        return admin_staff_role($admin) === 'assistant_manager';
    }
}

if (!function_exists('admin_staff_builtin_keys')) {
    /**
     * Fixed role floors (mandatory). Extra checkbox perms may still merge on top for sub_admin.
     * God admin (role=admin) keeps full access via '*'.
     */
    function admin_staff_builtin_keys(string $role): array
    {
        $role = strtolower(trim($role));
        if ($role === 'admin') {
            return ['*'];
        }
        // Country Super Admin: agency VIEW + diamonds + unique ID + staff create (existing extra)
        if ($role === 'super_admin') {
            return [
                'agency_manage',
                'agency_view',
                'change_user_id',
                'user_id_change',
                'user_exchange',
                'sub_admin_manage',
                'staff_directory',
                'dashboard',
            ];
        }
        // sub_admin: only explicitly assigned checkbox permissions (no automatic floor)
        if ($role === 'sub_admin') {
            return [];
        }
        // Assistant Manager: ID change, delete, country transfer tools, mall send
        if ($role === 'assistant_manager') {
            return [
                'change_user_id',
                'user_id_change',
                'mall_send',
                'user_management',
                'account_deletion_requests',
                'agency_view',
                'agency_manage',
            ];
        }
        if ($role === 'manager') {
            return [
                'change_user_id',
                'user_id_change',
                'mall_send',
                'user_management',
                'account_deletion_requests',
                'agency_view',
                'agency_manage',
                'sub_admin_manage',
                'dashboard',
            ];
        }
        if ($role === 'bd') {
            return [
                'agency_manage',
                'agency_view',
            ];
        }
        return [];
    }
}

if (!function_exists('admin_staff_can_see_email')) {
    /** Super Admin must not see user gmail/email. God + AM + Admin can. */
    function admin_staff_can_see_email(?array $admin = null): bool
    {
        if ($admin === null) {
            $role = strtolower(trim((string) ($_SESSION['role'] ?? '')));
        } else {
            $role = admin_staff_role($admin);
        }
        return $role !== 'super_admin';
    }
}

if (!function_exists('admin_staff_can_delete_user')) {
    /** Only God Admin + Assistant Manager can delete users. Super Admin cannot. */
    function admin_staff_can_delete_user(?array $admin = null): bool
    {
        if ($admin === null) {
            $role = strtolower(trim((string) ($_SESSION['role'] ?? '')));
        } else {
            $role = admin_staff_role($admin);
        }
        return in_array($role, ['admin', 'assistant_manager'], true);
    }
}

if (!function_exists('admin_staff_can_transfer_country')) {
    /** Assistant Manager (and God) can move user flag to another country. */
    function admin_staff_can_transfer_country(?array $admin = null): bool
    {
        if ($admin === null) {
            $role = strtolower(trim((string) ($_SESSION['role'] ?? '')));
        } else {
            $role = admin_staff_role($admin);
        }
        return in_array($role, ['admin', 'assistant_manager'], true);
    }
}

if (!function_exists('admin_staff_can_create_agency')) {
    function admin_staff_can_create_agency(mysqli $conn, ?array $admin = null): bool
    {
        if ($admin === null) {
            $adminId = (int) ($_SESSION['user_id'] ?? 0);
            $admin = admin_staff_fetch($conn, $adminId);
        }
        if (!$admin) {
            return false;
        }
        if (admin_staff_is_god($admin)) {
            return true;
        }
        if (admin_staff_is_country_super($admin)) {
            return true;
        }
        return admin_staff_has_key($conn, $admin, 'agency_manage');
    }
}

if (!function_exists('admin_staff_has_key')) {
    function admin_staff_has_key(mysqli $conn, array $admin, string $key): bool
    {
        $role = admin_staff_role($admin);
        $builtin = admin_staff_builtin_keys($role);
        if (in_array('*', $builtin, true) || in_array($key, $builtin, true)) {
            return true;
        }
        $adminId = (int) ($admin['id'] ?? 0);
        if ($adminId <= 0 || $key === '') {
            return false;
        }
        $stmt = $conn->prepare('SELECT 1 FROM admin_permissions WHERE admin_id = ? AND permission_key = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('is', $adminId, $key);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('admin_actor_permission_set')) {
    /**
     * Keys this staff member actually has. null = god (all keys).
     * @return array<string,true>|null
     */
    function admin_actor_permission_set(mysqli $conn, array $actor): ?array
    {
        $role = admin_staff_role($actor);
        $builtin = admin_staff_builtin_keys($role);
        if ($role === 'admin' || in_array('*', $builtin, true)) {
            return null;
        }
        $set = [];
        foreach ($builtin as $key) {
            $key = strtolower(trim((string) $key));
            if ($key !== '' && $key !== '*') {
                $set[$key] = true;
            }
        }
        $adminId = (int) ($actor['id'] ?? 0);
        if ($adminId > 0) {
            $stmt = $conn->prepare('SELECT permission_key FROM admin_permissions WHERE admin_id = ?');
            if ($stmt) {
                $stmt->bind_param('i', $adminId);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $key = strtolower(trim((string) ($row['permission_key'] ?? '')));
                    if ($key !== '') {
                        $set[$key] = true;
                    }
                }
                $stmt->close();
            }
        }
        return $set;
    }
}

if (!function_exists('admin_clamp_permissions_to_actor')) {
    function admin_clamp_permissions_to_actor(array $permissions, ?array $grantable): array
    {
        if ($grantable === null) {
            return array_values($permissions);
        }
        $out = [];
        foreach ($permissions as $key) {
            $key = strtolower(trim((string) $key));
            if ($key !== '' && isset($grantable[$key])) {
                $out[$key] = true;
            }
        }
        return array_keys($out);
    }
}

if (!function_exists('admin_merge_permissions_for_update')) {
    /**
     * Non-god staff can only add/remove keys they have. Other keys on the target stay unchanged.
     */
    function admin_merge_permissions_for_update(array $existing, array $posted, ?array $grantable): array
    {
        if ($grantable === null) {
            return array_values($posted);
        }
        $out = [];
        foreach ($existing as $key) {
            $key = strtolower(trim((string) $key));
            if ($key !== '' && !isset($grantable[$key])) {
                $out[$key] = true;
            }
        }
        foreach ($posted as $key) {
            $key = strtolower(trim((string) $key));
            if ($key !== '' && isset($grantable[$key])) {
                $out[$key] = true;
            }
        }
        return array_keys($out);
    }
}

if (!function_exists('admin_staff_country')) {
    function admin_staff_country(array $admin): ?string
    {
        if (admin_staff_is_god($admin)) {
            return null;
        }
        $country = trim((string) ($admin['country'] ?? ''));
        if ($country === '' || strcasecmp($country, 'Global') === 0) {
            return null;
        }
        return $country;
    }
}

if (!function_exists('admin_staff_user_in_scope')) {
    function admin_staff_user_in_scope(mysqli $conn, array $admin, int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        $country = admin_staff_country($admin);
        if ($country === null) {
            return true;
        }
        $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? AND country = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('is', $userId, $country);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('admin_staff_deny')) {
    function admin_staff_deny(string $message, int $code = 403): void
    {
        http_response_code($code);
        echo json_encode(['status' => 'error', 'message' => $message]);
        exit;
    }
}

if (!function_exists('admin_staff_require')) {
    function admin_staff_require(mysqli $conn, int $adminId, string $permission): array
    {
        $admin = admin_staff_fetch($conn, $adminId);
        if (!$admin) {
            admin_staff_deny('Admin not found or insufficient privileges');
        }
        if (isset($admin['is_active']) && (int) $admin['is_active'] === 0) {
            admin_staff_deny('Staff access is suspended');
        }
        if ($permission !== '' && !admin_staff_has_key($conn, $admin, $permission)) {
            admin_staff_deny('Admin not found or insufficient privileges');
        }
        return $admin;
    }
}

if (!function_exists('admin_staff_require_user')) {
    function admin_staff_require_user(mysqli $conn, array $admin, int $userId): void
    {
        if (!admin_staff_user_in_scope($conn, $admin, $userId)) {
            admin_staff_deny('Access denied for this country');
        }
    }
}

if (!function_exists('admin_staff_resolve_id')) {
    function admin_staff_resolve_id(int $postedAdminId = 0): int
    {
        if ($postedAdminId > 0) {
            return $postedAdminId;
        }
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        return (int) ($_SESSION['user_id'] ?? 0);
    }
}

if (!function_exists('admin_country_filter')) {
    /**
     * Resolves country filter for the logged-in admin session or actor.
     * Returns null for God Admin (role=admin) or Global country.
     * Returns country string (e.g. 'Pakistan') for country-restricted staff.
     */
    function admin_country_filter(?mysqli $conn = null): ?string
    {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $adminId = admin_staff_resolve_id();
        if ($adminId <= 0) {
            return null;
        }
        if (!$conn) {
            global $conn;
        }
        if ($conn instanceof mysqli) {
            $admin = admin_staff_fetch($conn, $adminId);
            if ($admin) {
                return admin_staff_country($admin);
            }
        }
        $role = strtolower(trim((string) ($_SESSION['role'] ?? '')));
        if ($role === 'admin') {
            return null;
        }
        $country = trim((string) ($_SESSION['country'] ?? ''));
        if ($country === '' || strcasecmp($country, 'Global') === 0) {
            return null;
        }
        return $country;
    }
}

if (!function_exists('admin_can_access_user')) {
    /**
     * Checks whether the current admin session can access $userId under country scope.
     * Returns true for God Admin (role=admin) or Global scope.
     */
    function admin_can_access_user(mysqli $conn, int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        $country = admin_country_filter($conn);
        if ($country === null) {
            return true;
        }
        $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? AND country = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('is', $userId, $country);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('deny_admin_country_access')) {
    function deny_admin_country_access(string $message = 'Access denied for this country'): void
    {
        admin_staff_deny($message, 403);
    }
}
