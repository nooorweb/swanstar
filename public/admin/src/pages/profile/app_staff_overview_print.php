<?php
/**
 * Print / Save-as-PDF for App Administrator reports.
 * Browser print dialog → Destination: Save as PDF.
 */
if (!defined('ASO_LIB_ONLY')) {
    define('ASO_LIB_ONLY', true);
}
require_once __DIR__ . '/app_staff_overview_api.php';

if (!isset($_SESSION['user_id']) || (int) $_SESSION['user_id'] <= 0) {
    header('Location: ../../../login/');
    exit;
}

$roleId = (int) ($_GET['role_id'] ?? 0);
$userId = (int) ($_GET['user_id'] ?? 0);
$country = trim((string) ($_GET['country'] ?? ''));

$view = trim((string) ($_GET['view'] ?? ''));
if (isset($_GET['creators_only']) && $_GET['creators_only'] === '1') {
    $view = 'creators';
}
if (isset($_GET['har_agency_only']) && $_GET['har_agency_only'] === '1') {
    $view = 'agencies';
}
if (isset($_GET['agencies_only']) && $_GET['agencies_only'] === '1' && $view === '') {
    $view = 'agencies';
}

$isAgencyScope = ($view === 'creators' || $view === 'agencies');

agency_country_ensure_schema($conn);

if ($userId > 0) {
    $d = aso_build_user_report($conn, $userId);
} elseif ($isAgencyScope) {
    $targetCountry = ($country !== '' && strcasecmp($country, 'all') !== 0) ? $country : 'all';
    $d = aso_build_country_report($conn, $targetCountry);
} elseif ($country !== '' && strcasecmp($country, 'all') !== 0 && $roleId <= 0) {
    $d = aso_build_country_report($conn, $country);
} elseif ($roleId <= 0) {
    $d = aso_build_country_report($conn, 'all');
} else {
    $d = aso_build_role_report($conn, $roleId, ($country !== '' && strcasecmp($country, 'all') !== 0) ? $country : null);
    if ($country !== '' && strcasecmp($country, 'all') !== 0 && empty($d['error'])) {
        $countryRep = aso_build_country_report($conn, $country);
        $d['staff_lists'] = $countryRep['staff_lists'];
        $d['staff_counts'] = $countryRep['staff_counts'];
        $d['creators'] = $countryRep['creators'];
        $d['agencies'] = $countryRep['agencies'];
        $d['totals'] = $countryRep['totals'];
        $d['country'] = $country;
        $d['role']['name'] = $country . ' — staff + agencies';
    }
}

if (!empty($d['error'])) {
    echo htmlspecialchars((string) $d['error']);
    exit;
}

