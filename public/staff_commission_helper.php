<?php
/**
 * Staff commission (Manager / AM / Super Admin / Admin / BD).
 *
 * Agency Salary $ = period_diamonds × $0.80 / 1M
 * Diamonds credit  = commission_$ × 1M / $0.60
 *
 * Rates:
 * - Manager 12%
 * - Assistant Manager 10%
 * - Super Admin 3%
 * - BD 5%
 * - Admin tiered on their tree Agency Salary $:
 *     0–3000 → 3.5% | 3001–5000 → 5% | 5001–10000 → 7.5% | above 10000 → 10%
 */

require_once __DIR__ . '/agency_salary_helper.php';
require_once __DIR__ . '/flutter_staff_helper.php';

if (!function_exists('staff_commission_ensure_schema')) {
    function staff_commission_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        try {
            $conn->query("
                CREATE TABLE IF NOT EXISTS staff_commission_payouts (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                staff_user_id INT NOT NULL,
                staff_role VARCHAR(32) NOT NULL,
                period_ym VARCHAR(16) NOT NULL,
                agency_count INT NOT NULL DEFAULT 0,
                period_diamonds BIGINT NOT NULL DEFAULT 0,
                agency_salary_usd DECIMAL(18,2) NOT NULL DEFAULT 0,
                commission_rate DECIMAL(8,4) NOT NULL DEFAULT 0,
                commission_usd DECIMAL(18,2) NOT NULL DEFAULT 0,
                diamonds_credited DECIMAL(18,2) NOT NULL DEFAULT 0,
                message_ok TINYINT(1) NOT NULL DEFAULT 0,
                dry_run TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uk_staff_role_period_live (staff_user_id, staff_role, period_ym, dry_run),
                KEY idx_period (period_ym),
                KEY idx_role (staff_role),
                KEY idx_staff (staff_user_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
            $periodCol = $conn->query("SHOW COLUMNS FROM staff_commission_payouts LIKE 'period_ym'");
            $periodMeta = $periodCol ? $periodCol->fetch_assoc() : null;
            if (!empty($periodMeta['Type']) && stripos((string) $periodMeta['Type'], 'varchar(16)') === false) {
                $conn->query('ALTER TABLE staff_commission_payouts MODIFY period_ym VARCHAR(16) NOT NULL');
            }
        } catch (Throwable $e) {
        }
    }
}

if (!function_exists('staff_commission_flat_rate')) {
    /** Flat % for non-admin roles. */
    function staff_commission_flat_rate(string $role): float
    {
        $role = strtolower(trim($role));
        if ($role === 'manager') {
            return 0.12;
        }
        if ($role === 'assistant_manager') {
            return 0.10;
        }
        if ($role === 'super_admin') {
            return 0.03;
        }
        if ($role === 'bd') {
            return 0.05;
        }
        return 0.0;
    }
}

if (!function_exists('staff_commission_admin_tier_rate')) {
    /** Admin policy 2026 tier on total Agency Salary $. */
    function staff_commission_admin_tier_rate(float $agencySalaryUsd): float
    {
        if ($agencySalaryUsd <= 3000) {
            return 0.035;
        }
        if ($agencySalaryUsd <= 5000) {
            return 0.05;
        }
        if ($agencySalaryUsd <= 10000) {
            return 0.075;
        }
        return 0.10;
    }
}

if (!function_exists('staff_commission_rate_for')) {
    function staff_commission_rate_for(string $role, float $agencySalaryUsd): float
    {
        $role = strtolower(trim($role));
        if ($role === 'admin') {
            return staff_commission_admin_tier_rate($agencySalaryUsd);
        }
        return staff_commission_flat_rate($role);
    }
}

if (!function_exists('staff_commission_agency_salary_usd')) {
    function staff_commission_agency_salary_usd(int $periodDiamonds): float
    {
        return round($periodDiamonds * 0.80 / 1000000.0, 2);
    }
}

if (!function_exists('staff_commission_diamonds_from_usd')) {
    function staff_commission_diamonds_from_usd(float $commissionUsd): float
    {
        if ($commissionUsd <= 0) {
            return 0.0;
        }
        return round($commissionUsd * 1000000.0 / 0.60, 2);
    }
}

if (!function_exists('staff_commission_list_staff')) {
    /**
     * All staff with a hierarchy role.
     * @return list<array{user_id:int,role:string,name:string,unique_user_id:string,country:string}>
     */
    function staff_commission_list_staff(mysqli $conn): array
    {
        flutter_staff_seed_roles($conn);
        $roles = ['Manager', 'Assistant Manager', 'Super Admin', 'Admin', 'BD'];
        $ph = implode(',', array_fill(0, count($roles), '?'));
        $sql = "
            SELECT u.id, u.name, u.unique_user_id, u.country, r.name AS role_name
            FROM user_roles ur
            INNER JOIN roles r ON r.id = ur.role_id
            INNER JOIN users u ON u.id = ur.user_id
            WHERE r.name IN ($ph)
            ORDER BY u.id ASC
        ";
        $st = $conn->prepare($sql);
        if (!$st) {
            return [];
        }
        $types = str_repeat('s', count($roles));
        $st->bind_param($types, ...$roles);
        $st->execute();
        $res = $st->get_result();
        $out = [];
        $seen = [];
        while ($row = $res->fetch_assoc()) {
            $uid = (int) ($row['id'] ?? 0);
            $roleKey = flutter_staff_role_key_from_name((string) ($row['role_name'] ?? ''));
            if ($uid <= 0 || $roleKey === '') {
                continue;
            }
            $pack = $uid . ':' . $roleKey;
            if (isset($seen[$pack])) {
                continue;
            }
            $seen[$pack] = true;
            $out[] = [
                'user_id' => $uid,
                'role' => $roleKey,
                'name' => (string) ($row['name'] ?? ''),
                'unique_user_id' => (string) ($row['unique_user_id'] ?? ''),
                'country' => (string) ($row['country'] ?? ''),
            ];
        }
        $st->close();
        return $out;
    }
}

if (!function_exists('staff_commission_build_candidates')) {
    /**
     * Build payout candidates for a salary month (commission only).
     *
     * @return array{
     *   period:array,
     *   candidates:list<array>,
     *   summary:array{staff:int,agency_salary_usd:float,commission_usd:float,diamonds:float}
     * }
     */
    function staff_commission_build_candidates(mysqli $conn, string $periodKey, string $countryFilter = '', int $limit = 0): array
    {
        staff_commission_ensure_schema($conn);
        $period = agency_salary_period_bounds_for_key($periodKey, 'Asia/Karachi');
        if (!$period) {
            $cur = agency_salary_period_bounds_utc('Asia/Karachi');
            $period = agency_salary_period_bounds_for_key((string) $cur['period_key'], 'Asia/Karachi');
        }
        if (!$period) {
            return [
                'period' => [],
                'candidates' => [],
                'summary' => ['staff' => 0, 'agency_salary_usd' => 0.0, 'commission_usd' => 0.0, 'diamonds' => 0.0],
            ];
        }

        $staffList = staff_commission_list_staff($conn);
        $countryFilter = trim($countryFilter);
        $candidates = [];
        $sumAgencyUsd = 0.0;
        $sumCommUsd = 0.0;
        $sumDiamonds = 0.0;

        foreach ($staffList as $s) {
            if ($countryFilter !== '' && strcasecmp($countryFilter, 'all') !== 0) {
                $aliases = function_exists('agency_salary_country_aliases')
                    ? agency_salary_country_aliases($countryFilter)
                    : [$countryFilter];
                $ok = false;
                $staffC = strtolower(trim((string) $s['country']));
                foreach ($aliases as $a) {
                    if ($staffC === strtolower(trim((string) $a))) {
                        $ok = true;
                        break;
                    }
                }
                if (!$ok) {
                    continue;
                }
            }

            $uid = (int) $s['user_id'];
            $role = (string) $s['role'];
            $agencyIds = flutter_staff_tree_agency_ids($conn, $uid, $role, true);
            if ($agencyIds === []) {
                continue;
            }

            // Already paid this period?
            $chk = $conn->prepare('SELECT id FROM staff_commission_payouts WHERE staff_user_id=? AND staff_role=? AND period_ym=? AND dry_run=0 LIMIT 1');
            $already = false;
            if ($chk) {
                $chk->bind_param('iss', $uid, $role, $period['period_key']);
                $chk->execute();
                $already = (bool) $chk->get_result()->fetch_assoc();
                $chk->close();
            }
            if ($already) {
                continue;
            }

            $stats = agency_month_stats_batch($conn, $agencyIds, 'Asia/Karachi', [
                'this_start' => $period['this_start'],
                'this_end' => $period['this_end'],
                'last_start' => $period['this_start'],
                'last_end' => $period['this_end'],
                'tz' => $period['tz'],
            ]);
            $periodDiamonds = 0;
            foreach ($agencyIds as $aid) {
                $periodDiamonds += (int) ($stats[$aid]['this_month_agency_diamonds'] ?? 0);
            }
            if ($periodDiamonds <= 0) {
                continue;
            }

            $agencySalaryUsd = staff_commission_agency_salary_usd($periodDiamonds);
            $rate = staff_commission_rate_for($role, $agencySalaryUsd);
            if ($rate <= 0) {
                continue;
            }
            $commissionUsd = round($agencySalaryUsd * $rate, 2);
            if ($commissionUsd <= 0) {
                continue;
            }
            $diamonds = staff_commission_diamonds_from_usd($commissionUsd);
            if ($diamonds <= 0) {
                continue;
            }

            $candidates[] = [
                'staff_user_id' => $uid,
                'staff_role' => $role,
                'staff_name' => (string) $s['name'],
                'staff_unique_id' => (string) $s['unique_user_id'],
                'country' => (string) $s['country'],
                'agency_count' => count($agencyIds),
                'period_diamonds' => $periodDiamonds,
                'agency_salary_usd' => $agencySalaryUsd,
                'commission_rate' => $rate,
                'commission_usd' => $commissionUsd,
                'diamonds_to_credit' => $diamonds,
            ];
            $sumAgencyUsd += $agencySalaryUsd;
            $sumCommUsd += $commissionUsd;
            $sumDiamonds += $diamonds;

            if ($limit > 0 && count($candidates) >= $limit) {
                break;
            }
        }

        return [
            'period' => $period,
            'candidates' => $candidates,
            'summary' => [
                'staff' => count($candidates),
                'agency_salary_usd' => round($sumAgencyUsd, 2),
                'commission_usd' => round($sumCommUsd, 2),
                'diamonds' => round($sumDiamonds, 2),
            ],
        ];
    }
}
