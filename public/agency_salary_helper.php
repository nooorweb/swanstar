<?php
/**
 * Agency salary helpers:
 * - Host $0.60 / Agent $0.20 / Total $0.80 per 1M diamonds (Host Policy 2026 table)
 * - Target diamonds are gift coins only: 1 coin = 1 target. Merchant and admin transfers are not target.
 * - Fast batched this/last month diamonds for admin lists
 * - Per-agency host/agent $ zero overrides (reflects on mobile Host/Agent Centre)
 */

require_once __DIR__ . '/incident_earnings_helper.php';

if (!function_exists('agency_salary_ensure_schema')) {
    function agency_salary_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $cols = [];
        try {
            $res = $conn->query('SHOW COLUMNS FROM agencies');
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $cols[strtolower((string) ($row['Field'] ?? ''))] = true;
                }
            }
            if (empty($cols['salary_host_zeroed'])) {
                $conn->query('ALTER TABLE agencies ADD COLUMN salary_host_zeroed TINYINT(1) NOT NULL DEFAULT 0');
            }
            if (empty($cols['salary_agent_zeroed'])) {
                $conn->query('ALTER TABLE agencies ADD COLUMN salary_agent_zeroed TINYINT(1) NOT NULL DEFAULT 0');
            }
            if (empty($cols['salary_diamonds_zeroed'])) {
                $conn->query('ALTER TABLE agencies ADD COLUMN salary_diamonds_zeroed TINYINT(1) NOT NULL DEFAULT 0');
            }
            if (empty($cols['salary_zeroed_period'])) {
                $conn->query('ALTER TABLE agencies ADD COLUMN salary_zeroed_period VARCHAR(16) NULL DEFAULT NULL');
            }
            if (empty($cols['salary_work_zeroed_until'])) {
                $conn->query('ALTER TABLE agencies ADD COLUMN salary_work_zeroed_until DATETIME NULL DEFAULT NULL');
            }
        } catch (Throwable $e) {
        }

        try {
            $conn->query("
                CREATE TABLE IF NOT EXISTS agency_salary_payouts (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    agency_id INT NOT NULL,
                    owner_user_id INT NOT NULL,
                    period_ym VARCHAR(16) NOT NULL,
                    agent_salary_usd DECIMAL(18,2) NOT NULL DEFAULT 0,
                    diamonds_credited DECIMAL(18,2) NOT NULL DEFAULT 0,
                    this_month_diamonds BIGINT NOT NULL DEFAULT 0,
                    message_ok TINYINT(1) NOT NULL DEFAULT 0,
                    agent_zeroed TINYINT(1) NOT NULL DEFAULT 0,
                    dry_run TINYINT(1) NOT NULL DEFAULT 0,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (id),
                    UNIQUE KEY uk_agency_period_live (agency_id, period_ym, dry_run),
                    KEY idx_period (period_ym),
                    KEY idx_owner (owner_user_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
            $periodCol = $conn->query("SHOW COLUMNS FROM agency_salary_payouts LIKE 'period_ym'");
            $periodMeta = $periodCol ? $periodCol->fetch_assoc() : null;
            if (!empty($periodMeta['Type']) && stripos((string) $periodMeta['Type'], 'varchar(16)') === false) {
                $conn->query('ALTER TABLE agency_salary_payouts MODIFY period_ym VARCHAR(16) NOT NULL');
            }
        } catch (Throwable $e) {
        }
    }
}

if (!function_exists('agency_target_gift_coin_types')) {
    /** Coin-ledger rows that are gift coins. Merchant and admin transfers are not target. */
    function agency_target_gift_coin_types(): array
    {
        return ['user_to_user', 'lucky_gift_split'];
    }
}

if (!function_exists('agency_host_salary_usd')) {
    function agency_host_salary_usd(int $diamonds): float
    {
        return round($diamonds * 0.60 / 1000000.0, 2);
    }
}

if (!function_exists('agency_agent_salary_usd')) {
    function agency_agent_salary_usd(int $diamonds): float
    {
        return round($diamonds * 0.20 / 1000000.0, 2);
    }
}

if (!function_exists('agency_total_salary_usd')) {
    function agency_total_salary_usd(int $diamonds): float
    {
        return round($diamonds * 0.80 / 1000000.0, 2);
    }
}

if (!function_exists('agency_salary_flags')) {
    /**
     * Effective zero flags for the current calendar month.
     * A zero stored for this month, including an older H1/H2 key, still applies.
     *
     * @return array{host_zeroed:bool,agent_zeroed:bool,diamonds_zeroed:bool,zeroed_period:?string,current_period:string}
     */
    function agency_salary_flags(mysqli $conn, int $agencyId): array
    {
        agency_salary_ensure_schema($conn);
        $current = agency_salary_period_bounds_utc('Asia/Karachi')['period_key'];
        $empty = [
            'host_zeroed' => false,
            'agent_zeroed' => false,
            'diamonds_zeroed' => false,
            'zeroed_period' => null,
            'current_period' => $current,
        ];
        if ($agencyId <= 0) {
            return $empty;
        }
        $st = $conn->prepare('SELECT country, salary_host_zeroed, salary_agent_zeroed, salary_diamonds_zeroed, salary_zeroed_period FROM agencies WHERE id = ? LIMIT 1');
        if (!$st) {
            return $empty;
        }
        $st->bind_param('i', $agencyId);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
        $zeroedPeriod = isset($row['salary_zeroed_period']) ? trim((string) $row['salary_zeroed_period']) : '';
        $currentMonth = agency_month_bounds_utc('Asia/Karachi')['period_key'];
        $active = ($zeroedPeriod !== '' && (
            $zeroedPeriod === $currentMonth
            || $zeroedPeriod === $current
            || strpos($zeroedPeriod, $currentMonth) === 0
        ));
        return [
            'host_zeroed' => $active && !empty($row['salary_host_zeroed']),
            'agent_zeroed' => $active && !empty($row['salary_agent_zeroed']),
            'diamonds_zeroed' => $active && !empty($row['salary_diamonds_zeroed']),
            'zeroed_period' => $zeroedPeriod !== '' ? $zeroedPeriod : null,
            'current_period' => $currentMonth,
        ];
    }
}

if (!function_exists('agency_salary_flags_batch')) {
    /**
     * @param list<int> $agencyIds
     * @return array<int, array{host_zeroed:bool,agent_zeroed:bool,diamonds_zeroed:bool,zeroed_period:?string,current_period:string}>
     */
    function agency_salary_flags_batch(mysqli $conn, array $agencyIds): array
    {
        agency_salary_ensure_schema($conn);
        $current = agency_salary_period_bounds_utc('Asia/Karachi')['period_key'];
        $out = [];
        $ids = [];
        foreach ($agencyIds as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $ids[$id] = $id;
                $out[$id] = [
                    'host_zeroed' => false,
                    'agent_zeroed' => false,
                    'diamonds_zeroed' => false,
                    'zeroed_period' => null,
                    'current_period' => $current,
                ];
            }
        }
        $ids = array_values($ids);
        if ($ids === []) {
            return $out;
        }
        foreach (array_chunk($ids, 500) as $chunk) {
            $in = implode(',', array_map('intval', $chunk));
            $res = @$conn->query("SELECT id, country, salary_host_zeroed, salary_agent_zeroed, salary_diamonds_zeroed, salary_zeroed_period FROM agencies WHERE id IN ($in)");
            while ($res && ($row = $res->fetch_assoc())) {
                $aid = (int) $row['id'];
                $zeroedPeriod = trim((string) ($row['salary_zeroed_period'] ?? ''));
                $currentMonth = agency_month_bounds_utc('Asia/Karachi')['period_key'];
                $active = ($zeroedPeriod !== '' && (
                    $zeroedPeriod === $currentMonth
                    || $zeroedPeriod === $current
                    || strpos($zeroedPeriod, $currentMonth) === 0
                ));
                $out[$aid] = [
                    'host_zeroed' => $active && !empty($row['salary_host_zeroed']),
                    'agent_zeroed' => $active && !empty($row['salary_agent_zeroed']),
                    'diamonds_zeroed' => $active && !empty($row['salary_diamonds_zeroed']),
                    'zeroed_period' => $zeroedPeriod !== '' ? $zeroedPeriod : null,
                    'current_period' => $currentMonth,
                ];
            }
        }
        return $out;
    }
}

