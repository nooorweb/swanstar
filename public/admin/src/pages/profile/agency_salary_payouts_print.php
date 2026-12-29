<?php
/**
 * Print / Save-as-PDF — Agency Salary Payout transaction records.
 */
ob_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../agency_salary_helper.php';
if (ob_get_length()) {
    ob_end_clean();
} else {
    ob_end_clean();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id']) || (int) $_SESSION['user_id'] <= 0) {
    header('Location: ../../../login/');
    exit;
}
if (!check_access('agency_salary_payouts')) {
    echo 'Access denied';
    exit;
}

agency_salary_ensure_schema($conn);
$payoutFrom = '(' . agency_salary_payout_source_sql($conn) . ') p';

$period = trim((string) ($_GET['period'] ?? ''));
$filterCountry = trim((string) ($_GET['country'] ?? ''));
$search = trim((string) ($_GET['search'] ?? ''));
$adminCountry = function_exists('admin_get_country') ? trim((string) admin_get_country()) : '';
$isGod = function_exists('admin_is_super_admin') && admin_is_super_admin();
if (!$isGod && $adminCountry !== '' && strcasecmp($adminCountry, 'Global') !== 0) {
    $filterCountry = $adminCountry;
}

$where = 'p.dry_run = 0';
$types = '';
$params = [];

if ($period !== '') {
    $where .= ' AND p.period_ym = ?';
    $types .= 's';
    $params[] = $period;
}
if ($filterCountry !== '' && strcasecmp($filterCountry, 'all') !== 0 && strcasecmp($filterCountry, 'Global') !== 0) {
    $aliases = function_exists('agency_salary_country_aliases')
        ? agency_salary_country_aliases($filterCountry)
        : [$filterCountry];
    $lower = [];
    foreach ($aliases as $a) {
        $lk = strtolower(trim((string) $a));
        if ($lk !== '') {
            $lower[$lk] = $lk;
        }
    }
    $lower = array_values($lower);
    if ($lower === []) {
        $lower = [strtolower($filterCountry)];
    }
    $ph = implode(',', array_fill(0, count($lower), '?'));
    $where .= " AND LOWER(TRIM(a.country)) IN ($ph)";
    $types .= str_repeat('s', count($lower));
    foreach ($lower as $lk) {
        $params[] = $lk;
    }
}
if ($search !== '') {
    $where .= ' AND (
        a.agency_name LIKE ? OR a.agency_code LIKE ? OR CAST(a.id AS CHAR) = ?
        OR u.name LIKE ? OR CAST(u.id AS CHAR) = ? OR CAST(u.unique_user_id AS CHAR) = ?
        OR CAST(p.id AS CHAR) = ?
    )';
    $like = '%' . $search . '%';
    $types .= 'sssssss';
    $params[] = $like;
    $params[] = $like;
    $params[] = $search;
    $params[] = $like;
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
}

$sumSql = "
    SELECT
      COUNT(*) AS total_payouts,
      COALESCE(SUM(p.agent_salary_usd), 0) AS total_agent_usd,
      COALESCE(SUM(p.diamonds_credited), 0) AS total_diamonds,
      COALESCE(SUM(p.message_ok), 0) AS messages_ok
    FROM {$payoutFrom}
    LEFT JOIN agencies a ON a.id = p.agency_id
    LEFT JOIN users u ON u.id = p.owner_user_id
    WHERE {$where}
";
$sumSt = $conn->prepare($sumSql);
$summary = [
    'total_payouts' => 0,
    'total_agent_usd' => 0.0,
    'total_diamonds' => 0.0,
    'messages_ok' => 0,
];
if ($sumSt) {
    if ($types !== '') {
        $sumSt->bind_param($types, ...$params);
    }
    $sumSt->execute();
    $sr = $sumSt->get_result()->fetch_assoc() ?: [];
    $sumSt->close();
    $summary = [
        'total_payouts' => (int) ($sr['total_payouts'] ?? 0),
        'total_agent_usd' => round((float) ($sr['total_agent_usd'] ?? 0), 2),
        'total_diamonds' => round((float) ($sr['total_diamonds'] ?? 0), 2),
        'messages_ok' => (int) ($sr['messages_ok'] ?? 0),
    ];
}

