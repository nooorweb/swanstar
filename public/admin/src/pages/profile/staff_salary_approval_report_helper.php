<?php
/**
 * Read-only data builder for the pre-payment Staff Payout Approval report (Swan Star).
 *
 * This helper never credits wallets, creates payout rows, or modifies balances.
 */

require_once __DIR__ . '/../../../../staff_commission_helper.php';
require_once __DIR__ . '/../../../../agency_salary_helper.php';
require_once __DIR__ . '/../../../../flutter_staff_helper.php';

if (!function_exists('ssar_approval_period')) {
    /** Fixed client statement requested for the October 2026 staff salary run. */
    function ssar_approval_period(): string
    {
        return '2026-10';
    }
}
if (!function_exists('ssar_default_period')) {
    function ssar_default_period(?string $tzName = 'Asia/Karachi'): string
    {
        try {
            $tz = new DateTimeZone($tzName ?: 'Asia/Karachi');
        } catch (Throwable $e) {
            $tz = new DateTimeZone('UTC');
        }

        return (new DateTimeImmutable('first day of last month', $tz))->format('Y-m');
    }
}

if (!function_exists('ssar_normalize_period')) {
    function ssar_normalize_period(?string $period, ?string $tzName = 'Asia/Karachi'): string
    {
        $period = strtoupper(trim((string) $period));
        if ($period === '') {
            return ssar_default_period($tzName);
        }

        // Allow YYYY-MM or YYYY-MM-H1 / YYYY-MM-H2
        if (!preg_match('/^\d{4}-\d{2}(?:-H[12])?$/', $period)) {
            return ssar_default_period($tzName);
        }

        $bounds = agency_salary_period_bounds_for_key($period, $tzName);
        if ($bounds === null) {
            return ssar_default_period($tzName);
        }

        return $period;
    }
}

if (!function_exists('ssar_payable_diamonds')) {
    /** Existing salary-wallet conversion: $0.60 salary = 1,000,000 diamonds. */
    function ssar_payable_diamonds(float $remainingUsd): float
    {
        return round(max(0.0, $remainingUsd) * 1000000.0 / 0.60, 2);
    }
}

if (!function_exists('ssar_role_label')) {
    function ssar_role_label(string $role): string
    {
        $role = strtolower(trim($role));
        $labels = [
            'manager' => 'Manager',
            'assistant_manager' => 'Assistant Manager',
            'super_admin' => 'Super Admin',
            'admin' => 'Admin',
            'bd' => 'BD',
        ];

        return $labels[$role] ?? ucwords(str_replace('_', ' ', $role));
    }
}

if (!function_exists('ssar_status')) {
    function ssar_status(float $calculatedUsd, float $previouslyPaidUsd): string
    {
        $remaining = round(max(0.0, $calculatedUsd - $previouslyPaidUsd), 2);
        if ($calculatedUsd > 0.0 && $remaining <= 0.0) {
            return 'Paid';
        }
        if ($previouslyPaidUsd > 0.0) {
            return 'Partially Paid';
        }
        return 'Awaiting Client Approval';
    }
}