if (!function_exists('agency_salary_set_zero')) {
    /**
     * @param 'host'|'agent'|'diamonds'|'both'|'all' $which
     */
    function agency_salary_set_zero(mysqli $conn, int $agencyId, string $which, bool $zero): bool
    {
        agency_salary_ensure_schema($conn);
        if ($agencyId <= 0) {
            return false;
        }
        $which = strtolower(trim($which));
        $val = $zero ? 1 : 0;
        $period = agency_month_bounds_utc('Asia/Karachi')['period_key'];
        $ok = false;
        if ($which === 'host') {
            $st = $conn->prepare('UPDATE agencies SET salary_host_zeroed = ?, salary_zeroed_period = IF(?=1, ?, salary_zeroed_period) WHERE id = ?');
            if (!$st) {
                return false;
            }
            $st->bind_param('iisi', $val, $val, $period, $agencyId);
            $ok = $st->execute();
            $st->close();
        } elseif ($which === 'agent') {
            $st = $conn->prepare('UPDATE agencies SET salary_agent_zeroed = ?, salary_zeroed_period = IF(?=1, ?, salary_zeroed_period) WHERE id = ?');
            if (!$st) {
                return false;
            }
            $st->bind_param('iisi', $val, $val, $period, $agencyId);
            $ok = $st->execute();
            $st->close();
        } elseif ($which === 'diamonds') {
            $st = $conn->prepare('UPDATE agencies SET salary_diamonds_zeroed = ?, salary_zeroed_period = IF(?=1, ?, salary_zeroed_period) WHERE id = ?');
            if (!$st) {
                return false;
            }
            $st->bind_param('iisi', $val, $val, $period, $agencyId);
            $ok = $st->execute();
            $st->close();
        } elseif ($which === 'both') {
            if ($zero) {
                $st = $conn->prepare('UPDATE agencies SET salary_host_zeroed = 1, salary_agent_zeroed = 1, salary_zeroed_period = ? WHERE id = ?');
                if (!$st) {
                    return false;
                }
                $st->bind_param('si', $period, $agencyId);
            } else {
                $st = $conn->prepare('UPDATE agencies SET salary_host_zeroed = 0, salary_agent_zeroed = 0 WHERE id = ?');
                if (!$st) {
                    return false;
                }
                $st->bind_param('i', $agencyId);
            }
            $ok = $st->execute();
            $st->close();
        } elseif ($which === 'all') {
            if ($zero) {
                $st = $conn->prepare('UPDATE agencies SET salary_host_zeroed = 1, salary_agent_zeroed = 1, salary_diamonds_zeroed = 1, salary_zeroed_period = ? WHERE id = ?');
                if (!$st) {
                    return false;
                }
                $st->bind_param('si', $period, $agencyId);
            } else {
                $st = $conn->prepare('UPDATE agencies SET salary_host_zeroed = 0, salary_agent_zeroed = 0, salary_diamonds_zeroed = 0, salary_zeroed_period = NULL WHERE id = ?');
                if (!$st) {
                    return false;
                }
                $st->bind_param('i', $agencyId);
            }
            $ok = $st->execute();
            $st->close();
        }
        if ($ok && $zero && function_exists('agency_salary_end_of_karachi_day_utc')) {
            $until = agency_salary_end_of_karachi_day_utc();
            $mark = $conn->prepare('UPDATE agencies SET salary_work_zeroed_until = ? WHERE id = ?');
            if ($mark) {
                $mark->bind_param('si', $until, $agencyId);
                $mark->execute();
                $mark->close();
            }
        }
        if ($ok && !$zero && ($which === 'all' || $which === 'both')) {
            @$conn->query('UPDATE agencies SET salary_work_zeroed_until = NULL WHERE id = ' . (int) $agencyId);
        }
        return (bool) $ok;
    }
}

if (!function_exists('agency_salary_apply_host')) {
    function agency_salary_apply_host(float $usd, bool $hostZeroed): float
    {
        return $hostZeroed ? 0.0 : round($usd, 2);
    }
}

if (!function_exists('agency_salary_apply_agent')) {
    function agency_salary_apply_agent(float $usd, bool $agentZeroed): float
    {
        return $agentZeroed ? 0.0 : round($usd, 2);
    }
}

if (!function_exists('agency_salary_apply_diamonds')) {
    /** Salary-period diamonds display (does not delete gift history). */
    function agency_salary_apply_diamonds(int $diamonds, bool $diamondsZeroed): int
    {
        return $diamondsZeroed ? 0 : max(0, $diamonds);
    }
}