$listSql = "
    SELECT p.id, p.agency_id, p.owner_user_id, p.period_ym,
           p.agent_salary_usd, p.diamonds_credited, p.this_month_diamonds,
           p.message_ok, p.agent_zeroed, p.created_at, p.salary_kind,
           a.agency_name, a.agency_code, a.country,
           u.name AS owner_name, u.unique_user_id AS owner_unique_id
    FROM {$payoutFrom}
    LEFT JOIN agencies a ON a.id = p.agency_id
    LEFT JOIN users u ON u.id = p.owner_user_id
    WHERE {$where}
    ORDER BY a.country ASC, p.id DESC
    LIMIT 10000
";
$listSt = $conn->prepare($listSql);
$rows = [];
if ($listSt) {
    if ($types !== '') {
        $listSt->bind_param($types, ...$params);
    }
    $listSt->execute();
    $res = $listSt->get_result();
    while ($row = $res->fetch_assoc()) {
        $countryRaw = (string) ($row['country'] ?? '');
        $rows[] = [
            'id' => (int) $row['id'],
            'agency_id' => (int) $row['agency_id'],
            'agency_name' => (string) ($row['agency_name'] ?? ''),
            'agency_code' => (string) ($row['agency_code'] ?? ''),
            'country' => function_exists('agency_salary_country_canonical')
                ? agency_salary_country_canonical($countryRaw)
                : ($countryRaw !== '' ? $countryRaw : 'Global'),
            'owner_user_id' => (int) $row['owner_user_id'],
            'owner_name' => (string) ($row['owner_name'] ?? ''),
            'owner_unique_id' => (string) ($row['owner_unique_id'] ?? ''),
            'period_ym' => (string) $row['period_ym'],
            'agent_salary_usd' => round((float) $row['agent_salary_usd'], 2),
            'diamonds_credited' => round((float) $row['diamonds_credited'], 2),
            'this_month_diamonds' => (int) $row['this_month_diamonds'],
            'message_ok' => !empty($row['message_ok']),
            'agent_zeroed' => !empty($row['agent_zeroed']),
            'salary_kind' => (string) ($row['salary_kind'] ?? 'agent'),
            'created_at' => (string) ($row['created_at'] ?? ''),
        ];
    }
    $listSt->close();
}

$byCountry = [];
foreach ($rows as $r) {
    $c = $r['country'] !== '' ? $r['country'] : 'Global';
    if (!isset($byCountry[$c])) {
        $byCountry[$c] = [
            'rows' => [],
            'count' => 0,
            'usd' => 0.0,
            'diamonds' => 0.0,
        ];
    }
    $byCountry[$c]['rows'][] = $r;
    $byCountry[$c]['count']++;
    $byCountry[$c]['usd'] += (float) $r['agent_salary_usd'];
    $byCountry[$c]['diamonds'] += (float) $r['diamonds_credited'];
}
ksort($byCountry, SORT_NATURAL | SORT_FLAG_CASE);

function asp_h($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}
function asp_n($v): string
{
    return number_format((float) $v, 2, '.', ',');
}
function asp_m($v): string
{
    return '$' . number_format((float) $v, 2, '.', ',');
}

