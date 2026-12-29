<?php
/**
 * Print / Save-as-PDF — Agency Salary Reversals and Pre-Reversal Withdrawal Audit Report.
 */
ob_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../agency_salary_helper.php';
require_once __DIR__ . '/../../../../agency_salary_reversal_helper.php';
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

$filterCountry = trim((string) ($_GET['country'] ?? ''));
$filterType = trim((string) ($_GET['filter_type'] ?? 'withdrawn_minus'));
$search = trim((string) ($_GET['search'] ?? ''));

$adminCountry = function_exists('admin_get_country') ? trim((string) admin_get_country()) : '';
$isGod = function_exists('admin_is_super_admin') && admin_is_super_admin();
if (!$isGod && $adminCountry !== '' && strcasecmp($adminCountry, 'Global') !== 0) {
    $filterCountry = $adminCountry;
}

$backupTable = 'agency_host_salary_payouts_backup_2026_09_H2';
$chkTable = $conn->query("SHOW TABLES LIKE '$backupTable'");
if (!$chkTable || $chkTable->num_rows === 0) {
    echo "Reversal backup records not found.";
    exit;
}

// Fetch filtered rows via asr_fetch_data()
$rows = asr_fetch_data($conn, $filterCountry, $filterType, $search, '2026-09-H2');

// Calculate summary using asr_calculate_summary()
$s = asr_calculate_summary($rows);

// Group by country
$byCountry = [];
foreach ($rows as $r) {
    $cName = $r['country'] ?: 'Global';
    if (!isset($byCountry[$cName])) {
        $byCountry[$cName] = [
            'rows' => [],
            'count' => 0,
            'withdrawn_sum' => 0.0,
            'orig_sal_sum' => 0.0,
            'reverted_sum' => 0.0,
            'minus_sum' => 0.0,
            'usd_sum' => 0.0
        ];
    }
    $byCountry[$cName]['rows'][] = $r;
    $byCountry[$cName]['count']++;
    $byCountry[$cName]['withdrawn_sum'] += (float) $r['diamonds_withdrawn'];
    $byCountry[$cName]['orig_sal_sum'] += (float) $r['original_salary_diamonds'];
    $byCountry[$cName]['reverted_sum'] += (float) $r['reverted_salary_diamonds'];
    $byCountry[$cName]['minus_sum'] += (float) $r['amount_in_minus'];
    $byCountry[$cName]['usd_sum'] += (float) $r['host_salary_usd'];
}