if (!function_exists('agency_salary_country_alias_map')) {
    /**
     * Canonical country name => list of known spellings/codes stored in agencies/users.
     * Used so PK/Pakistan (and other code↔name pairs) resolve to the same agencies.
     *
     * @return array<string, list<string>>
     */
    function agency_salary_country_alias_map(): array
    {
        return [
            'Afghanistan' => ['Afghanistan', 'AF', 'AFG'],
            'Albania' => ['Albania', 'AL', 'ALB'],
            'Algeria' => ['Algeria', 'DZ', 'DZA'],
            'Argentina' => ['Argentina', 'AR', 'ARG'],
            'Australia' => ['Australia', 'AU', 'AUS'],
            'Austria' => ['Austria', 'AT', 'AUT'],
            'Azerbaijan' => ['Azerbaijan', 'AZ', 'AZE'],
            'Bahrain' => ['Bahrain', 'BH', 'BHR'],
            'Bangladesh' => ['Bangladesh', 'BD', 'BGD'],
            'Belarus' => ['Belarus', 'BY', 'BLR'],
            'Belgium' => ['Belgium', 'BE', 'BEL'],
            'Bolivia' => ['Bolivia', 'BO', 'BOL'],
            'Brazil' => ['Brazil', 'BR', 'BRA'],
            'Burkina Faso' => ['Burkina Faso', 'BF', 'BFA'],
            'Cameroon' => ['Cameroon', 'CM', 'CMR'],
            'Canada' => ['Canada', 'CA', 'CAN'],
            'China' => ['China', 'CN', 'CHN', 'PRC'],
            'Colombia' => ['Colombia', 'CO', 'COL'],
            'Costa Rica' => ['Costa Rica', 'CR', 'CRI'],
            'Czech Republic' => ['Czech Republic', 'Czechia', 'CZ', 'CZE'],
            'Dominican Republic' => ['Dominican Republic', 'DO', 'DOM'],
            'Ecuador' => ['Ecuador', 'EC', 'ECU'],
            'Egypt' => ['Egypt', 'EG', 'EGY'],
            'El Salvador' => ['El Salvador', 'SV', 'SLV'],
            'Ethiopia' => ['Ethiopia', 'ET', 'ETH'],
            'France' => ['France', 'FR', 'FRA'],
            'Gabon' => ['Gabon', 'GA', 'GAB'],
            'Germany' => ['Germany', 'DE', 'DEU'],
            'Ghana' => ['Ghana', 'GH', 'GHA'],
            'Hong Kong' => ['Hong Kong', 'HK', 'HKG'],
            'India' => ['India', 'IN', 'IND'],
            'Indonesia' => ['Indonesia', 'ID', 'IDN'],
            'Iraq' => ['Iraq', 'IQ', 'IRQ'],
            'Ireland' => ['Ireland', 'IE', 'IRL'],
            'Italy' => ['Italy', 'IT', 'ITA'],
            'Japan' => ['Japan', 'JP', 'JPN'],
            'Jordan' => ['Jordan', 'JO', 'JOR'],
            'Kenya' => ['Kenya', 'KE', 'KEN'],
            'Kuwait' => ['Kuwait', 'KW', 'KWT'],
            'Laos' => ['Laos', 'Lao', 'LA', 'LAO'],
            'Lebanon' => ['Lebanon', 'LB', 'LBN'],
            'Libya' => ['Libya', 'LY', 'LBY'],
            'Macau' => ['Macau', 'Macao', 'MO', 'MAC'],
            'Madagascar' => ['Madagascar', 'MG', 'MDG'],
            'Malawi' => ['Malawi', 'MW', 'MWI'],
            'Malaysia' => ['Malaysia', 'MY', 'MYS'],
            'Mexico' => ['Mexico', 'MX', 'MEX'],
            'Morocco' => ['Morocco', 'MA', 'MAR'],
            'Myanmar [Burma]' => ['Myanmar [Burma]', 'Myanmar', 'Burma', 'MM', 'MMR'],
            'Nepal' => ['Nepal', 'NP', 'NPL'],
            'Netherlands' => ['Netherlands', 'NL', 'NLD', 'Holland'],
            'New Zealand' => ['New Zealand', 'NZ', 'NZL'],
            'Nigeria' => ['Nigeria', 'NG', 'NGA'],
            'Oman' => ['Oman', 'OM', 'OMN'],
            'Pakistan' => ['Pakistan', 'PK', 'PAK'],
            'Palestinian Territories' => ['Palestinian Territories', 'Palestine', 'PS', 'PSE'],
            'Panama' => ['Panama', 'PA', 'PAN'],
            'Philippines' => ['Philippines', 'PH', 'PHL'],
            'Qatar' => ['Qatar', 'QA', 'QAT'],
            'Russia' => ['Russia', 'Russian Federation', 'RU', 'RUS'],
            'Saudi Arabia' => ['Saudi Arabia', 'SA', 'SAU', 'KSA'],
            'Senegal' => ['Senegal', 'SN', 'SEN'],
            'Sierra Leone' => ['Sierra Leone', 'SL', 'SLE'],
            'Singapore' => ['Singapore', 'SG', 'SGP'],
            'South Africa' => ['South Africa', 'ZA', 'ZAF'],
            'South Korea' => ['South Korea', 'Korea, Republic of', 'KR', 'KOR'],
            'Sri Lanka' => ['Sri Lanka', 'LK', 'LKA'],
            'Sudan' => ['Sudan', 'SD', 'SDN'],
            'Syria' => ['Syria', 'Syrian Arab Republic', 'SY', 'SYR'],
            'Taiwan' => ['Taiwan', 'TW', 'TWN'],
            'Thailand' => ['Thailand', 'TH', 'THA'],
            'Turkey' => ['Turkey', 'Türkiye', 'TR', 'TUR'],
            'Ukraine' => ['Ukraine', 'UA', 'UKR'],
            'United Arab Emirates' => ['United Arab Emirates', 'UAE', 'AE', 'ARE'],
            'United Kingdom' => ['United Kingdom', 'UK', 'GB', 'GBR', 'Great Britain'],
            'United States' => ['United States', 'United States of America', 'US', 'USA', 'UM'],
            'Vietnam' => ['Vietnam', 'Viet Nam', 'VN', 'VNM'],
            'Yemen' => ['Yemen', 'YE', 'YEM'],
            'Global' => ['Global', 'ALL', 'Worldwide'],
        ];
    }
}

if (!function_exists('agency_salary_country_aliases')) {
    /**
     * Expand country filter so codes + full names match the same agencies.
     *
     * @return list<string>
     */
    function agency_salary_country_aliases(string $country): array
    {
        $c = trim($country);
        if ($c === '') {
            return [];
        }
        $key = strtolower($c);
        $map = agency_salary_country_alias_map();
        foreach ($map as $canonical => $aliases) {
            foreach ($aliases as $alias) {
                if (strtolower((string) $alias) === $key) {
                    // Deduplicate while preserving first-seen casing from the map.
                    $out = [];
                    $seen = [];
                    foreach ($aliases as $a) {
                        $lk = strtolower((string) $a);
                        if (isset($seen[$lk])) {
                            continue;
                        }
                        $seen[$lk] = true;
                        $out[] = (string) $a;
                    }
                    // Always include the raw input too (odd casing in DB).
                    if (!isset($seen[$key])) {
                        $out[] = $c;
                    }
                    return $out;
                }
            }
        }
        return [$c];
    }
}

if (!function_exists('agency_salary_country_canonical')) {
    /** Display/group key for country codes vs full names. */
    function agency_salary_country_canonical(?string $country): string
    {
        $c = trim((string) $country);
        if ($c === '' || strcasecmp($c, 'Global') === 0 || strcasecmp($c, 'all') === 0) {
            return 'Global';
        }
        $key = strtolower($c);
        foreach (agency_salary_country_alias_map() as $canonical => $aliases) {
            foreach ($aliases as $alias) {
                if (strtolower((string) $alias) === $key) {
                    return (string) $canonical;
                }
            }
        }
        return $c;
    }
}

if (!function_exists('agency_salary_country_is_pakistan')) {
    /** PK / PAK / Pakistan. Work zero is limited to this country. */
    function agency_salary_country_is_pakistan(?string $country): bool
    {
        return strcasecmp(agency_salary_country_canonical($country), 'Pakistan') === 0;
    }
}

if (!function_exists('agency_salary_admin_work_is_zero')) {
    /**
     * Kept for older callers. Staff work is no longer forced to 0.
     * Diamonds after the zero day are counted in the agency stats those screens sum.
     */
    function agency_salary_admin_work_is_zero(string $staffKey, ?string $country): bool
    {
        return false;
    }
}

