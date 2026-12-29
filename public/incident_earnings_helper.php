<?php
/** Evidence-backed earnings corrections; wallet recoveries are separate ledger entries. */

function incident_amount_cents($value): string
{
    $value = trim((string) $value);
    if (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $value)) {
        throw new InvalidArgumentException('Invalid incident amount');
    }
    [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
    return ltrim($whole . str_pad($fraction, 2, '0'), '0') ?: '0';
}

function incident_cents_decimal(string $cents): string
{
    $cents = str_pad($cents, 3, '0', STR_PAD_LEFT);
    return substr($cents, 0, -2) . '.' . substr($cents, -2);
}

function incident_amount_subtract($left, $right): string
{
    $a = incident_amount_cents($left);
    $b = incident_amount_cents($right);
    if (strlen($a) < strlen($b) || (strlen($a) === strlen($b) && strcmp($a, $b) <= 0)) {
        return '0.00';
    }
    $b = str_pad($b, strlen($a), '0', STR_PAD_LEFT);
    $out = ''; $borrow = 0;
    for ($i = strlen($a) - 1; $i >= 0; $i--) {
        $digit = (int) $a[$i] - (int) $b[$i] - $borrow;
        $borrow = $digit < 0 ? 1 : 0;
        $out = (string) ($digit + $borrow * 10) . $out;
    }
    return incident_cents_decimal(ltrim($out, '0') ?: '0');
}

function incident_earnings_data(mysqli $conn): array
{
    static $cache = [];
    $cid = spl_object_id($conn);
    if (isset($cache[$cid])) {
        return $cache[$cid];
    }
    $data = ['proofs' => [], 'joins' => [], 'gift' => [], 'coin' => [], 'settlement' => []];
    // Other ecosystems do not have this incident ledger.
    $exists = $conn->query("SHOW TABLES LIKE 'incident_reconciliation_adjustments'");
    if (!$exists || !$exists->num_rows) {
        return $cache[$cid] = $data;
    }
    $res = $conn->query("SELECT source_id, amount, details FROM incident_reconciliation_adjustments
        WHERE incident_key='20261129_independent_reaudit' AND entry_type='earnings_exclusion' AND amount>0");
    $ids = ['gift' => [], 'coin' => [], 'settlement' => []];
    while ($res && ($row = $res->fetch_assoc())) {
        $proof = json_decode($row['details'], true, 512, JSON_THROW_ON_ERROR);
        $proof['amount'] = $row['amount'];
        $data['proofs'][$row['source_id']] = $proof;
        foreach ($proof['sources'] as $source) {
            $ids[$source['type']][(int) $source['id']] = (int) $source['id'];
        }
    }
    if (!$data['proofs']) {
        return $cache[$cid] = $data;
    }
    $res = $conn->query('SELECT id, user_id, created_at FROM agencies');
    while ($res && ($row = $res->fetch_assoc())) {
        $data['joins'][(int) $row['id']][(int) $row['user_id']] = $row['created_at'];
    }
    $res = $conn->query('SELECT agency_id, user_id, joined_at FROM agency_members');
    while ($res && ($row = $res->fetch_assoc())) {
        $aid = (int) $row['agency_id']; $uid = (int) $row['user_id'];
        $at = $row['joined_at'] ?: '2000-01-01 00:00:00';
        $data['joins'][$aid][$uid] = min($at, $data['joins'][$aid][$uid] ?? $at);
    }
    $selects = [
        'gift' => 'SELECT id,sender_id,receiver_id,gift_price*GREATEST(COALESCE(quantity,1),1) AS amount,created_at FROM gift_transactions',
        'coin' => "SELECT id,sender_id,receiver_id,diamond_coins_received AS amount,created_at FROM coin_transactions WHERE LOWER(TRIM(transaction_type)) IN ('user_to_user','lucky_gift_split') AND diamond_coins_received>0",
        'settlement' => 'SELECT id,agency_id,user_id AS receiver_id,host_diamonds AS amount,created_at FROM agency_commission_collections',
    ];
    foreach ($ids as $type => $list) {
        foreach (array_chunk(array_values($list), 500) as $chunk) {
            $where = $type === 'coin' ? ' AND ' : ' WHERE ';
            $res = $conn->query($selects[$type] . $where . 'id IN (' . implode(',', $chunk) . ')');
            while ($res && ($row = $res->fetch_assoc())) {
                $data[$type][(int) $row['id']] = $row;
            }
        }
    }
    return $cache[$cid] = $data;
}

/** Removing a contribution can reduce a group proof by at most that contribution's full value. */
function incident_earnings_remaining(array $proof, array $data, array $allowedAgencies, string $start = '', string $end = ''): string
{
    $remaining = (string) $proof['amount'];
    $allowed = array_fill_keys(array_map('intval', $allowedAgencies), true);
    foreach ($proof['sources'] as $source) {
        $type = $source['type']; $aid = (int) $source['aid']; $uid = (int) $source['uid'];
        $raw = $data[$type][(int) $source['id']] ?? null;
        $valid = isset($allowed[$aid]) && $raw !== null
            && (int) $raw['receiver_id'] === $uid && $raw['created_at'] === $source['at']
            && incident_amount_cents($raw['amount']) === incident_amount_cents($source['amount']);
        if ($type === 'settlement') {
            $valid = $valid && (int) $raw['agency_id'] === $aid;
        } else {
            $joined = $data['joins'][$aid][$uid] ?? null;
            $valid = $valid && $joined !== null && $source['at'] >= $joined
                && ($start === '' || $source['at'] >= $start) && ($end === '' || $source['at'] <= $end);
            if ($type === 'gift') {
                $valid = $valid && (int) $raw['sender_id'] === (int) $source['sender'];
            }
        }
        if (!$valid) {
            $remaining = incident_amount_subtract($remaining, $source['amount']);
        }
    }
    return $remaining;
}

function incident_earnings_exclusion(mysqli $conn, string $key, array $agencyIds, string $start = '', string $end = ''): string
{
    $data = incident_earnings_data($conn);
    if (!isset($data['proofs'][$key])) {
        return '0.00';
    }
    return incident_earnings_remaining($data['proofs'][$key], $data, $agencyIds, $start, $end);
}

function incident_agency_earnings_exclusion(mysqli $conn, int $agencyId, string $start = '', string $end = ''): string
{
    $data = incident_earnings_data($conn);
    $rangeKey = "agency:$agencyId:range:$start:$end";
    $key = isset($data['proofs'][$rangeKey]) ? $rangeKey : "agency:$agencyId:lifetime";
    return incident_earnings_exclusion($conn, $key, [$agencyId], $start, $end);
}
