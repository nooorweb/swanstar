<?php
/**
 * Print / Save-as-PDF - pre-payment country-wise Agent Salary Approval report.
 * Read-only: no wallet or payout mutations are performed here.
 */
ob_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/agency_agent_salary_approval_report_helper.php';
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
if (!check_access('agency_country_salary')) {
    http_response_code(403);
    echo 'Access denied';
    exit;
}

function aasa_print_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function aasa_print_n($value, int $decimals = 2): string
{
    return number_format((float) $value, $decimals, '.', ',');
}

function aasa_print_m($value): string
{
    return '$' . number_format((float) $value, 2, '.', ',');
}

$period = aasa_normalize_period((string) ($_GET['period'] ?? ''));
$filterCountry = trim((string) ($_GET['country'] ?? ''));
$adminCountry = function_exists('admin_get_country') ? trim((string) admin_get_country()) : '';
$isSuperAdmin = function_exists('admin_is_super_admin') && admin_is_super_admin();
if (!$isSuperAdmin && $adminCountry !== '' && strcasecmp($adminCountry, 'Global') !== 0) {
    $filterCountry = $adminCountry;
}

try {
    $report = aasa_report_data($conn, $period, $filterCountry);
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Unable to generate report: ' . aasa_print_h($e->getMessage());
    exit;
}

$summary = $report['summary'];
$bounds = $report['bounds'];
$rows = $report['rows'];
$title = 'Agent Salary Approval (Country-wise) - Period ' . $period;
if ($filterCountry !== '') {
    $title .= ' (' . $filterCountry . ')';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title><?php echo aasa_print_h($title); ?></title>
  <style>
    body { font-family: Arial, sans-serif; color: #111; margin: 24px; }
    h1 { font-size: 20px; margin: 0 0 6px; }
    .approval-heading { font-size: 13px; font-weight: bold; margin: 0 0 6px; }
    .meta { color: #444; font-size: 12px; margin-bottom: 14px; }
    .no-print { margin-bottom: 14px; }
    button { padding: 8px 14px; font-size: 14px; cursor: pointer; }
    table.data { width: 100%; border-collapse: collapse; font-size: 11px; }
    table.data th, table.data td { border: 1px solid #ccc; padding: 5px 6px; text-align: left; vertical-align: top; }
    table.data th { background: #f0f0f0; }
    table.data .right { text-align: right; }
    .totals { margin-top: 12px; border: 2px solid #111; padding: 10px 12px; font-size: 14px; font-weight: bold; }
    .note { color: #444; font-size: 11px; margin: 10px 0 0; }
    @media print { .no-print { display: none !important; } body { margin: 10px; } }
  </style>
</head>
<body>
  <div class="no-print">
    <button type="button" onclick="window.print()">Save as PDF / Print</button>
  </div>

  <h1><?php echo aasa_print_h($title); ?></h1>
  <div class="approval-heading">Waiting Client Approval</div>
  <div class="meta">
    Generated <?php echo aasa_print_h((new DateTimeImmutable('now', new DateTimeZone('Asia/Karachi')))->format('Y-m-d H:i:s T')); ?> &middot;
    Period <?php echo aasa_print_h($bounds['period_key'] ?? $period); ?> (<?php echo aasa_print_h($bounds['label'] ?? $period); ?>) &middot;
    TZ Asia/Karachi &middot;
    <?php echo aasa_print_h($bounds['this_start'] ?? ''); ?> to <?php echo aasa_print_h($bounds['this_end'] ?? ''); ?> UTC &middot;
    Agent $0.20 per 800K diamonds
  </div>

  <div class="totals">
    Countries: <?php echo (int) $summary['country_count']; ?> &middot;
    Agencies: <?php echo (int) $summary['agency_count']; ?> &middot;
    Members: <?php echo (int) $summary['member_count']; ?> &middot;
    Diamonds: <?php echo aasa_print_n($summary['month_diamonds'], 0); ?> &middot;
    Agent Salary: <?php echo aasa_print_m($summary['calculated_usd']); ?> &middot;
    Previously Paid: <?php echo aasa_print_m($summary['previously_paid_usd']); ?> &middot;
    Remaining: <?php echo aasa_print_m($summary['remaining_usd']); ?> &middot;
    Payable Diamonds: <?php echo aasa_print_n($summary['payable_diamonds']); ?>
  </div>

  <table class="data" style="margin-top:14px">
    <thead>
      <tr>
        <th>#</th>
        <th>Period</th>
        <th>Agency</th>
        <th>Code</th>
        <th>Country</th>
        <th>Owner</th>
        <th class="right">Members</th>
        <th class="right">Month Diamonds</th>
        <th class="right">Agent Salary $</th>
        <th class="right">Previously Paid $</th>
        <th class="right">Remaining $</th>
        <th class="right">Payable Diamonds</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($rows === []): ?>
        <tr><td colspan="12">No eligible agencies were found for the selected report.</td></tr>
      <?php else: foreach ($rows as $index => $row): ?>
        <tr>
          <td><?php echo $index + 1; ?></td>
          <td><?php echo aasa_print_h($row['period']); ?></td>
          <td><?php echo aasa_print_h($row['agency_name']); ?> (#<?php echo (int) $row['agency_id']; ?>)</td>
          <td><?php echo aasa_print_h($row['agency_code'] ?: '-'); ?></td>
          <td><?php echo aasa_print_h($row['country']); ?></td>
          <td>
            <?php echo aasa_print_h($row['owner_name'] ?: '-'); ?><br>
            ID <?php echo (int) $row['owner_id']; ?> / UID <?php echo aasa_print_h($row['owner_unique_id'] ?: '-'); ?>
          </td>
          <td class="right"><?php echo (int) $row['member_count']; ?></td>
          <td class="right"><?php echo aasa_print_n($row['month_diamonds'], 0); ?></td>
          <td class="right"><?php echo aasa_print_m($row['calculated_usd']); ?></td>
          <td class="right"><?php echo aasa_print_m($row['previously_paid_usd']); ?></td>
          <td class="right"><?php echo aasa_print_m($row['remaining_usd']); ?></td>
          <td class="right"><?php echo aasa_print_n($row['payable_diamonds']); ?></td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>

  <div class="note">
    This is a pre-payment approval report. Generating or downloading this PDF does not pay any salary.
  </div>

  <script>
    window.addEventListener('load', function () {
      window.setTimeout(function () { window.print(); }, 250);
    });
  </script>
</body>
</html>