if (!function_exists('agency_salary_end_of_karachi_day_utc')) {
    /** End of a Karachi calendar day, stored as UTC. Default is today. */
    function agency_salary_end_of_karachi_day_utc(?string $day = 'today'): string
    {
        $tz = new DateTimeZone('Asia/Karachi');
        $end = new DateTimeImmutable(trim((string) $day) . ' 23:59:59', $tz);
        return $end->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}

if (!function_exists('agency_salary_count_after_utc')) {
    /** First moment that counts: the second after the zero cutoff. Empty means no cutoff. */
    function agency_salary_count_after_utc(?string $untilUtc): string
    {
        $untilUtc = trim((string) $untilUtc);
        if ($untilUtc === '') {
            return '';
        }
        $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $untilUtc, new DateTimeZone('UTC'));
        if (!$dt) {
            return '';
        }
        return $dt->modify('+1 second')->format('Y-m-d H:i:s');
    }
}

if (!function_exists('agency_salary_zero_covers_now')) {
    /** True only through the end of the zero day. The next day this is false. */
    function agency_salary_zero_covers_now(?string $untilUtc): bool
    {
        $untilUtc = trim((string) $untilUtc);
        if ($untilUtc === '') {
            return false;
        }
        return gmdate('Y-m-d H:i:s') <= $untilUtc;
    }
}

if (!function_exists('agency_salary_count_after_for_agency')) {
    function agency_salary_count_after_for_agency(mysqli $conn, int $agencyId): string
    {
        agency_salary_ensure_schema($conn);
        if ($agencyId <= 0) {
            return '';
        }
        $st = $conn->prepare('SELECT salary_work_zeroed_until FROM agencies WHERE id = ? LIMIT 1');
        if (!$st) {
            return '';
        }
        $st->bind_param('i', $agencyId);
        $st->execute();
        $until = (string) ($st->get_result()->fetch_assoc()['salary_work_zeroed_until'] ?? '');
        $st->close();
        return agency_salary_count_after_utc($until);
    }
}

if (!function_exists('agency_salary_period_bounds_utc')) {
    /**
     * Host and agent salary window: one full calendar month (Asia/Karachi by default).
     * Period key is YYYY-MM. Older H1/H2 keys still resolve for past payouts.
     *
     * @return array{
     *   period_key:string,half:int,label:string,ym:string,
     *   this_start:string,this_end:string,last_start:string,last_end:string,
     *   last_period_key:string,tz:string
     * }
     */
    function agency_salary_period_bounds_utc(?string $tzName = 'Asia/Karachi'): array
    {
        $month = agency_month_bounds_utc($tzName);
        $ym = (string) $month['ym'];
        $tz = new DateTimeZone((string) $month['tz']);
        $prev = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $ym . '-01 00:00:00', $tz);
        $lastKey = $prev ? $prev->modify('first day of last month')->format('Y-m') : $ym;
        return [
            'period_key' => $ym,
            'half' => 0,
            'label' => (string) $month['label'],
            'ym' => $ym,
            'this_start' => (string) $month['this_start'],
            'this_end' => (string) $month['this_end'],
            'last_start' => (string) $month['last_start'],
            'last_end' => (string) $month['last_end'],
            'last_period_key' => $lastKey,
            'tz' => (string) $month['tz'],
        ];
    }
}

if (!function_exists('agency_salary_period_bounds_for_key')) {
    /**
     * Resolve YYYY-MM, or an older half key such as 2026-09-H1 / 2026-09-H2.
     *
     * @return array{period_key:string,half:int,label:string,ym:string,this_start:string,this_end:string,tz:string}|null
     */
    function agency_salary_period_bounds_for_key(string $periodKey, ?string $tzName = 'Asia/Karachi'): ?array
    {
        $periodKey = strtoupper(trim($periodKey));
        if (!preg_match('/^(\d{4})-(\d{2})(?:-H([12]))?$/', $periodKey, $m)) {
            return null;
        }
        $y = (int) $m[1];
        $mo = (int) $m[2];
        $half = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : 0;
        if ($mo < 1 || $mo > 12) {
            return null;
        }
        $tzName = trim((string) $tzName);
        if ($tzName === '') {
            $tzName = 'Asia/Karachi';
        }
        try {
            $tz = new DateTimeZone($tzName);
        } catch (Throwable $e) {
            $tz = new DateTimeZone('UTC');
            $tzName = 'UTC';
        }
        $utc = new DateTimeZone('UTC');
        $base = (new DateTimeImmutable('now', $tz))->setDate($y, $mo, 1)->setTime(0, 0, 0);
        if ($half === 0) {
            $thisStartLocal = $base->setDate($y, $mo, 1)->setTime(0, 0, 0);
            $thisEndLocal = $base->modify('last day of this month')->setTime(23, 59, 59);
            $label = $thisStartLocal->format('F Y') . ' (Full Month)';
            $periodKeyOut = sprintf('%04d-%02d', $y, $mo);
        } elseif ($half === 1) {
            $thisStartLocal = $base->setDate($y, $mo, 1)->setTime(0, 0, 0);
            $thisEndLocal = $base->setDate($y, $mo, 15)->setTime(23, 59, 59);
            $label = sprintf('%04d-%02d days 1–15', $y, $mo);
            $periodKeyOut = sprintf('%04d-%02d-H%d', $y, $mo, $half);
        } else {
            $thisStartLocal = $base->setDate($y, $mo, 16)->setTime(0, 0, 0);
            $thisEndLocal = $base->modify('last day of this month')->setTime(23, 59, 59);
            $label = sprintf('%04d-%02d days 16–%d', $y, $mo, (int) $thisEndLocal->format('j'));
            $periodKeyOut = sprintf('%04d-%02d-H%d', $y, $mo, $half);
        }
        return [
            'period_key' => $periodKeyOut,
            'half' => $half,
            'label' => $label,
            'ym' => sprintf('%04d-%02d', $y, $mo),
            'this_start' => $thisStartLocal->setTimezone($utc)->format('Y-m-d H:i:s'),
            'this_end' => $thisEndLocal->setTimezone($utc)->format('Y-m-d H:i:s'),
            'tz' => $tzName,
        ];
    }
}

if (!function_exists('agency_month_bounds_utc')) {
    /**
     * Salary period bounds (full calendar month in Asia/Karachi by default).
     *
     * @return array{this_start:string,this_end:string,last_start:string,last_end:string,tz:string,period_key:string,label:string,ym:string}
     */
    function agency_month_bounds_utc(?string $tzName = 'Asia/Karachi'): array
    {
        $tzName = trim((string) $tzName);
        if ($tzName === '') {
            $tzName = 'Asia/Karachi';
        }
        try {
            $tz = new DateTimeZone($tzName);
        } catch (Throwable $e) {
            $tz = new DateTimeZone('UTC');
            $tzName = 'UTC';
        }
        $utc = new DateTimeZone('UTC');
        $now = new DateTimeImmutable('now', $tz);
        $ym = $now->format('Y-m');

        $thisStartLocal = $now->modify('first day of this month')->setTime(0, 0, 0);
        $thisEndLocal = $now->modify('last day of this month')->setTime(23, 59, 59);

        $prevMonth = $now->modify('first day of last month');
        $lastStartLocal = $prevMonth->setTime(0, 0, 0);
        $lastEndLocal = $now->modify('last day of last month')->setTime(23, 59, 59);

        return [
            'this_start' => $thisStartLocal->setTimezone($utc)->format('Y-m-d H:i:s'),
            'this_end' => $thisEndLocal->setTimezone($utc)->format('Y-m-d H:i:s'),
            'last_start' => $lastStartLocal->setTimezone($utc)->format('Y-m-d H:i:s'),
            'last_end' => $lastEndLocal->setTimezone($utc)->format('Y-m-d H:i:s'),
            'tz' => $tzName,
            'period_key' => $ym,
            'label' => $now->format('F Y') . ' (Full Month)',
            'ym' => $ym,
        ];
    }
}

