<?php
/**
 * Print / Save-as-PDF — Staff commission payout transaction records.
 */
ob_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../staff_commission_helper.php';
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
if (!check_access('staff_payouts')) {
    echo 'Access denied';
    exit;
}

staff_commission_ensure_schema($conn);

$period = trim((string) ($_GET['period'] ?? ''));
$role = trim((string) ($_GET['role'] ?? ''));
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
if ($role !== '' && strcasecmp($role, 'all') !== 0) {
    $where .= ' AND p.staff_role = ?';
    $types .= 's';
    $params[] = $role;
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
    $where .= " AND LOWER(TRIM(u.country)) IN ($ph)";
    $types .= str_repeat('s', count($lower));
    foreach ($lower as $lk) {
        $params[] = $lk;
    }
}
if ($search !== '') {
    $where .= ' AND (
        u.name LIKE ? OR CAST(u.id AS CHAR) = ? OR CAST(u.unique_user_id AS CHAR) = ?
        OR CAST(p.id AS CHAR) = ? OR p.staff_role LIKE ?
    )';
    $like = '%' . $search . '%';
    $types .= 'sssss';
    $params[] = $like;
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
    $params[] = $like;
}

$sumSql = "
    SELECT
      COUNT(*) AS total_payouts,
      COALESCE(SUM(p.commission_usd), 0) AS total_commission_usd,
      COALESCE(SUM(p.diamonds_credited), 0) AS total_diamonds,
      COALESCE(SUM(p.message_ok), 0) AS messages_ok,
      COALESCE(SUM(p.agency_salary_usd), 0) AS total_agency_salary_usd
    FROM staff_commission_payouts p
    LEFT JOIN users u ON u.id = p.staff_user_id
    WHERE {$where}
";
$sumSt = $conn->prepare($sumSql);
$summary = [
    'total_payouts' => 0,
    'total_commission_usd' => 0.0,
    'total_diamonds' => 0.0,
    'messages_ok' => 0,
    'total_agency_salary_usd' => 0.0,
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
        'total_commission_usd' => round((float) ($sr['total_commission_usd'] ?? 0), 2),
        'total_diamonds' => round((float) ($sr['total_diamonds'] ?? 0), 2),
        'messages_ok' => (int) ($sr['messages_ok'] ?? 0),
        'total_agency_salary_usd' => round((float) ($sr['total_agency_salary_usd'] ?? 0), 2),
    ];
}

$listSql = "
    SELECT p.*, u.name AS staff_name, u.unique_user_id AS staff_unique_id, u.country
    FROM staff_commission_payouts p
    LEFT JOIN users u ON u.id = p.staff_user_id
    WHERE {$where}
    ORDER BY p.id DESC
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
            'staff_user_id' => (int) $row['staff_user_id'],
            'staff_name' => (string) ($row['staff_name'] ?? ''),
            'staff_unique_id' => (string) ($row['staff_unique_id'] ?? ''),
            'country' => function_exists('agency_salary_country_canonical')
                ? agency_salary_country_canonical($countryRaw)
                : ($countryRaw !== '' ? $countryRaw : 'Global'),
            'staff_role' => (string) $row['staff_role'],
            'period_ym' => (string) $row['period_ym'],
            'agency_count' => (int) $row['agency_count'],
            'period_diamonds' => (int) $row['period_diamonds'],
            'agency_salary_usd' => round((float) $row['agency_salary_usd'], 2),
            'commission_rate' => round((float) $row['commission_rate'], 4),
            'commission_usd' => round((float) $row['commission_usd'], 2),
            'diamonds_credited' => round((float) $row['diamonds_credited'], 2),
            'message_ok' => !empty($row['message_ok']),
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
            'agency_salary' => 0.0,
        ];
    }
    $byCountry[$c]['rows'][] = $r;
    $byCountry[$c]['count']++;
    $byCountry[$c]['usd'] += (float) $r['commission_usd'];
    $byCountry[$c]['diamonds'] += (float) $r['diamonds_credited'];
    $byCountry[$c]['agency_salary'] += (float) $r['agency_salary_usd'];
}
ksort($byCountry, SORT_NATURAL | SORT_FLAG_CASE);

function scp_h($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}
function scp_n($v): string
{
    return number_format((float) $v, 2, '.', ',');
}
function scp_m($v): string
{
    return '$' . number_format((float) $v, 2, '.', ',');
}
function scp_pct($v): string
{
    return number_format((float) $v * 100, 2, '.', ',') . '%';
}

