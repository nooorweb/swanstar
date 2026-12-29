<?php
/**
 * Shared agency list diamond stats (same numbers as agency_manager get_all).
 */

if (!function_exists('agencyListPeriodBounds')) {
    function agencyListPeriodBounds(): array
    {
        if (!function_exists('agency_month_bounds_utc') && is_file(__DIR__ . '/agency_salary_helper.php')) {
            require_once __DIR__ . '/agency_salary_helper.php';
        }
        if (function_exists('agency_month_bounds_utc')) {
            $month = agency_month_bounds_utc('Asia/Karachi');
            return [$month['this_start'], $month['this_end']];
        }
        return [date('Y-m-01 00:00:00'), date('Y-m-t 23:59:59')];
    }
}

if (!function_exists('getAgenciesListStatsBatch')) {
    /** Same numbers as getAgencyDiamondCoins / getAgencyMembersDiamondBalance, one round-trip per list. */
    function getAgenciesListStatsBatch(mysqli $conn, array $agencyIds): array
    {
        [$periodStart, $periodEnd] = agencyListPeriodBounds();
        $blank = [
            'total_diamond_coins' => 0.0,
            'period_15_days_diamond_coins' => 0.0,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'total_member_diamonds' => 0.0,
        ];
        $ids = [];
        foreach ($agencyIds as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        $ids = array_values($ids);
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = $blank;
        }
        if ($ids === []) {
            return $out;
        }
        $in = implode(',', $ids);

        // Dedupe owner+member same user (matches Agent Centre seen_user_ids).
        /** @var array<string, array{agency_id:int,user_id:int,join_date:string}> $joinMap */
        $joinMap = [];
        $res = $conn->query("SELECT id, user_id, created_at FROM agencies WHERE id IN ({$in})");
        while ($res && $row = $res->fetch_assoc()) {
            $aid = (int) $row['id'];
            $uid = (int) $row['user_id'];
            if ($aid <= 0 || $uid <= 0) {
                continue;
            }
            $jd = (string) $row['created_at'];
            $key = $aid . ':' . $uid;
            if (!isset($joinMap[$key]) || $jd < $joinMap[$key]['join_date']) {
                $joinMap[$key] = ['agency_id' => $aid, 'user_id' => $uid, 'join_date' => $jd];
            }
        }
        $res = $conn->query("SELECT agency_id, user_id, joined_at FROM agency_members WHERE agency_id IN ({$in})");
        while ($res && $row = $res->fetch_assoc()) {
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

        $ps = $conn->real_escape_string($periodStart);
        $pe = $conn->real_escape_string($periodEnd);
        if ($joinMap !== []) {
            $joinParts = [];
            foreach ($joinMap as $jm) {
                $jd = $conn->real_escape_string($jm['join_date']);
                $joinParts[] = 'SELECT ' . (int) $jm['agency_id'] . ' AS agency_id, ' . (int) $jm['user_id']
                    . " AS user_id, '{$jd}' AS join_date";
            }
            $jtable = implode(' UNION ALL ', $joinParts);
            $giftQ = $conn->query("
                SELECT j.agency_id,
                       COALESCE(SUM(CASE WHEN gt.created_at >= j.join_date THEN gt.gift_price * COALESCE(gt.quantity, 1) ELSE 0 END), 0) AS total_gifts,
                       COALESCE(SUM(CASE WHEN gt.created_at >= GREATEST(j.join_date, '{$ps}') AND gt.created_at <= '{$pe}' THEN gt.gift_price * COALESCE(gt.quantity, 1) ELSE 0 END), 0) AS period_gifts
                FROM ({$jtable}) j
                LEFT JOIN gift_transactions gt ON gt.receiver_id = j.user_id
                GROUP BY j.agency_id
            ");
            while ($giftQ && $row = $giftQ->fetch_assoc()) {
                $aid = (int) $row['agency_id'];
                if (!isset($out[$aid])) {
                    continue;
                }
                $out[$aid]['total_diamond_coins'] = (float) $row['total_gifts'];
                $out[$aid]['period_15_days_diamond_coins'] = (float) $row['period_gifts'];
            }
            $giftCoinTypes = function_exists('agency_target_gift_coin_types')
                ? "'" . implode("','", agency_target_gift_coin_types()) . "'"
                : "'user_to_user','lucky_gift_split'";
            $coinQ = $conn->query("
                SELECT j.agency_id,
                       COALESCE(SUM(CASE WHEN ct.created_at >= j.join_date THEN ct.diamond_coins_received ELSE 0 END), 0) AS total_coins,
                       COALESCE(SUM(CASE WHEN ct.created_at >= GREATEST(j.join_date, '{$ps}') AND ct.created_at <= '{$pe}' THEN ct.diamond_coins_received ELSE 0 END), 0) AS period_coins
                FROM ({$jtable}) j
                LEFT JOIN coin_transactions ct
                  ON ct.receiver_id = j.user_id
                 AND ct.diamond_coins_received > 0
                 AND LOWER(TRIM(IFNULL(ct.transaction_type, ''))) IN ({$giftCoinTypes})
                GROUP BY j.agency_id
            ");
            while ($coinQ && $row = $coinQ->fetch_assoc()) {
                $aid = (int) $row['agency_id'];
                if (!isset($out[$aid])) {
                    continue;
                }
                $out[$aid]['total_diamond_coins'] = (float) ($out[$aid]['total_diamond_coins'] ?? 0) + (float) $row['total_coins'];
                $out[$aid]['period_15_days_diamond_coins'] = (float) ($out[$aid]['period_15_days_diamond_coins'] ?? 0) + (float) $row['period_coins'];
            }
            foreach ($out as $aid => $stats) {
                $out[$aid]['donation'] = (float) ($stats['total_diamond_coins'] ?? 0);
                $out[$aid]['total_donation'] = (float) ($stats['total_diamond_coins'] ?? 0);
            }
        }

        $bal = $conn->query("
            SELECT x.agency_id, COALESCE(SUM(COALESCE(uc.diamond_coins, 0)), 0) AS total_diamonds
            FROM (
                SELECT agency_id, user_id FROM agency_members WHERE agency_id IN ({$in})
                UNION
                SELECT id AS agency_id, user_id FROM agencies WHERE id IN ({$in})
            ) x
            LEFT JOIN user_coins uc ON uc.user_id = x.user_id
            GROUP BY x.agency_id
        ");
        while ($bal && $row = $bal->fetch_assoc()) {
            $aid = (int) $row['agency_id'];
            if (isset($out[$aid])) {
                $out[$aid]['total_member_diamonds'] = (float) $row['total_diamonds'];
            }
        }
        return $out;
    }
}