function asrp_h($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function asrp_n($v): string { return number_format((float) $v, 0, '.', ','); }
function asrp_m($v): string { return '$' . number_format((float) $v, 2, '.', ','); }

$filterTitle = ($filterCountry !== '' && strcasecmp($filterCountry, 'all') !== 0) ? $filterCountry : 'All Countries';
$filterDesc = 'Agencies that Withdrew Cash Prior to Salary Reversal (Placed into Minus)';
if ($filterType === 'all_negative') $filterDesc = 'All Agencies with Negative Deficit Balance';
if ($filterType === 'all_withdrawn') $filterDesc = 'All Agencies that Withdrew Funds Before Reversal';
if ($filterType === 'all_reverted') $filterDesc = 'All 602 Reverted Agency Salary Records';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Pre-Reversal Salary Withdrawal Audit Report &bull; <?php echo asrp_h($filterTitle); ?></title>
  <style>
    @page { size: A4 landscape; margin: 10mm 12mm 12mm 12mm; }
    * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    body {
      font-family: 'Segoe UI', -apple-system, BlinkMacSystemFont, Roboto, Helvetica, Arial, sans-serif;
      font-size: 10.5px;
      line-height: 1.35;
      color: #1e293b;
      background: #fff;
      margin: 0;
      padding: 0;
    }
    .no-print-bar {
      background: #0f172a;
      color: #fff;
      padding: 10px 16px;
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 12px;
      border-radius: 4px;
    }
    @media print { .no-print-bar { display: none !important; } }
    .header {
      border-bottom: 2px solid #3b82f6;
      padding-bottom: 10px;
      margin-bottom: 14px;
      display: flex;
      justify-content: space-between;
      align-items: flex-end;
    }
    .header h1 {
      font-size: 18px;
      font-weight: 800;
      color: #0f172a;
      margin: 0 0 3px 0;
      letter-spacing: -0.3px;
    }
    .header .subtitle {
      font-size: 10.5px;
      color: #64748b;
    }
    .meta-box {
      text-align: right;
      font-size: 9.5px;
      color: #475569;
      line-height: 1.45;
    }
    /* Clean 4-Card KPI Grid Layout */
    .kpi-grid {
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      gap: 10px;
      margin-bottom: 16px;
    }
    .kpi-card {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 6px;
      padding: 8px 12px;
    }
    .kpi-card.alert { background: #fef2f2; border-color: #fecaca; }
    .kpi-label { font-size: 8.5px; text-transform: uppercase; font-weight: 700; color: #64748b; margin-bottom: 3px; }
    .kpi-card.alert .kpi-label { color: #991b1b; }
    .kpi-value { font-size: 14px; font-weight: 800; color: #0f172a; }
    .kpi-card.alert .kpi-value { color: #dc2626; }
    .kpi-sub { font-size: 8.5px; color: #94a3b8; }
    h2.country-header {
      font-size: 13px;
      font-weight: 700;
      color: #0f172a;
      border-bottom: 1.5px solid #cbd5e1;
      padding-bottom: 4px;
      margin: 16px 0 8px 0;
    }
    table.data-table {
      width: 100%;
      border-collapse: collapse;
      font-size: 9.5px;
      margin-bottom: 16px;
    }
    table.data-table th {
      background: #0f172a;
      color: #ffffff;
      font-weight: 600;
      text-align: left;
      padding: 6px 5px;
      border: 1px solid #0f172a;
      font-size: 9px;
    }
    table.data-table th.num, table.data-table td.num { text-align: right; }
    table.data-table th.center, table.data-table td.center { text-align: center; }
    table.data-table td {
      padding: 5px 5px;
      border: 1px solid #e2e8f0;
      vertical-align: middle;
    }
    table.data-table tbody tr:nth-child(even) { background-color: #f8fafc; }
    .minus-text { color: #dc2626; font-weight: 700; }
    .withdrawn-text { color: #ea580c; font-weight: 700; }
    .txn-tag { font-family: monospace; font-size: 9px; font-weight: 600; color: #1e40af; }
    .method-tag { font-size: 8px; color: #475569; background: #f1f5f9; padding: 1px 4px; border-radius: 3px; display: inline-block; border: 1px solid #e2e8f0; }
    .badge { display: inline-block; padding: 1px 4px; border-radius: 3px; font-size: 7.5px; font-weight: 700; }
    .badge-approved { background: #dcfce7; color: #15803d; }
    .badge-pending { background: #fef3c7; color: #b45309; }
    .footer-summary { border-top: 2px solid #0f172a; background: #f1f5f9; font-weight: 700; }
    .audit-notes {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 6px;
      padding: 10px 14px;
      font-size: 9px;
      color: #334155;
      margin-top: 14px;
    }
    .audit-notes h4 { margin: 0 0 4px 0; font-size: 10px; color: #0f172a; }
    .audit-notes ul { margin: 0; padding-left: 16px; }
  </style>
</head>
<body>

<div class="no-print-bar">
  <div>
    <strong>Print Preview &bull; <?php echo asrp_h($filterTitle); ?></strong> &mdash; 
    <span><?php echo (int) $s['total_agencies']; ?> affected agencies</span>
  </div>
  <div>
    <button type="button" onclick="window.print();" style="padding:5px 14px;background:#3b82f6;color:#fff;border:none;border-radius:4px;cursor:pointer;font-weight:600;">Print / Save as PDF</button>
    <button type="button" onclick="window.close();" style="padding:5px 14px;background:#475569;color:#fff;border:none;border-radius:4px;cursor:pointer;margin-left:6px;">Close</button>
  </div>
</div>

<div class="header">
  <div>
    <h1>SUKOON STAR &bull; Pre-Reversal Salary Withdrawal Audit Report</h1>
    <div class="subtitle"><?php echo asrp_h($filterDesc); ?> &bull; <strong>Country: <?php echo asrp_h($filterTitle); ?></strong></div>
  </div>
  <div class="meta-box">
    <div><strong>Cycle Period: 2026-09-H2 (Sept 16–30)</strong></div>
    <div>Payout Dispatched: <strong>Oct 1, 2026, 15:38–15:40</strong></div>
    <div>Salary Reversal: <strong>Oct 2, 2026, 08:35:26</strong></div>
    <div>Generated: <strong><?php echo date('Y-m-d H:i:s'); ?></strong></div>
  </div>
</div>

<!-- Clean 4-Card KPI Header Layout -->
<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-label">Affected Agencies</div>
    <div class="kpi-value"><?php echo asrp_n($s['total_agencies']); ?></div>
    <div class="kpi-sub"><?php echo asrp_h($filterTitle); ?></div>
  </div>
  <div class="kpi-card alert">
    <div class="kpi-label">Diamonds Withdrawn</div>
    <div class="kpi-value"><?php echo asrp_n($s['total_withdrawn_diamonds']); ?></div>
    <div class="kpi-sub"><?php echo asrp_n($s['total_withdrawn_approved']); ?> Approved &bull; <?php echo asrp_n($s['total_withdrawn_pending']); ?> Pending</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Original / Reverted Salary</div>
    <div class="kpi-value"><?php echo asrp_n($s['total_original_diamonds']); ?></div>
    <div class="kpi-sub"><?php echo asrp_m($s['total_usd']); ?> USD Equivalent</div>
  </div>
  <div class="kpi-card alert">
    <div class="kpi-label">Net Balance After Reversal</div>
    <div class="kpi-value" style="color:#dc2626;">
      <?php echo $s['total_net_after_reversal'] < 0 ? '-' . asrp_n(abs($s['total_net_after_reversal'])) : '+' . asrp_n($s['total_net_after_reversal']); ?>
    </div>
    <div class="kpi-sub">Total Deficit Debt: -<?php echo asrp_m($s['total_usd']); ?> USD</div>
  </div>
</div>

<?php if (empty($byCountry)): ?>
  <p style="text-align:center;padding:30px;color:#64748b;">No matching agencies found for the selected country or filter criteria.</p>
<?php else: ?>
  <?php foreach ($byCountry as $cName => $block): ?>
    <h2 class="country-header">
      <?php echo asrp_h($cName); ?>
      <span style="font-weight:normal;font-size:10px;color:#64748b;">
        &bull; <?php echo (int) $block['count']; ?> agencies
        &bull; Withdrawn: <?php echo asrp_n($block['withdrawn_sum']); ?>
        &bull; Reverted: <?php echo asrp_n($block['reverted_sum']); ?>
        &bull; Deficit: <span style="color:#dc2626;font-weight:700;"><?php echo asrp_n($block['minus_sum']); ?></span>
      </span>
    </h2>

    <table class="data-table">
      <thead>
        <tr>
          <th class="center" style="width:25px;">#</th>
          <th style="width:130px;">Agency Name & ID</th>
          <th style="width:120px;">Owner Details</th>
          <th class="num" style="width:90px;">Original Salary</th>
          <th class="num" style="width:90px;">Reverted Salary</th>
          <th class="num" style="width:95px;">Withdrawn Diamonds</th>
          <th class="center" style="width:110px;">Withdrawal Time</th>
          <th style="width:165px;">Transaction ID / Method</th>
          <th class="num" style="width:100px;">Amount in Minus</th>
          <th class="num" style="width:90px;">Live DB Balance</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($block['rows'] as $idx => $r): 
          $txns = $r['transactions'] ?: [];
          $txnLines = [];
          foreach (array_slice($txns, 0, 2) as $t) {
            $badge = ($t['status'] === 'approved' || $t['status'] === 'completed')
              ? '<span class="badge badge-approved">Approved</span>'
              : '<span class="badge badge-pending">' . asrp_h(ucfirst($t['status'])) . '</span>';
            $txnLines[] = '<span class="txn-tag">' . asrp_h($t['txn_id']) . '</span> ' . $badge . '<br><span class="method-tag">' . asrp_h($t['method']) . ' ' . asrp_h($t['account']) . '</span>';
          }
          if (count($txns) > 2) {
            $txnLines[] = '<span style="color:#64748b;font-size:8px;">+ ' . (count($txns) - 2) . ' more transaction(s)</span>';
          }
          $txnHtml = empty($txnLines) ? '<span style="color:#94a3b8;">—</span>' : implode('<div style="margin-top:2px;"></div>', $txnLines);

          $timeDisp = $r['withdrawal_time'];
          if (strpos($timeDisp, ' to ') !== false) {
            $parts = explode(' to ', $timeDisp);
            $timeDisp = asrp_h($parts[0]) . '<br><span style="color:#94a3b8;">to ' . asrp_h(substr($parts[1], 11, 5)) . '</span>';
          } else {
            $timeDisp = asrp_h($timeDisp);
          }
          $liveBal = (float) $r['current_balance_db'];
        ?>
          <tr>
            <td class="center font-bold"><?php echo $idx + 1; ?></td>
            <td>
              <strong>#<?php echo (int) $r['agency_id']; ?> <?php echo asrp_h($r['agency_name']); ?></strong>
              <?php if ($r['agency_code'] !== ''): ?><br><small style="color:#64748b;">Code: <?php echo asrp_h($r['agency_code']); ?></small><?php endif; ?>
            </td>
            <td>
              <strong><?php echo asrp_h($r['owner_name']); ?></strong><br>
              <small style="color:#64748b;">UID: <?php echo (int) $r['owner_user_id']; ?><?php if ($r['owner_unique_id'] !== ''): ?> | ID: <?php echo asrp_h($r['owner_unique_id']); ?><?php endif; ?></small>
            </td>
            <td class="num font-bold"><?php echo asrp_n($r['original_salary_diamonds']); ?><br><small style="color:#64748b;"><?php echo asrp_m($r['host_salary_usd']); ?></small></td>
            <td class="num"><?php echo asrp_n($r['reverted_salary_diamonds']); ?></td>
            <td class="num withdrawn-text"><?php echo asrp_n($r['diamonds_withdrawn']); ?></td>
            <td class="center" style="font-size:8.5px;"><?php echo $timeDisp; ?></td>
            <td><?php echo $txnHtml; ?></td>
            <td class="num minus-text"><?php echo asrp_n($r['amount_in_minus']); ?></td>
            <td class="num" style="<?php echo $liveBal < 0 ? 'color:#dc2626;font-weight:700;' : 'color:#15803d;'; ?>"><?php echo asrp_n($liveBal); ?></td>
          </tr>
        <?php endforeach; ?>
        <tr class="footer-summary">
          <td colspan="3" style="text-align:right;text-transform:uppercase;font-size:9px;"><?php echo asrp_h($cName); ?> Total:</td>
          <td class="num"><?php echo asrp_n($block['orig_sal_sum']); ?></td>
          <td class="num"><?php echo asrp_n($block['reverted_sum']); ?></td>
          <td class="num withdrawn-text"><?php echo asrp_n($block['withdrawn_sum']); ?></td>
          <td colspan="2"></td>
          <td class="num minus-text"><?php echo asrp_n($block['minus_sum']); ?></td>
          <td class="num"></td>
        </tr>
      </tbody>
    </table>
  <?php endforeach; ?>
<?php endif; ?>

<div class="audit-notes">
  <h4>Audit Notes & Reconciliation Methodology</h4>
  <ul>
    <li><strong>Reversal Impact:</strong> For agency owners who cashed out their salary diamonds prior to Oct 2 08:35:26, the reversal forced their balance below zero into <strong>minus (negative)</strong> by the exact unrecovered amount.</li>
    <li><strong>Subsequent Agent Salary Offset:</strong> Later on Oct 2 at 12:51, the live Agent Salary was dispatched, which automatically credited diamonds to these accounts and reduced their negative deficit (reflected under <em>Live DB Balance</em>).</li>
    <li><strong>Pending Requests:</strong> Agencies with requests in <em>Pending</em> status hold reserved diamonds. If rejected by an admin, the reserved diamonds are credited back, clearing the minus.</li>
  </ul>
</div>

<script>
window.addEventListener('load', function () {
  setTimeout(function () {
    if (!window.location.search.includes('noprint=1')) {
      window.print();
    }
  }, 300);
});
</script>
</body>
</html>
