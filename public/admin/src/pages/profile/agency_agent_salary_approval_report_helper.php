<?php
/**
 * Read-only data builder for the pre-payment Agent Salary Approval report.
 *
 * This helper never credits wallets, creates payout rows, or changes salary flags.
 */

require_once __DIR__ . '/../../../../agency_salary_helper.php';

if (!function_exists('aasa_default_period')) {
    function aasa_default_period(?string $tzName = 'Asia/Karachi'): string
    {
        try {
            $tz = new DateTimeZone($tzName ?: 'Asia/Karachi');
        } catch (Throwable $e) {
            $tz = new DateTimeZone('UTC');
        }

        return (new DateTimeImmutable('first day of last month', $tz))->format('Y-m');
    }
}

if (!function_exists('aasa_normalize_period')) {
    function aasa_normalize_period(?string $period, ?string $tzName = 'Asia/Karachi'): string
    {
        $period = trim((string) $period);
        if (!preg_match('/^\d{4}-\d{2}$/', $period)) {
            return aasa_default_period($tzName);
        }

        $bounds = agency_salary_period_bounds_for_key($period, $tzName);
        if ($bounds === null) {
            return aasa_default_period($tzName);
        }

        try {
            $tz = new DateTimeZone($tzName ?: 'Asia/Karachi');
        } catch (Throwable $e) {
            $tz = new DateTimeZone('UTC');
        }
        $currentMonth = (new DateTimeImmutable('now', $tz))->format('Y-m');

        return $period <= $currentMonth ? $period : aasa_default_period($tzName);
    }
}

if (!function_exists('aasa_payable_diamonds')) {
    /** Existing salary-wallet conversion: $0.60 salary = 1,000,000 diamonds. */
    function aasa_payable_diamonds(float $remainingUsd): float
    {
        return round(max(0.0, $remainingUsd) * 1000000.0 / 0.60, 2);
    }
}

