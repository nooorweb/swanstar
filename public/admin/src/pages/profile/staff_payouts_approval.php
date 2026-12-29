<?php
/**
 * Read-only October 2026 staff salary statement (Swan Star).
 * This page never credits wallets or records a payout.
 */
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/staff_salary_approval_report_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '../login/');
    exit;
}
if (!check_access('staff_payouts')) {
    head();
    echo '<div class="alert alert-danger m-4"><i class="mdi mdi-lock"></i> Access denied.</div>';
    foot();
    exit;
}

function ssap_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function ssap_m($value): string
{
    return '$' . number_format((float) $value, 2, '.', ',');
}

function ssap_n($value, int $decimals = 2): string
{
    return number_format((float) $value, $decimals, '.', ',');
}

$period = ssar_approval_period();
$filterCountry = trim((string) ($_GET['country'] ?? ''));
$filterRole = strtolower(trim((string) ($_GET['role'] ?? '')));

$adminCountry = function_exists('admin_get_country') ? trim((string) admin_get_country()) : '';
$isSuperAdmin = function_exists('admin_is_super_admin') && admin_is_super_admin();
$lockedCountry = (!$isSuperAdmin && $adminCountry !== '' && strcasecmp($adminCountry, 'Global') !== 0)
    ? $adminCountry
    : '';
if ($lockedCountry !== '') {
    $filterCountry = $lockedCountry;
}

$reportError = '';
$rows = [];
$summary = [];
$countryOptions = [];
$roleOptions = ssar_role_options();

