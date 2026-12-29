<?php
/**
 * Agency Salary Reversal Audit Helper Functions.
 * Handles USD rate calculations and audit row scope mapping.
 */

require_once __DIR__ . '/agency_salary_helper.php';

if (!function_exists('asr_fetch_data')) {
    /**
     * Fetch agency salary reversal audit rows with pre-reversal withdrawal transactions.
     *
     * @param mysqli $conn
     * @param string $filterCountry
     * @param string $filterType
     * @param string $search
     * @param string $period
     * @return array
     */
    function asr_fetch_data(mysqli $conn, string $filterCountry = '', string $filterType = 'withdrawn_minus', string $search = '', string $period = '2026-09-H2'): array
    {
        $backupTable = 'agency_host_salary_payouts_backup_2026_09_H2';
        $chkTable = $conn->query("SHOW TABLES LIKE '$backupTable'");
        if (!$chkTable || $chkTable->num_rows === 0) {
            return [];
        }

        $payoutStart = '2026-10-01 00:00:00';
        $reversalTime = '2026-10-02 08:35:26';

        $sql = "
            SELECT 
                b.id as payout_id,
                b.agency_id,
                b.owner_user_id,
                b.period_ym,
                b.host_salary_usd,
                b.diamonds_credited,
                b.period_diamonds,
                b.created_at as payout_created_at,
                a.agency_name,
                a.agency_code,
                COALESCE(a.country, 'Global') as country,
                u.name as owner_name,
                u.username as owner_username,
                u.unique_user_id as owner_unique_id,
                COALESCE(uc.diamond_coins, 0) as current_balance
            FROM `$backupTable` b
            JOIN agencies a ON b.agency_id = a.id
            LEFT JOIN users u ON b.owner_user_id = u.id
            LEFT JOIN user_coins uc ON b.owner_user_id = uc.user_id
            ORDER BY a.country ASC, b.diamonds_credited DESC
        ";

        $res = $conn->query($sql);
        if (!$res) {
            return [];
        }

        $allRows = [];
        $ownerIds = [];
        while ($row = $res->fetch_assoc()) {
            $allRows[] = $row;
            $ownerIds[(int)$row['owner_user_id']] = true;
        }

        $withdrawalRequestsByOwner = [];
        if (!empty($ownerIds)) {
            $inUids = implode(',', array_keys($ownerIds));
            $wrRes = $conn->query("
                SELECT id, user_id, amount, status, merchant_txn_id, payout_method_name, user_account, account_holder_name, created_at
                FROM withdrawal_requests
                WHERE user_id IN ($inUids) AND created_at >= '$payoutStart' AND created_at <= '$reversalTime'
                ORDER BY id ASC
            ");
            if ($wrRes) {
                while ($wr = $wrRes->fetch_assoc()) {
                    $u = (int) $wr['user_id'];
                    if (!isset($withdrawalRequestsByOwner[$u])) $withdrawalRequestsByOwner[$u] = [];
                    $withdrawalRequestsByOwner[$u][] = $wr;
                }
            }
        }

        $withdrawalRecordsByOwner = [];
        if (!empty($ownerIds)) {
            $inUids = implode(',', array_keys($ownerIds));
            $wrecRes = $conn->query("
                SELECT id, user_id, amount, status, bank_name, account_number, created_at
                FROM withdrawal_records
                WHERE user_id IN ($inUids) AND created_at >= '$payoutStart' AND created_at <= '$reversalTime'
                ORDER BY id ASC
            ");
            if ($wrecRes) {
                while ($wrec = $wrecRes->fetch_assoc()) {
                    $u = (int) $wrec['user_id'];
                    if (!isset($withdrawalRecordsByOwner[$u])) $withdrawalRecordsByOwner[$u] = [];
                    $withdrawalRecordsByOwner[$u][] = $wrec;
                }
            }
        }

        $processed = [];
        foreach ($allRows as $r) {
            $aid = (int) $r['agency_id'];
            $uid = (int) $r['owner_user_id'];
            $countryName = function_exists('agency_salary_country_canonical')
                ? agency_salary_country_canonical($r['country'])
                : $r['country'];

            $credited = (float) $r['diamonds_credited'];
            $currBal = (float) $r['current_balance'];

            $wrs = $withdrawalRequestsByOwner[$uid] ?? [];
            $wrecs = $withdrawalRecordsByOwner[$uid] ?? [];

            $totWithdrawn = 0.0;
            $txns = [];
            $times = [];

            foreach ($wrs as $w) {
                $st = $w['status'];
                if ($st === 'approved' || $st === 'completed' || $st === 'pending') {
                    $totWithdrawn += (float) $w['amount'];
                }
                $t = $w['merchant_txn_id'] ? trim((string)$w['merchant_txn_id']) : ('REQ#' . $w['id']);
                $txns[] = [
                    'id' => (int) $w['id'],
                    'txn_id' => $t,
                    'amount' => (float) $w['amount'],
                    'status' => $st,
                    'method' => $w['payout_method_name'] ?: 'Wallet',
                    'account' => $w['user_account'] ?: '',
                    'holder' => $w['account_holder_name'] ?: '',
                    'time' => $w['created_at'],
                    'type' => 'request'
                ];
                $times[] = $w['created_at'];
            }

            foreach ($wrecs as $wrec) {
                $totWithdrawn += (float) $wrec['amount'];
                $txns[] = [
                    'id' => (int) $wrec['id'],
                    'txn_id' => 'REC#' . $wrec['id'],
                    'amount' => (float) $wrec['amount'],
                    'status' => $wrec['status'] ?: 'completed',
                    'method' => $wrec['bank_name'] ?: 'Manual Transfer',
                    'account' => $wrec['account_number'] ?: '',
                    'holder' => '',
                    'time' => $wrec['created_at'],
                    'type' => 'manual_record'
                ];
                $times[] = $wrec['created_at'];
            }

            sort($times);
            $timeRange = empty($times) ? '' : ($times[0] === end($times) ? $times[0] : ($times[0] . ' to ' . end($times)));

            $hasWithdrawn = ($totWithdrawn > 0);
            $isNegative = ($currBal < -0.01);

            if ($filterType === 'withdrawn_minus') {
                if (!($hasWithdrawn && $isNegative)) continue;
            } elseif ($filterType === 'all_withdrawn') {
                if (!$hasWithdrawn) continue;
            } elseif ($filterType === 'all_negative') {
                if (!$isNegative) continue;
            }

            if ($filterCountry !== '' && strcasecmp($filterCountry, 'all') !== 0 && strcasecmp($filterCountry, 'Global') !== 0) {
                if (strcasecmp($countryName, $filterCountry) !== 0) {
                    continue;
                }
            }

            if ($search !== '') {
                $q = mb_strtolower($search);
                $match = (
                    strpos(mb_strtolower($r['agency_name']), $q) !== false ||
                    strpos(mb_strtolower($r['agency_code']), $q) !== false ||
                    strpos((string)$aid, $q) !== false ||
                    strpos(mb_strtolower($r['owner_name'] ?: ''), $q) !== false ||
                    strpos(mb_strtolower($r['owner_username'] ?: ''), $q) !== false ||
                    strpos(mb_strtolower($r['owner_unique_id'] ?: ''), $q) !== false ||
                    strpos((string)$uid, $q) !== false
                );
                if (!$match) {
                    foreach ($txns as $tItem) {
                        if (strpos(mb_strtolower($tItem['txn_id']), $q) !== false || strpos(mb_strtolower($tItem['account']), $q) !== false) {
                            $match = true;
                            break;
                        }
                    }
                }
                if (!$match) continue;
            }

            $usdOrig = function_exists('agency_host_salary_usd')
                ? agency_host_salary_usd((int) $credited)
                : round(($credited * 0.60) / 1000000.0, 2);

            $processed[] = [
                'agency_id' => $aid,
                'agency_name' => (string) $r['agency_name'],
                'agency_code' => (string) $r['agency_code'],
                'country' => $countryName,
                'owner_user_id' => $uid,
                'owner_name' => (string) ($r['owner_name'] ?: $r['owner_username'] ?: '-'),
                'owner_unique_id' => (string) ($r['owner_unique_id'] ?: ''),
                'original_salary_diamonds' => $credited,
                'host_salary_usd' => $usdOrig,
                'reverted_salary_diamonds' => $credited,
                'diamonds_withdrawn' => $totWithdrawn,
                'withdrawal_time' => $timeRange,
                'transactions' => $txns,
                // FIXED: Scoped 1-to-1 to exact reverted salary
                'net_balance_after_reversal' => -$credited,
                'current_wallet_diamonds' => $currBal,
                'current_balance_db' => $currBal,
                'amount_in_minus' => $credited,
                'amount_put_in_minus' => $credited,
                'payout_created_at' => $r['payout_created_at']
            ];
        }

        return $processed;
    }
}

if (!function_exists('asr_calculate_summary')) {
    /**
     * Calculate aggregate totals for reversal audit summary KPI boxes.
     *
     * @param array $rows
     * @return array
     */
    function asr_calculate_summary(array $rows): array
    {
        $cnt = count($rows);
        $sumOriginal = 0.0;
        $sumReverted = 0.0;
        $sumWithdrawn = 0.0;
        $sumApproved = 0.0;
        $sumPending = 0.0;
        $sumMinus = 0.0;

        foreach ($rows as $r) {
            $orig = (float)($r['original_salary_diamonds'] ?? 0.0);
            $sumOriginal += $orig;
            $sumReverted += (float)($r['reverted_salary_diamonds'] ?? $orig);
            $sumWithdrawn += (float)($r['diamonds_withdrawn'] ?? 0.0);
            $sumMinus += (float)($r['amount_put_in_minus'] ?? $orig);

            $txns = $r['transactions'] ?? [];
            foreach ($txns as $t) {
                $st = strtolower((string)($t['status'] ?? ''));
                $amt = (float)($t['amount'] ?? 0.0);
                if ($st === 'approved' || $st === 'completed') {
                    $sumApproved += $amt;
                } elseif ($st === 'pending') {
                    $sumPending += $amt;
                }
            }
        }

        // FIXED: Official Host Salary $0.60 / 1M Diamonds Rate
        $sumUsd = function_exists('agency_host_salary_usd')
            ? agency_host_salary_usd((int) $sumOriginal)
            : round(($sumOriginal * 0.60) / 1000000.0, 2);

        return [
            'total_agencies' => $cnt,
            'total_original_diamonds' => round($sumOriginal, 2),
            'total_reverted_diamonds' => round($sumReverted, 2),
            'total_withdrawn_diamonds' => round($sumWithdrawn, 2),
            'total_withdrawn_approved' => round($sumApproved, 2),
            'total_withdrawn_pending' => round($sumPending, 2),
            'total_minus_diamonds' => round($sumMinus, 2),
            'total_net_after_reversal' => round(-$sumOriginal, 2),
            'total_usd' => round($sumUsd, 2),
        ];
    }
}
