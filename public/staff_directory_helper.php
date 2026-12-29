<?php
/**
 * Staff Directory Helper — Unified query & resolution for In-App & Admin Panel staff.
 * Swan Star Platform.
 */

if (!defined('STAFF_DIRECTORY_HELPER_LOADED')) {
    define('STAFF_DIRECTORY_HELPER_LOADED', true);

    require_once __DIR__ . '/db_connection_helper.php';
    if (file_exists(__DIR__ . '/agency_country_helper.php')) {
        require_once __DIR__ . '/agency_country_helper.php';
    }

    /**
     * Map arbitrary role string to standard bucket key, display label, and sort priority.
     */
    function staff_directory_normalize_role(string $roleName): array
    {
        $raw = strtolower(trim($roleName));
        $clean = preg_replace('/[^a-z0-9]/', '', $raw);

        if (strpos($clean, 'manager') !== false && strpos($clean, 'assistant') === false && strpos($clean, 'countryhead') === false) {
            return ['key' => 'manager', 'label' => 'Manager', 'priority' => 1];
        }
        if (strpos($clean, 'assistantmanager') !== false || strpos($clean, 'asstmanager') !== false) {
            return ['key' => 'assistant_manager', 'label' => 'Assistant Manager', 'priority' => 2];
        }
        if (strpos($clean, 'superadmin') !== false) {
            return ['key' => 'super_admin', 'label' => 'Super Admin', 'priority' => 3];
        }
        if (strpos($clean, 'bd') !== false) {
            return ['key' => 'bd', 'label' => 'BD', 'priority' => 5];
        }
        if (strpos($clean, 'subadmin') !== false || strpos($clean, 'adminpanel') !== false || strpos($clean, 'csteam') !== false || strpos($clean, 'customerservice') !== false) {
            return ['key' => 'admin_panel', 'label' => 'Sub-Admin (Admin Panel)', 'priority' => 6];
        }
        if (strpos($clean, 'admin') !== false || strpos($clean, 'countryhead') !== false) {
            return ['key' => 'admin', 'label' => 'Admin', 'priority' => 4];
        }

        return ['key' => 'other', 'label' => $roleName ?: 'Staff', 'priority' => 7];
    }

    /**
     * Return CSS badge class for role.
     */
    function staff_directory_role_badge_class(string $roleKey): string
    {
        switch ($roleKey) {
            case 'manager':
                return 'badge-manager';
            case 'assistant_manager':
                return 'badge-assistant-manager';
            case 'super_admin':
                return 'badge-super-admin';
            case 'admin':
                return 'badge-admin';
            case 'bd':
                return 'badge-bd';
            case 'admin_panel':
                return 'badge-sub-admin';
            default:
                return 'badge-secondary';
        }
    }

    /**
     * Get country aliases list for strict/flexible country matching.
     */
    function staff_directory_country_aliases(?string $country): array
    {
        $c = trim((string) $country);
        if ($c === '' || strcasecmp($c, 'all') === 0 || strcasecmp($c, 'Global') === 0) {
            return [];
        }
        if (function_exists('agency_salary_country_aliases')) {
            $aliases = agency_salary_country_aliases($c);
            if (!empty($aliases)) {
                return $aliases;
            }
        }
        if (strcasecmp($c, 'Pakistan') === 0 || strcasecmp($c, 'PK') === 0) {
            return ['Pakistan', 'PK', 'pk'];
        }
        return [$c];
    }

    /**
     * Fetch complete staff directory with creator name & ID separated.
     *
     * @param mysqli $conn
     * @param array $filters ['country' => '...', 'role' => '...', 'search' => '...', 'include_admin_panel' => true]
     * @return array ['total' => int, 'staff' => array, 'summary' => array, 'countries' => array]
     */
    function staff_directory_fetch(mysqli $conn, array $filters = []): array
    {
        ensure_db_connection($conn);

        $filterCountry = trim((string) ($filters['country'] ?? ''));
        $filterRole = trim((string) ($filters['role'] ?? ''));
        $search = trim((string) ($filters['search'] ?? ''));
        $includeAdminPanel = !isset($filters['include_admin_panel']) || (bool) $filters['include_admin_panel'];

        $countryAliases = staff_directory_country_aliases($filterCountry);

        // 1. Fetch In-App Staff from user_roles + roles + users
        $inAppSql = "
            SELECT 
                ur.id AS assignment_id,
                ur.role_id,
                r.name AS role_name,
                ur.user_id,
                u.unique_user_id,
                u.name AS user_name,
                u.country,
                ur.assigned_by,
                ur.assigned_by_role,
                ur.assigned_at
            FROM user_roles ur
            JOIN roles r ON ur.role_id = r.id
            JOIN users u ON ur.user_id = u.id
            WHERE 1=1
        ";

        $types = '';
        $params = [];

        if (!empty($countryAliases)) {
            $placeholders = implode(',', array_fill(0, count($countryAliases), '?'));
            $inAppSql .= " AND u.country IN ($placeholders)";
            $types .= str_repeat('s', count($countryAliases));
            foreach ($countryAliases as $a) {
                $params[] = $a;
            }
        }

        $inAppSql .= " ORDER BY ur.role_id ASC, ur.id DESC";

        $stmt = $conn->prepare($inAppSql);
        $rawInApp = [];
        $assignedByIds = [];

        if ($stmt) {
            if ($types !== '') {
                $stmt->bind_param($types, ...$params);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $rawInApp[] = $row;
                $by = trim((string) ($row['assigned_by'] ?? ''));
                if ($by !== '' && $by !== '0') {
                    $assignedByIds[$by] = $by;
                }
            }
            $stmt->close();
        }

        // 2. Fetch Admin Panel Staff from admins table
        $rawAdminPanel = [];
        if ($includeAdminPanel) {
            $adminSql = "SELECT id, username, role, country, created_by, is_active FROM admins WHERE role NOT IN ('admin')";
            $adminTypes = '';
            $adminParams = [];

            if (!empty($countryAliases)) {
                $placeholders = implode(',', array_fill(0, count($countryAliases), '?'));
                $adminSql .= " AND country IN ($placeholders)";
                $adminTypes .= str_repeat('s', count($countryAliases));
                foreach ($countryAliases as $a) {
                    $adminParams[] = $a;
                }
            }

            $adminStmt = $conn->prepare($adminSql);
            if ($adminStmt) {
                if ($adminTypes !== '') {
                    $adminStmt->bind_param($adminTypes, ...$adminParams);
                }
                $adminStmt->execute();
                $aRes = $adminStmt->get_result();
                while ($aRow = $aRes->fetch_assoc()) {
                    $rawAdminPanel[] = $aRow;
                    $cBy = trim((string) ($aRow['created_by'] ?? ''));
                    if ($cBy !== '' && $cBy !== '0') {
                        $assignedByIds[$cBy] = $cBy;
                    }
                }
                $adminStmt->close();
            }
        }

        // 3. Resolve Creator Users & Admins
        $creatorUserMap = [];
        if (!empty($assignedByIds)) {
            $escapedIds = [];
            foreach ($assignedByIds as $idVal) {
                $escapedIds[] = "'" . $conn->real_escape_string($idVal) . "'";
            }
            $inClause = implode(',', $escapedIds);

            // Match by id or unique_user_id
            $cQuery = "SELECT id, unique_user_id, name, country FROM users WHERE id IN ($inClause) OR unique_user_id IN ($inClause)";
            $cRes = @$conn->query($cQuery);
            if ($cRes) {
                while ($cRow = $cRes->fetch_assoc()) {
                    $creatorUserMap[(string) $cRow['id']] = $cRow;
                    if (!empty($cRow['unique_user_id'])) {
                        $creatorUserMap[(string) $cRow['unique_user_id']] = $cRow;
                    }
                }
            }
        }

        // Also fetch all admins for creator name resolution
        $adminMap = [];
        $adRes = @$conn->query("SELECT id, username FROM admins");
        if ($adRes) {
            while ($adRow = $adRes->fetch_assoc()) {
                $adminMap[(string) $adRow['id']] = $adRow['username'];
            }
        }

        // 4. Transform in-app staff into standard format
        $records = [];

        foreach ($rawInApp as $row) {
            $norm = staff_directory_normalize_role((string) ($row['role_name'] ?? ''));
            $by = trim((string) ($row['assigned_by'] ?? ''));

            $creatorName = '-';
            $creatorId = '-';

            if ($by === '' || $by === '0') {
                $creatorName = 'System / Initial';
                $creatorId = '-';
            } elseif ($by === '786') {
                $creatorName = 'KALA 💸';
                $creatorId = '00786';
            } elseif (isset($creatorUserMap[$by])) {
                $creatorName = $creatorUserMap[$by]['name'] ?? ('User ' . $by);
                $creatorId = (string) ($creatorUserMap[$by]['unique_user_id'] ?: $creatorUserMap[$by]['id']);
            } elseif (isset($adminMap[$by])) {
                $creatorName = $adminMap[$by] . ($by === '1' ? ' (God Admin)' : ' (Admin Panel)');
                $creatorId = $by;
            } else {
                $creatorName = 'User ' . $by;
                $creatorId = $by;
            }

            $records[] = [
                'id' => (string) $row['user_id'],
                'unique_id' => $row['unique_user_id'] ? (string) $row['unique_user_id'] : null,
                'name' => (string) ($row['user_name'] ?? 'User ' . $row['user_id']),
                'role' => $norm['label'],
                'role_key' => $norm['key'],
                'role_priority' => $norm['priority'],
                'country' => (string) ($row['country'] ?? ''),
                'creator_name' => $creatorName,
                'creator_id' => $creatorId,
                'assigned_at' => (string) ($row['assigned_at'] ?? ''),
                'source' => 'app',
            ];
        }

        // 5. Transform admin panel staff into standard format
        if ($includeAdminPanel) {
            foreach ($rawAdminPanel as $a) {
                $cBy = trim((string) ($a['created_by'] ?? ''));
                $cName = 'admin (God Admin)';
                $cId = '1';

                if ($cBy !== '' && $cBy !== '0') {
                    if (isset($adminMap[$cBy])) {
                        $cName = $adminMap[$cBy] . ($cBy === '1' ? ' (God Admin)' : '');
                        $cId = $cBy;
                    } elseif (isset($creatorUserMap[$cBy])) {
                        $cName = $creatorUserMap[$cBy]['name'];
                        $cId = (string) ($creatorUserMap[$cBy]['unique_user_id'] ?: $cBy);
                    }
                }

                $roleLabel = 'Sub-Admin (Admin Panel)';
                $roleKey = 'admin_panel';
                $priority = 6;

                if (strcasecmp((string) $a['role'], 'super_admin') === 0) {
                    $roleLabel = 'Super Admin (Admin Panel)';
                    $priority = 3;
                } elseif (strcasecmp((string) $a['role'], 'assistant_manager') === 0) {
                    $roleLabel = 'Assistant Manager (Admin Panel)';
                    $priority = 2;
                }

                $records[] = [
                    'id' => (string) $a['id'],
                    'unique_id' => null,
                    'name' => (string) $a['username'],
                    'role' => $roleLabel,
                    'role_key' => $roleKey,
                    'role_priority' => $priority,
                    'country' => (string) ($a['country'] ?? ''),
                    'creator_name' => $cName,
                    'creator_id' => $cId,
                    'assigned_at' => '',
                    'source' => 'admin_panel',
                ];
            }
        }

        // 6. Role Filtering
        if ($filterRole !== '' && strcasecmp($filterRole, 'all') !== 0) {
            $records = array_values(array_filter($records, function ($r) use ($filterRole) {
                return strcasecmp($r['role_key'], $filterRole) === 0 || strcasecmp($r['role'], $filterRole) === 0;
            }));
        }

        // 7. Search Filtering
        if ($search !== '') {
            $sLower = mb_strtolower($search, 'UTF-8');
            $records = array_values(array_filter($records, function ($r) use ($sLower) {
                return (
                    mb_stripos((string) $r['name'], $sLower, 0, 'UTF-8') !== false ||
                    mb_stripos((string) $r['id'], $sLower, 0, 'UTF-8') !== false ||
                    ($r['unique_id'] && mb_stripos((string) $r['unique_id'], $sLower, 0, 'UTF-8') !== false) ||
                    mb_stripos((string) $r['role'], $sLower, 0, 'UTF-8') !== false ||
                    mb_stripos((string) $r['creator_name'], $sLower, 0, 'UTF-8') !== false ||
                    mb_stripos((string) $r['creator_id'], $sLower, 0, 'UTF-8') !== false ||
                    mb_stripos((string) $r['country'], $sLower, 0, 'UTF-8') !== false
                );
            }));
        }

        // 8. Sorting: role_priority ASC, then id ASC (numeric where possible)
        usort($records, function ($a, $b) {
            if ($a['role_priority'] !== $b['role_priority']) {
                return $a['role_priority'] <=> $b['role_priority'];
            }
            $aId = is_numeric($a['id']) ? (int) $a['id'] : $a['id'];
            $bId = is_numeric($b['id']) ? (int) $b['id'] : $b['id'];
            return $aId <=> $bId;
        });

        // 9. Summary Counts
        $summary = [
            'total' => count($records),
            'manager' => 0,
            'assistant_manager' => 0,
            'super_admin' => 0,
            'admin' => 0,
            'bd' => 0,
            'admin_panel' => 0,
        ];

        foreach ($records as $r) {
            $k = $r['role_key'];
            if (isset($summary[$k])) {
                $summary[$k]++;
            }
        }

        // 10. Distinct Countries List
        $countries = ['Pakistan'];
        $cRes = @$conn->query("SELECT DISTINCT country FROM users WHERE country IS NOT NULL AND country != '' ORDER BY country ASC");
        if ($cRes) {
            while ($cRow = $cRes->fetch_assoc()) {
                $cName = trim((string) $cRow['country']);
                if ($cName !== '' && !in_array($cName, $countries, true)) {
                    $countries[] = $cName;
                }
            }
        }

        return [
            'total' => count($records),
            'staff' => $records,
            'summary' => $summary,
            'countries' => $countries,
        ];
    }
}
