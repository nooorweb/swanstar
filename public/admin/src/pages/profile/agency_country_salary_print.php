<?php
/**
 * Print / Save-as-PDF — Agency Country Salary (this month).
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
if (!check_access('agency_country_salary')) {
    echo 'Access denied';
    exit;
}

agency_salary_ensure_schema($conn);

$filterCountry = trim((string) ($_GET['country'] ?? ''));
$search = trim((string) ($_GET['search'] ?? ''));
$adminCountry = function_exists('admin_get_country') ? trim((string) admin_get_country()) : '';
$isGod = function_exists('admin_is_super_admin') && admin_is_super_admin();
if (!$isGod && $adminCountry !== '' && strcasecmp($adminCountry, 'Global') !== 0) {
    $filterCountry = $adminCountry;
}

$where = '1=1';
$types = '';
$params = [];
if ($filterCountry !== '' && strcasecmp($filterCountry, 'all') !== 0 && strcasecmp($filterCountry, 'Global') !== 0) {
    $aliases = agency_salary_country_aliases($filterCountry);
    if ($aliases === []) {
        $aliases = [$filterCountry];
    }
    $lowerAliases = [];
    $seenLower = [];
    foreach ($aliases as $alias) {
        $lk = strtolower(trim((string) $alias));
        if ($lk === '' || isset($seenLower[$lk])) {
            continue;
        }
        $seenLower[$lk] = true;
        $lowerAliases[] = $lk;
    }
    if ($lowerAliases === []) {
        $lowerAliases = [strtolower($filterCountry)];
    }
    $placeholders = implode(',', array_fill(0, count($lowerAliases), '?'));
    $where .= " AND LOWER(TRIM(a.country)) IN ($placeholders)";
    $types .= str_repeat('s', count($lowerAliases));
    foreach ($lowerAliases as $alias) {
        $params[] = $alias;
    }
}
if ($search !== '') {
    $where .= ' AND (a.agency_name LIKE ? OR a.agency_code LIKE ? OR CAST(a.id AS CHAR) = ?)';
    $like = '%' . $search . '%';
    $types .= 'sss';
    $params[] = $like;
    $params[] = $like;
    $params[] = $search;
}

$sql = "
    SELECT a.id, a.agency_name, a.agency_code, a.country, a.user_id,
           a.salary_host_zeroed, a.salary_agent_zeroed, a.salary_diamonds_zeroed,
           u.name AS owner_name, u.username AS owner_username, u.unique_user_id AS owner_unique_id,
           (SELECT COUNT(*) FROM agency_members am WHERE am.agency_id = a.id) + 1 AS member_count
    FROM agencies a
    LEFT JOIN users u ON u.id = a.user_id
    WHERE {$where}
    ORDER BY a.country ASC, a.id DESC
    LIMIT 5000
";
$st = $conn->prepare($sql);
if ($types !== '' && $st) {
    $st->bind_param($types, ...$params);
}
$st->execute();
$res = $st->get_result();
$raw = [];
$ids = [];
while ($row = $res->fetch_assoc()) {
    $aid = (int) $row['id'];
    $ids[] = $aid;
    $raw[] = $row;
}
$st->close();

$monthStats = agency_month_stats_batch($conn, $ids, 'Asia/Karachi');
$bounds = agency_month_bounds_utc('Asia/Karachi');
$zeroFlags = agency_salary_flags_batch($conn, $ids);

function acs_h($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}
function acs_n($v): string
{
    return number_format((float) $v, 2, '.', ',');
}
function acs_m($v): string
{
    return '$' . number_format((float) $v, 2, '.', ',');
}

$sumD = 0.0;
$sumH = 0.0;
$sumA = 0.0;
$sumT = 0.0;
$rows = [];
foreach ($raw as $row) {
    $aid = (int) $row['id'];
    $rawD = (int) ($monthStats[$aid]['this_month_agency_diamonds'] ?? 0);
    $hz = !empty($zeroFlags[$aid]['host_zeroed']);
    $az = !empty($zeroFlags[$aid]['agent_zeroed']);
    $dz = !empty($zeroFlags[$aid]['diamonds_zeroed']);
    $d = (float) agency_salary_apply_diamonds($rawD, $dz);
    $h = agency_salary_apply_host(agency_host_salary_usd((int) $d), $hz);
    $a = agency_salary_apply_agent(agency_agent_salary_usd((int) $d), $az);
    $t = round($h + $a, 2);
    $sumD += $d;
    $sumH += $h;
    $sumA += $a;
    $sumT += $t;
    $rows[] = [
        'id' => $aid,
        'name' => (string) ($row['agency_name'] ?? ''),
        'code' => (string) ($row['agency_code'] ?? ''),
        'country' => (string) ($row['country'] ?? 'Global'),
        'owner' => (string) ($row['owner_name'] ?? $row['owner_username'] ?? ''),
        'members' => (int) ($row['member_count'] ?? 0),
        'diamonds' => $d,
        'host' => $h,
        'agent' => $a,
        'total' => $t,
        'hz' => $hz,
        'az' => $az,
        'dz' => $dz,
    ];
}

$title = 'Agency Country Salary — ' . ($bounds['label'] ?? 'Full Month');
if ($filterCountry !== '') {
    $title .= ' (' . $filterCountry . ')';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title><?php echo acs_h($title); ?></title>
  <style>
    body { font-family: Arial, sans-serif; color: #111; margin: 24px; }
    h1 { font-size: 20px; margin: 0 0 6px; }
    .meta { color: #444; font-size: 12px; margin-bottom: 14px; }
    .no-print { margin-bottom: 14px; }
    button { padding: 8px 14px; font-size: 14px; cursor: pointer; }
    table.data { width: 100%; border-collapse: collapse; font-size: 11px; }
    table.data th, table.data td { border: 1px solid #ccc; padding: 5px 6px; text-align: left; }
    table.data th { background: #f0f0f0; }
    .right { text-align: right; }
    .totals { margin-top: 12px; border: 2px solid #111; padding: 10px 12px; font-size: 14px; font-weight: bold; }
    @media print { .no-print { display: none !important; } body { margin: 10px; } }
  </style>
</head>
<body>
  <div class="no-print">
    <button type="button" onclick="window.print()">Save as PDF / Print</button>
  </div>
  <h1><?php echo acs_h($title); ?></h1>
  <div class="meta">
    Generated <?php echo acs_h(date('Y-m-d H:i:s')); ?> ·
    Period <?php echo acs_h($bounds['period_key'] ?? ''); ?> (<?php echo acs_h($bounds['label'] ?? ''); ?>) ·
    TZ <?php echo acs_h($bounds['tz']); ?> ·
    <?php echo acs_h($bounds['this_start']); ?> → <?php echo acs_h($bounds['this_end']); ?> UTC ·
    Host $0.60 / Agent $0.20 / Total $0.80 per 1M
  </div>
  <div class="totals">
    Agencies: <?php echo count($rows); ?> ·
    Diamonds: <?php echo acs_n($sumD); ?> ·
    Host: <?php echo acs_m($sumH); ?> ·
    Agent: <?php echo acs_m($sumA); ?> ·
    Total: <?php echo acs_m($sumT); ?>
  </div>
  <table class="data" style="margin-top:14px">
    <thead>
      <tr>
        <th>#</th>
        <th>Agency</th>
        <th>Code</th>
        <th>Country</th>
        <th>Owner</th>
        <th class="right">Members</th>
        <th class="right">This Month Diamonds</th>
        <th class="right">Host $</th>
        <th class="right">Agent $</th>
        <th class="right">Total $</th>
        <th>Zero flags</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="11">No agencies</td></tr>
      <?php else: foreach ($rows as $i => $r): ?>
        <tr>
          <td><?php echo $i + 1; ?></td>
          <td><?php echo acs_h($r['name']); ?> (#<?php echo (int) $r['id']; ?>)</td>
          <td><?php echo acs_h($r['code']); ?></td>
          <td><?php echo acs_h($r['country']); ?></td>
          <td><?php echo acs_h($r['owner']); ?></td>
          <td class="right"><?php echo (int) $r['members']; ?></td>
          <td class="right"><?php echo acs_n($r['diamonds']); ?></td>
          <td class="right"><?php echo acs_m($r['host']); ?></td>
          <td class="right"><?php echo acs_m($r['agent']); ?></td>
          <td class="right"><?php echo acs_m($r['total']); ?></td>
          <td><?php
            $flags = [];
            if ($r['hz']) $flags[] = 'Host=0';
            if ($r['az']) $flags[] = 'Agent=0';
            if (!empty($r['dz'])) $flags[] = 'Diamonds=0';
            echo acs_h($flags ? implode(', ', $flags) : '—');
          ?></td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>
  <script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 250); });</script>
</body>
</html>