if (!function_exists('aasa_status')) {
    function aasa_status(float $calculatedUsd, float $previouslyPaidUsd): string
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

if (!function_exists('aasa_country_options')) {
    /** @return list<string> */
    function aasa_country_options(mysqli $conn): array
    {
        $countries = [];
        $res = $conn->query("SELECT DISTINCT country FROM agencies WHERE TRIM(IFNULL(country, '')) <> '' ORDER BY country");
        while ($res && ($row = $res->fetch_assoc())) {
            $country = agency_salary_country_canonical((string) ($row['country'] ?? ''));
            if ($country !== '') {
                $countries[$country] = $country;
            }
        }
        natcasesort($countries);
        return array_values($countries);
    }
}

if (!function_exists('aasa_report_data')) {
    /**
     * @return array{
     *   period:string,bounds:array<string,mixed>,rows:list<array<string,mixed>>,
     *   countries:array<string,array<string,mixed>>,summary:array<string,mixed>
     * }
     */
    function aasa_report_data(
        mysqli $conn,
        string $period,
        string $filterCountry = '',
        ?string $tzName = 'Asia/Karachi'
    ): array {
        $period = aasa_normalize_period($period, $tzName);
        $bounds = agency_salary_period_bounds_for_key($period, $tzName);
        if ($bounds === null) {
            throw new RuntimeException('Invalid salary period.');
        }

        $where = '1=1';
        $types = '';
        $params = [];
        $filterCountry = trim($filterCountry);

        if ($filterCountry !== '' && strcasecmp($filterCountry, 'all') !== 0 && strcasecmp($filterCountry, 'Global') !== 0) {
            $aliases = agency_salary_country_aliases($filterCountry);
            if ($aliases === []) {
                $aliases = [$filterCountry];
            }
            $lowerAliases = [];
            foreach ($aliases as $alias) {
                $alias = strtolower(trim((string) $alias));
                if ($alias !== '') {
                    $lowerAliases[$alias] = $alias;
                }
            }
            $lowerAliases = array_values($lowerAliases);
            if ($lowerAliases !== []) {
                $where .= ' AND LOWER(TRIM(a.country)) IN (' . implode(',', array_fill(0, count($lowerAliases), '?')) . ')';
                $types .= str_repeat('s', count($lowerAliases));
                array_push($params, ...$lowerAliases);
            }
        }

        $sql = "
            SELECT a.id, a.agency_name, a.agency_code, a.country, a.user_id AS owner_id,
                   u.name AS owner_name, u.username AS owner_username,
                   u.unique_user_id AS owner_unique_id,
                   (SELECT COUNT(*) FROM agency_members am WHERE am.agency_id = a.id) + 1 AS member_count
            FROM agencies a
            LEFT JOIN users u ON u.id = a.user_id
            WHERE {$where}
            ORDER BY a.country ASC, a.id ASC
            LIMIT 10000
        ";
        $st = $conn->prepare($sql);
        if (!$st) {
            throw new RuntimeException('Unable to prepare the approval report.');
        }
        if ($types !== '') {
            $st->bind_param($types, ...$params);
        }
        $st->execute();
        $res = $st->get_result();
        $agencies = [];
        $agencyIds = [];
        while ($row = $res->fetch_assoc()) {
            $agencyId = (int) $row['id'];
            if ($agencyId <= 0) {
                continue;
            }
            $agencyIds[] = $agencyId;
            $agencies[$agencyId] = $row;
        }
        $st->close();

        $stats = agency_month_stats_batch($conn, $agencyIds, $tzName, $bounds);

        $paidByAgency = [];
        $tableCheck = $conn->query("SHOW TABLES LIKE 'agency_salary_payouts'");
        if ($tableCheck && $tableCheck->num_rows > 0) {
            $paid = $conn->prepare('
                SELECT agency_id, COALESCE(SUM(agent_salary_usd), 0) AS paid_usd,
                       COALESCE(SUM(diamonds_credited), 0) AS paid_diamonds
                FROM agency_salary_payouts
                WHERE period_ym = ? AND dry_run = 0
                GROUP BY agency_id
            ');
            if ($paid) {
                $paid->bind_param('s', $period);
                $paid->execute();
                $paidRes = $paid->get_result();
                while ($paidRow = $paidRes->fetch_assoc()) {
                    $paidByAgency[(int) $paidRow['agency_id']] = [
                        'usd' => round((float) $paidRow['paid_usd'], 2),
                        'diamonds' => round((float) $paidRow['paid_diamonds'], 2),
                    ];
                }
                $paid->close();
            }
        }

        $rows = [];
        $countries = [];
        $summary = [
            'country_count' => 0,
            'agency_count' => 0,
            'member_count' => 0,
            'month_diamonds' => 0,
            'calculated_usd' => 0.0,
            'previously_paid_usd' => 0.0,
            'remaining_usd' => 0.0,
            'payable_diamonds' => 0.0,
        ];

        foreach ($agencyIds as $agencyId) {
            $monthDiamonds = (int) ($stats[$agencyId]['this_month_agency_diamonds'] ?? 0);
            $previouslyPaidUsd = (float) ($paidByAgency[$agencyId]['usd'] ?? 0.0);
            if ($monthDiamonds <= 0 && $previouslyPaidUsd <= 0.0) {
                continue;
            }

            $calculatedUsd = agency_agent_salary_usd(max(0, $monthDiamonds));
            if ($calculatedUsd <= 0.0 && $previouslyPaidUsd <= 0.0) {
                continue;
            }
            $remainingUsd = round(max(0.0, $calculatedUsd - $previouslyPaidUsd), 2);
            $payableDiamonds = aasa_payable_diamonds($remainingUsd);
            $agency = $agencies[$agencyId];
            $country = agency_salary_country_canonical((string) ($agency['country'] ?? ''));
            if ($country === '') {
                $country = 'Global';
            }

            $row = [
                'period' => $period,
                'agency_id' => $agencyId,
                'agency_name' => (string) ($agency['agency_name'] ?? ''),
                'agency_code' => (string) ($agency['agency_code'] ?? ''),
                'country' => $country,
                'owner_id' => (int) ($agency['owner_id'] ?? 0),
                'owner_name' => (string) ($agency['owner_name'] ?? $agency['owner_username'] ?? ''),
                'owner_unique_id' => (string) ($agency['owner_unique_id'] ?? ''),
                'member_count' => (int) ($agency['member_count'] ?? 0),
                'month_diamonds' => $monthDiamonds,
                'calculated_usd' => $calculatedUsd,
                'previously_paid_usd' => $previouslyPaidUsd,
                'remaining_usd' => $remainingUsd,
                'payable_diamonds' => $payableDiamonds,
                'status' => aasa_status($calculatedUsd, $previouslyPaidUsd),
            ];
            $rows[] = $row;

            if (!isset($countries[$country])) {
                $countries[$country] = [
                    'country' => $country,
                    'agency_count' => 0,
                    'member_count' => 0,
                    'month_diamonds' => 0,
                    'calculated_usd' => 0.0,
                    'previously_paid_usd' => 0.0,
                    'remaining_usd' => 0.0,
                    'payable_diamonds' => 0.0,
                    'rows' => [],
                ];
            }
            $countries[$country]['agency_count']++;
            $countries[$country]['member_count'] += (int) $row['member_count'];
            $countries[$country]['month_diamonds'] += $monthDiamonds;
            $countries[$country]['calculated_usd'] += $calculatedUsd;
            $countries[$country]['previously_paid_usd'] += $previouslyPaidUsd;
            $countries[$country]['remaining_usd'] += $remainingUsd;
            $countries[$country]['payable_diamonds'] += $payableDiamonds;
            $countries[$country]['rows'][] = $row;

            $summary['agency_count']++;
            $summary['member_count'] += (int) $row['member_count'];
            $summary['month_diamonds'] += $monthDiamonds;
            $summary['calculated_usd'] += $calculatedUsd;
            $summary['previously_paid_usd'] += $previouslyPaidUsd;
            $summary['remaining_usd'] += $remainingUsd;
            $summary['payable_diamonds'] += $payableDiamonds;
        }

        uksort($countries, 'strnatcasecmp');
        $summary['country_count'] = count($countries);
        foreach (['calculated_usd', 'previously_paid_usd', 'remaining_usd', 'payable_diamonds'] as $moneyKey) {
            $summary[$moneyKey] = round((float) $summary[$moneyKey], 2);
        }
        foreach ($countries as &$countryData) {
            foreach (['calculated_usd', 'previously_paid_usd', 'remaining_usd', 'payable_diamonds'] as $moneyKey) {
                $countryData[$moneyKey] = round((float) $countryData[$moneyKey], 2);
            }
        }
        unset($countryData);
        usort($rows, static function (array $left, array $right): int {
            $countryCompare = strnatcasecmp((string) $left['country'], (string) $right['country']);
            return $countryCompare !== 0
                ? $countryCompare
                : ((int) $left['agency_id'] <=> (int) $right['agency_id']);
        });

        return [
            'period' => $period,
            'bounds' => $bounds,
            'rows' => $rows,
            'countries' => $countries,
            'summary' => $summary,
        ];
    }
}