try {
    $report = ssar_report_data($conn, $period, $filterCountry, $filterRole);
    $summary = $report['summary'] ?? [];
    $rows = array_values(array_filter(
        $report['rows'] ?? [],
        static fn(array $row): bool => (float) ($row['remaining_usd'] ?? 0) > 0.0
    ));
    $countryOptions = ssar_country_options($conn);
} catch (Throwable $e) {
    $reportError = $e->getMessage();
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

$printParams = http_build_query(array_filter([
    'country' => $filterCountry,
    'role' => $filterRole,
], static fn($value) => $value !== ''));
$printUrl = rtrim((string) BASE_URL, '/') . '/pages/profile/staff_payouts_approval_print.php'
    . ($printParams !== '' ? '?' . $printParams : '');

head();
?>
<style>
.ssap-wrap { max-width: 1350px; }
.ssap-hero { border: 1px solid #e5e7eb; border-left: 5px solid #f59e0b; border-radius: 10px; background: #fff; padding: 18px 20px; }
.ssap-summary { height: 100%; border: 1px solid #e5e7eb; border-radius: 8px; background: #fff; padding: 14px 16px; }
.ssap-summary-label { color: #6b7280; font-size: 12px; font-weight: 700; letter-spacing: .045em; text-transform: uppercase; }
.ssap-summary-value { color: #111827; font-size: 1.35rem; font-weight: 800; line-height: 1.25; overflow-wrap: anywhere; }
.ssap-summary-note { color: #6b7280; font-size: 12px; }
.ssap-table th { white-space: nowrap; }
.ssap-table td { vertical-align: middle; }
.ssap-total-row td { border-top: 2px solid #111827 !important; font-size: 1rem; }
.badge-role-manager { background-color: #8b5cf6; color: #fff; }
.badge-role-assistant_manager { background-color: #ec4899; color: #fff; }
.badge-role-super_admin { background-color: #0284c7; color: #fff; }
.badge-role-admin { background-color: #0d9488; color: #fff; }
.badge-role-bd { background-color: #f59e0b; color: #fff; }
@media (max-width: 767px) {
  .ssap-actions, .ssap-actions .btn { width: 100%; }
  .ssap-actions .btn { margin-top: 8px; }
}
</style>

<div class="ssap-wrap">
  <div class="ssap-hero mb-3">
    <div class="d-flex justify-content-between align-items-start flex-wrap">
      <div>
        <h1 class="mb-1"><i class="mdi mdi-cash-multiple text-warning" aria-hidden="true"></i> October 2026 Staff Salary</h1>
        <p class="mb-0 text-muted">Swan Star staff salary payable for October 2026.</p>
      </div>
      <div class="ssap-actions">
        <a class="btn btn-danger btn-lg" href="<?php echo ssap_h($printUrl); ?>" target="_blank" rel="noopener">
          <i class="mdi mdi-file-pdf-box" aria-hidden="true"></i> Download / Save PDF
        </a>
      </div>
    </div>
  </div>

  <form method="get" class="card shadow-sm mb-3" aria-label="October staff salary filters">
    <div class="card-body">
      <div class="form-row align-items-end">
        <div class="form-group col-md-5 mb-2">
          <label for="role"><strong>Role</strong></label>
          <select id="role" name="role" class="form-control">
            <option value="">All roles</option>
            <?php foreach ($roleOptions as $roleKey => $roleLabel): ?>
              <option value="<?php echo ssap_h($roleKey); ?>" <?php echo $filterRole === $roleKey ? 'selected' : ''; ?>><?php echo ssap_h($roleLabel); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group col-md-5 mb-2">
          <label for="country"><strong>Country</strong></label>
          <select id="country" name="country" class="form-control" <?php echo $lockedCountry !== '' ? 'disabled' : ''; ?>>
            <?php if ($lockedCountry === ''): ?><option value="">All countries</option><?php endif; ?>
            <?php foreach ($countryOptions as $countryOption): ?>
              <option value="<?php echo ssap_h($countryOption); ?>" <?php echo strcasecmp($filterCountry, $countryOption) === 0 ? 'selected' : ''; ?>><?php echo ssap_h($countryOption); ?></option>
            <?php endforeach; ?>
            <?php if ($lockedCountry !== '' && !in_array($lockedCountry, $countryOptions, true)): ?>
              <option value="<?php echo ssap_h($lockedCountry); ?>" selected><?php echo ssap_h($lockedCountry); ?></option>
            <?php endif; ?>
          </select>
          <?php if ($lockedCountry !== ''): ?><input type="hidden" name="country" value="<?php echo ssap_h($lockedCountry); ?>"><?php endif; ?>
        </div>
        <div class="form-group col-md-2 mb-2">
          <button type="submit" class="btn btn-dark btn-block"><i class="mdi mdi-filter" aria-hidden="true"></i> Apply</button>
        </div>
      </div>
    </div>
  </form>

  <?php if ($reportError !== ''): ?>
    <div class="alert alert-danger"><strong>Report error:</strong> <?php echo ssap_h($reportError); ?></div>
  <?php else: ?>
    <div class="row mb-3">
      <div class="col-xl-3 col-lg-4 col-md-6 mb-2">
        <div class="ssap-summary">
          <div class="ssap-summary-label">Eligible Staff</div>
          <div class="ssap-summary-value"><?php echo (int) ($summary['staff_count'] ?? 0); ?></div>
          <div class="ssap-summary-note"><?php echo (int) ($summary['country_count'] ?? 0); ?> countries</div>
        </div>
      </div>
      <div class="col-xl-3 col-lg-4 col-md-6 mb-2">
        <div class="ssap-summary">
          <div class="ssap-summary-label">Eligible Agencies</div>
          <div class="ssap-summary-value"><?php echo (int) ($summary['agency_count'] ?? 0); ?></div>
          <div class="ssap-summary-note">Staff agency trees</div>
        </div>
      </div>
      <div class="col-xl-3 col-lg-4 col-md-6 mb-2">
        <div class="ssap-summary">
          <div class="ssap-summary-label">Members</div>
          <div class="ssap-summary-value"><?php echo (int) ($summary['member_count'] ?? 0); ?></div>
          <div class="ssap-summary-note">Agency owners + hosts</div>
        </div>
      </div>
      <div class="col-xl-3 col-lg-4 col-md-6 mb-2">
        <div class="ssap-summary">
          <div class="ssap-summary-label">Earned Diamonds</div>
          <div class="ssap-summary-value"><?php echo ssap_n($summary['period_diamonds'] ?? 0, 0); ?></div>
          <div class="ssap-summary-note">October salary target</div>
        </div>
      </div>
      <div class="col-xl-3 col-lg-4 col-md-6 mb-2">
        <div class="ssap-summary">
          <div class="ssap-summary-label">Calculated Staff $</div>
          <div class="ssap-summary-value text-primary"><?php echo ssap_m($summary['calculated_usd'] ?? 0); ?></div>
          <div class="ssap-summary-note">Before paid offset</div>
        </div>
      </div>
      <div class="col-xl-3 col-lg-4 col-md-6 mb-2">
        <div class="ssap-summary">
          <div class="ssap-summary-label">Remaining Payable $</div>
          <div class="ssap-summary-value text-warning"><?php echo ssap_m($summary['remaining_usd'] ?? 0); ?></div>
          <div class="ssap-summary-note">October amount to pay</div>
        </div>
      </div>
      <div class="col-xl-3 col-lg-4 col-md-6 mb-2">
        <div class="ssap-summary">
          <div class="ssap-summary-label">Payable Diamonds</div>
          <div class="ssap-summary-value text-success"><?php echo ssap_n($summary['payable_diamonds'] ?? 0); ?></div>
          <div class="ssap-summary-note">Pending wallet credit</div>
        </div>
      </div>
      <div class="col-xl-3 col-lg-4 col-md-6 mb-2">
        <div class="ssap-summary">
          <div class="ssap-summary-label">Diamonds Credited</div>
          <div class="ssap-summary-value text-primary"><?php echo ssap_n($summary['diamonds_credited'] ?? 0); ?></div>
          <div class="ssap-summary-note">Already credited in October</div>
        </div>
      </div>
    </div>

    <div class="card shadow-sm mb-5">
      <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap">
        <strong>October 2026 Staff Salary</strong>
        <span class="text-muted small"><?php echo count($rows); ?> staff members</span>
      </div>
      <div class="table-responsive">
        <table class="table table-sm table-hover mb-0 ssap-table">
          <thead class="thead-dark">
            <tr>
              <th>#</th>
              <th>Period</th>
              <th>Staff Member</th>
              <th>Role</th>
              <th>Country</th>
              <th class="text-right">Agencies</th>
              <th class="text-right">Period Diamonds</th>
              <th class="text-right">Agency Salary $</th>
              <th class="text-right">Rate</th>
              <th class="text-right">Commission $</th>
              <th class="text-right">Diamonds Pending</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($rows === []): ?>
              <tr><td colspan="11" class="text-center text-muted py-4">No unpaid October 2026 staff salary was found for these filters.</td></tr>
            <?php else: foreach ($rows as $index => $row): ?>
              <tr>
                <td><?php echo $index + 1; ?></td>
                <td><?php echo ssap_h($row['period']); ?></td>
                <td>
                  <strong><?php echo ssap_h($row['staff_name'] ?: '-'); ?></strong><br>
                  <small class="text-muted">ID <?php echo (int) $row['staff_user_id']; ?> / UID <?php echo ssap_h($row['staff_unique_id'] ?: '-'); ?></small>
                </td>
                <td><span class="badge badge-pill badge-role-<?php echo ssap_h($row['staff_role']); ?>"><?php echo ssap_h($row['role_label']); ?></span></td>
                <td><?php echo ssap_h($row['country']); ?></td>
                <td class="text-right"><?php echo (int) $row['agency_count']; ?></td>
                <td class="text-right"><?php echo ssap_n($row['period_diamonds'], 0); ?></td>
                <td class="text-right"><?php echo ssap_m($row['agency_salary_usd']); ?></td>
                <td class="text-right"><?php echo ssap_n($row['commission_rate_pct']); ?>%</td>
                <td class="text-right"><strong><?php echo ssap_m($row['remaining_usd']); ?></strong></td>
                <td class="text-right text-success"><strong><?php echo ssap_n($row['payable_diamonds']); ?></strong></td>
              </tr>
            <?php endforeach; ?>
              <tr class="ssap-total-row">
                <td colspan="5" class="text-right"><strong>Pending October Totals</strong></td>
                <td class="text-right"><?php echo (int) $detailTotals['agencies']; ?></td>
                <td class="text-right"><?php echo ssap_n($detailTotals['period_diamonds'], 0); ?></td>
                <td class="text-right"><?php echo ssap_m($detailTotals['agency_salary_usd']); ?></td>
                <td class="text-right">-</td>
                <td class="text-right"><strong><?php echo ssap_m($detailTotals['commission_usd']); ?></strong></td>
                <td class="text-right text-success"><strong><?php echo ssap_n($detailTotals['diamonds_pending']); ?></strong></td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
</div>
<?php
foot();
