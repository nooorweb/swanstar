<?php
/**
 * Print / Save-as-PDF — pre-payment Staff Payout Approval report.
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

function ssapr_n($value, int $decimals = 2): string
{
    return number_format((float) $value, $decimals, '.', ',');
}

function ssapr_m($value): string
{
    return '$' . number_format((float) $value, 2, '.', ',');
}

$period = ssar_normalize_period((string) ($_GET['period'] ?? ''));
$filterCountry = trim((string) ($_GET['country'] ?? ''));
$filterRole = strtolower(trim((string) ($_GET['role'] ?? '')));

$adminCountry = function_exists('admin_get_country') ? trim((string) admin_get_country()) : '';
$isSuperAdmin = function_exists('admin_is_super_admin') && admin_is_super_admin();
if (!$isSuperAdmin && $adminCountry !== '' && strcasecmp($adminCountry, 'Global') !== 0) {
    $filterCountry = $adminCountry;
}

try {
    $report = ssar_report_data($conn, $period, $filterCountry, $filterRole);
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Unable to generate report: ' . ssapr_h($e->getMessage());
    exit;
}

$summary = $report['summary'];
$bounds = $report['bounds'];
$byRole = $report['by_role'];
$byCountry = $report['by_country'];
$rows = $report['rows'];

$title = 'Staff Payout Approval Statement — Period ' . $period;
if ($filterCountry !== '') {
    $title .= ' (' . $filterCountry . ')';
}
if ($filterRole !== '') {
    $title .= ' [' . ssar_role_label($filterRole) . ']';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title><?php echo ssapr_h($title); ?></title>
  <style>
    @page {
      size: A4 landscape;
      margin: 10mm;
    }
    *, *::before, *::after {
      box-sizing: border-box;
    }
    body {
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, Helvetica, sans-serif;
      color: #0f172a;
      margin: 20px;
      font-size: 11px;
      line-height: 1.35;
      background: #fff;
    }
    .header {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      border-bottom: 2px solid #0f172a;
      padding-bottom: 10px;
      margin-bottom: 12px;
    }
    .brand-title {
      font-size: 20px;
      font-weight: 800;
      color: #0f172a;
      letter-spacing: -0.02em;
      margin: 0 0 4px;
    }
    .status-badge {
      display: inline-block;
      background: #fef3c7;
      color: #92400e;
      border: 1px solid #f59e0b;
      padding: 3px 8px;
      border-radius: 4px;
      font-size: 10px;
      font-weight: 700;
      letter-spacing: 0.05em;
      text-transform: uppercase;
      margin-bottom: 4px;
    }
    .meta {
      color: #475569;
      font-size: 10.5px;
    }
    .formula-box {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-left: 4px solid #3b82f6;
      padding: 8px 12px;
      font-size: 10.5px;
      color: #1e293b;
      margin-bottom: 12px;
      border-radius: 4px;
    }
    .totals-grid {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      margin-bottom: 14px;
    }
    .totals-box {
      border: 1px solid #cbd5e1;
      border-radius: 5px;
      padding: 6px 10px;
      background: #fff;
      flex: 1;
      min-width: 120px;
    }
    .totals-label {
      font-size: 9.5px;
      color: #64748b;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.04em;
    }
    .totals-val {
      font-size: 14px;
      font-weight: 700;
      color: #0f172a;
      margin-top: 2px;
    }
    .totals-val.highlight {
      color: #b45309;
    }
    .totals-val.success {
      color: #047857;
    }
    table.data {
      width: 100%;
      border-collapse: collapse;
      font-size: 10px;
      margin-bottom: 14px;
    }
    table.data th, table.data td {
      border: 1px solid #cbd5e1;
      padding: 5px 6px;
      text-align: left;
      vertical-align: middle;
    }
    table.data th {
      background: #f1f5f9;
      font-weight: 700;
      color: #1e293b;
      white-space: nowrap;
    }
    table.data .right {
      text-align: right;
    }
    table.data tr.country-row td {
      background: #e2e8f0;
      font-weight: 700;
      font-size: 10.5px;
      color: #0f172a;
    }
    .role-badge {
      display: inline-block;
      padding: 2px 5px;
      border-radius: 3px;
      font-size: 9px;
      font-weight: 700;
      text-transform: uppercase;
    }
    .role-manager { background: #ede9fe; color: #6d28d9; }
    .role-assistant_manager { background: #fce7f3; color: #be185d; }
    .role-super_admin { background: #e0f2fe; color: #0369a1; }
    .role-admin { background: #ccfbf1; color: #0f766e; }
    .role-bd { background: #fef3c7; color: #b45309; }
    .sign-section {
      margin-top: 25px;
      page-break-inside: avoid;
    }
    .sign-heading {
      font-size: 11px;
      font-weight: 700;
      color: #334155;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      margin-bottom: 14px;
    }
    .sign-grid {
      display: flex;
      justify-content: space-between;
      gap: 20px;
    }
    .sign-card {
      flex: 1;
      border: 1px solid #cbd5e1;
      border-radius: 6px;
      padding: 10px 12px;
      background: #fafafa;
    }
    .sign-title {
      font-weight: 700;
      font-size: 10.5px;
      color: #0f172a;
      margin-bottom: 25px;
    }
    .sign-line {
      border-bottom: 1px dashed #64748b;
      margin-bottom: 4px;
    }
    .sign-meta {
      font-size: 9.5px;
      color: #64748b;
    }
    .no-print {
      margin-bottom: 14px;
      display: flex;
      gap: 8px;
    }
    .btn-print {
      background: #0f172a;
      color: #fff;
      border: none;
      padding: 8px 16px;
      border-radius: 5px;
      font-size: 12px;
      font-weight: 600;
      cursor: pointer;
    }
    .btn-print:hover {
      background: #334155;
    }
    @media print {
      .no-print {
        display: none !important;
      }
      body {
        margin: 0;
      }
    }
  </style>
</head>
<body>
  <div class="no-print">
    <button type="button" class="btn-print" onclick="window.print()">
      🖨️ Save as PDF / Print Statement
    </button>
  </div>

  <div class="header">
    <div>
      <div class="brand-title">Swan Star Official — Staff Payout Approval Statement</div>
      <div class="status-badge">Waiting Client Approval · Pre-Payment Verification</div>
      <div class="meta">
        Period: <strong><?php echo ssapr_h($bounds['period_key'] ?? $period); ?></strong> (<?php echo ssapr_h($bounds['label'] ?? $period); ?>) &middot;
        UTC Window: <code><?php echo ssapr_h($bounds['this_start'] ?? ''); ?></code> to <code><?php echo ssapr_h($bounds['this_end'] ?? ''); ?></code> &middot;
        Generated: <?php echo ssapr_h((new DateTimeImmutable('now', new DateTimeZone('Asia/Karachi')))->format('Y-m-d H:i:s T')); ?>
      </div>
    </div>
    <div style="text-align: right;">
      <div style="font-weight: bold; font-size: 12px; color: #0f172a;">CONFIDENTIAL &middot; FINANCIAL STATEMENT</div>
      <div class="meta">Read-Only Document &middot; No Live Wallet Mutation</div>
    </div>
  </div>

  <div class="formula-box">
    <strong>Platform Policy &amp; Formula:</strong>
    Base Agency Salary = Earned Tree Diamonds &times; $0.80 &divide; 1,000,000 &middot;
    Staff Rates: Manager 12% &middot; Assistant Manager 10% &middot; Super Admin 3% &middot; BD 5% &middot; Admin Tiered (3.5%–10%) &middot;
    Payable Diamond Wallet Credit = Remaining USD &times; 1,000,000 &divide; $0.60
  </div>

  <div class="totals-grid">
    <div class="totals-box">
      <div class="totals-label">Eligible Staff</div>
      <div class="totals-val"><?php echo (int) $summary['staff_count']; ?></div>
    </div>
    <div class="totals-box">
      <div class="totals-label">Active Agencies</div>
      <div class="totals-val"><?php echo (int) $summary['agency_count']; ?></div>
    </div>
    <div class="totals-box">
      <div class="totals-label">Period Diamonds</div>
      <div class="totals-val"><?php echo ssapr_n($summary['period_diamonds'], 0); ?></div>
    </div>
    <div class="totals-box">
      <div class="totals-label">Base Agency Salary $</div>
      <div class="totals-val"><?php echo ssapr_m($summary['agency_salary_usd']); ?></div>
    </div>
    <div class="totals-box">
      <div class="totals-label">Calculated Comm. $</div>
      <div class="totals-val"><?php echo ssapr_m($summary['calculated_usd']); ?></div>
    </div>
    <div class="totals-box">
      <div class="totals-label">Previously Paid $</div>
      <div class="totals-val"><?php echo ssapr_m($summary['previously_paid_usd']); ?></div>
    </div>
    <div class="totals-box">
      <div class="totals-label">Remaining Payable $</div>
      <div class="totals-val highlight"><?php echo ssapr_m($summary['remaining_usd']); ?></div>
    </div>
    <div class="totals-box">
      <div class="totals-label">Payable Diamonds</div>
      <div class="totals-val success"><?php echo ssapr_n($summary['payable_diamonds']); ?></div>
    </div>
  </div>

  <!-- Role Summary Table -->
  <table class="data">
    <thead>
      <tr>
        <th>Role Category</th>
        <th class="right">Staff Count</th>
        <th class="right">Period Diamonds</th>
        <th class="right">Agency Salary $</th>
        <th class="right">Calculated Comm. $</th>
        <th class="right">Previously Paid $</th>
        <th class="right">Remaining Payable $</th>
        <th class="right">Payable Diamonds</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($byRole === []): ?>
        <tr><td colspan="8" style="text-align:center; color:#64748b;">No eligible staff records.</td></tr>
      <?php else: foreach ($byRole as $r): ?>
        <tr>
          <td><strong><?php echo ssapr_h($r['role_label']); ?></strong></td>
          <td class="right"><?php echo (int) $r['staff_count']; ?></td>
          <td class="right"><?php echo ssapr_n($r['period_diamonds'], 0); ?></td>
          <td class="right"><?php echo ssapr_m($r['agency_salary_usd']); ?></td>
          <td class="right"><?php echo ssapr_m($r['calculated_usd']); ?></td>
          <td class="right"><?php echo ssapr_m($r['previously_paid_usd']); ?></td>
          <td class="right" style="font-weight:bold; color:#b45309;"><?php echo ssapr_m($r['remaining_usd']); ?></td>
          <td class="right" style="font-weight:bold; color:#047857;"><?php echo ssapr_n($r['payable_diamonds']); ?></td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>

  <!-- Detailed Staff Line Items -->
  <table class="data">
    <thead>
      <tr>
        <th>#</th>
        <th>Staff Member</th>
        <th>Role</th>
        <th>Country</th>
        <th class="right">Agencies</th>
        <th class="right">Period Diamonds</th>
        <th class="right">Agency Salary $</th>
        <th class="right">Rate</th>
        <th class="right">Calculated Comm. $</th>
        <th class="right">Paid $</th>
        <th class="right">Remaining Payable $</th>
        <th class="right">Payable Diamonds</th>
        <th>Status</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($rows === []): ?>
        <tr><td colspan="13" style="text-align:center; color:#64748b; padding:15px;">No eligible staff records for this period.</td></tr>
      <?php else: $rowNum = 0; $curCountry = null; foreach ($rows as $row): ?>
        <?php if ($curCountry !== $row['country']): $curCountry = $row['country']; ?>
          <tr class="country-row"><td colspan="13">Country: <?php echo ssapr_h($curCountry); ?></td></tr>
        <?php endif; $rowNum++; ?>
        <tr>
          <td><?php echo $rowNum; ?></td>
          <td>
            <strong><?php echo ssapr_h($row['staff_name'] ?: '—'); ?></strong>
            <span style="color:#64748b;">(#<?php echo (int) $row['staff_user_id']; ?> &middot; UID: <?php echo ssapr_h($row['staff_unique_id'] ?: '—'); ?>)</span>
          </td>
          <td>
            <span class="role-badge role-<?php echo ssapr_h($row['staff_role']); ?>">
              <?php echo ssapr_h($row['role_label']); ?>
            </span>
          </td>
          <td><?php echo ssapr_h($row['country']); ?></td>
          <td class="right"><?php echo (int) $row['agency_count']; ?></td>
          <td class="right"><?php echo ssapr_n($row['period_diamonds'], 0); ?></td>
          <td class="right"><?php echo ssapr_m($row['agency_salary_usd']); ?></td>
          <td class="right"><?php echo ssapr_n($row['commission_rate_pct']); ?>%</td>
          <td class="right"><?php echo ssapr_m($row['calculated_usd']); ?></td>
          <td class="right"><?php echo ssapr_m($row['previously_paid_usd']); ?></td>
          <td class="right" style="font-weight:bold; color:#b45309;"><?php echo ssapr_m($row['remaining_usd']); ?></td>
          <td class="right" style="font-weight:bold; color:#047857;"><?php echo ssapr_n($row['payable_diamonds']); ?></td>
          <td><?php echo ssapr_h($row['status']); ?></td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>

  <!-- Official Authorization & Signatures Block -->
  <div class="sign-section">
    <div class="sign-heading">Official Verification &amp; Client Sign-off</div>
    <div class="sign-grid">
      <div class="sign-card">
        <div class="sign-title">1. Prepared By (Operations)</div>
        <div class="sign-line"></div>
        <div class="sign-meta">Name &amp; Signature</div>
        <div class="sign-meta" style="margin-top: 6px;">Date: ________________________</div>
      </div>
      <div class="sign-card">
        <div class="sign-title">2. Audited &amp; Verified By (Finance)</div>
        <div class="sign-line"></div>
        <div class="sign-meta">Name &amp; Signature</div>
        <div class="sign-meta" style="margin-top: 6px;">Date: ________________________</div>
      </div>
      <div class="sign-card">
        <div class="sign-title">3. Approved By (Client Authorization)</div>
        <div class="sign-line"></div>
        <div class="sign-meta">Client Representative Signature</div>
        <div class="sign-meta" style="margin-top: 6px;">Date: ________________________</div>
      </div>
    </div>
  </div>
</body>
</html>