$title = 'Agency Salary Payouts (Country-wise)';
$bits = [];
if ($period !== '') {
    $bits[] = 'Period ' . $period;
}
if ($filterCountry !== '') {
    $bits[] = $filterCountry;
}
if ($search !== '') {
    $bits[] = 'Search: ' . $search;
}
if ($bits) {
    $title .= ' — ' . implode(' · ', $bits);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title><?php echo asp_h($title); ?></title>
  <style>
    body { font-family: Arial, sans-serif; color: #111; margin: 24px; }
    h1 { font-size: 20px; margin: 0 0 6px; }
    h2.country { font-size: 15px; margin: 18px 0 6px; padding: 6px 8px; background: #111; color: #fff; }
    .meta { color: #444; font-size: 12px; margin-bottom: 14px; }
    .no-print { margin-bottom: 14px; }
    button { padding: 8px 14px; font-size: 14px; cursor: pointer; }
    table.data { width: 100%; border-collapse: collapse; font-size: 10px; }
    table.data th, table.data td { border: 1px solid #ccc; padding: 4px 5px; text-align: left; }
    table.data th { background: #f0f0f0; }
    .right { text-align: right; }
    .totals { margin-top: 12px; border: 2px solid #111; padding: 10px 12px; font-size: 13px; font-weight: bold; }
    .country-sub { font-size: 11px; font-weight: bold; background: #f5f5f5; }
    @media print { .no-print { display: none !important; } body { margin: 10px; } h2.country { break-after: avoid; } }
  </style>
</head>
<body>
  <div class="no-print">
    <button type="button" onclick="window.print()">Save as PDF / Print</button>
  </div>
  <h1><?php echo asp_h($title); ?></h1>
  <div class="meta">
    Generated <?php echo asp_h(date('Y-m-d H:i:s')); ?> ·
    Agent $ → diamonds · 16–30 Sep rate $0.06 per 1M · Wallet $0.60 = 1M diamonds ·
    Grouped by country ·
    Filter period: <?php echo asp_h($period !== '' ? $period : 'all'); ?>
    <?php if ($filterCountry !== ''): ?> · Country: <?php echo asp_h($filterCountry); ?><?php endif; ?>
  </div>
  <div class="totals">
    Countries: <?php echo count($byCountry); ?> ·
    Payouts: <?php echo (int) $summary['total_payouts']; ?> ·
    Agent $: <?php echo asp_m($summary['total_agent_usd']); ?> ·
    Diamonds credited: <?php echo asp_n($summary['total_diamonds']); ?> ·
    Messages sent: <?php echo (int) $summary['messages_ok']; ?>
  </div>

  <?php if (!$byCountry): ?>
    <p style="margin-top:14px">No payout records</p>
  <?php else: foreach ($byCountry as $countryName => $block): ?>
    <h2 class="country"><?php echo asp_h($countryName); ?>
      <span style="font-weight:normal;font-size:12px">
        · <?php echo (int) $block['count']; ?> payouts
        · Salary $ <?php echo asp_m($block['usd']); ?>
        · Diamonds <?php echo asp_n($block['diamonds']); ?>
      </span>
    </h2>
    <table class="data">
      <thead>
        <tr>
          <th>#</th>
          <th>Time</th>
          <th>Period</th>
          <th>Agency</th>
          <th>Owner</th>
          <th class="right">Month Diamonds</th>
          <th class="right">Salary $</th>
          <th class="right">Diamonds Paid</th>
          <th>Message</th>
          <th>Agent $ Zeroed</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($block['rows'] as $i => $r): ?>
          <tr>
            <td><?php echo $i + 1; ?></td>
            <td><?php echo asp_h($r['created_at']); ?></td>
            <td><?php echo asp_h($r['period_ym']); ?></td>
            <td><?php echo asp_h($r['agency_name']); ?> (#<?php echo (int) $r['agency_id']; ?><?php
              if ($r['agency_code'] !== '') {
                  echo ' · ' . asp_h($r['agency_code']);
              }
            ?>)</td>
            <td><?php echo asp_h($r['owner_name'] !== '' ? $r['owner_name'] : '-'); ?> (#<?php echo (int) $r['owner_user_id']; ?><?php
              if ($r['owner_unique_id'] !== '') {
                  echo ' · ' . asp_h($r['owner_unique_id']);
              }
            ?>)</td>
            <td class="right"><?php echo asp_n($r['this_month_diamonds']); ?></td>
            <td class="right"><?php echo asp_m($r['agent_salary_usd']); ?> <?php echo (($r['salary_kind'] ?? '') === 'host') ? 'Host' : 'Agent'; ?></td>
            <td class="right"><?php echo asp_n($r['diamonds_credited']); ?></td>
            <td><?php echo $r['message_ok'] ? 'Sent' : 'No'; ?></td>
            <td><?php echo $r['agent_zeroed'] ? 'Yes' : 'No'; ?></td>
          </tr>
        <?php endforeach; ?>
        <tr class="country-sub">
          <td colspan="6" class="right"><?php echo asp_h($countryName); ?> total</td>
          <td class="right"><?php echo asp_m($block['usd']); ?></td>
          <td class="right"><?php echo asp_n($block['diamonds']); ?></td>
          <td colspan="2"></td>
        </tr>
      </tbody>
    </table>
  <?php endforeach; endif; ?>

  <script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 250); });</script>
</body>
</html>