$title = 'Staff Payout (Country-wise)';
$bits = [];
if ($period !== '') {
    $bits[] = 'Period ' . $period;
}
if ($role !== '') {
    $bits[] = 'Role ' . $role;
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
  <title><?php echo scp_h($title); ?></title>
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
  <h1><?php echo scp_h($title); ?></h1>
  <div class="meta">
    Generated <?php echo scp_h(date('Y-m-d H:i:s')); ?> ·
    Manager 12% · AM 10% · SA 3% · BD 5% · Admin tier 3.5–10% ·
    Base Agency Salary $0.80 / 1M · Chart $0.60 = 1M ·
    Grouped by country ·
    Filter period: <?php echo scp_h($period !== '' ? $period : 'all'); ?>
    <?php if ($role !== ''): ?> · Role: <?php echo scp_h($role); ?><?php endif; ?>
    <?php if ($filterCountry !== ''): ?> · Country: <?php echo scp_h($filterCountry); ?><?php endif; ?>
  </div>
  <div class="totals">
    Countries: <?php echo count($byCountry); ?> ·
    Payouts: <?php echo (int) $summary['total_payouts']; ?> ·
    Agency Salary $: <?php echo scp_m($summary['total_agency_salary_usd']); ?> ·
    Commission $: <?php echo scp_m($summary['total_commission_usd']); ?> ·
    Diamonds credited: <?php echo scp_n($summary['total_diamonds']); ?> ·
    Messages sent: <?php echo (int) $summary['messages_ok']; ?>
  </div>

  <?php if (!$byCountry): ?>
    <p style="margin-top:14px">No staff payout records</p>
  <?php else: foreach ($byCountry as $countryName => $block): ?>
    <h2 class="country"><?php echo scp_h($countryName); ?>
      <span style="font-weight:normal;font-size:12px">
        · <?php echo (int) $block['count']; ?> payouts
        · Commission $ <?php echo scp_m($block['usd']); ?>
        · Diamonds <?php echo scp_n($block['diamonds']); ?>
      </span>
    </h2>
    <table class="data">
      <thead>
        <tr>
          <th>#</th>
          <th>Time</th>
          <th>Period</th>
          <th>Staff</th>
          <th>Role</th>
          <th class="right">Agencies</th>
          <th class="right">Period Diamonds</th>
          <th class="right">Agency Salary $</th>
          <th class="right">Rate</th>
          <th class="right">Commission $</th>
          <th class="right">Diamonds Paid</th>
          <th>Message</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($block['rows'] as $i => $r): ?>
          <tr>
            <td><?php echo $i + 1; ?></td>
            <td><?php echo scp_h($r['created_at']); ?></td>
            <td><?php echo scp_h($r['period_ym']); ?></td>
            <td><?php echo scp_h($r['staff_name'] !== '' ? $r['staff_name'] : '-'); ?> (#<?php echo (int) $r['staff_user_id']; ?><?php
              if ($r['staff_unique_id'] !== '') {
                  echo ' · ' . scp_h($r['staff_unique_id']);
              }
            ?>)</td>
            <td><?php echo scp_h($r['staff_role']); ?></td>
            <td class="right"><?php echo (int) $r['agency_count']; ?></td>
            <td class="right"><?php echo scp_n($r['period_diamonds']); ?></td>
            <td class="right"><?php echo scp_m($r['agency_salary_usd']); ?></td>
            <td class="right"><?php echo scp_pct($r['commission_rate']); ?></td>
            <td class="right"><?php echo scp_m($r['commission_usd']); ?></td>
            <td class="right"><?php echo scp_n($r['diamonds_credited']); ?></td>
            <td><?php echo $r['message_ok'] ? 'Sent' : 'No'; ?></td>
          </tr>
        <?php endforeach; ?>
        <tr class="country-sub">
          <td colspan="9" class="right"><?php echo scp_h($countryName); ?> total</td>
          <td class="right"><?php echo scp_m($block['usd']); ?></td>
          <td class="right"><?php echo scp_n($block['diamonds']); ?></td>
          <td></td>
        </tr>
      </tbody>
    </table>
  <?php endforeach; endif; ?>

  <script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 250); });</script>
</body>
</html>
