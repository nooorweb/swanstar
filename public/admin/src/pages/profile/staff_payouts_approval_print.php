<?php
/**
 * Print / Save-as-PDF for the October 2026 Swan Star staff salary.
 * Read-only: no wallet or payout mutations are performed here.
 */
ob_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/staff_salary_approval_report_helper.php';
if (ob_get_level() > 0) {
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
    http_response_code(403);
    echo 'Access denied';
    exit;
}

function ssapr_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function ssapr_m($value): string
{
    return '$' . number_format((float) $value, 2, '.', ',');
}

function ssapr_n($value, int $decimals = 2): string
{
    return number_format((float) $value, $decimals, '.', ',');
}

$period = ssar_approval_period();
$filterCountry = trim((string) ($_GET['country'] ?? ''));
$filterRole = strtolower(trim((string) ($_GET['role'] ?? '')));

$adminCountry = function_exists('admin_get_country') ? trim((string) admin_get_country()) : '';
$isSuperAdmin = function_exists('admin_is_super_admin') && admin_is_super_admin();
if (!$isSuperAdmin && $adminCountry !== '' && strcasecmp($adminCountry, 'Global') !== 0) {
    $filterCountry = $adminCountry;
}

try {
    $report = ssar_report_data($conn, $period, $filterCountry, $filterRole);
    $summary = $report['summary'] ?? [];
    $rows = array_values(array_filter(
        $report['rows'] ?? [],
        static fn(array $row): bool => (float) ($row['remaining_usd'] ?? 0) > 0.0
    ));
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Unable to generate report: ' . ssapr_h($e->getMessage());
    exit;
}

$detailTotals = [
    'agencies' => 0,
    'period_diamonds' => 0,
    'agency_salary_usd' => 0.0,
    'commission_usd' => 0.0,
    'diamonds_pending' => 0.0,
];
foreach ($rows as $row) {
    $detailTotals['agencies'] += (int) ($row['agency_count'] ?? 0);
    $detailTotals['period_diamonds'] += (int) ($row['period_diamonds'] ?? 0);
    $detailTotals['agency_salary_usd'] += (float) ($row['agency_salary_usd'] ?? 0);
    $detailTotals['commission_usd'] += (float) ($row['remaining_usd'] ?? 0);
    $detailTotals['diamonds_pending'] += (float) ($row['payable_diamonds'] ?? 0);
}

$generatedAt = (new DateTimeImmutable('now', new DateTimeZone('Asia/Karachi')))->format('Y-m-d H:i:s T');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>October 2026 Staff Salary - Swan Star</title>
  <style>
    @page { size: A4 landscape; margin: 10mm; }
    body { font-family: Arial, sans-serif; color: #111; margin: 24px; }
    h1 { font-size: 20px; margin: 0 0 6px; }
    .meta { color: #444; font-size: 12px; margin-bottom: 14px; }
    .no-print { margin-bottom: 14px; }
    button { padding: 8px 14px; font-size: 14px; cursor: pointer; }
    .totals { margin: 12px 0 14px; border: 2px solid #111; padding: 10px 12px; font-size: 14px; font-weight: bold; }
    table.data { width: 100%; border-collapse: collapse; font-size: 11px; }
    table.data th, table.data td { border: 1px solid #ccc; padding: 6px; text-align: left; vertical-align: top; }
    table.data th { background: #f0f0f0; }
    table.data th { white-space: nowrap; }
    table.data .right { text-align: right; }
    table.data tfoot td { border-top: 2px solid #111; font-size: 12px; font-weight: bold; }
    @media print { .no-print { display: none !important; } body { margin: 10px; } }
  </style>
</head>
<body>
  <div class="no-print">
    <button type="button" onclick="window.print()">Save as PDF / Print</button>
  </div>

  <h1>October 2026 Staff Salary - Swan Star</h1>
  <div class="meta">
    Generated <?php echo ssapr_h($generatedAt); ?>
    <?php if ($filterCountry !== ''): ?> &middot; Country: <?php echo ssapr_h($filterCountry); ?><?php endif; ?>
    <?php if ($filterRole !== ''): ?> &middot; Role: <?php echo ssapr_h(ssar_role_label($filterRole)); ?><?php endif; ?>
  </div>

  <div class="totals">
    Eligible Staff: <?php echo (int) ($summary['staff_count'] ?? 0); ?> &middot;
    Eligible Agencies: <?php echo (int) ($summary['agency_count'] ?? 0); ?> &middot;
    Members: <?php echo (int) ($summary['member_count'] ?? 0); ?> &middot;
    Earned Diamonds: <?php echo ssapr_n($summary['period_diamonds'] ?? 0, 0); ?><br>
    Calculated Staff Salary: <?php echo ssapr_m($summary['calculated_usd'] ?? 0); ?> &middot;
    Remaining Payable: <?php echo ssapr_m($summary['remaining_usd'] ?? 0); ?> &middot;
    Payable Diamonds: <?php echo ssapr_n($summary['payable_diamonds'] ?? 0); ?> &middot;
    Diamonds Credited: <?php echo ssapr_n($summary['diamonds_credited'] ?? 0); ?>
  </div>

  <table class="data">
    <thead>
      <tr>
        <th>#</th>
        <th>Period</th>
        <th>Staff Member</th>
        <th>Role</th>
        <th>Country</th>
        <th class="right">Agencies</th>
        <th class="right">Period Diamonds</th>
        <th class="right">Agency Salary $</th>
        <th class="right">Rate</th>
        <th class="right">Commission $</th>
        <th class="right">Diamonds Pending</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($rows === []): ?>
        <tr><td colspan="11">No unpaid October 2026 staff salary was found for these filters.</td></tr>
      <?php else: foreach ($rows as $index => $row): ?>
        <tr>
          <td><?php echo $index + 1; ?></td>
          <td><?php echo ssapr_h($row['period']); ?></td>
          <td><?php echo ssapr_h($row['staff_name'] ?: '-'); ?><br><small>ID <?php echo (int) $row['staff_user_id']; ?> / UID <?php echo ssapr_h($row['staff_unique_id'] ?: '-'); ?></small></td>
          <td><?php echo ssapr_h($row['role_label']); ?></td>
          <td><?php echo ssapr_h($row['country']); ?></td>
          <td class="right"><?php echo (int) $row['agency_count']; ?></td>
          <td class="right"><?php echo ssapr_n($row['period_diamonds'], 0); ?></td>
          <td class="right"><?php echo ssapr_m($row['agency_salary_usd']); ?></td>
          <td class="right"><?php echo ssapr_n($row['commission_rate_pct']); ?>%</td>
          <td class="right"><?php echo ssapr_m($row['remaining_usd']); ?></td>
          <td class="right"><?php echo ssapr_n($row['payable_diamonds']); ?></td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
    <?php if ($rows !== []): ?>
      <tfoot>
        <tr>
          <td colspan="5" class="right">Pending October Totals</td>
          <td class="right"><?php echo (int) $detailTotals['agencies']; ?></td>
          <td class="right"><?php echo ssapr_n($detailTotals['period_diamonds'], 0); ?></td>
          <td class="right"><?php echo ssapr_m($detailTotals['agency_salary_usd']); ?></td>
          <td class="right">-</td>
          <td class="right"><?php echo ssapr_m($detailTotals['commission_usd']); ?></td>
          <td class="right"><?php echo ssapr_n($detailTotals['diamonds_pending']); ?></td>
        </tr>
      </tfoot>
    <?php endif; ?>
  </table>

  <script>
    window.addEventListener('load', function () {
      window.setTimeout(function () { window.print(); }, 250);
    });
  </script>
</body>
</html>