if (!function_exists('agency_month_stats_batch')) {
    /**
     * Fast this/last month diamonds for many agencies (one gift + one coin query per chunk).
     *
     * @param list<int> $agencyIds
     * @return array<int, array{this_month_agency_diamonds:int,last_month_agency_diamonds:int}>
     */
    function agency_month_stats_batch(mysqli $conn, array $agencyIds, ?string $tzName = 'Asia/Karachi', ?array $boundsOverride = null): array
    {
        agency_salary_ensure_schema($conn);
        $bounds = is_array($boundsOverride) && isset($boundsOverride['this_start'], $boundsOverride['this_end'])
            ? [
                'this_start' => (string) $boundsOverride['this_start'],
                'this_end' => (string) $boundsOverride['this_end'],
                'last_start' => (string) ($boundsOverride['last_start'] ?? $boundsOverride['this_start']),
                'last_end' => (string) ($boundsOverride['last_end'] ?? $boundsOverride['this_end']),
                'tz' => (string) ($boundsOverride['tz'] ?? $tzName ?? 'Asia/Karachi'),
            ]
            : agency_month_bounds_utc($tzName);
        $blank = [
            'this_month_agency_diamonds' => 0,
            'last_month_agency_diamonds' => 0,
        ];
        $ids = [];
        $out = [];
        foreach ($agencyIds as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $ids[$id] = $id;
                $out[$id] = $blank;
            }
        }
        $ids = array_values($ids);
        if ($ids === []) {
            return $out;
        }

        $thisStart = $conn->real_escape_string($bounds['this_start']);
        $thisEnd = $conn->real_escape_string($bounds['this_end']);
        $lastStart = $conn->real_escape_string($bounds['last_start']);
        $lastEnd = $conn->real_escape_string($bounds['last_end']);
        $earningsAfter = [];

        foreach (array_chunk($ids, 150) as $chunk) {
            $in = implode(',', array_map('intval', $chunk));
            // Dedupe owner+member same user (common: owner also in agency_members).
            // Keep earliest join_date so month/tenure match Agent Centre (seen_user_ids).
            /** @var array<string, array{agency_id:int,user_id:int,join_date:string}> $joinMap */
            $joinMap = [];
            $countAfter = [];
            $res = $conn->query("SELECT id, user_id, created_at, salary_work_zeroed_until FROM agencies WHERE id IN ($in)");
            while ($res && ($row = $res->fetch_assoc())) {
                $aid = (int) $row['id'];
                $uid = (int) $row['user_id'];
                $after = agency_salary_count_after_utc((string) ($row['salary_work_zeroed_until'] ?? ''));
                $countAfter[$aid] = $after !== '' ? $after : '1970-01-01 00:00:00';
                $earningsAfter[$aid] = $countAfter[$aid];
                if ($aid <= 0 || $uid <= 0) {
                    continue;
                }
                $jd = (string) ($row['created_at'] ?? '2000-01-01 00:00:00');
                $key = $aid . ':' . $uid;
                if (!isset($joinMap[$key]) || $jd < $joinMap[$key]['join_date']) {
                    $joinMap[$key] = ['agency_id' => $aid, 'user_id' => $uid, 'join_date' => $jd];
                }
            }
            $res = $conn->query("SELECT agency_id, user_id, joined_at FROM agency_members WHERE agency_id IN ($in)");
            while ($res && ($row = $res->fetch_assoc())) {
                $aid = (int) $row['agency_id'];
                $uid = (int) $row['user_id'];
                if ($aid <= 0 || $uid <= 0) {
                    continue;
                }
                $jd = (string) ($row['joined_at'] ?? '2000-01-01 00:00:00');
                $key = $aid . ':' . $uid;
                if (!isset($joinMap[$key]) || $jd < $joinMap[$key]['join_date']) {
                    $joinMap[$key] = ['agency_id' => $aid, 'user_id' => $uid, 'join_date' => $jd];
                }
            }
            if ($joinMap === []) {
                continue;
            }
            $joinParts = [];
            foreach ($joinMap as $jm) {
                $jd = $conn->real_escape_string($jm['join_date']);
                $aid = (int) $jm['agency_id'];
                $after = $conn->real_escape_string($countAfter[$aid] ?? '1970-01-01 00:00:00');
                $joinParts[] = 'SELECT ' . $aid . ' AS agency_id, ' . (int) $jm['user_id']
                    . " AS user_id, '{$jd}' AS join_date, '{$after}' AS count_after";
            }
            $jtable = implode(' UNION ALL ', $joinParts);

            $giftQ = $conn->query("
                SELECT j.agency_id,
                       COALESCE(SUM(CASE
                         WHEN gt.created_at >= GREATEST(j.join_date, '{$thisStart}', j.count_after)
                          AND gt.created_at <= '{$thisEnd}'
                         THEN gt.gift_price * COALESCE(gt.quantity, 1) ELSE 0 END), 0) AS this_gifts,
                       COALESCE(SUM(CASE
                         WHEN gt.created_at >= GREATEST(j.join_date, '{$lastStart}')
                          AND gt.created_at <= '{$lastEnd}'
                         THEN gt.gift_price * COALESCE(gt.quantity, 1) ELSE 0 END), 0) AS last_gifts
                FROM ({$jtable}) j
                LEFT JOIN gift_transactions gt ON gt.receiver_id = j.user_id
                GROUP BY j.agency_id
            ");
            while ($giftQ && ($row = $giftQ->fetch_assoc())) {
                $aid = (int) $row['agency_id'];
                if (!isset($out[$aid])) {
                    continue;
                }
                $out[$aid]['this_month_agency_diamonds'] = (int) round((float) $row['this_gifts']);
                $out[$aid]['last_month_agency_diamonds'] = (int) round((float) $row['last_gifts']);
            }

            $giftCoinTypes = "'" . implode("','", agency_target_gift_coin_types()) . "'";
            $coinQ = $conn->query("
                SELECT j.agency_id,
                       COALESCE(SUM(CASE
                         WHEN ct.created_at >= GREATEST(j.join_date, '{$thisStart}', j.count_after)
                          AND ct.created_at <= '{$thisEnd}'
                         THEN ct.diamond_coins_received ELSE 0 END), 0) AS this_coins,
                       COALESCE(SUM(CASE
                         WHEN ct.created_at >= GREATEST(j.join_date, '{$lastStart}')
                          AND ct.created_at <= '{$lastEnd}'
                         THEN ct.diamond_coins_received ELSE 0 END), 0) AS last_coins
                FROM ({$jtable}) j
                LEFT JOIN coin_transactions ct
                  ON ct.receiver_id = j.user_id
                 AND ct.diamond_coins_received > 0
                 AND LOWER(TRIM(IFNULL(ct.transaction_type, ''))) IN ({$giftCoinTypes})
                GROUP BY j.agency_id
            ");
            while ($coinQ && ($row = $coinQ->fetch_assoc())) {
                $aid = (int) $row['agency_id'];
                if (!isset($out[$aid])) {
                    continue;
                }
                $out[$aid]['this_month_agency_diamonds'] = (int) round(
                    (float) ($out[$aid]['this_month_agency_diamonds'] ?? 0) + (float) $row['this_coins']
                );
                $out[$aid]['last_month_agency_diamonds'] = (int) round(
                    (float) ($out[$aid]['last_month_agency_diamonds'] ?? 0) + (float) $row['last_coins']
                );
            }
        }

        foreach ($out as $aid => &$stats) {
            $thisAfter = $earningsAfter[$aid] ?? '';
            $thisStartBound = max((string) $bounds['this_start'], $thisAfter);
            $stats['this_month_agency_diamonds'] = (int) round((float) incident_amount_subtract(
                (string) $stats['this_month_agency_diamonds'],
                incident_agency_earnings_exclusion($conn, (int) $aid, $thisStartBound, (string) $bounds['this_end'])
            ));
            $stats['last_month_agency_diamonds'] = (int) round((float) incident_amount_subtract(
                (string) $stats['last_month_agency_diamonds'],
                incident_agency_earnings_exclusion($conn, (int) $aid, (string) $bounds['last_start'], (string) $bounds['last_end'])
            ));
        }
        unset($stats);
        return $out;
    }
}

if (!function_exists('agency_salary_payout_source_sql')) {
    /**
     * Agent payouts plus host payouts as one row set for the admin list.
     * Host dollars are exposed as agent_salary_usd so existing screens can read them.
     * salary_kind is 'agent' or 'host'.
     */
    function agency_salary_payout_source_sql(mysqli $conn): string
    {
        agency_salary_ensure_schema($conn);
        try {
            $conn->query("
                CREATE TABLE IF NOT EXISTS agency_host_salary_payouts (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                agency_id INT NOT NULL,
                owner_user_id INT NOT NULL,
                period_ym VARCHAR(16) NOT NULL,
                host_salary_usd DECIMAL(18,2) NOT NULL DEFAULT 0,
                diamonds_credited DECIMAL(18,2) NOT NULL DEFAULT 0,
                period_diamonds BIGINT NOT NULL DEFAULT 0,
                message_ok TINYINT(1) NOT NULL DEFAULT 0,
                dry_run TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uk_agency_period_live (agency_id, period_ym, dry_run),
                KEY idx_period (period_ym)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
            $periodCol = $conn->query("SHOW COLUMNS FROM agency_host_salary_payouts LIKE 'period_ym'");
            $periodMeta = $periodCol ? $periodCol->fetch_assoc() : null;
            if (!empty($periodMeta['Type']) && stripos((string) $periodMeta['Type'], 'varchar(16)') === false) {
                $conn->query('ALTER TABLE agency_host_salary_payouts MODIFY period_ym VARCHAR(16) NOT NULL');
            }
        } catch (Throwable $e) {
        }
        return "
            SELECT id, agency_id, owner_user_id, period_ym,
                   agent_salary_usd, diamonds_credited, this_month_diamonds,
                   message_ok, agent_zeroed, dry_run, created_at,
                   'agent' AS salary_kind
            FROM agency_salary_payouts
            UNION ALL
            SELECT id, agency_id, owner_user_id, period_ym,
                   host_salary_usd AS agent_salary_usd, diamonds_credited,
                   period_diamonds AS this_month_diamonds,
                   message_ok, 0 AS agent_zeroed, dry_run, created_at,
                   'host' AS salary_kind
            FROM agency_host_salary_payouts
        ";
    }
}

if (!function_exists('agency_commission_ensure_schema')) {
    function agency_commission_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        try {
            $conn->query("
                CREATE TABLE IF NOT EXISTS agency_commission_collections (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    agency_id INT NOT NULL,
                    user_id INT NOT NULL,
                    host_diamonds BIGINT NOT NULL DEFAULT 0,
                    commission_usd DECIMAL(18,2) NOT NULL DEFAULT 0.00,
                    diamonds_credited BIGINT NOT NULL DEFAULT 0,
                    diamonds_available BIGINT NOT NULL DEFAULT 0,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (id),
                    KEY idx_agency (agency_id),
                    KEY idx_user (user_id),
                    KEY idx_created (created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");

            $conn->query("
                CREATE TABLE IF NOT EXISTS app_settings (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    setting_key VARCHAR(100) NOT NULL UNIQUE,
                    setting_value LONGTEXT NULL,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");

            $chk = $conn->query("SELECT setting_value FROM app_settings WHERE setting_key = 'agent_commission_enabled' LIMIT 1");
            if (!$chk || $chk->num_rows === 0) {
                @$conn->query("INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES ('agent_commission_enabled', '1')");
            }
        } catch (Throwable $e) {
        }
    }
}

if (!function_exists('agency_commission_setting')) {
    function agency_commission_setting(mysqli $conn, string $key, string $default): string
    {
        agency_commission_ensure_schema($conn);
        try {
            $st = $conn->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1');
            if (!$st) {
                return $default;
            }
            $st->bind_param('s', $key);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $st->close();
            if (!$row) {
                return $default;
            }
            return (string) ($row['setting_value'] ?? $default);
        } catch (Throwable $e) {
            return $default;
        }
    }
}

if (!function_exists('agency_commission_is_enabled')) {
    function agency_commission_is_enabled(mysqli $conn): bool
    {
        $raw = trim(agency_commission_setting($conn, 'agent_commission_collect_enabled', ''));
        if ($raw === '') {
            $raw = agency_commission_setting($conn, 'agent_commission_enabled', '1');
        }
        return in_array(strtolower(trim($raw)), ['1', 'true', 'on', 'yes'], true);
    }
}

if (!function_exists('agency_commission_disabled_message')) {
    function agency_commission_disabled_message(mysqli $conn): string
    {
        $msg = trim(agency_commission_setting(
            $conn,
            'agent_commission_collect_disabled_message',
            'Agent commission collect is temporarily disabled. Please try again later.'
        ));
        return $msg !== '' ? $msg : 'Agent commission collect is temporarily disabled. Please try again later.';
    }
}

if (!function_exists('agency_calculate_unsettled_host_diamonds')) {
    /**
     * Calculates unsettled host diamonds, commission USD, and credited diamonds for an agency.
     * Excludes diamonds already paid by admin (agency_salary_payouts) and past self-collections.
     *
     * @return array{
     *   agency_id:int,owner_id:int,host_diamonds:int,commission_usd:float,
     *   diamonds_credited:int,lifetime_diamonds:int,settled_admin_diamonds:int,
     *   settled_collected_diamonds:int,total_settled_diamonds:int,enabled:bool
     * }
     */
    function agency_calculate_unsettled_host_diamonds(mysqli $conn, int $agencyId): array
    {
        agency_commission_ensure_schema($conn);
        $enabled = agency_commission_is_enabled($conn);

        $defaultRes = [
            'agency_id' => $agencyId,
            'owner_id' => 0,
            'host_diamonds' => 0,
            'commission_usd' => 0.00,
            'diamonds_credited' => 0,
            'lifetime_diamonds' => 0,
            'settled_admin_diamonds' => 0,
            'settled_collected_diamonds' => 0,
            'total_settled_diamonds' => 0,
            'enabled' => $enabled
        ];

        if ($agencyId <= 0) {
            return $defaultRes;
        }

        $owner_stmt = $conn->prepare("SELECT user_id, created_at FROM agencies WHERE id = ? LIMIT 1");
        if (!$owner_stmt) {
            return $defaultRes;
        }
        $owner_stmt->bind_param("i", $agencyId);
        $owner_stmt->execute();
        $owner_data = $owner_stmt->get_result()->fetch_assoc();
        $owner_stmt->close();

        if (!$owner_data) {
            return $defaultRes;
        }
        $owner_id = (int) $owner_data['user_id'];
        $owner_join = (string) ($owner_data['created_at'] ?? '1970-01-01 00:00:00');
        $defaultRes['owner_id'] = $owner_id;

        $member_joins = [];
        if ($owner_id > 0) {
            $member_joins[$owner_id] = $owner_join;
        }

        $members_stmt = $conn->prepare("SELECT user_id, joined_at FROM agency_members WHERE agency_id = ?");
        if ($members_stmt) {
            $members_stmt->bind_param("i", $agencyId);
            $members_stmt->execute();
            $members_res = $members_stmt->get_result();
            while ($row = $members_res->fetch_assoc()) {
                $uid = (int) $row['user_id'];
                if ($uid <= 0) {
                    continue;
                }
                $jat = (string) ($row['joined_at'] ?? '1970-01-01 00:00:00');
                if (!isset($member_joins[$uid]) || $jat < $member_joins[$uid]) {
                    $member_joins[$uid] = $jat;
                }
            }
            $members_stmt->close();
        }

        $totalHostDiamonds = 0.0;
        foreach ($member_joins as $uid => $jdate) {
            $gt = $conn->prepare("
                SELECT COALESCE(SUM(gift_price * COALESCE(quantity, 1)), 0) AS total_gifts
                FROM gift_transactions
                WHERE receiver_id = ? AND created_at >= ?
            ");
            if ($gt) {
                $gt->bind_param("is", $uid, $jdate);
                $gt->execute();
                $totalHostDiamonds += (float) ($gt->get_result()->fetch_assoc()['total_gifts'] ?? 0);
                $gt->close();
            }

            $ct = $conn->prepare("
                SELECT COALESCE(SUM(diamond_coins_received), 0) AS total_coins
                FROM coin_transactions
                WHERE receiver_id = ?
                  AND diamond_coins_received > 0
                  AND LOWER(TRIM(IFNULL(transaction_type, ''))) IN ('user_to_user', 'lucky_gift_split')
                  AND created_at >= ?
            ");
            if ($ct) {
                $ct->bind_param("is", $uid, $jdate);
                $ct->execute();
                $totalHostDiamonds += (float) ($ct->get_result()->fetch_assoc()['total_coins'] ?? 0);
                $ct->close();
            }
        }
        $lifetimeHostDiamonds = (int) round($totalHostDiamonds);

        // Exclude diamonds already paid by admin (agency_salary_payouts where dry_run = 0)
        $adminPaidDiamonds = 0;
        $apStmt = $conn->prepare("
            SELECT COALESCE(SUM(this_month_diamonds), 0) AS paid_diamonds
            FROM agency_salary_payouts
            WHERE agency_id = ? AND dry_run = 0
        ");
        if ($apStmt) {
            $apStmt->bind_param("i", $agencyId);
            $apStmt->execute();
            $adminPaidDiamonds = (int) ($apStmt->get_result()->fetch_assoc()['paid_diamonds'] ?? 0);
            $apStmt->close();
        }

        // Exclude diamonds already collected by agency owner
        $collectedDiamonds = 0;
        $scStmt = $conn->prepare("
            SELECT COALESCE(SUM(host_diamonds), 0) AS collected_diamonds
            FROM agency_commission_collections
            WHERE agency_id = ?
        ");
        if ($scStmt) {
            $scStmt->bind_param("i", $agencyId);
            $scStmt->execute();
            $collectedDiamonds = (int) ($scStmt->get_result()->fetch_assoc()['collected_diamonds'] ?? 0);
            $scStmt->close();
        }

        $lifetimeHostDiamonds = (int) round((float) incident_amount_subtract(
            (string) $lifetimeHostDiamonds, incident_agency_earnings_exclusion($conn, $agencyId)
        ));
        $collectedDiamonds = (int) round((float) incident_amount_subtract(
            (string) $collectedDiamonds, incident_earnings_exclusion($conn, 'settled:' . $agencyId, [$agencyId])
        ));
        $totalSettled = $adminPaidDiamonds + $collectedDiamonds;
        $pendingHostDiamonds = max(0, $lifetimeHostDiamonds - $totalSettled);

        $commissionUsd = round($pendingHostDiamonds * 0.20 / 1000000.0, 2);
        $diamondsCredited = (int) round($pendingHostDiamonds * 0.20);

        return [
            'agency_id' => $agencyId,
            'owner_id' => $owner_id,
            'host_diamonds' => $pendingHostDiamonds,
            'commission_usd' => $commissionUsd,
            'diamonds_credited' => $diamondsCredited,
            'lifetime_diamonds' => $lifetimeHostDiamonds,
            'settled_admin_diamonds' => $adminPaidDiamonds,
            'settled_collected_diamonds' => $collectedDiamonds,
            'total_settled_diamonds' => $totalSettled,
            'enabled' => $enabled
        ];
    }
}

if (!function_exists('agency_collect_agent_commission')) {
    /**
     * Executes atomic collection of pending agent commission in one transaction:
     * 1. Lock owner's pending host diamonds so a second tap cannot pay them again.
     * 2. Add diamonds_credited to diamond_coins (Diamonds available).
     * 3. Mark those host diamonds as settled (insert into agency_commission_collections).
     * 4. Insert one Swan Star Assistant message for that owner only.
     *
     * @return array{status:string,message?:string,enabled:bool,data?:array}
     */
    function agency_collect_agent_commission(mysqli $conn, int $agencyId, int $userId): array
    {
        agency_commission_ensure_schema($conn);
        $enabled = agency_commission_is_enabled($conn);

        if (!$enabled) {
            return [
                'status' => 'error',
                'message' => agency_commission_disabled_message($conn),
                'enabled' => false
            ];
        }

        if ($agencyId <= 0 || $userId <= 0) {
            return [
                'status' => 'error',
                'message' => 'Invalid agency_id or user_id',
                'enabled' => true
            ];
        }

        $conn->begin_transaction();
        try {
            // 1. Lock agency row to prevent concurrent race conditions
            $lockAgency = $conn->prepare("SELECT id, user_id FROM agencies WHERE id = ? FOR UPDATE");
            if (!$lockAgency) {
                throw new RuntimeException("Failed to prepare agency lock: " . $conn->error);
            }
            $lockAgency->bind_param("i", $agencyId);
            $lockAgency->execute();
            $agencyRow = $lockAgency->get_result()->fetch_assoc();
            $lockAgency->close();

            if (!$agencyRow) {
                $conn->rollback();
                return [
                    'status' => 'error',
                    'message' => 'Agency not found',
                    'enabled' => true
                ];
            }

            $ownerId = (int) $agencyRow['user_id'];
            if ($ownerId !== $userId) {
                $conn->rollback();
                return [
                    'status' => 'error',
                    'message' => 'Only the agency owner can collect commission',
                    'enabled' => true
                ];
            }

            // 2. Lock user balance row
            $lockUser = $conn->prepare("SELECT id, diamond_coins FROM users WHERE id = ? FOR UPDATE");
            if (!$lockUser) {
                throw new RuntimeException("Failed to prepare user lock: " . $conn->error);
            }
            $lockUser->bind_param("i", $ownerId);
            $lockUser->execute();
            $userRow = $lockUser->get_result()->fetch_assoc();
            $lockUser->close();

            if (!$userRow) {
                $conn->rollback();
                return [
                    'status' => 'error',
                    'message' => 'Owner user record not found',
                    'enabled' => true
                ];
            }

            // 3. Re-calculate pending diamonds under the exclusive lock
            $calc = agency_calculate_unsettled_host_diamonds($conn, $agencyId);
            $hostDiamonds = (int) ($calc['host_diamonds'] ?? 0);
            $commissionUsd = (float) ($calc['commission_usd'] ?? 0.0);
            $diamondsCredited = (int) ($calc['diamonds_credited'] ?? 0);

            if ($hostDiamonds <= 0 || $diamondsCredited <= 0) {
                $conn->rollback();
                return [
                    'status' => 'error',
                    'message' => 'No pending agent commission',
                    'enabled' => true
                ];
            }

            // 4. Add diamonds_credited to diamond_coins (Diamonds available)
            $diamondsFloat = (float) $diamondsCredited;

            // user_coins ledger
            $updCoins = $conn->prepare("
                INSERT INTO user_coins (user_id, gold_coins, diamond_coins)
                VALUES (?, 0.00, ?)
                ON DUPLICATE KEY UPDATE diamond_coins = diamond_coins + ?, updated_at = NOW()
            ");
            if ($updCoins) {
                $updCoins->bind_param("idd", $ownerId, $diamondsFloat, $diamondsFloat);
                $updCoins->execute();
                $updCoins->close();
            }

            // users table
            $updUsers = $conn->prepare("UPDATE users SET diamond_coins = diamond_coins + ?, updated_at = NOW() WHERE id = ?");
            if (!$updUsers) {
                throw new RuntimeException("Failed to prepare users balance update: " . $conn->error);
            }
            $updUsers->bind_param("di", $diamondsFloat, $ownerId);
            if (!$updUsers->execute()) {
                throw new RuntimeException("Failed to update users balance: " . $updUsers->error);
            }
            $updUsers->close();

            // Read authoritative new Diamonds available balance
            $balStmt = $conn->prepare("SELECT diamond_coins FROM users WHERE id = ?");
            $balStmt->bind_param("i", $ownerId);
            $balStmt->execute();
            $newBalRow = $balStmt->get_result()->fetch_assoc();
            $balStmt->close();
            $diamondsAvailable = (int) round((float) ($newBalRow['diamond_coins'] ?? 0));

            // 5. Mark host diamonds as settled (record in agency_commission_collections)
            $insCol = $conn->prepare("
                INSERT INTO agency_commission_collections
                    (agency_id, user_id, host_diamonds, commission_usd, diamonds_credited, diamonds_available, created_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            if (!$insCol) {
                throw new RuntimeException("Failed to prepare collection log: " . $conn->error);
            }
            $insCol->bind_param("iiidii", $agencyId, $ownerId, $hostDiamonds, $commissionUsd, $diamondsCredited, $diamondsAvailable);
            if (!$insCol->execute()) {
                throw new RuntimeException("Failed to insert collection log: " . $insCol->error);
            }
            $collectionId = (int) $conn->insert_id;
            $insCol->close();

            // 6. Insert one Swan Star Assistant message for that owner only
            $msgTitle = "Commission collected";
            $msgContent = "You collected $" . number_format($commissionUsd, 2) . " from " . number_format($hostDiamonds) . " host diamonds. " . number_format($diamondsCredited) . " diamonds were added to Diamonds available. Balance: " . number_format($diamondsAvailable) . " diamonds.";
            $metadata = [
                'type' => 'agent_commission_collected',
                'host_diamonds' => $hostDiamonds,
                'commission_usd' => $commissionUsd,
                'diamonds_credited' => $diamondsCredited,
                'diamonds_available' => $diamondsAvailable,
                'collection_id' => $collectionId
            ];
            $metadataJson = json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $msgStmt = $conn->prepare("
                INSERT INTO admin_messages
                    (message_type, title, content, message, image_path, country, is_global, target_type, target_user_id, metadata, created_at)
                VALUES ('agent_commission_collected', ?, ?, ?, '', '', 0, 'user', ?, ?, NOW())
            ");
            if ($msgStmt) {
                $msgStmt->bind_param("sssss", $msgTitle, $msgContent, $msgContent, $ownerId, $metadataJson);
                $msgStmt->execute();
                $adminMsgId = (int) $conn->insert_id;
                $msgStmt->close();

                if ($adminMsgId > 0) {
                    $uMsgStmt = $conn->prepare("INSERT INTO user_messages (user_id, message_id, is_read, created_at) VALUES (?, ?, 0, NOW())");
                    if ($uMsgStmt) {
                        $uMsgStmt->bind_param("ii", $ownerId, $adminMsgId);
                        $uMsgStmt->execute();
                        $uMsgStmt->close();
                    }
                }
            }

            $conn->commit();

            // 7. Optional FCM notification (non-blocking)
            try {
                if (file_exists(__DIR__ . '/fcm_send_helper.php')) {
                    include_once __DIR__ . '/fcm_send_helper.php';
                    if (function_exists('fcm_notify_assistant')) {
                        fcm_notify_assistant($conn, $ownerId, $msgTitle, $msgContent, [
                            'type' => 'assistant',
                            'message_type' => 'agent_commission_collected',
                            'collection_id' => $collectionId
                        ]);
                    } elseif (function_exists('send_fcm_to_user')) {
                        send_fcm_to_user($conn, $ownerId, $msgTitle, $msgContent, [
                            'type' => 'assistant',
                            'message_type' => 'agent_commission_collected',
                            'collection_id' => $collectionId
                        ]);
                    }
                }
            } catch (Throwable $fcmEx) {
            }

            return [
                'status' => 'success',
                'message' => 'Commission collected',
                'enabled' => true,
                'data' => [
                    'host_diamonds' => $hostDiamonds,
                    'commission_usd' => $commissionUsd,
                    'diamonds_credited' => $diamondsCredited,
                    'diamonds_available' => $diamondsAvailable,
                    'collection_id' => $collectionId,
                    'enabled' => true
                ]
            ];
        } catch (Throwable $e) {
            @$conn->rollback();
            return [
                'status' => 'error',
                'message' => 'Commission collection failed: ' . $e->getMessage(),
                'enabled' => true
            ];
        }
    }
}