if (!function_exists('aso_h')) {
    function aso_h($v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('aso_n')) {
    function aso_n($v): string
    {
        return number_format((float) $v, 2, '.', ',');
    }
}

$role = $d['role'] ?? [];
$totals = $d['totals'] ?? [];
$lists = $d['staff_lists'] ?? [];
$isAm = (($d['mode'] ?? '') === 'am_work');
$countryLabel = trim((string) ($d['country'] ?? $country));
if ($countryLabel === '' || strcasecmp($countryLabel, 'all') === 0) {
    $countryLabel = 'All countries';
}
$periodLabel = trim((string) ($d['period_label'] ?? ''));
if ($periodLabel === '') {
    $periodLabel = 'Current month';
}

if ($view === 'creators') {
    $title = $countryLabel . ' — Agencies created by staff';
} elseif ($view === 'agencies') {
    $title = $countryLabel . ' — Har agency + diamonds';
} else {
    $title = (string) ($role['name'] ?? ($countryLabel . ' — staff + agencies report'));
}

if (!function_exists('aso_print_staff_table')) {
    function aso_print_staff_table(array $rows): void
    {
        echo '<table class="data"><thead><tr><th>ID</th><th>Unique</th><th>Name</th><th>Country</th><th>Assigned By</th></tr></thead><tbody>';
        if (!$rows) {
            echo '<tr><td colspan="5">None</td></tr>';
        } else {
            foreach ($rows as $p) {
                echo '<tr><td>' . (int) ($p['id'] ?? 0) . '</td>';
                echo '<td>' . aso_h($p['unique_user_id'] ?? '') . '</td>';
                echo '<td>' . aso_h($p['username'] ?? $p['name'] ?? '') . '</td>';
                echo '<td>' . aso_h($p['country'] ?? '') . '</td>';
                
                $assignedByName = trim(aso_h($p['assigned_by_name'] ?? ''));
                $assignedById = (int) ($p['assigned_by'] ?? 0);
                if ($assignedById > 0) {
                    echo '<td>' . $assignedByName . ' (#' . $assignedById . ')</td>';
                } else {
                    echo '<td>-</td>';
                }
                echo '</tr>';
            }
        }
        echo '</tbody></table>';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title><?php echo aso_h($title); ?></title>
  <style>
    html, body { background: #fff !important; color: #111 !important; margin: 0; padding: 0; }
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; color: #111 !important; padding: 24px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    h1, h2, td, th, div, span, p { color: #111 !important; }
    h1 { font-size: 22px; margin: 0 0 6px; font-weight: 700; }
    .meta { color: #444 !important; font-size: 13px; margin-bottom: 18px; border-bottom: 1px solid #e2e8f0; padding-bottom: 10px; }
    .no-print { margin-bottom: 20px; }
    button { padding: 9px 16px; font-size: 14px; cursor: pointer; border-radius: 4px; border: 1px solid transparent; }
    table.data { width: 100%; border-collapse: collapse; font-size: 12px; margin-bottom: 22px; }
    table.data th, table.data td { border: 1px solid #cbd5e1; padding: 7px 10px; text-align: left; color: #111 !important; }
    table.data th { background: #f1f5f9 !important; font-weight: 700; }
    table.data tbody tr:nth-child(even) { background: #fafafa !important; }
    h2 { font-size: 15px; margin: 20px 0 8px; font-weight: 700; color: #0f172a !important; }
    .total-box { border: 2px solid #0f172a; padding: 14px 18px; font-size: 16px; font-weight: 700; margin-top: 14px; color: #111 !important; background: #f8fafc !important; display: flex; justify-content: space-between; flex-wrap: wrap; gap: 10px; }
    @media print {
      .no-print { display: none !important; }
      body { padding: 10px; }
      html, body { background: #fff !important; color: #111 !important; }
      * { color: #111 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
      table.data { page-break-inside: auto; }
      table.data tr { page-break-inside: avoid; page-break-after: auto; }
      table.data thead { display: table-header-group; }
    }
  </style>
</head>
<body>
  <div class="no-print" style="margin-bottom:18px;display:flex;gap:12px;align-items:center;flex-wrap:wrap;">
    <button type="button" onclick="window.print()" style="background:#dc2626;color:#fff;border:none;padding:10px 22px;border-radius:4px;font-weight:700;cursor:pointer;font-size:14px;box-shadow:0 2px 4px rgba(0,0,0,0.12);">
      🖨️ Print / Save as PDF
    </button>
    <button type="button" onclick="exportCsv()" style="background:#16a34a;color:#fff;border:none;padding:10px 18px;border-radius:4px;font-weight:700;cursor:pointer;font-size:14px;box-shadow:0 2px 4px rgba(0,0,0,0.12);">
      📥 Export CSV
    </button>
    <span style="color:#475569;font-size:13px;margin-left:6px">
      👉 In the browser print dialog, choose Destination: <strong>Save as PDF</strong> and click Save.
    </span>
  </div>

  <h1><?php echo aso_h($title); ?></h1>

<?php if ($isAm):
    $stf = $d['staff'] ?? [];
    $wh = $d['work_history'] ?? [];
?>
  <div class="meta">
    ID <?php echo (int) ($stf['id'] ?? 0); ?>
    · Unique <?php echo aso_h($stf['unique_user_id'] ?? ''); ?>
    · Country <?php echo aso_h($stf['country'] ?? ''); ?>
    · Generated <?php echo aso_h($d['generated_at'] ?? date('Y-m-d H:i:s')); ?>
  </div>

  <h2>1) Agencies created by this Assistant Manager (<?php echo (int) ($totals['agency_count'] ?? 0); ?>)</h2>
  <table class="data">
    <thead><tr><th>ID</th><th>Agency</th><th>Country</th><th>This month diamonds</th></tr></thead>
    <tbody>
    <?php if (empty($d['agencies'])): ?>
      <tr><td colspan="4">None</td></tr>
    <?php else: foreach ($d['agencies'] as $a): ?>
      <tr>
        <td><?php echo (int) $a['id']; ?></td>
        <td><?php echo aso_h($a['agency_name'] ?? ''); ?></td>
        <td><?php echo aso_h($a['country'] ?? ''); ?></td>
        <td><?php echo aso_n($a['total_diamond_coins'] ?? 0); ?></td>
      </tr>
    <?php endforeach; endif; ?>
    </tbody>
  </table>

  <h2>2) Unique ID changes (<?php echo (int) ($totals['unique_id_changes'] ?? 0); ?>)</h2>
  <table class="data">
    <thead><tr><th>When</th><th>Target</th><th>Old unique</th><th>New unique</th></tr></thead>
    <tbody>
    <?php if (empty($wh['unique_id_changes'])): ?>
      <tr><td colspan="4">None</td></tr>
    <?php else: foreach ($wh['unique_id_changes'] as $row): ?>
      <tr>
        <td><?php echo aso_h($row['created_at'] ?? ''); ?></td>
        <td><?php echo aso_h(($row['username'] ?? '') . ' #' . ($row['user_id'] ?? '')); ?></td>
        <td><?php echo aso_h($row['old_unique_id'] ?? ''); ?></td>
        <td><?php echo aso_h($row['new_unique_id'] ?? ''); ?></td>
      </tr>
    <?php endforeach; endif; ?>
    </tbody>
  </table>

  <h2>3) Mall send (<?php echo (int) ($totals['mall_sends'] ?? 0); ?>)</h2>
  <table class="data">
    <thead><tr><th>When</th><th>To user</th><th>Item</th><th>Days</th></tr></thead>
    <tbody>
    <?php if (empty($wh['mall_sends'])): ?>
      <tr><td colspan="4">None</td></tr>
    <?php else: foreach ($wh['mall_sends'] as $row): ?>
      <tr>
        <td><?php echo aso_h($row['created_at'] ?? ''); ?></td>
        <td><?php echo aso_h(($row['username'] ?? '') . ' #' . ($row['user_id'] ?? '') . ' ' . ($row['unique_user_id'] ?? '')); ?></td>
        <td><?php echo aso_h($row['item_name'] ?? ('#' . ($row['item_id'] ?? ''))); ?></td>
        <td><?php echo aso_h($row['days'] ?? ''); ?></td>
      </tr>
    <?php endforeach; endif; ?>
    </tbody>
  </table>

  <h2>4) Account deletions (<?php echo (int) ($totals['account_deletions'] ?? 0); ?>)</h2>
  <table class="data">
    <thead><tr><th>When</th><th>User</th><th>Reason</th></tr></thead>
    <tbody>
    <?php if (empty($wh['account_deletions'])): ?>
      <tr><td colspan="3">None</td></tr>
    <?php else: foreach ($wh['account_deletions'] as $row): ?>
      <tr>
        <td><?php echo aso_h($row['created_at'] ?? ''); ?></td>
        <td><?php echo aso_h(($row['user_name'] ?? '') . ' #' . ($row['user_id'] ?? '')); ?></td>
        <td><?php echo aso_h($row['deletion_reason'] ?? ''); ?></td>
      </tr>
    <?php endforeach; endif; ?>
    </tbody>
  </table>

  <h2>5) Other assigned actions (<?php echo (int) ($totals['other_actions'] ?? 0); ?>)</h2>
  <table class="data">
    <thead><tr><th>When</th><th>Action</th><th>Target</th><th>Old</th><th>New</th></tr></thead>
    <tbody>
    <?php if (empty($wh['other_actions'])): ?>
      <tr><td colspan="5">None</td></tr>
    <?php else: foreach ($wh['other_actions'] as $row): ?>
      <tr>
        <td><?php echo aso_h($row['created_at'] ?? ''); ?></td>
        <td><?php echo aso_h($row['action'] ?? ''); ?></td>
        <td><?php echo aso_h($row['target_user_id'] ?? ''); ?></td>
        <td><?php echo aso_h($row['old_value'] ?? ''); ?></td>
        <td><?php echo aso_h($row['new_value'] ?? ''); ?></td>
      </tr>
    <?php endforeach; endif; ?>
    </tbody>
  </table>

  <div class="total-box">
    <span>THIS MONTH DIAMONDS (<?php echo aso_h($periodLabel); ?>, agencies this AM created): <?php echo aso_n($totals['total_diamonds'] ?? 0); ?></span>
    <span>Agencies: <?php echo aso_n($totals['agency_count'] ?? 0); ?></span>
  </div>

<?php elseif ($view === 'creators'): ?>
  <!-- ONLY AGENCIES CREATED BY STAFF (CREATORS SUMMARY) -->
  <div class="meta">
    Country: <strong><?php echo aso_h($countryLabel); ?></strong>
    &nbsp;·&nbsp; Staff creators: <strong><?php echo count($d['creators'] ?? []); ?></strong>
    &nbsp;·&nbsp; Agencies created: <strong><?php echo aso_n($totals['agency_count'] ?? count($d['agencies'] ?? [])); ?></strong>
    &nbsp;·&nbsp; Generated: <?php echo aso_h($d['generated_at'] ?? date('Y-m-d H:i:s')); ?>
  </div>

  <h2>Agencies created by staff (Staff Creators Summary) (<?php echo count($d['creators'] ?? []); ?>)</h2>
  <table class="data">
    <thead>
      <tr>
        <th style="width:40px">#</th>
        <th>Staff Name</th>
        <th>Role</th>
        <th style="text-align:right">Agencies created</th>
        <th style="text-align:right">This month diamonds</th>
      </tr>
    </thead>
    <tbody>
    <?php if (empty($d['creators'])): ?>
      <tr><td colspan="5" style="text-align:center;color:#666">No staff creator records found for <?php echo aso_h($countryLabel); ?></td></tr>
    <?php else:
      $totAg = 0;
      $totDm = 0.0;
      $idx = 0;
      foreach ($d['creators'] as $c):
        $idx++;
        $totAg += (int) ($c['agency_count'] ?? 0);
        $totDm += (float) ($c['total_diamonds'] ?? 0);
    ?>
      <tr>
        <td><?php echo $idx; ?></td>
        <td><strong><?php echo aso_h($c['name'] ?? ''); ?></strong></td>
        <td><span style="background:#e2e8f0;padding:2px 6px;border-radius:3px;font-size:11px;font-weight:600;"><?php echo aso_h($c['role'] ?? ''); ?></span></td>
        <td style="text-align:right"><?php echo aso_n($c['agency_count'] ?? 0); ?></td>
        <td style="text-align:right;font-weight:bold"><?php echo aso_n($c['total_diamonds'] ?? 0); ?></td>
      </tr>
    <?php endforeach; endif; ?>
    </tbody>
  </table>

  <div class="total-box">
    <span>Staff Creators: <?php echo count($d['creators'] ?? []); ?></span>
    <span>Agencies Created: <?php echo aso_n($totAg ?? $totals['agency_count'] ?? 0); ?></span>
    <span>THIS MONTH (<?php echo aso_h($periodLabel); ?>): <?php echo aso_n($totDm ?? $totals['total_diamonds'] ?? 0); ?></span>
  </div>

<?php elseif ($view === 'agencies'): ?>
  <!-- ONLY HAR AGENCY + DIAMONDS (AGENCY LIST) -->
  <div class="meta">
    Country: <strong><?php echo aso_h($countryLabel); ?></strong>
    &nbsp;·&nbsp; Total agencies: <strong><?php echo count($d['agencies'] ?? []); ?></strong>
    &nbsp;·&nbsp; THIS MONTH (<?php echo aso_h($periodLabel); ?>): <strong><?php echo aso_n($totals['total_diamonds'] ?? 0); ?></strong>
    &nbsp;·&nbsp; Generated: <?php echo aso_h($d['generated_at'] ?? date('Y-m-d H:i:s')); ?>
  </div>

  <h2>Har agency + diamonds (Agency List) (<?php echo count($d['agencies'] ?? []); ?>)</h2>
  <table class="data">
    <thead>
      <tr>
        <th style="width:40px">#</th>
        <th>Agency ID & Name</th>
        <th>Created by (Staff / Owner)</th>
        <th>Role</th>
        <th>Country</th>
        <th style="text-align:right">This month</th>
      </tr>
    </thead>
    <tbody>
    <?php if (empty($d['agencies'])): ?>
      <tr><td colspan="6" style="text-align:center;color:#666">No agencies found for <?php echo aso_h($countryLabel); ?></td></tr>
    <?php else:
      $aIdx = 0;
      foreach ($d['agencies'] as $ag):
        $aIdx++;
        $cName = trim((string) ($ag['created_by_name'] ?? ''));
        if ($cName === '') {
            $cName = trim((string) ($ag['owner_username'] ?: ($ag['owner_name'] ?: '—')));
        }
    ?>
      <tr>
        <td><?php echo $aIdx; ?></td>
        <td><strong><?php echo aso_h($ag['agency_name'] ?? ''); ?></strong> <span style="color:#666;font-size:11px;">(#<?php echo (int) $ag['id']; ?>)</span></td>
        <td><?php echo aso_h($cName); ?></td>
        <td><span style="background:#f1f5f9;padding:2px 5px;border-radius:3px;font-size:11px;"><?php echo aso_h($ag['created_by_role'] ?? ''); ?></span></td>
        <td><?php echo aso_h($ag['country'] ?? ''); ?></td>
        <td style="text-align:right;font-weight:bold"><?php echo aso_n($ag['total_diamond_coins'] ?? $ag['total_diamonds'] ?? 0); ?></td>
      </tr>
    <?php endforeach; endif; ?>
    </tbody>
  </table>

  <div class="total-box">
    <span>Total Agencies: <?php echo aso_n(count($d['agencies'] ?? [])); ?></span>
    <span>THIS MONTH (<?php echo aso_h($periodLabel); ?>): <?php echo aso_n($totals['total_diamonds'] ?? 0); ?></span>
  </div>

<?php else: ?>
  <!-- FULL REPORT WITH ALL SECTIONS -->
  <div class="meta"><?php echo aso_h($countryLabel); ?> — Super Admin / Admin / AM / BD / agencies created by staff / diamonds</div>

  <h2>1) Super Admin accounts (<?php echo count($lists['super_admin'] ?? []); ?>)</h2>
  <?php aso_print_staff_table($lists['super_admin'] ?? ($d['people'] ?? [])); ?>

  <h2>2) Admin accounts (<?php echo (int) ($totals['admin'] ?? count($lists['admin'] ?? [])); ?>)</h2>
  <?php aso_print_staff_table($lists['admin'] ?? []); ?>

  <h2>3) Assistant Manager accounts (<?php echo (int) ($totals['assistant_manager'] ?? count($lists['assistant_manager'] ?? [])); ?>)</h2>
  <?php aso_print_staff_table($lists['assistant_manager'] ?? []); ?>

  <h2>4) BD accounts (<?php echo (int) ($totals['bd'] ?? count($lists['bd'] ?? [])); ?>)</h2>
  <?php aso_print_staff_table($lists['bd'] ?? []); ?>

  <h2>5) Agencies created by staff (<?php echo count($d['creators'] ?? []); ?>)</h2>
  <table class="data">
    <thead><tr><th>#</th><th>Name</th><th>Role</th><th style="text-align:right">Agencies created</th><th style="text-align:right">This month</th></tr></thead>
    <tbody>
    <?php if (empty($d['creators'])): ?>
      <tr><td colspan="5">None</td></tr>
    <?php else: foreach ($d['creators'] as $idx => $c): ?>
      <tr>
        <td><?php echo $idx + 1; ?></td>
        <td><strong><?php echo aso_h($c['name'] ?? ''); ?></strong></td>
        <td><span style="background:#e2e8f0;padding:2px 6px;border-radius:3px;font-size:11px;font-weight:600;"><?php echo aso_h($c['role'] ?? ''); ?></span></td>
        <td style="text-align:right"><?php echo aso_n($c['agency_count'] ?? 0); ?></td>
        <td style="text-align:right;font-weight:bold"><?php echo aso_n($c['total_diamonds'] ?? 0); ?></td>
      </tr>
    <?php endforeach; endif; ?>
    </tbody>
  </table>

  <h2>6) Agency list + diamonds (<?php echo count($d['agencies'] ?? []); ?>)</h2>
  <table class="data">
    <thead>
      <tr>
        <th>#</th><th>Agency ID & Name</th><th>Created by</th><th>Role</th><th>Country</th><th style="text-align:right">This month</th>
      </tr>
    </thead>
    <tbody>
    <?php if (empty($d['agencies'])): ?>
      <tr><td colspan="6">No agencies</td></tr>
    <?php else: foreach ($d['agencies'] as $aIdx => $a): ?>
      <tr>
        <td><?php echo $aIdx + 1; ?></td>
        <td><strong><?php echo aso_h($a['agency_name'] ?? ''); ?></strong> <span style="color:#666;font-size:11px;">(#<?php echo (int) $a['id']; ?>)</span></td>
        <td><?php echo aso_h($a['created_by_name'] ?? $a['owner_username'] ?? ''); ?></td>
        <td><?php echo aso_h($a['created_by_role'] ?? ''); ?></td>
        <td><?php echo aso_h($a['country'] ?? ''); ?></td>
        <td style="text-align:right;font-weight:bold"><?php echo aso_n($a['total_diamonds'] ?? $a['total_diamond_coins'] ?? 0); ?></td>
      </tr>
    <?php endforeach; endif; ?>
    </tbody>
  </table>

  <div class="total-box">
    <span>Total Agencies: <?php echo aso_n($totals['agency_count'] ?? 0); ?></span>
    <span>THIS MONTH (<?php echo aso_h($periodLabel); ?>): <?php echo aso_n($totals['total_diamonds'] ?? 0); ?></span>
  </div>
<?php endif; ?>

  <script>
    function exportCsv() {
      var rows = [];
      var title = <?php echo json_encode($title); ?>;
      <?php if ($view === 'creators'): ?>
      rows.push(['#', 'Staff Name', 'Role', 'Agencies Created', 'This month diamonds']);
      <?php if (!empty($d['creators'])): ?>
      <?php foreach ($d['creators'] as $idx => $c): ?>
      rows.push([
        <?php echo json_encode($idx + 1); ?>,
        <?php echo json_encode($c['name'] ?? ''); ?>,
        <?php echo json_encode($c['role'] ?? ''); ?>,
        <?php echo json_encode((int) ($c['agency_count'] ?? 0)); ?>,
        <?php echo json_encode((float) ($c['total_diamonds'] ?? 0)); ?>
      ]);
      <?php endforeach; ?>
      <?php endif; ?>
      <?php elseif ($view === 'agencies'): ?>
      rows.push(['#', 'Agency Name', 'Agency ID', 'Created By', 'Role', 'Country', 'This month diamonds']);
      <?php if (!empty($d['agencies'])): ?>
      <?php foreach ($d['agencies'] as $aIdx => $ag): ?>
      rows.push([
        <?php echo json_encode($aIdx + 1); ?>,
        <?php echo json_encode($ag['agency_name'] ?? ''); ?>,
        <?php echo json_encode((int) ($ag['id'] ?? 0)); ?>,
        <?php echo json_encode($ag['created_by_name'] ?? ($ag['owner_username'] ?: '—')); ?>,
        <?php echo json_encode($ag['created_by_role'] ?? ''); ?>,
        <?php echo json_encode($ag['country'] ?? ''); ?>,
        <?php echo json_encode((float) ($ag['total_diamond_coins'] ?? $ag['total_diamonds'] ?? 0)); ?>
      ]);
      <?php endforeach; ?>
      <?php endif; ?>
      <?php else: ?>
      rows.push(['#', 'Staff Name', 'Role', 'Agencies Created', 'This month diamonds']);
      <?php if (!empty($d['creators'])): ?>
      <?php foreach ($d['creators'] as $idx => $c): ?>
      rows.push([
        <?php echo json_encode($idx + 1); ?>,
        <?php echo json_encode($c['name'] ?? ''); ?>,
        <?php echo json_encode($c['role'] ?? ''); ?>,
        <?php echo json_encode((int) ($c['agency_count'] ?? 0)); ?>,
        <?php echo json_encode((float) ($c['total_diamonds'] ?? 0)); ?>
      ]);
      <?php endforeach; ?>
      <?php endif; ?>
      rows.push([]);
      rows.push(['#', 'Agency Name', 'Agency ID', 'Created By', 'Role', 'Country', 'This month diamonds']);
      <?php if (!empty($d['agencies'])): ?>
      <?php foreach ($d['agencies'] as $aIdx => $ag): ?>
      rows.push([
        <?php echo json_encode($aIdx + 1); ?>,
        <?php echo json_encode($ag['agency_name'] ?? ''); ?>,
        <?php echo json_encode((int) ($ag['id'] ?? 0)); ?>,
        <?php echo json_encode($ag['created_by_name'] ?? ($ag['owner_username'] ?: '—')); ?>,
        <?php echo json_encode($ag['created_by_role'] ?? ''); ?>,
        <?php echo json_encode($ag['country'] ?? ''); ?>,
        <?php echo json_encode((float) ($ag['total_diamond_coins'] ?? $ag['total_diamonds'] ?? 0)); ?>
      ]);
      <?php endforeach; ?>
      <?php endif; ?>
      <?php endif; ?>
      var csvContent = "data:text/csv;charset=utf-8,\uFEFF" + rows.map(function(e){
        return e.map(function(cell){
          var str = String(cell == null ? '' : cell).replace(/"/g, '""');
          return '"' + str + '"';
        }).join(",");
      }).join("\n");
      var encodedUri = encodeURI(csvContent);
      var link = document.createElement("a");
      link.setAttribute("href", encodedUri);
      link.setAttribute("download", (title.replace(/[^\w\-]+/g, '_') || 'report') + ".csv");
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
    }

    window.addEventListener('load', function() {
      var params = new URLSearchParams(window.location.search);
      if (!params.get('noprint')) {
        setTimeout(function() { window.print(); }, 350);
      }
    });
  </script>
</body>
</html>