if (!function_exists('ssar_country_options')) {
    /** @return list<string> */
    function ssar_country_options(mysqli $conn): array
    {
        $countries = [];
        $res = $conn->query("
            SELECT DISTINCT TRIM(u.country) AS country
            FROM users u
            INNER JOIN user_roles ur ON ur.user_id = u.id
            INNER JOIN roles r ON r.id = ur.role_id
            WHERE r.name IN ('Manager', 'Assistant Manager', 'Super Admin', 'Admin', 'BD')
              AND TRIM(IFNULL(u.country, '')) <> ''
            ORDER BY country
        ");
        while ($res && ($row = $res->fetch_assoc())) {
            $c = trim((string) ($row['country'] ?? ''));
            $canon = function_exists('agency_salary_country_canonical')
                ? agency_salary_country_canonical($c)
                : $c;
            if ($canon !== '') {
                $countries[$canon] = $canon;
            }
        }
        natcasesort($countries);
        return array_values($countries);
    }
}

if (!function_exists('ssar_role_options')) {
    /** @return array<string, string> */
    function ssar_role_options(): array
    {
        return [
            'manager' => 'Manager (12%)',
            'assistant_manager' => 'Assistant Manager (10%)',
            'super_admin' => 'Super Admin (3%)',
            'bd' => 'BD (5%)',
            'admin' => 'Admin (Tier 3.5%–10%)',
        ];
    }
}

if (!function_exists('ssar_settled_agency_diamonds')) {
    /**
     * Immutable agency performance already used by a completed agent payout.
     *
     * Staff salary must keep using the original period diamonds after the agent
     * payout resets the agency's pending-work counter.
     *
     * @return array<int, int> agency_id => period diamonds
     */
    function ssar_settled_agency_diamonds(mysqli $conn, string $period): array
    {
        $out = [];
        $tableCheck = $conn->query("SHOW TABLES LIKE 'agency_salary_payouts'");
        if (!$tableCheck || $tableCheck->num_rows === 0) {
            return $out;
        }

        $st = $conn->prepare('
            SELECT agency_id, MAX(this_month_diamonds) AS period_diamonds
            FROM agency_salary_payouts
            WHERE period_ym = ? AND dry_run = 0
            GROUP BY agency_id
        ');
        if (!$st) {
            return $out;
        }

        $st->bind_param('s', $period);
        $st->execute();
        $res = $st->get_result();
        while ($row = $res->fetch_assoc()) {
            $agencyId = (int) ($row['agency_id'] ?? 0);
            if ($agencyId > 0) {
                $out[$agencyId] = max(0, (int) ($row['period_diamonds'] ?? 0));
            }
        }
        $st->close();

        return $out;
    }
}

if (!function_exists('ssar_report_data')) {
    /**
     * @return array{
     *   period:string,
     *   bounds:array<string,mixed>,
     *   rows:list<array<string,mixed>>,
     *   by_role:array<string,array<string,mixed>>,
     *   by_country:array<string,array<string,mixed>>,
     *   summary:array<string,mixed>
     * }
     */
    function ssar_report_data(
        mysqli $conn,
        string $period,
        string $filterCountry = '',
        string $filterRole = '',
        ?string $tzName = 'Asia/Karachi'
    ): array {
        staff_commission_ensure_schema($conn);

        $period = ssar_normalize_period($period, $tzName);
        $bounds = agency_salary_period_bounds_for_key($period, $tzName);
        if ($bounds === null) {
            throw new RuntimeException('Invalid salary period: ' . $period);
        }

        $filterCountry = trim($filterCountry);
        $filterRole = strtolower(trim($filterRole));

        // 1. Preload previously paid records for this period (dry_run = 0)
        $paidMap = [];
        $paidCheck = $conn->query("SHOW TABLES LIKE 'staff_commission_payouts'");
        if ($paidCheck && $paidCheck->num_rows > 0) {
            $paidSt = $conn->prepare('
                SELECT staff_user_id, staff_role,
                       COALESCE(SUM(commission_usd), 0) AS paid_usd,
                       COALESCE(SUM(diamonds_credited), 0) AS paid_diamonds
                FROM staff_commission_payouts
                WHERE period_ym = ? AND dry_run = 0
                GROUP BY staff_user_id, staff_role
            ');
            if ($paidSt) {
                $paidSt->bind_param('s', $period);
                $paidSt->execute();
                $paidRes = $paidSt->get_result();
                while ($paidRow = $paidRes->fetch_assoc()) {
                    $mapKey = (int) $paidRow['staff_user_id'] . ':' . strtolower(trim((string) $paidRow['staff_role']));
                    $paidMap[$mapKey] = [
                        'usd' => round((float) $paidRow['paid_usd'], 2),
                        'diamonds' => round((float) $paidRow['paid_diamonds'], 2),
                    ];
                }
                $paidSt->close();
            }
        }

        // 2. Load settled agency performance before resolving staff trees. Agent
        // payouts reset salary_work_zeroed_until, so recalculating those agencies
        // from the pending-work view would incorrectly erase the historical month.
        $settledAgencyDiamonds = ssar_settled_agency_diamonds($conn, $period);

        // 3. Load all staff hierarchy members
        $staffList = staff_commission_list_staff($conn);

        $rows = [];
        $byRole = [];
        $byCountry = [];
        $allAssignedAgencies = [];

        $summary = [
            'staff_count' => 0,
            'agency_count' => 0,
            'member_count' => 0,
            'country_count' => 0,
            'period_diamonds' => 0,
            'agency_salary_usd' => 0.0,
            'calculated_usd' => 0.0,
            'previously_paid_usd' => 0.0,
            'remaining_usd' => 0.0,
            'payable_diamonds' => 0.0,
            'diamonds_credited' => 0.0,
        ];

        foreach ($staffList as $s) {
            $uid = (int) $s['user_id'];
            $roleKey = strtolower(trim((string) $s['role']));

            // Role filtering
            if ($filterRole !== '' && strcasecmp($filterRole, 'all') !== 0 && $roleKey !== $filterRole) {
                continue;
            }

            // Country filtering
            $staffCountry = (string) ($s['country'] ?? '');
            $canonicalCountry = function_exists('agency_salary_country_canonical')
                ? agency_salary_country_canonical($staffCountry)
                : $staffCountry;
            if ($canonicalCountry === '') {
                $canonicalCountry = 'Global';
            }

            if ($filterCountry !== '' && strcasecmp($filterCountry, 'all') !== 0 && strcasecmp($filterCountry, 'Global') !== 0) {
                $aliases = function_exists('agency_salary_country_aliases')
                    ? agency_salary_country_aliases($filterCountry)
                    : [$filterCountry];
                if ($aliases === []) {
                    $aliases = [$filterCountry];
                }
                $matchedCountry = false;
                $staffCLower = strtolower(trim($staffCountry));
                $canonicalLower = strtolower(trim($canonicalCountry));
                foreach ($aliases as $alias) {
                    $alLower = strtolower(trim((string) $alias));
                    if ($staffCLower === $alLower || $canonicalLower === $alLower) {
                        $matchedCountry = true;
                        break;
                    }
                }
                if (!$matchedCountry) {
                    continue;
                }
            }

            // Resolve agency tree
            $agencyIds = flutter_staff_tree_agency_ids($conn, $uid, $roleKey, true);

            // Check previously paid
            $mapKey = $uid . ':' . $roleKey;
            $previouslyPaidUsd = (float) ($paidMap[$mapKey]['usd'] ?? 0.0);
            $previouslyPaidDiamonds = (float) ($paidMap[$mapKey]['diamonds'] ?? 0.0);

            // If no agencies and nothing previously paid, skip
            if ($agencyIds === [] && $previouslyPaidUsd <= 0.0) {
                continue;
            }

            // Use immutable payout-ledger diamonds for settled agencies. Only
            // calculate live stats for agencies not present in that ledger.
            $periodDiamonds = 0;
            if ($agencyIds !== []) {
                $unsettledAgencyIds = [];
                foreach ($agencyIds as $aid) {
                    $aid = (int) $aid;
                    $allAssignedAgencies[$aid] = true;
                    if (array_key_exists($aid, $settledAgencyDiamonds)) {
                        $periodDiamonds += (int) $settledAgencyDiamonds[$aid];
                    } else {
                        $unsettledAgencyIds[] = $aid;
                    }
                }

                if ($unsettledAgencyIds !== []) {
                    $stats = agency_month_stats_batch($conn, $unsettledAgencyIds, $tzName, $bounds);
                    foreach ($unsettledAgencyIds as $aid) {
                        $periodDiamonds += (int) ($stats[$aid]['this_month_agency_diamonds'] ?? 0);
                    }
                }
            }

            if ($periodDiamonds <= 0 && $previouslyPaidUsd <= 0.0) {
                continue;
            }

            $agencySalaryUsd = staff_commission_agency_salary_usd($periodDiamonds);
            $commissionRate = staff_commission_rate_for($roleKey, $agencySalaryUsd);
            $calculatedUsd = round($agencySalaryUsd * $commissionRate, 2);

            if ($calculatedUsd <= 0.0 && $previouslyPaidUsd <= 0.0) {
                continue;
            }

            $remainingUsd = round(max(0.0, $calculatedUsd - $previouslyPaidUsd), 2);
            $payableDiamonds = ssar_payable_diamonds($remainingUsd);

            $row = [
                'period' => $period,
                'staff_user_id' => $uid,
                'staff_role' => $roleKey,
                'role_label' => ssar_role_label($roleKey),
                'staff_name' => (string) ($s['name'] ?? ''),
                'staff_unique_id' => (string) ($s['unique_user_id'] ?? ''),
                'country' => $canonicalCountry,
                'agency_count' => count($agencyIds),
                'period_diamonds' => $periodDiamonds,
                'agency_salary_usd' => $agencySalaryUsd,
                'commission_rate' => $commissionRate,
                'commission_rate_pct' => round($commissionRate * 100, 2),
                'calculated_usd' => $calculatedUsd,
                'previously_paid_usd' => $previouslyPaidUsd,
                'remaining_usd' => $remainingUsd,
                'payable_diamonds' => $payableDiamonds,
                'diamonds_credited' => $previouslyPaidDiamonds,
                'status' => ssar_status($calculatedUsd, $previouslyPaidUsd),
            ];

            $rows[] = $row;

            // Group by Role
            if (!isset($byRole[$roleKey])) {
                $byRole[$roleKey] = [
                    'role_key' => $roleKey,
                    'role_label' => ssar_role_label($roleKey),
                    'staff_count' => 0,
                    'period_diamonds' => 0,
                    'agency_salary_usd' => 0.0,
                    'calculated_usd' => 0.0,
                    'previously_paid_usd' => 0.0,
                    'remaining_usd' => 0.0,
                    'payable_diamonds' => 0.0,
                    'diamonds_credited' => 0.0,
                ];
            }
            $byRole[$roleKey]['staff_count']++;
            $byRole[$roleKey]['period_diamonds'] += $periodDiamonds;
            $byRole[$roleKey]['agency_salary_usd'] += $agencySalaryUsd;
            $byRole[$roleKey]['calculated_usd'] += $calculatedUsd;
            $byRole[$roleKey]['previously_paid_usd'] += $previouslyPaidUsd;
            $byRole[$roleKey]['remaining_usd'] += $remainingUsd;
            $byRole[$roleKey]['payable_diamonds'] += $payableDiamonds;
            $byRole[$roleKey]['diamonds_credited'] += $previouslyPaidDiamonds;

            // Group by Country
            if (!isset($byCountry[$canonicalCountry])) {
                $byCountry[$canonicalCountry] = [
                    'country' => $canonicalCountry,
                    'staff_count' => 0,
                    'period_diamonds' => 0,
                    'agency_salary_usd' => 0.0,
                    'calculated_usd' => 0.0,
                    'previously_paid_usd' => 0.0,
                    'remaining_usd' => 0.0,
                    'payable_diamonds' => 0.0,
                    'diamonds_credited' => 0.0,
                    'rows' => [],
                ];
            }
            $byCountry[$canonicalCountry]['staff_count']++;
            $byCountry[$canonicalCountry]['period_diamonds'] += $periodDiamonds;
            $byCountry[$canonicalCountry]['agency_salary_usd'] += $agencySalaryUsd;
            $byCountry[$canonicalCountry]['calculated_usd'] += $calculatedUsd;
            $byCountry[$canonicalCountry]['previously_paid_usd'] += $previouslyPaidUsd;
            $byCountry[$canonicalCountry]['remaining_usd'] += $remainingUsd;
            $byCountry[$canonicalCountry]['payable_diamonds'] += $payableDiamonds;
            $byCountry[$canonicalCountry]['diamonds_credited'] += $previouslyPaidDiamonds;
            $byCountry[$canonicalCountry]['rows'][] = $row;

            // Overall Summary
            $summary['staff_count']++;
            $summary['period_diamonds'] += $periodDiamonds;
            $summary['agency_salary_usd'] += $agencySalaryUsd;
            $summary['calculated_usd'] += $calculatedUsd;
            $summary['previously_paid_usd'] += $previouslyPaidUsd;
            $summary['remaining_usd'] += $remainingUsd;
            $summary['payable_diamonds'] += $payableDiamonds;
            $summary['diamonds_credited'] += $previouslyPaidDiamonds;
        }

        $summary['agency_count'] = count($allAssignedAgencies);
        $uniqueAgencyIds = array_map('intval', array_keys($allAssignedAgencies));
        if ($uniqueAgencyIds !== []) {
            $memberCount = count($uniqueAgencyIds); // One owner per agency.
            foreach (array_chunk($uniqueAgencyIds, 500) as $agencyIdChunk) {
                $idList = implode(',', $agencyIdChunk);
                $memberRes = $conn->query("SELECT COUNT(*) AS host_count FROM agency_members WHERE agency_id IN ({$idList})");
                if ($memberRes && ($memberRow = $memberRes->fetch_assoc())) {
                    $memberCount += (int) ($memberRow['host_count'] ?? 0);
                }
            }
            $summary['member_count'] = $memberCount;
        }
        $summary['country_count'] = count($byCountry);

        // Sort countries alphabetically
        uksort($byCountry, 'strnatcasecmp');

        // Standard role sort order: manager, assistant_manager, super_admin, admin, bd
        $roleOrder = ['manager' => 1, 'assistant_manager' => 2, 'super_admin' => 3, 'admin' => 4, 'bd' => 5];
        uksort($byRole, static function ($a, $b) use ($roleOrder): int {
            $oa = $roleOrder[$a] ?? 99;
            $ob = $roleOrder[$b] ?? 99;
            return $oa <=> $ob;
        });

        // Round all money totals
        foreach (['agency_salary_usd', 'calculated_usd', 'previously_paid_usd', 'remaining_usd', 'payable_diamonds', 'diamonds_credited'] as $k) {
            $summary[$k] = round((float) $summary[$k], 2);
        }
        foreach ($byRole as &$rData) {
            foreach (['agency_salary_usd', 'calculated_usd', 'previously_paid_usd', 'remaining_usd', 'payable_diamonds', 'diamonds_credited'] as $k) {
                $rData[$k] = round((float) $rData[$k], 2);
            }
        }
        unset($rData);
        foreach ($byCountry as &$cData) {
            foreach (['agency_salary_usd', 'calculated_usd', 'previously_paid_usd', 'remaining_usd', 'payable_diamonds', 'diamonds_credited'] as $k) {
                $cData[$k] = round((float) $cData[$k], 2);
            }
        }
        unset($cData);

        // Sort rows by country then role then user ID
        usort($rows, static function (array $left, array $right) use ($roleOrder): int {
            $cComp = strnatcasecmp((string) $left['country'], (string) $right['country']);
            if ($cComp !== 0) {
                return $cComp;
            }
            $rComp = ($roleOrder[$left['staff_role']] ?? 99) <=> ($roleOrder[$right['staff_role']] ?? 99);
            if ($rComp !== 0) {
                return $rComp;
            }
            return ((int) $left['staff_user_id']) <=> ((int) $right['staff_user_id']);
        });

        return [
            'period' => $period,
            'bounds' => $bounds,
            'rows' => $rows,
            'by_role' => $byRole,
            'by_country' => $byCountry,
            'summary' => $summary,
        ];
    }
}

